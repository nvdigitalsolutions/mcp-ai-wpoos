# Proposal 221 — Python Worker Sidecar for Heavy Lifting (Containerised `media-worker-py`)

**Status:** 🟢 Phases 0–4 complete (2026-12-21) — forwarder seam verified (19/19 crawl tests), G-1 closed (mathjs/nerdamer), Hermes host verified (Python 3.13.5, :3200 free, no uv/pip → container artefact). **Phase 1** scaffolded `addons/media-worker-py/` (uv + lockfile, FastAPI health + auth, shapely geometry, 12/12 pytest, 303 MB image). **Phase 2** forwarder live in `addons/media-worker`: `MEDIA_WORKER_PY_URL` + `/api/py/*` routes + `RATE_LIMIT_PY` + 8/8 tests; end-to-end plugin-shaped request → Node → Python verified (200), unset URL → 503, wrong token → 401. **Phase 3** all Tier-1 families live: crs (pyproj), barcode (zxing-cpp), audio (librosa + mutagen) — Python 30/30, Node 412/412, E2E all four families 200 (multipart contract verified). Image 964 MB (librosa stack). **Phase 4** transcription shipped as an **opt-in extra** (faster-whisper, CPU int8 — no GPU host needed): `POST /api/py/transcribe`; default image reports `transcribe:false` and degrades to 503; the extra image (1.4 GB) transcribes; Python 35/35, Node 414/414.
**Date:** 2026-12-21
**Phase:** 1 — Proposal / Research
**Author:** NV oOS coding agent (Zed)
**Estimated effort:** 8–13 dev-days across 5 phases (§10) for the pure-Python core (G-1 closed in Phase 0); +6–10 dev-days for the optional GPU/Whisper tier (§10.5)
| **Priority:** Medium — capability-driven, not stack-driven. Nothing is blocked today; five documented gaps are filled (§1.2).
**Relates to:** 174 (polyglot boundary — the governing doctrine) · 067 (Model Foundry — Python sidecar precedent) · 025 (media worker cloud deployment security) · 079 (F&B ingest × media-worker offload — the additive-fallback precedent) · 031 (crawling + Crawl4AI facade — the Python-forwarder precedent) · 218 (Hermes host — the existing Python-capable box) · 176 (classical ML gap analysis) · 220 (robotics math — a consumer of the symbolic gap)
**Skills:** `mcp-ai-wpoos-polyglot-boundary` · `mcp-ai-wpoos-plugin` · `mcp-ai-wpoos-test-suite` · `mcp-ai-wpoos-gateway-ops` · `mcp-ai-wpoos-laravel-runtime` · `mcp-ai-wpoos-git-ops`
**Implementation plan:** [`221-python-worker-heavy-lifting-implementation-plan.md`](./221-python-worker-heavy-lifting-implementation-plan.md) (to follow — see §10 for the phase outline and §13 for the ownership map)
**Research companion:** this document carries the research inline (§11 Sources) — no separate research file until Phase 0 re-verifies the live hosts.

---

## 0. Decision Record

### 0.1 Decisions taken in this proposal

