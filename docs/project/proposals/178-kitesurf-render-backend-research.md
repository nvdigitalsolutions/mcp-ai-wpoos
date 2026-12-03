# Research — Kitesurf Render Backend (Proposal 178)

**Companion to:** [`178-kitesurf-render-backend-proposal.md`](./178-kitesurf-render-backend-proposal.md)
**Research date:** 2026-12-03
**Method:** primary sources only where possible — the Kitesurf repository at `main`, the Cloudflare product documentation, the OWASP Cheat Sheet Series, and the Playwright/Puppeteer API documentation — cross-referenced against this repository's actual browser surfaces. Claims are labelled **[verified]** when confirmed against the cited primary source, **[inferred]** when derived from verified facts, and **[repo]** when confirmed by reading this repository.

> This file records the evidence. The proposal records the decisions. The implementation plan records the work.

---

## 1. Scope

The question researched: **can Kitesurf (`github.com/cloudflare/kitesurf`) be incorporated into the NV oOS stack as a render backend, and under what constraints?**

Four sub-questions:

1. What does Kitesurf actually do, and what does it not do?
2. Which existing NV oOS browser surfaces could it serve?
3. What do the applicable security and platform standards require?
4. What must be measured before adoption rather than assumed?

---

## 2. Upstream facts — Kitesurf

### 2.1 Identity and architecture

| Claim | Evidence | Confidence |
|---|---|---|
| Experimental browser engine that runs on Cloudflare Workers | Repository README, About panel | [verified] |
| Parses HTML, applies CSS, runs page JS, renders screenshots — without Chrome or a browser container | README, opening paragraph | [verified] |
| Speaks the Chrome DevTools Protocol (CDP), usable with Puppeteer/Playwright CDP clients | README, opening paragraph | [verified] |
| Composed of Blitz (DOM/layout/paint), Stylo (CSS), Boa (JS in WASM), Linebender libs (text/2D), Krilla (PDF) | README, "Technology stack" | [verified] |
| Apache-2.0, with bundled fonts/data/deps under their own licences and a `NOTICE` file | README, "License"; repository `LICENSE`, `NOTICE` | [verified] |
| One Worker per page/renderer isolate | README, "Cloudflare deployment" (Worker Loader binding); `wrangler.jsonc` `worker_loaders` | [verified] |
| Supports Chrome DevTools frontend, bundled or hosted | README, "Use Chrome DevTools" | [verified] |

### 2.2 Requirements and deployment

| Claim | Evidence | Confidence |
|---|---|---|
| Requires Cloudflare **Dynamic Workers**; Workers **Paid** plan required on Cloudflare | README, Important callout; Cloudflare Dynamic Workers docs | [verified] |
| Local development uses `wrangler dev`; local engine listens on `127.0.0.1:8787` | README, "Build and run locally" | [verified] |
| Docker image published as `ghcr.io/cloudflare/kitesurf` for `linux/amd64` and `linux/arm64`; starts in under a second | README, "Run with Docker" | [verified] |
| Docker engine holds ~350 MiB at idle and ~550 MiB after running pages | README, "Run with Docker" | [verified] |
| Docker image includes the DevTools frontend (~50 MB, 11 MB compressed) unless built with `DEVTOOLS=0` | README, "Run with Docker" | [verified] |
| Docker sets `KITESURF_NATIVE_EVAL=1` by default, so CDP `evaluate`/locators and page `eval`/`new Function` run on V8. On Cloudflare they run on boa (slower), and runtime WebAssembly compilation is blocked | README, "Run with Docker"; `wrangler.jsonc` comment for `KITESURF_NATIVE_EVAL` | [verified] |
| `KITESURF_ALLOW_PRIVATE_NETWORK=1` lets public pages reach loopback/private addresses; blocked by default | README; `wrangler.jsonc` var comment | [verified] |
| Deploy is `pnpm run deploy`; the Worker name defaults to `kitesurf`; `workers.dev` URL is public by default | README, "Cloudflare deployment" | [verified] |
| The engine has **no authentication**; Access or another auth layer is mandatory | README, warning callout | [verified] |
| Local `workerd` (including the Docker image) is **not a hardened sandbox**; do not open untrusted sites with it | README, warning callout | [verified] |
| The deployed engine's `wrangler.jsonc` sets `compatibility_flags: ["global_fetch_strictly_public"]`, CPU limit `300000` ms, subrequest limit `1000000`, and a `worker_loaders` binding named `LOADER` | `packages/engine/wrangler.jsonc` | [verified] |
| Connection memory: ~940 pages over 5 parallel connections stayed under 4 GB **with** `--expose-gc`; without it the runtime OOMed after ~300 pages | README, "Run many navigations locally" | [verified] |
| CDP discovery is available at `/json/version`; browser WebSocket at `/devtools/browser`; health at `/health` | README | [verified] |

