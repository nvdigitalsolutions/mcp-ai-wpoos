# Proposal 175 — NV oOS Cognition: Capture Studio (record your own how-to content)

**Status:** Draft — M1 + M2 implemented (module, assembler, IPC, Home/Settings panels);
per-window capture (M3) and system audio (M4) pending
**Date:** 2026-12-02
**Scope:** `examples/nvoos-dictate` (`capture` feature) + `bin/assemble-capture-session.mjs`
**Related:** 067 (companion app), 071 (video input, decode seam), 100 (snippet OCR — screen freeze), 144 (paste fidelity), 175 builds on the `docs/videos` pipeline

---

## 1. Problem

The `docs/videos` pipeline produces feature demos from Playwright + TTS. That is
the right tool for UI tours that must be re-recorded every release. It is the
wrong tool for three things the owner actually needs:

1. **Judgement and context.** "Why this setting exists" is not scriptable — it
   is a person talking over a real screen.
2. **Third-party UI.** Buying an API key, a hosting panel, an OS dialog. There
   is nothing to automate, and those are exactly the steps users get stuck on.
3. **Human presence.** Setup content converts better when a real voice explains
   the trade-offs. All-TTS content reads as generated.

Today the only way to make those is an external screen recorder, which means a
second toolchain, a second storage location, and manual re-editing. The
companion app already has every primitive except the recorder itself:

- microphone capture with a position-addressable ring buffer,
- WASAPI loopback for system audio,
- a one-shot GDI virtual-screen grab,
- 16-bit PCM WAV encoding,
- local speech-to-text.

**Decision:** add a first-party **Capture Studio** to Cognition — record the
screen and a voice track into a session folder, then assemble it with the
existing `bin/` FFmpeg pipeline. Don't add a bundled encoder to the desktop app.

---

## 2. Decision record

| # | Decision | Rationale |
|---|---|---|
| **D1** | **The app records; the workstation encodes.** | The app is deliberately FFmpeg-free (Proposal 071: Symphonia decodes, nothing encodes). Bundling an encoder adds ~30 MB, a licence surface, and a second media stack. `bin/assemble-capture-session.mjs` already has FFmpeg on the dev machine and in the media worker. |
| **D2** | **A session folder is the contract, not a file.** | `session.json` + `audio.wav` + `frames/` + optional `frames.jsonl`. A folder survives a crash mid-encode, is diffable, and can be re-assembled at a different CRF/width without re-recording. |
| **D3** | **Frame-on-change is the default mode.** | Tutorial screens are static between actions. Constant 12 fps at 1080p is ~150 MB/min; on-change on the same material is ~15–45 MB/min. `frames.jsonl` carries the real hold times so the assembler rebuilds exact timing. |
| **D4** | **Reuse `snippet::capture::freeze()` and `MicCapture`; add no new capture code.** | Both are already hardened on real hardware. `MicCapture::position()` + `snapshot_range()` is a pull model that never blocks the audio callback. |
| **D5** | **Stamp a synthetic pointer ring.** | GDI `BitBlt` captures the desktop *without* the OS cursor. A tutorial with no visible pointer is unusable. `GetCursorPos` + a two-pass ring gives a legible marker on light and dark UIs. |
| **D6** | **Screen-only is a valid session; mic failure degrades, never fails.** | `audio: null` in the manifest is legal. A missing microphone must not block a silent walkthrough. |
| **D7** | **Whole-virtual-screen first; per-window later (M3).** | `freeze()` already covers multi-monitor virtual-screen. Per-window / per-app capture needs `Windows.Graphics.Capture`, which is a new COM surface — phase it. |
| **D8** | **Explicit start and stop; no background capture.** | Recording is user-initiated with a visible indicator (M2). No upload path exists in the module. |

---

## 3. Architecture

```text
Cognition (Rust)                                Workstation
┌──────────────────────────────┐                ┌───────────────────────────┐
│ capture::session worker      │                │ bin/assemble-capture-     │
│                              │   session/     │ session.mjs               │
│  MicCapture.position()  ─────┼──▶ audio.wav   │                           │
│  → snapshot_range()          │                │  constant → image2        │
│                              │   frames/      │  timeline → concat vfr    │
│  snippet::capture::freeze() ─┼──▶ *.jpg       │                           │
│  → BGRA→RGB → pointer → down │                │  → H.264 + AAC MP4        │
│  → JPEG (on change)          │   session.json │                           │
└──────────────────────────────┘   frames.jsonl └───────────────────────────┘
```

Nothing in the capture loop is async. `freeze()` is a blocking GDI call, the
ring buffer is polled, and one `std::thread` keeps audio time and frame time
comparable. The GUI gets a `Send` handle it can start/stop without blocking.

### Module layout

```text
src-tauri/src/capture/
  mod.rs       types, schema, defaults, pure helpers        (unit-tested)
  encode.rs    BGRA→RGB, downscale, JPEG, change signature   (unit-tested)
  session.rs   worker: mic polling + frame loop + manifest    (hardware)
examples/capture_session.rs   headless recorder
```

