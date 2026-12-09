# Application / OpenAi

## Purpose

The OpenAI-compatible facade shared by the WordPress and Laravel hosts. It
translates an inbound `chat.completion` request into an estate-scoped provider
call, then normalises the provider's answer (text, `tool_calls`, `usage`,
finish reason) back into the OpenAI envelope. It also forwards embeddings
batches to an OpenAI-compatible `/embeddings` endpoint and returns the list
envelope. Both the non-streaming body and the Server-Sent Events frames come
from this folder, so a client sees identical shapes whichever host answers.

Raw mode is the primary contract: the caller owns the tool loop, the facade
forwards `tools` and `tool_choice`, and the provider's `tool_calls` come back
untouched. Assistant mode (`nvoos/assistant/<id>`) runs NV oOS's own agentic
loop through `ChatOrchestrator`: incoming `tools` are ignored, the assistant's
tool calls are internal, and only its final answer is returned.

This folder performs translation and validation only: no HTTP, no auth, no
platform code, and no direct provider clients. The host adapter supplies the
`ProviderRouter`, the `ChatOrchestrator`, the assistant directory, and the
error factory.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `Application/Provider`, `Domain/Contract`, `Domain/Error` |
| **License** | MIT |

## Public Surface

| Symbol | File | Role |
|---|---|---|
| `OpenAiChatRequest::fromArray()` | `OpenAiChatRequest.php` | Validates the OpenAI body and returns a typed request, or the host's error object |
| `OpenAiChatRequest::MODE_RAW`, `MODE_ASSISTANT` | `OpenAiChatRequest.php` | Mode discriminators set from the model selector |
| `OpenAiRawDispatcher::dispatch()` | `OpenAiRawDispatcher.php` | Resolves the provider, checks the catalogue, calls `ProviderRouter::chat()` |
| `OpenAiAssistantDispatcher::validate()` / `dispatch()` / `stream()` | `OpenAiAssistantDispatcher.php` | Enforces the credential binding, runs `ChatOrchestrator::handleChat()`, presents the answer as a `chat.completion` |
| `OpenAiAssistantDispatcher::toolsWereSent()` | `OpenAiAssistantDispatcher.php` | Hosts use it to set `X-NV-oOS-Tools-Ignored` when assistant mode discards caller tools |
| `OpenAiEmbeddingRequest::fromArray()` | `OpenAiEmbeddingRequest.php` | Validates the embeddings body: selector, text inputs, the 96-input cap, `dimensions`, `encoding_format` |
| `OpenAiEmbeddingDispatcher::dispatch()` | `OpenAiEmbeddingDispatcher.php` | Calls the configured provider's `/embeddings` and returns the OpenAI list envelope |
| `OpenAiChatResponse::fromProviderResponse()` | `OpenAiChatResponse.php` | Builds the `chat.completion` body, including tool-call and usage normalisation |
| `OpenAiModelCatalogue::toArray()` | `OpenAiModelCatalogue.php` | Builds the `/models` list from router models plus exposed assistants |
| `OpenAiError::fromError()` | `OpenAiError.php` | Maps a host error to the OpenAI error envelope, HTTP status, and `Retry-After` |
| `OpenAiSseEncoder::encode()`, `chunk()`, `framesFromResponse()`, `done()` | `OpenAiSseEncoder.php` | Emits `chat.completion.chunk` frames and `[DONE]` |

Model selectors: `nvoos/<provider>/<model>` for raw mode;
`nvoos/assistant/<id>`, `nvoos/<id>`, or a bare `<id>` for assistant mode. The
bare form is only read as an assistant id when no provider segment matches, so
raw selectors can never be shadowed. Embeddings use
`nvoos/embeddings/<provider>/<model>`; `embeddings/<provider>/<model>`,
`<provider>/<model>` and a bare model (default provider `openai`) also parse.

The constructor of `OpenAiRawDispatcher` takes an optional
`ModelRoutingCatalogueInterface`. When present, `serves()` is authoritative:
`false` rejects the selector as `model_not_found`, `null` defers to the router.

## Inputs / Outputs / Neighbors

- **Reads from:** the decoded request body (`array<string, mixed>`), the
  injected `ProviderRouter` (providers, models, `chat()`, `stream()`), the
  `ChatOrchestrator` and assistant directory for assistant mode, and the
  optional estate catalogue.
- **Writes to:** nothing directly; it returns envelopes and frames for the host
  transport to send.
- **Upstream callers:** the WordPress REST controller
  (`includes/rest/class-wp-mcp-ai-rest-openai-controller.php`) and the Laravel
  `OpenAiChatCompletionsController` / `OpenAiModelsController`.
- **Downstream collaborators:** `Application/Provider/ProviderRouter`,
  `Application/Chat/ChatOrchestrator`,
  `Domain/Contract/ErrorFactoryInterface`,
  `Domain/Contract/ModelRoutingCatalogueInterface`,
  `Domain/Contract/AssistantDirectoryInterface`, and the provider clients in
  `Infrastructure/Provider/`.
