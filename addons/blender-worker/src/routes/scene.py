# SPDX-License-Identifier: LicenseRef-Proprietary
"""Scene routes — create a scene from a normalized floor plan, export glTF,
extract quantities. All forward to the Blender add-on over the socket."""

from __future__ import annotations

from fastapi import APIRouter, Depends, HTTPException, Request

from ..auth import AuthResult
from ..blender_client import BlenderClient, PathOutsideRoot, ALLOWED_OPS
from ..config import get_settings
from .health import require_auth

router = APIRouter( tags=[ "scene" ] )


def _client() -> BlenderClient:
    settings = get_settings()
    return BlenderClient( socket_path=getattr( settings, "socket_path", "/tmp/nvoos-blender.sock" ), allowed_root=settings.allowed_root )


@router.post( "/api/blender/scene" )
async def create_scene( request: Request, auth: AuthResult = Depends( require_auth ) ) -> dict:
    """Create a Blender scene from a normalized floor plan."""
    body = await request.json()
    floor_plan = body.get( "floor_plan" ) if isinstance( body, dict ) else None
    if not isinstance( floor_plan, dict ):
        raise HTTPException( status_code=400, detail="floor_plan object is required" )
    try:
        result = _client().send( "scene.create_from_floor_plan", { "floor_plan": floor_plan } )
    except PathOutsideRoot as exc:
        raise HTTPException( status_code=400, detail=str( exc ) ) from exc
    except ( ValueError, RuntimeError ) as exc:
        raise HTTPException( status_code=400, detail=str( exc ) ) from exc
    return { "success": True, "operation": "scene.create_from_floor_plan", "result": result }


@router.post( "/api/blender/export" )
async def export_gltf( request: Request, auth: AuthResult = Depends( require_auth ) ) -> dict:
    """Export the current scene to glTF/GLB."""
    body = await request.json()
    out_path = body.get( "out_path" ) if isinstance( body, dict ) else None
    if not out_path:
        raise HTTPException( status_code=400, detail="out_path is required" )
    fmt = ( body.get( "format" ) or "GLB" ) if isinstance( body, dict ) else "GLB"
    try:
        result = _client().send( "scene.export_gltf", { "out_path": out_path, "format": fmt } )
    except PathOutsideRoot as exc:
        raise HTTPException( status_code=400, detail=str( exc ) ) from exc
    except ( ValueError, RuntimeError ) as exc:
        raise HTTPException( status_code=400, detail=str( exc ) ) from exc
    return { "success": True, "operation": "scene.export_gltf", "result": result }


@router.post( "/api/blender/quantities" )
async def scene_quantities( request: Request, auth: AuthResult = Depends( require_auth ) ) -> dict:
    """Extract material take-off / BOM quantities from the current scene."""
    try:
        result = _client().send( "scene.quantities", {} )
    except ( ValueError, RuntimeError ) as exc:
        raise HTTPException( status_code=400, detail=str( exc ) ) from exc
    return { "success": True, "operation": "scene.quantities", "result": result }
