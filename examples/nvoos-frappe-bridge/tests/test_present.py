# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

"""Assistant projection tests.

No Frappe import: the presenter is pure, so the shape can be locked without a
bench. The key-set assertion is the point — a new upstream field must not move
through this module until it is named here.
"""

from __future__ import annotations

import pathlib
import sys
import unittest

APP_ROOT = pathlib.Path(__file__).resolve().parents[1]
sys.path.insert(0, str(APP_ROOT))

from nvoos_bridge.nvoos.present import ASSISTANT_KEYS, present_assistants  # noqa: E402


class PresentAssistantsTest(unittest.TestCase):
	def test_projects_exactly_the_declared_keys(self):
		presented = present_assistants(
			[{"id": "7", "label": "Ops", "raw": {"provider": "openai", "model": "gpt-4o"}}]
		)
		self.assertEqual(len(presented), 1)
		self.assertEqual(tuple(presented[0].keys()), ASSISTANT_KEYS)

	def test_drops_the_raw_upstream_object(self):
		presented = present_assistants(
			[{"id": "7", "label": "Ops", "raw": {"api_key": "secret", "provider": "openai"}}]
		)
		self.assertNotIn("raw", presented[0])
		self.assertNotIn("secret", str(presented[0]))

	def test_reads_provider_and_model_from_raw(self):
		presented = present_assistants(
			[{"id": "1", "label": "A", "raw": {"provider": "ollama", "model": "llama3"}}]
		)
		self.assertEqual(presented[0]["provider"], "ollama")
		self.assertEqual(presented[0]["model"], "llama3")

	def test_falls_back_to_top_level_provider_and_model(self):
		presented = present_assistants(
			[{"id": "1", "label": "A", "provider": "gemini", "model": "gemini-2.0"}]
		)
		self.assertEqual(presented[0]["provider"], "gemini")
		self.assertEqual(presented[0]["model"], "gemini-2.0")

	def test_empty_strings_when_unknown(self):
		presented = present_assistants([{"id": "1", "label": "A"}])
		self.assertEqual(presented[0]["provider"], "")
		self.assertEqual(presented[0]["model"], "")

	def test_label_falls_back_to_the_id(self):
		presented = present_assistants([{"id": "42"}])
		self.assertEqual(presented[0]["label"], "Assistant 42")

	def test_skips_entries_without_an_id_or_not_a_dict(self):
		presented = present_assistants(
			[{"label": "no id"}, "string", None, {"id": "  "}, {"id": "9", "label": "Keep"}]
		)
		self.assertEqual([row["id"] for row in presented], ["9"])

	def test_handles_none(self):
		self.assertEqual(present_assistants(None), [])
