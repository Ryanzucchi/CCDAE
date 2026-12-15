from fastapi.testclient import TestClient

from app.main import app

client = TestClient(app)


def test_layered_annotations_crud_on_real_capture():
    cols = client.get("/api/v1/collections").json()["items"]
    with_caps = next((c for c in cols if c["completed_captures"] > 0), None)
    assert with_caps is not None, "Expected at least one collection with real captures"

    caps = client.get(f"/api/v1/collections/{with_caps['id']}/captures?per_page=1").json()["items"]
    cap_id = caps[0]["id"]

    # Create base layer (fachada, Z=1, 0m..6m)
    a1 = client.post(
        f"/api/v1/captures/{cap_id}/annotations",
        json={
            "label": "fachada",
            "color": "#3b82f6",
            "layer_z": 1,
            "base_elevation_meters": 0.0,
            "height_meters": 6.0,
            "x_norm": 0.1,
            "y_norm": 0.1,
            "w_norm": 0.6,
            "h_norm": 0.7,
        },
    )
    assert a1.status_code == 201, a1.text
    id1 = a1.json()["id"]

    # Create overlapping layer (janela, Z=4, 1.4m..2.6m)
    a2 = client.post(
        f"/api/v1/captures/{cap_id}/annotations",
        json={
            "label": "janela",
            "color": "#38bdf8",
            "layer_z": 4,
            "base_elevation_meters": 1.4,
            "height_meters": 1.2,
            "x_norm": 0.25,
            "y_norm": 0.3,
            "w_norm": 0.15,
            "h_norm": 0.18,
        },
    )
    assert a2.status_code == 201, a2.text
    id2 = a2.json()["id"]
    assert a2.json()["top_elevation_meters"] == 2.6

    # List returns ordered by layer_z ascending
    listed = client.get(f"/api/v1/captures/{cap_id}/annotations").json()["items"]
    ids_in_order = [item["id"] for item in listed]
    assert ids_in_order.index(id1) < ids_in_order.index(id2)

    # Update layer_z and height
    upd = client.put(f"/api/v1/annotations/{id2}", json={"layer_z": 5, "height_meters": 1.5})
    assert upd.status_code == 200
    assert upd.json()["layer_z"] == 5
    assert upd.json()["top_elevation_meters"] == 2.9

    # Cleanup
    assert client.delete(f"/api/v1/annotations/{id1}").status_code == 200
    assert client.delete(f"/api/v1/annotations/{id2}").status_code == 200
