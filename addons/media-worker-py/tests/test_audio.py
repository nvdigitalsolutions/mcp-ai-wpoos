# SPDX-License-Identifier: LicenseRef-Proprietary
"""Audio route tests — a generated sine wave is the deterministic oracle."""

import base64
import io

import numpy as np
import soundfile as sf


def _sine_wav( seconds: float = 2.0, sr: int = 22050, freq: float = 440.0 ) -> bytes:
    """Generate a mono sine wave WAV in memory."""
    t = np.linspace( 0, seconds, int( sr * seconds ), endpoint=False )
    samples = ( 0.5 * np.sin( 2 * np.pi * freq * t ) ).astype( np.float32 )
    buf = io.BytesIO()
    sf.write( buf, samples, sr, format="WAV" )
    return buf.getvalue()


def test_analyze_sine_wave(client):
    wav = _sine_wav()
    r = client.post(
        "/api/py/audio/analyze",
        files={"file": ("tone.wav", wav, "audio/wav")},
    )
    assert r.status_code == 200
    body = r.json()
    assert body["success"] is True
    assert body["sample_rate"] == 22050
    assert body["duration_seconds"] == 2.0
    assert body["channels"] == 1
    # A 440 Hz pure tone: spectral centroid should sit near 440 Hz.
    assert 300 < body["spectral_centroid_mean"] < 700


def test_analyze_nonexistent_audio_is_400(client):
    r = client.post(
        "/api/py/audio/analyze",
        files={"file": ("bad.wav", b"not audio", "audio/wav")},
    )
    assert r.status_code == 400
    assert r.json()["detail"]["success"] is False


def test_analyze_missing_input_is_400(client):
    r = client.post("/api/py/audio/analyze", json={})
    assert r.status_code == 400


def test_metadata_reads_wav_format(client):
    wav = _sine_wav()
    r = client.post(
        "/api/py/audio/metadata",
        files={"file": ("tone.wav", wav, "audio/wav")},
    )
    assert r.status_code == 200
    body = r.json()
    assert body["success"] is True
    assert body["duration_seconds"] == 2.0


def test_metadata_invalid_is_400(client):
    r = client.post(
        "/api/py/audio/metadata",
        files={"file": ("bad.bin", b"not audio", "application/octet-stream")},
    )
    assert r.status_code in (400, 422)


def test_audio_requires_auth_when_strict(auth_client):
    wav = _sine_wav()
    r = auth_client.post(
        "/api/py/audio/analyze",
        files={"file": ("tone.wav", wav, "audio/wav")},
    )
    assert r.status_code == 401
