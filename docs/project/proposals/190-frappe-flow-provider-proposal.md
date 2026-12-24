# Proposal 190 — Frappe Flow Provider Integration (NV oOS as a model provider)

**Date:** 2026-12-05
**Status:** 📝 Proposed — research complete, no code started.
**Targets:** `lib/core` (shared OpenAI mapping), `includes/` (WordPress REST), `docker/laravel/app-skeleton` + `lib/laravel-adapter` (Laravel routes), `examples/nvoos-frappe-flow` (Frappe app).
**Companions:** [Proposal 189 — Frappe product suite](./189-frappe-product-suite-integration.md) · [189 implementation plan](./189-frappe-product-suite-integration-plan.md) · [Frappe MCP runbook](../../features/integrations/frappe-mcp-connect.md) · skills `mcp-ai-wpoos-laravel-runtime`, `mcp-ai-wpoos-spa-rest-contract`, `wp-rest-api`.

---

## 0. Executive summary

Frappe **Flow** (repo `frappe/flow_client`, AGPL-3.0, archived 2026-11-13;
"Frappe Flow — native AI agents, tools, and triggers") is a LiteLLM-based
agent runtime. Its onboarding screen asks you to "Choose a provider" and lists
Claude, ChatGPT, Gemini, OpenRouter, Grok, Groq, DeepSeek, Mistral, Cerebras
and **Custom provider**.

That list is not a plugin registry. The named tiles are LiteLLM provider names
drawn from the closed `LlmProviders` enum (which is why `deepseek`, `groq`,
`cerebras`, `mistral`, `openrouter` and `xai` sit beside `openai`, `anthropic`
and `gemini`); the last tile, **Custom provider**, is Flow's escape hatch. Every
Flow model is a LiteLLM model string:

```python
# flow/lib/model.py
litellm.completion(
    model=self.model_id,          # e.g. "anthropic/claude-sonnet-4-6"
    api_key=self._api_key,
    messages=messages,
    timeout=self.timeout,
    api_base=self.base_url,       # from Flow Model, else Flow Provider
    tools=tools,                  # OpenAI function schemas
    stream=stream,
    stream_options={"include_usage": True} if stream else ...,
)
```

Therefore:

- We **cannot add a tile** to a hosted Flow picker from a third-party app. The
  enum is closed and the picker ships with Flow.
- We **can** integrate through the two supported extension points LiteLLM
  defines: an **OpenAI-compatible endpoint** behind the "Custom provider"
  tile, and a **`CustomLLM` handler** registered in
  `litellm.custom_provider_map` for a first-class `nvoos/<assistant>` model
  string.
- Either way, the missing piece on our side is the same: NV oOS does **not**
  expose an OpenAI-compatible `/v1/chat/completions` and `/v1/models` today.
  Its chat surfaces (`/wp-json/mcp-ai/v1/chat`, `/chat-client`,
  `/api/v1/chat/stream`) already return OpenAI-shaped `choices` and, on
  Laravel, OpenAI-compatible SSE deltas — so the facade is a thin adapter over
  machinery that exists.

**Recommendation:** build one shared **OpenAI-compatible facade** in
`lib/core` + thin host controllers, with **raw mode first**: Flow stays the
agent, its `tools` are forwarded to the provider, and `tool_calls` come back
for Flow to execute. That is what makes Flow's built-in knowledge search and
its own Flow Tools work. Assistant mode (`nvoos/assistant/<id>`, where the
NV oOS assistant owns the tool loop) is the second mode. Ship a small
proprietary Frappe app (`nvoos_flow`) that registers the `nvoos` LiteLLM
provider and seeds the Flow Docs; use the "Custom provider" tile as the
zero-install path.

---

## 1. Verified findings (2026-12-05)

### 1.1 Flow's provider and model contracts

