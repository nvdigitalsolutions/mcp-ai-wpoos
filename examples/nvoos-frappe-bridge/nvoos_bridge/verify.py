# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

"""Operator-run conformance checks for a bench (Proposal 187, V1).

Not whitelisted: nothing here is reachable over HTTP. Run from the bench:

    bench --site <site> execute nvoos_bridge.verify.v1_schema

    bench --site <site> execute nvoos_bridge.verify.v1_matrix

    bench --site <site> execute nvoos_bridge.verify.v1_cache

Every function prints one line per check with a stable prefix so a shell can
grep the evidence out of the bench log:

    V1SCHEMA  V1PERM  V1VALIDATION  V1SECRET  V1CACHE  V1SCHED

Why a module and not ``bench console``: the embedded shell executes each input
with a locals mapping that never becomes the module globals, so names imported
at the top of a piped script are invisible inside functions defined in the same
script (``NameError: name 'api' is not defined``). An importable module has real
module globals and is therefore the only reliable place for these checks.

The module mutates Settings during the validation and credential checks. Every
mutation is rolled back or restored, and the final state is committed and
re-read before the function returns. The three ``v1-*`` identities are created
(if missing) with no password and the exact role set the matrix expects.
"""

from __future__ import annotations

import hashlib
import json
import re

import frappe

MANAGER = "v1-manager@example.test"
USER = "v1-user@example.test"
NOBODY = "v1-nobody@example.test"

DOCTYPES = ("Nvoos Bridge Settings", "Nvoos Bridge Audit", "Nvoos Bridge Health")
MASK = re.compile(r"^\**$")


def _emit(prefix: str, payload) -> None:
	print(prefix, json.dumps(payload, sort_keys=True, default=str))


def _ensure_user(email: str, roles: list[str]) -> list[str]:
	if frappe.db.exists("User", email):
		doc = frappe.get_doc("User", email)
	else:
		doc = frappe.get_doc(
			{
				"doctype": "User",
				"email": email,
				"first_name": email.split("@")[0],
				"send_welcome_email": 0,
				"user_type": "System User",
				"enabled": 1,
			}
		)
		doc.insert()
		# Commit, then re-read: saving an in-memory doc right after its own
		# insert trips ``check_if_latest`` (the row exists but the in-memory
		# ``_original_modified`` was never set).
		frappe.db.commit()
		doc = frappe.get_doc("User", email)

	desired = sorted(set(roles))
	# ``User.add_roles``/``remove_roles`` save on every call; a following save
	# then trips Frappe's ``check_if_latest`` because the in-memory ``modified``
	# no longer matches the row. Replace the child table and save once.
	doc.set("roles", [{"role": role} for role in desired])
	doc.enabled = 1
	doc.save()
	return desired


def _auth_row() -> str:
	rows = frappe.db.sql(
		"SELECT password FROM `__Auth` WHERE doctype=%s AND name=%s AND fieldname='credential'",
		("Nvoos Bridge Settings", "Nvoos Bridge Settings"),
	)
	return str(rows[0][0] or "") if rows else ""


def _single_value() -> str:
	rows = frappe.db.sql(
		"SELECT value FROM `tabSingles` WHERE doctype=%s AND field='credential'",
		("Nvoos Bridge Settings",),
	)
	return str(rows[0][0] or "") if rows else ""


def v1_schema() -> None:
	"""DocType metadata hash plus row counts, for the two-migrate check."""

	metas = {doctype: frappe.get_meta(doctype).as_dict() for doctype in DOCTYPES}
	blob = json.dumps(metas, sort_keys=True, default=str).encode("utf-8")

	singles = frappe.db.sql(
		"SELECT doctype, COUNT(*) AS n FROM `tabSingles` WHERE doctype IN %s GROUP BY doctype",
		(DOCTYPES,),
		as_dict=True,
	)
	roles = frappe.db.sql(
		"SELECT name FROM `tabRole` WHERE name LIKE 'Nvoos Bridge%' ORDER BY name",
		as_dict=True,
	)
	doctype_rows = frappe.db.sql(
		"SELECT name FROM `tabDocType` WHERE name IN %s ORDER BY name",
		(DOCTYPES,),
		as_dict=True,
	)

	_emit(
		"V1SCHEMA",
		{
			"site": frappe.local.site,
			"meta_md5": hashlib.md5(blob).hexdigest(),  # noqa: S324 - fingerprint, not a secret
			"audit_rows": frappe.db.count("Nvoos Bridge Audit"),
			"singles": {row["doctype"]: row["n"] for row in singles},
			"roles": [row["name"] for row in roles],
			"doctype_rows": [row["name"] for row in doctype_rows],
		},
	)


