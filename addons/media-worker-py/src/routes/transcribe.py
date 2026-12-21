# SPDX-License-Identifier: LicenseRef-Proprietary
"""Speech-to-text — the G-7 family (faster-whisper), an **opt-in** tier.

This is the one capability that needs a model. The tier is deliberately
opt-in (``uv sync --extra transcribe``) and degrades cleanly:

* ``faster_whisper`` not installed              -> 503 capability_unavailable
* model weights not available / download fails -> 503 capability_unavailable

That is the same fail-soft contract the Node worker uses for a missing binary
(``utils/capabilities.js`` -> ``503 capability_unavailable`` -> the plugin's
local fallback runs unchanged).

Weights are **never baked into the image**: the image is already ~1 GB with
librosa, and a Whisper model adds 75 MB–1.5 GB. They are fetched on first use
into ``$HF_HOME`` (default ``~/.cache/huggingface``), the same convention the
``nvoos-dictate`` app uses for its model registry.
"""

from __future__ import annotations

import base64
import io

from fastapi import APIRouter, Depends, HTTPException, Request

from .health import require_auth

router = APIRouter( prefix="/api/py", tags=[ "transcribe" ], dependencies=[ Depends( require_auth ) ] )

MAX_AUDIO_BYTES = 50 * 1024 * 1024

#: Default model — small.en balances accuracy and footprint (~460 MB). Override
#: per request with ``model`` (tiny.en / base.en / small.en / large-v3 / …).
DEFAULT_MODEL = "small.en"


def _unavailable( reason: str ) -> HTTPException:
    return HTTPException( status_code=503, detail={ "success": False, "error": "capability_unavailable", "reason": reason } )


async def _parse_request( request: Request ) -> tuple[bytes, dict]:
    """Return the audio bytes and any model/language options.

    Accepts a multipart ``file`` upload (the plugin's OCR contract) or a JSON
    body ``{ "audio_base64": "...", "model": "...", "language": "en" }``.
    """
    content_type = request.headers.get( "content-type", "" )
    options: dict = {}

    if "multipart/form-data" in content_type:
        form = await request.form()
        upload = form.get( "file" )
        if upload is None:
            raise HTTPException( status_code=400, detail={ "success": False, "error": "Missing file upload" } )
        raw = await upload.read()
        for key in ( "model", "language" ):
            value = form.get( key )
            if isinstance( value, str ) and value:
                options[ key ] = value
    else:
        try:
            body = await request.json()
        except Exception as exc:  # noqa: BLE001
            raise HTTPException( status_code=400, detail={ "success": False, "error": "Invalid JSON body" } ) from exc
        encoded = ( body or {} ).get( "audio_base64" )
        if not isinstance( encoded, str ) or not encoded:
            raise HTTPException( status_code=400, detail={ "success": False, "error": "Missing audio_base64 or file upload" } )
        try:
            raw = base64.b64decode( encoded, validate=True )
        except Exception as exc:  # noqa: BLE001
            raise HTTPException( status_code=400, detail={ "success": False, "error": f"Invalid base64: {exc}" } ) from exc
        for key in ( "model", "language" ):
            value = ( body or {} ).get( key )
            if isinstance( value, str ) and value:
                options[ key ] = value

    if len( raw ) > MAX_AUDIO_BYTES:
        raise HTTPException( status_code=413, detail={ "success": False, "error": "Audio too large" } )
    return raw, options


def _transcribe_bytes( raw: bytes, model_name: str, language: str | None ) -> dict:
    """Decode audio and transcribe with faster-whisper (blocking)."""
    try:
        from faster_whisper import WhisperModel
    except ImportError as exc:
        raise _unavailable( "faster_whisper not installed (install the 'transcribe' extra)" ) from exc

    try:
        import numpy as np
        import soundfile as sf
    except ImportError as exc:  # pragma: no cover
        raise _unavailable( f"audio decode deps missing: {exc}" ) from exc

    try:
        data, sr = sf.read( io.BytesIO( raw ), always_2d=False )
    except Exception as exc:  # noqa: BLE001
        raise HTTPException( status_code=400, detail={ "success": False, "error": f"Invalid audio: {exc}" } ) from exc

    mono = data if data.ndim == 1 else data.mean( axis=1 )
    mono = np.asarray( mono, dtype=np.float32 )
    if mono.size == 0:
        raise HTTPException( status_code=422, detail={ "success": False, "error": "Audio is empty" } )

    try:
        model = WhisperModel( model_name, device="cpu", compute_type="int8" )
    except Exception as exc:  # noqa: BLE001 — model download/load failure
        raise _unavailable( f"model '{model_name}' unavailable: {exc}" ) from exc

    segments, info = model.transcribe( mono, language=language or None )
    out_segments = []
    text_parts = []
    for segment in segments:
        out_segments.append( {
            "start": round( float( segment.start ), 2 ),
            "end": round( float( segment.end ), 2 ),
            "text": segment.text,
        } )
        text_parts.append( segment.text )

    return {
        "success": True,
        "model": model_name,
        "language": info.language,
        "language_probability": round( float( info.language_probability ), 3 ),
        "duration_seconds": round( float( info.duration ), 2 ),
        "text": "".join( text_parts ).strip(),
        "segments": out_segments,
    }


@router.post( "/transcribe" )
async def transcribe( request: Request ) -> dict:
    """Transcribe speech audio to text (faster-whisper, CPU int8)."""
    raw, options = await _parse_request( request )

    model = options.get( "model" )
    language = options.get( "language" )
    model_name = ( model or DEFAULT_MODEL ).strip() or DEFAULT_MODEL

    # The model id is free text (tiny.en, small.en, large-v3, …) — passed to
    # WhisperModel directly, no shell involved.
    return _transcribe_bytes( raw, model_name, language )
