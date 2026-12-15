import uuid
from datetime import datetime, timezone

from geoalchemy2 import Geometry
from sqlalchemy import (
    BigInteger,
    DateTime,
    Float,
    ForeignKey,
    Index,
    Integer,
    String,
    Text,
)
from sqlalchemy.dialects.postgresql import JSONB, UUID
from sqlalchemy.orm import Mapped, mapped_column, relationship

from app.db.base import Base


def utcnow() -> datetime:
    return datetime.now(timezone.utc)


class Route(Base):
    __tablename__ = "routes"

    id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), primary_key=True, default=uuid.uuid4)
    name: Mapped[str] = mapped_column(String(200), nullable=False)
    description: Mapped[str | None] = mapped_column(Text, nullable=True)
    source_format: Mapped[str] = mapped_column(String(32), default="manual")
    source_storage_key: Mapped[str | None] = mapped_column(String(512), nullable=True)
    metadata_json: Mapped[dict] = mapped_column("metadata", JSONB, default=dict)
    created_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=utcnow)
    updated_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=utcnow, onupdate=utcnow)

    points: Mapped[list["RoutePoint"]] = relationship(
        back_populates="route",
        cascade="all, delete-orphan",
        order_by="RoutePoint.execution_order",
    )


class RoutePoint(Base):
    __tablename__ = "route_points"
    __table_args__ = (
        Index("ix_route_points_geom", "geom", postgresql_using="gist"),
        Index("ix_route_points_route_order", "route_id", "execution_order"),
    )

    id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), primary_key=True, default=uuid.uuid4)
    route_id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), ForeignKey("routes.id", ondelete="CASCADE"), nullable=False)
    latitude: Mapped[float] = mapped_column(Float, nullable=False)
    longitude: Mapped[float] = mapped_column(Float, nullable=False)
    execution_order: Mapped[int] = mapped_column(Integer, nullable=False)
    geom: Mapped[object] = mapped_column(Geometry(geometry_type="POINT", srid=4326), nullable=False)
    metadata_json: Mapped[dict] = mapped_column("metadata", JSONB, default=dict)
    created_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=utcnow)

    route: Mapped["Route"] = relationship(back_populates="points")


class Collection(Base):
    __tablename__ = "collections"

    id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), primary_key=True, default=uuid.uuid4)
    name: Mapped[str] = mapped_column(String(200), nullable=False)
    route_id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), ForeignKey("routes.id", ondelete="RESTRICT"), nullable=False)
    status: Mapped[str] = mapped_column(String(32), default="pending", index=True)
    provider: Mapped[str] = mapped_column(String(64), default="cesium_osm")
    camera_mode: Mapped[str] = mapped_column(String(32), default="fixed")
    camera_config: Mapped[dict] = mapped_column(JSONB, default=dict)
    total_points: Mapped[int] = mapped_column(Integer, default=0)
    total_expected_captures: Mapped[int] = mapped_column(Integer, default=0)
    completed_captures: Mapped[int] = mapped_column(Integer, default=0)
    failed_captures: Mapped[int] = mapped_column(Integer, default=0)
    started_at: Mapped[datetime | None] = mapped_column(DateTime(timezone=True), nullable=True)
    finished_at: Mapped[datetime | None] = mapped_column(DateTime(timezone=True), nullable=True)
    created_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=utcnow)
    updated_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=utcnow, onupdate=utcnow)


class CapturePoint(Base):
    __tablename__ = "capture_points"
    __table_args__ = (
        Index("ix_capture_points_geom", "geom", postgresql_using="gist"),
        Index("ix_capture_points_collection_order", "collection_id", "execution_order"),
    )

    id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), primary_key=True, default=uuid.uuid4)
    collection_id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), ForeignKey("collections.id", ondelete="CASCADE"), nullable=False)
    route_point_id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), ForeignKey("route_points.id", ondelete="RESTRICT"), nullable=False)
    latitude: Mapped[float] = mapped_column(Float, nullable=False)
    longitude: Mapped[float] = mapped_column(Float, nullable=False)
    execution_order: Mapped[int] = mapped_column(Integer, nullable=False)
    geom: Mapped[object] = mapped_column(Geometry(geometry_type="POINT", srid=4326), nullable=False)
    status: Mapped[str] = mapped_column(String(32), default="pending", index=True)
    attempts: Mapped[int] = mapped_column(Integer, default=0)
    last_error: Mapped[str | None] = mapped_column(Text, nullable=True)
    updated_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=utcnow, onupdate=utcnow)


