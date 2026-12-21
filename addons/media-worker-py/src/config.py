# SPDX-License-Identifier: LicenseRef-Proprietary
"""Worker configuration — environment-driven, validated at startup.

Mirrors the Node media worker's env contract where it matters:
``WORKER_API_TOKEN`` (with ``WORKER_API_TOKEN_PREVIOUS`` for the two-step
rotation), ``AUTH_MODE=strict`` (fail closed when no token is configured),
``SITE_TOKENS`` for multi-tenant mode, ``PORT``.

Pydantic Settings gives type-safe validation and fails fast on a malformed
value at startup rather than at the first request.
"""

from __future__ import annotations

from functools import lru_cache

from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    """Process configuration read from the environment."""

    model_config = SettingsConfigDict( env_prefix="", case_sensitive=False, extra="ignore" )

    # ── Identity / networking ──────────────────────────────────────
    port: int = 3200
    service: str = "nvoos-media-worker-py"

    # ── Auth (same contract as the Node worker, middleware/auth.js) ──
    worker_api_token: str = ""
    worker_api_token_previous: str = ""
    #: "strict" fails closed when no token is configured; "lenient" is the
    #: local-development default (a token configured always enforces strict).
    auth_mode: str = "lenient"
    #: Multi-tenant: JSON object of site slug -> token (always fail-closed).
    site_tokens: str = ""
    site_tokens_previous: str = ""

    # ── Runtime limits ────────────────────────────────────────────
    request_timeout_ms: int = 60000
    max_json_body: str = "10mb"
    rate_limit_py: int = 120


@lru_cache
def get_settings() -> Settings:
    """Return the cached settings instance."""
    return Settings()


def reset_settings_cache() -> None:
    """Clear the settings cache (tests only)."""
    get_settings.cache_clear()
