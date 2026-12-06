#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary
"""Read-only Streamable-HTTP facade for an ERPNext MCP server.

The upstream (``@hvgllc/hvgerp-mcp``) exposes 147 ERPNext tools, writes
included. V5's gate is "no write tool is enabled", and the NV oOS MCP app
config has no per-tool allowlist, so the gate has to live here: this process
speaks HTTP to NV oOS, speaks stdio to the upstream, and only ever lets the
curated read set through ``tools/list`` and ``tools/call``.

Two independent controls, deliberately:

1. **This allowlist.** A tool outside it is not listed and cannot be called.
2. **The ERPNext API user.** It holds a read-only role, so even a mistake here
   is refused by ERPNext with 403 (verified in V5).

The upstream is a separate MIT-licensed package invoked as a child process; no
upstream code is copied into this file.

Environment:
  MCP_AUTH_TOKEN        required bearer token NV oOS must present.
  ERP_MCP_UPSTREAM      upstream command (default `npx -y @hvgllc/hvgerp-mcp@3.10.0`).
  ERPNEXT_URL           ERPNext base URL (forwarded to the upstream).
  ERPNEXT_API_KEY       read-only API key (forwarded).
  ERPNEXT_API_SECRET    read-only API secret (forwarded).
  MCP_READONLY_HOST     listen host (default 0.0.0.0).
  MCP_READONLY_PORT     listen port (default 8790).

Usage:
  MCP_AUTH_TOKEN=... ERPNEXT_URL=http://localhost:8090 \
  ERPNEXT_API_KEY=... ERPNEXT_API_SECRET=... python server.py
"""

from __future__ import annotations

import hmac
import json
import os
import shlex
import subprocess
import sys
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

#: The curated read set. Exact names only: a suffix/prefix rule would silently
#: admit a future write tool whose name happens to match.
ALLOWED_TOOLS = frozenset(
    {
        "erpnext_customer_list",
        "erpnext_customer_get",
        "erpnext_item_list",
        "erpnext_item_get",
        "erpnext_doc_list",
        "erpnext_doc_get",
        "erpnext_doctype_fields",
        "erpnext_company_list",
        "erpnext_supplier_list",
        "erpnext_sales_invoice_list",
        "erpnext_sales_invoice_get",
        "erpnext_stock_balance",
        "erpnext_whoami",
    }
)

UPSTREAM = shlex.split(
    os.environ.get("ERP_MCP_UPSTREAM", "npx -y @hvgllc/hvgerp-mcp@3.10.0")
)
AUTH_TOKEN = os.environ.get("MCP_AUTH_TOKEN", "")
HOST = os.environ.get("MCP_READONLY_HOST", "0.0.0.0")
PORT = int(os.environ.get("MCP_READONLY_PORT", "8790"))

PASSTHROUGH_ENV = ("ERPNEXT_URL", "ERPNEXT_API_KEY", "ERPNEXT_API_SECRET", "MCP_LOG_LEVEL")


class Upstream:
    """One stdio child, serialised request/response over newline JSON."""

    def __init__(self) -> None:
        env = {k: v for k, v in os.environ.items() if k not in PASSTHROUGH_ENV}
        for key in PASSTHROUGH_ENV:
            if os.environ.get(key):
                env[key] = os.environ[key]
        env.setdefault("MCP_LOG_LEVEL", "error")

        self._proc = subprocess.Popen(
            UPSTREAM,
            stdin=subprocess.PIPE,
            stdout=subprocess.PIPE,
            stderr=sys.stderr,
            text=True,
            bufsize=1,
            env=env,
        )
        self._lock = threading.Lock()
        self._next_id = 0

    def _read_until(self, request_id: int) -> dict:
        assert self._proc.stdout is not None
        while True:
            line = self._proc.stdout.readline()
            if line == "":
                raise RuntimeError("upstream closed stdout")
            line = line.strip()
            if not line:
                continue
            try:
                message = json.loads(line)
            except ValueError:
                continue
            if isinstance(message, dict) and message.get("id") == request_id:
                return message
            # Notifications and server-originated requests are not part of this
            # one-in/one-out bridge; dropping them is safe for a read tool set.

    def request(self, message: dict) -> dict:
        """Send one client message, return the upstream reply (or a synth reply)."""

        with self._lock:
            if message.get("id") is None:
                self._send(message)
                return {"jsonrpc": "2.0", "result": {}}

            self._next_id += 1
            internal_id = self._next_id
            forwarded = dict(message)
            forwarded["id"] = internal_id
            self._send(forwarded)
            reply = self._read_until(internal_id)
            reply["id"] = message.get("id")
            return reply

    def _send(self, message: dict) -> None:
        assert self._proc.stdin is not None
        self._proc.stdin.write(json.dumps(message) + "\n")
        self._proc.stdin.flush()

    def close(self) -> None:
        try:
            self._proc.terminate()
        except Exception:  # noqa: BLE001 - best effort on shutdown
            pass


UPSTREAM_CLIENT: Upstream | None = None


def _allowed(name: str) -> bool:
    return name in ALLOWED_TOOLS


def _filter_tools(result: dict) -> dict:
    tools = result.get("tools")
    if isinstance(tools, list):
        result["tools"] = [
            tool for tool in tools if isinstance(tool, dict) and _allowed(str(tool.get("name")))
        ]
    return result


def _rpc_error(message_id, code: int, text: str) -> dict:
    return {"jsonrpc": "2.0", "id": message_id, "error": {"code": code, "message": text}}


