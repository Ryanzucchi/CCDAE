import io
import zipfile
import pytest

from app.route_manager.service import (
    generate_grid_points,
    generate_line_points,
    generate_polygon_points,
    parse_csv,
    parse_geojson,
    parse_kml,
    parse_kmz,
    validate_coord,
)


def test_geojson_kml_kmz_and_csv_import_with_deduplication():
    geojson = b'{"type":"FeatureCollection","features":[{"type":"Feature","geometry":{"type":"Point","coordinates":[-56.0979,-15.6014]}},{"type":"Feature","geometry":{"type":"Point","coordinates":[-56.0979,-15.6014]}},{"type":"Feature","geometry":{"type":"Point","coordinates":[-56.0985,-15.6020]}}]}'
    pts = parse_geojson(geojson)
    assert len(pts) == 2

    kml = b'<?xml version="1.0"?><kml><Placemark><Point><coordinates>-56.0979,-15.6014,0 -56.0985,-15.6020,0</coordinates></Point></Placemark></kml>'
    assert len(parse_kml(kml)) == 2

    buf = io.BytesIO()
    with zipfile.ZipFile(buf, "w") as zf:
        zf.writestr("doc.kml", kml)
    assert len(parse_kmz(buf.getvalue())) == 2

    csv_bytes = b"latitude,longitude\n-15.6014,-56.0979\n-15.6020,-56.0985\n"
    assert len(parse_csv(csv_bytes)) == 2


def test_coordinate_validation_rejects_out_of_range():
    with pytest.raises(ValueError):
        validate_coord(95.0, -56.0)
    with pytest.raises(ValueError):
        validate_coord(-15.0, 190.0)


def test_line_grid_polygon_point_generation():
    line_pts = generate_line_points([(-15.6010, -56.0970), (-15.6020, -56.0970)], step_meters=50.0)
    assert len(line_pts) >= 3

    grid_pts = generate_grid_points(-15.6020, -56.0980, -15.6010, -56.0970, step_meters=60.0)
    assert len(grid_pts) >= 4

    poly_pts = generate_polygon_points(
        [(-15.6020, -56.0980), (-15.6020, -56.0970), (-15.6010, -56.0970), (-15.6010, -56.0980)],
        step_meters=60.0,
    )
    assert len(poly_pts) >= 2
