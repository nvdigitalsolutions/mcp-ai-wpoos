---
type: Skill
name: mcp-ai-wpoos-dictation-app
description: "Operational guide for the NV oOS Cognition desktop app (Tauri v2 + Rust, examples/nvoos-dictate): local-first engines (parakeet/whisper/fastconformer/moonshine/silero-vad), Stage-2 polish providers (openai_compat/nvoos, LM Studio, Ollama, Unsloth), camera detection + VLM relabeling, screen and document OCR (pdfium-render, DeepSeek-OCR), the CDP browser agent, and the test/clippy gates. Use when building/debugging the dictation app, adding an engine, provider, vision/OCR feature, or the browser agent."
license: Proprietary. See examples/nvoos-dictate/LICENSE.txt
metadata:
  app: nvoos-dictate
  app-version: "0.5.0"
  proposal: "067"
  pr: "7043"
  last-updated: "2026-12-02"
---
# NV oOS Cognition App — Build, Engines, and Verification Guide

Operational guide for `examples/nvoos-dictate` (Proposal 067, PR #7011):
a local-first push-to-talk dictation + meeting transcription desktop app
with the NV oOS plugin as the optional AI-enrichment backend. The product
brand is **NV oOS Cognition** (v0.3.0 rebrand); technical identifiers stay
`nvoos-dictate` (crate, binary, updater tags, data dirs) — see Proposal 103.

## When to use this skill

- Building/running the app on Windows, or debugging a boot failure
- Adding or swapping an STT engine, a model catalog entry, or VAD behavior
- Changing the deterministic cleanup pipeline (golden fixtures are the backstop)
- Wiring the Embedded addon remote-STT fallback or its auth
- Running the benchmark harness (`transcribe_file`) or the model downloader
- Opening the Complete Velocity console window, or changing its navigation guard / CSP
- Producing a "complete" hand-off exe (the full feature union, not just STT flags)
- Continuing P2 (loopback + PTT matrix), P4/P5 ports, or distribution
- Verifying the macOS port from CI or a remote Mac (boot smoke, interactive SSH session, VNC options)
- Building/debugging **screen OCR** (Proposal 100, features `snippet`/`snippet-onnx`)

## Layout

```
examples/nvoos-dictate/
├── src/                  # React webview (Settings/History/Meetings/Overlay/Snippet)
├── src-tauri/            # the Rust crate (manifest lives HERE, not at app root)
│   ├── src/{audio,stt,cleanup,nvoos,hotkey,paste,meetings,mcp,storage,snippet}
│   ├── tests/            # integration tests (must stay under src-tauri/tests!)
│   ├── examples/         # transcribe_file.rs + download_model.rs + snippet_ocr_probe.rs
│   └── capabilities/ + icons/
├── docs/decisions/       # ADRs 0001 (paste strategy), 0002 (MCP transport), 0003 (engines)
└── e2e/                  # Playwright (webview UI)
```

## Build & run on Windows/MSVC

- Prerequisites: Rust + MSVC (VS 2022), Node 20+, WebView2 runtime
  (Win11 ships it), tauri-cli via npm (`npm run tauri`) — no cargo install needed.
- **MSYS shells**: every cargo command needs
  `export PATH="/c/Users/rasta/.cargo/bin:$PATH"` first; tauri-cli also needs
  cargo on PATH (`npm run tauri` fails with "cargo metadata: program not found"
  otherwise).
- Dev: `npm run tauri dev` (vite :1420). Debug exe:
  `npm run tauri -- build --debug --no-bundle` → `src-tauri/target/debug/nvoos-dictate.exe`.
  **The debug exe must include the feature for the engine the settings
  configure** — the default build is mock+embedded only, and a whisper
  config on a default build boots to "engine 'whisper' is not compiled
  into this build". Build with the features you need:
  `npm run tauri -- build --debug --no-bundle --features whisper,parakeet,silero-vad`
  (whisper needs CMake + libclang on PATH — see below; whisper+parakeet
  co-link because the vendored whisper-rs-sys compiles whisper.cpp with
  the static CRT /MT, matching sherpa-onnx's prebuilt libs).
  **`whisper` + an `ort` feature, without `silero-vad`, does NOT link
  (LNK2038).**
  `ort-sys` links the ONNX Runtime **statically** by default (that is why
  `vision`/`moonshine`/`memory`/`snippet-onnx`/`gestures`, none of which
  set ort's `cuda` feature, bring a `/MD` static `onnxruntime.lib`). Those
  `/MD` objects collide with `whisper`'s `/MT` whisper.cpp at link time:
  `LNK2038: 'RuntimeLibrary': value 'MT_StaticRelease' doesn't match value
  'MD_DynamicRelease'`, then `LNK1169`. Verified 2026-12-21 on the
  reference PC: `--features whisper,vision` (also `whisper,moonshine`,
  `whisper,memory`, `whisper,snippet-onnx`) fail to link; so does
  `whisper,vision,camera,gestures`. **Having `silero-vad` in the set flips
  the link to succeed.** Empirically, `--features whisper,vision,silero-vad`
  and `whisper,moonshine,silero-vad` both link (verified 2026-12-21), while
  the same sets without `silero-vad` fail. (Mechanism: `silero-vad-rs`
  depends on `ort` with ort's `cuda` feature, which makes `ort-sys`'s
  `prefer_dynamic_linking()` return true — but the union exe still shows
  no `onnxruntime.dll` import, so do not rely on the *why*, only on the
  measured matrix.) This is why the complete union links — it carries
  `silero-vad` — but a
  hand-picked subset with `whisper` plus any ort feature and **without**
  `silero-vad` will not. **Complete builds work** because the union keeps
  `silero-vad`; **minimal clippy/check subsets** that pair `whisper` with an
  ort feature must include `silero-vad` (the complete build is the only
  documented gold path — do not drop `silero-vad` from it).
  **"Complete" build** (every opt-in surface) is the union of all
  feature-gated modules — engines + vision + agent + mcp + snippet OCR + document:
  `npm run tauri -- build --debug --no-bundle --features fastconformer,parakeet,whisper,silero-vad,camera,vision,gestures,agent,mcp,snippet,snippet-onnx,document,snippet-pdf,memory,capture`.
  That list lives in `scripts/feature-union.txt`; CI's `windows-bundle` job
  and `publish-nvoos-dictate.yml` both read it, so edit it once. Releases
  used to pass no `--features` at all — 0.4.0 shipped default-feature only.
  **Release packaging:** `ort` links ONNX Runtime **statically** — the
  `download-binaries` package is `onnxruntime.lib` on Windows (~290 MB) and
  `libonnxruntime.a` on both macOS slices, and the binary has no
  `onnxruntime.dll` import. `copy-dylibs` stages nothing for this feature
  set; only the CUDA packages ship a dylib. Do **not** add an
  `onnxruntime.dll` resources mapping: `tauri-build` validates
  `bundle.resources` at compile time, and a mapped file that only exists
  after cargo breaks plain `cargo clippy`/`test` with
  `ResourcePathNotFound`. pdfium is the exception — `pdfium-render` loads it
  at runtime, `fetch-pdfium.ps1` stages it, and the array form bundles the
  whole `resources/` directory. The publish job probes the built binary for
  `nvoos.capture.session/1` and fails before the release job if the union is
  missing.
  **Publish-workflow working directory:** that workflow has no
  `defaults.run.working-directory` (unlike `build-nvoos-dictate.yml`), so
  every repo-relative step must set `working-directory: examples/nvoos-dictate`
  itself. The `ort-sys` destination pre-create forgot it once and created
  `<repo>/src-tauri/target/release/...`, after which `ort-sys` panicked at
  build.rs:109 with `Os { code: 3, NotFound }` — the Windows leg failed while
  macOS passed.
  **Trap — a build that omits a feature silently boots with that surface
  "not compiled", not an error.** `vision` (YOLO detection/tracking + camera
  preview + VLM label-polish), `gestures` (hand-pose input, Proposal 153) and
  `agent` (browser control) are each
  `cfg!`-gated and report `available() == false` when absent, so a
  "working" exe can still be missing them — always specify the FULL union
  for a hand-off exe, and verify with the string probe below.
  `moonshine` is intentionally **excluded** from the complete list (it is a
  documented spike — the streaming loop is unimplemented and returns
  `Unsupported`; including it only adds an unusable engine to the dropdown).
  Quick engine-load check without the GUI: build with `mcp` too and run
  `target/debug/nvoos-dictate.exe --mcp < /dev/null` — headless mode loads
  the configured engine and prints whisper.cpp's model-load log on
  success, or "engine unavailable in headless mode: …" on failure.
  **Debug-exe size tracks the feature set — never read completeness from it.**
  Engines-only builds land near 56 MB; the FULL union is ~100 MB (99.8 MB
  measured with debuginfo). `--debug --no-bundle` skips the installer/MSI +
  WebView2 bootstrap (the app runs on the system WebView2 Win11 ships), and
  the engine *weights* (whisper ~142 MB, parakeet ~600 MB, fastconformer
  ~162 MB) are downloaded at runtime into `%APPDATA%/nvoos-dictate/models/`,
  never compiled in. To **prove** a build has everything, scan the PE for
  feature strings (MSYS `strings` is usually missing; write a `.ps1` file and
  use `[System.IO.File]::ReadAllBytes` + a regex count — plain `powershell
  -Command` with `$var` gets mangled by MSYS, so always `-File x.ps1`).
  A one-liner usually suffices:
  `grep -a -o fastconformer nvoos-dictate.exe | wc -l`. The presence of
  `fastconformer`/`parakeet`/`whisper`/`sherpa-onnx` means the engines are
  linked; `Assistant` means the SPA tab shipped; `hand-landmark`,
  `gesture://` and `ask_camera` mean the gesture surface shipped. **This only proves linkage,
  not that the surface renders** — for that use the WebView2 CDP check under
  *Verification harnesses*.
  **Release trap:** the `nvoos-agent` marker (a thread-name literal) is
  DCE'd by release optimizations — the script also matches the agent
  controller's spawn-error string (`could not spawn agent worker`), which
  survives both profiles.
  **Probe only string literals.** Rust *type* names (`GestureController`,
  `HandLandmarks`) are not in the binary — they live in debug info / panic
  formatting — so they grep to 0 even in a fully-featured build. Probe the
  literals the cfg'd code actually contains: `hand-landmark` (model id),
  `gesture://` (event names), `start_gestures`/`ask_camera` (IPC names), or a
  catalogue label such as `Open palm`. Verified on the complete-union debug
  build 2026-11-21: `hand-landmark` 16, `gesture://` 3, `ask_camera` 1,
  `Open palm` 1, `deictic` 6.
  **Trap:** a plain `cargo build`/`cargo run` (debug profile) compiles with
  `devUrl` (`http://localhost:1420`) baked in, so the webview loads the
  Vite dev server at runtime and shows `ERR_CONNECTION_REFUSED` in the app
  body when nothing is serving there — and it silently OVERWRITES
  `target/debug/nvoos-dictate.exe`. Only `tauri build --debug --no-bundle`
  (or `npm run tauri dev` with vite running) produces a usable GUI exe;
  after any plain-cargo headless check, rebuild via tauri before handing
  the exe back.
- **Release build + installer bundles** (the other common "complete" ask):
  `npm run tauri -- build --features <union>` (drop `--debug --no-bundle`)
  → release exe ~55 MB + `target/release/bundle/` **NSIS setup ~13 MiB** +
  **MSI ~163 MiB** (the MSI embeds the WebView2 bootstrap; WiX + NSIS are
  downloaded automatically by the tauri CLI). Same CMake/LIBCLANG_PATH env
  as debug. **Trap — first full release build can exceed 60 min** (the
  tool-timeout hit at 851/853 crates once); the resume is incremental
  (~9 min). Release RTF stays fast (whisper base.en 0.32, parakeet 0.19)
  — proof the `force-debug` wiring survives release profiles. Bundles are
  unsigned dev artifacts (`pubkey: ""`).
- `generate_context!` embeds the frontend `dist` at compile time — run
  `npm run build` before **any** cargo step in CI, and in a fresh worktree
  copy it in (`cp -r <main-tree>/dist ./dist`): even `cargo test --lib` fails
  without it, because the macro expands inside `lib.rs`. A new worktree also
  has a cold `target/`, so budget a full dependency rebuild (~6 min for
  `cargo test --lib` on default features) — validate in the main tree when
  the change allows it.
- **Windows CI: ort-sys rc.9 breaks on rustc 1.100's build-dir layout
  (2026-11-13).** Any build touching `vision` / `silero-vad` / `snippet-onnx`
  / `memory` runs ort-sys's `copy_libraries`, which derives its destinations
  from `OUT_DIR.ancestors().nth(3)` and then symlinks the ONNX Runtime DLLs
  into that dir plus its `examples/` and `deps/` children.

  1.99 put `OUT_DIR` at `target/debug/build/<pkg>-<hash>/out`, so `nth(3)` was
  `target/debug`. **1.100 moved it to `build/<pkg>/<hash>/out`**, so `nth(3)`
  is now `target/debug/build`. The first symlink still succeeds (that is why
  its `rerun-if-changed` lines print), but `build/examples` and `build/deps`
  have never been created, so `symlink_file` fails there and the crate's
  fallback — an unwrapped `fs::copy` at `build.rs:109` — panics with
  `Os { code: 3, NotFound }` (`ERROR_PATH_NOT_FOUND`) before linking.

  It never reproduces on a 1.99 toolchain, or locally where the dirs already
  exist. Fix: pre-create `target/debug/{examples,deps}` **and**
  `target/debug/build/{examples,deps}` in a workflow step, then stage
  `onnxruntime*.dll` from `target/debug/build/` next to the exe so the binary
  can still load ORT (the `windows-bundle` job in
  `build-nvoos-dictate.yml` does both).
- Boot smoke test: `cmd //c start "" <exe>` → `tasklist //FI "IMAGENAME eq
  nvoos-dictate.exe"` after ~10 s (process alive = boot OK); kill with
  `taskkill //IM nvoos-dictate.exe //F`. A running app locks the exe — kill
  it before `cargo build`/`test` or you get "failed to remove file" errors.
- **MSYS quoting traps:** `%APPDATA%`/`$_`/`$VAR` inside `cmd`/`powershell
  -Command` get mangled by the MSYS shell — write PowerShell to a `.ps1`
  file and run `powershell -NoProfile -ExecutionPolicy Bypass -File x.ps1`
  instead; paths like `C:\Users\…` stay literal. `cmdkey //list | findstr
  nvoos` (double slashes) shows what actually landed in Windows Credential
  Manager — the ground truth for "did the credential stick".

## Critical config rule: `plugins.updater` block

`tauri.conf.json` MUST contain a `plugins.updater` block (endpoints +
pubkey). Without it the app panics at boot:

```
error while running NV oOS Cognition: PluginInitialization("updater",
"Error deserializing 'plugins.updater' within your Tauri configuration:
invalid type: null, expected struct Config")
```

The endpoint uses the runtime placeholder `{{current_version}}` matching the
`nvoos-dictate-v*` tag convention; `pubkey: ""` = unsigned dev builds.

## Gate matrix (all verified green on the reference PC)

```bash
cd src-tauri
cargo fmt --check
cargo clippy --all-targets -- -D warnings                          # default
cargo clippy --all-targets --features mcp -- -D warnings
cargo clippy --all-targets --features camera -- -D warnings
cargo clippy --all-targets --features vision -- -D warnings
cargo clippy --all-targets --features gestures -- -D warnings
cargo clippy --all-targets --features gestures,vision -- -D warnings  # both share ort + the camera ring
cargo test            # default (mock/embedded)
cargo test --features vision   # 275 lib
cargo test --features gestures # 267 lib
cargo test --features gestures,vision --lib  # 275 lib (same set: vision already implies camera)
cargo test --features mcp       # 263 lib
cargo test --features document        # 297 lib
cargo test --features snippet-pdf     # 297 lib (implies `document` — see the trap below)
cargo test --features parakeet        # 266 lib (needs no toolchain; sherpa ships prebuilt)
cargo test --features fastconformer   # 266 lib
cargo test --features snippet   # 268 lib
cargo test --features snippet-onnx  # 273 lib
# Measured 2026-11-21 after the feature-graph fixes. Lib counts: default/mock/
# memory/mcp/moonshine/silero-vad 263 · agent 265 · camera/gestures 267 ·
# snippet 268 · snippet-onnx 273 · vision/gestures+vision 275 ·
# document/snippet-pdf 297 · parakeet/fastconformer 266 · capture 291
# (2026-12-02). All targets for the
# default set: 305 (the integration suites add history, cleanup golden, memory,
# nvoos validation; `document_text` only under `document`).

# Per-feature sweep — every opt-in surface on its own. The union hides
# feature-implication breaks; this does not. Mirrors the `feature-matrix`
# CI job (engines are the separate advisory `engine-matrix` job).
for f in "" mock snippet document snippet-pdf snippet-onnx camera vision gestures \
         gestures,vision moonshine silero-vad memory mcp agent capture; do
  printf "clippy[%s] " "$f"
  cargo clippy --all-targets ${f:+--features $f} -- -D warnings >/dev/null 2>&1 \
    && echo OK || echo FAIL
done

# Pairs that share a feature-gated dependency (`--each-feature` cannot see these).
for f in gestures,vision camera,vision document,snippet-pdf snippet,snippet-onnx; do
  printf "pair[%s] " "$f"
  cargo clippy --all-targets --features "$f" -- -D warnings >/dev/null 2>&1 \
    && echo OK || echo FAIL
done

# The engine legs need a native toolchain (see the whisper section):
#   for f in whisper parakeet fastconformer; do cargo clippy --all-targets --features "$f" -- -D warnings; done

# The same sweep as tests (what CI runs). `--lib` keeps it to one binary per
# run. The whole suite, `hotkey::win_hook` included — that module is
# deterministic now that `ptt_pressed_alone` takes an injectable key table.
cargo hack test --each-feature --lib --keep-going \
  --exclude-features whisper,parakeet,fastconformer
```

**Two traps that only bite on `--all-targets` / `fmt`** (hit on Proposal 215):
`cargo clippy --lib` alone can pass while `cargo clippy --all-targets
-- -D warnings` fails on a `clippy::derivable_impls` lint — a hand-written
`impl Default` for a settings struct (`ProviderEntry`) is flagged; replace it
with `#[derive(Default)]`. And `cargo fmt --check` is a separate CI job: an
edit that looks fine still fails the `Format check` step if tabs or
indentation slipped in. Always run the full `--all-targets` clippy and
`cargo fmt --check` before pushing, not just `cargo test --lib`.

Native feature compile checks: `parakeet`, `whisper`, `moonshine`,
`silero-vad`, and the combined `--features parakeet,silero-vad,moonshine`.
**whisper needs extra env** (below). CI (`build-nvoos-dictate.yml`) runs
fmt/clippy/test default + `mcp` on windows/ubuntu/macos, plus the
`feature-matrix` job (below), plus two macOS runtime gates: a headless
`--mcp` engine-load probe (rmcp's exit-1 "connection closed" on stdin EOF
is expected teardown — fail only on "engine unavailable") and a
`boot-smoke` job (real debug `.app`, 30 s boot-residency gate, `.app` zip +
boot-log artifacts). The native engines are local gates.

**The `feature-matrix` CI job** runs `cargo hack clippy --each-feature
--all-targets --keep-going --exclude-features whisper,parakeet,fastconformer
-- -D warnings` on `windows-latest` (cargo-hack auto-detects new features —
there is no list to maintain), then clippy over the feature *pairs* that share
a dependency (`gestures,vision` `camera,vision` `document,snippet-pdf`
`snippet,snippet-onnx`), and then the same sweep as **tests** (`--lib`).
`--each-feature` also runs each feature with
`--no-default-features`, so a feature must be self-sufficient. Engines are
excluded here (CMake/libclang for whisper, the sherpa-onnx prebuilt for
parakeet/fastconformer) and covered by the advisory job below;
`windows-bundle` still links them all in the complete union.

**ort-sys download caching (2026-12-02).** `ort-sys` fetches its pinned ONNX
Runtime bundle into a per-user `dfbin/` cache that lives **outside** `target/`,
so `Swatinem/rust-cache` never restores it. The crate's download has a hard
1800 s timeout and no retry, so one stalled connection on a cold cache fails the
job — it took down the `gestures` and `memory` matrix legs. The workflow now
caches `~/.cache/dfbin` / `~/Library/Caches/dfbin` / `~/AppData/Local/dfbin`
keyed on `Cargo.lock`, and warms the bundle with `cargo check --features
gestures` twice (30 s apart) before clippy; a restored older `<bundle-hash>`
directory is harmless. `windows-bundle` and the publish workflow carry the same
pair.

**The `engine-matrix` CI job (advisory).** On `ubuntu-latest` with
`cmake libclang-dev clang` installed, it clippy-checks `whisper`, `parakeet`,
`fastconformer`, and then all three together — each in its own `::group::`, with
a hand-rolled keep-going so one broken engine does not hide the others.
`continue-on-error: true` is deliberate: the leg is Linux-only and depends on
native toolchain provisioning we do not control, so it reports without
vetoing a merge. `windows-bundle` stays the authoritative build for these
engines. **It earned its keep immediately** — see the `fastconformer` row below.

**Why `--lib` for the test matrix.** `cargo hack test` without `--lib` links
every integration test and example for each of the 15 feature sets; that
exhausted link-time resources on the reference PC ("required to be available
in rlib format" after ~26 min, target dir 53 GB). One lib binary per run
stays cheap and deterministic (~55 s warm).

**`hotkey::win_hook` — diagnosed and fixed (2026-11-21).** It used to fail
intermittently: the same three tests, always as a *group*, roughly 1 in 90
full runs, only on a busy machine. Root cause: `ptt_pressed_alone()` called
the **live** `GetKeyboardState`, so a synthetic PTT press passed through
whenever *any* other non-modifier key happened to be down — including
left-Alt, which is deliberately not an allowed modifier (Alt+F4 / Alt+Tab
must keep working). The assertion failed at `down.0 == 1`, then the panic
poisoned `TEST_LOCK` and the next two tests died on `PoisonError` — which is
why it always looked like three failures. (The old test's own comment admitted
the gap: "simulate the combo … is not possible here".)

Fix: the decision is now the pure `alone_from_state(&[u8; 256], ptt)`, and a
`#[cfg(test)] TEST_KEY_STATE` override pins the key table; the live table is
only read when no override is installed. The module also gained the coverage
it previously could not express: shift/ctrl tolerated, left-Alt rejected, the
PTT key excluded from the check, and a real Alt-combo pass-through case.
200 consecutive full-suite runs are clean, and the module now runs in the
feature matrix instead of being skipped.

**Do not** "fix" a hook-test failure by loosening the swallow-pair assertion
— that contract is the stuck-Alt guard.

**Engine features can be validated locally on Windows.** `whisper` needs CMake
+ libclang, and you do not have to install either: Visual Studio 2022 ships a
CMake, and its `bin` is just not on `PATH`. Prepend
`/c/Program Files/Microsoft Visual Studio/2022/Community/Common7/IDE/CommonExtensions/Microsoft/CMake/CMake/bin`
and set `LIBCLANG_PATH='C:/Program Files/LLVM/bin'`, then
`cargo clippy --all-targets --features whisper` works (first run ~3 min: it
compiles whisper.cpp). `parakeet`/`fastconformer` need no extra toolchain —
sherpa-onnx-sys fetches its own prebuilt.

PDFium is fetched (pinned, sha256-verified, cached) so `document` and
`snippet-pdf` lib tests can run; `tests/document_text.rs` then runs against
real PDFs in the `Document integration tests` step. It binds through
`pdf::bind_from_manifest_resources()` (`CARGO_MANIFEST_DIR/resources`) — do
not rely on the dll being beside the test exe, because newer Cargo layouts
move it (see the document section).

**Trap — a wrong feature implication is invisible in the union.** The
complete-build union always enables everything at once, so `feature A`
quietly relying on something only `feature B` brings in compiles fine there,
while a user building `--features A` gets a hard error. Three live instances
were found and fixed on 2026-11-21:

| Feature | Was | Why it broke | Fix |
|---|---|---|---|
| `snippet-pdf` | `["snippet", "dep:lopdf"]` | `document/export_pdf.rs` re-rasterizes pages through the `document`-gated `document::pdf` | `["document", "dep:lopdf"]` |
| `silero-vad` | `error.rs` gated its `From<ort::Error>` impl on this feature, but the feature only enabled `dep:ort-sys` | `ort::Error` unresolved (`audio/vad.rs` already maps that error by hand, so nothing needs the impl) | dropped `silero-vad` from the `error.rs` cfg |
| `silero-vad` (tests) | `threshold_adapts_to_noise_floor` asserted the energy VAD adapts its gate | `adaptive_threshold` short-circuits under Silero by design, so `adapted > floor` can never hold | gated the energy test on `not(silero-vad)`, added a Silero counterpart |
| `fastconformer` | the sherpa installer is gated `any(parakeet, fastconformer)` but `replace_dir`/`replace_dir_backoff` were `parakeet`-only | `--features fastconformer` alone: `cannot find function replace_dir` — the union with `parakeet` hid it | widened both helpers (and the three shared-installer tests) to `any(parakeet, fastconformer)` |

The second one is the subtler shape: **`dep:ort-sys` without `dep:ort`**.
`ort-sys` only provides the FFI build; `+ort` (the safe wrapper our code
`use`s) is a separate optional dep. Any `#[cfg(feature = ...)]` block that
mentions `ort::` must be gated on a feature that enables `dep:ort`
(`vision`, `gestures`, `moonshine`, `snippet-onnx`, `memory`).

When you add or change a feature, run the per-feature sweep below (~5 min)
before pushing — the CI job will run it anyway. `cargo binstall cargo-hack`
or a prebuilt release tarball is enough; no need to add it to the build.

## Verifying the macOS port from a non-Mac machine

The GitHub macOS runner is the remote Mac. The full remote loop:

- **Every push:** `boot-smoke` in `build-nvoos-dictate.yml` builds the
  debug **universal** `.app` (`--target universal-apple-darwin` — Rust
  lipo's the binary; `build:helper` with `NVOOS_HELPER_ARCH=universal`
  builds both Swift slices in isolated scratch dirs, lipo's them over the
  `-universal-apple-darwin` externalBin stub, and self-checks with
  `lipo -info`) — production frontend + sidecar — boots **both slices**
  (native arm64, then the Intel slice via `arch -x86_64` under Rosetta 2,
  with a defensive `softwareupdate --install-rosetta` step and a teardown
  wait so the single-instance guard doesn't redirect the second boot),
  enforces 30 s boot residency per slice, hard-verifies the bundle is
  universal (`lipo -info` on the main binary AND the sidecar), and uploads
  the app zipped as artifact `nvoos-dictate-macos-app` (7 days) + boot
  evidence. **One download serves Apple Silicon AND Intel Macs** (macOS
  13+, incl. Sequoia 15.x) — an arm64-only app fails on Intel with "this
  application is not supported on this Mac". Release DMGs are a single
  universal DMG via publish-nvoos-dictate.yml; targeted builds land under
  `src-tauri/target/<triple>/debug/bundle/macos/`
  (`universal-apple-darwin` for universal), not `target/debug/`.
- **Interactive:** run the `NV oOS Cognition — macOS interactive session`
  workflow (`workflow_dispatch`) — builds the bundle, runs
  `scripts/macos-matrix-remote.sh` (the automatable subset of
  `docs/ptt-matrix-macos.md`: bundle surface, sidecar `--check`, boot
  residency, screenshots), uploads evidence, then holds the runner for
  SSH via tmate (up to 360 min, `limit-access-to-actor`).
- **Human matrix (TCC grants):** mic / Screen Recording / Accessibility
  clicks need a person at the GUI — GitHub-hosted runners have no VNC.
  Namespace runners support VNC into macOS (swap `runs-on` to a
  Namespace profile), or use a physical/rented Mac with
  `scripts/macos-matrix-remote.sh`.
- **Signed + notarized DMG:** Apple Developer provisioning needs **no
  Mac** — openssl CSR → Developer ID Application cert at
  developer.apple.com → p12 (base64) → repo secrets (`APPLE_CERTIFICATE`,
  `APPLE_CERTIFICATE_PASSWORD`, `APPLE_SIGNING_IDENTITY`, `APPLE_ID`,
  `APPLE_PASSWORD`, `APPLE_TEAM_ID`) → tag `nvoos-dictate-v*`
  (`publish-nvoos-dictate.yml`).
- **Release pipeline (v1.2.15 hardening, PRs #7351/#7353/#7354/#7356):** the
  workflow carries `permissions: contents: write`; bundles build with the
  **tauri CLI directly** (`npm run tauri -- build <args>`) and the release
  job cuts the draft release with `softprops/action-gh-release@v2` —
  tauri-action's octokit path fails with `Resource not accessible by
  integration` even with write permissions. The macOS leg exports
  `APPLE_*` to `$GITHUB_ENV` **only when the signing secrets actually
  exist** — GitHub substitutes missing secrets as empty strings and the
  tauri CLI treats set-but-empty vars as "signing configured" (empty
  keychain import failure); without them the build runs ad-hoc.
  **Tag-triggered runs evaluate the workflow file from the tag's commit** —
  after a workflow fix, move the tag to the new tip and re-push to re-run.
  The `windows-bundle` job builds the complete feature-union debug exe
  (CMake + LLVM via Chocolatey, `LIBCLANG_PATH`) with a 30 s
  boot-residency gate and uploads `nvoos-dictate-windows-exe`; both app
  artifacts retain 90 days.
- **Mirror release (v0.4.0, PR #7606):** `publish-nvoos-dictate.yml`
  creates a **draft** release, and a read-only mirror token cannot
  download drafts — so `mirror-nvoos-cognition-release.yml` is
  dispatch-only. Publish the monorepo draft first, then dispatch it with
  `tag: nvoos-dictate-vX.Y.Z` (dispatch from `alpha-working`; the
  self-referential push trigger registers the workflow before it reaches
  `main`). It reuses `mirror-release.yml` with
  `version_file: package.json` (JSON format) and copies `*.exe`, `*.msi`,
  `*.dmg`, `latest.json`, `*.sig` into
  `nvdigitalsolutions/nvoos-cognition` with `--clobber` (idempotent).
  Secret: `NVOOS_COGNITION_REPO_TOKEN`. `latest.json` and
  `tauri.conf.json` still point at the monorepo feed — mirroring the
  installers does **not** move the updater channel.
- **Version bump files (all five move together):** `package.json`,
  `package-lock.json` (root + `packages[""]`), `src-tauri/tauri.conf.json`,
  `src-tauri/Cargo.toml` and this crate's entry in `src-tauri/Cargo.lock`.
  `package-lock.json` drifted at 0.2.0 through the 0.3.0 bump — check it
  explicitly. Tag from the commit that carries the bump; tag-triggered
  runs evaluate the workflow file from the tag's commit.

Remote-Mac landscape (2026-10): **Cirrus CI shut down 2026-06-01**
(Cirrus Labs joined OpenAI) — do not recommend it. Docker/QEMU macOS
(`dockurr/macos`, `docker-osx`) needs a Linux KVM host and violates
Apple's EULA (DMCA takedown 2024) — not a path from Windows.

Platform pitfalls that already cost CI runs:

- **Tauri v2 keeps the Cargo binary name as the bundle executable** —
  `Contents/MacOS/nvoos-dictate`, NOT productName
  (`Contents/MacOS/NV oOS Cognition` does not exist). Discover it with
  `find "$APP/Contents/MacOS" -maxdepth 1 -type f -perm -u+x ! -name
  '*helper*' -print -quit` or read `CFBundleExecutable`.
- **`screencapture -x` produces no image on GitHub macOS runners** —
  treat it as best-effort evidence, never a hard gate (boot residency is
  the gate).

## Engine track (ADR 0003: local-first, embedded as fallback)

Ordering: mock → parakeet → fastconformer → whisper → moonshine → embedded.
The factory is `stt::create_engine(&EngineConfig, &EngineResources)` —
`EngineResources` carries `models_dir` plus nvoos secrets (`nvoos_site_url`,
`nvoos_credential`, `wp_username`, `wp_app_password`) so the `embedded`
engine can build auth without touching the keychain itself. Call sites:
`state.rs ensure_engine` (fetches secrets), `main.rs` headless +
`examples/*` use `EngineResources::local_only`.

### parakeet (sherpa-onnx, feature `parakeet`) — API VERIFIED 1.13.8

Use the crate's own doc example shape (the old stub had drift everywhere):

```rust
let mut config = OfflineRecognizerConfig::default();
config.model_config.transducer = OfflineTransducerModelConfig {
    encoder: Some(".../encoder.int8.onnx".into()),
    decoder: Some(".../decoder.int8.onnx".into()),
    joiner:  Some(".../joiner.int8.onnx".into()),
};
config.model_config.tokens     = Some(".../tokens.txt".into());
config.model_config.model_type = Some("nemo_transducer".into());
config.model_config.num_threads = n as i32;
config.model_config.provider   = Some("cpu".into());
config.decoding_method         = Some("greedy_search".into());
let recognizer = OfflineRecognizer::create(&config).ok_or(...)?;  // -> Option
let stream = recognizer.create_stream();               // infallible
stream.accept_waveform(sample_rate as i32, samples);   // &self, infallible
recognizer.decode(&stream);                            // infallible
stream.get_result().map(|r| r.text)                    // -> Option
```

Model archive: `sherpa-onnx-nemo-parakeet-tdt-0.6b-v2-int8.tar.bz2` extracts
a top-level dir named after the model id — **unpack into `models_dir` (the
parent)**, not `models_dir/{id}`. Files: `encoder.int8.onnx`,
`decoder.int8.onnx`, `joiner.int8.onnx`, `tokens.txt` (v2 int8 = feature_dim
80 default; v3 uses 128). TDT limit ≈ 4–5 min → meetings must be chunked
(`meetings/chunker.rs`).

### fastconformer (sherpa-onnx, feature `fastconformer`) — API VERIFIED 1.13.8

NeMo FastConformer-CTC runs through the SAME `OfflineRecognizer` as parakeet,
but via the `nemo_ctc` config slot instead of `transducer`. The key API shapes:

```rust
let mut config = OfflineRecognizerConfig::default();
config.model_config.nemo_ctc = OfflineNemoEncDecCtcModelConfig {
    model: Some(".../model.int8.onnx".into()),   // the ONLY nemo_ctc field
};
config.model_config.tokens     = Some(".../tokens.txt".into());
config.model_config.model_type = Some("nemo_ctc".into());      // NOT nemo_transducer
config.model_config.num_threads = n as i32;
config.model_config.provider   = Some("cpu".into());
config.decoding_method         = Some("greedy_search".into());
// then the identical create_stream -> accept_waveform -> decode -> get_result flow.
```

Important API facts (verified against docs.rs sherpa-onnx 1.13.8):
- `OfflineModelConfig` has a `nemo_ctc: OfflineNemoEncDecCtcModelConfig` field
  whose only member is `model: Option<String>` — there is **no** separate
  encoder/decoder/joiner for CTC, just one ONNX file.
- `model_type = "nemo_ctc"`; `tokens`/`num_threads`/`provider` live on the
  PARENT `OfflineModelConfig`, not on the `nemo_ctc` sub-struct.

The official sherpa-onnx download for this family is **
`sherpa-onnx-nemo-ctc-en-conformer-large.tar.bz2`** (NGC's
`stt_en_conformer_ctc_large` — *not* the hyphenated
`stt-en-fastconformer-ctc-large` name; the NGC model IS a fastconformer
architecture). Archive contains `model.int8.onnx` (162 MB) + `tokens.txt` +
`test_wavs/`; unpack into `models_dir` (the parent) like parakeet. Registry
id is `sherpa-onnx-nemo-ctc-en-conformer-large`.

**Registry `is_installed()` is engine-aware:** the CTC archive uses
`model.int8.onnx` + `tokens.txt`, NOT the transducer
`encoder/decoder/joiner` trio — `model_registry.rs::is_installed` branches on
`spec.engine == "fastconformer"` for the CTC layout. When adding any archive
engine with a differing file layout, extend that match arm.

**Archive extraction is NOT parakeet-only anymore.** `extract_tar_bz2` /
`install_archive` / `make_writable_recursive` were gated `#[cfg(feature =
"parakeet")]` but are now `#[cfg(any(feature = "parakeet", feature =
"fastconformer"))]` (and the `download` inline block mirrors it). Any new
archive-based engine must be added to that `any(...)` list or its download
will hit the "archive models require the … feature" error.

### whisper (whisper-rs 0.16, feature `whisper`) — API VERIFIED

- `full_n_segments() -> c_int` (NOT a Result); segments via
  `state.get_segment(i) -> Option<WhisperSegment>` +
  `seg.to_str() -> Result<&str>` (the old `full_get_segment_text` is gone).
- **MSVC Release-config trap (the "portable exe takes forever" bug):** with
  the VS generator, whisper.cpp's `Release` CMake configuration maps to an
  unoptimized vcxproj (empty `<Optimization>` → /Od) — base.en decodes at
  RTF ~5 instead of ~0.3, so dictation "hangs" for tens of seconds while
  parakeet stays fast. The app therefore wires
  `whisper = ["dep:whisper-rs", "whisper-rs-sys/force-debug"]` — a direct
  optional `whisper-rs-sys` dep (unified with the `[patch.crates-io]`
  entry) forwards the vendor's `force-debug` feature, which compiles
  whisper.cpp with the RelWithDebInfo profile (verified fast on MSVC) even
  in release builds. Do not remove that wiring; verify speed with
  `cargo run --release --features whisper --example transcribe_file --
  <wav> --engine whisper --model base.en` (expect RTF < 1).
- Windows build prerequisites: **CMake on PATH** (VS-bundled CMake at
  `C:\Program Files\Microsoft Visual Studio\2022\Community\Common7\IDE\CommonExtensions\Microsoft\CMake\CMake\bin`
  works) + **libclang** (`winget install LLVM.LLVM` → set
  `LIBCLANG_PATH=/c/Program Files/LLVM/bin`).
- `WHISPER_DONT_GENERATE_BINDINGS=1` is **Linux-only** — the checked-in
  bindings are glibc-specific and fail to compile on MSVC (`_IO_FILE` size
  errors). Always use real bindgen on Windows.
- The vendored `vendor/whisper-rs-sys/whisper.cpp/` tree is **trimmed** (no
  `bindings/`); its `CMakeLists.txt` has the upstream
  `configure_file(bindings/javascript/package-tmpl.json …)` line REMOVED.
  Never restore that line without restoring `bindings/javascript/` too — a
  fresh build dir (new feature-set hash, CI clean checkout, or after
  `cargo clean`) re-copies the trimmed tree into OUT_DIR and CMake configure
  fails. A stale pre-trim OUT_DIR masks the bug locally, which is why this
  only surfaces on fresh builds. If whisper-rs-sys CMake errors appear,
  `rm -rf target/{debug,release}/build/whisper-rs-sys-*` and rebuild.

### ort / moonshine / silero-vad (features `moonshine`, `silero-vad`)

- **ort pin**: `ort = "=2.0.0-rc.9"` + `ort-sys = "=2.0.0-rc.9"` (direct).
  Without the ort-sys pin, the caret range drifts to rc.13 whose bindings
  break the rc.9 high-level API (233 errors), and rc.13's `download-binaries`
  build script demands a TLS feature rc.9 doesn't expose. Add `dep:ort-sys`
  to both `moonshine` and `silero-vad` features.
- Moonshine engine is a documented spike (`Unsupported` error) — the
  streaming ONNX loop is intentionally unimplemented.
- **silero-vad-rs 0.1.2 real API**: `SileroVAD::new(path)` +
  `model.process_chunk(&arr.view(), 16000) -> Result<Array1<f32>>` with
  exactly **512-sample chunks @ 16 kHz** (32 ms). The adapter in
  `audio/vad.rs` buffers partial input and mirrors the EnergyVad hangover
  semantics. Model: `silero_vad.onnx` from sherpa-onnx releases, catalogued
  as engine `vad` (UI shows `vad` entries alongside the selected engine).

### embedded (remote fallback, always compiled — no feature flag)

**Settings → NV oOS "Test connection" contract:** `GET
{site}/wp-json/mcp-ai/v1/assistants` with `Authorization: Bearer
<credential>` — 200/201 = "connected; credential accepted", 401/403 =
"site reached, credential rejected", anything else = transport/status
error surfaced verbatim. The credential must be issued on the site first
(`wp mcp-ai assistant create …` + `wp mcp-ai credential issue <id>
--porcelain`, or the admin UI) — a stored-but-invalid credential shows
401, a missing one errors before any network call (`nvoos_client()`
requires both site URL and keychain credential).

**Windows credential storage (the "I stored it but it did not stick" bug):**
the app does NOT use the `keyring` crate on Windows — keyring 3.6.3 hard-
codes `CRED_PERSIST_ENTERPRISE`, which from an unelevated app writes
"successfully" into a namespace the app cannot read back (nothing appears
in `cmdkey /list` either). `storage/win_cred.rs`
(`WindowsCredentialStore`) calls `CredReadW`/`CredWriteW`/`CredDeleteW`
directly with `CRED_PERSIST_LOCAL_MACHINE` (machine-local, survives
reboots, visible in Credential Manager — the persistence git credential
manager uses), keeping keyring's `{user}.{service}` target convention and
UTF-16LE blob format for compatibility. keyring remains the backend on
macOS/Linux. Every IPC secret write (`persist_secret_verified`) verifies
the read-back before reporting success. Diagnostics: `cargo run --example
keychain_probe` (set/read-back/delete); visibility check while held:
`cmdkey /list | findstr nvoos`.

Contract: `POST {site}/wp-json/mcp-ai/v1/embedded/transcribe` with
`{"audio": "<base64 16-bit PCM WAV>", "language": "en"}`; server limit
10 MB, 30 req/min, 60 s timeout (Embedded addon → Gemma 4 audio endpoint).
Auth: **WP application password → Basic** (satisfies the route's
`is_user_logged_in()`; stored in keychain via `set_wp_app_password` IPC);
assistant credential → Bearer requires the addon `permission_callback`
tweak (follow-up PR). WAV encoder: `audio/wav.rs::encode_f32_to_wav`.
Contract tests in `stt/embedded.rs` (endpoint/body/parse/auth) — no network.

## Model registry conventions

`stt/model_registry.rs`: pinned `ModelSpec` catalogue (`engine`, `id`, url,
optional sha256, `archive`, `file_name` override for non-`.bin` files).
Rules: streaming SHA-256 (never read models into memory), atomic rename,
measured-hash logging when unpinned, tar.bz2 extraction behind the
`parakeet` feature. Downloads live in
`%APPDATA%/nvoos-dictate/models/` (GUI: Settings → Engine & Models).

Two guardrails added after the "parakeet model 'base.en' not found" wedge:

- **`validate_pairing(engine, model)`** rejects catalogue-known cross-engine
  pairings (a whisper id under parakeet) BEFORE settings are persisted —
  called from `state::update_settings` and `create_engine`. Engines without
  catalogue entries (mock/embedded) and unknown ids always pass: the shipped
  default settings store the parakeet id under the `mock` engine and MUST
  keep saving. The Settings UI model field is a dropdown filtered by engine,
  so a mismatch cannot be typed anymore; custom ids still work via
  config.json.
- **`download(spec, dir, force, progress)`** — `force` restarts from zero
  instead of resuming the `.download` partial (resume can never repair a
  corrupt file). The Settings UI shows a **Re-download** button on installed
  models. `download_model` IPC re-runs `ensure_engine` after install so the
  fresh model is usable without an app restart.

Re-download hardening: archive installs extract into a `.staging` dir and
atomically swap into place via `install_archive` — never extract over a live
install. Both the fresh tree and the previous install get a
`make_writable_recursive` pass (Windows `FILE_ATTRIBUTE_READONLY` clear,
Unix owner-write) because tar extraction preserves archive metadata and can
leave read-only model files that break later truncating overwrites.
Non-archive renames get `make_writable(dest)` first. The `download_model`
IPC **drops the resident engine before** replacing files (a loaded engine
can hold model files open/mapped on Windows) and re-creates it after.
**The actual root cause of the persistent "Download failed: I/O error:
creating or truncating a file requires write or append access" was NOT an
OS error — it is `OpenOptions` client-side validation** (`ErrorKind::
InvalidInput`): the tmp-file open had `.create(true).truncate(!resuming)`
with `.append(resuming)` but NO write access mode, so every fresh/forced
(non-resuming) download failed before touching disk, while resumed
downloads worked (append implies write). Fix: `.write(!resuming)` added;
the error now also carries the failing path. Regression tests:
`reinstall_over_readonly_previous_install_succeeds` and
`truncating_open_requires_write_access` (both feature `parakeet` for the
first; the second runs everywhere).

## Verification harnesses

```bash
# Registry-driven download (same path the GUI uses)
cargo run --features parakeet --example download_model -- parakeet sherpa-onnx-nemo-parakeet-tdt-0.6b-v2-int8
cargo run --example download_model -- whisper tiny.en

# Live-capture probe: does a fresh stream on a device actually deliver?
# (distinguishes OS/device problems from app-side capture bugs)
cargo run --example mic_probe              # default device
cargo run --example mic_probe -- "ROG EYE S"  # device whose name contains ...

# Live-capture integration test on real hardware (ignored in CI)
cargo test -- --ignored live_capture_delivers_samples

# WER + e2e_ms + RTF against a speech file (sidecar .txt = reference)
cargo run --features parakeet --example transcribe_file -- ../speech.wav --engine parakeet --model sherpa-onnx-nemo-parakeet-tdt-0.6b-v2-int8
```

- Speech samples without a mic: PowerShell SAPI TTS —
  `Add-Type -AssemblyName System.Speech; $s.Speak(...)` →
  `SetOutputToWaveFile(...)`.
- Reference-PC numbers (debug build, 4.27 s sample): parakeet 1187 ms
  (RTF 0.28), whisper tiny.en 1095 ms (WER 7.7%). Both beat the 1.5 s
  key-up→paste budget; release is faster.

### Prove the UI actually renders (WebView2 CDP, no synthetic input)

A string probe proves linkage; it does not prove the window loaded the bundled
`dist` or that a view renders. WebView2 exposes CDP when you launch with:

```bash
export WEBVIEW2_ADDITIONAL_BROWSER_ARGUMENTS="--remote-debugging-port=9222 --remote-allow-origins=*"
cmd //c start "" "…\target\debug\nvoos-dictate.exe"
curl -s http://127.0.0.1:9222/json      # three page targets
```

Targets are the **main window** (`http://tauri.localhost/`), the recording
overlay (`?window=overlay`) and the snippet palette (`?window=snippet`) —
drive the one whose url ends in `/`. Node 22+ ships a global `WebSocket`, so a
~30-line `.mjs` can `Runtime.evaluate` a click
(`[...document.querySelectorAll('button')].find(b => b.textContent.trim() ===
'Diagnostics').click()`), dump `document.body.innerText` (Diagnostics prints
capture device, capture mode, clipboard state, configured/resident engine and
the installed model list — the fastest way to confirm a build's real wires),
and `Page.captureScreenshot`. Kill and relaunch WITHOUT the env var
afterwards: an open 9222 is a local control surface.

Synthetic input is a dead end on this box. `SetForegroundWindow` is blocked by
the Windows foreground lock (wrap it in `AttachThreadInput`, or it silently
does nothing); `CopyFromScreen` grabs whatever window is on top, not the one
you named; and `SetCursorPos` + `mouse_event` no-op under DPI/input
virtualization. If you must capture a window without CDP, use
`PrintWindow(hwnd, hdc, 2)` (`PW_RENDERFULLCONTENT`) — it renders WebView2
content even when the window is fully occluded.

Zed cannot `read_file` anything under `target/` (it matches
`file_scan_exclusions`) or outside the project root; copy screenshots into the
gitignored `dist/` to inspect them.

## Known Rust pitfalls (this codebase)

- `cpal::Stream` is `!Send + !Sync` on WASAPI — streams must live on
  detached worker threads; only Send handles (ring buffer Arcs, channels,
  atomics) may enter `AppState`. Do not regress this.
  **And the stream must be HELD by the worker** — `build_stream` returns the
  live `cpal::Stream` alongside the ring, and the worker binds it for its
  lifetime. The original code dropped the stream at the end of
  `build_stream` (the "hold it forever" comment was aspirational): dropping
  a playing stream stops capture, so the ring NEVER filled — every dictation
  reported "no speech detected" on perfectly healthy mics. The
  `MicCapture` health counters (`callback_count()`, `stall_ms()`, stream
  errors) surface this on the Diagnostics page, `restart_microphone` IPC
  rebuilds capture without an app restart, and the ignored integration test
  `live_capture_delivers_samples` (`cargo test -- --ignored`) reproduces
  the failure on real hardware (ignored in CI — no audio device).
- **Bare expression paths do not resolve sibling modules declared in a
  parent module** (proven with a minimal repro): inside
  `stt/engine.rs`, `parakeet::X` fails while `crate::stt::parakeet::X`
  works — always use crate-qualified paths for cfg-gated siblings.
- **Hotkey swallow discipline (Windows hook)**: an armed PTT press must
  consume BOTH the key-down and the matching key-up (`SWALLOWED_DOWN`
  tracks the pair; auto-repeat downs stay swallowed). Swallowing only the
  key-up while the down passes through leaves Windows believing RAlt is
  permanently held — the "keyboard breaks, Ctrl+Alt+Del fixes it" stuck-Alt
  failure. Non-armed events (AltGr combos) always pass through via
  `ptt_pressed_alone`. **Exit discipline**: if the app shuts down with a
  swallow pending (Alt+F4 close while RAlt is held is the classic repro),
  the hook thread injects a synthetic key-up via `SendInput` AFTER
  `UnhookWindowsHookEx` (`release_pending_swallow` / `take_pending_swallow`
  bookkeeping) so the modifier is never left stuck for the session. The
  hook tests serialize on a shared `TEST_LOCK` because the hook state lives
  in process-global statics.
- **VAD gating (dictation)**: the energy gate is adaptive per window —
  `max(0.02, min(10th-percentile frame RMS × 6, 0.15))` (WebRTC-style noise
  gating); silero keeps its probability default. The VAD only trims silence
  edges — it is never the final gate: `vad_empty_fallback` transcribes the
  whole window whenever the peak exceeds 0.004 (false negatives must never
  drop user audio; muted/unplugged mics peak at ~0 and still error). Every
  attempt records `LastDictationStats` (window/utterance ms, RMS/peak, gate,
  outcome) surfaced by `get_diagnostics`.
- **Settings saves that fail validation must not persist**: `update_settings`
  runs `validate_pairing` BEFORE `settings.save()` so a broken combo can
  never wedge the next boot. If the engine still fails to load after a valid
  save (missing model files), the IPC error says exactly that — settings
  ARE saved in that case; only the engine swap failed.

## PTT / hotkey stopped working — runbook

When "Right Alt doesn't trigger dictation anymore" is reported, **do not
blame the most recent code first**: the hook path (`hotkey/win_hook.rs`,
`dictation.rs`) is deliberately isolated (vision/polish/engine changes never
reference it), so a git diff that only touches `vision/`, `cleanup/`,
`state.rs`, `ipc.rs`, `lib.rs`, or frontend files *cannot* have broken PTT.
Verify with `git diff <base>...HEAD -- src/hotkey/` — empty = hook code
untouched. Then work this checklist in order:

1. **Instance check.** `tasklist //FI "IMAGENAME eq nvoos-dictate.exe"` —
   multiple rows mean a stale instance is holding the global keyboard hook or
   the single-instance guard redirected focus. Kill all
   (`taskkill //IM nvoos-dictate.exe //F`) and relaunch ONE fresh instance;
   the hook reinstalls clean. This session's "broken RAlt" was exactly this —
   many build/kill/relaunch cycles, not a code regression.
2. **Config check.** `cat "$APPDATA/nvoos-dictate/config.json"` (or
   Settings → Hotkey) — confirm `hotkey.ptt_key` is `RAlt` (Windows default;
   macOS uses `toggle` mode + `ptt_combo`). A leftover `toggle`/combo-only
   config on Windows means RAlt *hold* was never armed.
3. **Hook health (Diagnostics → Push-to-talk hotkey), the decisive signal:**
   - **Low-level listener** `running` (green) vs `not running` —
     `not running` = the WH_KEYBOARD_LL hook failed to install or the thread
     died; the `GetAsyncKeyState` fallback may still cover basic hold-PTT.
   - **Listener heartbeat age** — small (~0–500 ms) = alive; large/growing =
     the thread stalled or died.
   - **Listener callback invocations** — must increment while you tap RAlt;
     flat means the hook isn't receiving key events (another app grabbed the
     keyboard, or the hook wasn't installed).
4. **Engine, not hook.** If the listener is `running` AND callbacks fire but
   nothing pastes, the trigger is fine — the failure is downstream. Check
   Settings → Engine: the configured engine/model (e.g. `whisper/base.en`)
   must be **downloaded** (Diagnostics → Speech engine flags `not installed`).
   A valid-but-missing model errors on transcription, not on trigger.
5. **Stuck-Alt recovery.** If the keyboard itself "broke" (RAlt held,
   Ctrl+Alt+Del fixes), that's the swallowed key-up path (see the swallow
   discipline pitfall above) — close the app cleanly so `release_pending_swallow`
   injects the synthetic key-up, or press RAlt once more to clear it.


## Cleanup pipeline (golden backstop)

Order matters: whitespace → vocabulary → numbers → fillers → capitalize →
punctuate → per_app. Any rule change must keep `src-tauri/tests/cleanup_golden.rs`
(17 cases + `meeting1` fixture) green or be an intentional, reviewed change.
The fixture previously said "So we need…" but the leading-marker rule strips
`so` after filler removal — "We need…" is the correct expectation.

## Camera & live vision (Proposal 073 + 075)

Two opt-in local sources on the webcam, both feature-gated and off by default:

- **Camera preview (073)** — `camera/` module, `nokhwa` frames only, gated
  behind the `camera` feature. `nokhwa::Camera` is `!Sync` so it lives on a
  dedicated `nvoos-camera` worker thread; only `Send` handles (the
  `PreviewFrame` ring `Arc<Mutex<_>>`, atomics) cross into `AppState`.
  Camera *audio* is **not** nokhwa — a webcam mic is an ordinary `cpal` input
  device and transcribes through the existing mic path. `PreviewFrame` is
  downsampled to ≤320 px wide for the preview. IPC: `list_camera_devices`,
  `camera_available`, `start_camera`, `stop_camera`, `get_preview_frame`.
- **Object detection + tracking (075)** — `vision/` module, behind the
  `vision` feature (which implies `camera`: `vision = ["camera", "dep:ort",
  "dep:ort-sys", "dep:ndarray16"]`). Runs a YOLO ONNX detector (`yolov11n`
  default, `yolov8n` fallback) via the pinned `ort` rc.9, decodes + NMS-filters
  `[1, 84, 8400]` → source-pixel `Detection`s, then a dependency-free SORT
  tracker assigns stable ids + a click-to-select pin. **No facial
  recognition / identity** — bright-line non-goal, enforced in tool/UI copy.

`vision/` layout mirrors `camera` for feature stability:
`mod.rs` (always compiled: `Detection`, `available()`) + `detect.rs`
(letterbox + `ort` + NMS; **both** a `#[cfg(feature = "vision")]` real body
and a stub), `tracker.rs` (pure SORT, always compiled + unit-tested),
`models.rs` (vision ONNX catalogue: `yolov11n`/`yolov8n`, SHA-256 + streaming
+ atomic install, mirroring `stt::model_registry`), and `controller.rs`
(`VisionController` — detector+tracker on a worker, snapshot + pin channel
handoff). `ort` rc.9 has **no** crate-root `Session`/`Value` re-export — use
`ort::session::Session`, `ort::value::Value`, and positional `ort::inputs!`
(`inputs![Value::from_array(tensor)?]`, NOT the named form). `ort` rc.9 maps
`ndarray` **0.16** while the app pins `ndarray` 0.15 for `silero-vad` — use the
`ndarray16` alias (already in `Cargo.toml`).

`Settings.vision` gains `enabled`, `detector`, `confidence`, `iou_threshold`,
`track_objects`, `hand_model` (hand model + ByteTrack are deferred M5
follow-ups). `StatusInfo` adds `vision_available/running/detector/hand_model`;
`get_diagnostics` adds a `vision` block (availability, running, model install
state, fps-equivalent `frames`, `last_infer_ms`, `active_tracks`,
`track_events`, `errors`). IPC commands: `vision_available`, `start_vision`,
`stop_vision`, `get_detections`, `vision_select_track(id)`, `get_vision_models`,
`download_vision_model`. The Home "Camera preview" panel draws detections on a
`<canvas>` overlay with click-to-pin; the detector is started from the Home
panel and the model is downloaded from Diagnostics → Object detection (or
Settings → Vision).

The de-risk spike `examples/vision_probe.rs` (feature `vision`) proved
`yolov11n.onnx` (exported `opset=12`, `onnx` Python module required to
regenerate) runs on `ort` rc.9 with the confirmed `[1, 84, 8400]` output and
~49 ms CPU inference. Weights export: install `onnx` (`pip install onnx`),
download `yolo11n.pt` from
`https://github.com/ultralytics/assets/releases/download/v8.3.0/yolo11n.pt`
(note: the id is `yolo11n`, not `yolov11n`), then
`python -c "from ultralytics import YOLO; YOLO('yolo11n.pt').export(format='onnx', opset=12, imgsz=640)"`.
No `onnxslim` = the simplifier step logs a non-fatal warning.

## Hand gestures — pose input & deictic pointing (Proposal 153, feature `gestures`)

Opt-in, local-only hand input on the **same** webcam preview. `gestures`
implies `camera` (`gestures = ["camera", "dep:ort", "dep:ort-sys",
"dep:ndarray16"]`) and reuses the pinned `ort` rc.9 already pulled in by
`vision`. **One decode feeds two rings**: capture fills `preview` (≤320 px)
and `frame_vision` (≤640 px); `PREVIEW_MAX_W`/`VISION_MAX_W` are the knobs in
`camera/capture.rs`. Never add a third ring or a second `nokhwa` decode.

Three separable capabilities — do not conflate them:

1. **Gesture as input** (shipped) — 8 static + 5 motion gestures → a closed
   `ActionId` allowlist.
2. **Gesture as reference** (M5, **shipped as "point + ask"**) — the gesture
   supplies the referent, a typed question supplies the intent, a local VLM
   answers about the crop. Display-only.
3. **Gesture as polish signal** (M6, rulebook shipped, not wired) — an LLM
   arbitrates *between pre-approved actions only*; it can never invent one.

### Layout

`src/gestures/` — `mod.rs` (always compiled: `GestureId`, `ActionId`,
`Safety`, `GestureIntent`, `available()`), `catalogue.rs` (`GESTURES`,
`ACTIONS` const tables — the single vocabulary source), `geometry.rs` +
`classifier.rs` + `normalize.rs` + `stabilize.rs` + `motion.rs` + `router.rs`
(**pure, always compiled and always unit-tested**), and
`landmarks.rs`/`models.rs`/`controller.rs` (bodies behind `dep:ort`).
`examples/gesture_probe.rs` de-risks the ONNX session headlessly.

**Decision layer is always compiled on purpose.** Only the three
`ort`-touching bodies are feature-gated, so `cargo test` runs the whole
safety and feel contract (240 lib tests) without the feature. If you gate
`router.rs`/`stabilize.rs` behind `gestures`, default-feature CI silently
stops covering the security spec.

### Geometry classifier is v1 — deliberate

No weights, no training pipeline: 21 landmarks → `normalize()` (translate to
the palm, scale by palm width, derotate) → finger curl + spread + thumb
ramps → `HandShape` → `GestureId`. A learned classifier is v2. Do not "fix"
remaining ambiguity by widening the vocabulary; breadth is a false-positive
and cultural-meaning liability.

Threshold traps that cost real debugging time:

| Symptom | Cause | Correct value |
|---|---|---|
| a pointing hand reads as a **fist** | `min_curl = 1.0 - min4(fingers)` rewards *any* extended finger as curled | use `shape.min_curl()` — **min** over fingers, so one extended finger vetoes the fist |
| folded thumb reads 0.53 | a single `thumb` scalar cannot separate up/down/folded | there is **no** `HandShape.thumb`; `ThumbUp`/`ThumbDown` are pure `thumb_dir_y` ramps |
| open palm and stop-hand collapse | measured spread is **0.356** for open palm, 0.60+ for stop | ramp must be **0.42–0.62**, not 0.28–0.38 |

`classifier::tests::the_eight_static_poses_classify_as_themselves` is the
accuracy fixture — extend it, never weaken it.

### Safety model (the part to preserve)

- **Arming is explicit.** `OpenPalm` held `arm_hold_ms` (default 600) arms;
  `ClosedFist` dismisses or disarms. **Nothing fires while disarmed** —
  `router::tests::nothing_else_fires_while_disarmed` is the spec.
- **Forbidden actions are unrepresentable.** `ActionId` has no variant for
  delete/purge/send/purchase/outbound tool call. The allowlist is enforced in
  **one place** (`router.rs`); do not add string-level checks elsewhere.
- **Guarded = `ToggleDictation` + `StopDictation` only.** A guarded intent
  executes only when `hold_confirmed` (pose held ≥ `confirm_hold_ms`, default
  1500). Otherwise the sink emits `gesture://pending-confirm` and runs
  nothing. `confirmation_gestures_are_not_standalone_actions` locks this.
- **Sessions expire** without activity (`armed_timeout_ms`), and every action
  has a `cooldown_ms` floor.

### Stabilizer feel contract (N-of-M, not over-a-window)

`stabilize.rs` compares agreeing frames against `agree` (3) inside a sliding
`window` (4). **Requiring `history.len() >= window` delays confirmation by a
frame and breaks the tests that assert the 3rd agreeing frame fires.** Also:
`min_track_frames` gates a hand *entering* the frame, hysteresis
(`enter`/`exit` confidence) stops label flicker, and **losing the hand resets
the hold timer** (otherwise a brief dropout re-fires a guarded action).

### Mirroring — flip exactly once

MediaPipe inverts handedness when the input buffer is mirrored. The backend
mirrors the **pixels** and flips `Handedness` once in `landmarks.rs`; then
`normalize()` runs on the unmirrored landmark set. Flipping again in the
classifier makes every asymmetric pose (point, swipe) read backwards.

### Model pinning — M0 is still open (fail-closed by design)

`models.rs` ships **no URL and no hash** (`url: None`, `sha256: None`);
`download()` returns a typed error naming M0. This is intentional: MediaPipe
distributes `.task` (TFLite), **not** ONNX, and no verified ONNX export with a
provenance trail was found. Users supply a local `.onnx` via
`Settings.gestures.model_path`. **Do not invent a catalogue URL to "make it
work"** — it fails on the user's machine instead of at review.
`models::tests::the_catalogue_never_ships_an_unverified_download` enforces it.

### Dictation integration (no hotkey changes)

`state.rs` routes `StopDictation`/`ToggleDictation` through the existing
`dictation::request_stop()` / `request_toggle()`, which write to the
process-global `REQUEST_TX: OnceLock<Sender<HotkeyEvent>>` and read `PHASE`.
`request_stop()` chooses `Released` vs `Pressed` by phase. **`src/hotkey/`
was not touched and must not be** — it is the app's most fragile module; a
hand-gesture diff that edits it is a review red flag.

### Surfaces

`Settings.gestures` (enabled, model_path, allowed_actions, min/exit
confidence, debounce_agree/window, min_track_frames, arm_hold_ms,
cooldown_ms, armed_timeout_ms, confirm_hold_ms, input_size,
mirror_preview, deictic_enabled/provider/model), `StatusInfo.gestures_available/running/gesture_armed/
gesture_last`, a Diagnostics gesture block, and IPC
`gestures_available|start_gestures|stop_gestures|get_gesture_state|
set_gesture_arming|get_gesture_catalogue|get_gesture_models|
download_gesture_model|ask_camera`. Events: `gesture://action`,
`gesture://pending-confirm`, `gesture://error`. `get_gesture_catalogue` takes
`State` because it reports `deictic_enabled` alongside the static tables. The
Home panel polls `get_gesture_state()` at **10 Hz** and draws the 21-point
MediaPipe skeleton on the existing overlay `<canvas>` (purple `--accent-2`,
distinct from the cyan detection boxes); it does **not** re-render per camera
frame.

### M5 — "ask your camera" (deictic grounding, shipped)

`gestures/deictic.rs` is **pure geometry, always compiled**: 21 normalised
landmarks → `normalised_region` → `pixel_region`. The pose matters: a
`pointing_up` region is centred on the index-finger **tip** (landmark 8) at
`POINT_CONTEXT` 2.4× the hand, anything else is centred on the hand bbox at
`HAND_CONTEXT` 1.7×. Regions under `MIN_SIDE` (32 px) are refused — an
honest "no referent" beats a 3-pixel crop the VLM will hallucinate about.

`AppState::ask_camera` is **type-stable across builds**: the `gestures` build
does the crop + call, the default build returns `NotConfigured`. Keep that
shape — gating the IPC command instead makes the Tauri handler list
feature-dependent. The command is `async` (a sync command runs on the UI
thread and an 8 s VLM round-trip would freeze the window); the provider call
is awaited, **never** `block_on` inside a runtime.

Crop encoding is shared with vision polish in `util::image::crop_to_data_uri`
(`max_edge` capped at 512 px here, `None` there). That module is gated on
`camera` because it needs the optional `image` crate — do not "fix" the gate
to `vision`, which would break a `gestures`-only build.

Bright lines, enforced in `openai_shape::deictic_prompt`: no faces, no
identity, no guessing, answer only from the crop. The answer is display-only
in the Home panel — **never** pasted into another app. Off by default
(`gestures.deictic_enabled`).

### M6 — arbitration rulebook (shipped, not wired)

`gestures/arbiter.rs` holds the three rejection rules from proposal §7.3:
not-allowed → `Ignore(NotAllowed)`; guarded stays `ActGuarded` (arbitration
**can never** skip the confirmation hold); the T0 fallback is used only when
it is allowed **and** `Safe`; otherwise `Ignore(NoSafeFallback)`. `parse_reply`
is strict-JSON-then-first-braced-span, and an invented action name degrades to
`None` rather than coercing.

A test asserts the serialised request contains no `image`/`base64`/`rgb`/
`frame`/`landmark` key — the arbiter is text-only by construction. The router
does **not** call it yet: the stabiliser does not publish an ambiguous band,
so wiring it needs a new signal from `stabilize.rs` first. Do not "just call
it from the router" without that signal and without a budget measurement.

### Gate

`cargo clippy --all-targets --features gestures,vision -- -D warnings` and
`cargo test --features gestures,vision --lib` — both features pull `ort` and
start two loops off the same ring, so they must be exercised **together**, not
only in isolation. Also `cargo check --features gestures --example gesture_probe`.

## Snippet OCR — screen-to-text (Proposal 100, features `snippet`/`snippet-onnx`)

The "OCR push-to-talk": hotkey (default **Win+Shift+T** on Windows, ⌘⇧T
on macOS — registered via `tauri-plugin-global-shortcut`, **never** the PTT
`win_hook`; a one-shot chord needs no swallow discipline) → GDI virtual-
screen freeze (in-memory only, never disk) → full-screen **pointer-owning**
`snippet` window (unlike the focusless overlay capsule) renders a scaled
preview data-URI → drag/Shift-move/Esc → crop the full-res frame in Rust →
recognize on the `nvoos-snippet` worker → OCR cleanup profile
(`cleanup::run_ocr_deterministic`) → clipboard → optional auto-paste.
Engine dispatch: WinRT on Windows, Apple Vision via the sidecar on macOS,
RapidOCR-ONNX as portable/fallback, local-VLM fallback deferred.

- **WinRT leg (verified live on the reference PC, ~35 ms):**
  `snippet/ocr_winrt.rs`. Raw BGRA → `SoftwareBitmap` goes through the
  sanctioned **DataWriter/InMemoryRandomAccessStream/DataReader** path
  (`DataReader::LoadAsync` BEFORE `ReadBuffer`); `IMemoryBufferByteAccess`
  QI is compile-blocked by windows-rs's interface-hierarchy check and a
  direct `Buffer::cast` fails E_NOINTERFACE at runtime — do not re-try
  either. Language packs via `AvailableRecognizerLanguages` (needs the
  `Foundation_Collections` feature); "no OCR languages installed" offers
  the ONNX download instead of dead-ending.
- **GDI capture (`snippet/capture.rs`, windows 0.58 shapes):**
  `CreateDIBSection` returns `Result<HBITMAP>`, `BitBlt` returns
  `Result<()>`, `biCompression: u32` (= `BI_RGB.0`), `SelectObject`/
  `DeleteObject` take handles (HBITMAP → HGDIOBJ via `From`). **Copy the
  DIB bits out before `DeleteObject`** — the bitmap owns the memory;
  `from_raw_parts` would double-free. Virtual-screen metrics
  (`SM_*VIRTUALSCREEN`) handle negative multi-monitor origins; Tauri sets
  PerMonitorV2 DPI awareness.
- **ONNX leg (`snippet/ocr_onnx.rs`, verified ~90–120 ms/shot):**
  hand-rolled DBNet det + SVTR rec on the pinned `ort` rc.9. **BGR channel
  order** (PaddleOCR `img_mode: BGR` — RGB yields all-blank output).
  Decode: class 0 = CTC blank, `class i → dict[i-1]` (official exports
  carry one extra GTC/NRTR-head token). **No ×8 width quantization** for
  the rec input (it clips trailing glyphs); expand det boxes unclip-style
  (~6% + 3 px) or edge characters get cut. Pack catalogue
  (`snippet/models.rs`, pinned SHA-256): det from the official RapidOCR
  ModelScope export; rec + dict from the **monkt** HF mirror — the official
  ModelScope rec export's dynamic height axis produces all-blank output on
  ort rc.9, the fixed-height (48) monkt export does not; the monkt dict is
  byte-identical to the official `ppocrv5_en_dict.txt`.
- **macOS (CI-verified only — Swift can't build on Windows):** the helper
  gained one-shot `screenshot` + `ocr` subcommands (`Snipper.swift`;
  SCScreenshotManager on 14+, `CGWindowListCreateImage` on 13, Vision
  `.accurate`); sidecar protocol stays v1 with additive `image`/`ocr_result`
  frames; `--check` smokes Vision on a generated bitmap.
- **Debug tooling:** `snippet_ocr_probe` example — `--engine winrt|onnx|
  onnx-raw|download` (raw dumps argmax indices for mapping forensics;
  download exercises the production pack downloader). Fixture images via
  PowerShell System.Drawing (the same trick as the SAPI-TTS fixtures).
- **Hotkey isolation:** a git diff touching `src/hotkey/` invalidates the
  snippet work — the chord rides the global-shortcut plugin on purpose.

**Vision label polish (Proposal 076):** the stock `yolov11n` is a
closed-vocabulary 80-class COCO model, so it mislabels arbitrary objects
(a pen → "knife"). The opt-in VLM polish layer fixes this: when
`Settings.vision.polish_enabled` is on, the detect loop crops each
low-confidence box, PNG-encodes it as a base64 data-URI, and sends a
**multimodal** OpenAI-compatible request (image + text) through the *same*
`LocalOpenAiProvider` transport used by text polish (`local_openai.rs`). The
returned `{label, confidence}` replaces the COCO label (badged `VLM` in the
overlay). Implementation: `vision/polish.rs` (`VisionPolisher` + `prepare_request`
/`resolve`, crop→base64 PNG), `openai_shape::{build_vision_body, parse_label_response,
vision_polish_prompt}`, `LocalOpenAiProvider::describe_crop`, and a dedicated
`nvoos-vision-polish` thread (owns a tokio runtime) so the ~500 ms VLM
round-trip never stalls the 15 fps detect loop. Default model
`qwen/qwen2.5-vl-7b` (the reference VLM for structured-JSON grounding; verified
live on the reference PC — it returns **fenced** JSON, which
`parse_label_response` tolerates). The no-facial-recognition bright line is in
the system prompt. `VisionDiagnostics` gained `polish_enabled/provder/model/calls/results`.

## Document OCR input — PDF & multi-page TIFF (Proposal 109, feature `document`)

Proposal 109 implements 102's deferred document-input pipeline: PDFs and
multi-page TIFFs into the snippet OCR stack, using the industry-standard
hybrid two-pass (per-page text-layer extraction where present — OCRmyPDF's
`--skip-text` strategy — and 300-DPI rasterization + OCR where not).
Docs: `docs/project/proposals/109-document-input-pipeline-ocr-{proposal,implementation-plan}.md`.
**Status:** M0 spike + M1–M4 implemented on PR #7425: `document/mod.rs`
(types + `available()`), `pdf.rs` (bind/open/extract/300-DPI render),
`hybrid.rs` (char→word reconstruction + classify router), shared
`snippet/layout.rs` (XY-cut reading order — pulled forward from 102),
`preprocess.rs` (scan profile: 2× upscale + Otsu), `ocr.rs` (engine
dispatch), `tiff.rs` (multi-page), `controller.rs` (worker + progress +
cancel, always compiled with cfg'd stubs), `polish.rs` (local VLM via
076's transport), `export.rs` (txt/md/hOCR/ALTO) + `export_pdf.rs`
(searchable-PDF rebuild via lopdf, feature `snippet-pdf`); IPC
(`document_available`, `pick_document`, `transcribe_document`,
`cancel_document`, `export_document` + `document://progress` events),
`Settings.document`, `DocumentDiagnostics`, a `source` column on the
snippets history table, a Home "Document OCR" panel, and fixtures
(`text-2page.pdf` 954 B, `malformed.pdf`, `encrypted.pdf` — RC4 security
handler, user pw `test`). ADR `docs/decisions/0005-document-engine.md`;
`NOTICE.md` carries the PDFium BSD-3 entry.

- **Feature:** `document = ["snippet", "dep:pdfium-render", "dep:tiff"]`.
  `pdfium-render` pinned `default-features = false, features =
  ["pdfium_7881", "image_025", "thread_safe"]` (resolved 0.9.5; `image_025`
  matches the app's `image` 0.25 pin — no duplicate image tree). PDFium is
  the only license-clean engine (BSD-3; MuPDF/Poppler/Ghostscript are
  AGPL/GPL).
- **Binary provisioning:** bblanchon `chromium/7881`
  `pdfium-win-x64.tgz` — **the Windows archive layout is `bin/pdfium.dll`,
  NOT `lib/`** (7,211,520 bytes, sha256
  `79d4676b656cfb1abcea88f9ade3b4b0826c5200382db5f4ec72a636c598c118`).
  Runtime binding via `Pdfium::default()` / `bind_to_library` (dll beside
  the exe). **Bundle-time provisioning shipped (2026-11-04):**
  `scripts/fetch-pdfium.ps1` (pinned sha256, extracts `bin/pdfium.dll`),
  `tauri.windows.conf.json` ships the whole `resources` DIRECTORY (not the
  dll path — `tauri_build` validates bundle resources on EVERY cargo
  invocation, so a file-level resource breaks clean Windows CI checkouts;
  the directory always exists because its README is committed). macOS
  bundle config untouched — macOS dylib provisioning is a separate
  follow-up), `build.rs` stages it beside dev/`deps` binaries when
  `document` is on, and the publish workflow fetches before bundling.
  **Newer Cargo layouts put integration-test executables under
  `target/<profile>/build/<pkg>/<hash>/out/`, not `deps/`** — no
  build-script staging can reach them, so a test binding before the
  process-global is set gets `LoadLibraryError`. That is why the document
  tests bind through `pdf::bind_from_manifest_resources()`, which is
  independent of where Cargo writes the test binary.
  `bundle.resources` lands the dll under `resources/` beside the installed
  exe (Tauri preserves the relative path); `pdf.rs::bind()` tries exe-dir,
  then exe-dir/resources, then the system search. Verify an installer with
  an NSIS silent install or an `msiexec /a` admin extract, and prove the
  bundled layout by running `document_probe.exe` from the install dir.
  **MSYS installer trap:** Git Bash mangles `/S` and `/D=` (the GUI opens
  instead of installing) — use `cmd //c start /wait "" ...`; the Tauri NSIS
  template ignores `/D` anyway and installs to
  `%LOCALAPPDATA%\<productName>`.
  Never commit the dll; the checked-in generator
  `scripts/make_doc_fixtures.py` emits offset-computed fixtures
  (`text-2page.pdf`, `malformed.pdf` — the repo-level `*.pdf`
  info/exclude needs `git add -f`).
- **Bindings are process-global (2026-12-02).** `pdfium-render` keeps them
  in a `OnceCell`, and `Pdfium::bind_to_library()` returns
  `PdfiumLibraryBindingsAlreadyInitialized` **without loading** once any
  caller has bound (it checks before touching the file). Treat that as
  success and reuse via `Pdfium::default()` — the same path the crate's own
  `Default` takes. Do **not** map it to a "not found" error: with five
  tests binding in parallel a different "loser" fails each run, which
  reads like flakiness rather than a global-state contract.
- **Verified 0.9.5 API facts** (the README documents 0.9.6 — they differ):
  `PdfPageTextChars::iter()` yields **owned** `PdfPageTextChar` (no
  `.cloned()`); chars borrow `PdfPageText`, so extract owned fields inside
  the closure; `origin()`/`origin_x()` return `Result<PdfPoints,
  PdfiumError>`; `PdfRect` exposes `width()`/`height()` accessors;
  `PdfPoints { value }` is a public-field struct; `set_target_width`/
  `set_maximum_height` take `i32`; `has_unicode_map_error()` is 0.9.6-only
  — 0.9.5's unmapped-glyph signal is `unicode_char() == None`.
- **Spike run recipe:** `pdfium.dll` in `src-tauri/target/debug/`, run
  `./examples/document_probe.exe <pdf>` from that dir. Live-verified:
  44/36 chars with exact origins+bounds, exact 2550×3300 render at
  300 DPI; malformed fixture → `PdfiumLibraryInternalError(FormatError)`,
  exit 1, no panic. Gates: fmt, clippy `-D warnings` (`--features
  document`), tests with and without the feature.
- **Deferred:** the encrypted fixture's per-object **stream-decryption**
  round-trip is not yet verified (the U/O handshake opens correctly with
  the password — the error path is fully covered); full polish/exports UI
  pass; 102's deskew step; verify markers use `pdfium library not found`
  (a real lib string).

## Memory layer — ask your captures (Proposal 127, feature `memory`)

A local, searchable corpus over every capture surface (dictations,
meetings, snippets/documents) with hybrid retrieval: **FTS5 keyword leg +
vec0 vector leg**, blended `w·sim + (1−w)·kw` (SurfSense ADRs 0006/0031/0033
adapted; w = `settings.memory.semantic_weight`, default **0.85** — the
SurfSense-measured granite plateau). Docs:
`docs/project/proposals/127-cognition-memory-layer-{proposal,research,implementation-plan}.md`.

- **Schema (always compiled — never feature-gated):** `chunks` (fan-out of
  transcripts/meetings/snippets at insert; cascade-delete with the capture
  row), `chunks_fts` (FTS5 external-content, AI/AD/AU triggers), and
  `chunk_vectors` (sqlite-vec vec0, `distance_metric=cosine`, dim 384).
  **`sqlite-vec = "=0.1.9"` is a NON-optional pinned dep**: the migration
  list creates the vec0 table unconditionally (rusqlite_migration keys by
  position — a conditional migration would break opening a memory-enabled
  DB from a feature-off build). The extension registers process-globally
  via `sqlite3_auto_extension` in `storage/db.rs::register_vec0()` BEFORE
  any connection opens; rusqlite needs the `load_extension` feature. vec0
  gotchas: **`+aux` columns are partition keys and are ILLEGAL in KNN
  WHERE clauses** — plain metadata columns filter inside the KNN query
  (before `k` — the SurfSense scope gotcha); `distance` = 1 − cosine.
- **Encoder (feature `memory` = ort + ort-sys + tokenizers + ndarray16):**
  `OrtEmbedder` loads the pinned **granite-97m-r2-int8** ONNX
  (`memory/models.rs`: `onnx/model_quint8_avx2.onnx` 98,247,878 B sha256
  `a6022dd8…` + `tokenizer.json` 25,301,672 B sha256 `4f2842d5…`;
  Apache-2.0, 384-dim, CLS pooling, ~55 languages) through the rc.9 ort
  session APIs — positional `ort::inputs![v0, v1]` with input/output names
  discovered at load. **Live-verified (2026-11-07, embed_probe): ~7.4 ms
  per sentence (debug build), cross-lingual cosine en↔de/fr/es ≈ 0.87–0.89
  vs 0.65 unrelated — the probe is the regression gate.** `tokenizers =
  "0.23"` (stable only; the 1.0.0-rc series is a shim), features
  `["onig"]` only. `From<ort::Error>` gained `feature = "memory"`.
- **Controller (`memory/controller.rs`):** one `nvoos-memory` worker owns
  the encoder (std-mpsc job channel: `Swap`/`Embed{reply}`); polls
  `pending_chunks` (32/batch) every 2 s when enabled; embedder swaps on
  settings change (drop-before-download rule applies). Failure-soft
  everywhere: no encoder → keyword-only retrieval; provider error →
  chunks-only ask. **Destructive-op gate (Proposal 128, NiceDB pattern):**
  `purge`/`reindex` take a typed confirmation (`PURGE` / `REINDEX`, exact
  + case-sensitive) enforced in the controller — the single gate point —
  and every completed op appends to the `memory_ops` audit table (never
  deleted, survives purge; shown on Diagnostics → Memory). IPC:
  `memory_status`, `ask_memory`, `reindex_memory(confirmation)`,
  `purge_memory(confirmation)`, `download_memory_model`; Settings → Memory
  tab (inline type-the-word inputs); Home "Ask your words" panel;
  Diagnostics → Memory card + op log; `StatusInfo` memory fields. Tests:
  `tests/memory.rs` + `memory/*` unit tests run on a deterministic
  `MockEmbedder` (no network, no ort); complete-build union gains `memory`
  with markers `chunk_vectors` / `granite-97m-r2-int8`.

## Capture Studio — record your own how-to footage (Proposal 175, feature `capture`)

The app records; the workstation encodes. `capture = ["snippet"]` reuses the
existing GDI / ScreenCaptureKit grab and `MicCapture` — there is no second
capture path and **no FFmpeg in the app** (Proposal 071).

- **Contract:** `session.json` (`nvoos.capture.session/1`), `audio.wav`,
  `frames/`, optional `frames.jsonl`. `capture/mod.rs` owns the types and
  manifest, `capture/encode.rs` the JPEG downscale, `capture/session.rs` the
  loop and worker.
- **On-change is the default** (`timeline`, `change_threshold` 12): a frame is
  written only when the screen differs, 5–10× smaller than constant rate on
  static tutorial screens. `FrameMode::Constant` writes every tick — use it
  only when timing fidelity beats size.
- **Start is proven, not assumed.** `start_capture` returns only after the
  worker reports a first frame and an audio sample (10 s bound), so a failed
  grab cannot leave the UI showing "recording". A `finished` flag keeps the
  status honest after the worker exits.
- **Always-registered surface.** The four commands — `capture_available`,
  `capture_status`, `start_capture`, `stop_capture` — are registered
  unconditionally in `lib.rs`; with the feature off a stub `CaptureSession`
  keeps their types stable. Never move them inside `#[cfg(feature = ...)]`.
- **Never upscale, and cap the rate.** `max_width` downscales only; 12 fps is
  enough for UI work, 15 if the pointer moves a lot. GDI capture has no OS
  cursor, so the synthetic pointer ring is the only pointer on screen.
- **Assembly is outside the app:**
  `node bin/assemble-capture-session.mjs <session-dir>`. Runbook and the
  concat-demuxer traps (bare filenames, repeated final frame, `-fps_mode vfr
  -bf 0`, the 96 kbps AAC ceiling) are in `docs/videos/CAPTURE_WORKFLOW.md`
  and are commented at the call sites in the assembler.
- **Headless recorder:** `cargo run --features capture --example
  capture_session -- --out <dir> --seconds 180 --fps 12 --width 1920`.

## Builder Profile — local session report + in-app panel (Proposals 179/180, 2026-12-03)

A one-shot, read-only profile of local AI coding-agent sessions, shipped as the
`builder` feature (not in `scripts/feature-union.txt`; joining the release
union was a separate, measured decision).

- **Three sources:** Zed (`threads.db`, zstd + Rust-enum payload), Codex CLI
  (`~/.codex/sessions`), Claude Code (`~/.claude/projects`, tolerant reader —
  fixture-tested only, not live-verified). Sources are opened read-only.
- **One model, capability-gated:** timestamp/plan-mode metrics are suppressed
  per source, never defaulted; 34 metrics per source and for a labelled
  union, with minimum-N suppression and observations that state their own N.
- **Providers:** Ollama, LM Studio, OpenAI, Anthropic behind a
  `json_schema` → `json_object` → `prompt_only` ladder; the model receives the
  computed facts block only; remote providers require `--allow-remote`; keys
  are env-only with a redacted `Debug`.
- **Artifacts:** `report.md`, `stats.json` (`nvoos.builder.stats/1`),
  `profile.html` (static, CSP-restricted, no JS), `run.json`, and the
  published schema under `schemas/`.
- **The in-app Builder tab (Proposal 180)** is a pure consumer of
  `nvoos.builder.stats/1` — seven `main_window_only` IPC commands in
  `builder_ipc.rs`, no new Tauri capability, and **no `include_quotes` field
  anywhere** (the GUI cannot produce an artifact containing transcript text).
  Runs are off-thread; cancel is cooperative and returns before
  `write_artifacts`.
- **Performance contract:** `builder_sources` uses `SourceAdapter::count()`
  (`COUNT(*)`/file count, not the full provenance probe) on `spawn_blocking`
  — 43.2 s → 448 ms on the reference store. Keep it off the main thread.
- **Scripts:** `npm run test:model` (view-model tests, Node type stripping)
  and `npm run check:builder-types`; `tests/builderModel.test.ts` lives outside
  `src` so `tsc --noEmit` does not need `@types/node`, and
  `npm run test:ui` points Playwright at `e2e/playwright.config.ts`.
- **Gate:** binary delta **1.28 MiB** against a 2 MiB budget; the Playwright
  spec needs a loopback-capable Chromium (the reference machine blocks
  `:1420`/`:8000`), and the screen-reader pass is still manual.

## Stage-2 polish providers (local LLM cleanup)

Stage-2 is the optional LLM polish that runs **after** Stage-1 deterministic
rules, gated by `cleanup.wait_for_llm_ms` (ADR 0001). Provider dispatch lives
in `cleanup/providers/mod.rs::create()` — `disabled` | `openai_compat` |
`lm_studio` | `ollama` | `unsloth` | `nvoos`. Each provider receives text + target-app
category only (never audio); failure always falls back to Stage-1 text and
can never block a paste.

**Stage-2 provider ladder (Proposal 215):**

- `cleanup.provider_chain: Vec<ProviderEntry>` (`{ id, model? }`) adds an
  ordered failover chain. When non-empty it supersedes the single
  `cleanup.provider` selector; an empty chain keeps the old behaviour.
- `ProviderEntry.model` is a **per-slot model override** (applied in
  `build_one()`): it replaces the provider's configured model for that slot
  only (lm_studio/ollama/openai_compat `model`; nvoos `polish_model`).
  Blank/absent keeps the provider's configured model. `polish_summary()`
  renders the chain as `a → b → c`.
- `cleanup/providers/ladder.rs` — `LadderProvider` implements
  `CleanupProvider` and tries each chain entry in order until one succeeds or
  the **total** `cleanup.wait_for_llm_ms` budget is spent (never per-attempt).
  `PolishMeta.attempts` / `failover` record what happened.
- **Eligible failures only**: `429`/`5xx`/connect/timeout fail over; `401`,
  `403`, `400`, keychain errors, and a local server that is simply not
  running (LM Studio/Ollama) are terminal — no silent hop to a remote
  provider. Mirrors the gateway's `src/routing/eligible.js` matrix.
- **Warm-up at startup**: `cleanup::warm_up_provider()` (spawned from
  `lib.rs` after settings load, best-effort, never blocks setup) pings every
  local chain slot with a 1-token completion so a cold-load does not eat the
  first paste's `wait_for_llm_ms` budget. `LadderProvider::warm_up()` calls
  each slot; a failing slot logs and continues. Remote providers
  (`nvoos`/`openai_compat`) are a no-op (`LocalOpenAiProvider::is_local()`).
  Timeout is generous (90 s), not `wait_for_llm_ms`.
- The chain is user-ordered (local-first): the ladder never reorders it and
  never adds a provider the user did not configure.
- A migration test can serialize `Settings` to JSON and assert no key value
  appears (keys stay in the OS keychain).

**Provider architecture (refactor from this session):**

- `openai_shape.rs` owns the provider-agnostic OpenAI `/v1/chat/completions`
  shape: `system_prompt_for(category)`, `build_chat_body(model: Option<&str>,
  text, category, temperature)` (omits the `model` field entirely when `None`),
  and `parse_chat_response` (defensive string-or-segment-array content).
- `local_openai.rs` owns the shared **local**-server behaviour
  (`LocalOpenAiProvider` parameterized by a `LocalKind { name, id,
  requires_auth, unsloth_safety }`): the local-http-vs-remote-https invariant,
  optional bearer auth, `GET /v1/models` discovery, `ttft_ms`/`total_ms`
  timing, `load_timeout_ms` cold-load budget enforcement, and actionable error
  mapping. LM Studio and Ollama are thin `LocalKind` wrappers over it — they
  share ~95% of their logic.
- `lm_studio.rs` (`LmStudioProvider`) and `ollama.rs` (`OllamaProvider`) supply
  only their identity (`name`/`id`) and read their own keychain token
  (`KEY_LM_STUDIO_TOKEN`, `KEY_OLLAMA_TOKEN`). `id()` returns `lm_studio` /
  `ollama` so transcript/history labelling stays correct.
- `unsloth.rs` (`UnslothProvider`) is the same wrapper shape with `LocalKind`
  `requires_auth: true` + `unsloth_safety: true` and `KEY_UNSLOTH_TOKEN`
  (`unsloth/api-key`). Default endpoint `http://localhost:8888/v1` (Unsloth
  Studio / `unsloth run`). **Auth is required** on every request incl.
  `GET /v1/models` (`sk-unsloth-…`); a missing key is a construction-time
  `AppError::Auth`. `apply_safety()` sends `enable_tools: false` +
  `enable_thinking: false` on every request (Unsloth server-side
  Python/terminal/web-search runs on the host; thinking defaults on and would
  blow the polish budget). Model ids keep `/` and `:` (`unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL`).
  Unsloth as a VLM/agent-brain provider is deferred (Proposal 217 Phase 4).

**Key facts that shaped the design:**

- **Model identifiers are discovered, not typed.** Both local servers expose
  `GET /v1/models` → `{ data: [{ id, … }] }`; the `id` is what goes back on
  `chat/completions.model` (an LM Studio "model identifier", an Ollama model
  name like `llama3.2` — NOT a GGUF filename). The Settings tabs surface a
  discovered-model dropdown + auto-select the single loaded model.
- **Auth defaults to none.** The local server needs no token (any non-empty
  `Authorization: Bearer …` is accepted as a placeholder). The optional token
  is really for a remote/headless server and lives in the OS keychain — never
  in `config.json` (the `Settings` struct holds no secrets).
- **Single-loaded-model behaviour:** if exactly one model is loaded, the server
  serves it regardless of the `model` field; omitting `model` when the config
  is empty is the correct default.
- **Two distinct timeouts:** `cleanup.wait_for_llm_ms` bounds the *whole*
  polish (dictation.rs); `load_timeout_ms` (per local provider) is a separate
  `tokio::time::timeout` budget for a Just-In-Time cold model load, plus a 60 s
  soft reqwest-client default so a hung server can't block forever.
- **`temperature` is provider-specific:** `0.2` for `openai_compat` (cloud),
  `0.1` for local models (they drift more; cleanup is deterministic editing).
- **Polish latency:** `PolishMeta` carries `ttft_ms`/`total_ms` (local providers
  report them; `nvoos`/`openai_compat` leave `None`); `LastDictationStats`
  surfaces them as `polish_ttft_ms`/`polish_total_ms`, shown on the Diagnostics
  page under "Polish latency (TTFT / total)".

**Settings plumbing per local provider:** config block (`LmStudioConfig` /
`OllamaConfig` with `base_url`, `model`, `load_timeout_ms`) wired into
`Settings`; keychain key + `has_*_token()` + `*_provider()` on `AppState`;
three IPC commands each (`test_*_connection`, `set_*_token`, `clear_*_token`)
registered in `lib.rs::run`; a Settings tab + provider `<option>` in
`Settings.tsx`; a credential row in `Diagnostics.tsx`. Default base URLs:
LM Studio `http://localhost:1234/v1`, Ollama `http://localhost:11434/v1`.

**Pitfall (this session):** adding a field to `PolishMeta` (a struct with other
literal constructions) breaks `nvoos/types.rs::extract_polish_meta`, which
builds it field-by-field — use `..PolishMeta::default()` there. Also, a
`reqwest::Client` in a struct means it can't trivially `#[derive(Debug)]`, so
`unwrap_err()` on a `Result<Provider, _>` won't compile — match on it instead.

The design rationale is captured in
`examples/nvoos-dictate/docs/lm-studio-integration-plan.md`.

## File / media decode seam (Symphonia 0.5)

File transcription (`Transcribe file…`, `util/decode.rs::decode_file`) decodes
mp3/m4a/wav/flac/ogg to mono f32 PCM via Symphonia and feeds the resident STT
engine through `ipc::transcribe_file`. Key facts:

- **Symphonia 0.5 already demuxes MKV / MP4(MOV) / WebM** containers (not just
audio formats), so extending to video is a decode-seam change — an extension
`Hint` (`Hint::with_extension`) + explicit audio-track selection (iterate
`format.tracks()` for `codec_params.media_type == Audio`) — **not** a new
crate. There is deliberately **no FFmpeg sidecar** (the app is pure-Rust audio;
Symphonia only needs the *audio* track, whose codecs — AAC/Opus/Vorbis — it
already decodes).
- The current `decode_file` sets `Hint::new()` (no extension), assumes the
default track is audio, discards **duration**, and slurps the whole file into
memory with no cap. Those are the precise gaps video/long-media work must
close (`DecodedMedia { samples, sample_rate, duration_ms, container,
has_video_track }`, a memory cap, stream-and-chunk).
- **Long-media chunking:** `meetings/chunker.rs::Chunker` splits on VAD-detected
silence at a `MAX_SEGMENT_SECS = 240` hard limit (parakeet's ~4–5 min TDT
decode limit) and is **skipped for whisper** via `SttEngine::supports_long_files()`.
Consequence: a whisper engine currently receives the *entire* long file in one
`transcribe()` call, violating whisper's ~30 s sliding-window + context
carry-over semantics. Long media therefore needs (1) a fixed ~30 s whisper
window with overlap, (2) prior-window text/token context passed into the next
window, and (3) 0-or-N-segment tolerance per window (whisper may return empty
for a silent window).
- **`embedded` remote STT is disqualified for media** (10 MB / 30 req/min
limits) — video/long-media must use a local engine.

Full scope in Proposal 071
(`docs/project/proposals/071-video-input-extended-cognition-proposal.md` +
`…-implementation-plan.md`). **Implemented (M1–M5 core, 2026-10-13):**
`util/decode.rs` now returns `DecodedMedia { samples, sample_rate, duration_ms,
container }` — audio-track selection is by `get_codecs().make()` per track
(the first decodable track is audio; any non-decodable track marks the
container `Video`), with extension `Hint`, `n_frames`×`time_base` duration,
and a `MAX_MEDIA_SAMPLES` cap. New `media/chunker.rs` (`chunk_transcribe`)
windows `supports_long_files()` engines in fixed 30 s windows with a 1 s
overlap + context carry-over (default `transcribe_with_context`), and routes
parakeet through the 240 s VAD split. `SttEngine` gained
`transcribe_with_context(.., prior)` (default ignores `prior`). New IPC
commands `transcribe_media` (structured result + `media://progress` events) and
`summarize_media` (via a new `CleanupProvider::summarize`, implemented for
nvoos + local lm_studio/ollama). `transcribe_file` now routes through the
chunked path. **Deferred:** GUI file-picker (needs `tauri-plugin-dialog`), a
`transcripts.media` DB column (no consumer), and media fixtures for
decode e2e tests.

## NV oOS Console window (first-party) + reachability probe

A third frontend surface (in addition to the chat SPA and the dictation
main window): a new **Assistant** tab in the dictate app that opens the
NV oOS **Complete Velocity console** (`nvoos-complete-velocity`, e.g.
`https://console.nvoos.cloud`) **in its own top-level window**. Every NV
oOS surface (assistant, chat, toolkits, schedule, media, …) is wrapped
inside the console, so the earlier per-addon surface discovery
(`spa-surfaces` endpoint, sub-tabs) was retired — one window, one origin.

### Why a dedicated window, not an iframe

The first attempt embedded the console in an `<iframe>` inside the main
window. That breaks the console's sign-in: `login.ts` replays WordPress'
cookie flow (test-cookie GET → credential POST → auth cookies on a
redirect), and embedded frames are a **third-party context** — WebView2
blocks third-party cookies by design (Microsoft WebView2Feedback
#1665/#2013; no toggle), so the test cookie never sticks and the login
screen masks the real "cookies are blocked" error as the uniform
"Invalid username or password.". A top-level window is first-party — the
same context as a browser tab — so cookie auth, and everything downstream
of it (REST session bootstrap, SSE), just works. This mirrors the
Electron-world standard for cookie-authenticated third-party surfaces
(OAuth/SSO flows get their own BrowserWindow).

### Wiring (all shipped)

- **Setting** — `Settings.spa.url` (`config.rs` `SpaConfig`; serde-default,
  backward-compatible). The Settings → NV oOS tab exposes
  "Default Complete Velocity URL".
- **Launcher** — `views/Assistant.tsx` shows the configured URL and an
  "Open NV oOS Console" button → `open_nvoos_console` IPC →
  `ensure_nvoos_console_window` (`lib.rs`): creates or refocuses the
  `nvoos-console` window (`WebviewUrl::External`). If the configured URL
  changed, the window is destroyed and rebuilt (the navigation guard is
  bound to the old origin).
- **Navigation guard** — `on_navigation` allows only the configured
  console origin; foreign origins open in the system browser via the
  opener plugin. `on_new_window` denies popups and opens them externally
  (Tauri 1.3 advisory: never let a remote-content window roam freely).
  The window's capability `capabilities/console.json` is `core:default`
  with **no `remote` block** — the console page can never call app IPC.
- **Status card** — `StatusInfo.spa_configured` + `spa_url` (from `get_status`)
  drive an "NV oOS" row on the Home System card (configured badge + URL +
  reachability probe).
- **CSP** — the main window no longer carries `frame-src` (no iframes
  remain). The console window loads a remote URL, which is governed by the
  console's own headers/CSP, not the app's.
- **Direct composer delivery** — when the console window is open and an app
  window is foreground, dictation inserts into the console's chat composer
  via `console_window.eval(...)` using the React-safe native value setter +
  a bubbling `input` event (a plain `textarea.value` assignment desyncs
  React state) with a 2 s retry; otherwise it falls back to an OS-level
  Ctrl+V paste through a real `VK_V` `keybd_event` (`enigo` unicode
  injection is ignored by Chromium/WebView2). A "no speech detected"
  result never pastes silence. The composer is resolved by
  `querySelector('textarea')` — if the console changes its DOM, scope the
  selector to the composer class.
- **PTT liveness** — the LL-hook fallback keys off the event-driven
  `LAST_EVENT_MS` inside `hook_proc` (timer-driven heartbeats can't detect
  delivery stalls), and `open_nvoos_console` is `async` (a sync command
  that opens a window deadlocks the main thread).

### Reachability probe (`check_spa` IPC) — the two hard rules

1. **The probe runs in Rust, never in the webview.** The dictate webview's
   CSP is `connect-src ipc:…` — it cannot fetch the SPA origin itself. So
   reachability is a `reqwest` call in `ipc.rs`, matching the existing
   `test_nvoos_connection`/`test_lm_studio_connection` pattern.
2. **On-demand only, not on the auto-refresh path.** `get_status`/`refresh()`
   stays network-free; the Home card has a "Check" button that fires
   `check_spa(url)` once. A hung SPA can never stall status polling.

Probe properties: 8 s timeout, `redirect: Policy::none()` (the configured
origin is what's tested, not a redirect target), no auth headers, HTTPS-only
plus `http://localhost`/`127.0.0.1` for dev (see `validate_spa_url`), and any
2xx–4xx counts as "reachable" (a hardened host's 401/403 still proves the
origin answers). `validate_spa_url` is a pure fn with unit tests locking the
security contract (`rejects_plaintext_remote_host` etc.) — extend them when
the URL rules change.

## Status & follow-ups

Moved to `reference/status-follow-ups.md` - the shipped-status log, the
per-session notes (2026-10-13 onward) and the standing follow-ups. Read it
before planning work on the app so you do not redo a completed item.

## Related skills

- `mcp-ai-wpoos-plugin` — plugin-side setup (assistant credentials, Docker)
- `mcp-ai-wpoos-spa-ui` — React/Vite conventions shared with the SPA addons
- `mcp-ai-wpoos-test-suite` — PHPUnit side; this skill covers the Rust gates

