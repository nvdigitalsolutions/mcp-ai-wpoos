# Proposal 178 — Kitesurf Render Backend: A CDP Renderer Tier Behind the Existing Browser Surfaces

**Status:** ✅ PHASE 0 MEASURED — **G0 GO** on the Docker trusted-target tier (2026-12-03); Phases 1–3 and 5 PDF implemented; Phase 4 Cloudflare deployment pending; decision record §0 remains the contract
**Date:** 2026-12-03
**Estimated effort:** 21–29 dev-days across 6 phases (§8); Phases 0–3 (12–16 dev-days) deliver the production value, Phase 4 carries the recurring Cloudflare cost
**Priority:** MEDIUM–HIGH (unlocks production rendered capture and removes Chromium from two deploy targets; contained by a default-off backend switch)
**Author:** NV oOS coding agent (Zed)
**Relates to:** 025 (media-worker cloud security) · 031 (media-worker crawling) · 092 (Astro storefront) · 095 (design system MCP) · 096 (Astro Forge) · 098 (design-language import) · 100 (screenshot OCR) · 104 (storefront runtime hardening) · 126 (forge/velocity cross-pollination) · 143 (expert service exchange) · 164 (Laravel parity; the browser delivery gap) · 174 (polyglot boundary — a renderer is a **service**, never an adapter)
**Skills:** `mcp-ai-wpoos-astro-storefront` · `mcp-ai-wpoos-astro-forge` · `mcp-ai-wpoos-gateway-ops` · `mcp-ai-wpoos-test-suite` · `mcp-ai-wpoos-git-ops` · `nv-digital-cloudways-wpcli` (deploy/ops)
**Research:** [`178-kitesurf-render-backend-research.md`](./178-kitesurf-render-backend-research.md) — primary-source evidence, the capability matrix, and the benchmark protocol
**Implementation plan:** [`178-kitesurf-render-backend-implementation-plan.md`](./178-kitesurf-render-backend-implementation-plan.md) — phase-by-phase files, tests, gates, and rollback

---

## 0. Decision Record

### 0.1 Decisions taken in this proposal

| # | Decision | Consequence |
|---|---|---|
| D-1 | **Kitesurf is adopted as a render *backend*, not as a replacement for Chromium.** | The existing Playwright/Puppeteer code paths stay; a backend switch selects the engine. No surface loses its current behaviour when the switch is off. |
| D-2 | **Three trust tiers, never collapsed.** Chromium = fidelity and untrusted on-prem; Kitesurf Docker = trusted targets (own storefront, fixtures) in local/CI; Kitesurf Cloudflare = public untrusted targets behind Access and per-page isolates. | Local Docker is never pointed at a public URL. Cloudflare is never used without Access. Chromium remains for the forge gates. |
| D-3 | **One canonical render contract.** The media worker's `POST /api/browser/screenshot` and `POST /api/browser/pdf` become canonical; a `POST /api/browser` action dispatcher is added for backward compatibility. | The two PHP tools keep working unchanged, and there is exactly one place to swap the engine. |
| D-4 | **The backend is selected by environment and defaults to Chromium.** `RENDER_BACKEND=chromium \| kitesurf \| auto`, `NVOOS_RENDER_CDP_ENDPOINT` for the Node surfaces. Unset = today's behaviour. | Zero-risk rollout; a single kill switch reverts everything. |
| D-5 | **Pin the upstream engine.** Docker by image digest; Cloudflare by released tag/commit. `main` is never deployed. | Experimental upstream cannot silently change the renderer under production. |
| D-6 | **Egress is controlled in depth.** Media-worker SSRF guard + `Kitesurf.setOutboundFilters` at the connection + Cloudflare's `global_fetch_strictly_public`. `file:` and non-http(s) are rejected at entry. | Satisfies the OWASP document-rendering network control without weakening the existing `safe-url.js` posture. |
| D-7 | **Do not translate `networkidle`.** Use `Kitesurf.hasPendingCriticalResources` plus `Kitesurf.getPageState` mutation stability, with a bounded wall clock. | The settle primitive becomes engine-native and testable, instead of a Puppeteer-only wait that Kitesurf may not implement. |
| D-8 | **No raw CDP exposure.** Callers get a JSON facade; CDP is only spoken between our services. | An assistant or external caller can never browse, evaluate, or read cookies through the renderer. |
| D-9 | **Kitesurf is not a fidelity oracle.** Forge `compose --rendered`, `verify --geometry`, tracker capture, axe e2e, and pixel baselines stay on Chromium. | No regression to the design-fidelity gates; Kitesurf is limited to screenshots, rendered DOM extraction, and optional PDF. |
| D-10 | **Licence placement is external-service, not vendored code.** Kitesurf stays Apache-2.0 outside the GPL/proprietary trees; the media-worker facade is proprietary; no Kitesurf source enters `includes/` or `addons/pro/includes`. | The licence boundary gate stays intact; Apache-2.0 remains absorbable by both GPL and MIT consumers if vendoring is ever considered. |
| D-11 | **Proposal number 178** — 177 is the highest existing entry (`177-pilot-readiness-*`). | Verified by directory listing. |
| D-12 | **Phase 0 is a gate, not a formality.** If C1–C3, C6–C7, C9, or C11–C13 fail on a tier, that tier is not adopted. | Adoption is evidence-led; a failed probe is a successful outcome. |

