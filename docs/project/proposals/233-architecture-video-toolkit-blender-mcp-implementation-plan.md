# Proposal 233 — Implementation Plan: Architectural Design × Blender + Video Production AI Generation

**Date:** 2026-12-25
**Status:** 📋 Planned — no code started
**Proposal:** [`233-architecture-video-toolkit-blender-mcp-proposal.md`](./233-architecture-video-toolkit-blender-mcp-proposal.md)
**Research ledger:** [`233-architecture-video-toolkit-blender-mcp-research.md`](./233-architecture-video-toolkit-blender-mcp-research.md)
**Audience:** NV oOS developers, operators
**Doctrine:** Proposal 174 (polyglot boundary) · Proposal 221 (Python sidecar topology) · `.context/media-worker.md` (additive fallback, forwarder asymmetry) · ADR 002 (per-toolkit MCP servers) · `mcp-ai-wpoos-toolkit-creation` + `mcp-ai-wpoos-toolkit-audit` skills
**Owner decisions accepted (2026-12-25):** OQ-1 **new `addons/blender-worker` sidecar** · OQ-2 **Blender 5.2 LTS floor** · OQ-3 **expose the `blender_3d` MCP group, default off**

---

## 0. Executive summary

Two independent tracks, each shippable on its own:

- **Track A — Architectural Design × Blender + MCP** (10–14 dev-days): a Blender **sidecar bridge** (`addons/blender-worker`, Python, the Proposal 221 topology) + 8 `arch_*` tools in a new `architectural-design/bim-3d/` module + a default-off `blender_3d` tool group on the existing `architectural-design` MCP server.
- **Track B — Video Production AI-generation depth** (8–12 dev-days): shot-list + timeline CPTs + 7 `video_*` tools + a Node worker `/api/video/assemble` route.

Suggested first cut: **A0 + A1 + B1 = 8–11 dev-days** delivers the headline value (real 3D glTF/stills from a floor plan; a shot list + storyboard the assistant can act on).

### 0.1 How to read this plan (the loop)

Every story runs the same **six-step loop** — the repo's toolkit-creation discipline:

```
plan ─▶ red test ─▶ build ─▶ verify ─▶ review ─▶ ship
```

| Step | What it means here |
|---|---|
| **plan** | The story's acceptance is written down before code (this document). |
| **red test** | The fixture/oracle test is written first and fails. No network: a vector table or a `--factory-startup` tiny scene is the oracle. |
| **build** | Implement to the acceptance. Tools stay thin; services own logic. |
| **verify** | Targeted PHPUnit / pytest + `composer run lint` (WPCS). |
| **review** | Run the `mcp-ai-wpoos-toolkit-audit` failure-class scan (unguarded shell, enum drift, literal capability flags, canonical envelope). |
| **ship** | Stage only touched files, regen manifests, update docs + CHANGELOG. |

Each story shall not start until the previous story's **verify** is green. A story that cannot produce a red test is not ready to build.

### 0.2 Phase & dependency map

```text
A0 ──▶ A1 ──▶ A2 ──▶ A3        (Track A: Blender sidecar + 3D tools + MCP group)
B1 ──▶ B2 ──▶ B3             (Track B: video shot list + assembler)
A2 ──▶ (optional B2 preset: floor plan → glTF → render → video)
```

Track B has no dependency on Track A. The only cross-track link is an optional workflow preset in A3/B2.

### 0.3 Work item index (story IDs)

