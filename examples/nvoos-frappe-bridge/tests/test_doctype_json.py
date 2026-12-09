# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

from __future__ import annotations

import json
import pathlib
import unittest

APP_ROOT = pathlib.Path(__file__).resolve().parents[1]
DOCTYPE_DIR = APP_ROOT / "nvoos_bridge" / "nvoos_bridge" / "doctype"


class DocTypeJsonTest(unittest.TestCase):
	def _files(self):
		return sorted(DOCTYPE_DIR.glob("*/*.json"))

	def test_exactly_three_bridge_doctypes(self):
		names = {path.stem for path in self._files()}
		self.assertEqual(
			names,
			{
				"nvoos_bridge_settings",
				"nvoos_bridge_health",
				"nvoos_bridge_audit",
			},
		)

	def test_each_json_is_valid_and_complete(self):
		for path in self._files():
			with self.subTest(path=path.name):
				data = json.loads(path.read_text(encoding="utf-8"))
				for key in (
					"name",
					"doctype",
					"module",
					"fields",
					"permissions",
					"modified",
					"modified_by",
					"owner",
				):
					self.assertIn(key, data)
				self.assertEqual(data["doctype"], "DocType")
				self.assertEqual(data["module"], "Nvoos Bridge")
				self.assertTrue(data["fields"])
				self.assertTrue(data["permissions"])

				fieldnames = [field["fieldname"] for field in data["fields"]]
				self.assertEqual(len(fieldnames), len(set(fieldnames)), "duplicate fieldname")
				self.assertEqual(
					set(data.get("field_order", fieldnames)),
					set(fieldnames),
					"field_order must list every field",
				)

	def test_singles_and_audit_shape(self):
		by_name = {
			path.stem: json.loads(path.read_text(encoding="utf-8"))
			for path in self._files()
		}
		self.assertEqual(by_name["nvoos_bridge_settings"].get("issingle"), 1)
		self.assertEqual(by_name["nvoos_bridge_health"].get("issingle"), 1)
		self.assertNotEqual(by_name["nvoos_bridge_audit"].get("issingle"), 1)
		self.assertEqual(by_name["nvoos_bridge_audit"]["autoname"], "hash")

	def test_audit_has_no_write_or_create_permission(self):
		data = json.loads(
			(DOCTYPE_DIR / "nvoos_bridge_audit" / "nvoos_bridge_audit.json").read_text(
				encoding="utf-8"
			)
		)
		for permission in data["permissions"]:
			self.assertFalse(permission.get("create"), permission)
			self.assertFalse(permission.get("write"), permission)
			self.assertFalse(permission.get("delete"), permission)


if __name__ == "__main__":
	unittest.main()