| # | Decision | Consequence |
|---|---|---|
| **D-1** | **A Python worker is a *sidecar* in Proposal 174's role table — the same role as `addons/media-worker` — not an adapter, client, gateway or tool pack.** | §3. No re-litigation of "can Python implement `Nvoos\Core\Domain\Port\*`". It cannot. |
| **D-2** | **`media-worker-py` never becomes a second source of truth.** It owns *new* capabilities only — workloads with no Node equivalent. Any capability the Node worker already serves is **out of scope**, with no duplicate route. | §5.2 ownership matrix. This is the guard against the drift the doctrine warns about. |
| **D-3** | **The WordPress plugin never talks to the Python worker directly.** It keeps one client trait (`WP_MCP_AI_Media_Worker_Client`), one token chain, one envelope. The **Node worker** forwards to Python over the same SSRF guard it already uses for `CRAWL4AI_FULL_URL`. | §4.1 topology. Zero new PHP seams; the plugin's auth, rate-limit and fallback chains stay unchanged. |
| **D-4** | **The Python worker is a separately deployable Docker container.** Two deployment targets: local Compose (sibling service) and a remote host (the Hermes Cloudways box already runs Python 3.13, or a GPU host if the GPU tier is ever justified). | §6. One image, two targets; no host is assumed to have a Python toolchain for the Node sidecar. |
| **D-5** | **The pure-Python core ships first.** `sympy`, `shapely`, `pyproj`, `zxing-cpp`, `librosa`, `soundfile`, `mutagen` — no torch, no GPU, no model weights. The torch/Whisper/ONNX tier is a separate, opt-in container release. | §5.1 tiers, §10 phases. Keeps the default image ~100–200 MB and torch-free. |
| **D-6** | **Every route is additive and fails closed.** Worker unset or unreachable → `503 capability_unavailable` → the plugin's existing local fallback runs invisibly. No existing behaviour changes. | §7.1, following `.context/media-worker.md` Rule 1 and the F&B cascade (079). |
| **D-7** | **Licence tier follows Proposal 174: the tier decides the licence.** The Python worker is a *sold product* tree (Proprietary), same as `addons/media-worker`. If extracted as its own repo it stays proprietary; the eight-artefact checklist (§14) applies if it ever relicences. | §8. `UNLICENSED` in `pyproject.toml`, `LicenseRef-Proprietary` SPDX header. |
| **D-8** | **One wire, two containers, one version protocol.** The Python worker reports `WORKER_VERSION` on both health payloads and carries a drift gate in CI. | §9. The media worker's five-spot sync (#6881/#6887) is the precedent; a second sidecar multiplies it, so it gets its own gate. |
| **D-9** | **The forwarder is the only network edge.** The Python service binds loopback inside the private network and **rejects** public egress; the Node worker's SSRF guard runs on every target before proxying, and the Python side is deliberately not SSRF-checked (the same asymmetry as the Crawl4AI proxy). | §7.2, §11.1 (OWASP SSRF allowlist). |
| **D-10** | **Proposal number 221** — 220 is the highest existing entry (`220-robotics-mathematics-pro-toolkit-proposal.md`). | Verified by directory listing. |
| **D-11** | **No `pip`/`requirements.txt` in CI.** `uv` with a committed lockfile (`uv.lock` is committed for the service, not for a library), Python 3.13 base (glibc, not Alpine — torch/ONNX wheels target glibc), multi-stage build. | §6.1, §11.2. Matches the measured best practice; Alpine breaks native wheels. |
| **D-12** | **The worker is stateless.** No persistent storage folder; scratch is `os.tmpdir()` and wiped on deploy. No queue state on disk (Redis only if cluster mode is ever enabled). | §6.3, following `velocity-persistent-storage.md`. |

### 0.2 Open questions for the owner

| # | Question | Recommendation | Gates |
|---|---|---|---|
| **OQ-1** | **Is a Python worker still the right answer now that `addons/media-worker` is at 3.7.0 with ~50 npm packages?** | Yes, but *only* for the five gaps in §1.2. If no gap is worth a container, close the proposal and add the missing pure-JS pieces individually. | Phase 0 |
| **OQ-2** | **Does the Hermes host run the Python worker, or a separate Cloudways app?** | **RESOLVED — Hermes host, verified 2026-12-21:** Python 3.13.5, port 3200 free, a loopback service returns 200 and cleans up; **no `uv`/`pip` on the host**, so the deploy artefact is the container image (built locally/CI), not an in-place `uv sync`. Move to a dedicated app when CPU/GPU pressure shares the box. See §6.2. | Phase 1 |
| **OQ-3** | **GPU tier now or later?** | **RESOLVED — shipped as an opt-in CPU extra, no GPU host required.** `faster-whisper` on CPU int8 (tiny.en/small.en) is enough for the plugin's use; the extra adds ~450 MB and the model is fetched on first use into `$HF_HOME` (never baked). A GPU host stays a later, per-hour-cost decision if demand appears. | Done |
| **OQ-4** | **Should the forwarder live in `media-worker` or in the plugin?** | In `media-worker` (D-3). The plugin keeps one client trait; the Node worker owns the Python URL env. | Phase 2 |
| **OQ-5** | **Do we ship the Python worker to the `mcp-ai-wpoos-media-worker` mirror repo or a new one?** | A **new** mirror (`nvoos-media-worker-py`) — separate image, separate deploy cadence, separate language. The Node mirror stays as-is. | Phase 1 |
| **OQ-6** | **What is the first capability?** | ~~sympy `/math/integral` + `/math/solve`~~ — **closed, routes now exist in the Node worker.** First capability moves to **`shapely` 2D geometry** (`/api/py/geometry/*`) — deterministic, oracle-friendly (a vector table is the test), and absent from the Node route list. | Phase 0 |

---

## 1. Executive Summary

The question that produced this proposal was: *should we create a `media-worker-py` to get access to Python services/packages so we have more options and stacks?*

The answer is **yes, but narrowly**: a Python **sidecar** for the specific workloads where the Python ecosystem has no Node equivalent, fed through the forwarder pattern the Node worker already uses for a Python Crawl4AI deployment, and never a second implementation of anything `addons/media-worker` already does.

