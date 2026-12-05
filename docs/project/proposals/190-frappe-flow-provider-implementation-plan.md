# Proposal 190 — Implementation Plan (Frappe Flow provider)

**Date:** 2026-12-05
**Status:** 🚧 Planned — F0 is the first slice.
**Implements:** [Proposal 190 — Frappe Flow provider](./190-frappe-flow-provider-proposal.md)
**Companions:** [Proposal 189 plan](./189-frappe-product-suite-integration-plan.md) · [Frappe MCP runbook](../frappe-mcp-connect.md)

---

## 0. Ground rules

1. **One shared mapping.** Request parsing, response envelopes, the model
   catalogue and the SSE encoder live in `lib/core`. Host controllers are thin.
2. **Conformance vectors.** The same JSON fixtures drive WordPress, Laravel and
   the Frappe app tests. A drift in one host fails the shared fixture.
3. **Assistant mode first.** Tools owned by Flow are F3; F0–F2 must not pretend
   to support them.
4. **No Flow fork.** The app imports Flow/LiteLLM public APIs only.
5. **Gates before PR.** `lib/core` PHPUnit + PHPStan, WP PHPUnit, Laravel
   adapter PHPUnit, PHPCS on both rulesets, and the tool-readiness audit when a
   tool row changes (it should not in F0–F5).

---

## 1. F0 — Shared mapping + WordPress raw-mode facade

**Raw mode is the primary mode.** Flow keeps its tools: the facade forwards
`tools` to the provider and returns the provider's `tool_calls` for Flow to
execute. Assistant mode (`nvoos/assistant/<id>`) moves to F3.

### 1.1 `lib/core` (MIT, PSR-12)

| File | Responsibility |
|---|---|
| `src/Application/OpenAi/OpenAiChatRequest.php` | Parse and validate the OpenAI body; normalise `messages`, `tools`, `stream`, `usage` flag; dispatch `model` to raw or assistant mode; reject unknown/oversized fields with a typed error. |
| `src/Application/OpenAi/OpenAiRawDispatcher.php` | Parse `nvoos/<provider>/<model>`, authorise it against the estate catalogue, and call `ProviderRouter::chat()` with `options['provider','model','tools','tool_choice',…]`. |
| `src/Application/OpenAi/OpenAiChatResponse.php` | Build `chat.completion`; raw mode rewrites `model`, adds `id`/`created`/`system_fingerprint`, and preserves the provider's `tool_calls` and `usage`. |
| `src/Application/OpenAi/OpenAiModelCatalogue.php` | Turn raw models and assistants into `model` rows (`nvoos/<provider>/<model>`, `nvoos/assistant/<id>`), filtered by the caller. |
| `src/Application/OpenAi/OpenAiError.php` | OpenAI error envelope + status/type/code mapping from `WP_Error`/exceptions. |
| `src/Application/OpenAi/OpenAiSseEncoder.php` | `chat.completion.chunk` frames, tool-call deltas, usage-only chunk, `[DONE]`. |
| `tests/Unit/Application/OpenAi/*` | One test per class; golden JSON. |
| `tests/fixtures/openai/*.json` | Shared vectors: raw request with tools, `tool_calls` response, assistant response, stream frames, errors. |

Rules:
- `messages` roles are `system|user|assistant|tool`; a `tool` message without
  `tool_call_id` is a 400.
- Content may be a string or an array of text parts; non-text parts are
  rejected in F0 (vision is out of scope).
- `max_tokens` and `max_completion_tokens` are aliases; the lower wins.
- `model` forms: `nvoos/<provider>/<model>` (raw), `nvoos/assistant/<id>`
  (assistant, F3), and bare `<provider>/<model>` / `<id>` behind the
  `openai`/`custom_openai` path after LiteLLM strips its prefix.
- Raw mode forwards `tools` and `tool_choice` unchanged. An unknown or
  unconfigured provider, or a model outside the estate catalogue, is
  `model_not_found` (404).
- Raw mode passes the provider's `usage` through; when a provider omits it,
  return zeros plus `nvoos.usage_unavailable`.
- The provider matrix is pinned by tests: OpenAI-compatible clients (incl.
  **DeepSeek**) must return `tool_calls` unchanged; Anthropic and Gemini must
  normalize to the OpenAI shape.

### 1.2 WordPress REST

| File | Change |
|---|---|
| `includes/rest/class-wp-mcp-ai-rest-openai-controller.php` | New controller; registers `mcp-ai/v1/openai/v1/models` (GET) and `/chat/completions` (POST). |
| REST bootstrap (where the chat controller is registered) | Instantiate the controller with the main controller and the provider router. |
| `includes/rest/class-wp-mcp-ai-rest-authenticator.php` | Reuse; a valid assistant credential authorises both modes. |
| `tests/rest/test-openai-facade.php` | Models list; raw completion; `tool_calls` round trip; 401/404; usage; oversize body; unknown model. |

