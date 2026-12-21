# Giving a Coding Agent Access to NV oOS Tools

**Status:** ACTIVE — reflects the code at 2026-12-14.
**Applies to:** the agent host described in [Proposal 207](../../project/proposals/207-tailscale-remote-agent-access-proposal.md). Any machine running Claude Code, Codex, or another MCP client can use it.
**Scope:** MCP tool access only. Agent-host provisioning (T3, Tailscale Serve, managed policy) lives in Proposal 207.

---

## 1. What this runbook does

An agent host is useful for NV oOS work when its coding agent can inspect and operate the estate — site health, content, WooCommerce, remote sites — without a terminal on WordPress. The plugin exposes that surface as an MCP server; this runbook wires a provider CLI to it with the smallest credential that does the job, then proves the server is filtering.

Three roles, three boundaries:

```mermaid
graph LR
    A["Agent host<br/>T3 + provider CLI"] -->|"MCP over HTTPS<br/>Bearer cred_ or op_"| B["WordPress<br/>/wp-json/mcp-ai/v1/mcp"]
    A -->|"repo, terminal,<br/>provider sessions"| A
    B --> C["Tool registry<br/>allowlisted subset"]
    B --> D["Audit log<br/>operator attribution"]
```

- **T3** is the remote UI and session boundary for the host. It is not an MCP client. Do not try to add the plugin to T3.
- **The provider CLI** (Claude Code, Codex) is the MCP client. It holds the credential and speaks JSON-RPC.
- **The plugin** is the MCP server and the policy point. It decides which tools the credential may see and call.

The rule from D-14 holds: the plugin never runs the agent, a PTY, or a process. It exposes tools and audit.

---

## 2. Prerequisites

