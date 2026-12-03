# SPDX-License-Identifier: MIT
"""MCP Streamable HTTP client for the ``2026-07-28`` dialect.

This is a port of ``packages/nvoos-mcp-client``, and the port is deliberate
rather than mechanical: the shared contract is
``conformance/wire.json``, not the TypeScript source. Two consequences follow.

First, the vector file is the specification. If the two implementations ever
disagree, the vectors win and the implementation that drifted is the defect —
which is exactly the property Phase 4 exists to prove: the contract is
language-neutral, not TypeScript-shaped.

Second, two TypeScript concepts have no Python analogue and are therefore
absent rather than imitated. There is no ``credentials`` option, because that is
a browser cookie mode. And ``crypto.randomUUID`` becomes an injectable
``generate_id`` callable, which is the same seam the TypeScript client grew so
that conformance vectors can pin the JSON-RPC id.

Transport is injectable for the same reason ``fetch`` is in TypeScript: a test
must be able to assert the request without a socket, and a caller behind a
proxy or a custom TLS policy must be able to supply its own. The default is
``urllib`` from the standard library, so the package has no runtime
dependencies.
"""

from __future__ import annotations

import json
import re
import secrets
import urllib.error
import urllib.request
import uuid
from dataclasses import dataclass, field
from typing import Any, Callable, Mapping

from ._errors import (
    McpAuthError,
    McpError,
    McpInputRequiredError,
    McpProtocolError,
    McpToolError,
)

__all__ = [
    "DEFAULT_ENDPOINT",
    "DEFAULT_PROTOCOL",
    "DEFAULT_UNAUTHORIZED_MESSAGE",
    "McpClient",
    "Response",
    "Transport",
    "create_mcp_client",
    "mcp_call",
    "urllib_transport",
]

# Protocol revision this client speaks unless told otherwise.
DEFAULT_PROTOCOL = "2026-07-28"

# Endpoint the Astro Bridge's ``/manage`` SPA serves.
#
# A *path*, not an absolute URL, because that is what the browser client needs
# and what the conformance vectors pin. A server-side caller must pass an
# absolute endpoint; ``urllib_transport`` says so explicitly rather than
# failing obscurely.
DEFAULT_ENDPOINT = "/mcp"

# Message carried by :class:`McpAuthError` by default.
DEFAULT_UNAUTHORIZED_MESSAGE = (
    "write tools require a manager session — sign in again"
)

# Seconds before the default transport gives up.
DEFAULT_TIMEOUT = 30.0


@dataclass(frozen=True)
class Response:
    """A transport response, shaped to match the ``fetch`` surface the port needs.

    ``fetch`` resolves for every HTTP status and only rejects on a transport
    error; ``urllib`` raises on 4xx/5xx. Normalising to this dataclass keeps the
    status-handling logic identical in both languages.
    """

    status: int
    status_text: str = ""
    body: str = ""

    @property
    def ok(self) -> bool:
        """Whether the status is in the 2xx range."""
        return 200 <= self.status < 300

    def json(self) -> Any:
        """Decode the body as JSON."""
        return json.loads(self.body) if self.body else None


"""``(url, init) -> Response``. ``init`` carries ``method``, ``headers``, ``body``."""
Transport = Callable[[str, Mapping[str, Any]], Response]


def urllib_transport(
    url: str,
    init: Mapping[str, Any],
    *,
    timeout: float = DEFAULT_TIMEOUT,
) -> Response:
    """Default transport, on ``urllib`` so the package stays dependency-free.

    :param url: Absolute URL. A relative default endpoint is rejected here with
        an actionable message rather than an ``unknown url type`` from urllib.
    :param init: Request description — ``method``, ``headers``, ``body``.
    :param timeout: Socket timeout in seconds.
    :returns: A normalised :class:`Response`, including for 4xx/5xx.
    :raises ValueError: When ``url`` is not absolute.
    """
    if not url.lower().startswith(("http://", "https://")):
        raise ValueError(
            f"urllib_transport needs an absolute URL, got {url!r}. "
            "Pass an absolute endpoint to create_mcp_client()."
        )

    request = urllib.request.Request(
        url,
        data=str(init.get("body", "")).encode("utf-8"),
        headers=dict(init.get("headers") or {}),
        method=str(init.get("method", "POST")),
    )

    # Note for the reader comparing this with the TypeScript client: urllib
    # re-cases header names on the wire (`MCP-Protocol-Version` arrives as
    # `Mcp-protocol-version`, because `Request.header_items()` capitalises). HTTP
    # field names are case-insensitive (RFC 9110 s5.1) and every MCP server
    # lowercases before lookup, so this is a stdlib transport property rather than
    # a conformance gap. The request *contract* — which headers exist and what
    # they carry — is identical in both languages, and the vectors assert that
    # contract before any casing happens.

    try:
        with urllib.request.urlopen(request, timeout=timeout) as response:
            return Response(
                status=response.status,
                status_text=response.reason or "",
                body=response.read().decode("utf-8"),
            )
    except urllib.error.HTTPError as error:
        # Not an exception in fetch semantics, so not an exception here.
        return Response(
            status=error.code,
            status_text=error.reason or "",
            body=error.read().decode("utf-8"),
        )


