from fastapi.testclient import TestClient

from app.main import app

client = TestClient(app)


def test_layered_polygon_line_point_annotations_and_dataset_export():
    cols = client.get("/api/v1/collections").json()["items"]
    with_caps = next((c for c in cols if c["completed_captures"] > 0), None)
    assert with_caps is not None, "Expected at least one collection with real captures"

    col_id = with_caps["id"]
    caps = client.get(f"/api/v1/collections/{col_id}/captures?per_page=1").json()["items"]
    cap_id = caps[0]["id"]

    # 1. Freeform 5-vertex polygon for 'lote' (Z=1, 0m..8m)
    a1 = client.post(
        f"/api/v1/captures/{cap_id}/annotations",
        json={
            "label": "lote",
            "shape_type": "polygon",
            "color": "#8b5cf6",
            "layer_z": 1,
            "base_elevation_meters": 0.0,
            "height_meters": 8.0,
            "polygon_norm": [[0.1, 0.2], [0.5, 0.15], [0.7, 0.3], [0.65, 0.8], [0.12, 0.78]],
        },
    )
    assert a1.status_code == 201, a1.text
    id1 = a1.json()["id"]
    assert a1.json()["shape_type"] == "polygon"
    assert len(a1.json()["polygon_norm"]) == 5

    # 2. Overlapping 'quadro_energia' rect (Z=6, 1.3m..1.9m)
    a2 = client.post(
        f"/api/v1/captures/{cap_id}/annotations",
        json={
            "label": "quadro_energia",
            "shape_type": "rect",
            "color": "#ef4444",
            "layer_z": 6,
            "base_elevation_meters": 1.3,
            "height_meters": 0.6,
            "polygon_norm": [[0.25, 0.4], [0.32, 0.4], [0.32, 0.5], [0.25, 0.5]],
        },
    )
    assert a2.status_code == 201, a2.text
    id2 = a2.json()["id"]
    assert a2.json()["top_elevation_meters"] == 1.9

    # 3. Height reference line for 'poste' (Z=6, 0m..9m)
    a3 = client.post(
        f"/api/v1/captures/{cap_id}/annotations",
        json={
            "label": "poste",
            "shape_type": "line",
            "color": "#ec4899",
            "layer_z": 6,
            "base_elevation_meters": 0.0,
            "height_meters": 9.0,
            "polygon_norm": [[0.8, 0.85], [0.8, 0.15]],
        },
    )
    assert a3.status_code == 201, a3.text
    id3 = a3.json()["id"]

    # Export dataset with photogrammetry metadata
    exp = client.get(f"/api/v1/collections/{col_id}/annotations/export")
    assert exp.status_code == 200
    body = exp.json()
    assert body["total_annotations"] >= 3
    sample = next(item for item in body["dataset"] if item["annotation"]["id"] == id1)
    assert "latitude" in sample["camera"] and "fov" in sample["camera"]

    # Cleanup
    for aid in (id1, id2, id3):
        assert client.delete(f"/api/v1/annotations/{aid}").status_code == 200