def reset_upstream() -> None:
    """Drop a broken child so the next request starts a fresh one."""

    global UPSTREAM_CLIENT
    if UPSTREAM_CLIENT is not None:
        UPSTREAM_CLIENT.close()
        UPSTREAM_CLIENT = None


def handle_rpc(message: dict) -> dict:
    global UPSTREAM_CLIENT
    if UPSTREAM_CLIENT is None:
        UPSTREAM_CLIENT = Upstream()

    method = str(message.get("method") or "")

    if method == "tools/call":
        params = message.get("params") if isinstance(message.get("params"), dict) else {}
        name = str(params.get("name") or "")
        if not _allowed(name):
            return _rpc_error(
                message.get("id"), -32602, f"Tool not enabled on this read-only server: {name}"
            )

    reply = UPSTREAM_CLIENT.request(message)

    if method == "tools/list" and isinstance(reply.get("result"), dict):
        reply["result"] = _filter_tools(reply["result"])

    return reply


class Handler(BaseHTTPRequestHandler):
    server_version = "nvoos-erpnext-readonly/0.1"

    #: HTTP/1.0 closes implicitly, which a proxying edge (Cloudflare tunnel)
    #: reports as an HTTP/2 PROTOCOL_ERROR on POST. HTTP/1.1 plus an explicit
    #: `Connection: close` is a clean close for every hop.
    protocol_version = "HTTP/1.1"

    def _send(self, status: int, payload: dict | None) -> None:
        body = b"" if payload is None else json.dumps(payload).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.send_header("Connection", "close")
        self.end_headers()
        if body:
            self.wfile.write(body)
        self.close_connection = True

    def _authorised(self) -> bool:
        if not AUTH_TOKEN:
            return False
        header = self.headers.get("Authorization", "")
        if not header.lower().startswith("bearer "):
            return False
        return hmac.compare_digest(header[7:].strip(), AUTH_TOKEN)

    def _read_body(self) -> bytes:
        """Read Content-Length or chunked bodies.

        WordPress's Requests transport has been observed sending a chunked
        POST; BaseHTTPRequestHandler only understands Content-Length, so a
        chunked body would look empty and the JSON parse would 400.
        """

        encoding = (self.headers.get("Transfer-Encoding") or "").lower()
        if "chunked" in encoding:
            chunks = []
            while True:
                line = self.rfile.readline().strip()
                if not line:
                    continue
                try:
                    size = int(line.split(b";", 1)[0], 16)
                except ValueError:
                    break
                if size == 0:
                    self.rfile.readline()
                    break
                chunks.append(self.rfile.read(size))
                self.rfile.read(2)
            return b"".join(chunks)

        length = int(self.headers.get("Content-Length") or 0)
        return self.rfile.read(length) if length else b""

    def do_GET(self) -> None:  # noqa: N802 - BaseHTTPRequestHandler contract
        if self.path.rstrip("/") == "/health":
            self._send(200, {"ok": True, "tools": len(ALLOWED_TOOLS)})
            return
        self._send(405, {"error": "method_not_allowed"})

    def do_POST(self) -> None:  # noqa: N802 - BaseHTTPRequestHandler contract
        # Drain the body before any early reply: answering an unread request on
        # Windows leaves data in the socket and the client sees a connection
        # reset instead of the 401.
        raw = self._read_body()

        if os.environ.get("MCP_READONLY_VERBOSE"):
            print(
                "POST len=%s te=%s ce=%s ae=%s ua=%s body=%r"
                % (
                    self.headers.get("Content-Length"),
                    self.headers.get("Transfer-Encoding"),
                    self.headers.get("Content-Encoding"),
                    self.headers.get("Accept-Encoding"),
                    self.headers.get("User-Agent"),
                    raw[:80],
                ),
                file=sys.stderr,
                flush=True,
            )

        if not self._authorised():
            self._send(401, {"error": "unauthorised"})
            return

        try:
            message = json.loads(raw)
        except ValueError:
            self._send(400, _rpc_error(None, -32700, "Parse error"))
            return

        if not isinstance(message, dict):
            self._send(400, _rpc_error(None, -32600, "Invalid request"))
            return

        try:
            reply = handle_rpc(message)
        except Exception as error:  # noqa: BLE001 - never leak a traceback to the client
            reset_upstream()
            self._send(
                200,
                _rpc_error(message.get("id"), -32603, f"Bridge failure: {type(error).__name__}"),
            )
            return

        # A JSON-RPC notification has no id and expects no body.
        if message.get("id") is None:
            self._send(202, None)
            return

        self._send(200, reply)

    def log_message(self, fmt: str, *args) -> None:  # noqa: A003 - silence access noise
        if os.environ.get("MCP_READONLY_VERBOSE"):
            super().log_message(fmt, *args)


def main() -> None:
    if not AUTH_TOKEN:
        raise SystemExit("MCP_AUTH_TOKEN is required")
    if not os.environ.get("ERPNEXT_URL"):
        raise SystemExit("ERPNEXT_URL is required")

    server = ThreadingHTTPServer((HOST, PORT), Handler)
    print(
        f"read-only ERPNext MCP facade on http://{HOST}:{PORT} ({len(ALLOWED_TOOLS)} tools)",
        file=sys.stderr,
    )
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        pass
    finally:
        server.server_close()
        if UPSTREAM_CLIENT is not None:
            UPSTREAM_CLIENT.close()


if __name__ == "__main__":
    main()
