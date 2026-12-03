# Implementation Plan — Kitesurf Render Backend (Proposal 178)

**Companion to:** [`178-kitesurf-render-backend-proposal.md`](./178-kitesurf-render-backend-proposal.md)
**Research basis:** [`178-kitesurf-render-backend-research.md`](./178-kitesurf-render-backend-research.md)
**Date:** 2026-12-03
**Status:** ✅ PHASE 0 MEASURED — G0 **GO** on Docker (2026-12-03); Phases 1–3 and 5 PDF implemented; Phase 4 Cloudflare deployment pending.

| Phase | State | Deliverable |
|---|---|---|
| 0 — Measure | ✅ Docker measured; G0 GO | Docker profile, probe harness, capability matrix, benchmark |
| 1 — One contract | ✅ Implemented | Media-worker compat dispatcher + normalized response |
| 2 — Kitesurf backend | ✅ Implemented | `RENDER_BACKEND`, settle adapter, egress filter, breaker |
| 3 — Storefront endpoint | ✅ Implemented | `withBrowser()` in `render.ts` + `ops.ts` |
| 4 — Cloudflare upstream | ⏳ Runbook only; deployment pending | Pinned Kitesurf Worker + Access + caps + runbook |
| 5 — Optional PDF/forge | ✅ PDF implemented; forge/MCP gates stay on Chromium | PDF behind the backend switch; design capture unchanged |
| 6 — Docs & ops | ✅ Implemented | Deployment docs, skill updates, index, runbook |

**Implemented in this change (2026-12-03):** the canonical media-worker contract + legacy dispatcher; the Kitesurf backend with settle (plus the 500 ms quiet window), egress filter, breaker and health; the raw-CDP PDF bridge; the storefront `withBrowser()` helper and the two render paths; the Docker `render` profile pinned to `2026.11.15`; the probe/bench harness and fixtures; the opt-in `kitesurf-probe` CI job and integration suite; the deployment runbook and the docs/skill/index updates; 39 render-related unit assertions and a storefront env test.

**Measured (2026-12-03):** Docker `2026.11.15` passes C1–C15: C1–C3, C6–C7, C9, C11–C13 required checks green; C4, C5, C8, C10, C14 also pass. Warm screenshot p50 ≈ 300 ms, p95 ≈ 424–565 ms; PDF ≈ 142–166 ms / 9,281 B; container RSS 637.5 MiB / 2 GiB after 100+ renders; 8/8 concurrent renders succeeded. Evidence: `docs/operations/deployment/kitesurf-probe-results.md`.

**Not done / intentionally pending:** the Cloudflare Worker has not been deployed or measured (Phase 4); the Cloudflare tier's capability matrix is therefore empty. Do not mark Phase 4 complete until that run exists.

---

## 0. Shape of the work

### 0.1 Ordering rules

1. **Phase 1 is independent and shippable alone.** It fixes the contract mismatch between the two Pro tools and the in-repo media worker. If Kitesurf is rejected at G0, Phase 1 still lands.
2. **Phase 0 gates Phases 2–4.** No Kitesurf integration code is merged before the capability matrix passes on the target tier.
3. **Default stays Chromium.** Every phase is additive; `RENDER_BACKEND` unset preserves today's behaviour.
4. **No PHP changes are required.** If a phase appears to need one, stop and re-check the contract.
5. **No new facade.** The media worker is the facade (auth, rate limits, SSRF guard, path containment, Puppeteer). The only new deployment artefact is the upstream engine.

### 0.2 Phase dependencies

| Phase | Depends on | Blocks |
|---|---|---|
| 0 | OQ-2 (where Docker lives) | 2, 3, 4 |
| 1 | — | 2 (the backend plugs into the normalized handlers) |
| 2 | 0, 1 | 3 (optional), 5 |
| 3 | 0 | 5 |
| 4 | 0, OQ-5 | 5 |
| 5 | 2/3/4 + measured matrix | — |
| 6 | Any shipped phase | — |

### 0.3 Ground truth to re-verify before starting

Run these before writing code; record the outputs in the Phase 0 results file.

```bash
# The two PHP payload shapes the dispatcher must accept
grep -n "api/browser" addons/pro/includes/tools/capture/class-wp-mcp-ai-tool-web-browser.php
grep -n "api/browser" addons/pro/includes/tools/capture/class-wp-mcp-ai-tool-capture-webpage-screenshot.php

# The in-repo routes the dispatcher must sit beside
grep -n "browserRouter.post" addons/media-worker/src/routes/browser.js

# The existing security controls that must not be weakened
grep -n "validatePublicUrl\|hardenPage\|launchHardenedBrowser" addons/media-worker/src/routes/browser.js addons/media-worker/src/utils/browser.js

# The current render paths
sed -n '1,80p' examples/nvoos-astro-velocity/src/lib/design-import/render.ts
sed -n '215,265p' examples/nvoos-astro-velocity/mcp/tools/ops.ts
```

Expected facts (from the research pass): both PHP tools post to `{service_url}/api/browser`; the media worker mounts `/screenshot` and `/pdf` under `/api/browser`; `launchHardenedBrowser()` keeps the sandbox; `hardenPage()` intercepts requests and denies downloads; `render.ts` uses `chromium.launch()` and returns `null` on failure.

---

## 1. Phase 0 — Measure before building

### 1.1 Deliverables

| Artefact | Path | Purpose |
|---|---|---|
| Docker profile | `docker-compose.yml` (root) under `profiles: ["render"]` | Opt-in local/CI engine |
| Engine notes | `docker/kitesurf/README.md` | Pin, run, stop, security warning |
| Probe harness | `addons/media-worker/scripts/probe-kitesurf.mjs` | The C1–C15 matrix |
| Fixtures | `addons/media-worker/scripts/fixtures/kitesurf/*.html` | Basic, styled, JS, service worker, WASM, iframe |
| Results | `docs/operations/deployment/kitesurf-probe-results.md` | Generated evidence, committed |
| Benchmark | `addons/media-worker/scripts/bench-kitesurf.mjs` | Latency, memory, concurrency |

### 1.2 Docker profile

Add to the root `docker-compose.yml`, alongside the existing `tools` profile:

```yaml
  kitesurf:
    # Pin by digest in the implementation PR — never :latest.
    image: ghcr.io/cloudflare/kitesurf@sha256:REPLACE_WITH_DIGEST
    container_name: oos-kitesurf
    profiles: ["render"]
    ports:
      - "127.0.0.1:8787:8787"
    extra_hosts:
      - "host.docker.internal:host-gateway"   # Linux; harmless on Docker Desktop
    environment:
      KITESURF_NATIVE_EVAL: "1"               # V8 eval, as the published image defaults
      # Fixture runs only. Set it in the shell for that run, never in a shared env.
      KITESURF_ALLOW_PRIVATE_NETWORK: "${KITESURF_ALLOW_PRIVATE_NETWORK:-}"
    mem_limit: 2g
    restart: unless-stopped
```

Commands:

```bash
docker compose --profile render up -d kitesurf
curl -fsS http://127.0.0.1:8787/health
docker compose --profile render logs -f kitesurf
docker compose --profile render down
```

Fixture mode needs private egress to reach the host fixture server. Enable it **for that run only**:

```bash
KITESURF_ALLOW_PRIVATE_NETWORK=1 docker compose --profile render up -d kitesurf
```

Security mode must run without it.

Security note in `docker/kitesurf/README.md`, verbatim in spirit: **the Docker image is not a hardened sandbox; it is for trusted targets only (own storefront, fixtures). Never open an untrusted public URL with it.**

### 1.3 Probe harness

`addons/media-worker/scripts/probe-kitesurf.mjs` runs under the media worker's own dependency tree (Puppeteer 25.x) with `node --experimental-...` not required.

```js
// Shape, not the final file.
import puppeteer from 'puppeteer';

const endpoint = process.env.KITESURF_CDP_ENDPOINT || 'ws://127.0.0.1:8787/devtools/browser';
const fixtureBase = process.env.KITESURF_FIXTURE_BASE || 'http://host.docker.internal:4173';
const headers = process.env.KITESURF_CDP_CLIENT_ID
  ? {
      'CF-Access-Client-Id': process.env.KITESURF_CDP_CLIENT_ID,
      'CF-Access-Client-Secret': process.env.KITESURF_CDP_CLIENT_SECRET,
    }
  : undefined;

const browser = await puppeteer.connect({ browserWSEndpoint: endpoint, headers });
const results = [];

async function check(id, name, fn) {
  const started = Date.now();
  try {
    const detail = await fn();
    results.push({ id, name, ok: true, ms: Date.now() - started, detail });
  } catch (err) {
    results.push({ id, name, ok: false, ms: Date.now() - started, error: String(err?.message || err) });
  }
}

// C1 navigate, C2 screenshot, C3 content, C4 setContent, C5 pdf, C6 viewport,
// C7 settle, C8 evaluate, C9 outbound filter, C10 storage state,
// C11 private network, C12 file scheme, C13 redirect-to-private, C14 service worker.
```

Rules for the harness:

- **One page per check**, closed in `finally`.
- **Two modes**, because C11–C13 and local fixtures conflict:
  - `--mode=fixtures` (Docker, `KITESURF_ALLOW_PRIVATE_NETWORK=1`): C1–C10, C14. C11–C13 marked `N/A`.
  - `--mode=security` (Docker default, no private-network override): C11–C13 against public/operator-supplied targets.
  - `--mode=cloudflare`: the full matrix after Phase 4.
- **C7 settle** calls `Kitesurf.hasPendingCriticalResources` and `Kitesurf.getPageState` directly; record both shapes. Normalise the union (`{pending}` vs `{byTarget}`).
- **C9 egress** calls `Kitesurf.setOutboundFilters` with only the fixture host allowed, then navigates a page that loads a second host; assert the second request is blocked. A rejected filter call (`{ok:false}`) is a fail.
- **C13 redirect** needs a public redirector; take `PROBE_REDIRECT_URL` from the operator and skip with a recorded `SKIP` if unset. Do not invent an external dependency in CI.
- Output both JSON (`--json`) and the Markdown results table.

### 1.4 Fixtures

| Fixture | Checks |
|---|---|
| `basic.html` | C1, C2, C3 |
| `styled.html` | C2, C6, font rendering |
| `js.html` (mutates DOM after 1 s) | C3, C7 |
| `sw.html` (registers a service worker, then fetches) | C14 |
| `wasm.html` (compiles a tiny module at runtime) | Docker vs Cloudflare difference |
| `slow.html` (delays a critical resource) | C7 timeout/degraded path |
| `iframe.html` (third-party child frame) | C9 filter coverage |

Fixtures are served by a tiny static server on the host (`npx http-server` is not a repo dependency; use a 30-line `node:http` server inside the harness, started and stopped by it). **Bind it to `0.0.0.0`, not `127.0.0.1`**, or the container cannot reach `host.docker.internal`.

### 1.5 Benchmark protocol

`bench-kitesurf.mjs` records:

- cold connect, first render, warm renders (20×);
- full-page screenshot bytes and p50/p95;
- PDF pages and bytes (if C5 passes);
- container RSS after 100 renders;
- 1/2/4/8 concurrent renders: success rate, p95, crash count;
- renderer version from `Kitesurf.getSessionInfo().buildVersion`.

Write the numbers into the results file. **Do not** use SSIM against Chromium.

### 1.6 Gate G0

Adopt a tier only if **all** of the following pass:

- C1 navigate, C2 screenshot, C3 content;
- C6 viewport, C7 settle;
- C9 outbound filter (including fail-closed on a rejected filter);
- C11 private network blocked, C12 `file:` blocked, C13 redirect-to-private blocked;
- no OOM at the intended concurrency.

C4 (`setContent`), C5 (PDF), C8 (evaluate), C10 (storage state), C14 (service worker) are **tier-specific** and may be documented as unsupported without blocking the screenshot path.

If G0 fails on Docker: stop Phase 2. If it fails on Cloudflare: keep the Docker tier for trusted targets and evaluate Browser Run for untrusted public targets (OQ-1).

### 1.7 Exit criteria

- [x] Docker profile is implemented and documented.
- [x] Probe harness runs in CI as a non-blocking job and in release checks as a blocking job.
- [x] Results file contains a pass/fail row for C1–C15 per measured tier (Cloudflare pending Phase 4).
- [x] G0 decision recorded in the proposal status line.
- [x] No production behaviour changed (default remains Chromium).

---

## 2. Phase 1 — One render contract

**Goal:** both PHP payload shapes work against the in-repo media worker, and every response carries renderer metadata. No Kitesurf yet.

### 2.1 Refactor the routes

`addons/media-worker/src/routes/browser.js` currently defines two inline async handlers. Extract them into named functions without changing their bodies:

```js
async function screenshotHandler(req, res) { /* existing body */ }
async function pdfHandler(req, res) { /* existing body */ }

browserRouter.post('/screenshot', screenshotHandler);
browserRouter.post('/pdf', pdfHandler);
```

Then add the compatibility dispatcher:

```js
browserRouter.post('/', (req, res, next) => {
  const normalized = normalizeLegacyRequest(req.body || {});
  if (!normalized.ok) {
    return res.status(normalized.status).json({ success: false, error: normalized.error });
  }
  req.body = normalized.body;
  return normalized.action === 'pdf' ? pdfHandler(req, res, next) : screenshotHandler(req, res, next);
});
```

### 2.2 Translation module

New `addons/media-worker/src/utils/render-contract.js`:

```js
const ACTIONS = new Set(['screenshot', 'pdf', 'navigate', 'extract']);

export function normalizeLegacyRequest(body) {
  const action = String(body.action || 'screenshot').toLowerCase();
  if (!ACTIONS.has(action)) {
    return { ok: false, status: 400, error: `unsupported action: ${action}` };
  }
  if (action === 'navigate' || action === 'extract') {
    // Honest: no in-repo consumer needs these yet.
    return { ok: false, status: 501, error: `action not implemented: ${action}` };
  }

  const options = action === 'pdf'
    ? normalizePdfOptions(body)
    : normalizeScreenshotOptions(body);

  return {
    ok: true,
    action,
    body: {
      url: body.url,
      html: body.html,
      outputPath: body.output_path || body.outputPath,
      options,
    },
  };
}

function normalizeScreenshotOptions(body) {
  const legacy = body.screenshot_options || {};
  const viewport = body.viewport || {};
  return {
    width: numberOr(viewport.width, legacy.width, 1280),
    height: numberOr(viewport.height, legacy.height, 800),
    fullPage: boolOr(legacy.full_page, legacy.fullPage, true),
    format: String(legacy.type || legacy.format || 'png').toLowerCase(),
    quality: optionalNumber(legacy.quality),
    timeout: numberOr(body.timeout, 30000),
  };
}

function normalizePdfOptions(body) {
  const legacy = body.pdf_options || {};
  return {
    format: String(legacy.format || 'A4'),
    printBackground: boolOr(legacy.print_background, legacy.printBackground, true),
    landscape: boolOr(legacy.landscape, false),
    margin: legacy.margin || { top: '20mm', bottom: '20mm', left: '15mm', right: '15mm' },
    timeout: numberOr(body.timeout, 30000),
  };
}
```

Note the key cases: the `web_browser` tool sends `screenshot_options.full_page`; the `capture_webpage_screenshot` tool sends `screenshot_options.full_page` **and** a separate `viewport`; both send `timeout` in milliseconds. The canonical handler expects `options.width/height/fullPage/format/quality/timeout`.

### 2.3 Response normalisation

Add to the same module:

```js
export function withRendererMeta(result, meta = {}) {
  return {
    ...result,
    renderer: meta.renderer || 'chromium',
    renderer_version: meta.rendererVersion || process.env.RENDERER_VERSION || 'unknown',
    settle: meta.settle || null,
    timings: meta.timings || null,
  };
}
```

Apply it in both handlers before `res.json(...)`. Do not remove or rename existing keys (`success`, `output_path`, `size`, `format`, `b64`, `mime`).

### 2.4 Tests

New `addons/media-worker/src/utils/render-contract.test.js` (node:test):

| Test | Fixture |
|---|---|
| `web_browser` screenshot payload | `{url, action:"screenshot", wait_for:"load", timeout:30000, screenshot_options:{full_page:true,type:"png"}}` |
| `capture_webpage_screenshot` payload | `{url, action:"screenshot", screenshot_options:{full_page:true,type:"png",quality:80}, viewport:{width:1280,height:800}, timeout:30000}` |
| PDF payload | `{url, action:"pdf", pdf_options:{format:"A4",landscape:false}}` |
| Unknown action | `{url, action:"submit"}` → 400 |
| Known-but-unimplemented | `{url, action:"extract"}` → 501 |
| Defaults | Empty options → 1280×800, full page, PNG, 30 s |

Also add a route-level test with a fake `req`/`res` that asserts the dispatcher calls the right handler and never reaches the network. Keep it dependency-free.

### 2.5 Validation

```bash
cd addons/media-worker
npm test
node -e "import('./src/utils/render-contract.js').then(m => console.log(m.normalizeLegacyRequest({url:'https://example.com',action:'screenshot',screenshot_options:{full_page:true,type:'png'}})))"
```

Manual curl against a local worker (Chromium backend):

```bash
curl -sS -X POST http://127.0.0.1:3100/api/browser \
  -H 'Content-Type: application/json' \
  -d '{"url":"https://example.com","action":"screenshot","screenshot_options":{"full_page":true,"type":"png"}}' | jq '{success,renderer,size,mime}'
```

### 2.6 Rollback

Remove the `POST /` route and the translation module. The canonical subroutes are untouched, so rollback is one route deletion.

### 2.7 Exit criteria

- [ ] Both PHP fixtures pass through the dispatcher.
- [ ] Response keys are a superset of today's keys.
- [ ] `renderer: "chromium"` appears on every browser response.
- [ ] No PHP file changed.
- [ ] Existing media-worker tests pass.

---

## 3. Phase 2 — Kitesurf backend in the media worker

**Goal:** `RENDER_BACKEND=kitesurf` uses the engine, with the settle adapter, the engine egress filter, a breaker, and a fallback. Default remains Chromium.

### 3.1 New modules

| Module | Responsibility |
|---|---|
| `src/utils/render-backend.js` | Backend selection, connect, lifecycle, metadata |
| `src/utils/render-settle.js` | Kitesurf settle adapter, Chromium `networkidle0` preserved |
| `src/utils/render-egress.js` | Regex construction + `Kitesurf.setOutboundFilters` |
| `src/utils/render-breaker.js` | Consecutive-failure breaker + cooldown |

### 3.2 Backend selection and lifecycle

```js
// src/utils/render-backend.js
import puppeteer from 'puppeteer';
import { launchHardenedBrowser } from './browser.js';
import { applyEgressFilter } from './render-egress.js';
import { getBreaker } from './render-breaker.js';

export function selectBackend() {
  const configured = (process.env.RENDER_BACKEND || 'chromium').toLowerCase();
  if (configured !== 'auto') return configured;
  return getBreaker().isOpen() ? 'chromium' : 'kitesurf';
}

export async function withRenderBrowser(run) {
  const backend = selectBackend();

  if (backend === 'kitesurf') {
    let browser;
    try {
      browser = await connectKitesurf();
      const meta = await describeKitesurf(browser);
      return await run(browser, meta);
    } catch (err) {
      getBreaker().fail();
      if ((process.env.RENDER_FALLBACK || 'none') === 'chromium') {
        return runWithChromium(run, { fallbackFrom: 'kitesurf', error: String(err?.message || err) });
      }
      throw err;
    } finally {
      if (browser) await browser.close().catch(() => {});
    }
  }

  return runWithChromium(run, {});
}

async function runWithChromium(run, extra) {
  const browser = await launchHardenedBrowser();
  try {
    return await run(browser, { renderer: 'chromium', ...extra });
  } finally {
    await browser.close().catch(() => {});
  }
}

async function connectKitesurf() {
  const endpoint = process.env.KITESURF_CDP_ENDPOINT;
  if (!endpoint) throw new Error('KITESURF_CDP_ENDPOINT is required when RENDER_BACKEND=kitesurf');
  const browser = await puppeteer.connect({
    browserWSEndpoint: endpoint,
    headers: accessHeaders(),
    timeout: Number(process.env.KITESURF_CONNECT_TIMEOUT_MS || 15000),
  });
  getBreaker().success();
  return browser;
}

function accessHeaders() {
  const id = process.env.KITESURF_CDP_CLIENT_ID;
  const secret = process.env.KITESURF_CDP_CLIENT_SECRET;
  return id && secret
    ? { 'CF-Access-Client-Id': id, 'CF-Access-Client-Secret': secret }
    : undefined;
}

async function describeKitesurf(browser) {
  const page = await browser.newPage();
  try {
    const client = await page.createCDPSession();
    const info = await client.send('Kitesurf.getSessionInfo', {});
    return {
      renderer: 'kitesurf',
      rendererVersion: info?.buildVersion || 'unknown',
      environment: info?.environment || 'unknown',
    };
  } finally {
    await page.close().catch(() => {});
  }
}

export { applyEgressFilter };
```

