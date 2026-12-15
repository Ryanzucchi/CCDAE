"""add photogrammetry metadata to captures

Revision ID: 0002_add_photogrammetry_fields
Revises: 0001_initial_schema
Create Date: 2026-12-15
"""

from alembic import op
import sqlalchemy as sa
from sqlalchemy.dialects import postgresql

revision = "0002_add_photogrammetry_fields"
down_revision = "0001_initial_schema"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.add_column("captures", sa.Column("image_date", sa.String(length=32), nullable=True))
    op.add_column("captures", sa.Column("fov", sa.Float(), nullable=False, server_default="90.0"))
    op.add_column("captures", sa.Column("pano_id", sa.String(length=128), nullable=True))
    op.add_column("captures", sa.Column("metadata", postgresql.JSONB(astext_type=sa.Text()), nullable=False, server_default="{}"))


def downgrade() -> None:
    op.drop_column("captures", "metadata")
    op.drop_column("captures", "pano_id")
    op.drop_column("captures", "fov")
    op.drop_column("captures", "image_date")
