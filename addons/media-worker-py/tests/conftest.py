# SPDX-License-Identifier: LicenseRef-Proprietary
"""Shared pytest fixtures."""

import pytest
from fastapi.testclient import TestClient

from src.main import app
from src.config import reset_settings_cache


@pytest.fixture
def client(monkeypatch):
    """A TestClient with auth in lenient local-dev mode (no token set)."""
    monkeypatch.setenv("WORKER_API_TOKEN", "")
    monkeypatch.setenv("AUTH_MODE", "lenient")
    monkeypatch.delenv("SITE_TOKENS", raising=False)
    reset_settings_cache()
    with TestClient(app) as c:
        yield c
    reset_settings_cache()


@pytest.fixture
def auth_client(monkeypatch):
    """A TestClient with a strict single-tenant token configured."""
    monkeypatch.setenv("WORKER_API_TOKEN", "test-token-1234567890")
    monkeypatch.setenv("AUTH_MODE", "strict")
    monkeypatch.delenv("SITE_TOKENS", raising=False)
    reset_settings_cache()
    with TestClient(app) as c:
        yield c
    reset_settings_cache()
