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
    color: str = Field(default="#38bdf8", max_length=24)
    layer_z: int = Field(default=1, ge=0, le=1000)
    height_meters: float = Field(default=3.0, ge=0.0, le=500.0)
    base_elevation_meters: float = Field(default=0.0, ge=-50.0, le=500.0)
    x_norm: float = Field(..., ge=0.0, le=1.0)
    y_norm: float = Field(..., ge=0.0, le=1.0)
    w_norm: float = Field(..., gt=0.0, le=1.0)
    h_norm: float = Field(..., gt=0.0, le=1.0)
    polygon_norm: list[list[float]] | None = None
    notes: str | None = None


class AnnotationUpdate(BaseModel):
    label: str | None = Field(default=None, min_length=1, max_length=120)
    color: str | None = Field(default=None, max_length=24)
    layer_z: int | None = Field(default=None, ge=0, le=1000)
    height_meters: float | None = Field(default=None, ge=0.0, le=500.0)
    base_elevation_meters: float | None = Field(default=None, ge=-50.0, le=500.0)
    x_norm: float | None = Field(default=None, ge=0.0, le=1.0)
    y_norm: float | None = Field(default=None, ge=0.0, le=1.0)
    w_norm: float | None = Field(default=None, gt=0.0, le=1.0)
    h_norm: float | None = Field(default=None, gt=0.0, le=1.0)
    notes: str | None = None


def _serialize(a: CaptureAnnotation) -> dict:
    return {
        "id": str(a.id),
        "capture_id": str(a.capture_id),
        "label": a.label,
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
    ann = CaptureAnnotation(
        capture_id=capture_id,
        label=payload.label.strip(),
        color=payload.color,
        layer_z=payload.layer_z,
        height_meters=payload.height_meters,
        base_elevation_meters=payload.base_elevation_meters,
        x_norm=payload.x_norm,
        y_norm=payload.y_norm,
        w_norm=payload.w_norm,
        h_norm=payload.h_norm,
        polygon_norm=payload.polygon_norm,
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
    for field, val in payload.model_dump(exclude_none=True).items():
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
