# PD-11 — MongoDB read access

- **Status:** proposed
- **Date:** 2026-12-03
- **Decision-makers:** Partner DBA and data owner; NV oOS data/platform lead
- **Consulted:** Pilot security lead; MCP gateway owner
- **Informed:** Pilot squad
- **Scope:** pilot-adjacent
- **Parent:** [177 — Decision checklist](../177-pilot-readiness-decision-checklist.md)

## Context and Problem Statement

The partner's primary datastore is MongoDB. The pilot can demonstrate real value on it, but a document store has a different injection surface from SQL: an object-valued field (`{ "name": { "$ne": "" } }`) is itself an operator, `$where`/`$function`/`$accumulator` execute server-side JavaScript, and `aggregate` can contain `$out` or `$merge`, which write.

MongoDB ships an official MCP server with a read-only mode, server-side JavaScript disabled by default, an index-check mode, a call timeout, and a document cap. It also has no inbound authentication and defaults telemetry and disk logging on, so it must be hardened and placed behind an authenticated gateway. The alternative is a native sibling tool family, which is only justified when the tenant value must come from verified claims on every call.

## Decision Drivers

- Read-only by construction, enforced by a database role, not only a flag.
- A tenant boundary the model cannot talk its way around.
- No SQL-engine abstraction over a document store.
- No long-lived database credential in the PHP web process.
- An audit trail that never stores raw PHI.
- No movement of the eight-week critical path.

## Considered Options

1. MongoDB's official MCP server in read-only mode, registered as an MCP App, with a tenant-scoped view and a per-tenant read-only user.
2. A native sibling tool family (`mongo_find`, `mongo_aggregate`, `mongo_describe`, `mongo_explain`) over a `MongoClientInterface` sidecar, with per-claim tenant injection.
3. Implement `DatabaseEngineInterface` for MongoDB.
4. Defer MongoDB entirely to a later proposal.

## Decision Outcome

Chosen option (recommended): **Option 1** — the official MCP server, because it ships the read-only, no-server-JS, index-check, timeout, and document-cap controls already; it is Apache-2.0 and actively maintained; and a tenant view plus a per-tenant user gives a database-enforced boundary with no new driver code. Option 2 is the fallback when PD-11 evidence requires per-claim tenant injection or a field allowlist. Option 3 is rejected: the contract is a SQL session (`begin_statement`, `session_statements`, `explain_statement`, `:pN` bindings). Option 4 remains the default if PD-11 is unanswered.

> This is a stub. Replace `proposed` with `accepted` only after the evidence
> in "More Information" is attached and the confirmation below has passed.

### Consequences

- Good, because a write tool is never registered and the database role cannot write.
- Good, because the tenant boundary is enforced by MongoDB, not by prompt compliance.
- Good, because no new PHP dependency or extension is required.
- Bad, because it adds a Node 22.13+ sidecar process and its upgrade cadence.
- Bad, because the view-per-tenant model is practical only for a small tenant count.
- Bad, because `aggregate` remains a read tool, so the read-only role is load-bearing.

### Confirmation

The server starts with `--readOnly`, `--disableServerSideJs`, `--indexCheck`, `--timeoutMs`, telemetry disabled, and the `export`/`mongodb-logs`/`connect` tools disabled. `list_tools` contains no create/update/delete tool. The tenant user can `find` its view and cannot `find` the source collection. A cross-tenant probe returns zero documents. An `explain` of the tenant read shows `IXSCAN`, not `COLLSCAN`.

## Pros and Cons of the Options

### Option 1 — Official server + tenant view

- Good, because the safety controls are already implemented and documented.
- Good, because it is the smallest change and the fastest demo.
- Bad, because it introduces a Node process next to WordPress or a container.

### Option 2 — Native sibling family

- Good, because the tenant comes from verified claims on every call.
- Good, because the audit can record the filter template and field list exactly.
- Bad, because it is 4–6 days instead of 1–2 and needs a sidecar anyway.

### Option 3 — `DatabaseEngineInterface`

- Good, because it looks uniform on a diagram.
- Bad, because every method assumes a SQL session and bind-variable grammar.

### Option 4 — Defer

- Good, because it protects the critical path.
- Bad, because the partner's primary store is left out of the demo.

## More Information

**Evidence to attach**

- Route chosen (official or native) and why.
- Connection shape (Atlas or self-managed), TLS, and network path; never the secret.
- Database, collection, tenant field, and the view definition.
- Role listing showing `read` on the view and no `find` on the source collection.
- Server health check and `--dryRun` tool list.
- Two or three demo questions and the expected answer shape.
- Cross-tenant probe output and the `explain` stage.

**Sources**

- [OWASP — NoSQL Security Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/NoSQL_Security_Cheat_Sheet.html)
- [MongoDB — MCP Server](https://github.com/mongodb-js/mongodb-mcp-server)
- [MongoDB — MCP Server Security Best Practices](https://www.mongodb.com/docs/mcp-server/local-mcp/security-best-practices/)
- [MongoDB — Views](https://www.mongodb.com/docs/manual/core/views/)
- [MongoDB — Read Preference](https://www.mongodb.com/docs/manual/core/read-preference/)
- [MongoDB — Explain Results](https://www.mongodb.com/docs/manual/reference/explain-results/)
