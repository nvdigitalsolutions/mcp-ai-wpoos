# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

"""Thin wrapper over Frappe's site-scoped cache.

A cache failure must never fail a chat turn; the caller treats a miss as
"fetch upstream".
"""

from __future__ import annotations

import frappe

FEATURES_KEY = "nvoos_bridge:features"
ASSISTANTS_KEY = "nvoos_bridge:assistants"


def get(key: str):
	try:
		# ``expires=True`` keeps ``get_value`` from memoising a miss in
		# ``frappe.local.cache``. Frappe memoises ``None`` for the life of the
		# process, and ``set_value`` with a TTL does not clear that memo, so a
		# second read in the same request would always miss the value the first
		# read just cached.
		return frappe.cache().get_value(key, expires=True)
	except Exception:
		return None


def set(key: str, value, ttl: int) -> None:
	try:
		frappe.cache().set_value(key, value, expires_in_sec=max(1, int(ttl)))
	except Exception:
		pass


def clear() -> None:
	for key in (FEATURES_KEY, ASSISTANTS_KEY):
		try:
			frappe.cache().delete_value(key)
		except Exception:
			pass
