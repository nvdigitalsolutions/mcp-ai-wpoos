# NV oOS as an OpenAI provider for Frappe Flow

**Status:** F0–F4 shipped (Proposal 190). F5 hardening is in this slice.
**Audience:** an operator wiring a Frappe Flow installation to an NV oOS
estate, and the developer debugging that wiring.

The estate exposes an OpenAI-compatible facade on both hosts. Flow (or any
OpenAI SDK / LiteLLM client) sends `chat/completions` and `embeddings` to it;
NV oOS routes the call to the estate's configured providers.

---

## 1. Base URLs

OpenAI clients append `/chat/completions` and `/embeddings` to the base URL.

| Host | `base_url` |
|---|---|
| WordPress | `https://<site>/wp-json/mcp-ai/v1/openai/v1` |
| Laravel | `https://<site>/api/v1/openai/v1` |

Endpoints:

| Method | Path | Purpose |
|---|---|---|
| `GET` | `/models` | Raw models plus the estate's published assistants |
| `POST` | `/chat/completions` | Raw or assistant chat, buffered or streamed |
| `POST` | `/embeddings` | Provider-backed vectors, up to 96 texts |

Authentication is the same as the estate's `/chat` surface:

- **WordPress** — an assistant credential (`cred_<id>.<secret>`) in
  `Authorization: Bearer`, an application password, or a logged-in nonce
  request. Guest tokens are refused: the facade spends provider budget.
- **Laravel** — a Sanctum token. A token named `oos-assistant-<id>` is *bound*
  to that assistant; any other token is estate-scoped but unbound.

---

## 2. Model naming

| Model id | Mode | Who runs tools |
|---|---|---|
| `nvoos/<provider>/<model>` | Raw | The caller (Flow) — `tools` forwarded, `tool_calls` returned |
| `nvoos/assistant/<id>` | Assistant | NV oOS — the assistant's configured tools |
| `nvoos/embeddings/<provider>/<model>` | Embeddings | Nobody — text in, vectors out |

The short forms parse too: `assistant/<id>`, `<provider>/<model>`,
`embeddings/<provider>/<model>`, and a bare embedding model (which defaults to
`openai`). They are what a LiteLLM client sends after stripping its own
provider prefix.

**Raw mode is the Flow default.** Flow's Flow Tools and its built-in knowledge
search only work when the provider returns `tool_calls`. Never strip or ignore
`tools` in raw mode.

**Assistant mode is opt-in.** The caller selects one of the estate's
assistants and NV oOS owns the whole agentic loop: the assistant's provider,
model, system prompt and tools apply, and the assistant's tool calls are
internal — they never appear in the response. A `tools` array sent by the
caller is ignored, and the response carries `X-NV-oOS-Tools-Ignored: true` so
the caller can see why its tools did not run.

**Credential binding.** An assistant credential may only act as the assistant
it was issued for: a mismatch is `403 assistant_mismatch`; an id outside the
caller's estate is `404 assistant_not_found`.

---

## 3. Path A — Flow's "Custom provider" (recommended)

This is the path a stock Flow 0.1.28 build ships: a `Flow Provider` row plus a
`Flow Model` row, no Frappe code.

1. **Create the provider.** In the Flow desk, add a `Flow Provider`:
   - `provider`: `custom_openai` (a name that cannot collide with the real
     `openai` tile)
   - `api_key`: the estate credential
   - `base_url`: the facade base URL from §1

   Flow's **Test connection** calls `GET {base_url}/models` with the bearer
   token. A 401/403 means the credential is wrong; `missing_api_key` means the
   *estate* has no provider key configured — the facade is healthy.

2. **Create a model.** Add a `Flow Model` linked to that provider and enter
   the NV oOS selector, e.g. `nvoos/openai/gpt-4.1` or
   `nvoos/assistant/42`. Flow stores it as
   `custom_openai/nvoos/openai/gpt-4.1`; at call time LiteLLM strips
   `custom_openai/` and sends `{"model":"nvoos/openai/gpt-4.1"}` to the facade.
   The first segment must be lowercase — Flow rejects `NVOOS/...`.

3. **Enable it** and select it for the agent. Flow keeps its tools in raw mode.

**Assistant models** use the same shape:
`custom_openai/nvoos/assistant/<id>`. Point a *different* `Flow Model` at each
assistant you want to expose.

**Embeddings** use `custom_openai/nvoos/embeddings/openai/text-embedding-3-small`
if Flow's knowledge settings accept a prefixed model id. If the target Flow
build calls `litellm.embedding()` with the stored id, set the provider/base URL
explicitly in the knowledge settings; routing differs between builds, so verify
with one ingest before indexing a corpus.

---

## 4. Path B — first-class `nvoos` provider (self-hosted Flow)

`examples/nvoos-frappe-flow/` is a proprietary LiteLLM provider package for
Flow builds that expose `litellm.custom_provider_map`. It registers a `nvoos`
custom handler, appends a stand-in to `litellm.provider_list` (so
`FlowProvider` validation accepts it), and implements `completion` /
`streaming` over `httpx`.

Use Path B when you control the bench and want `nvoos/<provider>/<model>` to
appear as a first-class tile. Both paths must produce the same content for the
same prompt (modulo sampling).

A `bench` command has no `before_request`, so call the registration function
explicitly before inserting the provider/model docs. Never fork Flow
(AGPL-3.0): import it and LiteLLM at runtime.

---

## 5. Tool semantics

