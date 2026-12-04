# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

from __future__ import annotations

import pathlib
import re
import unittest

APP_ROOT = pathlib.Path(__file__).resolve().parents[1]
PACKAGE = APP_ROOT / "nvoos_bridge"
API = (PACKAGE / "api.py").read_text(encoding="utf-8")


class StaticGuardsTest(unittest.TestCase):
	def test_every_whitelisted_method_declares_methods(self):
		decorators = re.findall(r"@frappe\.whitelist\(([^)]*)\)", API)
		self.assertEqual(len(decorators), 7, "expected boot/features/assistants/chat/health/test/clear")
		for arguments in decorators:
			self.assertIn("methods=", arguments, arguments)

	def test_write_methods_are_post_only(self):
		for name in ("chat", "test_connection", "clear_cache"):
			pattern = (
				r'@frappe\.whitelist\(methods=\["POST"\]\)\s*\ndef\s+'
				+ re.escape(name)
				+ r"\("
			)
			self.assertRegex(API, pattern)

	def test_no_guest_endpoint(self):
		self.assertNotIn("allow_guest", API)

	def test_ignore_permissions_is_limited_to_two_documented_writers(self):
		text = "\n".join(
			path.read_text(encoding="utf-8")
			for path in PACKAGE.rglob("*.py")
		)
		self.assertEqual(
			text.count("ignore_permissions=True"),
			2,
			"only the audit writer and the server-owned Health snapshot may bypass permissions",
		)

	def test_no_gpl_or_mit_headers_in_app_source(self):
		for path in PACKAGE.rglob("*"):
			if path.suffix not in (".py", ".js", ".ts", ".tsx"):
				continue
			text = path.read_text(encoding="utf-8")
			if "SPDX-License-Identifier:" in text:
				self.assertIn("LicenseRef-Proprietary", text, str(path))
				self.assertNotRegex(text, r"SPDX-License-Identifier:\s*(GPL|MIT|Apache|BSD)")


if __name__ == "__main__":
	unittest.main()