The repository already contains the doctrine that says this. [Proposal 174](./174-polyglot-boundary-and-cross-language-sdk-proposal.md) fixed the role table — a non-PHP language can only be a *client*, *gateway*, *tool pack* or *sidecar*, and `addons/media-worker` is the front-line sidecar. **D-1** puts `media-worker-py` in that same row. What Proposal 174 also warns against is the failure mode: *every port creates a second source of truth for behaviour*. This proposal is therefore capability-driven and additive, with an ownership matrix (§5.2) that makes duplication structurally impossible.

There is already a production precedent for the topology: `CRAWL4AI_FULL_URL` in the Node worker is a **token-gated, SSRF-validated forwarder to a real Python Crawl4AI deployment** (`.context/media-worker.md` § *Full-Crawl4AI Proxy*). The envelope contract is preserved, the plugin's client is unaware, and the capability is opt-in. `media-worker-py` slots into that same shape with the same guard — the only difference is that the Python side is ours.

### 1.1 What exists today (verified)

| Capability | Where | State |
|---|---|---|
| Node sidecar: ~50 npm packages, image/document/OCR/email/social/crawl/math/status routes | `addons/media-worker/` (3.7.0) | Shipped |
| Python-forwarder pattern (SSRF guard + token gate + contract-preserving relay) | `CRAWL4AI_FULL_URL` in `routes/crawl.js` | Shipped |
| Additive-fallback discipline (local PHP path always runs when worker absent) | `.context/media-worker.md` Rule 1, F&B cascade (079) | Shipped |
| Polyglot role table, licence tiers, conformance vectors | Proposal 174 + `mcp-ai-wpoos-polyglot-boundary` skill | Shipped |
| Python-capable host, supervised, behind Cloudways HTTPS | Hermes box (`/opt/hermes`, **Python 3.13.5 verified 2026-12-21**, port 3200 free, no uv/pip — Proposal 218) | Shipped |
| Two first-party Python packages (`nvoos-mcp-client-py`, `qb-desktop-mcp` installer) | `packages/`, `examples/` | Shipped |
| **A Python worker for heavy-lifting** | — | **Not started** |
| ~~**Symbolic integral / solve**~~ | `routes/math.js` **now implements both** (`/solve` via mathjs, `/integral` via nerdamer calculus, derivative-verified) | **Closed — no longer a gap** (Phase 0 finding) |
| **Audio signal analysis** (beats, tempo, onset, VAD) | absent from Node route list | **Gap** |
| **2D geometry / CRS / barcode decode** | absent from Node route list | **Gap** |
| **Transcription / diarization** | `tesseract.js` is OCR only | **Gap** |

### 1.2 The gaps this proposal closes (and only these)

| # | Gap | Python owner | Why Node can't (cleanly) |
|---|---|---|---|
| G-2 | **2D geometry** (buffer / intersect / join / simplify) | `shapely` | no maintained JS equivalent at the same level; turf does 3D/LatLng, not planar GEOS geometry |
| G-3 | **Coordinate reference systems** (EPSG transforms) | `pyproj` | no Node equivalent bundled; PROJ bindings exist but are C-extension-first and heavier |
| G-4 | **Barcode / QR decode** | `zxing-cpp` | `qrcode` encodes only — there is no decode route |
| G-5 | **Audio signal analysis** (tempo, beats, onsets, spectral) | `librosa` + `soundfile` | `fluent-ffmpeg` is a subprocess wrapper; real analysis needs numpy/scipy |
| G-6 | **Audio metadata** (ID3, tags) | `mutagen` | not in the route list |
| G-7 | **Transcription** (opt-in GPU tier) | `faster-whisper` / `whisper.cpp` / `pyannote` | OCR only today; no speech-to-text anywhere |

**G-2 onward are the pure-Python core (D-5); G-7 is the GPU tier (D-5, OQ-3).** The original G-1 (symbolic integral/solve) was **closed during Phase 0**: `routes/math.js` at 3.7.0 implements both — `/solve` (mathjs, polynomial degrees ≤ `MAX_DEGREE`) and `/integral` (nerdamer calculus, with definite integrals numerical via `defint` and indefinite antiderivatives derivative-verified). The stale header comment at the top of that file still says they are "deliberately absent"; the routes below it are the truth. **Do not add a Python integral/solve route** — that would be exactly the duplicate the ownership matrix forbids.

---

## 2. Goals & Non-Goals

### Goals

