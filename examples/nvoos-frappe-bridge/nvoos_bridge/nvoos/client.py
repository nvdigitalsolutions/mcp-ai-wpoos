# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

"""The only code in the bridge that knows NV oOS exists.

The browser never imports this module and never sees its credential. The client
normalises both runtimes into one ``ChatResult`` and one ``BridgeError``; the
React app never parses an upstream envelope.
"""

from __future__ import annotations

import json
import time
from typing import Any
from urllib.parse import quote

import frappe
import requests

from nvoos_bridge.nvoos import cache
from nvoos_bridge.nvoos.errors import BridgeError, from_status

MAX_RESPONSE_BYTES = 1_048_576
MAX_SSE_CHARS = 1_000_000
USER_AGENT = "nvoos-frappe-bridge/0.1.0"

PREFIXES = {
	"wordpress": "/wp-json/mcp-ai/v1",
	"laravel": "/api/v1",
}


def _int_header(value: str | None) -> int | None:
	if not value:
		return None
	try:
		return int(value)
	except (TypeError, ValueError):
		return None


def _text_from_content(content: Any) -> str:
	if isinstance(content, str):
		return content
	if isinstance(content, list):
		parts = []
		for part in content:
			if isinstance(part, str):
				parts.append(part)
			elif isinstance(part, dict) and isinstance(part.get("text"), str):
				parts.append(part["text"])
		return "\n".join(parts)
	return ""


def _tool_name(entry: Any) -> str | None:
	if isinstance(entry, str):
		return entry
	if isinstance(entry, dict):
		for key in ("name", "slug", "tool", "tool_name"):
			value = entry.get(key)
			if isinstance(value, str) and value.strip():
				return value.strip()
	return None


