import pytest
from fastapi.testclient import TestClient
from sqlalchemy import delete

from app.core.quota_guard import (
    HARD_MAX_GOOGLE_MONTHLY_REQUESTS,
    MonthlyQuotaExceededError,
    enforce_free_tier_cap,
    get_monthly_quota_status,
    reserve_google_request_slot,
)
from app.db.session import SessionLocal
from app.main import app
from app.rendering_engine.camera import compute_street_facade_poses
from app.spatial_repository.models import ApiQuotaUsage

client = TestClient(app)


def test_hard_free_tier_cap_cannot_exceed_9800():
    # PROTEÇÃO ANTI-COBRANÇA: falha imediatamente se qualquer IA ou humano tentar subir o limite acima de 9.800!
    assert HARD_MAX_GOOGLE_MONTHLY_REQUESTS <= 9800
    assert enforce_free_tier_cap(999999) == HARD_MAX_GOOGLE_MONTHLY_REQUESTS
    assert enforce_free_tier_cap(10001) == HARD_MAX_GOOGLE_MONTHLY_REQUESTS
    assert enforce_free_tier_cap(None) == HARD_MAX_GOOGLE_MONTHLY_REQUESTS
    assert enforce_free_tier_cap(0) == HARD_MAX_GOOGLE_MONTHLY_REQUESTS
    assert enforce_free_tier_cap(5000) == 5000


def test_monthly_quota_guard_blocks_before_9801_without_api_key():
    test_month = "2099-01"
    with SessionLocal() as db:
        db.execute(delete(ApiQuotaUsage).where(ApiQuotaUsage.year_month == test_month))
        db.commit()

        # Reserve up to the exact cap (9,800)
        res = reserve_google_request_slot(
            db,
            provider="google_street_view",
            count=HARD_MAX_GOOGLE_MONTHLY_REQUESTS,
            year_month=test_month,
            requested_limit=500000,  # attempted override must be ignored!
        )
        assert res["used_requests"] == HARD_MAX_GOOGLE_MONTHLY_REQUESTS
        assert res["remaining_requests"] == 0

        # Request #9,801 MUST be rejected before any external HTTP call
        with pytest.raises(MonthlyQuotaExceededError):
            reserve_google_request_slot(
                db,
                provider="google_street_view",
                count=1,
                year_month=test_month,
                requested_limit=500000,
            )

        status = get_monthly_quota_status(db, provider="google_street_view", year_month=test_month)
        assert status["used_requests"] == HARD_MAX_GOOGLE_MONTHLY_REQUESTS
        assert status["locked_free_tier"] is True

        # Cleanup synthetic test month
        db.execute(delete(ApiQuotaUsage).where(ApiQuotaUsage.year_month == test_month))
        db.commit()


def test_street_facade_poses_are_perpendicular_to_road_azimuth():
    poses = compute_street_facade_poses(target_lat=-16.0715, target_lon=-57.6789, road_azimuth_deg=30.0)
    assert len(poses) == 2
    assert poses[0].angle_name == "facade_right"
    assert poses[0].heading == 120.0
    assert poses[1].angle_name == "facade_left"
    assert poses[1].heading == 300.0


def test_quota_endpoint_and_street_facades_collection_estimate_without_api_key():
    q = client.get("/api/v1/quota")
    assert q.status_code == 200
    assert q.json()["hard_free_tier_cap"] == 9800
    assert q.json()["locked_free_tier"] is True

    route = client.post(
        "/api/v1/routes",
        json={
            "name": "Rota Teste 2 Fachadas",
            "points": [
                {"latitude": -16.0715, "longitude": -57.6789, "metadata": {"azimuth": 45.0}},
                {"latitude": -16.0720, "longitude": -57.6795, "metadata": {"azimuth": 45.0}},
                {"latitude": -16.0725, "longitude": -57.6800, "metadata": {"azimuth": 45.0}},
            ],
        },
    )
    assert route.status_code == 201
    rid = route.json()["id"]

    # Pre-scan without API key must return clean 400 and never spend quota
    prescan = client.post(f"/api/v1/routes/{rid}/prescan-streetview")
    assert prescan.status_code == 400
    assert "GOOGLE_MAPS_API_KEY" in prescan.json()["detail"]

    # Creating a street_facades collection expects 2 photos per point (3 * 2 = 6)
    col = client.post(
        "/api/v1/collections",
        json={
            "name": "Colecao 2 Fachadas Sem Chave",
            "route_id": rid,
            "provider": "google_street_view",
            "camera_mode": "street_facades",
        },
    )
    assert col.status_code == 201
    assert col.json()["total_expected_captures"] == 6
    assert col.json()["estimate"]["angles_per_point"] == 2
