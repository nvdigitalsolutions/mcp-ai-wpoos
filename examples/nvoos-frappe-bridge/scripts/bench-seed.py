# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary
#
# Idempotent seed for the local bench (Proposal 187, validation plan V0).
#
# Creates the three identities the acceptance matrix needs and points Settings
# at the contract fixture (or at any target supplied through the environment).
# Run inside the bench container with the bench virtualenv:
#
#   docker compose -f docker/bench-compose.yml exec -T bench bash -lc \
#     "SITES_PATH=/home/frappe/frappe-bench/sites \
#      NVOOS_SEED_PASSWORD=... NVOOS_SEED_CREDENTIAL=... \
#      /home/frappe/frappe-bench/env/bin/python \
#      /workspace/examples/nvoos-frappe-bridge/scripts/bench-seed.py"
#
# Environment:
#   SITE                      site name (default: localhost)
#   SITES_PATH                bench sites directory
#   NVOOS_SEED_PASSWORD       required; password for all three identities
#   NVOOS_SEED_CREDENTIAL     required; bearer credential sent upstream
#   NVOOS_SEED_BASE_URL       target base URL (default: http://127.0.0.1:4319)
#   NVOOS_SEED_BACKEND        wordpress | laravel (default: wordpress)
#   NVOOS_SEED_ASSISTANT_ID   assistant id (default: 1)
#   NVOOS_SEED_TENANT_ID      tenant id; required for laravel
#   NVOOS_SEED_RATE_LIMIT     per-user hourly limit (default: 120)
#
# The script refuses to run unless the bench has developer_mode on: it creates
# users with known passwords and points a site at an HTTP fixture, neither of
# which may happen on a production bench.

from __future__ import annotations

import json
import os
import sys

import frappe

MANAGER = "nvoos-manager@example.test"
USER = "nvoos-user@example.test"
NOBODY = "nvoos-nobody@example.test"


def _env(name: str, default: str | None = None) -> str:
	value = os.environ.get(name, default)
	if value is None or not str(value).strip():
		raise SystemExit(f"{name} is required")
	return str(value)


def _fail(message: str) -> None:
	raise SystemExit(f"bench-seed: {message}")


def ensure_user(email: str, first_name: str, roles: list[str], password: str) -> list[str]:
	if frappe.db.exists("User", email):
		doc = frappe.get_doc("User", email)
	else:
		doc = frappe.get_doc(
			{
				"doctype": "User",
				"email": email,
				"first_name": first_name,
				"user_type": "System User",
				"send_welcome_email": 0,
				"enabled": 1,
			}
		)
		doc.insert(ignore_permissions=True)

	doc.enabled = 1
	doc.new_password = password
	doc.save(ignore_permissions=True)

	# Exact role set: a previous run (or a manual click) must not grant more
	# than the acceptance matrix expects.
	desired = set(roles)
	current = {row.role for row in doc.roles}
	for role in sorted(current - desired):
		doc.remove_roles(role)
	for role in sorted(desired - current):
		doc.add_roles(role)

	return sorted({row.role for row in doc.roles})


def main() -> None:
	site = os.environ.get("SITE", "localhost")
	sites_path = os.environ.get("SITES_PATH", "/home/frappe/frappe-bench/sites")
	password = _env("NVOOS_SEED_PASSWORD")
	credential = _env("NVOOS_SEED_CREDENTIAL")
	base_url = os.environ.get("NVOOS_SEED_BASE_URL", "http://127.0.0.1:4319").rstrip("/")
	backend = os.environ.get("NVOOS_SEED_BACKEND", "wordpress").strip().lower()
	assistant_id = os.environ.get("NVOOS_SEED_ASSISTANT_ID", "1").strip()
	tenant_id = os.environ.get("NVOOS_SEED_TENANT_ID", "").strip()
	rate_limit = int(os.environ.get("NVOOS_SEED_RATE_LIMIT", "120"))

	# Frappe resolves relative log paths ("../logs") against the process cwd;
	# the bench CLI normally runs from the sites directory. Do the same so a
	# direct `env/bin/python` invocation writes bench logs, not $HOME logs.
	os.chdir(sites_path)
	frappe.init(site=site, sites_path=sites_path)
	frappe.connect()
	try:
		if not frappe.conf.get("developer_mode"):
			_fail("developer_mode is off; this seeder must not run on a production bench")

		frappe.set_user("Administrator")

		for role in ("Nvoos Bridge User", "Nvoos Bridge Manager"):
			if not frappe.db.exists("Role", role):
				_fail(f"role {role!r} is missing; run bench migrate/install first")

		manager_roles = ensure_user(
			MANAGER, "Nvoos Manager", ["Nvoos Bridge Manager"], password
		)
		user_roles = ensure_user(USER, "Nvoos User", ["Nvoos Bridge User"], password)
		nobody_roles = ensure_user(NOBODY, "Nvoos Nobody", [], password)

		settings = frappe.get_single("Nvoos Bridge Settings")
		settings.enabled = 1
		settings.backend = backend
		settings.base_url = base_url
		settings.assistant_id = assistant_id
		settings.tenant_id = tenant_id
		settings.verify_tls = 1
		settings.request_timeout = 15
		settings.features_ttl = 60
		settings.max_message_chars = 8000
		settings.rate_limit_per_hour = rate_limit
		settings.audit_enabled = 1
		settings.audit_include_content = 0
		settings.credential = credential
		settings.save(ignore_permissions=True)

		frappe.db.commit()

		print(
			json.dumps(
				{
					"site": site,
					"users": {
						MANAGER: manager_roles,
						USER: user_roles,
						NOBODY: nobody_roles,
					},
					"settings": {
						"enabled": 1,
						"backend": backend,
						"base_url": base_url,
						"assistant_id": assistant_id,
						"tenant_id": tenant_id,
						"rate_limit_per_hour": rate_limit,
						"credential_set": bool(
							settings.get_password("credential", raise_exception=False)
						),
					},
				},
				indent=2,
			)
		)
	finally:
		frappe.destroy()


if __name__ == "__main__":
	try:
		main()
	except SystemExit:
		raise
	except Exception as exc:  # noqa: BLE001 - a failed seed must be a non-zero exit
		print(f"bench-seed: {type(exc).__name__}: {exc}", file=sys.stderr)
		sys.exit(1)
