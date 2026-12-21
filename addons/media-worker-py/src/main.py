# SPDX-License-Identifier: LicenseRef-Proprietary
"""NV oOS Python worker sidecar — FastAPI application entry point.

One wire, two containers (Proposal 221 §4.1): the WordPress plugin calls the
Node media worker, which forwards to this service over ``MEDIA_WORKER_PY_URL``.
This app is private-network only; it never exposes a public port.

Run:
    uvicorn src.main:app --host 127.0.0.1 --port 3200
"""

from __future__ import annotations

from fastapi import FastAPI
from fastapi.responses import JSONResponse

from .routes import audio, barcode, crs, geometry, health, transcribe
from .version import SERVICE_NAME, WORKER_VERSION

app = FastAPI(
    title=SERVICE_NAME,
    version=WORKER_VERSION,
    description="NV oOS Python worker sidecar — heavy-lifting capability set.",
)


@app.exception_handler( Exception )
async def _unhandled( _request, exc: Exception ) -> JSONResponse:
    """Return the Node-compatible error envelope on an unexpected error."""
    return JSONResponse(
        status_code=500,
        content={ "success": False, "error": str( exc ) },
    )


app.include_router( health.router )
app.include_router( geometry.router )
app.include_router( crs.router )
app.include_router( barcode.router )
app.include_router( audio.router )
app.include_router( transcribe.router )
