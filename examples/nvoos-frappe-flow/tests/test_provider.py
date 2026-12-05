"""Provider mapping and LiteLLM registration.

The facade stub answers with the same JSON shapes the WordPress and Laravel
controllers produce, so these tests pin the handler's half of the contract.
"""

from __future__ import annotations

import litellm
import pytest
from litellm.exceptions import APIError

from nvoos_flow.compat import register_provider
from nvoos_flow.provider import NvoosLLM

from .conftest import base_url

MESSAGES = [{"role": "user", "content": "Weather in Kingston?"}]
TOOLS = [
    {
        "type": "function",
        "function": {
            "name": "get_weather",
            "description": "Current weather for a city",
            "parameters": {
                "type": "object",
                "properties": {"city": {"type": "string"}},
                "required": ["city"],
            },
        },
    }
]


def test_completion_maps_text_and_usage(facade):
    result = NvoosLLM().completion(
        model="openai/gpt-4.1",
        messages=MESSAGES,
        api_base=base_url(facade),
        api_key="cred_1.secret",
    )

    assert result.choices[0].message.content == "Hello"
    assert result.choices[0].finish_reason == "stop"
    assert result.usage.total_tokens == 138
    assert facade.last_body["model"] == "nvoos/openai/gpt-4.1"
    assert facade.last_body["stream"] is False


def test_completion_forwards_tools_and_returns_tool_calls(facade):
    result = NvoosLLM().completion(
        model="nvoos/openai/gpt-4.1",
        messages=MESSAGES,
        api_base=base_url(facade),
        api_key="cred_1.secret",
        tools=TOOLS,
    )

    assert facade.last_body["tools"] == TOOLS
    call = result.choices[0].message.tool_calls[0]
    assert call.function.name == "get_weather"
    assert call.function.arguments == '{"city":"Kingston"}'
    assert result.choices[0].finish_reason == "tool_calls"


def test_streaming_yields_content_and_a_tool_call_frame(facade):
    chunks = list(
        NvoosLLM().streaming(
            model="nvoos/openai/gpt-4.1",
            messages=MESSAGES,
            api_base=base_url(facade),
            api_key="cred_1.secret",
        )
    )

    assert facade.last_body["stream"] is True
    assert "".join(chunk.choices[0].delta.content or "" for chunk in chunks) == "Hello"
    assert chunks[-1].choices[0].finish_reason == "tool_calls"

    tool_frames = [
        chunk.choices[0].delta.tool_calls
        for chunk in chunks
        if getattr(chunk.choices[0].delta, "tool_calls", None)
    ]
    assert tool_frames[0][0].function.name == "get_weather"


def test_an_error_response_raises_api_error(facade):
    facade.mode = "error"

    with pytest.raises(APIError) as caught:
        NvoosLLM().completion(
            model="nvoos/openai/gpt-4.1",
            messages=MESSAGES,
            api_base=base_url(facade),
            api_key="cred_1.secret",
        )

    assert caught.value.status_code == 404
    assert "not served" in caught.value.message


def test_compat_registers_the_provider_once():
    register_provider()
    register_provider()

    assert "nvoos" in litellm.provider_list
    assert (
        sum(1 for entry in litellm.custom_provider_map if entry["provider"] == "nvoos")
        == 1
    )


def test_litellm_routes_a_completion_to_the_provider(facade):
    register_provider()

    result = litellm.completion(
        model="nvoos/openai/gpt-4.1",
        messages=MESSAGES,
        api_base=base_url(facade),
        api_key="cred_1.secret",
        custom_llm_provider="nvoos",
    )

    assert result.choices[0].message.content == "Hello"
