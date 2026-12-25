# SPDX-License-Identifier: LicenseRef-Proprietary
"""Health routes — mirror the Node media worker / media-worker-py shape."""

from __future__ import annotations

import time

from fastapi import APIRouter, Depends, HTTPException, Request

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
        raise HTTPException( status_code=result.status, detail=result.error )
    return result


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
    """Authenticated capability matrix (Blender availability reported)."""
    import shutil

    settings = get_settings()
    return {
        "status": "ok",
        "service": SERVICE_NAME,
        "version": WORKER_VERSION,
        "uptime": round( time.time() - _STARTED_AT, 3 ),
        "site": auth.site,
        "capabilities": {
            "blender": shutil.which( settings.blender_bin ) is not None,
            "phase_3d": True,
        },
        "blender_bin": settings.blender_bin,
        "allowed_root": settings.allowed_root,
    }