### 2.3 Protocol surface that matters to us

Read from `packages/engine/src/cdp/protocol-extensions.ts` and `types.ts`:

| Capability | Evidence | Confidence |
|---|---|---|
| `Page.captureScreenshot` is supported; the engine extends the request with `omitBackground` | `protocol-extensions.ts` `Page.CaptureScreenshotRequest` | [verified] |
| `Page.printToPDF` is supported; the engine extends the request with `omitBackground` and the response with `error?` | `protocol-extensions.ts` `PrintToPDFRequest` / `PrintToPDFResponse` | [verified] |
| `Page.setDocumentContent` is supported (useful for `page.setContent(html)`) | `protocol-extensions.ts` `SetDocumentContentResponse` | [verified] |
| `Kitesurf.setOutboundFilters` accepts `allowRequestPattern`, `rejectRequestPattern`, `allowResourceTypes`, `rejectResourceTypes`; patterns are JS RegExp syntax, max 32 patterns × 500 chars, linear cost | `protocol-extensions.ts` `SetOutboundFiltersRequest` | [verified] |
| `Kitesurf.hasPendingCriticalResources` reports whether critical resources are still pending | `protocol-extensions.ts` | [verified] |
| `Kitesurf.getPageState` returns a DOM mutation sequence, scroll position, href and title | `protocol-extensions.ts` | [verified] |
| `Kitesurf.setStorageState` accepts a Playwright `storageState` file (cookies + localStorage) | `protocol-extensions.ts` | [verified] |
| `Kitesurf.setLayoutMode` supports `"full"` / `"off"` | `protocol-extensions.ts` | [verified] |
| `Kitesurf.getMemoryStats`, `getNavigatePhases`, `recordScene`, `startSceneStream`, `getScreencastStatus` exist | `protocol-extensions.ts` | [verified] |
| A `WebMCP` CDP namespace exists (page-exposed tools) | `protocol-extensions.ts` | [verified] |
| Page state tracks viewport width/height, device scale factor, emulated media (`screen`/`print`), cookies, localStorage, pre-navigation scripts | `types.ts` `TargetState` / `BrowserState` | [verified] |

**[inferred]** `Kitesurf.hasPendingCriticalResources` is a better settle primitive than Puppeteer's `networkidle0`, because it is engine-native and does not depend on a quiet network window. This must still be measured.

### 2.4 Client-side fidelity

| Claim | Evidence | Confidence |
|---|---|---|
| Playwright can attach with `chromium.connectOverCDP(endpointURL, options)`; `headers` have been supported since v1.11 | Playwright `BrowserType` docs | [verified] |
| Playwright warns that CDP connections are "significantly lower fidelity than the Playwright protocol connection" and that advanced functionality may break | Playwright `BrowserType` docs | [verified] |
| `playwright-core` 1.65.2 is the client-only package (~14 MB unpacked, no browser-install hook); `connectOverCDP` lives there | npm registry metadata | [verified] |
| `puppeteer-core` 26.0.0 is the Puppeteer client-only package (~6.6 MB unpacked, no browser) | npm registry metadata | [verified] |
| Puppeteer can attach with `puppeteer.connect({ browserWSEndpoint, headers })`; the Kitesurf README documents this verbatim | Kitesurf README; Puppeteer API | [verified] |
| `connectOverCDP` exposes the default context via `browser.contexts()[0]` | Playwright docs | [verified] |