class NvoosClient:
	"""HTTP client for one configured NV oOS target."""

	def __init__(self, settings=None, session: requests.Session | None = None) -> None:
		self.settings = settings or frappe.get_single("Nvoos Bridge Settings")
		self.backend = str(getattr(self.settings, "backend", "") or "wordpress").strip().lower()
		if self.backend not in PREFIXES:
			raise BridgeError(
				"configuration",
				f"Unsupported backend '{self.backend}'. Use wordpress or laravel.",
			)

		self.base_url = str(getattr(self.settings, "base_url", "") or "").strip().rstrip("/")
		if not self.base_url:
			raise BridgeError("configuration", "The NV oOS base URL is not configured.")

		try:
			self.token = self.settings.get_password("credential", raise_exception=True)
		except Exception as exc:  # Frappe raises when the Password field is empty.
			raise BridgeError(
				"credential_missing",
				"No NV oOS credential is configured.",
			) from exc

		self.assistant_id = str(getattr(self.settings, "assistant_id", "") or "").strip()
		self.tenant_id = str(getattr(self.settings, "tenant_id", "") or "").strip()
		self.timeout = max(1, int(getattr(self.settings, "request_timeout", 30) or 30))
		self.features_ttl = max(1, int(getattr(self.settings, "features_ttl", 300) or 300))

		self.session = session or requests.Session()
		self.session.headers.update(
			{
				"Authorization": f"Bearer {self.token}",
				"Accept": "application/json",
				"User-Agent": USER_AGENT,
			}
		)
		if self.backend == "laravel" and self.tenant_id:
			self.session.headers["X-Tenant-Id"] = self.tenant_id
		if not bool(getattr(self.settings, "verify_tls", 1)):
			self.session.verify = False

	# ------------------------------------------------------------------
	# Discovery
	# ------------------------------------------------------------------
	def features(self, use_cache: bool = True) -> dict:
		if use_cache:
			cached = cache.get(cache.FEATURES_KEY)
			if isinstance(cached, dict):
				return cached

		payload = self._request("GET", "/features")
		manifest = self._normalise_manifest(payload)
		cache.set(cache.FEATURES_KEY, manifest, self.features_ttl)
		return manifest

	def assistants(self, use_cache: bool = True) -> list[dict]:
		if use_cache:
			cached = cache.get(cache.ASSISTANTS_KEY)
			if isinstance(cached, list):
				return cached

		payload = self._request("GET", "/assistants")
		rows = self._extract_list(payload)
		assistants = []
		for row in rows:
			if not isinstance(row, dict):
				continue
			assistant_id = row.get("id") or row.get("assistant_id") or row.get("name")
			if assistant_id is None or str(assistant_id).strip() == "":
				continue
			label = row.get("name") or row.get("title") or row.get("label") or row.get("slug")
			assistants.append(
				{
					"id": str(assistant_id),
					"label": str(label or f"Assistant {assistant_id}"),
					"raw": row,
				}
			)
		cache.set(cache.ASSISTANTS_KEY, assistants, self.features_ttl)
		return assistants

	def health(self) -> dict:
		started = time.monotonic()
		manifest = self.features(use_cache=False)
		latency_ms = int((time.monotonic() - started) * 1000)

		assistants: list[dict] = []
		if manifest.get("endpoints", {}).get("assistants"):
			try:
				assistants = self.assistants(use_cache=False)
			except BridgeError:
				assistants = []

		return {
			"manifest": manifest,
			"latency_ms": latency_ms,
			"assistants": assistants,
		}

	def clear_cache(self) -> None:
		cache.clear()

	# ------------------------------------------------------------------
	# Chat
	# ------------------------------------------------------------------
	def chat(self, message: str, assistant_id: str | None = None) -> dict:
		self._assert_enabled()

		text = (message or "").strip()
		max_chars = max(1, int(getattr(self.settings, "max_message_chars", 8000) or 8000))
		if not text:
			raise BridgeError("empty_message", "Enter a message.", status=400)
		if len(text) > max_chars:
			raise BridgeError(
				"message_too_long",
				f"The message is longer than the {max_chars}-character limit.",
				status=400,
			)

		assistant = str(assistant_id or self.assistant_id or "").strip()
		if not assistant:
			raise BridgeError("assistant_missing", "No assistant is configured.", status=400)

		if self.backend == "laravel":
			return self._chat_laravel(text, assistant)
		return self._chat_wordpress(text, assistant)

	def _chat_laravel(self, message: str, assistant: str) -> dict:
		path = f"/assistants/{quote(assistant, safe='')}/test"
		payload = self._request("POST", path, {"message": message})

		if isinstance(payload, dict) and payload.get("success") is False:
			error = payload.get("error") if isinstance(payload.get("error"), dict) else {}
			raise BridgeError(
				str(error.get("code") or "upstream_error"),
				str(error.get("message") or "The NV oOS target refused the turn."),
				status=502,
			)

		data = payload.get("data") if isinstance(payload.get("data"), dict) else payload
		if not isinstance(data, dict):
			raise BridgeError(
				"bad_upstream_response",
				"The NV oOS target returned an unexpected chat payload.",
				status=502,
			)

		reply = data.get("reply") or data.get("response")
		return self._result(data, _text_from_content(reply))

	def _chat_wordpress(self, message: str, assistant: str) -> dict:
		body = {
			"assistant_id": assistant,
			"messages": [{"role": "user", "content": message}],
			"stream": False,
		}
		response = self._request("POST", "/chat", body, raw=True)
		try:
			content_type = str(response.headers.get("Content-Type") or "").lower()
			if "text/event-stream" in content_type:
				reply = self._consume_sse(response)
				return self._result({}, reply)

			raw = self._read_capped(response)
			try:
				payload = json.loads(raw)
			except ValueError as exc:
				raise BridgeError(
					"bad_upstream_response",
					"The NV oOS target returned invalid JSON.",
					status=502,
				) from exc
			return self._wp_payload(payload)
		finally:
			response.close()

	def _wp_payload(self, payload: Any) -> dict:
		if not isinstance(payload, dict):
			raise BridgeError(
				"bad_upstream_response",
				"The NV oOS target returned an unexpected chat payload.",
				status=502,
			)

		if isinstance(payload.get("data"), dict) and (
			"reply" in payload["data"] or "response" in payload["data"]
		):
			payload = payload["data"]

		reply = payload.get("reply") or payload.get("response") or payload.get("message")
		if not isinstance(reply, str) and isinstance(payload.get("choices"), list):
			choices = payload["choices"]
			choice = choices[0] if choices and isinstance(choices[0], dict) else {}
			message = choice.get("message") if isinstance(choice.get("message"), dict) else {}
			reply = message.get("content")

		return self._result(payload, _text_from_content(reply))

	def _result(self, data: dict, reply: str) -> dict:
		text = (reply or "").strip()
		if not text:
			raise BridgeError(
				"bad_upstream_response",
				"The NV oOS target returned no reply text.",
				status=502,
			)

		tool_calls = []
		for entry in data.get("tool_calls") or []:
			name = _tool_name(entry)
			if name:
				tool_calls.append(name)

		return {
			"reply": text,
			"tool_calls": tool_calls,
			"iterations": int(data.get("iterations") or 0),
			"latency_ms": int(data.get("latency_ms") or 0),
			"cost": data.get("cost"),
		}

	# ------------------------------------------------------------------
	# Transport
	# ------------------------------------------------------------------
	def _url(self, path: str) -> str:
		return f"{self.base_url}{PREFIXES[self.backend]}/{path.lstrip('/')}"

	def _request(
		self,
		method: str,
		path: str,
		body: dict | None = None,
		*,
		raw: bool = False,
	):
		url = self._url(path)
		try:
			response = self.session.request(
				method,
				url,
				json=body,
				timeout=(3.05, self.timeout),
				stream=True,
			)
		except requests.Timeout as exc:
			raise BridgeError(
				"timeout",
				"The NV oOS target did not respond in time.",
			) from exc
		except requests.RequestException as exc:
			raise BridgeError(
				"unreachable",
				"The NV oOS target could not be reached.",
			) from exc

		if response.status_code >= 400:
			retry_after = _int_header(response.headers.get("Retry-After"))
			response.close()
			raise from_status(response.status_code, retry_after=retry_after)

		if raw:
			return response

		try:
			payload = json.loads(self._read_capped(response))
		except ValueError as exc:
			raise BridgeError(
				"bad_upstream_response",
				"The NV oOS target returned invalid JSON.",
				status=502,
			) from exc
		finally:
			response.close()

		return payload

	def _read_capped(self, response) -> bytes:
		chunks = []
		total = 0
		for chunk in response.iter_content(chunk_size=65536):
			if not chunk:
				continue
			total += len(chunk)
			if total > MAX_RESPONSE_BYTES:
				raise BridgeError(
					"response_too_large",
					"The NV oOS target returned a response that is too large.",
					status=502,
				)
			chunks.append(chunk)
		return b"".join(chunks)

	def _consume_sse(self, response) -> str:
		parts = []
		consumed = 0
		try:
			for line in response.iter_lines(decode_unicode=True):
				if not line or not line.startswith("data:"):
					continue
				raw = line[5:].strip()
				if raw == "[DONE]":
					break
				try:
					frame = json.loads(raw)
				except ValueError:
					continue
				if not isinstance(frame, dict):
					continue

				for choice in frame.get("choices") or []:
					if not isinstance(choice, dict):
						continue
					delta = choice.get("delta") if isinstance(choice.get("delta"), dict) else {}
					content = _text_from_content(delta.get("content"))
					if content:
						parts.append(content)
						consumed += len(content)

				reply = frame.get("reply")
				if isinstance(reply, str) and reply:
					parts.append(reply)
					consumed += len(reply)

				if consumed > MAX_SSE_CHARS:
					raise BridgeError(
						"response_too_large",
						"The NV oOS stream exceeded the bridge limit.",
						status=502,
					)
		except UnicodeDecodeError:
			pass

		text = "".join(parts).strip()
		if not text:
			raise BridgeError(
				"bad_upstream_response",
				"The NV oOS stream returned no reply text.",
				status=502,
			)
		return text

	# ------------------------------------------------------------------
	# Helpers
	# ------------------------------------------------------------------
	def _normalise_manifest(self, payload: Any) -> dict:
		if (
			isinstance(payload, dict)
			and isinstance(payload.get("data"), dict)
			and "endpoints" in payload["data"]
		):
			payload = payload["data"]

		if not isinstance(payload, dict):
			raise BridgeError(
				"bad_upstream_response",
				"The NV oOS target returned an unexpected feature manifest.",
				status=502,
			)

		endpoints = payload.get("endpoints")
		if not isinstance(endpoints, dict):
			raise BridgeError(
				"bad_upstream_response",
				"The NV oOS feature manifest has no endpoint map.",
				status=502,
			)

		return {
			"backend": str(payload.get("backend") or self.backend),
			"contract": str(payload.get("contract") or "mcp-ai/v1"),
			"endpoint_contract_version": int(
				payload.get("endpoint_contract_version") or payload.get("contract_version") or 0
			),
			"endpoints": {str(key): bool(value) for key, value in endpoints.items()},
			"endpoint_reasons": payload.get("endpoint_reasons") or {},
			"endpoint_gaps": payload.get("endpoint_gaps") or [],
			"features": payload.get("features") or {},
		}

	def _extract_list(self, payload: Any) -> list:
		if isinstance(payload, list):
			return payload
		if not isinstance(payload, dict):
			return []

		data = payload.get("data")
		if isinstance(data, list):
			return data
		if isinstance(data, dict) and isinstance(data.get("assistants"), list):
			return data["assistants"]
		if isinstance(payload.get("assistants"), list):
			return payload["assistants"]
		if isinstance(payload.get("items"), list):
			return payload["items"]
		return []

	def _assert_enabled(self) -> None:
		if not bool(getattr(self.settings, "enabled", 0)):
			raise BridgeError("disabled", "The NV oOS bridge is disabled.")
