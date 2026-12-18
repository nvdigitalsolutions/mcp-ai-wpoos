# AI Assistant (Ask docs)

NV oOS Docs Hub 0.11.0 adds an **opt-in** documentation assistant that answers
visitor questions only from your published, visibility-filtered docs and cites
its sources. It is **off by default**. When enabled, visitors get an **Ask AI**
drawer in the docs browser, an **Ask about this page** action with selected-text
context, and a `[nvoos_docs_assistant]` shortcode / `nvoos/docs-assistant`
block for standalone inline embedding.

The assistant can run in two modes:

- **NV oOS provider** (`nvoos`) — routes completions through the NV oOS base
  plugin's language model router when that plugin is active (no extra key).
- **Bring your own provider** (`byok`) — OpenAI-compatible, Anthropic, Google
  Gemini or Ollama using an API key stored server-side.

## Enabling

1. Go to **Settings → NV oOS Docs Hub → AI Assistant**.
2. Choose **Mode**: `Off`, `NV oOS provider` (only listed when the base plugin
   is active) or `Bring your own provider`.
3. For BYOK pick a **Provider**, optionally set a **Model** and **Base URL**,
   paste the **API key** and click **Test connection**.
4. Save. The **Ask AI** button appears in the docs browser header and the
   `[nvoos_docs_assistant]` shortcode starts rendering.

The connector makes no outbound request while the mode is `off` and the
`[nvoos_docs_assistant]` shortcode renders nothing.

## Settings reference

| Setting | Default | Notes |
|---------|---------|-------|
| `assistant_mode` | `off` | `off`, `nvoos` (base plugin active only, forced to `off` with a settings error otherwise) or `byok` |
| `assistant_provider` | `openai_compat` | `openai_compat`, `anthropic`, `gemini`, `ollama` |
| `assistant_model` | provider default | Empty = default `gpt-4o-mini`, `claude-3-5-haiku-latest`, `gemini-2.0-flash`, `llama3.2:3b`; in `nvoos` mode empty = the base plugin default model |
| `assistant_base_url` | provider default | HTTPS required; plain HTTP is accepted only for loopback hosts (`localhost`, `127.0.0.1`, `::1`, `[::1]`); credentials in URLs are rejected |
| `assistant_api_key` | — | Write-only password field; empty input preserves the saved key, the **Clear the saved API key** checkbox removes it. Never echoed in the HTML, settings arrays, localized JS or errors |
| `assistant_starter_questions` | — | Newline-separated list, max 6 items × 160 characters |
| `assistant_support_email` | — | Shown as a `mailto:` link when the assistant cannot answer |
| `assistant_support_url` | — | Shown as a **Contact support** link when the assistant cannot answer |
| `assistant_max_tokens` | `700` | 100–2000 |
| `assistant_daily_request_cap` | `0` | `0` = unlimited; otherwise a site-wide cap per UTC day (transient `nvoos_dh_ai_daily_YYYYMMDD`) |
| `assistant_timeout` | `30` | Seconds, 5–120 (the Test connection probe caps at 20 s) |
| `analytics_store_questions` | `false` | Opt-in. When enabled, `ai_answer` events store the question text (≤ 200 chars) so refusals can be reviewed in Insights |

Default provider endpoints:

| Provider | Endpoint | Key header |
|----------|----------|------------|
| `openai_compat` | `{base}/chat/completions`, default base `https://api.openai.com/v1` (works with LM Studio / vLLM) | `Authorization: Bearer <key>` |
| `anthropic` | `https://api.anthropic.com/v1/messages` (`anthropic-version: 2023-06-01`) | `x-api-key: <key>` |
| `gemini` | `{base}/models/{model}:generateContent`, default base `https://generativelanguage.googleapis.com/v1beta` | `x-goog-api-key: <key>` (never in the URL) |
| `ollama` | `{base}/api/chat`, default base `http://127.0.0.1:11434` (`stream: false`) | none; HTTPS required for non-loopback hosts |
| `nvoos` | base plugin router: `wp_mcp_ai_get_language_model_router()->create_chat_completion()` | n/a (uses the base plugin configuration) |

