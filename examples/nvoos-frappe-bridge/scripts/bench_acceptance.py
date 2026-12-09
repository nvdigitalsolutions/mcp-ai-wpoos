# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary
#
# L2 acceptance suite for the NV oOS bridge (Proposal 187 validation plan, V0/V2).
#
# Runs inside the bench container, next to the running site, so it can use both
# the HTTP surface (session, CSRF, roles, rate limit) and the ORM/cache (audit
# permission checks, bucket resets). The contract fixture must be running; the
# `bench-acceptance.sh` wrapper starts it and seeds the site first.
#
# Exit code: 0 when every check passes, 1 when any check fails.
#
# Check ids map to the acceptance matrix in
# docs/project/proposals/187-frappe-bridge-bench-validation-plan.md §4:
#   A7 CSRF missing       A8 CSRF present        A9 no state via GET
#   A10 guest denied      A11 role gating        A12 rate limit
#   A13 error envelope    A14 audit append-only  A15 logs clean
# plus A6b (no plaintext credential at rest) and two static guards.

from __future__ import annotations

import glob
import json
import os
import re
import sys
import time
from pathlib import Path

import frappe
import requests

BASE = os.environ.get("NVOOS_ACCEPTANCE_BASE", "http://localhost:8000")
SITE = os.environ.get("SITE", "localhost")
SITES_PATH = os.environ.get("SITES_PATH", "/home/frappe/frappe-bench/sites")
BENCH = os.environ.get("FRAPPE_BENCH_ROOT", "/home/frappe/frappe-bench")
APP = Path(os.environ.get("NVOOS_APP", "/workspace/examples/nvoos-frappe-bridge"))

MANAGER = "nvoos-manager@example.test"
USER = "nvoos-user@example.test"
NOBODY = "nvoos-nobody@example.test"
PASSWORD = os.environ.get("NVOOS_SEED_PASSWORD", "")
CREDENTIAL = os.environ.get("NVOOS_SEED_CREDENTIAL", "")

TIMEOUT = 30
READ_METHODS = ("boot", "features", "assistants", "health", "settings_summary", "audit_log")
WRITE_METHODS = ("chat", "test_connection", "clear_cache")

results: list[dict] = []
session_tokens: dict[int, str] = {}


def record(check_id: str, name: str, ok: bool, detail: str = "") -> None:
	results.append({"id": check_id, "name": name, "ok": bool(ok), "detail": detail})
	print(f"{'PASS' if ok else 'FAIL'} {check_id:<4} {name}" + (f" — {detail}" if detail else ""))


def url(method: str) -> str:
	return f"{BASE}/api/method/nvoos_bridge.api.{method}"


def call(session: requests.Session, method: str, http: str = "GET", payload=None, csrf=False, headers=None):
	request_headers = dict(headers or {})
	if csrf:
		request_headers["X-Frappe-CSRF-Token"] = token(session)
	return session.request(
		http,
		url(method),
		json=payload,
		headers=request_headers,
		timeout=TIMEOUT,
		allow_redirects=False,
	)


def message_of(response) -> dict:
	try:
		body = response.json()
	except ValueError:
		return {}
	if not isinstance(body, dict):
		return {}
	return body.get("message") or {}


def login(email: str) -> requests.Session:
	session = requests.Session()
	response = session.post(
		f"{BASE}/api/method/login",
		json={"usr": email, "pwd": PASSWORD},
		timeout=TIMEOUT,
	)
	if response.status_code != 200:
		raise SystemExit(f"login failed for {email}: HTTP {response.status_code}")
	return session


def boot(session: requests.Session) -> tuple[int, dict]:
	response = call(session, "boot")
	payload = message_of(response)
	data = payload.get("data") or {}
	if isinstance(data, dict) and data.get("csrf_token"):
		session_tokens[id(session)] = data["csrf_token"]
	return response.status_code, data


def token(session: requests.Session) -> str:
	return session_tokens.get(id(session), "")


def clear_rate_buckets(users: list[str]) -> None:
	window = int(time.time()) // 3600
	for user in users:
		try:
			frappe.cache().delete_value(f"nvoos_bridge:rate:{user}:{window}")
		except Exception:
			pass


