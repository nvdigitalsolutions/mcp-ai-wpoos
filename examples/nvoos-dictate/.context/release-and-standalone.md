# Release, Versioning & the Standalone Mirror

## Standalone vs monorepo

```
monorepo:  nvdigitalsolutions/mcp-ai-wpoos
           └── examples/nvoos-dictate/        ← source of truth
                    │  one-way sync (flat root commit, force-push main)
                    ▼
standalone: nvdigitalsolutions/nvoos-cognition   ← public source-visible mirror
```

- `sync-nvoos-cognition.yml` snapshots the `examples/nvoos-dictate` subtree
  as one root commit and force-pushes it to the mirror's `main` on pushes
  to `main` / `alpha-working`. Do not commit to the mirror; develop in the
  monorepo (or in this folder when it is checked out standalone).
- The mirror carries the proprietary `LICENSE.txt` / `NOTICE.md`; it is
  source-visible, not open source.
- **What is NOT in the mirror** (monorepo-root paths; keep docs from linking
  them): `docs/project/proposals/*` (design proposals — cite the number in
  prose), `bin/assemble-capture-session.mjs` (GPL-3.0 script, intentionally
  excluded — Capture Studio assembly needs the monorepo or the user's own
  FFmpeg command), `docs/videos/CAPTURE_WORKFLOW.md`, root `.github/workflows`
  (CI/publish/mirror workflows live only in the monorepo), and root skills
  under `.agents/skills/` (this folder's `.agents/skills/` is the standalone
  copy).
- The standalone repo has **no CI workflows**. Run the gates locally
  (`build-and-gates.md`). Release builds still come from the monorepo
  workflow; the mirror receives the published installers only.

## Versioning

Single version, all five files move together:

1. `package.json` → `version`
2. `package-lock.json` → root `version` **and** `packages[""].version`
3. `src-tauri/tauri.conf.json` → `version`
4. `src-tauri/Cargo.toml` → `[package] version`
5. `src-tauri/Cargo.lock` → the `nvoos-dictate` package entry (`cargo check`
   or an explicit edit refreshes it)

Current version: **0.6.0** (verified 2026-12-28). Technical identifiers stay
`nvoos-dictate`; product name is **NV oOS Cognition**.

## Release flow (monorepo)

1. Land changes on `alpha-working` with `CHANGELOG.md` + version bump.
2. Tag from the commit that carries the bump: `nvoos-dictate-vX.Y.Z`.
3. `publish-nvoos-dictate.yml`:
   - resolves the feature union from `scripts/feature-union.txt`,
   - runs `scripts/fetch-pdfium.ps1` on Windows,
   - builds with the **complete union**, verifies the binary contains the
     union markers (e.g. `nvoos.capture.session/1`), and fails otherwise,
   - creates a **draft** GitHub release with Windows NSIS + MSI, a universal
     macOS DMG and the updater `latest.json`.
4. Publish the draft, then dispatch `mirror-nvoos-cognition-release.yml`
   with the tag (from `alpha-working`) to copy `*.exe`, `*.msi`, `*.dmg`,
   `latest.json`, `*.sig` to the mirror release.
5. `latest.json` and `tauri.conf.json` endpoints stay pointed at the
   monorepo feed (`nvoos-dictate-v{{current_version}}/latest.json`) — the
   mirror copies installers, not the update channel.

Tag-triggered runs evaluate the workflow file from the tag's commit — move
the tag to the corrected tip and re-push to re-run. `workflow_dispatch` on
Publish validates the build without a tag (release job skipped).

## Release checklist

- [ ] Gates green (Rust matrix + feature sweep + frontend build/tests).
- [ ] `CHANGELOG.md` entry for the version (Added / Changed / Fixed).
- [ ] Version bumped in all five files; `package-lock.json` checked
      explicitly (it drifted once).
- [ ] `scripts/feature-union.txt` includes every shipped opt-in feature.
- [ ] `NOTICE.md` accurate for new crates/models.
- [ ] Release builds carry the complete union (verify markers/probe).
- [ ] Apple signing secrets exported only when present; unsigned builds
      documented.
- [ ] Tag `nvoos-dictate-vX.Y.Z`; publish draft; dispatch mirror release.

## Updater config rule

`src-tauri/tauri.conf.json` MUST keep the `plugins.updater` block
(`endpoints` + `pubkey`; `pubkey: ""` = unsigned dev builds). Removing it
panics the app at boot:

```
PluginInitialization("updater", "Error deserializing 'plugins.updater' …
invalid type: null, expected struct Config")
```
