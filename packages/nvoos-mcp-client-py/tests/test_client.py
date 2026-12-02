# SPDX-License-Identifier: MIT
"""Behaviour the vectors cannot express: the real transport, and copy drift.

The conformance vectors replace the transport with a recording stub, which is
what makes them language-neutral — but it also means nothing in that file proves
the default transport works. These tests close that gap over a real socket
against a local server, and they assert the header *casing* survives, which HTTP
permits a client to change and a stricter intermediary may not.
"""

from __future__ import annotations

import json
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from typing import Any, Iterator

import pytest

from nvoos_mcp_client import (
    McpAuthError,
    McpProtocolError,
    Response,
    create_mcp_client,
    urllib_transport,
)

# Requests the local server has seen, newest last.
SEEN: list[dict[str, Any]] = []


class _Handler(BaseHTTPRequestHandler):
    """Minimal JSON-RPC responder: echo for calls, a page for lists, 401 for one name."""

    protocol_version = "HTTP/1.1"

    def do_POST(self) -> None:  # noqa: N802 - BaseHTTPRequestHandler's spelling
        """Handle one JSON-RPC request."""
        length = int(self.headers.get("Content-Length") or 0)
        payload = json.loads(self.rfile.read(length).decode("utf-8"))
        SEEN.append(
            {"headers": dict(self.headers.items()), "payload": payload}
        )

        name = payload.get("params", {}).get("name")

        if name == "denied":
            self.send_response(401)
            self.send_header("Content-Length", "0")
            self.end_headers()
            return

        if payload.get("method") == "tools/list":
            result: dict[str, Any] = {
                "resultType": "complete",
                "tools": [{"name": "tokens_get"}],
                "nextCursor": "n1",
            }
        else:
            result = {"resultType": "complete", "structuredContent": {"echo": name}}

        body = json.dumps(
            {"jsonrpc": "2.0", "id": payload.get("id"), "result": result}
        ).encode("utf-8")

        self.send_response(200)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, *args: Any) -> None:
        """Silence the default stderr access log."""


@pytest.fixture()
def endpoint() -> Iterator[str]:
    """Serve on a free loopback port for the duration of one test."""
    SEEN.clear()
    server = ThreadingHTTPServer(("127.0.0.1", 0), _Handler)
    thread = threading.Thread(target=server.serve_forever, daemon=True)
    thread.start()

    try:
        yield f"http://127.0.0.1:{server.server_address[1]}/mcp"
    finally:
        server.shutdown()
        server.server_close()
        thread.join(timeout=5)


def test_urllib_transport_rejects_a_relative_url() -> None:
    """A path endpoint is a browser concept; say so rather than failing obscurely."""
    with pytest.raises(ValueError) as caught:
        urllib_transport("/mcp", {"method": "POST", "headers": {}, "body": "{}"})

    assert "absolute URL" in str(caught.value)


def test_call_tool_round_trip(endpoint: str) -> None:
    """A real POST returns the server's structuredContent."""
    client = create_mcp_client(endpoint=endpoint)

    assert client.call_tool("tokens_get", {"include_groups": False}) == {
        "echo": "tokens_get"
    }


def test_the_wire_carries_the_sep_2243_headers(endpoint: str) -> None:
    """The required headers reach the wire, compared case-insensitively.

    urllib re-cases field names (`MCP-Protocol-Version` arrives as
    `Mcp-protocol-version`), which RFC 9110 permits and every MCP server tolerates
    because it lowercases before lookup. The vector runner asserts the exact
    casing of the request contract before the transport sees it, so this test
    exists to prove the defaults are wired, not to pin spelling.
    """
    client = create_mcp_client(endpoint=endpoint, headers={"Authorization": "Bearer t"})

    client.call_tool("tokens_get")

    headers = {name.lower(): value for name, value in SEEN[0]["headers"].items()}

    assert headers["authorization"] == "Bearer t"
    assert headers["mcp-protocol-version"] == "2026-07-28"
    assert headers["mcp-method"] == "tools/call"
    assert headers["mcp-name"] == "tokens_get"
    assert headers["content-type"] == "application/json"

    payload = SEEN[0]["payload"]

    assert payload["jsonrpc"] == "2.0"
    assert payload["params"]["_meta"]["io.modelcontextprotocol/protocolVersion"] == (
        "2026-07-28"
    )
    assert payload["params"]["_meta"]["io.modelcontextprotocol/clientCapabilities"] == {}


def test_a_401_raises_the_auth_error(endpoint: str) -> None:
    """urllib raises on 4xx; the transport must normalise it into a Response."""
    client = create_mcp_client(endpoint=endpoint, unauthorized_message="sign in")

    with pytest.raises(McpAuthError) as caught:
        client.call_tool("denied")

    assert str(caught.value) == "sign in"


def test_list_tools_round_trip_keeps_the_cursor(endpoint: str) -> None:
    """Pagination survives the real transport."""
    page = create_mcp_client(endpoint=endpoint).list_tools()

    assert page == {"tools": [{"name": "tokens_get"}], "nextCursor": "n1"}
    assert SEEN[0]["payload"]["params"].get("cursor") is None


def test_a_cursor_is_forwarded(endpoint: str) -> None:
    """A supplied cursor reaches the body."""
    create_mcp_client(endpoint=endpoint).list_tools("n1")

    assert SEEN[0]["payload"]["params"]["cursor"] == "n1"


def test_validate_result_receives_the_value(endpoint: str) -> None:
    """The validator seam is called with the resolved value."""
    seen: list[tuple[str, Any]] = []

    client = create_mcp_client(
        endpoint=endpoint,
        validate_result=lambda tool, value: seen.append((tool, value)),
    )

    client.call_tool("tokens_get")

    assert seen == [("tokens_get", {"echo": "tokens_get"})]


def test_a_non_ok_status_raises_a_protocol_error() -> None:
    """A 500 is a protocol failure, not an auth failure."""

    def failing(url: str, init: dict[str, Any]) -> Response:
        return Response(status=500, status_text="Server Error", body="")

    client = create_mcp_client(transport=failing)

    with pytest.raises(McpProtocolError) as caught:
        client.call_tool("tokens_get")

    assert str(caught.value) == "Server Error"


def test_vectors_match_canonical() -> None:
    """The copied vectors are byte-identical to the TypeScript package's."""
    canonical = (
        Path(__file__).resolve().parents[2]
        / "nvoos-mcp-client"
        / "conformance"
        / "wire.json"
    )
    copy = Path(__file__).resolve().parents[1] / "conformance" / "wire.json"

    if not canonical.is_file():
        pytest.skip("canonical vectors not present (installed wheel)")

    assert copy.read_bytes() == canonical.read_bytes(), (
        "conformance vectors drifted from packages/nvoos-mcp-client; "
        "run: python scripts/sync-vectors.py"
    )
