# SPDX-License-Identifier: LicenseRef-Proprietary
"""Transcription route tests — opt-in tier, fail-soft contract.

The tier needs `faster-whisper` and a model. These tests cover:

* the 503 degrade contract when the dependency is missing;
* input validation (missing/bad audio);
* a real transcribe on a short silence when the model is available (skipped
  otherwise), proving the route wiring end-to-end.
"""

import base64
import io

import numpy as np
import pytest
import soundfile as sf


def _wav( seconds: float = 0.5, sr: int = 16000 ) -> bytes:
    """A short mono WAV — silence, enough to exercise the pipeline."""
    samples = np.zeros( int( sr * seconds ), dtype=np.float32 )
    buf = io.BytesIO()
    sf.write( buf, samples, sr, format="WAV" )
    return buf.getvalue()


def test_transcribe_missing_input_is_400(client):
    r = client.post( "/api/py/transcribe", json={} )
    assert r.status_code == 400
    assert r.json()["detail"]["success"] is False


def test_transcribe_invalid_audio_is_400(client):
    """Invalid audio is 400 when the transcribe extra is installed.

    Without faster-whisper (the default install — the extra is opt-in) the
    route answers 503 capability_unavailable before decoding, so the
    invalid-audio check never runs. Accept either.
    """
    import importlib.util

    r = client.post(
        "/api/py/transcribe",
        files={"file": ("bad.wav", b"not audio", "audio/wav")},
    )
    expected = 400 if importlib.util.find_spec("faster_whisper") else 503
    assert r.status_code == expected


def test_transcribe_degrades_to_503_when_dependency_missing(client, monkeypatch):
    """Simulate faster_whisper absent and assert the 503 contract."""
    from src.routes import transcribe as transcribe_mod

    def _boom( raw, model, language ):
        raise transcribe_mod._unavailable( "faster_whisper not installed" )

    monkeypatch.setattr( transcribe_mod, "_transcribe_bytes", _boom )
    r = client.post(
        "/api/py/transcribe",
        files={"file": ("a.wav", _wav(), "audio/wav")},
    )
    assert r.status_code == 503
    assert r.json()["detail"]["error"] == "capability_unavailable"


def test_transcribe_requires_auth_when_strict(auth_client):
    r = auth_client.post(
        "/api/py/transcribe",
        files={"file": ("a.wav", _wav(), "audio/wav")},
    )
    assert r.status_code == 401


@pytest.mark.skipif(
    __import__("importlib").util.find_spec("faster_whisper") is None,
    reason="faster-whisper (transcribe extra) not installed",
)
def test_transcribe_silence_on_cpu(client):
    """Real transcribe of a short silence — proves the wiring (no speech)."""
    r = client.post(
        "/api/py/transcribe",
        files={"file": ("silence.wav", _wav(), "audio/wav")},
    )
    # 200 with an empty/blank transcript, or 503 if the model can't load.
    assert r.status_code in ( 200, 503 )
    if r.status_code == 200:
        body = r.json()
        assert body["success"] is True
        assert "segments" in body
        assert "duration_seconds" in body
