# Media Worker Python — Deployment & Operations

Deploy the NV oOS Python sidecar (`addons/media-worker-py/`) alongside the Node
`media-worker` and connect it through the Node worker's forwarder.

> **Prerequisite:** the Node media worker must be deployed and reachable. The
> Python worker is **private-network only** — the Nash worker is the only public
> edge (Proposal 221 D-9). Never publish the Python port publicly.

See [`221-python-worker-heavy-lifting-proposal.md`](../../project/proposals/221-python-worker-heavy-lifting-proposal.md)
for the design and [`221-…-implementation-plan.md`](../../project/proposals/221-python-worker-heavy-lifting-implementation-plan.md)
for the phase record.

---

## 1. What runs where

```
WordPress ──▶ Node media-worker (:3100, public) ──▶ Python media-worker-py (:3200, private)
                    MEDIA_WORKER_PY_URL ──────────────┘
```

The plugin never learns the Python URL. One env var on the Node worker
(`MEDIA_WORKER_PY_URL`) is the entire wiring.

## 2. Build the image

```bash
cd addons/media-worker-py

# Default (Tier 1: geometry, crs, barcode, audio) — ~964 MB
docker build -t media-worker-py:0.1.0 .

# With the transcription extra (Tier 2) — ~1.4 GB
docker build -t media-worker-py:0.1.0-transcribe \
  --build-arg UV_EXTRA=transcribe .
```

> The **transcription extra is opt-in**. The default image reports
> `transcribe: false` and `POST /api/py/transcribe` answers
> `503 capability_unavailable` (the plugin's local fallback then runs).

## 3. Run it

**Local Compose (sibling):**

```yaml
services:
  media-worker-py:
    build: ./addons/media-worker-py
    container_name: oos-media-worker-py
    environment:
      WORKER_API_TOKEN: ${WORKER_API_TOKEN}
      AUTH_MODE: strict
      PORT: 3200
    # no `ports:` — private network only
  media-worker:
    environment:
      MEDIA_WORKER_PY_URL: http://media-worker-py:3200
      # ... existing media-worker env
```

**Hermes host (Cloudways) — deployed 2026-12-21.** The host has Python 3.13.5
but **no Docker, no `uv`, no `pip`**, no systemd-user bus, and `/entrypoint.sh`
is root-only. The deployable form there is therefore a venv + `nohup` process,
not a container:

```bash
# on the host (<ssh-user>@<host-ip>:<ssh-port>)
cd ~/services/media-worker-py
/opt/hermes/.venv/bin/python3 -m venv .venv           # ensurepip bootstraps pip
.venv/bin/python -m pip install fastapi uvicorn pydantic pydantic-settings \
  python-multipart shapely pyproj pillow zxing-cpp librosa soundfile numpy mutagen
# token → ~/.hermes/.env (0600) as MEDIA_WORKER_PY_TOKEN=<random>
./ctl.sh start        # binds 127.0.0.1:3200, AUTH_MODE=strict
```

The repo carries the control script at
[`deploy/media-worker-py/ctl.sh`](../../../deploy/media-worker-py/ctl.sh)
(`start|stop|status`; it reads **only** the `MEDIA_WORKER_PY_TOKEN=` line —
never `source`s the `.env`, which has unquoted URLs).

Verified live on Hermes:

| Check | Result |
|---|---|
| `GET /api/health` | **200** `{"service":"nvoos-media-worker-py","version":"0.1.0"}` |
| `GET /api/health/full` | **401** without token, **200** with the token |
| capabilities | `geometry:true, crs:true, barcode:true, audio:true, transcribe:false` |
| `POST /api/py/geometry/buffer` | **200** (buffered polygon) |
| bind | `127.0.0.1:3200` (loopback) |
| Python deps | installed in `~/services/media-worker-py/.venv` |

**Reachability from the Node worker (Velocity) — one owner gate.** The worker
binds loopback, so it is reachable **only from Hermes itself** until one of:

1. **Tailnet (Proposal 206/218)** — **done on Hermes (2026-12-21):** Hermes
   joined the tailnet in userspace-networking mode (`tailscaled --tun=userspace-networking`,
   `tailscale up` as the app user, no root needed). `http://<hermes-tailnet-ip>:3200`
   answers from any tailnet peer (verified from the laptop). **Still open:** the
   Velocity host is **not** a tailnet node, so it cannot route the tailnet IP —
   `POST /api/py/geometry/buffer` through `worker.nvoos.cloud` answers `502`
   (connect timeout). Installing Tailscale on the Velocity app is a
   Cloudways-managed step (needs support / dashboard access).
2. **A Caddy route** on Hermes's HTTPS front (the same one serving `:9610`) —
   Cloudways Caddy terminates TLS on `:9610`; its config is `root`-owned and
   not accessible to the app user. A path block such as
   `handle_path /media-worker-py/* { reverse_proxy 127.0.0.1:3200 }` would
   expose the worker over HTTPS (`…:9610/media-worker-py/`). Needs Cloudways
   support or whoever holds root on the host.

Until either route exists the forwarder is in its designed safe state: when
`MEDIA_WORKER_PY_URL` is set but the route does not exist, `/api/py/*` answers
`502 upstream_unreachable` (connect timeout) — distinct from
`503 service_not_configured` when the URL is unset — and the plugin's local
fallback runs unchanged.

**Token alignment (done 2026-12-21).** The Python worker's `WORKER_API_TOKEN`
must equal the Node worker's `WORKER_API_TOKEN` (the forwarder sends the
latter as `X-Site-Token`). On Hermes that value is read from
`~/.hermes/.env` → `MEDIA_WORKER_PY_TOKEN` by `ctl.sh`; set it to the
Velocity `WORKER_API_TOKEN` and `./ctl.sh stop && ./ctl.sh start`. Verified:
the Velocity token returns **200** from the Hermes worker on
`POST /api/py/geometry/buffer` (it was 401 before).