Notes:

- `browser.close()` on a CDP-connected browser clears created contexts and disconnects; the remote engine stays up.
- `describeKitesurf()` creates and closes one page. It is cheap, and it gives the version for every response. If it proves too expensive, cache it per process with a 5-minute TTL.
- The breaker only counts **connection/transport** failures, not page-level errors (a legitimate 404 must not open it).

### 3.3 Settle adapter

```js
// src/utils/render-settle.js
// Shipped 2026-12-03: a quiet window is required because the engine signals
// cannot see bare timers (C7 failed with a two-poll check).
export async function settlePage(page, backend, { timeoutMs = 30000, pollMs = 100, quietMs = 500 } = {}) {
  if (backend !== 'kitesurf') {
    // Chromium already waited in page.goto({ waitUntil: 'networkidle0' }).
    // Do not add a second wait; changing Chromium behaviour is not this phase's job.
    return { strategy: 'networkidle', ms: 0, degraded: false };
  }

  const client = await page.createCDPSession();
  const started = Date.now();
  let lastSeq = null;
  let lastPending = null;
  let lastChangeAt = started;
  let stable = 0;

  while (Date.now() - started < timeoutMs) {
    const pendingRes = await client.send('Kitesurf.hasPendingCriticalResources', {}).catch(() => null);
    const pending = pendingFrom(pendingRes);
    const state = await client.send('Kitesurf.getPageState', {}).catch(() => null);
    const seq = typeof state?.seq === 'number' ? state.seq : 0;
    const now = Date.now();

    if (pending !== lastPending) {
      lastPending = pending;
      lastChangeAt = now;
    }

    if (seq === lastSeq) stable += 1;
    else { lastSeq = seq; stable = 0; lastChangeAt = now; }

    if (!pending && stable >= 2 && now - lastChangeAt >= quietMs) {
      return { strategy: 'kitesurf-critical-resources', ms: now - started, degraded: false };
    }
    await new Promise((resolve) => setTimeout(resolve, pollMs));
  }

  return { strategy: 'kitesurf-timeout', ms: Date.now() - started, degraded: true };
}
```

`KITESURF_SETTLE_QUIET_MS` overrides the 500 ms default. The window matches the order of magnitude of the industry-standard `networkidle` quiet period, and it is the only thing that lets a short post-load timer run before capture (measured C7: 555–561 ms).

### 3.4 Egress filter

```js
// src/utils/render-egress.js
export async function applyEgressFilter(page, { allowHosts = [] } = {}) {
  if (!allowHosts.length) {
    throw Object.assign(new Error('egress allowlist is empty'), { status: 400 });
  }

  const client = await page.createCDPSession();
  const patterns = allowHosts.map((host) => hostPattern(host));
  const res = await client.send('Kitesurf.setOutboundFilters', {
    allowRequestPattern: patterns,
    rejectRequestPattern: ['^file:'],
  });

  if (!res || res.ok !== true) {
    // Fail closed: never render without the filter.
    throw Object.assign(
      new Error(`Kitesurf rejected the outbound filter: ${res?.error || 'unknown'}`),
      { status: 502 }
    );
  }

  return { patterns, ok: true };
}

function hostPattern(host) {
  const escaped = host.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  // Host plus subdomains, http(s), optional port, path boundary.
  return `^https?://([a-z0-9-]+\\.)*${escaped}(?::\\d+)?(?:/|$)`;
}
```

Rules:

- The entry guard remains the authoritative rejection for non-http(s) and `file:`; the engine filter is additive. C12 measures whether the filter also covers scheme.
- `allowHosts` = the target URL's host + `RENDER_ASSET_HOSTS` (comma-separated). Never take it from the caller.
- For `html`/`setContent` requests there is no navigation host: `RENDER_ASSET_HOSTS` must be configured explicitly, or the render is rejected. Do not default to "allow all".
- Do **not** reject `^data:` by default; inline images and fonts commonly use it. Reject `^file:` always.
- The engine's filter is connection-scoped; apply it once after connect (or per page if the CDP session scopes it). The probe (C9) determines which; record it.
- A rejected or failed filter is fatal. There is no "render without the filter" branch.

### 3.5 Breaker

```js
// src/utils/render-breaker.js
const state = { failures: 0, openUntil: 0 };

export function getBreaker() {
  const threshold = Number(process.env.RENDER_BREAKER_THRESHOLD || 3);
  const cooldown = Number(process.env.RENDER_BREAKER_COOLDOWN_MS || 60000);

  return {
    isOpen() { return Date.now() < state.openUntil; },
    fail() {
      state.failures += 1;
      if (state.failures >= threshold) {
        state.openUntil = Date.now() + cooldown;
        state.failures = 0;
      }
    },
    success() { state.failures = 0; },
    reset() { state.failures = 0; state.openUntil = 0; },
    status() { return { ...state, threshold, cooldown }; },
  };
}
```

Expose `status()` on the media worker's health endpoint (if it has one) or a new `GET /api/browser/health` that reports `{ backend, breaker, endpointConfigured }` without leaking the endpoint URL.

### 3.6 Wire the handlers

In each handler:

```js
const meta = {};
const result = await withRenderBrowser(async (browser, rendererMeta) => {
  Object.assign(meta, rendererMeta);
  const page = await browser.newPage();

  if (meta.renderer === 'kitesurf') {
    await applyEgressFilter(page, { allowHosts: allowHostsFor(url) });
  } else {
    await hardenPage(page);
  }

  if (options.width || options.height) {
    await page.setViewport({ width: options.width || 1280, height: options.height || 800 });
  }

  if (url) {
    // Parity rule: Chromium keeps its existing wait; only Kitesurf switches.
    const waitUntil = meta.renderer === 'kitesurf' ? 'domcontentloaded' : 'networkidle0';
    await page.goto(url, { waitUntil, timeout: options.timeout || 30000 });
  } else {
    const waitUntil = meta.renderer === 'kitesurf' ? 'domcontentloaded' : 'networkidle0';
    await page.setContent(html, { waitUntil });
  }

  const settle = await settlePage(page, meta.renderer, { timeoutMs: options.timeout || 30000 });
  meta.settle = settle;

  // capture...
  return { /* result */ };
});

