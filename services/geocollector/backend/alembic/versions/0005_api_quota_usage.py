"""create api_quota_usage table for hard free-tier cap

Revision ID: 0005_api_quota_usage
Revises: 0004_annotation_shape_type
Create Date: 2026-12-15
"""

from alembic import op
import sqlalchemy as sa
from sqlalchemy.dialects import postgresql

revision = "0005_api_quota_usage"
down_revision = "0004_annotation_shape_type"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.create_table(
        "api_quota_usage",
        sa.Column("id", postgresql.UUID(as_uuid=True), primary_key=True),
        sa.Column("provider", sa.String(length=64), nullable=False),
        sa.Column("year_month", sa.String(length=7), nullable=False),
        sa.Column("used_requests", sa.Integer(), nullable=False, server_default="0"),
        sa.Column("limit_requests", sa.Integer(), nullable=False, server_default="9800"),
        sa.Column("updated_at", sa.DateTime(timezone=True), nullable=False),
    )
    op.create_index("ix_api_quota_provider_month", "api_quota_usage", ["provider", "year_month"], unique=True)


def downgrade() -> None:
    op.drop_table("api_quota_usage")
