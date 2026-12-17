# nvoos-astro-velocity — Velocity Deploy Setup

> Companion to `examples/nvoos-astro-velocity/README.md` (Proposal 092 plan,
> deploy runbook §9). The app deploys to Cloudways **Velocity** (managed
> Node.js: NGINX + PM2) using the connected-repo mirror pattern established
> by Proposal 085 §3.3.

## Repos

| Repo | Visibility | Role |
|---|---|---|
| `nvdigitalsolutions/mcp-ai-wpoos` (`examples/nvoos-astro-velocity/`) | Public | Source of truth (MIT). Build, tests, and mirror assembly run here. |
| `nvdigitalsolutions/nvoos-astro-velocity` | **Public** (owner decision Q6) | Deploy mirror — prebuilt `dist/` + BFF + runtime `package.json`. Flat history, force-pushed by `sync-nvoos-astro-velocity.yml`. **Never commit here directly.** |

## One-time activation

1. Create the public mirror repo `nvdigitalsolutions/nvoos-astro-velocity`.
2. Add a repo-scoped deploy token as the monorepo secret
   `NVOOS_ASTRO_VELOCITY_REPO_TOKEN`.
3. Run the sync workflow once via `workflow_dispatch` (backfills the mirror).
4. In Velocity: create a Node.js app, connect the mirror repo.

## Velocity app settings

| Setting | Value |
|---|---|
| Root directory | repo root (`package.json` at the top) |
| Entry file | default — `server.js` (one-line shim → `scripts/serve.mjs`; PM2 requires the root entry and the shebang) |
| Build command | none (a no-op `npm run build` shim ships as the second line of defence) |
| Node version | 22 LTS (Astro 7 engines: ≥ 20.3.0) |
| Persistent storage folder | Only needed when `NVOOS_MCP_STATE_FILE` is used — point it at a dedicated folder (e.g. `data`) and set that folder here |

> **Unlike the console mirrors:** the Astro SSR runtime needs its
> dependencies, so the mirror keeps a real `package.json` and Velocity runs
> its normal `npm install`. Only `dist/` is prebuilt.

## Environment variables (app-level `.env` in Velocity)

| Variable | Required | Purpose |
|---|---|---|
| `NVOOS_TARGET_SITE` | yes | Backend origin for the `/api/*` (→ `nvoos-commerce/v1`) and `/media/*` proxies. No backend admin is proxied — the admin is the standalone Astro CMS on `/manage` |
| `ASTRO_SITE` | no (runtime) | **Bake-time only** — the mirror rebuild sets it (default `https://astro.nvoos.cloud`, repo variable `ASTRO_SITE` / dispatch `client_payload.astro_site`). A runtime value does nothing. |
| `NVOOS_CURRENCY` | no | Price formatting + JSON-LD (default `USD`) |
| `PORT` | no | **Injected by Velocity** — do not set manually. A committed/manual `.env` `PORT` (observed: 3025) must match the routing target or pages won't be served. |
| `NVOOS_PROXY_CACHE` / `NVOOS_PROXY_CACHE_MAX_TTL` | no | Micro-cache kill-switch / TTL cap (default enabled, 300 s) |

`NVOOS_API_BASE` is a **build-time only** variable (CI/dev fixture loop) —
the runtime binds to the same-origin `/api/*` proxy and needs no origin
config. Since PR #7284 the request URL takes priority over any baked
`NVOOS_API_BASE` at runtime (regression: SSR pages 500ed fetching the baked
fixture origin). **Proposal 104:** no route fetches at build anymore (the
PDP prerender was dropped), so the mirror rebuild runs with NO
`NVOOS_API_BASE` — `npm run build:prod-sim` is the CI-pinned hermetic gate.

## `/mcp` assistant surface (Proposal 095)

`/mcp` is the Streamable HTTP mount of `nvoos-astro-mcp` (21 tools: design,
CMS, ops — each carrying a `title` + spec `annotations` for client-side
rendering/gating). It ships in the mirror build via the `astro:build:done`
integration (`dist/mcp-entry.mjs`) and needs these vars to be useful — and
to stay secure — on Velocity:

