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
		return frappe.cache().get_value(key)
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