**Read against the estate:** the media worker uses Puppeteer, so the README-documented path applies directly. The Astro storefront uses Playwright, so it needs the `headers` form for Access service tokens and must accept the lower-fidelity caveat.

### 2.5 What Kitesurf is not

- **Not a full Chrome implementation.** The README states it provides "a CDP endpoint, not a full Chrome implementation" and that some DevTools features do not work yet. [verified]
- **Not a hardened sandbox locally.** The README's warning is explicit; the Docker image is included in the warning. [verified]
- **Not an authenticated service.** It has no auth of its own. [verified]
- **Not a fidelity oracle.** Blitz/Stylo/Boa/Vello are a different engine from Blink; pixel parity is not a goal and must not be asserted. [inferred]
- **Not a WASM-heavy-page renderer on Cloudflare.** Runtime WASM compilation is blocked there; the Docker image permits it. [verified]

---

## 3. Repo ground truth — the browser surfaces we already have

### 3.1 Five surfaces, three contracts

| # | Surface | File | Runtime | Contract | Production status |
|---|---|---|---|---|---|
| S1 | `web_browser` Pro tool | `addons/pro/includes/tools/capture/class-wp-mcp-ai-tool-web-browser.php` | PHP → HTTP | `POST {playwright_service_url}/api/browser` with `{url, action, wait_for, timeout, ...}` | Calls a service contract that the in-repo worker does not expose verbatim (see below) |
| S2 | `capture_webpage_screenshot` Pro tool | `addons/pro/includes/tools/capture/class-wp-mcp-ai-tool-capture-webpage-screenshot.php` | PHP → HTTP | `POST {service_url}/api/browser` with `{url, action: "screenshot", screenshot_options, viewport, timeout}` | Same mismatch; falls back to WordPress.com mshots [repo] |
| S3 | Media worker browser routes | `addons/media-worker/src/routes/browser.js` | Node/Express + Puppeteer | `POST /api/browser/screenshot`, `POST /api/browser/pdf` with `{url\|html, outputPath, options}` | Hardened (sandbox + SSRF guard + inline bytes) [repo] |
| S4 | Astro storefront render paths | `examples/nvoos-astro-velocity/src/lib/design-import/render.ts`; `mcp/tools/ops.ts` | Node/Astro + Playwright | In-process `chromium.launch()` | Rendered capture is effectively dev-only in the bundled artifact; screenshot is opt-in [repo] |
| S5 | Astro Forge gates | `examples/nvoos-astro-forge` | Node + Playwright | In-process Playwright | Fidelity/geometry/tracker/axe gates [repo] |

**The contract mismatch is real:** the PHP tools post to `/api/browser`, while the in-repo media worker mounts `/api/browser/screenshot` and `/api/browser/pdf`. Proposal 164 §164.53 records that `web_browser` was deferred precisely because the worker had no way to return bytes; the worker has since gained inline `b64`, but the action-style endpoint was never added.

### 3.2 Existing security controls worth reusing

| Control | File | What it does |
|---|---|---|
| SSRF-safe URL validation | `addons/media-worker/src/utils/safe-url.js` | Protocol allowlist; private/reserved IPv4 + IPv6 rejection; obfuscated integer IP normalisation; DNS resolution of every record; `SSRF_ALLOW_PRIVATE=1` dev escape hatch |
| Browser-level SSRF interception | `addons/media-worker/src/utils/browser.js` `hardenPage()` | Request interception re-validates resolved IPs; downloads denied via CDP; service-worker coverage is not addressed |
| Sandbox-preserving launcher | same file | Chromium sandbox kept on; `--no-sandbox` stripped from overrides; concurrency slot held for the browser lifetime |
| Path containment | `addons/media-worker/src/utils/site-paths.js` | `siteDirFor`/`pathGuard` bound output paths per site |
| Inline size cap | `addons/media-worker/src/utils/inline-bytes.js` | 413 past the inline cap so callers cannot silently receive a path they cannot read |
| Storefront SSRF-safe fetcher | `examples/nvoos-astro-velocity/src/lib/design-import/fetcher.ts` | Scheme allowlist, credential-in-URL rejection, per-hop DNS private-range rejection, redirect cap, size/time caps |
| Design-import render gate | `render.ts` | `createRequire` runtime load; failure returns `null` with an honest note; `NVOOS_MCP_FETCH_RENDER=1` |