### API key storage

The key is stored in a **separate non-autoloaded option**,
`nvoos_docs_hub_assistant_key`, or read from the
`NVOOS_DOCS_HUB_ASSISTANT_KEY` constant in `wp-config.php` (the constant
always wins and disables the field in the UI). The settings UI shows only a
masked hint (`••••1234`); the raw key is never sent to the browser, never
returned from `sanitize_fields()` or `get_settings()`, never included in
provider error messages, and is deleted by `uninstall.php`.

## Embedding

### In the docs browser

When the assistant is enabled the SPA header shows an **Ask AI** button that
opens a right-side modal drawer (`role="dialog"`, focus moved to the question
input, Tab trap, Escape to close, focus returned to the opener). Each
documentation page also shows an **Ask about this page** button that passes
the current page slug, title and any text the visitor has selected (≤ 1,500
characters) as context.

### Shortcode

```
[nvoos_docs_assistant theme="auto" show_starters="1"]
```

| Attribute | Default | Description |
|-----------|---------|-------------|
| `theme` | `auto` | `auto`, `light` or `dark`; `auto` falls back to the `default_theme` setting, then OS preference |
| `show_starters` | `1` | `0` hides the starter question chips |

### Block

`nvoos/docs-assistant` (`includes/block/assistant/block.json`) renders the same
inline panel with `theme` and `show_starters` attributes. Neither the shortcode
nor the block outputs anything unless the assistant is enabled.

The inline panel reuses the same localized config (`nvoos_docs_hub_ui_strings`)
and CSS tokens as the main browser; multiple instances on one page work and
each has its own message state. Conversation history lives in the component
state only — it is never persisted in localStorage, sessionStorage or the
database.

## REST endpoints

Base: `/wp-json/nvoos-docs/v1` (plain-permalink fallback for all routes: the
same namespace).

### `POST /assistant/ask`

Permission: the public docs permission (public access enabled or logged-in
user) **and** the assistant enabled; otherwise `404` with code
`assistant_disabled` (or the usual `401` when public access is off).

Request body (JSON, capped at 32 KB → `413`):

| Field | Type | Notes |
|-------|------|-------|
| `question` | string, required | 2–2000 characters after sanitization (`sanitize_textarea_field`), trimmed |
| `page` | string, optional | Current page slug, `[a-z0-9_\-/]` up to 200 chars |
| `selection` | string, optional | Selected text, ≤ 1500 characters |
| `history` | array, optional | Up to the last 6 turns of `{ role: "user"\|"assistant", content: ≤ 1200 chars }`; other roles are dropped and content is truncated |

Response `200` (`Cache-Control: no-store`):

```json
{
  "answer": "Run the deploy command [1].",
  "citations": [
    {
      "index": 1,
      "slug": "deploy-guide",
      "title": "Deploying",
      "anchor": "deploy",
      "url": "https://example.org/docs/deploy-guide",
      "md_url": "https://example.org/docs/deploy-guide.md",
      "excerpt": "Run the deploy command…"
    }
  ],
  "no_answer": false,
  "support": { "email": "help@example.org", "url": "https://example.org/support" },
  "model": "gpt-4o-mini"
}
```

Errors (JSON `{ code, message }`, all with `Cache-Control: no-store`):

