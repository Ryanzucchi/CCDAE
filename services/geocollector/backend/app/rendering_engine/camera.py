from dataclasses import dataclass
import math


@dataclass(frozen=True)
class PerspectiveSpec:
    name: str
    heading: float
    pitch: float
    roll: float = 0.0


DEFAULT_EIGHT_PERSPECTIVES: tuple[PerspectiveSpec, ...] = (
    PerspectiveSpec("north", 0.0, -45.0),
    PerspectiveSpec("northeast", 45.0, -45.0),
    PerspectiveSpec("east", 90.0, -45.0),
    PerspectiveSpec("southeast", 135.0, -45.0),
    PerspectiveSpec("south", 180.0, -45.0),
    PerspectiveSpec("southwest", 225.0, -45.0),
    PerspectiveSpec("west", 270.0, -45.0),
    PerspectiveSpec("northwest", 315.0, -45.0),
)


@dataclass(frozen=True)
class CameraPose:
    latitude: float
    longitude: float
    altitude: float
    heading: float
    pitch: float
    roll: float
    angle_name: str
    mode: str


def compute_camera_pose(
    *,
    target_lat: float,
    target_lon: float,
    perspective: PerspectiveSpec,
    mode: str = "fixed",
    altitude: float = 120.0,
    distance: float = 80.0,
    pitch_override: float | None = None,
    roll_override: float | None = None,
) -> CameraPose:
    """
    Computes exact camera position & orientation for either:
    - fixed: camera stays at target (lat, lon, altitude) and rotates heading/pitch/roll
    - orbit: camera orbits around target at `distance` meters looking back toward target
    """
    pitch = pitch_override if pitch_override is not None else perspective.pitch
    roll = roll_override if roll_override is not None else perspective.roll
    heading = perspective.heading % 360.0

    if mode == "fixed":
        return CameraPose(
            latitude=target_lat,
            longitude=target_lon,
            altitude=altitude,
            heading=heading,
            pitch=pitch,
            roll=roll,
            angle_name=perspective.name,
            mode="fixed",
        )

    if mode == "orbit":
        # Place camera behind the look vector (heading + 180 deg) at `distance` meters
        back_bearing_rad = math.radians((heading + 180.0) % 360.0)
        earth_radius_m = 6_378_137.0
        d_lat = (distance * math.cos(back_bearing_rad)) / earth_radius_m
        d_lon = (distance * math.sin(back_bearing_rad)) / (earth_radius_m * max(0.01, math.cos(math.radians(target_lat))))

        cam_lat = target_lat + math.degrees(d_lat)
        cam_lon = target_lon + math.degrees(d_lon)
        return CameraPose(
            latitude=round(cam_lat, 7),
            longitude=round(cam_lon, 7),
            altitude=altitude,
            heading=heading,
            pitch=pitch,
            roll=roll,
            angle_name=perspective.name,
            mode="orbit",
        )

    raise ValueError(f"Unsupported camera mode: {mode}")


def compute_street_facade_poses(
    *,
    target_lat: float,
    target_lon: float,
    road_azimuth_deg: float = 0.0,
    pitch: float = 5.0,
    altitude: float = 2.5,
) -> list[CameraPose]:
    """
    Computes 2 perpendicular street-level perspectives (right & left facades)
    relative to the road azimuth — cutting Street View quota consumption by 75%
    compared to 8 angles while facing buildings, windows, and electrical panels directly.
    """
    right_heading = round((road_azimuth_deg + 90.0) % 360.0, 2)
    left_heading = round((road_azimuth_deg - 90.0) % 360.0, 2)
    return [
        CameraPose(
            latitude=target_lat,
            longitude=target_lon,
            altitude=altitude,
            heading=right_heading,
            pitch=pitch,
            roll=0.0,
            angle_name="facade_right",
            mode="street_facades",
        ),
        CameraPose(
            latitude=target_lat,
            longitude=target_lon,
            altitude=altitude,
            heading=left_heading,
            pitch=pitch,
            roll=0.0,
            angle_name="facade_left",
            mode="street_facades",
        ),
    ]
