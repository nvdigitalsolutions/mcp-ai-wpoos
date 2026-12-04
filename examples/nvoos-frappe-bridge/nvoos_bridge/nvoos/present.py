# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

"""Presenters for upstream payloads.

The bridge treats every NV oOS response as untrusted input (OWASP API10). A
presenter returns a **new** dict built from named keys and never spreads the
upstream object, so a field added upstream cannot reach the browser until it is
named here. The unit tests assert the exact key set, which makes adding a field
a deliberate edit rather than an accident.
"""

from __future__ import annotations

# The one place the assistant shape is declared. The chat UI renders exactly
# these fields; keep it in step with `frontend/src/api.ts`.
ASSISTANT_KEYS = ("id", "label", "provider", "model")


def present_assistants(rows) -> list[dict]:
	"""Project the upstream assistant list to the four fields the UI renders.

	``provider`` and ``model`` may live on the row or on the raw upstream object
	the client keeps; either way they are the only extra fields surfaced.
	"""

	presented: list[dict] = []
	for row in rows or []:
		if not isinstance(row, dict):
			continue
		assistant_id = str(row.get("id") or "").strip()
		if not assistant_id:
			continue
		raw = row.get("raw") if isinstance(row.get("raw"), dict) else {}
		presented.append(
			{
				"id": assistant_id,
				"label": str(row.get("label") or f"Assistant {assistant_id}"),
				"provider": str(raw.get("provider") or row.get("provider") or ""),
				"model": str(raw.get("model") or row.get("model") or ""),
			}
		)
	return presented
