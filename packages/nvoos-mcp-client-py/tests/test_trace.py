# SPDX-License-Identifier: MIT
"""Trace propagation: the header that lets an audit row be joined to a log line.

The server records the **trace-id component** of ``traceparent``, not the whole
header, so the assertion that matters is that the client sends a real
version-00 value and that the identifier survives the round trip.
"""

from __future__ import annotations

import re
from typing import Any, Mapping

import pytest

from nvoos_mcp_client import (
    Response,
    create_mcp_client,
    format_traceparent,
    new_trace_id,
)

TRACE_ID = "4bf92f3577b34da6a3ce929d0e0e4736"
PARENT_ID = "00f067aa0ba902b7"


class RecordingTransport:
    """Captures request headers and returns a minimal successful tools/call."""

    def __init__(self) -> None:
        self.calls: list[Mapping[str, Any]] = []

    def __call__(self, url: str, init: Mapping[str, Any]) -> Response:
        self.calls.append(init)

        return Response(
            status=200,
            status_text="OK",
            body='{"jsonrpc":"2.0","id":"1","result":{"structuredContent":{"ok":true}}}',
        )


def headers_of(transport: RecordingTransport) -> Mapping[str, str]:
    return dict(transport.calls[0]["headers"])


def test_new_trace_id_is_32_lowercase_hex() -> None:
    trace_id = new_trace_id()

    assert re.fullmatch(r"[0-9a-f]{32}", trace_id)
    assert trace_id != "0" * 32
    assert trace_id != new_trace_id()


def test_format_traceparent_builds_the_version_00_shape() -> None:
    value = format_traceparent(TRACE_ID, parent_id=PARENT_ID)

    assert value == f"00-{TRACE_ID}-{PARENT_ID}-01"


def test_format_traceparent_sets_the_sampled_flag() -> None:
    assert format_traceparent(TRACE_ID, parent_id=PARENT_ID, sampled=False).endswith("-00")


def test_format_traceparent_normalises_case() -> None:
    assert format_traceparent(TRACE_ID.upper(), parent_id=PARENT_ID.upper()).startswith(
        f"00-{TRACE_ID}-{PARENT_ID}"
    )


@pytest.mark.parametrize(
    "bad",
    [
        "",
        "abc",
        "0" * 32,
        "g" * 32,
        "4bf92f3577b34da6a3ce929d0e0e473",
        "4bf92f3577b34da6a3ce929d0e0e473699",
    ],
)
def test_format_traceparent_rejects_a_bad_trace_id(bad: str) -> None:
    with pytest.raises(ValueError):
        format_traceparent(bad)


def test_format_traceparent_rejects_a_zero_parent_id() -> None:
    with pytest.raises(ValueError):
        format_traceparent(TRACE_ID, parent_id="0" * 16)


def test_a_trace_id_adds_a_traceparent_header() -> None:
    transport = RecordingTransport()
    client = create_mcp_client(endpoint="https://x.test/mcp", transport=transport, trace_id=TRACE_ID)

    client.call_tool("tokens_get", {"include_groups": False})

    value = headers_of(transport)["traceparent"]

    assert value.startswith(f"00-{TRACE_ID}-")
    assert value.endswith("-01")


def test_each_call_gets_its_own_parent_id() -> None:
    transport = RecordingTransport()
    client = create_mcp_client(endpoint="https://x.test/mcp", transport=transport, trace_id=TRACE_ID)

    client.call_tool("a")
    client.call_tool("b")

    first = str(transport.calls[0]["headers"]["traceparent"]).split("-")[2]
    second = str(transport.calls[1]["headers"]["traceparent"]).split("-")[2]

    assert first != second


def test_without_a_trace_id_no_header_is_sent() -> None:
    transport = RecordingTransport()
    client = create_mcp_client(endpoint="https://x.test/mcp", transport=transport)

    client.call_tool("a")

    assert "traceparent" not in headers_of(transport)


def test_a_bad_trace_id_fails_before_the_request() -> None:
    transport = RecordingTransport()
    client = create_mcp_client(endpoint="https://x.test/mcp", transport=transport, trace_id="nope")

    with pytest.raises(ValueError):
        client.call_tool("a")

    assert transport.calls == []
