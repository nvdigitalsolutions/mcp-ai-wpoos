# SPDX-License-Identifier: MIT
"""The typed error taxonomy.

Five classes, one per failure the wire can produce, so a caller can branch on
the type instead of matching message text. The split matters: an auth failure is
recoverable by signing in, a protocol failure is recoverable by retrying, and a
tool failure is recoverable by changing the arguments — collapsing them into one
exception throws that information away.
"""

from __future__ import annotations

from typing import Any


class McpError(Exception):
    """Base class for every error this client raises."""


class McpAuthError(McpError):
    """HTTP 401 — the caller is not authorised for this tool."""


class McpProtocolError(McpError):
    """Transport or JSON-RPC protocol failure."""


class McpToolError(McpError):
    """The server returned a JSON-RPC error object for the call."""

    def __init__(self, message: str, code: int | None = None) -> None:
        super().__init__(message)
        self.code = code


class McpInputRequiredError(McpProtocolError):
    """MRTR (SEP-2322): the server needs answers before it can finish the call.

    A client cannot invent them, so this is surfaced rather than retried.
    """

    def __init__(self, message: str, requests: list[Any] | None = None) -> None:
        super().__init__(message)
        self.requests: list[Any] = list(requests or [])


__all__ = [
    "McpAuthError",
    "McpError",
    "McpInputRequiredError",
    "McpProtocolError",
    "McpToolError",
]