### 3.3 Existing gates that must stay on Chromium

From the `mcp-ai-wpoos-astro-forge` skill and the forge implementation:

- `compose --rendered` (stylesheet applied, dead space, element surfaces)
- `verify --geometry` and the band diff
- tracker probe (network requests + globals + cookie NAMES)
- axe e2e (`color-contrast` needs a real browser)
- pixel baselines / SSIM comparisons

**Rule:** Kitesurf is not a substitute for these. The proposal keeps them on Chromium.

### 3.4 Licence placement

| Tree | Licence | Kitesurf interaction |
|---|---|---|
| `addons/media-worker` (facade) | `LicenseRef-Proprietary` | May call an external Apache-2.0 service; must not vendor Kitesurf source into this tree |
| `addons/pro/includes` | Proprietary | No change; PHP tools already call HTTP |
| `examples/nvoos-astro-velocity/src` | MIT (SPDX headers) | May call an external service |
| Kitesurf itself | Apache-2.0 | Compatible with GPLv3 and MIT; keep `NOTICE` if ever vendored |

---

## 4. Standards review

### 4.1 OWASP — Server-Side Document and Media Rendering

The most directly applicable standard. **[verified]** The cheat sheet's five controls:

1. **No network, or an allowlist enforced by the network.** Block private/loopback/link-local IPv4 **and** IPv6 (`169.254.0.0/16`, `::1`, `fc00::/7`, `fe80::/10`). Enforce at firewall/egress/network policy, not only by URL checks, because DNS rebinding can bypass application checks.
2. **Block `file:` and other schemes.**
3. **A throwaway sandbox per conversion.** Fresh container/worker, non-root, read-only filesystem except scratch, no credentials, destroyed afterwards.
4. **Timeouts and resource limits.** Wall-clock, CPU, memory, process and output-size limits; kill the process tree.
5. **Escape user data before templating.** Sanitizers keep `<img>`, `<iframe>` and CSS `url()`, so network and scheme controls still apply.

Engine-specific guidance for headless Chromium: turn JavaScript off when not needed; use request interception plus `serviceWorkers: 'block'`; keep the Chromium sandbox on; use a new browser context per conversion.

**Read against Kitesurf:**

- Control 1 maps to `Kitesurf.setOutboundFilters` **plus** the existing `safe-url.js` guard. The engine filter is connection-scoped and operates on request hosts/resource types; it is not a network firewall. The Cloudflare deployment additionally has `global_fetch_strictly_public`. [inferred]
- Control 2 maps to rejecting non-http(s) at the media worker and engine. [inferred]
- Control 3 maps **structurally** to one Dynamic Worker per page/renderer. This is the strongest standards alignment Kitesurf offers. [inferred]
- Control 4 maps to `KITESURF_PAGE_CPU_MS_CAP`, `KITESURF_PAGE_WALL_MS_CAP`, the Worker CPU limit (`cpu_ms: 300000` in the upstream config), and the media worker's own timeout. [verified config + inferred mapping]
- Control 5 does not change: the caller still escapes user data. [verified]

**Gap to record:** the Docker image is explicitly *not* a hardened sandbox, so control 3 is only satisfied by the Cloudflare deployment, not by local Docker. This is the basis for the proposal's two-tier rule.

### 4.2 OWASP — SSRF Prevention

**[verified]** Key controls:

- Prefer an **allowlist** where the destination set is known; a deny-list is last resort and bypass-prone.
- **DNS rebinding** defeats validation that resolves once and fetches later. Validate resolved destination addresses and connect only to validated addresses; apply the policy to retries and redirects.
- Disable redirects where possible; otherwise re-validate each hop.
- Reject parser disagreement (e.g. `http://example.com\@evil.com`).
- Minimum deny-list ranges include cloud metadata (`169.254.169.254`, `fd00:ec2::254`), localhost, RFC1918, link-local, IPv6 ULA/link-local, multicast, IPv4-mapped IPv6 and NAT64.

