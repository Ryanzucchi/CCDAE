"""create capture_annotations table for layered area labeling

Revision ID: 0003_create_capture_annotations
Revises: 0002_add_photogrammetry_fields
Create Date: 2026-12-15
"""

from alembic import op
import sqlalchemy as sa
from sqlalchemy.dialects import postgresql

revision = "0003_create_capture_annotations"
down_revision = "0002_add_photogrammetry_fields"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.create_table(
        "capture_annotations",
        sa.Column("id", postgresql.UUID(as_uuid=True), primary_key=True),
        sa.Column("capture_id", postgresql.UUID(as_uuid=True), sa.ForeignKey("captures.id", ondelete="CASCADE"), nullable=False),
        sa.Column("label", sa.String(length=120), nullable=False),
        sa.Column("color", sa.String(length=24), nullable=False, server_default="#38bdf8"),
        sa.Column("layer_z", sa.Integer(), nullable=False, server_default="1"),
        sa.Column("height_meters", sa.Float(), nullable=False, server_default="3.0"),
        sa.Column("base_elevation_meters", sa.Float(), nullable=False, server_default="0.0"),
        sa.Column("x_norm", sa.Float(), nullable=False),
        sa.Column("y_norm", sa.Float(), nullable=False),
        sa.Column("w_norm", sa.Float(), nullable=False),
        sa.Column("h_norm", sa.Float(), nullable=False),
        sa.Column("polygon_norm", postgresql.JSONB(astext_type=sa.Text()), nullable=True),
        sa.Column("notes", sa.Text(), nullable=True),
        sa.Column("created_at", sa.DateTime(timezone=True), nullable=False),
        sa.Column("updated_at", sa.DateTime(timezone=True), nullable=False),
    )
    op.create_index("ix_capture_annotations_capture_layer", "capture_annotations", ["capture_id", "layer_z"])


def downgrade() -> None:
    op.drop_table("capture_annotations")
