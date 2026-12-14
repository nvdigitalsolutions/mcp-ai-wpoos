# Proposal 206 — Implementation Plan: Tailscale / Aperture Private Plane

**Status:** 🔮 PENDING — only Phases 0–1 are recommended for approval
**Date:** 2026-12-14
**Effort:** 10–16 dev-days across five phases; 3–5 days for the recommended Phases 0–1
**Companion to:** [`206-mcp-gateway-tailscale-aperture-integration-proposal.md`](./206-mcp-gateway-tailscale-aperture-integration-proposal.md) · [`206-mcp-gateway-tailscale-aperture-integration-research.md`](./206-mcp-gateway-tailscale-aperture-integration-research.md)
**Skill:** `mcp-ai-wpoos-gateway-ops`

---

## 0. Execution Principles

1. **The public plane is immutable in this programme.** No change to `https://mcp.nvoos.pro` auth, tool names, OAuth metadata, listings, or Velocity deployment in Phases 0–1. Phase 2 changes are additive and default-off. Phase 3 runs on a separate host.
2. **Adopt identity; build glue.** Tailscale supplies identity and private transport. Aperture (if adopted) supplies per-user grants and credential custody. The gateway gains only small, testable glue.
3. **Every phase is reversible.** Phase 0–1 rollback is deleting an Aperture connector/grant and revoking one key. No database migration, no schema change, no public config change.
4. **No Funnel.** Not for Aperture, not for the private replica.
5. **Measure before building.** Do not build a tool-list cache or a prefix mode until the pilot shows the pain. The default path must remain unchanged.
6. **Fail closed.** New identity code must ignore spoofed headers, reject ambiguous configuration at boot, and never trust `Tailscale-*` on a non-loopback socket.

---

## 1. Phase 0 — Decision and Spike (1–2 days)

**Goal:** prove Aperture can list and call the public gateway with a read-only key, and record the protocol behaviour that determines whether Phases 2–4 are viable.

### 1.1 Tasks

| # | Task | Output |
|---|---|---|
| 0.1 | Record owner answers to OQ-1…OQ-7 in the proposal decision record. | Updated §0.2 |
| 0.2 | Tailnet readiness: MagicDNS, HTTPS, device approval, Tailnet Lock, tags `tag:aperture` and `tag:mcp-private`, GitOps-managed policy file. | Tailnet checklist in the runbook |
| 0.3 | Stand up the Aperture trial instance. **Immediately narrow the shipped default grants**: remove `role:admin` from `*`, remove unused `models: "**"`, keep only the intended operator group. | Aperture config revision |
| 0.4 | Create a dedicated gateway key (32-byte base64url) bound to **`demo` only**. Add it to `GATEWAY_PUBLIC_KEYS` without touching existing keys. | A human label recorded in the pilot log; never the raw key in docs. |
| 0.5 | Confirm the `demo` Fleet Operator token's allowed tools are read-only: **`get_environment_status` only**. `deep_research` is not read-only (`readOnlyHint: false`) and is excluded from the pilot. | Upstream allowlist verification |
| 0.6 | Add the Aperture connector `nvoos` (`protocol: mcp`, `url: https://mcp.nvoos.pro/mcp`, `auth.type: bearer_token`, `labels: ["nvoos","private"]`). | Connector config |
| 0.7 | Run the MCP handshake: `initialize`, `tools/list`, one `tools/call`. Capture whether Aperture uses sessions, SSE, or stateless JSON; record the exact request/response shape. | Spike notes appended to the research doc |
| 0.8 | Preflight tool names: `npm run check:tool-names -- --url https://mcp.nvoos.pro/mcp --key "<key>" --connector nvoos`; fail if any name exceeds 64 chars or violates `^[a-zA-Z0-9_-]{1,64}$`. | Script output |
| 0.9 | Record the polling interval and the upstream `tools/list` request rate observed on `demo`. | Load note |
| 0.10 | Stop/go review. | Decision memo |

### 1.2 Commands and checks

```bash
# Public-plane health must be unchanged before and after.
curl -s https://mcp.nvoos.pro/health | jq .
curl -s https://mcp.nvoos.pro/.well-known/oauth-protected-resource | jq .

# Direct gateway smoke (replace <key>).
curl -s -X POST https://mcp.nvoos.pro/mcp \
  -H "Authorization: Bearer <key>" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json, text/event-stream" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
```

```js
// Tool-name preflight (run against the live tools/list output).
const names = tools.map((t) => `nvoos_${t.name}`);
const bad = names.filter((n) => !/^[a-zA-Z0-9_-]{1,64}$/.test(n));
if (bad.length) {
  console.error('Invalid names:', bad);
  process.exit(1);
}
```