res.json(withRendererMeta(result, meta));
```

Compatibility detail: `page.setViewport` exists in both Puppeteer and Playwright; the media worker uses Puppeteer, so the call shape is unchanged. `page.goto` options are Puppeteer's.

`hardenPage()` remains the Chromium path. On Kitesurf, wrap it in a probe-gated branch: if C14 passes, run it; if not, record `harden: "engine-filter-only"` and rely on the engine filter. Do not silently skip without metadata.

### 3.7 Tests

| Test file | Coverage |
|---|---|
| `src/utils/render-backend.test.js` | Backend selection; `auto` + open breaker; fallback only when configured; endpoint missing throws |
| `src/utils/render-settle.test.js` | Pending true→false; seq changing→stable; timeout degradation; union response shapes |
| `src/utils/render-egress.test.js` | Host pattern escaping; subdomain match; empty allowlist rejected; `{ok:false}` fails closed |
| `src/utils/render-breaker.test.js` | Threshold, cooldown, reset, status |
| `test/integration/kitesurf.test.js` (opt-in) | Screenshot, PDF, setContent, settle, egress block against a real endpoint |

Integration tests are skipped unless `KITESURF_TEST_ENDPOINT` is set; they are not part of the default `npm test`.

### 3.8 Security tests (new)

| Vector | Expected |
|---|---|
| `http://127.0.0.1:8787/health` | 400 `URL host is not publicly routable` |
| `http://10.0.0.1/` | 400 |
| `http://169.254.169.254/latest/meta-data/` | 400 |
| `http://[::1]/` | 400 |
| `http://2130706433/` (decimal 127.0.0.1) | 400 |
| `http://0x7f000001/` (hex) | 400 |
| `file:///etc/passwd` | 400 |
| `https://user:pass@example.com/` | 400 (credential URL) |
| Public URL redirecting to a private address | Blocked at final destination |
| `Kitesurf.setOutboundFilters` returns `{ok:false}` | 502, no render |

### 3.9 Validation

```bash
cd addons/media-worker
npm test

# Against the Docker engine
KITESURF_TEST_ENDPOINT=ws://127.0.0.1:8787/devtools/browser npm test

# Contract, end to end
RENDER_BACKEND=kitesurf KITESURF_CDP_ENDPOINT=ws://127.0.0.1:8787/devtools/browser \
  node src/index.js
curl -sS -X POST http://127.0.0.1:3100/api/browser/screenshot \
  -H 'Content-Type: application/json' \
  -d '{"url":"https://example.com","options":{"width":1280,"height":800,"fullPage":true,"format":"png"}}' \
  | jq '{success,renderer,renderer_version,settle,size}'
```

### 3.10 Rollback

Set `RENDER_BACKEND=chromium` (or unset it) and restart. No code change. If a code rollback is needed, the backend module is only imported by `browser.js`.

### 3.11 Exit criteria

- [ ] `RENDER_BACKEND=chromium` behaviour is byte-for-byte today's (same routes, same keys).
- [ ] `RENDER_BACKEND=kitesurf` passes the contract fixtures and the security suite.
- [ ] Egress failure fails closed.
- [ ] Breaker/fallback drill recorded.
- [ ] No PHP change.

---

## 4. Phase 3 — Astro storefront rendered capture

**Goal:** the production artifact captures via an endpoint without shipping a browser; `playwright-core` is the client; unset behaviour is unchanged.

### 4.1 Shared helper

First, add the client to the **existing** `dependencies` block in `examples/nvoos-astro-velocity/package.json` (do not replace the other dependencies):

```json
"dependencies": {
  "playwright-core": "^1.65.2"
}
```

`playwright-core` is the client-only package: no browser-install hook, ~14 MB unpacked, same `connectOverCDP` API. `@playwright/test` stays in `devDependencies`. Do not add the full `playwright` package to production; it is the one with the browser install step.

New `examples/nvoos-astro-velocity/src/lib/render/browser.ts`:

```ts
// SPDX-License-Identifier: MIT
import { createRequire } from 'node:module';
import type { Browser } from 'playwright-core';

export function renderEndpoint(): string | undefined {
  const value = process.env.NVOOS_RENDER_CDP_ENDPOINT?.trim();
  return value || undefined;
}

export function accessHeaders(): Record<string, string> | undefined {
  const id = process.env.NVOOS_RENDER_CDP_CLIENT_ID;
  const secret = process.env.NVOOS_RENDER_CDP_CLIENT_SECRET;
  return id && secret
    ? { 'CF-Access-Client-Id': id, 'CF-Access-Client-Secret': secret }
    : undefined;
}

export async function withBrowser<T>(run: (browser: Browser) => Promise<T>): Promise<T> {
  const require = createRequire(import.meta.url);
  const chromium = loadChromium(require);
  const endpoint = renderEndpoint();

  const browser = endpoint
    ? await chromium.connectOverCDP(endpoint, {
        headers: accessHeaders(),
        timeout: Number(process.env.NVOOS_RENDER_CDP_TIMEOUT_MS || 15000),
      })
    : await chromium.launch();

  try {
    return await run(browser);
  } finally {
    await browser.close();
  }
}

function loadChromium(require: NodeRequire) {
  // Dev: `playwright`. Production: `playwright-core` (client only, no browser install).
  for (const id of ['playwright', 'playwright-core']) {
    try { return require(id).chromium; } catch { /* try the next client */ }
  }
  throw new Error('no Playwright client available');
}
```

### 4.2 `render.ts`

Replace the direct `chromium.launch()` with `withBrowser`, preserving the honest `null` degrade. Update the file's header comment: its current "playwright is absent in the bundled artifact" note is the exact problem this phase fixes; the new note should say the client is `playwright-core` and the browser is remote.

```ts
export async function renderDesignSource(url: string): Promise<RenderedCapture | null> {
  try {
    return await withBrowser(async (browser) => {
      const page = await browser.newPage();
      await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 15_000 });
      const renderedHtml = await page.content();
      const computedCss = await page.evaluate(() => {
        const style = getComputedStyle(document.body);
        return `body{font-family:${style.fontFamily};font-size:${style.fontSize};color:${style.color};background-color:${style.backgroundColor}}`;
      });
      return { renderedHtml, computedCss };
    });
  } catch {
    return null;
  }
}
```

Tier rule: rendered capture is only enabled when the endpoint is the **Docker** tier or a Cloudflare tier that passed C8. If the endpoint is the Cloudflare tier and C8 failed, the caller must not set `NVOOS_MCP_FETCH_RENDER=1`.

### 4.3 `ops.ts`

Replace `chromium.launch()` with `withBrowser`, keep the lazy Playwright load inside the helper, and branch the wait so local Chromium behaviour is unchanged:

```ts
const remote = Boolean(renderEndpoint());
const shot = await withBrowser(async (browser) => {
  const page = await browser.newPage();
  await page.setViewportSize({ width, height: 720 });
  await page.goto(url, { waitUntil: remote ? 'load' : 'networkidle', timeout: 15000 });
  return page.screenshot({ fullPage: false });
});
```

`networkidle` is removed only on the remote path: it is the most likely CDP subset casualty and is already discouraged. The local path keeps today's wait. The tool returns a typed `renderer_unavailable` error if the endpoint is set but unreachable; it does not fall back to an invented image.

### 4.4 Environment

