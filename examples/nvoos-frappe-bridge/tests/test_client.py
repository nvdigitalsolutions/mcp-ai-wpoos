# SPDX-FileCopyrightText: 2026 NV Digital Solutions
# SPDX-License-Identifier: LicenseRef-Proprietary

from __future__ import annotations

import json
import pathlib
import sys
import types
import unittest

APP_ROOT = pathlib.Path(__file__).resolve().parents[1]
sys.path.insert(0, str(APP_ROOT))


# ---------------------------------------------------------------------------
# A minimal Frappe stub. The client only needs `frappe.cache()` when a
# settings object is injected; injecting it keeps these tests bench-free.
# ---------------------------------------------------------------------------
class FakeCache:
	def __init__(self):
		self.store = {}

	def get_value(self, key, expires=False):
		# The bridge reads TTL keys with ``expires=True`` so Frappe does not
		# memoise a miss; the stub accepts the kwarg and behaves the same.
		return self.store.get(key)

	def set_value(self, key, value, expires_in_sec=None):
		self.store[key] = value

	def delete_value(self, key):
		self.store.pop(key, None)


CACHE = FakeCache()
frappe_stub = types.ModuleType("frappe")
frappe_stub.cache = lambda: CACHE
sys.modules.setdefault("frappe", frappe_stub)

from nvoos_bridge.nvoos.client import NvoosClient  # noqa: E402
from nvoos_bridge.nvoos.errors import BridgeError  # noqa: E402


class FakeSettings:
	enabled = 1
	backend = "laravel"
	base_url = "https://nvoos.test/"
	assistant_id = "1"
	tenant_id = "estate-a"
	verify_tls = 1
	request_timeout = 5
	features_ttl = 300
	max_message_chars = 100

	def get_password(self, field, raise_exception=False):
		return "secret-token" if field == "credential" else None


class FakeResponse:
	def __init__(self, status=200, payload=None, headers=None, body=None):
		self.status_code = status
		self.headers = headers or {"Content-Type": "application/json"}
		if body is not None:
			self._body = body.encode("utf-8")
		else:
			self._body = json.dumps(payload or {}).encode("utf-8")
		self.closed = False

	def iter_content(self, chunk_size=65536):
		yield self._body

	def iter_lines(self, decode_unicode=False):
		for line in self._body.decode("utf-8").splitlines():
			yield line

	def close(self):
		self.closed = True


class FakeSession:
	def __init__(self, responses):
		self.responses = list(responses)
		self.headers = {}
		self.verify = True
		self.calls = []

	def request(self, method, url, json=None, timeout=None, stream=False, allow_redirects=True):
		self.calls.append(
			{
				"method": method,
				"url": url,
				"json": json,
				"timeout": timeout,
				"stream": stream,
				"allow_redirects": allow_redirects,
			}
		)
		return self.responses.pop(0)


def client_with(backend, responses):
	settings = FakeSettings()
	settings.backend = backend
	session = FakeSession(responses)
	return NvoosClient(settings=settings, session=session), session


