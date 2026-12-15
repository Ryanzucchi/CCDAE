import socket
import uuid
from datetime import datetime, timezone

from geoalchemy2.elements import WKTElement
from sqlalchemy import select

from app.capture_engine.playwright_runner import PlaywrightCaptureRunner
from app.capture_engine.streetview_runner import StreetViewCaptureRunner
from app.collection_manager.service import log_collection_event
from app.core.config import get_settings
from app.core.quota_guard import MonthlyQuotaExceededError, reserve_google_request_slot
from app.db.session import SessionLocal
from app.processing_engine.validator import validate_captured_image
from app.rendering_engine.camera import (
    DEFAULT_EIGHT_PERSPECTIVES,
    compute_camera_pose,
    compute_street_facade_poses,
)
from app.rendering_engine.providers import resolve_provider
from app.spatial_repository.models import Capture, CapturePoint, Collection, RoutePoint, Worker
from app.storage_engine.minio_storage import MinIOStorage
from app.worker_manager.celery_app import celery_app


def _touch_worker(queue: str, status: str = "online") -> None:
    hostname = socket.gethostname()
    with SessionLocal() as db:
        worker = db.scalar(select(Worker).where(Worker.hostname == hostname))
        now = datetime.now(timezone.utc)
        if worker is None:
            worker = Worker(hostname=hostname, queue=queue, status=status, last_heartbeat_at=now)
            db.add(worker)
        else:
            worker.queue = queue
            worker.status = status
            worker.last_heartbeat_at = now
        db.commit()


@celery_app.task(name="geocollector.run_collection", bind=True, max_retries=3)
def run_collection_task(self, collection_id: str) -> dict:
    _touch_worker("collections", "busy")
    cid = uuid.UUID(collection_id)

    with SessionLocal() as db:
        collection = db.get(Collection, cid)
        if collection is None:
            return {"status": "not_found"}

        if collection.status in ("paused", "cancelled"):
            return {"status": collection.status}

        collection.status = "running"
        if collection.started_at is None:
            collection.started_at = datetime.now(timezone.utc)
        log_collection_event(db, cid, "collection_started", "Collection execution started.")
        db.commit()

        pending_points = db.scalars(
            select(CapturePoint)
            .where(CapturePoint.collection_id == cid, CapturePoint.status.in_(["pending", "failed", "running"]))
            .order_by(CapturePoint.execution_order)
        ).all()

    for pt in pending_points:
        with SessionLocal() as db:
            col = db.get(Collection, cid)
            if col is None or col.status in ("paused", "cancelled"):
                _touch_worker("collections", "online")
                return {"status": col.status if col else "missing"}

        capture_point_task.apply(args=[collection_id, str(pt.id)])

    with SessionLocal() as db:
        collection = db.get(Collection, cid)
        if collection and collection.status == "running":
            remaining = db.scalars(
                select(CapturePoint).where(
                    CapturePoint.collection_id == cid,
                    CapturePoint.status.in_(["pending", "running"]),
                )
            ).all()
            if not remaining:
                collection.status = "completed" if collection.failed_captures == 0 else "completed_with_errors"
                collection.finished_at = datetime.now(timezone.utc)
                log_collection_event(db, cid, "collection_finished", f"Collection finished with status {collection.status}.")
                db.commit()

    _touch_worker("collections", "online")
    return {"status": "done", "collection_id": collection_id}


