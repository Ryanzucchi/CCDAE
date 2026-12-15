import asyncio
import uuid

from fastapi import APIRouter, Depends, HTTPException, Query, WebSocket, WebSocketDisconnect
from pydantic import BaseModel, Field
from sqlalchemy import func, select
from sqlalchemy.orm import Session

from app.collection_manager.service import (
    create_collection_from_route,
    estimate_collection,
    log_collection_event,
)
from app.core.config import get_settings
from app.core.security import require_api_key
from app.db.session import SessionLocal, get_db
from app.spatial_repository.models import Capture, CapturePoint, Collection, CollectionEvent, RoutePoint
from app.storage_engine.minio_storage import MinIOStorage
from app.worker_manager.tasks import run_collection_task

router = APIRouter(prefix="/collections", tags=["Collections"], dependencies=[Depends(require_api_key)])


class CreateCollectionRequest(BaseModel):
    name: str = Field(..., min_length=1, max_length=200)
    route_id: uuid.UUID
    provider: str = Field(default="cesium_osm")
    camera_mode: str = Field(default="fixed", pattern="^(fixed|orbit|street_facades)$")
    camera_config: dict | None = None


def _serialize_collection(c: Collection) -> dict:
    progress_pct = round((c.completed_captures / c.total_expected_captures) * 100.0, 2) if c.total_expected_captures else 0.0
    return {
        "id": str(c.id),
        "name": c.name,
        "route_id": str(c.route_id),
        "status": c.status,
        "provider": c.provider,
        "camera_mode": c.camera_mode,
        "camera_config": c.camera_config,
        "total_points": c.total_points,
        "total_expected_captures": c.total_expected_captures,
        "completed_captures": c.completed_captures,
        "failed_captures": c.failed_captures,
        "progress_pct": progress_pct,
        "estimate": estimate_collection(c.total_points, 2 if c.camera_mode == "street_facades" else 8),
        "started_at": c.started_at.isoformat() if c.started_at else None,
        "finished_at": c.finished_at.isoformat() if c.finished_at else None,
        "created_at": c.created_at.isoformat(),
    }


@router.get("")
def list_collections(
    page: int = Query(1, ge=1),
    per_page: int = Query(20, ge=1, le=100),
    db: Session = Depends(get_db),
) -> dict:
    total = db.scalar(select(func.count()).select_from(Collection)) or 0
    rows = db.scalars(
        select(Collection).order_by(Collection.created_at.desc()).offset((page - 1) * per_page).limit(per_page)
    ).all()
    return {"total": total, "page": page, "per_page": per_page, "items": [_serialize_collection(c) for c in rows]}


@router.post("", status_code=201)
def create_collection(payload: CreateCollectionRequest, db: Session = Depends(get_db)) -> dict:
    try:
        col = create_collection_from_route(
            db,
            name=payload.name,
            route_id=payload.route_id,
            provider=payload.provider,
            camera_mode=payload.camera_mode,
            camera_config=payload.camera_config,
        )
    except ValueError as exc:
        raise HTTPException(status_code=400, detail=str(exc)) from exc
    return _serialize_collection(col)


@router.get("/{collection_id}")
def get_collection(collection_id: uuid.UUID, db: Session = Depends(get_db)) -> dict:
    col = db.get(Collection, collection_id)
    if col is None:
        raise HTTPException(status_code=404, detail="Collection not found")
    return _serialize_collection(col)


@router.post("/{collection_id}/start")
def start_collection(collection_id: uuid.UUID, db: Session = Depends(get_db)) -> dict:
    col = db.get(Collection, collection_id)
    if col is None:
        raise HTTPException(status_code=404, detail="Collection not found")
    col.status = "queued"
    log_collection_event(db, collection_id, "collection_queued", "Collection queued for execution.")
    db.commit()
    run_collection_task.delay(str(collection_id))
    return _serialize_collection(col)


@router.post("/{collection_id}/pause")
def pause_collection(collection_id: uuid.UUID, db: Session = Depends(get_db)) -> dict:
    col = db.get(Collection, collection_id)
    if col is None:
        raise HTTPException(status_code=404, detail="Collection not found")
    col.status = "paused"
    log_collection_event(db, collection_id, "collection_paused", "Collection paused by operator.")
    db.commit()
    return _serialize_collection(col)