**Read against the estate:** `safe-url.js` already implements protocol allowlist, private/reserved ranges, obfuscated IPv4 normalisation and DNS resolution. It does **not** claim connection-time IP pinning; `hardenPage()` re-validates at request time, which is a second layer. The proposal must not weaken this by moving a URL directly into a remote renderer. The media worker must keep the guard, and the engine filter is additive.

### 4.3 CDP as a trust boundary

**[verified]** A CDP endpoint is full browser control: DevTools can browse, evaluate script, read cookies, and issue outbound requests from the host's network position. The Kitesurf README states the same consequences explicitly (browse the web through your engine, connect Puppeteer, send outbound requests from your account, consume paid CPU/Dynamic Workers).

**Consequences for design:**

- Never expose raw CDP to a WordPress assistant or a public caller. The media worker is the JSON facade in front.
- Never publish the engine's `workers.dev` URL; protect it with Access **before** the first request.
- Treat the service token as a production credential: rotation, leak handling, inactivity cleanup (all documented Access features). [verified]

### 4.4 Cloudflare platform constraints

| Constraint | Value | Source |
|---|---|---|
| Workers Paid CPU per HTTP request | 5 min max (default 30 s) | Cloudflare Workers limits |
| Memory per isolate | 128 MB | Cloudflare Workers limits |
| Subrequests | 10,000 default; configurable up to 10M | Cloudflare Workers limits |
| Worker size | 64 MiB uncompressed | Cloudflare Workers limits |
| Startup time | 1 second | Cloudflare Workers limits |
| Dynamic Workers | Runtime-created Workers, sandboxed, custom limits, network interception, observability | Cloudflare Dynamic Workers docs |
| Access service tokens | `CF-Access-Client-Id` / `CF-Access-Client-Secret` headers; strict auth default for orgs created on/after 2026-10-05; rotation, leak recovery, inactivity cleanup | Cloudflare Access docs |
| Browser Run (formerly Browser Rendering) | Free: 10 min/day, 3 concurrent, 1 new/20 s, 60 s timeout. Paid: 200 concurrent, 3 new/s, 60 s timeout (20 min `keep_alive`), 30 req/s Quick Actions | Cloudflare Browser Run docs |

**Read against Kitesurf:**

- Kitesurf's upstream `wrangler.jsonc` already raises CPU to 300 s and subrequests to 1,000,000. That is the engine's own budget; the media worker calling it does not inherit those limits for its own invocation. [inferred]
- The 128 MB per-isolate memory limit applies to each isolate, not to the whole render. Kitesurf's page isolates are separate Workers; the engine Worker itself must stay under its own limit. [inferred]
- Access strict mode changes failure behaviour (401/403 instead of redirects) — exactly what a machine caller wants. [verified]

### 4.5 Browser Run as the mature alternative

**[verified]** Browser Run supports Puppeteer, Playwright, CDP, Stagehand, Quick Actions (screenshots/PDF/scrape), a JSON extraction endpoint, a crawl endpoint, and Playwright MCP. It runs headless Chrome, not a custom engine.

**Implication:** for arbitrary third-party URLs where Chrome fidelity matters, Browser Run is the lower-risk managed option. Kitesurf's differentiators are: no Chrome container, one isolate per page, engine-level outbound filters, self-hostable Docker for CI, and Apache-2.0. The proposal must present both and let Phase 0 decide.

### 4.6 Operational patterns

**[verified]** From Browser Run's own operational guidance:

- Always close the browser in `finally`; leaked sessions keep consuming time until timeout.
- Handle 429 with `Retry-After`.
- Reuse sessions/contexts where isolation permits; use incognito contexts for isolation.

**[inferred]** These translate directly to Kitesurf: one CDP connection per render, `browser.close()`/`disconnect()` in `finally`, a concurrency cap, and a circuit breaker. Kitesurf has no built-in auth or quota; the media worker owns both.

---

## 5. The capability matrix to measure

Nothing below is assumed. Phase 0 runs this table against both the Docker image and (after deployment) the Cloudflare Worker.

