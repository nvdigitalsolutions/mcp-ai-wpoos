# MCP Gateway × Tailscale/Aperture — Private Pilot Runbook (Proposal 206, Phases 0–1)

**Status:** 🧪 PILOT RUNBOOK — prepared 2026-12-14
**Scope:** Phase 0 (spike) and Phase 1 (private pilot) of Proposal 206.
**Public plane:** `https://mcp.nvoos.pro` must remain unchanged throughout.
**Companion:** [`206-mcp-gateway-tailscale-aperture-integration-proposal.md`](../../project/proposals/206-mcp-gateway-tailscale-aperture-integration-proposal.md) · [`implementation plan`](../../project/proposals/206-mcp-gateway-tailscale-aperture-integration-implementation-plan.md)

> **Owner-action markers.** Steps marked **[OWNER]** require a Tailscale admin, an Aperture signup, or the Cloudways Velocity dashboard. Everything else can be prepared and verified from the repository or a shell.

---

## 0. What this pilot proves (and what it does not)

**Proves:**

- Aperture can complete the MCP handshake with the public gateway and list/call its tools.
- A deny-by-default grant can restrict an operator group to one read-only tool.
- The gateway key lives only in Aperture, not in agent configurations.
- Aperture's audit/usage view attributes calls to a Tailscale identity.
- Zero retention can be configured and verified.

**Does not prove:**

- Per-user identity at the gateway (Aperture is the identity boundary).
- Private-site reachability (that is Phase 3).
- Write-tool governance (deliberately excluded).
- `tsidp` or any change to the public authorization server.

**Live baseline (verified 2026-12-14):**

```text
GET https://mcp.nvoos.pro/health
→ {"status":"ok","service":"design-mcp-gateway","version":"0.3.4","sites":{"demo":"ok"}}

tools/list with the public demo key
→ demo_get_environment_status   readOnlyHint: true
→ demo_deep_research           readOnlyHint: false
```

**Important:** `demo_deep_research` is **not** read-only — it can schedule background work and persist results. The pilot grant is therefore **`demo_get_environment_status` only**, not `demo_*`.

---

## 1. Prerequisites and stop/go

### 1.1 Accounts and access

- [ ] **[OWNER]** Tailscale admin (Owner, Admin, or Network admin) on the target tailnet.
- [ ] **[OWNER]** Aperture signup for the same tailnet (or a decision to use Aperture standalone, which loses the Tailscale identity benefit).
- [ ] **[OWNER]** Cloudways Velocity dashboard access to edit the gateway env.
- [ ] **[OWNER]** Fleet Operator access on the `demo` site (`nvoos.pro`) to verify the allowlist.
- [ ] A shell with `node` 22+, `curl`, and optionally `jq`.

### 1.2 Decisions

- [ ] OQ-1: is there a named private-site requirement? If no, this pilot is still useful; Phase 3 stays closed.
- [ ] OQ-3: Tailscale seats budgeted; Aperture quote requested.
- [ ] OQ-4: may MCP payloads transit Aperture? If no, configure zero retention and do not add sensitive sites.
- [ ] OQ-5: tailnet policy file is GitOps-managed.
- [ ] OQ-6: Tailnet Lock signing custodian named.

### 1.3 Stop conditions

Stop before creating any key if any of these is true:

- The Aperture instance cannot be restricted to the intended operator group.
- Zero retention cannot be configured.
- The owner does not accept Aperture as a data plane for the `demo` payloads.
- `demo` upstream cannot be restricted to `get_environment_status`.

---

## 2. Tailnet setup **[OWNER]**

### 2.1 Enable the prerequisites

1. Enable **MagicDNS**.
2. Enable **HTTPS** (Aperture and Serve both need certificates).
3. Confirm the tailnet has a policy file you can edit; export it to the GitOps repository if it is not already there.

### 2.2 Create tags

Create two tags (or reuse equivalents):

| Tag | Purpose |
|---|---|
| `tag:aperture` | The Aperture instance. |
| `tag:mcp-private` | A future private gateway replica (Phase 3; can be created now). |

Tag servers; do not leave server nodes owned by a user. Use an OAuth client or a tagged, one-off auth key to provision them.

### 2.3 Baseline tailnet policy

