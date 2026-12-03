# PD-3 — Tenant model and column

- **Status:** proposed
- **Date:** 2026-12-03
- **Decision-makers:** Data/platform lead; client DBA
- **Consulted:** Security reviewer; NV oOS database toolkit owner
- **Informed:** Pilot squad
- **Scope:** platform
- **Parent:** [177 — Decision checklist](../177-pilot-readiness-decision-checklist.md)

## Context and Problem Statement

The client database is MySQL/MariaDB, which has no native row-level security. Tenant isolation therefore depends on a compiled predicate, a constrained request role, and negative-path tests. The column, index, and classification must be chosen before any query is written.

## Decision Drivers

- One enforceable boundary on every tenant-owned access path.
- No raw SQL bypass.
- Index-supported lookups, or latency looks like a bug.
- A classification that fails CI when a new table is unlabelled.

## Considered Options

1. Shared schema + row-level `tenant_id` predicate.
2. Schema per tenant.
3. Database per tenant.
4. PostgreSQL RLS only.

## Decision Outcome

Chosen option (recommended): **Shared schema with `tenant_id`, composite `(tenant_id, id)` index, compiled predicate, and raw SQL refused**, because it is the lowest-ops model that can be enforced and proven on MySQL, and it matches Proposal 007. The executor is the enforcement boundary; the index is a performance consequence. Isolation is chosen per data class, so the silo options remain available for a single table class without re-architecting the tenant.

> This is a stub. Replace `proposed` with `accepted` only after the evidence
> in "More Information" is attached and the confirmation below has passed.

### Consequences

- Good, because one executor and one classification cover every table.
- Good, because a single fixture can prove PostgreSQL/MySQL parity.
- Bad, because a missed table or predicate is a cross-tenant leak; the CI classification and negative tests are mandatory, not optional.

### Confirmation

Schema classification row count equals table count; cross-tenant reads and writes through the request role return 404 and affect zero rows; `EXPLAIN` uses the composite index.

## Pros and Cons of the Options

### Option 1 — Shared schema + row-level predicate

- Good, because migrations and pooling stay simple.
- Good, because tests can prove the boundary.
- Bad, because the boundary is application-enforced on MySQL.

### Option 2 — Schema per tenant

- Good, because grants and `search_path` add a real boundary.
- Bad, because migrations and connection routing multiply.

### Option 3 — Database per tenant

- Good, because it is the strongest isolation.
- Bad, because per-tenant cost and ops dominate at pilot scale.

### Option 4 — PostgreSQL RLS only

- Good, because it is native and strong.
- Bad, because the client database is MySQL/MariaDB.

## More Information

**Evidence to attach**

- DDL for the tenant column and indexes.
- Classification file and CI output.
- Negative-test output from the request role.
- `EXPLAIN` for the representative query.
- PostgreSQL/MySQL parity run on one fixture.

**Sources**

- [OWASP Multi-Tenant Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html)
- [AWS SaaS Lens](https://docs.aws.amazon.com/whitepapers/latest/saas-tenant-isolation-strategies/saas-tenant-isolation-strategies.html)
- Proposal 007 (repo)