| ID | Phase | Title |
|---|---|---|
| A0-01 | A0 | Blender host probe (version, engine identifiers, headless render) |
| A0-02 | A0 | Socket-protocol spec (`docs/project/proposals/233-blender-bridge-protocol.md`) |
| A0-03 | A0 | Engine-identifier matrix + allowed-root policy |
| A1-01 | A1 | `addons/blender-worker/` scaffold (uv, FastAPI, health, auth) |
| A1-02 | A1 | `blender_addon.py` socket server + semantic command handlers |
| A1-03 | A1 | `arch_create_scene_from_floor_plan` tool |
| A1-04 | A1 | `arch_export_gltf` tool + pure-PHP minimal glTF writer |
| A1-05 | A1 | `arch_render_architectural_still` tool (async) |
| A1-06 | A1 | `arch_render_panorama` tool (async) |
| A1-07 | A1 | `arch_render_walkthrough_frames` tool (async) |
| A1-08 | A1 | `arch_extract_scene_quantities` tool |
| A1-09 | A1 | `arch_check_render_job` + `arch_cancel_render_job` tools |
| A1-10 | A1 | `arch_job` + `arch_scene` CPTs + `bim-3d/init.php` |
| A1-11 | A1 | Node worker forwarder (`BLENDER_WORKER_URL`, `/api/blender/*`) |
| A2-01 | A2 | MCP `blender_3d` tool group on the `architectural-design` server |
| A2-02 | A2 | Path-confinement + no-network tests |
| A2-03 | A2 | Render oracle tests (deterministic hash) |
| A2-04 | A2 | Version-detection tests (5.2 identifier matrix) |
| A3-01 | A3 | Toolkit-audit pass (unguarded shell, enum drift, capability flags) |
| A3-02 | A3 | Docs: architectural-design README, tool-reference, CHANGELOG |
| A3-03 | A3 | Coverage manifests + capability-flag catalogue regenerate |
| B1-01 | B1 | `mcp_ai_vp_shotlist` CPT + `video_manage_shot_list` tool |
| B1-02 | B1 | `video_generate_storyboard` tool (async) |
| B1-03 | B1 | 141 registry constraint wiring + idempotency keys |
| B2-01 | B2 | `mcp_ai_vp_timeline` CPT + `video_assemble_timeline` tool |
| B2-02 | B2 | Node worker `/api/video/assemble` route (`concat` filter) |
| B2-03 | B2 | `video_burn_captions` tool (opt-in burn-in + sidecar SRT) |
| B2-04 | B2 | `video_select_thumbnail` tool |
| B2-05 | B2 | `video_generate_clips_from_shot_list` + `video_check_generation_job` |
| B2-06 | B2 | `mcp_ai_vp_job` CPT (idempotent resume + correlation id) |
| B3-01 | B3 | Toolkit-audit pass + docs + manifests |

### 0.4 Verified codebase anchors (ground truth from the repo)

| Anchor | Verified location / symbol |
|---|---|
| Architectural settings option | `WP_MCP_AI_Architectural_Engine::SETTINGS_OPTION = wp_mcp_ai_architectural_design_toolkit_settings` (legacy `wp_mcp_ai_arch_design_settings`) |
| Floor-plan normaliser | `WP_MCP_AI_Architectural_Interop::normalize_floor_plan( $payload )` (L110), `build_ifc()` (L275), `build_gbxml()` (L436) |
| Existing 3D tools (image-prompt) | `visualization/class-wp-mcp-ai-tool-{generate-3d-model,render-architectural-view,create-walkthrough-animation}.php` |
| Architectural MCP server | `includes/mcp-servers/servers/class-wp-mcp-ai-architectural-design-mcp-server.php` (slug `architectural-design`, `candidate_tool_slugs()`) |
| Video MCP server | `…/class-wp-mcp-ai-video-production-mcp-server.php` (`candidate_tool_slugs()` list) |
| Node worker forwarder pattern | `addons/media-worker/src/routes/python.js` (`pythonWorkerBaseUrl()`, `503 service_not_configured`, `502 upstream_unreachable`) |
| Node video routes | `addons/media-worker/src/routes/video.js` (`/generate`, `/prediction/:id`, `/process`, `/compose`, `/info`, `/download/*`) |
| Python sidecar scaffold | `addons/media-worker-py/` (`src/main.py`, `routes/`, `version.py`) |
| 141 catalog service | `WP_MCP_AI_Media_Model_Catalog` — `recommend()`, `validate()`, `build_payload()`, `get_duration_range()`, `max_reference_images()` |
| Capability flags example | `generate_architectural_drawing.php::get_capability_flags()` (literal array) |
| Process/shell gate chain | `wp_mcp_ai_find_binary()` (`includes/bootstrap/helpers.php:573`), `WP_MCP_AI_ALLOW_SHELL_TOOLS`, `WP_MCP_AI_Process_Service` |

