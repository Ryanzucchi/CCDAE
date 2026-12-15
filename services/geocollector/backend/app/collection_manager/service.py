import uuid
from datetime import datetime, timezone

from geoalchemy2.elements import WKTElement
from sqlalchemy import select
from sqlalchemy.orm import Session

from app.rendering_engine.camera import DEFAULT_EIGHT_PERSPECTIVES
from app.spatial_repository.models import (
    CapturePoint,
    Collection,
    CollectionEvent,
    RoutePoint,
)


def estimate_collection(total_points: int, angles_count: int = 8, avg_image_kb: int = 280) -> dict:
    total_images = total_points * angles_count
    estimated_mb = round((total_images * avg_image_kb) / 1024.0, 2)
    return {
        "total_points": total_points,
        "angles_per_point": angles_count,
        "estimated_images": total_images,
        "estimated_storage_mb": estimated_mb,
    }


def log_collection_event(db: Session, collection_id: uuid.UUID, event_type: str, message: str, payload: dict | None = None) -> None:
    db.add(
        CollectionEvent(
            collection_id=collection_id,
            event_type=event_type,
            message=message,
            payload=payload or {},
            created_at=datetime.now(timezone.utc),
        )
    )


def create_collection_from_route(
    db: Session,
    *,
    name: str,
    route_id: uuid.UUID,
    provider: str = "cesium_osm",
    camera_mode: str = "fixed",
    camera_config: dict | None = None,
) -> Collection:
    route_points = db.scalars(
        select(RoutePoint).where(RoutePoint.route_id == route_id).order_by(RoutePoint.execution_order)
    ).all()
    if not route_points:
        raise ValueError("Selected route has no points")

    angles_count = 2 if camera_mode == "street_facades" else len(DEFAULT_EIGHT_PERSPECTIVES)
    collection = Collection(
        name=name,
        route_id=route_id,
        status="pending",
        provider=provider,
        camera_mode=camera_mode,
        camera_config=camera_config or {
            "altitude": 120.0,
            "distance": 80.0,
            "width": 1280,
            "height": 720,
            "load_timeout_ms": 20000,
            "stabilize_ms": 1200,
            "max_retries": 3,
        },
        total_points=len(route_points),
        total_expected_captures=len(route_points) * angles_count,
    )
    db.add(collection)
    db.flush()

    for rp in route_points:
        db.add(
            CapturePoint(
                collection_id=collection.id,
                route_point_id=rp.id,
                latitude=rp.latitude,
                longitude=rp.longitude,
                execution_order=rp.execution_order,
                geom=WKTElement(f"POINT({rp.longitude} {rp.latitude})", srid=4326),
                status="pending",
            )
        )

    log_collection_event(
        db,
        collection.id,
        "collection_created",
        f"Collection '{name}' created with {len(route_points)} points ({collection.total_expected_captures} expected captures).",
    )
    db.commit()
    db.refresh(collection)
    return collection
