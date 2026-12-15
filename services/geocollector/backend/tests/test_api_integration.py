from fastapi.testclient import TestClient

from app.main import app

client = TestClient(app)


def test_health_endpoint_reports_real_services():
    resp = client.get("/api/v1/health")
    assert resp.status_code == 200
    body = resp.json()
    assert body["status"] == "ok"
    assert body["services"]["postgis"] == "ok"
    assert body["services"]["redis"] == "ok"
    assert body["services"]["minio"] == "ok"


def test_route_import_generate_points_and_collection_lifecycle():
    # 1. Import GeoJSON route
    geojson = b'{"type":"FeatureCollection","features":[{"type":"Feature","geometry":{"type":"Point","coordinates":[-56.0979,-15.6014]}},{"type":"Feature","geometry":{"type":"Point","coordinates":[-56.0985,-15.6020]}}]}'
    imp = client.post(
        "/api/v1/routes/import",
        data={"name": "Rota Integracao Test"},
        files={"file": ("test.geojson", geojson, "application/geo+json")},
    )
    assert imp.status_code == 201, imp.text
    route_id = imp.json()["id"]
    assert imp.json()["points_count"] == 2

    # 2. Generate extra line points
    gen = client.post(
        f"/api/v1/routes/{route_id}/generate-points",
        json={
            "mode": "line",
            "vertices": [[-15.6014, -56.0979], [-15.6024, -56.0979]],
            "step_meters": 50.0,
        },
    )
    assert gen.status_code == 200, gen.text
    assert gen.json()["added_points"] >= 2

    # 3. Create collection
    col = client.post(
        "/api/v1/collections",
        json={
            "name": "Colecao Integracao",
            "route_id": route_id,
            "provider": "cesium_osm",
            "camera_mode": "fixed",
        },
    )
    assert col.status_code == 201, col.text
    col_id = col.json()["id"]
    assert col.json()["total_expected_captures"] >= 32

    # 4. Pause / cancel lifecycle via API
    paused = client.post(f"/api/v1/collections/{col_id}/pause")
    assert paused.status_code == 200
    assert paused.json()["status"] == "paused"

    cancelled = client.post(f"/api/v1/collections/{col_id}/cancel")
    assert cancelled.status_code == 200
    assert cancelled.json()["status"] == "cancelled"

    prog = client.get(f"/api/v1/collections/{col_id}/progress")
    assert prog.status_code == 200
    assert len(prog.json()["points"]) >= 4
