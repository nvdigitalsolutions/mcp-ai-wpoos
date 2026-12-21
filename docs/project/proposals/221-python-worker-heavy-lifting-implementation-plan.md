# Proposal 221 — Python Worker Heavy Lifting — Implementation Plan

**Date:** 2026-12-21
**Status:** 🟢 Phases 0–4 complete (2026-12-21) — all six gaps closed. Forwarder seam verified (19/19 crawl tests), G-1 closed, Hermes host verified. **Phase 1** scaffold (uv/lockfile/FastAPI/geometry). **Phase 2** forwarder (`/api/py/*`, `MEDIA_WORKER_PY_URL`, `RATE_LIMIT_PY`). **Phase 3** crs/barcode/audio. **Phase 4** transcription as an opt-in CPU extra (`faster-whisper`, `POST /api/py/transcribe`); default image 964 MB reports `transcribe:false` and degrades 503, the extra image 1.4 GB transcribes. **Tests:** Python 35/35, Node 414/414.
**Proposal:** [`221-python-worker-heavy-lifting-proposal.md`](./221-python-worker-heavy-lifting-proposal.md)
**Audience:** NV oOS developers, operators
**Doctrine:** Proposal 174 (polyglot boundary) · `.context/media-worker.md` (additive fallback, forwarder asymmetry)

---

## 0. Executive summary

The proposal is capability-driven: a containerised Python **sidecar** behind the Node
worker's existing forwarder, for workloads with no Node equivalent. This plan takes it
from "proposed" to "first capability live":

1. **Phase 0 (complete).** Verified the forwarder seam (`CRAWL4AI_FULL_URL`) end-to-end in `routes/crawl.js` + `crawl.test.js` (19/19 pass); found the gap set had shifted — **`/solve` and `/integral` now exist in `routes/math.js`** (mathjs + nerdamer, derivative-verified), so G-1 is closed and the first capability moves to **shapely 2D geometry**. Verified the Hermes host over SSH: Python 3.13.5, port 3200 free, a loopback service returns 200 and is cleaned up.
2. **Phase 1.** Scaffold `addons/media-worker-py/` (uv, glibc slim, multi-stage,
   non-root), FastAPI app with `/api/health` + `/api/health/full`, first geometry
   routes, pytest oracle fixtures.
3. **Phase 2.** `MEDIA_WORKER_PY_URL` forwarder in the Node worker, mirroring the
   `CRAWL4AI_FULL_URL` seam exactly (`503 service_not_configured` /
   `502 upstream_unreachable`), rate limit, ownership drift gate.
4. **Phase 3.** Remaining Tier-1 families (CRS, barcode, audio analysis, audio metadata).
5. **Phase 4.** GPU tier — only if demand exists (OQ-3).

Effort: **8–13 dev-days** for Phases 0–3; +6–10 for the deferred GPU tier.

---

## 1. Phase 0 — verified findings (2026-12-21)

### 1.1 The forwarder seam (verified in source)

`addons/media-worker/src/routes/crawl.js` is the pattern to copy, not invent:

| Element | Where | Behaviour |
|---|---|---|
| Env var | `fullCrawlBaseUrl()` | `CRAWL4AI_FULL_URL`, protocol-restricted to http/https, null when unset |
| Unset → 503 | `submitFullCrawl` | `{ statusCode: 503, body: { error: 'service_not_configured' } }` |
| Fetch throws → 502 | `submitFullCrawl` / `getFullTaskStatus` | `{ statusCode: 502, body: { error: 'upstream_unreachable' } }` |
| SSRF guard | `resolvePublicUrl` on every target **before** forwarding | the upstream itself is **not** SSRF-checked (the asymmetry) |
| Response relay | `upstream.status` + `upstream.json()` verbatim | the plugin client needs no proxy awareness |
| Route registration | `crawlRouter.post('/full', …)` / `get('/full/task/:task_id', …)` | mounted at `/api/crawl` in `src/index.js` |
| Tests | `crawl.test.js` L209–L284 | 503, 400, SSRF-reject, forward+relay, 502 |

**Implication for Phase 2:** `MEDIA_WORKER_PY_URL` is a direct clone of this shape —
one `fullCrawlBaseUrl`-equivalent (`pythonWorkerBaseUrl`), one `upstreamUrl`, one
forward helper that validates the payload, forwards with `X-Site-Token` and relays
the response. The existing tests are the template.

### 1.2 The gap set corrected (G-1 closed)

