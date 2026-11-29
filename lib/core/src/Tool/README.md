# Tools

## Purpose

Framework-agnostic tool implementations — the engine's capability surface —
where each file wraps exactly one action behind a JSON-schema-described slug.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Loaded by** | `includes/bootstrap/oos-bridge.php` via `ToolRegistry::register()` |
| **Optional dependencies** | none — external services are reached through domain contracts |

## Public Surface

The folder's external contract is the **tool slug** registered with
`Nvoos\Core\Application\Tool\ToolRegistry`, plus its parameter schema. The
classes are internal; renaming a slug is a breaking change.

### Base classes

| Symbol | File | Purpose |
|---|---|---|
| `AbstractTool` | `AbstractTool.php` | Canonical-envelope helpers (`success`, `collection`, `emptyResult`), parameter readers, error shortcuts |
| `AbstractResultTool` | `AbstractResultTool.php` | Typed surface — subclasses implement `executeResult(): ToolResult`; `execute()` stays final |
| `AbstractCompletionTool` | `AbstractCompletionTool.php` | Shared completion-provider plumbing for the `*CompletionTool` siblings |
| `AbstractClientSideTool` | `AbstractClientSideTool.php` | Client-side (browser) tools — the server validates parameters only |
| `AbstractHuggingFaceTool` | `AbstractHuggingFaceTool.php` | Shared HuggingFace auth and GET helper |
| `AbstractQmsTransitionTool` | `AbstractQmsTransitionTool.php` | Guarded QMS lifecycle transitions |
| `AbstractVideoTool`, `AbstractVideoCompletionTool` | `AbstractVideo*.php` | Shared video generation and processing bases |
| `AbstractProductVariantTool` | `Ecommerce/AbstractProductVariantTool.php` | Shared product-variant selection |

### Tool categories

`find src/Tool -name '*Tool.php' ! -name 'Abstract*' | wc -l` currently reports
677 concrete tools and 9 abstract bases (8 at the root, 1 in `Ecommerce/`).

| Folder | Tools | Scope |
|---|---|---|
| `Calendar/` | 26 | Calendar and event operations |
| `ChatChannels/` | 58 | Messaging channels — SMS, email, WhatsApp, contacts |
| `Classroom/` | 27 | Education and classroom workflows |
| `Cloudways/` | 63 | Cloudways hosting operations |
| `Crm/` | 15 | CRM records, companies, interactions, engagement scoring |
| `Database/` | 12 | Query and schema helpers |
| `Ecommerce/` | 26 | Products, orders, and inventory |
| `Fnb/` | 23 | Food-and-beverage menu and order flows |
| `GTmetrix/` | 23 | Performance reporting |
| `Math/` | 9 | Symbolic math, matrices, logic gates |
| `Orchestration/` | 35 | Agent delegation, teams, workflows |
| `ProjectManagement/` | 0 | Supporting value types (`ProjectRow`, `TaskRow`, `Vocabulary`) — the tools live at the root |
| `Regulatory/` | 50 | Regulatory and compliance document workflows |
| Root | 310 | Cross-cutting tools — content, media generation, cache, jobs, search, settings |

Counts were re-derived from the tree on 2026-11-30. The folder is the
authority; re-run the command above instead of trusting the table.

## Inputs / Outputs / Neighbors

- **Reads from:** injected domain contracts only — `ContentStoreInterface`, `SettingsStoreInterface`, `FileStoreInterface`, `HttpClientInterface`, and peers.
- **Writes to:** nothing directly; returned data is persisted by the host adapter.
- **Upstream callers:** `Application/Tool/ToolRegistry` (registration, execution, guards).
- **Downstream collaborators:** `Domain/` and, through contracts, `Infrastructure/`.

## Conventions

- One tool per file, one responsibility per tool.
- Extend `AbstractTool` for the canonical envelope, or `AbstractResultTool` when the tool should speak typed results.
- Constructor injection only; no globals, no service locators, no framework symbols.
- Tools never invoke other tools — composition belongs to the orchestrator.
- The slug and parameter schema are the published contract; change them only with a back-compat alias.

## Tests

```bash
vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Unit/Tool/
vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Integration/Tool/
```

Run from `lib/core/`.

## Also Load

- [`../Domain/Contract/ToolInterface.php`](../Domain/Contract/ToolInterface.php)
- [`../Domain/Contract/ToolResultInterface.php`](../Domain/Contract/ToolResultInterface.php)
- [`../Domain/Contract/ContentStoreInterface.php`](../Domain/Contract/ContentStoreInterface.php)
- [`AbstractTool.php`](AbstractTool.php)
- [`../../../../.context/tool-registry.md`](../../../../.context/tool-registry.md)
- [`../../../../docs/project/proposals/cross-platform-extraction-architecture.md`](../../../../docs/project/proposals/cross-platform-extraction-architecture.md)
