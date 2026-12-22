# Hermes MCP servers — per-server notes

Read this when you need the specifics of one configured server. The live
`tools/list` is still authoritative for names and schemas — these notes only
cover transport, enablement, and gotchas.

## `cloudways`

- Transport: `streamable-http`, URL `https://mcp.cloudways.com/mcp/`.
- Auth: `headers.X-Access-Token` in `~/.hermes/config.yaml → mcp_servers.cloudways`.
  `X-Mcp-Host` pins the host. Token is **secret** — never echo it.
- Enabled: `true` (day-to-day path for servers/apps/git/deploy/cron/DB/backups).
- Gotcha: `401` in a reconnect loop = the Cloudways API token expired/revoked
  (not a network fault). Operator mints a new token (Cloudways console →
  CloudBot → API Access), patches the header, restarts the gateway.

## `nv-oos-console-<env>-agent` (e.g. `nv-oos-console-nixenv-agent`)

- The NV oOS console operator loop: `tools/list` → **allowlisted** subset,
  `tools/call` succeeds for allowed tools and is **denied** for others.
- Enabled: `true` on the proof env.
- Contract: on an allowlist denial, **stop and report** — do not retry.
  Allowlisting is an operator action on the console side.
- Other `nv-oos-*-agent` servers are currently `enabled: false`; check the
  flag before assuming they expose tools.

## `wordpress-<site>` (`wordpress-mcp-*`)

- One server per site. Discover the exact server key in `tools/list`.
- Prefer MCP; REST fallback rules live in the host `mcp/wordpress-mcp-operations`
  skill (`WP_SITES`, `$WP_URL_<site>` + `$WP_BASIC_AUTH_<site>`, never bare
  `WP_URL`).

## Enabling a server (operator)

- `~/.hermes/config.yaml → mcp_servers.<name>.enabled: true`, then restart the
  gateway (`hermes gateway` — supervised by `/entrypoint.sh`).
- Never enable a server you cannot name a use for; disabled stdio servers
  spawn nothing and contribute no tools (that is expected, not a crash).
