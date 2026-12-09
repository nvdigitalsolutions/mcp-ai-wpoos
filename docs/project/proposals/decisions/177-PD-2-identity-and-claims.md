# PD-2 — Identity and claim names

- **Status:** proposed
- **Verified:** no — the runtime rows in "Confirmation evidence" are still open
- **Date:** 2026-12-03
- **Decision-makers:** Platform lead; security reviewer
- **Consulted:** Partner IdP administrator; NV oOS REST/authenticator owner
- **Informed:** Pilot squad; partner security
- **Scope:** platform
- **Due:** Week 0, Day 3
- **Default if unanswered:** Auth0 tenant; RS256; `sub`, `scope`, `aud`, plus namespaced `tenant_id` / `assistant_id` / `roles`
- **Blocks:** P1-2 (claim normaliser), P1-6 (gateway claim input), A4-5 (Python token provider), and therefore A4-6 and A4-7
- **Parent:** [177 — Decision checklist](../177-pilot-readiness-decision-checklist.md)

## Context and Problem Statement

The policy engine is merged and evaluates a `PolicySubject` per call. What does not exist
is the mapping **from a JWT to that subject**, and it cannot be written against a guessed
schema: a wrong claim name fails closed in Week 1, while an over-broad role claim fails
*open*. The pilot therefore needs the issuer, the claim names, and the audience value
settled in writing before P1-2 starts.

Audience binding is not optional. The MCP authorization specification makes the RFC 8707
`resource` parameter a **MUST** for clients and requires the server to validate that the
token audience matches itself. But RFC 8707 makes the authorisation server's handling of
`resource` only a **SHOULD** — so a fully compliant client can still be issued a token
with no `aud` at all. The server-side check is the only reliable control, which is why
"absent audience" is a named failure mode below rather than an afterthought.

## Decision Drivers

- Claims must be collision-safe and owned by a URI NV oOS controls.
- Tenant selection must be server-verified, never client-supplied.
- Tokens must not be forwarded to tools.
- The map must fail closed on missing, wrong, or absent claims.
- Per-tool granularity must stay in the policy engine, not in the token.

## Considered Options

1. Namespaced custom claims plus coarse scopes.
2. Non-namespaced custom claims.
3. Fine-grained per-tool scopes in the token.
4. Roles only, no scopes.

## Decision Outcome

Chosen option (recommended): **Namespaced custom claims plus coarse scopes, with `aud` =
the canonical MCP resource URI**, because it is collision-safe, keeps per-call policy
authoritative, and matches both the MCP specification and Auth0's guidance.

### The claim map

| Purpose | Claim | Source | Notes |
|---|---|---|---|
| Stable subject | `sub` | standard | Never use email; it is mutable and reassignable |
| Tenant | `https://nvoos.example/tenant_id` | Auth0 Action | Required on every token that touches tenant data |
| Assistant | `https://nvoos.example/assistant_id` | Auth0 Action | Binds a token to one assistant surface |
| Roles | `https://nvoos.example/roles` | Auth0 Action | Coarse names only; never per-tool grants |
| Scopes | `scope` | standard | Space-delimited, RFC 6749/9068; capability families |
| Audience | `aud` | API identifier | The canonical MCP resource URI, e.g. `https://client.example.com/wp-json/mcp-ai/v1/mcp` |

Replace the `nvoos.example` namespace with the URI the partner's IdP will actually issue;
the decision is the *shape*, not that literal host.

### Four rules that make the map safe

1. **Claims are inputs to policy, not the policy.** The per-call policy engine remains
   authoritative; a role claim cannot by itself authorise a database write.
2. **Tenant selection is verified server-side.** A tenant claim *selects* a tenant; the
   principal's current membership is checked before any tenant-scoped query. Client-supplied
   tenant identifiers are selectors, never authorisation.
3. **Tokens are never passed through.** The runtime mints its own downstream credential if
   one is needed; it does not forward the caller's token.
