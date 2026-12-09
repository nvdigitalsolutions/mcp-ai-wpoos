# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

"""Append-only audit writer.

``Nvoos Bridge Audit`` grants no role create/write/delete permission. This is
the one runtime writer, so it inserts with ``ignore_permissions``. A failed
audit write is logged and swallowed: an audit problem must not fail a turn that
already succeeded.
"""

from __future__ import annotations

import json

import frappe
from frappe.utils import now_datetime

from nvoos_bridge.nvoos.redact import redact


def record(
	action: str,
	outcome: str = "ok",
	backend: str | None = None,
	assistant_id: str | None = None,
	tool_names: list[str] | None = None,
	http_status: int | None = None,
	duration_ms: int | None = None,
	request_id: str | None = None,
	detail: dict | None = None,
	user: str | None = None,
) -> None:
	try:
		settings = frappe.get_single("Nvoos Bridge Settings")
		if not bool(getattr(settings, "audit_enabled", 0)):
			return
		if not frappe.db.exists("DocType", "Nvoos Bridge Audit"):
			return

		payload = redact(detail or {})
		if isinstance(payload, dict) and not bool(getattr(settings, "audit_include_content", 0)):
			payload.pop("message", None)

		frappe.get_doc(
			{
				"doctype": "Nvoos Bridge Audit",
				"timestamp": now_datetime(),
				"user": user or frappe.session.user,
				"action": action,
				"backend": backend or getattr(settings, "backend", "") or "",
				"assistant_id": str(assistant_id or ""),
				"tool_names": json.dumps(tool_names or []),
				"outcome": outcome,
				"http_status": int(http_status or 0),
				"duration_ms": int(duration_ms or 0),
				"request_id": request_id or "",
				"detail": json.dumps(payload),
			}
		).insert(ignore_permissions=True)
	except Exception:
		try:
			frappe.log_error(
				title="nvoos_bridge audit write failed",
				message=frappe.get_traceback(),
			)
		except Exception:
			pass