def new_trace_id() -> str:
    """Return a fresh W3C trace id: 32 lowercase hex characters, never all zero.

    Use one per logical operation, not per request: pass it to
    :func:`create_mcp_client` so every call in the operation shares the id the
    server records in the audit chain.
    """
    while True:
        candidate = secrets.token_hex(16)

        if candidate != "0" * 32:
            return candidate


def format_traceparent(
    trace_id: str,
    *,
    parent_id: str | None = None,
    sampled: bool = True,
) -> str:
    """Build a version-00 ``traceparent`` header value.

    The format is ``version-traceid-parentid-flags``, with 32 lowercase hex for
    the trace id and 16 for the parent id; all-zero identifiers are forbidden by
    the specification. A parent id is generated per call when none is given,
    because each request is its own span.

    :param trace_id: 32 lowercase hex characters.
    :param parent_id: Optional 16 hex characters.
    :param sampled: Whether to set the sampled flag.
    :raises ValueError: When an identifier is malformed or all zero.
    """
    normalised = trace_id.strip().lower()

    if not re.fullmatch(r"[0-9a-f]{32}", normalised) or normalised == "0" * 32:
        raise ValueError(
            "trace_id must be 32 lowercase hex characters and not all zero; "
            "use new_trace_id()."
        )

    span = (parent_id or secrets.token_hex(8)).strip().lower()

    if not re.fullmatch(r"[0-9a-f]{16}", span) or span == "0" * 16:
        raise ValueError("parent_id must be 16 lowercase hex characters and not all zero.")

    flags = "01" if sampled else "00"

    return f"00-{normalised}-{span}-{flags}"


