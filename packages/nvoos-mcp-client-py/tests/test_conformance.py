# SPDX-License-Identifier: MIT
"""Run the shared conformance vectors against the Python client.

These vectors are a byte-copy of the TypeScript package's, and the TypeScript
package runs the same file. Neither language may edit the vectors to suit its
own behaviour — a vector only one language satisfies is a contract defect, not a
passing test.

The runner is deliberately dumb: it constructs a client, records the request,
and compares literal values. Anything that needs to know the client's internals
belongs in ``test_client.py``, not here.
"""

from __future__ import annotations

import json
from pathlib import Path
from typing import Any, Callable

import pytest

from nvoos_mcp_client import (
    McpAuthError,
    McpInputRequiredError,
    McpProtocolError,
    McpToolError,
    Response,
    create_mcp_client,
)

VECTOR_FILE = Path(__file__).resolve().parents[1] / "conformance" / "wire.json"
VECTORS: dict[str, Any] = json.loads(VECTOR_FILE.read_text(encoding="utf-8"))

CASES: list[dict[str, Any]] = VECTORS["cases"]

ERROR_TYPES: dict[str, type[Exception]] = {
    "McpAuthError": McpAuthError,
    "McpInputRequiredError": McpInputRequiredError,
    "McpProtocolError": McpProtocolError,
    "McpToolError": McpToolError,
}

# The vectors name options in the TypeScript spelling. Map them explicitly rather
# than ignoring unknown keys: a silently ignored option would let a vector pass
# without testing anything.
OPTION_KEYS = {
    "endpoint": "endpoint",
    "protocolVersion": "protocol_version",
    "headers": "headers",
    "unauthorizedMessage": "unauthorized_message",
}


def _record(response: dict[str, Any]) -> tuple[Callable[..., Response], list[dict[str, Any]]]:
    """Build a recording transport for one vector's mocked response."""
    calls: list[dict[str, Any]] = []

    def transport(url: str, init: dict[str, Any]) -> Response:
        calls.append({"url": url, "init": init})
        return Response(
            status=response["status"],
            status_text=response.get("statusText", ""),
            body=json.dumps(response.get("body")),
        )

    return transport, calls


def _options(case: dict[str, Any]) -> dict[str, Any]:
    """Translate a vector's options into Python keyword arguments."""
    raw = case.get("options") or {}
    unknown = sorted(set(raw) - set(OPTION_KEYS))
    assert not unknown, f"{case['name']}: unrecognised option(s) {unknown}"
    return {OPTION_KEYS[key]: value for key, value in raw.items()}


def _tool(case: dict[str, Any]) -> str:
    """Resolve the tool a call case names."""
    explicit = case.get("tool")
    if explicit:
        return explicit

    return case["expectRequest"]["body"]["params"]["name"]


def test_vector_file_is_complete() -> None:
    """The vector file itself is intact and self-describing."""
    assert VECTORS["version"] == 1
    assert VECTORS["protocolVersion"] == "2026-07-28"
    assert len(CASES) >= 20, f"expected at least 20 cases, found {len(CASES)}"
    assert VECTORS["knownDeviations"], (
        "a deviation must be recorded, not silently conformed to"
    )

    for case in CASES:
        assert isinstance(case.get("name"), str), "every case is named"
        assert case.get("op") in ("call", "list"), f"{case['name']}: op"
        assert isinstance(case.get("id"), str), f"{case['name']}: id"
        assert "expect" in case, f"{case['name']}: expect"

        for key in case.get("expectRequest", {}).get("tsOnly", {}):
            assert key == "absentTransportKeys", (
                f"{case['name']}: tsOnly assertion {key!r} has no Python analogue "
                "and would be skipped without notice"
            )


@pytest.mark.parametrize("case", CASES, ids=[case["name"] for case in CASES])
def test_vector(case: dict[str, Any]) -> None:
    """One vector: assert the request and the outcome."""
    transport, calls = _record(case["response"])
    client = create_mcp_client(
        **_options(case),
        transport=transport,
        generate_id=lambda: case["id"],
    )

    if case["op"] == "call":
        tool = _tool(case)
        args = case.get("args")

        def invoke() -> Any:
            return client.call_tool(tool, args)
    else:
        cursor = (case.get("args") or {}).get("cursor")

        def invoke() -> Any:
            return client.list_tools(cursor)

    if "throws" in case["expect"]:
        spec = case["expect"]["throws"]
        expected = ERROR_TYPES.get(spec["type"])
        assert expected is not None, f"{case['name']}: unknown error type {spec['type']}"

        with pytest.raises(expected) as caught:
            invoke()

        assert str(caught.value) == spec["message"], f"{case['name']}: message"

        if "code" in spec:
            assert getattr(caught.value, "code", None) == spec["code"], (
                f"{case['name']}: code"
            )

        if "requests" in spec:
            assert caught.value.requests == spec["requests"], (
                f"{case['name']}: requests"
            )
    else:
        assert invoke() == case["expect"]["resolves"], f"{case['name']}: value"

    expected_request = case.get("expectRequest")
    if not expected_request:
        return

    assert len(calls) == 1, f"{case['name']}: one request"
    call = calls[0]
    init = call["init"]

    assert call["url"] == expected_request["url"], f"{case['name']}: url"
    assert init["method"] == expected_request["method"], f"{case['name']}: method"
    assert init["headers"] == expected_request["headers"], f"{case['name']}: headers"
    assert json.loads(init["body"]) == expected_request["body"], f"{case['name']}: body"
