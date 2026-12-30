# NV oOS Gateway — Claude Code plugin

<p align="center"><img src=".claude-plugin/icon.png" alt="NV oOS Gateway — Claude Code plugin" width="140"></p>

Connect Claude Code to the **NV oOS MCP Gateway**, the public, fleet-scoped
endpoint for [NV oOS](https://nvoos.pro) (Open Operator System) **WordPress
and Laravel** sites. After a one-time configuration, Claude works with
namespaced `<site-slug>_<tool>` tools — on the public demo site these are the
`demo_*` tools: environment status, deep research with citations, content
workflows, and store tools over streamable HTTP.

This plugin bundles **no executable code**: it ships a skill and a
`/connect` command (context only) plus one remote MCP server definition.
The server itself runs on `mcp.nvoos.pro`.

## Claude Directory

The NV oOS MCP Gateway connector is listed in the Claude Directory as a community connector — the same gateway this plugin connects Claude Code to:

![NV oOS MCP Gateway in the Claude Directory](docs/listing-claude-directory.png)

→ [claude.ai/directory/nvoos-mcp-gateway](https://claude.ai/directory/nvoos-mcp-gateway)

## Setup

When you enable the plugin, Claude Code prompts for a **Gateway API key**.
The key is stored securely by Claude Code as a sensitive `userConfig` value
(never in your repository) and substituted into the MCP server's
`Authorization` header. Keys are issued by the gateway operator, are
site-scoped, and each site's Fleet Operator allowlist decides which tools a
key may call.

**No key?** Use the public read-only demo key for a quick test:
`4lwXNLl9xxzIsy1Jc87bxo398oCw6RArUKvMcQm5C-o` — bound to the public
`demo` site (`demo_get_environment_status`, `demo_deep_research`).
`https://mcp.nvoos.pro/` always renders the current value under
"Try it now". Or use the gateway's OAuth 2.1 flow instead — see `/connect`.

## What this plugin does

| Component | What it runs / sends |
| --- | --- |
| `skills/gateway/SKILL.md` | Markdown instructions loaded into Claude's context. No code. |
| `commands/connect.md` | Markdown slash command (`/nvoos-gateway:connect`). No code. |
| `mcpServers.nvoos` | One remote MCP server at `https://mcp.nvoos.pro/mcp` over streamable HTTP. Claude Code sends the configured API key as a bearer token to **that origin only**. Tool calls are forwarded by the gateway to the bound NV oOS site. |

There are no hooks, no local executables, no monitors, and no bundled MCP
server process — nothing runs on your machine.

## Authentication options

1. **Gateway API key** (default): prompted when the plugin is enabled,
   stored in the platform secure storage, sent only to
   `https://mcp.nvoos.pro`. The public read-only demo key (`4lwX…`, bound
   to the `demo` site) works for a quick test — the live value is always at
   `https://mcp.nvoos.pro/`.
2. **OAuth 2.1**: the gateway serves RFC 9728 protected-resource metadata
   and the Auth0 tenant supports dynamic client registration, so Claude Code
   can sign in with OAuth when a remote server entry carries no
   `Authorization` header. The Auth0 flow is verified live for the ChatGPT
   connector and is expected to work identically from Claude Code. See
   `/connect` for details.

## Data flow

- Tool calls (`tools/list`, `tools/call`) go from Claude Code to
  `https://mcp.nvoos.pro/mcp` over HTTPS. The gateway proxies each call to
  the bound NV oOS WordPress site using that site's own server-side
  operator token — your gateway key or OAuth token never travels upstream.
- The gateway enforces per-key rate limits, site bindings, and per-site
  tool allowlists. Private client sites are not exposed by the public demo
  configuration.
- No telemetry, analytics, or third-party services are contacted by this
  plugin. It is a single JSON manifest plus two Markdown files.

## Versioning

- The plugin version is bumped with every release so Claude Code picks up
  updates.
- The mirror repository (`nvdigitalsolutions/nvoos-claude-gateway-plugin`)
  is synced one-way from `addons/claude-gateway-plugin/` in the
  `nvdigitalsolutions/mcp-ai-wpoos` monorepo — never commit to the mirror
  directly.
- Manifest validation and directory-policy checks run in the monorepo's
  `validate` job before each sync; the tooling is deliberately **not**
  shipped in the plugin distribution.

## Privacy & terms

- [Privacy policy](https://nvdigitalsolutions.github.io/nvoos-claude-gateway-plugin/privacy)
- [Terms of service](https://nvdigitalsolutions.github.io/nvoos-claude-gateway-plugin/terms)

## License

GPL-3.0-or-later — see [LICENSE](./LICENSE).
