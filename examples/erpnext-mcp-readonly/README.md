# ERPNext MCP — read-only facade

A small Streamable-HTTP facade over **`@hvgllc/hvgerp-mcp`** (MIT) that exposes a
**curated read set** of ERPNext tools to NV oOS. It exists because the upstream
ships 147 tools including writes, and the NV oOS MCP app config has no per-tool
allowlist — so a read-only gate has to sit in front of it.

```
NV oOS assistant ──HTTPS──▶ this facade ──stdio──▶ @hvgllc/hvgerp-mcp ──▶ ERPNext REST
                              │
                              └── tools/list filtered, tools/call refused outside the set
```

## Why two controls

| Control | What it proves |
|---|---|
| `ALLOWED_TOOLS` in `server.py` | The assistant never sees or calls a write tool. |
| ERPNext API user role `MCP Read Only` | Even a bypass is refused by ERPNext with **403**. |

Both were verified for V5 (Proposal 187): `tools/list` returned only the 13 read
tools, a `tools/call` for `erpnext_customer_create` was refused with
`-32602`, and a direct `POST /api/resource/Customer` with the same key answered
**403**.

## Run

```sh
MCP_AUTH_TOKEN="$(openssl rand -hex 24)" \
ERPNEXT_URL="http://localhost:8090" \
ERPNEXT_API_KEY="…" \
ERPNEXT_API_SECRET="…" \
ERP_MCP_UPSTREAM="node /path/to/hvgerp-mcp.mjs" \
python3 server.py
```

`ERP_MCP_UPSTREAM` defaults to `npx -y @hvgllc/hvgerp-mcp`; pin a path or an
exact version for anything beyond a smoke test.

| Variable | Required | Purpose |
|---|---|---|
| `MCP_AUTH_TOKEN` | yes | Bearer token NV oOS must present. Generate a fresh one per deployment. |
| `ERPNEXT_URL` | yes | ERPNext base URL the upstream calls. |
| `ERPNEXT_API_KEY` / `ERPNEXT_API_SECRET` | yes | Read-only API user (`Authorization: token k:s`). |
| `ERP_MCP_UPSTREAM` | no | Upstream command. |
| `MCP_READONLY_HOST` / `MCP_READONLY_PORT` | no | Listen address (default `0.0.0.0:8790`). |

## Verify

```sh
# health (no auth, no secrets)
curl -s http://127.0.0.1:8790/health

# handshake + curated list
curl -s -H "Authorization: Bearer $MCP_AUTH_TOKEN" -H 'Content-Type: application/json' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list","params":{}}' http://127.0.0.1:8790/

# a refused write
curl -s -H "Authorization: Bearer $MCP_AUTH_TOKEN" -H 'Content-Type: application/json' \
  -d '{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"erpnext_customer_create","arguments":{}}}' \
  http://127.0.0.1:8790/
```

The transport is deliberately **not** a general-purpose MCP proxy: it forwards
one request at a time and drops server-originated messages, which is sufficient
for request/response tools and keeps the bridge small.

## Related

- [`docs/erpnext-mcp.md`](../nvoos-frappe-bridge/docs/erpnext-mcp.md) — the
  operator runbook (registration, auth mapping, rollback).
- [`187-frappe-bridge-bench-validation-plan.md`](../../docs/project/proposals/187-frappe-bridge-bench-validation-plan.md)
  §V5 — the gate this satisfies.
