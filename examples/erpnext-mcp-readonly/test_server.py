# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

"""The facade's read-only guarantee, without an upstream or a network."""

from __future__ import annotations

import io
import os
import pathlib
import sys
import unittest
from unittest import mock

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))

import server  # noqa: E402

WRITE_SUFFIXES = (
    "_create",
    "_update",
    "_delete",
    "_submit",
    "_cancel",
    "_assign",
    "_unassign",
    "_move_card",
    "_upload",
    "_fix",
)


class FacadeTest(unittest.TestCase):
    def test_allowlist_contains_no_write_tool(self):
        self.assertTrue(server.ALLOWED_TOOLS)
        for name in server.ALLOWED_TOOLS:
            self.assertTrue(name.startswith("erpnext_"), name)
            for suffix in WRITE_SUFFIXES:
                self.assertFalse(name.endswith(suffix), f"{name} looks like a write tool")

    def test_filter_drops_everything_outside_the_set(self):
        result = {
            "tools": [
                {"name": "erpnext_customer_list"},
                {"name": "erpnext_customer_create"},
                {"name": "something_else"},
            ]
        }

        filtered = server._filter_tools(result)

        self.assertEqual([tool["name"] for tool in filtered["tools"]], ["erpnext_customer_list"])

    def test_filter_leaves_a_non_list_untouched(self):
        self.assertEqual(server._filter_tools({"tools": "x"})["tools"], "x")

    def test_allowed_is_exact(self):
        self.assertTrue(server._allowed("erpnext_customer_list"))
        self.assertFalse(server._allowed("erpnext_customer_create"))
        self.assertFalse(server._allowed("ERPNEXT_CUSTOMER_LIST"))

    def test_rpc_error_shape(self):
        error = server._rpc_error(7, -32602, "nope")
        self.assertEqual(error["jsonrpc"], "2.0")
        self.assertEqual(error["id"], 7)
        self.assertEqual(error["error"]["code"], -32602)
        self.assertEqual(error["error"]["message"], "nope")


class EnvTest(unittest.TestCase):
    def test_child_env_excludes_facade_and_host_secrets(self):
        with mock.patch.dict(
            os.environ,
            {
                "MCP_AUTH_TOKEN": "facade-token",
                "AWS_SECRET_ACCESS_KEY": "aws-secret",
                "ERPNEXT_URL": "https://erp.test",
                "ERPNEXT_API_KEY": "key",
                "ERPNEXT_API_SECRET": "secret",
                "PATH": "/usr/bin",
            },
            clear=True,
        ):
            env = server._child_env()

        self.assertEqual(env["ERPNEXT_URL"], "https://erp.test")
        self.assertEqual(env["ERPNEXT_API_KEY"], "key")
        self.assertEqual(env["PATH"], "/usr/bin")
        self.assertNotIn("MCP_AUTH_TOKEN", env)
        self.assertNotIn("AWS_SECRET_ACCESS_KEY", env)
        self.assertEqual(env["npm_config_ignore_scripts"], "true")

    def test_child_env_defaults_log_level(self):
        with mock.patch.dict(os.environ, {"ERPNEXT_URL": "https://erp.test"}, clear=True):
            env = server._child_env()
        self.assertEqual(env["MCP_LOG_LEVEL"], "error")


class Headers(dict):
    """The subset of ``HTTPMessage`` the handler reads."""


def fake_handler(headers: dict, body: bytes):
    handler = object.__new__(server.Handler)
    handler.headers = Headers(headers)
    handler.rfile = io.BytesIO(body)
    return handler


class BodyTest(unittest.TestCase):
    def test_content_length_body(self):
        handler = fake_handler({"Content-Length": "11"}, b'{"jsonrpc"}')
        self.assertEqual(handler._read_body(), b'{"jsonrpc"}')

    def test_oversized_content_length_rejected_without_reading(self):
        with mock.patch.object(server, "MAX_BODY", 8):
            handler = fake_handler({"Content-Length": "9"}, b"123456789")
            with self.assertRaises(server.BodyTooLarge):
                handler._read_body()
            self.assertEqual(handler.rfile.tell(), 0)

    def test_invalid_content_length_is_rejected(self):
        handler = fake_handler({"Content-Length": "abc"}, b"")
        with self.assertRaises(ValueError):
            handler._read_body()

    def test_chunked_body(self):
        handler = fake_handler({"Transfer-Encoding": "chunked"}, b"3\r\nabc\r\n0\r\n\r\n")
        self.assertEqual(handler._read_body(), b"abc")

    def test_chunked_body_over_the_cap_is_rejected(self):
        with mock.patch.object(server, "MAX_BODY", 8):
            handler = fake_handler(
                {"Transfer-Encoding": "chunked"}, b"9\r\n123456789\r\n0\r\n\r\n"
            )
            with self.assertRaises(server.BodyTooLarge):
                handler._read_body()

    def test_empty_chunk_header_is_rejected(self):
        handler = fake_handler(
            {"Transfer-Encoding": "chunked"}, b"\r\n3\r\nabc\r\n0\r\n\r\n"
        )
        with self.assertRaises(ValueError):
            handler._read_body()

    def test_unterminated_chunk_header_is_rejected(self):
        handler = fake_handler({"Transfer-Encoding": "chunked"}, b"3")
        with self.assertRaises(ValueError):
            handler._read_body()

    def test_truncated_chunk_body_is_rejected(self):
        handler = fake_handler({"Transfer-Encoding": "chunked"}, b"5\r\nab\r\n0\r\n\r\n")
        with self.assertRaises(ValueError):
            handler._read_body()


class AuthTest(unittest.TestCase):
    def test_bearer_token_is_compared_exactly(self):
        handler = fake_handler({"Authorization": "Bearer good"}, b"")
        with mock.patch.object(server, "AUTH_TOKEN", "good"):
            self.assertTrue(handler._authorised())
            handler.headers["Authorization"] = "Bearer bad"
            self.assertFalse(handler._authorised())
            handler.headers["Authorization"] = "token good"
            self.assertFalse(handler._authorised())

    def test_empty_configured_token_never_authorises(self):
        handler = fake_handler({"Authorization": "Bearer "}, b"")
        with mock.patch.object(server, "AUTH_TOKEN", ""):
            self.assertFalse(handler._authorised())


class RpcTest(unittest.TestCase):
    def test_allowlist_is_the_documented_thirteen(self):
        self.assertEqual(len(server.ALLOWED_TOOLS), 13)

    def test_write_tool_is_refused_without_starting_the_upstream(self):
        with mock.patch.object(
            server, "_upstream", side_effect=AssertionError("upstream was started")
        ):
            reply = server.handle_rpc(
                {
                    "jsonrpc": "2.0",
                    "id": 1,
                    "method": "tools/call",
                    "params": {"name": "erpnext_customer_create"},
                }
            )

        self.assertEqual(reply["error"]["code"], -32602)
        self.assertIn("read-only", reply["error"]["message"])


if __name__ == "__main__":
    unittest.main()
