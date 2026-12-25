# Proposal 233 — Architectural Design Toolkit: Blender 3D + MCP enhancement, and Video Production Toolkit AI-generation depth

**Status:** 📋 PROPOSED (2026-12-25) — documentation only; no code started
**Date:** 2026-12-25
**Estimated effort:** 18–26 dev-days across two enhancement tracks — **Track A: Architectural Design × Blender + MCP** (10–14 d) + **Track B: Video Production AI-generation** (8–12 d)
**Priority:** HIGH — closes a capability claim gap (the toolkit advertises 3D visualisation it cannot actually produce) and an industry-standard gap (video orchestration).
**Scope:** Enhance two existing Pro toolkits — `architectural-design` and `video-production`.
**Author:** NV oOS coding agent (Zed)
**Relates to:** 141 (generative-media capability registry) · 174 (polyglot boundary — Blender is a sidecar) · 221 (Python worker heavy-lifting — the sidecar precedent) · 178 (render backend tiers — trust-tier discipline) · 025 (media-worker cloud deployment security) · 210 (robotics toolkit — the worked proposal shape) · ADR 002 (per-toolkit MCP servers)
**Skills:** `mcp-ai-wpoos-toolkit-creation` · `mcp-ai-wpoos-toolkit-audit` · `mcp-ai-wpoos-polyglot-boundary` · `mcp-ai-wpoos-test-suite` · `wp-security-audit` · `wp-plugin-lifecycle`
**Research ledger:** [`233-architecture-video-toolkit-blender-mcp-research.md`](./233-architecture-video-toolkit-blender-mcp-research.md)
**Implementation plan:** [`233-architecture-video-toolkit-blender-mcp-implementation-plan.md`](./233-architecture-video-toolkit-blender-mcp-implementation-plan.md) — complete loop-structured plan (31 stories, six-step loop per story, verified codebase anchors, execution standards from the round-2 research)
**Blender bridge protocol:** `docs/project/proposals/233-blender-bridge-protocol.md` (A0-02)

---

## 0. Decision Record

### 0.1 Decisions taken in this proposal

| # | Decision | Consequence |
|---|---|---|
| D-1 | **Blender is a sidecar workload, not an adapter.** A Blender bridge process (Python) speaks a small socket protocol to a Blender add-on and is called from the existing worker tier — never from `lib/core`. | Obeys Proposal 174's row table. The plugin never learns a second URL; the worker owns the Blender endpoint env. |
| D-2 | **No `execute_blender_code` tool in v1.** The bridge exposes only *high-level semantic* tools (create scene, add wall, apply material, set camera, render). Arbitrary Python is an explicit, default-off advanced mode gated by an allowlist + AST validation. | The 2026 CVEs against popular Blender MCP servers (code injection, image-URL injection, SSRF, path traversal) all required free-form code or URL ingestion. Semantic tools remove the attack surface. |
| D-3 | **Blender runs isolated and headless.** `blender --background --factory-startup --python-exit-code 1 --python bridge.py -- <args>`; no network egress; file paths confined to an allowed root; CPU Cycles default (EEVEE is GPU-only and headless-Windows is unsupported in Blender 5.x). | Reproducible renders (factory startup), no SSRF/no exfiltration via Blender's own network features, portable on a Linux CI box. |
| D-4 | **Version detection at handshake.** The bridge reports Blender version + render engine identifiers; engine-dependent paths (`BLENDER_EEVEE` vs `BLENDER_EEVEE_NEXT`, `scene.compositing_node_group` vs `scene.node_tree`) are selected from that report. | Survives the 4.5 → 5.x API break; no hardcoded engine strings. |
| D-5 | **Additive: every new 3D tool has a pure-PHP fallback path** (the existing image-prompt pipeline) and returns `capability_unavailable` when Blender is absent. No existing tool changes contract. | Mirrors the media-worker additive-fallback Rule 1 and the F&B cascade (079); sites without Blender keep working. |
| D-6 | **New tools are a *3D module* inside the existing `architectural-design` toolkit**, not a new toolkit. Slugs `arch_*`, module folder `architectural-design/bim-3d/`. | Reuses the toolkit's engine, settings option, CPTs, 11 registration surfaces and the ADR 002 `architectural-design` MCP server. A separate toolkit would duplicate the engine and the code packs. |
| D-7 | **Blender-backed deliverables become first-class MCP tools under the `architectural-design` MCP server**: `arch_export_gltf`, `arch_render_panorama`, `arch_render_walkthrough_frames`, `arch_extract_scene_quantities`, `arch_create_scene_from_floor_plan`. | A foreign agent (ChatGPT/Cursor/Claude) can drive the 3D pipeline over the existing JSON-RPC `POST /mcp-ai-pro/v1/mcp/architectural-design` contract. No new server needed. |
| D-8 | **The new MCP tools follow the async job contract** (`job_id` + `status` + `cancel`) for anything that renders; short geometry operations (create scene, export gltf) return synchronously. | Matches fal/Replicate/MCP-Tasks expectations; the render tools return immediately and expose a `check_arch_job` read tool. |
| D-9 | **Video track persists a shot list and a timeline.** Two CPTs — `mcp_ai_vp_shotlist` and `mcp_ai_vp_timeline` (20-char CPT limit respected) — with `_vp_*` meta. | Turns ad-hoc "generate a few clips" into a reproducible, resumable multi-shot pipeline; the timeline is the assembler's input. |
| D-10 | **The video toolkit gains an assembler, caption burn-in and smart thumbnail tools** (`video_assemble_timeline`, `video_burn_captions`, `video_select_thumbnail`) built on the existing FFmpeg/Node worker primitives. | Closes G-6/G-7 with no new dependency. |
| D-11 | **Video generation tools read constraints from the Proposal 141 registry** (`WP_MCP_AI_Media_Model_Catalog`) — duration type, resolutions, reference limits — never inline enums. | No enum drift; `generate_*` tools and the shot-list generator agree on what is generatable. |
| D-12 | **A new `architectural-design` MCP server tool group is added as a *toggleable group*** (`blender_3d`), default off, so an operator can expose the Blender tools to external agents only when the bridge is configured. | Blender MCP exposure is opt-in; the gateway's `mcp-ai-pro/v1/mcp/{slug}` allowlist already supports per-tool toggles (ADR 002). |
| D-13 | **No new external network dependency.** Blender is a local/CI/worker binary, not a cloud API. If a render host is needed, re-use the Hermes box (221) or a dedicated container — the same deployment tier as `media-worker-py`. | Works on a stock install with no Blender; the bridge is an opt-in capability. |
| D-14 | **Proposal number 233** — 232 is the highest existing entry. | Verified by directory listing. |

