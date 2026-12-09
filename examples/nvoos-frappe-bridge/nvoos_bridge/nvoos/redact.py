# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

"""Recursive redaction for audit rows, logs and error detail.

The match is deliberately broad (a key containing any sensitive fragment is
redacted). Over-redacting a ``token_count`` is cheaper than leaking a token.
"""

from __future__ import annotations

from typing import Any

REDACTED = "[redacted]"

SENSITIVE_FRAGMENTS = (
	"authorization",
	"credential",
	"password",
	"secret",
	"token",
	"api_key",
	"apikey",
	"cookie",
)


def is_sensitive_key(key: Any) -> bool:
	if not isinstance(key, str):
		return False
	lowered = key.lower()
	return any(fragment in lowered for fragment in SENSITIVE_FRAGMENTS)


def redact(value: Any) -> Any:
	"""Return a copy with sensitive dict keys replaced."""

	if isinstance(value, dict):
		return {
			key: (REDACTED if is_sensitive_key(key) else redact(item))
			for key, item in value.items()
		}
	if isinstance(value, (list, tuple)):
		return [redact(item) for item in value]
	return value
