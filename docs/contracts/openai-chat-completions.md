# OpenAI Chat Completions contract

| | |
|---|---|
| **Status** | Normative |
| **Version** | 1.0.1 |
| **Applies to** | WordPress host and Laravel host of the NV oOS OpenAI facade |
| **Consumers** | Frappe Flow via LiteLLM custom provider, OpenAI SDKs, NV oOS validation harness |
| **Owner** | `lib/core/src/Application/OpenAi` |
| **Vectors** | `lib/core/tests/fixtures/openai/chat-contract-cases.json` |
| **Runner** | `lib/core/tests/Unit/Application/OpenAi/OpenAiContractVectorsTest.php` |
| **Live smoke** | `bin/openai-contract-smoke.mjs` |

This document is the single description of what the facade promises. The JSON
vectors, the PHPUnit runner, the WordPress and Laravel feature suites, and the
live smoke script all assert this document; when they disagree with it, the
document wins and the test is corrected.

The key words "MUST", "MUST NOT", "SHOULD" and "MAY" are used as in RFC 2119.

---

## 1. Purpose and scope

The facade presents an NV oOS estate as an OpenAI-compatible chat-completions
provider. A caller that already speaks the OpenAI wire format can point at the
estate without a bespoke adapter, and Frappe Flow can register it as a custom
provider through LiteLLM.

In scope:

- `GET /models` — the model list envelope.
- `POST /chat/completions` — raw mode and assistant mode, buffered and streamed.
- Request validation and normalisation.
- Response and SSE normalisation.
- The error envelope, HTTP status mapping and `Retry-After`.
- Usage semantics.
- Tool-definition and tool-call shapes.

Out of scope (documented elsewhere or not yet promised):

- `/embeddings` (shipped; its own contract and tests).
- Image, audio and file content parts — refused in this version.
- `n > 1`, logprob output, `function_call` (the deprecated field), and provider
  passthrough parameters not listed in §4.3.
- Provider-specific retry policy. The facade forwards one attempt; the caller
  owns retries.
- Multipart or form-encoded requests. The body MUST be JSON.

---

## 2. Endpoints

| Host | Base path | Models | Chat | Embeddings |
|---|---|---|---|---|
| WordPress | `/wp-json/mcp-ai/v1/openai/v1` | `GET /models` | `POST /chat/completions` | `POST /embeddings` |
| Laravel | `/api/v1/openai/v1` | `GET /models` | `POST /chat/completions` | `POST /embeddings` |

Both hosts return the same envelopes. Only authentication, rate limiting and
transport headers differ.

### 2.1 Authentication

The facade MUST NOT be callable anonymously. Guest tokens are refused.

**WordPress** accepts the same credential types as `/chat`:

- an assistant credential (`Authorization: Bearer cred_<id>.<secret>`) — the
  server-to-server Flow path;
- a mesh key;
- an Auth0/OAuth access token;
- a WordPress cookie plus `X-WP-Nonce`;
- an application password.

Cookie-authenticated users additionally need the capability configured by the
`wp_mcp_ai_openai_facade_required_capability` filter (default `edit_posts`).
Assistant credentials already prove an authorised assistant.

**Laravel** accepts Sanctum personal tokens, scoped machine tokens and Auth0
tokens (`auth:sanctum,auth0`), and resolves an estate from the token
(`ResolveApiTenant`). A Sanctum token named `oos-assistant-<id>` is bound to
that assistant; any other token is unbound and relies on the estate scope.

The facade route declares `scope:estate,assistant`, so a machine token scoped
to `estate:<name>` or `assistant:<id>` can use it; an unscoped personal token
(`abilities: ["*"]`) is unrestricted. When the owner belongs to more than one
estate, every facade request MUST send `X-Tenant-Id: <estate>`; the live smoke
reads `OPENAI_FACADE_TENANT` for this header.

### 2.2 Rate limits