1. **Close the five deterministic Python-shaped gaps** (G-2…G-6, after Phase 0 closed G-1) with a containerised sidecar that speaks the same envelope contract as the Node worker.
2. **Reuse the three proven edges**: the SSRF guard, the token chain, the additive-fallback rule. No new plugin surface.
3. **Keep the default image torch-free** and the deployment stateless, so it fits the same operational footprint the Node worker already has.
4. **Make the boundary enforceable** — an ownership matrix and a drift gate, not a convention.
5. **Publish the operational contract** — env vars, health payloads, version sync, backup/rollback — mirroring `.context/media-worker.md`.

### Non-Goals

- Re-implementing any **existing** media-worker route in Python (D-2).
- Making `lib/core` talk to Python (D-1).
- Serving a general-purpose "run arbitrary Python" endpoint. There is no `POST /api/py/exec`.
- A machine-learning stack in the default image (D-5).
- Changing WordPress-core behaviour or the plugin's client trait (D-3).
- Shipping a second orchestrator or a second queue. The Node worker's queue stays authoritative.

---

## 3. Why sidecar — the doctrine, applied

Proposal 174's table, restated for the record:

| Role | Owns | This proposal |
|---|---|---|
| **Client** | calls an MCP server | not this |
| **Gateway** | re-publishes an upstream catalogue | not this |
| **Tool pack** | authors its own tools; no upstream | not this |
| **Sidecar** | **runs a workload the host cannot** | **this — same row as `addons/media-worker`** |

The doctrine's hard rule is that *the core stays PHP*, told from *data, not code*: conformance vectors, JSON schemas, the protocol. `media-worker-py` is a workload runner behind the wire, so it obeys that rule by construction — it exposes **enveloped HTTP routes**, not a PHP port.

**What it must not become** (from the same doctrine): a translation of `lib/core` (215k LOC, zero-dependency) or a second implementation of the Node worker. The moment both workers accept `/api/image/optimize`, there are two sources of truth and no gate that can tell which is right. §5.2 prevents that.

---

## 4. Architecture

### 4.1 Topology — one wire, two containers

```
WordPress (PHP)
   │  WP_MCP_AI_Media_Worker_Client (one trait, one token chain, one envelope)
   ▼
addons/media-worker  (Node 22, :3100)          ← public URL, SSRF guard, rate limits
   │  forwards over the same SSRF-validated path it already uses for CRAWL4AI_FULL_URL
   ▼  MEDIA_WORKER_PY_URL  (opt-in env, loopback/private only)
addons/media-worker-py  (Python 3.13, :3200)   ← never public, never directly in WP config
   └─ /api/py/<family>/<op>  → same envelope contract
```

The plugin **never** learns a second URL. There is no `WP_MEDIA_WORKER_PY_URL` constant; the Node worker owns that env var. That keeps the plugin's auth, rate-limit and fallback chains exactly as they are (D-3).

### 4.2 Ownership matrix (the anti-drift gate)

| Family | Owner | Notes |
|---|---|---|
| image / video / document / pdf / email / social / crawl / browser / code / data / ocr / status | **Node** | unchanged; Python must **not** add these routes |
| math: derivative / simplify / matrix | **Node** | unchanged |
| math: integral / solve | **Python** | new — the two documented gaps |
| geometry / crs / barcode | **Python** | new |
| audio: analyse / metadata | **Python** | new |
| transcribe (GPU tier) | **Python** | new, opt-in |

A route that appears in both workers fails the ownership gate (§9). The gate is a small test that reads each worker's route table and diffs by family — the same "two homes need a drift gate" rule the conformance vectors use.

### 4.3 The forwarder seam (in Node)

Extend the existing `CRAWL4AI_FULL_URL` pattern rather than inventing a second one:

- `MEDIA_WORKER_PY_URL` — opt-in. Unset → the Python routes answer `503 service_not_configured` (exact `CRAWL4AI_FULL_URL` behaviour).
- The SSRF guard runs on **every** request target before forwarding. The Python service itself is deliberately **not** SSRF-checked (the asymmetry documented for the Crawl4AI proxy: reaching a private sibling container is the point).
- The body is forwarded **contract-preserving** so the plugin client needs no proxy awareness.
- Token: the Node worker holds the Python shared secret and sends it as `X-Site-Token`; the plugin never sees it.

---

## 5. Capability tiers and packages

### 5.1 Tier 1 — the pure-Python core (default image)

**No torch, no GPU, no model weights.** Measured wheel sizes are small; the whole image should land well under 300 MB.