@router.post("/{collection_id}/resume")
def resume_collection(collection_id: uuid.UUID, db: Session = Depends(get_db)) -> dict:
    col = db.get(Collection, collection_id)
    if col is None:
        raise HTTPException(status_code=404, detail="Collection not found")
    col.status = "queued"
    log_collection_event(db, collection_id, "collection_resumed", "Collection resumed from pending points.")
    db.commit()
    run_collection_task.delay(str(collection_id))
    return _serialize_collection(col)


@router.post("/{collection_id}/cancel")
def cancel_collection(collection_id: uuid.UUID, db: Session = Depends(get_db)) -> dict:
    col = db.get(Collection, collection_id)
    if col is None:
        raise HTTPException(status_code=404, detail="Collection not found")
    col.status = "cancelled"
    log_collection_event(db, collection_id, "collection_cancelled", "Collection cancelled by operator.")
    db.commit()
    return _serialize_collection(col)


@router.get("/{collection_id}/progress")
def collection_progress(collection_id: uuid.UUID, db: Session = Depends(get_db)) -> dict:
    col = db.get(Collection, collection_id)
    if col is None:
        raise HTTPException(status_code=404, detail="Collection not found")

    completed_points_count = (
        db.scalar(
            select(func.count()).select_from(CapturePoint).where(
                CapturePoint.collection_id == collection_id,
                CapturePoint.status == "completed",
            )
        )
        or 0
    )

    # Return a focused window of points around the current execution cursor (fast even for 25k+ city routes)
    points = db.scalars(
        select(CapturePoint)
        .where(CapturePoint.collection_id == collection_id)
        .order_by(CapturePoint.execution_order)
        .offset(max(0, completed_points_count - 20))
        .limit(120)
    ).all()
    rp_ids = [p.route_point_id for p in points]
    route_pts_map = (
        {
            rp.id: rp.metadata_json or {}
            for rp in db.scalars(select(RoutePoint).where(RoutePoint.id.in_(rp_ids))).all()
        }
        if rp_ids
        else {}
    )
    events = db.scalars(
        select(CollectionEvent).where(CollectionEvent.collection_id == collection_id).order_by(CollectionEvent.created_at.desc()).limit(25)
    ).all()
    latest_cap = db.scalar(
        select(Capture).where(Capture.collection_id == collection_id).order_by(Capture.captured_at.desc()).limit(1)
    )
    latest_capture_payload = None
    if latest_cap is not None:
        storage = MinIOStorage(get_settings())
        try:
            url = storage.presigned_get_url(latest_cap.bucket, latest_cap.storage_key)
        except Exception:
            url = None
        latest_capture_payload = {
            "id": str(latest_cap.id),
            "angle_name": latest_cap.angle_name,
            "heading": latest_cap.heading,
            "pitch": latest_cap.pitch,
            "fov": latest_cap.fov,
            "altitude": latest_cap.altitude,
            "latitude": latest_cap.latitude,
            "longitude": latest_cap.longitude,
            "pano_id": latest_cap.pano_id,
            "image_date": latest_cap.image_date,
            "size_bytes": latest_cap.size_bytes,
            "presigned_url": url,
            "captured_at": latest_cap.captured_at.isoformat(),
        }

    return {
        "collection": _serialize_collection(col),
        "completed_points": completed_points_count,
        "latest_capture": latest_capture_payload,
        "points": [
            {
                "id": str(p.id),
                "order": p.execution_order,
                "latitude": p.latitude,
                "longitude": p.longitude,
                "status": p.status,
                "attempts": p.attempts,
                "last_error": p.last_error,
                "via_id": route_pts_map.get(p.route_point_id, {}).get("via_id"),
                "via_nome": route_pts_map.get(p.route_point_id, {}).get("via_nome"),
                "azimuth": route_pts_map.get(p.route_point_id, {}).get("azimuth"),
                "step_meters": route_pts_map.get(p.route_point_id, {}).get("step_meters"),
                "distance_m": route_pts_map.get(p.route_point_id, {}).get("distance_m"),
            }
            for p in points
        ],
        "events": [
            {
                "id": str(e.id),
                "event_type": e.event_type,
                "message": e.message,
                "created_at": e.created_at.isoformat(),
            }
            for e in events
        ],
    }