| Host | Default | Scope |
|---|---|---|
| WordPress | 60 requests / 60 s | authenticated user (an assistant credential resolves to its creator) |
| Laravel | 60 requests / minute in production, effectively unlimited locally/testing | `throttle:openai`, keyed by user id or IP |

WordPress exposes `wp_mcp_ai_openai_rate_limit` (`max`, `window`); a maximum of
zero disables the limit. A rejected request is HTTP 429 with the OpenAI error
envelope and `Retry-After` when the host knows the window.

### 2.3 Transport headers for streams

A streamed response MUST send:

```http
Content-Type: text/event-stream; charset=UTF-8
Cache-Control: no-cache, no-store, must-revalidate, no-transform
X-Accel-Buffering: no
```

---

## 3. Modes

The `model` field selects the mode. There is no separate flag.

| Selector | Mode | `tools` handling | Tool loop owner |
|---|---|---|---|
| `nvoos/<provider>/<model>` | raw | forwarded to the provider | caller |
| `<provider>/<model>` | raw (default provider `openai`) | forwarded | caller |
| `nvoos/assistant/<id>` | assistant | ignored | NV oOS assistant |
| `nvoos/<id>` (numeric) | assistant | ignored | NV oOS assistant |
| `<id>` (numeric) | assistant | ignored | NV oOS assistant |

Selector rules:

- A selector MUST be at most 256 bytes.
- A provider segment MUST match `^[a-z0-9][a-z0-9_-]{0,63}$`.
- A provider model segment MUST match
  `^[A-Za-z0-9][A-Za-z0-9._:/-]{0,190}$`.
- An assistant id MUST be a positive decimal integer matching
  `^[1-9][0-9]{0,18}$`.
- A bare numeric selector is read as an assistant id only after no provider
  selector matches, so a raw selector can never be shadowed.
- Anything else is `validation_failed` with `param: "model"`.

### 3.1 Raw mode

Raw mode is the primary Flow contract. The facade:

- forwards the caller's `tools` and `tool_choice` to the provider;
- returns the provider's `tool_calls` normalised to the OpenAI shape;
- does not execute tools.

### 3.2 Assistant mode

Assistant mode runs the assistant's own agentic loop through
`ChatOrchestrator`. The facade:

- MUST ignore the caller's `tools` and `tool_choice`;
- MUST NOT return the assistant's internal tool calls;
- MUST remove any residual `tool_calls` from the message;
- MUST rewrite a resulting `finish_reason: "tool_calls"` to `"stop"`;
- SHOULD return `X-NV-oOS-Tools-Ignored: true` when the caller sent tools.

An assistant credential bound to one assistant MUST NOT act as another:
mismatch is HTTP 403 `assistant_mismatch`.

---

## 4. Request contract

### 4.1 Required fields

| Field | Type | Rule |
|---|---|---|
| `model` | string | required, non-empty, valid selector (§3) |
| `messages` | array | required, 1–200 entries |

Everything else is optional. Unknown top-level fields are ignored; they are not
an error and are not forwarded.

### 4.2 Messages

Each message MUST be an object with:

| Field | Rule |
|---|---|
| `role` | one of `system`, `user`, `assistant`, `tool` |
| `content` | string, `null` (assistant only), or text parts |
| `tool_call_id` | required when `role` is `tool` |
| `tool_calls` | assistant only; non-empty array of function calls |
| `name` | optional string |

Normalisation:

- **Text parts.** An array `content` is flattened: every part MUST have
  `type: "text"` and a string `text`; the text is joined with `"\n"`. No other
  part type is accepted in this version. A part that is not text is
  `validation_failed` with `param: "messages"`.
- **Empty content.** `null` content is accepted only for an assistant message
  that also carries `tool_calls`. Any other role needs a string.
- **Tool result.** A `tool` message needs a non-empty string `tool_call_id`.
- **Assistant history.** An assistant message with `content: null` MUST carry
  non-empty `tool_calls`. Each call MUST have a non-empty string `id`,
  `type: "function"`, and a `function` object with a valid `name` and
  `arguments`. Array arguments are encoded to a JSON string; a non-string,
  non-array value is rejected.