| Fact | Evidence |
|---|---|
| Providers are LiteLLM provider names. | `flow/flow/doctype/flow_provider/flow_provider.json` — description: "LiteLLM provider name, e.g. `openai`, `anthropic`, `openrouter`, `gemini`." |
| The provider name is the DocType name (autoname by field). | Same file: `"autoname": "field:provider"`, `naming_rule: By fieldname`. |
| Provider validation rejects anything not in `litellm.provider_list`. | `flow_provider.py::_validate_provider_known` — `known = {p.value for p in litellm.provider_list}`. |
| A model is a LiteLLM model string plus optional key/URL/params. | `flow_model.json` — `model_id` (Autocomplete), `api_key`, `base_url`, `params`; `provider` is a Link that `_apply_provider()` uses to **prefix** `model_id` (`nvoos` + `42` → `nvoos/42`) at save time. |
| Model IDs must match Flow's pattern. | `flow_model.py` — `^[a-z0-9][a-z0-9_\-]*\/[A-Za-z0-9][A-Za-z0-9_\-:.\/]*$`; the provider segment is lowercase. |
| Saving a model calls `litellm.get_llm_provider(model_id)`. | `flow_model.py::_validate_provider_known`; a custom provider must be registered **before** the save (a `bench` seed has no `before_request`). |
| Credentials resolve model-first, then by provider detection. | `flow/lib/model.py::__init__` + `resolve_provider_credentials()` → `litellm.get_llm_provider(model_id)[1]` → `Flow Provider` doc. |
| Chat is `litellm.completion` with OpenAI `tools`. | `flow/lib/model.py::Model.chat`. |
| The agent passes function schemas and expects `tool_calls`. | `flow/lib/agent.py` — `model.chat(messages, tools=tool_schemas)`, then `response.tool_calls`. |
| Streaming expects text deltas, tool-call announcements and usage. | `flow/lib/model.py::_consume_stream`; `flow/lib/agent.py::_loop_stream`. |
| Knowledge embeddings use `litellm.embedding`. | `flow/knowledge/embedder.py` — `BATCH_SIZE = 96`, `litellm.embedding(input=texts, model, api_base, api_key)`. |
| Flow is AGPL-3.0. | `flow/hooks.py` — `app_license = "agpl-3.0"`. |

### 1.2 LiteLLM's extension points

- **Custom provider:** `litellm.custom_provider_map = [{"provider": "nvoos",
  "custom_handler": NvoosLLM()}]`; `completion(model="nvoos/<model>", ...)`
  routes to the handler. The handler implements `completion`, `streaming`,
  `acompletion` and `astreaming` (LiteLLM docs: "Custom API Server").
- **Provider detection:** `get_llm_provider` checks
  `is_registered_custom_provider(provider_prefix)` before the enum branch, so
  `get_llm_provider("nvoos/42")` → `("42", "nvoos")`. This is what makes
  Flow's `Flow Provider` credential lookup work for a custom provider.
- **The closed enum:** `LlmProviders(str, Enum)` is a Python enum, and
  `litellm.provider_list: List[Union[LlmProviders, str]]`. We can append a
  `.value`-bearing stand-in for Flow's validation, but we cannot add an enum
  member. A first-class tile therefore requires an upstream Flow/LiteLLM
  change.

### 1.3 What NV oOS already has

| Host | Surface | Shape |
|---|---|---|
| WordPress | `POST /wp-json/mcp-ai/v1/chat` and `/chat-client` | NV oOS request (`messages`, `assistant_id`, tools); response includes OpenAI-shaped `choices` and optional `usage` (`build_response_from_messages()`). |
| WordPress | Auth | Assistant credential `Authorization: Bearer cred_<id>.<secret>`; nonce for same-origin; guest token. |
| Laravel | `POST /api/v1/chat/stream` and `/chat-client` | `messages`, `assistant_id`, `options`; `ChatOrchestrator::handleChatStreaming()` emits OpenAI-compatible SSE deltas (`choices[].delta`). |
| Laravel | Auth | Sanctum/Auth0 + estate resolution; `nvoos:machine-token` scoped PATs (`assistant:{id}` implies its estate); budget guard returns 429/503 **before** the stream opens. |
| Both | Provider router | `ProviderRouter::chat()/stream()` already accepts `options['tools']` and `tool_choice`; OpenAI-compatible clients forward them and return OpenAI-shaped responses, and Anthropic/Gemini normalize `tool_use` into OpenAI `tool_calls`. |
| Both | Missing | `GET /v1/models`, `POST /v1/chat/completions`, `POST /v1/embeddings` — no OpenAI facade exists. |
| Both | Embeddings | `EmbeddingServiceInterface::embed()` exists in `lib/core`; no HTTP surface. |

