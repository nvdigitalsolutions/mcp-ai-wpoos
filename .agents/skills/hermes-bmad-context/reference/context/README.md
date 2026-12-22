# `.context/` files (synced view)

These are the NV oOS GSD context files, synced from the repo's `.context/`
directory (repo = source of truth; this is a read-only view on the host).

Load **only** the files a BMAD role cites in its `.yaml` — don't read all 15.

| File | Covers |
|---|---|
| `conventions.md` | naming, coding conventions, Unix Theory P0–P7 |
| `security-checklist.md` | security rules for each subsystem |
| `rest-api.md` | REST endpoint conventions |
| `tool-registry.md` | the tool registry + authoring rules |
| `testing.md` | PHPUnit / test-suite conventions |
| `oos-engine.md` | nvoos/core engine contracts |
| `pro-vs-base.md` | base vs Pro addon behaviour |
| `polyglot-boundary.md` | polyglot boundary doctrine |
| `media-worker.md` / `media-worker-py.md` | the media workers |
| `chat-ui.md` | chat UI (assets/js/chat.js) |
| `image-identification.md` | image-identification conventions |
| `settings-storage.md` | options/meta/transient storage |
| `cross-platform-extraction.md` | portability extraction rules |
| `README.md` | this index + the GSD context-engineering intent |

Sync: `bin/hermes-222-sync-bmad-context.sh` copies `.context/*.md` here (and
`.bmad/` to `reference/bmad/`) over SSH. Re-run after editing `.context/`.
