from fastapi import APIRouter
import redis
from sqlalchemy import text

from app.core.config import get_settings
from app.db.session import SessionLocal
from app.storage_engine.minio_storage import MinIOStorage

router = APIRouter(tags=["Health"])


@router.get("/health")
def health_check() -> dict:
    settings = get_settings()
    checks: dict[str, str] = {"postgis": "error", "redis": "error", "minio": "error"}

    try:
        with SessionLocal() as db:
            db.execute(text("SELECT PostGIS_Version()"))
        checks["postgis"] = "ok"
    except Exception as exc:  # noqa: BLE001
        checks["postgis"] = f"error: {exc}"

    try:
        r = redis.from_url(settings.redis_url, socket_connect_timeout=2)
        if r.ping():
            checks["redis"] = "ok"
    except Exception as exc:  # noqa: BLE001
        checks["redis"] = f"error: {exc}"

    try:
        storage = MinIOStorage(settings)
        storage.ensure_buckets()
        checks["minio"] = "ok"
    except Exception as exc:  # noqa: BLE001
        checks["minio"] = f"error: {exc}"

    overall = "ok" if all(v == "ok" for v in checks.values()) else "degraded"
    providers = {
        "cesium_osm": "ok",
        "google_street_view": "ok" if bool(settings.google_maps_api_key.strip()) else "missing_api_key",
        "google_3d_tiles": "ok" if bool(settings.google_maps_api_key.strip()) else "missing_api_key",
    }
    return {"status": overall, "services": checks, "providers": providers}
