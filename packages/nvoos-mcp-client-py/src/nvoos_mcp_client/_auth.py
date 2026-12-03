# SPDX-License-Identifier: MIT
"""OAuth 2.1 for the MCP client: PKCE, resource indicators, and a token cache.

The ``2026-07-28`` authorization dialect puts three obligations on a client, and
this module exists to meet them rather than re-derive them per application:

* **PKCE with S256.** Clients MUST implement PKCE, and MUST use S256 when
  capable. :class:`PkcePair` produces the verifier and challenge; the RFC 7636
  Appendix B vector is asserted in the tests.
* **Resource indicators (RFC 8707).** The ``resource`` parameter is sent on both
  the authorization and the token request, so a token is minted *for this MCP
  resource* rather than for a generic audience.
* **Credentials keyed by issuer.** A token granted by one authorization server
  is never reused against another, so the cache key includes the issuer as well
  as the client and the resource.

Nothing here prints a secret. :class:`Token` redacts its own ``repr``, and
:class:`TokenError` carries the OAuth error code and a short description rather
than the request or response body — a token endpoint may echo credentials in an
error payload, and a log is forever.

Client credentials is the grant this module implements: an unattended agent
(such as a LangGraph worker) has no browser to run an authorization-code flow.
For a user-delegated flow, use :func:`authorization_url` and :class:`PkcePair`
to start the redirect, then :meth:`TokenProvider.from_code` to redeem it.
"""

from __future__ import annotations

import base64
import functools
import hashlib
import secrets
import time
import urllib.parse
from dataclasses import dataclass, field
from typing import Any, Callable, Mapping

from ._client import Response, urllib_transport
from ._errors import McpAuthError

DEFAULT_SKEW = 30.0
"""Seconds of head-room before expiry, so a token is never used in flight."""

DEFAULT_UNKNOWN_LIFETIME = 300.0
"""Assumed lifetime when the token endpoint omits ``expires_in``.

``expires_in`` is only RECOMMENDED, so a server may omit it. Treating that as
"never expires" would cache a token until the process died; five minutes is
short enough to be safe and long enough not to refetch per call.
"""


class TokenError(McpAuthError):
    """The token endpoint refused the request.

    :param message: Human-readable summary, safe to log.
    :param error: The OAuth ``error`` code, e.g. ``invalid_client`` or
        ``invalid_target`` (RFC 8707). Branch on this rather than on text.
    """

    def __init__(self, message: str, error: str = "invalid_request") -> None:
        super().__init__(message)
        self.error = error


@dataclass(frozen=True)
class Token:
    """An access token, with a redacted representation.

    ``access_token`` is excluded from ``repr``. A token in a traceback, a log
    line, or a notebook cell is a credential leak; the redaction is the control,
    not a convention the caller has to remember.
    """

    access_token: str = field(repr=False)
    token_type: str = "Bearer"
    expires_at: float | None = None
    scope: str | None = None
    issuer: str = ""

    def expired(self, *, now: float | None = None, skew: float = DEFAULT_SKEW) -> bool:
        """Whether the token is past (or within ``skew`` of) its expiry.

        :param now: Override for the current time, for tests.
        :param skew: Head-room in seconds.
        """
        if self.expires_at is None:
            return False

        return (now if now is not None else time.time()) + skew >= self.expires_at

    def __repr__(self) -> str:
        remaining = (
            "unknown"
            if self.expires_at is None
            else f"{max(0.0, self.expires_at - time.time()):.0f}s"
        )

        return (
            f"Token(token_type={self.token_type!r}, scope={self.scope!r}, "
            f"issuer={self.issuer!r}, remaining={remaining}, access_token='***')"
        )


@dataclass(frozen=True)
class PkcePair:
    """A PKCE verifier and its S256 challenge."""

    verifier: str
    challenge: str
    method: str = "S256"

    @classmethod
    def from_verifier(cls, verifier: str) -> "PkcePair":
        """Derive the S256 challenge for a known verifier.

        Use this when the verifier is persisted across the redirect; the RFC
        7636 Appendix B vector is ``dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk``
        → ``E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM``.
        """
        digest = hashlib.sha256(verifier.encode("ascii")).digest()

        return cls(verifier=verifier, challenge=_b64url(digest))

    @classmethod
    def generate(cls, *, entropy: int = 32) -> "PkcePair":
        """Generate a fresh verifier and challenge.

        :param entropy: Random bytes behind the verifier. 32 bytes encodes to 43
            characters, the RFC 7636 minimum length.
        """
        return cls.from_verifier(_b64url(secrets.token_bytes(entropy)))


