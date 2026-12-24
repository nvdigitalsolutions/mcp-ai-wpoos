# SPDX-License-Identifier: LicenseRef-Proprietary
"""Audio analysis + metadata — the G-5 and G-6 families.

Two capabilities with no Node equivalent:

* ``POST /api/py/audio/analyze`` — tempo, beats, onset count, spectral
  centroid (librosa + soundfile). Real signal analysis, not an ffmpeg wrapper.
* ``POST /api/py/audio/metadata`` — ID3/format tags (mutagen).

Input is a multipart ``file`` upload or a JSON ``audio_base64`` string, mirroring
the barcode route. The file is read from memory and never written to disk.
"""

from __future__ import annotations

import base64
import io

from fastapi import APIRouter, Depends, HTTPException, Request

from .health import require_auth

router = APIRouter( prefix="/api/py/audio", tags=[ "audio" ], dependencies=[ Depends( require_auth ) ] )

MAX_AUDIO_BYTES = 50 * 1024 * 1024


async def _read_upload( request: Request ) -> bytes:
    """Read audio bytes from a multipart ``file`` or JSON ``audio_base64``."""
    content_type = request.headers.get( "content-type", "" )
    if "multipart/form-data" in content_type:
        form = await request.form()
        upload = form.get( "file" )
        if upload is None:
            raise HTTPException( status_code=400, detail={ "success": False, "error": "Missing file upload" } )
        raw = await upload.read()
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

    if len( raw ) > MAX_AUDIO_BYTES:
        raise HTTPException( status_code=413, detail={ "success": False, "error": "Audio too large" } )
    return raw


@router.post( "/analyze" )
async def analyze( request: Request ) -> dict:
    """Analyse audio: tempo, beat count, onset count, spectral centroid."""
    raw = await _read_upload( request )
    try:
        import librosa
        import numpy as np
        import soundfile as sf
    except ImportError:  # pragma: no cover
        raise HTTPException( status_code=503, detail={ "success": False, "error": "audio_analysis_unavailable" } )

    try:
        # soundfile reads from a BytesIO; librosa resamples to mono.
        data, sr = sf.read( io.BytesIO( raw ), always_2d=False )
    except Exception as exc:  # noqa: BLE001
        raise HTTPException( status_code=400, detail={ "success": False, "error": f"Invalid audio: {exc}" } ) from exc

    mono = data if data.ndim == 1 else data.mean( axis=1 )
    mono = np.asarray( mono, dtype=np.float32 )
    if mono.size == 0:
        raise HTTPException( status_code=422, detail={ "success": False, "error": "Audio is empty" } )

    tempo, beats = librosa.beat.beat_track( y=mono, sr=sr )
    onset_env = librosa.onset.onset_strength( y=mono, sr=sr )
    onsets = librosa.onset.onset_detect( onset_envelope=onset_env, sr=sr )
    centroid = librosa.feature.spectral_centroid( y=mono, sr=sr )

    # librosa returns tempo as an ndarray even for mono; take the scalar.
    tempo_value = float( np.asarray( tempo ).reshape( -1 )[ 0 ] )
    return {
        "success": True,
        "sample_rate": int( sr ),
        "duration_seconds": round( float( mono.size ) / float( sr ), 3 ),
        "channels": 1 if data.ndim == 1 else int( data.shape[ 1 ] ),
        "tempo": round( tempo_value, 2 ),
        "beat_count": int( len( beats ) ),
        "onset_count": int( len( onsets ) ),
        "spectral_centroid_mean": round( float( np.mean( centroid ) ), 2 ),
    }


@router.post( "/metadata" )
async def metadata( request: Request ) -> dict:
    """Read audio metadata tags (ID3, MP4, FLAC, …)."""
    raw = await _read_upload( request )
    try:
        from mutagen import File as MutagenFile
        from mutagen._util import MutagenError
    except ImportError:  # pragma: no cover
        raise HTTPException( status_code=503, detail={ "success": False, "error": "audio_metadata_unavailable" } )

    try:
        audio = MutagenFile( io.BytesIO( raw ) )
    except ( MutagenError, Exception ) as exc:  # noqa: BLE001
        raise HTTPException( status_code=400, detail={ "success": False, "error": f"Invalid audio: {exc}" } ) from exc

    if audio is None:
        raise HTTPException( status_code=422, detail={ "success": False, "error": "Unrecognised audio format" } )

    tags: dict[str, str | list[str]] = {}
    if audio.tags:
        for key in audio.tags.keys():
            try:
                value = audio.tags[ key ]
                tags[ str( key ) ] = str( value )
            except Exception:  # noqa: BLE001 — a single unreadable tag must not fail the route.
                continue

    return {
        "success": True,
        "format": type( audio ).__name__,
        "duration_seconds": round( float( audio.info.length ), 3 ) if getattr( audio, "info", None ) else None,
        "tags": tags,
    }
