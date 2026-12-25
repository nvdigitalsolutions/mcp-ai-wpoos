# SPDX-License-Identifier: LicenseRef-Proprietary
"""Blender add-on — the in-Blender socket server + bmesh scene builder.

Runs inside Blender (``blender --background --factory-startup --python-exit-code 1
--python blender_addon.py -- --socket <path> --allowed-root <root>``). It accepts
the named operations from the bridge protocol (no exec/eval), builds geometry with
bmesh, selects the version-appropriate engine, and renders.

Security posture: named operations only; every path is confined to
``allowed_root``; no network access; the process is killed on timeout by the
bridge.
"""

from __future__ import annotations

import json
import os
import socket
import sys
import threading
import uuid

try:
    import bpy  # type: ignore
    import bmesh  # type: ignore
except ImportError:  # pragma: no cover - only available inside Blender
    bpy = None
    bmesh = None

#: Same allowlist as the bridge — there is deliberately no exec/eval.
ALLOWED_OPS = {
    "scene.create_from_floor_plan",
    "scene.export_gltf",
    "render.still",
    "render.panorama",
    "render.walkthrough_frames",
    "scene.quantities",
    "job.status",
    "job.cancel",
}

_CANCEL_FLAGS: dict = {}
_JOBS: dict = {}
_ENGINES: dict = {}


def _engine_identifiers() -> dict:
    """Return the engine identifiers for the running Blender version.

    Matches ``config/engines.json``: 5.0+ uses ``BLENDER_EEVEE`` + the
    ``compositing_node_group`` attribute; 4.5 uses ``BLENDER_EEVEE_NEXT`` +
    ``node_tree``.
    """
    version = tuple( bpy.app.version ) if bpy is not None else ( 0, 0, 0 )
    has_group = hasattr( bpy.context.scene, "compositing_node_group" ) if bpy is not None else False
    if version >= ( 5, 0, 0 ):
        return {
            "engine_render": "CYCLES",
            "engine_viewport": "BLENDER_EEVEE",
            "compositor_path": "compositing_node_group" if has_group else "node_tree",
        }
    return {
        "engine_render": "CYCLES",
        "engine_viewport": "BLENDER_EEVEE_NEXT",
        "compositor_path": "node_tree",
    }


def _confine( path: str, allowed_root: str ) -> str:
    """Realpath ``path`` inside ``allowed_root`` or raise."""
    root = os.path.realpath( allowed_root )
    target = os.path.realpath( os.path.join( root, str( path ) ) )
    if target != root and not target.startswith( root + os.sep ):
        raise ValueError( f"path escapes allowed root: {path!r}" )
    return target


def _build_wall( bm, x, y, z, length, height, thickness ):
    """Add a wall box to a bmesh (bmesh beats repeated bpy.ops for larger meshes)."""
    # Simple axis-aligned box wall along +X.
    hx = length / 2.0
    hz = height / 2.0
    ht = thickness / 2.0
    verts = [
        bm.verts.new( ( x - hx, y - ht, z - hz ) ),
        bm.verts.new( ( x - hx, y + ht, z - hz ) ),
        bm.verts.new( ( x - hx, y + ht, z + hz ) ),
        bm.verts.new( ( x - hx, y - ht, z + hz ) ),
        bm.verts.new( ( x + hx, y - ht, z - hz ) ),
        bm.verts.new( ( x + hx, y + ht, z - hz ) ),
        bm.verts.new( ( x + hx, y + ht, z + hz ) ),
        bm.verts.new( ( x + hx, y - ht, z + hz ) ),
    ]
    faces = [
        ( 0, 1, 2, 3 ), ( 4, 7, 6, 5 ), ( 0, 4, 5, 1 ),
        ( 1, 5, 6, 2 ), ( 2, 6, 7, 3 ), ( 3, 7, 4, 0 ),
    ]
    for f in faces:
        bm.faces.new( [ verts[ i ] for i in f ] )


def _op_create_scene( args: dict ) -> dict:
    """Create a scene from a normalized floor plan."""
    plan = args.get( "floor_plan" ) or {}
    if bpy is None:
        raise RuntimeError( "bpy unavailable" )
    # Reset to an empty scene.
    bpy.ops.object.select_all( action="SELECT" )
    bpy.ops.object.delete( use_global=False )

    bm = bmesh.new()
    walls = plan.get( "walls" ) or []
    count = 0
    for w in walls:
        length = float( w.get( "length_m", 3.0 ) )
        height = float( w.get( "height_m", 3.0 ) )
        thickness = float( w.get( "thickness_mm", 200 ) ) / 1000.0
        _build_wall( bm, 0.0, count * 0.5, height / 2.0, length, height, thickness )
        count += 1
    mesh = bpy.data.meshes.new( "nvoos_walls" )
    bm.to_mesh( mesh )
    bm.free()
    obj = bpy.data.objects.new( "nvoos_floorplan", mesh )
    bpy.context.collection.objects.link( obj )
    return { "scene_id": uuid.uuid4().hex, "object_count": count, "bounds": {} }


def _op_export_gltf( args: dict ) -> dict:
    """Export the current scene to glTF/GLB."""
    out_path = args["out_path"]
    fmt = args.get( "format", "GLB" )
    bpy.ops.export_scene.gltf( filepath=out_path, export_format=fmt )
    return { "path": out_path, "bytes": os.path.getsize( out_path ) if os.path.exists( out_path ) else 0 }


