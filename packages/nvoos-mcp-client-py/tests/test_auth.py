# SPDX-License-Identifier: MIT
"""OAuth 2.1 behaviour: PKCE, resource indicators, caching, and redaction.

The PKCE test is the RFC 7636 Appendix B vector, which is the only part of this
module a bug can hide in: a challenge that is merely *a* hash passes a round
trip against itself but fails a real authorization server.

The redaction tests are assertions about what must never appear in a message or
a repr, because both end up in logs.
"""

from __future__ import annotations

import base64
import json
import urllib.parse
from typing import Any, Mapping

import pytest

from nvoos_mcp_client import Response, Token, TokenError, TokenProvider
from nvoos_mcp_client._auth import PkcePair, authorization_url, validate_issuer

ISSUER = "https://idp.test/"
TOKEN_ENDPOINT = "https://idp.test/oauth/token"
RESOURCE = "https://mcp.test/wp-json/mcp-ai/v1/mcp"
CLIENT_ID = "pilot-agent"
SECRET = "s3cr3t-value"

# RFC 7636 Appendix B.
RFC_VERIFIER = "dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk"
RFC_CHALLENGE = "E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM"


class FakeTransport:
    """Records calls and replays prepared responses in order."""

    def __init__(self, *responses: Response) -> None:
        self._responses = list(responses)
        self.calls: list[dict[str, Any]] = []

    def __call__(self, url: str, init: Mapping[str, Any]) -> Response:
        self.calls.append({"url": url, "init": init})

        return self._responses.pop(0)


def token_response(**overrides: Any) -> Response:
    payload = {
        "access_token": "tok-1",
        "token_type": "Bearer",
        "expires_in": 3600,
        "scope": "db:read",
    }
    payload.update(overrides)

    return Response(status=200, status_text="OK", body=json.dumps(payload))


def provider(transport: Any, **overrides: Any) -> TokenProvider:
    kwargs = {
        "issuer": ISSUER,
        "token_endpoint": TOKEN_ENDPOINT,
        "client_id": CLIENT_ID,
        "resource": RESOURCE,
        "client_secret": SECRET,
        "transport": transport,
    }
    kwargs.update(overrides)

    return TokenProvider(**kwargs)


def body_of(call: Mapping[str, Any]) -> dict[str, list[str]]:
    return urllib.parse.parse_qs(str(call["init"]["body"]))


def test_pkce_matches_the_rfc7636_appendix_b_vector() -> None:
    pair = PkcePair.from_verifier(RFC_VERIFIER)

    assert pair.challenge == RFC_CHALLENGE
    assert pair.method == "S256"


def test_pkce_generate_is_s256_and_long_enough() -> None:
    pair = PkcePair.generate()

    assert pair.method == "S256"
    assert len(pair.verifier) >= 43
    assert pair.challenge == PkcePair.from_verifier(pair.verifier).challenge


def test_authorization_url_carries_resource_state_and_challenge() -> None:
    pair = PkcePair.from_verifier(RFC_VERIFIER)
    url = authorization_url(
        authorization_endpoint="https://idp.test/authorize",
        client_id=CLIENT_ID,
        redirect_uri="https://app.test/callback",
        resource=RESOURCE,
        pkce=pair,
        state="xyz",
        scope="db:read",
    )

    query = urllib.parse.parse_qs(urllib.parse.urlparse(url).query)

    assert query["response_type"] == ["code"]
    assert query["resource"] == [RESOURCE]
    assert query["code_challenge"] == [RFC_CHALLENGE]
    assert query["code_challenge_method"] == ["S256"]
    assert query["state"] == ["xyz"]
    assert query["scope"] == ["db:read"]


def test_authorization_url_appends_to_an_existing_query() -> None:
    url = authorization_url(
        authorization_endpoint="https://idp.test/authorize?tenant=t1",
        client_id=CLIENT_ID,
        redirect_uri="https://app.test/callback",
        resource=RESOURCE,
        pkce=PkcePair.generate(),
        state="xyz",
    )

    query = urllib.parse.parse_qs(urllib.parse.urlparse(url).query)

    assert query["tenant"] == ["t1"]
    assert query["resource"] == [RESOURCE]


def test_validate_issuer_accepts_a_trailing_slash_and_rejects_another() -> None:
    validate_issuer("https://idp.test", ISSUER)

    with pytest.raises(TokenError) as caught:
        validate_issuer("https://other.test/", ISSUER)

    assert caught.value.error == "issuer_mismatch"


def test_token_repr_redacts_the_access_token() -> None:
    token = Token(access_token="super-secret-token", expires_at=4_600.0)

    rendered = repr(token)

    assert "super-secret-token" not in rendered
    assert "***" in rendered


def test_token_expiry_uses_the_skew() -> None:
    token = Token(access_token="x", expires_at=100.0)

    assert token.expired(now=60.0, skew=30.0) is False
    assert token.expired(now=80.0, skew=30.0) is True
    assert Token(access_token="x").expired(now=10_000.0) is False


