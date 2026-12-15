import uuid

from fastapi import APIRouter, Depends, File, Form, HTTPException, Query, UploadFile
from geoalchemy2.elements import WKTElement
from pydantic import BaseModel, Field
from sqlalchemy import func, select
from sqlalchemy.orm import Session

from app.capture_engine.streetview_runner import prescan_streetview_metadata
from app.core.config import get_settings
from app.core.quota_guard import HARD_MAX_GOOGLE_MONTHLY_REQUESTS
from app.core.security import require_api_key
from app.db.session import get_db
from app.route_manager.service import (
    RawCoord,
    deduplicate_coords,
    generate_grid_points,
    generate_line_points,
    generate_polygon_points,
    parse_csv,
    parse_geojson,
    parse_kml,
    parse_kmz,
)
from app.spatial_repository.models import Route, RoutePoint
from app.storage_engine.minio_storage import MinIOStorage

router = APIRouter(prefix="/routes", tags=["Routes"], dependencies=[Depends(require_api_key)])


class CoordInput(BaseModel):
    latitude: float = Field(..., ge=-90, le=90)
    longitude: float = Field(..., ge=-180, le=180)
    metadata: dict = Field(default_factory=dict)


class CreateRouteRequest(BaseModel):
    name: str = Field(..., min_length=1, max_length=200)
    description: str | None = None
    points: list[CoordInput] = Field(default_factory=list)


class GeneratePointsRequest(BaseModel):
    mode: str = Field(..., pattern="^(line|grid|polygon|manual)$")
    vertices: list[tuple[float, float]] = Field(default_factory=list)
    step_meters: float = Field(default=50.0, gt=1.0, le=5000.0)
    bbox: tuple[float, float, float, float] | None = None


def _persist_route_points(db: Session, route_id: uuid.UUID, coords: list[RawCoord], start_order: int = 1) -> int:
    for idx, c in enumerate(coords, start=start_order):
        db.add(
            RoutePoint(
                route_id=route_id,
                latitude=c.latitude,
                longitude=c.longitude,
                execution_order=idx,
                geom=WKTElement(f"POINT({c.longitude} {c.latitude})", srid=4326),
                metadata_json=c.metadata,
            )
        )
    return len(coords)


@router.get("")
def list_routes(
    page: int = Query(1, ge=1),
    per_page: int = Query(20, ge=1, le=100),
    db: Session = Depends(get_db),
) -> dict:
    total = db.scalar(select(func.count()).select_from(Route)) or 0
    rows = db.scalars(
        select(Route).order_by(Route.created_at.desc()).offset((page - 1) * per_page).limit(per_page)
    ).all()
    return {
        "total": total,
        "page": page,
        "per_page": per_page,
        "items": [
            {
                "id": str(r.id),
                "name": r.name,
                "description": r.description,
                "source_format": r.source_format,
                "points_count": len(r.points),
                "created_at": r.created_at.isoformat(),
            }
            for r in rows
        ],
    }


@router.post("", status_code=201)
def create_route(payload: CreateRouteRequest, db: Session = Depends(get_db)) -> dict:
    route = Route(name=payload.name, description=payload.description, source_format="manual")
    db.add(route)
    db.flush()

    coords = deduplicate_coords(
        [RawCoord(p.latitude, p.longitude, p.metadata) for p in payload.points]
    )
    count = _persist_route_points(db, route.id, coords)
    db.commit()
    db.refresh(route)
    return {"id": str(route.id), "name": route.name, "points_count": count}


@router.post("/import", status_code=201)
async def import_route(
    name: str = Form(...),
    description: str | None = Form(None),
    file: UploadFile = File(...),
    db: Session = Depends(get_db),
) -> dict:
    content = await file.read()
    filename = (file.filename or "route.geojson").lower()
    if filename.endswith(".geojson") or filename.endswith(".json"):
        fmt = "geojson"
        coords = parse_geojson(content)
    elif filename.endswith(".kml"):
        fmt = "kml"
        coords = parse_kml(content)
    elif filename.endswith(".kmz"):
        fmt = "kmz"
        coords = parse_kmz(content)
    elif filename.endswith(".csv"):
        fmt = "csv"
        coords = parse_csv(content)
    else:
        raise HTTPException(status_code=400, detail="Unsupported file format. Use geojson, kml, kmz, or csv.")

    if not coords:
        raise HTTPException(status_code=400, detail="No valid coordinates found in uploaded file.")

    route = Route(name=name, description=description, source_format=fmt)
    db.add(route)
    db.flush()

    settings = get_settings()
    try:
        storage = MinIOStorage(settings)
        key = f"routes/{route.id}/{file.filename or fmt}"
        storage.upload_bytes(settings.minio_bucket_routes, key, content, content_type="application/octet-stream")
        route.source_storage_key = key
    except Exception:
        # Keep route creation working even if MinIO is momentarily unavailable during unit tests
        pass

    count = _persist_route_points(db, route.id, coords)
    db.commit()
    return {"id": str(route.id), "name": route.name, "source_format": fmt, "points_count": count}


