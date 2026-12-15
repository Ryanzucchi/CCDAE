from contextlib import asynccontextmanager

from fastapi import FastAPI
from fastapi.middleware.cors import CORSMiddleware
from sqlalchemy import select

from app.api.v1.router import api_v1_router
from app.collection_manager.service import log_collection_event
from app.db.session import SessionLocal
from app.spatial_repository.models import CapturePoint, Collection


@asynccontextmanager
async def lifespan(_app: FastAPI):
    """Recovers interrupted collections cleanly after a PC reboot or container restart."""
    try:
        with SessionLocal() as db:
            interrupted = db.scalars(select(Collection).where(Collection.status == "running")).all()
            for col in interrupted:
                col.status = "paused"
                stale_pts = db.scalars(
                    select(CapturePoint).where(
                        CapturePoint.collection_id == col.id,
                        CapturePoint.status == "running",
                    )
                ).all()
                for pt in stale_pts:
                    pt.status = "pending"
                log_collection_event(
                    db,
                    col.id,
                    "reboot_recovered",
                    f"Serviço/PC reiniciado — progresso salvo ({col.completed_captures}/{col.total_expected_captures}). Clique em Retomar para continuar exatamente de onde parou.",
                )
            if interrupted:
                db.commit()
    except Exception:
        # Ignore before initial Alembic migration creates tables
        pass
    yield


app = FastAPI(
    title="GeoCollector API",
    version="1.0.0",
    description="Independent geospatial 3D capture, storage and cataloging platform.",
    openapi_url="/api/v1/openapi.json",
    docs_url="/api/v1/docs",
    lifespan=lifespan,
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)

app.include_router(api_v1_router, prefix="/api/v1")
