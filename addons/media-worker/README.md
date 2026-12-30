# Media Worker Sidecar

![Media Worker Sidecar](assets/banner.svg)

Optional Node.js sidecar for the mcp-ai-wpoos WordPress plugin. Offloads heavy NPM-package operations from WordPress to a dedicated Docker container. When available, service classes automatically route via HTTP. When unavailable, existing local fallbacks continue unchanged.

## Structure

```
addons/media-worker/
├── Dockerfile
├── package.json
├── README.md
├── .dockerignore
└── src/
    ├── index.js          # Express server + health check
    └── routes/
        ├── image.js      # AI image generation + optimization
        ├── video.js      # Video processing + generation
        ├── social.js     # Social media publishing
        ├── workflow.js   # Redis-backed job orchestration
        ├── pdf.js        # PDF extract, render, generate, merge, watermark
        ├── document.js   # Excel + Word generation
        ├── ocr.js        # Tesseract.js OCR
        ├── email.js      # Nodemailer + MJML
        ├── code.js       # Prettier formatting
        ├── data.js       # Translate, language detect, QR, math, ICS, charts, geospatial
        ├── browser.js    # Puppeteer screenshot + PDF
        ├── crawl.js      # URL → clean Markdown (static + Chromium tiers)
        └── crawl4ai.js   # Crawl4AI-compatible task facade for the WP plugin
```

## Quick Start (Standalone)

```bash
# Monorepo:
cd addons/media-worker
docker build -t media-worker .
docker run -p 3100:3100 media-worker

# Standalone repo (this folder is the repo root):
docker build -t media-worker .
docker run -p 3100:3100 media-worker
```

## Docker Compose (with WordPress)

```yaml
media-worker:
  build:
    context: ./addons/media-worker
  ports:
    - "3100:3100"
  environment:
    - REDIS_URL=redis://redis:6379

wordpress:
  environment:
    WORDPRESS_CONFIG_EXTRA: |
      define( 'WP_MEDIA_WORKER_URL', 'http://media-worker:3100' );
```

## Endpoints

| Group | Routes |
|---|---|
| Image | `/api/image/generate`, `/api/image/optimize`, `/api/image/batch`, `/api/image/enhance`, `/api/image/upscale`, `/api/image/edit`, `/api/image/vectorize`, `/api/image/providers` |
| Video | `/api/video/generate`, `/api/video/process`, `/api/video/info`, `/api/video/download/:name` |
| Social | `/api/social/post`, `/api/social/generate-content` |
| PDF | `/api/pdf/extract`, `/api/pdf/render`, `/api/pdf/generate`, `/api/pdf/merge`, `/api/pdf/watermark` |
| Document | `/api/document/excel`, `/api/document/word` |
| OCR | `/api/ocr/recognize` |
| Email | `/api/email/send`, `/api/email/compile-mjml` |
| Code | `/api/code/format`, `/api/code/check-syntax` |
| Data | `/api/data/translate`, `/api/data/language-detect`, `/api/data/qrcode`, `/api/data/render-math`, `/api/data/generate-ics`, `/api/data/render-chart`, `/api/data/analyze-geospatial` |
| Browser | `/api/browser/screenshot`, `/api/browser/pdf`, `/api/browser` (legacy action dispatcher), `/api/browser/health` |
| Crawl | `/api/crawl/markdown`, `/api/crawl/markdown-batch`, `/api/crawl/links` |
| Crawl4AI facade | `/api/crawl4ai/crawl`, `/api/crawl4ai/task/:task_id` |
| Ingest | `/api/ingest/parse` |
| Health | `GET /api/health`, `GET /api/browser/health` |

### Render backend (Proposal 178)

The browser routes have one contract and two interchangeable engines. The Pro
tools (`web_browser`, `capture_webpage_screenshot`) keep posting the legacy
action payload to `/api/browser`; the dispatcher translates it to the canonical
`/api/browser/screenshot` and `/api/browser/pdf` handlers. No PHP change is
required.