Implementation notes:
- Raw mode calls the shared dispatcher → `ProviderRouter::chat()`. Do not
  duplicate provider HTTP in the controller.
- Credential role: in raw mode the credential proves an authorised assistant
  on the site; the model must still resolve in the estate catalogue. In
  assistant mode (F3) the credential binds the assistant.
- The response is normalised by `OpenAiChatResponse`; provider-native
  responses (Anthropic/Gemini) are already OpenAI-shaped after the client
  normalize step.
- Permission callback: assistant credential **or** a logged-in user with the
  assistant's capability; never public.

### 1.3 F0 exit gate

```bash
# models
curl -s -H "Authorization: Bearer cred_<id>.<secret>" \
  https://<site>/wp-json/mcp-ai/v1/openai/v1/models | jq '.data[0].id'

# raw completion that must return a tool call
curl -s -H "Authorization: Bearer cred_<id>.<secret>" \
  -H "Content-Type: application/json" \
  -d '{"model":"nvoos/openai/gpt-4.1","messages":[{"role":"user","content":"What is the weather in Kingston?"}],"tools":[{"type":"function","function":{"name":"get_weather","description":"Current weather","parameters":{"type":"object","properties":{"city":{"type":"string"}},"required":["city"]}}}]}' \
  https://<site>/wp-json/mcp-ai/v1/openai/v1/chat/completions \
  | jq '.choices[0].message.tool_calls[0].function.name'   # get_weather

# unknown provider/model
curl -s -o /dev/null -w "%{http_code}\n" -H "Authorization: Bearer cred_<id>.<secret>" \
  -d '{"model":"nvoos/nope/x","messages":[{"role":"user","content":"ping"}]}' \
  https://<site>/wp-json/mcp-ai/v1/openai/v1/chat/completions   # 404
```

Plus: `lib/core` OpenAi unit tests, WP facade tests, PHPStan, PHPCS.

---

## 2. F1a — Laravel raw facade

### 2.1 Controllers and routes

| File | Change |
|---|---|
| `docker/laravel/app-skeleton/app/Http/Controllers/OpenAiChatCompletionsController.php` | New; validates the OpenAI body, resolves `<provider>/<model>` in the estate catalogue, runs `BudgetGuard`, then dispatches non-streaming. `stream=true` replays the assembled completion through `OpenAiSseEncoder` (F1a); live deltas are F1b. |
| `docker/laravel/app-skeleton/app/Http/Controllers/OpenAiModelsController.php` | Lists raw models from the estate router. Assistant rows wait for F3. |
| `docker/laravel/app-skeleton/routes/api.php` | `Route::middleware(['auth:sanctum,auth0', ResolveApiTenant::class])->prefix('openai/v1')->group(...)`; own `throttle:openai` limiter. |
| `lib/core/src/Application/OpenAi/OpenAiSseEncoder.php` | Shared encoder used by both hosts. |
| `docker/laravel/app-skeleton/tests/Feature/OpenAiFacadeTest.php` | Raw models/completion, tool round-trip, replay frames, 401/404, validation 400. |
| `lib/laravel-adapter/src/Adapter/ErrorFactory.php` | `validationFailed()` returns a `DomainErrorException` carrying code + field errors, so the OpenAI envelope maps it to 400 instead of 500. |

Rules:
- Raw mode is estate-scoped: `<provider>/<model>` must resolve in the estate
  catalogue; the model is the selector, the estate is the authority.
  Cross-estate or unknown → 404.
- Assistant mode (`nvoos/assistant/<id>`) is F3; the F1 controller does not
  accept it.
- `BudgetGuard` runs before dispatch; a refusal is an HTTP 429/503, never an
  error frame inside a 200 stream.
- Non-streaming drains the dispatcher into a response object (not by opening a
  stream).

### 2.2 F1b — Live streaming and tool calls