- **Size.** The conversation MUST NOT exceed 400,000 bytes of message content.
- **Order.** Message order is preserved exactly.

Function names, for both tool definitions and tool-call history, MUST match
`^[A-Za-z_][A-Za-z0-9_-]{0,63}$`.

### 4.3 Supported provider options

| Field | Rule |
|---|---|
| `temperature` | number 0.0–2.0 |
| `top_p` | number 0.0–1.0 |
| `max_tokens` | positive integer |
| `max_completion_tokens` | positive integer; when both token fields are present the lower value wins |
| `presence_penalty` | number −2.0–2.0 |
| `frequency_penalty` | number −2.0–2.0 |
| `seed` | integer |
| `stop` | string, or 1–4 strings |
| `response_format` | object, forwarded unchanged |
| `parallel_tool_calls` | boolean |
| `user` | non-empty string |
| `metadata` | object; see §4.6 |
| `stream` | boolean |
| `stream_options.include_usage` | boolean; effective only when `stream` is true |
| `n` | MUST be 1 if present |

### 4.4 Tools

`tools` MUST be an array of at most 128 function definitions:

```json
{
  "type": "function",
  "function": {
    "name": "get_weather",
    "description": "Return the weather for a city.",
    "parameters": {
      "type": "object",
      "properties": { "city": { "type": "string" } },
      "required": ["city"],
      "additionalProperties": false
    }
  }
}
```

Rules:

- `type` MUST be `"function"`.
- `function.name` MUST be unique in the array and match the name grammar.
- `function.description`, when present, MUST be a string.
- `function.parameters`, when present, MUST be an object. The facade forwards
  it unchanged; it SHOULD be a valid JSON Schema object so the provider accepts
  it. The facade does not validate schema semantics.
- Duplicate names, a non-array `tools`, or a malformed entry are
  `validation_failed` with `param: "tools"`.

### 4.5 `tool_choice`

Allowed values:

- `"auto"`, `"none"`, `"required"`;
- `{"type":"function","function":{"name":"<name>"}}` where `<name>` names a tool
  present in the same request.

Any other value is `validation_failed` with `param: "tool_choice"`.

### 4.6 Metadata

`metadata` is an object. The facade reads one namespaced key:

```json
{ "nvoos": { "session_id": "…", "profile": "…" } }
```

- `session_id` MUST be a string of at most 128 characters.
- `profile` MUST be a string of at most 64 characters.
- Both are optional; their purpose is host-side continuity and auditing.
- Other `metadata` keys are forwarded only where the host supports them and are
  not part of this contract.

---

## 5. Response contract

A buffered success is HTTP 200 with `Content-Type: application/json` and:

```json
{
  "id": "chatcmpl-4f6c…",
  "object": "chat.completion",
  "created": 1767225600,
  "model": "nvoos/openai/gpt-4.1",
  "system_fingerprint": null,
  "choices": [
    {
      "index": 0,
      "message": {
        "role": "assistant",
        "content": "Hello.",
        "tool_calls": null
      },
      "logprobs": null,
      "finish_reason": "stop"
    }
  ],
  "usage": {
    "prompt_tokens": 9,
    "completion_tokens": 2,
    "total_tokens": 11
  }
}
```

### 5.1 Top-level fields

| Field | Rule |
|---|---|
| `id` | provider id when it is a non-empty string, else `chatcmpl-<hex>` |
| `object` | MUST be `"chat.completion"` |
| `created` | provider integer, else the current Unix time |
| `model` | MUST echo the request selector exactly |
| `system_fingerprint` | provider string, else `null` |
| `choices` | non-empty array; see §5.2 |
| `usage` | object; see §5.4 |
| `nvoos` | optional object; currently only `{"usage_unavailable": true}` |