**Node worker (separate host — Velocity).** Once a route exists, set
`MEDIA_WORKER_PY_URL` to the private address (e.g. the tailnet URL
`http://<hermes-tailnet-ip>:3200`, or `…:9610/media-worker-py` for the Caddy
path) and the **same** `WORKER_API_TOKEN` as `MEDIA_WORKER_PY_TOKEN` on
Hermes.

**Plain Docker (E2E on a dev box):**

```bash
docker run --rm -d -p 127.0.0.1:3200:3200 \
  -e WORKER_API_TOKEN=dev-token-1234567890 \
  -e AUTH_MODE=strict \
  media-worker-py:0.1.0
# then on the Node worker: MEDIA_WORKER_PY_URL=http://127.0.0.1:3200
```

> On Docker Desktop/WSL2 a container bridge IP (e.g. `172.17.0.2`) is **not**
> routable from the Windows host — publish on `127.0.0.1` and point the Node
> worker at it. On a shared compose network use `http://media-worker-py:3200`.

## 4. Auth

Same contract as the Node worker — set the **same** `WORKER_API_TOKEN` on both,
or use `SITE_TOKENS` for multi-tenant.

The Node worker sends `X-Site-Token` on every forwarded call; the plugin never
carries the Python secret. Token comparison is constant-time
(`hmac.compare_digest` over a SHA-256 digest).

## 5. Verify

```bash
# Public health (no auth)
curl http://<python-worker>:3200/api/health
# → {"status":"ok","service":"nvoos-media-worker-py","version":"0.1.0","uptime":…}

# Capability matrix (auth)
curl -H "X-Site-Token: <token>" http://<python-worker>:3200/api/health/full
# → {"capabilities":{"geometry":true,"crs":true,"barcode":true,"audio":true,"transcribe":false}}

# Through the Node forwarder
curl -X POST -H "X-Site-Token: <token>" -H "Content-Type: application/json" \
  -d '{"geometry":{"type":"Polygon","coordinates":[[[0,0],[2,0],[2,2],[0,2],[0,0]]]},"distance":1}' \
  http://<node-worker>:3100/api/py/geometry/buffer
```

## 6. Version sync

`src/version.py` (`WORKER_VERSION`) and `pyproject.toml` (`project.version`) must
match. A CI gate greps the two.

## 7. Rollback

The Python worker is additive: **unset `MEDIA_WORKER_PY_URL`** on the Node worker →
the `/api/py/*` routes answer `503 service_not_configured` and the plugin's local
fallback runs unchanged. No migration, no data to restore.

## 8. Environment variables (Node worker side)

| Variable | Default | Notes |
|---|---|---|
| `MEDIA_WORKER_PY_URL` | unset | Base URL of the Python worker. Unset → `/api/py/*` answer 503. |
| `PY_TIMEOUT_MS` | `30000` | Forwarder request timeout (min 1000). |
| `RATE_LIMIT_PY` | `120` | Rate-limit group for `/api/py/*`. |

## 9. Environment variables (Python worker side)

| Variable | Default | Notes |
|---|---|---|
| `PORT` | `3200` | Listen port. |
| `WORKER_API_TOKEN` | — | Shared secret (`X-Site-Token`). |
| `WORKER_API_TOKEN_PREVIOUS` | — | Rotation overlap window. |
| `AUTH_MODE` | `lenient` | `strict` fails closed when no token is configured. |
| `SITE_TOKENS` | — | Multi-tenant JSON map (always fail-closed). |
| `HF_HOME` | `~/.cache/huggingface` | Where Whisper weights are fetched on first use. |

## 10. Troubleshooting

| Symptom | Likely cause |
|---|---|
| `503 service_not_configured` from `/api/py/*` | `MEDIA_WORKER_PY_URL` unset on the Node worker |
| `502 upstream_unreachable` | Python worker down / wrong host / port not reachable across the network |
| `401` from `/api/py/*` | Token mismatch between Node worker and Python worker |
| `503 capability_unavailable` on transcribe | default image (no extra) or model download failed |
| Forwarder times out (30 s) | oversized payload or the Python side is slow — raise `PY_TIMEOUT_MS` |