| Package | What it buys | Maintenance posture | Notes |
|---|---|---|---|
| `shapely` | planar 2D geometry (GEOS bindings) | Originate/GEOS; stable, low churn | G-2 — **first capability (OQ-6)** |
| `pyproj` | CRS / EPSG transforms | PROJ core, decades old | G-3 |
| `zxing-cpp` | QR / barcode **decode** | active C++ port with Python wheels | G-4 — `qrcode` only encodes |
| `librosa` | audio analysis (tempo, beats, onset, spectral) | active 0.10+/0.11 | G-5 |
| `soundfile` | audio I/O (libsndfile) | active | pairs with librosa |
| `mutagen` | audio metadata / ID3 tags | active | G-6 |
| `numpy` | numerics | foundational | transitive, unavoidable |

Framework: **FastAPI + Uvicorn**, multi-stage image, non-root, health route split from ready route (§6.1, §11.4).

### 5.2 Tier 2 — transcription (opt-in, later)

Only if demand exists (OQ-3). Pick one of these three, in order of preference:

| Package | Shape | Trade-off |
|---|---|---|
| **`faster-whisper`** | CTranslate2, ~4–8× faster than reference | pragmatic default; CTranslate2 wheels, not full torch |
| **`whisper.cpp` binding** (e.g. `pywhispercpp`) | compiled binary, zero torch | lightest; the `nvoos-dictate` app already proves local inference |
| **`pyannote-audio`** | real diarization ("who said it") | *requires* torch — only if diarization is the goal |

### 5.3 Tier 3 — model inference (opt-in, later)

`onnxruntime` (CPU-only, ~50–100 MB) is the escape valve — CLIP / depth / detector-style models without torch. Only when a concrete capability request beats the cost.

### 5.4 Explicitly out of scope