This is a **minimum** example. Adapt names to the real groups; do not paste blindly.

```json
{
  "tagOwners": {
    "tag:aperture": ["group:nvoos-admins"],
    "tag:mcp-private": ["group:nvoos-admins"]
  },
  "groups": {
    "group:nvoos-admins": ["alice@example.com"],
    "group:nvoos-ops": ["bob@example.com", "carol@example.com"]
  },
  "grants": [
    {
      "src": ["group:nvoos-ops", "group:nvoos-admins"],
      "dst": ["tag:aperture"],
      "ip": ["80", "443"]
    }
  ]
}
```

**Rules:**

- No `autogroup:member` access to `tag:aperture`.
- No `tag:aperture` → fleet-wide access; the Aperture node should reach only what it needs.
- Do not grant `Tailnet`/`TailnetSSH` app capabilities to `group:nvoos-ops`.

### 2.4 Device approval and Tailnet Lock

- Enable **device approval** so a new Aperture node cannot silently join.
- If Tailnet Lock is enabled, have the signing custodian sign the Aperture node before it is used.
- Record the node name, tag, and approver in the pilot log.

### 2.5 ACL tests

Add at least two tests to the policy file:

- `group:nvoos-ops` can reach `tag:aperture` on 80/443.
- `group:nvoos-ops` cannot reach any other tagged resource.

Run the policy tests in CI if the tailnet policy file is GitOps-managed.

---

## 3. Aperture setup **[OWNER]**

### 3.1 Create the instance

1. Sign up at <https://aperture.tailscale.com/>.
2. Open `http://<aperture-hostname>/` from a tailnet device and confirm the portal loads.
3. Open `http://<aperture-hostname>/admin/` as the admin.

### 3.2 Narrow the shipped defaults immediately

The shipped default configuration grants everyone who can reach the gateway `role:admin`, all models, and `label:system`. **Remove that default admin grant before adding the gateway connector.**

> **Merge, do not replace.** The snippets in this runbook are fragments. Merge them into the existing Aperture configuration; replacing the whole document can remove providers or your own admin access. Aperture rejects a save that removes the saving user's admin access.

Minimum pilot configuration:

```json
{
  "grants": [
    {
      "src": ["group:nvoos-admins"],
      "app": {
        "tailscale.com/cap/aperture": [
          { "role": "admin" }
        ]
      }
    },
    {
      "src": ["group:nvoos-ops"],
      "app": {
        "tailscale.com/cap/aperture": [
          { "role": "user" },
          { "connectors": ["nvoos/tools/demo_get_environment_status"] }
        ]
      }
    }
  ]
}
```

Delete the default `{"src":["*"] , ... "role":"admin"}` entry. If no LLM models are needed for the pilot, remove `models` grants entirely.

`group:` matching requires visible groups to be enabled for the Aperture gateway (and SCIM/group sync if the estate uses it). Confirm the group resolves before relying on it.

### 3.3 Deny infrastructure connectors

Do **not** grant `Tailnet` or `TailnetSSH` to `group:nvoos-ops`. If they are configured, grant them only to a named break-glass admin and record why.

### 3.4 Set zero retention

In the configuration editor:

```json
{
  "database": {
    "retention": {
      "duration": "0",
      "require_export": false,
      "purge": ["captures", "tools"]
    }
  }
}
```

- `duration: "0"` + `require_export: false` = zero capture retention.
- `purge: ["captures", "tools"]` also drops tool-use data; note that Aperture then skips tool extraction and tool-call hooks may not fire.
- Review `hooks` and `exporters`: zero retention does not stop a hook from forwarding content. Remove or disable every hook/exporter that is not explicitly approved.

### 3.5 Add the gateway connector

```json
{
  "connectors": {
    "servers": {
      "nvoos": {
        "protocol": "mcp",
        "url": "https://mcp.nvoos.pro/mcp",
        "description": "NV oOS fleet MCP gateway (private pilot, read-only)",
        "labels": ["nvoos", "private"],
        "auth": {
          "type": "bearer_token",
          "secret": "<dedicated gateway key>"
        },
        "disable_standalone_sse": true
      }
    }
  }
}
```

Connector ID rules: letters and digits only; `nvoos` is valid. The connector ID becomes the tool prefix: `nvoos_demo_get_environment_status`.