class Capture(Base):
    __tablename__ = "captures"
    __table_args__ = (
        Index("ix_captures_geom", "geom", postgresql_using="gist"),
        Index("ix_captures_collection_point_angle", "collection_id", "capture_point_id", "angle_name", unique=True),
    )

    id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), primary_key=True, default=uuid.uuid4)
    collection_id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), ForeignKey("collections.id", ondelete="CASCADE"), nullable=False)
    capture_point_id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), ForeignKey("capture_points.id", ondelete="CASCADE"), nullable=False)
    angle_name: Mapped[str] = mapped_column(String(32), nullable=False)
    heading: Mapped[float] = mapped_column(Float, nullable=False)
    pitch: Mapped[float] = mapped_column(Float, nullable=False)
    roll: Mapped[float] = mapped_column(Float, default=0.0)
    fov: Mapped[float] = mapped_column(Float, default=90.0)
    altitude: Mapped[float] = mapped_column(Float, nullable=False)
    latitude: Mapped[float] = mapped_column(Float, nullable=False)
    longitude: Mapped[float] = mapped_column(Float, nullable=False)
    geom: Mapped[object] = mapped_column(Geometry(geometry_type="POINT", srid=4326), nullable=False)
    provider: Mapped[str] = mapped_column(String(64), nullable=False)
    pano_id: Mapped[str | None] = mapped_column(String(128), nullable=True)
    image_date: Mapped[str | None] = mapped_column(String(32), nullable=True)
    bucket: Mapped[str] = mapped_column(String(128), nullable=False)
    storage_key: Mapped[str] = mapped_column(String(512), nullable=False)
    format: Mapped[str] = mapped_column(String(16), default="jpg")
    size_bytes: Mapped[int] = mapped_column(BigInteger, default=0)
    sha256_hash: Mapped[str] = mapped_column(String(64), nullable=False)
    status: Mapped[str] = mapped_column(String(32), default="completed", index=True)
    metadata_json: Mapped[dict] = mapped_column("metadata", JSONB, default=dict)
    captured_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=utcnow)


class Worker(Base):
    __tablename__ = "workers"

    id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), primary_key=True, default=uuid.uuid4)
    hostname: Mapped[str] = mapped_column(String(128), unique=True, nullable=False)
    queue: Mapped[str] = mapped_column(String(64), default="captures")
    status: Mapped[str] = mapped_column(String(32), default="online")
    last_heartbeat_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=utcnow)
    metadata_json: Mapped[dict] = mapped_column("metadata", JSONB, default=dict)


class CollectionEvent(Base):
    __tablename__ = "collection_events"
    __table_args__ = (
        Index("ix_collection_events_collection_created", "collection_id", "created_at"),
    )

    id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), primary_key=True, default=uuid.uuid4)
    collection_id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), ForeignKey("collections.id", ondelete="CASCADE"), nullable=False)
    event_type: Mapped[str] = mapped_column(String(64), nullable=False)
    message: Mapped[str] = mapped_column(Text, nullable=False)
    payload: Mapped[dict] = mapped_column(JSONB, default=dict)
    created_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=utcnow)


class CaptureAnnotation(Base):
    __tablename__ = "capture_annotations"
    __table_args__ = (
        Index("ix_capture_annotations_capture_layer", "capture_id", "layer_z"),
    )

    id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), primary_key=True, default=uuid.uuid4)
    capture_id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), ForeignKey("captures.id", ondelete="CASCADE"), nullable=False)
    label: Mapped[str] = mapped_column(String(120), nullable=False)
    shape_type: Mapped[str] = mapped_column(String(24), default="polygon")
    color: Mapped[str] = mapped_column(String(24), default="#38bdf8")
    layer_z: Mapped[int] = mapped_column(Integer, default=1)
    height_meters: Mapped[float] = mapped_column(Float, default=3.0)
    base_elevation_meters: Mapped[float] = mapped_column(Float, default=0.0)
    x_norm: Mapped[float] = mapped_column(Float, nullable=False)
    y_norm: Mapped[float] = mapped_column(Float, nullable=False)
    w_norm: Mapped[float] = mapped_column(Float, nullable=False)
    h_norm: Mapped[float] = mapped_column(Float, nullable=False)
    polygon_norm: Mapped[list | None] = mapped_column(JSONB, nullable=True)
    notes: Mapped[str | None] = mapped_column(Text, nullable=True)
    created_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=utcnow)
    updated_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=utcnow, onupdate=utcnow)


class ApiQuotaUsage(Base):
    __tablename__ = "api_quota_usage"
    __table_args__ = (
        Index("ix_api_quota_provider_month", "provider", "year_month", unique=True),
    )

    id: Mapped[uuid.UUID] = mapped_column(UUID(as_uuid=True), primary_key=True, default=uuid.uuid4)
    provider: Mapped[str] = mapped_column(String(64), nullable=False)
    year_month: Mapped[str] = mapped_column(String(7), nullable=False)
    used_requests: Mapped[int] = mapped_column(Integer, default=0)
    limit_requests: Mapped[int] = mapped_column(Integer, default=9800)
    updated_at: Mapped[datetime] = mapped_column(DateTime(timezone=True), default=utcnow, onupdate=utcnow)