### 1.3 Exit criteria

- `tools/list` returns `nvoos_demo_get_environment_status`, with no `_meta.gateway.errors`.
- One `tools/call` succeeds and is visible in Aperture's audit/usage view.
- Every exposed name is a legal MCP tool name ≤ 64 characters.
- The public gateway's `/health`, OAuth metadata, and existing key paths are unchanged.
- The Aperture default admin grant has been removed.
- Spike notes record the transport/session behaviour and polling rate.

### 1.4 Stop conditions

- Aperture cannot complete the handshake with the gateway's stateless surface after a reasonable compatibility investigation.
- Tool names cannot be made legal.
- The Aperture instance cannot be locked down to the intended operator group.

### 1.5 Phase 0 status (2026-12-14)

Phase 0 is **complete against a single operator**; the multi-user Phase 1 grant
(`group:nvoos-ops`) and the dedicated key remain open.

| Exit criterion | Status |
|---|---|
| `tools/list` returns the read-only tool, no `_meta.gateway.errors` | ✅ both tools discovered; grant-scoped chat surface shows `nvoos 1/1` |
| One `tools/call` visible in audit/usage | ✅ WordPress 7.2 · PHP 8.2.36 · https://nvoos.pro; Logs shows `nvdigitalsolutions · Aperture-Chat/1.0 · 2 tool uses` |
| Every exposed name legal ≤ 64 chars | ✅ preflight PASS (`nvoos_demo_get_environment_status`, 33) |
| Public gateway unchanged | ✅ `/health`, discovery, and OAuth metadata unchanged |
| Aperture default admin grant removed | ✅ `everyone → admin` deleted after owner-scoped admin added |
| Spike notes record transport/polling behaviour | ✅ research §5.8 |