**`disable_standalone_sse: true` is required for this gateway.** Without it Aperture takes the legacy path, waits on a standalone SSE stream that never arrives, and reports `TOOLS: None`. The gateway answers `GET /mcp` with JSON discovery (not `text/event-stream`) and downgrades `initialize` `2025-11-25` to `2024-11-05`. In the UI this is Advanced → “Disable standalone server event stream (older MCP versions)”. Tool calls and streamed responses still work; only unsolicited server notifications are lost.

### 3.6 Add the grant

Use the grant from §3.2. The exact pattern is:

```text
nvoos/tools/demo_get_environment_status
```

Do **not** use `nvoos/tools/demo_*` for a read-only pilot: that includes `demo_deep_research`, which is not read-only.

### 3.7 Optional posture (only if the threat is real)

Aperture config grants do not express device posture. If posture is required, add a tailnet policy grant with `dst: ["tag:aperture"]` and `srcPosture`, following Tailscale's lethal-trifecta pattern. Keep one source of truth: Aperture config for connector grants, tailnet policy for posture/network grants.

### 3.8 Pilot log (2026-12-14)

Executed against tailnet `nvdigitalsolutions.github` (`tail029f03.ts.net`), node
`aperture` `1.107.0-Aperture-v0.0.93`.

| Step | Result |
|---|---|
| Connector `nvoos` saved (bearer, labels `nvoos`,`private`) | ✅ `Ready` |
| URL Inspect | ✅ `401` + protected-resource + AS metadata + PKCE S256 + DCR advertised |
| First capability fetch | ❌ `TOOLS: None` — legacy standalone SSE stall |
| `disable_standalone_sse: true` | ✅ `TOOLS(1/2)` — both tools discovered |
| Grant scoping | ✅ Chat tool dialog `nvoos 1/1`, only “Nvoos Demo Get Environment Status” |
| Read-only tool call | ✅ WordPress `7.2`, PHP `8.2.36`, `https://nvoos.pro` |
| Attribution | ✅ Logs: `nvdigitalsolutions · Aperture-Chat/1.0 · 5 requests · 2 tool uses` |
| Grants | ✅ `everyone → admin` deleted; owner `admin`; `nvoos/tools/demo_get_environment_status` |
| Retention | ✅ Zero retention; `captures` + `tools` purged; “Sensitive data is never written to disk.” |
| Hooks / exporters | ✅ None configured |

Notes for the next operator:

1. **Order matters when deleting `everyone → admin`.** Add the owner-scoped
   `role: admin` grant first; Aperture rejects a save that would remove the
   saving user's admin rights.
2. **A config save may restart the node.** A `502 Could not reach
   http://aperture.tail029f03.ts.net … context deadline exceeded` right after a
   write is a restart; reload after ~30 s before treating it as a connector
   failure.
3. **`demo_deep_research` is never granted.** It was visible only as the
   second discovered tool on the connector page (`1/2`); the model's tool list
   never contained it.
4. **Pilot key is public-by-design.** The connector currently holds the
   published demo key. Replace it with the dedicated key from §4 before any
   expansion.

---

## 4. Gateway key and upstream allowlist

### 4.1 Generate a dedicated key

```bash
node -e "console.log(require('crypto').randomBytes(32).toString('base64url'))"
```

Record it in the password manager. Do **not** commit it, paste it into a ticket, or put it in `GATEWAY_POLICY`.

### 4.2 Bind it to `demo` only **[OWNER — Velocity dashboard]**

In the Velocity env:

- Add the key to the **single** `GATEWAY_PUBLIC_KEYS` row, bound to `demo` only.
- **Paste-append; never replace the whole env set.** A prior session dropped three site-var groups by replacing the row.
- Do not add a new duplicate row; duplicate `GATEWAY_PUBLIC_KEYS` rows do not merge.
- Fail-closed: a key bound to an unconfigured slug is a boot error. `demo` is configured.

Example shape (single line):

```text
GATEWAY_PUBLIC_KEYS=<existing>=...;<aperture-pilot-key>=demo
```

### 4.3 Upstream Fleet Operator allowlist **[OWNER — demo site]**

