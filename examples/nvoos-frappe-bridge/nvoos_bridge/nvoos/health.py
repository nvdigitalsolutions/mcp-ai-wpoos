# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

"""Server-owned Health snapshot.

No role has write permission on ``Nvoos Bridge Health``. The snapshot is written
by the manager action and by the scheduler, so it uses ``ignore_permissions``
with the reason recorded here. A failed snapshot must never fail the request
that produced it.
"""

from __future__ import annotations

import json

import frappe
from frappe.utils import now_datetime

from nvoos_bridge.nvoos.errors import BridgeError


def current_status() -> str:
	try:
		return str(frappe.get_single("Nvoos Bridge Health").status or "unknown")
	except Exception:
		return "unknown"


def write_snapshot(
	manifest: dict,
	latency_ms: int,
	error: BridgeError | None = None,
	assistants_count: int | None = None,
	backend: str | None = None,
) -> str:
	"""Write the Health snapshot and return the new status."""

	doc = frappe.get_single("Nvoos Bridge Health")
	endpoints = manifest.get("endpoints") if isinstance(manifest.get("endpoints"), dict) else {}
	gaps = manifest.get("endpoint_gaps") or []

	doc.backend = str(manifest.get("backend") or backend or doc.backend or "")
	doc.contract = str(manifest.get("contract") or doc.contract or "")
	doc.endpoint_contract_version = int(
		manifest.get("endpoint_contract_version") or doc.endpoint_contract_version or 0
	)
	doc.endpoint_true = sum(1 for value in endpoints.values() if value)
	doc.endpoint_false = sum(1 for value in endpoints.values() if not value)
	doc.gaps = json.dumps(gaps, indent=2)
	doc.latency_ms = int(latency_ms or 0)
	doc.last_checked_at = now_datetime()

	if assistants_count is not None:
		doc.assistants_count = int(assistants_count)

	if error is None:
		source = str(manifest.get("manifest_source") or "manifest")
		if source == "fallback":
			# The target authenticated and answered, but its `/features` is not
			# readable by a credential (a pre-1.2.30 WordPress release) or is
			# absent. Chat works; the capability map is unverified.
			cause = manifest.get("manifest_error")
			code = cause.get("code") if isinstance(cause, dict) else None
			doc.status = "degraded"
			doc.last_error = f"capability_manifest_unavailable: {code or 'unknown'}"
		else:
			doc.status = "ok" if not gaps else "degraded"
			doc.last_error = ""
	else:
		doc.status = "down"
		doc.last_error = f"{error.code}: {error.message}"

	try:
		doc.credential_expires_on = frappe.get_single("Nvoos Bridge Settings").credential_expires_on
	except Exception:
		pass

	# Server-owned snapshot: no role has write permission on this DocType.
	doc.save(ignore_permissions=True)
	return doc.status