| Variable | Default | Purpose |
|---|---|---|
| `NVOOS_MCP_FETCH_RENDER` | unset | Existing opt-in for rendered capture |
| `NVOOS_MCP_SCREENSHOT` | unset | Existing opt-in for the screenshot tool |
| `NVOOS_RENDER_CDP_ENDPOINT` | unset | `ws://…/devtools/browser` or `wss://…` |
| `NVOOS_RENDER_CDP_CLIENT_ID` / `_SECRET` | unset | Access service token |
| `NVOOS_RENDER_CDP_TIMEOUT_MS` | `15000` | Connect budget |

Document in `docs/operations/deployment/nvoos-astro-velocity-setup.md` and in the `mcp-ai-wpoos-astro-storefront` skill.

### 4.5 Tests

| Test | Assertion |
|---|---|
| `tests/render-browser.test.ts` | `renderEndpoint()` trims/empty; `accessHeaders()` requires both values |
| Existing `design-import` tests | Still pass with `withBrowser` mocked/unavailable |
| Integration (`NVOOS_RENDER_CDP_ENDPOINT` set) | `renderDesignSource` returns HTML + computed CSS |
| Screenshot tool integration | Returns a PNG; endpoint unset still uses local Playwright in dev |
| Bundle assertion | `playwright-core` resolves in the artifact; `dist/` contains no browser binary |

### 4.6 Rollback

Unset `NVOOS_RENDER_CDP_ENDPOINT` and redeploy. The helper falls back to `chromium.launch()`; with `playwright-core` and no browser binary, that fails as it does today, so rendered capture returns `null` and the tool degrades honestly.

### 4.7 Exit criteria

- [ ] Production artifact captures with the endpoint set.
- [ ] Endpoint unset does not change behaviour.
- [ ] No browser binary in the bundled artifact; `playwright-core` is the client.
- [ ] `screenshot` fails with a typed error, never a blank image.
- [ ] Docs + skill updated.

---

## 5. Phase 4 — Cloudflare upstream

**Goal:** a pinned, Access-protected Kitesurf Worker that the media worker can reach. No new facade code.

### 5.1 Deploy the upstream (separate working copy)

```bash
# Not inside this repository.
git clone https://github.com/cloudflare/kitesurf.git
cd kitesurf
git checkout <release-tag-or-commit>       # never main
pnpm install --frozen-lockfile
pnpm run deploy -- --name nvoos-kitesurf-renderer --var KITESURF_PAGE_CPU_MS_CAP:15000 --var KITESURF_PAGE_WALL_MS_CAP:30000
```

Record the deployed version/commit in `docs/operations/deployment/kitesurf-renderer-setup.md`.

### 5.2 Access

1. Create a self-hosted Access application for the Worker hostname (custom domain preferred; `workers.dev` is acceptable only if Access is on before traffic).
2. Add a **Service Auth** policy for a dedicated service token.
3. Enable **strict service token authentication** if the organisation setting allows it.
4. Create the token; store `CF-Access-Client-Id` / `CF-Access-Client-Secret` in the secret store used by the media worker (never in the repo).
5. Add a WAF custom rule that blocks `/` and `/inspector/*` on the renderer hostname for machine callers (DevTools is not part of the production surface).
6. Verify:

```bash
curl -sS -o /dev/null -w '%{http_code}\n' https://renderer.example.com/health
# expect 302 to the login page, or 401/403 under strict service-token auth

curl -sS -H "CF-Access-Client-Id: $ID" -H "CF-Access-Client-Secret: $SECRET" \
  https://renderer.example.com/health
# expect 200
```

### 5.3 Media worker configuration

```bash
RENDER_BACKEND=kitesurf
KITESURF_CDP_ENDPOINT=wss://renderer.example.com/devtools/browser
KITESURF_CDP_CLIENT_ID=...
KITESURF_CDP_CLIENT_SECRET=...
KITESURF_CONNECT_TIMEOUT_MS=15000
KITESURF_SETTLE_TIMEOUT_MS=30000
RENDER_FALLBACK=chromium          # only if a Chromium path exists on the host
RENDER_ASSET_HOSTS=cdn.example.com
```

Run the Phase 0 probe in `--mode=cloudflare` and append the results.

### 5.4 Caps and budgets

| Control | Setting |
|---|---|
| Page CPU cap | `KITESURF_PAGE_CPU_MS_CAP` (start 15,000 ms) |
| Page wall cap | `KITESURF_PAGE_WALL_MS_CAP` (start 30,000 ms) |
| Media-worker concurrency | Existing `PUPPETEER_MAX_CONCURRENT` (Kitesurf consumes a browser slot) |
| Media-worker timeout | Existing per-action timeout + 10 s buffer |
| Caller rate limit | Existing `express-rate-limit` configuration |
| Cloudflare budget | Account spending limit + notification |
| Kill switch | `RENDER_BACKEND=chromium`; Access app disable; Worker delete |

### 5.5 Observability

- Workers Logs / Tail Worker on the engine; retain request outcome and timing.
- Media worker logs: `renderer`, `renderer_version`, `settle.strategy`, `settle.ms`, `timings`, `size`, `outcome`.
- Do not log full URLs when query strings may contain secrets; log `host` + a hash of the path when needed.
- Alert on: breaker open, renderer 5xx rate, p95 above target, spend above budget.

### 5.6 Load test

Use the media worker's existing k6 kit (Proposal 027) or a Node script:

- 1, 2, 4, 8 concurrent renders of a fixed storefront page;
- success rate, p50/p95, engine memory (`Kitesurf.getMemoryStats`), 429/5xx counts;
- verify no OOM and that the breaker does not flap.

### 5.7 Rollback

1. `RENDER_BACKEND=chromium` on the media worker (instant).
2. Disable the Access application / rotate the service token.
3. Delete the Worker if the tier is abandoned.

### 5.8 Exit criteria

- [ ] Renderer is reachable only with Access credentials.
- [ ] `/` and `/inspector/*` are not reachable by machine callers.
- [ ] Full matrix passes in `--mode=cloudflare`.
- [ ] Load test green at the intended concurrency.
- [ ] Budget alert configured.
- [ ] Runbook reviewed.

---

## 6. Phase 5 — Optional: PDF, forge, MCP

Only if the measured matrix and a real consumer justify it.

### 6.1 PDF

**Shipped 2026-12-03.** The engine ignores `transferMode` and returns a base64
`data` field, so Puppeteer's `page.pdf()` throws "`stream` is missing from
`Page.printToPDF`". `src/utils/render-pdf.js` owns the difference:

- Chromium: delegate to `page.pdf()` unchanged.
- Kitesurf: send `Page.printToPDF` directly, translate `format` / `margin` /
  `width` / `height` into the engine's inch parameters, decode `data`, and
  read a stream handle via `IO.read` if a future release starts returning one.
- Both: enforce the `%PDF` signature before writing.

Measured on Docker `2026.11.15`: C5 passes, 9,281 B A4 output in 142–166 ms.
No separate `RENDER_PDF_BACKEND` switch is needed; PDF follows `RENDER_BACKEND`.

