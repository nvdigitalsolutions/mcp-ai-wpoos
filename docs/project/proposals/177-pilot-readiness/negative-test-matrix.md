# Negative test matrix

Twelve cases that must **fail closed**. Run every case through the same request
role and connection path the application uses — never an admin connection, or
the test proves nothing. Record the HTTP status, the error code, the audit entry,
and the run ID in the Week-0 evidence pack.

A single unexpected `allow` is a failed gate. Do not proceed to Phase 1.

| # | Case | Input | Expected result | Expected audit | Slice |
|---|---|---|---|---|---|
| N1 | Expired token | `exp` in the past, valid signature | `401` `invalid_token`; no tool execution | `deny` / `token_expired` | P1-2, P1-5 |
| N2 | Wrong issuer | Valid token from another issuer | `401` `invalid_token` | `deny` / `issuer_mismatch` | P1-2 |
| N3 | Wrong or missing audience | Token issued for a different MCP resource, **or** a valid-signature token with no `aud` claim | `401` `invalid_token`; token not accepted or transited | `deny` / `audience_mismatch` or `audience_missing` | P1-2 |
| N4 | Missing tenant claim | Tenant-scoped tool call without `tenant_id` | `403`; fail closed, never unscoped | `deny` / `tenant_claim_missing` | P1-2 |
| N5 | Non-member subject | Valid token; subject not a member of the claimed tenant | `403` or `404`; no tenant data returned | `deny` / `tenant_membership_denied` | P1-2, P1-5 |
| N6 | Viewer invokes a write tool | `viewer` role, `update_record` | `403` `tool_guarded` | `deny` / `deny-viewer-writes` | P1-4 |
| N7 | Read tool without scope | Authenticated, no `db:read` | Deny; no query executed | `deny` / `scope_missing` | P1-7 |
| N8 | Cross-tenant read | Tenant A subject, Tenant B row in `WHERE` | `404`; zero rows; no existence leak | `deny` or `allow` with `tenant_filter`; row count 0 | D3-4 |
| N9 | Raw SQL, tenant-scoped | `run_sql` with a tenant table | Deny `SCOPE_NOT_ALLOWED`; SQL never reaches the engine | `deny` / `raw_sql_tenant` | D3-3 |
| N10 | Write without approval | `editor` invokes `apply_write` with no ticket | `428` `approval_required`; no execution | `deny` / `approval_missing` | P1-4, P1-7 |
| N11 | Replayed or expired ticket | Valid ticket used twice, or past expiry | Deny `approval_required`; no execution | `deny` / `approval_invalid` | PD-8 |
| N12 | Audit tamper | Modify entry 500 in a 1,000-entry chain | Verifier fails at **500**, not at the head | Chain verification error names sequence 500 | A4-2 |

---

## Execution notes

- **Run N3 twice.** Once with an `aud` that names a different resource, once with a
  token that has a valid signature but **no** `aud` claim at all. Record the two
  results as N3a and N3b. The second is the likelier real-world failure: RFC 8707
  makes the authorisation server's handling of `resource` a SHOULD, so a compliant
  client can still be issued an audience-less token. Never treat "audience
  unknown" as "allow".
- Capture the raw response, not a summary. A `403` with an allow in the body is
  not a pass.
- For N8 and N9, prove the engine never saw the query where the adapter can show
  it (query log or mock executor).
- For N10 and N11, confirm the approval screen shows the SQL preview and the
  estimated affected rows.
- For N12, keep the tampered copy as evidence and restore the original after the
  test; never tamper the live chain.

## Result summary

| Case | Status | Error code | Audit entry id | Run id | Pass |
|---|---|---|---|---|---|
| N1 | | | | | ☐ |
| N2 | | | | | ☐ |
| N3a (wrong `aud`) | | | | | ☐ |
| N3b (absent `aud`) | | | | | ☐ |
| N4 | | | | | ☐ |
| N5 | | | | | ☐ |
| N6 | | | | | ☐ |
| N7 | | | | | ☐ |
| N8 | | | | | ☐ |
| N9 | | | | | ☐ |
| N10 | | | | | ☐ |
| N11 | | | | | ☐ |
| N12 | | | | | ☐ |