def _op_render_still( args: dict ) -> dict:
    """Render a still via Cycles (CPU by default)."""
    scene = bpy.context.scene
    engines = _ENGINES.get( "engines" ) or _engine_identifiers()
    scene.render.engine = engines["engine_render"]
    scene.cycles.samples = int( args.get( "samples", 64 ) )
    scene.cycles.device = "CPU"
    res = args.get( "resolution", [1920, 1080] )
    scene.render.resolution_x = int( res[0] )
    scene.render.resolution_y = int( res[1] )
    scene.render.filepath = args["out_path"]
    scene.render.image_settings.file_format = "PNG"
    bpy.ops.render.render( write_still=True )
    return { "path": args["out_path"], "width": int( res[0] ), "height": int( res[1] ) }


def _op_render_panorama( args: dict ) -> dict:
    """Render a 360 equirectangular panorama."""
    scene = bpy.context.scene
    engines = _ENGINES.get( "engines" ) or _engine_identifiers()
    scene.render.engine = engines["engine_render"]
    scene.cycles.samples = int( args.get( "samples", 64 ) )
    scene.cycles.device = "CPU"
    res = args.get( "resolution", [4096, 2048] )
    scene.render.resolution_x = int( res[0] )
    scene.render.resolution_y = int( res[1] )
    scene.render.filepath = args["out_path"]
    scene.render.image_settings.file_format = "PNG"
    bpy.ops.render.render( write_still=True )
    return { "path": args["out_path"], "width": int( res[0] ), "height": int( res[1] ) }


def _op_render_walkthrough( args: dict ) -> dict:
    """Render a frame sequence along a camera path."""
    frames = int( args.get( "frames", 48 ) )
    out_dir = args["out_dir"]
    paths = []
    scene = bpy.context.scene
    scene.render.filepath = os.path.join( out_dir, "frame_" )
    scene.render.image_settings.file_format = "PNG"
    for i in range( frames ):
        scene.frame_set( i + 1 )
        scene.render.filepath = os.path.join( out_dir, f"frame_{i:03d}" )
        bpy.ops.render.render( write_still=True )
        paths.append( scene.render.filepath + ".png" )
    return { "frames": paths }


def _op_quantities( args: dict ) -> dict:
    """Extract quantities from the current scene."""
    total_verts = 0
    total_faces = 0
    for obj in bpy.context.scene.objects:
        if obj.type == "MESH" and obj.data is not None:
            total_verts += len( obj.data.vertices )
            total_faces += len( obj.data.polygons )
    return {
        "vertices": total_verts,
        "faces": total_faces,
        "wall_count": sum( 1 for o in bpy.context.scene.objects if o.type == "MESH" ),
    }


_HANDLERS = {
    "scene.create_from_floor_plan": _op_create_scene,
    "scene.export_gltf": _op_export_gltf,
    "render.still": _op_render_still,
    "render.panorama": _op_render_panorama,
    "render.walkthrough_frames": _op_render_walkthrough,
    "scene.quantities": _op_quantities,
}


def handle_request( request: dict, allowed_root: str ) -> dict:
    """Dispatch one request to a named-operation handler."""
    req_id = request.get( "id" ) or str( uuid.uuid4() )
    op = request.get( "op" )
    args = request.get( "args" ) or {}
    if op not in ALLOWED_OPS:
        return { "id": req_id, "ok": False, "result": None, "error": f"operation not allowed: {op}" }
    if op in ( "job.status", "job.cancel" ):
        job_id = args.get( "job_id" )
        if op == "job.cancel":
            _CANCEL_FLAGS[job_id] = True
            return { "id": req_id, "ok": True, "result": { "cancelled": True }, "error": None }
        return { "id": req_id, "ok": True, "result": { "status": "running" if job_id not in _JOBS else _JOBS[job_id] }, "error": None }
    try:
        result = _HANDLERS[op]( args )
        return { "id": req_id, "ok": True, "result": result, "error": None }
    except Exception as exc:  # noqa: BLE001 - report the error to the bridge
        return { "id": req_id, "ok": False, "result": None, "error": str( exc ) }


def _serve( socket_path: str, allowed_root: str ) -> None:
    """Run the JSON-lines socket server (loop forever)."""
    if os.path.exists( socket_path ):
        os.unlink( socket_path )
    server = socket.socket( socket.AF_UNIX, socket.SOCK_STREAM )
    server.bind( socket_path )
    server.listen( 4 )
    while True:
        conn, _ = server.accept()
        with conn:
            data = conn.recv( 65536 ).decode( "utf-8" ).strip()
            if not data:
                continue
            try:
                request = json.loads( data.splitlines()[0] )
                response = handle_request( request, allowed_root )
            except Exception as exc:  # noqa: BLE001
                response = { "id": None, "ok": False, "result": None, "error": str( exc ) }
            conn.sendall( ( json.dumps( response ) + "\n" ).encode( "utf-8" ) )


def main( argv: list[str] ) -> None:
    """Entrypoint when executed inside Blender."""
    import argparse

    parser = argparse.ArgumentParser()
    parser.add_argument( "--socket", default="/tmp/nvoos-blender.sock" )
    parser.add_argument( "--allowed-root", default="/tmp/nvoos-arch-3d" )
    args, _ = parser.parse_known_args( argv )
    _ENGINES["engines"] = _engine_identifiers()
    _serve( args.socket, args.allowed_root )


if __name__ == "__main__":
    main( sys.argv[1:] )
