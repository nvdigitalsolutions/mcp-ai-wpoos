# Proposal 190 — Implementation Plan (Frappe Flow provider)

**Date:** 2026-12-05  
**Status:** ✅ F0–F5 shipped.  
**Implements:** [Proposal 190 — Frappe Flow provider](./190-frappe-flow-provider-proposal.md)
**Companions:** [Proposal 189 plan](./189-frappe-product-suite-integration-plan.md) · [Frappe MCP runbook](../../features/integrations/frappe-mcp-connect.md)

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

## 3. F2 — Frappe Flow integration

**Status (2026-12-05): F2a shipped; F2b is configuration + verification.**
Flow 0.1.28 is installed on the 8080 production bench
(`http://localhost:8080/flow/`, `apps/frappe/flow/harness`, litellm 1.103.2).
That build registers a provider through its **Custom provider** form
(`custom_openai` + `base_url`), not through `litellm.custom_provider_map`, so
F2b no longer needs a Frappe app: the integration is a `Flow Provider` row,
`Flow Model` rows, and `scripts/verify_facade.py` proving the estate first.
F2a's LiteLLM package remains for older Flow builds and non-Frappe clients.

### 3.1 Layout (`examples/nvoos-frappe-flow/`)

```text
nvoos-frappe-flow/
├── README.md              # Flow 0.1.28 custom-provider recipe + provider package
├── pyproject.toml
├── nvoos_flow/
│   ├── __init__.py        # __version__
│   ├── compat.py          # idempotent litellm registration (F2a path)
│   ├── provider.py        # NvoosLLM(CustomLLM)
│   └── utils.py           # base_url/credential resolution, selector helpers
├── scripts/
│   └── verify_facade.py   # stdlib verifier: models, 404, completion, stream
└── tests/
    ├── conftest.py        # stub facade (http.server)
    ├── test_provider.py   # completion/tool-call/streaming/registration
    └── test_verify_facade.py # pass, skip, fail, --json, key file
```

### 3.2 Provider handler

- `NvoosLLM.completion(model, messages, api_key, api_base, tools=None,
  timeout=60, optional_params=None, **kwargs)`:
  - Strip `nvoos/` → the selector (`<provider>/<model>` raw, or
    `assistant/<id>`).
  - POST `<api_base>/chat/completions` with `model=<selector>`, `messages`,
    `tools`/`tool_choice` (forwarded in raw mode), `stream=false`.
  - Return `litellm.ModelResponse(id, created, model, choices, usage)`;
    preserve `choices[0].message.tool_calls`; map HTTP errors to
    `litellm.exceptions.APIError(status_code, message, llm_provider, model)`.
- `streaming(...)`: `httpx.Client.stream`, parse `data:` frames into
  `ModelResponseStream` (`StreamingChoices` + `Delta`), stop on `[DONE]`.
- `acompletion` is inherited from `CustomLLM`; the sync path is the contract.
- Timeout comes from LiteLLM kwargs; never hard-code.

### 3.3 Flow 0.1.28 contract (verified on the 8080 bench)

- **Registration is a row, not a hook.** `frappe.flow.api.setup.connect(
  provider="custom_openai", api_key=…, base_url=…)` probes
  `GET {base_url}/models` with `Authorization: Bearer …` (10 s timeout) and
  saves a `Flow Provider` (`enabled=1`, key, base URL). A 401/403 is reported
  as a rejected key; a transport failure as unreachable.
- **Model ids compose.** `FlowModel._apply_provider()` prefixes the linked
  provider, so entering `nvoos/openai/gpt-4.1` under `custom_openai` stores
  `custom_openai/nvoos/openai/gpt-4.1`; `MODEL_ID_PATTERN` requires a lowercase
  first segment and allows slashes after it.
- **The call body is our selector.** `model_config()` returns the stored id,
  the provider key and the base URL; LiteLLM strips `custom_openai/` and POSTs
  `{base}/chat/completions` with `"model": "nvoos/openai/gpt-4.1"`.
