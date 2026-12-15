import functools
import http.server
import json
import os
import socketserver
import threading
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
    image_date: str | None = None
    pano_id: str | None = None
    fov: float = 90.0


def _build_cesium_html(provider: ProviderConfig, cesium_ion_token: str = "", cesium_base_url: str = "/cesium/") -> str:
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
  <script>window.CESIUM_BASE_URL = {json.dumps(cesium_base_url)};</script>
  <script src="{cesium_base_url}Cesium.js"></script>
  <link href="{cesium_base_url}Widgets/widgets.css" rel="stylesheet" />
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
      contextOptions: {{
        webgl: {{
          preserveDrawingBuffer: true,
        }},
      }},
    }});

    if (PROVIDER.imagery_type === 'google_3d_tiles' && PROVIDER.tile_url) {{
      viewer.scene.globe.show = false;
      Cesium.Cesium3DTileset.fromUrl(PROVIDER.tile_url).then((tileset) => {{
        viewer.scene.primitives.add(tileset);
        window.__tileset = tileset;
      }});
    }} else if (PROVIDER.tile_url) {{
      viewer.imageryLayers.addImageryProvider(
        new Cesium.UrlTemplateImageryProvider({{ url: PROVIDER.tile_url, maximumLevel: 17 }})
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
      const surface = viewer.scene.globe._surface;
      const hasRenderedTiles = surface && surface._tilesToRender && surface._tilesToRender.length > 0;
      return viewer.scene.globe.tilesLoaded === true && hasRenderedTiles;
    }};
  </script>
</body>
</html>"""


class _QuietHandler(http.server.BaseHTTPRequestHandler):
    cesium_dir: str = "/opt/cesium"
    renderer_html: bytes = b""

    def log_message(self, format: str, *args) -> None:  # noqa: A002
        return

    def do_GET(self) -> None:  # noqa: N802
        if self.path == "/renderer.html":
            self.send_response(200)
            self.send_header("Content-Type", "text/html; charset=utf-8")
            self.send_header("Content-Length", str(len(self.renderer_html)))
            self.end_headers()
            self.wfile.write(self.renderer_html)
            return

        if self.path.startswith("/cesium/"):
            rel = self.path[len("/cesium/"):].split("?", 1)[0].lstrip("/")
            full = os.path.normpath(os.path.join(self.cesium_dir, rel))
            if not full.startswith(os.path.normpath(self.cesium_dir)) or not os.path.isfile(full):
                self.send_error(404)
                return
            ctype = "application/octet-stream"
            if full.endswith(".js"):
                ctype = "application/javascript; charset=utf-8"
            elif full.endswith(".css"):
                ctype = "text/css; charset=utf-8"
            elif full.endswith(".json"):
                ctype = "application/json"
            elif full.endswith(".wasm"):
                ctype = "application/wasm"
            elif full.endswith(".png"):
                ctype = "image/png"
            elif full.endswith(".svg"):
                ctype = "image/svg+xml"
            with open(full, "rb") as f:
                data = f.read()
            self.send_response(200)
            self.send_header("Content-Type", ctype)
            self.send_header("Content-Length", str(len(data)))
            self.end_headers()
            self.wfile.write(data)
            return

        self.send_error(404)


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
        has_local_cesium = os.path.isfile("/opt/cesium/Cesium.js")
        base_url = "/cesium/" if has_local_cesium else "https://cesium.com/downloads/cesiumjs/releases/1.124/Build/Cesium/"
        html = _build_cesium_html(provider, self.settings.cesium_ion_token, cesium_base_url=base_url)
        outputs: list[CaptureOutput] = []

        handler_cls = type(
            "RendererHandler",
            (_QuietHandler,),
            {"cesium_dir": "/opt/cesium", "renderer_html": html.encode("utf-8")},
        )
        server = socketserver.ThreadingTCPServer(("127.0.0.1", 0), handler_cls)
        port = server.server_address[1]
        thread = threading.Thread(target=server.serve_forever, daemon=True)
        thread.start()

        try:
            with sync_playwright() as p:
                browser = p.chromium.launch(
                    headless=self.settings.playwright_headless,
                    args=[
                        "--no-sandbox",
                        "--disable-dev-shm-usage",
                        "--enable-webgl",
                        "--enable-unsafe-swiftshader",
                        "--ignore-gpu-blocklist",
                        "--use-gl=angle",
                        "--use-angle=swiftshader",
                    ],
                )
                try:
                    page = browser.new_page(viewport={"width": self.width, "height": self.height})
                    page.goto(f"http://127.0.0.1:{port}/renderer.html", wait_until="domcontentloaded")
                    page.wait_for_function("() => typeof window.__setPose === 'function'", timeout=self.load_timeout_ms)

                    for pose in poses:
                        page.evaluate(
                            "([lat, lon, alt, h, p, r]) => window.__setPose(lat, lon, alt, h, p, r)",
                            [pose.latitude, pose.longitude, pose.altitude, pose.heading, pose.pitch, pose.roll],
                        )
                        try:
                            page.wait_for_function("() => window.__tilesReady()", timeout=self.load_timeout_ms)
                        except Exception:
                            pass

                        page.wait_for_timeout(self.stabilize_ms)
                        img_bytes = page.screenshot(type="jpeg", quality=90)
                        output = CaptureOutput(image_bytes=img_bytes, pose=pose)
                        if on_capture is not None:
                            on_capture(output)
                        outputs.append(output)
                finally:
                    browser.close()
        finally:
            server.shutdown()
            server.server_close()

        return outputs