---

## 1. Track A — Architectural Design × Blender + MCP

### Phase A0 — Verification & protocol spec (1–2 dev-days)

**A0-01 — Blender host probe.** Verify the render host before writing code. Evidence table (the 221 Phase 0 shape):

| Check | Command / probe | Expected |
|---|---|---|
| Blender present | `blender --version` | `5.2.x LTS` (floor; < 4.5 unsupported) |
| Headless render | `blender --background --factory-startup --python-exit-code 1 --python probe.py -- cycles` | non-zero exit on failure; PNG written |
| Engine identifiers | probe `bpy.context.scene.render.engine` | `CYCLES` / `BLENDER_EEVEE` (5.x) vs `BLENDER_EEVEE_NEXT` (4.5) |
| Compositor path | probe `scene.compositing_node_group` | exists on 5.x; `scene.node_tree` on 4.x |
| EEVEE headless | probe GPU availability | document: EEVEE GPU-only; headless Windows unsupported → CPU Cycles default |
| GPU (optional) | probe CUDA/OptiX | report only; opt-in capability flag |

**If the probe fails** (no Blender on any host): the track is still valid — the pure-PHP glTF writer (A1-04) and the image-prompt fallback ship, and the render tools return `capability_unavailable`. Record the decision and continue with A1-04 only.

**A0-02 — Socket-protocol spec.** Write `docs/project/proposals/233-blender-bridge-protocol.md`:

- Transport: single JSON-lines request/response over a Unix socket (or `127.0.0.1:<port>` on Windows hosts).
- Request envelope: `{ id, op, args, timeout_ms }`; response: `{ id, ok, result, error }`.
- **Named operations only** (the anti-CVE surface): `scene.create_from_floor_plan`, `scene.export_gltf`, `render.still`, `render.panorama`, `render.walkthrough_frames`, `scene.quantities`, `job.status`, `job.cancel`.
- **No `exec` / `eval` operation.**
- Inputs are **data** (floor-plan JSON, camera spec, render settings) — never Python source, never a URL.
- Paths carry an `allowed_root`; the add-on rejects anything that resolves outside it.

**A0-03 — Engine-identifier matrix + allowed-root policy.** A checked-in JSON (`addons/blender-worker/config/engines.json`) mapping Blender version range → engine identifiers + compositor path; the add-on reads it at handshake and emits `blender_version`, `engine_render`, `compositor_path`. Allowed root = `wp_upload_dir()['basedir'] . '/arch-3d'` by default, filterable (`wp_mcp_ai_arch_blender_allowed_root`).

**Acceptance:** probe results recorded; protocol doc reviewed; `engines.json` covers 4.5, 5.0–5.2, 5.3.

---

### Phase A1 — Core sidecar + 8 tools (4–5 dev-days)

**A1-01 — `addons/blender-worker/` scaffold.** Mirror `addons/media-worker-py/` exactly:

```
addons/blender-worker/
├── pyproject.toml          # license = "LicenseRef-Proprietary"; uv-managed
├── uv.lock                 # committed (service, not library)
├── Dockerfile              # python:3.13-slim + blender 5.2 LTS binary; non-root; :3300
├── .dockerignore
├── README.md               # purpose, run, env, version sync
├── config/engines.json     # A0-03 version → engine identifiers
├── src/
│   ├── main.py             # FastAPI app, routers
│   ├── version.py          # WORKER_VERSION — one source
│   ├── auth.py             # constant-time token compare (Node worker parity)
│   ├── blender_client.py   # socket client to the add-on
│   └── routes/
│       ├── health.py
│       ├── scene.py        # create_from_floor_plan, export_gltf, quantities
│       └── render.py       # still, panorama, walkthrough_frames, job status/cancel
├── blender_addon.py        # the add-on: socket server + bpy handlers
└── tests/
    ├── test_health.py
    ├── test_scene.py       # oracle: floor-plan fixture → expected bounds/counts
    ├── test_render.py
    └── conftest.py
```

