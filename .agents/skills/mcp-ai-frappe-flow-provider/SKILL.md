---
type: Skill
name: mcp-ai-frappe-flow-provider
description: "Wire NV oOS into Frappe Flow as an OpenAI-compatible provider: LiteLLM provider/model contracts, the closed provider list, custom_provider_map registration, raw vs assistant tool loops, and streaming/tool pitfalls."
license: Proprietary. See LICENSE.txt
metadata:
  type: Skill
  plugin: mcp-ai-wpoos
---

# Frappe Flow ↔ NV oOS provider integration

## When to use

- Connecting a Frappe Flow installation to an NV oOS assistant or to an estate's
  models.
- Building or debugging the OpenAI-compatible facade (`/v1/models`,
  `/v1/chat/completions`, `/v1/embeddings`) on WordPress or Laravel.
- A Flow provider/model fails validation, drops tool calls, or reports zero
  usage.

Companion docs: Proposal 190
(`docs/project/proposals/190-frappe-flow-provider-proposal.md`) and its
implementation plan. Related skills: `mcp-ai-wpoos-laravel-runtime`,
`wp-rest-api`, `mcp-ai-wpoos-git-ops`.

## 1. What Flow is (verified 2026-12-05)

- Repo `frappe/flow_client` (AGPL-3.0, archived 2026-11-13), app `flow`:
  "native AI agents, tools, and triggers". It is **LiteLLM-based**.
- `flow/lib/model.py::Model.chat()` calls
  `litellm.completion(model=model_id, api_key, messages, api_base=base_url,
  tools, stream, stream_options={"include_usage": True})`.
- **`Flow Provider`** (DocType): `provider` is a LiteLLM provider name,
  `api_key`, `base_url`, `extra_params`. The provider name is the DocType name
  (autoname by field).
- **`Flow Model`** (DocType): `model_id` is a LiteLLM model string; `provider`
  is a Link; `api_key`, `base_url`, `params`.
- **Credentials**: the model row first, then
  `resolve_provider_credentials(model_id)` → `litellm.get_llm_provider(model_id)[1]`
  → a `Flow Provider` doc with that name.
- **The picker**: the named tiles (Claude, ChatGPT, Gemini, OpenRouter, Grok,
  Groq, DeepSeek, Mistral, Cerebras) are the closed `LlmProviders` enum; the
  last tile, **Custom provider**, is the escape hatch.
- **Agent contract**: Flow passes OpenAI function schemas and executes the
  returned `tool_calls` itself. Streaming expects text deltas, tool-call
  deltas and a usage chunk (`include_usage`).
- **Knowledge**: `flow/knowledge/embedder.py` calls `litellm.embedding(...)`
  in batches of **96**.

### The three save-time rules that bite

1. `FlowProvider._validate_provider_known()` rejects any provider not in
   `litellm.provider_list`.
2. `FlowModel._apply_provider()` prefixes `model_id` with the linked provider
   (`nvoos` + `42` → `nvoos/42`).
3. `FlowModel._validate_model_id()` enforces
   `^[a-z0-9][a-z0-9_\-]*\/[A-Za-z0-9][A-Za-z0-9_\-:.\/]*$` and
   `_validate_provider_known()` calls `litellm.get_llm_provider(model_id)` —
   so a custom provider must be registered **before** the save.

## 2. Two integration paths

### Path A — "Custom provider" (zero Frappe code, any Flow build)

1. Create a `Flow Provider` with
   `base_url = https://<site>/wp-json/mcp-ai/v1/openai/v1` (WordPress) or
   `https://<site>/api/v1/openai/v1` (Laravel) and the NV oOS credential.
   In the Desk, `custom_openai` is the safest name; it cannot collide with a
   real `openai` row.
2. Create a `Flow Model` linked to that provider and enter `openai/gpt-4.1`
   (or `<provider>/<model>`). Flow composes `custom_openai/openai/gpt-4.1`;
   LiteLLM strips `custom_openai/` and sends `openai/gpt-4.1` to the facade.