### 0.2 Open questions for the owner

| # | Question | Recommendation | Gates |
|---|---|---|---|
| OQ-1 | Should the Blender bridge be a **new `addons/blender-worker` sidecar** (Python, like `media-worker-py`) or an endpoint the Python sidecar already serves? | ✅ **RESOLVED (2026-12-25) — new `addons/blender-worker` sidecar.** Separate image (Blender binary is ~300 MB+), separate deploy cadence, separate kill switch. Same topology as 221. | Done |
| OQ-2 | Which Blender version floor? | ✅ **RESOLVED (2026-12-25) — 5.2 LTS floor.** API changes documented; < 4.5 unsupported; version detected at handshake via `engines.json`. | Done |
| OQ-3 | Expose the Blender tools to external MCP agents (default off) via the `architectural-design` server, or only internally to the assistant? | ✅ **RESOLVED (2026-12-25) — expose, default off** (`blender_3d` tool group toggle). Internal assistant use works regardless. | Done |
| OQ-4 | Should `arch_create_scene_from_floor_plan` live in the new 3D module or extend `generate_floor_plan`? | **New tool** in the 3D module; `generate_floor_plan` is untouched (additive). | Phase A1 |
| OQ-5 | glTF export fallback when Blender is absent: return `capability_unavailable` or a minimal pure-PHP glTF box-mesh writer? | **Pure-PHP minimal glTF writer for the floor-plan box shell** (walls as extruded boxes) — a useful, deterministic fallback that needs no binary. | Phase A1 |
| OQ-6 | Video timeline storage: CPT meta or a JSON attachment? | **CPT meta** (`_vp_timeline`) — queryable, consistent with the toolkit's other CPTs, exportable. | Phase B1 |
| OQ-7 | Is the video assembler a PHP tool (shelling to the Node worker) or a worker route? | **Worker route** (`/api/video/assemble`) called from the PHP tool, following the existing FFmpeg route pattern. | Phase B2 |
| OQ-8 | Does the video track need an MCP Apps preview surface? | **Defer.** Design the job records to be MCP-App-ready (status + preview URL), but do not ship an HTML surface in v1. | Post-Phase B |

---

## 1. Executive Summary