---

## 2. Why an OpenAI-compatible facade (and not an MCP bridge)

1. **It is the industry standard for this exact problem.** OpenRouter, Groq,
   DeepSeek, Cerebras and Mistral — five of the ten tiles in Flow's picker —
   are OpenAI-compatible endpoints. LiteLLM already speaks that dialect; Flow
   already sends it. No new protocol is invented.
2. **MCP is a tool protocol, not a model API.** Flow asks for a chat
   completion with function schemas, not an MCP session. Bridging MCP into
   LiteLLM would require a custom provider anyway, and would lose the
   ecosystem benefit.
3. **One facade serves every consumer.** Continue, Cursor, LibreChat, Open
   WebUI, LangChain and any OpenAI SDK can point at the same endpoints. The
   Flow integration becomes one client among many.
4. **The facade is small on our side.** Both hosts already build OpenAI-shaped
   `choices`, and `ProviderRouter` already forwards `tools` to every provider
   client; the missing work is request parsing, the `/models` catalogue,
   streaming framing, tool-call delta synthesis and error mapping.

### 2.1 Provider matrix in `lib/core` (verified)

| Family | Client | Tools in `chat()` | Tool calls in `stream()` |
|---|---|---|---|
| OpenAI, **DeepSeek**, Groq, Cerebras, Mistral, xAI, OpenRouter, Ollama/LM Studio | `OpenAiCompatibleClient` (DeepSeek adds a base URL and the `max_completion_tokens` rename) | Forwarded; the raw OpenAI response is returned with `tool_calls` intact | Forwarded and accumulated into the final response; `onChunk` receives text only, so the facade emits a synthetic tool-call delta |
| Anthropic | `AnthropicClient` | Converted to Anthropic tools; `tool_use` normalized back to OpenAI `tool_calls` | **Defect:** streamed `tool_use` is collected but dropped from the final response — fix in F0/F1 |
| Gemini | `GeminiClient` | Converted; response normalized to OpenAI `tool_calls` | Verify tool-call deltas in F1 |

DeepSeek needs no provider-specific facade work: it is an
`OpenAiCompatibleClient` subclass, so non-streaming tool calls round-trip
unchanged. `reasoning_content` is preserved in non-streaming responses (the
raw body is returned); the stream parser ignores it today, so the facade will
not invent it.

**Stream usage is not captured today.** `OpenAiCompatibleClient::stream()`
never forwards `stream_options` and ignores `chunk.usage`; `AnthropicClient`
ignores `message_delta.usage`; Gemini needs verification. F1 extends the three
parsers so Flow's `stream_options.include_usage` yields a real usage chunk;
until then the facade reports zeros with `nvoos.usage_unavailable`.

---

## 3. Architecture

```mermaid
flowchart LR
    A[Flow Agent - flow/lib/agent.py] --> B[LiteLLM - completion / streaming]
    B -->|Custom provider tile - openai + base_url| C[NV oOS OpenAI facade]
    B -->|nvoos/<provider>/<model> or nvoos/assistant/<id> - CustomLLM handler| C
    C --> D{Request mapper - lib/core}
    D --> E[WordPress REST - Assistant credential]
    D --> F[Laravel route - Sanctum + estate]
    E --> G[Existing chat controller - ChatOrchestrator]
    F --> G
    G --> H[Providers + tools - OpenAI, Anthropic, Ollama...]
    H --> G
    G --> D
    D --> B
```

