"""A local OpenAI facade stub for the provider tests."""

from __future__ import annotations

import json
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

import pytest

CHAT_RESPONSE = {
    "id": "chatcmpl-test-1",
    "object": "chat.completion",
    "created": 1767225600,
    "model": "nvoos/openai/gpt-4.1",
    "choices": [
        {
            "index": 0,
            "message": {"role": "assistant", "content": "Hello", "tool_calls": None},
            "finish_reason": "stop",
        }
    ],
    "usage": {"prompt_tokens": 120, "completion_tokens": 18, "total_tokens": 138},
}

TOOL_CALL_RESPONSE = {
    "id": "chatcmpl-test-2",
    "object": "chat.completion",
    "created": 1767225600,
    "model": "nvoos/openai/gpt-4.1",
    "choices": [
        {
            "index": 0,
            "message": {
                "role": "assistant",
                "content": None,
                "tool_calls": [
                    {
                        "id": "call_weather_1",
                        "type": "function",
                        "function": {
                            "name": "get_weather",
                            "arguments": '{"city":"Kingston"}',
                        },
                    }
                ],
            },
            "finish_reason": "tool_calls",
        }
    ],
    "usage": {"prompt_tokens": 90, "completion_tokens": 12, "total_tokens": 102},
}

STREAM_EVENTS = [
    {
        "id": "chatcmpl-stream-1",
        "object": "chat.completion.chunk",
        "created": 1767225600,
        "model": "nvoos/openai/gpt-4.1",
        "choices": [
            {"index": 0, "delta": {"role": "assistant", "content": ""}, "finish_reason": None}
        ],
    },
    {
        "id": "chatcmpl-stream-1",
        "object": "chat.completion.chunk",
        "created": 1767225600,
        "model": "nvoos/openai/gpt-4.1",
        "choices": [
            {"index": 0, "delta": {"content": "Hel"}, "finish_reason": None}
        ],
    },
    {
        "id": "chatcmpl-stream-1",
        "object": "chat.completion.chunk",
        "created": 1767225600,
        "model": "nvoos/openai/gpt-4.1",
        "choices": [
            {"index": 0, "delta": {"content": "lo"}, "finish_reason": None}
        ],
    },
    {
        "id": "chatcmpl-stream-1",
        "object": "chat.completion.chunk",
        "created": 1767225600,
        "model": "nvoos/openai/gpt-4.1",
        "choices": [
            {
                "index": 0,
                "delta": {
                    "tool_calls": [
                        {
                            "index": 0,
                            "id": "call_weather_1",
                            "type": "function",
                            "function": {
                                "name": "get_weather",
                                "arguments": '{"city":"Kingston"}',
                            },
                        }
                    ]
                },
                "finish_reason": None,
            }
        ],
    },
    {
        "id": "chatcmpl-stream-1",
        "object": "chat.completion.chunk",
        "created": 1767225600,
        "model": "nvoos/openai/gpt-4.1",
        "choices": [{"index": 0, "delta": {}, "finish_reason": "tool_calls"}],
    },
]


class _FacadeHandler(BaseHTTPRequestHandler):
    server_version = "NvoosFlowTest/0.1"
    protocol_version = "HTTP/1.1"

    def log_message(self, *args):  # noqa: D102 - keep test output clean.
        return

    def do_GET(self):  # noqa: N802 - stdlib handler name.
        if self.server.mode == "unauthorized":
            self._json(
                401,
                {
                    "error": {
                        "message": "Authentication required. Please provide valid credentials.",
                        "type": "authentication_error",
                        "code": "rest_not_authenticated",
                    }
                },
            )
            return

        self._json(
            200,
            {
                "object": "list",
                "data": [
                    {"id": "nvoos/openai/gpt-4.1", "object": "model", "owned_by": "openai"}
                ],
            },
        )

    def do_POST(self):  # noqa: N802 - stdlib handler name.
        length = int(self.headers.get("content-length") or 0)
        raw = self.rfile.read(length) if length else b"{}"
        body = json.loads(raw or b"{}")
        self.server.last_body = body

        if self.server.mode == "unauthorized":
            self._json(
                401,
                {
                    "error": {
                        "message": "Authentication required. Please provide valid credentials.",
                        "type": "authentication_error",
                        "code": "rest_not_authenticated",
                    }
                },
            )
            return

        if body.get("model") == "nvoos/nope/x":
            self._json(
                404,
                {
                    "error": {
                        "message": 'The provider "nope" is not configured.',
                        "type": "not_found_error",
                        "param": "model",
                        "code": "model_not_found",
                    }
                },
            )
            return

        if self.server.mode == "unconfigured":
            self._json(
                400,
                {
                    "error": {
                        "message": "No OpenAI API key has been configured.",
                        "type": "invalid_request_error",
                        "param": "model",
                        "code": "missing_api_key",
                    }
                },
            )
            return

        if self.server.mode == "error":
            self._json(
                404,
                {
                    "error": {
                        "message": 'The model "x" is not served by "openai".',
                        "type": "not_found_error",
                        "param": "model",
                        "code": "model_not_found",
                    }
                },
            )
            return

        if body.get("stream"):
            self._stream()
            return

        payload = TOOL_CALL_RESPONSE if body.get("tools") else CHAT_RESPONSE
        self._json(200, payload)

    def _json(self, status: int, payload: dict) -> None:
        encoded = json.dumps(payload).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(encoded)))
        self.end_headers()
        self.wfile.write(encoded)

    def _stream(self) -> None:
        self.send_response(200)
        self.send_header("Content-Type", "text/event-stream")
        self.send_header("Cache-Control", "no-cache")
        self.end_headers()

        for event in STREAM_EVENTS:
            self.wfile.write(f"data: {json.dumps(event)}\n\n".encode())
            self.wfile.flush()

        self.wfile.write(b"data: [DONE]\n\n")
        self.wfile.flush()


@pytest.fixture
def facade():
    """Run the stub on a free port and hand back the server."""

    server = ThreadingHTTPServer(("127.0.0.1", 0), _FacadeHandler)
    server.mode = "chat"
    server.last_body = None
    thread = threading.Thread(target=server.serve_forever, daemon=True)
    thread.start()

    try:
        yield server
    finally:
        server.shutdown()
        server.server_close()


def base_url(server) -> str:
    host, port = server.server_address

    return f"http://{host}:{port}"