**Root-cause finding for the handshake:** the gateway downgrades `initialize`
`2025-11-25` → `2024-11-05` and answers `GET /mcp` with JSON discovery rather
than an SSE stream. Aperture's legacy connect therefore stalled at `TOOLS:
None`. Setting `disable_standalone_sse: true` on the connector resolved it with
no gateway change (D-13). Gateway-side fixes are Phase 2 items in §3.

**Phase 0 also disproved two research assumptions:** the gateway's AS metadata
does advertise DCR, and Aperture recommends it — so per-user OAuth is a viable
Phase 2 identity upgrade, not an impossibility.

---

## 2. Phase 1 — Private Pilot (2–3 days)

**Goal:** a small operator group uses Aperture to reach a read-only subset of the gateway, with no gateway key in their agent configs, and with a reviewed audit/retention posture.

### 2.1 Tasks

| # | Task | Output |
|---|---|---|
| 1.1 | Create `group:nvoos-ops` in the tailnet; add 3–5 pilot users. | Policy file change |
| 1.2 | Grant only `nvoos/tools/demo_get_environment_status` to `group:nvoos-ops`. Do not use `demo_*`: it includes `deep_research`, which is not read-only. Deny everything else by omission. | Aperture grant |
| 1.3 | Explicitly deny `Tailnet` and `TailnetSSH` to all NV oOS groups; break-glass only. | Aperture grant/negative test |
| 1.4 | Set capture retention to zero (`database.retention.duration: "0"`, `require_export: false`). Review hooks and exporters; disable anything that forwards payloads. | Aperture config |
| 1.5 | Optional: add posture predicates (`posture:hasEgress` / `noEgress`) and a label scheme (`nvoosCustomerData` / `nvoosNoCustomerData`). | Aperture grant |
| 1.6 | Verify attribution: every pilot call resolves to a Tailscale login or tag in Aperture; the gateway audit shows the dedicated key (handle the raw key as sensitive; do not paste it into reports). | Audit notes |
| 1.7 | Write the runbook: onboarding, offboarding, key rotation, grant change, incident, rollback. | `docs/operations/deployment/mcp-gateway-tailscale-aperture-setup.md` |
| 1.8 | Run the pilot for 3–5 users for one week; collect feedback on tool discoverability (`nvoos_demo_get_environment_status`) and latency. | Pilot review |
| 1.9 | Stop/go for Phase 2 (ergonomics) and Phase 3 (private replica). | Decision memo |

### 2.2 Negative tests

- A tool outside `demo_get_environment_status` is absent from `tools/list` and rejected on `tools/call`.
- A write tool is denied even if the user guesses its name.
- `Tailnet`/`TailnetSSH` tools are absent for the pilot group.
- A revoked grant removes the tools on the next list.
- Removing the gateway key from Aperture breaks only the Aperture path; the public plane still works.
- Capture retention is zero (inspect the saved configuration, not just the UI).

### 2.3 Exit criteria

- 3–5 users complete a real task through Aperture.
- No agent config contains a gateway key.
- The denied-tool and revoked-grant tests pass.
- The retention/hooks review is signed off.
- The runbook is executable by someone who did not build it.
- The public plane has zero regressions.

### 2.4 Rollback

1. Delete the Aperture connector and grant (tools disappear immediately).
2. Remove the dedicated key from the gateway; move it to `GATEWAY_PUBLIC_KEYS_PREVIOUS` only if a consumer needs a grace window, then remove it.
3. Revoke the Aperture trial instance if the pilot is abandoned.
4. No gateway code or public config change to revert.

---

## 3. Phase 2 — Optional Gateway Ergonomics (2–3 days, conditional)

**Goal:** reduce double-prefix friction only if the pilot proves it is a real problem. This phase is **not** required for the architecture and must not change default behaviour.

### 3.1 Tasks

| # | Task | Files | Tests |
|---|---|---|---|
| 2.1 | Add optional non-secret key labels (`GATEWAY_KEY_LABELS` → policy `keyLabel`) so per-key policy can match a label without duplicating the raw key. Only if per-key policy is required. | `src/utils/config.js`, `src/policy/evaluator.js`, docs | Config/policy tests |
| 2.2 | Add `GATEWAY_TOOL_PREFIX_MODE=slug|none` (default `slug`). Validate `none` only when every configured key binds exactly one site; otherwise boot fails. | `src/utils/config.js`, `src/utils/namespacer.js`, `src/routes/mcp.js` | `src/utils/namespacer.test.js`, `src/utils/config.test.js`, `src/routes/mcp.test.js` |
| 2.3 | Preserve legacy dot-prefixed `tools/call` compatibility in both modes. | `src/utils/namespacer.js` | Existing tests |
| 2.4 | Document the mode and its ambiguity rule. | `addons/mcp-gateway/README.md` | Docs check |
| 2.5 | Measure `tools/list` polling load; only if it exceeds the agreed budget, design a cache. Do not build the cache speculatively. | Spike note | — |

### 3.2 Design notes

- `none` is only safe when a key is bound to one site. A multi-site key with `none` cannot map a bare tool name to a site, so boot must reject the configuration.
- The public gateway stays on `slug`; `none` is intended for a dedicated private replica where one Aperture connector maps to one site.
- Do not change the tool-name grammar or the 64-character validation.
- **Key-label gap:** the current policy `key` condition matches `req.gatewayKeyId`, which is the raw configured key. A per-key rule therefore duplicates the secret in `GATEWAY_POLICY`. Do not do that. If per-key policy is required, add `GATEWAY_KEY_LABELS` and a `keyLabel` condition that matches a non-secret label.

### 3.3 Validation

```bash
cd addons/mcp-gateway
node --test src/utils/namespacer.test.js src/utils/config.test.js src/routes/mcp.test.js
```

Exit criteria: default output is byte-identical to today; `none` is covered by tests; ambiguous configuration fails at boot with a clear message; no public-plane change.

---

## 4. Phase 3 — Private Gateway Replica and Trusted Identity (4–6 days, gated)

**Gate:** OQ-1 names a private-site requirement; OQ-4 permits the data flow (no Aperture for sensitive payloads if not).

### 4.1 Deployment tasks

| # | Task | Output |
|---|---|---|
| 3.1 | Provision a tailnet host (existing VM or small VPS) tagged `tag:mcp-private`. | Node in tailnet |
| 3.2 | Run `addons/mcp-gateway` with Docker or systemd; bind to `127.0.0.1:8787`; never `0.0.0.0`. | Service |
| 3.3 | Expose it with `tailscale serve 8787`; verify only tailnet devices can reach it. | Serve route |
| 3.4 | Configure `NVOOS_SITE_<SLUG>_URL` with MagicDNS names; use one key per consumer; leave `GATEWAY_OAUTH_*` unset. | Env config |
| 3.5 | Verify the private site's `/wp-json/mcp-ai/v1/mcp` is reachable over the tailnet and not publicly. | Network test |
| 3.6 | Document the deploy, upgrade, and rollback in the runbook. | Runbook section |

### 4.2 Trusted identity middleware

**New file:** `addons/mcp-gateway/src/middleware/trusted-identity.js`
**Config:** `addons/mcp-gateway/src/utils/config.js`
**Wire:** `addons/mcp-gateway/src/index.js` (after `authMiddleware`, before the MCP router)

| Requirement | Implementation |
|---|---|
| Default off | `GATEWAY_TRUSTED_IDENTITY` unset or `none` → middleware is a no-op. |
| Loopback only | Accept headers only when `req.socket.localAddress` and `req.socket.remoteAddress` are `127.0.0.1` or `::1`. |
| Public listener safe | On a non-loopback socket, ignore `Tailscale-*` headers, log a warning with the trace id, and continue as an ordinary key-authenticated request. Never 500. |
| Allowlist | Read `Tailscale-User-Login`, `Tailscale-User-Name`, `Tailscale-App-Capabilities` only. |
| RFC 2047 | Decode Q-encoded values; reject malformed values and continue without identity. |
| Claims | Attach `gatewayClaims['tailscale.login']`, `['tailscale.name']`, `['tailscale.tags']`, `['tailscale.capabilities']`; add `gatewayIdentity` to the audit record. |
| No auth replacement | The request still requires a valid gateway key (or OAuth token). Identity is additive. |
| Policy | Existing `claims` conditions work; add examples to the policy docs. |

**Config contract (proposed):**

```text
GATEWAY_TRUSTED_IDENTITY=none|tailscale-serve   # default none
GATEWAY_TRUSTED_IDENTITY_HEADER=Tailscale-User-Login  # optional override, advanced
```

Do **not** add a `tailscale whois` subprocess or LocalAPI call in Node. The Serve header path is sufficient for direct user devices; WhoIs would add a privileged dependency and a new failure mode for no additional coverage in this architecture.

### 4.3 Tests

| Test | Expected |
|---|---|
| Loopback + valid `Tailscale-User-Login` | Claim attached; policy can match. |
| Non-loopback + forged header | Header ignored; warning logged; request still authenticated by key. |
| Loopback + missing header | No claim; request proceeds. |
| RFC 2047 encoded name | Decoded correctly. |
| Malformed encoding | No claim; warning; request proceeds. |
| `GATEWAY_TRUSTED_IDENTITY=none` | Header ignored everywhere. |
| Policy `claims: {"tailscale.login": ["alice@example.com"]}` | Match only for that login. |
| Audit record | Contains the identity field; no token or key material. |

Run:

```bash
cd addons/mcp-gateway
node --test src/middleware/trusted-identity.test.js src/middleware/auth.test.js src/policy/evaluator.test.js src/routes/mcp.test.js
```

### 4.4 Exit criteria

- A private site is reachable only over the tailnet.
- A direct tailnet user through Serve gets claims and can be policy-matched.
- A forged header on the public listener is ignored and logged.
- No new runtime dependency is added.
- The public gateway is unchanged.

### 4.5 Rollback

1. `tailscale serve reset` / stop the Serve route.
2. Stop the private gateway service.
3. Remove the private node from the tailnet and revoke its auth key/OAuth client.
4. Revert the env/config if the middleware was enabled anywhere else.

---

## 5. Phase 4 — `tsidp` Evaluation (2–3 days, gated)

**Gate:** OQ-7 and a separate decision to revisit the public authorization server. This phase is a **spike**, not a migration.

### 5.1 Tasks

| # | Task | Output |
|---|---|---|
| 4.1 | Deploy `tsidp` on the tailnet per its Docker guide; enable HTTPS/MagicDNS; create an OIDC client for the private gateway. | Running IdP |
| 4.2 | Test OIDC discovery, authorization-code + PKCE, and token claims (`iss`, `aud`, `sub`, `exp`). | Spike notes |
| 4.3 | Test whether `tsidp` can issue a token whose audience matches the gateway's configured `GATEWAY_OAUTH_RESOURCE`; if not, document the gap. | Spike notes |
| 4.4 | Test gateway JWT validation against `tsidp` JWKS in a **separate** private replica config; never change the public Auth0 config. | Test result |
| 4.5 | Decide: adopt for the private plane, defer, or reject. | Decision record appended to the proposal |

### 5.2 Exit criteria

- A written go/no-go with evidence.
- No change to the public Auth0 tenant, the public gateway's `GATEWAY_OAUTH_*`, or the ChatGPT/Claude flows.
- If adopted, the private replica uses `tsidp`; the public gateway stays on Auth0.

### 5.3 Rollback

Unset `GATEWAY_OAUTH_*` on the private replica (or point it back to Auth0), stop `tsidp`, remove its node and OIDC client.

---

## 6. Test Matrix

| Layer | Test | Phase | Pass condition |
|---|---|---|---|
| Public regression | `/health`, OAuth well-known, discovery, static-key `tools/list`, OAuth `tools/list` | 0, 1, 2, 3 | Byte-identical behaviour (except an explicitly approved addition). |
| Aperture handshake | `initialize` → `tools/list` → `tools/call` | 0 | Tools listed and one call succeeds. |
| Aperture grants | Denied tool absent + rejected; revoked grant disappears | 1 | Deny-by-default holds. |
| Tool names | Every exposed name matches `^[a-zA-Z0-9_-]{1,64}$` | 0 | No invalid names. |
| Load | `demo` upstream `tools/list` rate under the agreed budget | 0, 1 | Within budget. |
| Retention | Saved config shows zero retention; hooks/exporters reviewed | 1 | No payload capture. |
| Identity spoof | Forged header on non-loopback | 3 | Ignored + logged. |
| Identity happy path | Loopback + Serve header | 3 | Claim attached; policy matches. |
| Private reachability | Public request to the private gateway fails; tailnet request succeeds | 3 | Only tailnet reachable. |
| Rollback | Remove connector/key/Serve | 1, 3 | Pre-pilot behaviour restored. |

---

## 7. Effort and Ownership

| Phase | Engineering | Owner input | Calendar |
|---|---|---|---|
| 0 | 1–2 days | Tailnet access, Aperture signup, gateway key approval | 2–3 days |
| 1 | 2–3 days | Pilot users, legal/retention sign-off | 1 week (pilot runs in parallel) |
| 2 | 2–3 days | None | 2–3 days |
| 3 | 4–6 days | VM/host, tailnet policy, private-site access | 1–2 weeks |
| 4 | 2–3 days | Decision on the private AS | 2–3 days |

**Recommended approval now:** Phase 0 + Phase 1 = **3–5 dev-days**.

---

## 8. Deliverables

| Deliverable | Path |
|---|---|
| Proposal | `docs/project/proposals/206-mcp-gateway-tailscale-aperture-integration-proposal.md` |
| Research ledger | `docs/project/proposals/206-mcp-gateway-tailscale-aperture-integration-research.md` |
| Implementation plan (this file) | `docs/project/proposals/206-mcp-gateway-tailscale-aperture-integration-implementation-plan.md` |
| Tool-name preflight CLI | `addons/mcp-gateway/bin/check-tool-names.mjs` (Phase 0; shipped in the repo) |
| Tool-name preflight library + tests | `addons/mcp-gateway/src/utils/tool-name-check.js`, `tool-name-check.test.js` (Phase 0; 10 tests) |
| npm script | `check:tool-names` in `addons/mcp-gateway/package.json` |
| Pilot runbook | `docs/operations/deployment/mcp-gateway-tailscale-aperture-setup.md` (new, Phase 0–1) |
| Gateway config reference additions | `addons/mcp-gateway/README.md` (Phase 2–3) |
| Trusted identity middleware | `addons/mcp-gateway/src/middleware/trusted-identity.js` (Phase 3) |
| Tests | `addons/mcp-gateway/src/middleware/trusted-identity.test.js`, plus existing config/namespacer/mcp tests (Phase 2–3) |
| Decision record | §0 of the proposal, updated at each gate |

---

## 9. Stop Conditions (programme-level)

1. Aperture cannot interop with the gateway's stateless MCP surface.
2. Aperture cannot be restricted to a read-only tool subset at both the grant and upstream layers.
3. Zero retention cannot be configured and OQ-4 does not permit payload retention.
4. Tool names cannot be made legal after prefixing.
5. The Aperture quote is disproportionate to the pilot's value.
6. Tailnet Lock/device approval cannot be reconciled with the Aperture node lifecycle.
7. The private-replica host cannot be secured to loopback + Serve only.

On any stop condition: complete the rollback for that phase, record the evidence, and leave the public plane untouched.

---

## 10. Approval Checklist

- [ ] D-1…D-12 approved (private plane, public plane unchanged, no Funnel, no token passthrough, build glue / adopt identity).
- [ ] Phase 0–1 approved (3–5 dev-days).
- [ ] OQ-1…OQ-7 answered or explicitly deferred with an owner.
- [ ] Aperture quote requested; Tailscale seats budgeted.
- [ ] Pilot group named (3–5 users).
- [ ] Data-processing/retention decision signed off.
- [ ] Runbook owner named.
- [ ] Phase 2–4 explicitly **not** approved yet.