def v1_matrix() -> None:
	"""Permission, validation, credential, cache and scheduler checks."""

	_ensure_users()
	_emit("V1PERM", _permission_matrix())
	_emit("V1VALIDATION", _validation_matrix())
	_emit("V1SECRET", _secret_matrix())
	_emit("V1CACHE", _cache_matrix())
	_emit("V1SCHED", _scheduler_matrix())
	frappe.db.commit()


def v1_cache() -> None:
	"""The cache hit/miss check on its own (safe to rerun)."""

	_emit("V1CACHE", _cache_matrix())


def v6_audit(limit: int = 5) -> None:
	"""The newest audit rows, without message content (V6 credential rotation)."""

	rows = frappe.db.sql(
		"""
		SELECT name, creation, action, outcome, user, assistant_id, http_status
		FROM `tabNvoos Bridge Audit`
		ORDER BY creation DESC
		LIMIT %s
		""",
		(int(limit),),
		as_dict=True,
	)
	_emit("V6AUDIT", {"total": frappe.db.count("Nvoos Bridge Audit"), "rows": rows})


def v6_chat(message: str = "rotation probe") -> None:
	"""One turn through the whitelisted API path, so an audit row is written.
	Used by the credential-rotation drill; unlike ``v1_chat`` (client-level),
	this exercises the same code path the SPA uses."""

	from nvoos_bridge import api

	payload = api.chat(message=message)
	payload = payload if isinstance(payload, dict) else {}
	error = payload.get("error") if isinstance(payload.get("error"), dict) else {}
	data = payload.get("data") if isinstance(payload.get("data"), dict) else {}
	_emit(
		"V6CHAT",
		{
			"success": bool(payload.get("success")),
			"code": error.get("code"),
			"has_reply": bool(data.get("reply")),
		},
	)
	v6_audit(limit=3)


def v1_chat(message: str = "pong") -> None:
	"""One live chat turn against the configured target (use after restoring a
	live profile). Never prints the credential; the reply is truncated."""

	from nvoos_bridge.nvoos.client import NvoosClient
	from nvoos_bridge.nvoos.errors import BridgeError

	settings = frappe.get_single("Nvoos Bridge Settings")
	try:
		result = NvoosClient(settings=settings).chat(message)
	except BridgeError as error:
		_emit(
			"V1CHAT",
			{
				"ok": False,
				"code": error.code,
				"status": error.status,
				"message": error.message,
				"backend": settings.backend,
				"base_url": settings.base_url,
			},
		)
		return

	_emit(
		"V1CHAT",
		{
			"ok": True,
			"reply": str(result.get("reply") or "")[:120],
			"tool_calls": result.get("tool_calls") or [],
			"iterations": result.get("iterations"),
			"backend": settings.backend,
			"base_url": settings.base_url,
		},
	)


def _ensure_users() -> None:
	frappe.set_user("Administrator")
	_ensure_user(MANAGER, ["Nvoos Bridge Manager"])
	_ensure_user(USER, ["Nvoos Bridge User"])
	_ensure_user(NOBODY, [])
	frappe.db.commit()