4. **An absent audience fails closed.** A token with a valid signature but no `aud`, or an
   `aud` that does not name this resource, is rejected with 401 — never treated as "audience
   unknown, allow". "Names this resource" follows the same canonicalisation the gateway
   applies: the resource itself, its trailing-slash form, and the `/mcp` (or parent) form. A
   bare host does not satisfy an endpoint resource.

### Consequences

- Good, because revocation and claim changes are centralised in the IdP.
- Good, because the policy engine, not the token, owns per-tool decisions.
- Bad, because two systems (IdP + policy) must agree; the negative matrix is the drift test.
- Bad, because namespaced claims are verbose and need an Auth0 Action per tenant app.

## What is already implemented

The evidence below signs a mapping, not a build. These merged pieces already consume the
map and will fail closed against a bad one:

| Surface | Path | Behaviour |
|---|---|---|
| Policy profile loader | `lib/core/src/Domain/Service/Policy/` | Rejects unknown top-level keys; denies by default |
| Evaluator | `lib/core/src/Domain/Service/Policy/` | Deterministic decision id; condition paths include `subject.roles`, `subject.scopes`, `subject.capabilities`, `subject.tenant_id` |
| Deny-only guard | `lib/core/src/Application/Tool/ClaimPolicyGuard.php` | Denies on missing subject, tenant, or approval ticket |
| REST gate | `includes/rest/class-wp-mcp-ai-rest-policy-gate.php` | 401 unauthenticated → 403 not configured / denied → 428 approval required |
| DB policy guard | `includes/class-wp-mcp-ai-db-policy-guard.php` | Tier + tenant from context, audits `resource.type = db` |
| Negative matrix | `tests/security/test-policy-negative-matrix.php` | 12 cases, each asserting fail-closed and an audit entry |

**P1-2 is the only missing piece**: the JWT → `PolicySubject` normaliser. Its gate is this
ADR's evidence matrix, which is why the decision must be signed first.

## Decision evidence — gates `accepted`

Eight items, all producible in Week 0 because none of them depends on code this decision
unblocks. When every row is ticked and "good looks like" is satisfied, set `Status: accepted`.

| # | Evidence | Owner | How to produce it | Good looks like | Done |
|---|---|---|---|---|---|
| E2.1 | Issuer URL and JWKS endpoint, in writing | Partner IdP admin | IdP tenant settings → OIDC discovery document | Both URLs recorded; discovery reachable from the pilot host | ☐ |
| E2.2 | Signing algorithm and key-rotation policy | Partner IdP admin | IdP signing-key settings | RS256 (or ES256); rotation interval and JWKS cache TTL stated; overlap window documented | ☐ |
| E2.3 | Canonical MCP resource URI (`aud`) | Platform lead + partner | The public URL the MCP endpoint will serve | Exact string, including scheme, host, and path; no trailing slash ambiguity | ☐ |
| E2.4 | Redacted decoded token showing every claim in the map | Platform lead | Decode one real token; redact `sub` and values | All six claim rows present; namespaced URIs match E2.3's issuer domain | ☐ |
| E2.5 | Four test principals and their claim sets | Partner IdP admin | Create viewer, editor, admin, service users | Each has the intended role, tenant, and scope; `sub` values recorded in the evidence pack | ☐ |
| E2.7 | Confirmation the plan can emit namespaced claims | Partner IdP admin | Check the subscription tier; Auth0 Actions availability | Written yes/no; if no, the fallback is a custom API gateway claim transform, recorded as a deviation | ☐ |
| E2.8 | Tenant membership source of truth | Data/platform lead | Where `(sub, tenant_id)` membership lives | Named table or IdP field; the check is server-side and current (not a token-only assertion) | ☐ |
| E2.9 | Token lifetime and refresh posture | Partner security | IdP token settings | Access-token TTL stated; refresh/rotation path stated; no long-lived service token without expiry | ☐ |

