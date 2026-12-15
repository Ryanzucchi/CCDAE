import uuid

from fastapi import APIRouter, Depends, HTTPException
from pydantic import BaseModel, Field
from sqlalchemy import select
from sqlalchemy.orm import Session

from app.core.security import require_api_key
from app.db.session import get_db
from app.spatial_repository.models import Capture, CaptureAnnotation

router = APIRouter(tags=["Annotations"], dependencies=[Depends(require_api_key)])


class AnnotationCreate(BaseModel):
    label: str = Field(..., min_length=1, max_length=120)
    shape_type: str = Field(default="polygon", pattern="^(polygon|rect|line|point)$")
    color: str = Field(default="#38bdf8", max_length=24)
    layer_z: int = Field(default=1, ge=0, le=1000)
    height_meters: float = Field(default=3.0, ge=0.0, le=500.0)
    base_elevation_meters: float = Field(default=0.0, ge=-50.0, le=500.0)
    x_norm: float | None = Field(default=None, ge=0.0, le=1.0)
    y_norm: float | None = Field(default=None, ge=0.0, le=1.0)
    w_norm: float | None = Field(default=None, ge=0.0, le=1.0)
    h_norm: float | None = Field(default=None, ge=0.0, le=1.0)
    polygon_norm: list[list[float]] | None = None
    notes: str | None = None


class AnnotationUpdate(BaseModel):
    label: str | None = Field(default=None, min_length=1, max_length=120)
    shape_type: str | None = Field(default=None, pattern="^(polygon|rect|line|point)$")
    color: str | None = Field(default=None, max_length=24)
    layer_z: int | None = Field(default=None, ge=0, le=1000)
    height_meters: float | None = Field(default=None, ge=0.0, le=500.0)
    base_elevation_meters: float | None = Field(default=None, ge=-50.0, le=500.0)
    x_norm: float | None = Field(default=None, ge=0.0, le=1.0)
    y_norm: float | None = Field(default=None, ge=0.0, le=1.0)
    w_norm: float | None = Field(default=None, ge=0.0, le=1.0)
    h_norm: float | None = Field(default=None, ge=0.0, le=1.0)
    polygon_norm: list[list[float]] | None = None
    notes: str | None = None


def _bbox_from_points(points: list[list[float]]) -> tuple[float, float, float, float]:
    xs = [max(0.0, min(1.0, float(p[0]))) for p in points]
    ys = [max(0.0, min(1.0, float(p[1]))) for p in points]
    min_x, max_x = min(xs), max(xs)
    min_y, max_y = min(ys), max(ys)
    return (
        round(min_x, 5),
        round(min_y, 5),
        round(max(0.002, max_x - min_x), 5),
        round(max(0.002, max_y - min_y), 5),
    )


def _serialize(a: CaptureAnnotation) -> dict:
    return {
        "id": str(a.id),
        "capture_id": str(a.capture_id),
        "label": a.label,
        "shape_type": a.shape_type,
        "color": a.color,
        "layer_z": a.layer_z,
        "height_meters": a.height_meters,
        "base_elevation_meters": a.base_elevation_meters,
        "top_elevation_meters": round(a.base_elevation_meters + a.height_meters, 2),
        "x_norm": a.x_norm,
        "y_norm": a.y_norm,
        "w_norm": a.w_norm,
        "h_norm": a.h_norm,
        "polygon_norm": a.polygon_norm,
        "notes": a.notes,
        "created_at": a.created_at.isoformat(),
    }


@router.get("/captures/{capture_id}/annotations")
def list_annotations(capture_id: uuid.UUID, db: Session = Depends(get_db)) -> dict:
    rows = db.scalars(
        select(CaptureAnnotation)
        .where(CaptureAnnotation.capture_id == capture_id)
        .order_by(CaptureAnnotation.layer_z.asc(), CaptureAnnotation.created_at.asc())
    ).all()
    return {"items": [_serialize(r) for r in rows]}


