# SPDX-License-Identifier: LicenseRef-Proprietary
"""CRS route oracle tests — deterministic pyproj results."""

# A point at Greenwich (0, 0) and a known lon/lat: New York is ~(-74.006, 40.7128).
POINT_NY = {"type": "Point", "coordinates": [-74.0060, 40.7128]}


def test_transform_to_epsg_3857(client):
    """EPSG:4326 -> EPSG:3857: NY lon/lat reprojects to web-mercator meters."""
    r = client.post(
        "/api/py/crs/transform",
        json={"geometry": POINT_NY, "source": "EPSG:4326", "target": "EPSG:3857"},
    )
    assert r.status_code == 200
    body = r.json()
    assert body["success"] is True
    assert body["target"] == "EPSG:3857"
    # Web-mercator x for lon -74.006 is ~ -8237638 m; y ~ 4970071 m.
    x, y = body["geometry"]["coordinates"]
    assert abs(x - (-8237638)) < 5000, x
    assert abs(y - 4970071) < 5000, y


def test_axis_order_is_xy_not_declared_lat_lon(client):
    """always_xy=True keeps lon,lat — a round-trip returns the original point."""
    r = client.post(
        "/api/py/crs/transform",
        json={"geometry": POINT_NY, "source": "EPSG:4326", "target": "EPSG:3857"},
    )
    projected = r.json()["geometry"]
    back = client.post(
        "/api/py/crs/transform",
        json={"geometry": projected, "source": "EPSG:3857", "target": "EPSG:4326"},
    )
    lon, lat = back.json()["geometry"]["coordinates"]
    assert abs(lon - (-74.0060)) < 1e-6
    assert abs(lat - 40.7128) < 1e-6


def test_invalid_crs_is_400(client):
    r = client.post(
        "/api/py/crs/transform",
        json={"geometry": POINT_NY, "source": "EPSG:4326", "target": "NOPE:999999"},
    )
    assert r.status_code == 400
    assert r.json()["detail"]["success"] is False


def test_invalid_geometry_is_400(client):
    r = client.post(
        "/api/py/crs/transform",
        json={"geometry": {"type": "NotAThing"}, "source": "EPSG:4326", "target": "EPSG:3857"},
    )
    assert r.status_code == 400


def test_list_crs_describes_a_crs(client):
    r = client.post("/api/py/crs/list", json={"crs": "EPSG:4326"})
    assert r.status_code == 200
    body = r.json()
    assert body["success"] is True
    assert body["is_geographic"] is True
    assert { a.lower() for a in body["axis_order"] } & { "lat", "lon" }


def test_crs_requires_auth_when_strict(auth_client):
    r = auth_client.post(
        "/api/py/crs/transform",
        json={"geometry": POINT_NY, "source": "EPSG:4326", "target": "EPSG:3857"},
    )
    assert r.status_code == 401
