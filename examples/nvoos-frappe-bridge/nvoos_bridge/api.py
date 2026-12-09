# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

"""Whitelisted bridge API.

Every method is same-origin and session-authenticated. State-changing methods
declare ``methods=["POST"]`` so Frappe runs its CSRF check; no method is
guest-accessible. The browser never receives a target URL, a tenant id or a
credential: those come from Settings only.
"""

from __future__ import annotations

import json
import time

import frappe

from nvoos_bridge.nvoos import audit, cache
from nvoos_bridge.nvoos.client import NvoosClient
from nvoos_bridge.nvoos.errors import BridgeError
from nvoos_bridge.nvoos.health import write_snapshot
from nvoos_bridge.nvoos.present import present_assistants

USER_ROLES = ("Nvoos Bridge User", "Nvoos Bridge Manager", "System Manager")
MANAGER_ROLES = ("Nvoos Bridge Manager", "System Manager")
SAFE_STATUSES = {400, 401, 403, 404, 409, 429, 502, 503, 504}


def _require_user() -> None:
	frappe.only_for(list(USER_ROLES))


def _require_manager() -> None:
	frappe.only_for(list(MANAGER_ROLES))


def _ok(data) -> dict:
	return {"success": True, "data": data}


def _status_for(error: BridgeError) -> int:
	if error.status in SAFE_STATUSES:
		return int(error.status)
	if error.code == "timeout":
		return 504
	if error.code == "rate_limited":
		return 429
	return 502


def _fail(error: BridgeError) -> dict:
	frappe.local.response["http_status_code"] = _status_for(error)
	return {"success": False, "error": error.to_dict()}


def _settings():
	return frappe.get_single("Nvoos Bridge Settings")


def _is_configured(settings) -> bool:
	if not bool(getattr(settings, "enabled", 0)):
		return False
	if not str(getattr(settings, "base_url", "") or "").strip():
		return False
	if not str(getattr(settings, "assistant_id", "") or "").strip():
		return False
	try:
		return bool(settings.get_password("credential", raise_exception=False))
	except Exception:
		return False


def _rate_limit(settings) -> None:
	limit = int(getattr(settings, "rate_limit_per_hour", 0) or 0)
	if limit <= 0:
		return

	epoch = int(time.time())
	window = epoch // 3600
	key = f"nvoos_bridge:rate:{frappe.session.user}:{window}"
	cache_store = frappe.cache()
	try:
		current = int(cache_store.get_value(key) or 0)
		if current >= limit:
			raise BridgeError(
				"rate_limited",
				"Too many requests. Try again later.",
				status=429,
				retry_after=max(1, 3600 - (epoch % 3600)),
			)
		cache_store.set_value(key, current + 1, expires_in_sec=3700)
	except BridgeError:
		raise
	except Exception:
		# A cache failure must not take chat down.
		return


@frappe.whitelist(methods=["GET"])
def boot() -> dict:
	_require_user()
	settings = _settings()
	roles = set(frappe.get_roles())
	return _ok(
		{
			"user": frappe.session.user,
			"csrf_token": frappe.sessions.get_csrf_token(),
			"backend": str(getattr(settings, "backend", "") or "wordpress"),
			"enabled": _is_configured(settings),
			"manager": bool(roles & set(MANAGER_ROLES)),
			"roles": sorted(roles & set(USER_ROLES)),
			"max_message_chars": int(getattr(settings, "max_message_chars", 0) or 0),
		}
	)


@frappe.whitelist(methods=["GET"])
def features() -> dict:
	_require_user()
	try:
		return _ok(NvoosClient().features())
	except BridgeError as error:
		return _fail(error)


@frappe.whitelist(methods=["GET"])
def assistants() -> dict:
	_require_user()
	try:
		# Projected, not forwarded: the upstream object carries fields the UI
		# does not render and must not receive.
		return _ok(present_assistants(NvoosClient().assistants()))
	except BridgeError as error:
		return _fail(error)


@frappe.whitelist(methods=["POST"])
def chat(message: str, assistant_id: str | None = None) -> dict:
	_require_user()
	settings = _settings()

	started = time.monotonic()
	try:
		# Inside the envelope: a limited turn must return 429 with the stable
		# code, not escape as an unhandled exception (HTTP 500 + traceback).
		_rate_limit(settings)
		result = NvoosClient(settings=settings).chat(message, assistant_id)
		duration_ms = int((time.monotonic() - started) * 1000)
		audit.record(
			action="chat",
			outcome="ok",
			assistant_id=assistant_id or getattr(settings, "assistant_id", ""),
			tool_names=result.get("tool_calls") or [],
			duration_ms=duration_ms,
			detail={"reply_chars": len(result.get("reply") or "")},
		)
		return _ok(result)
	except BridgeError as error:
		duration_ms = int((time.monotonic() - started) * 1000)
		audit.record(
			action="chat",
			outcome="error",
			assistant_id=assistant_id or getattr(settings, "assistant_id", ""),
			http_status=_status_for(error),
			duration_ms=duration_ms,
			detail={"code": error.code},
		)
		return _fail(error)