**The claim gap.** The Architectural Design Toolkit's README advertises a "3D Modeling & Visualization" module with `generate_3d_model`, `render_architectural_view` and `create_walkthrough_animation`. In code, all three are **image-model prompts** (`generate_architectural_drawing.php` calls OpenAI/Gemini image APIs). There is no 3D geometry, no scene, no engine, no exportable model. Meanwhile the Phase D interop engine emits a structurally valid IFC body and states in its own README that *"coordinated geometry … must be authored downstream"*. The toolkit therefore cannot actually produce the 3D asset its name implies — there is no `blender` reference anywhere in the codebase.

**The video gap.** The Video Production Toolkit ships 17 tools (FFmpeg wrappers: trim, merge, compress, transcode, captions, thumbnails) plus AI generation tools (`generate_veo_video`, `generate_omni_video`, `generate_higgsfield_video`). The async job lifecycle is already compliant (Proposal 141 verified `{request_id, status_url, cancel_url}`). What is missing is **orchestration**: there is no shot list / storyboard record, no way to compose multi-shot video with continuity, and no assembler that joins generated clips + audio + captions into a deliverable.

**The answer.** Two enhancement tracks to existing toolkits — no new toolkit, no new dependency, no new network surface:

**Track A — Architectural Design × Blender + MCP** (10–14 d). A Blender **sidecar bridge** (`addons/blender-worker`, Python, following the `media-worker-py` topology of Proposal 221) speaks a small socket protocol to a Blender add-on and is called from the existing worker tier. New Pro tools in a `bim-3d/` module: `arch_create_scene_from_floor_plan`, `arch_export_gltf` (with a pure-PHP minimal glTF fallback), `arch_render_panorama` (360°), `arch_render_walkthrough_frames`, `arch_extract_scene_quantities` (BOM from real geometry), and `arch_check_render_job`. Headless (`--background --factory-startup`), isolated (no network, allowed-root paths), CPU-Cycles-default, version-detected. **No `execute_blender_code` tool**: the 2026 CVEs against popular Blender MCP servers (code injection, image-URL injection, SSRF, path traversal) all required free-form code or URL ingestion; semantic tools remove that surface. The Blender tools become first-class MCP tools under the existing `architectural-design` MCP server (ADR 002), default off, opt-in via a `blender_3d` tool group.

**Track B — Video Production AI-generation depth** (8–12 d). Two CPTs (`mcp_ai_vp_shotlist`, `mcp_ai_vp_timeline`) turn ad-hoc generation into a reproducible pipeline: `video_manage_shot_list` (create/edit a shot list from a brief, with continuity references and per-shot model constraints from the 141 registry), `video_generate_storyboard` (board renders per shot), `video_generate_clips_from_shot_list` (submit async jobs, tracked), `video_assemble_timeline` (FFmpeg assembler → deliverable), `video_burn_captions`, `video_select_thumbnail`. The industry async job contract (`job_id`/status/cancel, idempotent retries) is already implemented; this track adds the missing **shot-list → generate → assemble → deliver** loop.

**Why not more?** Three candidate additions were considered and deliberately deferred: a standalone `visualisation` toolkit (duplicates the architectural engine), an `execute_blender_code` advanced mode (unnecessary risk in v1), and an MCP Apps preview surface (MCP 2026-07-28 extension — design the records ready for it, ship later). See §6.

**What ships when.** Track A Phase A0 (1–2 d) verifies Blender availability + version detection on the worker host; Phase A1 (4–5 d) delivers the bridge, the 6 tools and the glTF fallback; Phase A2 (3–4 d) exposes the MCP group and adds the render tests; Phase A3 (2–3 d) hardening, docs, release. Track B Phase B1 (3–4 d) delivers the shot list + storyboard; Phase B2 (3–4 d) the assembler + caption/thumbnail tools; Phase B3 (2 d) hardening, docs, release. Suggested first cut: A0 + A1 + B1 = **8–11 dev-days** delivers the headline value.

---

## 2. Problem Statement

### 2.1 The 3D module is a prompt, not a pipeline

| Tool | Advertised | Implemented |
|---|---|---|
| `generate_3d_model` | 3D model | image-model prompt |
| `render_architectural_view` | architectural view | image-model prompt |
| `create_walkthrough_animation` | walkthrough | image-model prompt |
| `export_to_ifc` (Phase D) | IFC model | structural STEP body, no coordinated geometry |

The interop README is explicit: *"Coordinated geometry — wall placements, surface adjacency graphs, opening cuts — must be authored downstream."* Downstream is currently a human. There is no tool that authors geometry, and no open geometry-bearing format (glTF/USD) is ever produced.

### 2.2 No Blender/MCP integration exists

A whole-repo grep for `blender` finds only two documentation hits (a profession playbook listing Blender as a tool type). No bridge, no sidecar, no tool, no setting.