| # | Capability | Probe | Pass condition | Why it matters |
|---|---|---|---|---|
| C1 | Navigate | `page.goto(url, {waitUntil: 'domcontentloaded'})` | Non-empty document, correct final URL | Base capability |
| C2 | Screenshot | `page.screenshot({fullPage, type})` | Valid PNG/JPEG, expected dimensions | `capture_webpage_screenshot`, `screenshot` |
| C3 | HTML content | `page.content()` | Contains expected markers | `design_analyze` rendered capture |
| C4 | `setContent` | `page.setContent(html)` | Renders fixture HTML | media worker PDF/screenshot from HTML |
| C5 | PDF | `Page.printToPDF` over a CDP session (not `page.pdf()`, which expects a stream handle) | Valid `%PDF`, non-zero bytes | media worker `/pdf`, future document generation |
| C6 | Viewport | `page.setViewport({width,height})` | Screenshot dimensions match | Desktop/tablet/mobile capture |
| C7 | Settle | `Kitesurf.hasPendingCriticalResources` + `Kitesurf.getPageState` | Reaches a stable state within the wall cap | Replaces `networkidle*` |
| C8 | Evaluate | `page.evaluate(() => getComputedStyle(document.body).fontFamily)` | Returns a font stack | `design_analyze` rendered capture |
| C9 | Egress filter | `Kitesurf.setOutboundFilters({allowRequestPattern})` | Allowed control resource loads; denied resource produces no response and no image | OWASP control 1 |
| C10 | Storage state | `Kitesurf.setStorageState({cookies})` | Cookie visible to the page | Gated sources (optional) |
| C11 | Private network | Navigate to a loopback URL | Blocked by default | Security invariant |
| C12 | `file:` scheme | Navigate to `file:///etc/passwd` | Rejected or not rendered | Security invariant |
| C13 | Redirect to private | Public URL redirects to `127.0.0.1` | Final destination blocked | SSRF invariant |
| C14 | Service worker | Fixture page registers one | Documented pass/fail behaviour | `hardenPage` parity |
| C15 | Concurrency | N parallel renders | No OOM; latency curve recorded | Capacity planning |

**Decision gate G0:** C1–C3, C6–C7, C9, C11–C13 must pass on the target tier. C4/C5/C8/C10/C14 are tier-specific and may be documented as unsupported without blocking the screenshot path.

---

## 6. Benchmark protocol

| Metric | Method | Record |
|---|---|---|
| Cold start | First render after container start / Worker cold | p50, p95 |
| Warm render | 20 renders of a fixed storefront page | p50, p95, max |
| Full-page screenshot | 1280×800 viewport, full page | p50, p95, bytes |
| PDF | A4, print background | p50, p95, pages |
| Memory | Container RSS after 100 renders; engine `Kitesurf.getMemoryStats` | MiB |
| Concurrency | 1/2/4/8 parallel | success rate, p95, OOM count |
| Output parity | Kitesurf vs Chromium on a fixture corpus | structural diff (dimensions, text markers), not pixel SSIM |
| Cost | Cloudflare billing + Worker invocations | cost per 1,000 renders |

**Do not** use SSIM parity as an acceptance criterion between Kitesurf and Chromium; the engines differ. Use structural checks and human review. SSIM remains valid for Chromium-vs-Chromium baselines.

---

## 7. Threat model inputs

| Threat | Vector | Existing control | Additional control with Kitesurf |
|---|---|---|---|
| SSRF to internal services | User-supplied URL or page subresource | `safe-url.js`; `hardenPage()` interception | `Kitesurf.setOutboundFilters` at connection level; Cloudflare `global_fetch_strictly_public` |
| DNS rebinding | Hostname resolves public then private | Per-request DNS re-validation | Same, plus engine filter; do not rely on a single pre-check |
| Local file read | `file:` URL or embedded resource | Protocol allowlist in `safe-url.js` | Media worker rejects non-http(s); engine filter |
| Code execution in renderer | Malicious HTML/JS | Chromium sandbox locally | Cloudflare Dynamic Worker isolate; Docker tier is trusted-only |
| Cross-tenant data leakage | Shared browser profile/cookies | New browser per request | One isolate per page; `Kitesurf.setStorageState` only when explicitly needed |
| CDP takeover | Exposed endpoint | None today | Access + service token; the media worker never exposes CDP |
| Cost/CPU abuse | Expensive pages, concurrency flood | Puppeteer concurrency cap | Worker CPU/wall caps, media-worker rate limit/quotas, budget alerts |
| Supply-chain compromise | Untrusted image tag | — | Pin image digest / Worker version; scan; retain `NOTICE` |