3. Enable it. Flow keeps its tools: the facade forwards them and returns
   `tool_calls`.

This is the only path that works on a hosted Flow whose picker you cannot
change.

### Path B — first-class `nvoos` provider (self-hosted Flow)

A small proprietary Frappe app (`examples/nvoos-frappe-flow`) that:

- appends `{"provider": "nvoos", "custom_handler": NvoosLLM()}` to
  `litellm.custom_provider_map` (idempotent, in `before_request`);
- appends a `.value`-bearing stand-in to `litellm.provider_list` so
  `FlowProvider` validation accepts `nvoos` (guarded; never fail app load);
- implements `CustomLLM.completion` / `streaming` (and async) over
  `httpx`, mapping OpenAI responses/SSE to `litellm.ModelResponse` /
  `GenericStreamingChunk`;
- seeds `Flow Provider` `nvoos` and one `Flow Model` per raw model
  (`provider=nvoos`, `model_id=<provider>/<model>`; Flow composes
  `nvoos/<provider>/<model>`), idempotently.

A `bench` command has **no `before_request`**: call the registration function
explicitly before inserting the provider/model docs.

Do not fork Flow: it is AGPL-3.0. Import it and LiteLLM at runtime; copy no
code.

## 3. The OpenAI facade NV oOS must expose

Base URL (OpenAI SDK convention: base + `/chat/completions`):

| Host | base_url |
|---|---|
| WordPress | `https://<site>/wp-json/mcp-ai/v1/openai/v1` |
| Laravel | `https://<site>/api/v1/openai/v1` |

Endpoints: `GET /models`, `POST /chat/completions`, `POST /embeddings`.

### Model naming and tool ownership

| Model id | Mode | Who runs tools |
|---|---|---|
| `nvoos/<provider>/<model>` | **Raw** | Flow — `tools` forwarded, `tool_calls` returned |
| `nvoos/assistant/<id>` | **Assistant** | NV oOS — assistant tools; incoming `tools` ignored (`X-NV-oOS-Tools-Ignored: true`) |
| `nvoos/embeddings/<provider>/<model>` | **Embeddings** | Nobody — up to 96 texts in, the OpenAI list envelope out |

**Raw mode is the Flow default.** Flow's built-in knowledge search and its
Flow Tools only work if the provider returns `tool_calls`. Never silently drop
Flow tools in raw mode. Assistant mode is opt-in for NV oOS prompts/skills/MCP
tools.

Bare `<provider>/<model>` / `<id>` are accepted on the `openai` /
`custom_openai` path after LiteLLM strips its prefix. A Flow Model of
`custom_openai/nvoos/assistant/<id>` therefore arrives as
`nvoos/assistant/<id>`; the bare `assistant/<id>` form also parses.

### Contract essentials

- Request: `model`, `messages` (`system|user|assistant|tool`; a `tool` message
  needs `tool_call_id`), `tools`, `tool_choice`, `stream`,
  `stream_options.include_usage`, `temperature`, `top_p`, `max_tokens` /
  `max_completion_tokens`, `metadata.nvoos`.
- Response: `chat.completion` with `choices[0].message.tool_calls`,
  `finish_reason`, `usage`, `system_fingerprint: null`.
- Streaming: `chat.completion.chunk` frames, then a finish chunk, an optional
  usage-only chunk, then `data: [DONE]`. Tool calls are
  `delta.tool_calls[]` with `index`, `id`, `function.name`,
  `function.arguments`.
- Errors: `{"error":{"message","type","param","code"}}`; 400 invalid request,
  401 auth, 403 credential/assistant mismatch, 404 unknown/other-estate,
  429 rate/budget/SSE cap, 500/503 upstream.
