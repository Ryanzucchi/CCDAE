from functools import lru_cache
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_file=".env", extra="ignore")

    app_env: str = "development"
    app_debug: bool = True
    api_key: str = "change-me-in-production-geocollector-key"
    jwt_secret: str = "change-me-in-production-jwt-secret"

    database_url: str = "postgresql+psycopg://geocollector:geocollector_secret@postgres-postgis:5432/geocollector"
    redis_url: str = "redis://redis:6379/0"
    celery_broker_url: str = "redis://redis:6379/1"
    celery_result_backend: str = "redis://redis:6379/2"

    minio_endpoint: str = "minio:9000"
    minio_public_endpoint: str = "localhost:9000"
    minio_root_user: str = "geocollector_minio"
    minio_root_password: str = "geocollector_minio_secret"
    minio_secure: bool = False
    minio_bucket_routes: str = "geodata-routes"
    minio_bucket_raw: str = "geodata-raw"
    minio_bucket_derived: str = "geodata-derived"
    minio_bucket_exports: str = "geodata-exports"

    default_geo_provider: str = "cesium_osm"
    cesium_ion_token: str = ""
    google_maps_api_key: str = ""
    google_monthly_quota_limit: int = 9800
    playwright_headless: bool = True
    capture_max_concurrency: int = 1


@lru_cache
def get_settings() -> Settings:
    return Settings()