`capture = ["snippet"]` — it inherits the in-memory screen grab and the
`image` crate. It is absent from a default build, like `vision`/`gestures`.

---

## 4. Session contract (`nvoos.capture.session/1`)

```json
{
  "schema": "nvoos.capture.session/1",
  "name": "how-to-create-an-assistant",
  "started_at": "2026-12-02T10:00:00+00:00",
  "ended_at": "2026-12-02T10:03:34+00:00",
  "duration_ms": 214000,
  "audio": { "file": "audio.wav", "sample_rate": 16000, "channels": 1, "format": "pcm_s16le" },
  "video": { "mode": "timeline", "dir": "frames", "fps": 12, "width": 1920, "height": 1080, "pattern": "frame-%06d.jpg" },
  "app_version": "0.4.0",
  "platform": "windows"
}
```

`frames.jsonl` (on-change mode only), one entry per written frame:

```json
{"file":"frame-000000.jpg","t_ms":0}
{"file":"frame-000001.jpg","t_ms":1240}
```

`audio` may be `null` (screen-only). `video.mode` is `constant` or `timeline`.

### Assembler rules (verified)

- **`timeline`** uses the concat demuxer with per-frame durations. Two traps,
  both found by measurement:
  - the list file must hold **bare filenames** and live beside the frames —
    absolute quoted Windows paths make the demuxer drop every `duration`
    after the first;
  - the final frame must be **repeated** in the list, or its hold is ignored.
  Output uses `-fps_mode vfr -bf 0`; B-frame reordering otherwise makes the
  MP4 muxer sum packet durations instead of the real timeline span.
- **`constant`** uses `-framerate N -i frame-%06d.jpg`.
- **Never upscale.** A 1280-wide capture assembled with `--width 1920` stays
  1280 wide.
- AAC is capped at **96 kbps** for 16 kHz mono (6144 bits/frame ceiling).

---

## 5. Capture modes

| Mode | Status | Notes |
|---|---|---|
| Microphone + whole virtual screen | **M1 shipped** | Multi-monitor via virtual-screen origin. |
| Voiceover / podcast with few frames | **M1 (partial)** | Audio is always recorded alongside frames. On-change mode keeps a static screen close to free; `--no-pointer` hides the marker. There is no audio-only mode yet. |
| System audio (loopback) | M4 | Reuse `meetings::loopback::open_loopback`. Needs resampling to the mic rate before mixing. |
| Single window / app | M3 | `Windows.Graphics.Capture` (`GraphicsCaptureItem` + `IsCursorCaptureEnabled`), which also removes the need for the synthetic pointer. |
| Region | M3 | WGC `Direct3D11CaptureFramePool` + a crop rect. |

### Disk budget (measured frame sizes)

| Setting | Per minute | 5-minute clip |
|---|---|---|
| 1080p JPEG q82, constant 12 fps | ~150 MB | ~750 MB |
| 1080p JPEG q82, on-change (tutorial) | ~15–45 MB | ~75–225 MB |
| Audio 16 kHz mono s16 | ~1.9 MB | ~9.5 MB |

Frames are working data: `--prune-frames` deletes them after a successful
encode.

---

## 6. Reuse map (do not rewrite these)

| Need | Existing code |
|---|---|
| Mic stream + ring buffer | `audio/capture.rs` — `MicCapture::start/position/snapshot_range/sample_rate` |
| WAV encoding | `audio/wav.rs` — `encode_f32_to_wav` |
| System audio | `meetings/loopback.rs` — `open_loopback` |
| Screen frame | `snippet/capture.rs` — `freeze() -> FrozenFrame { bgra, width, height, origin }` |
| Cursor position | `windows` 0.58 — `GetCursorPos` (features already enabled) |
| Post-encode | `bin/merge-demo-video.js`, `addons/media-worker` (fluent-ffmpeg) |

---

## 7. Implementation phases

### M1 — shipped in this change

- `capture` feature + module + unit tests (pure helpers only).
- Session manifest, on-change timeline, synthetic pointer.
- `bin/assemble-capture-session.mjs` with `--self-test`, `--dry-run`,
  `--prune-frames`, `--out/--fps/--width/--crf`.
- `examples/capture_session.rs` headless recorder.

### M2 — GUI wiring (shipped in this change)

1. `Settings.capture: CaptureConfig` + `#[serde(default)]` (types in `config.rs`, so
   every build deserializes them).
2. `AppState.capture: Mutex<Option<CaptureSession>>` — type-stable; the
   no-feature stub reports `Unsupported`.
3. IPC: `capture_available`, `capture_status`, `start_capture`, `stop_capture`,
   registered unconditionally in `lib.rs`.
4. Home panel: "Record a walkthrough" with a live timer, the output folder, and
   the exact assembler command on stop.
5. Settings → Capture Studio: frame rate, width, JPEG quality, frame mode,
   change threshold, pointer ring, hard stop.

### M3 — per-window capture (WGC)