- Env: `BLENDER_BIN` (default `blender`), `ALLOWED_ROOT`, `WORKER_VERSION`.
- Health payload includes `WORKER_VERSION`, `blender_version`, `engine_render`, `compositor_path`, `gpu_available`.
- Fail-closed: `blender` binary missing → health reports `blender_available: false`; render routes return `503 capability_unavailable`.
- Python 3.13 (Blender 5.2 ships it); glibc base (not Alpine); multi-stage; non-root.

**A1-02 — `blender_addon.py`.** Registers the socket server, dispatches named operations to `bpy` handlers. **Geometry is built with `bmesh`, not repeated `bpy.ops`** (for meshes 10k+ faces, each `bpy.ops` call is a Python round-trip; build the BMesh then write the mesh once):

| Operation | Handler | Notes |
|---|---|---|
| `scene.create_from_floor_plan` | build walls (extruded from room polygons), openings (doors/windows as boolean cuts), floor slab, roof via `bmesh` | consumes `normalize_floor_plan()` output |
| `scene.export_gltf` | export GLB to allowed root | glTF 2.0 binary; plain (uncompressed) by default; Draco/meshopt opt-in |
| `render.still` | set camera + engine + samples, render PNG | engine from `engines.json` |
| `render.panorama` | camera type `PANO` → equirectangular | 2:1 guard; default 4096×2048, max 8192×4096 |
| `render.walkthrough_frames` | camera path → frame sequence | optional FFmpeg handoff |
| `scene.quantities` | walk mesh/objects → areas, volumes, counts | returns JSON |
| `job.status` / `job.cancel` | progress + cancel flag | non-blocking |

- **No network:** the add-on refuses to fetch anything; no image-URL ingestion.
- **Path confinement:** every path checked against `ALLOWED_ROOT` before `bpy` sees it; traversal rejected.
- **Timeout:** each op has `timeout_ms`; the add-on sets a cancel flag and the worker kills the process on expiry.
- **Camera/render defaults:** `--factory-startup` + `--python-exit-code 1`; CPU Cycles default; EEVEE opt-in.

**A1-03 — `arch_create_scene_from_floor_plan`.** Sync tool. Sanitise args → `WP_MCP_AI_Architectural_3D_Engine::create_scene()` → forward to `/api/blender/scene` → persist `mcp_ai_arch_scene` → return `{ success, scene_id, gltf_source: 'blender'|'php' }`.

**A1-04 — `arch_export_gltf` + pure-PHP minimal glTF writer.** Sync tool. Calls the Blender export when available; otherwise `WP_MCP_AI_Architectural_3D_Engine::write_minimal_gltf( $floor_plan )` — a deterministic **plain glTF 2.0 box-shell writer** (walls/floor as boxes, one node per room, no compression). **This is the additive-fallback guarantee:** it works on a stock install with no Blender. (Compression via Draco/meshopt is a Blender-export option; viewers behind a compressed build must register the decoder.)

**A1-05 — `arch_render_architectural_still`.** Async. Creates an `arch_job` row (`status: queued`, idempotency key), forwards the render request, returns `{ success, job_id }` immediately. The job records the output path when the worker finishes.

**A1-06 — `arch_render_panorama`.** Async, same contract; 360° equirectangular output; `resolution` validated 2:1 (default 4096×2048, max 8192×4096).

**A1-07 — `arch_render_walkthrough_frames`.** Async, same contract; frame sequence; optionally chains to `create_video_from_images` / `video_assemble_timeline` (Track B).

**A1-08 — `arch_extract_scene_quantities`.** Sync. Returns real quantities from the scene: wall area (m²), floor area, room volumes, door/window counts, material quantities — **deterministic from geometry**, not the estimate engine.

**A1-09 — `arch_check_render_job` + `arch_cancel_render_job`.** Sync read/cancel tools over `arch_job`; cancel sets the flag and calls `job.cancel`.

**A1-10 — CPTs + module loader.**

| CPT (≤20 chars) | Meta keys |
|---|---|
| `mcp_ai_arch_job` | `_arch_job_kind`, `_arch_job_status`, `_arch_job_input`, `_arch_job_output`, `_arch_job_error`, `_arch_job_started_utc`, `_arch_job_finished_utc`, `_arch_job_idempotency_key`, `_arch_job_correlation_id` |
| `mcp_ai_arch_scene` | `_arch_scene_source_plan`, `_arch_scene_gltf_hash`, `_arch_scene_units`, `_arch_scene_engine` |