class ClientTest(unittest.TestCase):
	def setUp(self):
		CACHE.store.clear()

	def test_laravel_chat_maps_reply_and_tools(self):
		client, session = client_with(
			"laravel",
			[
				FakeResponse(
					payload={
						"success": True,
						"data": {
							"reply": "Hello",
							"tool_calls": [{"name": "web_search"}],
							"iterations": 2,
							"latency_ms": 10,
							"cost": {"total": 0.1},
						},
					}
				)
			],
		)
		result = client.chat("hi")
		self.assertEqual(result["reply"], "Hello")
		self.assertEqual(result["tool_calls"], ["web_search"])
		self.assertEqual(result["iterations"], 2)
		self.assertEqual(session.calls[0]["method"], "POST")
		self.assertTrue(session.calls[0]["url"].endswith("/api/v1/assistants/1/test"))
		self.assertEqual(session.headers["X-Tenant-Id"], "estate-a")
		self.assertEqual(session.headers["Authorization"], "Bearer secret-token")

	def test_wordpress_chat_json_shape(self):
		client, session = client_with(
			"wordpress",
			[FakeResponse(payload={"reply": "WP reply", "tool_calls": ["x"]})],
		)
		result = client.chat("hi")
		self.assertEqual(result["reply"], "WP reply")
		self.assertEqual(result["tool_calls"], ["x"])
		self.assertTrue(session.calls[0]["url"].endswith("/wp-json/mcp-ai/v1/chat"))
		self.assertFalse(session.calls[0]["json"]["stream"])

	def test_wordpress_sse_fallback(self):
		body = (
			'data: {"choices":[{"delta":{"content":"Fixture "}}]}\n'
			'data: {"choices":[{"delta":{"content":"reply"}}]}\n'
			"data: [DONE]\n"
		)
		client, _ = client_with(
			"wordpress",
			[FakeResponse(headers={"Content-Type": "text/event-stream"}, body=body)],
		)
		result = client.chat("hi")
		self.assertEqual(result["reply"], "Fixture reply")

	def test_wordpress_live_v4_envelope(self):
		# Recorded from console.nvoos.cloud (1.2.29) during V4: the reply is
		# `data.content` and tool names are `tool_results[].name`. The fixture
		# this client was built against used a top-level `reply`.
		client, _ = client_with(
			"wordpress",
			[
				FakeResponse(
					payload={
						"assistant_id": 12534,
						"data": {
							"content": "The latest post is Hello.",
							"choices": [
								{
									"finish_reason": "stop",
									"message": {"role": "assistant", "content": "The latest post is Hello."},
								}
							],
							"agentic_tool_messages": [
								{
									"role": "assistant",
									"tool_calls": [{"function": {"name": "semantic_content_search"}}],
								}
							],
							"finish_reason": "stop",
							"model": "deepseek-flash",
							"provider": "deepseek",
							"usage": {},
						},
						"tool_results": [
							{
								"name": "semantic_content_search",
								"role": "tool",
								"tool_call_id": "call_1",
								"content": "[]",
							}
						],
						"cost": {"total": 0.002},
						"sessionKey": "abc",
					}
				)
			],
		)
		result = client.chat("hi")
		self.assertEqual(result["reply"], "The latest post is Hello.")
		self.assertEqual(result["tool_calls"], ["semantic_content_search"])
		self.assertEqual(result["cost"], {"total": 0.002})

	def test_wordpress_envelope_falls_back_to_choices(self):
		client, _ = client_with(
			"wordpress",
			[
				FakeResponse(
					payload={
						"data": {
							"choices": [
								{"message": {"role": "assistant", "content": "From choices."}}
							]
						}
					}
				)
			],
		)
		self.assertEqual(client.chat("hi")["reply"], "From choices.")

	def test_401_never_contains_the_token(self):
		client, _ = client_with("laravel", [FakeResponse(status=401, payload={})])
		with self.assertRaises(BridgeError) as raised:
			client.chat("hi")
		self.assertEqual(raised.exception.code, "credential_invalid")
		self.assertNotIn("secret-token", raised.exception.message)

	def test_429_preserves_retry_after(self):
		client, _ = client_with(
			"laravel",
			[FakeResponse(status=429, payload={}, headers={"Retry-After": "30"})],
		)
		with self.assertRaises(BridgeError) as raised:
			client.chat("hi")
		self.assertEqual(raised.exception.code, "rate_limited")
		self.assertEqual(raised.exception.retry_after, 30)

	def test_features_normalises_laravel_envelope_and_caches(self):
		client, session = client_with(
			"laravel",
			[
				FakeResponse(
					payload={
						"success": True,
						"data": {
							"backend": "laravel",
							"contract": "mcp-ai/v1",
							"endpoints": {"chat": True, "media": False},
							"endpoint_gaps": [],
							"endpoint_contract_version": 2,
						},
					}
				)
			],
		)
		manifest = client.features()
		self.assertEqual(manifest["backend"], "laravel")
		self.assertTrue(manifest["endpoints"]["chat"])
		self.assertFalse(manifest["endpoints"]["media"])
		client.features()
		self.assertEqual(len(session.calls), 1, "second call used the cache")

	def test_assistants_normalises_both_shapes(self):
		client, _ = client_with(
			"wordpress",
			[FakeResponse(payload={"assistants": [{"id": 7, "name": "Seven"}]})],
		)
		rows = client.assistants()
		self.assertEqual(rows[0]["id"], "7")
		self.assertEqual(rows[0]["label"], "Seven")

	def test_message_length_is_enforced_before_transport(self):
		client, session = client_with("laravel", [])
		with self.assertRaises(BridgeError) as raised:
			client.chat("x" * 101)
		self.assertEqual(raised.exception.code, "message_too_long")
		self.assertEqual(session.calls, [])

	def test_redirect_is_not_followed(self):
		client, session = client_with(
			"laravel",
			[
				FakeResponse(
					status=302,
					payload={},
					headers={"Location": "https://elsewhere.test/"},
				)
			],
		)
		with self.assertRaises(BridgeError) as raised:
			client.features()
		self.assertEqual(raised.exception.code, "upstream_redirect")
		self.assertEqual(raised.exception.status, 502)
		self.assertEqual(len(session.calls), 1)

	def test_features_falls_back_when_manifest_is_auth_gated(self):
		# A pre-1.2.30 WordPress release: /features 401s on a credential while
		# /assistants accepts the same token. V4 found this on console.nvoos.cloud.
		client, session = client_with(
			"wordpress",
			[
				FakeResponse(status=401, payload={}),
				FakeResponse(payload={"assistants": [{"id": 12534, "name": "Kate"}]}),
			],
		)
		health = client.health()
		manifest = health["manifest"]

		self.assertEqual(manifest["manifest_source"], "fallback")
		self.assertTrue(manifest["endpoints"]["assistants"])
		self.assertEqual(manifest["manifest_error"]["code"], "credential_invalid")
		self.assertEqual(len(health["assistants"]), 1)
		self.assertTrue(session.calls[1]["url"].endswith("/wp-json/mcp-ai/v1/assistants"))

	def test_fallback_manifest_does_not_claim_unverified_capabilities(self):
		client, _ = client_with("wordpress", [FakeResponse(status=404, payload={})])
		manifest = client.features()

		self.assertEqual(manifest["manifest_source"], "fallback")
		self.assertEqual(sorted(manifest["endpoints"]), ["assistants", "chat"])
		self.assertEqual(manifest["endpoint_gaps"], [])

	def test_health_goes_down_when_fallback_probe_also_fails(self):
		# A bad credential must still read `down`, not `degraded`.
		client, _ = client_with(
			"wordpress",
			[FakeResponse(status=401, payload={}), FakeResponse(status=401, payload={})],
		)
		with self.assertRaises(BridgeError) as raised:
			client.health()
		self.assertEqual(raised.exception.code, "credential_invalid")

	def test_features_does_not_swallow_a_server_error(self):
		client, _ = client_with("wordpress", [FakeResponse(status=502, payload={})])
		with self.assertRaises(BridgeError) as raised:
			client.features()
		self.assertEqual(raised.exception.code, "upstream_error")

	def test_features_marks_a_served_manifest(self):
		client, _ = client_with(
			"wordpress",
			[FakeResponse(payload={"endpoints": {"chat": True}})],
		)
		self.assertEqual(client.features()["manifest_source"], "manifest")


if __name__ == "__main__":
	unittest.main()
