from collections.abc import Callable
import httpx

from app.capture_engine.playwright_runner import CaptureOutput
from app.rendering_engine.camera import CameraPose
from app.rendering_engine.providers import ProviderConfig


def prescan_streetview_metadata(
    lat: float,
    lon: float,
    api_key: str,
    radius: int = 100,
    timeout_seconds: float = 10.0,
) -> dict:
    """
    Calls ONLY the 100% FREE `/maps/api/streetview/metadata` endpoint.
    Does NOT consume the 9,800/month free image quota.
    """
    with httpx.Client(timeout=timeout_seconds) as client:
        resp = client.get(
            StreetViewCaptureRunner.METADATA_URL,
            params={
                "location": f"{lat},{lon}",
                "radius": radius,
                "source": "outdoor",
                "key": api_key,
            },
        )
        resp.raise_for_status()
        return resp.json()


class StreetViewCaptureRunner:
    """Fetches official street-level imagery + exact capture date & camera coordinates via Google Street View Static API."""

    METADATA_URL = "https://maps.googleapis.com/maps/api/streetview/metadata"
    IMAGE_URL = "https://maps.googleapis.com/maps/api/streetview"

    def __init__(self, width: int = 640, height: int = 640, fov: float = 90.0, timeout_seconds: float = 20.0) -> None:
        # Street View Static API supports up to 640x640 on standard tier
        self.width = min(640, max(200, width))
        self.height = min(640, max(200, height))
        self.fov = fov
        self.timeout_seconds = timeout_seconds

    def capture_poses(
        self,
        provider: ProviderConfig,
        poses: list[CameraPose],
        on_capture: Callable[[CaptureOutput], None] | None = None,
        before_image_request: Callable[[], None] | None = None,
    ) -> list[CaptureOutput]:
        if not provider.api_key:
            raise RuntimeError("Provider 'google_street_view' requires GOOGLE_MAPS_API_KEY configured in services/geocollector/.env")
        if not poses:
            return []

        outputs: list[CaptureOutput] = []
        base_lat, base_lon = poses[0].latitude, poses[0].longitude

        with httpx.Client(timeout=self.timeout_seconds) as client:
            # Metadata call is 100% FREE (does not count toward image quota)
            meta_resp = client.get(
                self.METADATA_URL,
                params={
                    "location": f"{base_lat},{base_lon}",
                    "radius": 100,
                    "source": "outdoor",
                    "key": provider.api_key,
                },
            )
            meta_resp.raise_for_status()
            meta = meta_resp.json()
            if meta.get("status") != "OK":
                raise RuntimeError(f"Street View sem cobertura em ({base_lat}, {base_lon}): {meta.get('status')}")

            pano_id = meta.get("pano_id")
            image_date = meta.get("date")
            loc = meta.get("location") or {}
            real_lat = float(loc.get("lat", base_lat))
            real_lon = float(loc.get("lng", base_lon))

            for pose in poses:
                # Hard free-tier quota guard BEFORE every single billed image request
                if before_image_request is not None:
                    before_image_request()

                street_pitch = pose.pitch if pose.pitch > -20.0 else 5.0
                img_resp = client.get(
                    self.IMAGE_URL,
                    params={
                        "size": f"{self.width}x{self.height}",
                        "pano": pano_id,
                        "heading": pose.heading,
                        "pitch": street_pitch,
                        "fov": self.fov,
                        "key": provider.api_key,
                    },
                )
                img_resp.raise_for_status()
                real_pose = CameraPose(
                    latitude=real_lat,
                    longitude=real_lon,
                    altitude=2.5,
                    heading=pose.heading,
                    pitch=street_pitch,
                    roll=0.0,
                    angle_name=pose.angle_name,
                    mode=pose.mode,
                )
                output = CaptureOutput(
                    image_bytes=img_resp.content,
                    pose=real_pose,
                    image_date=image_date,
                    pano_id=pano_id,
                    fov=self.fov,
                )
                if on_capture is not None:
                    on_capture(output)
                outputs.append(output)

        return outputs