@frappe.whitelist(methods=["GET"])
def health() -> dict:
	_require_manager()
	doc = frappe.get_single("Nvoos Bridge Health")
	return _ok(
		{
			"status": doc.status or "unknown",
			"last_checked_at": str(doc.last_checked_at or ""),
			"latency_ms": int(doc.latency_ms or 0),
			"backend": doc.backend or "",
			"contract": doc.contract or "",
			"endpoint_contract_version": int(doc.endpoint_contract_version or 0),
			"endpoint_true": int(doc.endpoint_true or 0),
			"endpoint_false": int(doc.endpoint_false or 0),
			"gaps": doc.gaps or "[]",
			"assistants_count": int(doc.assistants_count or 0),
			"last_error": doc.last_error or "",
			"credential_expires_on": str(doc.credential_expires_on or ""),
		}
	)


@frappe.whitelist(methods=["POST"])
def test_connection() -> dict:
	_require_manager()
	settings = _settings()
	started = time.monotonic()
	try:
		result = NvoosClient(settings=settings).health()
		latency_ms = int((time.monotonic() - started) * 1000)
		status = write_snapshot(
			result["manifest"],
			result["latency_ms"],
			assistants_count=len(result["assistants"]),
			backend=getattr(settings, "backend", ""),
		)
		NvoosClient(settings=settings).clear_cache()
		audit.record(
			action="test_connection",
			outcome="ok",
			duration_ms=latency_ms,
			detail={"status": status},
		)
		return _ok(
			{
				"status": status,
				"manifest": result["manifest"],
				"latency_ms": result["latency_ms"],
				"assistants_count": len(result["assistants"]),
			}
		)
	except BridgeError as error:
		latency_ms = int((time.monotonic() - started) * 1000)
		write_snapshot({}, latency_ms, error=error, backend=getattr(settings, "backend", ""))
		audit.record(
			action="test_connection",
			outcome="error",
			http_status=_status_for(error),
			duration_ms=latency_ms,
			detail={"code": error.code},
		)
		return _fail(error)


@frappe.whitelist(methods=["POST"])
def clear_cache() -> dict:
	_require_manager()
	NvoosClient().clear_cache()
	cache.clear()
	audit.record(action="clear_cache", outcome="ok")
	return _ok({"cleared": True})


def _clamp_int(value, default: int, low: int, high: int) -> int:
	try:
		number = int(value)
	except (TypeError, ValueError):
		number = default
	return min(high, max(low, number))


@frappe.whitelist(methods=["GET"])
def settings_summary() -> dict:
	"""Manager-only view of the effective configuration.

	Never returns the credential. The base URL is included because a manager
	is the person who configured it; the chat surface never receives it.
	"""

	_require_manager()
	settings = _settings()
	try:
		credential_set = bool(settings.get_password("credential", raise_exception=False))
	except Exception:
		credential_set = False

	return _ok(
		{
			"enabled": _is_configured(settings),
			"backend": str(getattr(settings, "backend", "") or ""),
			"base_url": str(getattr(settings, "base_url", "") or ""),
			"assistant_id": str(getattr(settings, "assistant_id", "") or ""),
			"tenant_id": str(getattr(settings, "tenant_id", "") or ""),
			"verify_tls": bool(getattr(settings, "verify_tls", 0)),
			"request_timeout": int(getattr(settings, "request_timeout", 0) or 0),
			"features_ttl": int(getattr(settings, "features_ttl", 0) or 0),
			"max_message_chars": int(getattr(settings, "max_message_chars", 0) or 0),
			"rate_limit_per_hour": int(getattr(settings, "rate_limit_per_hour", 0) or 0),
			"audit_enabled": bool(getattr(settings, "audit_enabled", 0)),
			"audit_include_content": bool(getattr(settings, "audit_include_content", 0)),
			"credential_set": credential_set,
			"credential_expires_on": str(getattr(settings, "credential_expires_on", "") or ""),
		}
	)


@frappe.whitelist(methods=["GET"])
def audit_log(limit: int = 50, start: int = 0) -> dict:
	"""Manager-only, newest-first audit page.

	Detail is redacted at write time; it is truncated again here so a single
	row cannot blow up the response.
	"""

	_require_manager()
	page_size = _clamp_int(limit, 50, 1, 200)
	offset = _clamp_int(start, 0, 0, 1_000_000)

	rows = frappe.get_all(
		"Nvoos Bridge Audit",
		fields=[
			"name",
			"timestamp",
			"user",
			"action",
			"outcome",
			"backend",
			"assistant_id",
			"tool_names",
			"http_status",
			"duration_ms",
			"detail",
		],
		order_by="creation desc",
		limit_start=offset,
		limit_page_length=page_size,
	)

	for row in rows:
		try:
			row["tool_names"] = json.loads(row.get("tool_names") or "[]")
		except (TypeError, ValueError):
			row["tool_names"] = []
		row["timestamp"] = str(row.get("timestamp") or "")
		row["detail"] = str(row.get("detail") or "")[:2000]

	return _ok(
		{
			"rows": rows,
			"total": frappe.db.count("Nvoos Bridge Audit"),
			"limit": page_size,
			"start": offset,
		}
	)