**Why E2.6 is not in this table.** The JWT-level matrix is produced by the claim normaliser
that this decision unblocks (P1-2). Requiring it as a precondition would make the record
unsignable by construction.

## Confirmation evidence — gates `verified`

Run after P1-2 and A4-5 land. Record the result under the Confirmation section, not the Status
line — the decision is already accepted by then.

| # | Evidence | Owner | Earliest | Good looks like | Done |
|---|---|---|---|---|---|
| E2.6 | JWT-level matrix N1–N5 + N3b through the WordPress path | Platform lead | After P1-2 merges | All fail closed; **N3b (absent `aud`) returns 401**, not a passthrough | ☐ |

### Failure-mode table (the acceptance test)

Run each row and record the HTTP status. A single `allow` on a deny row is a failed
confirmation, and a regression to fix before Phase 2.

| Failure | Input | Required result |
|---|---|---|
| Expired | `exp` in the past, valid signature | 401 `invalid_token` |
| Wrong issuer | Token from another issuer | 401 `invalid_token` |
| Wrong audience | `aud` names a different resource | 401 `invalid_token` |
| **Absent audience** | Valid signature, no `aud` claim | **401 `invalid_token`** |
| Missing tenant claim | Tenant-scoped call, no `tenant_id` | 403; never unscoped |
| Non-member subject | Valid token; subject not a member of the claimed tenant | 403 or 404; zero tenant data |
| Over-broad role | Viewer claims `admin` for a write tool | Deny at the policy layer; role alone is insufficient |

**The gateway already meets this standard.** `audienceMatches()` in
`addons/mcp-gateway/src/oauth/jwt.js` wraps a non-array `aud` as `[aud]` and requires
`typeof value === 'string'`, so `undefined`, `null` and `''` all fail, and `[]` fails through
`.some()` on an empty array. The suite covers the empty-array case; the other three are correct
but untested — three assertions would turn an accident of the type guard into a guarantee.
Rule 4 therefore brings the WordPress path up to the gateway's standard rather than imposing a
new one.

## Pros and Cons of the Options

### Option 1 — Namespaced claims + coarse scopes

- Good, because it avoids collisions and keeps the token small.
- Good, because scopes express capability families, not individual tools.
- Bad, because namespaced claims are verbose.

### Option 2 — Non-namespaced claims

- Good, because it is shorter.
- Bad, because collision risk and ambiguous ownership; Auth0 advises against it.

### Option 3 — Per-tool scopes

- Good, because the token alone could authorise a tool.
- Bad, because scope explosion, stale grants, and slow revocation; the policy engine does
  this better and can change without reissuing tokens.

### Option 4 — Roles only

- Good, because it is simple.
- Bad, because roles cannot express read vs write at the database; policy would have to guess.

## Sign-off

| Role | Name | Decision | Date |
|---|---|---|---|
| Platform lead | | accepted / accepted (default) / superseded | |
| Security reviewer | | | |
| Partner IdP administrator | | | |

## More Information

**Sources**

- [MCP Authorization specification](https://modelcontextprotocol.io/specification/2025-06-18/basic/authorization) — RFC 8707 `resource` is a MUST for clients; servers MUST validate audience and MUST NOT transit foreign tokens.
- [Auth0 — Create custom claims](https://auth0.com/docs/secure/tokens/json-web-tokens/create-custom-claims) — namespaced custom claims.
- [OWASP Multi-Tenant Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html) — client-supplied tenant identifiers are selectors, not authorisation.
- [RFC 8707 — Resource Indicators for OAuth 2.0](https://www.rfc-editor.org/rfc/rfc8707) — authorisation-server handling of `resource` is a SHOULD.

**Related**

- [177 — Decision checklist, PD-2](../177-pilot-readiness-decision-checklist.md)
- [Negative test matrix](../177-pilot-readiness/negative-test-matrix.md) — N1…N5, N3a/N3b
- [Week-0 evidence pack](../177-pilot-readiness/week-0-evidence-pack.md)