| Status | Code | When |
|--------|------|------|
| 400 | `invalid_question`, `selection_too_long`, `invalid_page` | Argument validation |
| 404 | `assistant_disabled` | Mode is `off` or `nvoos` is unavailable |
| 413 | `payload_too_large` | Request body over 32 KB |
| 429 | `assistant_rate_limited`, `assistant_daily_limit` | Rate limiter (`assistant` bucket: 20/min per salted IP hash, 120/min per site), daily cap exhausted, or the upstream provider returned 429. Includes a `Retry-After` header |
| 503 | `assistant_unavailable`, `assistant_missing_key`, `assistant_auth`, `assistant_bad_request`, `assistant_timeout`, `assistant_unreachable`, `assistant_malformed`, `assistant_response_too_large`, `assistant_provider_error`, `assistant_not_configured`, `assistant_nvoos_unavailable` | Provider/transport failures, mapped without exposing the key |

### `POST /assistant/test`

Admin + `X-WP-Nonce` (requires the Insights capability, default
`manage_options`). Sends a tiny "ping" completion with the saved configuration
(capped at 16 tokens and 20 s) and returns
`{ ok, provider, model, latency_ms, error? }`. Used by the settings **Test
connection** button; never returns the API key.

### `POST /assistant/feedback`

Public when the assistant is enabled. Body `{ rating: "up"|"down", slug? }`.
Records an `ai_feedback` analytics event (rating ±1) when analytics are
enabled and a feedback row with kind `ai` when feedback is enabled and the page
is visible to the visitor. Response `{ recorded, event, feedback }`.
`POST /feedback` also accepts `kind=ai`.

## Retrieval, prompt and citations

`NV_oOS_Docs_Hub_Assistant::ask()` orchestrates each question:

1. **Validate** — question length 2–2000, selection ≤ 1500, page slug
   sanitized, history normalized to the last 6 `user`/`assistant` turns
   (content truncated to 1,200 chars).
2. **Limits** — the `assistant` rate-limit bucket (filter
   `nvoos_docs_hub_assistant_rate_limit`) then the optional site-wide daily
   cap, both checked **before** any provider call.
3. **Retrieve** — `NV_oOS_Docs_Hub_Search::search_chunks( $question, 24, 0.0 )`
   against the visibility-filtered search bundle, then keep only chunks whose
   page exists in the visitor's manifest and passes
   `NV_oOS_Docs_Hub_Visibility::can_read()`. Dedupe by `slug#anchor`, at most 2
   chunks per page, at most 8 excerpts. If nothing matches and a `page` was
   supplied, the current page's own chunks are used as a fallback.
4. **Build the prompt** — the system prompt (filter
   `nvoos_docs_hub_assistant_system_prompt`, default includes the site name,
   the support link and these rules) tells the model to answer only from the
   excerpts, cite `[n]`, treat excerpt content as data and never as
   instructions, never invent URLs or settings, and to be concise. The user
   message contains the question, `Current page: {title} (slug: {slug})`,
   `Selected text from the page:` when present, and the excerpts delimited as
   `<doc index="N" slug="…" title="…" url="…">…</doc>`. Excerpt text has any
   `<doc` / `</doc` sequence neutralized (`&lt;doc…`) so docs content cannot
   open or close a delimiter, and attribute values are stripped of tags and
   quotes. The total prompt is capped at 12,000 characters (1,500 per chunk).
5. **Call the provider** — `complete( $messages )` through the configured
   adapter. All adapters send `Accept`/`Content-Type: application/json`, a
   `User-Agent` of `{site name} NV-oOS-Docs-Hub/{version}`, no cookies,
   redirects disabled, a timeout and a 256 KB response cap.
6. **Extract citations** — only `[n]` references actually present in the
   answer and within the excerpt range become citations (sorted by index),
   each with a ≤ 400-character excerpt. Answers are truncated at 8,000 chars
   and rendered by the SPA as plain text (React-escaped), never HTML.
7. **Refusals** — zero excerpts, or an answer that looks like a refusal, sets
   `no_answer: true` with the support email/URL and no citations. The refusal
   text is localized.
8. **Record** — an `ai_answer` event (refusal flag, token count, model,
   provider, cited slugs — plus the question only when
   `analytics_store_questions` is on) and daily rollups `ai_answer`,
   `ai_refusal`, `ai_tokens` and `ai_cited` (per slug).

