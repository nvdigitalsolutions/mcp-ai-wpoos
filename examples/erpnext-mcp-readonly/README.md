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

`ERP_MCP_UPSTREAM` defaults to the **pinned** `@hvgllc/hvgerp-mcp@3.10.0`;
point it at an unpacked tarball or a mirror checkout for anything beyond a
smoke test. See "Provenance and pinning" below.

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

## Provenance and pinning

The upstream is a single-maintainer project (3 stars, 0 forks) and is itself a
fork of `Casys-AI/mcp-erpnext`, whose repository now returns **404**. Two names
in the same family are already gone from npm (`erpnext-mcp` was unpublished on
2026-02-04; `erpnext-mcp-server` was never published). The dependency is
therefore **mirrored and pinned**:

| Thing | Value |
|---|---|
| Mirror | [`nvdigitalsolutions/hvgerp-mcp`](https://github.com/nvdigitalsolutions/hvgerp-mcp) — unmodified fork; `main` tracks upstream |
| Version | `3.10.0` |
| Upstream commit (`gitHead`, also mirror `main`) | `d02abaa39a72e931f26720d36a4c595da3265912` |
| Registry integrity (sha512) | `sha512-hFbKJq8ovaY6//61crq+kfn0vb4p4jVy9CKp5dm/K1zD/J4QUDI45hq7Td2FQdSl1JwvVVvxWgDcmfqW8msTgQ==` |
| Registry shasum (sha1) | `0ca4fdb357754d8726970d655ad9703579297e0b` |
| Licence | MIT — keep the upstream `LICENSE` and notice |
| Provenance | npm attestation, `https://slsa.dev/provenance/v1` |

Rules:

1. **Never float.** `npx -y @hvgllc/hvgerp-mcp` resolves `latest`; pin
   `@3.10.0` (the facade's default), install the pinned tarball, or point
   `ERP_MCP_UPSTREAM` at a mirror checkout.
2. **Verify on deploy.**

   ```sh
   npm view @hvgllc/hvgerp-mcp@3.10.0 dist.integrity
   ```

   must print the sha512 above. A mismatch is a failed deploy, not a warning.
   With a lockfile, `npm audit signatures` also checks the registry signature
   and the SLSA attestation.
3. **If the registry entry disappears**, build from the mirror at `d02abaa…`
   and compare the packed tarball's SHA-1 (`sha1sum` = `0ca4fdb…`) before use.
4. **Do not patch the mirror.** The read-only policy lives in this facade; any
   genuine feature work goes on a branch of the mirror plus an upstream PR, so
   a rebase stays cheap.

## Related

- [`docs/erpnext-mcp.md`](../nvoos-frappe-bridge/docs/erpnext-mcp.md) — the
  operator runbook (registration, auth mapping, rollback).
- [`187-frappe-bridge-bench-validation-plan.md`](../../docs/project/proposals/187-frappe-bridge-bench-validation-plan.md)
  §V5 — the gate this satisfies.
