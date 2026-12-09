# Kitesurf renderer on Cloudflare — deployment & operations

**Proposal:** [178](../../project/proposals/178-kitesurf-render-backend-proposal.md)
**Status:** deployment runbook (the Worker is upstream code, not this repository)
**Trust boundary:** public/untrusted targets only behind Cloudflare Access

This runbook deploys the upstream
[`cloudflare/kitesurf`](https://github.com/cloudflare/kitesurf) engine as a
pinned Worker and connects the existing media-worker facade to it. It does not
add a second facade in this repository: the media worker already owns caller
auth, rate limits, URL validation, path containment and the Puppeteer client.

## 1. What you need

| Requirement | Why |
|---|---|
| Cloudflare account on the **Workers Paid** plan | Kitesurf creates a Dynamic Worker per page; Dynamic Workers are a paid capability |
| A hostname for the renderer (custom domain preferred) | `workers.dev` is public by default; Access must be on before traffic |
| Cloudflare Zero Trust enabled | Access application + service token |
| The media worker running on a Node host | It is the only caller; it holds the service token |
| A pinned Kitesurf release tag or commit | `main` is never deployed. Verified release: `2026.11.15` (`81eaba8a937ba31a12ad28bb58e3b015b593463f`) |

Do not start the deployment if you cannot create the Access application first.
The README is explicit: between `wrangler deploy` and enabling Access the
engine is public.

## 2. Deploy the upstream

Use a separate working copy — do not vendor Kitesurf into this repository.

```bash
git clone https://github.com/cloudflare/kitesurf.git
cd kitesurf
git checkout 2026.11.15

pnpm install --frozen-lockfile
pnpm run deploy -- \
  --name nvoos-kitesurf-renderer \
  --var KITESURF_PAGE_CPU_MS_CAP:15000 \
  --var KITESURF_PAGE_WALL_MS_CAP:30000
```

The Docker tier is pinned to the same release by image digest:
`ghcr.io/cloudflare/kitesurf@sha256:357fbf22e4f56fb7dc7fabb6ea40f11f748adc5ef22645109d3f5402a45460c0`.

Record the tag/commit and the deployed version in the change ticket and in
§9 of this document.

> `pnpm run deploy` builds with Bazel and uploads with Wrangler. The first
> build downloads the DevTools frontend and compiles the Rust core; expect a
> long first run. `--dry-run` builds without uploading.

## 3. Access before traffic

### 3.1 Create the application

1. Zero Trust → Access controls → Applications → Add a self-hosted application.
2. Domain: the renderer hostname (for example `render.nvoos.cloud`).
3. Add a **Service Auth** policy for a dedicated service token.
4. Create the service token. Copy the Client ID and Client Secret once; they
   are shown only at creation.
5. Turn on **strict service token authentication** if your organisation
   settings allow it. New organisations have it on by default; it makes a
   failed machine request return 401/403 instead of a login redirect.

Store the token in the media worker's secret store — never in this repository.

### 3.2 Block the human surfaces

The machine caller needs `/devtools/*` and `/health`. It does not need the
landing page or the Chrome DevTools frontend:

- Add a WAF custom rule on the renderer hostname that blocks `/` and
  `/inspector/*`.
- Do not enable a public route or a version URL that bypasses Access.
- If you use `workers.dev`, follow Cloudflare's "Manage access to
  `workers.dev`" instructions; a custom domain with a self-hosted Access app
  is the preferred shape.

### 3.3 Verify the gate

```bash
# Without credentials: 302 to login, or 401/403 under strict mode.
curl -sS -o /dev/null -w '%{http_code}\n' https://render.nvoos.cloud/health

# With the service token: 200.
curl -sS -H "CF-Access-Client-Id: $CF_ACCESS_CLIENT_ID" \
  -H "CF-Access-Client-Secret: $CF_ACCESS_CLIENT_SECRET" \
  https://render.nvoos.cloud/health
```

## 4. Connect the media worker

Add to the media worker's environment:

```bash
RENDER_BACKEND=kitesurf
KITESURF_CDP_ENDPOINT=wss://render.nvoos.cloud/devtools/browser
KITESURF_CDP_CLIENT_ID=<service token id>
KITESURF_CDP_CLIENT_SECRET=<service token secret>
KITESURF_CONNECT_TIMEOUT_MS=15000
KITESURF_SETTLE_TIMEOUT_MS=30000
KITESURF_SETTLE_QUIET_MS=500
RENDER_ASSET_HOSTS=cdn.example.com    # only if pages load assets from another host
# RENDER_FALLBACK=chromium           # only when this host actually has Chromium
```

`KITESURF_HARDEN_PAGE` stays unset. The engine egress allowlist is the
primary second layer behind `safe-url.js` and fails closed; page-level request
interception on Kitesurf is not part of the C1–C15 gate and should be verified
against a staging target before it is enabled.

## 5. Probe and load test

```bash
cd addons/media-worker
KITESURF_CDP_ENDPOINT=wss://render.nvoos.cloud/devtools/browser \
KITESURF_CDP_CLIENT_ID=... KITESURF_CDP_CLIENT_SECRET=... \
  node scripts/probe-kitesurf.mjs --mode=cloudflare

KITESURF_CDP_ENDPOINT=wss://render.nvoos.cloud/devtools/browser \
KITESURF_CDP_CLIENT_ID=... KITESURF_CDP_CLIENT_SECRET=... \
KITESURF_BENCH_URL=https://<own-storefront>/ \
  node scripts/bench-kitesurf.mjs
```

Gate: C1–C3, C6–C7, C9 and C11–C13 must pass. C4/C5/C8/C10/C14 are
tier-specific; record them as supported or unsupported.

## 6. Caps, budgets and alerts

| Control | Setting |
|---|---|
| Per-page CPU | `KITESURF_PAGE_CPU_MS_CAP=15000` (start) |
| Per-page wall time | `KITESURF_PAGE_WALL_MS_CAP=30000` (start) |
| Engine CPU limit | Upstream `wrangler.jsonc` sets `cpu_ms: 300000` |
| Media-worker concurrency | `PUPPETEER_MAX_CONCURRENT` |
| Media-worker rate limit | Existing `express-rate-limit` configuration |
| Cloudflare spend | Account spending limit + notification |
| Kill switch | `RENDER_BACKEND=chromium`, disable the Access app, delete the Worker |

## 7. Observability

- Enable Workers Logs or a Tail Worker on the engine.
- The media worker logs `renderer`, `renderer_version`, `settle.strategy`,
  `settle.ms`, `timings`, `size`, `outcome`, and `harden`.
- Alert on breaker-open, 5xx rate, p95 above the SLO and spend above budget.
- Never log cookies, `Authorization`, `CF-Access-Client-Secret`, or full URLs
  whose query strings may contain secrets.

## 8. Incident and rollback

### Suspected exposure

1. `RENDER_BACKEND=chromium` on the media worker (stops upstream use).
2. Disable the Access application and delete the service token.
3. Review Access and Worker logs for unexpected callers.
4. Rotate any secret that may have been present in the Worker environment.
5. Re-deploy only after the exposure is understood.

### Token rotation

1. Create a new Access service token.
2. Update the media worker secret and restart.
3. Run the probe.
4. Revoke the old token after the overlap window.

### Cost spike

1. Lower `PUPPETEER_MAX_CONCURRENT` and the page wall cap.
2. Check `render_requests_total` by action and caller.
3. Use `RENDER_BACKEND=chromium` as the immediate stop.

## 9. Deployment record

| Field | Value |
|---|---|
| Kitesurf tag/commit | |
| Worker name | `nvoos-kitesurf-renderer` |
| Renderer hostname | |
| Access application | |
| Service token name + expiry | |
| Probe result file | `docs/operations/deployment/kitesurf-probe-results.md` |
| Deployed by / date | |

## 10. What is not deployed from this repository

- The Kitesurf engine itself (upstream, Apache-2.0).
- A second JSON facade (the media worker is the facade).
- Any raw CDP route for assistants or public callers.
- Any Chromium binary on the media-worker host.