### 2.3 The video toolkit can generate, but not compose

`generate_veo_video` produces an 8-second clip; `generate_higgsfield_video` produces up to 15 seconds; `merge_videos` concatenates clips blindly. There is no record of *what* the video is supposed to be (shot list), no continuity mechanism across shots, no audio/caption assembly, and no deliverable-producing tool. A "product video" request today is a manual sequence of single-tool calls with no persisted plan.

### 2.4 Existing toolkits cover adjacent ground

| Capability needed | Existing surface | Gap |
|---|---|---|
| Real 3D authoring | — | none; Blender is the answer |
| glTF / real-time viewer asset | — | `export_to_ifc` only (BIM format, not web) |
| 360° pano / walkthrough frames | image prompts only | none |
| Multi-shot video plan | — | none |
| Clip assembly | `merge_videos` (blind concat) | no timeline, no audio, no captions |
| Caption burn-in | `generate_video_captions` (file only) | none |
| Smart thumbnail | `generate_video_thumbnails` (frame grab) | no selection |

---

## 3. What the Standards Require (verified summary)

Full citations in the research ledger.

| Source / standard | What it establishes | Consequence |
|---|---|---|
| **Blender Lab official MCP server** (`projects.blender.org/lab/blender_mcp`) | Add-on-in-Blender + MCP server process; "deliberately small, maintainable, does no more than necessary" | Adopt the two-process shape; keep the tool surface small and semantic |
| **Community `blender-mcp` safe mode** | `BLENDER_MCP_SAFE_MODE=1` validates scripts and blocks file/subprocess access | Precedent for the allowlist + AST validation gate on the advanced mode |
| **2026 Blender MCP CVEs** (code injection, image-URL injection, SSRF, path traversal) | Free-form code and URL ingestion are the attack vectors | No `execute_blender_code` in v1; no image-URL ingestion; path confinement |
| **Blender Forum security thread** | "Prefer high-level tools; keep arbitrary Python an explicit advanced mode" | D-2 |
| **Blender CLI** | `--background --factory-startup --python-exit-code 1 --python … -- <args>` | D-3; deterministic, non-zero exit on failure |
| **Blender 5.x API** | `BLENDER_EEVEE` identifier, `scene.compositing_node_group`; EEVEE GPU-only, headless Windows unsupported | D-4 version detection; CPU Cycles default |
| **Archviz pipeline 2026** | model → materials → lighting → optimize → test → final → post; trends: real-time, VR/AR, 360°, configurators | Product is the repeatable pipeline + deliverable set, not one still |
| **Open formats** | glTF/GLB = web/real-time; IFC = BIM; USD = DCC | glTF is the missing authoring output; IFC stays as-is |
| **AI video MCP contract (fal/Replicate/Runway)** | submit → job_id + status_url + cancel_url → enumerated status → fetch → cancel; webhooks where available | Already implemented (141); add job records for orchestration |
| **MCP 2026-07-28 + MCP Apps + Tasks** | Interactive HTML surfaces; long-running-work extension; stateless, explicit result shapes | Design records MCP-App-ready; no v1 HTML surface |
| **Proposal 174 polyglot boundary** | Core stays PHP; sidecar runs workloads the host cannot | Blender bridge = sidecar |
| **Toolkit-audit failure class #1** | No unguarded shell; `WP_MCP_AI_Process_Service` + `wp_mcp_ai_find_binary()` + `WP_MCP_AI_ALLOW_SHELL_TOOLS` | Blender invocation goes through this gate chain |
| **Toolkit-creation §4 (11 surfaces)** | Every toolkit wires 11 surfaces | Listed in §7 |

---

## 4. Goals and Non-Goals

### Goals

1. **Make the 3D module real.** Produce actual 3D geometry (glTF/GLB), real renders (stills, 360° pano, walkthrough frames) from a floor plan, and a BOM from the scene.
2. **Ship Blender as a sidecar, safely.** High-level semantic tools only; isolated, headless, no network, path-confined, CPU-Cycles default, version-detected.
3. **Expose the 3D pipeline over MCP.** First-class tools under the existing `architectural-design` MCP server, default off, opt-in by tool group.
4. **Stay additive.** Pure-PHP fallback for glTF (minimal box shell); `capability_unavailable` when Blender is absent; no existing tool contract changes.
5. **Give video a plan.** Persist a shot list and a timeline; generate clips per shot with continuity references; assemble a deliverable.
6. **Close the caption/thumbnail gaps** on existing FFmpeg primitives.
7. **Honour the industry async job contract** for every render (job_id, status, cancel, idempotent retries).
8. **Work on a stock install.** No Blender and no Node worker required for the video track; no new cloud API.

