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
  auth shapes below. **Chosen for V5:** `@hvgllc/hvgerp-mcp` (MIT, 147 tools),
  run over stdio behind [`examples/erpnext-mcp-readonly/`](../../erpnext-mcp-readonly/README.md)
  — the facade is what makes the surface read-only. The packages previously
  listed here are not installable: `erpnext-mcp-server` is unpublished (404)
  and `erpnext-mcp` was unpublished on 2026-02-04.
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
   MCP App. **The MCP app config has no per-tool allowlist**
   (`sanitize_app_config()` accepts label, URL, auth, token, timeout only), so
   this has to be a server-side gate — that is what
   [`examples/erpnext-mcp-readonly/`](../../erpnext-mcp-readonly/README.md) is for.
3. Attach the app to **one** dedicated assistant (the cap is 10 MCP apps per
   assistant).
4. Verify `tools/list` and one read tool through a chat turn.
5. Keep write tools disabled until the read path, audit and approval flow are
   trusted.

V5 proved two independent controls: the facade's 13-tool allowlist (a write
call answers `-32602`) and the read-only API role (a direct write answers
**403**).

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
  upstream configuration, not in the bridge. The facade's verbose mode logs
  request lengths and headers only, never body bytes.
- The facade bounds request bodies (`MCP_READONLY_MAX_BODY`, 1 MiB), gives the
  upstream child a deny-by-default environment (no `MCP_AUTH_TOKEN`), and kills
  a hung upstream after `ERP_MCP_TIMEOUT` (30 s). A refused write never starts
  the child. See the facade README's audit section for the tested behaviour.
- If ERPNext is on a private network, use a documented allowlist exception or
  a public reverse proxy; never disable the SSRF guard globally.
- Keep the MCP server's dependencies patched (the Frappe/ERPNext CVE stream is
  active; see Proposal 187's research §4).
- **Host allowlist.** `WP_MCP_AI_MCP_App_Registry::is_url_allowed()` rejects a
  host that is not in `mcp_app_allowed_hosts` (or the
  `WP_MCP_AI_MCP_APP_ALLOWED_HOSTS` constant, which hard-overrides the
  setting). Add the MCP host before saving the app; an empty allowlist is
  permissive but logged as a warning.
- **Token shape can matter at the edge.** A Cloudflare quick tunnel dropped
  POSTs carrying one 48-hex token (`000` on every HTTP version) while a
  prefixed `nv5_…` token passed. If a tunnel starts failing only for
  authenticated requests, rotate the token before debugging the code.
- **Old cURL + HTTP/2.** A Cloudways host hit `PROTOCOL_ERROR` on HTTP/2 POST
  to a quick tunnel; the `wp_mcp_ai_mcp_app_request_args` filter can force
  `httpversion => '1.1'` for that host.

## 6. Rollback

1. Detach the MCP App from the assistant.
2. Disable or delete the Remote Site connection.
3. Revoke the ERPNext API user's key and the MCP bearer token.
4. Confirm the bridge still lists the assistant and chat works without the
   ERPNext tools.