def save_settings(**fields) -> None:
	settings = frappe.get_single("Nvoos Bridge Settings")
	for key, value in fields.items():
		setattr(settings, key, value)
	settings.save(ignore_permissions=True)
	frappe.db.commit()


def main() -> int:
	if not PASSWORD or not CREDENTIAL:
		raise SystemExit("NVOOS_SEED_PASSWORD and NVOOS_SEED_CREDENTIAL are required")

	os.chdir(SITES_PATH)
	frappe.init(site=SITE, sites_path=SITES_PATH)
	frappe.connect()
	frappe.set_user("Administrator")

	settings = frappe.get_single("Nvoos Bridge Settings")
	stored = settings.get_password("credential", raise_exception=False)
	original_rate_limit = int(settings.rate_limit_per_hour or 0)

	manager = login(MANAGER)
	user = login(USER)
	nobody = login(NOBODY)

	manager_status, manager_boot = boot(manager)
	user_status, user_boot = boot(user)
	nobody_status, _ = boot(nobody)

	# -- A10  Guest denied -------------------------------------------------
	guest = requests.Session()
	guest_boot = call(guest, "boot")
	guest_chat = call(guest, "chat", "POST", {"message": "hello"})
	record(
		"A10",
		"guest denied",
		guest_boot.status_code == 403 and guest_chat.status_code in (400, 403),
		f"boot {guest_boot.status_code}, chat {guest_chat.status_code}",
	)

	# -- A11  Role gating --------------------------------------------------
	checks = {
		"manager boot": (manager_status == 200 and manager_boot.get("manager") is True, manager_status),
		"user boot": (user_status == 200 and user_boot.get("manager") is False, user_status),
		"nobody boot": (nobody_status == 403, nobody_status),
	}
	for method in ("health", "settings_summary", "audit_log"):
		checks[f"manager {method}"] = (call(manager, method).status_code == 200, None)
		checks[f"user {method}"] = (call(user, method).status_code == 403, None)
	checks["user features"] = (call(user, "features").status_code == 200, None)
	checks["user assistants"] = (call(user, "assistants").status_code == 200, None)
	failed = [name for name, (ok, _) in checks.items() if not ok]
	record("A11", "role gating over HTTP", not failed, "failed: " + ", ".join(failed) if failed else "")

	# -- A7  CSRF missing → rejected; no state change ----------------------
	frappe.db.commit()
	before = frappe.db.count("Nvoos Bridge Audit")
	a7 = call(manager, "chat", "POST", {"message": "csrf probe"})
	frappe.db.commit()
	after = frappe.db.count("Nvoos Bridge Audit")
	a7_text = a7.text
	record(
		"A7",
		"CSRF missing rejected",
		a7.status_code == 400 and ("CSRFTokenError" in a7_text or "Invalid Request" in a7_text) and after == before,
		f"HTTP {a7.status_code}, audit {before}->{after}",
	)

	# -- A8  CSRF present → accepted --------------------------------------
	a8 = call(manager, "chat", "POST", {"message": "hello from acceptance"}, csrf=True)
	a8_body = message_of(a8)
	a8_data = a8_body.get("data") or {}
	record(
		"A8",
		"CSRF present accepted",
		a8.status_code == 200
		and a8_body.get("success") is True
		and a8_data.get("reply") == "Fixture reply"
		and a8_data.get("tool_calls") == ["web_search"],
		f"HTTP {a8.status_code}, body {a8.text[:200]!r}",
	)

	# -- A9  No state change via a safe method ----------------------------
	method_failures = []
	for method in WRITE_METHODS:
		status = call(manager, method, "GET").status_code
		if status not in (403, 405):
			method_failures.append(f"GET {method}={status}")
	for method in READ_METHODS:
		status = call(manager, method, "POST", csrf=True).status_code
		if status not in (403, 405):
			method_failures.append(f"POST {method}={status}")
	record("A9", "no state via GET / no read via POST", not method_failures, ", ".join(method_failures))

	# -- A12  Rate limit: per user, 429 + retry_after ----------------------
	clear_rate_buckets([MANAGER, USER])
	save_settings(rate_limit_per_hour=3)
	try:
		statuses = [call(manager, "chat", "POST", {"message": "rate"}, csrf=True).status_code for _ in range(3)]
		limited = call(manager, "chat", "POST", {"message": "rate"}, csrf=True)
		limited_body = message_of(limited)
		limited_error = limited_body.get("error") if isinstance(limited_body, dict) else {}
		user_call = call(user, "chat", "POST", {"message": "rate user"}, csrf=True)
		record(
			"A12",
			"rate limit + retry_after",
			statuses == [200, 200, 200]
			and limited.status_code == 429
			and (limited_error or {}).get("code") == "rate_limited"
			and int((limited_error or {}).get("retry_after") or 0) > 0
			and user_call.status_code == 200,
			f"first3={statuses}, 4th={limited.status_code}, user={user_call.status_code}",
		)
	finally:
		save_settings(rate_limit_per_hour=original_rate_limit)
		clear_rate_buckets([MANAGER, USER])

	# -- A13  Deterministic error envelope, no leaks ----------------------
	a13_failures = []
	empty = call(manager, "chat", "POST", {"message": "   "}, csrf=True)
	empty_code = (message_of(empty).get("error") or {}).get("code")
	if empty.status_code != 400 or empty_code != "empty_message":
		a13_failures.append(f"empty={empty.status_code}/{empty_code}")

	too_long = call(manager, "chat", "POST", {"message": "x" * 9000}, csrf=True)
	too_long_code = (message_of(too_long).get("error") or {}).get("code")
	if too_long.status_code != 400 or too_long_code != "message_too_long":
		a13_failures.append(f"long={too_long.status_code}/{too_long_code}")

	original_base = settings.base_url
	original_credential = stored
	try:
		save_settings(credential="wrong-credential-for-acceptance")
		bad = call(manager, "chat", "POST", {"message": "hello"}, csrf=True)
		bad_code = (message_of(bad).get("error") or {}).get("code")
		bad_text = bad.text
		if bad.status_code != 401 or bad_code != "credential_invalid":
			a13_failures.append(f"badcred={bad.status_code}/{bad_code}")
		if "wrong-credential-for-acceptance" in bad_text or (original_credential or "") in bad_text:
			a13_failures.append("credential echoed")
		if "Traceback" in bad_text:
			a13_failures.append("traceback leaked")

		save_settings(base_url="http://127.0.0.1:1")
		down = call(manager, "chat", "POST", {"message": "hello"}, csrf=True)
		down_code = (message_of(down).get("error") or {}).get("code")
		if down.status_code != 502 or down_code != "unreachable":
			a13_failures.append(f"down={down.status_code}/{down_code}")
	finally:
		save_settings(base_url=original_base, credential=original_credential)
	record("A13", "error envelope deterministic", not a13_failures, ", ".join(a13_failures))

	# -- A14  Audit append-only, content-free -----------------------------
	a14_failures = []
	sentinel = f"audit-sentinel-{int(time.time())}"
	sent = call(manager, "chat", "POST", {"message": sentinel}, csrf=True)
	if sent.status_code != 200:
		a14_failures.append(f"sentinel chat {sent.status_code}")
	log_response = call(manager, "audit_log", payload=None)
	rows = (message_of(log_response).get("data") or {}).get("rows") or []
	chat_rows = [row for row in rows if row.get("action") == "chat" and row.get("user") == MANAGER]
	blob = json.dumps(chat_rows)
	if not chat_rows:
		a14_failures.append("no chat audit row")
	if sentinel in blob or CREDENTIAL in blob:
		a14_failures.append("content/secret in audit")

	row_name = rows[0]["name"] if rows else None
	if row_name:
		frappe.set_user(USER)
		for action in ("update", "delete"):
			try:
				if action == "update":
					doc = frappe.get_doc("Nvoos Bridge Audit", row_name)
					doc.detail = "{}"
					doc.save()
				else:
					frappe.delete_doc("Nvoos Bridge Audit", row_name)
				a14_failures.append(f"user could {action} audit row")
			except frappe.PermissionError:
				pass
			except Exception as exc:  # noqa: BLE001 - any non-permission error is a failure
				a14_failures.append(f"{action}: {type(exc).__name__}")
		frappe.set_user("Administrator")
	record("A14", "audit append-only, content-free", not a14_failures, ", ".join(a14_failures))

	# -- A15  No credential in logs --------------------------------------
	needles = [value for value in (CREDENTIAL, "dev-cred-1") if value]
	hits = []
	for pattern in (f"{BENCH}/logs/*.log", f"{SITES_PATH}/{SITE}/logs/*.log"):
		for path in glob.glob(pattern):
			try:
				text = Path(path).read_text(errors="ignore")
			except OSError:
				continue
			for needle in needles:
				if needle and needle in text:
					hits.append(f"{Path(path).name}:{needle[:6]}…")
	record("A15", "logs contain no credential", not hits, ", ".join(hits))

	# -- A6b  Credential encrypted at rest --------------------------------
	frappe.db.commit()
	masked_rows = frappe.db.sql(
		"select value from `tabSingles` where doctype=%s and field=%s",
		("Nvoos Bridge Settings", "credential"),
	)
	masked_value = str(masked_rows[0][0]) if masked_rows else ""
	auth_rows = frappe.db.sql(
		"select password from `__Auth` where doctype=%s and fieldname=%s",
		("Nvoos Bridge Settings", "credential"),
	)
	auth_value = str(auth_rows[0][0]) if auth_rows else ""
	mask_ok = (not masked_value) or set(masked_value) <= {"*"}
	plaintext_at_rest = CREDENTIAL in masked_value or (bool(auth_value) and CREDENTIAL == auth_value)
	record(
		"A6b",
		"credential encrypted at rest",
		mask_ok and bool(auth_value) and not plaintext_at_rest,
		f"singles={masked_value[:6]!r} auth={auth_value[:8]!r}",
	)

	# -- Static: no guest surface, no ignore_csrf ------------------------
	allowed = []
	for path in (APP / "nvoos_bridge").rglob("*.py"):
		if "node_modules" in path.parts or "__pycache__" in path.parts:
			continue
		if "allow_guest=True" in path.read_text(errors="ignore"):
			allowed.append(str(path.relative_to(APP)))
	record("A10s", "no allow_guest=True", not allowed, ", ".join(allowed))

	site_config = Path(SITES_PATH) / SITE / "site_config.json"
	config_text = site_config.read_text() if site_config.exists() else ""
	record("A17", "ignore_csrf absent", "ignore_csrf" not in config_text)

	# -- A18p  Page shell references a servable bundle --------------------
	# Both Playwright lanes run against the static harness, so nothing else in
	# the suite would catch a malformed script tag in the Frappe page template.
	page = manager.get(f"{BASE}/nvoos", timeout=TIMEOUT)
	script = re.search(
		r'<script type="module" src="(/assets/nvoos_bridge/[^"]+\.js)"></script>',
		page.text,
	)
	bundle_status = (
		manager.get(f"{BASE}{script.group(1)}", timeout=TIMEOUT).status_code
		if script
		else 0
	)
	record(
		"A18p",
		"page shell loads the bundle",
		page.status_code == 200
		and 'id="nvoos-root"' in page.text
		and script is not None
		and bundle_status == 200,
		f"page {page.status_code}, bundle {bundle_status}",
	)

	frappe.db.commit()
	return 0 if all(item["ok"] for item in results) else 1


if __name__ == "__main__":
	try:
		code = main()
	except SystemExit:
		raise
	except Exception as exc:  # noqa: BLE001 - infrastructure failure is a non-zero exit
		print(f"\nacceptance runner crashed: {type(exc).__name__}: {exc}", file=sys.stderr)
		code = 1
	finally:
		try:
			frappe.destroy()
		except Exception:
			pass

	total = len(results)
	passed = sum(1 for item in results if item["ok"])
	print(f"\n{passed}/{total} checks passed")
	sys.exit(code)