| Tier | Backend | Target trust | Isolation |
|---|---|---|---|
| Default | `chromium` | Untrusted public URLs | Chromium sandbox + request interception + download denial |
| Trusted | `kitesurf` (Docker) | Own storefront, fixtures, CI | `workerd` — **not a hardened sandbox**; trusted targets only |
| Public | `kitesurf` (Cloudflare) | Public untrusted URLs | One Dynamic Worker per page + Cloudflare Access |

Environment:

| Variable | Default | Meaning |
|---|---|---|
| `RENDER_BACKEND` | `chromium` | `chromium`, `kitesurf`, `auto` (`auto` = Kitesurf unless the breaker is open) |
| `KITESURF_CDP_ENDPOINT` | unset | `ws://…/devtools/browser` or `wss://…` |
| `KITESURF_CDP_CLIENT_ID` / `_SECRET` | unset | Cloudflare Access service-token headers (both required) |
| `KITESURF_CONNECT_TIMEOUT_MS` | `15000` | CDP connect budget |
| `KITESURF_SETTLE_TIMEOUT_MS` | `30000` | Settle wall clock |
| `KITESURF_SETTLE_QUIET_MS` | `500` | Quiet window after the last pending/seq change (timers are invisible to the engine signals) |
| `KITESURF_HARDEN_PAGE` | unset | `1` adds request interception on Kitesurf (probe C14 first) |
| `RENDER_ASSET_HOSTS` | unset | Comma-separated extra hosts allowed by the engine egress filter |
| `RENDER_FALLBACK` | `none` | `chromium` allows a fallback on connection failure |
| `RENDER_BREAKER_THRESHOLD` / `_COOLDOWN_MS` | `3` / `60000` | Circuit breaker |

Behaviour on the Kitesurf path:

- `Kitesurf.setOutboundFilters` is applied before navigation and **fails
  closed**. The allowlist is the target host plus `RENDER_ASSET_HOSTS`; HTML
  renders with no configured hosts are rejected.
- `networkidle0` is replaced by `Kitesurf.hasPendingCriticalResources` +
  `Kitesurf.getPageState` mutation stability plus a 500 ms quiet window, with
  an honest timeout report.
- PDF uses the raw `Page.printToPDF` contract (`data`, not Puppeteer's stream
  handle); `src/utils/render-pdf.js` owns that difference without changing the
  Chromium path.
- `browser.close()` disconnects the CDP session; the engine stays running.
- Responses add `renderer`, `renderer_version`, `settle`, `timings` and
  `harden`; existing keys are unchanged.

Probe and benchmark (from this directory):

```bash
KITESURF_CDP_ENDPOINT=ws://127.0.0.1:8787/devtools/browser \
  node scripts/probe-kitesurf.mjs --mode=fixtures
KITESURF_CDP_ENDPOINT=ws://127.0.0.1:8787/devtools/browser \
  node scripts/probe-kitesurf.mjs --mode=security
KITESURF_BENCH_SERVE_FIXTURES=1 \
KITESURF_CDP_ENDPOINT=ws://127.0.0.1:8787/devtools/browser \
  node scripts/bench-kitesurf.mjs
KITESURF_TEST_ENDPOINT=ws://127.0.0.1:8787/devtools/browser \
  node --test test/integration/kitesurf.test.js
```

The Docker profile and trust warning live in `docker/kitesurf/README.md`; the
Cloudflare deployment runbook is
`docs/operations/deployment/kitesurf-renderer-setup.md`.

### Ingest parsing (v3.5.0+, Proposal 079)

`POST /api/ingest/parse` parses owner-format files into the shared
`{ columns, rows }` matrix contract (tabular formats) or extracted `{ text }`
(PDF / photo OCR), for the F&B toolkit's open-format ingestion pipeline.
Multipart `file` upload (managed hosts) or a guarded `source` path
(shared-volume deployments), same as the PDF route.

