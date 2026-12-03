# PD-3 — Tenant model and column

- **Status:** proposed
- **Verified:** no — the runtime rows in "Confirmation evidence" are still open
- **Date:** 2026-12-03
- **Decision-makers:** Data/platform lead; client DBA
- **Consulted:** Security reviewer; NV oOS database toolkit owner
- **Informed:** Pilot squad
- **Scope:** platform
- **Due:** Week 0, Day 4
- **Default if unanswered:** Shared schema; `tenant_id CHAR(26)` (ULID); composite `(tenant_id, id)` index; compiled predicate; raw SQL refused
- **Blocks:** D3-1 (customer DDL), and through it D3-5 (live parity) and D3-6 (performance)
- **Depends on:** nothing — the mechanism half is already merged (D3-2, D3-3, D3-4)
- **Parent:** [177 — Decision checklist](../177-pilot-readiness-decision-checklist.md)

## Context and Problem Statement

The client database is MySQL or MariaDB, which has no row-level security. Isolation therefore
depends on **one compiled predicate on every tenant-owned access path**, a constrained request
role as the second boundary, and negative tests that prove both. The column, the index, and the
classification must be chosen before any tenant-scoped query is written, because retrofitting a
tenant column onto live tables is a migration nobody wants mid-pilot.

This ADR is narrower than it looks. The compiler, the classification gate, and the cross-tenant
tests are **already merged and green**; what is missing is the partner's actual DDL, the role,
and the live two-engine parity run. Signing it is mostly an act of *supplying* three things.

## Decision Drivers

- One enforceable boundary on every tenant-owned access path.
- No raw SQL bypass.
- Index-supported lookups, or latency looks like an isolation bug.
- A classification that fails CI when a new table is unlabelled.
- Reversibility: a single table class must be isolatable without re-architecting the tenant.

## Considered Options

1. Shared schema + row-level `tenant_id` predicate.
2. Schema per tenant.
3. Database per tenant.
4. PostgreSQL RLS only.

## Decision Outcome

Chosen option (recommended): **Shared schema with `tenant_id`, composite `(tenant_id, id)`
index, compiled predicate, and raw SQL refused**, because it is the lowest-ops model that can
be enforced *and proven* on MySQL, and it matches Proposal 007.

**The invariant comes first.** Every tenant-owned read and write traverses the same
data-access executor, which compiles the tenant predicate. The index, the role, and the tests
defend that boundary; none of them replaces it. If a second access path is ever added — a
report builder, an export job, a cache warmer — it must call the same executor or be treated
as a security finding. This is OWASP's governing control, stated as an architecture rule
rather than a schema convention.

**Isolation is chosen per data class, not per client.** Pool is the default for reporting and
operational tables. A table class moves to silo only when one of three things is true:

1. a contract requires physical separation;
2. the DBA will not grant a shared-schema role for that class;
3. the table holds regulated identifiers whose blast radius you are not willing to accept.

That is AWS's SaaS Lens position — isolation decided service by service and by tenant tier —
and it lets one table be isolated without re-architecting the tenant.

### The non-negotiables

- **Type, chosen once:** `CHAR(26)` ULID for readability, or `BINARY(16)` UUID for size.
  Do not mix. Record the choice in this ADR (E3.1).
- **Placement:** `tenant_id` is `NOT NULL` on every tenant-owned table, appears in every
  unique constraint that could collide across tenants, and leads the composite index
  `(tenant_id, id)` used by lookups.
- **Role:** the request-path DB user has `SELECT` (and `INSERT/UPDATE` only where the pilot
  writes) on the pilot schema, no DDL, and no cross-schema grants.
- **Classification:** a checked-in schema classification (tenant-owned / intentionally global)
  is compared against the live schema in CI. A new table with no classification fails the build.
- **Negative tests:** run cross-tenant reads and writes through the **same role and connection
  path** the application uses — never an admin connection — and prove they return 404 (not 403)
  and affect zero rows.
- **Propagation:** tenant identity is in cache keys, queue payloads, object-storage prefixes,
  and audit events.

MySQL and MariaDB have no native RLS, so the predicate, the constrained role, and the negative
tests are the boundary. PostgreSQL uses native RLS as defence in depth; the two engines must
return identical results on the same fixture.

### Consequences

- Good, because one executor and one classification cover every table.
- Good, because a single fixture can prove PostgreSQL/MySQL parity.
- Bad, because a missed table or predicate is a cross-tenant leak; the CI classification and
  negative tests are mandatory, not optional.
- Bad, because the boundary is application-enforced on MySQL, so a second access path is a
  latent hole rather than a configuration error.

## What is already implemented

Signing this ADR supplies data, not code. These slices are merged and green:

| Slice | What it does | Path |
|---|---|---|
| **D3-2** | Schema classification with a CI check; an unclassified table fails the build | `bin/check-tenant-schema.php`; `.github/workflows/tenant-schema.yml`; fixture in `docs/project/proposals/177-pilot-readiness/fixtures/` |
| **D3-3** | Compiled tenant predicate on structured reads; raw SQL refused | `addons/pro/lib/database/src/Domain/Service/Database/StatementGrammar.php`, `ScopePolicy.php` |
| **D3-4** | Cross-tenant negative tests through the request role (reader **and** writer) | `tests/database/postgres/TenantNegativeTest.php` |
| — | Engine admission: MySQL/MariaDB allowed for **structured reads only**; raw SQL stays refused | `PdoExecutor::assert_tenant_supported()` |
| — | Tenant column is immutable through the write compiler | `includes/database/class-wp-mcp-ai-db-write-compiler.php` (refusal `db_scope_column_not_allowed`) |

