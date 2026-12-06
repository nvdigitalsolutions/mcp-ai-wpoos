# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

"""Stub upstream for ``test_http.py``. Not a real MCP server.

Speaks newline-delimited JSON-RPC on stdio, returns a two-tool list (one read,
one write) and sleeps on ``erpnext_stock_balance`` so the facade's timeout is
observable. Writes an environment report to the OS temp directory so the test
can prove which variables the child received.
"""

from __future__ import annotations

import json
import os
import pathlib
import sys
import tempfile
import time

REPORT = pathlib.Path(tempfile.gettempdir()) / "nvoos-erpnext-stub-env.json"
REPORT.write_text(
    json.dumps(
        {
            "has_auth_token": "MCP_AUTH_TOKEN" in os.environ,
            "has_aws": "AWS_SECRET_ACCESS_KEY" in os.environ,
            "erpnext_url": os.environ.get("ERPNEXT_URL"),
            "ignore_scripts": os.environ.get("npm_config_ignore_scripts"),
        }
    ),
    encoding="utf-8",
)

for line in sys.stdin:
    line = line.strip()
    if not line:
        continue
    message = json.loads(line)
    method = message.get("method")
    message_id = message.get("id")

    if method == "tools/list":
        reply = {
            "jsonrpc": "2.0",
            "id": message_id,
            "result": {
                "tools": [
                    {"name": "erpnext_customer_list", "description": "read"},
                    {"name": "erpnext_customer_create", "description": "write"},
                ]
            },
        }
    elif method == "tools/call":
        name = message["params"]["name"]
        if name == "erpnext_stock_balance":
            time.sleep(5)
        reply = {
            "jsonrpc": "2.0",
            "id": message_id,
            "result": {"content": [{"type": "text", "text": "called " + name}]},
        }
    elif method == "initialize":
        reply = {
            "jsonrpc": "2.0",
            "id": message_id,
            "result": {
                "protocolVersion": "2025-03-26",
                "capabilities": {"tools": {}},
                "serverInfo": {"name": "stub", "version": "0"},
            },
        }
    else:
        reply = {"jsonrpc": "2.0", "id": message_id, "result": {}}

    if message_id is not None:
        sys.stdout.write(json.dumps(reply) + "\n")
        sys.stdout.flush()
