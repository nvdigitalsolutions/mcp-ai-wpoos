# Database Toolkit — Client Database Onboarding

**Audience:** operators adding one client's PostgreSQL, MySQL, MariaDB or SQLite database to an assistant.
**Applies to:** NV oOS 1.2.25+ with the Pro add-on; PHP 8.2+.
**Companion:** [`USE_CASES_AND_QUICKSTARTS.md`](../getting-started/USE_CASES_AND_QUICKSTARTS.md) §5.6 (use case) and §6.6 (operations); design and threat model in [`167-database-toolkit-scoped-access-proposal.md`](../project/proposals/167-database-toolkit-scoped-access-proposal.md).

> This runbook uses the field names and defaults in the shipped code, not the proposal sketch. Where the shipped 1.2.26 UI cannot express something, that is stated rather than glossed.

---

## 0. The unit of work

| Object | Unit | Why |
|---|---|---|
| Database role | One per client database | A compromise in one client does not reach another |
| Connection | One per client database | Isolation by credential, not by predicate |
| Scope | One per client, keyed to its connection | The grant is the object a reviewer reads |
| Assistant | One analyst, one client for the first rollout | A multi-client catalogue is supported but harder to review on day one |

**The database is the tenant boundary.** When each client has their own database, the role's grants are the primary control. A row filter and RLS are defence in depth, not the thing that separates clients.

---

## 1. Collect before you touch the server

| # | Field | Where it comes from | Example |
|---|---|---|---|
| 1 | Client slug | Your naming convention | `acme` |
| 2 | Engine + version | `SELECT version()` on the client DB | PostgreSQL 18.1 |
| 3 | Host, port, database | Client or hosting panel | `db.acme.example`, 5432, `acme_prod` |
| 4 | TLS mode and CA bundle | Hosting panel | `require` |
| 5 | Role name | You create it | `nvoos_acme_ro` |
| 6 | Schemas and relations | `db_describe` after the probe, or the client's DBA | `public.orders`, `public.customers` |
| 7 | Tenant/owner column | The client's DBA | `tenant_id` |
| 8 | Sensitive columns (mask) | Data-protection owner | `email`, `phone` |
| 9 | Excluded columns (never project) | Data-protection owner | `ssn`, `card_token` |
| 10 | Searchable columns | What the assistant must find by name | `name`, `company` |
| 11 | Caps | Defaults are fine to start | 500 rows / 2 MiB / 5000 ms |
| 12 | Approver + weekly reviewer | Account owner | Named people, not a team alias |

Do not proceed without 8, 9 and 12. They are the three that cannot be inferred later.

---

## 2. Reachability and TLS

The web server must be able to open a TCP connection to `host:port`.

1. **Allowlist the web server's egress IP** on the database firewall. Never open 5432 or 3306 to the internet.
2. **Check TCP reachability from the web server**, without a password:

```bash
timeout 8 bash -c "cat < /dev/null > /dev/tcp/db.acme.example/5432" && echo open || echo blocked
```

3. **Let the toolkit perform the authenticated test.** The connection **Test** button is the first thing that should ever use the credential; do not paste passwords into shell history to "check quickly".

### TLS modes

| Mode | Meaning | Use |
|---|---|---|
| `disable` | No TLS | Never for a remote client DB |
| `allow` / `prefer` | TLS if offered, fall back to plaintext | Not recommended |
| `require` | TLS required | Default; acceptable when the network path is trusted |
| `verify-ca` | TLS plus certificate-chain verification | Strong; needs a CA bundle |
| `verify-full` | Chain plus hostname verification | Strongest; needs a CA bundle |

Two facts that decide this:

- In libpq, **`require` behaves like `verify-ca` when a root CA file is present** — so "require" is not uniformly "encrypted but unverified" ([PostgreSQL SSL docs](https://www.postgresql.org/docs/current/libpq-ssl.html)).
- `verify-ca` and `verify-full` need an `sslrootcert` path. **The 1.2.26 admin form does not expose that field**, and the connection record refuses those modes without it. Use `require` with network controls for now, and record the CA requirement as a follow-up.

If you control `pg_hba.conf`, prefer a TLS-only rule pinned to the web server:

```conf
hostssl  acme_prod  nvoos_acme_ro  203.0.113.10/32  scram-sha-256
```

---

## 3. Create the role — PostgreSQL

The toolkit does **not** generate this SQL in 1.2.26. Adapt the template; replace every `<...>`.

```sql
CREATE ROLE nvoos_acme_ro LOGIN PASSWORD '<generated>'
  CONNECTION LIMIT 5
  NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOREPLICATION NOBYPASSRLS;

ALTER ROLE nvoos_acme_ro SET default_transaction_read_only = on;
ALTER ROLE nvoos_acme_ro SET statement_timeout = '5s';
ALTER ROLE nvoos_acme_ro SET idle_in_transaction_session_timeout = '10s';
ALTER ROLE nvoos_acme_ro SET lock_timeout = '2s';
ALTER ROLE nvoos_acme_ro SET search_path = public, pg_catalog;

GRANT CONNECT ON DATABASE acme_prod TO nvoos_acme_ro;
GRANT USAGE ON SCHEMA public TO nvoos_acme_ro;

-- Explicit columns. `SELECT *` will fail, which is intended.
GRANT SELECT (order_id, tenant_id, placed_at, total_minor, status)
  ON public.orders TO nvoos_acme_ro;

GRANT SELECT (customer_id, tenant_id, name, company, email, phone)
  ON public.customers TO nvoos_acme_ro;
```

**Grant `sensitive` columns; do not grant `exclude` columns.** Masking happens inside the toolkit, so it must be able to read the value it masks. An excluded column never appears in a projection, so the role has no reason to hold it — that is why `ssn` is absent from the grant above.

Four things that are easy to get wrong:

- **`NOBYPASSRLS`** — a role with `BYPASSRLS` ignores every policy.
- **`CONNECTION LIMIT`** — without it, an assistant loop can exhaust the client's connection budget. Five is a reasonable start.
- **Temporary tables are a write primitive.** Roles inherit `TEMP` from `PUBLIC`. If temp tables are not needed, revoke them — but note this is database-wide:

```sql
REVOKE TEMP ON DATABASE acme_prod FROM PUBLIC;
```

- **Timeouts are not a hard boundary.** A session can `SET statement_timeout = 0` itself, and `default_transaction_read_only` can be overridden per session. The **grant** is the control; the timeout is a courtesy. The toolkit also enforces its own deadline.

### Optional: row-level security

Only if the client database is shared between tenants you must separate:

```sql
ALTER TABLE public.orders ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.orders FORCE ROW LEVEL SECURITY;   -- owners bypass policies without this

CREATE POLICY tenant_isolation ON public.orders
  USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid);
```

`FORCE` matters: a table owner is otherwise exempt.

---

## 4. Create the role — MySQL / MariaDB

There is no RLS. **The scope's row filter is the only row control**, so a shared database must carry one.

```sql
CREATE USER 'nvoos_acme_ro'@'203.0.113.10'
  IDENTIFIED BY '<generated>'
  WITH MAX_USER_CONNECTIONS 5;

GRANT SELECT (order_id, tenant_id, placed_at, total_minor, status)
  ON `acme_prod`.`orders` TO 'nvoos_acme_ro'@'203.0.113.10';

GRANT SELECT (customer_id, tenant_id, name, company, email, phone)
  ON `acme_prod`.`customers` TO 'nvoos_acme_ro'@'203.0.113.10';

SHOW GRANTS FOR 'nvoos_acme_ro'@'203.0.113.10';
```

The same split applies: grant what the scope marks `sensitive` (the toolkit masks it), and withhold what it marks `exclude`.

- Pin the **host** to the web server, never `%`.
- `max_statement_time` (MariaDB) is in **seconds** and applies to any statement; `max_execution_time` (MySQL) is in **milliseconds and `SELECT` only**. The toolkit's own `timeout_ms` covers the difference.

---

## 5. Register the connection

**NV oOS Pro → Database → Connections → Add.** Fields, exactly as the form names them:

| Field | Notes |
|---|---|
| Id | Lowercase slug; the only identifier the model ever sees. `[a-z0-9][a-z0-9_:-]{0,63}` |
| Label | Human name, e.g. "Acme reporting" |
| Engine | `pgsql`, `mysql`, `mariadb`, `sqlite` |
| Host / Port / Database | Port is required for anything except SQLite |
| SSL mode | See §2 |
| Database user | The role you created |
| Database password | Stored as an encrypted blob. Leaving it blank on an edit keeps the stored value. A plaintext password in the record is refused |
| Expected role (documentation only) | A note for operators. The probe reads the **actual** role from the database |
| Allow this connection to be the WordPress database | **Never tick this for a client database** |

Record fields that exist but that the 1.2.26 form does not expose: `read_replica` (an optional replica handle) and `sslrootcert`. Plan around them; do not promise them in a client runbook.

**Remote Sites** can hold the same record as `connection_type = database`, resolved with an `rs:` prefix. Use it when the connection should live in the same registry as the client's other external services.

**Also check:** the assistant must be allowed to use the connection. The per-assistant Remote Connections binding and the scope's `principals` are two separate gates; failing either yields `db_unknown_connection` or `db_scope_not_allowed`.

---

## 6. Probe acceptance

Run **Test**. Then read the result, not the green banner:

| Field | Expected | If not |
|---|---|---|
| `reachable` | `true` | Firewall, host, port, TLS |
| `server_version` | The expected major version | You reached the wrong endpoint |
| `role` | The role you created | Credential resolves to a different user |
| `transaction_read_only` | `true` | `default_transaction_read_only` not applied |
| `can_write` | **`false`** | **Stop.** The role holds a write grant |
| `bypasses_rls` | **`false`** | **Stop.** The role can ignore every policy |
| `can_create_schema` | `false` | Over-privileged role |

A probe that reports `can_write: true` is an incident, not a warning. Fix the role before creating a scope.

---

## 7. Author the scope

**NV oOS Pro → Database → Scopes → Add.** The form takes a JSON column-rules field, a JSON row-filter field, a JSON limits field, tier checkboxes and a principals list.

```json
{
  "id": "acme_reporting",
  "label": "Acme reporting (read-only)",
  "connection": "acme",
  "schemas": ["public"],
  "tables": ["public.orders", "public.customers"],
  "columns": {
    "public.customers": {
      "sensitive": ["email", "phone"],
      "exclude": ["ssn"],
      "searchable": ["name", "company"]
    }
  },
  "row_filter": [
    { "column": "tenant_id", "op": "eq", "value_from": "literal", "value": "acme" }
  ],
  "tiers": ["metadata", "read", "export"],
  "limits": {
    "max_rows": 500,
    "max_bytes": 2097152,
    "timeout_ms": 5000,
    "cell_bytes": 16384,
    "max_affected_rows": 0
  },
  "principals": ["assistant:42"]
}
```

### Rules the validator enforces

| Field | Rule |
|---|---|
| `id` | Lowercase slug, `[a-z0-9][a-z0-9_-]{0,63}` |
| `schemas` | Required; a wildcard `*` or an empty value is refused |
| `tables` | `schema.table` values, or `*` within the allowed schemas. **Empty means nothing** |
| `columns` | Per relation: `exclude`, `sensitive`, `searchable` |
| `row_filter` | Operators limited to `eq`, `ne`, `in`, `not_in`, `is_null`, `is_not_null` — narrower than query filters |
| `row_filter.value_from` | `scope_tenant` (resolved from the authenticated tenant) or `literal` |
| `row_filter.relation` | A `schema.table`, or omit to apply to **every** relation |
| `tiers` | Not transitive. `admin` is never grantable to an assistant |
| `principals` | `assistant:<id>`, `user:<id>` or `client:<id>`. **Empty means nobody** |
| `version` | Managed for you; bumped when a grant changes, and recorded in the audit row |

### Defaults if you omit `limits`

`max_rows` 500 · `max_bytes` 2097152 (2 MiB) · `timeout_ms` 5000 · `cell_bytes` 16384 · `max_affected_rows` 0.

A scope may lower any of them. `max_affected_rows: 0` means the write path is closed.

### Two masking decisions, not one

- `exclude` removes the column from the projection entirely.
- `sensitive` returns it **masked** unless the scope holds `read_unmasked`.

Choose `exclude` for identifiers you never need; choose `sensitive` for values that are legitimately part of an answer (an email on a support ticket) but should not be bulk-readable.

---

## 8. Preview, bind, ask

1. **Preview.** The Scopes screen runs the real compile order — resolve, tier, servability, tenant, catalogue, relation, grammar, admission — and stops before `prepare()`. It shows the statement template, the binding **count**, projected/masked/excluded/searchable columns and effective caps. No audit row is written, because a preview is not a call the assistant made.
2. **Bind.** Enable the connection on the assistant, then attach the read tools only: `db_list_connections`, `db_describe`, `db_profile_table`, `db_select`, `db_aggregate`, `db_search`, `db_export`.
3. **Ask a question you already know the answer to.** Verify the value, then open **Audit** and confirm one row with a template, row count and latency.
4. **Add the presets.** *Weekly Database Refusal Review* and *Daily Connection Health Sweep*. Both are read-only by construction.
5. **Write the owner down.** Who reviews Audit weekly; who approves writes (and if nobody does, leave `enable_database_writes` off).

---

## 9. Acceptance checklist

- [ ] Role cannot write: probe `can_write: false`
- [ ] Role cannot bypass RLS: probe `bypasses_rls: false`
- [ ] Role cannot create schemas: probe `can_create_schema: false`
- [ ] `CONNECTION LIMIT` set on the role
- [ ] Firewall restricted to the web server's egress IP
- [ ] TLS in use; mode recorded
- [ ] Scope `schemas` explicit; no `*`
- [ ] Scope `tables` explicit; each relation has a primary key (or is flagged)
- [ ] PII split into `exclude` vs `sensitive`
- [ ] `principals` names one assistant id; empty would mean nobody
- [ ] Preview shows the expected template and masks
- [ ] Audit shows one row for the first real question
- [ ] A second client's probe returns zero rows
- [ ] Weekly reviewer named

---

## 10. Lifecycle

| Operation | Procedure | Evidence |
|---|---|---|
| Credential rotation | Rotate on the DB, re-save the connection with the new password, Test | Probe `role` unchanged; audit continues |
| Add a relation | Add it to `tables`, and to the role's column grants, **then** edit the scope | Scope `version` bumps; audit shows the new version |
| Tighten a mask | Move a column from `sensitive` to `exclude`; preview | Preview shows the column absent |
| Add a second client | Repeat §1–§9; do not clone a scope across connections without a preview | Separate connection and role |
| Decommission | Delete the scope, then the connection, then `DROP ROLE` / `DROP USER` | No audit rows after the scope delete |

A scope edit that changes a grant bumps its `version`; the audit row records the version in force. Re-saving an unchanged scope does not bump it.

---

## 11. Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| `db_site_database_refused` | The connection resolves to the WordPress database | Create a client database; do not use the override |
| `db_extension_missing` | No `pdo_pgsql` / `pdo_mysql` on the web server | Install the driver; check with `php -r 'echo extension_loaded("pdo_pgsql");'` |
| `db_auth_failed` | Password wrong, or the MySQL user's host part does not match the web server | Re-issue the credential; check the `@'ip'` in `CREATE USER` |
| `db_privilege_denied` | Column grant missing | `GRANT SELECT (col) ON ...` |
| `db_scope_filter_unmappable` | The row-filter column does not exist on a relation it applies to (omitted `relation` applies to all) | Scope the rule with `relation`, or remove the rule |
| `db_tier_required` | The tool's tier is not granted | Add the tier deliberately |
| `db_timeout` | `statement_timeout`, `max_statement_time`, or the toolkit deadline | Narrow the filter; check the index |
| `db_connection_limit` | `CONNECTION LIMIT` / `MAX_USER_CONNECTIONS` reached | Raise deliberately, or reduce concurrency |
| `db_result_too_large` | Payload budget | Reduce columns/rows; page with the cursor |
| `db_unknown_connection` | The assistant is not bound to the connection, or the id is wrong | Check the Remote Connections binding and `db_list_connections` |

The full code table is in the guide, §6.6.7.

---

## 12. Per-client record (copy this into your own register)

```yaml
client: acme
connection_id: acme
scope_id: acme_reporting
engine: pgsql
database: acme_prod
role: nvoos_acme_ro
tls: require
egress_ip: 203.0.113.10
relations: [public.orders, public.customers]
masked: [email, phone]
excluded: [ssn]
searchable: [name, company]
caps: { max_rows: 500, max_bytes: 2097152, timeout_ms: 5000 }
principals: [assistant:42]
reviewer: <name>
approver: <name or "none — writes disabled">
probe_verified: <date>
```

---

## Sources

- PostgreSQL, *SSL Support* (32.19) — `sslmode` semantics and `sslrootcert` — <https://www.postgresql.org/docs/current/libpq-ssl.html>
- OWASP, *MCP Security Cheat Sheet* — least privilege and human approval for sensitive actions — <https://cheatsheetseries.owasp.org/cheatsheets/MCP_Security_Cheat_Sheet.html>
- Datadog Security Labs, *SQL injection in the Postgres MCP server* — why the role, not the parser, is the control — <https://securitylabs.datadoghq.com/articles/mcp-vulnerability-case-study-SQL-injection-in-the-postgresql-mcp-server/>
- Shipped code: `addons/pro/lib/database/src/Domain/ValueObject/Database/{ConnectionDescriptor,ScopeDescriptor,PrincipalRef,RowFilterRule}.php`, `addons/pro/lib/database/src/Domain/Service/Database/{GrantTier,RefusalCode}.php`, `includes/database/class-wp-mcp-ai-db-limit-defaults.php`, `addons/pro/includes/admin/class-wp-mcp-ai-database-settings-page.php`.
