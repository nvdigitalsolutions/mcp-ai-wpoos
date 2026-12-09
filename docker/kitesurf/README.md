# Kitesurf renderer (local / CI)

Opt-in Docker service for Proposal 178. It runs the upstream
[Cloudflare Kitesurf](https://github.com/cloudflare/kitesurf) engine on
`127.0.0.1:8787` and speaks the Chrome DevTools Protocol, so the media worker
(Puppeteer) and the Astro storefront (Playwright) can use it as a render
backend without installing Chromium.

## Trust boundary

**Trusted targets only.** The Docker image runs page JavaScript in `workerd`,
which is not a hardened sandbox, and the engine has no authentication. Use it
for:

- your own storefront,
- local fixtures,
- CI render smoke tests.

Do **not** use it for untrusted public URLs. Public targets belong on the
Access-protected Cloudflare tier (see
`docs/operations/deployment/kitesurf-renderer-setup.md`).

## Pin the image

The compose default is pinned to the released `2026.11.15` multi-arch image
index (`sha256:357fbf22…`). That is intentional: `:latest` and `main` are
never deployed. Override `KITESURF_IMAGE` only when moving to a newer reviewed
release:

```bash
KITESURF_IMAGE='ghcr.io/cloudflare/kitesurf@sha256:<digest>' \
  docker compose --profile render up -d kitesurf
```

## Start, health, stop

```bash
docker compose --profile render up -d kitesurf
curl -fsS http://127.0.0.1:8787/health
docker compose --profile render logs -f kitesurf
docker compose --profile render down
```

The engine holds roughly 350 MiB at idle and 550 MiB after rendering pages;
the compose service caps it at 2 GiB. Measured 2026-12-03 on image
`2026.11.15`: 637.5 MiB after 100+ renders, warm screenshot p50 ≈ 300 ms.

## Probe and benchmark

The probe harness lives in the media worker and uses its Puppeteer dependency:

```bash
cd addons/media-worker

# Fixture mode: the engine needs private egress to reach the host fixtures.
KITESURF_ALLOW_PRIVATE_NETWORK=1 docker compose -f ../../docker-compose.yml \
  --profile render up -d kitesurf
KITESURF_CDP_ENDPOINT=ws://127.0.0.1:8787/devtools/browser \
  node scripts/probe-kitesurf.mjs --mode=fixtures

# Security mode: no private-network override.
docker compose -f ../../docker-compose.yml --profile render up -d kitesurf
KITESURF_CDP_ENDPOINT=ws://127.0.0.1:8787/devtools/browser \
  node scripts/probe-kitesurf.mjs --mode=security

KITESURF_BENCH_SERVE_FIXTURES=1 \
KITESURF_CDP_ENDPOINT=ws://127.0.0.1:8787/devtools/browser \
  node scripts/bench-kitesurf.mjs

KITESURF_TEST_ENDPOINT=ws://127.0.0.1:8787/devtools/browser \
  node --test test/integration/kitesurf.test.js
```

## Wire a caller

Media worker:

```bash
RENDER_BACKEND=kitesurf
# Host-run media worker:
KITESURF_CDP_ENDPOINT=ws://127.0.0.1:8787/devtools/browser
# Container-run media worker on the same compose network:
# KITESURF_CDP_ENDPOINT=ws://kitesurf:8787/devtools/browser
RENDER_ASSET_HOSTS=cdn.example.com
```

Astro storefront:

```bash
NVOOS_RENDER_CDP_ENDPOINT=ws://127.0.0.1:8787/devtools/browser
```

Unset the variable to restore the Chromium path. The media worker's
`RENDER_BACKEND` defaults to `chromium`; the storefront falls back to
`chromium.launch()`.

## Environment notes

| Variable | Meaning |
|---|---|
| `KITESURF_IMAGE` | Pinned image reference (defaults to the released `2026.11.15` digest) |
| `KITESURF_NATIVE_EVAL=1` | V8 eval in the Docker image (the published default) |
| `KITESURF_ALLOW_PRIVATE_NETWORK=1` | Fixture runs only; never on a shared deployment |
| `KITESURF_CDP_ENDPOINT` | `ws://127.0.0.1:8787/devtools/browser` for local callers |
| `KITESURF_CDP_CLIENT_ID` / `_SECRET` | Only for the Cloudflare tier, not this one |