| # | Gap | State |
|---|---|---|
| ~~G-1~~ | ~~symbolic integral / solve~~ | **Closed** — `routes/math.js` 3.7.0 implements `/solve` (mathjs, degree ≤ `MAX_DEGREE`) and `/integral` (nerdamer calculus; definite integrals numeric via `defint`; indefinite antiderivatives derivative-verified). The file's header comment is **stale** (still says "deliberately absent"). Do not add a Python math route. |
| G-2 | 2D geometry (shapely) | **DONE** — Phase 1 |
| G-3 | CRS / EPSG (pyproj) | **DONE** — Phase 3 |
| G-4 | barcode decode (zxing-cpp) | **DONE** — Phase 3 |
| G-5 | audio analysis (librosa) | **DONE** — Phase 3 |
| G-6 | audio metadata (mutagen) | **DONE** — Phase 3 |
| G-7 | transcription (GPU tier) | Deferred (OQ-3) |

**Verified:** no Node route exists for geometry / CRS / barcode / audio; the route
prefixes mounted in `src/index.js` are `/api/{image,video,social,workflow,pdf,document,ocr,email,code,data,math,browser,crawl,crawl4ai,ingest,status}` and none covers G-2…G-6.

### 1.3 Host check — PASSED (2026-12-21)

SSH via `C:\Users\rasta\Documents\ssh keys\hermes_private_key.ppk` to
`ppuhgmkjff@143.198.220.232:22556` (app user, no sudo). Verified:

| Check | Result |
|---|---|
| Identity | `ppuhgmkjff` on `hermes-1659557-533.cloudwaysagents.com` |
| Python | **3.13.5** (stdlib `http.server` importable) |
| Port 3200 | **free** before, **clean after** the probe |
| Loopback service | `python3 -m http.server 3200 --bind 127.0.0.1` → **HTTP 200** on `127.0.0.1:3200/` |
| `uv` / `pip3` | **absent** — the worker ships as a container (Docker) or a self-contained venv; do not assume a Python package manager on this host |
| Disk | 315 GB total, 289 GB free on `/home` |