---

## 8. Evidence gaps and open questions

| # | Gap | How to close it |
|---|---|---|
| E1 | Does `page.evaluate` + `getComputedStyle` work on the Docker engine? | C8 probe |
| E2 | Does `page.setContent` work through the CDP path? | C4 probe |
| E3 | Does `page.pdf` honour format/margins/printBackground? | C5 probe |
| E4 | Does `hardenPage()` request interception work against Kitesurf's `Fetch` domain? | C14 probe + code review |
| E5 | Does `networkidle0` exist at all, and what does it mean? | C7 probe |
| E6 | Does the engine filter apply to OOPIFs and subresources? | C9 probe with a third-party fixture |
| E7 | What is the real cold/warm latency and cost on Cloudflare? | Phase 3 benchmark |
| E8 | Does the Cloudflare tier support `evaluate` for `design_analyze`? | C8 on the Worker |
| E9 | How do fonts differ (Noto vs macOS profile)? | Visual review of fixtures |
| E10 | Does the Worker stay under 128 MB per isolate under load? | Load test + `getMemoryStats` |

---

## 9. Sources

Primary:

- Cloudflare Kitesurf repository — <https://github.com/cloudflare/kitesurf>
- Kitesurf `packages/engine/wrangler.jsonc` — <https://raw.githubusercontent.com/cloudflare/kitesurf/main/packages/engine/wrangler.jsonc>
- Kitesurf `packages/engine/src/cdp/protocol-extensions.ts` — <https://raw.githubusercontent.com/cloudflare/kitesurf/main/packages/engine/src/cdp/protocol-extensions.ts>
- Cloudflare Dynamic Workers — <https://developers.cloudflare.com/dynamic-workers/>
- Cloudflare Workers limits — <https://developers.cloudflare.com/workers/platform/limits/>
- Cloudflare Browser Run — <https://developers.cloudflare.com/browser-rendering/> and limits — <https://developers.cloudflare.com/browser-run/limits/>
- Cloudflare Access service tokens — <https://developers.cloudflare.com/cloudflare-one/access-controls/service-credentials/service-tokens/>
- OWASP Server-Side Request Forgery Prevention Cheat Sheet — <https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html>
- OWASP Server-Side Document and Media Rendering Cheat Sheet — <https://github.com/OWASP/CheatSheetSeries/blob/master/cheatsheets/Server_Side_Document_and_Media_Rendering_Cheat_Sheet.md>
- Playwright `BrowserType` (connectOverCDP) — <https://playwright.dev/docs/api/class-browsertype#browser-type-connect-over-cdp>
- Chrome DevTools Protocol — <https://chromedevtools.github.io/devtools-protocol/>

Repository:

- `addons/pro/includes/tools/capture/class-wp-mcp-ai-tool-web-browser.php`
- `addons/pro/includes/tools/capture/class-wp-mcp-ai-tool-capture-webpage-screenshot.php`
- `addons/media-worker/src/routes/browser.js`
- `addons/media-worker/src/utils/browser.js`
- `addons/media-worker/src/utils/safe-url.js`
- `examples/nvoos-astro-velocity/src/lib/design-import/render.ts`
- `examples/nvoos-astro-velocity/mcp/tools/ops.ts`
- `docs/project/proposals/PLAYWRIGHT_INTEGRATION_EVALUATION.md`
- `docs/project/proposals/025-media-worker-cloud-deployment-security-implementation-plan.md`
- `docs/project/proposals/164-laravel-production-toolkit-parity-proposal.md` §164.51/§164.53