On `nvoos.pro` → Settings → External Operators, the `demo` operator used by the gateway must allow **only** `get_environment_status` for the pilot. If `deep_research` remains allowed upstream, the gateway can still expose it to other keys; the Aperture grant is the outer control, but the upstream allowlist is the hard boundary.

### 4.4 Key labels (gateway 0.3.7+)

`GATEWAY_KEY_LABELS` names a key for logs, audit, quota scopes and policy, and
`gatewayKeyId` is no longer the raw key (it is the label, or a `k_<digest>`
fingerprint). Putting the key string in `GATEWAY_POLICY` still duplicates a
secret in a second env var — use a label instead:

```env
GATEWAY_KEY_LABELS=<aperture-pilot-key>=aperture-pilot
```

```json
{ "id": "no-delete", "effect": "deny", "tool": { "match": "delete_*" }, "key": [ "aperture-pilot" ] }
```

Labels must be unique (they scope quotas); a malformed or duplicate label
fails the boot. A raw-key rule still matches at request time but cannot be
replayed by `/admin/policy-sim`, and the gateway logs a boot warning for it.

### 4.5 Restart and verify

**[OWNER]** Save the Velocity env, wait for the restart, then:

```bash
curl -s https://mcp.nvoos.pro/health
# version must still be 0.3.4 (or the current release); uptime resets on restart
# 0.6.0+: the response also carries breakers: { "demo": "closed" } — a
# route-ladder/breaker field; see velocity-setup.md §9.
```

---

## 5. Verification ladder

Run every step. Stop at the first failure.

### 5.1 Public plane unchanged

```bash
curl -s https://mcp.nvoos.pro/health
curl -s https://mcp.nvoos.pro/.well-known/oauth-protected-resource
curl -s https://mcp.nvoos.pro/mcp
```

Expected: health `ok`, OAuth document present, discovery JSON unchanged. The pilot must not alter these.

### 5.2 Direct gateway with the dedicated key

```bash
curl -s -X POST https://mcp.nvoos.pro/mcp \
  -H "Authorization: Bearer <aperture-pilot-key>" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json, text/event-stream" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
```

Expected: `demo_get_environment_status` and `demo_deep_research` are visible **at the gateway** unless the upstream allowlist removes one. The Aperture grant is what hides `deep_research` from pilot users.

### 5.3 Tool-name preflight

From `addons/mcp-gateway/`:

```bash
node bin/check-tool-names.mjs \
  --url https://mcp.nvoos.pro/mcp \
  --key "<aperture-pilot-key>" \
  --connector nvoos
```

Expected: `RESULT: PASS`. The pilot tool `nvoos_demo_get_environment_status` is 33 characters; the preflight also validates the gateway's other names so a future grant cannot introduce an illegal name. Record the output in the pilot log.

### 5.4 Aperture MCP handshake

Aperture's documented walkthrough uses an MCP session. Replace `APERTURE_HOST` with the MagicDNS name:

```bash
APERTURE_HOST="<aperture-hostname>"

SESSION_ID=$(curl -sS -D - -o /dev/null "http://$APERTURE_HOST/v1/mcp" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json, text/event-stream" \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"pilot-check","version":"1.0"}}}' \
  | awk 'tolower($1) == "mcp-session-id:" {print $2}' | tr -d '\r')

curl -sS "http://$APERTURE_HOST/v1/mcp" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json, text/event-stream" \
  -H "Mcp-Session-Id: $SESSION_ID" \
  -d '{"jsonrpc":"2.0","method":"notifications/initialized"}'

curl -sS "http://$APERTURE_HOST/v1/mcp" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json, text/event-stream" \
  -H "Mcp-Session-Id: $SESSION_ID" \
  -d '{"jsonrpc":"2.0","id":2,"method":"tools/list"}'
```

Expected: only `nvoos_demo_get_environment_status` appears (plus any system tools the grant permits). If Aperture's transport negotiation fails, stop and record the request/response shape in the research ledger.

### 5.5 One tool call

Call `nvoos_demo_get_environment_status` through the same session. Expected: the live WordPress/PHP/plugin report, attributed to the pilot user in Aperture's usage view.

### 5.6 Negative tests

