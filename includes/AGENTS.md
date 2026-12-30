# includes/ — base plugin PHP

Base plugin behaviour: bootstrap, tool registry, REST/MCP endpoints, security classes,
assistants, chat, integrations, OKF, crawler, bridge.

## Read first (when editing here)

- `.context/conventions.md` + `.context/security-checklist.md` (always).
- The folder's own `README.md` — every PHP-bearing subdirectory ships one (55 in this tree);
  it states the folder's purpose, public surface, neighbours and which `.context/*.md` files
  to load alongside. Convention: `docs/developer/folder-readme-convention.md`.
- Subsystem files as needed: `.context/tool-registry.md` (tools), `.context/rest-api.md`
  (REST), `.context/chat-ui.md` (front end), `.context/testing.md` (tests),
  `.context/settings-storage.md` (options/tables), `.context/oos-engine.md` (OOS bridge).

## Commands

- Tests: `bash bin/run-tests-docker.sh tests/test-foo.php` (see `CLAUDE.md` → Build & Test Commands).
- Folder README gate: `composer run docs:check-folder-readmes`.

## Boundaries

- PHP 8.1 floor for the base plugin tree (Pro is 8.2+).
- Base code must not depend on Pro (`addons/pro/`) or optional third-party plugins.
- Tool classes follow the canonical return envelope and two-gate sanitisation (`CLAUDE.md`).
- After adding a new `includes/<folder>/`, add its `README.md` (folder README convention).
