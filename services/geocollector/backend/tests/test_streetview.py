import pytest

from app.core.config import Settings
from app.rendering_engine.providers import resolve_provider


def test_google_street_view_requires_api_key():
    empty_settings = Settings(google_maps_api_key="")
    with pytest.raises(RuntimeError, match="requires API credentials"):
        resolve_provider("google_street_view", empty_settings)


def test_google_street_view_resolves_when_key_present():
    configured_settings = Settings(google_maps_api_key="test-placeholder-key")
    cfg = resolve_provider("google_street_view", configured_settings)
    assert cfg.id == "google_street_view"
    assert cfg.imagery_type == "street_view"
    assert cfg.configured is True