| Test | Expected |
|---|---|
| `nvoos_demo_deep_research` in `tools/call` | Absent from `tools/list`; rejected as unknown/forbidden. |
| A write tool guessed by name | Rejected; not listed. |
| `Tailnet` / `TailnetSSH` | Not listed for `group:nvoos-ops`. |
| Remove the grant | Tools disappear on the next list. |
| Remove the gateway key from Aperture | Aperture path fails; public plane still works. |
| Forged `Tailscale-User-Login` on a non-loopback request | Ignored; logged. (The gateway does not trust it in Phases 0–1.) |

### 5.7 Retention and audit

- Inspect the saved Aperture configuration: `database.retention.duration` is `"0"`, `require_export` is `false`.
- Confirm no hook/exporter forwards payloads.
- Confirm the gateway audit records the pilot key id (the key string is used as the id in the current implementation — do not paste it into reports).
- Confirm Aperture attributes the call to the pilot user's login or tag.

---

## 6. Operations

### 6.1 Rotate the gateway key

1. Add the new key to `GATEWAY_PUBLIC_KEYS` and move the old key to `GATEWAY_PUBLIC_KEYS_PREVIOUS` in the same env edit.
2. Update the Aperture connector secret.
3. Verify `tools/list` and one call.
4. Remove the old key from `*_PREVIOUS` once Aperture is confirmed.

### 6.2 Onboard a user

- Add the user to `group:nvoos-ops` in the tailnet policy file.
- Confirm the Aperture grant matches the group.
- Confirm device approval and key expiry.
- Record the user in the pilot log.

### 6.3 Offboard a user

- Remove from the group.
- If the user had a CLI bridge/`ts-unplug` instance, remove that device.
- Confirm the Aperture grant no longer applies.
- Review Aperture usage for the user's last 24 hours.

### 6.4 Incident playbook

| Symptom | Likely cause | Action |
|---|---|---|
| Aperture lists no tools | Connector unreachable, bad key, or grant missing | Check the connector status, `tools/list` directly with the key, and the grant. |
| Aperture lists tools but calls fail | Upstream 401 or upstream timeout | Follow the gateway's upstream-401 playbook; re-mint the `demo` operator token if needed. |
| Tools appear then disappear | Aperture polling can't reach the gateway, or the upstream is degraded | Check `/health/full` and the gateway logs. |
| Public plane healthy, Aperture path down | Aperture instance/network issue | Serve path is not in this phase; use the public gateway directly if the user has a key. |

---

## 7. Rollback

1. Delete the Aperture connector and grant; tools disappear immediately.
2. Revoke the dedicated gateway key: move it to `GATEWAY_PUBLIC_KEYS_PREVIOUS` only if a grace window is needed, then remove it.
3. Remove the pilot users from `group:nvoos-ops` if the pilot ends.
4. Revoke the Aperture instance if it will not be used.
5. Confirm the public plane is unchanged.

No gateway code, public config, or plugin change is involved in Phases 0–1.

---

## 8. Decision gate

At the end of the pilot, answer:

- Did Aperture complete the handshake reliably?
- Were tool names legal and stable?
- Was the read-only grant enforced at both Aperture and upstream layers?
- Was zero retention verified?
- Did users complete a real task?
- Is there a named private-site requirement (OQ-1)?

Then choose:

| Outcome | Next step |
|---|---|
| Clean pilot + per-user grants/credential custody needed | Keep Aperture as the private front door; proceed to Phase 2 hardening. |
| Clean pilot + only a few operators need private access | Drop Aperture; proceed to the Phase 3 Serve + private replica path. |
| Clean pilot + private sites named | Proceed to Phase 3; Aperture optional. |
| Any stop condition | Roll back; leave the public plane unchanged; record evidence. |

---

## Appendix A — Aperture config skeleton

```json
{
  "connectors": {
    "servers": {
      "nvoos": {
        "protocol": "mcp",
        "url": "https://mcp.nvoos.pro/mcp",
        "description": "NV oOS fleet MCP gateway (private pilot, read-only)",
        "labels": ["nvoos", "private"],
        "auth": {
          "type": "bearer_token",
          "secret": "<dedicated gateway key>"
        }
      }
    }
  },
  "grants": [
    {
      "src": ["group:nvoos-admins"],
      "app": {
        "tailscale.com/cap/aperture": [
          { "role": "admin" }
        ]
      }
    },
    {
      "src": ["group:nvoos-ops"],
      "app": {
        "tailscale.com/cap/aperture": [
          { "role": "user" },
          { "connectors": ["nvoos/tools/demo_get_environment_status"] }
        ]
      }
    }
  ],
  "database": {
    "retention": {
      "duration": "0",
      "require_export": false,
      "purge": ["captures", "tools"]
    }
  }
}
```

