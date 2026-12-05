"""The LiteLLM custom provider that talks to the NV oOS OpenAI facade.

LiteLLM calls ``completion`` (or ``streaming``) with the model, messages, the
resolved ``api_base``/``api_key``, and the request's optional parameters. This
handler forwards the OpenAI-shaped body to the facade, so NV oOS keeps the tool
loop and Flow receives the provider's ``tool_calls`` unchanged.
"""

from __future__ import annotations

import json
from typing import Any, Iterator

import httpx
from litellm.exceptions import APIError
from litellm.llms.custom_llm import CustomLLM
from litellm.types.utils import (
    ChatCompletionMessageToolCall,
    Choices,
    Delta,
    Function,
    Message,
    ModelResponse,
    ModelResponseStream,
    StreamingChoices,
    Usage,
)

from .utils import PROVIDER, resolve_settings, selector

# LiteLLM calls ``completion``/``streaming`` positionally against a versioned
# signature; reading by position keeps this handler working across releases.
_POSITIONAL = {
    0: "model",
    1: "messages",
    2: "api_base",
    3: "custom_prompt_dict",
    4: "model_response",
    5: "print_verbose",
    6: "encoding",
    7: "api_key",
    8: "logging_obj",
    9: "optional_params",
}

# Request options forwarded to the facade when the caller sets them.
_OPTION_KEYS = (
    "temperature",
    "top_p",
    "max_tokens",
    "max_completion_tokens",
    "stop",
    "seed",
    "presence_penalty",
    "frequency_penalty",
    "response_format",
    "parallel_tool_calls",
)


class NvoosLLM(CustomLLM):
    """LiteLLM handler for the ``nvoos`` provider."""

    def completion(self, *args: Any, **kwargs: Any) -> ModelResponse:
        values = _unpack(args, kwargs)
        model = str(values.get("model") or "")
        payload = _chat_payload(values, stream=False)

        response = httpx.post(
            resolve_settings(values.get("api_base"), values.get("api_key")).chat_url,
            headers=_headers(values),
            json=payload,
            timeout=_timeout(values),
        )

        _raise_for_status(response, model)

        return _to_model_response(response.json(), model)

    def streaming(self, *args: Any, **kwargs: Any) -> Iterator[ModelResponseStream]:
        values = _unpack(args, kwargs)
        model = str(values.get("model") or "")
        payload = _chat_payload(values, stream=True)
        settings = resolve_settings(values.get("api_base"), values.get("api_key"))

        with httpx.Client(timeout=_timeout(values)) as client:
            with client.stream(
                "POST",
                settings.chat_url,
                headers=_headers(values),
                json=payload,
            ) as response:
                if response.status_code >= 400:
                    response.read()
                    _raise_for_status(response, model)

                for line in response.iter_lines():
                    chunk = _parse_frame(line)

                    if chunk is None:
                        continue

                    if chunk is _DONE:
                        break

                    choices = chunk.get("choices") or []

                    if not choices:
                        continue

                    yield ModelResponseStream(
                        id=chunk.get("id"),
                        created=chunk.get("created"),
                        model=chunk.get("model") or model,
                        choices=[
                            StreamingChoices(
                                index=choice.get("index", 0),
                                delta=Delta(
                                    content=(choice.get("delta") or {}).get("content"),
                                    tool_calls=(choice.get("delta") or {}).get("tool_calls"),
                                ),
                                finish_reason=choice.get("finish_reason"),
                            )
                            for choice in choices
                        ],
                    )

    def supports_function_calling(self) -> bool:
        return True

    def supports_streaming(self) -> bool:
        return True


# A sentinel for the ``data: [DONE]`` frame; ``None`` means "not a frame".
_DONE = object()


def _unpack(args: tuple[Any, ...], kwargs: dict[str, Any]) -> dict[str, Any]:
    values: dict[str, Any] = {}

    for index, value in enumerate(args):
        name = _POSITIONAL.get(index)

        if name is not None:
            values[name] = value

    values.update(kwargs)

    return values


def _chat_payload(values: dict[str, Any], stream: bool) -> dict[str, Any]:
    optional = values.get("optional_params") or {}
    model = str(values.get("model") or "")

    payload: dict[str, Any] = {
        "model": selector(model),
        "messages": values.get("messages") or [],
        "stream": stream,
    }

    for key in _OPTION_KEYS:
        if key in optional:
            payload[key] = optional[key]

    tools = optional.get("tools", values.get("tools"))
    tool_choice = optional.get("tool_choice", values.get("tool_choice"))

    if tools:
        payload["tools"] = tools

    if tool_choice:
        payload["tool_choice"] = tool_choice

    if stream and optional.get("stream_options"):
        payload["stream_options"] = optional["stream_options"]

    return payload


def _headers(values: dict[str, Any]) -> dict[str, str]:
    settings = resolve_settings(values.get("api_base"), values.get("api_key"))
    headers = {"Content-Type": "application/json"}

    if settings.credential:
        headers["Authorization"] = f"Bearer {settings.credential}"

    return headers


def _timeout(values: dict[str, Any]) -> float:
    value = values.get("timeout")

    return float(value) if isinstance(value, (int, float)) else 60.0


def _parse_frame(line: str) -> dict[str, Any] | object | None:
    text = (line or "").strip()

    if not text or text.startswith(":") or not text.startswith("data:"):
        return None

    payload = text[len("data:") :].strip()

    if payload == "[DONE]":
        return _DONE

    try:
        decoded = json.loads(payload)
    except json.JSONDecodeError:
        return None

    return decoded if isinstance(decoded, dict) else None


def _raise_for_status(response: httpx.Response, model: str) -> None:
    if response.status_code < 400:
        return

    message = ""

    try:
        body = response.json()
        error = body.get("error") if isinstance(body, dict) else None
        message = str((error or {}).get("message") or body)[:500]
    except Exception:
        message = response.text[:500]

    raise APIError(
        status_code=response.status_code,
        message=message or f"NV oOS returned status {response.status_code}.",
        llm_provider=PROVIDER,
        model=model,
    )


def _to_model_response(data: dict[str, Any], model: str) -> ModelResponse:
    choices = []

    for item in data.get("choices") or []:
        message = item.get("message") or {}

        choices.append(
            Choices(
                index=item.get("index", 0),
                message=Message(
                    content=message.get("content"),
                    role=message.get("role", "assistant"),
                    tool_calls=_tool_calls(message.get("tool_calls")),
                ),
                finish_reason=item.get("finish_reason"),
            )
        )

    return ModelResponse(
        id=data.get("id"),
        created=data.get("created"),
        model=data.get("model") or model,
        choices=choices,
        usage=_usage(data.get("usage")),
    )


def _tool_calls(raw: Any) -> list[ChatCompletionMessageToolCall] | None:
    if not raw:
        return None

    calls = []

    for entry in raw:
        function = entry.get("function") or {}

        calls.append(
            ChatCompletionMessageToolCall(
                id=entry.get("id"),
                type=entry.get("type", "function"),
                function=Function(
                    name=function.get("name"),
                    arguments=function.get("arguments"),
                ),
            )
        )

    return calls


def _usage(raw: Any) -> Usage | None:
    if not isinstance(raw, dict):
        return None

    return Usage(
        prompt_tokens=raw.get("prompt_tokens"),
        completion_tokens=raw.get("completion_tokens"),
        total_tokens=raw.get("total_tokens"),
    )