@celery_app.task(name="geocollector.capture_point", bind=True, max_retries=3)
def capture_point_task(self, collection_id: str, capture_point_id: str) -> dict:
    _touch_worker("captures", "busy")
    settings = get_settings()
    cid = uuid.UUID(collection_id)
    pid = uuid.UUID(capture_point_id)

    with SessionLocal() as db:
        collection = db.get(Collection, cid)
        point = db.get(CapturePoint, pid)
        if collection is None or point is None:
            return {"status": "not_found"}
        if collection.status in ("paused", "cancelled"):
            return {"status": collection.status}

        point.status = "running"
        point.attempts += 1
        db.commit()

        existing_angles = set(
            db.scalars(
                select(Capture.angle_name).where(
                    Capture.collection_id == cid,
                    Capture.capture_point_id == pid,
                    Capture.status == "completed",
                )
            ).all()
        )
        provider_cfg = resolve_provider(collection.provider, settings)
        cam_cfg = collection.camera_config or {}
        lat, lon = point.latitude, point.longitude
        mode = collection.camera_mode
        route_point = db.get(RoutePoint, point.route_point_id)
        road_azimuth = float((route_point.metadata_json or {}).get("azimuth", 0.0)) if route_point else 0.0

    if mode == "street_facades":
        poses = [
            pose
            for pose in compute_street_facade_poses(
                target_lat=lat,
                target_lon=lon,
                road_azimuth_deg=road_azimuth,
                pitch=float(cam_cfg.get("pitch", 5.0)),
            )
            if pose.angle_name not in existing_angles
        ]
    else:
        poses = [
            compute_camera_pose(
                target_lat=lat,
                target_lon=lon,
                perspective=persp,
                mode=mode,
                altitude=float(cam_cfg.get("altitude", 120.0)),
                distance=float(cam_cfg.get("distance", 80.0)),
                pitch_override=cam_cfg.get("pitch"),
                roll_override=cam_cfg.get("roll"),
            )
            for persp in DEFAULT_EIGHT_PERSPECTIVES
            if persp.name not in existing_angles
        ]

    if not poses:
        with SessionLocal() as db:
            pt = db.get(CapturePoint, pid)
            if pt:
                pt.status = "completed"
                db.commit()
        _touch_worker("captures", "online")
        return {"status": "already_completed", "point_id": capture_point_id}

    if provider_cfg.imagery_type == "street_view":
        runner = StreetViewCaptureRunner(
            width=int(cam_cfg.get("width", 640)),
            height=int(cam_cfg.get("height", 640)),
            fov=float(cam_cfg.get("fov", 90.0)),
        )
    else:
        runner = PlaywrightCaptureRunner(
            width=int(cam_cfg.get("width", 1280)),
            height=int(cam_cfg.get("height", 720)),
            load_timeout_ms=int(cam_cfg.get("load_timeout_ms", 20000)),
            stabilize_ms=int(cam_cfg.get("stabilize_ms", 1200)),
        )
    storage = MinIOStorage(settings)
    storage.ensure_buckets()

    captured_count = 0
    failed_count = 0

    def handle_capture(out) -> None:
        nonlocal captured_count, failed_count
        validation = validate_captured_image(
            out.image_bytes,
            expected_width=runner.width,
            expected_height=runner.height,
        )
        if not validation.valid:
            failed_count += 1
            return

        key = f"{collection_id}/{capture_point_id}/{out.pose.angle_name}.jpg"
        stored = storage.upload_bytes(settings.minio_bucket_raw, key, out.image_bytes, content_type="image/jpeg")

        with SessionLocal() as db:
            db.add(
                Capture(
                    collection_id=cid,
                    capture_point_id=pid,
                    angle_name=out.pose.angle_name,
                    heading=out.pose.heading,
                    pitch=out.pose.pitch,
                    roll=out.pose.roll,
                    fov=out.fov,
                    altitude=out.pose.altitude,
                    latitude=out.pose.latitude,
                    longitude=out.pose.longitude,
                    geom=WKTElement(f"POINT({out.pose.longitude} {out.pose.latitude})", srid=4326),
                    provider=provider_cfg.id,
                    pano_id=out.pano_id,
                    image_date=out.image_date,
                    bucket=stored.bucket,
                    storage_key=stored.key,
                    format="jpg",
                    size_bytes=stored.size_bytes,
                    sha256_hash=stored.sha256_hash,
                    status="completed",
                    captured_at=datetime.now(timezone.utc),
                )
            )
            col = db.get(Collection, cid)
            if col:
                col.completed_captures += 1
            log_collection_event(
                db,
                cid,
                "angle_captured",
                f"Ponto #{point.execution_order} ({out.pose.latitude:.5f}, {out.pose.longitude:.5f}) — {out.pose.angle_name} ({out.pose.heading:.0f}°)",
            )
            db.commit()
        captured_count += 1

    def reserve_quota() -> None:
        with SessionLocal() as db:
            reserve_google_request_slot(
                db,
                provider=provider_cfg.id,
                count=1,
                requested_limit=settings.google_monthly_quota_limit,
            )

    try:
        if provider_cfg.imagery_type == "street_view":
            runner.capture_poses(
                provider_cfg,
                poses,
                on_capture=handle_capture,
                before_image_request=reserve_quota,
            )
        else:
            if provider_cfg.id == "google_3d_tiles":
                reserve_quota()
            runner.capture_poses(provider_cfg, poses, on_capture=handle_capture)
    except MonthlyQuotaExceededError as q_exc:
        with SessionLocal() as db:
            pt = db.get(CapturePoint, pid)
            col = db.get(Collection, cid)
            if pt:
                pt.status = "pending"
                pt.last_error = str(q_exc)
            if col:
                col.status = "paused"
                log_collection_event(db, cid, "quota_paused", str(q_exc))
            db.commit()
        _touch_worker("captures", "online")
        return {"status": "quota_paused", "captured": captured_count, "message": str(q_exc)}
    except Exception as exc:  # noqa: BLE001
        with SessionLocal() as db:
            pt = db.get(CapturePoint, pid)
            col = db.get(Collection, cid)
            if pt:
                pt.status = "failed"
                pt.last_error = str(exc)
            if col:
                col.failed_captures += 1
                log_collection_event(db, cid, "point_failed", f"Point {capture_point_id} failed: {exc}")
            db.commit()
        _touch_worker("captures", "online")
        raise

    with SessionLocal() as db:
        pt = db.get(CapturePoint, pid)
        col = db.get(Collection, cid)
        if pt:
            pt.status = "completed" if failed_count == 0 else "failed"
            pt.last_error = f"{failed_count} angle(s) failed validation" if failed_count else None
        if col and failed_count:
            col.failed_captures += failed_count
        db.commit()

    _touch_worker("captures", "online")
    return {"status": "ok", "captured": captured_count, "failed": failed_count}