- **Events fired:** none; the host owns logging and dispatch.

## Conventions

- Every request is validated before any provider I/O. Invalid input throws
  `OpenAiRequestException` internally; `fromArray()` catches it and returns the
  host's error object so the host controls the HTTP shape.
- Rejected up front: non-text content parts, `n > 1`, duplicate tool names, a
  `tool_choice` naming an absent tool, malformed selectors, and an empty
  message list.
- `max_tokens` and `max_completion_tokens` both map to the provider's token
  budget; when both are present the lower value wins.
- Usage is never invented. A provider response without usage returns zeros plus
  `nvoos.usage_unavailable`, so callers can tell "free" from "unknown".
- Tool calls are normalised to the OpenAI shape (string `arguments`, stable
  `index`/`id`), including providers that return structured arguments.
- Finish reasons are mapped onto `stop`, `length`, `tool_calls`,
  `content_filter`; any other value becomes `stop`, so the response always stays
  inside the OpenAI enum. A response with tool calls and a `stop` finish reason
  is corrected to `tool_calls`.
- Every choice carries `logprobs` (null unless the provider supplied it), because
  the OpenAI OpenAPI response schema marks the field required.
- SSE ordering is fixed: role frame → content frame (when present) → one
  aggregated `tool_calls` delta frame → finish reason → usage chunk (only when
  `stream_options.include_usage` is set) → `[DONE]`. An empty delta serialises
  as `{}`, never `[]`.
- Assistant mode is presented, not forwarded: the final provider response is
  normalised and any residual `tool_calls` are removed (`finish_reason`
  `tool_calls` becomes `stop`), because the assistant's tools belong to the
  estate and are never the caller's to execute. Streaming for assistant mode
  opens with the role frame, runs the buffered loop, then emits content, finish
  and usage — NV oOS progress events never enter the OpenAI stream.
- Embeddings accept text only: a string or up to 96 non-empty strings. Token
  arrays and non-float `encoding_format` are refused by name. A provider that
  returns fewer vectors than inputs is a 502, never a short list. Providers
  whose endpoint is not the OpenAI `/embeddings` shape (Gemini, Anthropic) are
  refused as `unsupported_provider`.
- No framework code, no globals, and no direct HTTP calls.

## Tests

```bash
cd lib/core
php -d memory_limit=1G vendor/bin/phpunit --no-configuration \
  --bootstrap tests/bootstrap.php tests/Unit/Application/OpenAi
```

The suite covers request validation and mode selection, raw dispatch and
catalogue refusal, assistant binding and orchestration, embedding parsing and
dispatch, response normalisation (text, tool calls, usage fallback, finish
reasons), the `/models` envelope, error mapping and `Retry-After`, and every
SSE frame. Request/response fixtures live in `tests/fixtures/openai/` and are
shared vectors for the WordPress and Laravel parity suites.

`tests/fixtures/openai/chat-contract-cases.json` is the normative contract
vector file (`contract_version` 1.0.1) and
`tests/Unit/Application/OpenAi/OpenAiContractVectorsTest.php` is the PHPUnit
runner for it. The vectors assert message shapes, never model output:
completion envelopes, raw/assistant selectors, rejections, error mapping and
the SSE frame order. The written contract is
[`docs/contracts/openai-chat-completions.md`](../../../../../docs/contracts/openai-chat-completions.md).

To prove a live deployment before pointing Flow at it:

```bash
OPENAI_FACADE_BASE_URL=https://example.test/wp-json/mcp-ai/v1/openai/v1 \
OPENAI_FACADE_TOKEN=cred_xxx.secret \
node bin/openai-contract-smoke.mjs
```

`bin/openai-contract-smoke.mjs` needs Node 20+ and no packages. It checks
`/models`, auth rejection, text and tool-call completions, streamed frame order
and the `[DONE]` terminator, a structured unknown-model error (400 from the
provider or 404 from the catalogue), and credential redaction. Set
`OPENAI_FACADE_TENANT` for a Laravel token that belongs to more than one estate.

## Also Load

- [`../Provider/README.md`](../Provider/README.md) — the router and provider
  clients this facade calls.
- [`../../Domain/Contract/README.md`](../../Domain/Contract/README.md) — the
  error factory and routing-catalogue ports.
- [`../../Infrastructure/Provider/README.md`](../../Infrastructure/Provider/README.md) —
  the clients behind the router, including the OpenAI-compatible family.
- [`../../../../../.context/conventions.md`](../../../../../.context/conventions.md) —
  naming and style.
- `docs/project/proposals/190-frappe-flow-provider-implementation-plan.md` —
  F0/F1 scope and acceptance criteria.

## See Also

- Proposal: `docs/project/proposals/190-frappe-flow-provider.md`
- WordPress controller: `includes/rest/class-wp-mcp-ai-rest-openai-controller.php`
- Laravel controllers: `docker/laravel/app-skeleton/app/Http/Controllers/`
- OpenAPI compatibility note: `docs/rest-api.md` (OpenAI facade section)