### Non-Goals

- An `execute_blender_code` free-form tool in v1 (advanced mode deferred, gated).
- A new "visualisation" toolkit (reuses `architectural-design`).
- Replacing the image-prompt tools (they stay as the fallback).
- USD export, rigging, character animation, simulation, or Blender's geometry-nodes authoring.
- A cloud render farm (local/CI/Hermes host only; a render-farm backend is a later decision).
- An MCP Apps HTML preview surface (deferred; records designed ready).
- Re-implementing FFmpeg in PHP (the Node worker stays the assembler backend).
- Re-implementing any existing video tool.

---

## 5. Proposed Solution

### 5.1 Track A — Architectural Design × Blender

#### A.1 Topology

```mermaid
flowchart TD
    A[arch_* MCP tools] --> B[WP_MCP_AI_Architectural_Engine]
    A --> C[arch_job CPT]
    B --> D[media-worker Node]
    D -->|SSRF-guarded forwarder| E[blender-worker Python :3300]
    E -->|socket protocol| F[Blender add-on]
    F --> G[blender --background --factory-startup]
    A -. fallback .-> H[pure-PHP glTF box writer]
    D -. fallback .-> I[image-prompt pipeline]
```

- **`addons/blender-worker/`** — a Python sidecar (`uv` + lockfile, Python 3.13) exposing enveloped HTTP routes, called only by the Node media worker through a forwarder (the `CRAWL4AI_FULL_URL` / `MEDIA_WORKER_PY_URL` pattern). It owns a socket to the Blender add-on.
- **Blender add-on** (`blender_addon.py`) — registers the socket server, receives semantic commands, builds the scene with `bpy`, invokes the render engine, returns paths/metadata. It is the privileged boundary: it refuses paths outside the allowed root and refuses all network access.
- **`arch_job` CPT** — render job records (`_arch_job_status`, `_arch_job_kind`, `_arch_job_input`, `_arch_job_output`, `_arch_job_error`), matching the async contract.
- **No `execute_blender_code`** — the route table contains only named operations.

#### A.2 New tool set (module `architectural-design/bim-3d/`)

| Slug | Kind | What it does | Capability flags |
|---|---|---|---|
| `arch_create_scene_from_floor_plan` | sync | Build a Blender scene (walls, openings, floor, roof) from the canonical floor-plan normaliser (`normalize_floor_plan()`) | `pro`, `read-only`, `cacheable` |
| `arch_export_gltf` | sync | Export the scene to glTF/GLB; pure-PHP minimal box-mesh writer when Blender absent | `pro`, `read-only` |
| `arch_render_architectural_still` | async | Stills (exterior, interior, axonometric) via Cycles | `pro`, `write`, `state-changing`, `consumes-tokens` |
| `arch_render_panorama` | async | 360° equirectangular pano (Blender camera type → equirect) | `pro`, `write`, `state-changing` |
| `arch_render_walkthrough_frames` | async | Camera-path walkthrough frame sequence; optionally handed to `create_video_from_images` / `video_assemble_timeline` | `pro`, `write`, `state-changing` |
| `arch_extract_scene_quantities` | sync | Material take-off / BOM from the Blender scene geometry (areas, volumes, counts) — real quantities, not estimates | `pro`, `read-only`, `cacheable` |
| `arch_check_render_job` | sync | Read a job record: status, output paths, error, cancel | `pro`, `read-only`, `cacheable` |
| `arch_cancel_render_job` | sync | Cancel an in-flight render | `pro`, `write`, `state-changing` |

> **Version adaptation.** The bridge reports `blender_version` + `engine_viewport`/`engine_render` identifiers; `arch_render_*` picks the correct identifier and compositor path. CPU Cycles is the default; GPU is an opt-in capability flag.

> **Path confinement.** All input/output paths resolve under the allowed root (`wp_upload_dir()` sub-root or a configured render root). Traversal is rejected before the bridge sees the path.

#### A.3 MCP exposure (ADR 002)

- The `architectural-design` MCP server gains a new **tool group** `blender_3d` (default off). Enabling it exposes the 8 `arch_*` tools over `POST /mcp-ai-pro/v1/mcp/architectural-design`.
- Async tools follow the contract: `jobs/submit` → `job_id`; `jobs/status` → status; `jobs/cancel`.
- The descriptor advertises the tools only when the Blender bridge is configured (the `is_available()` contract).

#### A.4 Data model