- **Test connection** runs a 1-token completion with a 15 s timeout, so an
  estate with no provider key reports the facade's `missing_api_key` rather
  than a generic failure.

F2a's `compat.register_provider()` remains for Flow builds that resolve
providers through `litellm.custom_provider_map` and for non-Frappe clients.

### 3.4 F2 exit gate

```bash
# 1. Prove the estate (works without Flow; exit 1 on a real failure)
python3 scripts/verify_facade.py --base-url https://site.example \
  --api-key-file /tmp/nvoos.token --json

# 2. In Flow (http://localhost:8080/flow/): Connect → Custom provider,
#    base URL = .../openai/v1, key = the credential above.
#    Settings → Models → Add: provider custom_openai, model nvoos/openai/gpt-4.1.
#    "Test connection" must pass.
```

The verifier passes when `/models` lists a model, an unknown provider returns
`404 model_not_found`, a completion returns content or `tool_calls`, and a
streamed turn ends with `[DONE]`. An estate with no provider key is a **skip**
with the facade's `missing_api_key`, not a failure.

Then send a prompt in Flow and confirm content, one tool round-trip (Flow
executes the tool), and a streamed turn that ends with a usage total.

### 3.5 Path A check (the recommended path)

This is the path Flow 0.1.28 actually ships: a `Flow Provider`
`custom_openai` + `base_url` and a `Flow Model`
`custom_openai/<provider>/<model>`. The F2a `nvoos` LiteLLM provider is
Path B, for builds that expose `litellm.custom_provider_map`.

Both paths must produce identical content for the same prompt (modulo model
sampling).

---

## 4. F3 — Assistant mode (`nvoos/assistant/<id>`) — ✅ shipped

**One dispatcher, two hosts.** The shared path is
`OpenAiAssistantDispatcher` in `lib/core`; each host supplies the orchestrator
and an estate-scoped directory.

| Layer | Symbol | Role |
|---|---|---|
| `lib/core` | `Domain/Contract/AssistantDirectoryInterface` | `assistantConfig(int): ?array` and `assistantModels(): list<array{id,name,created}>` — the two reads the facade needs |
| `lib/core` | `Application/OpenAi/OpenAiAssistantDispatcher` | Validates the selector and binding, calls `ChatOrchestrator::handleChat()`, presents the answer as a `chat.completion`, and streams it |
| WordPress | `Nvoos\WordPress\Adapter\AssistantDirectory` | Reads `WP_MCP_AI_Assistant_CPT::get_assistant_configuration()` and published `mcp_ai_assistant` posts |
| Laravel | `App\Services\LaravelAssistantDirectory` | Reads the estate-scoped `assistants` table (`Assistant::toRecord()`) |

**Binding.** An assistant credential proves one assistant:

- WordPress: `auth_context['assistant_id']` from the assistant credential.
- Laravel: the Sanctum token name `oos-assistant-<id>` (the convention
  `EstateCredentials` already reads).

A mismatch answers `403 assistant_mismatch`; an id that does not resolve in
the caller's estate answers `404 assistant_not_found`. An unbound credential
(cookie session, application password, plain personal token) is scoped by the
host's estate rules instead.

**Tools.** `tools` and `tool_choice` are ignored — the orchestrator replaces
them with the assistant's configured definitions. When the caller sent tools
anyway, the response carries `X-NV-oOS-Tools-Ignored: true` and
`nvoos.tools_ignored: true`. A resident `tool_calls` on the final turn (the
loop hit its iteration cap) is removed and `finish_reason` becomes `stop`:
NV oOS tools are the estate's, never the caller's to execute.

**Streaming.** Assistant mode is buffered internally — the answer exists only
after the assistant's tools have run. The stream opens with the role frame,
runs the loop, then emits content, finish reason, usage (when requested) and
`[DONE]`. NV oOS `status`/`tool_execution` events never enter the OpenAI
stream.

**`/models`.** Assistant rows (`nvoos/assistant/<id>`, `owned_by: nvoos`) are
listed alongside raw models on both hosts, so every advertised selector is
dispatchable.