### 5.2 Choices

Exactly one choice is returned (`n = 1`). It MUST carry:

| Field | Rule |
|---|---|
| `index` | `0` |
| `message` | object; see §5.3 |
| `logprobs` | present and `null` unless the provider supplied a value. The OpenAI OpenAPI schema marks this field required, so it MUST be emitted even when null |
| `finish_reason` | one of `stop`, `length`, `tool_calls`, `content_filter` |

An empty provider `choices` array is normalised to one synthetic choice:

```json
{
  "index": 0,
  "message": { "role": "assistant", "content": "", "tool_calls": null },
  "logprobs": null,
  "finish_reason": "stop"
}
```

### 5.3 Message and tool calls

| Field | Rule |
|---|---|
| `role` | MUST be `"assistant"` |
| `content` | string or `null` |
| `tool_calls` | array or `null` |

A tool call MUST be:

```json
{
  "id": "call_abc123",
  "type": "function",
  "function": {
    "name": "get_weather",
    "arguments": "{\"city\":\"Kingston\"}"
  }
}
```

- `id` MUST be a non-empty string. When the provider omits one, the facade
  synthesises `call_<hex>`.
- `type` MUST be `"function"`.
- `function.name` MUST be a string.
- `function.arguments` MUST be a JSON **string**. Providers that return an
  object or array are encoded to a string. The caller MUST parse it and MUST
  tolerate malformed JSON rather than assume it is valid.

### 5.4 Finish reasons

Provider values are normalised:

| Provider value | Facade value |
|---|---|
| `stop` | `stop` |
| `length` | `length` |
| `max_tokens` | `length` |
| `tool_calls` | `tool_calls` |
| `tool_use` | `tool_calls` |
| `content_filter` | `content_filter` |
| `safety` | `content_filter` |
| `recitation` | `content_filter` |
| anything else | `stop` |

In addition, a choice that carries `tool_calls` and a `stop` finish reason is
corrected to `tool_calls`. The response therefore never leaks an enum value an
OpenAI SDK does not understand.

### 5.5 Usage

`usage` MUST contain `prompt_tokens`, `completion_tokens` and `total_tokens`,
all numbers, with `total_tokens = prompt_tokens + completion_tokens`.

- Usage is never invented from text length.
- When the provider returns no usage, the facade returns zeros **and** sets
  `nvoos.usage_unavailable: true`. A caller can therefore tell "free" from
  "unknown". This is an additive NV oOS extension; OpenAI clients ignore it.
- In streaming mode, `usage` is only meaningful in the final usage chunk
  (§6.4).

### 5.6 `/models`

```json
{
  "object": "list",
  "data": [
    {
      "id": "nvoos/openai/gpt-4.1",
      "object": "model",
      "created": 1767225600,
      "owned_by": "openai",
      "name": "openai / gpt-4.1"
    },
    {
      "id": "nvoos/assistant/42",
      "object": "model",
      "created": 1767225600,
      "owned_by": "nvoos",
      "name": "Support assistant"
    }
  ]
}
```

`data` is sorted by `id`. Raw entries are `nvoos/<provider>/<model>`; assistant
entries are `nvoos/assistant/<id>` and are dispatchable on the same endpoint.

---

## 6. Streaming contract

A streamed request (`stream: true`) returns HTTP 200 and
`text/event-stream`. Each event is one `data: ` line followed by a blank line.
The stream ends with `data: [DONE]`.

### 6.1 Frame order

Raw mode with text content and `include_usage`:

```text
data: {role frame}       delta {"role":"assistant","content":""}
data: {content frame}    delta {"content":"…"}          (only when content is non-empty)
data: {finish frame}     delta {}                       finish_reason set
data: {usage chunk}      choices []                     only when include_usage
data: [DONE]
```

Raw mode with tool calls and no usage:

```text
data: {role frame}
data: {tool_calls frame} one aggregated delta with every call
data: {finish frame}     finish_reason "tool_calls"
data: [DONE]
```