@router.get("/{collection_id}/route-map")
def collection_route_map(collection_id: uuid.UUID, db: Session = Depends(get_db)) -> dict:
    """
    Ultra-compact payload for rendering the entire city route (20k+ equidistant points
    and street polylines) smoothly on Leaflet Canvas at 60fps.
    Status codes: 0=pending, 1=running, 2=completed, 3=failed.
    """
    col = db.get(Collection, collection_id)
    if col is None:
        raise HTTPException(status_code=404, detail="Collection not found")

    rows = db.execute(
        select(
            CapturePoint.latitude,
            CapturePoint.longitude,
            CapturePoint.status,
            CapturePoint.execution_order,
            RoutePoint.metadata_json,
        )
        .join(RoutePoint, RoutePoint.id == CapturePoint.route_point_id)
        .where(CapturePoint.collection_id == collection_id)
        .order_by(CapturePoint.execution_order)
    ).all()

    status_map = {"pending": 0, "running": 1, "completed": 2, "failed": 3}
    compact: list[list] = []
    active_point = None
    completed_count = 0

    for lat, lon, st, order, meta in rows:
        code = status_map.get(st, 0)
        if code == 2:
            completed_count += 1
        m = meta or {}
        via_id = m.get("via_id")
        if code == 1 and active_point is None:
            active_point = {
                "order": order,
                "latitude": lat,
                "longitude": lon,
                "via_nome": m.get("via_nome"),
                "azimuth": m.get("azimuth", 0),
                "distance_m": m.get("distance_m", 0),
            }
        compact.append([round(lat, 6), round(lon, 6), code, via_id, order])

    # If none is currently 'running', show next pending point as the bot cursor
    if active_point is None:
        for lat, lon, st, order, meta in rows:
            if st == "pending":
                m = meta or {}
                active_point = {
                    "order": order,
                    "latitude": lat,
                    "longitude": lon,
                    "via_nome": m.get("via_nome"),
                    "azimuth": m.get("azimuth", 0),
                    "distance_m": m.get("distance_m", 0),
                }
                break

    return {
        "collection_id": str(collection_id),
        "total_points": len(compact),
        "completed_points": completed_count,
        "active_point": active_point,
        "points": compact,
    }


@router.get("/{collection_id}/captures")
def collection_captures(
    collection_id: uuid.UUID,
    page: int = Query(1, ge=1),
    per_page: int = Query(48, ge=1, le=200),
    db: Session = Depends(get_db),
) -> dict:
    total = db.scalar(select(func.count()).select_from(Capture).where(Capture.collection_id == collection_id)) or 0
    rows = db.scalars(
        select(Capture)
        .where(Capture.collection_id == collection_id)
        .order_by(Capture.captured_at.desc())
        .offset((page - 1) * per_page)
        .limit(per_page)
    ).all()
    storage = MinIOStorage(get_settings())
    items = []
    for cap in rows:
        try:
            url = storage.presigned_get_url(cap.bucket, cap.storage_key)
        except Exception:
            url = None
        items.append(
            {
                "id": str(cap.id),
                "capture_point_id": str(cap.capture_point_id),
                "angle_name": cap.angle_name,
                "heading": cap.heading,
                "pitch": cap.pitch,
                "roll": cap.roll,
                "fov": cap.fov,
                "altitude": cap.altitude,
                "latitude": cap.latitude,
                "longitude": cap.longitude,
                "provider": cap.provider,
                "pano_id": cap.pano_id,
                "image_date": cap.image_date,
                "size_bytes": cap.size_bytes,
                "sha256_hash": cap.sha256_hash,
                "status": cap.status,
                "presigned_url": url,
                "captured_at": cap.captured_at.isoformat(),
            }
        )
    return {"total": total, "page": page, "per_page": per_page, "items": items}


ws_router = APIRouter(prefix="/collections", tags=["Collections WS"])


@ws_router.websocket("/{collection_id}/ws")
async def collection_progress_ws(websocket: WebSocket, collection_id: uuid.UUID) -> None:
    await websocket.accept()
    try:
        while True:
            with SessionLocal() as db:
                col = db.get(Collection, collection_id)
                if col is None:
                    await websocket.send_json({"error": "Collection not found"})
                    break
                await websocket.send_json(_serialize_collection(col))
                if col.status in ("completed", "completed_with_errors", "cancelled"):
                    break
            await asyncio.sleep(2)
    except WebSocketDisconnect:
        pass
