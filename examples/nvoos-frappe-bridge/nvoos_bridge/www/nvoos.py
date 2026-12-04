# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

"""The /nvoos page shell.

Only a logged-in user reaches the page. The bundle is served same-origin from
the app's public directory; the page contains no credential, no target URL and
no inline boot JSON (the React app calls ``api.boot``).
"""

from __future__ import annotations

import json
import os
from urllib.parse import quote

import frappe

ASSET_BASE = "/assets/nvoos_bridge/nvoos_bridge/"


def get_context(context):
	if frappe.session.user == "Guest":
		frappe.local.flags.redirect_location = "/login?redirect-to=" + quote("/nvoos")
		raise frappe.Redirect

	context.no_cache = 1
	context.title = "NV oOS"
	context.entry_js, context.entry_css = _assets()
	return context


def _assets():
	path = frappe.get_app_path(
		"nvoos_bridge",
		"public",
		"nvoos_bridge",
		".vite",
		"manifest.json",
	)
	if not os.path.exists(path):
		return None, []

	try:
		with open(path, encoding="utf-8") as handle:
			manifest = json.load(handle)
	except (OSError, ValueError):
		return None, []

	entry = manifest.get("src/main.tsx")
	if not entry:
		entry = next(
			(
				item
				for item in manifest.values()
				if isinstance(item, dict) and item.get("isEntry")
			),
			None,
		)
	if not entry:
		entry = next(iter(manifest.values()), None)
	if not isinstance(entry, dict) or not entry.get("file"):
		return None, []

	js = ASSET_BASE + str(entry["file"])
	css = [
		ASSET_BASE + item
		for item in entry.get("css", [])
		if isinstance(item, str) and item
	]
	return js, css