`bim-3d/init.php` requires the services, registers the CPTs, adds the settings defaults filter. Extend `wp_mcp_ai_architectural_design_toolkit_settings`: `blender_enabled`, `blender_engine` (`cycles`|`eevee`), `blender_samples`, `blender_allowed_root`, `blender_job_timeout`.

**A1-11 — Node worker forwarder.** In `addons/media-worker/src/routes/blender.js`, clone the `python.js` seam exactly: `BLENDER_WORKER_URL` env (http/https only, null when unset), unset → `503 service_not_configured`, fetch throws → `502 upstream_unreachable`, `X-Site-Token` forward, response relay verbatim. `routes/blender.test.js` mirrors `python.test.js` (503, 400, SSRF-reject for target URLs only, forward+relay, 502). The Blender worker itself is **not** SSRF-checked (it is the private sibling — the asymmetry, same as `python.js`).

**Acceptance:** yes → no Blender → `capability_unavailable`; floor-plan fixture → scene → glTF (Blender + PHP fallback differ only where expected); render job transitions `queued → running → completed|failed`; path traversal rejected.

---

### Phase A2 — MCP exposure + tests (3–4 dev-days)

**A2-01 — MCP `blender_3d` tool group.** In `WP_MCP_AI_Architectural_Design_MCP_Server`, add a named **tool group** `blender_3d` (default **off**) containing the 8 `arch_*` tools. The group is a config flag on the server's stored config (`wp_mcp_ai_toolkit_mcp_server_architectural-design`); `candidate_tool_slugs()` / `effective_tool_slugs()` include the group only when enabled.

- Descriptor advertises the tools only when `blender_available` (health probe).
- Async tools use the MCP job contract: `jobs/submit` → `job_id`, `jobs/status`, `jobs/cancel` — the existing `tools/call` dispatch plus the `arch_check_render_job` read tool.
- Test: `Test_Toolkit_Server_Contract` + a new `Test_Arch_Blender_Mcp_Group` (group default off; enable → tools list; disable → absent).

**A2-02 — Security tests.** Path-confinement (`../`, absolute outside root), no-network (mock any fetch in the add-on), allowed-root symlink escape, operation allowlist (unknown op rejected), idempotency-key replay returns the same job.

**A2-03 — Render oracle.** `tests/fixtures/arch3d/tiny_room.json` → render a 64×64 Cycles frame on `--factory-startup` → assert the PNG is non-blank + a stable hash within tolerance (engine-version-aware; the oracle is the vector table, not pixel-exact).

**A2-04 — Version-detection tests.** `engines.json` matrix: 4.5, 5.0–5.2, 5.3 → correct `engine_render` + `compositor_path`; unknown version → explicit error.

**Acceptance:** `architectural-design` server lists `blender_3d` when enabled; off by default; security + oracle tests green.

---

### Phase A3 — Hardening + release (2–3 dev-days)

**A3-01 — Toolkit-audit pass.** Run the `mcp-ai-wpoos-toolkit-audit` failure-class scan on `architectural-design/bim-3d/`:
- No unguarded `shell_exec`/`exec` — Blender invocation via `WP_MCP_AI_Process_Service` + `wp_mcp_ai_find_binary()` + `WP_MCP_AI_ALLOW_SHELL_TOOLS`.
- Every tool declares a **literal** `get_capability_flags()` (not inherited).
- No enum drift (`cycles`/`eevee`, version identifiers).
- Canonical envelope: `array( 'success' => true, … )` or `WP_Error`, never `success => false`.
- Two-gate sanitation.

**A3-02 — Docs.** `addons/pro/includes/tools/architectural-design/README.md` (3D module + bridge + fallback), `docs/tool-reference.md` (8 tools), `CHANGELOG.md`.

**A3-03 — Manifests.** `bin/generate-tool-coverage-manifest.sh` (both manifests), `php bin/generate-tool-capability-flags.php --check`, `php bin/sync-toolkit-manifests.php --check`, `php bin/audit-admin-manifests.php`, `ProPlanCatalog::PLANS` + `EntitlementTest`, `contracts/surface-ownership.json` — the 11 registration surfaces + the CI gates from the toolkit-creation skill §4/§4b.