@dataclass
class McpClient:
    """A configured client. Build it with :func:`create_mcp_client`."""

    endpoint: str = DEFAULT_ENDPOINT
    protocol_version: str = DEFAULT_PROTOCOL
    headers: Mapping[str, str] = field(default_factory=dict)
    unauthorized_message: str = DEFAULT_UNAUTHORIZED_MESSAGE
    transport: Transport = urllib_transport
    generate_id: Callable[[], str] = lambda: str(uuid.uuid4())
    validate_result: Callable[[str, Any], None] | None = None
    trace_id: str | None = None

    def _meta(self) -> dict[str, Any]:
        """The per-request ``_meta`` envelope every request must carry."""
        return {
            "io.modelcontextprotocol/protocolVersion": self.protocol_version,
            "io.modelcontextprotocol/clientCapabilities": {},
        }

    def _request(
        self,
        method: str,
        params: Mapping[str, Any],
        per_call: Mapping[str, str],
    ) -> Mapping[str, Any]:
        """Perform one JSON-RPC request and apply status/error handling."""
        headers = {
            **self.headers,
            "accept": "application/json",
            "content-type": "application/json",
            "MCP-Protocol-Version": self.protocol_version,
            **per_call,
        }

        if self.trace_id:
            # A fresh parent-id per request: each call is its own span, and the
            # server records the trace-id component, so the audit row and the
            # caller's log share one identifier.
            headers["traceparent"] = format_traceparent(self.trace_id)

        body = json.dumps(
            {
                "jsonrpc": "2.0",
                "id": self.generate_id(),
                "method": method,
                "params": params,
            },
            ensure_ascii=False,
            separators=(",", ":"),
        )

        response = self.transport(
            self.endpoint, {"method": "POST", "headers": headers, "body": body}
        )

        if response.status == 401:
            raise McpAuthError(self.unauthorized_message)

        if not response.ok:
            raise McpProtocolError(
                response.status_text or f"HTTP {response.status}"
            )

        envelope = response.json()

        if not isinstance(envelope, Mapping):
            raise McpProtocolError("response body is not a JSON object")

        error = envelope.get("error")

        if isinstance(error, Mapping):
            raise McpToolError(
                error.get("message") or "MCP tool call failed",
                error.get("code"),
            )

        return envelope

    def call_tool(self, tool: str, args: Mapping[str, Any] | None = None) -> Any:
        """Call one tool and return its value.

        Resolution order matches the TypeScript client: ``structuredContent``
        first, then the first text content entry parsed as JSON, then the raw
        ``result``. Anything else would make the two languages return different
        values for the same response.

        :param tool: Tool name.
        :param args: Tool arguments.
        :returns: The tool's value.
        :raises McpInputRequiredError: When the server needs answers first.
        """
        envelope = self._request(
            "tools/call",
            {"name": tool, "arguments": dict(args or {}), "_meta": self._meta()},
            {"Mcp-Method": "tools/call", "Mcp-Name": tool},
        )

        result = envelope.get("result")

        if isinstance(result, Mapping) and result.get("resultType") == "input_required":
            requests = result.get("requests")
            raise McpInputRequiredError(
                "tool requires additional input",
                requests if isinstance(requests, list) else [],
            )

        if isinstance(result, Mapping) and result.get("structuredContent") is not None:
            value = result["structuredContent"]
        else:
            content = result.get("content") if isinstance(result, Mapping) else None
            first = content[0] if isinstance(content, list) and content else None

            if isinstance(first, Mapping) and isinstance(first.get("text"), str):
                value = json.loads(first["text"])
            else:
                value = result

        if self.validate_result is not None:
            self.validate_result(tool, value)

        return value

    def list_tools(self, cursor: str | None = None) -> dict[str, Any]:
        """Return one page of the tool catalogue.

        ``nextCursor`` is omitted from the result when absent, rather than being
        present as ``None``: a caller doing ``"nextCursor" in page`` must get the
        same answer in both languages.

        :param cursor: Optional pagination cursor.
        :returns: ``{"tools": [...]}`` plus ``nextCursor`` when there is one.
        """
        params: dict[str, Any] = {}
        if cursor:
            params["cursor"] = cursor
        params["_meta"] = self._meta()

        envelope = self._request(
            "tools/list", params, {"Mcp-Method": "tools/list"}
        )

        page = envelope.get("result") or {"tools": []}
        page = page if isinstance(page, Mapping) else {}
        tools = page.get("tools")

        result: dict[str, Any] = {
            "tools": tools if isinstance(tools, list) else []
        }

        if page.get("nextCursor"):
            result["nextCursor"] = page["nextCursor"]

        return result


def create_mcp_client(
    *,
    endpoint: str = DEFAULT_ENDPOINT,
    protocol_version: str = DEFAULT_PROTOCOL,
    headers: Mapping[str, str] | None = None,
    unauthorized_message: str = DEFAULT_UNAUTHORIZED_MESSAGE,
    transport: Transport | None = None,
    generate_id: Callable[[], str] | None = None,
    validate_result: Callable[[str, Any], None] | None = None,
    trace_id: str | None = None,
) -> McpClient:
    """Build a client. Every argument has a behaviour-preserving default.

    :param endpoint: Endpoint URL. Default ``/mcp`` (a path).
    :param protocol_version: Protocol revision. Default ``2026-07-28``.
    :param headers: Extra headers (auth). Protocol headers always win.
    :param unauthorized_message: Message carried by :class:`McpAuthError`.
    :param transport: ``(url, init) -> Response``. Default :func:`urllib_transport`.
    :param generate_id: JSON-RPC id generator. Default ``uuid4``.
    :param validate_result: Optional ``(tool, value)`` validator.
    :param trace_id: W3C trace id (32 lowercase hex). When set, every request
        carries a ``traceparent`` and the server records this id in the audit
        chain, so the caller can join its own log to the audit row.
    :returns: A configured client.
    """
    return McpClient(
        endpoint=endpoint,
        protocol_version=protocol_version,
        headers=dict(headers or {}),
        unauthorized_message=unauthorized_message,
        transport=transport or urllib_transport,
        generate_id=generate_id or (lambda: str(uuid.uuid4())),
        validate_result=validate_result,
        trace_id=trace_id,
    )


def mcp_call(tool: str, args: Mapping[str, Any] | None = None) -> Any:
    """Call one tool using a default client.

    :param tool: Tool name.
    :param args: Tool arguments.
    :returns: The tool's value.
    """
    return create_mcp_client().call_tool(tool, args)
