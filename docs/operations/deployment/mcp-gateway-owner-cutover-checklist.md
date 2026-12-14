# MCP Gateway — Owner Cutover Checklist (Velocity Reconnect + Cloudflare Access)

**Status:** 🔧 OWNER RUNBOOK — prepared 2026-12-14
**Scope:** the two owner-side actions that cannot be performed from the repository — re-establishing Velocity auto-deploy, and switching on the Cloudflare Access private plane for the gateway (Proposal 206, Phase 2).
**Public plane:** `https://mcp.nvoos.pro` must remain unchanged: same hostname, same keys, same directory listing.
**Companions:** [`206 — Tailscale/Aperture integration`](../../project/proposals/206-mcp-gateway-tailscale-aperture-integration-proposal.md) · [`private pilot runbook`](./mcp-gateway-tailscale-aperture-setup.md) (Appendix D) · [`Velocity setup & operations`](./mcp-gateway-velocity-setup.md) · [`gateway README`](../../../addons/mcp-gateway/README.md)

> **Owner-action markers.** **[OWNER]** means the Cloudways console or the Cloudflare dashboard. Everything else can be checked from a shell or the read-only MCP tools.

> **Two corrections to earlier assumptions.**
>
> 1. Signing in to Cloudflare *with GitHub* creates a Cloudflare account. It does **not** create a Cloudflare Access identity provider. Access IdPs are configured separately under Zero Trust → Settings → Authentication.
> 2. A Velocity app supports **one** custom domain, and this app already uses `mcp.nvoos.pro` (confirmed by `velocity_domain_add`'s own contract and by `velocity_app_get`). `mcp-private.nvoos.pro` therefore cannot be attached to the app. It must be a Worker front door — or a tunnel — that forwards to the app.

---

## 0. What "done" means

- [ ] A push to the mirror creates a deployment record **automatically**, with no manual Redeploy.
- [ ] That deployment record's `commit_sha` equals the mirror's `main` HEAD.
- [ ] `/health` reports the version in `addons/mcp-gateway/package.json`.
- [ ] `mcp-private.nvoos.pro` answers `302` to the Access login without a credential.
- [ ] A service token gets `200` and completes `initialize` + `tools/list`.
- [ ] Gateway logs and audit events name the caller `access:<sub>` or `access:svc:<client-id>`.

**Not in scope: network isolation.** On the current origin, Access is an identity and attribution boundary, not a network boundary. §5.6 states the evidence and the decision.

---

## 1. Baseline (verified 2026-12-14)

| Thing | Value |
|---|---|
| Gateway version | `0.4.0` |
| Public health | `GET https://mcp.nvoos.pro/health` → `{"status":"ok",...}` |
| Velocity app | `6711241` — "NV OOS Demo MCP Gateway" |
| Velocity server | `1677389` — "NV OOS MCP Gateway", `nyc3`, `174.138.83.104` |
| Origin FQDN | `nodejs-1677389-6711241.cloudwaysnodeapps.com` |
| Custom domain | `mcp.nvoos.pro` (Cloudflare, status `activated`) |
| Mirror | `nvdigitalsolutions/nvoos-mcp-gateway@main` |
| Mirror HEAD | `4f14725e9ce47a280290e4c2d361a9d0c193a94c` — 2026-12-14T06:34:27Z |
| Newest deployment | `93377` @ `feb1135d68eb38a17026e3b8430ca0652c744aa3` — 2026-12-14T05:56:47Z |
| Git link | `link_status: active`, `auto_deploy: true`, `auto_deploy_locked: false` |

> **The drift, stated plainly.** The console says the link is healthy and auto-deploy is on, yet the mirror advanced at 06:34Z and the newest deployment is from 05:56Z on a different commit. No deployment record exists for `4f14725`. That is the stale-link signature: the console state is healthy, the evidence is not. Fix §3 before trusting any future green build.

Reproduce the check at any time:

```bash
gh api repos/nvdigitalsolutions/nvoos-mcp-gateway/commits/main --jq '.sha'
# read-only MCP: velocity_deployment_history_list { app_id: "6711241", per_page: 1 }
```

---

## 2. The loop that must hold after every gateway change

```text
edit addons/mcp-gateway/**
  → PR → merge to alpha-working
  → sync-mcp-gateway.yml snapshots the subtree and fast-forwards the mirror main
  → Velocity auto-deploy builds the mirror HEAD
  → /health reports the new version
  → tools/list + one tools/call succeed
```

Run every step; stop at the first failure.

1. **Mirror advanced.** `gh api repos/nvdigitalsolutions/nvoos-mcp-gateway/commits/main --jq '.sha'` — note the SHA.
2. **A deployment record exists for that SHA.** Read-only MCP `velocity_deployment_history_list` (`app_id: "6711241"`), newest first. Expected: a record created after the mirror push, `status: success`, `git_pull: true`, and `commit_sha` equal to step 1. If absent → §3.
3. **Version marker.** `curl -sS https://mcp.nvoos.pro/health` — `version` must equal `addons/mcp-gateway/package.json`.
4. **Surface.** `tools/list` returns the expected `demo_*` tools and `_meta.gateway.sites` contains `demo`.
5. **One call.** `tools/call` for `demo_get_environment_status` succeeds.
6. **Identity.** The gateway log line for the call names the key label (`GATEWAY_KEY_LABELS`) or `k_<digest>`, never the raw key.

> **The same-version blind spot.** CI's `deploy-verify` job compares `/health` **version** equality with `package.json`. A same-version content push therefore passes immediately, even if production did not rebuild. Step 2 is the authoritative check; `deploy-verify` is a smoke alarm, not proof.

---

## 3. Velocity reconnect checklist **[OWNER]**

**Precondition:** console access. The MCP Velocity write tools return `403 insufficient_scope` on this account (verified against `velocity_build_config_update`), so the reconnect and env-var changes below must be done in the Cloudways console. Read tools work normally.

- [ ] **Deployment Settings → Git / Source.** The page shows `nvdigitalsolutions/nvoos-mcp-gateway`, branch `main`, status `active`.
- [ ] **Disconnect** the GitHub repository.
- [ ] **Reconnect** → authorize the GitHub App → select `nvdigitalsolutions/nvoos-mcp-gateway` → branch `main`.
- [ ] Confirm **Auto Deploy** is on and not locked.
- [ ] **Save.**
- [ ] **Redeploy** once to prove the link builds.
- [ ] Verify the newest deployment record is **new** (`id` > `93377`), `status: success`, `git_pull: true`, and its `commit_sha` equals the mirror HEAD (`4f14725…` at the time of writing, or newer).
- [ ] **Prove auto-deploy, not just manual deploy.** Make one real mirror push (a trivial gateway change through the normal PR flow), then confirm a deployment record appears **without** clicking Redeploy. This is the only test that distinguishes "the link is repaired" from "the operator can still click buttons".

**Do not confuse the two repairs.**

| Action | Repairs the build | Repairs auto-deploy |
|---|---|---|
| Redeploy | ✅ | ❌ |
| `velocity_build_config_update` with `deploy: true` | ✅ (can pin a commit) | ❌ |
| Disconnect → reconnect GitHub | ✅ | ✅ |

If the reconnect does not work:

1. Re-authorize the GitHub App and confirm the org has not enabled SSO that the installation has not approved.
2. Confirm the sync workflow actually pushed: `gh api repos/nvdigitalsolutions/nvoos-mcp-gateway/commits/main`. The sync is version-guarded — a push whose `package.json` version is older than the mirror tip is skipped by design.
3. Check the merge commit for an absorbed CI-skip marker — GitHub then skips every workflow for that push, including the sync (see `mcp-gateway-velocity-setup.md` §7).
4. As a recovery, dispatch the sync manually: `gh workflow run sync-mcp-gateway.yml --ref alpha-working`.

---

## 4. Cloudflare Access — the design, and the zone gate

### 4.1 Why Access (already decided; recorded for the next reader)

- **Adopted, not built.** No authorization server to own, patch, or rotate keys for.
- **Per-client attribution with nothing to install.** Email One-time PIN works for a client who has no GitHub account and will not install a Tailscale client.
- **GitHub IdP** for the team that already uses GitHub.
- **Tailscale Serve** stays the mechanism for machines we control; **Aperture** stays lab-only.
- **The gateway's key scoping remains the real authorization boundary.** Access adds an identity in front of one hostname; it does not replace `GATEWAY_PUBLIC_KEYS`, policy, quotas, or site bindings.

### 4.2 The single-custom-domain constraint

`velocity_domain_add` documents it: *"A Velocity app supports a single custom domain."* `velocity_app_get` confirms this app's domain is `mcp.nvoos.pro`. Therefore:

- Do **not** call `velocity_domain_add` for `mcp-private.nvoos.pro` — it cannot be attached.
- Put a **Worker** on `mcp-private.nvoos.pro` that forwards to `https://mcp.nvoos.pro`.
- Put a **hostname-based Access application** on `mcp-private.nvoos.pro` in front of the Worker.

Access runs before the Worker (Cloudflare: *"every request is checked before your Worker runs"*), so unauthenticated traffic never reaches the Worker.

### 4.3 Zone gate — STOP until this is answered

`nvoos.pro` resolves through Cloudflare nameservers (`cora.ns.cloudflare.com`, `keenan.ns.cloudflare.com`), and `mcp.nvoos.pro` is a proxied Cloudflare record. That proves the zone is on Cloudflare — **not** that it is in *your* Cloudflare account.

- [ ] In the Cloudflare dashboard, open **Websites** and confirm `nvoos.pro` is listed.
- [ ] If it **is** listed: proceed with `mcp-private.nvoos.pro`.
- [ ] If it is **not** listed: stop. The zone is not in your account. Most likely it is held by the Cloudflare account behind Cloudways' domain integration; confirm with Cloudways support before adding anything. You cannot add Worker routes or Access applications to a zone your account does not hold.

If the zone is not yours, choose one:

| Option | Risk | Recommendation |
|---|---|---|
| Ask Cloudways support to grant or transfer the zone | Split-zone / DNS outage risk if done wrong | Only if you need the `nvoos.pro` name |
| **Fallback B:** use `mcp-private.<a-domain-you-own>` | None to the public plane | **Recommended** |
| Create a second zone for `nvoos.pro` | Split DNS, certificate and mail risk | Do not |

Fallback B is functionally identical: the Worker lives on a zone you control, fetches `https://mcp.nvoos.pro`, and Access protects the private hostname. The gateway does not care which hostname carries the assertion; it validates the token and maps the identity. Set `GATEWAY_ACCESS_REQUIRED_HOSTS` to the fallback hostname.

### 4.4 Access hierarchy (why the hostname app wins)

Cloudflare evaluates the most specific rule first:

1. **Hostname- or path-based Access** — applies first when the request matches that hostname or path.
2. **Worker-level Access** — applies next for the selected Worker.
3. **Account-level Worker Access** — applies last, as the fallback.

A hostname-based app on `mcp-private.nvoos.pro` therefore controls that URL even if account-level Worker Access exists. Do **not** create a `*.nvoos.pro` or account-wide rule — that would gate the public host and break the directory listing.

### 4.5 What the Worker may and may not assume

- Access runs **before** the Worker, and the Worker sees only authenticated requests in the normal path.
- `ctx.access` is **not** propagated through Service Binding requests or RPC invocations. The downstream does not inherit the caller's Access context.
- The **`Cf-Access-Jwt-Assertion` request header remains complete** and can be validated directly. The origin — the gateway — is the validator of record. The Worker forwards the header; it does not need to parse it.
- Never trust `Cf-Access-Authenticated-User-Email`: it is unsigned and forgeable by anyone who reaches the origin. The gateway does not read it (0.4.0).
- Cloudflare's contract: validate the **header**, not the `CF_Authorization` cookie (the cookie is not guaranteed to be passed). Validate `iss`, `aud`, `exp`, `nbf`, and the signature against `https://<team>.cloudflareaccess.com/cdn-cgi/access/certs`; match the `kid` to the JWKS `keys` array, never the `public_cert` shortcut. Signing keys rotate every six weeks, and the previous key remains valid for seven days — so always fetch the external endpoint, never hard-code a key.

### 4.6 Identity mapping in the gateway

| Token shape | `req.gatewayKeyId` | Label |
|---|---|---|
| Person (`sub` non-empty) | `access:<sub>` | `email` when present |
| Service token (`common_name`) | `access:svc:<client-id>` | `svc:<client-id>` |
| Present but invalid | rejected `401` — never falls through to key auth | — |
| Valid but no default sites | `403 no_sites_bound` | — |

---

## 5. The Access app checklist **[OWNER]**

Create things in this order so the private hostname is never exposed without Access.

### 5.1 Identity provider

- [ ] **Zero Trust → Settings → Authentication → Login methods.**
- [ ] Add **GitHub** as an IdP if you want GitHub logins (account sign-in with GitHub is not the same thing).
- [ ] Confirm **One-time PIN** is available for clients without GitHub.
- [ ] Test both with a login.

> **Client onboarding rule.** Add each client's **exact email address** as its own policy include. Do not use an email-*domain* rule for a consumer domain (`gmail.com`, `outlook.com`, …) — that authorizes the entire world. For a company domain you control, a domain rule is acceptable only if every address at that domain should have access.

### 5.2 Access application

- [ ] **Zero Trust → Access controls → Applications → Add an application → Self-hosted.**
- [ ] Name: `NV oOS MCP Gateway — private plane`.
- [ ] **Application domain:** `mcp-private.nvoos.pro` (or the fallback hostname from §4.3). Leave the path empty; protect the whole host.
- [ ] **Session duration:** `24h`. The gateway is stateless and exposes no SSE stream (`GET /mcp` + `text/event-stream` returns `405`), so the "match the longest stream" rule does not apply here. Access checks at request time; it does not cut an in-flight request. The only long request is a tool call bounded by `UPSTREAM_TOOL_TIMEOUT_MS` (120 s on this deployment). Choose a shorter duration only if your risk model demands more frequent re-authentication.
- [ ] **Policies — allow:**
  - [ ] the owner's email;
  - [ ] each client's exact email;
  - [ ] an IdP group, if you use one;
  - [ ] each service token (see §5.3).
- [ ] No allow policy means no access. There is no implicit allow.
- [ ] **Additional settings → Application Audience (AUD) Tag** — copy it. This is the value for `GATEWAY_ACCESS_AUD`. It is stable unless the application is deleted and recreated.

### 5.3 Service tokens (scripts and MCP clients that cannot do SSO)

- [ ] **Access controls → Service credentials → Service Tokens → Create.**
- [ ] One token per client or automation; name it after the client slug so offboarding is unambiguous.
- [ ] Set a duration and a rotation reminder.
- [ ] **Add a `Service Token` include to the application policy.** A service token that is not referenced by a policy is rejected.
- [ ] Store the secret in the client's secret manager. The Client ID is public; the Client Secret is a bearer credential.
- [ ] Client sends `CF-Access-Client-Id` and `CF-Access-Client-Secret` on every request.

### 5.4 Worker front door

- [ ] **Workers & Pages → Create → Worker.** Paste [Appendix A](#appendix-a--worker-front-door).
- [ ] **Settings → Domains & Routes → Add → Custom Domain** → `mcp-private.nvoos.pro`. This creates the proxied DNS record and certificate. (A route plus a manually created proxied record also works; a Custom Domain is fewer moving parts.)
- [ ] No environment variables are required; the upstream is in the code. If you parameterize it, use a plain variable, not a secret.
- [ ] Confirm the Worker does **not** match `mcp.nvoos.pro` — the public plane must bypass it.

### 5.5 Gateway environment **[OWNER — Velocity console]**

Add these variables; do not edit or replace the existing `GATEWAY_PUBLIC_KEYS` value.

```env
GATEWAY_ACCESS_TEAM_DOMAIN=https://<team>.cloudflareaccess.com
GATEWAY_ACCESS_AUD=<Application Audience tag from §5.2>
GATEWAY_ACCESS_DEFAULT_SITES=demo
GATEWAY_ACCESS_REQUIRED_HOSTS=mcp-private.nvoos.pro
```

- The **team domain** is the Zero Trust team name (`https://<team>.cloudflareaccess.com`), not a Tailscale tailnet (`*.ts.net`) and not a Cloudflare account login.
- `GATEWAY_ACCESS_TEAM_DOMAIN` and `GATEWAY_ACCESS_AUD` must be set **together**; the app fails boot validation otherwise.
- `GATEWAY_ACCESS_DEFAULT_SITES` must reference a **configured** site (`demo` here). Empty means every valid Access identity gets `403 no_sites_bound` by design.
- `GATEWAY_ACCESS_REQUIRED_HOSTS` is defence in depth: a direct origin request carrying the private `Host` and a key but **no** Access assertion gets `401 access_required`. It cannot create isolation by itself (§5.6).
- Save → the app restarts (`node_env_apply`). The version stays `0.4.0`; Access is configuration, not a new build.

### 5.6 Origin reality check — read before claiming isolation

`velocity_app_get` reports the origin FQDN `nodejs-1677389-6711241.cloudwaysnodeapps.com` and the server IP `174.138.83.104`. Both are reachable without passing through Cloudflare. Consequences:

- The Access app protects `mcp-private.nvoos.pro` **through the Worker**. It does not close the origin FQDN, the IP, or the public hostname.
- Anyone who reaches the origin can present `Host: mcp.nvoos.pro` and a public key, exactly as the public plane allows. The private plane adds a **separate hostname, a separate credential, and per-person attribution** — not a network boundary.
- `GATEWAY_ACCESS_REQUIRED_HOSTS` prevents a misconfigured Worker or an accidental direct request from using the private hostname with a key alone. It is not isolation.
- A Cloudflare IP allowlist at the origin would not help while the app's own `*.cloudwaysnodeapps.com` FQDN remains public, and Velocity does not expose an HTTP firewall UI.

**Decision for the pilot:** accept attribution-only. The gateway key scoping, policy, and quotas remain the security boundary. If true network isolation becomes a requirement, treat it as a separate Phase 3 project: move the private plane to an origin with no public ingress (Cloudflare Tunnel on a host you control, or a firewall that permits only Cloudflare). Do not describe the current setup as "private" in a security review.

---

## 6. Verification ladder

Run every step. Stop at the first failure.

### 6.1 Public plane unchanged

```bash
curl -sS https://mcp.nvoos.pro/health
curl -sS https://mcp.nvoos.pro/.well-known/oauth-protected-resource
curl -sS https://mcp.nvoos.pro/mcp
```

Expected: `status: ok`, version `0.4.0`, the OAuth document present, discovery JSON unchanged. Nothing in this runbook may alter these.

### 6.2 Private host without a credential

```bash
curl -sS -o /dev/null -w '%{http_code} %{redirect_url}\n' \
  https://mcp-private.nvoos.pro/health
```

Expected: `302` to `https://<team>.cloudflareaccess.com/cdn-cgi/access/login/...`. A `200` means the hostname is not reaching the Access-protected Worker (DNS still points at the origin, or the Access app is missing) — stop and fix §5.2 before continuing. A `401` from the Worker's own gate means Access is missing but the Worker is failing closed; fix §5.2.

### 6.3 Private host with a service token

```bash
curl -sS https://mcp-private.nvoos.pro/health \
  -H "CF-Access-Client-Id: $CF_ACCESS_CLIENT_ID" \
  -H "CF-Access-Client-Secret: $CF_ACCESS_CLIENT_SECRET"
```

Expected: `200` and the same health shape as the public plane.

### 6.4 MCP handshake through the private host

```bash
curl -sS -X POST https://mcp-private.nvoos.pro/mcp \
  -H "CF-Access-Client-Id: $CF_ACCESS_CLIENT_ID" \
  -H "CF-Access-Client-Secret: $CF_ACCESS_CLIENT_SECRET" \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2026-07-28","capabilities":{},"clientInfo":{"name":"owner-check","version":"1.0.0"}}}'
```

Expected: `result.protocolVersion` echoes `2026-07-28`, `serverInfo.version` is `0.4.0`. Then run `tools/list` and one `tools/call` with `MCP-Protocol-Version: 2026-07-28`.

### 6.5 Identity is attributed

Expected in the gateway log / audit event for the call:

- `access:svc:<client-id>` for the service token, with label `svc:<client-id>`; or
- `access:<sub>` with the person's email label for an interactive login.

The raw key must never appear. If the identity is `k_<digest>`, the request did not carry an Access assertion (check the Worker's header forwarding) or the token was not an application token.

### 6.6 Present-but-invalid assertion fails closed

```bash
curl -sS -X POST https://mcp.nvoos.pro/mcp \
  -H "Authorization: Bearer <gateway-key>" \
  -H 'Cf-Access-Jwt-Assertion: not-a-jwt' \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
```

Expected: `401` `unauthorized` (`Invalid Cloudflare Access token`). The gateway must **not** fall through to the key. This proves the 0.4.0 path is live and that a forged header cannot be ignored.

### 6.7 `403 no_sites_bound` (staging only)

Test by unsetting `GATEWAY_ACCESS_DEFAULT_SITES` on a **staging** app. Expected: a valid Access identity gets `403` with `no_sites_bound`. Never run this on production; it locks every Access user out.

### 6.8 Tool surface parity

`tools/list` through the private host returns the same `demo_*` tools and the same `_meta.gateway.sites` as the public host. If it does not, the Worker is hitting a different upstream or a stale deployment.

---

## 7. Security follow-ups **[OWNER — Velocity console]**

### 7.1 Make secret-valued variables private

`velocity_env_vars_list` returns the **value of every variable marked non-private**. At the time of writing, every variable on app `6711241` is non-private, including operator tokens. Treat the current output of that tool as a secret until this is fixed.

| Variable | Contains | `is_private` |
|---|---|---|
| `NVOOS_SITE_CONSOLE_TOKEN` | Fleet Operator token | **true** |
| `NVOOS_SITE_IDEABITS_TOKEN` | Fleet Operator token | **true** |
| `NVOOS_SITE_SASCHA_TOKEN` | Fleet Operator token | **true** |
| `NVOOS_SITE_DEMO_TOKEN` | Fleet Operator token | **true** |
| `GATEWAY_PUBLIC_KEYS` | raw public keys | **true** |
| `GATEWAY_KEY_LABELS` | raw keys + labels | **true** |
| `GATEWAY_OAUTH_ISSUER`, `GATEWAY_OAUTH_JWKS_URI`, `GATEWAY_OAUTH_RESOURCE` | public URLs | false |
| `GATEWAY_OPENAI_CHALLENGE_TOKEN` | public by design | false |
| `PUBLIC_DEMO_KEY` | public by design | false |

Flip one variable at a time, save, and re-run `velocity_env_vars_list` to confirm the value is no longer returned in clear text. If the token is still visible, the flag did not apply.

### 7.2 Add key labels

Add a new `GATEWAY_KEY_LABELS` variable; do not edit the existing `GATEWAY_PUBLIC_KEYS` row.

```env
GATEWAY_KEY_LABELS=<demo-key>=demo;<fleet-key>=fleet-ops
```

Labels become the identity in logs, audit events, quota scopes, and policy simulation. Without a label, a key is `k_<digest>` — safe, but not human-readable.

### 7.3 Keep raw keys out of policy

Since 0.3.7 the raw key is never logged, so a policy rule that matches on a raw key cannot be replayed by `/admin/policy-sim`; the gateway warns at boot. Use `GATEWAY_KEY_LABELS` and match on `rule.key` with the label.

### 7.4 Optional: fleet audit sink

`AUDIT_SINK_URL` + `AUDIT_SINK_SECRET` (both required together) deliver HMAC-SHA256-signed governance events (`deny`, `quota_exceeded`, `require_approval`, `call_ok`) to a Worker or any HTTPS endpoint. Bodies carry the identity, site, tool name, trace id, and outcome — **never tool arguments**. Delivery is fire-and-forget with three retries and never blocks the request path. A Worker sink is the natural place to keep per-identity call records and a "first call seen after version change" marker; it is not a deployment event.

### 7.5 Rotation

- Public keys: add the new key to `GATEWAY_PUBLIC_KEYS`, put the old one in `GATEWAY_PUBLIC_KEYS_PREVIOUS`, migrate clients, then remove the previous entry.
- Service tokens: one per client; revoke on offboarding. A shared token destroys attribution — the entire reason this plane exists.
- Access signing keys rotate automatically; the gateway fetches the JWKS endpoint, so no action is needed unless you overrode `GATEWAY_ACCESS_JWKS_URI`.

---

## 8. Rollback

1. **Delete or disable the Access application.** The private hostname immediately stops authenticating; the Worker's own `401` gate (Appendix A) keeps failing closed.
2. **Remove the Worker Custom Domain / route**, or delete the Worker.
3. **Unset the four `GATEWAY_ACCESS_*` variables** and save. The app restarts; Access verification is disabled.
4. **Leave the public plane alone.** No public key, hostname, or directory listing changes in this runbook.

If you remove Access but leave the Worker, the Worker forwards unauthenticated traffic and the gateway falls back to key auth. That is not a lockout, but the private hostname becomes a key-only alias. Remove both, in the order above.

---

## 9. Known limits

- **Interactive MCP clients cannot complete Access SSO.** Claude Desktop and Cursor can use `mcp-remote` with `CF-Access-Client-Id` / `CF-Access-Client-Secret` headers. ChatGPT connectors stay on the public plane with OAuth or a gateway key.
- **Service tokens are long-lived bearer credentials.** One per client, stored in the client's secret manager, rotated on offboarding.
- **Velocity writes are unavailable via MCP** (`403 insufficient_scope`). Console only for reconnect, env vars, and domains.
- **One custom domain per Velocity app.** The private plane is a Worker hostname, not a second app domain.
- **Per-IP rate limits may collapse behind the Worker hop** if `X-Forwarded-For` / `CF-Connecting-IP` is not preserved. Identity-based limits, policy, and quotas are unaffected. Verify before relying on `GEO_MAP` on the private plane.
- **Access session expiry applies to the next request**, not to an in-flight tool call. The gateway is stateless, so there is no SSE stream to cut.
- **Access is attribution, not isolation**, on this origin. See §5.6.
- **The `nvoos.pro` zone must be in your Cloudflare account** for the preferred hostname. Otherwise use Fallback B (§4.3).
- **Tailscale and Aperture are not part of this plane.** Serve is for machines; Aperture remains lab-only. Do not point the public gateway at either.

---

## 10. Quick reference

```bash
# Mirror HEAD — the commit the deployment record must match.
gh api repos/nvdigitalsolutions/nvoos-mcp-gateway/commits/main --jq '.sha'

# Public plane.
curl -sS https://mcp.nvoos.pro/health

# Private host, no credential → 302 to Access.
curl -sS -o /dev/null -w '%{http_code} %{redirect_url}\n' https://mcp-private.nvoos.pro/health

# Private host, service token → 200.
curl -sS https://mcp-private.nvoos.pro/health \
  -H "CF-Access-Client-Id: $CF_ACCESS_CLIENT_ID" \
  -H "CF-Access-Client-Secret: $CF_ACCESS_CLIENT_SECRET"

# Public host, forged assertion → 401 (fails closed).
curl -sS -X POST https://mcp.nvoos.pro/mcp \
  -H "Authorization: Bearer <gateway-key>" \
  -H 'Cf-Access-Jwt-Assertion: not-a-jwt' \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
```

Read-only MCP checks:

| Tool | What it proves |
|---|---|
| `velocity_vcs_app_repo_get` | repo, branch, `auto_deploy`, `link_status` |
| `velocity_deployment_history_list` | newest `commit_sha`, `status`, `git_pull`, timestamps |
| `velocity_env_vars_list` | which variables are `is_private` |

---

## Appendix A — Worker front door

A Worker Custom Domain on `mcp-private.nvoos.pro` (or the Fallback B hostname). Access runs before it; the Worker forwards the assertion header to the public gateway and streams the response back.

```js
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Private-plane front door for the NV oOS MCP Gateway.
 *
 * Cloudflare Access authenticates the request before this Worker runs. The
 * Worker forwards the signed Cf-Access-Jwt-Assertion header to the public
 * gateway, which verifies it and maps the caller to access:<sub> or
 * access:svc:<client-id>. The Worker never parses the token and never trusts
 * the unsigned Cf-Access-Authenticated-User-Email header.
 */
export default {
	async fetch(request) {
		const assertion = request.headers.get('cf-access-jwt-assertion');

		// Defence in depth: if the Access application is removed by mistake,
		// fail closed here rather than silently proxying to the public origin.
		if (!assertion) {
			return new Response('Access required', { status: 401 });
		}

		const upstream = new URL(request.url);
		upstream.protocol = 'https:';
		upstream.hostname = 'mcp.nvoos.pro';
		upstream.port = '';

		const headers = new Headers(request.headers);
		// Host and Content-Length are derived from the new URL/body; forwarding
		// them produces invalid subrequests. The Access cookie is unnecessary
		// on the public origin, so it is not forwarded either.
		headers.delete('host');
		headers.delete('content-length');
		headers.delete('cookie');

		const response = await fetch(upstream.toString(), {
			method: request.method,
			headers,
			body: ['GET', 'HEAD'].includes(request.method) ? undefined : request.body,
			redirect: 'manual',
		});

		// Stream the body through: tool calls and long responses must not be
		// buffered in the Worker.
		return new Response(response.body, response);
	},
};
```

Notes:

- The Worker is deliberately a dumb proxy. All identity validation happens at the gateway, where the JWKS cache, clock-skew handling, and `aud`/`iss` checks already live.
- If you prefer to validate in the Worker as well, use the `jose` recipe from Cloudflare's *Validate JWTs* page. Do not replace the gateway check with the Worker check; the origin is the trust boundary.
- The Worker forwards to `mcp.nvoos.pro`, so the gateway's `GATEWAY_ACCESS_REQUIRED_HOSTS` check does not fire on the normal path. It fires on a direct origin request that presents the private `Host` without an assertion.

---

## Appendix B — Policy matrix

| Caller | Identity | Path | Credential | Allowed sites |
|---|---|---|---|---|
| Owner (browser or OAuth client) | `access:<sub>` | `mcp-private.nvoos.pro` | Access login | `demo` (via `GATEWAY_ACCESS_DEFAULT_SITES`) |
| Client person | `access:<sub>` | `mcp-private.nvoos.pro` | Access One-time PIN / GitHub | `demo` |
| Client automation | `access:svc:<client-id>` | `mcp-private.nvoos.pro` | Service token headers | `demo` |
| Public directory client | `GATEWAY_KEY_LABELS` label | `mcp.nvoos.pro` | Gateway key | key's site bindings |
| ChatGPT connector | `oauth:<sub>` | `mcp.nvoos.pro` | OAuth access token | `GATEWAY_OAUTH_DEFAULT_SITES` |

Least privilege: if a client only needs `demo_get_environment_status`, add a policy rule for that tool and leave `demo_deep_research` denied. Note that `demo_deep_research` is **not** read-only — it can schedule background work and persist results.

---

## Appendix C — Troubleshooting

| Symptom | Likely cause | Fix |
|---|---|---|
| Private host returns `200` with no credential | Access app missing, wrong hostname, or Worker not behind Access | Recheck §5.2; the app domain must match exactly |
| `302` loop | Access app domain and Worker Custom Domain disagree, or the zone is not proxied | Use one hostname everywhere; confirm the DNS record is proxied |
| `401 access_required` on the private host | Request reached the origin without an assertion | Confirm the Worker forwards `cf-access-jwt-assertion`; confirm `GATEWAY_ACCESS_REQUIRED_HOSTS` matches the hostname |
| `401 unauthorized` with a service token | Token not referenced by a policy, expired, or wrong application | Add a Service Token include; check the token's duration and app |
| `403 no_sites_bound` | `GATEWAY_ACCESS_DEFAULT_SITES` unset or references an unknown slug | Set it to `demo` (a configured site) |
| Identity is `k_<digest>` in logs | The request used a gateway key, not Access | Check the Worker header forwarding and the Access app |
| Deployment record missing after a mirror push | Stale Git link | §3 disconnect/reconnect |
| `/health` version lags `package.json` | Production did not rebuild | §3; do not trust `deploy-verify` alone |
| `velocity_*` write returns `403 insufficient_scope` | MCP scope limitation | Use the console |
| Access login works, MCP call fails | The client did not send the service-token headers on the `/mcp` POST | Configure headers in the MCP client, not just the browser |
