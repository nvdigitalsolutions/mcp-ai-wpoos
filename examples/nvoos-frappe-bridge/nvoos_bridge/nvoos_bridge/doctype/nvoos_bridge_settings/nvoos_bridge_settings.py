# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

from __future__ import annotations

import re
from urllib.parse import urlparse

import frappe
from frappe import _
from frappe.model.document import Document

from nvoos_bridge.nvoos import cache


class NvoosBridgeSettings(Document):
	def validate(self) -> None:
		self._validate_target()
		self._validate_limits()
		self._preserve_credential()

	def on_update(self) -> None:
		cache.clear()
		old = self.get_doc_before_save()
		if old and bool(old.audit_include_content) != bool(self.audit_include_content):
			from nvoos_bridge.nvoos import audit

			audit.record(
				action="settings_update",
				outcome="ok",
				detail={
					"field": "audit_include_content",
					"value": bool(self.audit_include_content),
				},
			)

	def _validate_target(self) -> None:
		base_url = str(self.base_url or "").strip().rstrip("/")
		if not base_url:
			frappe.throw(_("Base URL is required."))
		self.base_url = base_url

		try:
			parsed = urlparse(base_url)
			# Accessing .port raises ValueError for a malformed port.
			# Do not bind it to ``_``: that would shadow the gettext helper.
			_port = parsed.port  # noqa: F841
		except ValueError:
			frappe.throw(_("Base URL has an invalid port."))

		if parsed.scheme != "https" and not frappe.conf.get("developer_mode"):
			frappe.throw(_("Base URL must use HTTPS. HTTP is allowed only in developer mode."))
		if parsed.scheme not in ("http", "https") or not parsed.netloc:
			frappe.throw(_("Base URL must be an absolute http(s) URL."))
		if parsed.username or parsed.password:
			frappe.throw(_("Base URL must not contain credentials."))
		if parsed.fragment:
			frappe.throw(_("Base URL must not contain a fragment."))

		if self.backend not in ("wordpress", "laravel"):
			frappe.throw(_("Backend must be wordpress or laravel."))

		assistant = str(self.assistant_id or "").strip()
		if not assistant:
			frappe.throw(_("Assistant ID is required."))
		if not re.fullmatch(r"[0-9]{1,10}", assistant) or not 1 <= int(assistant) <= 2**31 - 1:
			frappe.throw(_("Assistant ID must be a positive integer."))
		self.assistant_id = str(int(assistant))

		tenant = str(self.tenant_id or "").strip()
		if self.backend == "laravel" and not tenant:
			frappe.throw(_("Tenant ID is required for the Laravel backend."))
		if tenant and not re.fullmatch(r"[A-Za-z0-9][A-Za-z0-9_-]{0,63}", tenant):
			frappe.throw(
				_("Tenant ID must be 1-64 letters, digits, hyphens or underscores, starting alphanumeric.")
			)
		self.tenant_id = tenant

	def _validate_limits(self) -> None:
		self.request_timeout = min(120, max(3, int(self.request_timeout or 30)))
		self.features_ttl = min(3600, max(60, int(self.features_ttl or 300)))
		self.max_message_chars = min(32000, max(1, int(self.max_message_chars or 8000)))
		self.rate_limit_per_hour = min(1000, max(0, int(self.rate_limit_per_hour or 0)))

	def _preserve_credential(self) -> None:
		"""A blank password field keeps the stored secret.

		Frappe may hydrate a Password field with an empty value or a mask. Both
		are treated as "leave it alone"; only a non-empty, non-mask value is a
		new credential.
		"""

		credential = str(self.credential or "").strip()
		if credential and credential != "*****":
			return
		self.credential = None

		old = self.get_doc_before_save()
		if not old:
			return
		try:
			secret = old.get_password("credential", raise_exception=False)
		except Exception:
			secret = None
		if secret:
			self.credential = secret