| CPT (≤20 chars) | Purpose | Key meta |
|---|---|---|
| `mcp_ai_arch_job` | A render/scene job | `_arch_job_kind`, `_arch_job_status`, `_arch_job_input`, `_arch_job_output`, `_arch_job_error`, `_arch_job_started_utc`, `_arch_job_finished_utc` |
| `mcp_ai_arch_scene` | A named 3D scene | `_arch_scene_source_plan`, `_arch_scene_gltf_hash`, `_arch_scene_units`, `_arch_scene_engine` |

Settings (extend `wp_mcp_ai_arch_design_settings`): `blender_enabled`, `blender_engine` (`cycles`|`eevee`), `blender_samples`, `blender_allowed_root`, `blender_job_timeout`.

### 5.2 Track B — Video Production AI-generation

#### B.1 New tool set (module `video-production/`)

| Slug | Kind | What it does | Capability flags |
|---|---|---|---|
| `video_manage_shot_list` | write | Create/edit a shot list (CPT) from a brief: shot index, duration, description, aspect, model-choice hint, continuity reference (an asset id), status | `pro`, `write`, `state-changing` |
| `video_generate_storyboard` | async | One board image per shot; stored as attachments linked to the shot list | `pro`, `write`, `state-changing`, `consumes-tokens` |
| `video_generate_clips_from_shot_list` | async | Submit each shot to the selected model (via the 141 catalogue), track job ids, persist results | `pro`, `write`, `state-changing`, `consumes-tokens` |
| `video_assemble_timeline` | async | Assemble shot clips + audio + captions on a timeline → final video (Node worker `/api/video/assemble`) | `pro`, `write`, `state-changing` |
| `video_burn_captions` | sync | Burn an SRT/VTT into the video (FFmpeg `subtitles` filter) | `pro`, `write`, `state-changing` |
| `video_select_thumbnail` | sync | Score candidate frames (sharpness, face/subject presence, brightness) and pick the best | `pro`, `read-only`, `cacheable` |
| `video_check_generation_job` | sync | Read a generation job: status, output URL/path, error, cancel | `pro`, `read-only`, `cacheable` |

#### B.2 Data model

| CPT (≤20 chars) | Purpose | Key meta |
|---|---|---|
| `mcp_ai_vp_shotlist` | A video plan | `_vp_shotlist_brief`, `_vp_shotlist_aspect`, `_vp_shotlist_shots` (JSON), `_vp_shotlist_model_hint` |
| `mcp_ai_vp_timeline` | An assembled timeline | `_vp_timeline_shotlist`, `_vp_timeline_tracks` (JSON), `_vp_timeline_output`, `_vp_timeline_duration` |
| `mcp_ai_vp_job` | A generation/assembly job | `_vp_job_kind`, `_vp_job_status`, `_vp_job_request`, `_vp_job_output`, `_vp_job_error` |

#### B.3 Model constraints come from the 141 registry

`video_manage_shot_list` and `video_generate_clips_from_shot_list` resolve per-model constraints (`duration.type`, `resolutions`, `max_reference_images`, `when: t2v|i2v`) from `WP_MCP_AI_Media_Model_Catalog`, not inline enums. A shot that requests an out-of-range duration is clamped and reported, not fatally rejected (LiteLLM `drop_params` semantics, already in 141).

#### B.4 The industry async job contract

Already shipped in the provider client (`{request_id, status_url, cancel_url}`, terminal/active status classes, retry-with-backoff on transient, abort on terminal — 141§2). The new tools only need to **persist** those jobs (`mcp_ai_vp_job`) and expose `video_check_generation_job`. Idempotent retries: re-submitting the same shot id returns the existing job while active.

### 5.3 Standards alignment (how this obeys the repo's rules)