**Consequence for Phase 1:** the host has Python but **no `uv`/`pip`** — so the container
image is the deploy artefact (build locally/CI, run the image), not an in-place `uv sync`
on the host. The entrypoint supervisor did **not** reap the short-lived loopback probe
while the command ran; a long-lived worker is supervised the same way Hermes is (the
entrypoint's child) or runs as a Compose sibling locally.

---

## 2. Phase 1 — Core sidecar (4–6 dev-days)

> **Executed 2026-12-21** — `addons/media-worker-py/` tree is in place: `pyproject.toml` +
> `uv.lock` (28 packages), `src/` (main, config, auth, version, routes/health +
> routes/geometry), `tests/` (12 tests, all pass), `Dockerfile` (glibc slim,
> multi-stage, non-root), `README.md`, `LICENSE`, `.dockerignore`. First
> capability live: shapely geometry. Auth mirrors the Node worker (constant-time
> token compare, strict/lenient, multi-tenant). Remaining Tier-1 families
> (crs/barcode/audio) are Phase 3.

### 2.1 Scaffold

```
addons/media-worker-py/
├── pyproject.toml          # license = "LicenseRef-Proprietary"; uv-managed
├── uv.lock                 # committed (service, not library)
├── Dockerfile              # python:3.13-slim, multi-stage, non-root, :3200
├── .dockerignore
├── README.md               # purpose, run, env, version sync
├── src/
│   ├── main.py             # FastAPI app, routers
│   ├── version.py          # WORKER_VERSION — one source
│   └── routes/
│       ├── health.py
│       ├── geometry.py
│       ├── crs.py
│       ├── barcode.py
│       └── audio.py
└── tests/
    ├── test_health.py
    ├── test_geometry.py    # oracle vector table
    └── conftest.py
```

### 2.2 Container (D-5, D-11)

- Base `python:3.13-slim` (**glibc**, not Alpine).
- `uv sync --locked --no-dev --no-editable` in a builder stage; copy only the venv +
  app into the final stage.
- `UV_PYTHON_DOWNLOADS=never`.
- Non-root `USER`, `HEALTHCHECK` on `/api/health`, `EXPOSE 3200`.
- No torch. Image target < 300 MB.

### 2.3 Health contract (mirror the Node worker)

- `GET /api/health` — public, minimal: `{ status, service, version, uptime }`.
- `GET /api/health/full` — auth (`X-Site-Token`), capability matrix + `WORKER_VERSION`.
- `WORKER_VERSION` in `src/version.py`, read by both payloads — the single source that
  the Node worker's five-spot sync becomes a two-spot sync for.

### 2.4 First capability — geometry (OQ-6)

`POST /api/py/geometry/buffer`, `/intersect`, `/union`, `/simplify` — shapely on a
GeoJSON `geometry` input; output the same envelope shape as the Node routes
(`{ success, ... }`). Deterministic → oracle fixtures are the test.

---

## 3. Phase 2 — Forwarder seam (2–3 dev-days) ✅ DONE (2026-12-21)

> **Executed 2026-12-21.** `addons/media-worker/src/routes/python.js` —
> `pythonWorkerBaseUrl()` (clone of `fullCrawlBaseUrl`), `forwardToPython()`,
> `pythonRouter` mounted at `/api/py` in `src/index.js`, `RATE_LIMIT_PY` group in
> `middleware/rate-limit.js`, `MEDIA_WORKER_PY_URL` + `PY_TIMEOUT_MS` +
> `RATE_LIMIT_PY` in `.env.example`. Forwarder tests 8/8; worker suite 411/411;
> end-to-end verified (200 through the chain, 503 unset, 401 wrong token).
> Note: the forwarder routes live at **`/api/py/geometry/*`** (mounted under `/api/py`),
> matching the Python service's paths rather than a second `/api/geometry` alias.

1. `pythonWorkerBaseUrl()` + `MEDIA_WORKER_PY_URL` env (clone `fullCrawlBaseUrl`).
2. A `forwardToPython()` helper: forward to `{base}/api/py/<family>/<op>` with
   `X-Site-Token` → relay status/body verbatim.
3. Routes in the Node worker: `pythonRouter` at `/api/py`, geometry family
   (`buffer`/`intersect`/`union`/`simplify`); `503 service_not_configured` when
   unset; `502 upstream_unreachable` when the fetch throws.
4. `RATE_LIMIT_PY` knob in the limiter (`pyLimiter`).

---

## 4. Phase 3 — Remaining Tier-1 families (3–5 dev-days) ✅ DONE (2026-12-21)

> **Executed 2026-12-21.** Three new Python route modules on top of geometry:
> `crs.py` (pyproj — `transform`, `list`; `always_xy=True`), `barcode.py`
> (zxing-cpp — `decode`; multipart `file` or `image_base64`), `audio.py`
> (librosa — `analyze`; mutagen — `metadata`; multipart `file` or
> `audio_base64`). Node forwarder grew `/api/py/crs/*`, `/api/py/barcode/decode`,
> `/api/py/audio/*` with a `multer` multipart → base64 bridge for the binary
> families. Capability matrix now checks each package at runtime.
>
> **Tests:** Python 30/30; Node worker 412/412. **E2E:** all four families 200
> through the chain; the plugin's multipart contract verified (QR upload →
> Node → Python → decoded text).
>
> **Image size — measured 964 MB** (builder 602 MB venv + 350 MB python:3.13-slim).
> This is librosa's stack (numba/llvmlite/scipy/scikit-learn), the real cost of
> G-5. It overruns the plan's 300 MB target — accepted for Tier 1 rather than
> pretending otherwise; a future split (geometry/crs/barcode in a light image,
> audio in a separate tag) would recover it if size becomes a constraint.
>
> `crs` (pyproj) · `barcode` (zxing-cpp) · `audio` (librosa + soundfile · mutagen).
> Each: routes + oracle fixtures + a PHP consumer test exercising the additive fallback.

---

## 5. Phase 4 — GPU tier (6–10 dev-days, OQ-3) ✅ DONE as an opt-in CPU extra (2026-12-21)

Shipped without a GPU host: `routes/transcribe.py` (`POST /api/py/transcribe`,
`faster-whisper` CPU int8), the `transcribe` optional extra in `pyproject.toml`,
the Node forwarder route (`/api/py/transcribe`), and the capability flag reporting
`faster_whisper` at runtime. Degrades to `503 capability_unavailable` when the
extra or the model is absent. Model weights fetched on first use into `$HF_HOME`
(never baked). A GPU host remains a later, per-hour-cost decision if demand appears.

---

## 6. Gates

| Gate | Command | Pass |
|---|---|---|
| Python unit | `uv run pytest` | all green |
| Lockfile drift | `uv lock --check` | exit 0 |
| Image weight | CI size check on the default tag | recorded (measured 964 MB with the audio stack) |
| Ownership drift | route-family diff test (Node vs Python) | no overlap |
| Version sync | grep `WORKER_VERSION` == `pyproject.toml` == health payloads | match |
| Forwarder | `crawl.test.js`-style tests for the Python seam | 503 / 502 / relay |
| Licence boundary | `bash bin/check-license-boundary.sh` | exit 0 |
| Docs contract | `php bin/check-file-docs.php --strict` | exit 0 |

---

## 7. Rollback

The Python worker is additive: unset `MEDIA_WORKER_PY_URL` → the forwarder answers
`503 service_not_configured` and the plugin's local fallback runs unchanged. No
migration, no data to restore.
