import csv
import io
import json
import math
import zipfile
from dataclasses import dataclass
from xml.etree import ElementTree as ET

from shapely.geometry import LineString, Point, Polygon


@dataclass(frozen=True)
class RawCoord:
    latitude: float
    longitude: float
    metadata: dict


def validate_coord(lat: float, lon: float) -> tuple[float, float]:
    if not (-90.0 <= lat <= 90.0):
        raise ValueError(f"Invalid latitude {lat}: must be between -90 and 90")
    if not (-180.0 <= lon <= 180.0):
        raise ValueError(f"Invalid longitude {lon}: must be between -180 and 180")
    return round(float(lat), 7), round(float(lon), 7)


def deduplicate_coords(coords: list[RawCoord], precision: int = 6) -> list[RawCoord]:
    seen: set[tuple[float, float]] = set()
    unique: list[RawCoord] = []
    for item in coords:
        lat, lon = validate_coord(item.latitude, item.longitude)
        key = (round(lat, precision), round(lon, precision))
        if key in seen:
            continue
        seen.add(key)
        unique.append(RawCoord(latitude=lat, longitude=lon, metadata=item.metadata))
    return unique


def parse_geojson(content: bytes) -> list[RawCoord]:
    data = json.loads(content.decode("utf-8"))
    coords: list[RawCoord] = []

    def extract_geom(geom: dict, props: dict) -> None:
        gtype = geom.get("type")
        gcoords = geom.get("coordinates", [])
        if gtype == "Point" and len(gcoords) >= 2:
            coords.append(RawCoord(latitude=float(gcoords[1]), longitude=float(gcoords[0]), metadata=props))
        elif gtype in ("MultiPoint", "LineString"):
            for pt in gcoords:
                coords.append(RawCoord(latitude=float(pt[1]), longitude=float(pt[0]), metadata=props))
        elif gtype == "Polygon" and gcoords:
            for pt in gcoords[0]:
                coords.append(RawCoord(latitude=float(pt[1]), longitude=float(pt[0]), metadata=props))

    if data.get("type") == "FeatureCollection":
        for feat in data.get("features", []):
            if feat.get("geometry"):
                extract_geom(feat["geometry"], feat.get("properties") or {})
    elif data.get("type") == "Feature" and data.get("geometry"):
        extract_geom(data["geometry"], data.get("properties") or {})
    elif "coordinates" in data:
        extract_geom(data, {})

    return deduplicate_coords(coords)


def parse_kml(content: bytes) -> list[RawCoord]:
    root = ET.fromstring(content.decode("utf-8"))
    coords: list[RawCoord] = []
    for elem in root.iter():
        if elem.tag.endswith("coordinates") and elem.text:
            for token in elem.text.strip().split():
                parts = token.split(",")
                if len(parts) >= 2:
                    lon, lat = float(parts[0]), float(parts[1])
                    coords.append(RawCoord(latitude=lat, longitude=lon, metadata={"source": "kml"}))
    return deduplicate_coords(coords)


def parse_kmz(content: bytes) -> list[RawCoord]:
    with zipfile.ZipFile(io.BytesIO(content)) as zf:
        kml_names = [n for n in zf.namelist() if n.lower().endswith(".kml")]
        if not kml_names:
            raise ValueError("KMZ archive does not contain a .kml file")
        return parse_kml(zf.read(kml_names[0]))


def parse_csv(content: bytes) -> list[RawCoord]:
    text = content.decode("utf-8-sig")
    reader = csv.DictReader(io.StringIO(text))
    coords: list[RawCoord] = []
    for row in reader:
        lowered = {k.strip().lower(): v for k, v in row.items() if k is not None}
        lat_val = lowered.get("latitude") or lowered.get("lat")
        lon_val = lowered.get("longitude") or lowered.get("lon") or lowered.get("lng")
        if lat_val is None or lon_val is None:
            raise ValueError("CSV must contain latitude/lat and longitude/lon/lng columns")
        coords.append(RawCoord(latitude=float(lat_val), longitude=float(lon_val), metadata={"source": "csv"}))
    return deduplicate_coords(coords)


def generate_line_points(vertices: list[tuple[float, float]], step_meters: float = 50.0) -> list[RawCoord]:
    if len(vertices) < 2:
        raise ValueError("Line generation requires at least 2 (lat, lon) vertices")
    line = LineString([(lon, lat) for lat, lon in vertices])
    approx_deg_per_meter = 1.0 / 111_320.0
    step_deg = max(1e-6, step_meters * approx_deg_per_meter)
    steps = max(1, int(math.ceil(line.length / step_deg)))
    coords: list[RawCoord] = []
    for i in range(steps + 1):
        pt = line.interpolate(i / steps, normalized=True)
        coords.append(RawCoord(latitude=pt.y, longitude=pt.x, metadata={"generated": "line", "step": i}))
    return deduplicate_coords(coords)


def generate_grid_points(
    min_lat: float,
    min_lon: float,
    max_lat: float,
    max_lon: float,
    step_meters: float = 50.0,
) -> list[RawCoord]:
    d_lat = step_meters / 111_320.0
    mid_lat = (min_lat + max_lat) / 2.0
    d_lon = step_meters / (111_320.0 * max(0.01, math.cos(math.radians(mid_lat))))
    coords: list[RawCoord] = []
    lat = min_lat
    while lat <= max_lat + 1e-9:
        lon = min_lon
        while lon <= max_lon + 1e-9:
            coords.append(RawCoord(latitude=lat, longitude=lon, metadata={"generated": "grid"}))
            lon += d_lon
        lat += d_lat
    return deduplicate_coords(coords)


def generate_polygon_points(vertices: list[tuple[float, float]], step_meters: float = 50.0) -> list[RawCoord]:
    if len(vertices) < 3:
        raise ValueError("Polygon generation requires at least 3 (lat, lon) vertices")
    poly = Polygon([(lon, lat) for lat, lon in vertices])
    min_lon, min_lat, max_lon, max_lat = poly.bounds
    candidates = generate_grid_points(min_lat, min_lon, max_lat, max_lon, step_meters=step_meters)
    inside = [c for c in candidates if poly.contains(Point(c.longitude, c.latitude)) or poly.touches(Point(c.longitude, c.latitude))]
    return [RawCoord(latitude=c.latitude, longitude=c.longitude, metadata={"generated": "polygon"}) for c in inside]
