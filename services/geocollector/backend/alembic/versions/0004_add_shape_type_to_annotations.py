"""add shape_type to capture_annotations

Revision ID: 0004_add_shape_type_to_annotations
Revises: 0003_create_capture_annotations
Create Date: 2026-12-15
"""

from alembic import op
import sqlalchemy as sa

revision = "0004_annotation_shape_type"
down_revision = "0003_create_capture_annotations"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.add_column(
        "capture_annotations",
        sa.Column("shape_type", sa.String(length=24), nullable=False, server_default="polygon"),
    )


def downgrade() -> None:
    op.drop_column("capture_annotations", "shape_type")
