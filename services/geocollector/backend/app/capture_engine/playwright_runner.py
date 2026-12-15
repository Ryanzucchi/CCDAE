import json
from collections.abc import Callable
from dataclasses import dataclass
from playwright.sync_api import sync_playwright

from app.core.config import get_settings
from app.rendering_engine.camera import CameraPose
from app.rendering_engine.providers import ProviderConfig


@dataclass(frozen=True)
class CaptureOutput:
    image_bytes: bytes
    pose: CameraPose


def _build_cesium_html(provider: ProviderConfig, cesium_ion_token: str = "") -> str:
    provider_json = json.dumps(
        {
            "imagery_type": provider.imagery_type,
            "tile_url": provider.tile_url,
            "attribution": provider.attribution,
        }
    )
    return f"""<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <title>GeoCollector Renderer</title>
  <script src="https://cesium.com/downloads/cesiumjs/releases/1.124/Build/Cesium/Cesium.js"></script>
  <link href="https://cesium.com/downloads/cesiumjs/releases/1.124/Build/Cesium/Widgets/widgets.css" rel="stylesheet" />
  <style>
    html, body, #cesiumContainer {{ width: 100%; height: 100%; margin: 0; padding: 0; overflow: hidden; background: #0b1120; }}
    .cesium-widget-credits {{ display: none !important; }}
  </style>
</head>
<body>
  <div id="cesiumContainer"></div>
  <script>
    const PROVIDER = {provider_json};
    if ({json.dumps(cesium_ion_token)}) {{
      Cesium.Ion.defaultAccessToken = {json.dumps(cesium_ion_token)};
    }}
    const viewer = new Cesium.Viewer('cesiumContainer', {{
      animation: false,
      baseLayerPicker: false,
      fullscreenButton: false,
      geocoder: false,
      homeButton: false,
      infoBox: false,
      sceneModePicker: false,
      selectionIndicator: false,
      timeline: false,
      navigationHelpButton: false,
      creditContainer: document.createElement('div'),
      baseLayer: false,
      requestRenderMode: false,
    }});

    if (PROVIDER.imagery_type === 'google_3d_tiles' && PROVIDER.tile_url) {{
      viewer.scene.globe.show = false;
      Cesium.Cesium3DTileset.fromUrl(PROVIDER.tile_url).then((tileset) => {{
        viewer.scene.primitives.add(tileset);
        window.__tileset = tileset;
      }});
    }} else if (PROVIDER.tile_url) {{
      viewer.imageryLayers.addImageryProvider(
        new Cesium.UrlTemplateImageryProvider({{ url: PROVIDER.tile_url, maximumLevel: 19 }})
      );
    }} else {{
      viewer.imageryLayers.addImageryProvider(new Cesium.OpenStreetMapImageryProvider({{}}));
    }}

    window.__setPose = (lat, lon, alt, headingDeg, pitchDeg, rollDeg) => {{
      viewer.camera.setView({{
        destination: Cesium.Cartesian3.fromDegrees(lon, lat, alt),
        orientation: {{
          heading: Cesium.Math.toRadians(headingDeg),
          pitch: Cesium.Math.toRadians(pitchDeg),
          roll: Cesium.Math.toRadians(rollDeg),
        }},
      }});
      viewer.scene.requestRender();
    }};

    window.__tilesReady = () => {{
      if (window.__tileset) {{
        return window.__tileset.tilesLoaded === true;
      }}
      return viewer.scene.globe.tilesLoaded === true;
    }};
  </script>
</body>
</html>"""


class PlaywrightCaptureRunner:
    def __init__(self, width: int = 1280, height: int = 720, load_timeout_ms: int = 20000, stabilize_ms: int = 1200) -> None:
        self.width = width
        self.height = height
        self.load_timeout_ms = load_timeout_ms
        self.stabilize_ms = stabilize_ms
        self.settings = get_settings()

    def capture_poses(
        self,
        provider: ProviderConfig,
        poses: list[CameraPose],
        on_capture: Callable[[CaptureOutput], None] | None = None,
    ) -> list[CaptureOutput]:
        html = _build_cesium_html(provider, self.settings.cesium_ion_token)
        outputs: list[CaptureOutput] = []

        with sync_playwright() as p:
            browser = p.chromium.launch(
                headless=self.settings.playwright_headless,
                args=[
                    "--no-sandbox",
                    "--disable-dev-shm-usage",
                    "--enable-webgl",
                    "--ignore-gpu-blocklist",
                    "--use-gl=angle",
                    "--use-angle=swiftshader-webgl",
                ],
            )
            try:
                page = browser.new_page(viewport={"width": self.width, "height": self.height})
                page.set_content(html, wait_until="domcontentloaded")
                page.wait_for_function("() => typeof window.__setPose === 'function'", timeout=self.load_timeout_ms)

                for pose in poses:
                    page.evaluate(
                        "([lat, lon, alt, h, p, r]) => window.__setPose(lat, lon, alt, h, p, r)",
                        [pose.latitude, pose.longitude, pose.altitude, pose.heading, pose.pitch, pose.roll],
                    )
                    try:
                        page.wait_for_function("() => window.__tilesReady()", timeout=self.load_timeout_ms)
                    except Exception:
                        # Fallback to stabilization delay if remote tile server is slow
                        pass

                    page.wait_for_timeout(self.stabilize_ms)
                    img_bytes = page.screenshot(type="jpeg", quality=90)
                    output = CaptureOutput(image_bytes=img_bytes, pose=pose)
                    if on_capture is not None:
                        on_capture(output)
                    outputs.append(output)
            finally:
                browser.close()

        return outputs
