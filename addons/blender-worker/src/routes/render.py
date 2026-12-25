# SPDX-License-Identifier: LicenseRef-Proprietary
"""Render routes — still, 360 panorama, walkthrough frames, job status/cancel.

All forward named operations to the Blender add-on over the socket; the
add-on builds geometry with bmesh, selects the version-appropriate engine
(``config/engines.json``) and renders headless."""

from __future__ import annotations

from fastapi import APIRouter, Depends, HTTPException, Request

from ..auth import AuthResult
from ..blender_client import BlenderClient, PathOutsideRoot
from ..config import get_settings
from .health import require_auth

router = APIRouter( tags=[ "render" ] )


def _client() -> BlenderClient:
    settings = get_settings()
    return BlenderClient( socket_path=getattr( settings, "socket_path", "/tmp/nvoos-blender.sock" ), allowed_root=settings.allowed_root )


@router.post( "/api/blender/render/still" )
async def render_still( request: Request, auth: AuthResult = Depends( require_auth ) ) -> dict:
    """Render a still (exterior / interior / axonometric) via Cycles."""
    body = await request.json()
    if not isinstance( body, dict ) or not body.get( "out_path" ):
        raise HTTPException( status_code=400, detail="out_path is required" )
    args = {
        "out_path": body.get( "out_path" ),
        "camera": body.get( "camera" ),
        "samples": body.get( "samples", 64 ),
        "resolution": body.get( "resolution", [1920, 1080] ),
    }
    try:
        result = _client().send( "render.still", args )
    except PathOutsideRoot as exc:
        raise HTTPException( status_code=400, detail=str( exc ) ) from exc
    except ( ValueError, RuntimeError ) as exc:
        raise HTTPException( status_code=400, detail=str( exc ) ) from exc
    return { "success": True, "operation": "render.still", "result": result }


@router.post( "/api/blender/render/panorama" )
async def render_panorama( request: Request, auth: AuthResult = Depends( require_auth ) ) -> dict:
    """Render a 360-degree equirectangular panorama (2:1)."""
    body = await request.json()
    if not isinstance( body, dict ) or not body.get( "out_path" ):
        raise HTTPException( status_code=400, detail="out_path is required" )
    resolution = body.get( "resolution", [4096, 2048] )
    try:
        width = int( resolution[0] )
        height = int( resolution[1] )
    except ( TypeError, ValueError, IndexError ) as exc:
        raise HTTPException( status_code=400, detail="resolution must be [width, height]" ) from exc
    if height <= 0 or abs( width - 2 * height ) > 0:
        raise HTTPException( status_code=400, detail="panorama resolution must be 2:1 (e.g. 4096x2048)" )
    if width > 8192:
        raise HTTPException( status_code=400, detail="panorama width capped at 8192" )
    args = { "out_path": body.get( "out_path" ), "resolution": [width, height], "samples": body.get( "samples", 64 ) }
    try:
        result = _client().send( "render.panorama", args )
    except PathOutsideRoot as exc:
        raise HTTPException( status_code=400, detail=str( exc ) ) from exc
    except ( ValueError, RuntimeError ) as exc:
        raise HTTPException( status_code=400, detail=str( exc ) ) from exc
    return { "success": True, "operation": "render.panorama", "result": result }


@router.post( "/api/blender/render/walkthrough" )
async def render_walkthrough( request: Request, auth: AuthResult = Depends( require_auth ) ) -> dict:
    """Render a walkthrough frame sequence along a camera path."""
    body = await request.json()
    if not isinstance( body, dict ) or not body.get( "out_dir" ):
        raise HTTPException( status_code=400, detail="out_dir is required" )
    args = {
        "out_dir": body.get( "out_dir" ),
        "camera_path": body.get( "camera_path", [] ),
        "frames": body.get( "frames", 48 ),
        "resolution": body.get( "resolution", [1280, 720] ),
    }
    try:
        result = _client().send( "render.walkthrough_frames", args )
    except PathOutsideRoot as exc:
        raise HTTPException( status_code=400, detail=str( exc ) ) from exc
    except ( ValueError, RuntimeError ) as exc:
        raise HTTPException( status_code=400, detail=str( exc ) ) from exc
    return { "success": True, "operation": "render.walkthrough_frames", "result": result }


@router.get( "/api/blender/job/{job_id}" )
def job_status( job_id: str, auth: AuthResult = Depends( require_auth ) ) -> dict:
    """Job status."""
    try:
        result = _client().send( "job.status", { "job_id": job_id } )
    except ( ValueError, RuntimeError ) as exc:
        raise HTTPException( status_code=400, detail=str( exc ) ) from exc
    return { "success": True, "operation": "job.status", "result": result }


@router.post( "/api/blender/job/{job_id}/cancel" )
def job_cancel( job_id: str, auth: AuthResult = Depends( require_auth ) ) -> dict:
    """Cancel a running job."""
    try:
        result = _client().send( "job.cancel", { "job_id": job_id } )
    except ( ValueError, RuntimeError ) as exc:
        raise HTTPException( status_code=400, detail=str( exc ) ) from exc
    return { "success": True, "operation": "job.cancel", "result": result }
