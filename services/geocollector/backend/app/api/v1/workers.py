from fastapi import APIRouter, Depends
from sqlalchemy import select
from sqlalchemy.orm import Session

from app.core.security import require_api_key
from app.db.session import get_db
from app.spatial_repository.models import Worker

router = APIRouter(prefix="/workers", tags=["Workers"], dependencies=[Depends(require_api_key)])


@router.get("")
def list_workers(db: Session = Depends(get_db)) -> dict:
    workers = db.scalars(select(Worker).order_by(Worker.last_heartbeat_at.desc())).all()
    return {
        "items": [
            {
                "id": str(w.id),
                "hostname": w.hostname,
                "queue": w.queue,
                "status": w.status,
                "last_heartbeat_at": w.last_heartbeat_at.isoformat(),
            }
            for w in workers
        ]
    }
