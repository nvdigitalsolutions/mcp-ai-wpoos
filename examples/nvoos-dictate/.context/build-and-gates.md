# Build & Gates

## Prerequisites

- Rust **1.90** MSRV (edition 2021; `rust-toolchain.toml`), Node 20+.
- Windows: MSVC toolchain (VS 2022 Build Tools) + WebView2 runtime. macOS:
  Xcode Command Line Tools (Swift sidecar). Linux: webkit2gtk-4.1, GTK dev,
  ALSA, libxdo, libssl, libayatana/appindicator, librsvg (see the CI
  `rust` job for the exact apt list).
- Tauri CLI comes from npm (`npm run tauri`); no `cargo install tauri-cli`.
- Windows MSYS/Git Bash: `export PATH="/c/Users/<you>/.cargo/bin:$PATH"`
  before cargo / `npm run tauri` (it shells out to cargo).

## Build & run

```bash
npm install
npm run build                # REQUIRED before any cargo step: generate_context! embeds dist/
npm run tauri dev            # dev app, Vite on :1420
npm run tauri build          # NSIS + MSI / .app + .dmg
npm run tauri -- build --debug --no-bundle   # usable debug GUI exe → src-tauri/target/debug/nvoos-dictate.exe
npm run build:helper         # Swift sidecar (macOS host only)
```

- `scripts/tauri.mjs` injects `--features <feature-union.txt>` for `build` /
  `dev` unless you pass `--features` / `-f` yourself. Cargo's own
  `default = []` stays toolchain-free for CI and tests.
- **Plain `cargo build` / `cargo run` (debug) compiles with `devUrl`
  (`http://localhost:1420`) baked in and silently overwrites the debug exe**
  — it shows `ERR_CONNECTION_REFUSED` with no Vite running. Use
  `npm run tauri -- build --debug --no-bundle` for a GUI exe.
- `generate_context!` expands inside `lib.rs`; even `cargo test --lib` fails
  without `dist/`. In a fresh worktree run `npm run build` or copy `dist/`.
- First full release build can exceed 60 min (resume is incremental).
  Debug exe size tracks the feature set (~56 MB engines-only, ~100 MB full
  union with debuginfo) — never read completeness from size.

## Gates

Run from `src-tauri/` unless noted:

```bash
cargo fmt --check
cargo clippy --all-targets -- -D warnings          # NOT --lib alone
cargo test                                         # default + doctests
cargo test --features mcp                          # + MCP tool tests
# for each feature touched:
cargo clippy --all-targets --features <f> -- -D warnings
cargo test --features <f>
# per-feature sweep (what CI feature-matrix runs):
cargo hack test --each-feature --lib --keep-going --exclude-features whisper,parakeet,fastconformer
# shared-dependency pairs:
for f in gestures,vision camera,vision document,snippet-pdf snippet,snippet-onnx; do
  cargo clippy --all-targets --features "$f" -- -D warnings
done
```

Frontend (app root): `npm run build`, `npm run test:model`,
`npm run check:builder-types`, `npm run test:ui` (Playwright; loopback dev
server on `127.0.0.1:1420`).

CI (monorepo root `.github/workflows/build-nvoos-dictate.yml`):
`rust` (windows/ubuntu/macos: fmt, clippy, `cargo test`, `cargo test
--features mcp`; macOS builds + `--check`s the sidecar and runs the
headless `--mcp` engine probe), `feature-matrix` (cargo-hack clippy + tests
+ pairs + document tests), advisory `engine-matrix`, `windows-bundle`
(complete union debug exe + boot smoke), `boot-smoke` (universal macOS app,
both slices). The standalone mirror has no workflows — run the gates
locally (see [`release-and-standalone.md`](release-and-standalone.md)).

## Toolchain traps (learned the hard way)

- **`whisper` builds:** need CMake on PATH (VS-bundled CMake works:
  `/c/Program Files/Microsoft Visual Studio/2022/Community/Common7/IDE/CommonExtensions/Microsoft/CMake/CMake/bin`)
  and libclang (`LIBCLANG_PATH=/c/Program Files/LLVM/bin`,
  `winget install LLVM.LLVM`). `WHISPER_DONT_GENERATE_BINDINGS=1` is
  Linux-only (checked-in bindings are glibc-specific).
- **`whisper` + any `ort` feature without `silero-vad` does NOT link**
  (LNK2038 /MT vs /MD). Having `silero-vad` in the set makes it link. The
  complete union includes it — do not drop it.
- **Vendored `whisper.cpp` is trimmed** (no `bindings/`); its CMakeLists
  has the `configure_file(bindings/javascript/…)` line removed. Do not
  restore it. Stale CMake cache can mask the issue locally — delete
  `target/{debug,release}/build/whisper-rs-sys-*`.
- **`ort` / `ort-sys` are pinned `=2.0.0-rc.9`** (let them drift to rc.13 →
  233 errors). `ort` rc.9 pairs with `ndarray` 0.16; use the `ndarray16`
  alias (silero-vad holds 0.15).
- **`ort-sys` download cache** is per-user `dfbin/` outside `target/`, with
  a 1800 s timeout and no retry. CI caches and warms it.
- **ort-sys rc.9 + rustc 1.100 on Windows:** pre-create
  `target/debug/{examples,deps}` and `target/debug/build/{examples,deps}`
  or `ort-sys`'s build script panics (`build.rs:109`, NotFound). CI does
  this in `windows-bundle` / `feature-matrix`.
- **`plugins.updater` block is mandatory** in `tauri.conf.json` (endpoints
  + `pubkey`, `""` for unsigned dev builds). Without it the app panics at
  boot with `PluginInitialization("updater", …)`.
- **MSYS quoting:** `%VAR%`/`$var` inside `cmd`/`powershell -Command` get
  mangled — write a `.ps1` file and run `powershell -NoProfile
  -ExecutionPolicy Bypass -File x.ps1`. `cmdkey //list | findstr nvoos`
  (double slash) is the credential-store check. `tasklist //FI …`,
  `taskkill //IM … //F` likewise.
- **A running app locks the exe** — kill before `cargo build`/`test`.
- **`pdfium.dll`** (feature `document`) is fetched by
  `scripts/fetch-pdfium.ps1` (pinned sha256, gitignored, staged by
  `build.rs`). Bundle `resources/` as a directory in
  `tauri.windows.conf.json` — a file-level resource breaks clean checkouts
  (`ResourcePathNotFound`). Tests bind via
  `pdf::bind_from_manifest_resources()`.
- **Do not rely on `generate_context!`** without `dist/`; do not edit
  `src-tauri/gen/schemas/**`.