def _permission_matrix() -> dict:
	from nvoos_bridge import api

	def chat_gate() -> bool:
		try:
			api._require_user()
			return True
		except frappe.PermissionError:
			return False

	expected = {
		"manager": {
			"settings_read": True,
			"settings_write": True,
			"health_read": True,
			"audit_read": True,
			"chat": True,
		},
		"user": {
			"settings_read": False,
			"settings_write": False,
			"health_read": False,
			"audit_read": False,
			"chat": True,
		},
		"nobody": {
			"settings_read": False,
			"settings_write": False,
			"health_read": False,
			"audit_read": False,
			"chat": False,
		},
	}
	identities = {"manager": MANAGER, "user": USER, "nobody": NOBODY}

	try:
		observed = {}
		for key, email in identities.items():
			frappe.set_user(email)
			observed[key] = {
				"settings_read": bool(frappe.has_permission("Nvoos Bridge Settings", "read")),
				"settings_write": bool(frappe.has_permission("Nvoos Bridge Settings", "write")),
				"health_read": bool(frappe.has_permission("Nvoos Bridge Health", "read")),
				"audit_read": bool(frappe.has_permission("Nvoos Bridge Audit", "read")),
				"chat": chat_gate(),
			}
	finally:
		frappe.set_user("Administrator")

	return {
		"observed": observed,
		"expected": expected,
		"as_expected": observed == expected,
	}


def _validation_matrix() -> dict:
	original_dev = bool(frappe.conf.get("developer_mode"))

	def attempt(label: str, expect_reject: bool = True, **changes) -> dict:
		doc = frappe.get_single("Nvoos Bridge Settings")
		for field, value in changes.items():
			setattr(doc, field, value)
		try:
			doc.save()
			message = "ACCEPTED"
		except Exception as error:  # noqa: BLE001 - the message is the evidence
			message = str(error).splitlines()[0][:140]
		frappe.db.rollback()
		# A save clears the document cache; clear it again after the rollback so
		# the next case cannot observe a rolled-back value from cache.
		frappe.clear_document_cache("Nvoos Bridge Settings", "Nvoos Bridge Settings")
		return {
			"case": label,
			"message": message,
			"saved": message == "ACCEPTED",
			"ok": (message == "ACCEPTED") != expect_reject,
		}

	cases = []
	try:
		frappe.conf.developer_mode = 0
		cases.append(attempt("http_outside_developer_mode", base_url="http://insecure.example"))
	finally:
		frappe.conf.developer_mode = original_dev

	cases.append(attempt("missing_base_url", base_url=""))
	cases.append(attempt("userinfo_in_url", base_url="https://user:pass@example.com"))
	cases.append(attempt("fragment_in_url", base_url="https://example.com/path#frag"))
	cases.append(attempt("missing_assistant", assistant_id=""))
	cases.append(attempt("non_numeric_assistant", assistant_id="abc"))
	cases.append(attempt("zero_assistant", assistant_id="0"))
	cases.append(attempt("out_of_range_assistant", assistant_id="99999999999"))
	cases.append(attempt("laravel_without_tenant", backend="laravel", tenant_id=""))
	cases.append(attempt("unsafe_tenant", backend="laravel", tenant_id="../etc"))
	cases.append(attempt("invalid_backend", backend="bogus"))
	cases.append(
		attempt(
			"valid_control",
			expect_reject=False,
			backend="wordpress",
			base_url="https://example.com",
			assistant_id="1",
			tenant_id="",
		)
	)

	return {"cases": cases, "all_ok": all(case["ok"] for case in cases)}