| Rule | How the proposal obeys it |
|---|---|
| Polyglot boundary (174) | Blender = sidecar; FFmpeg = existing Node worker; PHP tools stay thin |
| No unguarded shell (toolkit-audit #1) | Blender invocation via `WP_MCP_AI_Process_Service` + `wp_mcp_ai_find_binary()` + `WP_MCP_AI_ALLOW_SHELL_TOOLS` |
| 11 registration surfaces | Listed in §7 for both tracks |
| Capability flags literal | Every new tool declares its own `get_capability_flags()` |
| Media model catalogue (141) | Video tools read constraints from `WP_MCP_AI_Media_Model_Catalog` |
| ADR 002 per-toolkit MCP servers | Blender tools join `architectural-design`; video tools join `video-production` |
| OWASP untrusted rendering | Isolated, no-network, path-confined, throwaway process per job |
| Test suite doctrine | Geometry oracle = vector table; render oracle = deterministic hash on a tiny `--factory-startup` scene |

---

## 6. Considered and Deferred

| Idea | Why deferred |
|---|---|
| Standalone `visualisation` toolkit | Duplicates the architectural engine + code packs + settings option; the 3D module belongs inside `architectural-design`. |
| `execute_blender_code` free-form tool | The four 2026 Blender MCP CVEs all came from free-form code / URL ingestion. Semantic tools cover the use cases; advanced mode is a later, gated decision. |
| MCP Apps HTML preview surface (MCP 2026-07-28) | Extension; records are designed MCP-App-ready (status + preview URL) but no HTML surface in v1. |
| Cloud render farm | No demand yet; local/CI/Hermes host is enough. A render backend is a later, per-hour-cost decision. |
| USD export | glTF covers web/real-time; IFC covers BIM. USD is a later DCC-interchange decision. |
| Video timeline UI | No console/SPA surface in this proposal; the CPT is the source of truth and an SPA can read it later. |

---

## 7. File Map

### Track A — files to create

| File | Description |
|---|---|
| `addons/blender-worker/` (Python) | Sidecar: `main.py`, `routes.py`, `blender_client.py`, `uv.lock`, `Dockerfile` |
| `addons/blender-worker/blender_addon.py` | Blender add-on: socket server + semantic command handlers |
| `addons/pro/includes/tools/architectural-design/bim-3d/init.php` | Module loader |
| `addons/pro/includes/tools/architectural-design/bim-3d/README.md` | Folder context |
| `addons/pro/includes/tools/architectural-design/bim-3d/class-wp-mcp-ai-architectural-3d-engine.php` | Scene/job service; pure-PHP glTF writer |
| `addons/pro/includes/tools/architectural-design/bim-3d/class-wp-mcp-ai-tool-arch-create-scene-from-floor-plan.php` | Tool |
| `addons/pro/includes/tools/architectural-design/bim-3d/class-wp-mcp-ai-tool-arch-export-gltf.php` | Tool |
| `addons/pro/includes/tools/architectural-design/bim-3d/class-wp-mcp-ai-tool-arch-render-architectural-still.php` | Tool |
| `addons/pro/includes/tools/architectural-design/bim-3d/class-wp-mcp-ai-tool-arch-render-panorama.php` | Tool |
| `addons/pro/includes/tools/architectural-design/bim-3d/class-wp-mcp-ai-tool-arch-render-walkthrough-frames.php` | Tool |
| `addons/pro/includes/tools/architectural-design/bim-3d/class-wp-mcp-ai-tool-arch-extract-scene-quantities.php` | Tool |
| `addons/pro/includes/tools/architectural-design/bim-3d/class-wp-mcp-ai-tool-arch-check-render-job.php` | Tool |
| `addons/pro/includes/tools/architectural-design/bim-3d/class-wp-mcp-ai-tool-arch-cancel-render-job.php` | Tool |
| `addons/pro/tests/test-arch-3d-*.php` | PHPUnit tests (fixtures + oracle) |
| `addons/blender-worker/tests/` | Python pytest (semantic command handlers) |

### Track B — files to create

| File | Description |
|---|---|
| `addons/pro/includes/tools/video-production/class-wp-mcp-ai-tool-video-manage-shot-list.php` | Tool |
| `addons/pro/includes/tools/video-production/class-wp-mcp-ai-tool-video-generate-storyboard.php` | Tool |
| `addons/pro/includes/tools/video-production/class-wp-mcp-ai-tool-video-generate-clips-from-shot-list.php` | Tool |
| `addons/pro/includes/tools/video-production/class-wp-mcp-ai-tool-video-assemble-timeline.php` | Tool |
| `addons/pro/includes/tools/video-production/class-wp-mcp-ai-tool-video-burn-captions.php` | Tool |
| `addons/pro/includes/tools/video-production/class-wp-mcp-ai-tool-video-select-thumbnail.php` | Tool |
| `addons/pro/includes/tools/video-production/class-wp-mcp-ai-tool-video-check-generation-job.php` | Tool |
| `addons/pro/includes/tools/video-production/class-wp-mcp-ai-video-shotlist-service.php` | Shot-list / timeline service |
| `addons/pro/tests/test-video-shotlist-*.php` | PHPUnit tests |

### Files to modify

| File | Change |
|---|---|
| `addons/pro/includes/class-wp-mcp-ai-pro-module-registry.php` | No new toolkit entry (module lives inside `architectural-design`); add the `bim-3d` module loader |
| `addons/pro/mcp-ai-wpoos-pro.php` | Register the 8 `arch_*` tools + 7 `video_*` tools |
| `includes/admin/sections/class-wp-mcp-ai-section-tools.php` | No new toggle (existing toolkit toggles); add `blender_3d` MCP group metadata if needed |
| `addons/pro/includes/class-wp-mcp-ai-toolkit-mcp-servers.php` (or the server classes) | Add the `blender_3d` tool group to the `architectural-design` server; add the new tools to the `video-production` server candidate list |
| `addons/pro/includes/class-wp-mcp-ai-pro-schedule-presets.php` | Optional: a nightly "render queued jobs" preset |
| `addons/pro/includes/class-wp-mcp-ai-pro-workflow-presets.php` | Optional: a "floor plan → glTF → render → video" pipeline preset |
| `addons/pro/includes/tools/architectural-design/README.md` | Document the 3D module + Blender bridge |
| `addons/pro/includes/tools/video-production/README.md` | Document the new tools + CPTs |
| `docs/tool-reference.md` | Document the new tools |
| `CHANGELOG.md` | Document the feature |
| `tests/tools/.coverage-manifest.txt` / `addons/pro/tests/tools/.coverage-manifest.txt` | Run `bin/generate-tool-coverage-manifest.sh` |

---

## 8. Implementation Phases

### Track A

| Phase | Effort | Deliverable |
|---|---|---|
| A0 | 1–2 d | Verify Blender availability + version on the worker host; decide the bridge image; write the socket-protocol spec |
| A1 | 4–5 d | `blender-worker` sidecar + add-on; 8 `arch_*` tools; pure-PHP glTF fallback; job CPT |
| A2 | 3–4 d | MCP `blender_3d` tool group (default off); render oracle tests; path-confinement tests |
| A3 | 2–3 d | Hardening (toolkit-audit pass), docs, coverage manifests, release |

### Track B

| Phase | Effort | Deliverable |
|---|---|---|
| B1 | 3–4 d | `mcp_ai_vp_shotlist` CPT + `video_manage_shot_list` + `video_generate_storyboard` |
| B2 | 3–4 d | `video_assemble_timeline` (worker route) + `video_burn_captions` + `video_select_thumbnail` + `mcp_ai_vp_job` |
| B3 | 2 d | Hardening, docs, coverage manifests, release |

---

## 9. Security Model

- **Authentication:** existing Pro-toolkit auth (WordPress nonce / bearer token / guest token); MCP exposure via the ADR 002 server contract (per-tool allowlist + toolkit-scoped credentials).
- **Authorization:** `read` for read tools; `edit_posts` for write/render tools; `manage_options` for Blender settings.
- **Input sanitization:** `sanitize_text_field`, `sanitize_key`, `absint`, `esc_url_raw`, `wp_kses_post`.
- **Path confinement:** every path resolves under the allowed root; traversal rejected before the bridge sees it.
- **SSRF:** no image-URL ingestion; the bridge has no network egress; the worker forwarder uses the existing SSRF guard.
- **Code execution:** no free-form Blender Python in v1; advanced mode (if ever) is default-off with allowlist + AST validation.
- **Secrets:** none; the Blender bridge is local/worker-host only.
- **Output escaping:** `esc_html`, `esc_attr`, `esc_url`, `wp_json_encode`.
- **Audit:** job records carry who/when/input/output; render failures logged.

---

## 10. Effort & Success Metrics

| Track | Effort | Success metric |
|---|---|---|
| A | 10–14 d | A floor plan → glTF (real geometry) → 3D still → 360° pano → walkthrough frames in one assistant flow; zero free-form code execution; no CVE-class surface |
| B | 8–12 d | A brief → shot list → storyboard → clips → assembled video with captions and a chosen thumbnail in one flow; jobs persist and resume |
| Combined | 18–26 d | Both flows run on a stock install (video) or with the Blender bridge (3D); every new tool has a fixture/oracle test |

---

## 11. Decision Required

1. **Approve Track A** (Blender sidecar + 8 `arch_*` tools + MCP group), **Track B** (video shot list + assembler + 7 tools), or **both**.
2. Resolve OQ-1 (`addons/blender-worker` new sidecar vs reuse the Python sidecar) and OQ-2 (Blender 5.2 LTS floor).
3. Confirm OQ-3: expose the `blender_3d` MCP group to external agents (default off) or keep it assistant-internal only.

*Next step: on approval, produce `233-architecture-video-toolkit-blender-mcp-implementation-plan.md` with atomic stories per phase.*
