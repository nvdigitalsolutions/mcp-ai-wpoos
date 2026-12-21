# SPDX-License-Identifier: LicenseRef-Proprietary
"""CRS / EPSG transforms — the G-3 family (pyproj).

Reprojects a GeoJSON geometry between two coordinate reference systems.
``always_xy=True`` keeps the axis order x,y (lon,lat) — the order GeoJSON and
shapely use — rather than the authority's declared latitude-first order, so a
reprojection never silently swaps axes.

Input: a GeoJSON geometry (object or string) + source/target CRS codes or PROJ
strings. Output: the reprojected GeoJSON geometry, same envelope as the Node
routes.
"""

from __future__ import annotations

import json

import numpy as np
import shapely
from fastapi import APIRouter, Depends, HTTPException
from pydantic import BaseModel, Field
from pyproj import CRS, Transformer
from pyproj.exceptions import CRSError, ProjError

from .health import require_auth

router = APIRouter( prefix="/api/py/crs", tags=[ "crs" ], dependencies=[ Depends( require_auth ) ] )


class TransformRequest(BaseModel):
    """Reproject a GeoJSON geometry between two CRS."""

    geometry: dict | str = Field( ..., description="GeoJSON geometry object or JSON string" )
    source: str = Field( ..., description="Source CRS — 'EPSG:4326', a PROJ string, or a WKT" )
    target: str = Field( ..., description="Target CRS — 'EPSG:3857', a PROJ string, or a WKT" )


def _load( value: dict | str ) -> shapely.Geometry:
    """Parse a GeoJSON geometry (object or string) into a shapely geometry."""
    if isinstance( value, str ):
        return shapely.from_geojson( value )
    return shapely.from_geojson( json.dumps( value ) )


def _dump( geom: shapely.Geometry ) -> dict:
    """Serialise a shapely geometry to a GeoJSON dict."""
    return json.loads( shapely.to_geojson( geom ) )


@router.post( "/transform" )
def transform( body: TransformRequest ) -> dict:
    """Reproject a geometry from ``source`` to ``target`` CRS."""
    try:
        src = CRS.from_user_input( body.source )
        dst = CRS.from_user_input( body.target )
        transformer = Transformer.from_crs( src, dst, always_xy=True )
    except ( CRSError, ProjError ) as exc:
        raise HTTPException( status_code=400, detail={ "success": False, "error": f"Invalid CRS: {exc}" } ) from exc

    try:
        geom = _load( body.geometry )
    except ( shapely.errors.GEOSException, ValueError, TypeError ) as exc:
        raise HTTPException( status_code=400, detail={ "success": False, "error": f"Invalid geometry: {exc}" } ) from exc

    if geom.is_empty:
        raise HTTPException( status_code=422, detail={ "success": False, "error": "Geometry is empty" } )

    def _project( coords ) -> np.ndarray:
        # shapely.transform() hands us an (n, 2|3) coordinate array; transform
        # every column pair via pyproj with always_xy, keeping the shape.
        out = coords.copy()
        x, y = transformer.transform( out[ :, 0 ], out[ :, 1 ] )
        out[ :, 0 ] = x
        out[ :, 1 ] = y
        return out

    try:
        projected = shapely.transform( geom, _project )
    except ProjError as exc:
        raise HTTPException( status_code=422, detail={ "success": False, "error": f"Transform failed: {exc}" } ) from exc

    return {
        "success": True,
        "geometry": _dump( projected ),
        "type": projected.geom_type,
        "source": body.source,
        "target": body.target,
    }


@router.post( "/list" )
def list_crs( body: dict ) -> dict:
    """Describe a CRS (authority, name, axis order) — a small introspection helper."""
    code = ( body or {} ).get( "crs" )
    if not isinstance( code, str ) or not code:
        raise HTTPException( status_code=400, detail={ "success": False, "error": "crs is required" } )
    try:
        crs = CRS.from_user_input( code )
    except ( CRSError, ProjError ) as exc:
        raise HTTPException( status_code=400, detail={ "success": False, "error": f"Invalid CRS: {exc}" } ) from exc
    return {
        "success": True,
        "crs": code,
        "name": crs.name,
        "is_geographic": crs.is_geographic,
        "is_projected": crs.is_projected,
        "axis_order": [ axis.abbrev for axis in crs.axis_info ],
    }