| Requirement | Check |
|---|---|
| The site is reachable from the agent host | Public HTTPS, or the Proposal 206 private replica, or a tailnet-only Serve of the site. Never expose `wp-admin` to the host. |
| WP-CLI access on the site | `wp mcp-ai assistant list` and `wp mcp-ai operator list` both run. |
| `manage_options` for credential issue | The issuing user can create assistants and credentials. |
| A JSON-RPC probe | `curl` and `jq` are installed on the host (or use the CLI's own diagnostics). |
| The plugin's MCP route is enabled | `OPTIONS /wp-json/mcp-ai/v1/mcp` returns CORS headers; `POST` accepts JSON-RPC. |

The endpoint is **`https://<site>/wp-json/mcp-ai/v1/mcp`**:

- `POST` — JSON-RPC 2.0 (`initialize`, `tools/list`, `tools/call`, `ping`, notifications).
- `GET` — SSE stream, when the client asks for it.
- `OPTIONS` — CORS preflight.

Method names are validated structurally (non-empty, ≤ 200 chars, safe characters), not against a fixed enum. Unknown but well-formed methods return JSON-RPC `-32601` instead of an HTTP 400.

---

## 3. Choose a credential tier

Both tiers hit the same endpoint and both filter `tools/list` server-side. They differ in lifecycle and in what the audit log can say.

| | Assistant credential (`cred_…`) | External Operator credential (`op_…`) |
|---|---|---|
| Shipped in | Base plugin | `addons/fleet-operator` |
| Binds to | One assistant | One site URL (audience) + one WP user |
| Tool scope | The assistant's `tools` meta | The operator's own allowlist (slugs, globs, `group:<toolkit>`) |
| Read-only mode | Not enforced by the credential | `--mode=read` refuses every write-capable tool |
| Rate limit | Plugin-wide limits | Per credential, requests per 60 s |
| Expiry | No per-credential expiry | `--expires=<days>` (default 90; `0` = never) |
| Revocation | Revoke the credential | Revoke the operator independently of any assistant |
| Audit | Assistant and user | `operator_id`, `operator_label`, `operator_user` |
| Config generation | Hand-written | Hermes, Zed, Claude Desktop, Claude Code, Codex (`--client=…`, CLI and admin) |

**Decision rule.**

- A developer's interactive session, scoped to one assistant → **assistant credential**. Fewest moving parts.
- An unattended host, a shared host, or any host that should be read-only and independently revocable → **operator credential**. The extra lifecycle controls are the point.
- A host that must reach several sites → one operator credential per site. Never reuse a token across sites; audience binding will reject it anyway.

Capability checks still run as the credential's mapped WordPress user. The allowlist is an **additional ceiling**, not a substitute for least privilege. Prefer a non-administrator user for an unattended host.

---

## 4. Path A — assistant credential

Use this for an attended host where per-assistant scoping is enough.

### 4.1 Create the assistant

Start read-only. A host can be widened later; a leaked write credential cannot be un-leaked.

```bash
wp mcp-ai assistant create \
  --title="Coding Agent — NV oOS Tools" \
  --status=publish \
  --tools=get_environment_status,get_site_summary,get_site_health,get_update_status,search_content,get_recent_posts,get_post,get_media,list_taxonomies,paper_store_search \
  --porcelain
```

Record the returned assistant ID. Verify the assignment:

```bash
wp mcp-ai assistant tools list <id>
```

Add or remove tools without recreating the assistant:

```bash
wp mcp-ai assistant tools add <id> --tools=get_woo_products
wp mcp-ai assistant tools remove <id> --tools=get_woo_products
```

> The assistant must be `publish`ed. A draft assistant does not resolve for credential-bound requests.

### 4.2 Issue the credential

```bash
wp mcp-ai credential issue <id> --porcelain
```

The token (`cred_xxxxx.SECRET`) is printed **once**; the stored copy is hashed. Capture it into a file or keychain, never into shell history or a log:

```bash
umask 077
wp mcp-ai credential issue <id> --porcelain > ~/.config/nvoos/mcp.token
```

Do not paste the token into a command line that a process list can see. If your shell records history, disable it for the issue step (`set +o history` … `set -o history`) or run the command with the token redirected as above.

### 4.3 Claude Code

```bash
claude mcp add --transport http nvoos \
  https://site.example/wp-json/mcp-ai/v1/mcp \
  --header "Authorization: Bearer $(cat ~/.config/nvoos/mcp.token)"
```

If you configure Claude Code through JSON instead of the CLI, the `type` field is mandatory. An entry with `url` and no `type` is read as a stdio server and will fail:

```json
{
  "mcpServers": {
    "nvoos": {
      "type": "http",
      "url": "https://site.example/wp-json/mcp-ai/v1/mcp",
      "headers": { "Authorization": "Bearer cred_xxxxx.SECRET" }
    }
  }
}
```

Do not commit a token-bearing config file. Keep the credential in the user scope, or in a file the shell expands.

### 4.4 Codex

```toml
# ~/.codex/config.toml
[mcp_servers.nvoos]
url = "https://site.example/wp-json/mcp-ai/v1/mcp"
bearer_token_env_var = "NVOOS_MCP_TOKEN"
enabled_tools = [
  "get_environment_status",
  "get_site_summary",
  "get_site_health",
  "get_update_status",
  "search_content",
  "get_recent_posts",
  "get_post",
  "get_media",
  "list_taxonomies",
  "paper_store_search",
]
default_tools_approval_mode = "prompt"
tool_timeout_sec = 600
```

Export `NVOOS_MCP_TOKEN` in the environment that launches Codex (from the keychain or the `0600` file). `enabled_tools` is a client-side second gate; the server filters independently.

---

## 5. Path B — operator credential (recommended for unattended hosts)

`addons/fleet-operator` implements [Proposal 024](../../project/proposals/024-hermes-agent-fleet-operator-implementation-plan.md).

### 5.1 Create the operator

```bash
wp mcp-ai operator create "Coding Agent — read-only" \
  --mode=read \
  --expires=90 \
  --rate-limit=60 \
  --tools=get_environment_status,get_site_summary,get_site_health,get_update_status,search_content,get_recent_posts,get_post,get_media,list_taxonomies,paper_store_search
```

Defaults: `--mode=readwrite`, `--expires=90`, `--rate-limit=60`, `--user-id=1`. The token (`op_<id>.<secret>`) is printed once. The command also prints a Hermes config fragment; add `--client=claude-code` or `--client=codex` to print that client's fragment instead.

Equivalent admin path: **Settings → External Operators**. The page issues the credential, previews the scoped tool list, and shows Zed and Claude Desktop `mcpServers` fragments (through the published npx bridge).

Manage the lifecycle:

```bash
wp mcp-ai operator list
wp mcp-ai operator config <id> --token=op_xxxx.SECRET   # Hermes output only
wp mcp-ai operator revoke <id>
```

> Operator revocation is immediate and does not prompt. The record is kept for audit with `status: revoked`.

### 5.2 What is enforced, and where

| Control | Where it is enforced | Failure |
|---|---|---|
| Format, hash, status, expiry | Bearer pre-validation | 401 |
| Audience (site URL) | Bearer pre-validation | 401 `wp_mcp_ai_operator_audience_mismatch` |
| Rate limit | Bearer pre-validation | 429 |
| Tool allowlist — listing | `wp_mcp_ai_mcp_tools_list` | Tool absent from `tools/list` |
| Tool allowlist — execution | `wp_mcp_ai_pre_execute_tool` | 403 `wp_mcp_ai_operator_tool_forbidden` |
| Read-only mode | `wp_mcp_ai_pre_execute_tool` | 403 `wp_mcp_ai_operator_read_only` |
| Audit attribution | `wp_mcp_ai_after_tool_execution` | Log entry with `operator_*` fields |

**Read mode is enforced at call time, not at list time.** A write tool that is in the allowlist still appears in `tools/list` and is refused when called. Keep a client-side `disabled_tools` list as well, so the model is not offered a tool it can never use.

### 5.3 Claude Code and Codex

The operator token is a bearer token on the same endpoint, so the client configuration is identical to §4.3 and §4.4 with two changes:

- the token is `op_<id>.<secret>`;
- the client-side allowlist should mirror the operator allowlist.

```bash
claude mcp add --transport http nvoos \
  https://site.example/wp-json/mcp-ai/v1/mcp \
  --header "Authorization: Bearer $(cat ~/.config/nvoos/operator.token)"
```

This manual form stores the resolved token in the local-scope config. The generated command below stores the `${VAR}` reference instead, so rotating the environment value does not require re-adding the server.

```toml
[mcp_servers.nvoos]
url = "https://site.example/wp-json/mcp-ai/v1/mcp"
bearer_token_env_var = "NVOOS_OPERATOR_TOKEN"
default_tools_approval_mode = "prompt"
tool_timeout_sec = 600
```

The generator emits these fragments directly:

```bash
wp mcp-ai operator config <id> --token="$NVOOS_OPERATOR_TOKEN" --client=claude-code
wp mcp-ai operator config <id> --token="$NVOOS_OPERATOR_TOKEN" --client=codex
```

`claude-code` prints a `.mcp.json` fragment and the equivalent `claude mcp add` command; both reference `NVOOS_<SERVER>_TOKEN`, never the secret. `codex` prints a `~/.codex/config.toml` block using `bearer_token_env_var`; the token stays out of the file. Export the env line the command prints in the shell that launches the client.

`--client=zed` and `--client=claude-desktop` emit the npx-bridge fragments, which carry the token inline. `--client=hermes` (the default) emits YAML plus an env line. `create --client=…` prints the chosen fragment at issue time, when the token is available.

### 5.4 Endpoint choice: operator tokens vs gateway keys

Operator and assistant credentials authenticate the **site's** MCP endpoint. Other surfaces use different credential models and reject a `cred_`/`op_` token:

| Surface | Caller credential | Tool names | Use for |
|---|---|---|---|
| Site endpoint (public HTTPS or a tailnet alias) | `cred_` / `op_` | unprefixed | one site, scoped tool plane |
| Public gateway `mcp.nvoos.pro` | gateway public key | `<site>_<tool>` | fleet aggregation, ChatGPT/Claude connectors |
| 206 private gateway replica (tailnet Serve of `addons/mcp-gateway`) | gateway public key | `<site>_<tool>` (bare in single-site `none` mode) | fleet aggregation off the public internet |
| Aperture | Tailscale identity | connector-prefixed | per-user grants and credential custody |

**Private transport for an operator credential.** Point the client at a tailnet-only Serve of the *site* (or any HTTPS alias that resolves to the same WordPress). The operator audience check compares the credential's stored site URL with the site's canonical `home_url()`, not the request host, so an alias still authenticates. Emit the fragment for that host with:

```bash
wp mcp-ai operator config <id> --token="$NVOOS_OPERATOR_TOKEN" --client=claude-code --site=https://agent-host.ts.net
```

**Fleet aggregation is a different config.** The 206 replica is a gateway, not a site endpoint: it needs a gateway key, and it exposes prefixed tool names. Do not emit an `op_` config for it. Aperture holds the gateway key inside its connector, so the agent client sends no bearer token at all.

#### Gateway client (fleet aggregation)

A gateway config uses the gateway's **public key**, not an operator token. The public endpoint is `https://mcp.nvoos.pro/mcp`; a 206 private replica uses the same path on its tailnet Serve hostname. `GATEWAY_PUBLIC_KEYS` maps each key to one or more site slugs, so one key can cover a small fleet — use one key per consumer.

```json
{
  "mcpServers": {
    "nvoos-fleet": {
      "type": "http",
      "url": "https://mcp.nvoos.pro/mcp",
      "headers": { "Authorization": "Bearer ${NVOOS_GATEWAY_KEY}" }
    }
  }
}
```

```toml
[mcp_servers.nvoos_fleet]
url = "https://mcp.nvoos.pro/mcp"
bearer_token_env_var = "NVOOS_GATEWAY_KEY"
default_tools_approval_mode = "prompt"
tool_timeout_sec = 600
```

Export `NVOOS_GATEWAY_KEY` before launching the client. **Tool names are prefixed `<site>_<tool>`**, so a client-side `enabled_tools` / `disabled_tools` list must use the prefixed names — or omit it and let gateway policy plus the upstream Fleet Operator allowlist do the scoping. For the 206 replica, replace the URL with the replica's tailnet Serve hostname; only tailnet devices can reach it.

Probe the surface before wiring tools:

```bash
curl -s https://mcp.nvoos.pro/mcp \
  -H "Authorization: Bearer $NVOOS_GATEWAY_KEY" \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list","params":{}}' \
  | jq -r '.result.tools[].name' | head
```

Names should read `<site>_<tool>`. Failure modes: `401` for an unrecognised key; `503 no_sites_bound` when the key's slugs match no configured `NVOOS_SITE_*` upstream; `403 insufficient_scope` when an OAuth token carries no `site:<slug>` scope. Static keys and OAuth can coexist; a client that supports OAuth 2.1 can use it instead of a bearer key.

---

## 6. Hardening

### 6.1 Fail closed when no assistant resolves

`tools/list` returns the full registry when no assistant resolves to a credential. On any site that serves agents, enable the strict gate:

**Settings → Security → Access & Identity → Require Assistant Scope for MCP** (`mcp_require_assistant_scope`), or:

```bash
wp option patch update wp_mcp_ai_settings mcp_require_assistant_scope 1
```

With it on, a request that resolves to no assistant returns 403 `wp_mcp_ai_assistant_scope_required` instead of an unfiltered list.

**Interaction with operator credentials.** The gate tests for an *assistant*; an `op_` credential does not resolve one by itself. On a site with no default assistant, enabling the gate makes operator requests fail 403. If operator clients are in use, set a site **Default Assistant** whose tool list is at least as broad as every operator allowlist — the resolved assistant list and the operator allowlist are intersected — then re-run checks 3 and 5. If you cannot guarantee that, leave the gate off on that site and rely on operator authentication, which already fails closed at 401 for absent or unknown credentials.

Test before you rely on it: a request with no token must fail, and a request with the token must still list only the scoped tools.

### 6.2 Keep the client-side gate

The server is the authority. The client list is defence in depth and documentation:

- Codex: `enabled_tools` / `disabled_tools`.
- Claude Code: per-tool permission rules.
- Operator read mode: `disabled_tools` for write tools even though the server will refuse them.

### 6.3 Token storage

| Do | Don't |
|---|---|
| `0600` file owned by the agent user, or the OS keychain | Shell history, `.bashrc`, `.env` in a repo |
| `bearer_token_env_var` in Codex | A literal token in `config.toml` under version control |
| One credential per host and per site | A shared "fleet" token across hosts |
| Revoke on host retirement | Rely on expiry alone |

The token is printed once. If it is lost, revoke and reissue; there is no recovery path.

### 6.4 Blast-radius checklist for an unattended host

- Read-only mode, or an allowlist that contains no write tools.
- A non-administrator WordPress user.
- Expiry aligned to the host's review cycle (90 days is the default).
- Rate limit sized for the agent's realistic tool cadence.
- The host holds no production secrets and no long-lived cloud keys.
- `workspace_only` / repository scope enforced on the host, not by the plugin.

---

## 7. Verification matrix

Run these from the agent host. `$TOKEN` is the credential; `$MCP` is the endpoint.

```bash
MCP="https://site.example/wp-json/mcp-ai/v1/mcp"
TOKEN="$(cat ~/.config/nvoos/mcp.token)"
```

| # | Check | Command | Expected |
|---|---|---|---|
| 1 | Endpoint answers | `curl -sS -o /dev/null -w '%{http_code}\n' -X OPTIONS "$MCP"` | `200` |
| 2 | Handshake | `curl -sS "$MCP" -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{}}'` | `result.serverInfo` present |
| 3 | Tool count matches the allowlist | `… -d '{"jsonrpc":"2.0","id":2,"method":"tools/list","params":{}}' \| jq '.result.tools \| length'` | Equals the count in `wp mcp-ai assistant tools list <id>` (or the operator allowlist) |
| 4 | No unscoped tools leak | `… \| jq -r '.result.tools[].name' \| sort` | Every name is in the allowlist |
| 5 | A guessed tool is refused | `… -d '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"delete_post","arguments":{"id":1}}}'` | 403 `wp_mcp_ai_tool_forbidden` (assistant) or `wp_mcp_ai_operator_tool_forbidden` (operator) |
| 6 | Read-only mode refuses a write | Call a write tool that is in a read-only operator's allowlist | 403 `wp_mcp_ai_operator_read_only` |
| 7 | Attribution lands | `wp mcp-ai log activity --type=tool_execution --limit=20` | Entry naming the tool and the credential/operator |
| 8 | Revocation is immediate | `wp mcp-ai operator revoke <id>`; repeat check 3 | 401 `wp_mcp_ai_operator_revoked` |
| 9 | Expiry is enforced | In a staging site, set the record's `expires_at` to a past timestamp in the `wp_mcp_ai_fleet_operators` option, then repeat check 3 | 401 `wp_mcp_ai_operator_expired` |
| 10 | Unknown method is a JSON-RPC error, not a 400 | `… -d '{"jsonrpc":"2.0","id":4,"method":"no/such/method","params":{}}'` | JSON-RPC `-32601`, HTTP 200 |

Notes:

- Checks 5–6 return a `WP_Error` inside the JSON-RPC envelope. Read the `error.code`, not only the HTTP status.
- The tool-execution log requires activity logging to be enabled on the site. If check 7 is empty, confirm logging first — an empty log is not evidence that the call did not happen.
- Re-run check 3 after any allowlist change. Caching layers in front of the site can delay a tool-list change; the MCP response is generated per request, but a page cache in front of `/wp-json/` would be a misconfiguration.

---

## 8. Rotation and revocation

| Event | Action |
|---|---|
| Host retired or rebuilt | Revoke the operator/credential; reissue on the new host. |
| Token exposed | Revoke first, then reissue. Do not rotate in place. |
| Assistant tools changed | Re-run the verification matrix, checks 3–4. |
| Operator scope widened | Re-check with the client's `enabled_tools` list in the same change. |
| Quarterly review | `wp mcp-ai operator list`; confirm every record has an owner, an expiry, and a reason. |

```bash
wp mcp-ai credential list <assistant-id>
wp mcp-ai credential revoke <assistant-id> <credential-id> --yes
wp mcp-ai operator list
wp mcp-ai operator revoke <id>
```

---

## 9. Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| `401` on every call | Token wrong, revoked, or expired | Reissue; check `wp mcp-ai credential list` / `wp mcp-ai operator list`. Operator codes: `wp_mcp_ai_operator_revoked`, `wp_mcp_ai_operator_expired`, `wp_mcp_ai_operator_invalid_secret`, `wp_mcp_ai_operator_unknown`. |
| `401` only in Claude Code, env var is set | Claude Code refuses to expand a credential variable it recognises in a remote `url`/`headers` (`ANTHROPIC_*`, `NPM_TOKEN`, and similar) | Use the CLI/`local` scope with the literal token, or put the token directly in the local-scope entry. Do not commit it in `.mcp.json`. |
| `401 wp_mcp_ai_operator_audience_mismatch` | Token was issued for a different site URL | Reissue on the site you are calling; never move an `op_` token between sites. |
| `403 wp_mcp_ai_assistant_scope_required` | `mcp_require_assistant_scope` is on and no assistant resolves | Bind the credential to a published assistant, or pass the assistant explicitly. An `op_` credential can hit this too: set a site default assistant, or disable the gate (see §6.1). |
| `403 wp_mcp_ai_assistant_scope_mismatch` | Request names a different assistant than the credential's | Omit `assistant_id`; the token's assistant wins. |
| `403 wp_mcp_ai_tool_forbidden` | Assistant-scoped request for a tool outside `tools` | Add the tool to the assistant. |
| `403 wp_mcp_ai_operator_tool_forbidden` | Operator request for a tool outside the allowlist | Widen the allowlist deliberately, or use the right credential. |
| `403 wp_mcp_ai_operator_read_only` | Write tool under `--mode=read` | Reissue in `readwrite` mode only after review. |
| `429 wp_mcp_ai_operator_rate_limited` | Operator rate limit | Raise `--rate-limit`, or reduce the agent's tool cadence. |
| Client connects but lists zero tools | Assistant unpublished, wrong endpoint, or the client's own `enabled_tools` list is empty or mismatched | Use the native endpoint; publish the assistant; check the client allowlist. |
| `tools/list` returns everything | No credential resolved, or strict scope is off | Check the `Authorization` header; enable §6.1. |
| Claude Code treats the server as stdio | JSON entry has `url` but no `type` | Add `"type": "http"`, or use `claude mcp add --transport http`. |
| Codex ignores the token | Env var not exported in Codex's environment | Export `NVOOS_MCP_TOKEN` in the launching shell. |

---

## 10. Anti-patterns

- **A token in a committed `.mcp.json`, `config.toml`, or dotfile.** Revocation is the only fix.
- **An `op_` or `cred_` token against `mcp.nvoos.pro`.** Wrong credential model; use the native endpoint.
- **One credential shared by several hosts.** Audit attribution becomes meaningless and revocation is all-or-nothing.
- **Read-only mode treated as a listing filter.** It is a call-time refusal. Keep the client-side tool list clean.
- **`0.0.0.0` binds, Funnel, or port-forwards to reach the plugin.** Use the private replica or the site's HTTPS endpoint.
- **A PTY, terminal, or process manager in the plugin.** Out of scope by D-14; the host owns execution.
- **Assuming the allowlist is enough.** Capability checks still run as the mapped user; the allowlist is a ceiling, not a grant.

---

## 11. References

- [Proposal 207 — Tailscale Remote Access for Coding Agents](../../project/proposals/207-tailscale-remote-agent-access-proposal.md)
- [Proposal 207 research ledger](../../project/proposals/207-tailscale-remote-agent-access-research.md)
- [Proposal 024 — Hermes Agent Fleet Operator](../../project/proposals/024-hermes-agent-fleet-operator-implementation-plan.md)
- [Fleet operator: Hermes setup](../fleet/hermes-operator-setup.md)
- REST surface: `includes/rest/class-wp-mcp-ai-rest-mcp-controller.php`, `includes/class-wp-mcp-ai-rest-mcp-methods.php`, `includes/class-wp-mcp-ai-rest.php`
- Operator addon: `addons/fleet-operator/` (`class-wp-mcp-ai-operator-{authenticator,tool-scope,credential-repository,config-generator,admin,cli}.php`)
- Claude Code MCP: <https://docs.anthropic.com/en/docs/claude-code/mcp>
- Codex MCP: <https://developers.openai.com/codex/mcp>
