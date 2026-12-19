# Flowhub MCP Read-Only Discovery Prep (P0.14, Proposal 211)

**Status:** Ready to execute (needs Flowhub admin OAuth login) — 2026-12-16
**Purpose:** Prepare and record the read-only Flowhub MCP discovery described in [Implementation plan](./211-flowhub-order-ahead-and-kaya-delivery-compliance-implementation-plan.md) Phase 0 task **P0.14**.
**Explicit non-goal:** Flowhub MCP is a **discovery aid only**. It is **not** an order path. Order Ahead pickup orders are submitted only through the authenticated REST API (`POST /order-ahead/v0/create`) with a confirmed product identifier; MCP must contain no order/checkout/check-in creation tool. Do not perform MCP writes.

---

## 1. Safety rules

- Use a Flowhub admin account approved by Kaya; the MCP OAuth token inherits that user's Flowhub role permissions.
- Treat the MCP token as a secret: it is stored encrypted in NV oOS `mcp_oauth` on the runtime connection, never in git, docs, screenshots or tickets.
- Read-only only: `tools/list`, describe/schema reads and sample read calls for products/variants/locations/pricing. **No** create/update/delete/check-in/checkout calls.
- Do not copy customer PII into notes; sample data should be anonymised/sanitised.
- If the connector is only needed for discovery, disconnect/revoke the OAuth app after capture and confirm the token is no longer active.

---

## 2. Connection options

### Option A — NV oOS runtime connection (preferred)
- Existing connection: `conn_zcexb9ae2qeg` (`flowhub_mode: mcp`, `flowhub_mcp_url` empty → defaults to `https://mcp.flowhub.com`).
- In NV oOS: assistant **MCP Apps** metabox → Flowhub MCP → complete the OAuth connect flow (`build_flowhub_mcp_app_config`, `auth_type: oauth`; token stored encrypted in `mcp_oauth`).
- Sign in with the approved Flowhub admin account.
- Confirm the connection shows connected and run **Discover Tools** / list tools.

### Option B — External AI client (fallback)
1. Open the client's custom connector settings.
2. Enter the Flowhub MCP server URL: `https://mcp.flowhub.com` (or `https://mcp.flowhub.com/mcp` if the client requires a path).
3. Click **Connect** and sign in with the Flowhub admin account; OAuth grants the same role permissions as that user.

---

## 3. Capture worksheet

Record results in a sanitised internal note (no tokens, no customer data):

| Item | Capture |
|---|---|
| MCP server URL / protocol version / connection date | [fill] |
| Account/user role used (name optional, role only) | [fill] |
| `tools/list` count and full tool names + short descriptions | [fill] |
| Any tool that could create/update orders, check out, check in, adjust inventory or write customer data | [fill — expected: none] |
| Product identifier shape(s) exposed (UUID / numeric / variant) | [fill] |
| Example product fields: productId, variantId, SKU, name, brand, category, type | [fill — sanitised samples] |
| Location identifiers/names exposed (import ID? location UUID? store ID?) | [fill] |
| Pricing/fee/tax/catalogue fields exposed (minor units? currency? medical/recreational flags?) | [fill] |
| Customer fields exposed (name/phone/email/medical card/address) | [fill] |
| Order/status fields exposed (read-only if present) | [fill] |
| Any postback/webhook or endpoint hints in tool schemas | [fill] |
| Error/rate-limit/auth behaviour notes | [fill] |

---

## 4. Acceptance checklist (P0.14)

- [ ] `tools/list` captured with server version (or equivalent).
- [ ] Explicit written confirmation (internal note) of whether the tools list includes any order/checkout/check-in creation tool; expected: **none**.
- [ ] Product/variant/location samples saved (sanitised) and compared against P0.2/P0.4/P0.5 assumptions in the implementation plan §13.
- [ ] MCP token only in runtime storage (`mcp_oauth`); not committed anywhere.
- [ ] Decision recorded: which contract questions the MCP sample answered vs still need Flowhub confirmation.
- [ ] Connector disconnected/revoked if not required for ongoing read-only support.

---

## 5. How results feed the build

- **P0.2 / `flowhub_product_id_field`:** if samples confirm UUIDs vs numeric IDs, set the settings default/fixture accordingly (current configurable values: `product_id`, `variant_id`, `numeric_id`).
- **P0.4 / location IDs:** confirm `location_import_id` vs location/store ID used by Order Ahead vs Orders v1.
- **P0.5 / customer fields:** confirm which customer fields exist on Orders v1 and Order Ahead; leave mapping switches off until confirmed.
- **Fixtures:** update `tests/fixtures/flowhub/*.json` with sanitised shapes; rerun the toolkit contract tests.
- **Plan §13:** record each answer and date; if a contract differs from the current fixture, update payload builder/validator + tests in the same PR.

---

## 6. References

- Implementation plan P0.14 and §13 contract notes: [210 implementation plan](./211-flowhub-order-ahead-and-kaya-delivery-compliance-implementation-plan.md)
- Flowhub MCP product page: https://www.flowhub.com/tools/mcp
- Flowhub developer portal: https://flowhub.stoplight.io/docs/public-developer-portal
