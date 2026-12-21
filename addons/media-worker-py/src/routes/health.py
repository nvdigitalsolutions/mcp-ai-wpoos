# SPDX-License-Identifier: LicenseRef-Proprietary
"""Health routes — mirror the Node worker's ``/api/health`` + ``/api/health/full``.

``/api/health`` is public and minimal (no auth); ``/api/health/full`` is
behind the ``X-Site-Token`` gate and reports the capability matrix, so the
plugin's availability probe and the operator's diagnostics see the same shape
they already parse from the Node worker.
"""

from __future__ import annotations

import time

from fastapi import APIRouter, Depends, Request

from ..auth import AuthResult, check_auth
from ..config import get_settings
from ..version import SERVICE_NAME, WORKER_VERSION

router = APIRouter( tags=[ "health" ] )

_STARTED_AT = time.time()


def require_auth( request: Request ) -> AuthResult:
    """Dependency: authenticate ``X-Site-Token`` on protected routes."""
    settings = get_settings()
    result = check_auth( settings, request.headers.get( "x-site-token" ) )
    if not result.ok:
        # A 401 from a dependency is raised as an exception handled in main.py.
        from fastapi import HTTPException

        raise HTTPException( status_code=result.status, detail=result.error )
    return result


def _capabilities() -> dict[str, bool]:
    """Tier-1 capability matrix (the families this worker owns)."""
    import importlib.util

    def _has( package: str ) -> bool:
        return importlib.util.find_spec( package ) is not None

    return {
        "geometry": True,
        "crs": _has( "pyproj" ),
        "barcode": _has( "zxingcpp" ),
        "audio": _has( "librosa" ),
        "transcribe": _has( "faster_whisper" ),
    }


@router.get( "/api/health" )
def health() -> dict:
    """Public minimal health payload (no auth)."""
    return {
        "status": "ok",
        "service": SERVICE_NAME,
        "version": WORKER_VERSION,
        "uptime": round( time.time() - _STARTED_AT, 3 ),
    }


@router.get( "/api/health/full" )
def health_full( auth: AuthResult = Depends( require_auth ) ) -> dict:
    """Authenticated capability matrix."""
    return {
        "status": "ok",
        "service": SERVICE_NAME,
        "version": WORKER_VERSION,
        "uptime": round( time.time() - _STARTED_AT, 3 ),
        "site": auth.site,
        "capabilities": _capabilities(),
    }
