# Proposal 233 — Research Ledger: Architectural Design 3D/Blender + Video Toolkit AI-Generation Gaps

**Companion to:** [`233-architecture-video-toolkit-blender-mcp-proposal.md`](./233-architecture-video-toolkit-blender-mcp-proposal.md) · [`233-architecture-video-toolkit-blender-mcp-implementation-plan.md`](./233-architecture-video-toolkit-blender-mcp-implementation-plan.md)
**Date:** 2026-12-25
**Method:** web search + repo inspection (verified against checked-in code where cited)

---

## 1. What the repo already has (verified)

| Surface | Where | State |
|---|---|---|
| Architectural Design Toolkit — 39 tools, 11 modules | `addons/pro/includes/tools/architectural-design/` | Shipped (Phases A–E) |
| Architectural engines (math, codes, interop, sustainability, precedents) | same folder, `class-wp-mcp-ai-architectural-*.php` | Shipped |
| 3D visualisation tools: `generate_3d_model`, `render_architectural_view`, `create_walkthrough_animation` | `architectural-design/visualization/` + `class-wp-mcp-ai-tool-generate-architectural-drawing.php` | **Image-model prompts only — no real 3D geometry, no engine, no Blender** |
| IFC/gbXML export builders (STEP body + XML) | `class-wp-mcp-ai-architectural-interop.php` | Structural bodies only; "coordinated geometry … must be authored downstream" (README) |
| Video Production Toolkit — 17 registered tools | `addons/pro/includes/tools/video-production/` | Shipped (FFmpeg + Remotion wrappers) |
| AI video generation tools | existing `generate_veo_video`, `generate_omni_video` (planned), Higgsfield/Sora/Seedance per Proposal 141 | Shipped / partial |
| Per-toolkit MCP servers | ADR 002 — `WP_MCP_AI_Toolkit_Server_*`, `architectural-design` + `video-production` servers registered | Shipped |
| Media worker (Node sidecar) + `media-worker-py` (Python sidecar) | `addons/media-worker/`, `addons/media-worker-py/` (Proposal 221) | Shipped; Python sidecar runs on Hermes host, opt-in containers |
| Polyglot boundary doctrine | Proposal 174 + `mcp-ai-wpoos-polyglot-boundary` skill | Governing |
| Generative-media capability registry | Proposal 141 (`media-model-catalog.json`, `WP_MCP_AI_Media_Model_Catalog`) | Implementing |
| No `blender` reference anywhere in PHP or tool code | whole-repo grep | **Confirmed gap** |

## 2. Industry research — Blender + MCP

### 2.1 Blender has an official MCP server (Blender Lab)

