# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

"""Scheduled health and feature refresh.

Both jobs are inert until the bridge is enabled and configured. A scheduled
failure writes a redacted Health error and records the transition, not a stack
trace in the UI.
"""

from __future__ import annotations

import frappe

from nvoos_bridge.nvoos import audit
from nvoos_bridge.nvoos.client import NvoosClient
from nvoos_bridge.nvoos.errors import BridgeError
from nvoos_bridge.nvoos.health import current_status, write_snapshot


def refresh_features() -> None:
	_check(include_assistants=False)


def check_health() -> None:
	_check(include_assistants=True)


def _check(include_assistants: bool) -> None:
	settings = frappe.get_single("Nvoos Bridge Settings")
	if not bool(getattr(settings, "enabled", 0)):
		return
	if not str(getattr(settings, "base_url", "") or "").strip():
		return

	before = current_status()
	try:
		client = NvoosClient(settings=settings)
		result = client.health() if include_assistants else {
			"manifest": client.features(use_cache=False),
			"latency_ms": 0,
			"assistants": None,
		}
		after = write_snapshot(
			result["manifest"],
			result["latency_ms"],
			assistants_count=(
				len(result["assistants"]) if result.get("assistants") is not None else None
			),
			backend=getattr(settings, "backend", ""),
		)
		if after != before:
			audit.record(
				action="health_transition",
				outcome="ok",
				detail={"from": before, "to": after},
				user="scheduler",
			)
	except BridgeError as error:
		after = write_snapshot({}, 0, error=error, backend=getattr(settings, "backend", ""))
		if after != before:
			audit.record(
				action="health_transition",
				outcome="error",
				http_status=error.status,
				detail={"from": before, "to": after, "code": error.code},
				user="scheduler",
			)
	except Exception:
		frappe.log_error(
			title="nvoos_bridge scheduled check failed",
			message=frappe.get_traceback(),
		)
