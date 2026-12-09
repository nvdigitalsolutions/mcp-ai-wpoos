# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

from frappe.model.document import Document


class NvoosBridgeAudit(Document):
	"""Append-only; no role has create/write/delete permission."""
