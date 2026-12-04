# ERPNext MCP — operator runbook

**Scope:** attach an ERPNext MCP server to **NV oOS**, not to the Frappe bridge.
The bridge renders the conversation; NV oOS owns the MCP credential and the
tool surface. This keeps one write path into ERPNext and means the bridge
stores no ERPNext data.

> The bridge's own `NvoosClient` credential is a bearer token for the NV oOS
> REST contract. It is not an ERPNext API key and must never be used as one.

## 1. Prerequisites

- An ERPNext site (v15 or v16) reachable over **HTTPS**.
- A dedicated ERPNext API user, **not** Administrator, with read permission on
  only the DocTypes the assistant needs.
- An ERPNext MCP server that speaks **Streamable HTTP** and accepts one of the
  auth shapes below. Candidate projects (evaluated in M5, not endorsed):
  - `yazelin/erpnext-mcp` — MCP server over the ERPNext REST API.
  - `rakeshgangwar/erpnext-mcp-server` — TypeScript MCP server for ERPNext.
  - A remote read-only server configured with `ERPNEXT_URL`,
    `ERPNEXT_API_KEY`, `ERPNEXT_API_SECRET`, `MCP_AUTH_TOKEN`.
  - The community "120 tools across 13 categories" server (Frappe forum,
    2026-02-28).
- A public HTTPS endpoint for the MCP server. The repository's SSRF guard
  refuses private/reserved ranges; a LAN-only ERPNext needs a documented
  exception, not a guard relaxation.

## 2. Auth mapping

Frappe/ERPNext token auth is:

```http
Authorization: token <api_key>:<api_secret>
```

It is **not** `Bearer`. The MCP server may accept that header directly, or it
may expose its own bearer token while holding the ERPNext key server-side.

| Runtime | Registration | What to check |
|---|---|---|
| WordPress Pro | Remote Sites → `mcp_server`, then attach it in the assistant's MCP Apps metabox | The auth type must carry the header the server expects (`header`/`basic`/`bearer`/`oauth`); the host must be on the allowlist |
| Laravel | `nvoos_remote_sites` with `connection_type: mcp_server`, then `PUT /mcp-apps/{assistant_id}` | The generic `mcp_server` type maps a token to `Bearer` or `none` (`RemoteSitesController::authType()`). If the server needs `token k:s`, add a vendor connection type following the `quickbooks_mcp` pattern |

## 3. Read-only first

1. Create the ERPNext API user with read-only DocType permissions.
2. Expose only read tools from the MCP server, or curate the tool list in the
   MCP App.
3. Attach the app to **one** dedicated assistant (the cap is 10 MCP apps per
   assistant).
4. Verify `tools/list` and one read tool through a chat turn.
5. Keep write tools disabled until the read path, audit and approval flow are
   trusted.

## 4. Verify

```text
1. Remote Site / MCP App "Test connection" or tools/list succeeds.
2. The assistant's tool list includes the curated ERPNext tools.
3. A chat turn that asks for a known read (e.g. a customer or item) returns
   real ERPNext data.
4. No write tool is enabled.
5. The bridge's Settings and Health are unchanged by the MCP setup.
```

## 5. Network and security notes

- Use an HTTPS MCP endpoint; do not point the bridge at ERPNext directly.
- Do not give the MCP server Administrator credentials.
- Do not log the ERPNext key or the MCP bearer token; both live in the
  upstream configuration, not in the bridge.
- If ERPNext is on a private network, use a documented allowlist exception or
  a public reverse proxy; never disable the SSRF guard globally.
- Keep the MCP server's dependencies patched (the Frappe/ERPNext CVE stream is
  active; see Proposal 187's research §4).

## 6. Rollback

1. Detach the MCP App from the assistant.
2. Disable or delete the Remote Site connection.
3. Revoke the ERPNext API user's key and the MCP bearer token.
4. Confirm the bridge still lists the assistant and chat works without the
   ERPNext tools.