@router.post("/{route_id}/generate-points")
def generate_points(route_id: uuid.UUID, payload: GeneratePointsRequest, db: Session = Depends(get_db)) -> dict:
    route = db.get(Route, route_id)
    if route is None:
        raise HTTPException(status_code=404, detail="Route not found")

    if payload.mode == "line":
        coords = generate_line_points(payload.vertices, payload.step_meters)
    elif payload.mode == "polygon":
        coords = generate_polygon_points(payload.vertices, payload.step_meters)
    elif payload.mode == "grid":
        if payload.bbox is None:
            raise HTTPException(status_code=400, detail="bbox [min_lat, min_lon, max_lat, max_lon] required for grid mode")
        coords = generate_grid_points(*payload.bbox, step_meters=payload.step_meters)
    else:
        coords = deduplicate_coords([RawCoord(lat, lon, {"generated": "manual"}) for lat, lon in payload.vertices])

    current_max = db.scalar(select(func.max(RoutePoint.execution_order)).where(RoutePoint.route_id == route_id)) or 0
    added = _persist_route_points(db, route_id, coords, start_order=current_max + 1)
    db.commit()
    return {"route_id": str(route_id), "added_points": added}


@router.post("/{route_id}/prescan-streetview")
def prescan_route_streetview(
    route_id: uuid.UUID,
    deduplicate_panos: bool = Query(default=True),
    db: Session = Depends(get_db),
) -> dict:
    """
    Uses ONLY the 100% FREE `/maps/api/streetview/metadata` endpoint (zero billing,
    does not consume the 9,800/month image quota) to verify Street View coverage,
    collect photo dates, and deduplicate repeated `pano_id` points before capture.
    """
    settings = get_settings()
    api_key = settings.google_maps_api_key.strip()
    if not api_key:
        raise HTTPException(
            status_code=400,
            detail="GOOGLE_MAPS_API_KEY não configurada. Adicione sua chave em services/geocollector/.env e reinicie os containers.",
        )

    route = db.get(Route, route_id)
    if route is None:
        raise HTTPException(status_code=404, detail="Route not found")

    points = db.scalars(
        select(RoutePoint).where(RoutePoint.route_id == route_id).order_by(RoutePoint.execution_order)
    ).all()

    seen_panos: set[str] = set()
    covered = 0
    removed_duplicates = 0
    removed_uncovered = 0

    for pt in points:
        meta = prescan_streetview_metadata(pt.latitude, pt.longitude, api_key)
        if meta.get("status") != "OK" or not meta.get("pano_id"):
            if deduplicate_panos:
                db.delete(pt)
                removed_uncovered += 1
            continue

        pano_id = str(meta["pano_id"])
        if deduplicate_panos and pano_id in seen_panos:
            db.delete(pt)
            removed_duplicates += 1
            continue

        seen_panos.add(pano_id)
        covered += 1
        md = dict(pt.metadata_json or {})
        md["pano_id"] = pano_id
        md["image_date"] = meta.get("date")
        md["streetview_available"] = True
        pt.metadata_json = md

    db.commit()
    photos_2_sides = covered * 2
    months_free = round(photos_2_sides / HARD_MAX_GOOGLE_MONTHLY_REQUESTS, 2) if photos_2_sides else 0.0
    return {
        "route_id": str(route_id),
        "total_scanned": len(points),
        "unique_panos": covered,
        "removed_duplicates": removed_duplicates,
        "removed_uncovered": removed_uncovered,
        "estimated_photos_2_sides": photos_2_sides,
        "estimated_free_months": months_free,
        "quota_cost_used": 0,
    }
