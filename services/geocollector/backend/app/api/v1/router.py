from fastapi import APIRouter

from app.api.v1.annotations import router as annotations_router
from app.api.v1.captures import router as captures_router
from app.api.v1.collections import router as collections_router
from app.api.v1.collections import ws_router as collections_ws_router
from app.api.v1.health import router as health_router
from app.api.v1.routes import router as routes_router
from app.api.v1.workers import router as workers_router

api_v1_router = APIRouter()
api_v1_router.include_router(health_router)
api_v1_router.include_router(routes_router)
api_v1_router.include_router(collections_router)
api_v1_router.include_router(collections_ws_router)
api_v1_router.include_router(captures_router)
api_v1_router.include_router(annotations_router)
api_v1_router.include_router(workers_router)