### 0.2 Open questions for the owner

| # | Question | Recommendation | Gates |
|---|---|---|---|
| OQ-1 | **For arbitrary third-party URLs, Kitesurf or Cloudflare Browser Run?** | Decide after Phase 0. If Chrome fidelity for untrusted pages matters more than cost, use **Browser Run** for that path and keep Kitesurf for own-site capture. Do not force one engine to serve both. | D-2, Phase 4 |
| OQ-2 | **Where does the Docker renderer live?** | Add an opt-in `render` profile to the root `docker-compose.yml` (next to the existing `tools` profile), and optionally reference it from the design-stack compose. One image, one port, no always-on cost. | Phase 0 |
| OQ-3 | **Does the `web_browser` tool gain a `renderer` argument?** | **No.** Return `renderer` as response metadata only. The tool contract stays stable; the backend is an operator concern. | Phase 1 |
| OQ-4 | **Adopt `Page.printToPDF` in this proposal?** | Only if C5 passes and a real consumer exists. The protocol supports it; the fidelity/options coverage is unmeasured. Keep it in Phase 5 behind a flag. | Phase 5 |
| OQ-5 | **Who owns the Cloudflare plan, Access app, and budget alert?** | A dedicated Worker (`nvoos-kitesurf-renderer`), a dedicated Access app, a dedicated service token, and a monthly budget alert. Never reuse the gateway's token. | Phase 4 |

---

## 1. Executive Summary

Kitesurf is Cloudflare's experimental browser engine: it parses HTML, applies CSS, runs page JavaScript, and renders screenshots **without Chrome or a browser container**, speaking a subset of CDP. It is Apache-2.0, runs locally as a Docker image, and on Cloudflare as a Worker that creates one isolated Dynamic Worker per page. It is also explicitly experimental, has no authentication, and is not a hardened sandbox locally.

This proposal answers a narrow question: **can it remove Chromium from the places where Chromium is currently the wrong tool, without becoming a new source of risk?**

It can — in three specific places, and nowhere else.

**The gap is real and already documented in this repository.** `examples/nvoos-astro-velocity/src/lib/design-import/render.ts` states in its own header that in the bundled production artifact Playwright is absent and rendered capture "simply never runs". The `screenshot` tool in `mcp/tools/ops.ts` requires shipping Chromium to the Velocity instance, which is why it is opt-in. And the media worker's browser routes require a Chromium binary that the Velocity deployment does not have. Meanwhile the two Pro browser tools post to `POST /api/browser`, while the in-repo worker only serves `/api/browser/screenshot` and `/api/browser/pdf` — a contract mismatch that keeps `web_browser` effectively deferred.

Kitesurf turns a browser from a binary you install into a service you connect to. A production Node artifact can then capture a page without shipping a browser: `playwright-core` is the client, the renderer is remote. A Cloudflare Worker can render an untrusted page in a per-page isolate that matches the OWASP recommendation of "a throwaway sandbox per conversion"; and a design analysis can get a post-JS DOM without a local browser.

The proposal deliberately does **not** replace Chromium where fidelity matters. The forge's geometry, tracker, axe, and pixel gates stay on Chromium. Kitesurf is a third tier, not a new truth.

Four deliverables:

1. **One render contract** in the media worker (subroutes canonical, action dispatcher for compatibility), so both PHP tools work against the in-repo worker.
2. **A backend switch** (`RENDER_BACKEND`) with Kitesurf behind it, defaulting to Chromium, including the settle and egress adapters.
3. **A CDP endpoint option** for the Astro storefront's `render.ts` and `ops.ts`, so rendered capture and screenshots work in the production artifact.
4. **An Access-protected Cloudflare upstream** for public targets, consumed by the existing media-worker facade — never raw CDP — with rate limits, CPU/wall caps, and a kill switch.