---

## 2. Track B — Video Production AI-generation depth

### Phase B1 — Shot list + storyboard (3–4 dev-days)

**B1-01 — `mcp_ai_vp_shotlist` CPT + `video_manage_shot_list`.**

| Meta | Meaning |
|---|---|
| `_vp_shotlist_brief` | the original brief |
| `_vp_shotlist_aspect` | 16:9 / 9:16 / 1:1 … |
| `_vp_shotlist_shots` | JSON array: `{ index, duration, description, start, action, camera, ending, aspect, model_hint, continuity_ref, audio_plan, status }` |
| `_vp_shotlist_model_hint` | optional default model |

Tool actions: `create` / `update` / `add_shot` / `remove_shot` / `list`. Sanitise; two-gate; canonical envelope. Shots carry `start / action / camera / ending` (shot card), a `continuity_ref` (reference-frame asset id — the best consistency method), and an `audio_plan` (dialogue / music / SFX); shots can be grouped by location.

**B1-02 — `video_generate_storyboard`.** Async. One board image per shot (image model or `generate_architectural_drawing` prompt style); stored as attachment linked to the shot record. Uses the 141 registry for image capabilities.

**B1-03 — 141 registry wiring + idempotency keys.** `video_manage_shot_list` and `video_generate_clips_from_shot_list` resolve model constraints from `WP_MCP_AI_Media_Model_Catalog` (`get_duration_range`, `max_reference_images`, `get_enum`, `when: t2v|i2v`) and `recommend()` for model-hint suggestions. No inline enums. State-changing calls accept an idempotency key; re-submit of an active shot returns the existing job.

**Acceptance:** a brief → shot list (N shots) → `video_generate_storyboard` → N board attachments; constraint clamping reported, not fatal.

---

### Phase B2 — Assembler + caption/thumbnail (3–4 dev-days)

**B2-01 — `mcp_ai_vp_timeline` CPT + `video_assemble_timeline`.**

| Meta | Meaning |
|---|---|
| `_vp_timeline_shotlist` | source shot list |
| `_vp_timeline_tracks` | JSON: `{ video: [...], audio: [...], captions: {...} }` |
| `_vp_timeline_output` | final attachment |
| `_vp_timeline_duration` | seconds |

Tool: build the timeline from the shot list's completed clips, submit to the worker, return a job. The timeline records per-clip aspect so the assembler can reject incompatible clips with an actionable error.

**B2-02 — Node worker `/api/video/assemble`.** FFmpeg **`concat` filter** (synchronized A/V segments) — requires matching stream attributes (resolution, aspect), so mismatched clips fail with a clear error. Optional audio mix (normalize) → one MP4. Route in `addons/media-worker/src/routes/video.js`, same envelope as existing video routes.