**Flow selector.** A Flow Model of `custom_openai/nvoos/assistant/<id>`
arrives at the facade as `nvoos/assistant/<id>` after LiteLLM strips its
provider prefix. The bare `assistant/<id>` form also parses, so an operator can
shorten the stored id.

**Tests.** `lib/core` unit (binding, presentation, stream, exceptions), the
WordPress REST suite (dispatch, 403, 404, `/models`), and the Laravel feature
suite (dispatch, binding via a real Sanctum token, cross-estate 404, stream).
A live Bench E2E (Flow Tool executes inside an assistant turn) remains an
operator step, not a code gate.

---

## 5. F4 — Embeddings and Flow Knowledge — ✅ shipped (code)

**Shape.** `POST /openai/v1/embeddings` on both hosts, one shared path in
`lib/core`:

| Layer | Symbol | Role |
|---|---|---|
| `lib/core` | `Application/OpenAi/OpenAiEmbeddingRequest` | Validates the selector and text inputs |
| `lib/core` | `Application/OpenAi/OpenAiEmbeddingDispatcher` | Calls the configured provider's `/embeddings` and returns the OpenAI list envelope |
| WordPress | `WP_MCP_AI_REST_OpenAI_Controller::embeddings()` | Route + auth + error envelope |
| Laravel | `OpenAiEmbeddingsController` | Route + budget + error envelope |

**Model ids.** `nvoos/embeddings/<provider>/<model>` is canonical;
`embeddings/<provider>/<model>` (after LiteLLM strips its prefix) and
`<provider>/<model>` also parse. A bare `<model>` uses `openai`, matching the
domain contract's own default.

**Input.** A string or a list of up to **96** non-empty strings (Flow's
`BATCH_SIZE`). Larger batches are refused with a clear `validation_failed`
400 rather than split, so one request cannot spend unbounded budget. Token
arrays are refused by name. `dimensions` (1–8192) is forwarded;
`encoding_format` accepts only `float`.

**Response.** The OpenAI list envelope with `object`, `data[]`
(`object`, `embedding`, `index`) and `usage.{prompt_tokens,total_tokens}`. The
`model` echoes the requested selector. A partial vector set is a 502, not a
short list.

**Providers.** Any provider with an OpenAI-compatible `/embeddings` endpoint
and a configured key/base URL. `gemini` and `anthropic`/`claude` are refused
by name (`unsupported_provider`, 400) because their wire shape differs. A
missing key or base URL is `provider_not_configured` (503). Upstream 429 maps
to `rate_limited`; other failures map to `upstream_error` (502) with the body
truncated to 300 characters.

**Flow wiring (operator step).** Point Flow Knowledge at the facade's
embeddings model (`nvoos/embeddings/openai/text-embedding-3-small` with the
same provider/base URL as chat), run the dimension probe, ingest one document
and query it. The HTTP contract is covered by tests on both hosts; the Flow
Knowledge configuration is verified against the target Flow build, because
`litellm.embedding()` routing differs between builds.

---

## 6. F5 — Hardening and documentation — ✅ shipped

| Control | WordPress | Laravel |
|---|---|---|
| Rate limit | Per-user `openai:` window (default 60/60s), filter `wp_mcp_ai_openai_rate_limit` | `throttle:openai` on the route group |
| Budget | Assistant turns use the orchestrator's turn budget; raw calls use the estate cost guards | `BudgetGuard` before every dispatch (429/503) |
| Stream cap | Host SSE limits | `SseConnectionRegistry`: 429 `sse_connection_limit` + `Retry-After` on both modes |
| Audit | `wp_mcp_ai_openai_audit` action + recent-activity log | `openai.request` activity rows |
| Redaction | `OpenAiError` masks `sk-…`, `AIza…`, `cred_…`, `Bearer …` in error prose | Same shared code |

- **Audit** rows carry a request id, mode, model, status, assistant id and
  token counts — never message content and never a credential. One row per
  dispatched request; validation refusals before dispatch are not audited
  because they spend nothing.