- **Raw mode** forwards `tools` and `tool_choice` unchanged, and returns the
  provider's `tool_calls` (non-streamed) or a single aggregated
  `delta.tool_calls[]` frame (streamed).
- **Assistant mode** ignores the caller's `tools`; the assistant's own tools
  run server-side, their results feed the next provider turn, and only the
  final answer is framed. A residual tool call from an iteration-capped turn is
  removed and `finish_reason` becomes `stop`.
- `finish_reason` maps to `stop`, `length`, `tool_calls`, `content_filter`.
- Usage is never invented: a provider that omits it yields zeros plus
  `nvoos.usage_unavailable`.

---

## 6. Embeddings

- Input: a string or a list of up to **96** non-empty strings (Flow's own
  batch size). Larger batches are a `400 validation_failed`; split client-side.
- Token arrays and `encoding_format` values other than `float` are refused.
- `dimensions` (1–8192) is forwarded to the provider.
- Only providers with an OpenAI-compatible `/embeddings` endpoint are used.
  `gemini` and `anthropic` are refused as `unsupported_provider`.
- A missing provider key or base URL is `provider_not_configured` (503).
- A provider that returns fewer vectors than inputs is a 502 — the facade does
  not hand back a short list.

---

## 7. Hardening

| Control | WordPress | Laravel |
|---|---|---|
| Rate limit | Per-user `openai:` window, default 60/60s; filter `wp_mcp_ai_openai_rate_limit` | `throttle:openai` on the route group |
| Budget | Assistant turns use the orchestrator's turn budget; raw calls use the estate cost guards | `BudgetGuard` before dispatch (429 `rate_limited`, 503 `upstream_error`) |
| Stream cap | Host SSE limits apply | `SseConnectionRegistry`: 429 `sse_connection_limit` + `Retry-After` |
| Audit | `wp_mcp_ai_openai_audit` action + recent-activity log | `openai.request` rows in the activity feed |
| Redaction | `OpenAiError` masks `sk-…`, `AIza…`, `cred_…` and `Bearer …` in error prose | Same shared code |

The audit row carries a request id, mode, model, status, assistant id and token
counts. It never carries message content and never a credential.

---

## 8. Troubleshooting

| Symptom | Meaning | Fix |
|---|---|---|
| `401 authentication_error` | Missing/invalid credential | Re-issue the assistant credential or Sanctum token |
| `403 assistant_mismatch` | The credential is bound to another assistant | Use the assistant the credential was issued for, or issue a new credential |
| `404 assistant_not_found` | Wrong id, or another estate's assistant | Check the id in `/models`; an id outside the estate is indistinguishable from one that does not exist |
| `404 model_not_found` | Raw provider/model not served by the router | `GET /models` lists what the estate actually serves |
| `400 assistant_mode_unavailable` | The deployment predates F3 | Upgrade the plugin/app |
| `400 unsupported_provider` | Gemini/Anthropic embeddings | Use an OpenAI-compatible embedding provider |
| `503 provider_not_configured` | No key/base URL for the provider | Configure it in the estate settings |
| `429 rate_limited` | Facade or provider rate limit | Honour `Retry-After` |
| `429 sse_connection_limit` | Per-user stream cap (Laravel) | Close an existing stream or raise the cap |
| Flow "Test connection" → `missing_api_key` | The estate has no provider key | Configure the provider; the facade itself is healthy |
| Flow rejects the model id | Uppercase first segment | Use a lowercase provider segment |

---

## 9. Verification

```bash
BASE=https://<site>/wp-json/mcp-ai/v1/openai/v1   # or /api/v1/openai/v1
TOKEN=cred_<id>.<secret>                          # or a Sanctum token

# Models: raw + assistants
curl -s -H "Authorization: Bearer $TOKEN" "$BASE/models" | jq '.data[].id'

# Raw completion that must return a tool call
curl -s -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"model":"nvoos/openai/gpt-4.1","messages":[{"role":"user","content":"Weather in Kingston?"}],"tools":[{"type":"function","function":{"name":"get_weather","parameters":{"type":"object","properties":{"city":{"type":"string"}},"required":["city"]}}}]}' \
  "$BASE/chat/completions" | jq '.choices[0].message.tool_calls[0].function.name'

# Assistant turn: tools are ignored
curl -s -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"model":"nvoos/assistant/42","messages":[{"role":"user","content":"Summarise today."}],"tools":[{"type":"function","function":{"name":"noop","parameters":{"type":"object"}}}]}' \
  "$BASE/chat/completions" | jq '{content: .choices[0].message.content, nvoos: .nvoos}'

# Embeddings: two texts
curl -s -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"model":"nvoos/embeddings/openai/text-embedding-3-small","input":["alpha","beta"]}' \
  "$BASE/embeddings" | jq '{count: (.data|length), dims: (.data[0].embedding|length)}'
```

Flow acceptance: create a raw model, attach one Flow Tool (or the built-in
knowledge tool), send a prompt that must use it, and confirm the tool executes
inside Flow and the `role: tool` result returns in the second turn. Repeat the
same prompt through Path A and Path B — content must match modulo sampling.

---

## 10. References

- [Proposal 190](../../project/proposals/190-frappe-flow-provider-proposal.md)
- [Implementation plan](../../project/proposals/190-frappe-flow-provider-implementation-plan.md)
- [Frappe MCP runbook](./frappe-mcp-connect.md)
- [LiteLLM custom provider](https://docs.litellm.ai/docs/providers/custom_llm_server)
