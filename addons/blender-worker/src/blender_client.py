# SPDX-License-Identifier: LicenseRef-Proprietary
"""Blender bridge client — socket client + path confinement + version matrix.

The bridge talks to the Blender add-on over a single JSON-lines socket. This
module owns:

* **Path confinement** — every input/output path must resolve inside
  ``ALLOWED_ROOT`` (realpath, symlink-safe) before it is sent to the add-on.
* **Version detection** — reads ``config/engines.json`` and selects the right
  engine identifiers + compositor attribute for the reported Blender version.
* **The socket round-trip** — sends ``{id, op, args, timeout_ms}`` and reads
  ``{id, ok, result, error}``.

No network egress. Named operations only — there is no ``exec``/``eval``.
"""

from __future__ import annotations

import json
import os
import socket
import uuid
from pathlib import Path

#: Named operations the add-on accepts. There is deliberately no ``exec``/``eval``.
ALLOWED_OPS = frozenset(
    {
        "scene.create_from_floor_plan",
        "scene.export_gltf",
        "render.still",
        "render.panorama",
        "render.walkthrough_frames",
        "scene.quantities",
        "job.status",
        "job.cancel",
    }
)


class PathOutsideRoot( ValueError ):
    """Raised when a path resolves outside ALLOWED_ROOT."""


def resolve_inside_root( path: str, allowed_root: str ) -> str:
    """Return the realpath of ``path`` only if it is inside ``allowed_root``.

    Uses ``os.path.realpath`` (which resolves symlinks) and rejects anything
    outside the root — the same guard the add-on applies again before bpy.
    """
    root = os.path.realpath( allowed_root )
    target = os.path.realpath( os.path.join( root, str( path ) ) )
    if target != root and not target.startswith( root + os.sep ):
        raise PathOutsideRoot( f"path escapes allowed root: {path!r}" )
    return target


def load_engine_matrix( config_path: str | None = None ) -> dict:
    """Load ``config/engines.json``."""
    if config_path is None:
        config_path = str( Path( __file__ ).resolve().parent.parent / "config" / "engines.json" )
    with open( config_path, "r", encoding="utf-8" ) as handle:
        return json.load( handle )


def _parse_version( version: str ) -> tuple[int, int, int]:
    """Parse a Blender version string like ``5.2.2`` or ``5.2.2 LTS``."""
    parts = []
    for token in str( version ).split():
        parts = token.split( "." )
        break
    nums = [ int( p ) for p in parts if p.isdigit() ]
    while len( nums ) < 3:
        nums.append( 0 )
    return ( nums[0], nums[1], nums[2] )


def _version_in_range( version: tuple[int, int, int], minimum: str, maximum: str ) -> bool:
    """Whether a parsed version is within ``[minimum, maximum]``."""
    return _parse_version( minimum ) <= version <= _parse_version( maximum )


def resolve_engine( blender_version: str, matrix: dict | None = None ) -> dict:
    """Return the engine identifiers for a Blender version, or raise.

    Raises ``ValueError`` when the version is unsupported (below the minimum).
    """
    matrix = matrix if matrix is not None else load_engine_matrix()
    version = _parse_version( blender_version )
    if version < _parse_version( matrix.get( "minimum_supported", "4.5.0" ) ):
        raise ValueError( f"unsupported Blender version: {blender_version}" )
    for row in matrix.get( "engine_matrix", [] ):
        if _version_in_range( version, row["min"], row["max"] ):
            return {
                "engine_render": row["engine_render"],
                "engine_viewport": row["engine_viewport"],
                "compositor_path": row["compositor_path"],
            }
    raise ValueError( f"no engine matrix row for Blender {blender_version}" )


class BlenderClient:
    """Socket client to the Blender add-on."""

    def __init__( self, socket_path: str = "/tmp/nvoos-blender.sock", allowed_root: str = "/tmp/nvoos-arch-3d" ) -> None:
        self.socket_path = socket_path
        self.allowed_root = allowed_root

    def _validate_args( self, op: str, args: dict ) -> dict:
        """Validate the op against the allowlist and confine any path args."""
        if op not in ALLOWED_OPS:
            raise ValueError( f"operation not allowed: {op}" )
        safe = dict( args or {} )
        for key in ( "out_path", "path", "out_dir" ):
            if key in safe and safe[key]:
                safe[key] = resolve_inside_root( safe[key], self.allowed_root )
        return safe

    def send( self, op: str, args: dict | None = None, timeout_ms: int = 120000 ) -> dict:
        """Send a named operation to the add-on and return its result."""
        safe_args = self._validate_args( op, args or {} )
        request_id = str( uuid.uuid4() )
        payload = json.dumps(
            { "id": request_id, "op": op, "args": safe_args, "timeout_ms": int( timeout_ms ) }
        ) + "\n"
        with socket.socket( socket.AF_UNIX if hasattr( socket, "AF_UNIX" ) else socket.AF_INET, socket.SOCK_STREAM ) as sock:
            sock.settimeout( max( 1.0, int( timeout_ms ) / 1000.0 ) )
            sock.connect( self.socket_path )
            sock.sendall( payload.encode( "utf-8" ) )
            chunks = []
            while True:
                data = sock.recv( 65536 )
                if not data:
                    break
                chunks.append( data )
                if b"\n" in data:
                    break
        raw = b"".join( chunks ).decode( "utf-8" ).strip()
        if not raw:
            raise RuntimeError( "empty response from Blender add-on" )
        response = json.loads( raw.splitlines()[0] )
        if not response.get( "ok" ):
            raise RuntimeError( response.get( "error" ) or "Blender operation failed" )
        return response.get( "result" ) or {}