What remains is **D3-1** (the partner's DDL and role), and then **D3-5** (live parity, needs
a PostgreSQL DSN and the same fixture) and **D3-6** (performance, needs the real column).

## Decision evidence — gates `accepted`

Seven items, fillable at the Week-0 session with the DBA present. None of them needs the
columns or the pages to be populated; the boundary is already compiled.

| # | Evidence | Owner | How to produce it | Good looks like | Done |
|---|---|---|---|---|---|
| E3.1 | DDL for the tenant column and indexes | Client DBA | `SHOW CREATE TABLE` on each pilot table | `tenant_id` NOT NULL, correct type, composite `(tenant_id, id)` present; type recorded in this ADR | ☐ |
| E3.2 | Schema classification file, and the checker's self-test | Platform lead | `php bin/check-tenant-schema.php --self-test`, then a classification entry per table class | Every table class has a verdict; the self-test proves a synthetic unclassified table fails | ☐ |
| E3.3 | Read-only request role and grants | Client DBA | `SHOW GRANTS FOR <role>` | `SELECT` on the pilot schema only; no DDL; no cross-schema; no `GRANT OPTION` | ☐ |
| E3.5 | `EXPLAIN` for the representative query | Client DBA | `EXPLAIN` the primary lookup | Composite index used; no full scan; plan recorded | ☐ |
| E3.7 | Column type decision | Data/platform lead | One line in this ADR | `CHAR(26)` ULID or `BINARY(16)` UUID, chosen once, with the reason | ☐ |
| E3.8 | Propagation checklist | Platform lead | Walk each surface | Cache keys, queue payloads, object prefixes, and audit events all carry the tenant | ☐ |
| E3.9 | Per-data-class isolation table | Data/platform lead + partner | List each table class with pool/silo and a reason if silo | Every class has a verdict; any silo has one of the three triggers | ☐ |

**Why E3.4 and E3.6 are not in this table.** The negative tests need rows to probe, and the
parity run needs D3-5 finished and a PostgreSQL DSN. Both are proof that the built boundary
holds, not facts the partner must supply to make the decision.

## Confirmation evidence — gates `verified`

Run once the pilot tables exist and D3-5 is closed. Record the result under the Confirmation
section, not the Status line.

| # | Evidence | Owner | Earliest | Good looks like | Done |
|---|---|---|---|---|---|
| E3.10 | Live schema classification run | Platform lead | After E3.1 | Row count equals table count; zero unclassified tables | ☐ |
| E3.4 | Cross-tenant negative-test output | Platform lead | After the pilot tables have rows | Cross-tenant read returns 0 rows; cross-tenant write affects 0 rows; no error that leaks existence | ☐ |
| E3.6 | PostgreSQL/MySQL parity run | Platform lead | After D3-5; `NVOOS_TEST_PGSQL_DSN` set | Identical row sets and identical refusals | ☐ |

### Acceptance test (run through the request role, never an admin connection)

| Case | Operation | Required result |
|---|---|---|
| Cross-tenant read | Tenant A subject, Tenant B row in the filter | 404 or zero rows; no existence leak |
| Same-tenant read | Tenant A subject, own rows | Returns rows; every `tenant_id` is A |
| Cross-tenant write | Update/delete targeting Tenant B rows | Zero rows affected; refusal audited |
| Tenant reassignment | `SET tenant_id = 'tenant-b'` | Refused `db_scope_column_not_allowed` |
| Raw SQL | `run_sql` against a tenant table | Refused `SCOPE_NOT_ALLOWED`; SQL never reaches the engine |
| Connection reuse | Sequential calls, Tenant A → B → A | No tenant bleed across the same executor |

## Pros and Cons of the Options

### Option 1 — Shared schema + row-level predicate

- Good, because migrations and pooling stay simple.
- Good, because tests can prove the boundary.
- Bad, because the boundary is application-enforced on MySQL, so the executor rule must hold.
- Bad, because one forgotten table is a leak — hence the CI classification gate.

### Option 2 — Schema per tenant

- Good, because grants and `search_path` add a real boundary.
- Bad, because migrations and connection routing multiply.
- Trigger to revisit: a table class needs physical separation, or the DBA will not grant a
  shared-schema role.

### Option 3 — Database per tenant

- Good, because it is the strongest isolation.
- Bad, because per-tenant cost and ops dominate at pilot scale.
- Trigger to revisit: a table class holds regulated identifiers whose blast radius is
  unacceptable, or the tenant count is small.

### Option 4 — PostgreSQL RLS only

- Good, because it is native and strong.
- Bad, because the client database is MySQL/MariaDB; RLS cannot be the boundary here.

## Sign-off

| Role | Name | Decision | Date |
|---|---|---|---|
| Data/platform lead | | accepted / accepted (default) / superseded | |
| Client DBA | | | |
| Security reviewer | | | |

## More Information

**Sources**

- [OWASP Multi-Tenant Application Security Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html) — one enforcement boundary on every access path; composite key is one option, not a requirement; 404 not 403; constrained roles; negative-path tests.
- [AWS SaaS Lens](https://docs.aws.amazon.com/wellarchitected/latest/saas-lens/tier-based-isolation.html) — isolation decided per service and by tenant tier.
- Proposal 007 (repo) — the original tenant model this confirms.

**Related**

- [177 — Decision checklist, PD-3](../177-pilot-readiness-decision-checklist.md)
- [Negative test matrix](../177-pilot-readiness/negative-test-matrix.md) — N8, N9
- [Pilot tracker](../177-pilot-readiness/pilot-tracker.csv) — D3-1…D3-6
