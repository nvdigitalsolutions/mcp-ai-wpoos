# SPDX-License-Identifier: MIT
"""MCP Streamable HTTP client for the ``2026-07-28`` dialect.

Zero runtime dependencies, standard library only. The wire contract is
``conformance/wire.json``, shared byte-for-byte with the TypeScript package of
the same name; see :mod:`nvoos_mcp_client._client` for why the port is a
re-derivation from the vectors rather than a translation of the source.

    >>> from nvoos_mcp_client import create_mcp_client
    >>> client = create_mcp_client(endpoint="https://example.test/mcp")
    >>> client.list_tools()["tools"][0]["name"]

Errors are typed so a caller can branch on the failure rather than the message:

    >>> from nvoos_mcp_client import McpAuthError, McpToolError

``McpAuthError`` means sign in again. ``McpProtocolError`` means retry.
``McpToolError`` means change the arguments. ``McpInputRequiredError`` means the
server needs an answer the client cannot invent.
"""

from __future__ import annotations

from ._client import (
    DEFAULT_ENDPOINT,
    DEFAULT_PROTOCOL,
    DEFAULT_UNAUTHORIZED_MESSAGE,
    McpClient,
    Response,
    Transport,
    create_mcp_client,
    mcp_call,
    urllib_transport,
)
from ._errors import (
    McpAuthError,
    McpError,
    McpInputRequiredError,
    McpProtocolError,
    McpToolError,
)

__version__ = "0.1.0a1"

__all__ = [
    "DEFAULT_ENDPOINT",
    "DEFAULT_PROTOCOL",
    "DEFAULT_UNAUTHORIZED_MESSAGE",
    "McpAuthError",
    "McpClient",
    "McpError",
    "McpInputRequiredError",
    "McpProtocolError",
    "McpToolError",
    "Response",
    "Transport",
    "__version__",
    "create_mcp_client",
    "mcp_call",
    "urllib_transport",
]