- **Shared layer (`lib/core`):** `OpenAiChatRequest` (validate/normalise and
  mode dispatch), `OpenAiRawDispatcher` (provider/model resolution →
  `ProviderRouter`), `OpenAiChatResponse` (envelope, usage, tool_calls),
  `OpenAiModelCatalogue` (raw models → `nvoos/<provider>/<model>`,
  assistants → `nvoos/assistant/<id>`), `OpenAiSseEncoder`
  (`chat.completion.chunk` frames + `[DONE]`).
- **WordPress adapter:** `WP_MCP_AI_REST_OpenAI_Controller` registers
  `mcp-ai/v1/openai/v1/models` and `/chat/completions`, resolves the assistant
  credential, and calls the shared dispatcher (raw) or the chat controller
  (assistant).
- **Laravel adapter:** `OpenAiChatCompletionsController` and
  `OpenAiModelsController` under `api/v1/openai/v1`, reusing the same shared
  dispatcher and `ProviderRouter::stream`; the same guards (budget, SSE cap,
  retired model) run before the stream opens.
- **Frappe app (`examples/nvoos-frappe-flow`):** registers the LiteLLM handler
  and seeds `Flow Provider` / `Flow Model` rows. It never forks Flow.

---

## 4. API contract

Base URLs (the OpenAI SDK convention is `base_url` + `/chat/completions`):

| Host | base_url |
|---|---|
| WordPress | `https://<site>/wp-json/mcp-ai/v1/openai/v1` |
| Laravel | `https://<site>/api/v1/openai/v1` |

### 4.1 `GET /models`

```json
{
  "object": "list",
  "data": [
    {
      "id": "nvoos/42",
      "object": "model",
      "created": 1767225600,
      "owned_by": "nvoos",
      "name": "Support Assistant"
    }
  ]
}
```

`/models` lists both families: `nvoos/<provider>/<model>` for raw models the
estate is allowed to call, and `nvoos/assistant/<id>` for assistants the
credential may use. `id` is stable; `name` is cosmetic. A bare `<id>` or
`<provider>/<model>` is also accepted in `chat/completions` for the
`openai`/`custom_openai` path, where LiteLLM strips the provider prefix.

### 4.2 `POST /chat/completions`

Accepted fields: `model` (required), `messages` (required), `tools`,
`tool_choice`, `stream` (default `false`), `stream_options.include_usage`,
`temperature`, `top_p`, `max_tokens` / `max_completion_tokens`, `user`,
`metadata.nvoos` (`session_id`, `profile`).

`model` selects the mode:

| Model id | Mode | Who runs tools |
|---|---|---|
| `nvoos/<provider>/<model>` | **Raw** | Flow — `tools` forwarded, `tool_calls` returned |
| `nvoos/assistant/<id>` | **Assistant** | NV oOS — the assistant's own tools; incoming `tools` ignored (`X-NV-oOS-Tools-Ignored: true`) |

```json
{
  "id": "chatcmpl-<ulid>",
  "object": "chat.completion",
  "created": 1767225600,
  "model": "nvoos/openai/gpt-4.1",
  "choices": [{
    "index": 0,
    "message": { "role": "assistant", "content": "…", "tool_calls": [] },
    "finish_reason": "stop"
  }],
  "usage": { "prompt_tokens": 120, "completion_tokens": 34, "total_tokens": 154 },
  "system_fingerprint": null
}
```

