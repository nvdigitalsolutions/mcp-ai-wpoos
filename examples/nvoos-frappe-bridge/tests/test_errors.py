# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

from __future__ import annotations

import pathlib
import sys
import unittest

APP_ROOT = pathlib.Path(__file__).resolve().parents[1]
sys.path.insert(0, str(APP_ROOT))

from nvoos_bridge.nvoos.errors import BridgeError, from_status  # noqa: E402


class ErrorsTest(unittest.TestCase):
	def test_known_statuses(self):
		self.assertEqual(from_status(401).code, "credential_invalid")
		self.assertEqual(from_status(403).code, "forbidden")
		self.assertEqual(from_status(404).code, "not_found")
		self.assertEqual(from_status(409).code, "tenant_required")
		self.assertEqual(from_status(429).code, "rate_limited")

	def test_retry_after_is_preserved(self):
		error = from_status(429, retry_after=30)
		self.assertEqual(error.retry_after, 30)
		self.assertEqual(error.to_dict()["retry_after"], 30)

	def test_unknown_status_is_generic(self):
		error = from_status(599)
		self.assertEqual(error.code, "upstream_error")
		self.assertIn("599", error.message)

	def test_to_dict_omits_empty_optional_fields(self):
		data = BridgeError("timeout", "Timed out.").to_dict()
		self.assertEqual(data, {"code": "timeout", "message": "Timed out."})


if __name__ == "__main__":
	unittest.main()
