# Domain

## Purpose

The framework-free model the engine exports — ports, entities, value objects,
events, typed errors, and the pure parsers and policies that need no host — and
nothing that performs I/O.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/core` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | none |
| **Optional dependencies** | none |

## Public Surface

Fourteen subfolders. `Contract/` is the stable port surface that
`Application/`, `Infrastructure/`, `Tool/`, and every platform adapter implement
or consume; the rest are the domain vocabulary those ports speak.

| Folder | Contents | Count |
|---|---|---|
| `Contract/` | Ports implemented by adapters and infrastructure | 123 interfaces |
| `Entity/` | Immutable entities returned across boundaries | 28 |
| `ValueObject/` | Small immutable values (e.g. `ToolResult`) | 21 |
| `Error/` | Typed domain exceptions | 11 |
| `Event/` | Domain events emitted by the orchestrator | 17 |
| `Decision/` | Agent-loop decision records (pre/post tool, request errors) | 5 |
| `Mcp/` | MCP handshake policy, request envelope, OAuth discovery | 4 |
| `Ml/` | Classical-ML value objects and pure services | 3 subfolders |
| `Okf/` | Open Knowledge Format parser, reader, writer, and exceptions | 10 |
| `Qms/` | Controlled-document lifecycle | 1 |
| `Security/` | Chat profile and security signal catalogue | 3 |
| `Service/` | Domain services by concern — `Budget`, `Document`, `Entitlement`, `Harness`, `Mjml`, `Optimization`, `Order`, `Reasoning`, `Safety`, `Shipping`, `Text` | 11 subfolders |
| `SlashCommand/` | Slash-command parser | 1 |
| `Tool/` | Tool slug normalisation | 1 |

Counts were re-derived from the tree on 2026-12-02. The folders are
authoritative; this table is a map, not a manifest.

## Inputs / Outputs / Neighbors

- **Reads from:** nothing — no filesystem, network, clock, or configuration access.
- **Writes to:** nothing.
- **Upstream callers:** `Application/`, `Infrastructure/`, `Tool/`, and every platform adapter.
- **Downstream collaborators:** none; the domain depends on PHP only.
- **Events:** domain events are *described* here; dispatch belongs to `Application/`.

## Conventions

- `Contract/` contains interface declarations and PHPDoc only.
- Entities and value objects are immutable; a change returns a new instance.
- `null` means "not found" — never `false` or an empty array standing in for absence.
- No framework types, no static state, no I/O. `bin/check-domain-purity.php` enforces the framework half.
- Failure is a typed exception from `Error/`; success is a value object. No boolean status flags.
- A folder ships an interface beside its implementation only when the implementation is itself domain logic (for example `Okf/OkfParserInterface`).

## Tests

```bash
vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests/Unit/Domain/
```

Run from `lib/core/`.

## Also Load

- [`Contract/README.md`](Contract/README.md) — the ports and who implements them
- [`Entity/README.md`](Entity/README.md)
- [`Error/README.md`](Error/README.md)
- [`Event/README.md`](Event/README.md)
- [`Service/README.md`](Service/README.md)
- [`../../../../.context/cross-platform-extraction.md`](../../../../.context/cross-platform-extraction.md)
- [`../../../../docs/project/proposals/cross-platform-extraction-architecture.md`](../../../../docs/project/proposals/cross-platform-extraction-architecture.md)
