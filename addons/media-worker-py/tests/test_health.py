# SPDX-License-Identifier: LicenseRef-Proprietary
"""Health route tests — public /api/health and auth-gated /api/health/full."""

from src.version import WORKER_VERSION


def test_health_is_public_and_minimal(client):
    r = client.get("/api/health")
    assert r.status_code == 200
    body = r.json()
    assert body["status"] == "ok"
    assert body["service"] == "nvoos-media-worker-py"
    assert body["version"] == WORKER_VERSION
    assert "uptime" in body
    # No auth-derived fields on the public payload.
    assert "site" not in body
    assert "capabilities" not in body


def test_health_full_requires_auth_when_strict(auth_client):
    r = auth_client.get("/api/health/full")
    assert r.status_code == 401


def test_health_full_accepts_valid_token(auth_client):
    r = auth_client.get("/api/health/full", headers={"X-Site-Token": "test-token-1234567890"})
    assert r.status_code == 200
    body = r.json()
    assert body["site"] == "default"
    assert body["capabilities"]["geometry"] is True
    # Capability flags reflect what is actually installed (importlib check),
    # not a hard-coded constant.
    assert set(body["capabilities"]) >= {"geometry", "crs", "barcode", "audio", "transcribe"}
    # transcribe is true when faster-whisper (the opt-in extra) is installed —
    # assert its type rather than a hard-coded value.
    assert isinstance(body["capabilities"]["transcribe"], bool)


def test_health_full_rejects_wrong_token(auth_client):
    r = auth_client.get("/api/health/full", headers={"X-Site-Token": "wrong-token"})
    assert r.status_code == 401


def test_health_full_lenient_without_token(client):
    r = client.get("/api/health/full")
    assert r.status_code == 200
    assert r.json()["site"] == "default"