The facade aggregates tool-call deltas into one frame in this version; it does
not emit one frame per argument fragment. A client that concatenates deltas
still works because each call appears once with complete `arguments`.

### 6.2 Chunk envelope

Every non-`[DONE]` frame MUST be a `chat.completion.chunk`:

```json
{
  "id": "chatcmpl-…",
  "object": "chat.completion.chunk",
  "created": 1767225600,
  "model": "nvoos/openai/gpt-4.1",
  "choices": [
    {
      "index": 0,
      "delta": { "content": "Hel" },
      "finish_reason": null
    }
  ]
}
```

- `id`, `model` and `created` MUST be identical on every chunk of one stream.
- `delta` MUST be an object. An empty delta MUST serialise as `{}`, never `[]`.
- The first chunk MUST carry `delta.role = "assistant"` and empty content.
- A content chunk is only emitted when there is content.
- The finish chunk carries `delta: {}` and the finish reason.

### 6.3 Streamed tool calls

A tool-call chunk carries:

```json
{
  "choices": [
    {
      "index": 0,
      "delta": {
        "tool_calls": [
          {
            "index": 0,
            "id": "call_abc123",
            "type": "function",
            "function": { "name": "get_weather", "arguments": "{\"city\":\"Kingston\"}" }
          }
        ]
      },
      "finish_reason": null
    }
  ]
}
```

`arguments` is a JSON string, as in §5.3.

### 6.4 Usage chunk

When `stream_options.include_usage` is true, the last chunk before `[DONE]`
MUST have `choices: []` and the usage object:

```json
{
  "id": "chatcmpl-…",
  "object": "chat.completion.chunk",
  "created": 1767225600,
  "model": "nvoos/openai/gpt-4.1",
  "choices": [],
  "usage": { "prompt_tokens": 9, "completion_tokens": 2, "total_tokens": 11 }
}
```

No other chunk carries a populated `usage`. A stream without
`include_usage` ends after the finish frame.

### 6.5 Assistant mode streaming

Assistant mode buffers the agentic loop internally because the final answer
does not exist until the assistant's tools have run. The transport still opens
immediately:

1. the role frame is emitted before the loop starts;
2. the loop runs (tools execute internally, nothing is streamed);
3. the content frame is emitted once;
4. finish and optional usage frames follow;
5. `[DONE]`.

The caller MUST tolerate a delay between the role frame and the content frame.
Tool-call frames are never emitted in assistant mode.

### 6.6 Mid-stream errors

A failure after headers are sent cannot become an HTTP error. The facade emits
one frame containing the error envelope followed by `[DONE]`:

```text
data: {"error":{"message":"…","type":"server_error","param":null,"code":"upstream_error"}}
data: [DONE]
```

Callers MUST inspect each chunk for an `error` key. Validation failures are
detected before the stream opens and are returned as a normal HTTP error.

---

## 7. Error contract

Every non-streamed failure is:

```json
{
  "error": {
    "message": "The model field is required.",
    "type": "invalid_request_error",
    "param": "model",
    "code": "validation_failed"
  }
}
```

| Field | Rule |
|---|---|
| `message` | human-readable, credential-redacted |
| `type` | OpenAI error type (§7.2) |
| `param` | first invalid field when known, else `null` |
| `code` | NV oOS error code |

`param` is taken from the first key of the validation error map, then from the
host error's `param`, else `null`.

### 7.1 Status map

| Code family | HTTP | `type` |
|---|---|---|
| `validation_failed`, `invalid_request`, `invalid_argument`, `unsupported_parameter`, `unsupported_provider`, `assistant_mode_unavailable`, `raw_mode_required`, `invalid_tool`, `json_encode_failed` | 400 | `invalid_request_error` |
| `authentication_failed`, `auth_failed`, `unauthorized`, `invalid_api_key` | 401 | `authentication_error` |
| `forbidden`, `permission_denied`, `assistant_mismatch` | 403 | `permission_error` |
| `not_found`, `model_not_found`, `assistant_not_found`, `provider_not_found` | 404 | `not_found_error` |