| Variable | Required | Purpose |
|---|---|---|
| `NVOOS_MCP_TOKEN` | **yes** | Bearer token accepted by the write gate (constant-time compare). Generate a long random value; store in Vault and in the NV oOS Remote Sites connection credentials — never in the repo |
| `NVOOS_MCP_HOSTS` | **yes** | Comma-separated Host allowlist (MCP DNS-rebinding guard). Default is `localhost,127.0.0.1,[::1]` — on Velocity set `astro.nvoos.cloud` (plus any test hostname) or every `/mcp` request is rejected |
| `NVOOS_MCP_ORIGINS` | no | Comma-separated browser-origin allowlist for **cross-origin** clients. Same-origin browser requests (the /manage Design tab) are allowed automatically when the Origin host matches the Host-validated request host; empty = cross-origin browsers denied (CLI/plugin clients don't send Origin) |
| `NVOOS_MCP_RATE_MAX` / `NVOOS_MCP_RATE_WINDOW_MS` | no | Per-IP rate limit (default 120 requests / 60 000 ms). Per-instance, not fleet-wide |
| `NVOOS_MCP_STATE_FILE` | no | Durable design-state path (default off). Set e.g. `data/nvoos-design-state.json` so token/theme changes survive restarts; the dir must be writable by the node process and the file must live inside the app's **persistent storage folder** (see below) or it is deleted on every Velocity deployment |
| `NVOOS_SSR_API_ORIGIN` | no | Origin the server uses to verify manager sessions (`/auth/me`) and to resolve contract calls from tools; falls back to `NVOOS_API_BASE` |
| `NVOOS_MCP_SCREENSHOT` | no | Opt-in `screenshot` tool. Off by default — the browser binary + headless launch cost only makes sense where an assistant does visual verification. With `NVOOS_RENDER_CDP_ENDPOINT` set, the tool uses the remote renderer instead of a local browser |
| `NVOOS_RENDER_CDP_ENDPOINT` | no | Remote CDP endpoint for rendered capture and `screenshot`, e.g. `ws://127.0.0.1:8787/devtools/browser` (host-run caller against the trusted Docker tier), `ws://kitesurf:8787/devtools/browser` (same compose network), or `wss://render.nvoos.cloud/devtools/browser` (Access-protected Cloudflare tier). Unset = local `chromium.launch()` |
| `NVOOS_RENDER_CDP_CLIENT_ID` / `_SECRET` | no | Cloudflare Access service-token headers for the remote endpoint. Both required together; never set them for the local Docker tier |
| `NVOOS_RENDER_CDP_TIMEOUT_MS` | no | CDP connect budget (default 15000) |
| `NVOOS_REBUILD_WEBHOOK_URL` (+ `_TOKEN`) | no | Enables the `rebuild_trigger` tool. Point it at the mirror sync `repository_dispatch` URL (repo-scoped PAT as `_TOKEN`) or any rebuild webhook; the tool errors when unset |
| `NVOOS_REVALIDATE_TOKEN` | no | Shared secret for `POST /internal/revalidate/` — tag-based purge of the in-process Astro route cache (Proposal 104 Q3). Unset disables the route (503). Per-instance only: fleet-wide invalidation remains the mirror redeploy loop |
| `NVOOS_STOREFRONT_ORIGIN` | no | Override for the origin `preview_url` / `screenshot` render (http/https only). Defaults to the inbound request Host (scheme from `X-Forwarded-Proto`, then socket TLS state), so behind Velocity it usually needs no value; set it only when a proxy rewrites the Host |

Auth model: reads are public; design writes accept the bearer token **or** a
manager session cookie; contract writes (`cms_*` writes, `media_upload`)
require the manager cookie (the backend enforces `manage_astro` anyway).
Every write emits an audit log line `[mcp] audit tool=… via=… ip=…`.

## Persistent storage (Cloudways deployment cleanup, Dec 2026)

Velocity deployments now make the app tree match the Git repo exactly and
delete files that are not in the repo. This app is stateless apart from the
optional design-state file (`NVOOS_MCP_STATE_FILE`, default off) — media and
uploads are proxied to WordPress (`/media/*`), not stored in the app.

- If `NVOOS_MCP_STATE_FILE` is **not set**: no persistent folder is needed.
- If it **is set**: keep the file in one dedicated folder inside the app root
  (e.g. `data/` or `.nvoos/`, already gitignored), set that folder as the
  app's **persistent storage folder** in Velocity deployment settings, and
  point `NVOOS_MCP_STATE_FILE` inside it. One folder per app; subfolders are
  covered; code changes to files inside the persistent folder are not applied
  on deploy.
- Removed repo files (e.g. old hashed `dist/` chunks) are now deleted by the
  platform; the boot-time stale-prerender guard in `scripts/serve.mjs` stays
  as a defence-in-depth cleanup.

See [`velocity-persistent-storage.md`](velocity-persistent-storage.md).

## Troubleshooting

- **Pages 500 while `/api/*` returns 200** — the SSR fetch layer is hitting a
  stale/baked base. Check the mirror `dist/` for a baked fixture origin
  (`grep -r localhost:8123 dist/server/chunks/`). Fixed by the
  request-URL-first precedence in `resolveBase()` (PR #7284, regression-tested
  in `tests/unit/client.test.ts`).
- **Bridge contract 404s on the backend** — a mid-request late-loader can load
  the bridge after `rest_api_init`. `Plugin::init()` is idempotent and
  registers routes directly when hooks already fired (PR #7281). If a WPCode
  snippet (`probe-nvoos-astro-bridge`) was used as an interim fix, remove it once
  the permanent build is deployed.
- **Zip upload creates a random-suffix plugin folder** — an earlier copy of
  the folder exists. Delete both entries, then re-upload a zip whose
  top-level folder is `nvoos-astro-bridge/` (PowerShell `Compress-Archive`;
  `tar -a` produces broken zips).

## Caching contract

| Path | Headers |
|---|---|
| `/_astro/*` (hashed chunks) | `public, max-age=31536000, immutable` (Astro standalone) |
| Prerendered PDPs | `public, s-maxage=3600, stale-while-revalidate=86400` — set per route (D4); PDP prerender pages carry route-level headers |
| SSR PLP/home | `public, s-maxage=300, stale-while-revalidate=60` |
| `sitemap.xml` / `robots.txt` | `public, s-maxage=3600` |
| `/api/*` (proxied) | Micro-cached only when the bridge marks `Cache-Control: public` (B1) — `X-Cache-Status: HIT/MISS/BYPASS` |

## A/B coexistence (owner decision Q1: keep A/B)

The licensed leg (`nvoos-funiq-velocity`) is now the **Payload admin** leg
(repackaged 2026-10-29 — the licensed item contains no web PWA; see
`docs/operations/deployment/nvoos-funiq-velocity-setup.md`). It serves the
mobile app's native Payload contract on its own origin/DB — no
web-rule splitting between the two legs is required. The split below was
written for the original manual PWA deploy and remains valid for any
storefront-level A/B the owner runs.

## Revalidation

Prerendered catalog pages update at build. The bridge's `RebuildWebhook`
(Phase 2.3) closes the loop automatically:

1. On the backend site, set the options:
   - `funiq_bridge_rebuild_webhook_url` =
     `https://api.github.com/repos/nvdigitalsolutions/mcp-ai-wpoos/dispatches`
   - `funiq_bridge_rebuild_webhook_token` = a repo-scoped PAT
2. Every catalog write (products, promotions, promocodes, terms, banner /
   carousel) fires one **debounced** (10 min) POST on shutdown.
3. The `repository_dispatch` trigger in `sync-nvoos-astro-velocity.yml`
   re-runs the sync → rebuild + mirror push → Velocity redeploys.

SSR paths (PLP/home) revalidate within `s-maxage` between builds anyway.

Theme policy changes (Proposal 105) ride the same loop: a successful
`PATCH /globals/theme` fires the rebuild webhook, so prerendered pages
re-bake the policy; SSR pages pick the new policy up within 60 s
(`s-maxage=60` on the doc) plus the SSR cache revision (cache entries carry
`policy.updatedAt`).

## Theme policy (Proposal 105)

The bridge serves the owner-set theming policy at `GET /globals/theme`
(public) / `PATCH /globals/theme` (`manage_astro`):

```json
{ "policy": "auto", "contrast": "auto", "defaultTheme": "dark",
  "updatedAt": "2026-11-03T09:00:00Z", "$extensions": {} }
```

- `policy`: `auto | light | dark | brand:<slug>` — forced values disable the
  storefront theme switcher (next-themes/Foxi behaviour); `auto` = visitor
  preference → system → `defaultTheme`.
- `contrast`: `auto | standard | high` — governs the high-contrast axis.
- Unknown `brand:<slug>` fails open to `auto` (never bricks rendering); the
  slug must exist in the storefront's ADS theme registry (`/mcp` `theme_*`).
- Edit from the /manage settings ("Theme policy" section) or the REST route.
- MCP `theme_apply` is preview-only in production under a forced policy
  (set `NVOOS_THEME_PREVIEW=1` to preview; the policy stays the serving
  authority).

## Content, variants, checkout (Proposal 106)

- `GET/POST /content/pages` + `GET/POST /content/posts` (writes gated) serve
  WP pages/posts with `contentRendered` (builder caveat: pages authored in
  Elementor/WPBakery render only while the builder is active) and Rank
  Math/Yoast SEO meta passthrough. Storefront routes: `/pages/{id}/{slug}`,
  `/blog/`, `/blog/{id}/{slug}`. Hybrid local content: `src/content/**`
  renders when no envelope doc matches (WP wins on slug collision).
- Variants: Woo variable products carry an additive `variants` array on
  single-doc GETs (simple products have no key); listings stay flat.
- Checkout: `GET /globals/shop` (checkout URL + display currency); the cart
  page links out to Woo's checkout with the comma-form add-to-cart URL
  (simple products; variant lines show a note until the T1 cart resource).

## Shopify → WP headless migration (Proposal 106 runbook)

1. **P0 Import** — official WooCommerce "Migrate & Import from Shopify" tool
   (or Shopify Data Migrator for redirects/webhook sync); dry-run first;
   export the Shopify URL-redirect list.
2. **P1 Envelope** — set `funiq_bridge_products_source = woo`; run bridge
   PHPUnit + `sync:bridge-fixtures` (format-only diff).
3. **P2 Brand** — `design_analyze` the Shopify storefront (Proposal 098) →
   ADS theme; `PATCH /globals/theme` to force it (or `auto`).
4. **P3 Redirects** — Shopify redirect export → forge `redirects.json` /
   Woo redirects; handle-only URLs resolve via the content/products slug
   lookups; verify with the crawl gate + LHCI.
5. **P4 Commerce** — `PATCH /globals/shop` with the Woo checkout URL; cart
   handoff verified end-to-end.
6. **P5 Content** — pages/blog served via `content/*`; forged site parity.
7. **P6 Launch** — full gates: JS-disabled crawl spec, axe, LHCI, prod-sim
   build, mirror rebuild; A/B cutover per the routing section below.

## A/B coexistence routing (owner decision Q1: keep A/B)

The licensed PWA app (`nvoos-funiq-velocity`) stays live as rollback. Once
both Velocity apps exist, split traffic with Velocity **web rules**
(available via the Cloudways MCP `app_web_rules_update`, type `redirect`):

- `temporary` redirect on `src: /` with condition `cookie ~ nvoos_front=astro`
  → the Astro app origin (canary by cookie).
- The inverse rule on the Astro app for `nvoos_front=pwa` (rollback).

Both apps point at the same backend, so the bridge serves both namespaces
(`nvoos-commerce/v1` + legacy) without conflict.

## Rollback

Redeploy the previous mirror commit (`git push -f` of the prior flat commit)
or flip the A/B routing back to the PWA app — no data migration involved.