Streaming (`stream: true`): `text/event-stream`; each frame is
`data: {"id","object":"chat.completion.chunk","choices":[{"index":0,"delta":{…},"finish_reason":null}]}`
followed by a final frame with `finish_reason`, an optional usage-only chunk
when `include_usage` is set, then `data: [DONE]`. Tool calls stream as
`delta.tool_calls[]` with `index`, `id`, `function.name`, `function.arguments`.
Providers whose stream parser only returns tool calls in the final response
(the OpenAI-compatible family, including DeepSeek) get one synthesized
`delta.tool_calls[]` chunk before the finish chunk. Anthropic's stream path
must return its assembled `tool_use` blocks first (see §2.1). When
`include_usage` is set and the provider reports usage, a usage-only chunk
precedes `[DONE]`; otherwise the facade reports zeros and
`nvoos.usage_unavailable`.

### 4.3 `POST /embeddings` (F4)

`input` (string or array, batch ≤ 96 to match Flow), `model`. Returns the
OpenAI list envelope. Backed by `EmbeddingServiceInterface`; if the estate has
no embedding provider configured, answer `400 invalid_request_error`.

### 4.4 Errors

OpenAI envelope with the right status:

```json
{ "error": { "message": "…", "type": "invalid_request_error", "param": "model", "code": "model_not_found" } }
```

| Status | Type | When |
|---|---|---|
| 400 | `invalid_request_error` | Malformed body, unknown field, bad model id |
| 401 | `authentication_error` | Missing/invalid credential |
| 403 | `permission_error` | Credential does not own the requested assistant |
| 404 | `not_found_error` | Unknown/other-estate assistant, unknown model |
| 429 | `rate_limit_error` | Rate limit, SSE cap, budget (`Retry-After`) |
| 500/503 | `server_error` | Upstream failure, budget store unreadable |

### 4.5 Limits

Body ≤ 1 MiB; ≤ 200 messages; ≤ 128 tools; ≤ 400k characters of content;
request timeout 120 s; renderer response capped at 1 MiB; SSE
connection-per-user cap reuses the Laravel `SseConnectionRegistry` and the
WordPress equivalent.

---

## 5. Flow integration

### 5.1 Path A — "Custom provider" (zero Frappe code, works today)

This is the supported path on any Flow build, including hosted Flow. The
existing **Custom provider** tile is an OpenAI-compatible escape hatch; it asks
for a base URL and a key and writes a `Flow Provider` row.

1. Create the provider row with
   `base_url = https://<site>/wp-json/mcp-ai/v1/openai/v1` and
   `api_key = cred_<id>.<secret>` (WordPress) or the machine token (Laravel).
   In the Desk, `custom_openai` is the safest provider name because it cannot
   collide with a real `openai` row; `openai` works too if no real key uses it.
2. Create a `Flow Model` titled **"NV oOS — GPT-4.1"**, link that provider,
   and enter `openai/gpt-4.1` as the model. Flow's `_apply_provider()` composes
   `custom_openai/openai/gpt-4.1` and LiteLLM sends the bare `openai/gpt-4.1`
   to the facade. Flow's tools are forwarded, so Flow Tools and the built-in
   knowledge search work.
3. Enable it and attach Flow Tools to the agent as usual.

Caveat: the tile label is Flow's; the model title is what users see in the
picker. This is cosmetic and requires no Flow patch.

### 5.2 Path B — first-class `nvoos` provider (self-hosted Flow)

`examples/nvoos-frappe-flow` (proprietary, no Flow code copied):

```text
nvoos_flow/
├── __init__.py
├── hooks.py           # before_request, after_migrate, commands
├── compat.py          # append a .value stand-in to litellm.provider_list
├── provider.py        # NvoosLLM(litellm.CustomLLM): completion/streaming/async
├── seed.py            # Flow Provider "nvoos" + one Flow Model per raw model
├── commands.py        # bench nvoos-flow seed|status|verify
└── tests/             # pytest against a stub facade (no live Flow needed)
```

- `hooks.py::before_request` calls `ensure_registered()` on every request; it is
  idempotent and guarded by a module-level flag. It appends
  `{"provider": "nvoos", "custom_handler": NvoosLLM()}` to
  `litellm.custom_provider_map` and a `.value`-bearing entry to
  `litellm.provider_list` so Flow's validator accepts the name. A failure is
  logged and never breaks app startup.
