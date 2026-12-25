# NV oOS Blender Worker (Proposal 233 — Track A)

A Python **sidecar** that renders architectural 3D via Blender, behind the Node
media worker's forwarder (`BLENDER_WORKER_URL`). Same topology as
`addons/media-worker-py` (Proposal 221).

## Why

The Architectural Design Toolkit's 3D tools (`generate_3d_model`,
`render_architectural_view`, `create_walkthrough_animation`) are image-model
prompts. This worker makes 3D *real*: a floor plan → Blender scene → glTF →
stills / 360° pano / walkthrough frames, plus scene quantities.

## Run

```
uvicorn src.main:app --host 127.0.0.1 --port 3300
```

The Blender process listens on a local socket and is driven by the add-on via
the JSON-lines bridge protocol (see `docs/project/proposals/233-blender-bridge-protocol.md`).

## Env

| Var | Default | Purpose |
|---|---|---|
| `WORKER_API_TOKEN` | — | Shared secret (constant-time compare) |
| `AUTH_MODE` | `lenient` | `strict` fails closed with no token |
| `SITE_TOKENS` | — | Multi-tenant JSON `{site: token}` |
| `PORT` | `3300` | Listen port |
| `BLENDER_BIN` | `blender` | Blender binary |
| `ALLOWED_ROOT` | `/tmp/nvoos-arch-3d` | Path confinement root |

## Security posture

- **Named operations only** — there is no `exec`/`eval` operation.
- **No network** — the add-on never fetches anything (no image-URL ingestion).
- **Path confinement** — every path resolves inside `ALLOWED_ROOT`.
- **Headless** — `--background --factory-startup --python-exit-code 1`; CPU
  Cycles by default (EEVEE is GPU-only).

## Tests

```
cd addons/blender-worker && python -m pytest
```
