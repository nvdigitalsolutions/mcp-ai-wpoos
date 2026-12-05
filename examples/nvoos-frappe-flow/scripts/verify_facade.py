#!/usr/bin/env python3
"""Verify an NV oOS estate for Frappe Flow.

Flow 0.1.28+ adds a provider through its **Custom provider** form:

    base URL   https://site.example/wp-json/mcp-ai/v1/openai/v1
    model      nvoos/<provider>/<model>   (Flow stores custom_openai/<model>)
    API key    an assistant credential, or a Laravel personal access token

This script checks the same contract Flow will use, without needing Flow:

  1. GET  <base>/models                     -> 200 and at least one model
  2. POST <base>/chat/completions           -> 200 (or a clear skip when the
                                               estate has no provider key yet)
  3. POST <base>/chat/completions           -> 404 model_not_found for an
                                               unknown provider
  4. POST <base>/chat/completions (stream)  -> chunk frames and [DONE]

Exit code 0 when every required check passes, 1 otherwise. Stdlib only, so it
runs on a bench host, inside a container, or on a laptop.

Examples:

    python3 verify_facade.py --base-url https://site.example --api-key cred_x.y
    python3 verify_facade.py --base-url http://host.docker.internal:8001 \
        --api-key-file /tmp/nvoos.token --model nvoos/openai/gpt-4.1
    NVOOS_ASSISTANT_TOKEN=cred_x.y python3 verify_facade.py --base-url ... --json
"""

from __future__ import annotations

import argparse
import json
import os
import sys
import urllib.error
import urllib.request
from typing import Any

PASS = "pass"
FAIL = "fail"
SKIP = "skip"

# Errors that mean "the estate is healthy but not configured for completions".
NOT_CONFIGURED = {
    "missing_api_key",
    "no_api_key",
    "provider_not_found",
    "missing_provider_key",
    "no_provider",
    "provider_unavailable",
}


def main(argv: list[str]) -> int:
    args = _parse_args(argv)
    base = _normalise_base(args.base_url)
    key = _read_key(args)

    checks: list[dict[str, Any]] = []

    models_check, models = _check_models(base, key, args.timeout)
    checks.append(models_check)

    model = args.model or _first_model(models)

    if model:
        checks.append(_check_unknown_model(base, key, args.timeout))
        checks.append(_check_completion(base, key, model, args.timeout))
        checks.append(_check_stream(base, key, model, args.timeout))
    else:
        checks.append(_result("unknown model", FAIL, "no model to probe"))
        checks.append(_result("completion", SKIP, "no model to probe"))
        checks.append(_result("stream", SKIP, "no model to probe"))

    if args.json:
        print(
            json.dumps(
                {
                    "base_url": base,
                    "credential": "present" if key else "missing",
                    "checks": checks,
                    "summary": _summary(checks),
                },
                indent=2,
            )
        )
    else:
        _print_report(base, key, checks)

    return 0 if all(check["status"] != FAIL for check in checks) else 1


def _parse_args(argv: list[str]) -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter
    )
    parser.add_argument("--base-url", required=True, help="Site root or the full .../openai/v1 base")
    parser.add_argument("--api-key", help="Assistant credential or personal access token")
    parser.add_argument("--api-key-file", help="File whose first non-empty line is the credential")
    parser.add_argument("--model", help="Model selector; defaults to the first /models entry")
    parser.add_argument("--timeout", type=float, default=60.0, help="Per-request timeout in seconds")
    parser.add_argument("--json", action="store_true", help="Emit a machine-readable report")
    return parser.parse_args(argv)


def _normalise_base(value: str) -> str:
    base = value.strip().rstrip("/")

    if not base:
        raise SystemExit("--base-url is required")

    if base.endswith("/openai/v1"):
        return base

    return base + "/openai/v1"


def _read_key(args: argparse.Namespace) -> str:
    if args.api_key:
        return args.api_key.strip()

    if args.api_key_file:
        with open(args.api_key_file, encoding="utf-8") as handle:
            for line in handle:
                if line.strip():
                    return line.strip()

    return os.environ.get("NVOOS_ASSISTANT_TOKEN", "").strip()


def _check_models(base: str, key: str, timeout: float) -> tuple[dict[str, Any], list[str]]:
    status, _headers, body = _request("GET", base + "/models", key, None, timeout)
    payload = _json(body)

    if status != 200 or not isinstance(payload, dict):
        return _result("models", FAIL, f"HTTP {status}: {_error_text(payload, body)}"), []

    rows = payload.get("data") or []
    models = [
        row.get("id") for row in rows if isinstance(row, dict) and isinstance(row.get("id"), str)
    ]

    if not models:
        return _result("models", FAIL, "200 but no model ids"), []

    return _result("models", PASS, f"{len(models)} models, first {models[0]}"), models


def _check_unknown_model(base: str, key: str, timeout: float) -> dict[str, Any]:
    payload = {
        "model": "nvoos/nope/x",
        "messages": [{"role": "user", "content": "ping"}],
    }
    status, _headers, body = _request(
        "POST", base + "/chat/completions", key, payload, timeout, accept="application/json"
    )
    decoded = _json(body)
    error = decoded.get("error") if isinstance(decoded, dict) else None
    code = (error or {}).get("code")

    if status == 404 and code == "model_not_found":
        return _result("unknown model", PASS, "404 model_not_found")

    return _result(
        "unknown model", FAIL, f"expected 404 model_not_found, got {status} {code or ''}".strip()
    )