| Input | Engine | Behaviour |
|---|---|---|
| `.xlsx` | ExcelJS (existing dependency) | First worksheet unless `sheet` given; returns `columns`/`rows`/`meta` |
| `.xls` | - | `503 capability_unavailable` (legacy binary format - the caller falls back to local PhpSpreadsheet) |
| `.ods` | - | `503 capability_unavailable` unless `INGEST_ODS=1` and the optional `xlsx` (SheetJS) package is installed |
| `.csv` / `.tsv` | csv-parse | Delimiter sniffing (`,` `\t` `;` `|`) |
| `.json` / `.jsonl` | built-in | Union-header matrix in first-seen order |
| `.pdf` | pdf-parse | Text layer; when empty, rasterises (pdfjs-dist + canvas) and OCRs each page (tesseract.js), `meta.ocr = true` |
| images | tesseract.js | Returns `{ text, confidence, words, lines }` with `format: "photo"` |

Fields: `sheet` (worksheet name or 1-based index), `language` (OCR lang,
default `eng`), `format` (extension override), `offset`/`limit` (row paging - the
route returns the full matrix by default; no hidden row cap). The scanned-PDF
chain returns `503 capability_unavailable` for `pdf-rasterization` when the
optional `canvas` module is not installed.

### Video generation (Proposal 164, section 164.131)

`POST /api/video/generate` has two model families whose inputs do not overlap:

| Family | Models | Input |
|---|---|---|
| Image-to-video | `stable-video-diffusion`, `stable-video-diffusion-xt` | `reference_image`, plus `video_length`, `sizing_strategy`, `frames_per_second` |
| Text-to-video | `zeroscope-v2`, `zeroscope-v2-576`, `cogvideox-5b`, `cogvideox-2b` | `prompt`, plus `num_frames`, `fps`, `width`, `height` |

`stable-video-diffusion` is the **default**, so a prompt-only call must name a
text-to-video model. The families refuse each other's inputs rather than
dropping them, and the refusal says which alternative to use.

- `reference_image` is a `data:image/png;base64,…` (or JPEG/WebP) URI — Replicate
  accepts data URIs, so the frame never needs a public URL. The route bounds it
  to 1024 px on the longest edge and re-encodes it as JPEG before sending.
- `duration` is approximate for image-to-video: the model exposes frame counts,
  not seconds. The XT version uses `25_frames_with_svd_xt` above three seconds;
  the base version has only `14_frames_with_svd`.
- `wait: false` returns `{ prediction_id, status, video_url: null }` as soon as
  the prediction exists; omit it (or send `true`) to block until finished, which
  can take up to ten minutes. `GET /api/video/prediction/:id` answers `status`
  and, on success, a single `video_url` string.

## Plugin Integration

The WordPress plugin auto-detects the sidecar. Set the constant in `wp-config.php`:

```php
define( 'WP_MEDIA_WORKER_URL', 'http://media-worker:3100' );
```

Or configure via **Settings → Media Worker** in the WordPress admin.

## Crawling (v3.1.0+)

The worker doubles as a crawler service, so `run_crawl4ai_job` can offload
browser rendering to the sidecar instead of the plugin's local HTTP
fallback.

### Native crawl endpoints

- `POST /api/crawl/markdown` — single URL → `{ title, markdown, word_count,
  status_code, rendered, final_url }`. Extraction tiers:
  - **static first** — plain HTTP fetch (every redirect hop re-validated by
    the SSRF guard) → Mozilla Readability → Turndown. Zero browser cost.
  - **Chromium fallback** — the existing hardened, sandboxed browser when
    the static tier yields too little text (`render: "auto"`), or
    explicitly via `render: "always"`. `render: "never"` disables it.
- `POST /api/crawl/markdown-batch` — `{ urls: [...], async_mode, callback_url }`;
  sync by default (per-URL errors never fail the batch), queued async on the
  Redis/in-memory job queue when `async_mode` is set.
