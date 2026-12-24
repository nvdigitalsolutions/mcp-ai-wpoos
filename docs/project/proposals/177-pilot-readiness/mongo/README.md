# MongoDB fixture (PD-11 / M5)

A local, synthetic MongoDB 7 fixture used to prove the read-only Mongo controls
**before** the partner supplies access. Nothing here contains partner data or a
real credential.

The companion [`pd-11-intake.md`](./pd-11-intake.md) lists the six facts the
partner must provide; this fixture lets us demonstrate the controls they are
being asked to approve.

## What it contains

| Object | Name | Purpose |
|---|---|---|
| Database | `pilot` | Fixture database |
| Collection | `orders` | 12 synthetic orders, 6 per tenant; `tenant_id`, `status`, `total`, `email`, `created_at` |
| Indexes | `tenant_status`, `tenant_created` | Let `--indexCheck` pass for tenant queries |
| Views | `orders_acme`, `orders_globex` | `$match` on `tenant_id`; read-only |
| Roles | `tenant_acme_reader`, `tenant_globex_reader` | `find` on the view namespace only |
| Users | `tenant_acme`, `tenant_globex` | Local fixture credentials (synthetic) |

MongoDB checks the view's privilege, not the source collection's: the role can
`find` the view and cannot read `orders`. That is the boundary the gate proves.

## Run

```bash
./gate.sh                    # fixture + official server dry-run (default)
./gate.sh --route=native     # + native Mongo tests when they exist
./gate.sh --route=both
./gate.sh --strict           # skipped gates count as failures
./gate.sh --down             # stop the fixture and delete its volume
```

Requirements: Docker with the daemon running; Node 22.13+ with `npx` for the
official server dry-run. The fixture binds `127.0.0.1:27018` only. The server
is pinned to `mongodb-mcp-server@3.4.0`; bump it deliberately and re-run the
gate when you do.

## Gates and what they prove

| Gate | Slice | Proves |
|---|---|---|
| `seed: 12 orders`, `6 acme`, `6 globex` | — | The fixture is deterministic |
| acme reads 6 rows from `orders_acme` | M5-2 | The view returns only its tenant |
| acme view contains no other tenant; cross-tenant filter returns 0 | M5-2 | Isolation holds under a hostile filter |
| acme cannot read `orders` | M5-2 | The role is scoped to the view, not the source |
| acme cannot read `orders_globex` | M5-2 | Another tenant's view is denied |
| insert / update / delete on the view are denied | M5-4 | The path is read-only |
| the tenant query uses `IXSCAN` and examines ≤ 6 docs | M5-2 | `--indexCheck` can pass on the real predicate |
| `readOnly`, `indexCheck`, `disableServerSideJs`, telemetry off, request overrides off, document cap, timeout, `stderr` logging | M5-1 | The official server's hardening flags are effective |
| no `insert-many`, `update-many`, `delete-many`, `drop-collection`, `create-collection`, `export`, `connect`, `mongodb-logs` in the enabled tools; `find`/`aggregate`/`explain` present | M5-1 | The served tool surface is read-only |

A clean run ends with:

```text
Summary: 33 passed, 0 failed, 0 skipped
```

`--route=native` additionally runs `tests/measurement/test-mongo-*.php` when
the native sibling family exists; until then it reports a skip.

## What it does not prove

- The partner's real view and role names, collections, and tenant field.
- The MCP App bridge with PD-2 claims (M5-3).
- The three demo questions against real data.
- Any MongoDB write path — G9 is read-only by design.

## Security notes

- Credentials in `docker-compose.yml` and `init/01-seed.js` are synthetic and
  local-only. Never reuse them.
- The fixture publishes only on loopback. Do not expose port 27018.
- The gate never connects to the partner cluster and never stores a connection
  string.
- `./gate.sh --down` deletes the data volume; the fixture is disposable.

## Files

| File | Purpose |
|---|---|
| `docker-compose.yml` | Mongo 7.0, loopback port, health check, init mount |
| `init/01-seed.js` | Collections, indexes, views, roles, users |
| `gate.sh` | Fixture + official-server gates |
| `pd-11-intake.md` | The six facts the partner must provide |