def _check_completion(base: str, key: str, model: str, timeout: float) -> dict[str, Any]:
    payload = {
        "model": model,
        "messages": [{"role": "user", "content": "Reply with the single word: pong"}],
        "max_tokens": 8,
    }
    status, _headers, body = _request(
        "POST", base + "/chat/completions", key, payload, timeout, accept="application/json"
    )
    decoded = _json(body)
    error = (decoded or {}).get("error") if isinstance(decoded, dict) else None

    if status == 200 and isinstance(decoded, dict):
        message = _first_message(decoded)
        content = (message.get("content") or "").strip()
        calls = message.get("tool_calls") or []

        if calls:
            function = calls[0].get("function", {}) if isinstance(calls[0], dict) else {}

            return _result("completion", PASS, f"tool_calls: {function.get('name')}")

        return _result("completion", PASS, f"content: {content[:40]!r}")

    code = (error or {}).get("code")
    message = (error or {}).get("message") or _error_text(decoded, body)

    if code in NOT_CONFIGURED or status in (429, 503):
        return _result("completion", SKIP, f"{code or status}: {message}")

    return _result("completion", FAIL, f"HTTP {status}: {message}")


def _check_stream(base: str, key: str, model: str, timeout: float) -> dict[str, Any]:
    payload = {
        "model": model,
        "messages": [{"role": "user", "content": "Count to three."}],
        "max_tokens": 16,
        "stream": True,
        "stream_options": {"include_usage": True},
    }
    status, _headers, body = _request(
        "POST", base + "/chat/completions", key, payload, timeout, accept="text/event-stream"
    )
    text = body.decode("utf-8", "replace")

    if status != 200:
        decoded = _json(body)
        error = (decoded or {}).get("error") if isinstance(decoded, dict) else None
        code = (error or {}).get("code")

        if code in NOT_CONFIGURED or status in (429, 503):
            return _result("stream", SKIP, f"{code or status}: {(error or {}).get('message', '')}")

        return _result("stream", FAIL, f"HTTP {status}: {_error_text(decoded, body)}")

    frames = [line for line in text.splitlines() if line.startswith("data: ")]

    if any(line == "data: [DONE]" for line in frames) and any(
        "chat.completion.chunk" in line for line in frames
    ):
        return _result("stream", PASS, f"{len(frames)} frames, [DONE]")

    decoded = _json(body)
    error = (decoded or {}).get("error") if isinstance(decoded, dict) else None

    if error:
        code = error.get("code")

        if code in NOT_CONFIGURED:
            return _result("stream", SKIP, f"{code}: {error.get('message', '')}")

        return _result("stream", FAIL, f"{code}: {error.get('message', '')}")

    return _result("stream", FAIL, "no chunk frames and no [DONE]")


def _request(
    method: str,
    url: str,
    key: str,
    payload: dict[str, Any] | None,
    timeout: float,
    *,
    accept: str = "application/json",
) -> tuple[int, dict[str, str], bytes]:
    data = json.dumps(payload).encode() if payload is not None else None
    headers = {"Accept": accept}

    if payload is not None:
        headers["Content-Type"] = "application/json"

    if key:
        headers["Authorization"] = f"Bearer {key}"

    request = urllib.request.Request(url, data=data, headers=headers, method=method)

    try:
        with urllib.request.urlopen(request, timeout=timeout) as response:
            return response.status, dict(response.headers), response.read()
    except urllib.error.HTTPError as error:
        return error.code, dict(error.headers or {}), error.read()
    except urllib.error.URLError as error:
        raise SystemExit(f"Could not reach {url}: {error.reason}") from error


def _json(body: bytes) -> Any:
    try:
        return json.loads(body.decode("utf-8"))
    except (UnicodeDecodeError, json.JSONDecodeError):
        return None


def _error_text(decoded: Any, body: bytes) -> str:
    if isinstance(decoded, dict) and isinstance(decoded.get("error"), dict):
        return str(decoded["error"].get("message") or decoded["error"])

    return body.decode("utf-8", "replace")[:200]


def _first_message(payload: dict[str, Any]) -> dict[str, Any]:
    choices = payload.get("choices") or []
    first = choices[0] if choices and isinstance(choices[0], dict) else {}

    return first.get("message") if isinstance(first.get("message"), dict) else {}


def _first_model(models: list[str]) -> str:
    for model in models:
        if model.startswith("nvoos/"):
            return model

    return models[0] if models else ""


def _result(name: str, status: str, detail: str) -> dict[str, Any]:
    return {"name": name, "status": status, "detail": detail}


def _summary(checks: list[dict[str, Any]]) -> dict[str, int]:
    return {
        "passed": sum(1 for check in checks if check["status"] == PASS),
        "skipped": sum(1 for check in checks if check["status"] == SKIP),
        "failed": sum(1 for check in checks if check["status"] == FAIL),
    }


def _print_report(base: str, key: str, checks: list[dict[str, Any]]) -> None:
    print("NV oOS facade verification")
    print(f"Base URL:   {base}")
    print(f"Credential: {'present' if key else 'missing'}")
    print()

    for check in checks:
        print(f"[{check['status'].upper():4}] {check['name']}: {check['detail']}")

    summary = _summary(checks)
    print()
    print(
        f"Result: {summary['passed']} passed, {summary['skipped']} skipped, "
        f"{summary['failed']} failed"
    )


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