- Gate satisfied: C5 passes on the measured Docker tier.
- The canonical `/api/browser/pdf` route uses the bridge; the legacy `action: "pdf"` payload is unchanged.
- Still to do before a production consumer: compare page count, text presence, and margins against Chromium for a fixture (not pixel parity) and get consumer sign-off.
- Rollback is the shared `RENDER_BACKEND` switch; PDF has no separate override.

### 6.2 Forge

- **Do not** move `compose --rendered`, `verify --geometry`, tracker capture, axe e2e, or pixel baselines.
- Optional: `design_analyze --rendered` against the Docker tier for sources that need post-JS DOM.
- Optional: `verify --visual` smoke capture for a forged page, reported as `render-smoke`, never `parity`.

### 6.3 MCP

- No new assistant-facing tool in this proposal.
- The existing `screenshot` tool gains the endpoint capability (Phase 3).
- If a `render_page` tool is ever added, it belongs to the media worker contract and must be read-only + path/allowlist-bounded.

---

## 7. Phase 6 — Docs, skills, operations

| Artefact | Change |
|---|---|
| `docs/operations/deployment/kitesurf-renderer-setup.md` | New: pin, deploy, Access, tokens, caps, probes, rollback |
| `docs/operations/deployment/nvoos-astro-velocity-setup.md` | Add the `NVOOS_RENDER_CDP_*` env rows |
| `docs/operations/deployment/kitesurf-probe-results.md` | New: generated matrix + benchmark |
| `addons/media-worker/README.md` | Backend env table + the "trusted Docker vs cloud untrusted" rule |
| `docker/kitesurf/README.md` | New: run/stop, security warning |
| `.agents/skills/mcp-ai-wpoos-astro-storefront/SKILL.md` | Env table, screenshot behavior, endpoint |
| `.agents/skills/mcp-ai-wpoos-astro-forge/SKILL.md` | "Gates stay on Chromium" note |
| `.agents/skills/mcp-ai-wpoos-test-suite/SKILL.md` | Probe/integration test conventions |
| `docs/project/proposals/README.md` | Add the 178 entry under "Currently In Progress" |
| `CHANGELOG.md` | Entry under the current unreleased section, if present |

Do not add a new `.context/` file unless the agent inventory is updated in the same change; prefer a section in the deployment docs for now.

---

## 8. Test Matrix

| Layer | What | Where | Gate |
|---|---|---|---|
| Unit | Contract translation | `addons/media-worker/src/utils/render-contract.test.js` | Blocking |
| Unit | Backend selection, breaker | `render-backend.test.js`, `render-breaker.test.js` | Blocking |
| Unit | Settle adapter | `render-settle.test.js` | Blocking |
| Unit | Egress patterns + fail-closed | `render-egress.test.js` | Blocking |
| Contract | Both PHP payload shapes | Dispatcher tests | Blocking |
| Integration | Docker engine, C1–C14 | `test/integration/kitesurf.test.js` | Opt-in locally; blocking in the render CI job |
| Security | SSRF, `file:`, private, redirect | `test/security/browser-ssrf.test.js` | Blocking |
| E2E | Storefront screenshot + rendered capture | `examples/nvoos-astro-velocity/tests` | Blocking when the endpoint is configured |
| Bundle | `playwright-core` resolves; no browser binary in `dist/` | `grep -R "playwright" dist/` + a require smoke | Blocking |
| Load | 1/2/4/8 concurrent | k6 or `bench-kitesurf.mjs` | Release check |
| Probe | C1–C15 per tier | `probe-kitesurf.mjs` | Release check; CI non-blocking |

---

## 9. Configuration Reference

### 9.1 Media worker

| Variable | Default | Meaning |
|---|---|---|
| `RENDER_BACKEND` | `chromium` | `chromium`, `kitesurf`, `auto` |
| `KITESURF_CDP_ENDPOINT` | unset | `ws://` or `wss://` CDP endpoint |
| `KITESURF_CDP_CLIENT_ID` / `_SECRET` | unset | Access service token |
| `KITESURF_CONNECT_TIMEOUT_MS` | `15000` | Connect budget |
| `KITESURF_SETTLE_TIMEOUT_MS` | `30000` | Settle wall clock |
| `KITESURF_SETTLE_QUIET_MS` | `500` | Required quiet window after the last pending/seq change |
| `RENDER_ASSET_HOSTS` | unset | Comma-separated extra hosts allowed by the engine filter |
| `RENDER_FALLBACK` | `none` | `chromium` enables fallback |
| `RENDER_BREAKER_THRESHOLD` | `3` | Failures before opening |
| `RENDER_BREAKER_COOLDOWN_MS` | `60000` | Open duration |

### 9.2 Astro storefront

| Variable | Default | Meaning |
|---|---|---|
| `NVOOS_MCP_FETCH_RENDER` | unset | Existing rendered-capture opt-in |
| `NVOOS_MCP_SCREENSHOT` | unset | Existing screenshot opt-in |
| `NVOOS_RENDER_CDP_ENDPOINT` | unset | CDP endpoint |
| `NVOOS_RENDER_CDP_CLIENT_ID` / `_SECRET` | unset | Access service token |
| `NVOOS_RENDER_CDP_TIMEOUT_MS` | `15000` | Connect budget |

### 9.3 Upstream engine

| Variable | Recommended | Why |
|---|---|---|
| `KITESURF_PAGE_CPU_MS_CAP` | `15000` | Bounds per-page CPU |
| `KITESURF_PAGE_WALL_MS_CAP` | `30000` | Bounds wall time |
| `KITESURF_ALLOW_PRIVATE_NETWORK` | empty | Keep private egress blocked |
| `KITESURF_NATIVE_EVAL` | empty on Cloudflare | Boa; do not pretend V8 |
| `KITESURF_FONT_PROFILE` | `noto` or `macos` | Determinism; record it |

---

## 10. Observability and SLOs

### 10.1 Metrics

- `render_requests_total{renderer,action,outcome}`
- `render_duration_ms{renderer,action}` (histogram)
- `render_settle_ms{strategy}`
- `render_output_bytes{action}`
- `renderer_connect_failures_total`
- `renderer_breaker_open` (gauge)
- `render_egress_blocks_total{reason}`

### 10.2 SLOs

| SLO | Target |
|---|---|
| Own-storefront render success (7-day) | ≥ 99% |
| Warm screenshot p95 | < 8 s |
| Rendered capture p95 | < 12 s |
| Breaker open time | < 5 min/month |
| Security suite | 100% blocked |

---

## 11. Runbook (day-2 operations)

### 11.1 Health

```bash
# Media worker
curl -sS http://127.0.0.1:3100/api/browser/health | jq
# Upstream (with Access headers)
curl -sS -H "CF-Access-Client-Id: $ID" -H "CF-Access-Client-Secret: $SECRET" \
  https://renderer.example.com/health
```

Expected: `{ backend, breaker: { failures, openUntil }, endpointConfigured: true, rendererVersion }` without secrets.

### 11.2 Breaker open

