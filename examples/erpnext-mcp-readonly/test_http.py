# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

"""The facade's HTTP contract, end to end, with a stub upstream.

Starts ``server.py`` on a free port with ``stub_upstream.py`` as the child, then
asserts the properties the read-only guarantee depends on: bearer auth, tool
filtering, refusal of writes, bounded bodies, chunked transport, the minimal
child environment, and timeout/recovery.

No network and no ERPNext are involved.
"""

from __future__ import annotations

import http.client
import json
import os
import pathlib
import socket
import subprocess
import sys
import tempfile
import time
import unittest
import urllib.error
import urllib.request

ROOT = pathlib.Path(__file__).resolve().parent
TOKEN = "nv5_test_token_123"
REPORT = pathlib.Path(tempfile.gettempdir()) / "nvoos-erpnext-stub-env.json"


def free_port() -> int:
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        return sock.getsockname()[1]


class HttpTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        REPORT.unlink(missing_ok=True)
        cls.port = free_port()
        env = dict(os.environ)
        env.update(
            {
                "MCP_AUTH_TOKEN": TOKEN,
                "ERPNEXT_URL": "https://erp.test",
                "MCP_READONLY_HOST": "127.0.0.1",
                "MCP_READONLY_PORT": str(cls.port),
                "MCP_READONLY_MAX_BODY": "4096",
                "ERP_MCP_TIMEOUT": "1",
                "AWS_SECRET_ACCESS_KEY": "must-not-reach-child",
                "ERP_MCP_UPSTREAM": f'"{sys.executable}" "{ROOT / "stub_upstream.py"}"',
            }
        )
        cls.proc = subprocess.Popen(
            [sys.executable, str(ROOT / "server.py")],
            env=env,
            cwd=str(ROOT),
            stdout=subprocess.DEVNULL,
            stderr=subprocess.PIPE,
        )
        deadline = time.time() + 15
        while time.time() < deadline:
            try:
                if cls.request("GET", "/health")[0] == 200:
                    return
            except OSError:
                pass
            time.sleep(0.1)

        cls.proc.kill()
        detail = cls.proc.stderr.read().decode(errors="replace") if cls.proc.stderr else ""
        raise RuntimeError(f"facade did not start: {detail}")

    @classmethod
    def tearDownClass(cls) -> None:
        cls.proc.terminate()
        try:
            cls.proc.wait(timeout=5)
        except subprocess.TimeoutExpired:
            cls.proc.kill()

    @classmethod
    def request(cls, method, path, body=None, headers=None):
        request = urllib.request.Request(
            f"http://127.0.0.1:{cls.port}{path}", data=body, method=method
        )
        for key, value in (headers or {}).items():
            request.add_header(key, value)
        try:
            with urllib.request.urlopen(request, timeout=10) as response:
                return response.status, response.read()
        except urllib.error.HTTPError as error:
            return error.code, error.read()

    def rpc(self, method, params=None, message_id=1):
        body = json.dumps(
            {"jsonrpc": "2.0", "id": message_id, "method": method, "params": params or {}}
        ).encode("utf-8")
        return self.request(
            "POST",
            "/",
            body,
            {"Authorization": f"Bearer {TOKEN}", "Content-Type": "application/json"},
        )

    def test_child_environment_is_minimal(self):
        self.rpc("tools/list")  # the child starts on the first RPC
        self.assertTrue(REPORT.exists(), "the stub did not write its environment report")
        report = json.loads(REPORT.read_text(encoding="utf-8"))
        self.assertFalse(report["has_auth_token"])
        self.assertFalse(report["has_aws"])
        self.assertEqual(report["erpnext_url"], "https://erp.test")
        self.assertEqual(report["ignore_scripts"], "true")

    def test_chunked_body_is_accepted(self):
        payload = json.dumps(
            {
                "jsonrpc": "2.0",
                "id": 9,
                "method": "tools/call",
                "params": {"name": "erpnext_customer_list", "arguments": {}},
            }
        ).encode("utf-8")

        connection = http.client.HTTPConnection("127.0.0.1", self.port, timeout=10)
        connection.putrequest("POST", "/")
        connection.putheader("Authorization", f"Bearer {TOKEN}")
        connection.putheader("Content-Type", "application/json")
        connection.putheader("Transfer-Encoding", "chunked")
        connection.endheaders()
        connection.send(f"{len(payload):x}\r\n".encode() + payload + b"\r\n0\r\n\r\n")
        response = connection.getresponse()
        body = response.read()
        connection.close()

        self.assertEqual(response.status, 200)
        self.assertIn(b"called erpnext_customer_list", body)

    def test_health_is_public(self):
        status, body = self.request("GET", "/health")
        self.assertEqual(status, 200)
        self.assertEqual(json.loads(body)["tools"], 13)

    def test_hung_upstream_times_out_and_recovers(self):
        started = time.time()
        status, body = self.rpc(
            "tools/call", {"name": "erpnext_stock_balance", "arguments": {}}
        )
        elapsed = time.time() - started

        self.assertEqual(status, 200)
        self.assertEqual(json.loads(body)["error"]["code"], -32603)
        self.assertLess(elapsed, 4.5, "the 1 s upstream timeout did not fire")

        status, body = self.rpc(
            "tools/call", {"name": "erpnext_customer_list", "arguments": {}}
        )
        self.assertEqual(status, 200)
        self.assertIn(b"called erpnext_customer_list", body)

    def test_notification_gets_202(self):
        body = json.dumps({"jsonrpc": "2.0", "method": "notifications/initialized"}).encode()
        status, _ = self.request(
            "POST",
            "/",
            body,
            {"Authorization": f"Bearer {TOKEN}", "Content-Type": "application/json"},
        )
        self.assertEqual(status, 202)

    def test_oversized_body_is_refused(self):
        # Headers only: the server must refuse on Content-Length without reading
        # the body at all. Sending 5000 bytes would race the close and surface as
        # a connection reset instead of a clean 413 on Windows.
        connection = http.client.HTTPConnection("127.0.0.1", self.port, timeout=10)
        connection.putrequest("POST", "/")
        connection.putheader("Authorization", f"Bearer {TOKEN}")
        connection.putheader("Content-Type", "application/json")
        connection.putheader("Content-Length", "5000")
        connection.endheaders()
        response = connection.getresponse()
        body = response.read()
        connection.close()

        self.assertEqual(response.status, 413)
        self.assertEqual(json.loads(body)["error"], "payload_too_large")

    def test_post_requires_bearer(self):
        status, _ = self.request("POST", "/", b"{}", {"Content-Type": "application/json"})
        self.assertEqual(status, 401)

    def test_read_tool_is_forwarded(self):
        status, body = self.rpc(
            "tools/call", {"name": "erpnext_customer_list", "arguments": {}}
        )
        self.assertEqual(status, 200)
        self.assertIn("called erpnext_customer_list", body.decode())

    def test_tools_list_is_filtered(self):
        status, body = self.rpc("tools/list")
        self.assertEqual(status, 200)
        names = [tool["name"] for tool in json.loads(body)["result"]["tools"]]
        self.assertEqual(names, ["erpnext_customer_list"])

    def test_write_tool_is_refused(self):
        status, body = self.rpc(
            "tools/call", {"name": "erpnext_customer_create", "arguments": {}}
        )
        self.assertEqual(status, 200)
        self.assertEqual(json.loads(body)["error"]["code"], -32602)


if __name__ == "__main__":
    unittest.main()