def test_client_credentials_uses_basic_auth_and_the_resource_indicator() -> None:
    transport = FakeTransport(token_response())

    header = provider(transport).authorization_header()
    call = transport.calls[0]
    form = body_of(call)

    assert header == "Bearer tok-1"
    assert call["url"] == TOKEN_ENDPOINT
    assert form["grant_type"] == ["client_credentials"]
    assert form["resource"] == [RESOURCE]
    assert "client_id" not in form

    scheme, _, encoded = str(call["init"]["headers"]["authorization"]).partition(" ")
    assert scheme == "Basic"
    assert base64.b64decode(encoded).decode() == f"{CLIENT_ID}:{SECRET}"


def test_a_public_client_sends_the_identifier_in_the_body() -> None:
    transport = FakeTransport(token_response())

    provider(transport, client_secret=None).token()

    call = transport.calls[0]

    assert body_of(call)["client_id"] == [CLIENT_ID]
    assert "authorization" not in call["init"]["headers"]


def test_a_token_is_cached_until_it_expires() -> None:
    transport = FakeTransport(token_response(), token_response())

    client = provider(transport)

    assert client.token().access_token == "tok-1"
    assert client.token().access_token == "tok-1"
    assert len(transport.calls) == 1


def test_force_fetches_a_new_token() -> None:
    transport = FakeTransport(token_response(), token_response(access_token="tok-2"))

    client = provider(transport)

    assert client.token().access_token == "tok-1"
    assert client.token(force=True).access_token == "tok-2"
    assert len(transport.calls) == 2


def test_the_skew_refetches_before_expiry() -> None:
    now = [1_000.0]
    transport = FakeTransport(token_response(), token_response(access_token="tok-2"))

    client = provider(transport, clock=lambda: now[0], skew=30.0)

    assert client.token().access_token == "tok-1"

    now[0] = 4_560.0  # 4,570 < 4,600: still inside the token's life.
    assert client.token().access_token == "tok-1"

    now[0] = 4_571.0  # 4,601 >= 4,600: inside the skew, so refresh.
    assert client.token().access_token == "tok-2"
    assert len(transport.calls) == 2


def test_invalidate_drops_the_cached_token() -> None:
    transport = FakeTransport(token_response(), token_response(access_token="tok-2"))

    client = provider(transport)

    assert client.token().access_token == "tok-1"

    client.invalidate()

    assert client.token().access_token == "tok-2"


def test_the_cache_key_is_keyed_by_issuer_first() -> None:
    transport = FakeTransport(token_response())

    client = provider(transport)

    assert client.cache_key[0] == ISSUER

    other = provider(FakeTransport(token_response()), issuer="https://other.test/")

    assert other.cache_key != client.cache_key


def test_headers_returns_a_bearer_value() -> None:
    transport = FakeTransport(token_response())

    assert provider(transport).headers() == {"authorization": "Bearer tok-1"}


def test_a_token_error_carries_the_code_and_not_the_secret() -> None:
    transport = FakeTransport(
        Response(
            status=400,
            status_text="Bad Request",
            body=json.dumps(
                {
                    "error": "invalid_target",
                    "error_description": "resource not registered for this client",
                    "echo": SECRET,
                }
            ),
        )
    )

    with pytest.raises(TokenError) as caught:
        provider(transport).token()

    message = str(caught.value)

    assert caught.value.error == "invalid_target"
    assert "invalid_target" in message
    assert SECRET not in message
    assert "echo" not in message


def test_a_response_without_an_access_token_is_an_error() -> None:
    transport = FakeTransport(Response(status=200, status_text="OK", body=json.dumps({"token_type": "Bearer"})))

    with pytest.raises(TokenError) as caught:
        provider(transport).token()

    assert caught.value.error == "invalid_response"


def test_a_non_json_error_body_still_raises_a_token_error() -> None:
    transport = FakeTransport(Response(status=502, status_text="Bad Gateway", body="<html>nope</html>"))

    with pytest.raises(TokenError) as caught:
        provider(transport).token()

    assert caught.value.error == "http_error"


def test_a_response_without_expires_in_gets_a_conservative_lifetime() -> None:
    now = [1_000.0]
    transport = FakeTransport(
        token_response(expires_in=None),
        token_response(access_token="tok-2", expires_in=None),
    )

    client = provider(transport, clock=lambda: now[0])

    token = client.token()

    assert token.expires_at == 1_000.0 + 300.0

    now[0] = 1_200.0  # Inside the assumed lifetime: cached.
    assert client.token().access_token == "tok-1"
    assert len(transport.calls) == 1


def test_basic_auth_form_encodes_special_characters() -> None:
    transport = FakeTransport(token_response())

    provider(transport, client_secret="p@ss:/ word").token()

    encoded = str(transport.calls[0]["init"]["headers"]["authorization"]).partition(" ")[2]
    decoded = base64.b64decode(encoded).decode()

    assert decoded == f"{CLIENT_ID}:p%40ss%3A%2F+word"


def test_the_four_required_facts_are_enforced() -> None:
    with pytest.raises(ValueError):
        TokenProvider(issuer="", token_endpoint=TOKEN_ENDPOINT, client_id=CLIENT_ID, resource=RESOURCE)