`model_not_found` is returned when the provider is not configured, or when the
catalogue knows the model id but has no servable row for that provider. An id
the catalogue has never seen is deliberately forwarded to the provider
(deployment names and fine-tunes are real); the provider's own error, typically
HTTP 400, is returned in the envelope. A caller MUST therefore treat both 400
and 404 as "this model cannot be used here" when it is probing an unknown id.
| `rate_limited`, `rate_limit_exceeded` | 429 | `rate_limit_error` |
| `provider_bad_response`, `invalid_response`, `bad_response`, `upstream_error` | 502 | `server_error` |
| `provider_not_configured` | 503 | `server_error` |
| `server_error` | 500 | `server_error` |
| unknown code | `data.status` if 400–599, else 500 | derived from status |

### 7.2 `Retry-After`

When the host supplies `data.retry_after` as a positive number, the response
MUST include `Retry-After: <seconds>`. A 429 without it is still valid.

### 7.3 Credential redaction

The facade MUST NOT echo credentials in `error.message`. It masks:

| Pattern | Replacement |
|---|---|
| `sk-…` | `sk-[redacted]` |
| `AIza…` | `[redacted]` |
| `cred_….…` | `cred_[redacted]` |
| `Bearer …` | `Bearer [redacted]` |

This applies to upstream provider bodies and host errors. Callers MUST NOT rely
on the facade to redact credentials they put in their own prompts.

---

## 8. Compatibility and versioning

- This contract is versioned as `1.0.1`. The version is recorded in the vector
  file's `contract_version` field.
- Changes are **additive only** within a major version: new optional response
  fields, new accepted request fields, new normalisations that do not change a
  previously valid response's meaning.
- Removing a field, changing a type, changing a status code for an existing
  error, or rejecting a previously accepted request is a breaking change and
  requires a new major version.
- The facade MUST keep returning a value inside the OpenAI finish-reason enum
  even when a provider invents a new one.
- `nvoos.usage_unavailable` and `X-NV-oOS-Tools-Ignored` are additive NV oOS
  extensions. They are safe for OpenAI clients to ignore.
- The `model` echo is exact. A caller that routes by model string can rely on
  seeing the selector it sent, not the provider's resolved name.

---

## 9. Conformance and verification

### 9.1 Shared vectors

`lib/core/tests/fixtures/openai/chat-contract-cases.json` is the machine-readable
contract. It contains cases of four kinds:

| Kind | Asserts |
|---|---|
| `completion` | request parsing → response envelope → optional SSE frames |
| `request` | selector, mode, options, content flattening |
| `invalid-request` | rejection code and `param` |
| `error` | status, error type/code/param, `Retry-After`, redaction |

The vectors assert **messages**, not model behaviour. No case asserts generated
text beyond the fixture a provider "returned", per Pact's guidance that
contract tests verify the interface rather than the model.

### 9.2 Suite commands

```bash
cd lib/core
php -d memory_limit=1G vendor/bin/phpunit --no-configuration \
  --bootstrap tests/bootstrap.php tests/Unit/Application/OpenAi
```

Host suites:

- WordPress: `tests/rest/test-openai-facade.php`
- Laravel: `docker/laravel/app-skeleton/tests/Feature/OpenAiFacadeTest.php`

The Laravel suite reads the same response fixtures by path, so a shape change
fails both hosts.

### 9.3 Live smoke

Before pointing Flow at a deployment:

```bash
OPENAI_FACADE_BASE_URL=https://example.test/wp-json/mcp-ai/v1/openai/v1 \
OPENAI_FACADE_TOKEN=cred_xxx.secret \
node bin/openai-contract-smoke.mjs
```

Optional environment:

| Variable | Meaning |
|---|---|
| `OPENAI_FACADE_MODEL` | raw selector to exercise; default is the first `nvoos/<provider>/<model>` in `/models` |
| `OPENAI_FACADE_TENANT` | estate id sent as `X-Tenant-Id` (Laravel multi-estate tokens) |
| `OPENAI_FACADE_TIMEOUT_MS` | per-request timeout, default 30000 |

The script checks:

1. `/models` returns a usable `list` with `model` rows;
2. an unauthenticated chat request is rejected with 401 and the error envelope;
3. a text completion returns `chat.completion`, one assistant choice, a
   `logprobs` key, a valid finish reason and usable usage;
4. a forced tool call returns `finish_reason: "tool_calls"` and JSON-string
   `arguments` that parse;
5. a stream returns the role/content/finish/usage order, the usage chunk with
   `choices: []`, a consistent id/model/created triple, and `[DONE]`;
6. an unknown model returns a structured error — the provider's 400 or a catalogue 404 — in the error envelope;
7. no response body echoes the bearer token.

It exits non-zero on any failure. It is a deployment check, not a substitute
for the unit vectors.

### 9.4 How Flow/LiteLLM consumes it

Flow registers the estate through LiteLLM's `custom_provider_map` and a
`CustomLLM` implementation. LiteLLM:

- sends the OpenAI chat body and `stream_options={"include_usage": true}`;
- reads `choices[0].message.content` and `tool_calls`;
- executes tool calls itself in raw mode, then sends the tool results back as
  `role: "tool"` messages;
- expects a `chat.completion` object for buffered calls and
  `chat.completion.chunk` frames for streams.

The facade's raw mode is designed for exactly that loop. Assistant mode is for
clients that want the estate to own the loop and return a final answer.

---

## 10. Operational limits

| Limit | Value | Behaviour |
|---|---|---|
| Request body | Host REST limit; the facade caps conversation content at 400,000 bytes | 400 |
| Messages | 200 | 400 |
| Tools | 128 | 400 |
| Model selector | 256 bytes | 400 |
| Stop sequences | 4 | 400 |
| Streaming connections | Host concurrency guard (Laravel `SseConnectionRegistry`) | 429/503 before the stream opens |
| Rate limit | §2.2 | 429 + `Retry-After` |

The facade audits each dispatched request with mode, model, status and token
counts — never prompt or completion content. WordPress fires
`wp_mcp_ai_openai_audit`; Laravel writes its audit row through the host
controller.

---

## 11. References

- OpenAI OpenAPI, `components.schemas`: `CreateChatCompletionRequest`,
  `CreateChatCompletionResponse`, `ChatCompletionResponseMessage`,
  `ChatCompletionMessageToolCall`, `ChatCompletionMessageToolCallChunk`,
  `CreateChatCompletionStreamResponse`, `ChatCompletionStreamOptions`,
  `CompletionUsage`, `Error`.
  <https://github.com/openai/openai-openapi/blob/master/openapi.yaml>
- LiteLLM custom provider (`CustomLLM`, `custom_provider_map`).
  <https://docs.litellm.ai/docs/providers/custom_llm_server>
- WHATWG HTML, Server-sent events.
  <https://html.spec.whatwg.org/multipage/server-sent-events.html>
- RFC 9110, HTTP semantics (429 and `Retry-After`).
  <https://www.rfc-editor.org/rfc/rfc9110>
- JSON Schema 2020-12 (tool `parameters`).
  <https://json-schema.org/draft/2020-12/json-schema-core>
- Pact, consumer-driven contract testing guidance.
  <https://docs.pact.io/getting_started/how_to_write_pact_tests>
- Proposal 190: `docs/project/proposals/190-frappe-flow-provider.md`
- Implementation plan: `docs/project/proposals/190-frappe-flow-provider-implementation-plan.md`
- Flow provider guide: `docs/features/integrations/frappe-flow-provider.md`
- Facade README: `lib/core/src/Application/OpenAi/README.md`