New `capture/window.rs` behind `#[cfg(windows)]`: enumerate top-level windows
(`EnumWindows` + `GetWindowTextW`), `IGraphicsCaptureItemInterop` →
`GraphicsCaptureItem`, `Direct3D11CaptureFramePool`. Cursor comes for free via
`IsCursorCaptureEnabled(true)`. macOS uses the ScreenCaptureKit sidecar.

### M4 — system audio

Open loopback into a second `Arc<Mutex<Vec<f32>>>`, resample to the mic rate,
mix at stop. Manifest gains `audio.system: true`. Guard: never mix when the
loopback device is the session's own output (recursive capture).

### M5 — captions from the recording

Transcribe `audio.wav` with the resident engine and emit sentence-level SRT.
This closes the accessibility loop for self-recorded footage — the Playwright
pipeline already has caption tooling (`bin/generate-demo-captions.js`) but it
relies on TTS segment durations, which a live recording does not have.

---

## 8. Risks

| Risk | Mitigation |
|---|---|
| **GDI misses hardware-accelerated content** (some games, protected video) | Documented limitation; M3's WGC path fixes it. Never promise "records anything". |
| **Cursor not captured** | Synthetic ring (D5). Verified visually; not a substitute for WGC's real cursor. |
| **Disk blowup on a long constant-rate session** | On-change default + `max_seconds` + `--prune-frames`. |
| **DPI mismatch** | Tauri sets PerMonitorV2; virtual-screen pixels are physical pixels. Frame coordinates and `GetCursorPos` agree. |
| **A torn frame** | `bgra_to_rgb` returns empty on a short buffer; the writer refuses to encode a mismatched frame; the loop logs and drops one frame. |
| **Privacy** | Explicit start/stop, no upload path, files only under the chosen directory. Same bright line as the snippet OCR freeze. |
| **Assembler timing drift** | `--self-test` locks the duration maths; both modes were measured end-to-end with synthetic media (see §9). |

---

## 9. Validation

**Validated now (Node + FFmpeg 9.0):**

- `node bin/assemble-capture-session.mjs --self-test` — duration maths, quote
  escaping, constant-vs-timeline argument shape, no-upscale filter.
- Constant mode: 36 synthetic 1280×720 frames @ 12 fps → 3.00 s MP4,
  probed at **1280×720** (no upscale), H.264 + AAC.
- Timeline mode: frames at 0 / 500 / 2500 ms with a 1000 ms tail →
  **3.56 s**, frame PTS at 0 / 0.52 / 2.52 / 3.52 s. Exact holds.

**Validated now (Rust, Windows, rustc 1.99.1):**

| Gate | Result |
|---|---|
| `cargo check --features capture --lib` | clean (1m 19s cold) |
| `cargo clippy --all-targets --features capture -- -D warnings` | clean |
| `cargo clippy --all-targets -- -D warnings` (default) | clean — the feature gate leaves the default build untouched |
| `cargo test --features capture --lib` | **289 passed, 0 failed**, 3 ignored |
| `rustfmt --check` on the four new files | clean |

Two defects were found and fixed by these gates: clippy 1.99's
`chunks_exact_to_as_chunks` lint, and a unit test that changed a red byte
while the change signature samples green.

`generate_context!` needs a `dist/`, so the checks below were run against a real
`npm run build` output in `examples/nvoos-dictate/dist/`.

M2 gates (same machine):

| Gate | Result |
|---|---|
| `cargo check --lib` (default, stub session) | clean |
| `cargo check --all-targets --features capture` | clean |
| `cargo clippy --all-targets -- -D warnings` | clean |
| `cargo clippy --all-targets --features capture -- -D warnings` | clean |
| `cargo test --features capture --lib` | **290 passed, 0 failed**, 3 ignored |
| `npx tsc --noEmit` | clean |
| `npm run build` | clean (254 kB JS, 8 kB CSS) |

**Still to validate on hardware:**

- `cargo run --features capture --example capture_session -- --seconds 5`
  (needs an interactive desktop; a headless host must fail fast with
  "screen capture unavailable").
- Frame pacing and file size on a real 1080p / 4K screen.
- Pointer-ring legibility on light and dark UIs.

**Build note:** M2 has landed. Adding `capture` to the complete-feature union in
`build-nvoos-dictate.yml` remains the last one-word change; it is deliberately
not included here because that workflow file already carries unrelated
uncommitted edits in this worktree. Until it is added, the leg is
clippy-clean but unexercised by CI.

---

## 10. Open questions

1. **Naming** — "Capture Studio" vs "Recorder" vs "Studio". The module is
   `capture`; the UI label is undecided.
2. **Where sessions live** — `{videos_dir}/nvoos-capture/<name>` next to the
   assembled MP4, or a dedicated captures directory?
3. **Does the indicator need a tray icon** so a recording is visible when the
   window is behind the recorder?
4. **Should M5 write captions into the session folder** (so one command
   produces MP4 + SRT), or keep transcription in the app's history?
