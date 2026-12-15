import uuid

from fastapi import APIRouter, Depends, HTTPException
from fastapi.responses import Response
from sqlalchemy.orm import Session

from app.core.config import get_settings
from app.core.security import require_api_key
from app.db.session import get_db
from app.spatial_repository.models import Capture
from app.storage_engine.minio_storage import MinIOStorage
from app.worker_manager.tasks import capture_point_task

router = APIRouter(prefix="/captures", tags=["Captures"], dependencies=[Depends(require_api_key)])


@router.get("/{capture_id}")
def get_capture(capture_id: uuid.UUID, db: Session = Depends(get_db)) -> dict:
    cap = db.get(Capture, capture_id)
    if cap is None:
        raise HTTPException(status_code=404, detail="Capture not found")
    storage = MinIOStorage(get_settings())
    try:
        url = storage.presigned_get_url(cap.bucket, cap.storage_key)
    except Exception:
        url = None
    return {
        "id": str(cap.id),
        "collection_id": str(cap.collection_id),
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
        "bucket": cap.bucket,
        "storage_key": cap.storage_key,
        "format": cap.format,
        "size_bytes": cap.size_bytes,
        "sha256_hash": cap.sha256_hash,
        "status": cap.status,
        "presigned_url": url,
        "captured_at": cap.captured_at.isoformat(),
    }


@router.get("/{capture_id}/image")
def get_capture_image(capture_id: uuid.UUID, db: Session = Depends(get_db)) -> Response:
    cap = db.get(Capture, capture_id)
    if cap is None:
        raise HTTPException(status_code=404, detail="Capture not found")
    storage = MinIOStorage(get_settings())
    data = storage.download_bytes(cap.bucket, cap.storage_key)
    return Response(content=data, media_type="image/jpeg")


@router.post("/{capture_id}/retry")
def retry_capture(capture_id: uuid.UUID, db: Session = Depends(get_db)) -> dict:
    cap = db.get(Capture, capture_id)
    if cap is None:
        raise HTTPException(status_code=404, detail="Capture not found")
    collection_id = str(cap.collection_id)
    point_id = str(cap.capture_point_id)
    db.delete(cap)
    db.commit()
    capture_point_task.delay(collection_id, point_id)
    return {"status": "requeued", "collection_id": collection_id, "capture_point_id": point_id}
