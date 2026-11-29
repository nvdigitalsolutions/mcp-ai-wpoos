# oOS Core Extraction Library

## Purpose

Framework-agnostic AI orchestration engine extracted from the NV oOS WordPress plugin using **Hexagonal Architecture (Ports & Adapters)**. The same `ChatOrchestrator`, provider clients, and tools run on WordPress, Laravel, and CraftCMS — each platform provides adapter implementations of the domain contracts.

## Structure

```
lib/
├── core/                          # nvoos/core (PHP 8.2+, MIT)
│   └── src/
│       ├── Domain/                # 123 ports + entities, events, typed errors
│       ├── Application/           # agentic loop, routing, tool lifecycle, guards
│       ├── Infrastructure/        # 16 provider clients, SSE, cost, JSON stores
│       ├── Tool/                  # 677 framework-agnostic tools
│       └── Support/               # date, JSON, text primitives
│
├── forms-core/                    # nvoos/forms-core (form ingress ladder)
│   └── src/                       # Captcha, Config, Gate, Http, Idempotency, Payload, Port
│
├── wordpress-adapter/             # nvoos/wordpress-adapter (PHP 8.2+, GPL-3.0)
│   └── src/Adapter/               # WordPress adapter implementations
│
├── laravel-adapter/               # nvoos/laravel-adapter (PHP 8.2+, MIT)
│   └── src/Adapter/               # Laravel adapter implementations
│
└── craft-adapter/                 # nvoos/craft-adapter (PHP 8.2+, MIT)
    └── src/Adapter/               # Craft CMS adapter implementations
```

Each package's root README is the entry point; `lib/core/README.md` carries the
layer map for Domain, Application, Infrastructure, Tool, and Support.

## Status

- **Domain:** 123 contracts, 28 entities, 21 value objects, 17 events, 11 typed errors ✅
- **Application:** `ChatOrchestrator`, `ProviderRouter`, `ToolRegistry`, `SkillRegistry`, `WorkflowExecutor`, and the guard set ✅
- **Infrastructure:** 16 provider clients plus `AbstractProviderClient`, SSE handler, cost calculator, JSON-backed stores ✅
- **Tools:** 677 framework-agnostic tools and 9 abstract bases ✅
- **WordPress adapters:** implemented ✅
- **Laravel adapters:** implemented ✅ — Octane/Horizon/Reverb deployment wiring is still proposal-only (see [`docs/project/proposals/laravel-scale-deployment-architecture.md`](../docs/project/proposals/laravel-scale-deployment-architecture.md))
- **Craft adapters:** implemented ✅
- **Feature flag:** `?engine=oos` activates the extracted engine ✅
- **Remaining work:** tracked in [`docs/project/proposals/cross-platform-extraction-gap-analysis.md`](../docs/project/proposals/cross-platform-extraction-gap-analysis.md)

### New: Laravel-Scale Deployment (2026-07-01)

The Laravel adapter is the foundation for a **central Laravel Octane orchestrator** that handles all AI orchestration while WordPress/Graphify nodes serve as federated content + knowledge graph peers. This enables:

- **3-10x throughput** via Octane (FrankenPHP) vs PHP-FPM
- **Guaranteed async execution** via Redis Queue + Horizon
- **Bidirectional streaming** via Laravel Reverb WebSockets
- **Production-grade vector search** via PostgreSQL + pgvector with HNSW indexes
- **Intelligent federation routing** across all WordPress/Graphify nodes

For the full deployment architecture and 16-week migration plan, see [`docs/project/proposals/laravel-scale-deployment-architecture.md`](../docs/project/proposals/laravel-scale-deployment-architecture.md).

### Graphify Ecosystem Integration

The extraction enables a federated knowledge-graph architecture where the oOS Core queries multiple `nvoos-graphify` WordPress instances:

- **`nvoos-graphify`** (v1.0.0) — Standalone knowledge graph plugin with 14 tools, Cytoscape.js explorer, 18 remote-source drivers, REST API, and Memory Bridge
- **`nvoos-graphify-ai`** (v1.0.0-dev) — AI addon with 13 providers, streaming chat, RAG, and embeddings
- **`nvoos-graphify-ai-platform`** (v1.0.0-dev) — Platform addon with Agents, A2A, ACP, Blueprints, Federation, Harness, Measurement, Professions, Skills, and Slash Commands

See [`docs/project/proposals/nvoos-base-restructuring-roadmap.md`](../docs/project/proposals/nvoos-base-restructuring-roadmap.md) for the full ecosystem architecture.

## Monorepo Sync Workflows

Each package under `lib/` is synced to its own standalone GitHub repo via `git subtree split` on push to `main` or `alpha-working`:

| Source directory | Workflow | Target repo |
|---|---|---|
| `lib/core/` | `sync-nvoos-core.yml` | `nvdigitalsolutions/nvoos-core` |
| `lib/wordpress-adapter/` | `sync-nvoos-wordpress-adapter.yml` | `nvdigitalsolutions/nvoos-wordpress-adapter` |
| `lib/laravel-adapter/` | `sync-nvoos-laravel-adapter.yml` | `nvdigitalsolutions/nvoos-laravel-adapter` |
| `lib/craft-adapter/` | `sync-nvoos-craft-adapter.yml` | `nvdigitalsolutions/nvoos-craft-adapter` |

Each workflow requires a corresponding repo secret (`NVOOS_CORE_REPO_TOKEN`, `NVOOS_WORDPRESS_ADAPTER_REPO_TOKEN`, etc.) — a PAT with write access to the target repo.

## Also Load

- [`docs/project/proposals/cross-platform-extraction-architecture.md`](../docs/project/proposals/cross-platform-extraction-architecture.md) — full proposal
- [`.context/conventions.md`](../.context/conventions.md) — naming, style
- [`includes/bootstrap/oos-bridge.php`](../includes/bootstrap/oos-bridge.php) — WordPress DI wiring
