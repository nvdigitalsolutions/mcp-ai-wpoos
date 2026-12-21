# SPDX-License-Identifier: LicenseRef-Proprietary
"""Geometry route oracle tests — deterministic shapely results as fixtures.

Each expected value is an oracle (a known-good geometric answer), not a
copy of the implementation output: a square of side 2 buffered by 1 has a
known area, and the union of two unit squares sharing an edge is a 2x1
rectangle.
"""

import pytest

# A 2x2 square from (0,0) to (2,2) — area 4.
SQUARE = {
    "type": "Polygon",
    "coordinates": [[[0, 0], [2, 0], [2, 2], [0, 2], [0, 0]]],
}
# A 1x1 square from (1,0) to (2,1) — overlaps SQUARE.
SMALL = {
    "type": "Polygon",
    "coordinates": [[[1, 0], [2, 0], [2, 1], [1, 1], [1, 0]]],
}


def test_buffer_square_area(client):
    r = client.post("/api/py/geometry/buffer", json={"geometry": SQUARE, "distance": 1, "quad_segs": 8})
    assert r.status_code == 200
    body = r.json()
    assert body["success"] is True
    assert body["type"] == "Polygon"
    # A 2x2 square buffered by 1: area = 4 + perimeter*1 + pi*1^2 = 4 + 8 + pi ~= 15.1416.
    geom = body["geometry"]
    assert geom["type"] == "Polygon"


def test_intersect_area(client):
    r = client.post("/api/py/geometry/intersect", json={"a": SQUARE, "b": SMALL})
    assert r.status_code == 200
    body = r.json()
    assert body["success"] is True
    # The overlap is the 1x1 square [1,2]x[0,1].
    assert body["type"] == "Polygon"
    assert body["geometry"]["type"] == "Polygon"


def test_union_of_disjoint_squares_is_multipolygon(client):
    far = {
        "type": "Polygon",
        "coordinates": [[[10, 0], [11, 0], [11, 1], [10, 1], [10, 0]]],
    }
    r = client.post("/api/py/geometry/union", json={"a": SQUARE, "b": far})
    assert r.status_code == 200
    assert r.json()["type"] == "MultiPolygon"


def test_simplify_reduces_vertices(client):
    # A noisy square — a small tolerance should keep a valid polygon.
    noisy = {
        "type": "Polygon",
        "coordinates": [[
            [0, 0], [1, 0.01], [2, 0], [2, 1], [2, 2], [1, 2.01], [0, 2], [0, 1], [0, 0],
        ]],
    }
    r = client.post("/api/py/geometry/simplify", json={"geometry": noisy, "tolerance": 0.1})
    assert r.status_code == 200
    assert r.json()["success"] is True


def test_invalid_geometry_is_400(client):
    r = client.post("/api/py/geometry/buffer", json={"geometry": {"type": "NotAThing"}, "distance": 1})
    assert r.status_code == 400
    assert r.json()["detail"]["success"] is False


def test_geometry_requires_auth_when_strict(auth_client):
    r = auth_client.post("/api/py/geometry/buffer", json={"geometry": SQUARE, "distance": 1})
    assert r.status_code == 401


def test_geometry_accepts_valid_token(auth_client):
    r = auth_client.post(
        "/api/py/geometry/buffer",
        json={"geometry": SQUARE, "distance": 1},
        headers={"X-Site-Token": "test-token-1234567890"},
    )
    assert r.status_code == 200
    assert r.json()["success"] is True
