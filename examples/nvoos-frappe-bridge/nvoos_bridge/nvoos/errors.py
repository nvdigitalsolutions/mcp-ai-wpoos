# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

"""Typed errors for the NV oOS client.

An upstream response body is never included in the message: it can contain a
credential echoed by a proxy, a provider payload, or tenant data. The HTTP
status is mapped to a stable code and a human sentence.
"""

from __future__ import annotations


class BridgeError(Exception):
	"""A failure the bridge can render without leaking upstream detail."""

	def __init__(
		self,
		code: str,
		message: str,
		status: int = 0,
		request_id: str | None = None,
		retry_after: int | None = None,
	) -> None:
		super().__init__(message)
		self.code = code
		self.message = message
		self.status = status
		self.request_id = request_id
		self.retry_after = retry_after

	def to_dict(self) -> dict:
		data: dict = {"code": self.code, "message": self.message}
		if self.request_id:
			data["request_id"] = self.request_id
		if self.retry_after is not None:
			data["retry_after"] = self.retry_after
		return data


_STATUS_MAP = {
	400: ("bad_request", "The NV oOS target rejected the request."),
	401: ("credential_invalid", "The NV oOS credential was rejected."),
	403: ("forbidden", "The NV oOS target refused the request."),
	404: ("not_found", "The requested NV oOS resource was not found."),
	409: ("tenant_required", "The NV oOS target requires a tenant selection."),
	429: ("rate_limited", "The NV oOS target is rate-limiting this bridge."),
	502: ("upstream_error", "The NV oOS target returned an invalid response."),
	503: ("upstream_unavailable", "The NV oOS target is unavailable."),
	504: ("upstream_timeout", "The NV oOS target timed out."),
}


def from_status(status: int, retry_after: int | None = None) -> BridgeError:
	"""Map an upstream HTTP status to a safe BridgeError."""

	code, message = _STATUS_MAP.get(
		status,
		("upstream_error", f"Unexpected response from the NV oOS target (HTTP {status})."),
	)
	return BridgeError(code, message, status=status, retry_after=retry_after)
