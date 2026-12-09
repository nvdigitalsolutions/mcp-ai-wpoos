# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

from frappe.model.document import Document


class NvoosBridgeHealth(Document):
	"""Read-only in the UI; written by the manager action and the scheduler."""