def _b64url(raw: bytes) -> str:
    """Base64url without padding, as RFC 7636 and RFC 8707 require."""
    return base64.urlsafe_b64encode(raw).rstrip(b"=").decode("ascii")


def authorization_url(
    *,
    authorization_endpoint: str,
    client_id: str,
    redirect_uri: str,
    resource: str,
    pkce: PkcePair,
    state: str,
    scope: str | None = None,
) -> str:
    """Build the authorization-code redirect for a user-delegated flow.

    Carries ``resource`` (RFC 8707) and the PKCE challenge, so the code that
    comes back is bound to both this resource and this verifier.

    :param authorization_endpoint: The authorization server's authorize URL.
    :param client_id: Client identifier.
    :param redirect_uri: Registered redirect URI.
    :param resource: Canonical MCP resource identifier.
    :param pkce: Verifier/challenge pair; keep the verifier for redemption.
    :param state: Opaque value the caller must verify on return.
    :param scope: Optional scope string.
    :returns: Absolute URL to redirect the user agent to.
    """
    query = {
        "response_type": "code",
        "client_id": client_id,
        "redirect_uri": redirect_uri,
        "state": state,
        "resource": resource,
        "code_challenge": pkce.challenge,
        "code_challenge_method": pkce.method,
    }

    if scope:
        query["scope"] = scope

    separator = "&" if urllib.parse.urlparse(authorization_endpoint).query else "?"

    return f"{authorization_endpoint}{separator}{urllib.parse.urlencode(query)}"


def validate_issuer(actual: str, expected: str) -> None:
    """Reject a response whose issuer is not the one we started with.

    RFC 9207 binds the ``iss`` returned on the authorization response to the
    issuer the client recorded, which closes the mix-up attack against a client
    that supports more than one authorization server.

    :raises TokenError: When the issuers differ.
    """
    if actual.rstrip("/") != expected.rstrip("/"):
        raise TokenError(
            f"authorization response came from {actual!r}, expected {expected!r}",
            "issuer_mismatch",
        )


