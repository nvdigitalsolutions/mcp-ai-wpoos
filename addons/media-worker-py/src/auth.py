# SPDX-License-Identifier: LicenseRef-Proprietary
"""Shared-secret authentication — the Python twin of the Node worker's
``middleware/auth.js``.

The WordPress plugin sends ``X-Site-Token`` on every sidecar request. This
module verifies it with a constant-time comparison so timing side-channels
cannot leak the secret, and returns the caller's site identity (``site``) for
namespacing downstream.

Auth modes (identical semantics to the Node worker):

* Single-tenant (default): ``WORKER_API_TOKEN`` (+ ``WORKER_API_TOKEN_PREVIOUS``
  for rotation). A token configured -> strict. Not set -> lenient (local dev).
  ``AUTH_MODE=strict`` fails closed when no token is configured.
* Multi-tenant (``SITE_TOKENS`` set): JSON object of site slug -> token; every
  request must carry a token belonging to a known site (always fail-closed).
  ``SITE_TOKENS_PREVIOUS`` accepts the previous token during rotation windows.
"""

from __future__ import annotations

import hashlib
import hmac
import json

from .config import Settings

MIN_TOKEN_LENGTH = 16


def digest( value: str ) -> bytes:
    """SHA-256 digest used to normalise length before ``compare_digest``.

    ``hmac.compare_digest`` requires equal-length inputs; hashing both sides
    to a fixed 32-byte digest removes the length oracle and keeps the compare
    constant-time.
    """
    return hashlib.sha256( str( value ).encode( "utf-8" ) ).digest()


def token_matches( provided: str | None, expected: str | None ) -> bool:
    """Verify a provided token against the configured secret (timing-safe)."""
    if not provided or not expected or not isinstance( provided, str ):
        return False
    return hmac.compare_digest( digest( provided ), digest( expected ) )


def _parse_token_map( raw: str ) -> dict[str, str] | None:
    """Parse a ``SITE_TOKENS`` JSON object, or return None when unset/invalid."""
    if not raw:
        return None
    try:
        parsed = json.loads( raw )
    except ( ValueError, TypeError ):
        return None
    if isinstance( parsed, dict ):
        return { str( k ): str( v ) for k, v in parsed.items() }
    return None


class AuthResult:
    """Outcome of an auth check."""

    __slots__ = ( "ok", "site", "status", "error" )

    def __init__( self, ok: bool, site: str | None = None, status: int = 200, error: str = "" ) -> None:
        self.ok = ok
        self.site = site
        self.status = status
        self.error = error


def _single_tenant( settings: Settings, provided: str | None ) -> AuthResult:
    configured = settings.worker_api_token
    if not configured:
        if settings.auth_mode.lower() == "strict":
            return AuthResult( False, status=401, error="auth_misconfigured" )
        return AuthResult( True, site="default" )  # lenient local-dev mode

    if token_matches( provided, configured ):
        return AuthResult( True, site="default" )
    if settings.worker_api_token_previous and token_matches( provided, settings.worker_api_token_previous ):
        return AuthResult( True, site="default" )
    return AuthResult( False, status=401, error="invalid_token" )


def _multi_tenant( settings: Settings, provided: str | None ) -> AuthResult:
    current = _parse_token_map( settings.site_tokens ) or {}
    previous = _parse_token_map( settings.site_tokens_previous ) or {}
    for slug, token in current.items():
        if token_matches( provided, token ):
            return AuthResult( True, site=slug )
    for slug, token in previous.items():
        if token_matches( provided, token ):
            return AuthResult( True, site=slug )
    return AuthResult( False, status=401, error="unknown_site_token" )


def check_auth( settings: Settings, provided: str | None ) -> AuthResult:
    """Authenticate a request against the configured mode."""
    if _parse_token_map( settings.site_tokens ) is not None or settings.site_tokens_previous:
        return _multi_tenant( settings, provided )
    return _single_tenant( settings, provided )
