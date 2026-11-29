# Laravel Database Port

## Purpose

The Laravel-side database port: scoped, read-only query access over the
application's own connection or a separately configured one.

## Tier

| | |
|---|---|
| **Distribution** | `nvoos/laravel-adapter` Composer package |
| **PHP target** | 8.2+ |
| **Dependencies** | `nvoos/core`, `illuminate/*` |
| **Optional dependencies** | none |

## Public Surface

| Symbol | Responsibility |
|---|---|
| `DatabaseConfig` | Parses the connection and scope registries from `config/oos.php`; a malformed scope is dropped, never coerced |
| `PdoConnectionFactory` | Builds a PDO connection for a configured scope |
| `PdoDatabaseConnection` | The port implementation over PDO |
| `EloquentDatabaseConnection` | Reuses the Eloquent handle when the scope targets the application's own database |
| `InformationSchemaCatalogue` | Lists tables and columns; never decides what a principal may see |
| `ScopeRedactor` | Applies scope masking through the kernel's column masker |
| `TableAuditLog` | Audit sink and reader over a `Closure(): PDO` |
| `LoggerAuditSink` | Writes audit entries to the Laravel log |
| `Engine/` | SQL dialect profiles — MariaDB, MySQL, PostgreSQL, SQLite |

## Inputs / Outputs / Neighbors

- **Reads from:** `config/oos.php` connection and scope registries, plus the query the tool submits.
- **Writes to:** the audit log only — target tables are read in a read-only transaction.
- **Upstream callers:** the database tools in `../../../core/src/Tool/Database/`, through the core port.
- **Downstream collaborators:** the dialect profiles in `Engine/` and the domain catalogue/redactor contracts.

## Conventions

- Fail closed: an invalid or ambiguous scope is dropped, and a dropped scope grants nothing.
- Everything that decides *what* is read lives in the shared executor; this folder supplies the host's connection and dialect.
- Prefer `EloquentDatabaseConnection` when the target is the application database — do not open a second socket.
- Audit is part of the port, not an optional extra: a read without an audit path is a bug.
- No business rules here; scopes come from config and policy from the kernel.

## Tests

```bash
vendor/bin/phpunit tests/
```

Run from `lib/laravel-adapter/`.

## Also Load

- [`../../../core/src/Tool/README.md`](../../../core/src/Tool/README.md) — the database tools
- [`../../../core/src/Domain/Contract/README.md`](../../../core/src/Domain/Contract/README.md)
- [`../ServiceProvider/README.md`](../ServiceProvider/README.md) — binding lifetimes