Phase 0 measures before anything is built. If the capability matrix fails, the proposal stops, and that is an acceptable outcome.

---

## 2. Problem Statement

### 2.1 The browser surfaces today

| Surface | Where it runs | What it needs | Current limitation |
|---|---|---|---|
| `web_browser` (Pro) | WordPress → HTTP | A service at `{playwright_service_url}/api/browser` | Posts an action-style payload the in-repo media worker does not serve |
| `capture_webpage_screenshot` (Pro) | WordPress → HTTP | The same service, or WordPress.com mshots fallback | Same contract mismatch; the fallback is lower quality and external |
| Media worker `/api/browser/*` | Node/Express + Puppeteer | A Chromium binary with sandbox | Velocity deployment has no Chromium binary; the capability is a documented gap |
| `design_analyze` rendered capture | Astro/Velocity + Playwright | Playwright + Chromium | In the bundled artifact Playwright is absent; capture never runs |
| `screenshot` MCP tool | Astro/Velocity + Playwright | Playwright + Chromium | Opt-in because of the binary cost |
| Forge gates | Node + Playwright | Playwright + Chromium | Correctly heavy; must stay Chromium |

### 2.2 What Chromium costs here

- The Playwright integration evaluation records ~200 MB of dependencies and 200–500 MB per browser instance. **[repo]**
- The media worker's hardened launcher caps concurrent live browsers precisely because each is hundreds of MB. **[repo]**
- The Velocity deployment treats the Chromium binary as an optional system dependency; without it, the browser routes degrade. **[repo]**
- CI must install Chromium (`npx playwright install --with-deps chromium`) for the forge gates. **[repo]**

None of that is wrong for fidelity work. It is wrong for "take a picture of our own storefront" and "extract the post-JS DOM of a design source".

### 2.3 Why now

Kitesurf now exposes enough protocol surface to be useful without pretending to be Chrome:

- `Page.captureScreenshot` and `Page.printToPDF` are implemented, with `omitBackground` extensions. **[verified]**
- `Kitesurf.setOutboundFilters` gives a connection-level allow/reject list for URLs and resource types. **[verified]**
- `Kitesurf.hasPendingCriticalResources` and `Kitesurf.getPageState` give a settle primitive that does not depend on `networkidle`. **[verified]**
- `Kitesurf.setStorageState` accepts Playwright storage state, which maps to the forge's gated-source model. **[verified]**

At the same time, the platform constraints are known: Workers Paid CPU up to 5 minutes, 128 MB per isolate, Dynamic Workers for per-page isolation, Access service tokens for machine auth, and Browser Run as the mature managed alternative. **[verified]**

### 2.4 Non-goals

- Replacing Chromium for fidelity, geometry, tracker, or accessibility gates.
- Rendering untrusted URLs with the local Docker image.
- Exposing CDP to assistants, MCP clients, or the public.
- Changing the PHP tool contracts or adding a new assistant-facing tool in this proposal.
- Vendoring Kitesurf into the plugin or the Pro addon.
- Claiming pixel parity between Kitesurf and Chromium.

---

## 3. Industry Standards Review (summary)

Full evidence and citations in the research companion (§4). The three standards that shape the design:

### 3.1 OWASP Server-Side Document and Media Rendering

The cheat sheet's controls map almost one-to-one onto Kitesurf's architecture:

| OWASP control | Kitesurf mapping | Status |
|---|---|---|
| No network, or an allowlist enforced at the network | `Kitesurf.setOutboundFilters` + Cloudflare `global_fetch_strictly_public` + caller SSRF guard | Satisfied in depth; not a substitute for network policy |
| Block `file:` and other schemes | Facade rejects non-http(s); engine filter | Must be tested (C12) |
| A throwaway sandbox per conversion | One Dynamic Worker per page/renderer | **Strongest alignment**; Cloudflare tier only |
| Timeouts and resource limits | `KITESURF_PAGE_CPU_MS_CAP`, `KITESURF_PAGE_WALL_MS_CAP`, Worker `cpu_ms`, media-worker timeout | Configurable; must be set |
| Escape user data before templating | Unchanged caller responsibility | Stays |

The decisive sentence for this proposal: **"A throwaway sandbox per conversion. Run each job in a fresh container or worker… Destroy it afterwards so one job can't see another's input or output."** Kitesurf's per-page Dynamic Worker is that control implemented as an engine. The Docker image is explicitly *not* that control.

### 3.2 OWASP SSRF Prevention

