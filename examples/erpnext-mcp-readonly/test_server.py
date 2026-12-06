# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

"""The facade's read-only guarantee, without an upstream or a network."""

from __future__ import annotations

import pathlib
import sys
import unittest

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


if __name__ == "__main__":
    unittest.main()