def _secret_matrix() -> dict:
	before = frappe.get_single("Nvoos Bridge Settings").get_password(
		"credential", raise_exception=False
	)
	if not before:
		return {"error": "no credential configured; seed the site first"}

	# 1. Blank field (the Desk sends an empty value when untouched).
	doc = frappe.get_single("Nvoos Bridge Settings")
	doc.credential = None
	doc.save()
	frappe.db.commit()
	after_blank = frappe.get_single("Nvoos Bridge Settings").get_password(
		"credential", raise_exception=False
	)

	# 2. Mask field (Frappe hydrates a Password field with ``*`` * length).
	doc = frappe.get_single("Nvoos Bridge Settings")
	doc.credential = "*" * len(before)
	doc.save()
	frappe.db.commit()
	after_mask = frappe.get_single("Nvoos Bridge Settings").get_password(
		"credential", raise_exception=False
	)

	auth_row = _auth_row()
	single = _single_value()

	# The ciphertext rotates on every genuine save (Fernet uses a random IV), so
	# the invariant is plaintext identity, not hash identity. The stored row must
	# never be the plaintext and the Single must stay a mask.
	plaintext_at_rest = bool(single) and single == before

	return {
		"blank_preserves_plaintext": after_blank == before,
		"mask_preserves_plaintext": after_mask == before,
		"single_is_mask": bool(MASK.fullmatch(single)),
		"single_matches_plaintext": plaintext_at_rest,
		"auth_row_present": bool(auth_row),
		"auth_looks_encrypted": auth_row.startswith("gAAAA"),
		"auth_is_plaintext": auth_row == before,
		"ok": (
			after_blank == before
			and after_mask == before
			and bool(MASK.fullmatch(single))
			and not plaintext_at_rest
			and bool(auth_row)
			and not auth_row == before
		),
	}


def _cache_matrix() -> dict:
	import requests

	from nvoos_bridge.nvoos import cache
	from nvoos_bridge.nvoos.client import NvoosClient

	settings = frappe.get_single("Nvoos Bridge Settings")
	base_url = str(settings.base_url or "").rstrip("/")
	token = settings.get_password("credential", raise_exception=False)
	headers = {"Authorization": f"Bearer {token}"}

	def stats() -> dict:
		response = requests.get(f"{base_url}/__stats", headers=headers, timeout=5)
		response.raise_for_status()
		return response.json()

	try:
		before = stats()
	except Exception as error:  # noqa: BLE001 - not a fixture target is a skip, not a failure
		return {
			"skipped": True,
			"reason": f"fixture stats unavailable: {type(error).__name__}",
			"base_url": base_url,
		}

	if not isinstance(before, dict) or "features" not in before:
		return {"skipped": True, "reason": "fixture stats shape", "base_url": base_url}

	client = NvoosClient(settings=settings)
	cache.clear()
	client.features(use_cache=True)
	first = stats()
	client.features(use_cache=True)
	second = stats()
	cache.clear()
	client.features(use_cache=True)
	third = stats()

	miss = int(first.get("features", 0)) - int(before.get("features", 0))
	hit = int(second.get("features", 0)) - int(first.get("features", 0))
	miss_again = int(third.get("features", 0)) - int(second.get("features", 0))

	return {
		"miss_hits_target": miss,
		"cached_calls_hit_target": hit,
		"second_miss_hits_target": miss_again,
		"ok": miss == 1 and hit == 0 and miss_again == 1,
	}


def _scheduler_matrix() -> dict:
	from nvoos_bridge.nvoos import tasks

	def snapshot() -> dict:
		health = frappe.get_single("Nvoos Bridge Health")
		return {
			"status": health.status,
			"backend": health.backend,
			"contract": health.contract,
			"endpoint_true": int(health.endpoint_true or 0),
			"endpoint_false": int(health.endpoint_false or 0),
			"gaps": health.gaps or "",
			"assistants_count": int(health.assistants_count or 0),
			"last_checked_at": str(health.last_checked_at or ""),
			"audit_rows": frappe.db.count("Nvoos Bridge Audit"),
		}

	def stable(a: dict, b: dict) -> bool:
		return {k: v for k, v in a.items() if k != "last_checked_at"} == {
			k: v for k, v in b.items() if k != "last_checked_at"
		}

	tasks.refresh_features()
	refresh_first = snapshot()
	tasks.refresh_features()
	refresh_second = snapshot()
	tasks.check_health()
	health_first = snapshot()
	tasks.check_health()
	health_second = snapshot()

	return {
		"refresh_stable": stable(refresh_first, refresh_second),
		"health_stable": stable(health_first, health_second),
		"refresh": refresh_first,
		"health": health_first,
		"ok": stable(refresh_first, refresh_second) and stable(health_first, health_second),
	}
