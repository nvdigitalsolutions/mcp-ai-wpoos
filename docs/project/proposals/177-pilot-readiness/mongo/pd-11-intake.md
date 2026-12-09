# PD-11 intake — MongoDB read-only path

- **Status:** open — awaits partner facts
- **Owner:** Data/platform lead; partner DBA
- **Due:** Week 0, day 5
- **Recommended route:** **G9-A** — the official MongoDB MCP server in read-only
  mode, behind the existing MCP App client, with a tenant view and a per-tenant
  read-only user. Choose **G9-B** (native `mongo_*` tools over a sidecar) only
  if per-claim tenant injection, a field allowlist, or filter-template audit is
  contractually required.
- **Defer option:** if MongoDB is out of pilot scope, record `deferred` and
  label the SQL demo “SQL-only”. No access or code is needed.

The engineering half is already demonstrated locally: the fixture and gate in
this folder prove view isolation, a denied source collection, refused writes,
index use, and the official server's hardening flags. What is missing is the
partner's route, view, role, collections, and demo questions.

## Why this exists

The partner's primary datastore is MongoDB. The pilot needs a read-only path
with a database-enforced tenant boundary, server-side JavaScript and write
stages refused, bounded time and document counts, and an auditable tool-call
trail. Those controls are ours to define; the data and the access are theirs.

## The six facts we need

| # | Fact | Why it matters | Default / recommendation | Partner answer |
|---|---|---|---|---|
| 1 | **Route** — `official`, `native`, or `defer` | Official is 4 days and the recommended path; native is 10 days and only for per-claim injection/field allowlist/filter-template audit | `official` | |
| 2 | **Connection and network** — Atlas or self-hosted; host/region; TLS; network path (VPC peering, IP allowlist); residency; vault key for the credential | The assistant never holds the string; the runtime resolves it by `connection_id` | Atlas or self-hosted; TLS 1.2+; private path; **record the vault key, never the string** | |
| 3 | **Tenant boundary** — view name and its `$match` field (G9-A), or the `tenant_field` (G9-B) | This is the isolation predicate; it must be in the database, not the prompt | One view per tenant, `$match` on the tenant field | |
| 4 | **Read-only role** — role name(s) and privileges | The role must allow `find` on the **view** and deny the source collection | `find` on the view namespace only; no `readWrite`, `dbAdmin`, or `clusterAdmin` | |
| 5 | **Collections and fields** — names in scope; allowed fields; PII fields to exclude | The tool layer projects `allowed_fields`; the audit stores the field list, never the values | Read-only views; exclude email/phone/address unless required | |
| 6 | **Demo questions** — three questions the assistant should answer | The gate proves controls; the demo proves usefulness | Three questions over the in-scope views, with the expected answer shape | |

Supporting defaults, so the partner only overrides what differs:

| Setting | Default |
|---|---|
| Read preference | `secondaryPreferred` (`primary` for read-your-writes demos) |
| Per-call timeout | 5000 ms |
| Max documents per query | 100 |
| Server version | `mongodb-mcp-server@3.4.0` (pinned) |
| Telemetry | disabled |
| Logs | `stderr` only; no disk logger |
| Request overrides | prohibited |
| Server-side JavaScript | disabled (`$where`, `$function`, `$accumulator`) |
| Disabled tools | `create`, `update`, `delete`, `atlas`, `export`, `mongodb-logs`, `connect` |

## Evidence to attach

1. The route recorded in the PD-11 ADR.
2. The view definition (structure only, no rows).
3. The role listing, including privileges.
4. A redacted `find` on the view **and** a denied `find` on the source collection.
5. The gate summary from `./gate.sh` against the partner connection (or the
   local fixture if access is still pending).
6. The three demo questions and their expected answer shape.
7. Network and residency confirmation (VPC peering/IP allowlist, region, TLS).
8. Written confirmation of the telemetry and logging policy for the official
   server (or acceptance of the defaults above).

## Commands your DBA can run

Run these against the pilot database and redact values before sharing:

```js
// View definition — structure only.
db.getSiblingDB("app").getCollectionInfos({ name: "orders_acme" }, { name: 1 })

// Role privileges.
db.getSiblingDB("app").getRole("tenant_acme_reader", { showPrivileges: true })

// Allowed: the tenant view.
db.getSiblingDB("app").orders_acme.findOne({}, { _id: 0 })

// Must deny. If this returns a document, the role is too broad: stop and fix it.
db.getSiblingDB("app").orders.findOne()
```

## What we already proved locally

`./gate.sh` runs 33 checks against the synthetic fixture and passes all of
them. The ones that matter for PD-11:

- a tenant user reads only its view; a hostile cross-tenant filter returns 0;
- the same user cannot read the source collection or another tenant's view;
- insert, update, and delete on the view are denied;
- the tenant query uses an index and examines at most six documents;
- the official server starts with `readOnly`, `indexCheck`, server-side JS off,
  telemetry off, request overrides off, a 100-document cap, a 5000 ms timeout,
  and `stderr` logging;
- no write, export, connect, or log tool is enabled; `find`, `aggregate`, and
  `explain` are.

## Acceptance checklist

- [ ] Route recorded (`official`, `native`, or `deferred`).
- [ ] View and tenant predicate recorded (or `tenant_field` for native).
- [ ] Role listing attached; `find` on the view only; source read denied.
- [ ] Connection recorded as a vault key, never a string.
- [ ] `./gate.sh` green against the partner connection; `--strict` has no
      unexpected skips.
- [ ] Three demo questions answered.
- [ ] Network, residency, telemetry, and logging confirmed in writing.

## Security

- Never paste a connection string into this pack. Record the vault key and the
  role name.
- Use a dedicated read-only user. No `readWrite`, `dbAdmin`, or `clusterAdmin`.
- TLS 1.2+ and a private network path; no public 27017.
- Rotate the credential after the pilot.
- The official server is pinned and hardened as listed above; do not relax a
  flag to make a demo work without recording it as a deviation.
