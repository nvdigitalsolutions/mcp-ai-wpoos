# PD-2 — Identity and claim names

- **Status:** proposed
- **Date:** 2026-12-03
- **Decision-makers:** Platform lead; security reviewer
- **Consulted:** Partner IdP administrator; NV oOS REST/authenticator owner
- **Informed:** Pilot squad; partner security
- **Scope:** platform
- **Parent:** [177 — Decision checklist](../177-pilot-readiness-decision-checklist.md)

## Context and Problem Statement

Auth0/OIDC token validation exists, but the pilot needs a stable claim map so policy can be evaluated per call. The MCP authorization spec requires audience binding (RFC 8707) and forbids accepting or transiting tokens issued for another resource.

## Decision Drivers

- Claims must be collision-safe and owned by a URI NV oOS controls.
- Tenant selection must be server-verified, never client-supplied.
- Tokens must not be forwarded to tools.
- The map must fail closed on missing or wrong claims.

## Considered Options

1. Namespaced custom claims plus coarse scopes.
2. Non-namespaced custom claims.
3. Fine-grained per-tool scopes in the token.
4. Roles only, no scopes.

## Decision Outcome

Chosen option (recommended): **Namespaced custom claims plus coarse scopes, with `aud` = canonical MCP resource URI**, because it is collision-safe, keeps per-call policy authoritative, and matches the MCP specification and Auth0 guidance.

> This is a stub. Replace `proposed` with `accepted` only after the evidence
> in "More Information" is attached and the confirmation below has passed.

### Consequences

- Good, because revocation and claim changes are centralised in the IdP.
- Good, because the policy engine, not the token, owns per-tool decisions.
- Bad, because two systems (IdP + policy) must agree; drift needs a test.

### Confirmation

A five-case negative matrix fails closed: expired token, wrong `aud`, wrong `iss`, missing tenant claim, subject not a member of the claimed tenant.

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
- Bad, because scope explosion, stale grants, and slow revocation.

### Option 4 — Roles only

- Good, because it is simple.
- Bad, because roles cannot express read vs write at the database.

## More Information

**Evidence to attach**

- Issuer URL and JWKS endpoint, in writing.
- Redacted decoded token showing every claim.
- Pass/fail matrix output.
- Written confirmation that the IdP can emit namespaced claims on the partner plan.

**Sources**

- [MCP Authorization specification](https://modelcontextprotocol.io/specification/draft/basic/authorization)
- [Auth0 — Create custom claims](https://auth0.com/docs/secure/tokens/json-web-tokens/create-custom-claims)
- [OWASP Multi-Tenant Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html)
