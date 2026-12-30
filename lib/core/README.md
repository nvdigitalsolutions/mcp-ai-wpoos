# nvoos/core

![nvoos/core](assets/banner.svg)

Framework-agnostic AI orchestration engine — the agentic loop, tool registry,
provider routing, and SSE streaming that the NV oOS platform adapters host.

## Purpose

Own exactly one thing: the platform-neutral engine. Every side effect — storage,
HTTP, queues, auth, clock — is reached through a domain contract, so the same
engine runs on WordPress, Laravel, and CraftCMS without a host conditional in
the core.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package (`type: library`) |
| **Licence** | MIT |
| **PHP target** | 8.2+ |
| **Runtime dependencies** | none beyond PHP (`composer.json` requires only `php: ^8.2`) |
| **Optional packages** | `nvoos/wordpress-adapter`, `nvoos/laravel-adapter`, `nvoos/craft-adapter` |

The `nvoos/core` package is published from the `nvoos-core` mirror, which is
force-pushed from a `git subtree split` of this directory whenever it changes.
Mirror commit SHAs therefore do not match the monorepo's — never cross-reference
them across the two repositories.

## Public Surface

| Entry point | Symbol | Used by |
|---|---|---|
| Agentic loop | `Application\Chat\ChatOrchestrator` | `includes/bootstrap/oos-bridge.php`, Laravel app skeleton |
| Tool lifecycle | `Application\Tool\ToolRegistry` | orchestrator, every adapter |
| Provider routing | `Application\Provider\ProviderRouter` | orchestrator |
| Skills | `Application\Skill\SkillRegistry` | orchestrator |
| Workflows | `Application\Workflow\WorkflowExecutor` | workflow tooling |
| Ports | `Domain\Contract\*Interface` (123) | adapters, infrastructure, tools |
| Typed tool result | `Domain\ValueObject\ToolResult` | typed tools, registry edge |

Counts below were re-derived from the tree on 2026-11-30. Each layer's
`README.md` is the authoritative map.

## Layout

| Layer | Folder | Contents |
|---|---|---|
| Domain | `src/Domain/` | 256 files — 123 contracts, 28 entities, 21 value objects, 11 typed errors, 17 events, plus decision/MCP/OKF/QMS/security/service helpers |
| Application | `src/Application/` | 45 files in 13 subfolders — `ChatOrchestrator`, `ProviderRouter`, `ToolRegistry`, `SkillRegistry`, `WorkflowExecutor`, guards |
| Infrastructure | `src/Infrastructure/` | 32 files in 13 subfolders — 16 provider clients plus an abstract base, `SseHandler`, `CostCalculator`, JSON-backed stores |
| Tool | `src/Tool/` | 726 files — 677 concrete `*Tool` classes and 9 abstract bases; 13 category folders plus root-level tools |
| Support | `src/Support/` | 3 primitives — `DateBound`, `Json`, `Text` |

## Inputs / Outputs / Neighbors

- **Reads from:** nothing at boot. Settings arrive through `SettingsStoreInterface`, HTTP through `HttpClientInterface`, files through `FileStoreInterface`.
- **Writes to:** nothing directly; returned envelopes and emitted events are persisted or dispatched by the host adapter.
- **Upstream callers:** `lib/wordpress-adapter/`, `lib/laravel-adapter/`, `lib/craft-adapter/`, `includes/bootstrap/oos-bridge.php`.
- **Downstream collaborators:** none outside PHP and the package's own domain contracts.

## Conventions

- No WordPress symbols anywhere under `src/` — `bin/check-domain-purity.php` enforces the boundary.
- Domain owns the interfaces; Application orchestrates; Infrastructure implements; Tool adapts capabilities.
- `execute()` returns the canonical envelope; typed tools extend `AbstractResultTool` and return a `ToolResult`.
- One tool per file, one responsibility per tool.
- Constructor injection only — no service locators, no globals, no static registries.

## Typed Tool Results

Tools have two surfaces. The untyped one (`ToolInterface::execute()`) is the
legacy contract used by the registry pipeline. The typed one
(`ToolResultInterface::executeResult()`) returns a `ToolResult` ADT — success
with a payload, or failure with a `DomainError`.

```php
use Nvoos\Core\Tool\AbstractResultTool;
use Nvoos\Core\Domain\ValueObject\ToolResult;

final class MyTool extends AbstractResultTool {

	public function getSlug(): string { return 'my_tool'; }
	public function getName(): string { return 'My Tool'; }
	public function getDescription(): string { return 'Does one thing.'; }
	public function getParametersSchema(): array { return array( 'type' => 'object' ); }

	public function executeResult( array $arguments = array(), array $context = array() ): ToolResult {
		$name = $this->optionParam( $arguments, 'name' )
			->map( static fn( $v ) => trim( (string) $v ) )
			->getOrElse( 'world' );

		return ToolResult::success( "Hello, {$name}.", array( 'name' => $name ) );
	}
}
```

`execute()` is inherited and final: it converts the result to the canonical
envelope on success and to the platform error (`WP_Error` in WordPress) on
failure, so guards, waterfalls, observers, and the canonical-envelope sniff keep
working unchanged.

Typed helpers on the base class:

| Helper | Replaces | Behaviour |
|---|---|---|
| `optionParam()` | `requireParam()` | `Option` — distinguishes absent from present-but-falsy |
| `authorize()` | `requireCapability()` | Throws `AccessDeniedException`; the registry converts it |
| `validationFailure()` | `errors->validationFailed()` | `ToolResult` failure with the same payload (422 + field errors) |
| `unwrapResult()` | — | `ToolResult` → legacy envelope or platform error |

At the registry edge, `ToolRegistry::executeResult()` returns a `ToolResult`
for any tool (typed or legacy), and `ToolRegistry::toResult()` is the only
place a platform error becomes a `DomainError`.

## Usage

```php
use Nvoos\Core\Application\Chat\ChatOrchestrator;
use Nvoos\Core\Application\Provider\ProviderRouter;
use Nvoos\Core\Application\Tool\ToolRegistry;

$toolRegistry   = new ToolRegistry( $errorFactory, $eventDispatcher );
$providerRouter = new ProviderRouter( $settingsStore, $httpClient, $requestFactory );
$orchestrator   = new ChatOrchestrator( $toolRegistry, $providerRouter, $eventDispatcher, $errorFactory );

$response = $orchestrator->handleChat( $messages, $options );
```

## Tests

```bash
cd lib/core
composer test              # phpunit tests/Unit
composer test:with-config  # full phpunit.xml.dist
composer lint              # phpstan
composer ci                # both
```

Unit suites mirror the layers under `tests/Unit/{Application,Domain,Infrastructure,Support,Tool}`;
integration suites live under `tests/Integration/{Okf,Tool}`.

## Also Load

- [`src/Domain/README.md`](src/Domain/README.md) — ports, entities, events, errors
- [`src/Application/README.md`](src/Application/README.md) — orchestrator and guards
- [`src/Infrastructure/README.md`](src/Infrastructure/README.md) — clients and stores
- [`src/Tool/README.md`](src/Tool/README.md) — the capability surface
- [`src/Support/README.md`](src/Support/README.md) — shared primitives
- [`../README.md`](../README.md) — monorepo package index and sync workflows
- [`../../.context/cross-platform-extraction.md`](../../.context/cross-platform-extraction.md)
- [`../../docs/project/proposals/cross-platform-extraction-architecture.md`](../../docs/project/proposals/cross-platform-extraction-architecture.md)

## License

MIT — see [LICENSE](LICENSE).