The estate already implements the practical controls in `addons/media-worker/src/utils/safe-url.js` (protocol allowlist, private/reserved IPv4 + IPv6, obfuscated integer IPs, DNS resolution per record) and a second layer in `hardenPage()` request interception. The proposal adds a third layer at the engine, and forbids the one shortcut that would undo all of it: **passing a user-supplied URL straight to a remote renderer without re-validating it at the media worker and at the engine.**

DNS rebinding is the reason a URL check alone is insufficient. The engine filter and the request-time interception are the mitigation; the proposal does not claim connection-time IP pinning that the code does not implement.

### 3.3 CDP is a trust boundary

A CDP endpoint is full browser control. The Kitesurf README states the consequences explicitly: anyone with the URL can browse through your engine, connect Puppeteer, send outbound requests from your account, and consume paid CPU. Therefore:

- Never publish the engine's `workers.dev` URL.
- Access **before** the first request; strict service-token authentication where available.
- A JSON facade in front; no CDP to callers.
- Service-token rotation and leak recovery are operational requirements, not nice-to-haves.

### 3.4 Platform and client constraints

- Playwright's `connectOverCDP` supports `headers` (since 1.11) but is "significantly lower fidelity" than its native protocol. The storefront uses Playwright 1.64.x, so the header form is available; the fidelity caveat is why Kitesurf is not a gate engine.
- The media worker uses Puppeteer; the Kitesurf README documents `puppeteer.connect({ browserWSEndpoint, headers })`, so the media worker path is the lower-risk integration.
- Cloudflare Workers Paid: 5 min CPU max, 128 MB/isolate, 10k subrequests default, 64 MiB bundle, 1 s startup. The media worker is not a Worker and has its own host limits; do not conflate the two.
- Browser Run exists and is mature (200 concurrent on Paid, 60 s timeout, Puppeteer/Playwright/CDP/Quick Actions). It is the honest alternative for arbitrary untrusted pages.

---

## 4. Proposed Design

### 4.1 Architecture

```mermaid
flowchart TB
    subgraph callers [Callers]
        WP[WordPress Pro tools — web_browser, capture_webpage_screenshot]
        VEL[Astro storefront — design_analyze, screenshot]
        MCP[MCP clients — via nvoos-astro-mcp]
    end

    subgraph contract [One render contract — the existing facade]
        MW[Media worker — /api/browser/screenshot, /api/browser/pdf, compat dispatcher, auth, rate limit, SSRF guard]
    end

    subgraph tiers [Three trust tiers]
        CH[Chromium — fidelity and untrusted on-prem]
        KD[Kitesurf Docker — trusted own-site and CI]
        KC[Kitesurf Cloudflare — public targets, Access-protected]
    end

    subgraph upstream [Upstream]
        T1[Own storefront or fixtures]
        T2[Public URLs]
    end

    WP -->|JSON| MW
    VEL -->|JSON or CDP endpoint| MW
    MCP -->|JSON| MW
    MW -->|RENDER_BACKEND=chromium| CH
    MW -->|RENDER_BACKEND=kitesurf| KD
    MW -->|RENDER_BACKEND=kitesurf + endpoint| KC
    VEL -.->|NVOOS_RENDER_CDP_ENDPOINT| KD
    VEL -.->|wss + Access headers| KC
    CH --> T1
    CH --> T2
    KD --> T1
    KC --> T2
```

The rule the diagram encodes: **the target's trust level selects the tier, not the caller's convenience.**

### 4.2 One render contract

Today there are two incompatible contracts. The proposal reconciles them without touching the PHP tools:

| Endpoint | Body | Status |
|---|---|---|
| `POST /api/browser/screenshot` | `{url\|html, outputPath?, options:{width,height,fullPage,format,quality,timeout}}` | Canonical (exists) |
| `POST /api/browser/pdf` | `{url\|html, outputPath?, options:{format,printBackground,landscape,margin,timeout}}` | Canonical (exists) |
| `POST /api/browser` | Legacy action shape: `{url, action, wait_for, timeout, screenshot_options?, viewport?, selector?, text?}` | **Added as a compatibility dispatcher** |

The dispatcher maps:

- `action: "screenshot"` → the screenshot handler, translating `screenshot_options` and `viewport`.
- `action: "pdf"` → the PDF handler, translating `pdf_options`.
- `action: "navigate" | "extract"` → a documented `501 unsupported_action` until a real consumer needs it. Do not pretend to support click/type/submit.

Response normalisation adds four keys without removing any:

```json
{
  "success": true,
  "output_path": "...",
  "b64": "...",
  "mime": "image/png",
  "size": 123456,
  "renderer": "kitesurf",
  "renderer_version": "…",
  "settle": { "strategy": "kitesurf-critical-resources", "ms": 812 },
  "timings": { "connect_ms": 40, "navigate_ms": 600, "capture_ms": 172 }
}
```

`renderer` is metadata, not an argument (OQ-3).

### 4.3 Media worker backend switch

New module: `addons/media-worker/src/utils/render-backend.js`.

```js
// Responsibilities:
// - select backend from RENDER_BACKEND (default "chromium")
// - connect to Kitesurf over CDP when selected, with Access headers
// - expose a browser handle whose page.close()/browser.close() semantics match
// - install the settle adapter and the engine egress filter
// - trip a circuit breaker on repeated failures and fall back when allowed
```

Environment:

| Variable | Default | Meaning |
|---|---|---|
| `RENDER_BACKEND` | `chromium` | `chromium`, `kitesurf`, `auto` |
| `KITESURF_CDP_ENDPOINT` | unset | `ws://…/devtools/browser` or `wss://…` |
| `KITESURF_CDP_CLIENT_ID` / `_SECRET` | unset | Cloudflare Access service token |
| `KITESURF_CONNECT_TIMEOUT_MS` | `15000` | CDP connect budget |
| `KITESURF_SETTLE_TIMEOUT_MS` | `30000` | Settle wall clock |
| `RENDER_FALLBACK` | `none` | `chromium` allows a fallback when the breaker trips |
| `RENDER_BREAKER_THRESHOLD` | `3` | Consecutive failures before opening |
| `RENDER_BREAKER_COOLDOWN_MS` | `60000` | Open duration |

Puppeteer (not Playwright) is the client in the media worker, matching the README-documented path and the existing dependency.

### 4.4 Settle adapter (no `networkidle`)

`page.goto(..., { waitUntil: 'networkidle0' })` is the current code. It is a Puppeteer-specific quiet-network heuristic and is the most likely CDP subset casualty. The proposal replaces it, when the backend is Kitesurf, with:

1. `Page.navigate` with `domcontentloaded` (or `load`) as the baseline.
2. Poll `Kitesurf.hasPendingCriticalResources` until `pending === false` or the wall cap.
3. Poll `Kitesurf.getPageState().seq` until it is unchanged across a **500 ms quiet window** (the signals cannot see bare timers, so a two-poll check settles too early), or the cap.
4. Continue to capture even if the cap is hit, and report `settle.strategy` + `settle.ms` honestly.

Chromium keeps `networkidle0` for now; changing it is a separate, testable improvement, not a hidden side effect.

### 4.5 Egress and SSRF

Three layers, in order:

1. **Entry guard (existing):** `validatePublicUrl(url)` in the media worker; the design-import fetcher's guard in the storefront. Reject non-http(s), embedded credentials, private/reserved destinations, and unresolved hosts.
2. **Engine filter (new):** after connecting, call `Kitesurf.setOutboundFilters` with:
   - `allowRequestPattern`: the target origin plus any explicitly configured asset origins.
   - `rejectResourceTypes`: only if a consumer does not need those types.
   - `rejectRequestPattern`: `^file:`, `^data:` where unnecessary, and the cloud-metadata literal hosts as a belt-and-braces rule.
   - A `SetOutboundFilters` failure is **fatal** for the render (fail closed), not a warning.
3. **Platform (Cloudflare):** `global_fetch_strictly_public` remains set; `KITESURF_ALLOW_PRIVATE_NETWORK` remains empty.

Redirects are re-validated by the entry guard's per-hop logic where the caller owns the fetch; for the renderer's own navigation, the engine filter plus the response metadata (`final_url`) are recorded, and the media worker rejects a final URL that is not public.

`hardenPage()` request interception remains in place where Kitesurf supports its `Fetch` domain (probe C14). It is a second layer, never the only layer.

### 4.6 Astro storefront endpoint

New helper: `examples/nvoos-astro-velocity/src/lib/render/browser.ts`.

