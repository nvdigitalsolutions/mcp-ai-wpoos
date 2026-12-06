# Threat model — NV oOS Frappe bridge

**Proposal:** 187 · **Scope:** `examples/nvoos-frappe-bridge` (the Frappe app, its
SPA and the outbound client) · **Date:** 2026-12-07

Three trust boundaries:

```text
browser ──A── Frappe app ──B── NV oOS target ──C── ERPNext MCP
         (session,        (bearer credential,     (MCP auth, read-only
          CSRF, roles)     TLS, SSRF, redirects)   facade, ERPNext role)
```

Each row names one mitigation and the executed evidence that proves it. Evidence
ids refer to the bench validation plan
([`187-frappe-bridge-bench-validation-plan.md`](../../../docs/project/proposals/187-frappe-bridge-bench-validation-plan.md)):
`A7`…`A18` are the acceptance matrix, `V1*`/`V3*` are the phase run notes.

## A. Browser ↔ Frappe

| STRIDE | Threat | Mitigation | Evidence |
|---|---|---|---|
| Spoofing | Reuse of another user's session | Frappe `sid` cookie; every method calls `frappe.only_for(...)`; `/nvoos` redirects guests to `/login` | A10, A10s, A11, V1 permission matrix |
| Tampering | State change without user intent | POST-only mutating methods; `X-Frappe-CSRF-Token` required and checked by Frappe | A7, A8, A9; V3 asserts the header on the real POST |
| Repudiation | Denying an action | Append-only `Nvoos Bridge Audit` (user, action, outcome, ids, status); no update/delete | A14; V6 rotation drill rows `o8etmfadnp`/`oajs9j7lqf` |
| Information disclosure | Credential or message content in the UI | `boot` returns no secret; audit content off by default; no-secret sweep of HTML, JSON bodies and console | A6b, A14, A15; V3 no-secret sweep |
| Denial of service | One user exhausting the target | Per-user hourly limit; `429` with `retry_after` in the envelope | A12; V6 load profile |
| Elevation of privilege | UI-only “manager” flag abused | Server re-checks roles on every method; `manager` only selects the UI shell | V1 matrix (Manager/User/None) |

## B. Frappe ↔ NV oOS target

| STRIDE | Threat | Mitigation | Evidence |
|---|---|---|---|
| Spoofing | Impersonating the target | HTTPS required outside developer mode; `verify_tls` default on; credential read from `__Auth` only | V1 validation matrix; A6b |
| Tampering | Redirect to another origin | **Redirects are not followed** (`allow_redirects=False`); a `3xx` is `upstream_redirect` (502) and the operator must set the final URL | `test_redirect_is_not_followed`; live estate chat after the change |
| Tampering | Oversized or malformed response | Response read is capped; non-JSON is `bad_upstream_response`; SSE frames parsed defensively | Unit tests; A13 |
| Information disclosure | Upstream URL, body or credential in errors/logs | Error envelopes carry a stable code and a message only; logs scanned for the seeded credential | A13, A15, V1 dump scan (0 matches) |
| Denial of service | A slow target pinning workers | Connect 3.05 s / read timeout from Settings (clamped 3–120 s); per-user limiter in front | A12; V6 load profile |
| Elevation of privilege | Browser choosing the target, tenant or assistant | Base URL, backend, assistant and tenant come from Settings only; request headers are never read | A11; `X-Tenant-Id` set by the client from Settings |
| SSRF | Admin-supplied URL reaching internal services | URL must be absolute http(s), **https** outside developer mode, no userinfo, no fragment; redirects refused | V1 validation matrix (11 cases) |

An administrator can still point the bridge at any host; that is the feature.
The control is that only `Nvoos Bridge Manager`/`System Manager` can write
Settings, and every change is audited.

## C. NV oOS ↔ ERPNext MCP

| STRIDE | Threat | Mitigation | Evidence |
|---|---|---|---|
| Spoofing | Unauthenticated MCP calls | The MCP app sits behind the console's MCP auth; the facade rejects unauthenticated calls | V5 (read-only facade) |
| Tampering | Writes through the tool surface | The facade exposes 13 read tools only; the ERPNext role is read-only; no write tool is registered | V5 |
| Repudiation | Untraceable tool use | NV oOS records `tool_results` per turn; the bridge records tool names in audit | A14; V4 tool names |
| Information disclosure | Over-broad reads | Facade tool list is fixed; scope is the ERPNext role granted to the MCP user | V5 |
| Denial of service | Expensive reads | Upstream timeout and the console's request guard apply | V5 |
| Elevation of privilege | Adding tools at runtime | No per-tool allowlist in the MCP app config (known limitation); the gate is the facade and the role | Residual (V5 note) |

## Residual risks (accepted or blocked)

1. **MCP app has no per-tool allowlist.** The read-only gate lives in
   `examples/erpnext-mcp-readonly/server.py` and the ERPNext role. A future app
   config allowlist would move the control into NV oOS.
2. **The V0 bench is a development server.** Under 5 concurrent chats it
   saturated (16/130 turns hit the 15 s bridge timeout). Capacity must be
   measured again on the production topology (gunicorn + nginx); the numbers in
   the V6 run note are a floor, not a capacity claim.
3. **No TLS origin yet.** Cookie `Secure`/HSTS and scheme preservation cannot be
   verified until the deployment decision is taken (rebuild the droplet vs
   remediate the existing one). See `deploy-digitalocean-cloudflare.md`.
4. **Scheduler liveness is monitored only by Health.** A stopped worker leaves
   the last snapshot looking plausible; the V6 monitoring item adds an alert on
   `last_checked_at` age and on `Health != ok`.
