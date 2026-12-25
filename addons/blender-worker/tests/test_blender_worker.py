# SPDX-License-Identifier: LicenseRef-Proprietary
"""Tests for the Blender worker — path confinement, engine matrix, addon dispatch."""

from __future__ import annotations

import importlib.util
import os
import sys

import pytest

HERE = os.path.dirname( os.path.abspath( __file__ ) )
WORKER_ROOT = os.path.dirname( HERE )
sys.path.insert( 0, WORKER_ROOT )

from src.blender_client import (  # noqa: E402
    PathOutsideRoot,
    resolve_inside_root,
    resolve_engine,
    load_engine_matrix,
    ALLOWED_OPS,
)


def test_allowed_ops_no_exec() -> None:
    """There is deliberately no exec/eval operation."""
    assert "exec" not in { op.split( "." )[0] for op in ALLOWED_OPS }
    assert "scene.create_from_floor_plan" in ALLOWED_OPS
    assert "render.still" in ALLOWED_OPS


def test_path_confinement_allows_inside( tmp_path ) -> None:
    root = str( tmp_path )
    resolved = resolve_inside_root( "out/room.glb", root )
    assert resolved.startswith( os.path.realpath( root ) )


def test_path_confinement_rejects_escape( tmp_path ) -> None:
    root = str( tmp_path )
    with pytest.raises( PathOutsideRoot ):
        resolve_inside_root( "../escape.txt", root )


def test_path_confinement_rejects_absolute_outside( tmp_path ) -> None:
    """An absolute path outside the allowed root is rejected."""
    root = os.path.join( str( tmp_path ), "allowed" )
    os.makedirs( root, exist_ok=True )
    outside = os.path.join( str( tmp_path ), "outside.txt" )
    with pytest.raises( PathOutsideRoot ):
        resolve_inside_root( outside, root )


def test_path_confinement_rejects_symlink_escape( tmp_path ) -> None:
    """A symlink inside the root that points outside is rejected (A2-02)."""
    root = os.path.join( str( tmp_path ), "allowed" )
    os.makedirs( root, exist_ok=True )
    outside = os.path.join( str( tmp_path ), "secret.txt" )
    with open( outside, "w", encoding="utf-8" ) as fh:
        fh.write( "secret" )
    link = os.path.join( root, "link.txt" )
    try:
        os.symlink( outside, link )
    except ( OSError, NotImplementedError ):
        pytest.skip( "symlink not supported on this host" )
    with pytest.raises( PathOutsideRoot ):
        resolve_inside_root( "link.txt", root )


def test_engine_matrix_blender_5_2() -> None:
    """5.2 LTS -> BLENDER_EEVEE + compositing_node_group (verified by A0 probe)."""
    matrix = load_engine_matrix()
    eng = resolve_engine( "5.2.2", matrix )
    assert eng["engine_render"] == "CYCLES"
    assert eng["engine_viewport"] == "BLENDER_EEVEE"
    assert eng["compositor_path"] == "compositing_node_group"


def test_engine_matrix_blender_4_5() -> None:
    matrix = load_engine_matrix()
    eng = resolve_engine( "4.5.3", matrix )
    assert eng["engine_viewport"] == "BLENDER_EEVEE_NEXT"
    assert eng["compositor_path"] == "node_tree"


def test_engine_matrix_unsupported() -> None:
    matrix = load_engine_matrix()
    with pytest.raises( ValueError ):
        resolve_engine( "4.4.0", matrix )


def test_engine_matrix_blender_5_0_and_5_3() -> None:
    """5.0 and 5.3 both map to the 5.x identifiers (A2-04)."""
    matrix = load_engine_matrix()
    for ver in ( "5.0.0", "5.3.0" ):
        eng = resolve_engine( ver, matrix )
        assert eng["engine_viewport"] == "BLENDER_EEVEE"
        assert eng["compositor_path"] == "compositing_node_group"


def test_addon_handler_dispatches_named_op() -> None:
    """The add-on handler table only knows named ops (no exec)."""
    spec = importlib.util.spec_from_file_location(
        "blender_addon", os.path.join( WORKER_ROOT, "blender_addon.py" )
    )
    mod = importlib.util.module_from_spec( spec )
    assert spec and spec.loader
    spec.loader.exec_module( mod )

    resp = mod.handle_request(
        { "id": "1", "op": "exec", "args": { "code": "print(1)" } }, str( WORKER_ROOT )
    )
    assert resp["ok"] is False
    assert "not allowed" in resp["error"]

    resp2 = mod.handle_request(
        { "id": "2", "op": "job.status", "args": { "job_id": "abc" } }, str( WORKER_ROOT )
    )
    assert resp2["ok"] is True
    assert "status" in resp2["result"]
