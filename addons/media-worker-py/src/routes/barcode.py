# SPDX-License-Identifier: LicenseRef-Proprietary
"""Barcode / QR decode — the G-4 family (zxing-cpp).

The Node worker's ``qrcode`` package **encodes** only; there is no decode
route anywhere. This module decodes barcodes from an uploaded image.

Input: ``multipart/form-data`` with a ``file`` field (the plugin's OCR
contract), or a JSON ``image_base64`` string. Output: the decoded payloads
with format + bounding box, same envelope as the Node routes.
"""

from __future__ import annotations

import base64
import io

from fastapi import APIRouter, Depends, HTTPException, Request
from PIL import Image

from .health import require_auth

router = APIRouter( prefix="/api/py/barcode", tags=[ "barcode" ], dependencies=[ Depends( require_auth ) ] )

MAX_IMAGE_BYTES = 15 * 1024 * 1024

FORMAT_NAMES = {
	0: "Unknown", 1: "Aztec", 2: "Codabar", 3: "Code39", 4: "Code93", 5: "Code128",
	6: "DataBar", 7: "DataBarExpanded", 8: "DataBarLimited", 9: "DXFilmEdge",
	10: "EAN8", 11: "EAN13", 12: "ITF", 13: "MaxiCode", 14: "PDF417", 15: "QRCode",
	16: "MicroQRCode", 17: "RMQRCode", 18: "UPCA", 19: "UPCE",
}


def _open_image( raw: bytes ) -> Image.Image:
    """Decode image bytes to a PIL image, rejecting an oversized/malformed payload."""
    if len( raw ) > MAX_IMAGE_BYTES:
        raise HTTPException( status_code=413, detail={ "success": False, "error": "Image too large" } )
    try:
        return Image.open( io.BytesIO( raw ) )
    except Exception as exc:  # noqa: BLE001 — Pillow raises a variety; surface as 400.
        raise HTTPException( status_code=400, detail={ "success": False, "error": f"Invalid image: {exc}" } ) from exc


def _decode( image: Image.Image ) -> list[dict]:
    """Run zxing-cpp over a PIL image and normalise the results."""
    try:
        import zxingcpp
    except ImportError:  # pragma: no cover — the dependency is declared in pyproject.
        raise HTTPException( status_code=503, detail={ "success": False, "error": "barcode_decode_unavailable" } )

    results = zxingcpp.read_barcodes( image )
    out = []
    for result in results:
        out.append( {
            "text": result.text,
            "format": result.format.name if hasattr( result.format, "name" ) else str( result.format ),
            "bytes": list( result.bytes ) if hasattr( result, "bytes" ) and result.bytes else [],
        } )
    return out


@router.post( "/decode" )
async def decode( request: Request ) -> dict:
    """Decode every barcode in the supplied image.

    Accepts either a multipart ``file`` upload (the plugin's OCR contract) or a
    JSON body ``{ "image_base64": "..." }``.
    """
    content_type = request.headers.get( "content-type", "" )
    raw: bytes | None = None

    if "multipart/form-data" in content_type:
        form = await request.form()
        upload = form.get( "file" )
        if upload is None:
            raise HTTPException( status_code=400, detail={ "success": False, "error": "Missing file upload" } )
        raw = await upload.read()
    else:
        try:
            body = await request.json()
        except Exception as exc:  # noqa: BLE001
            raise HTTPException( status_code=400, detail={ "success": False, "error": "Invalid JSON body" } ) from exc
        encoded = ( body or {} ).get( "image_base64" )
        if not isinstance( encoded, str ) or not encoded:
            raise HTTPException( status_code=400, detail={ "success": False, "error": "Missing image_base64 or file upload" } )
        try:
            raw = base64.b64decode( encoded, validate=True )
        except Exception as exc:  # noqa: BLE001
            raise HTTPException( status_code=400, detail={ "success": False, "error": f"Invalid base64: {exc}" } ) from exc

    image = _open_image( raw )
    results = _decode( image )
    return { "success": True, "count": len( results ), "results": results }
