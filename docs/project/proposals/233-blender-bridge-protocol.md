# Proposal 233 — Blender Bridge Protocol (A0-02)

**Date:** 2026-12-25
**Status:** 📋 Spec — verified against Blender 5.2.2 LTS (probe below)
**Companion:** [`233-architecture-video-toolkit-blender-mcp-proposal.md`](./233-architecture-video-toolkit-blender-mcp-proposal.md) · [`233-architecture-video-toolkit-blender-mcp-implementation-plan.md`](./233-architecture-video-toolkit-blender-mcp-implementation-plan.md)

---

## 0. A0 probe results (verified 2026-12-25)

Environment: Windows, `F:\Program Files\Blender Foundation\Blender 5.2\blender.exe`.

| Probe | Result |
|---|---|
| `blender --version` | **Blender 5.2.2 LTS** (build 2026-09-15) |
| `bpy.app.background` under `--background` | `True` |
| `scene.render.engine` default | **`BLENDER_EEVEE`** (5.x identifier — NOT `BLENDER_EEVEE_NEXT`) |
| `hasattr(scene, 'compositing_node_group')` | **`True`** (5.x path) |
| `hasattr(scene, 'node_tree')` | **`False`** (4.x path removed) |
| Headless Cycles render | ✅ `--background --factory-startup --python-exit-code 1` → PNG written |
| Headless glTF export | ✅ `bpy.ops.export_scene.gltf(filepath=…, export_format='GLB')` → GLB written |

**Confirmed:** the 5.x API break is real and the version-detection matrix (A0-03) must select `BLENDER_EEVEE` for 5.0+ and `BLENDER_EEVEE_NEXT` for 4.5, and `compositing_node_group` for 5.0+ vs `node_tree` for 4.x. **CPU Cycles** is the headless default (EEVEE is GPU-only; headless Windows is unsupported).

---

## 1. Transport

- A single **JSON-lines** request/response protocol over either a Unix domain socket (`/tmp/nvoos-blender.sock`) or loopback TCP (`127.0.0.1:<port>`, Windows hosts).
- The **Blender add-on** (`blender_addon.py`) runs a socket server *inside* Blender; the **bridge process** (`addons/blender-worker`) is the socket client.
- The bridge is private-network only and is called by the Node media worker's forwarder (`BLENDER_WORKER_URL`) — the WordPress plugin never learns this address.

### Request envelope

```json
{ "id": "uuid", "op": "scene.create_from_floor_plan", "args": { }, "timeout_ms": 120000 }
```

### Response envelope

```json
{ "id": "uuid", "ok": true, "result": { }, "error": null }
```

On failure: `{ "id": "uuid", "ok": false, "result": null, "error": "message" }`.

---

## 2. Named operations (the anti-CVE surface)

**No `exec` / `eval` operation exists.** Inputs are **data** — never Python source, never a URL.

| Operation | Args (data) | Result |
|---|---|---|
| `scene.create_from_floor_plan` | `{ floor_plan: <normalized plan> }` | `{ scene_id, object_count, bounds }` |
| `scene.export_gltf` | `{ out_path, format: "GLB" \| "GLTF_SEPARATE" }` | `{ path, bytes }` |
| `render.still` | `{ out_path, camera, samples, resolution }` | `{ path, width, height }` |
| `render.panorama` | `{ out_path, resolution, samples }` | `{ path, width, height }` (2:1) |
| `render.walkthrough_frames` | `{ out_dir, camera_path, frames, resolution }` | `{ frames: [paths] }` |
| `scene.quantities` | `{}` | `{ wall_area_m2, floor_area_m2, volumes, counts }` |
| `job.status` | `{ job_id }` | `{ status }` |
| `job.cancel` | `{ job_id }` | `{ cancelled: true }` |

---

## 3. Version detection at handshake

The add-on reads `config/engines.json` (version range → engine identifiers + compositor path) and emits on the handshake:

```json
{
  "blender_version": "5.2.2",
  "engine_render": "CYCLES",
  "engine_viewport": "BLENDER_EEVEE",
  "compositor_path": "compositing_node_group",
  "gpu_available": false
}
```

Engine matrix (A0-03):

| Blender range | `engine_render` | `engine_viewport` | `compositor_path` |
|---|---|---|---|
| 4.5.x | `BLENDER_EEVEE_NEXT` | `BLENDER_EEVEE_NEXT` | `node_tree` |
| 5.0–5.2 | `BLENDER_EEVEE` | `BLENDER_EEVEE` | `compositing_node_group` |
| 5.3+ | `BLENDER_EEVEE` | `BLENDER_EEVEE` | `compositing_node_group` |
| < 4.5 | **unsupported** → explicit error | — | — |

---

## 4. Path confinement

Every input/output path in `args` must resolve **inside** `ALLOWED_ROOT` (default `wp_upload_dir()['basedir'] . '/arch-3d'`, filterable `wp_mcp_ai_arch_blender_allowed_root`). The add-on normalises the path (`os.path.realpath`) and rejects anything outside the root **before** `bpy` sees it. Symlink escapes are rejected too.

## 5. No network

The add-on never fetches anything: no image-URL ingestion, no remote asset loading. This removes the SSRF + image-URL-injection vectors present in the 2026 Blender MCP CVEs.

## 6. Timeout & cancel

Every request carries `timeout_ms` (default 120000, cap 600000). The add-on sets a cancel flag when the timeout elapses, and the worker kills the Blender process on expiry. A timeout is reported as `ok: false` with a clear error; the job record marks `failed`.

## 7. Geometry construction

Geometry is built with **`bmesh`** (not repeated `bpy.ops` calls) for meshes 10k+ faces — build the BMesh then write the mesh once — then linked to the scene collection. This is the documented 2026 Blender scripting best practice and keeps a full-floor-plan scene within a practical render budget.