- `POST /api/crawl/links` — link scan (`internal_only` filter), backing the
  `link_scan` mode of `run_crawl4ai_job`.

### Crawl4AI-compatible facade

The facade mirrors the remote Crawl4AI REST contract the WordPress plugin
already speaks (`POST /crawl` → immediate `task_id`; `GET /task/:id` →
`{ status, results }`), backed by the worker's job queue. Point the plugin at
the worker with **zero plugin code changes**:

```php
// wp-config.php
define( 'WP_MCP_AI_CRAWL4AI_BASE_URL', 'http://media-worker:3100/api/crawl4ai' );
```

The WP-Cron poller, admin Crawl4AI monitor, and chat Jobs/Tasks drawer then
work exactly as they do against a Python Crawl4AI service. Strategies:
`NoExtractionStrategy` (Markdown pipeline), `JsonCssExtractionStrategy`
(Cheerio CSS schema, static HTML only), and `LLMExtractionStrategy`
(multi-provider structured JSON — see below).

### LLM extraction providers

`LLMExtractionStrategy` resolves its provider automatically — no per-request
configuration needed:

1. `CRAWL_LLM_PROVIDER` explicit override (`openai`, `gemini`, `anthropic`,
   `deepseek`)
2. `CRAWL_LLM_BASE_URL` — any OpenAI-compatible endpoint (Ollama, Groq,
   OpenRouter, vLLM, …); key optional
3. Autodetect from the first configured credential:
   `OPENAI_API_KEY` → `GEMINI_API_KEY` → `ANTHROPIC_API_KEY` →
   `DEEPSEEK_API_KEY`
4. Nothing configured → the submission answers `501` with a clear message

Provider details: OpenAI and DeepSeek use the OpenAI SDK with
`response_format: json_object`; Gemini uses `responseMimeType:
application/json`; Anthropic uses the REST `/v1/messages` contract with an
instruction-level JSON discipline. All responses are hardened (code fences
and prose tolerated, balanced-JSON extraction) before parsing, and
per-site credentials (`SITE_PROVIDER_KEYS`) apply in multi-tenant mode.

### Managed Node.js hosts (Cloudways Velocity)

Velocity is a Node-only managed stack — no Docker, no Python. The crawling
surface is designed so that never matters:

- Phases 1–2 are **pure Node** — no Python enters the worker image or
  dependency set, so Velocity builds and PM2 processes are unchanged.
- The optional Phase 3 proxy (`/api/crawl/full`, full Crawl4AI parity) is
  env-gated: without `CRAWL4AI_FULL_URL` it answers
  `503 service_not_configured`. On Velocity, simply don't set it.
- If full parity is needed with a Velocity worker, host the Python
  Crawl4AI elsewhere (VPS/container host or managed scraping API) and set
  `CRAWL4AI_FULL_URL` to its URL — the worker acts as the SSRF-validated,
  token-gated forwarder. Alternatively point
  `WP_MCP_AI_CRAWL4AI_BASE_URL` at the remote service directly in
  WordPress and skip the worker.
- Velocity images may lack Chromium: the static crawl tier works fully,
  the browser-fallback tier surfaces per-URL errors, and
  `render: "never"` is the fully-supported Velocity mode (same graceful
  degradation as the `browser_automation` capability flag).

### Crawl configuration