## Appendix B — Tailscale Serve (Phase 3 preview, not part of the pilot)

```bash
# Build the same image from addons/mcp-gateway/ (there is no published image).
# docker build -t nvoos-mcp-gateway .

# Private gateway replica, bound to loopback.
docker run -d --name nvoos-mcp-private --restart unless-stopped \
  -p 127.0.0.1:8787:8080 \
  --env-file /etc/nvoos/mcp-private.env \
  nvoos-mcp-gateway

# Tailnet-only HTTPS in front of it.
tailscale serve --bg 8787
tailscale serve status
```

Rollback:

```bash
tailscale serve reset
docker rm -f nvoos-mcp-private
```

Do not use `tailscale funnel` for this service.

## Appendix C — Tool-name preflight

```bash
cd addons/mcp-gateway
node bin/check-tool-names.mjs \
  --url https://mcp.nvoos.pro/mcp \
  --key "<gateway-key>" \
  --connector nvoos
```

Exit codes: `0` pass, `1` invalid names, `2` usage/transport error. The key is never printed.

## Appendix D — Cloudflare Access (people/clients, optional)

Use this variant when the consumer is a person or client on an unmanaged
device. Machines we control should use Serve instead.

1. DNS: create `mcp-private.nvoos.pro`, proxied through Cloudflare, pointing
   at the same gateway. Do **not** gate `mcp.nvoos.pro`.
2. Access application: hostname `mcp-private.nvoos.pro`, session duration
   matched to the longest SSE stream, policy allowing the owner and named
   client emails (or an IdP group).
3. Origin hardening: allowlist Cloudflare IPs or put the origin behind
   Cloudflare Tunnel. Without this, Access is bypassable by hitting the origin.
4. Middleware (implemented in gateway 0.4.0 — no custom code required):

   ```env
   GATEWAY_ACCESS_TEAM_DOMAIN=https://<team>.cloudflareaccess.com
   GATEWAY_ACCESS_AUD=<application AUD tag>
   GATEWAY_ACCESS_DEFAULT_SITES=demo
   GATEWAY_ACCESS_REQUIRED_HOSTS=mcp-private.nvoos.pro
   ```

   The gateway verifies the `Cf-Access-Jwt-Assertion` header (RS256 only,
   `kid` → `/cdn-cgi/access/certs`, exact `iss` and `aud`, `exp`/`nbf` with
   skew, `type: app`) and sets `req.gatewayKeyId = access:<sub>` for a person
   or `access:svc:<client-id>` for a service token, with the email as the
   audit label. `GATEWAY_ACCESS_REQUIRED_HOSTS` makes the private hostname
   reject a static key with no token; `GATEWAY_ACCESS_DEFAULT_SITES` is the
   site binding (empty ⇒ 403 `no_sites_bound`). The legacy
   `Cf-Access-Authenticated-User-Email` header is never read.

5. Policy (optional): Access decides *who* may authenticate; the gateway only
   verifies and attributes. To restrict tools per person, key rules on the
   identity or the claim:

   ```json
   { "effect": "deny", "tool": { "match": "delete_*" }, "key": [ "alice@client.example" ] }
   ```

   ```json
   { "effect": "deny", "tool": { "match": "delete_*" }, "claims": { "email": [ "alice@client.example" ] } }
   ```

   There is no implicit deny: a request that matches no rule is allowed, so
   anything that must be blocked needs an explicit rule.
6. Service tokens: issue `CF-Access-Client-Id` + `CF-Access-Client-Secret`
   for scripts and agents that cannot complete an interactive login.
7. Verify: an unauthenticated request redirects to SSO; an authenticated
   request reaches `initialize`; an unsupported tool is denied by policy.
8. Rollback: disable the Access application and remove the private hostname;
   the public plane is untouched.