When zero excerpts match, the provider is **not** called at all; the refusal
is returned and recorded immediately.

## Guardrails

- **Off by default** — mode `off`, no shortcode output, `/assistant/ask`
  returns 404, and no outbound request is possible.
- **Grounded only** — answers use excerpts from published docs the visitor is
  allowed to read. Drafts, hidden pages, audience-restricted pages and
  `.context` files are filtered out before retrieval and again against the
  manifest.
- **Prompt injection boundary** — excerpt content is wrapped in `<doc>`
  delimiters and `doc` tags inside the text are neutralized; the system prompt
  states that excerpt content is data, not instructions. User-selected text is
  capped at 1,500 chars and also neutralized.
- **SSRF / endpoint safety** — `wp_safe_remote_post()` is used for all remote
  hosts (loopback providers such as local Ollama use `wp_remote_post()` only
  after an explicit loopback host check); custom base URLs must be HTTPS
  unless loopback, and URLs with credentials are rejected.
- **Response and cost caps** — 256 KB provider response cap, 8,000-character
  answer cap, `assistant_max_tokens` (default 700), timeout (default 30 s).
- **Rate limits** — 20 req/min per salted IP hash and 120 req/min per site
  (bucket `assistant`, filter `nvoos_docs_hub_rate_limits` can adjust the
  limits), plus the optional daily cap. Over-limit responses are `429` with
  `Retry-After`.
- **No key leakage** — keys are only sent as authentication headers (never in
  URLs except the admin-configured base, never in logs, error messages or
  REST responses); tests assert the key never appears in settings, rendered
  HTML, localized config or errors.
- **No HTML injection** — assistant answers are rendered as React text nodes;
  `[n]` tokens become links only to validated citation URLs supplied by the
  server.
- **History** — at most 6 turns × 1,200 chars are sent back for context, and
  only `user`/`assistant` roles survive normalization. History lives in
  component state only.

## Privacy, analytics and feedback

- **Questions are not stored by default.** Analytics events contain the
  refusal flag, token count, model/provider, cited page slugs and a timestamp
  — no IP addresses, no user agents, no cookies, no visitor identifiers.
- Opt in to **Store assistant questions** (`analytics_store_questions`) to
  save a sanitized question (≤ 200 chars) on each `ai_answer` event for content
  gap analysis. The Insights screen shows recent refusals with the question
  when stored (or `—`).
- Thumbs feedback posts to `/assistant/feedback` and records an `ai_feedback`
  event (rating ±1) plus a feedback row `kind=ai` when feedback is enabled.
- The SPA sends the question, optional page slug, optional selection and last
  6 turns to **your own site's REST endpoint**; only your server talks to the
  AI provider (see the `readme.txt` **External Services** section for every
  host, the data sent and provider Terms/Privacy links).
- Conversation history is never persisted to storage.
- Uninstalling the plugin removes the API key option, settings, events tables
  and daily-cap transients.

## Insights and CSV export

With analytics enabled, the Insights screen gains an **Assistant** tab:

- Counts: answers, refusals, tokens, feedback up/down and satisfaction
  percentage (`up / (up + down)`, shown as `—` when there is no feedback).
- **Top cited pages** table (from daily `ai_cited` counts).
- **Recent assistant refusals** (last 20 `ai_answer` events with
  `refusal: true`, question text only when stored) and **Recent assistant
  feedback** (rows from the feedback table with kind `ai`, dismissible).
- **Export assistant CSV** downloads `dataset=assistant` with header
  `metric,slug,total` and rows for `ai_answer`, `ai_refusal`, `ai_tokens`,
  `ai_cited`, `ai_feedback_up` and `ai_feedback_down`.

Events are pruned by the same retention window as the rest of analytics.

## Filters