| Env var | Default | Purpose |
|---|---|---|
| `CRAWL_TIMEOUT_MS` | 30000 | Per-URL fetch/render budget |
| `CRAWL_MAX_BYTES` | 5 MB | Maximum response size (static tier) |
| `CRAWL_MAX_URLS_BATCH` | 10 | Batch/task URL cap |
| `CRAWL_MIN_TEXT_CHARS` | 200 | Static-tier text floor before the browser tier is tried |
| `CRAWL_MAX_REDIRECTS` | 5 | Redirect hop cap (each hop SSRF-validated) |
| `CRAWL_USER_AGENT` | `nvoos-media-worker/3.1 (…)` | Outbound user agent |
| `CRAWL_TASK_TTL_MS` | 1800000 | Facade task retention (in-memory store) |
| `CRAWL_LLM_PROVIDER` | — (autodetect) | Force one of `openai`, `gemini`, `anthropic`, `deepseek` |
| `CRAWL_LLM_BASE_URL` | — | Any OpenAI-compatible endpoint (Ollama, Groq, …) |
| `CRAWL_LLM_MODEL` | `gpt-4o-mini` | OpenAI / OpenAI-compatible model |
| `CRAWL_LLM_MODEL_GEMINI` | `gemini-2.5-flash` | Gemini model |
| `CRAWL_LLM_MODEL_ANTHROPIC` | `claude-sonnet-4-5` | Anthropic model |
| `CRAWL_LLM_MODEL_DEEPSEEK` | `deepseek-chat` | DeepSeek model |
| `CRAWL_LLM_TIMEOUT_MS` | 60000 | LLM extraction call budget |
| `RATE_LIMIT_CRAWL` | 20 / 10 min | Crawl-group rate limit (per-site overrides supported) |

## Status Monitoring (v3.3.0+)