1. Confirm the endpoint is reachable and the token is valid.
2. Check upstream logs for CPU/wall cap terminations.
3. Reset by restarting the media worker (state is in-process) or wait for the cooldown.
4. If the upstream is healthy but the breaker keeps tripping, lower concurrency and re-run the load test.

### 11.3 Token rotation

1. Create a new Access service token.
2. Update the media worker secret; restart.
3. Verify the probe.
4. Revoke the old token after the grace period.

### 11.4 Suspected exposure

1. Set `RENDER_BACKEND=chromium` (stop using the upstream).
2. Disable the Access application and revoke the token.
3. Rotate any secrets that may have been in the Worker environment.
4. Review Access logs and Worker logs for unexpected callers.
5. Re-deploy only after the exposure is understood.

### 11.5 Cost spike

1. Check `render_requests_total` by action and caller.
2. Check the breaker/fallback rate.
3. Lower `PUPPETEER_MAX_CONCURRENT` and the per-page wall cap.
4. Add a temporary caller rate limit; notify the budget owner.

---

## 12. Rollout

| Stage | Environment | Backend | Exit |
|---|---|---|---|
| A | Local/CI | Docker Kitesurf | Probe green; structural checks recorded |
| B | Staging media worker | `RENDER_BACKEND=kitesurf` | Contract + security green; fallback drill |
| C | Staging storefront | `NVOOS_RENDER_CDP_ENDPOINT` (Docker) | Rendered capture + screenshot green |
| D | Production media worker | `kitesurf` for own-storefront only | 7-day SLO |
| E | Production storefront | Endpoint (Cloudflare) | 7-day SLO; no gate regressions |
| F | Optional | PDF/forge smoke | Measured matrix + consumer sign-off |

---

## 13. Rollback Plan

| Trigger | Action | Time to restore |
|---|---|---|
| Capability regression | `RENDER_BACKEND=chromium` | Restart |
| Security concern | Disable Access app + `RENDER_BACKEND=chromium` | Minutes |
| Cost spike | Lower concurrency + `RENDER_BACKEND=chromium` | Minutes |
| Upstream outage | Breaker + fallback (if configured) | Automatic |
| Storefront capture failure | Unset `NVOOS_RENDER_CDP_ENDPOINT` | Redeploy |

The default-off design means the fastest rollback never requires a code revert.

---

## 14. Definition of Done

- [ ] Phase 0 results committed; G0 recorded.
- [ ] Phase 1 dispatcher merged; both PHP payloads pass; no PHP change.
- [ ] Phase 2 backend merged with unit, contract, and security tests; default Chromium.
- [ ] Phase 3 storefront helper merged; bundle assertion green; docs updated.
- [ ] Phase 4 upstream deployed, Access-protected, load-tested, budget-alerted; runbook reviewed.
- [ ] No public CDP endpoint; external probe confirms 401/403.
- [ ] Forge gates untouched and green.
- [ ] Proposals index entry added; changelog updated.
- [ ] Owner decisions on OQ-1 and OQ-5 recorded.

---

## 15. Risks Register

| Risk | Owner | Mitigation | Trigger |
|---|---|---|---|
| Upstream drift | Platform | Pin digest/tag; probe on release | Probe failure |
| Capability gap | Backend | G0 gate; fallback | C1–C3/C6–C7/C9/C11–C13 fail |
| Untrusted Docker use | Security | Policy + trusted-origin guard | A public URL reaches the Docker tier |
| Cost overrun | Platform | Caps + budget alert | Spend > budget |
| Access misconfig | Security | Caller auth at the media worker + external probe | 200 without token |
| Gate regression | Design | D-9; forge stays Chromium | Any forge gate changes |
| Contract drift | Backend | Fixture tests for both PHP payloads | PHP payload change |
| Font/layout surprise | Design | Structural checks; record font profile | Visual review mismatch |

---

## Appendix A — Legacy payload fixtures

`web_browser` (`execute_with_playwright_service`):

```json
{
  "url": "https://example.com/",
  "action": "screenshot",
  "wait_for": "load",
  "timeout": 30000,
  "screenshot_options": { "full_page": true, "type": "png" }
}
```

`capture_webpage_screenshot` (`capture_via_playwright`):

```json
{
  "url": "https://example.com/",
  "action": "screenshot",
  "screenshot_options": { "full_page": true, "type": "png", "quality": 80 },
  "viewport": { "width": 1280, "height": 800 },
  "timeout": 30000
}
```

`web_browser` PDF:

```json
{
  "url": "https://example.com/",
  "action": "pdf",
  "wait_for": "load",
  "timeout": 30000,
  "pdf_options": { "format": "A4", "landscape": false }
}
```

Canonical media-worker screenshot:

```json
{
  "url": "https://example.com/",
  "options": { "width": 1280, "height": 800, "fullPage": true, "format": "png", "quality": 80, "timeout": 30000 }
}
```

---

## Appendix B — Probe checklist

| ID | Check | Tier(s) | Gate |
|---|---|---|---|
| C1 | Navigate | Docker, Cloudflare | G0 |
| C2 | Screenshot | Docker, Cloudflare | G0 |
| C3 | `page.content()` | Docker, Cloudflare | G0 |
| C4 | `setContent` | Docker, Cloudflare | Tier-specific |
| C5 | PDF | Docker, Cloudflare | Tier-specific |
| C6 | Viewport | Docker, Cloudflare | G0 |
| C7 | Settle | Docker, Cloudflare | G0 |
| C8 | Evaluate + computed style | Docker, Cloudflare | Tier-specific |
| C9 | Outbound filter | Docker, Cloudflare | G0 |
| C10 | Storage state | Docker, Cloudflare | Tier-specific |
| C11 | Private network blocked | Docker (security mode), Cloudflare | G0 |
| C12 | `file:` blocked | Docker (security mode), Cloudflare | G0 |
| C13 | Redirect-to-private blocked | Docker (security mode), Cloudflare | G0 |
| C14 | Service worker behaviour | Docker, Cloudflare | Tier-specific |
| C15 | Concurrency | Docker, Cloudflare | Release check |

---

## Appendix C — Deployment checklist

- [ ] Upstream pinned to a release tag/commit (not `main`).
- [ ] Worker name is `nvoos-kitesurf-renderer` (or an approved equivalent).
- [ ] Access app exists before the first request.
- [ ] Service Auth policy; strict mode if available.
- [ ] `/` and `/inspector/*` blocked for machine callers.
- [ ] Service token stored in the media worker's secret store.
- [ ] `KITESURF_ALLOW_PRIVATE_NETWORK` empty.
- [ ] `KITESURF_PAGE_CPU_MS_CAP` and `KITESURF_PAGE_WALL_MS_CAP` set.
- [ ] Media worker caller auth/rate limits unchanged.
- [ ] Budget alert + spending limit configured.
- [ ] Probe `--mode=cloudflare` recorded.
- [ ] Rollback drill (`RENDER_BACKEND=chromium`) performed.
- [ ] Token rotation documented.
