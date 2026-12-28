# Frontend — React Webview, IPC Bridge, Playwright

## Entry & routing

- `index.html` → `src/main.tsx` → `src/App.tsx`.
- `App.tsx` reads `windowKind()` (`main` | `overlay` | `snippet`) from the
  URL query (`?window=overlay`, `?window=snippet`).
  - `overlay` → `OverlayView` (dictation capsule; no status polling).
  - `snippet` → `SnippetView` (self-contained selection UI).
  - `main` → tab shell: **Status** (Home), **NV oOS** (Assistant),
    **History**, **Meetings**, **Builder** (only when the `builder` feature
    is compiled in), **Diagnostics**, **Settings**.
- The console (`nvoos-console`) window is a separate top-level window that
  loads the configured remote URL — it does not render this bundle.

## Views (`src/views/`)

| File | Tab / window | Owns |
|---|---|---|
| `Home.tsx` | Status | system card, live dictation/mic controls, camera preview + detections, "Ask your words" memory panel, Document OCR panel, Capture Studio start, "Check" for NV oOS reachability |
| `Assistant.tsx` | NV oOS | configured console URL + "Open NV oOS Console" (`open_nvoos_console`) |
| `History.tsx` | History | local transcript list/search/export |
| `Meetings.tsx` | Meetings | meeting record/transcribe/delete, summaries |
| `Builder.tsx` | Builder | read-only `nvoos.builder.stats/1` panel, progress/cancel, open/reveal/purge |
| `Diagnostics.tsx` | Diagnostics | mic level meter, hook health, engine/model install, credentials presence, last-dictation stats, feature diagnostics cards, copy JSON report |
| `Settings.tsx` | Settings | all `Settings` sections (hotkey, engine/models, cleanup/providers, NV oOS, audio, camera/vision, gestures, snippet, document, memory, capture, spa URL) |
| `Overlay.tsx` | overlay | live dictation state capsule |
| `Snippet.tsx` | snippet | frozen-frame preview + selection rect + Esc |

## IPC bridge (`src/lib/ipc.ts`)

- `src/lib/ipc.ts` is a **typed mirror** of `src-tauri/src/ipc.rs`:
  `api.*` wrappers call `invoke('<command>', payload)`; `on*` helpers call
  `listen('<event>', handler)` and return `UnlistenFn`.
- Every `Settings`, `StatusInfo`, diagnostics and row interface in
  `ipc.ts` must match the Rust serde shapes **exactly** (serde renames,
  optional fields, enum casing). When you add a Rust settings field or
  command:
  1. update `ipc.rs` (and `config.rs` for settings),
  2. update the `Settings` / `StatusInfo` interface in `ipc.ts`,
  3. update the owning view,
  4. add/adjust a test.
- The webview never caches state, applies business rules, persists, or
  performs network I/O. All privileged work is in Rust behind IPC.
- No secrets cross IPC — only booleans like `nvoos_credential_stored`,
  `openai_key_stored`, `wp_app_password_stored`.
- CSP (`tauri.conf.json`): `default-src 'self'; connect-src ipc:
  http://ipc.localhost; font-src 'self' data:; img-src 'self' data:;
  style-src 'self' 'unsafe-inline'`. Do not add a remote origin; use Rust
  (`reqwest`) for any network check.

## Builder view model (`src/lib/builderModel.ts`)

- Pure formatting/derivation from `nvoos.builder.stats/1` — no metrics of
  its own. Keep it dependency-free so `node --test` can run it.
- Tested by `tests/builderModel.test.ts` (`npm run test:model`, Node ≥ 22.18
  strips TypeScript). The test lives outside `src/` because `tsconfig.json`
  includes only `src/` and the app ships no `@types/node`.
- `npm run check:builder-types` checks the schema types against the
  published schema (`docs/schemas/nvoos.builder.stats.v1.schema.json`).
- The GUI is structurally incapable of quoting transcript text — there is
  no `include_quotes` field/setting/IPC path.

## Styling

- `src/styles.css` — plain CSS, local design tokens in `:root` (dark,
  NDS-adjacent; brand cyan `#25cbe7` and lightened purple `#9d7bff` for AA
  text contrast). No CDN fonts/assets; `font-src 'self' data:`.
- Accessibility matters: labelled controls, `aria-valuetext` on progress,
  aria-live announcements for phase changes, focus moves on completion,
  tables with captions + scoped headers, never colour-only encoding.

## Tests

- Playwright: `e2e/playwright.config.ts` (`baseURL`
  `http://127.0.0.1:1420`, starts Vite itself on IPv4, `reuseExistingServer`).
  Specs `e2e/smoke.spec.ts`, `e2e/builder.spec.ts` mock Tauri IPC — no Rust
  backend needed for UI logic.
- `npm run test:ui` runs `playwright test --config e2e/playwright.config.ts`.
  If the machine blocks loopback, the browser cannot reach `:1420` —
  treat as environment, not app, failure.
- `npm run build` (tsc `--noEmit` + Vite) is the type/build gate. There is
  no JS lint script; match surrounding style (tabs, single quotes).
- When touching a view, keep it renderable with mocked `api` data so the
  Playwright smoke can cover it.

## Do / don't

- Do keep views thin and state in Rust.
- Do keep `ipc.ts` and `ipc.rs` in lock-step in the same change.
- Do not add remote fetches, secret values, `innerHTML` of model text, or
  business logic to the webview.
- Do not render a feature control when its `*_available` status is false.
