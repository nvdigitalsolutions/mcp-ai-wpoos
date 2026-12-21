# NV oOS Python Worker Sidecar

A containerised Python **sidecar** for the mcp-ai-wpoos WordPress plugin. It
serves the heavy-lifting capabilities that have no Node equivalent — 2D
geometry, CRS/EPSG transforms, barcode decode, audio analysis, audio metadata —
behind the same envelope contract as the Node `media-worker`.

**Proposal:** [`docs/project/proposals/221-python-worker-heavy-lifting-proposal.md`](../../docs/project/proposals/221-python-worker-heavy-lifting-proposal.md)
**Plan:** [`221-…-implementation-plan.md`](../../docs/project/proposals/221-python-worker-heavy-lifting-implementation-plan.md)

## Topology (one wire, two containers)

```
WordPress (PHP)  ──▶  addons/media-worker (Node)  ──▶  addons/media-worker-py (Python)
                      holds the token + SSRF guard        private-network only, :3200
```

The plugin **never** talks to this service directly. The Node worker forwards
over `MEDIA_WORKER_PY_URL`, using the same SSRF guard and the same
`503 service_not_configured` / `502 upstream_unreachable` envelope it already
uses for a Python Crawl4AI deployment. Unset URL → the plugin's local fallback
runs invisibly.

## Capability ownership (anti-drift)

Only **new** capabilities live here. Anything the Node worker already serves is
out of scope — see the proposal's ownership matrix (§4.2). If a route appears in
both workers, the CI ownership gate fails.

| Family | Owner |
|---|---|
| image, video, document, pdf, email, social, crawl, browser, code, data, ocr, math, status | Node worker |
| geometry, crs, barcode, audio, transcribe | **Python worker** |

## Tier 1 — pure-Python core (this image)

All five Tier-1 families are live: `geometry` (shapely), `crs` (pyproj),
`barcode` (zxing-cpp), `audio` analysis (librosa + soundfile), `audio`
metadata (mutagen). No torch, no GPU, no model weights in the default image.

## Tier 2 — transcription (opt-in)

`POST /api/py/transcribe` runs `faster-whisper` (CPU, int8). It is an **opt-in
extra** — install with `uv sync --extra transcribe` (or build the image with
`uv sync --locked --no-dev --no-editable --extra transcribe`). When the extra is
absent or the model cannot load, the route answers `503 capability_unavailable`
and the plugin's local fallback runs unchanged.

**Weights are never baked into the image.** They are fetched on first use into
`$HF_HOME` (default `~/.cache/huggingface`), the same convention as the
`nvoos-dictate` model registry. Default model: `small.en`; override per request
with `model` (`tiny.en` / `base.en` / `small.en` / `large-v3` / …) and
`language`.

## Run

```bash
# Local, via uv
uv sync
uv run uvicorn src.main:app --host 127.0.0.1 --port 3200

# Container (glibc slim, multi-stage, non-root)
docker build -t media-worker-py .

# On the private compose network only — never publish this port publicly (D-9).
# The Node worker reaches it at http://media-worker-py:3200.
docker run --rm --network <private-net> media-worker-py
```

## Endpoints

| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | `/api/health` | public | minimal: status, service, version, uptime |
| GET | `/api/health/full` | `X-Site-Token` | capability matrix |
| POST | `/api/py/geometry/buffer` | `X-Site-Token` | `{geometry, distance, quad_segs}` |
| POST | `/api/py/geometry/intersect` | `X-Site-Token` | `{a, b}` |
| POST | `/api/py/geometry/union` | `X-Site-Token` | `{a, b}` |
| POST | `/api/py/geometry/simplify` | `X-Site-Token` | `{geometry, tolerance}` |
| POST | `/api/py/crs/transform` | `X-Site-Token` | `{geometry, source, target}` — `always_xy=True` |
| POST | `/api/py/crs/list` | `X-Site-Token` | `{crs}` — introspection |
| POST | `/api/py/barcode/decode` | `X-Site-Token` | multipart `file` or `{image_base64}` |
| POST | `/api/py/audio/analyze` | `X-Site-Token` | multipart `file` or `{audio_base64}` |
| POST | `/api/py/audio/metadata` | `X-Site-Token` | multipart `file` or `{audio_base64}` |
| POST | `/api/py/transcribe` | `X-Site-Token` | opt-in tier; multipart `file` or `{audio_base64, model?, language?}` |

Envelope: `{ "success": true, ... }` on success; `{ "success": false, "error" }`
with a 4xx status on a bad input — identical to the Node routes.

## Auth

Same contract as the Node worker: `WORKER_API_TOKEN` (single-tenant) or
`SITE_TOKENS` (multi-tenant JSON map), with `*_PREVIOUS` for a two-step rotation
and `AUTH_MODE=strict` to fail closed when no token is configured. Token
comparison is constant-time (`hmac.compare_digest` over a SHA-256 digest).

## Version

One source: `src/version.py` (`WORKER_VERSION`). Keep it in lockstep with
`pyproject.toml` — a CI gate greps the two. (The Node worker's five-spot sync is
the cautionary precedent: PRs #6881/#6895.)

## Tests

```bash
uv run pytest
```

Oracle fixtures: a 2×2 square buffered by 1 has a known area; the union of two
disjoint squares is a `MultiPolygon`; etc.