- Official project: **`projects.blender.org/lab/blender_mcp`**, documented at **`blender.org/lab/mcp-server/`** (also distributed through Claude's connector directory). Described as "a lightweight MCP server for Blender … a natural language interface with Blender's Python API", and "deliberately small, maintainable, and does no more than necessary".
- Community alternative: **`ahujasid/blender-mcp`** — the de-facto standard for years; has an opt-in **safe mode** (`BLENDER_MCP_SAFE_MODE=1`) that validates scripts and blocks file-system / subprocess access.
- Architecture pattern in both: an **add-on inside Blender** exposes a local socket (polling loop, configurable active/idle poll intervals, client timeout eviction) and an **MCP server process** translates MCP calls into commands on that socket. The Blender-side add-on is the privileged boundary.
- **Key takeaways:** (a) treat the Blender add-on as the untrusted-execution boundary, (b) prefer *high-level semantic tools* over `execute_blender_code` — the Blender Forum has an active thread arguing exactly that ("keep arbitrary Python as an explicit advanced mode").

### 2.2 Blender security — CVEs and the correct safety posture

- **Four CVEs were published in 2026** against the most popular free Blender MCP server: code injection, injection via image URL, SSRF, and path traversal. Reported by independent security write-ups (StraySpark, 2026).
- The consensus posture: an MCP tool that executes arbitrary Blender Python is **code execution with the user's permissions**. Mitigations:
  1. High-level semantic tools by default; arbitrary Python behind an explicit advanced mode and an allowlist / AST validation.
  2. No network access from the Blender process; no image-URL ingestion; validate file paths against an allowed root.
  3. Never run Blender on a host with access to sensitive data (Blender's own MCP page recommends a VM or isolated system).
- NV oOS already has the matching doctrine: `WP_MCP_AI_Process_Service` + `wp_mcp_ai_find_binary()` + `WP_MCP_AI_ALLOW_SHELL_TOOLS` gating (toolkit-audit failure class #1) — the Blender bridge must use that same pattern, and must **not** ship an `execute_blender_code` tool in v1.

### 2.3 Blender headless rendering — the production command line

- Canonical invocation: `blender --background --factory-startup --python-exit-code 1 --python script.py -- <args>`.
- `-b` / `--background` runs headless; `--factory-startup` avoids user preferences leaking into renders; `--python-exit-code 1` makes a script failure a non-zero exit (essential for job status); arguments after `--` reach the script via `sys.argv`.
- **`--factory-startup`** is the reproducibility primitive: renders are deterministic against a known add-on set.
- **Version-sensitive API (Blender 4.5 → 5.x, 2026)**:
  - EEVEE engine identifier changed from `BLENDER_EEVEE_NEXT` to `BLENDER_EEVEE` in 5.x; `scene.node_tree` became `scene.compositing_node_group`.
  - Blender 5.2 is the current LTS line; 5.3 released Nov 2026.
  - **EEVEE is GPU-only and the manual lists headless Windows systems as unsupported** → headless CI/Linux hosts must use **Cycles (CPU or CUDA/OptiX)** or a virtual framebuffer.
- **Takeaway:** the bridge must detect the Blender version at handshake and adapt the engine identifier / compositor node path; do not hardcode `BLENDER_EEVEE_NEXT`. CPU Cycles is the safe default for headless; GPU is an opt-in capability flag.

### 2.4 Architectural visualisation industry pipeline (2026)

- The seven-stage pipeline cited across 2026 archviz guides: **model → materials → lighting → optimize → test → final render → post**.
- Trends reported in 2026 survey material: AI concept imagery (~44% of respondents), **real-time rendering growth**, **VR/AR walkthroughs**, **360° panoramas**, and interactive configurators.
- Implication: "render a still" is not the product; the **repeatable pipeline + a deliverable set** (stills, 360 pano, walkthrough frames, glTF for web viewers) is.
- Open-format reality: **glTF/GLB** is the web/real-time interchange format (Three.js, model-viewer, Unreal); **IFC** stays the BIM interoperability format; **USD** is the DCC interchange format (Blender imports USD). The toolkit already owns IFC/gbXML bodies — the missing link is a real geometry-bearing authoring format.

## 3. Industry research — AI video generation MCP contracts

### 3.1 The async job contract

- Every serious provider (fal Queue API, Replicate Predictions, Runway, Luma, Veo/Omni) converges on the same lifecycle: **submit → job_id + status_url + cancel_url → enumerated status (`queued|running|succeeded|failed|cancelled`) → fetch result → cancel is first-class**, with a server-side deadline and idempotent retries.
- 2026 comparison articles describe the same MCP shape: `generate_video` returns a `job_id` immediately; a lightweight read-only `check_job` tool polls; **webhooks where available** so workers don't poll.
- Another explicit standard: *"Video generation is asynchronous enough that a server should expose durable jobs rather than pretending every request finishes in one tool call."*
- **NV oOS already matches this** (Proposal 141§2: `WP_MCP_AI_Higgsfield_Client` returns `{request_id, status_url, cancel_url}` with terminal/active status classes). The video toolkit gap is not the lifecycle — it is **orchestration** (multi-shot composition, continuity, storyboards, audio, and the review loop).

### 3.2 MCP Apps (MCP 2026-07-28)

- The **2026-07-28 specification** adds an **extensions framework** with **MCP Apps** (`io.modelcontextprotocol/ui`) — servers return **interactive HTML surfaces** (charts, forms, **video players**) rendered inline by the host — and **Tasks** as a long-running-work extension. "Tools declare their UI templates ahead of time so hosts can prefetch, cache, and security-review them before anything runs."
- Best-practice guidance for the same revision: stateless design, Streamable HTTP MUST-rules, explicit tool-result shapes, no implicit state.
- **Takeaway:** a "submit → preview → approve → render final" pipeline is exactly an MCP Apps surface (video preview + approve button) over a Tasks-style long job. Design the job records to be MCP-App-ready, but do **not** make the HTML surface a v1 dependency.

### 3.3 Video pipeline standards worth adopting

- **Shot list → storyboard → generate → score/voiceover → edit → caption → deliver** is the documented AI-video production loop; the missing pieces in NV oOS are the **shot list/storyboard records** and the **assembler** that joins generated clips with the existing FFmpeg tools.
- **Continuity/identity**: reference-image locking (Proposal 141 `build_identity_lock`) across shots; seed/per-shot metadata for reproducibility.
- **Audio**: existing `transcribe_video` + the Python sidecar's audio analysis (221) cover metering; music/voiceover come from the generative media registry.
- **Deliverables**: platform presets already exist (`optimize_for_platform`); the gap is **caption burn-in timing** (we have `generate_video_captions` but not a subtitle-burn tool) and **thumbnail selection** (we have `generate_video_thumbnails` but not a smart-frame selector).

## 4. Cross-cutting standards

| Source | Rule | Design consequence |
|---|---|---|
| Proposal 174 (polyglot boundary) | Core stays PHP; other languages are clients/gateways/tool packs/sidecars | Blender is a **sidecar** (new role row: workload runner) behind the Node/Python worker; FFmpeg stays in the Node media worker |
| Toolkit-audit failure class #1 | No unguarded shell; `WP_MCP_AI_Process_Service`, `wp_mcp_ai_find_binary()`, `WP_MCP_AI_ALLOW_SHELL_TOOLS` | Blender CLI invocation uses this exact gate chain |
| Toolkit-creation skill §4 (11 registration surfaces) | Every new toolkit wires 11 surfaces | Proposal lists the 11 for both toolkits |
| Proposal 141 (media model catalogue) | One checked-in catalogue per model with `duration.type`, `when`, `refs` | New video/graphics tools read capabilities from the catalogue, not inline enums |
| ADR 002 (per-toolkit MCP servers) | Toolkits are first-class MCP servers with allowlist + mounts | Blender tools join the `architectural-design` server; video tools join `video-production`; a new `visualisation` server is optional |
| OWASP document/media rendering | Untrusted media rendering in a throwaway sandbox; egress allowlist | Blender runs isolated, no network, allowed-root paths; generated assets validated before storage |
| `mcp-ai-wpoos-test-suite` skill | Fixture + oracle tests, no network | Geometry oracle = vector table; render oracle = deterministic hash on `--factory-startup` tiny scene |

## 4a. Execution standards (round 2 research, 2026-12-25)

Gathered for the implementation loop (plan → red test → build → verify → review → ship).

### Blender scripting
- Blender 5.2 LTS ships Python 3.13; full `bpy` + geometry-nodes scripting surface. ([CodeRivers 2026](https://coderivers.org/blog/blender-python-api/))
- **`bmesh` beats `bpy.ops` for large meshes (10k+ faces)** — each `bpy.ops` call is a Python round-trip; build geometry with bmesh, then write the mesh once. ([Terminal Skills](https://terminalskills.io/skills/blender-scripting), [BMesh docs](https://docs.blender.org/api/current/bmesh.html))
- A BMesh is independent of the open blend-file — create/edit/free without the UI. ([docs.blender.org](https://docs.blender.org/api/current/bmesh.html))
- Blender CLI: `--python-exit-code <code>` sets the exit code when a Python exception is raised (only for scripts run from the command line, 0 disables). ([Blender 5.3 Manual — CLI](https://docs.blender.org/manual/en/latest/advanced/command_line/arguments.html))
- Headless automation skills use exactly `blender -b --factory-startup --python-exit-code 1 --python script.py`. ([Terminal Skills — render automation](https://terminalskills.io/skills/blender-render-automation))

### glTF / GLB for the web
- **glTF 2.0 / GLB** is the web/real-time interchange format; **Draco** (`KHR_draco_mesh_compression`) compresses triangle-mesh primitives only; **meshopt** (`EXT_meshopt_compression`) decodes very fast, works best with gzip/brotli and also compresses animation. ([Cinevva 2026](https://app.cinevva.com/guides/optimize-glb-for-web), [Mint](https://mint.gg/guides/how-to-compress-glb-for-the-web))
- **The viewer needs the matching decoder** — Three.js/Babylon.js/model-viewer must register DRACO/meshopt/KTX2 loaders once on a shared `GLTFLoader`. ([3DA.XYZ](https://3da.xyz/blog/3d-on-the-web/))
- **Rule of thumb:** geometry-heavy → Draco/meshopt; texture-heavy → resize (2048) + WebP/KTX2. ([OptimizeGLB](https://optimizeglb.com/blog/optimize-glb-for-three-js))
- **Implication:** the **minimal pure-PHP glTF writer ships uncompressed (plain glTF 2.0)**; compression is a Blender-export path (Draco/meshopt) — document that viewers behind a compressed build need the decoder.

### 360° / equirectangular
- Equirectangular is **always 2:1** (e.g. 6000×3000 or 8192×4096). ([Royal Tor 360](https://royaltor360.com/en/blog/imagenes-equirectangulares-tour-360))
- For YouTube/VR push to at least 4K (3840×2160); a 20K×10K pano is ~758 MB decoded (memory risk). ([CGI Academy Hub](https://cgiacademyhub.com/blog/render-360-blender), [Kyle Howells](https://ikyle.me/blog/2026/render-360-equirectangular))
- **Implication:** `arch_render_panorama` exposes `resolution` with a 2:1 guard; default 4096×2048 (4K-ish), max 8192×4096 (cap memory).

### FFmpeg video assembly
- **`concat` demuxer** for efficient merging; **`concat` filter** for synchronized A/V segments — the filter requires matching stream attributes (resolution, aspect). ([FFmpeg wiki — Concatenate](https://trac.ffmpeg.org/wiki/Concatenate))
- **Subtitle `subtitles` filter** must exist in the build, and the path must be parsed correctly (escaping!). ([Sekin](https://sekin.in/ffmpeg-video-editing-essentials-how-to-trim-merge-and-subtitle-videos/))
- **Trimming a captioned video shifts/desyncs subtitles** — the timestamp shift is relative to the input's initial timestamp, not `-ss`; measured cases. ([DEV — 5 measured cases](https://dev.to/david_wang/why-cutting-a-captioned-video-with-ffmpeg-shifts-drops-or-desyncs-your-subtitles-5-measured-3ho6))
- **Burn-in re-encodes pixels permanently** — opt-in, reserved for social/preview where captions must be visible everywhere. ([Jon Ryan](https://jonryanlab.com/ffmpeg-video-editing-guide/))
- **Accessibility:** WCAG auditors expect a **separate machine-readable caption track** (SRT/VTT) — “soft” sidecar subtitles keep you inside YouTube/Vimeo accessibility + localization tooling; burn-in is a secondary placement. ([CaptionPass](https://captionpass.com/learn/burned-in-vs-soft-subs), [Shootsta](https://shootsta.com/blog/burned-in-vs-srt-subtitles))
- **Implication:** `video_burn_captions` is an **explicit opt-in tool** (the default deliverable carries the SRT/VTT sidecar + an SRT attachment); `video_assemble_timeline` uses the `concat` filter so different-resolution clips are rejected with an actionable error, and the timeline records per-clip aspect.

### Shot list / storyboard / continuity
- The 2026 multi-shot workflow: **shot list → timestamped prompts → transition vocabulary → continuity anchors → choose when to split generations**. ([videosprompt.org](https://videosprompt.org/blogs/multi-shot-storyboard-ai-video-prompt))
- A **continuity bible** holds stable visual facts; each shot card has start, action, camera, ending. ([The AI Prompt Shop](https://theaipromptshop.com/blogs/news/storyboard-multi-shot-ai-video))
- **Reference-frame conditioning** is the best consistency method (the reference already has the correct face/wardrobe). ([Domer](https://domer.io/blog/ai-storyboard-shot-planning-workflow))
- A shot list organized **by location** batches more efficiently; an audio plan (dialogue, music, SFX) is part of the list. ([AI Magicx](https://www.aimagicx.com/blog/ai-multi-shot-video-character-consistency-2026))
- **Implication:** the shot record carries `continuity_ref` (reference frame asset id), `start/action/camera/ending`, an `audio_plan`, and shots can be grouped by location; a shot list is the continuity-bible carrier.

### Idempotency + background-job observability
- **Every state-changing POST accepts an idempotency key**; GET/PUT/DELETE do not. Set a **lock_timeout** so a duplicate never waits behind a slow original. ([Daniel Tinizaray](https://danieltini.dev/en/blog/idempotency-resilient-api-design/), [Medium — idempotency keys done right](https://medium.com/@kiscstudies/idempotency-keys-done-right-designing-apis-that-survive-retries-80bdffa77a1c))
- **Exponential backoff + full jitter + cap**, respecting `Retry-After` for 429/503; backoff controls *when* retries arrive, idempotency controls *what* they do. ([Breyta](https://breyta.ai/blog/api-idempotency-retries-guide))
- **Propagate a correlation/correlation identifier through every step** so the full job life cycle is traceable; structured logs carry job ID, attempt, queue, trace context. ([Microsoft Learn](https://learn.microsoft.com/en-us/azure/architecture/best-practices/background-jobs), [task-queues.com](https://www.task-queues.com/observability-monitoring-job-queues/))
- **Implication:** every `arch_job`/`vp_job` carries an `_job_idempotency_key` + a correlation id (`_job_correlation_id`); re-submitting with the same key returns the existing job while active (idempotency), and the worker retry loop uses backoff + jitter.

---

## 5. Gaps this proposal closes

| # | Gap | Owner |
|---|---|---|
| G-1 | No real 3D geometry authoring — "generate_3d_model" is an image prompt | Blender bridge + new `arch_*` 3D tools |
| G-2 | No glTF/glb export for web viewers / real-time | `arch_export_gltf` (Blender-backed, pure-PHP fallback) |
| G-3 | No 360° pano or walkthrough *frames* (only an image prompt) | `arch_render_panorama`, `arch_render_walkthrough_frames` |
| G-4 | No scene/BOM-backed material take-off from real geometry | `arch_extract_scene_quantities` from the Blender scene |
| G-5 | Video toolkit has no shot list / storyboard record; multi-shot generation is manual | `video_manage_shot_list`, `video_generate_storyboard` |
| G-6 | No assembler that joins generated clips + audio + captions into a deliverable | `video_assemble_timeline` |
| G-7 | No subtitle burn-in / smart thumbnail selection | `video_burn_captions`, `video_select_thumbnail` |
| G-8 | No Blender-aware MCP surface for external agents | Blender MCP bridge exposed under the `architectural-design` server |

## 6. Sources

- Blender official MCP server — `https://www.blender.org/lab/mcp-server/`, `https://projects.blender.org/lab/blender_mcp`
- Community `blender-mcp` + safe mode — `https://github.com/ahujasid/blender-mcp`, DeepWiki "Safe Mode & Code Validation"
- Blender MCP security write-up (2026 CVEs) — StraySpark "Is Blender MCP Safe?" 2026
- Blender Forum — "Blender MCP Server after Claude: MCP security for Blender scripting"
- Blender Python API tips — `https://docs.blender.org/api/current/info_tips_and_tricks.html`
- Headless invocation — renderday CLI guide; `docs.mint.gg` batch-convert guide; Voyager "Headless 3D rendering"
- Blender 5.x API changes — "Blender 5 for Game Artists" (EEVEE identifier, compositor node group); note.com Blender 5.3 changelog summary
- EEVEE headless limitations — irendering.net "EEVEE on a Render Machine" (checked against 5.2 LTS manual)
- Archviz pipeline — superrendersfarm "Architectural Visualization: Complete Guide (2026)" and "3D Architectural Rendering & AI Visualization Guide"; maverickframe "Architectural Visualization Trends 2026"
- AI video MCP async contract — agentscamp "How to Generate AI Videos with MCP (2026)"; dev.to "Hands-On 2026 Comparison: Best Remote MCP Servers for AI Video"; media.io "Video Generation MCP Server"
- MCP 2026-07-28 specification + MCP Apps + best practices — `https://modelcontextprotocol.io/specification/2026-07-28`, `https://blog.modelcontextprotocol.io/posts/2026-07-28/`, `https://modelcontextprotocol.info/docs/best-practices/`
