# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

from __future__ import annotations

import pathlib
import sys
import unittest

APP_ROOT = pathlib.Path(__file__).resolve().parents[1]
sys.path.insert(0, str(APP_ROOT))

from nvoos_bridge.nvoos.redact import REDACTED, redact  # noqa: E402


class RedactTest(unittest.TestCase):
	def test_nested_sensitive_keys_are_redacted(self):
		payload = {
			"authorization": "Bearer abc",
			"nested": {"api_key": "k", "token_count": 2, "safe": "keep"},
			"list": [{"password": "p"}, "plain"],
		}
		result = redact(payload)
		self.assertEqual(result["authorization"], REDACTED)
		self.assertEqual(result["nested"]["api_key"], REDACTED)
		self.assertEqual(result["nested"]["token_count"], REDACTED)
		self.assertEqual(result["nested"]["safe"], "keep")
		self.assertEqual(result["list"][0]["password"], REDACTED)
		self.assertEqual(result["list"][1], "plain")

	def test_original_is_not_mutated(self):
		payload = {"token": "abc"}
		redact(payload)
		self.assertEqual(payload["token"], "abc")

	def test_case_insensitive_match(self):
		self.assertEqual(redact({"Authorization": "x"})["Authorization"], REDACTED)


if __name__ == "__main__":
	unittest.main()