`transformers` (drags in torch, duplicates the worker's existing `openai`/`@google/generative-ai` provider calls), and **anything already covered by the ~50 existing npm deps** — `sharp` (imaging), `pdf-lib`/`pdfkit`/`pdfjs`/`pypdf` (PDF), `exceljs` (tabular), `chart.js`/`matplotlib` (charts), `tesseract.js` (OCR), `puppeteer`, `katex`/`mathjs`/`nerdamer`.

---

## 6. Deployment

### 6.1 Container (Docker, D-4/D-11)

- **Base:** `python:3.13-slim` (glibc). **Not Alpine** — torch and ONNX wheels target glibc/manylinux; Alpine breaks them (measured in §11.2 sources).
- **Packaging:** `uv` + a committed `uv.lock`; multi-stage build (`uv sync --locked --no-dev --no-editable` in a builder stage, copy only the venv + app into the final stage). `UV_PYTHON_DOWNLOADS=never` in the image to stop a `.python-version` mismatch producing a 350 MB surprise.
- **Runtime:** FastAPI under Uvicorn; Gunicorn with UvicornWorker only if workers > 1 is ever needed (the documented production shape).
- **Non-root user**, `HEALTHCHECK` on `/api/health`, `EXPOSE 3200`.
- **No torch in the default image** (D-5); tier 2/3 are separate image tags, not extras in one fat image.

### 6.2 Where it runs

| Target | When | Why |
|---|---|---|
| **Local Compose** (sibling service) | dev + CI | same `docker-compose.yml` as `media-worker`; `http://media-worker-py:3200` |
| **Hermes host** (Proposal 218) | first remote target | already Python 3.13.5 on Debian 13, already supervised by `/entrypoint.sh`, already behind Cloudways Caddy HTTPS |
| **Dedicated Cloudways app** | when CPU/GPU pressure shares the box | separate deploy cadence |
| **GPU host** (RunPod/Modal, §11.3) | only if tier 2/3 is justified | $0.75–$3.95 per GPU-hour; not a default |

**The Hermes host is a real advantage here** (OQ-2): it is a managed, supervised, Python-capable box that already exists, so Phase 1 can prove the forwarder against a live host without provisioning anything new. Port 3200 is free (the host uses 9610/10610/13989/<ssh-port>).

### 6.3 Statelessness and the deploy-cleanup rule

The worker is **stateless** (D-12). Velocity deployments now make the app tree match Git **exactly** and delete anything not in the repo (`velocity-persistent-storage.md`). So:

- Scratch → `os.tmpdir()` (wiped on deploy — expected and desired).
- **No persistent storage folder** required.
- **No queue state on disk.** Redis only if cluster mode is ever enabled (as with the Node worker).
- Any runtime-edited file (e.g. a provider-key file) must be tracked in Git or use env vars — same discipline as the Node worker's `PROVIDER_KEYS_FILE`.

---

## 7. Security posture

### 7.1 Fail closed, fail additive

- **Unset URL → `503 service_not_configured`.** The plugin's local fallback runs invisibly (D-6, Rule 1).
- **Python down → `502 upstream_unreachable`**; the forwarder returns it and the cascade continues.
- **No `POST /api/py/exec`.** Routes are explicit, allowlisted operations; there is no arbitrary-code endpoint.
- **Rate limits** mirror the Node worker's `RATE_LIMIT_*` families (a `RATE_LIMIT_PY=…` knob).

### 7.2 The network edge (D-9)

- The Python container **binds loopback/private network only** — never a public port. The Node worker is the only public edge.
- **The SSRF guard is the Node worker's** and runs before every forward. The Python side is deliberately not SSRF-checked — the same asymmetry as the Crawl4AI proxy.
- If the Python worker ever makes outbound requests of its own (tier 2/3 model downloads, say), it inherits the **allowlist-first** standard (OWASP SSRF Prevention Cheat Sheet, §11.1): explicit scheme allowlist (https), resolve-then-check, reject private/reserved ranges, re-check at connect time (DNS-rebinding safe).
- Shared secret `X-Site-Token` is held **by the Node worker**, timing-safe comparison on the Python side; the plugin never carries it.

### 7.3 Supply chain

- `uv.lock` committed and `--locked` in builds; a drifted lockfile fails CI.
- No `requirements.txt`.
- Image pinned to a digest in deploy configs; `uv build` verified in CI.
- Tier 2/3 model weights are pinned and checksummed (never downloaded at request time).

---

## 8. Licensing (Proposal 174, applied)

Per Proposal 174's tier table — **the tier decides the licence, never the reverse**:

| Tier | Licence | This tree |
|---|---|---|
| Shared kernel | MIT | — |
| Distribution channel | GPL-3.0-or-later | — |
| **Sold product** | **Proprietary** | **`media-worker-py`** (same row as `addons/media-worker`) |

`pyproject.toml` → `license = "LicenseRef-Proprietary"`; every source file carries the `LicenseRef-Proprietary` SPDX header (the Node worker's `// SPDX-License-Identifier: LicenseRef-Proprietary` is the precedent). If the tree is ever relicensed, the eight-artefact checklist (Proposal 174 §5) applies — including the easy-to-miss item 7, **the mirror/sync workflow target**.

---

## 9. Versioning, health and drift gates

- **Five-spot → two-place.** The Node worker's `package.json` → lockfile → `/api/health` ×2 → `WORKER_VERSION` partial-bump miss (#6881/#6887) is the precedent. For the Python worker: `pyproject.toml` version → `uv.lock` → `/api/health` + `/api/health/full` → a module-level `WORKER_VERSION` → the `ADDON_INVENTORY` row. A CI grep fails a mismatch.
- **Health:** `/api/health` (public, minimal) and `/api/health/full` (auth, capability matrix) mirror the Node worker exactly.
- **Ownership drift gate:** a test diffs the two workers' route-family tables and fails on overlap (§4.2).
- **Conformance vectors** where behaviour is shared as *data* (e.g. a symbolic result shape), per Proposal 174 §3 — not shared code.
- **CI:** there is no suite for `addons/**` today (Proposal 174 Finding F-4). `media-worker-py` ships with its own `uv run pytest` job on the same trigger as the Node worker; bitrot is the predictable failure mode otherwise.

---

## 10. Phases

### 10.1 Phase 0 — Decide and verify (1–2 dev-days)

- Close OQ-1/OQ-6: pick the first capability (recommended: sympy `integral` + `solve`).
- Verify the Hermes host can run a loopback FastAPI process under `/entrypoint.sh` and that port 3200 is free (OQ-2).
- Confirm the Node forwarder seam by reading the `CRAWL4AI_FULL_URL` path end-to-end.

### 10.2 Phase 1 — Core sidecar (4–6 dev-days)

- `addons/media-worker-py/` scaffold: `pyproject.toml`, `uv.lock`, `Dockerfile` (multi-stage, glibc, non-root), `src/`.
- FastAPI app with `/api/health`, `/api/health/full`, and the first two `/api/py/math/*` routes.
- `pytest` suite with oracle fixtures (sympy results are deterministic — a vector table is the test).
- New mirror repo `nvoos-media-worker-py` + sync workflow (OQ-5).

### 10.3 Phase 2 — Forwarder seam (2–3 dev-days) ✅ DONE (2026-12-21)

- `MEDIA_WORKER_PY_URL` env + forwarder in `addons/media-worker/src/routes/python.js` — reuses the `CRAWL4AI_FULL_URL` shape: `503 service_not_configured` when unset, `502 upstream_unreachable` on fetch throw, `X-Site-Token` forwarded, verbatim response relay.
- `RATE_LIMIT_PY` group in `middleware/rate-limit.js` (`pyLimiter`).
- `pythonRouter` mounted at `/api/py` in `src/index.js`; geometry routes: `/buffer`, `/intersect`, `/union`, `/simplify`.
- Ownership drift gate in `routes/python.test.js` (Python families do not overlap Node-owned families).
- **Verified:** 8/8 forwarder tests, 411/411 worker tests, end-to-end 200 through the chain, 503 unset, 401 wrong token.

### 10.4 Phase 3 — Remaining Tier-1 families (3–5 dev-days) ✅ DONE (2026-12-21)

- `crs.py` (pyproj): `POST /api/py/crs/transform` (`always_xy=True`), `POST /api/py/crs/list`.
- `barcode.py` (zxing-cpp): `POST /api/py/barcode/decode` — multipart `file` or `image_base64`.
- `audio.py`: `POST /api/py/audio/analyze` (librosa) + `/metadata` (mutagen) — multipart `file` or `audio_base64`.
- Node forwarder: `/api/py/crs/*`, `/api/py/barcode/decode`, `/api/py/audio/*` (multer multipart → base64 bridge for the binary families).
- Capability matrix checks each package at runtime (`importlib.util.find_spec`).
- **Verified:** Python 30/30, Node 412/412, E2E all four families 200; image 964 MB (librosa stack).

### 10.5 Phase 4 — GPU tier, only if justified (6–10 dev-days, OQ-3) ✅ DONE as an opt-in CPU extra (2026-12-21)

Shipped as `uv sync --extra transcribe` + `routes/transcribe.py`: `POST /api/py/transcribe`
with `faster-whisper` on CPU int8 (default `small.en`, override `model`/`language`;
model fetched on first use into `$HF_HOME`). Degrades to `503 capability_unavailable`
when the extra or the model is absent. Default image unchanged (964 MB, `transcribe:false`);
the extra image is 1.4 GB and transcribes. No GPU host required — the deferred GPU-host
question remains only if demand outgrows CPU.

---

## 11. Research and sources

### 11.1 Security — SSRF

- **OWASP Cheat Sheet — Server Side Request Forgery Prevention**: allowlist-first, resolve-then-check, reject private/reserved ranges, re-check at connect time. https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html
- **Preventing SSRF in Python (2026)**: explicit scheme allowlist before any other check; blocklists are a last resort. https://safeguard.sh/resources/blog/python-ssrf-prevention
- **SSRF via webhooks**: route egress through a proxy/network policy that enforces the same IP-range denylist at the network layer. https://safeguard.sh/resources/blog/ssrf-via-webhooks-explained

**Implication:** the Python worker binds private-only (D-9); if it ever egresses, allowlist-first; the Node guard is the edge.

### 11.2 Packaging and image

- **Astral — Using uv in Docker**: multi-stage, `--no-cache`/`UV_NO_CACHE`, cache mount trade-offs. https://docs.astral.sh/uv/guides/integration/docker/
- **uv in Production (Docker/CI/lock files)**: `UV_PYTHON_DOWNLOADS=never`; a `.python-version` mismatch produced a 350 MB image once. https://www.oreonit.com/python-uv-docker-ci-production/
- **Build small Python images with a uv multi-stage Dockerfile**: `uv sync --locked --no-dev --no-editable` in the builder. https://dev.to/oleksandr_kuryzhev_42873f/build-small-python-images-with-a-uv-multi-stage-dockerfile-1db9
- **Production container image (CPU PyTorch)**: `python:3.13-slim` over Alpine because **torch wheels target glibc/manylinux**; CPU-only wheels from PyTorch's own index are the biggest single saving. https://github.com/E-L-R/blog-tldr-model/issues/28
- **Shrinking a PyTorch Docker image with a multi-stage build**: the same glibc/CPU-wheel point. https://ajayautade.com/blog/shrink-ml-docker-image-multi-stage-build

**Implication:** D-11 (uv + lockfile + glibc slim + multi-stage).

### 11.3 GPU hosts (for the deferred tier)

- **Runpod pricing** — 24 GB-class from ~$0.75/hr; A100 ~$2.09/hr. https://www.runpod.io/pricing
- **Serverless GPU platforms 2026** — Koyeb H100 $2.50/hr; Modal H100 $3.95, L4 $0.80, A10 $1.10; Runpod Serverless H100 $5.89. https://www.itechguides.com/serverless-gpu-platforms-choose-the-right-fit-for-your-workload/

**Implication:** OQ-3 — defer; the pure-Python core costs nothing to run, and a GPU tier is a per-hour commitment.

### 11.4 Serving stack

- **FastAPI production deployment best practices** — `/health` liveness (no dependencies) separate from `/ready` readiness; timeout/graceful settings; preload. https://render.com/articles/fastapi-production-deployment-best-practices
- **FastAPI under Uvicorn workers** — `timeout=60`, `graceful_timeout=30`, `keepalive=5`, `max_requests` recycling. https://stackharbor.com/en/knowledge-base/python-uvicorn-fastapi-deploy/
- **FastAPI vs Litestar vs Flask (2026)** — FastAPI is the safe default; Litestar's router edge is marginal; CPU work belongs in a task queue regardless of framework. https://markaicode.com/benchmarks/litestar-production-benchmark-latency/ · https://encore.dev/articles/best-python-backend-frameworks

**Implication:** FastAPI + Uvicorn, health/ready split; no framework novelty.

### 11.5 Repository-local precedents (the ones that actually bind)

- `docs/project/proposals/174-polyglot-boundary-and-cross-language-sdk-proposal.md` — role table, licence tiers, conformance vectors.
- `docs/project/proposals/031-media-worker-crawl4ai-integration-plan.md` — the `CRAWL4AI_FULL_URL` forwarder precedent.
- `docs/project/proposals/079-fnb-ingest-media-worker-offload-proposal.md` — the additive-fallback cascade precedent.
- `docs/project/proposals/025-media-worker-cloud-deployment-security-implementation-plan.md` — token auth, SSRF guard, hardening baseline.
- `.context/media-worker.md` — the additive-fallback rule, the Crawl4AI forwarder asymmetry, the five-spot version sync, multi-tenant failure modes.
- `docs/operations/deployment/velocity-persistent-storage.md` — deploy wipes the tree; stateless by design.
- `addons/media-worker/src/routes/math.js` — **Phase 0 finding: `/solve` and `/integral` exist and are derivative-verified**; the file's header comment is stale (it still says "deliberately absent"). G-1 is closed.
- `addons/media-worker/src/utils/capabilities.js` — "degrade to `503 capability_unavailable` instead of crashing".
- `docs/project/proposals/218-hermes-cloudways-deployment-and-app-platform-proposal.md` — the live Python-capable host.

---

## 12. Risks

| Risk | Likelihood | Mitigation |
|---|---|---|
| **Drift between the two workers** (both implement a family) | Medium | Ownership matrix + CI route-family diff gate (§4.2, §9) |
| **Second version watermark** (partial bump) | High | One version file, CI grep gate (§9); #6881/#6887 precedent |
| **Python enters the default image** via a careless dependency | Medium | Tier separation (D-5); a size/weight gate on the default image tag in CI |
| **The Python worker can't run on the deploy target** | Medium | `capabilities.js`-style boot detection → `503 capability_unavailable`; Hermes host is the first proven target |
| **Bitrot** (no CI for `addons/**`, Finding F-4) | High | Ship its own `uv run pytest` job in Phase 1, not Phase 4 |
| **Scope creep** into "general Python exec" | Medium | No `/api/py/exec`; explicit allowlisted routes only (§7.1) |

---

## 13. Ownership and review

- **The forwarder** (`MEDIA_WORKER_PY_URL` in `addons/media-worker`) and **the Python service** (`addons/media-worker-py`) are owned by the same change set — the seam and the service ship together.
- **No `lib/core/` or `includes/` change** is required (D-3); the plugin's client trait is untouched. Any Pro service that wants a new capability adds its own additive call path, following the F&B cascade.
- **Docs:** `.context/media-worker-py.md` + a `docs/operations/deployment/` runbook, mirroring `.context/media-worker.md`.

---

## 14. The eight-artefact relicence checklist (only if the tree ever relicences)

From Proposal 174 §5 — record it here so the proposal is self-contained:

1. `LICENSE` / `LICENSE.txt` new text
2. Every source file's SPDX header
3. Manifest field (`pyproject.toml` — `license = "…"`, `license-files`)
4. `README.md` licence section
5. `bin/check-license-boundary.sh` entry
6. `.github/workflows/license-boundary.yml` (new tree only)
7. **Mirror/sync workflow target** — the easy one to miss
8. `.context/` + folder `README.md`

---

## 15. One-paragraph answer to the original question

**Yes — create `media-worker-py`, but as a narrow, additive sidecar behind the Node worker's existing forwarder, for the five deterministic Python-shaped gaps (geometry, CRS, barcode decode, audio analysis, audio metadata) and later an opt-in GPU tier for transcription.** It stays torch-free by default, glibc-based (not Alpine), `uv`-locked, stateless, private-network-only, and licensed as a sold product. It reuses the SSRF guard, token chain and additive-fallback rule the Node worker already ships, and it is prevented from becoming a second implementation of anything by an ownership matrix and a CI drift gate. The Hermes host (Python 3.13, already supervised) is the natural first remote target; the GPU tier is a separate, later decision with an explicit per-hour cost.