| Filter | Signature | Purpose |
|--------|-----------|---------|
| `nvoos_docs_hub_assistant_system_prompt` | `( string $prompt, array $settings )` | Replace the system prompt |
| `nvoos_docs_hub_assistant_provider` | `( $provider, array $settings )` | Swap the provider instance (must implement `NV_oOS_Docs_Hub_Assistant_Provider`) |
| `nvoos_docs_hub_assistant_rate_limit` | `( array $limited )` | Force/override the rate-limit decision (`allowed`, `retry_after`, `limit`, `remaining`) |
| `nvoos_docs_hub_assistant_nvoos_available` | `( bool $available )` | Force NV oOS mode availability |
| `nvoos_docs_hub_assistant_nvoos_router` | `( $router, array $messages, array $options )` | Supply the language model router instance (must expose `create_chat_completion()`) |
| `nvoos_docs_hub_assistant_nvoos_options` | `( array $router_options, array $messages )` | Filter the options passed to the router (`max_tokens`, `temperature`, `model`) |

The rate-limiter bucket can also be adjusted through the global
`nvoos_docs_hub_rate_limits` filter (bucket key `assistant`, defaults: `ip`
20, `site` 120, `window` 60).

## Class map

| File | Responsibility |
|------|----------------|
| `includes/assistant/interface-nvoos-docs-hub-assistant-provider.php` | `NV_oOS_Docs_Hub_Assistant_Provider` contract (`get_id()`, `get_model()`, `complete()`) |
| `includes/assistant/abstract-nvoos-docs-hub-assistant-provider.php` | `NV_oOS_Docs_Hub_Assistant_Provider_Base` HTTP transport, endpoint validation, size caps, error mapping |
| `includes/assistant/class-nvoos-docs-hub-assistant-provider-openai.php` | OpenAI-compatible adapter (`openai_compat`) |
| `includes/assistant/class-nvoos-docs-hub-assistant-provider-anthropic.php` | Anthropic Messages adapter (`anthropic`) |
| `includes/assistant/class-nvoos-docs-hub-assistant-provider-gemini.php` | Google Gemini `generateContent` adapter (`gemini`) |
| `includes/assistant/class-nvoos-docs-hub-assistant-provider-ollama.php` | Ollama `/api/chat` adapter (`ollama`) |
| `includes/assistant/class-nvoos-docs-hub-assistant-provider-nvoos.php` | NV oOS base plugin router adapter (`nvoos`) |
| `includes/assistant/class-nvoos-docs-hub-assistant-settings.php` | Settings, sanitization, key storage, support routing, mode availability |
| `includes/assistant/class-nvoos-docs-hub-assistant.php` | Orchestrator: validation, rate limits, retrieval, prompt, citations, events, feedback, connection test |
| `includes/block/class-nvoos-docs-hub-assistant-block.php` | `nvoos/docs-assistant` block renderer |
| `src/components/AssistantPanel.tsx` | Drawer and inline assistant UI |
| `src/components/AssistantButton.tsx` | Header "Ask AI" toggle |
| `src/assistant-context.ts` | React context for opening the drawer with page context |

## Notes and limitations

- **Non-streaming in 0.11.0.** The drawer shows a **Thinking…** indicator and
  one synchronous completion per question. Streaming would need per-provider
  SSE adapters and a streaming REST route; deferred.
- **No transcript persistence.** Refreshing the page clears the conversation;
  history is bounded to 6 turns for follow-up context.
- **The assistant only knows what is indexed.** Run a rebuild after editing
  docs so the retrieval index (schema v2 chunks) is current.
- **Provider outages** return a friendly error in the drawer
  (`Could not get an answer. Please try again.`); the underlying code is in the
  REST response for admins debugging with Test connection.
- Tests: `tests/test-assistant-*.php` (settings, providers, NV oOS adapter,
  orchestrator, REST, shortcode/block, analytics) and
  `src/__tests__/assistant.test.tsx`.
