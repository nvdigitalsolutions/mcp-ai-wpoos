# SPDX-License-Identifier: LicenseRef-Proprietary
"""NV oOS Blender worker sidecar — FastAPI application entry point.

One wire, two containers (Proposal 221 topology): the WordPress plugin calls
the Node media worker, which forwards to this service over ``BLENDER_WORKER_URL``.
This app is private-network only; it never exposes a public port.

Run:
    uvicorn src.main:app --host 127.0.0.1 --port 3300
"""

from __future__ import annotations

from fastapi import FastAPI
from fastapi.responses import JSONResponse

from .routes import health, render, scene
from .version import SERVICE_NAME, WORKER_VERSION

app = FastAPI(
    title=SERVICE_NAME,
    version=WORKER_VERSION,
    description="NV oOS Blender worker sidecar — architectural 3D scene/render capability set.",
)


@app.exception_handler( Exception )
async def _unhandled( _request, exc: Exception ) -> JSONResponse:
    """Return the Node-compatible error envelope on an unexpected error."""
    return JSONResponse(
        status_code=500,
        content={ "success": False, "error": str( exc ) },
    )


app.include_router( health.router )
app.include_router( scene.router )
app.include_router( render.router )
