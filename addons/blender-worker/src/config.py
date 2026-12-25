# SPDX-License-Identifier: LicenseRef-Proprietary
"""Blender worker configuration — environment-driven, validated at startup.

Mirrors ``addons/media-worker-py/src/config.py`` where it matters:
``WORKER_API_TOKEN`` (with ``WORKER_API_TOKEN_PREVIOUS`` for rotation),
``AUTH_MODE=strict`` (fail closed), ``SITE_TOKENS`` for multi-tenant, ``PORT``.
Adds Blender-specific env: ``BLENDER_BIN`` and ``ALLOWED_ROOT`` (path
confinement for inputs/outputs).
"""

from __future__ import annotations

from functools import lru_cache

from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings( BaseSettings ):
    """Process configuration read from the environment."""

    model_config = SettingsConfigDict( env_prefix="", case_sensitive=False, extra="ignore" )

    # ── Identity / networking ──────────────────────────────────────
    port: int = 3300
    service: str = "nvoos-blender-worker"

    # ── Auth (same contract as the Node worker, middleware/auth.js) ──
    worker_api_token: str = ""
    worker_api_token_previous: str = ""
    auth_mode: str = "lenient"
    site_tokens: str = ""
    site_tokens_previous: str = ""

    # ── Blender ────────────────────────────────────────────────────
    blender_bin: str = "blender"
    #: Directory boundary for every input/output path — the add-on rejects
    #: anything outside it before bpy sees it.
    allowed_root: str = "/tmp/nvoos-arch-3d"
    #: Default per-operation timeout (ms).
    request_timeout_ms: int = 120000
    max_json_body: str = "10mb"
    rate_limit: int = 60


@lru_cache
def get_settings() -> Settings:
    """Return the cached settings instance."""
    return Settings()


def reset_settings_cache() -> None:
    """Clear the settings cache (tests only)."""
    get_settings.cache_clear()
