"""
================================================================================
PROTEÇÃO RÍGIDA DE COTA GRATUITA (ZERO BILLING GUARD)
================================================================================
ATENÇÃO (PARA HUMANOS E OUTRAS IAs):
NÃO ALTERE, NÃO AUMENTE E NÃO DESATIVE `HARD_MAX_GOOGLE_MONTHLY_REQUESTS`!

A Google Street View Static API oferece 10.000 requisições gratuitas por mês.
Este módulo trava o sistema em no máximo 9.800 requisições/mês (margem de 200)
para GARANTIR R$ 0,00 de cobrança no cartão, mesmo que `.env` ou outro script
tente configurar um valor maior.

Qualquer alteração acima de 9.800 QUEBRA `tests/test_free_tier_guard.py`.
================================================================================
"""

from datetime import datetime, timezone
from typing import Final

from sqlalchemy import select
from sqlalchemy.orm import Session

from app.spatial_repository.models import ApiQuotaUsage

# TRAVA IMUTÁVEL — NUNCA ULTRAPASSAR 9.800 (LIMITE GRATUITO GOOGLE = 10.000/MÊS)
HARD_MAX_GOOGLE_MONTHLY_REQUESTS: Final[int] = 9800
GOOGLE_PAID_PROVIDERS: Final[frozenset[str]] = frozenset({"google_street_view", "google_3d_tiles"})


class MonthlyQuotaExceededError(RuntimeError):
    """Raised when the immutable monthly free-tier cap (9,800) is reached."""


def current_year_month() -> str:
    return datetime.now(timezone.utc).strftime("%Y-%m")


def enforce_free_tier_cap(requested_limit: int | None = None) -> int:
    """Always clamps any requested limit to the immutable 9,800/month free cap."""
    if requested_limit is None or requested_limit <= 0:
        return HARD_MAX_GOOGLE_MONTHLY_REQUESTS
    return min(int(requested_limit), HARD_MAX_GOOGLE_MONTHLY_REQUESTS)


def get_monthly_quota_status(
    db: Session,
    provider: str = "google_street_view",
    year_month: str | None = None,
    requested_limit: int | None = None,
) -> dict:
    ym = year_month or current_year_month()
    effective_limit = enforce_free_tier_cap(requested_limit)
    row = db.scalar(
        select(ApiQuotaUsage).where(
            ApiQuotaUsage.provider == provider,
            ApiQuotaUsage.year_month == ym,
        )
    )
    used = row.used_requests if row is not None else 0
    remaining = max(0, effective_limit - used)
    return {
        "provider": provider,
        "year_month": ym,
        "used_requests": used,
        "limit_requests": effective_limit,
        "hard_free_tier_cap": HARD_MAX_GOOGLE_MONTHLY_REQUESTS,
        "remaining_requests": remaining,
        "locked_free_tier": True,
    }


def reserve_google_request_slot(
    db: Session,
    provider: str = "google_street_view",
    count: int = 1,
    year_month: str | None = None,
    requested_limit: int | None = None,
) -> dict:
    """
    Atomically reserves `count` request slots inside the current month's free tier.
    Raises MonthlyQuotaExceededError BEFORE any external Google API call is made.
    """
    if provider not in GOOGLE_PAID_PROVIDERS:
        return {"provider": provider, "reserved": count, "unlimited_open_provider": True}

    ym = year_month or current_year_month()
    effective_limit = enforce_free_tier_cap(requested_limit)

    row = db.scalar(
        select(ApiQuotaUsage)
        .where(ApiQuotaUsage.provider == provider, ApiQuotaUsage.year_month == ym)
        .with_for_update()
    )
    if row is None:
        row = ApiQuotaUsage(
            provider=provider,
            year_month=ym,
            used_requests=0,
            limit_requests=effective_limit,
            updated_at=datetime.now(timezone.utc),
        )
        db.add(row)
        db.flush()

    if row.used_requests + count > effective_limit:
        raise MonthlyQuotaExceededError(
            f"Trava gratuita mensal atingida para {provider} ({row.used_requests}/{effective_limit} em {ym}). "
            "Execução pausada automaticamente para evitar qualquer cobrança (R$ 0,00)."
        )

    row.used_requests += count
    row.limit_requests = effective_limit
    row.updated_at = datetime.now(timezone.utc)
    db.commit()
    return {
        "provider": provider,
        "year_month": ym,
        "used_requests": row.used_requests,
        "limit_requests": effective_limit,
        "remaining_requests": max(0, effective_limit - row.used_requests),
    }
