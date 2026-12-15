from abc import ABC, abstractmethod
from dataclasses import dataclass

from app.core.config import Settings, get_settings


@dataclass(frozen=True)
class ProviderConfig:
    id: str
    name: str
    requires_key: bool
    configured: bool
    imagery_type: str
    tile_url: str | None = None
    attribution: str = ""


class GeoProvider(ABC):
    @abstractmethod
    def config(self) -> ProviderConfig: ...


class CesiumOSMProvider(GeoProvider):
    """Authorized open imagery provider (OpenStreetMap / Esri World Imagery via CesiumJS)."""

    def config(self) -> ProviderConfig:
        return ProviderConfig(
            id="cesium_osm",
            name="OpenStreetMap / Esri World Imagery (CesiumJS)",
            requires_key=False,
            configured=True,
            imagery_type="osm_imagery",
            tile_url="https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}",
            attribution="Esri, Maxar, Earthstar Geographics, OpenStreetMap contributors",
        )


class Google3DTilesProvider(GeoProvider):
    """Optional Google Photorealistic 3D Tiles adapter (requires GOOGLE_MAPS_API_KEY and ToS compliance)."""

    def __init__(self, settings: Settings | None = None) -> None:
        self.settings = settings or get_settings()

    def config(self) -> ProviderConfig:
        key = self.settings.google_maps_api_key.strip()
        return ProviderConfig(
            id="google_3d_tiles",
            name="Google Photorealistic 3D Tiles",
            requires_key=True,
            configured=bool(key),
            imagery_type="google_3d_tiles",
            tile_url=(
                f"https://tile.googleapis.com/v1/3dtiles/root.json?key={key}"
                if key
                else None
            ),
            attribution="Google",
        )


def resolve_provider(provider_id: str, settings: Settings | None = None) -> ProviderConfig:
    registry: dict[str, GeoProvider] = {
        "cesium_osm": CesiumOSMProvider(),
        "google_3d_tiles": Google3DTilesProvider(settings),
    }
    if provider_id not in registry:
        raise ValueError(f"Unknown geo provider: {provider_id}")
    cfg = registry[provider_id].config()
    if cfg.requires_key and not cfg.configured:
        raise RuntimeError(f"Provider '{provider_id}' requires API credentials that are not configured.")
    return cfg