- `NvoosLLM` resolves `api_base`/`api_key` from the LiteLLM kwargs (Flow passes
  them from the `Flow Model`/`Flow Provider` rows), strips the `nvoos/` prefix
  to get the selector (`<provider>/<model>` or `assistant/<id>`), forwards
  `tools`/`tool_choice`, and calls `POST <base>/chat/completions`. It maps the
  OpenAI response into `litellm.ModelResponse`; streaming maps SSE frames into
  `GenericStreamingChunk`.
- `bench --site <site> nvoos-flow seed --base-url … --credential …
  [--model openai/gpt-4.1 …] [--assistant 42 …]` registers the handler first
  (no `before_request` runs in a bench command), then creates the `Flow
  Provider` (`nvoos`) and one `Flow Model` per raw model
  (`model_id = <provider>/<model>`; Flow composes `nvoos/<provider>/<model>`)
  and, optionally, one per assistant (`model_id = assistant/<id>`). Raw models
  are the default because Flow's own tools only work in raw mode.
- `bench … nvoos-flow verify` calls `GET /models` and a 1-token completion, so
  an operator can prove the wiring without opening the UI.

### 5.3 Why not patch the picker

The picker is Flow's, not ours. The repo is archived, the enum is closed, and
a hosted Flow cannot load a third-party JS bundle into its onboarding. Path A
is the guaranteed route; Path B gives automation and self-hosted installs a
clean provider name without forking AGPL code.

---

## 6. Tool semantics (the one real design decision)

Flow is an agent. It passes its own tool schemas and executes the returned
`tool_calls` itself. NV oOS is also an agent: an assistant runs its own tool
loop server-side. You cannot have both loops own the same turn.

| Mode | Model id | Who runs tools | Flow tools | NV oOS tools |
|---|---|---|---|---|
| **Raw (F0)** | `nvoos/<provider>/<model>` | Flow | Yes — schemas forwarded, `tool_calls` returned | No — no assistant, no server-side tools |
| **Assistant (F3)** | `nvoos/assistant/<id>` | NV oOS | Ignored (response header `X-NV-oOS-Tools-Ignored: true`) | Yes — the assistant's configured tools |

**Recommendation:** ship **raw mode first**. Flow is the agent in a Flow
installation; its built-in knowledge search and its Flow Tools only run if the
provider returns `tool_calls`. Assistant mode stays for teams that want NV oOS
skills, prompts and MCP tools driving the turn. Do not silently drop Flow
tools: in raw mode they are never dropped, and in assistant mode the header
and the setup guide say so explicitly.

---

## 7. Delivery plan

| Phase | Scope | Key files | Exit gate |
|---|---|---|---|
| **F0** | Shared OpenAI mapper + WP `/models` + non-streaming `/chat/completions` (**raw mode**, tools forwarded, `tool_calls` returned) | `lib/core/src/Application/OpenAi/*`, `includes/rest/class-wp-mcp-ai-rest-openai-controller.php`, shared JSON vectors | WP: models + completion + a `tool_calls` round trip; PHPUnit; PHPStan; PHPCS; provider/model authorisation |
| **F1** | Raw streaming (text + synthesized tool-call delta), usage, Laravel parity, Anthropic stream fix | `lib/core/src/Infrastructure/Streaming/OpenAiSseEncoder.php`, `AnthropicClient::stream`, `docker/laravel/app-skeleton/app/Http/Controllers/OpenAi*`, routes | Same vectors on Laravel; machine token + estate isolation (cross-estate 404); budget 429; SSE frames + tool delta match OpenAI |
| **F2** | `nvoos_flow` app: custom provider, raw-model seeds, commands, bench E2E | `examples/nvoos-frappe-flow/**` | A real Flow Tool is invoked by Flow; text streams; `nvoos-flow verify` green; provider validation passes |
| **F3** | Assistant mode (`nvoos/assistant/<id>`, NV oOS tools) | facade dispatch + assistant-mode tests | An NV oOS assistant's tool runs; `tools` ignored with the header; docs updated |
| **F4** | Embeddings + Knowledge | `POST /embeddings` on both hosts; Flow embedding model | Dimension probe and a 96-text batch succeed; Knowledge query returns a hit |
| **F5** | Hardening + docs | rate/budget/audit/redaction tests, `docs/features/integrations/frappe-flow-provider.md` | Load test at the SSE cap; no secret in logs; operator runbook reviewed |