- **Redaction** lives in `OpenAiError::fromError()`, so every host and both
  dispatch paths share one rule. Only known credential prefixes are matched;
  ordinary error prose is left intact.
- **Load.** The feature suite proves the cap refuses a refused acquire with
  429; a live N-concurrent load test remains an operator step against a real
  deployment, because PHP-FPM concurrency is not observable from the suite.
- **Docs:** [`docs/features/integrations/frappe-flow-provider.md`](../../features/integrations/frappe-flow-provider.md) —
  base URLs, the two Flow paths, model naming, tool semantics, hardening,
  troubleshooting and verification curls.

---

## 7. Test matrix

| Layer | Test | F0 | F1 | F2 | F3 | F4 |
|---|---|---|---|---|---|---|
| `lib/core` | OpenAI request/response/error/catalogue/SSE + raw dispatch | ✅ | ✅ | | ✅ | ✅ |
| `lib/core` | Assistant dispatch: binding, tool stripping, streamed presentation | | | | ✅ | ✅ |
| `lib/core` | Provider tool matrix (OpenAI-compatible/**DeepSeek**, Anthropic, Gemini) | ✅ | ✅ | | | |
| Shared | JSON conformance vectors | ✅ | ✅ | | ✅ | ✅ |
| `WordPress` | REST facade: models, raw chat, `tool_calls` round trip, errors | ✅ | | | ✅ (assistant) | ✅ |
| `WordPress` | REST facade: `/embeddings` envelope and the 96-input cap | | | | | ✅ |
| Laravel | Feature suite: estate, budget, stream, tool round trip | | ✅ | | ✅ (assistant) | ✅ |
| Laravel | Feature suite: `/embeddings` envelope and the 96-input cap | | | | | ✅ |
| Frappe | Provider mapping + seeding (pytest) | | | ✅ | | |
| Bench | Flow E2E: raw model, a Flow Tool executes | | | ✅ | | |
| Bench | Flow E2E: assistant model, `tools` ignored with the header | | | | ✅ | |
| Security | 401/404, cross-estate, body caps, SSE cap | ✅ | ✅ | | ✅ | ✅ |
| Security | Rate limit, audit row without content, credential redaction | | | | | ✅ |

The shared row is normative, not illustrative:
[`docs/contracts/openai-chat-completions.md`](../../contracts/openai-chat-completions.md)
defines the contract, and
`lib/core/tests/fixtures/openai/chat-contract-cases.json` (version 1.0.1) is its
machine-readable form. `OpenAiContractVectorsTest` runs those vectors; the
WordPress and Laravel suites reuse the same fixtures. A live deployment is
checked with `bin/openai-contract-smoke.mjs` before Flow is pointed at it.

## 8. Rollout order and PR slicing

1. **F0a** — `lib/core` mapping + raw dispatcher + vectors (no host changes).
2. **F0b** — WordPress raw facade + `tool_calls` round-trip tests.
3. **F1a** — Laravel raw facade + token/estate tests.
4. **F1b** — shared SSE encoder + raw streaming + `AnthropicClient::stream`
   tool-call fix + provider fixtures.
5. **F2a** — Frappe app provider handler + raw-model seed + pytest.
6. **F2b** — Flow Tool E2E + `nvoos-flow verify` (bench 8090).
7. **F3** — assistant mode (`nvoos/assistant/<id>`) on both hosts. ✅
8. **F4** — embeddings + Knowledge. ✅ (code; Flow Knowledge wiring is an operator step)
9. **F5** — hardening + docs. ✅

Each slice is its own PR against `alpha-working`, validated locally before CI.

### Status (2026-12-05)

| Slice | PR | State |
|---|---|---|
| F0a / F0b | #8739 / #8741 | merged |
| F1a / F1b | #8742 / #8743, #8745 | merged |
| F2a / F2b | #8746 / #8747 | merged |
| F3 | this slice | implemented; assistant mode, both hosts |
| F4 | this slice | implemented; `/embeddings` on both hosts |
| F5 | this slice | implemented; rate limit, stream cap, audit, redaction, runbook |
