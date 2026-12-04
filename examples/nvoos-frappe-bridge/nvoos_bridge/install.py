# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

"""Install-time role provisioning.

Both hooks are idempotent. They run as Administrator during install; no
``ignore_permissions`` is used here, because the install user already has every
permission. The only runtime ``ignore_permissions`` uses are the append-only
audit writer and the server-owned Health snapshot (both commented at the call
site).
"""

import frappe

ROLES = {
	"Nvoos Bridge User": 0,
	"Nvoos Bridge Manager": 1,
}


def _ensure_roles() -> None:
	for role, desk_access in ROLES.items():
		if frappe.db.exists("Role", role):
			continue
		frappe.get_doc(
			{
				"doctype": "Role",
				"role_name": role,
				"desk_access": desk_access,
			}
		).insert()


def before_install() -> None:
	_ensure_roles()


def after_install() -> None:
	_ensure_roles()