Opt-in fleet monitoring: the worker doubles as the **status service for every
site connected to it**. Each connected WordPress site pushes a signed
heartbeat; the worker detects silence (dead man's switch), optionally probes
public sites externally, computes per-site state + daily uptime, and exposes
summary/history/metrics APIs.

- `POST /api/status/heartbeat` — ingest a heartbeat (auth: `X-Site-Token`;
  the site slug is always derived from the token, never from the payload).
- `GET /api/status/summary` — fleet summary + worst-status rollup.
- `GET /api/status/sites/:slug` — site detail (components, meta, synthetic).
- `GET /api/status/history/:slug?days=30` — daily uptime percentages (Statuspage
  rule: only major/partial outages count as downtime).
- `GET /api/status/metrics` — OpenMetrics exposition for Prometheus/Grafana
  (`STATUS_METRICS=1`).
- `GET /status` (public, outside `/api`) — allowlisted fleet page, JSON or
  `?format=html` (`STATUS_PUBLIC_PAGE=1`).

Enable with `STATUS_ENABLED=1`. Heartbeats are expected every
`STATUS_HEARTBEAT_INTERVAL_MS` (300 s default, matching the plugin's
five-minute tick); a site flips to `at_risk` on its first miss and to
`major_outage` after `STATUS_CONFIRM_MISSES` consecutive misses (2 default).

Synthetic external checks (`STATUS_SYNTHETIC_ENABLED=1`) probe
`<site>/wp-json/mcp-ai/v1/status` over the SSRF guard every
`STATUS_SYNTHETIC_INTERVAL_MS` (60 s default) — a heartbeat-fresh site whose
frontend is unreachable reports `partial_outage` (split-brain). The probe
URL is overridable per site with `STATUS_<SLUG>_SYNTHETIC_URL`.

External targets without a heartbeat emitter (e.g. the MCP gateway)
register via `STATUS_EXTERNAL_TARGETS=gateway=https://mcp.nvoos.pro/health`
(semicolon-separated `slug=url` pairs, seeded idempotently at boot). Seeded
targets are **synthetic-only**: the probe is the single source of truth, so
the site reports `operational` on a passing probe and `major_outage` on a
failing one. Enable probing per target with `STATUS_<SLUG>_SYNTHETIC=1`.

Alerts (HMAC-signed webhooks and/or email) fire on confirmed transitions;
see `.env.example` for the full `STATUS_*` table. Full design:
`docs/project/plans/media-worker-status-monitoring-plan.md`.

## Job Queue Processors (v3.1.1+)

Queue processors were previously never registered — `async_mode` workflow
jobs and scheduled social posts were enqueued but nothing ever ran them.
Since v3.1.1 every enqueued job type has a lazy processor that replays the
job through the worker's own sync endpoint (the single source of truth):

| Queue | Job type | Processor |
|---|---|---|
| `workflow` | `social-package` | → `POST /api/workflow/social-package` (sync) |
| `workflow` | `brand-assets` | → `POST /api/workflow/brand-assets` (sync) |
| `workflow` | `video-pipeline` | → `POST /api/workflow/video-pipeline` (sync) |
| `social-scheduled` | `publish` | → `POST /api/social/post` (immediate, `attempts: 1`) |
| `crawl` | `markdown-batch` | inline batch crawler |
| `crawl4ai` | `crawl4ai-task` | inline facade task runner |

Processors register lazily on first enqueue (no idle polling at boot) and
reconstruct the caller's `X-Site-Token` from the worker's own config
(`SITE_TOKENS` / `WORKER_API_TOKEN`) — secrets are never stored in queued
job data.

## Security Model (v2.2.0+)

The worker is designed to sit behind network isolation (Docker sidecar) or —
with these controls — on a managed public host like Cloudways Velocity:

- **Auth:** every `/api/*` route requires an `X-Site-Token` header matching
  the `WORKER_API_TOKEN` env var (timing-safe compare). The WordPress plugin
  sends this automatically (`WP_MEDIA_WORKER_TOKEN` constant or the
  `wp_mcp_ai_media_worker_token` option). `/api/health` stays public and
  minimal; `/api/health/full` is authenticated.
- **SSRF guard:** user-supplied URLs are validated (protocol allowlist,
  private/reserved-range blocklist incl. IPv6 and obfuscated forms, DNS
  resolution checks) before any fetch or Puppeteer navigation.
- **Puppeteer:** Chromium runs **with its sandbox** (`--no-sandbox` is
  stripped even if passed via `PUPPETEER_ARGS`); rendered-page requests are
  intercepted and re-validated; downloads denied; launches capped.
- **Rate limiting:** global + per-route-group limits, env-tunable.
- **Hardening:** Helmet headers, restricted CORS (`ALLOWED_ORIGINS`), 10 MB
  JSON body limit, structured request logs (no secrets), no stack traces in
  production responses, graceful shutdown.

All environment variables are documented in [.env.example](.env.example).

## Multi-Tenant Mode (v2.4.0+)

Optional shared-worker mode for serving **multiple WordPress sites** from one
instance. Set `SITE_TOKENS` (JSON map of site slug → token) plus
`AUTH_MODE=strict`; every site then gets:

- its own token (per-site `WP_MEDIA_WORKER_TOKEN` — the plugin already sends
  `X-Site-Token` and `X-Site-Url`, no plugin changes needed),
- a namespaced scratch filesystem (`TEMP_ROOT/sites/<slug>/`) with strict
  caller-supplied path checks (`403 path_not_allowed`),
- site-scoped Redis queue keys and workflow status,
- per-site rate-limit budgets (`RATE_LIMIT_IMAGE_SITE-A=60` overrides),
- audit logs tagged `site=<slug>` with `X-Site-Url` change warnings.

PDF routes (`/api/pdf/extract`, `/api/pdf/render`) accept multipart file
uploads so managed hosts without a shared volume can still use them.
Single-tenant deployments are unaffected. Full design: proposal
[026](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/alpha-working/docs/project/proposals/026-media-worker-multi-tenancy-sidecar-proposal.md).

### Per-Site Provider Keys & Observability (Phase 2, v2.5.0)

- **`SITE_PROVIDER_KEYS`** — JSON map of site slug → credential object
  (`openai_api_key`, `gemini_api_key`, `firefly_client_id`, social tokens, …)
  resolved per tenant before falling back to the shared pool;
  `PROVIDER_KEYS_STRICT=1` disables the shared-pool fallback for hard
  isolation.
- **Per-site usage counters** — `tenants.usage` tracks provider usage per
  site on image/social routes.
- **Grouped temp TTLs** — `TEMP_TTL_UPLOAD/VIDEO/BROWSER/DOC` per-group
  lifetimes with storage stats.
- **Cluster warnings + k6 kit** — boot warnings on PM2 cluster mode;
  `bin/load-test/` k6 load tests with a split decision table.

Full spec: proposal
[027](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/alpha-working/docs/project/proposals/027-media-worker-multi-tenancy-phase2-spec.md)
(implemented, PR #5868).

### Operational Scale (Phase 3, v3.0.0)

- **WordPress multisite per-blog tokens** — additive option chain in the
  plugin sidecar client.
- **Usage Reporter** — plugin-side daily cron snapshots `tenants.usage`
  into an option and fires `wp_mcp_ai_media_worker_usage_updated`
  (opt-in, off by default).
- **Env-var merges** — `SITE_TOKEN_<SLUG>` / `SITE_PROVIDER_KEYS_<SLUG>`
  merge over the JSON maps for platform env-size limits (env wins).
- **Opt-in Redis rate-limit store** — `RATE_LIMIT_REDIS=1` with
  `rate-limit-redis` optional dependency; required for PM2 cluster mode.
- **`PROVIDER_KEYS_FILE` hot-reload** — watched JSON file with atomic
  replace; malformed updates are rejected and the previous map stays
  active. On Cloudways Velocity, deployments delete files not in the repo —
  keep this file in the app's persistent storage folder (or use the
  `SITE_PROVIDER_KEYS*` env vars instead).
- **Strict-path note** — single-tenant PDF path checks stay permissive;
  set `STRICT_PATHS=1` to enforce the site namespace now (boot notice
  included). With `STRICT_PATHS=1` (or `STRICT_PDF_PATHS=1`), an explicit
  `TEMP_ROOT` becomes the allowlisted sandbox root in single-tenant mode,
  so Docker shared-volume deployments can opt into enforcement without
  moving mounts (proposal 028, Q5 — default flip re-deferred to worker
  4.0.0).

Full plan: proposal
[028](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/alpha-working/docs/project/proposals/028-media-worker-phase3-proposal.md).

## Documentation

- [Sidecar Architecture & Implementation Report](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/alpha-working/docs/project/proposals/media-worker-sidecar-proposal.md)
- [Docker Setup Guide](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/alpha-working/docs/operations/deployment/media-worker-docker-setup.md)
- [Cloudways Velocity Setup Guide](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/alpha-working/docs/operations/deployment/media-worker-velocity-setup.md)
- [Cloud Deployment & Security Plan](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/alpha-working/docs/project/proposals/025-media-worker-cloud-deployment-security-implementation-plan.md)
- [Multi-Tenancy Sidecar Proposal (Phase 1)](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/alpha-working/docs/project/proposals/026-media-worker-multi-tenancy-sidecar-proposal.md)
- [Phase 2 Spec — Per-Site Provider Keys & Scale Guide](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/alpha-working/docs/project/proposals/027-media-worker-multi-tenancy-phase2-spec.md)
- [Phase 3 Proposal — Scale Without Breaking Changes](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/alpha-working/docs/project/proposals/028-media-worker-phase3-proposal.md)
- [Load-Test Kit (k6)](bin/load-test/README.md)

## Repository Sync

This folder is mirrored one-way to the standalone repo
[nvdigitalsolutions/mcp-ai-wpoos-media-worker](https://github.com/nvdigitalsolutions/mcp-ai-wpoos-media-worker)
via the `sync-media-worker.yml` git-subtree GitHub Action. Changes committed
directly to the standalone repo are overwritten by the next sync — contribute
changes through the monorepo instead.

## Credits

All third-party npm packages are declared in `package.json`. The v2.2.0
security release added **helmet** ^8.0.0 (MIT, security headers) and
**express-rate-limit** ^7.5.0 (MIT, rate limiting). The full per-package
license table lives in the monorepo root [`CREDITS.md`](https://github.com/nvdigitalsolutions/mcp-ai-wpoos/blob/alpha-working/CREDITS.md)
under *"JavaScript Dependencies — Add-ons → addons/media-worker/"*.
