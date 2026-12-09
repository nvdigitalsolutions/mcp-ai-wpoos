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
	def _function_body(self, name: str) -> str:
		match = re.search(
			rf"^def {re.escape(name)}\(.*?(?=^def |\Z)", API, re.S | re.M
		)
		self.assertIsNotNone(match, f"missing {name}")
		return match.group(0)

	def test_every_whitelisted_method_declares_methods(self):
		decorators = re.findall(r"@frappe\.whitelist\(([^)]*)\)", API)
		self.assertEqual(
			len(decorators),
			9,
			"expected boot/features/assistants/chat/health/test/clear/settings/audit",
		)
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

	def test_read_methods_are_get_only(self):
		for name in (
			"boot",
			"features",
			"assistants",
			"health",
			"settings_summary",
			"audit_log",
		):
			pattern = (
				r'@frappe\.whitelist\(methods=\["GET"\]\)\s*\ndef\s+'
				+ re.escape(name)
				+ r"\("
			)
			self.assertRegex(API, pattern)

	def test_admin_methods_require_manager(self):
		for name in (
			"health",
			"test_connection",
			"clear_cache",
			"settings_summary",
			"audit_log",
		):
			self.assertIn("_require_manager()", self._function_body(name), name)

	def test_chat_methods_require_a_bridge_role(self):
		for name in ("boot", "features", "assistants", "chat"):
			self.assertIn("_require_user()", self._function_body(name), name)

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

	def test_page_template_emits_a_well_formed_module_script(self):
		"""A stray closing tag in the template silently stops the SPA loading.

		The page extends the website base template; if the module script tag is
		malformed the browser never fetches the bundle and /nvoos renders blank
		with no console error on the page itself.
		"""

		page = (PACKAGE / "www" / "nvoos.html").read_text(encoding="utf-8")
		self.assertIn('<script type="module" src="{{ entry_js }}"></script>', page)
		self.assertNotIn("src</code>", page)
		self.assertNotIn("</p></code>", page)


if __name__ == "__main__":
	unittest.main()