**Status (2026-12-05): complete.** Providers (#8743) return streamed tool
calls, usage and ids; both hosts now run `OpenAiLiveStreamer` over
`ProviderRouter::stream`, emitting content deltas live and the tool-call,
finish and usage frames from the assembled response. A provider failure after
the transport opens becomes one error frame plus `[DONE]`.

- Text deltas come from `ProviderRouter::stream(..., $onChunk)`.
- The OpenAI-compatible family (including **DeepSeek**) accumulates tool calls
  into the final response but only emits text through `onChunk`; the facade
  emits one synthesized `delta.tool_calls[]` chunk from the final response,
  then the finish and usage chunks.
- **Fix `AnthropicClient::stream`**: it collects `input_json_delta` but drops
  `tool_use` from the final response. Assemble id/name/input and return them as
  OpenAI `tool_calls`; add a regression test with a streamed tool call.
- **Verify Gemini's stream** exposes tool calls; if not, the same assembly fix
  applies. Pin the behaviour with a fixture.
- **Capture stream usage.** `OpenAiCompatibleClient::stream` must forward
  `options['stream_options']` and read `chunk.usage` from the final chunk;
  `AnthropicClient::stream` must capture `message_start`/`message_delta`
  `usage`; Gemini is verified. Return it in the final normalized response so
  the facade can emit a usage chunk for Flow's `include_usage`.
- `reasoning_content` is preserved non-streaming (DeepSeek returns the raw
  body); the stream parser ignores it. Document the loss; do not synthesize it.

### 2.3 F1 exit gate

- The F0 curl set passes against the Laravel base URL with a machine token.
- `stream: true` yields role/content frames, one `delta.tool_calls[]` frame, a
  finish frame, a usage frame when `include_usage` is set, and `[DONE]`.
- Cross-estate model → 404; budget exceeded → 429 with `Retry-After`.
- The shared JSON vector (`response-tool-calls.json`) produces the same
  `tool_calls` and usage on both hosts.

---

## 3. F2 — `nvoos_flow` Frappe app

**Status (2026-12-05): F2a shipped.** The provider package lives in
`examples/nvoos-frappe-flow/` and its six pytest cases run against real
LiteLLM plus a local facade stub. `frappe/flow` itself is a licensed product,
so F2b (the app shell, seeding and `bench nvoos-flow verify`) runs on a
customer bench with Flow installed.

### 3.1 Layout (`examples/nvoos-frappe-flow/`)

```
nvoos_flow/
├── __init__.py          # __version__
├── hooks.py             # before_request, after_migrate (optional), commands
├── compat.py            # provider_list stand-in (guarded, idempotent)
├── provider.py          # NvoosLLM(litellm.CustomLLM)
├── seed.py              # Flow Provider + Flow Model seeding
├── commands.py          # bench nvoos-flow seed|status|verify
├── utils.py             # base_url/credential resolution, logging
└── tests/
    ├── conftest.py      # stub facade (http.server) + fake site
    ├── test_provider.py # completion/streaming/async mapping, prefix strip
    └── test_seed.py     # idempotent seed, validation, disabled provider
```

### 3.2 Provider handler

- `NvoosLLM.completion(model, messages, api_key, api_base, tools=None,
  timeout=60, optional_params=None, **kwargs)`:
  - Strip `nvoos/` → the selector (`<provider>/<model>` raw, or
    `assistant/<id>`).
  - POST `<api_base>/chat/completions` with `model=<selector>`, `messages`,
    `tools`/`tool_choice` (forwarded in raw mode), `stream=false`.
  - Return `litellm.ModelResponse(**payload)`; preserve
    `choices[0].message.tool_calls`; map HTTP errors to
    `CustomLLMError(status_code, message)`.
- `streaming(...)`: open `httpx.stream`, parse `data:` frames, yield
  `GenericStreamingChunk` (`text`, `tool_use`, `finish_reason`, `is_finished`,
  `usage`), stop on `[DONE]`.
- Async mirrors.
- Timeout comes from LiteLLM kwargs; never hard-code.

### 3.3 Registration and seeding

- `hooks.py`:
  ```python
  before_request = ["nvoos_flow.compat.ensure_registered"]
  after_migrate = ["nvoos_flow.seed.after_migrate"]
  commands = ["nvoos_flow.commands"]
  ```
- `compat.ensure_registered()`:
  - `litellm.custom_provider_map` append (idempotent, by provider name).
  - `litellm.provider_list` append a `SimpleNamespace(value="nvoos")` when
    absent (Flow's validator reads `.value` only).
  - `try/except Exception` + `frappe.log_error`; never raise on app load.
- `seed.ensure_provider()`: call `compat.ensure_registered()` **first** (a
  bench command does not run `before_request`), then create `Flow Provider`
  `nvoos` with `base_url` and `api_key` from the site config; skip if exists
  and unchanged.
- `seed.ensure_models(models, assistants=None)`: one `Flow Model` per raw
  model, title `NV oOS — <provider>/<model>`, `provider=nvoos`,
  `model_id=<provider>/<model>` (Flow's `_apply_provider()` composes
  `nvoos/<provider>/<model>`), `enabled=1`; idempotent by title. Optional
  assistant models use `model_id=assistant/<id>`.
- Commands print a table of what was created/skipped.

### 3.4 F2 exit gate (bench 8090)

```bash
bench --site localhost nvoos-flow seed \
  --base-url http://nvoos-bridge-bench:8000/wp-json/mcp-ai/v1/openai/v1 \
  --credential cred_<id>.<secret> --model openai/gpt-4.1
bench --site localhost nvoos-flow verify
```

Then in Flow: create an agent with the seeded raw model and one simple Flow
Tool (e.g. a server-side `ping` tool), send a prompt that must use it, and
confirm (a) the tool executes inside Flow, (b) the `role: tool` result returns
in the second turn, (c) streamed text and a usage total, (d) the `nvoos`
provider passes validation in the Desk. Also run one turn with the built-in
knowledge tool attached.

### 3.5 Path A check (no Frappe code)

Repeat the same turn with a `Flow Provider` `custom_openai` + `base_url` and a
`Flow Model` `custom_openai/<provider>/<model>`. Both paths must produce
identical content for the same prompt (modulo model sampling).

---

## 4. F3 — Assistant mode (`nvoos/assistant/<id>`)

- Same facade, second dispatch: `nvoos/assistant/<id>` loads the assistant and
  calls the chat orchestrator (reuse `ChatOrchestrator` / the WordPress chat
  controller path) instead of raw `ProviderRouter`.
- Incoming `tools` are ignored; set `X-NV-oOS-Tools-Ignored: true` when the
  caller sent them, and document it in the setup guide.
- The credential binds the assistant: a mismatch is 403; an unknown or
  other-estate assistant is 404.
- Streaming maps the orchestrator's events to OpenAI chunks, including the
  assistant's tool calls if it executes its own tools (they are internal, not
  returned to Flow).
- Tests: the assistant's tool runs; `tools` are ignored with the header;
  403/404; budget and SSE guards.
- `nvoos-flow seed --assistant 42` creates the assistant model.

---

## 5. F4 — Embeddings and Flow Knowledge

- `POST /v1/embeddings` on both hosts, backed by
  `EmbeddingServiceInterface::embed()`.
- Model ids: `nvoos/embeddings/<provider>/<model>`; a bare model uses the
  estate default.
- Response: OpenAI list envelope, `usage.prompt_tokens` when available.
- Flow: create a `Flow Model` for the embedding model, set it in
  **Flow Knowledge Settings**, run the dimension probe, ingest one document,
  and query it.
- Batch cap 96 (Flow's `BATCH_SIZE`); reject larger batches with a clear 400
  or split them server-side — decide in F4 (prefer split, matching Flow).

---

## 6. F5 — Hardening and documentation

- Rate limiting: a dedicated `openai` limiter (burst + sustained) on Laravel;
  reuse the WP rate-limit headers.
- Budgets: assert 429/503 before streaming on both hosts; never mid-stream.
- Audit: one row per request (assistant id, request id, model, status,
  tokens) with no message content and no credential.
- Redaction: error bodies never echo the credential; upstream errors are
  truncated.
- Load: N concurrent streams at the SSE cap; verify the cap refuses the N+1
  with 429.
- Docs: `docs/frappe-flow-provider.md` — the two setup paths, model naming,
  tool semantics, troubleshooting table (401/403/404/429, `model_not_found`,
  "provider not known").
- Update the 189 plan and the proposals index.

---

## 7. Test matrix

| Layer | Test | F0 | F1 | F2 | F3 | F4 |
|---|---|---|---|---|---|---|
| `lib/core` | OpenAI request/response/error/catalogue/SSE + raw dispatch | ✅ | ✅ | | ✅ | ✅ |
| `lib/core` | Provider tool matrix (OpenAI-compatible/**DeepSeek**, Anthropic, Gemini) | ✅ | ✅ | | | |
| Shared | JSON conformance vectors | ✅ | ✅ | | ✅ | ✅ |
| WordPress | REST facade: models, raw chat, `tool_calls` round trip, errors | ✅ | | | ✅ (assistant) | ✅ |
| Laravel | Feature suite: estate, budget, stream, tool round trip | | ✅ | | ✅ (assistant) | ✅ |
| Frappe | Provider mapping + seeding (pytest) | | | ✅ | | |
| Bench | Flow E2E: raw model, a Flow Tool executes | | | ✅ | | |
| Bench | Flow E2E: assistant model, `tools` ignored with the header | | | | ✅ | |
| Security | 401/404, cross-estate, body caps, SSE cap | ✅ | ✅ | | ✅ | ✅ |

## 8. Rollout order and PR slicing

1. **F0a** — `lib/core` mapping + raw dispatcher + vectors (no host changes).
2. **F0b** — WordPress raw facade + `tool_calls` round-trip tests.
3. **F1a** — Laravel raw facade + token/estate tests.
4. **F1b** — shared SSE encoder + raw streaming + `AnthropicClient::stream`
   tool-call fix + provider fixtures.
5. **F2a** — Frappe app provider handler + raw-model seed + pytest.
6. **F2b** — Flow Tool E2E + `nvoos-flow verify` (bench 8090).
7. **F3** — assistant mode (`nvoos/assistant/<id>`) on both hosts.
8. **F4** — embeddings + Knowledge.
9. **F5** — hardening + docs.

Each slice is its own PR against `alpha-working`, validated locally before CI.