**B2-03 — `video_burn_captions`.** Opt-in burn-in (FFmpeg `subtitles` filter — check the build lists it, escape the path correctly) **plus** the default sidecar SRT/VTT attachment (accessibility: auditors expect a separate machine-readable caption track; burn-in re-encodes pixels permanently and is reserved for social/preview). Note: trimming a captioned video can shift/desync subtitles — the tool documents the timing assumption (shift relative to the input's initial timestamp, not `-ss`).

**B2-04 — `video_select_thumbnail`.** Sync read. Score candidate frames (sharpness via Laplacian variance, brightness, subject presence via vision if available) and return the best + alternatives.

**B2-05 — `video_generate_clips_from_shot_list` + `video_check_generation_job`.** Submit each shot to the selected model (via 141 `build_payload`), persist `mcp_ai_vp_job` with `request_id`/`status_url`/`cancel_url` (the already-shipped client contract). Idempotent: re-submitting a shot already in an active job returns the existing job. Retry loop uses exponential backoff + full jitter + cap, respecting `Retry-After` for 429/503.

**B2-06 — `mcp_ai_vp_job` CPT.** `_vp_job_kind`, `_vp_job_status` (queued|running|succeeded|failed|cancelled), `_vp_job_request`, `_vp_job_output`, `_vp_job_error`, `_vp_job_idempotency_key`, `_vp_job_correlation_id`. `video_check_generation_job` reads/cancels. Every job carries a correlation id propagated through the steps for structured-log traceability.

**Acceptance:** shot list with 3 completed clips + audio + SRT → `video_assemble_timeline` → MP4; `video_check_generation_job` resumes an in-flight job; re-submit is idempotent; mismatched-aspect clips rejected with an actionable error.

---

### Phase B3 — Hardening + release (2 dev-days)

**B3-01** — Toolkit-audit pass on the 7 new tools; docs (`video-production/README.md`, `docs/tool-reference.md`, `CHANGELOG.md`); coverage manifests + capability-flag catalogue.

---

## 3. Cross-cutting gates

| Gate | Command | When |
|---|---|---|
| Toolkit audit | `mcp-ai-wpoos-toolkit-audit` skill scan | A3-01, B3-01 |
| Capability flags | `php bin/generate-tool-capability-flags.php --check` | A3-03, B3-01 |
| Coverage manifest | `bin/generate-tool-coverage-manifest.sh` | A3-03, B3-01 |
| Toolkit manifests | `php bin/sync-toolkit-manifests.php --check` | A3-03, B3-01 |
| Admin manifests | `php bin/audit-admin-manifests.php` | A3-03, B3-01 |
| PHPCS | `composer run lint` | every phase |
| PHPUnit | targeted `test-arch-3d-*`, `test-video-shotlist-*` | every phase |
| Python pytest | `addons/blender-worker/tests/` | A1, A2 |

## 4. Risks & rollback

| Risk | Mitigation |
|---|---|
| Blender image is large (~300 MB+) | Separate container (`addons/blender-worker`), opt-in; the pure-PHP glTF fallback ships without it |
| Blender 5.x API break (`BLENDER_EEVEE`, `compositing_node_group`) | A0 probe + `engines.json` version matrix; version detection at handshake |
| EEVEE headless is GPU-only / Windows unsupported | CPU Cycles default; EEVEE is an opt-in flag; documented |
| Render job hangs | `timeout_ms` per op + cancel flag + process kill; job record marks failed |
| Free-form code execution | **No `execute_blender_code`**; named-operation allowlist; no network; path confinement |
| CVEs from Blender MCP servers (2026) | The semantic surface removes the code-injection / image-URL / SSRF / path-traversal vectors |
| Existing tools break | Additive only; existing `generate_3d_model` / `render_architectural_view` / `create_walkthrough_animation` untouched |
| Stock install without Blender | `capability_unavailable` + linear-gltf PHP fallback; no fatal |
| Duplicate submissions / double-charge | Idempotency key + last-mile lock on `*_job` CPT |
| Subtitle desync on trimmed output | Documented timing assumption; sidecar SRT is the accessible deliverable; burn-in is opt-in |
| Aspect-mismatch concat failure | Timeline records per-clip aspect; assembler rejects with an actionable error |

**Rollback:** Track A is a new module + a default-off MCP group + a new sidecar — disable the `blender_3d` group and the sidecar env and the toolkit behaves exactly as today. Track B adds CPTs + tools behind the existing `video-production` toolkit toggle.

## 5. Timeline (suggested)

| Week | Work |
|---|---|
| 1 | A0 (probe + protocol) + A1-01/02 scaffold + B1-01 |
| 2 | A1-03…11 tools + B1-02/03 |
| 3 | A2 MCP + tests; B2-01/02 assembler |
| 4 | B2-03…06; A3 hardening |
| 5 | B3 hardening + release |

## 6. Definition of done (per story)

- [ ] Acceptance written first; a **red** fixture/oracle test exists before code.
- [ ] The story's tests pass locally (`composer run lint` + targeted PHPUnit / pytest).
- [ ] The toolkit-audit failure classes are clean (literal capability flags, canonical envelope, no unguarded shell, no enum drift).
- [ ] Manifests regenerated (if a new tool file was added).
- [ ] Docs + CHANGELOG updated.
- [ ] Only touched files staged; no unrelated churn.