```ts
export async function withBrowser<T>(run: (b: Browser) => Promise<T>): Promise<T> {
  const require = createRequire(import.meta.url);
  const chromium = loadChromium(require);
  const endpoint = process.env.NVOOS_RENDER_CDP_ENDPOINT;
  const headers = accessHeaders();
  const browser = endpoint
    ? await chromium.connectOverCDP(endpoint, { headers, timeout: 15_000 })
    : await chromium.launch();
  try {
    return await run(browser);
  } finally {
    await browser.close(); // disconnects a CDP-attached browser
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

Used by `render.ts` and `ops.ts`. Failure semantics stay honest:

- `render.ts` returns `null` and the tool falls back to the static read with the existing note.
- `ops.ts` returns a typed error (`renderer_unavailable`) instead of inventing an image.

The bundled artifact must ship a **client**. `playwright-core` is that client: no browser install, ~14 MB unpacked, and the same `connectOverCDP` API. The browser binary is what disappears, not the client library. `playwright-core` becomes a production dependency; `@playwright/test` stays a dev dependency. When the endpoint is unset, behaviour is exactly today's (including the honest failure when no browser is installed).

### 4.7 Cloudflare upstream (no second facade)

The media worker **is** the facade: it already has caller auth (`SITE_TOKENS`), per-site rate limits, the `safe-url.js` SSRF guard, path containment, the inline byte cap, and the Puppeteer client. Adding a second Worker facade would duplicate all of it and give the estate two places to get authorization wrong.

The Cloudflare deployment therefore has exactly one new artefact: the **upstream Kitesurf Worker** from the upstream repository, deployed under a dedicated name and Access application. The media worker reaches it over CDP with a service token.

| Upstream surface | Purpose |
|---|---|
| `/devtools/browser` | CDP WebSocket consumed by the media worker (and only by it) |
| `/health` | Liveness probe used by the worker's connectivity check |
| `/json/version` | Discovery during Phase 0 |
| `/` / `/inspector/*` | **Blocked at Access** for machine callers; DevTools is an operator-only exception |

Rules:

- The upstream Worker is reachable only through Cloudflare Access. The media worker presents the service-token headers; no browser or assistant holds them.
- The media worker keeps its existing caller auth, per-site rate limits, concurrency cap, and timeouts. Upstream access does not change who may call the worker.
- URL validation stays at the media worker (the `safe-url.js` rules), plus the engine filter. No second validation path is introduced.
- No raw CDP passthrough to callers. No DevTools for callers. No wildcard CORS.
- Structured logs: caller site, action, target host (not full URL if it can contain credentials), renderer version, settle strategy, outcome, timings, bytes. Never log cookies or Authorization headers.

### 4.8 Failure ladder

| Failure | Behaviour |
|---|---|
| Endpoint unset | Use Chromium (current behaviour) |
| Connect timeout | One retry; then breaker; fallback only if `RENDER_FALLBACK=chromium` |
| Settle timeout | Capture anyway; report `settle_degraded: true` and the elapsed time |
| Outbound filter rejection | Fail closed with `egress_blocked`; never retry without the filter |
| Capture failure | Typed error; no synthetic image |
| Upstream 429/5xx | Honour `Retry-After` if present; breaker; fallback per config |
| Media worker down | Callers receive a typed `renderer_unavailable`; PHP tools surface the existing service error |

---

## 5. Security and Threat Model

### 5.1 Trust tiers

| Tier | Target trust | Isolation | Auth | Allowed |
|---|---|---|---|---|
| Chromium (media worker) | Untrusted public URLs | OS sandbox + request interception | Service token | `web_browser`, `capture_webpage_screenshot`, forge |
| Kitesurf Docker | **Trusted only** (own storefront, fixtures) | `workerd`, not hardened | Loopback only | Design capture, CI smoke, local screenshots |
| Kitesurf Cloudflare | Public untrusted URLs | One Dynamic Worker per page + Access | Access service token (held by the media worker) | Screenshots/PDF via the media worker, optional design capture |

### 5.2 Threats and controls

| Threat | Control | Verification |
|---|---|---|
| SSRF to internal services | `safe-url.js` + engine `setOutboundFilters` + platform flag | Security test suite: private IPv4/IPv6, decimal/hex/octal, `localhost`, `nip.io`, redirect-to-private |
| DNS rebinding | Request-time re-validation + engine filter; no single pre-check | Fixture with a resolver that changes answers |
| Local file read | Non-http(s) rejected at entry; `^file:` rejected at engine | C12 |
| Code execution in the renderer | Cloudflare Dynamic Worker isolate; Docker restricted to trusted targets | Architecture + deployment policy |
| Cross-tenant data | One isolate/page; storage state only on explicit request | C10 + review |
| CDP takeover | Access + service token; media worker only; no public `workers.dev`; version URLs protected | Deployment checklist + external probe |
| Cost abuse | Rate limit, concurrency cap, CPU/wall caps, budget alert | Load test + billing review |
| Credential leakage | Secrets via env/stdin; no URLs with userinfo; no cookies in logs | Code review + log sampling |
| Supply chain | Pinned digest/tag; image scan; `NOTICE` retained | CI + release checklist |
| Silent capability drift | CI probe + `/capabilities` endpoint | Phase 0 + scheduled job |

### 5.3 Explicit prohibitions

- Do not set `KITESURF_ALLOW_PRIVATE_NETWORK` on any shared deployment.
- Do not set `SSRF_ALLOW_PRIVATE=1` outside local development.
- Do not deploy without Access "to test it quickly".
- Do not point the Docker tier at a public URL.
- Do not pass a caller-supplied URL to the engine without the entry guard and the engine filter.
- Do not log full target URLs when they can contain query-string secrets.

---

## 6. Compatibility and Fidelity

### 6.1 What is expected to work

Screenshots (viewport and full page), HTML/content extraction, `setContent`, PDF, viewport emulation, cookies/storage state, outbound filtering, and the settle primitives. These are supported by the protocol extensions read from the upstream source.

### 6.2 What is not assumed

`page.evaluate` + `getComputedStyle` (Boa vs V8), `networkidle*`, service-worker interception, downloads, complex Playwright locators, and full PDF option coverage. Each is a probe, not a claim.

### 6.3 Fidelity policy

- No SSIM parity between Kitesurf and Chromium.
- Structural checks: non-blank output, expected dimensions, expected text markers, correct final URL.
- Human review of a fixture corpus for the first rollout.
- Chromium remains the reference for every gate that asserts visual truth.

### 6.4 Determinism

For comparable captures: fixed viewport, fixed device scale factor, `Kitesurf.setLayoutMode("full")`, a fixed font profile, reduced motion where the engine supports it, and a bounded settle. Record the renderer version and font profile with every capture.

---

## 7. Alternatives Considered

| Option | Strengths | Weaknesses | Verdict |
|---|---|---|---|
| **Status quo: Chromium everywhere** | Mature, sandboxed, exact fidelity | Binary cost on Velocity/CI; rendered capture still dead in the bundled artifact | Rejected as the only tier |
| **Cloudflare Browser Run** | Mature, managed, 200 concurrent on Paid, Chrome fidelity, Puppeteer/Playwright/CDP/Quick Actions | Per-browser-time cost; still Chrome; vendor-managed | **Strong candidate for arbitrary untrusted URLs (OQ-1)** |
| **Self-hosted Browserless / Playwright grid** | Mature, controllable | Still containers + Chromium; operational burden the estate already has | Not now |
| **Kitesurf everywhere** | No Chrome; per-page isolate; cheap-ish; self-hostable | Experimental; CDP subset; Boa on CF; not hardened locally | Rejected — it would break the fidelity gates |
| **Hybrid (this proposal)** | Each tier used for what it is good at; default-off; kill switch | One more service to operate | **Recommended** |

The hybrid is the only option that closes the production gap without weakening the gates.

---

## 8. Phases and Effort

| Phase | Deliverable | Effort | Exit criterion |
|---|---|---|---|
| 0 | Probe harness, Docker profile, capability matrix, benchmark | 2–3 d | G0: C1–C3, C6–C7, C9, C11–C13 pass on the target tier |
| 1 | One render contract (compat dispatcher + normalized response) | 3–4 d | Both PHP payload shapes pass against Chromium; no PHP change |
| 2 | Kitesurf backend in the media worker (settle, egress, breaker) | 4–5 d | Contract tests pass with `RENDER_BACKEND=kitesurf`; default remains Chromium |
| 3 | Astro storefront CDP endpoint (`render.ts`, `ops.ts`) | 3–4 d | Production artifact captures via endpoint; unset = today's behaviour |
| 4 | Cloudflare upstream + Access + caps + observability | 3–5 d | Internal-only renderer reachable; zero public exposure; load test green |
| 5 | Optional PDF / forge adoption / MCP exposure | 4–5 d | Only if Phase 0 and a real consumer justify it |
| 6 | Docs, deployment runbook, skill updates, index | 2–3 d | Documentation gate + runbook reviewed |

**Total:** 21–29 dev-days. **Phases 0–3 (12–16 dev-days) deliver the production value**. Phase 4 is the only phase that creates recurring Cloudflare cost.

**Dependencies:** Phase 1 is independent of Kitesurf and can ship alone (it fixes the contract mismatch). Phase 2 depends on Phase 0. Phase 3 depends on Phase 0 and a reachable endpoint. Phase 4 depends on OQ-5 and the Phase 0 security review. Phase 5 depends on the measured matrix.

---

## 9. Success Metrics

| Dimension | Metric | Target |
|---|---|---|
| Capability | G0 matrix on the adopted tier | 100% of required checks |
| Reliability | Successful own-storefront renders over 7 days | ≥ 99% |
| Latency | Warm screenshot p95 (storefront fixture) | < 8 s |
| Contract | Both PHP payload shapes return the normalized keys | 100% |
| Security | SSRF suite (private, file, redirect, DNS rebinding) | 100% blocked |
| Exposure | Public CDP endpoints | 0 |
| Cost | Cost per 1,000 renders, measured and alerted | Within the approved budget |
| Regression | Chromium-vs-Kitesurf structural checks on the fixture corpus | 100% pass; differences documented |
| Operations | Breaker/fallback exercised in a drill | 1 drill per release |

---

## 10. Risks and Mitigations

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Upstream is experimental and changes | High | Medium | Pin digest/tag; CI probe; contract tests; kill switch |
| Capability gap discovered late | Medium | High | Phase 0 gate; no Phase 2 work before G0 |
| Local Docker used for untrusted URLs | Medium | High | Policy + code guard: Docker tier only accepts configured trusted origins |
| Cloudflare cost overrun | Medium | Medium | Rate limits, concurrency caps, budget alert, Monthly review |
| CDP client fidelity surprises | High | Low–Medium | Puppeteer for media worker (README path); Playwright only for storefront; probe per client |
| Font/layout differences | High | Low | Not a fidelity oracle; record font profile; structural checks |
| Access misconfiguration | Low | High | Media-worker caller auth in addition to Access; deployment checklist; external exposure probe |
| Supply-chain compromise | Low | High | Digest pin, scan, `NOTICE`, no `main` |
| Scope creep into forge gates | Medium | Medium | D-9 + explicit non-goals; forge stays Chromium |
| Contract refactor breaks PHP tools | Low | Medium | Phase 1 is additive; fixture tests for both payloads; no PHP change |

---

## 11. Decision Required

**Approve:**

1. **D-1…D-12** (the decision record).
2. **Phase 0 budget only** (2–3 dev-days) — the probe and the Docker profile. No production surface changes until G0 passes.
3. **The tier model** (D-2): Chromium for fidelity/untrusted on-prem, Kitesurf Docker for trusted own-site/CI, Kitesurf Cloudflare for public targets behind Access.

**Answer:**

4. **OQ-1** — for arbitrary third-party URLs, Kitesurf or Browser Run? Recommendation: decide on Phase 0 evidence; default to Browser Run if Chrome fidelity is the requirement.
5. **OQ-5** — Cloudflare account/plan owner, dedicated Access app and service token (held by the media worker), and a monthly budget.

**Note:** Phase 1 (the one render contract) is independently valuable even if Kitesurf is rejected. It fixes a live mismatch between the Pro tools and the in-repo worker and can ship on its own.

---

## 12. References

- Research companion: [`178-kitesurf-render-backend-research.md`](./178-kitesurf-render-backend-research.md)
- Implementation plan: [`178-kitesurf-render-backend-implementation-plan.md`](./178-kitesurf-render-backend-implementation-plan.md)
- Kitesurf — <https://github.com/cloudflare/kitesurf>
- Cloudflare Dynamic Workers — <https://developers.cloudflare.com/dynamic-workers/>
- Cloudflare Workers limits — <https://developers.cloudflare.com/workers/platform/limits/>
- Cloudflare Browser Run — <https://developers.cloudflare.com/browser-rendering/>
- Cloudflare Access service tokens — <https://developers.cloudflare.com/cloudflare-one/access-controls/service-credentials/service-tokens/>
- OWASP SSRF Prevention — <https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html>
- OWASP Server-Side Document and Media Rendering — <https://github.com/OWASP/CheatSheetSeries/blob/master/cheatsheets/Server_Side_Document_and_Media_Rendering_Cheat_Sheet.md>
- Playwright `BrowserType.connectOverCDP` — <https://playwright.dev/docs/api/class-browsertype#browser-type-connect-over-cdp>
- Repository: `PLAYWRIGHT_INTEGRATION_EVALUATION.md`, `025-media-worker-cloud-deployment-security-implementation-plan.md`, `031-media-worker-crawl4ai-integration-plan.md`, `092-astro-storefront-layer-proposal.md`, `096-astro-forge-wp-generator-mcp-proposal.md`, `098-design-language-import-proposal.md`, `164-laravel-production-toolkit-parity-proposal.md`