- Auth: WordPress assistant credential `cred_<id>.<secret>`; Laravel Sanctum
  token named `oos-assistant-<id>` with estate resolution. Budget and SSE guards
  run **before** the stream opens.

## 4. Provider matrix and pitfalls (verified in `lib/core`)

| Family | Client | `chat()` tools | `stream()` tool calls |
|---|---|---|---|
| OpenAI, **DeepSeek**, Groq, Cerebras, Mistral, xAI, OpenRouter, Ollama/LM Studio | `OpenAiCompatibleClient` | Forwarded; raw OpenAI body returned with `tool_calls` and `usage` intact | Accumulated into the final response; `onChunk` receives text only → the facade synthesizes one `delta.tool_calls[]` chunk |
| Anthropic | `AnthropicClient` | Converted; `tool_use` normalized to OpenAI `tool_calls` | Streamed `tool_use` is assembled from `content_block_start` + partial JSON into the final `tool_calls`; real `stop_reason` and usage are read |
| Gemini | `GeminiClient` | Converted; `functionCall` normalized | `functionCall` normalized on both paths; `usageMetadata` read |

- **DeepSeek** needs no facade-specific code: `DeepSeekClient extends
  OpenAiCompatibleClient` and only adds the base URL
  (`https://api.deepseek.com/v1`) plus the `max_tokens` →
  `max_completion_tokens` rename for `deepseek-flash` / `v4-flash` / `v4.1`.
  `sendWithParameterCorrection()` retries a 400 "Unsupported parameter" once.
- **`reasoning_content`** is preserved in non-streaming responses (the raw
  body is returned); the stream parser ignores it. Do not synthesize it.
- **Stream usage is captured** by `OpenAiCompatibleClient` (forwards
  `stream_options`, reads `chunk.usage`) and `AnthropicClient`
  (`message_delta.usage`). A provider that omits usage still yields zeros with
  `nvoos.usage_unavailable` — never invented totals.
- `ProviderRouter::chat()` / `::stream()` already accept
  `options['tools']` and `tool_choice`; raw mode should call them, not
  reimplement provider HTTP.

## 5. Verification recipe

```bash
# Models
curl -s -H "Authorization: Bearer cred_<id>.<secret>" \
  https://<site>/wp-json/mcp-ai/v1/openai/v1/models | jq '.data[0].id'

# Raw completion that must return a tool call
curl -s -H "Authorization: Bearer cred_<id>.<secret>" \
  -H "Content-Type: application/json" \
  -d '{"model":"nvoos/openai/gpt-4.1","messages":[{"role":"user","content":"Weather in Kingston?"}],"tools":[{"type":"function","function":{"name":"get_weather","parameters":{"type":"object","properties":{"city":{"type":"string"}},"required":["city"]}}}]}' \
  https://<site>/wp-json/mcp-ai/v1/openai/v1/chat/completions \
  | jq '.choices[0].message.tool_calls[0].function.name'

# Stream: text + a tool-call delta + finish + usage + [DONE]
curl -N -H "Authorization: Bearer cred_<id>.<secret>" \
  -H "Content-Type: application/json" \
  -d '{"model":"nvoos/openai/gpt-4.1","stream":true,"stream_options":{"include_usage":true},"messages":[{"role":"user","content":"ping"}]}' \
  https://<site>/wp-json/mcp-ai/v1/openai/v1/chat/completions
```

Flow acceptance: create a raw model, attach one Flow Tool (or the built-in
knowledge tool), send a prompt that must use it, and confirm the tool executes
inside Flow and the `role: tool` result returns in the second turn. Repeat the
same prompt through Path A (`custom_openai`) and Path B (`nvoos`) — content
must match modulo sampling.

The normative shape is
[`docs/contracts/openai-chat-completions.md`](../../../docs/contracts/openai-chat-completions.md),
with shared vectors in
`lib/core/tests/fixtures/openai/chat-contract-cases.json`. Before pointing Flow
at a deployment, run the zero-dependency live smoke:

```bash
OPENAI_FACADE_BASE_URL=https://<site>/wp-json/mcp-ai/v1/openai/v1 \
OPENAI_FACADE_TOKEN=cred_<id>.<secret> \
node bin/openai-contract-smoke.mjs
```

It fails on a wrong envelope, a missing `logprobs`, malformed tool-call
arguments, a broken SSE order, a missing usage chunk, an unknown model that
does not answer with a structured 400/404 error, or a credential echoed in a
body. Add `OPENAI_FACADE_TENANT=<estate>` when the Laravel token belongs to
more than one estate.

## 6. Pitfalls

- **Provider validation is an enum check.** `FlowProvider` reads
  `{p.value for p in litellm.provider_list}`; append a stand-in object with a
  `.value`, not a plain string (strings raise on `.value`).
- **`get_llm_provider` accepts registered custom providers**
  (`is_registered_custom_provider`), which is what makes the `Flow Provider`
  credential lookup work for `nvoos/<model>`.
- **Model IDs are lowercase in the provider segment.** `NVOOS/x` fails
  `MODEL_ID_PATTERN`.
- **Seed order matters**: register the handler, then insert the provider, then
  the models.
- **Never accept a tenant/estate from the request body.** Raw mode is
  estate-scoped by the credential; assistant mode binds the assistant.
- **AGPL boundary.** The Flow app is proprietary glue; no Flow code copied.
- **Base URL is operator-set.** Validate `https` in production; allow `http`
  only behind an explicit dev flag.
- **Flow's tools are the point of raw mode.** If a change makes the facade
  ignore `tools`, Flow's agent silently loses its capabilities.
- **The facade rate-limits per caller.** WordPress defaults to 60 requests /
  60 s (`wp_mcp_ai_openai_rate_limit`); Laravel uses `throttle:openai`. A 429
  under a Flow retry storm is the limiter doing its job, not a provider outage.
- **Assistant streams hold a connection slot.** Laravel applies the same
  `SseConnectionRegistry` cap as `/chat/stream`; a 429 `sse_connection_limit`
  means close an existing stream, not reconnect harder.
- **Audit rows carry no content.** One row per dispatched request records ids,
  mode, model, status and token counts only — never the conversation and never
  the credential.

## 7. Validation and automation boundary

Flow and the bench harness solve different problems; do not run one inside the
other.

- **Flow is runtime.** It runs inside a site and reacts to documents,
  schedules, approvals and agent turns. It cannot create a bench, seed a site,
  run migrations or launch Playwright.
- **The harness is test-time.** A containerised bench + fixture + acceptance
  suite proves the provider contract (`/v1/models`, `/v1/chat/completions`,
  streaming usage, tool-call deltas) and the tool/MCP surface. Keep it in CI or
  a CLI; see `frappe-bench-validation` for the generic bench recipes.
- **The seam is the contract, not the code.** Flow calls the host's
  OpenAI-compatible endpoint; the harness calls the same endpoint with the same
  models and tools. If the harness passes, Flow's provider path is what was
  tested.
- **Business automation that needs a turn** belongs in a Flow action that POSTs
  to the host's chat endpoint (provider/model from Flow, credential from site
  config). Keep the model/tool loop on the host.
- **Operational checks** may call an authenticated health probe the harness
  already proves. That is monitoring; it is not a substitute for the harness.

## 8. References

- [Proposal 190 — Frappe Flow provider](../../../docs/project/proposals/190-frappe-flow-provider-proposal.md)
- [Proposal 190 — Implementation plan](../../../docs/project/proposals/190-frappe-flow-provider-implementation-plan.md)
- [Frappe MCP runbook](../../../docs/features/integrations/frappe-mcp-connect.md)
- LiteLLM custom-provider docs: `https://docs.litellm.ai/docs/providers/custom_llm_server`
