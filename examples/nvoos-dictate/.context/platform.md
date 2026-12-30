# Platform Layer — Windows, macOS, Linux, Windows & Console

## Support matrix

| Platform | Status | Key facts |
|---|---|---|
| Windows | Primary | WH_KEYBOARD_LL hook + GetAsyncKeyState fallback; WASAPI loopback meetings; Windows Credential Manager store; NSIS + MSI bundles |
| macOS | Supported (ADRs 0004) | macOS 13+ (Ventura through Sequoia), universal binary arm64+x86_64; toggle combo default `Command+Option+Space`; CGEventTap hold-PTT opt-in; ScreenCaptureKit sidecar; notarized DMG |
| Linux | Secondary | toggle via global-shortcut (X11); Wayland limits; no meeting system audio |

Docs: `docs/macos-port-plan.md`, `docs/ptt-matrix.md`,
`docs/ptt-matrix-macos.md`, `docs/decisions/0004-macos-platform-adaptations.md`.

## Windows specifics

- **PTT hook** (`hotkey/win_hook.rs`, `fallback.rs`): must swallow BOTH the
  key-down and key-up pair (auto-repeat downs stay swallowed) or Windows
  gets stuck-Alt. On exit with a pending swallow, inject a synthetic key-up
  via `SendInput` after `UnhookWindowsHookEx`
  (`release_pending_swallow`/`take_pending_swallow`).
- Hook state is process-global; tests serialize on `TEST_LOCK` and use the
  injectable key table (`alone_from_state`). Do not loosen the swallow-pair
  assertion.
- **Per-app cleanup category** from process name (`config.rs`
  `AppCategory::from_process_name`); macOS uses bundle ids
  (`from_bundle_id`).
- **Clipboard** (`paste/clipboard.rs`): snapshot every format as raw bytes,
  write transcript with `ExcludeClipboardContentFromMonitorProcessing` +
  `CanIncludeInClipboardHistory = 0`, send real Ctrl+V, restore after
  `paste.restore_delay_ms` unless the sequence changed
  (`GetClipboardSequenceNumber`). `CF_BITMAP`/palette/metafiles are not
  copyable → counted in `partial_formats`. 64 MiB snapshot cap.
- **Credentials** (`storage/win_cred.rs`): `CredReadW`/`CredWriteW`/
  `CredDeleteW` with `CRED_PERSIST_LOCAL_MACHINE`, not the `keyring` crate
  on Windows (keyring 3.6.3 uses `CRED_PERSIST_ENTERPRISE`, which
  unelevated apps cannot read back). Verify read-back after every write;
  `cmdkey //list | findstr nvoos` confirms.
- **Meetings**: WASAPI loopback (`meetings/loopback.rs`).
- **PDFium**: `pdfium.dll` beside exe / under `resources/`; staged by
  `build.rs` and `scripts/fetch-pdfium.ps1`; shipped via
  `tauri.windows.conf.json` directory resource.

## macOS specifics

- Default PTT is the permission-free **toggle combo**
  (`Command+Option+Space`, `hotkey.ptt_mode = toggle`); hold-PTT uses
  CGEventTap (`hotkey/macos_event_tap.rs`) and needs Accessibility + Input
  Monitoring. Pasting uses CGEventPost (`paste/macos_cgevent.rs`).
- `mac-helper/` is a Swift ScreenCaptureKit sidecar
  (`Sources/nvoos-audio-helper/{EntryPoint,Capturer,Output,Snipper}.swift`):
  system audio on macOS 14.2+ (mic-only fallback), Apple Vision OCR
  (`screenshot`/`ocr` one-shot subcommands), `--check` smoke. Built by
  `npm run build:helper` (`scripts/build-helper.mjs`), bundled as
  `externalBin` `binaries/nvoos-audio-helper-<triple>`; universal build via
  `NVOOS_HELPER_ARCH=universal`.
- Tauri bundle executable is the Cargo binary name
  `Contents/MacOS/nvoos-dictate` (not productName `NV oOS Cognition`) —
  read `CFBundleExecutable`/`find … -perm -u+x`.
- TCC grants (mic, Screen Recording, Accessibility, Input Monitoring) need
  a human at the GUI. `screencapture -x` produces no image on GitHub macOS
  runners (best-effort evidence only).
- Signing: `APPLE_*` env vars must be exported only when the secrets
  actually exist (empty strings make the Tauri CLI treat signing as
  configured); otherwise ad-hoc. Entitlements: `entitlements.plist`.
- Local unsigned builds: `xattr -dr com.apple.quarantine "NV oOS
  Cognition.app"`.

## Window & capability model

| Window label | Purpose | Capability | Notes |
|---|---|---|---|
| `main` | Settings/status/history tabs | `core:default`, `opener:default`, `dialog:default` | build in `tauri.conf.json` |
| `overlay` | dictation capsule | `core:default` | focusless, transparent, always-on-top, skip taskbar; created hidden by `ensure_overlay` |
| `snippet` | full-screen region selection | `core:default` | pointer-owning; created hidden by `ensure_snippet_window` |
| `nvoos-console` | Complete Velocity console | `core:default` | top-level first-party window started by `ensure_nvoos_console_window`; **no `remote` block** |

Rules: least-privilege capability files; privileged commands call
`main_window_only`; no new capability grants unless unavoidable. The console
window is top-level (not an iframe) because WebView2 blocks third-party
cookies and the console's WordPress cookie login fails inside a frame.
`on_navigation` allows only the configured origin; foreign origins open in
the system browser (`opener`), popups denied. `check_spa` runs in Rust
(webview CSP cannot fetch), 8 s timeout, `redirect: none`, HTTPS +
localhost only; 2xx–4xx counts as reachable. `validate_spa_url` is a pure
fn with security tests.

## PTT / hotkey stopped working — runbook

Do not blame the most recent diff first: the hook path (`hotkey/`,
`dictation.rs`) is isolated. Check
`git diff <base>...HEAD -- src-tauri/src/hotkey/` — empty means untouched.

1. **Instances:** `tasklist //FI "IMAGENAME eq nvoos-dictate.exe"` — kill
   all stale instances (`taskkill //IM nvoos-dictate.exe //F`) and relaunch
   one. Multiple instances hold the hook / trigger single-instance focus.
2. **Config:** `config.json` `hotkey.ptt_key` = `RAlt` (Windows default) and
   `hotkey.ptt_mode` = `hold`; macOS uses `toggle` + `ptt_combo`.
3. **Hook health (Diagnostics → Push-to-talk hotkey):** listener
   `running` (green), heartbeat age small, callback count increments when
   tapping RAlt. Flat callbacks = hook not receiving events.
4. **Engine, not hook:** if callbacks fire but nothing pastes, the configured
   engine/model is not installed (Diagnostics → Speech engine `not
   installed`) or the feature is not compiled into the build.
5. **Stuck-Alt:** close cleanly so `release_pending_swallow` injects the
   synthetic key-up, or tap RAlt again.