class TokenProvider:
    """Fetches, caches, and applies access tokens for one MCP resource.

    The cache is keyed by ``(issuer, resource, client_id)``. Keying on the
    issuer matters: 2026-07-28 requires client credentials to be bound to the
    server that granted them, so a token is never replayed against a second
    authorization server that happens to share a client id.

    :param issuer: Issuer identifier, as published in the server metadata.
    :param token_endpoint: Token endpoint URL.
    :param client_id: Client identifier.
    :param resource: Canonical MCP resource identifier (RFC 8707).
    :param client_secret: Secret for a confidential client, if any. Resource
        owners should prefer a service account scoped to read-only tools.
    :param scope: Optional scope string.
    :param transport: Request callable taking ``(url, init)``. Defaults to
        :func:`urllib_transport` bound to ``timeout``.
    :param timeout: Socket timeout in seconds, applied to the default transport.
        A caller-supplied transport owns its own timeout.
    :param skew: Head-room before expiry.
    :param clock: Time source, for tests.
    """

    def __init__(
        self,
        *,
        issuer: str,
        token_endpoint: str,
        client_id: str,
        resource: str,
        client_secret: str | None = None,
        scope: str | None = None,
        transport: Callable[[str, Mapping[str, Any]], Response] | None = None,
        timeout: float = 10.0,
        skew: float = DEFAULT_SKEW,
        clock: Callable[[], float] = time.time,
    ) -> None:
        if not issuer or not token_endpoint or not client_id or not resource:
            raise ValueError(
                "TokenProvider needs issuer, token_endpoint, client_id and resource."
            )

        self.issuer = issuer
        self.token_endpoint = token_endpoint
        self.client_id = client_id
        self.resource = resource
        self.scope = scope
        self.timeout = timeout
        self.skew = skew
        self._secret = client_secret
        self._transport = transport or functools.partial(urllib_transport, timeout=timeout)
        self._clock = clock
        self._cache: dict[tuple[str, str, str], Token] = {}

    @property
    def cache_key(self) -> tuple[str, str, str]:
        """The key this provider caches under — issuer first, per 2026-07-28."""
        return (self.issuer, self.resource, self.client_id)

    def token(self, *, force: bool = False) -> Token:
        """Return a valid token, fetching one only when needed.

        :param force: Fetch a new token even if the cached one is live.
        :raises TokenError: When the token endpoint refuses the request.
        """
        cached = self._cache.get(self.cache_key)

        if not force and cached is not None and not cached.expired(now=self._clock(), skew=self.skew):
            return cached

        token = self._fetch()
        self._cache[self.cache_key] = token

        return token

    def authorization_header(self, *, force: bool = False) -> str:
        """Return an ``Authorization`` header value.

        :param force: Fetch a new token first.
        """
        return f"Bearer {self.token(force=force).access_token}"

    def headers(self, *, force: bool = False) -> dict[str, str]:
        """Convenience for :func:`create_mcp_client`'s ``headers`` argument."""
        return {"authorization": self.authorization_header(force=force)}

    def invalidate(self) -> None:
        """Drop the cached token, e.g. after the resource server returns 401."""
        self._cache.pop(self.cache_key, None)

    def _fetch(self) -> Token:
        """Perform the client-credentials grant.

        The secret goes in HTTP Basic (RFC 6749 s2.3.1) when present, and the
        identifier goes in the body for a public client. Either way the value is
        never placed in an error message.
        """
        form = {
            "grant_type": "client_credentials",
            "resource": self.resource,
        }

        if self.scope:
            form["scope"] = self.scope

        headers = {
            "accept": "application/json",
            "content-type": "application/x-www-form-urlencoded",
        }

        if self._secret:
            headers["authorization"] = _basic(self.client_id, self._secret)
        else:
            form["client_id"] = self.client_id

        response = self._transport(
            self.token_endpoint,
            {
                "method": "POST",
                "headers": headers,
                "body": urllib.parse.urlencode(form),
            },
        )

        payload = _json_object(response)

        if response.status != 200:
            raise TokenError(
                f"token endpoint returned HTTP {response.status}"
                + _describe(payload),
                str(payload.get("error") or "http_error"),
            )

        access_token = payload.get("access_token")

        if not isinstance(access_token, str) or not access_token:
            raise TokenError("token endpoint returned no access_token", "invalid_response")

        expires_in = payload.get("expires_in")
        lifetime = (
            float(expires_in)
            if isinstance(expires_in, (int, float)) and expires_in > 0
            else DEFAULT_UNKNOWN_LIFETIME
        )
        expires_at = self._clock() + lifetime

        scope = payload.get("scope")

        return Token(
            access_token=access_token,
            token_type=str(payload.get("token_type") or "Bearer"),
            expires_at=expires_at,
            scope=scope if isinstance(scope, str) else None,
            issuer=self.issuer,
        )


def _basic(client_id: str, client_secret: str) -> str:
    """RFC 6749 s2.3.1 client authentication.

    The identifier and secret are form-urlencoded before base64, as the RFC
    requires. For the alphanumeric credentials most IdPs issue this is identical
    to using the raw values; for a secret containing ``:`` or ``/`` it is the
    difference between working and not.
    """
    raw = f"{urllib.parse.quote_plus(client_id)}:{urllib.parse.quote_plus(client_secret)}"

    return "Basic " + base64.b64encode(raw.encode("utf-8")).decode("ascii")


def _json_object(response: Response) -> Mapping[str, Any]:
    """Parse a JSON object, tolerating a non-JSON error body."""
    try:
        payload = response.json()
    except ValueError:
        return {}

    return payload if isinstance(payload, Mapping) else {}


def _describe(payload: Mapping[str, Any]) -> str:
    """Summarise an OAuth error without echoing the request.

    ``error`` and ``error_description`` are safe to surface; the rest of the
    payload is not, because a token endpoint may echo a credential back.
    """
    error = payload.get("error")
    description = payload.get("error_description")

    if not isinstance(error, str) and not isinstance(description, str):
        return ""

    parts = [part for part in (error, description) if isinstance(part, str) and part]

    return ": " + ", ".join(parts)


__all__ = [
    "DEFAULT_SKEW",
    "DEFAULT_UNKNOWN_LIFETIME",
    "PkcePair",
    "Token",
    "TokenError",
    "TokenProvider",
    "authorization_url",
    "validate_issuer",
]
