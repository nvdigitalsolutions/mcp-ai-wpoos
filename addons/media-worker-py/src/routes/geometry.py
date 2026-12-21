# SPDX-License-Identifier: LicenseRef-Proprietary
"""2D geometry routes — the first Python-owned capability (G-2).

Uses shapely (GEOS bindings) for planar geometry: buffer, intersect, union,
simplify. Input/output are GeoJSON geometries, matching the GeoJSON the
Node worker's data routes already speak.

Envelope: ``{ success: true, ... }`` on success, ``{ success: false, error }``
with a 4xx status on a bad input — identical to the Node routes so the plugin
client needs no new parsing path.

Shapely 2.x API: ``shapely.from_geojson`` / ``shapely.to_geojson`` collapse
the old ``shape()`` / ``mapping()`` round-trip and return a GeoJSON string.
"""

from __future__ import annotations

import json

import shapely
from fastapi import APIRouter, Depends, HTTPException
from pydantic import BaseModel, Field
from shapely.errors import GEOSException

from .health import require_auth

router = APIRouter( prefix="/api/py/geometry", tags=[ "geometry" ], dependencies=[ Depends( require_auth ) ] )


class GeometryRequest( BaseModel ):
    """A GeoJSON geometry (as a JSON string or object)."""

    geometry: dict | str = Field( ..., description="GeoJSON geometry object or JSON string" )


class BinaryGeometryRequest( BaseModel ):
    """Two GeoJSON geometries for a set operation."""

    a: dict | str = Field( ..., description="First GeoJSON geometry" )
    b: dict | str = Field( ..., description="Second GeoJSON geometry" )


class BufferRequest(BaseModel):
    geometry: dict | str
    distance: float = Field( 1.0, description="Buffer distance (same units as the geometry)" )
    quad_segs: int = Field( 16, ge=1, le=128 )


def _load( value: dict | str ) -> shapely.Geometry:
    """Parse a GeoJSON geometry (object or string) into a shapely geometry."""
    if isinstance( value, str ):
        return shapely.from_geojson( value )
    return shapely.from_geojson( json.dumps( value ) )


def _dump( geom: shapely.Geometry ) -> dict:
    """Serialise a shapely geometry to a GeoJSON dict."""
    return json.loads( shapely.to_geojson( geom ) )


def _error( status: int, message: str ) -> HTTPException:
    return HTTPException( status_code=status, detail={ "success": False, "error": message } )


def _parse_or_400( value: dict | str, label: str ) -> shapely.Geometry:
    try:
        return _load( value )
    except ( shapely.errors.GEOSException, ValueError, TypeError ) as exc:
        raise _error( 400, f"Invalid geometry {label}: {exc}" ) from exc


@router.post( "/buffer" )
def buffer_geometry( body: BufferRequest ) -> dict:
    """Buffer a geometry by ``distance``."""
    geom = _parse_or_400( body.geometry, "geometry" )
    if geom.is_empty:
        raise _error( 422, "Geometry is empty" )
    try:
        buffered = geom.buffer( body.distance, quad_segs=body.quad_segs )
    except GEOSException as exc:
        raise _error( 422, f"Buffer failed: {exc}" ) from exc
    return { "success": True, "geometry": _dump( buffered ), "type": buffered.geom_type }


@router.post( "/intersect" )
def intersect( body: BinaryGeometryRequest ) -> dict:
    """Intersection of two geometries."""
    a = _parse_or_400( body.a, "a" )
    b = _parse_or_400( body.b, "b" )
    try:
        result = a.intersection( b )
    except GEOSException as exc:
        raise _error( 422, f"Intersection failed: {exc}" ) from exc
    return { "success": True, "geometry": _dump( result ), "type": result.geom_type }


@router.post( "/union" )
def union( body: BinaryGeometryRequest ) -> dict:
    """Union of two geometries."""
    a = _parse_or_400( body.a, "a" )
    b = _parse_or_400( body.b, "b" )
    try:
        result = a.union( b )
    except GEOSException as exc:
        raise _error( 422, f"Union failed: {exc}" ) from exc
    return { "success": True, "geometry": _dump( result ), "type": result.geom_type }


class SimplifyRequest(BaseModel):
    geometry: dict | str
    tolerance: float = Field( 0.01, gt=0 )


@router.post( "/simplify" )
def simplify( body: SimplifyRequest ) -> dict:
    """Simplify a geometry with Douglas-Peucker tolerance."""
    geom = _parse_or_400( body.geometry, "geometry" )
    try:
        result = geom.simplify( body.tolerance, preserve_topology=True )
    except GEOSException as exc:
        raise _error( 422, f"Simplify failed: {exc}" ) from exc
    return { "success": True, "geometry": _dump( result ), "type": result.geom_type }