Detailed work breakdown: [190 implementation plan](./190-frappe-flow-provider-implementation-plan.md).

---

## 8. Security and tenancy

- **Credential is the principal.** WordPress assistant credentials and
  Laravel machine tokens bind an assistant (assistant mode) or an estate
  (raw mode); `model` is a selector, never an authority. In assistant mode a
  credential/assistant mismatch is 403; a non-existent or other-estate
  assistant is 404 (Proposal 149 §88.5 semantics). In raw mode the selector
  must resolve in the estate's model catalogue and the provider key stays
  server-side.
- **Estate isolation.** Laravel resolves the assistant inside the token's
  estate; the facade never accepts a tenant id from the body.
- **Budgets before streams.** Reuse the existing `BudgetGuard` ordering: a
  429/503 must be an HTTP response, not an error frame inside a 200 stream.
- **SSE caps and timeouts.** Reuse per-user connection caps; cap body size,
  message count, tool count and total characters.
- **No secret leakage.** The facade never echoes API keys or Frappe secrets;
  Flow stores the credential in a Password field. Logs carry the assistant id
  and request id only.
- **SSRF on the Flow side.** The app's `base_url` is operator-set; validate
  `https` in production, allow `http` only behind an explicit dev flag.
- **Licence boundary.** The Flow app is proprietary glue; it imports Flow and
  LiteLLM at runtime and copies no Flow code (AGPL-3.0).

---

## 9. Risks

| Risk | Mitigation |
|---|---|
| Flow is archived; its provider contract may change in a fork or hosted build | Pin to the verified contract; Path A uses only LiteLLM's OpenAI adapter and survives Flow changes |
| A hosted Flow picker cannot gain an "NV oOS" tile | Path A is the documented default; Path B targets self-hosted Flow |
| Closed `LlmProviders` enum | `custom_provider_map` + a guarded `.value` stand-in; log the LiteLLM version; no hard failure |
| Tool-loop ownership is ambiguous | Raw mode is the Flow default (Flow owns the loop); assistant mode is explicit, with a header and docs |
| Anthropic's stream parser drops `tool_use` | Fix `AnthropicClient::stream` to return the assembled tool calls in F1; a regression test pins a streamed tool call |
| OpenAI-compatible streams emit tool calls only in the final response | The facade synthesizes one `delta.tool_calls[]` chunk before the finish chunk; Flow executes it |
| `reasoning_content` disappears on stream | Preserved non-streaming; document the loss and extend the stream parser if a deployment needs it |
| Usage missing from a provider response | Return zeros and `nvoos.usage_unavailable`; F1 captures provider stream usage so Flow's totals stay honest |
| Streaming shape drift between hosts | One shared encoder + shared JSON conformance vectors |
| Large documents/knowledge batches | 1 MiB request cap; Flow already batches embeddings at 96 |
| AGPL contamination | Separate app, runtime imports only, SPDX headers, no copied code |

---

## 10. Out of scope

- An "NV oOS" tile inside hosted Flow's onboarding (upstream).
- Flow forking or Desk UI patches.
- Speech, image and video routes (the facade is chat + embeddings first).
- Replacing Flow's own knowledge store; the facade only supplies embeddings.
- Per-tool billing or Flow-side metering beyond OpenAI `usage`.
