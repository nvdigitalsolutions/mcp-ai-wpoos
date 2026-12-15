# Domain Contracts

## Purpose

Holds every interface the oOS core engine exports — pure contracts with zero implementation — so that tools, providers, and platform adapters can depend on stable abstractions regardless of the host framework (WordPress, Laravel, CraftCMS).

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ (readonly classes, enums, fibers, named arguments) |
| **Dependencies** | none (zero external contract dependencies) |
| **Optional dependencies** | none |

## Public Surface

| Symbol | File | Used by |
|---|---|---|
| `ErrorFactoryInterface` | `ErrorFactoryInterface.php` | Every tool, provider, and service — canonical error envelope |
| `ContentStoreInterface` | `ContentStoreInterface.php` | Read/write tools (`GetPostTool`, `CreatePostTool`, etc.) |
| `ProductCatalogInterface` | `ProductCatalogInterface.php` | Commerce tools and the catalogue migrator; implemented by a WooCommerce, Laravel or Shopify adapter |
| `AuthProviderInterface` | `AuthProviderInterface.php` | `GetUserInfoTool`, agentic loop auth context |
| `TeamServiceInterface` | `TeamServiceInterface.php` | Team console pages (`TeamController`), org tools |
| `ProfessionRepositoryInterface` | `ProfessionRepositoryInterface.php` | Profession console pages, `list_professions` / `get_profession` |
| `ProfessionWriteInterface` | `ProfessionWriteInterface.php` | `save_profession` — optional; only runtimes with a writable catalogue implement it |
| `SettingsStoreInterface` | `SettingsStoreInterface.php` | All provider clients (API keys, base URLs) |
| `FileStoreInterface` | `FileStoreInterface.php` | `SearchAttachmentsTool`, image/audio generation tools |
| `CacheStoreInterface` | `CacheStoreInterface.php` | Domain-owned cache contract with transient-style API |
| `QueueClientInterface` | `QueueClientInterface.php` | Async tool execution, cron scheduling |
| `EventDispatcherInterface` | `EventDispatcherInterface.php` | Domain-owned event dispatcher with filter semantics |
| `HttpClientInterface` | `HttpClientInterface.php` | Domain-owned HTTP client contract |
| `MjmlCompilerInterface` | `MjmlCompilerInterface.php` | `GenerateEmailTemplateTool` — optional; only runtimes with a JS engine or MJML sidecar implement it |
| `HarnessProfileProviderInterface` | `HarnessProfileProviderInterface.php` | `ScopeMemoryTool` — optional; the WordPress adapter wraps `WP_MCP_AI_Harness_Profile`, a runtime without harness storage omits it |
| `ConceptRulerStoreInterface` | `ConceptRulerStoreInterface.php` | `ConceptRulerScorer` hosts and the Pro `WP_MCP_AI_Concept_Ruler_Store` — one ruler per concept, `null` when absent or malformed |
| `ToolInterface` + 5 sub-interfaces | `ToolInterface.php` | Every tool in `../../Tool/` |

## Inputs / Outputs / Neighbors

- **Reads from:** nothing — contracts only.
- **Writes to:** nothing.
- **Upstream callers:** `Application/`, `Infrastructure/`, `Tool/`
- **Downstream collaborators:** `lib/wordpress-adapter/src/Adapter/` (WordPress implementations)

## Conventions

- Files contain **only** `interface` declarations and PHPDoc.
- **No** WordPress references anywhere — these describe abstractions that adapters implement.
- `null` means "not found"; never `false` or framework-specific error types.
- Return types use `mixed` where the concrete type varies by adapter.

## Tests

Interfaces are tested through their adapter implementations. See `lib/wordpress-adapter/tests/`.

## Also Load

- [`.context/conventions.md`](../../../../.context/conventions.md)
- [`docs/proposals/cross-platform-extraction-architecture.md`](../../../../../docs/proposals/cross-platform-extraction-architecture.md)