@router.post("/captures/{capture_id}/annotations", status_code=201)
def create_annotation(capture_id: uuid.UUID, payload: AnnotationCreate, db: Session = Depends(get_db)) -> dict:
    cap = db.get(Capture, capture_id)
    if cap is None:
        raise HTTPException(status_code=404, detail="Capture not found")

    if payload.polygon_norm and len(payload.polygon_norm) >= 1:
        x_norm, y_norm, w_norm, h_norm = _bbox_from_points(payload.polygon_norm)
        poly = [[round(float(p[0]), 5), round(float(p[1]), 5)] for p in payload.polygon_norm]
    elif payload.x_norm is not None and payload.y_norm is not None and payload.w_norm is not None and payload.h_norm is not None:
        x_norm, y_norm, w_norm, h_norm = payload.x_norm, payload.y_norm, payload.w_norm, payload.h_norm
        poly = [
            [x_norm, y_norm],
            [min(1.0, x_norm + w_norm), y_norm],
            [min(1.0, x_norm + w_norm), min(1.0, y_norm + h_norm)],
            [x_norm, min(1.0, y_norm + h_norm)],
        ]
    else:
        raise HTTPException(status_code=400, detail="Provide polygon_norm or bounding box coordinates")

    ann = CaptureAnnotation(
        capture_id=capture_id,
        label=payload.label.strip(),
        shape_type=payload.shape_type,
        color=payload.color,
        layer_z=payload.layer_z,
        height_meters=payload.height_meters,
        base_elevation_meters=payload.base_elevation_meters,
        x_norm=x_norm,
        y_norm=y_norm,
        w_norm=w_norm,
        h_norm=h_norm,
        polygon_norm=poly,
        notes=payload.notes,
    )
    db.add(ann)
    db.commit()
    db.refresh(ann)
    return _serialize(ann)


@router.put("/annotations/{annotation_id}")
def update_annotation(annotation_id: uuid.UUID, payload: AnnotationUpdate, db: Session = Depends(get_db)) -> dict:
    ann = db.get(CaptureAnnotation, annotation_id)
    if ann is None:
        raise HTTPException(status_code=404, detail="Annotation not found")

    data = payload.model_dump(exclude_none=True)
    if "polygon_norm" in data and data["polygon_norm"]:
        x_norm, y_norm, w_norm, h_norm = _bbox_from_points(data["polygon_norm"])
        data["x_norm"] = x_norm
        data["y_norm"] = y_norm
        data["w_norm"] = w_norm
        data["h_norm"] = h_norm

    for field, val in data.items():
        setattr(ann, field, val)
    db.commit()
    db.refresh(ann)
    return _serialize(ann)


@router.delete("/annotations/{annotation_id}")
def delete_annotation(annotation_id: uuid.UUID, db: Session = Depends(get_db)) -> dict:
    ann = db.get(CaptureAnnotation, annotation_id)
    if ann is None:
        raise HTTPException(status_code=404, detail="Annotation not found")
    db.delete(ann)
    db.commit()
    return {"deleted": True, "id": str(annotation_id)}


@router.get("/collections/{collection_id}/annotations/export")
def export_collection_annotations(collection_id: uuid.UUID, db: Session = Depends(get_db)) -> dict:
    """Exports all layered annotations + camera photogrammetry metadata for training/height estimation."""
    rows = db.execute(
        select(CaptureAnnotation, Capture)
        .join(Capture, Capture.id == CaptureAnnotation.capture_id)
        .where(Capture.collection_id == collection_id)
        .order_by(Capture.captured_at.asc(), CaptureAnnotation.layer_z.asc())
    ).all()

    items = []
    for ann, cap in rows:
        items.append(
            {
                "annotation": _serialize(ann),
                "camera": {
                    "capture_id": str(cap.id),
                    "storage_key": cap.storage_key,
                    "latitude": cap.latitude,
                    "longitude": cap.longitude,
                    "altitude": cap.altitude,
                    "heading": cap.heading,
                    "pitch": cap.pitch,
                    "roll": cap.roll,
                    "fov": cap.fov,
                    "image_date": cap.image_date,
                    "pano_id": cap.pano_id,
                    "provider": cap.provider,
                },
            }
        )
    return {"collection_id": str(collection_id), "total_annotations": len(items), "dataset": items}
