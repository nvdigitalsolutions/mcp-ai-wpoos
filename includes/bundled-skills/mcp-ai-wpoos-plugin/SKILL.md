---
type: Skill
name: mcp-ai-wpoos-plugin
description: Operational guide for the NV oOS (Open Operator System) WordPress plugin in Docker/WSL2 — setup, assistant creation, credential tokens, MCP tool calling, API key auto-detection, env bridging, common fixes, and IGCSE study setup. Use when setting up the plugin, creating assistants, generating MCP bridge tokens, troubleshooting Docker paths, bridging API keys, calling tools via JSON-RPC, or tuning bootstrap/autoload cost.
license: Proprietary. See LICENSE.txt
metadata:
  plugin: mcp-ai-wpoos
  plugin-version: "1.2.38"
  plugin-version-tested: "1.2.38"
  last-updated: "2026-12-19"
---
# NV oOS Plugin — Docker/WSL2 Setup & Operational Guide

> **Spec current as of v1.2.38** (last verified 2026-12-19). The console
> install at console.nvoos.cloud runs v1.2.15 with DeepSeek as the default
> provider. Version-tagged facts are CI-enforced by
> `tests/test-knowledge-base-facts-sync.php` for the shipped knowledge base.

Complete operational skill for the NV oOS (Open Operator System)
WordPress plugin running in Docker on Windows/WSL2. Covers the full lifecycle:
startup, assistant creation, credential tokens, MCP tool calling, API key
auto-detection, and tool assignment.

> **Placeholders:** `<vendor-org>`, `<vendor-scope>`, `<vendor-domain>`,
> `<vendor>`, `<test-site-domain>`, and `<client-site-domain>` stand in for
> deployment-specific identifiers. Substitute the real values from the
> project settings when running commands.

## When to use this skill

- Setting up the plugin in a Docker Compose stack for the first time
- Plugin produces `file_put_contents` / `mkdir` PHP warnings on startup
- Docker volume mount fails with "invalid volume specification"
- Need to create an assistant programmatically (not via admin UI)
- Need to generate a `cred_xxxxx.SECRET` token for the MCP bridge
- Calling MCP tools via `curl` / HTTP JSON-RPC
- API keys not being picked up from Docker environment variables
- Troubleshooting 0 tools returned from `tools/list` (or HTTP 403 `wp_mcp_ai_assistant_scope_required` — strict-scope toggle, v1.1.90+)
- Configuring the plugin for IGCSE study (which tools to assign)
- WordPress.org submission prep — Plugin Check (PCP) runs, wp.org listing
  screenshots, packaging exclusions, and the compliance checklist are covered
  by the `.agents/skills/mcp-ai-wpoos-wporg-submission` skill instead of this
  one (see that skill for Docker PCP recipes and the CI gate anatomy)
- Seeded data (teams, professions, task plans, playbooks) is duplicating,
  counts ballooning, or `admin_init` re-running a seeder — see
  [reference/seeder-safety.md](reference/seeder-safety.md) for the detection
  signature, the one-shot/locked/idempotent contract, and the recovery runbook

## Architecture

```
Zed / Claude Desktop / Cursor
        │
        │ MCP JSON-RPC over HTTP
        ▼
┌─────────────────────────────────┐
│  WordPress REST API              │
│  /wp-json/mcp-ai/v1/mcp         │  ← MCP endpoint
│  Auth: Bearer cred_xxxxx.SECRET │
└──────────────┬──────────────────┘
               │
     ┌─────────┴──────────┐
     │  WP_MCP_AI_*       │
     │  Tool Registry     │  ~360 base + ~1,388 Pro (~1,747 total; live registry authoritative)
     │  Credentials       │  Token validation
     │  Assistant (CPT)   │  Post type: mcp_ai_assistant
     └────────────────────┘
```

## Plugin Distribution & Dependency Headers

- **The base plugin ships under three folder slugs** depending on distribution:
  `mcp-ai-wpoos` (dev checkout), `<vendor>-open-operator-system-oos`
  (wp.org base), `<vendor>-open-operator-system-oos-complete` (complete
  bundle).
- **All three install paths now carry the same tree.** Since 2026-11-08 the
  dev checkout, `bin/build-plugin-zip.sh` output and the GitHub "Download
  ZIP" (`git archive`) agree: the archive ships `lib/core/src` +
  `lib/wordpress-adapter/src` and keeps the runtime
  `bin/vectorize-image.js`, which `bin/strip-dev-files.sh` also preserves.
  Before that fix an over-broad `src/` `export-ignore` rule stripped
  `vendor/*/src`, so a source-ZIP install shipped without a working Composer
  autoloader. **Diagnostic:** on any install, `vendor/guzzlehttp/guzzle/src/`
  and `lib/core/src/` must both exist; if they do not, stop and fix the
  packaging before debugging "class not found" as a plugin bug.
- **Never declare `Requires Plugins: mcp-ai-wpoos` in an addon.** WordPress
  core matches dependency entries against the installed plugin's **folder
  slug** (`dirname()` of the plugin file) with AND semantics — not the slug
  the dependency declares in its own header — so one static header can only
  ever satisfy one of the three distributions and blocks the other two at
  activation ("requires 1 plugin to be installed and activated"). The
  Schedule Anything platform shipped exactly this header and was blocked on
  complete-bundle sites — fixed by #7132 (header dropped with a comment; the
  slug-agnostic runtime guard `sa_platform_base_is_active()` →
  `wp_mcp_ai_core_loaded()` already detects all three flavors).
  `addons/page-agent` still carries the header — tracked in issue #7140.
- **Repo-specific deviations from curated skills belong in internal
  (project-owned) skills, never in the curated copies.** The `wp-*` skills
  under `.agents/skills/` + `includes/bundled-skills/` are curated from the
  upstream `Lonsdale201/wp-agent-skills` catalogue and are refreshed through
  the curation flow — an edit made directly in a curated SKILL.md is lost on
  the next re-curation/update. This section is the persistent home for the
  folder-slug lesson the upstream `wp-plugin-bootstrap` skill does not carry;
  future repo-specific WP lessons should land here (or in another
  project-owned skill) for the same reason.

## Quick Start (Docker)

### 1. Environment Setup

The docker-compose.yml uses **relative paths** (`.`) for volume mounts,
which Docker Desktop translates automatically for WSL2 — no manual path
fix needed.

```bash
cp .env.example .env
# Edit .env: set BASE_URL=http://localhost:8000 and add API keys
wsl docker compose up -d
# Wait for wp-plugin-seed to exit (installs WP + activates plugin)
wsl docker compose logs -f wp-plugin-seed
```

WordPress is at `http://localhost:8000`, admin at `/wp-admin`
(**admin / password**).

### Design Stack deployment (F:\GITHUB\design-stack)

The environment actually operated day-to-day uses different ports and
credentials than this repo's dev compose (verified on the live stack,
2026-09 session):

| Service | Address |
|---|---|
| WordPress | `http://localhost:8092` — admin at `/wp-admin` (**admin / CHANGE_ME**) |
| Media worker | `http://localhost:3100` |
| MySQL | `localhost:3308` |

> Substitute the real stack password for `CHANGE_ME` — never commit live credentials.

- The stack mounts the plugin from `design-stack/plugins/mcp-ai-wpoos` — an
  NTFS junction to the plugin repo — so code edits land in this repo.
- `design-stack/.agents/skills/design-*` and `mcp-ai-wpoos-plugin` are
  junctions into this repo's `.agents/skills/` (creation script:
  `bin/create-skill-junctions.ps1`), so skill edits ship in the same PR as
  plugin code.
- `wp` inside the Design Stack WP container requires `--allow-root`.
- **Production console:** `https://console.nvoos.cloud/` is the live NV oOS
  site (verified 2026-10: `/wp-json/mcp-ai/v1/status` = operational,
  `/wp-json/mcp-ai/v1/assistants` returns 401 without a Bearer credential).
  The dictation desktop app points here for its Stage-2 polish / archive
  backend; credentials must be issued on that site (see the provisioning
  recipe above) and stored via the app's Settings → NV oOS tab.

### 2. API Key Auto-Detection (v1.1.47+)

On activation, the plugin now **automatically reads** well-known environment
variables and populates settings. No manual bridging script needed.

| Environment Variable | Plugin Setting |
|----------------------|---------------|
| `OPENAI_API_KEY` | `openai_api_key` |
| `GEMINI_API_KEY` / `GOOGLE_API_KEY` | `gemini_api_key` |
| `ANTHROPIC_API_KEY` | `anthropic_api_key` |
| `DEEPSEEK_API_KEY` | `deepseek_api_key` |
| `BRAVE_API_KEY` / `BRAVE_SEARCH_API_KEY` | `brave_search_api_key` |
| `TAVILY_API_KEY` | `tavily_api_key` |
| `PERPLEXITY_API_KEY` | `perplexity_api_key` |
| `LM_STUDIO_API_KEY` | `lm_studio_api_key` |
| `NVIDIA_API_KEY` | `nvidia_api_key` |
| `HUGGINGFACE_API_KEY` / `HF_API_KEY` | `huggingface_api_key` |
| `CLOUDFLARE_API_TOKEN` | `cloudflare_api_token` |
| `KIMI_API_KEY` | `kimi_api_key` |
| `DIGITALOCEAN_API_KEY` | `digitalocean_api_key` |
| `STABILITY_API_KEY` | `stability_api_key` |
| `MUBERT_API_KEY` | `mubert_api_key` |
| `EXA_API_KEY` | `exa_api_key` |
| `CRAWL4AI_API_KEY` | `crawl4ai_api_key` |
| `REMOVEBG_API_KEY` | `removebg_api_key` |
| `GOOGLE_MAPS_API_KEY` | `google_maps_api_key` |
| `ITA_TARIFF_API_KEY` | `ita_tariff_api_key` |

Set them before starting Docker:

```bash
export OPENAI_API_KEY="sk-..."
export BRAVE_API_KEY="BSA..."
wsl docker compose up -d
```

**Guard rails:**
- Runs once per site (flag: `wp_mcp_ai_env_keys_checked`)
- Never overwrites existing manually-configured keys
- Stores in both `wp_mcp_ai_settings` array AND standalone `wp_mcp_ai_*` options
- Plaintext values are auto-migrated to AES-256-GCM encrypted on first read

Implementation: `includes/bootstrap/activation.php` →
`wp_mcp_ai_auto_detect_env_keys()`, called from `wp_mcp_ai_activate_single_site()`.

### 3. Fix Uploads Directory Warnings (v1.1.47+)

The plugin now uses `wp_mkdir_p()` (WordPress core, since WP 2.0) with
`is_dir()` guards before all `file_put_contents()` calls in:

- `includes/integrations/class-wp-mcp-ai-custom-tool-loader.php`
- `includes/paper-store/class-wp-mcp-ai-paper-store-manager.php`

If you still see warnings on older versions, pre-create the directories:

```bash
docker compose exec -T wordpress sh -c "
  mkdir -p /var/www/html/wp-content/uploads/wp-mcp-ai-custom-tools
  mkdir -p /var/www/html/wp-content/uploads/mcp-ai-wpoos/paper-store
  chown -R www-data:www-data /var/www/html/wp-content/uploads
"
```

### 4. WSL2 Docker Path Compatibility

The current `docker-compose.yml` uses relative paths (`.`) which Docker Desktop
translates automatically. No action needed. If you encounter path issues with
custom setups, use WSL paths (`/mnt/c/...`, `/mnt/f/...`) rather than Windows
drive letters (`C:/...`, `/F:/...`). See Docker Compose header comment for details.

### 5. Symlinks on WSL2 / Windows

**`ln -s` silently creates copies on NTFS drives.** When you run `ln -s` from
WSL targeting a path on a Windows-mounted drive (e.g. `/mnt/f/...`), it does
NOT error — but it creates a real directory copy instead of a symlink. You
need Windows Developer Mode enabled OR admin privileges for true symlinks.

**Workaround: use NTFS junctions.** Junctions are directory-only reparse points
that work without admin and are transparent to both Windows and WSL:

```powershell
# PowerShell (from WSL):
Remove-Item "F:\path\to\link" -Recurse -Force
New-Item -Path "F:\path\to\link" -ItemType Junction -Target "F:\path\to\target"
```

```bash
# Or via cmd.exe (no admin needed for junctions):
cmd.exe /c "mklink /J F:\path\to\link F:\path\to\target"
```

**Batch creation** is best done via a PowerShell `.ps1` script, not a shell
loop — each `cmd.exe /c` spawns a new process with the copyright banner.

**When to use which:**

| Type | Command | Admin | Scope |
|------|---------|-------|-------|
| Junction | `mklink /J` | No | Directories only, same volume |
| Symlink (file) | `mklink` | Usually | Files, cross-volume OK |
| Symlink (dir) | `mklink /D` | Yes | Directories, cross-volume OK |
| WSL symlink | `ln -s` | Dev Mode | Only on WSL-native filesystems |

> **Design Stack**: `.agents/skills/design-*` and `mcp-ai-wpoos-plugin` use
> junctions pointing to `plugins/mcp-ai-wpoos/.agents/skills/`. The creation
> script is at `bin/create-skill-junctions.ps1`.

---

## Creating an Assistant Programmatically

Assistants are WordPress custom post types (`mcp_ai_assistant`). Create one
via PHP in the container:

```php
<?php
define( 'WP_USE_THEMES', false );
require_once '/var/www/html/wp-load.php';

// 1. Create the assistant post
$post_id = wp_insert_post( array(
    'post_type'    => 'mcp_ai_assistant',
    'post_title'   => 'My Assistant',
    'post_content' => 'Description of what this assistant does',
    'post_status'  => 'publish',
), true );

if ( is_wp_error( $post_id ) ) {
    die( 'Failed to create assistant: ' . $post_id->get_error_message() );
}

// 2. Assign tools (required — otherwise tools/list returns [])
$tools = array(
    'search_content', 'web_search', 'create_post',
    'save_post', 'get_recent_posts', 'create_chart',
    'get_site_health', 'get_environment_status',
    // ... add more from the IGCSE list below
);
update_post_meta( $post_id, '_wp_mcp_ai_tools', $tools );

// 3. Generate a credential token
$result = WP_MCP_AI_Credentials::issue_credential( $post_id, 1 );
if ( is_wp_error( $result ) ) {
    die( 'Failed to issue credential: ' . $result->get_error_message() );
}
$token = $result['token'];  // format: cred_XXXXX.SECRET
echo "Assistant ID: $post_id\n";
echo "Token: $token\n";
```

**Key insight:** If `_wp_mcp_ai_tools` post meta is empty, the MCP `tools/list`
returns `[]` even though hundreds of tools are registered at the system level.
Always assign tools after creating an assistant.

### WP-CLI provisioning (preferred — verified end-to-end)

The PHP path above works, but the WP-CLI path is shorter and idempotent.
Verified on the Design Stack (2026-09):

```bash
# 0. In the Design Stack WP container, wp requires --allow-root.
#    (In this repo's own compose: docker compose run --rm wp-cli ...)

# 1. Discover valid tool slugs before assigning.
wp mcp-ai tool list               # base registry: slug + enabled + capability
wp mcp-ai toolkit list            # Pro toolkit settings keys
wp mcp-ai tool call <slug> --args='{...}' --assistant-id=<id> --format=json
wp mcp-ai security posture --format=json    # v1.1.93+ (audit, purge-audit, gate, keys)
wp mcp-ai model list|suggestions|discover    # v1.1.93+
wp mcp-ai crm lead list          # v1.1.93+ Pro entity trees: crm, incident,
wp mcp-ai schedule list          #   maintenance, schedule, workflow, vault
wp mcp-ai workflow list          #   (metadata-only), remote-site, communication,
wp mcp-ai media-studio status    #   media-studio — all manage_options-gated.
# Full operator reference: docs/operations/wp-cli.md (WP-CLI 2.9+ minimum).
# Canonical namespaces are mcp-ai calendar/place + mcp-ai ezuite/flowhub/
# shopify-sync/profession; legacy top-level names remain as aliases.

# 2. Create the assistant record.
wp mcp-ai assistant create --title="Brand Assistant" --status=publish --porcelain
# → prints the new assistant ID

# 3. Set runtime meta (v1.1.93+, PR #6852): assistant create/update/get and
#    assistant tools list/add/remove now write/read the canonical
#    _wp_mcp_ai_* keys directly — --provider / --model / --system-prompt /
#    --tools flags are supported, so the post-meta workaround below is only
#    needed on pre-1.1.93 installs.
wp mcp-ai assistant update <id> --provider=openai --model=gpt-4o-mini \
  --system-prompt="$(cat assistant-system-prompt.md)"
wp mcp-ai assistant tools add <id> web_search deep_research create_post

# Pre-1.1.93 fallback: the legacy create/update wrote mcp_ai_model /
# mcp_ai_system_prompt keys the runtime did NOT read.
wp post meta update <id> _wp_mcp_ai_provider openai
wp post meta update <id> _wp_mcp_ai_model gpt-4o-mini
wp post meta update <id> _wp_mcp_ai_temperature 0.7
wp post meta update <id> _wp_mcp_ai_system_prompt "$(cat assistant-system-prompt.md)"
wp post meta update <id> _wp_mcp_ai_classification internal
wp post meta update <id> mcp_ai_required_capability manage_options
# Tools is a serialized PHP array; wp post meta update would store a string,
# so use wp eval for that one key:
wp eval 'update_post_meta(<id>, "_wp_mcp_ai_tools", array("web_search", "deep_research", "create_post"));'

# 4. Issue the credential (prints cred_xxxxx.SECRET exactly once).
wp mcp-ai credential issue <id> --porcelain

# 5. Smoke test (chat REST is the reliable verification path).
curl -s -X POST http://localhost:8092/wp-json/mcp-ai/v1/chat \
  -H "Authorization: Bearer <TOKEN>" \
  -H "Content-Type: application/json" \
  -d '{"assistant_id": <id>, "messages": [{"role":"user","content":"Reply with exactly: OK"}]}'
```

---

## MCP Token & Authentication

### Generating a Token

Tokens follow the format `cred_XXXXX.SECRET` (32-char secret, bcrypt hashed):

```php
$result = WP_MCP_AI_Credentials::issue_credential( $assistant_id, $user_id );
$token  = $result['token']; // Already includes "cred_" prefix
```

The `parse_token()` method validates the format:
- Must be a non-empty string
- Must contain a `.` separator (exactly 2 parts)
- First part must start with `cred_`
- Both parts must be non-empty

Default credential lifetime is 90 days (configurable via
`credential_lifetime_days` setting; 0 = no expiry).

### Using the Token

```bash
# JSON-RPC via curl
curl -s -X POST http://localhost:8000/wp-json/mcp-ai/v1/mcp \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer cred_xxxxx.SECRET" \
  -d '{"jsonrpc":"2.0","method":"tools/list","id":1}'

# MCP Bridge (stdio ↔ HTTP relay)
node bin/mcp-bridge.js
# Requires env: MCP_AI_BASE_URL + MCP_AI_TOKEN
```

### Auth Methods (in order of preference)

1. **Bearer token** (`cred_xxxxx.SECRET`) — recommended for MCP clients
2. **Raw credential** (`Authorization: cred_xxxxx.SECRET` without `Bearer `) —
   accepted since v1.1.55 for agent configs that forward the header verbatim
   (e.g. Cloudways Agent); disable via filter
   `wp_mcp_ai_accept_raw_credential_header`
3. **OAuth 2.0** (authorization_code grant) — browser-based MCP app flow
4. **Mesh Key** (`X-WP-MCP-AI-Mesh-Key` header) — mesh federation
5. **WordPress nonce** (`X-WP-Nonce` header + auth cookie) — browser admin

Application passwords (Basic auth) are not supported on the MCP endpoint.
Use Bearer tokens instead.

---

## MCP JSON-RPC Protocol

The endpoint is at `/wp-json/mcp-ai/v1/mcp`. Standard JSON-RPC 2.0.

### Initialize

```json
{
  "jsonrpc": "2.0",
  "method": "initialize",
  "params": {
    "protocolVersion": "2024-11-05",
    "capabilities": {},
    "clientInfo": {"name": "my-client", "version": "1.0"}
  },
  "id": 1
}
```

Response includes `serverInfo.name` (the assistant title) and server
`capabilities` (tools, resources, etc.).

### List Tools

```json
{"jsonrpc": "2.0", "method": "tools/list", "id": 1}
```

Returns only tools assigned to the authenticated assistant via
`_wp_mcp_ai_tools` post meta. Each tool includes `name`, `description`,
and `inputSchema` (JSON Schema).

### Call a Tool

```json
{
  "jsonrpc": "2.0",
  "method": "tools/call",
  "params": {
    "name": "tool_slug",
    "arguments": {"param1": "value1"}
  },
  "id": 1
}
```

Response is in `result.content[0].text` as a JSON string. Canonical envelope:
success returns an array; errors return a `WP_Error` object serialized as
`{"code":"...", "message":"...", "data":{...}}`.

### HTTP status semantics (v1.1.55+)

JSON-RPC **error envelopes are returned with HTTP 200** so client SDKs that
drop non-2xx bodies (e.g. the TypeScript SDK bundled with `mcp-remote`)
still relay errors to the agent. Pre-1.1.55, errors were returned as
400/404/500 and such SDKs **silently discarded them** — tool calls appeared
to return nothing. Auth failures (401/403) and pre-dispatch guards (429)
keep their HTTP statuses. Revert via filter `wp_mcp_ai_mcp_error_http_status`.
Since v1.1.90 the opt-in `mcp_require_assistant_scope` setting adds one more
403: `tools/list`/`tools/call` fail closed (`wp_mcp_ai_assistant_scope_required`)
when no assistant resolves — see Troubleshooting.

---

## Testing Tools Through the Chat REST Endpoint (no MCP client needed)

The chat UI executes tools through `POST /wp-json/mcp-ai/v1/tools` — the
fastest way to verify a tool end-to-end with `curl` instead of spinning up
an MCP client or a chat session.

```json
{
  "assistant_id": 9,
  "tool": "search_upwork_jobs",
  "arguments": { "query": "wordpress developer", "limit": 5 }
}
```

- **Auth:** `X-WP-Nonce` + the logged-in cookie (same origin), or a Bearer
  credential. The nonce must be **bound to a real session** — generate one
  from a probe script, not from a bare CLI `wp_create_nonce()`:

  ```php
  $expiration = time() + 3600;
  $token = WP_Session_Tokens::get_instance( $uid )->create( $expiration );
  $cookie = wp_generate_auth_cookie( $uid, $expiration, 'logged_in', $token );
  $_COOKIE[ LOGGED_IN_COOKIE ] = $cookie;          // nonce binds to this session
  wp_set_current_user( $uid );
  $nonce = wp_create_nonce( 'wp_rest' );           // use with curl -H "X-WP-Nonce: ..."
  ```

- **Gate 1 — assistant allowlist:** every assistant scopes tool access via
  the `_wp_mcp_ai_tools` post meta. A tool not in that list returns
  `403 wp_mcp_ai_tool_forbidden` ("This assistant is not allowed to execute
  the requested tool"). Grant access with
  `update_post_meta( $assistant_id, '_wp_mcp_ai_tools', $tools_with_slug )`.
- **Gate 2 — availability:** `search_upwork_jobs` (and the other Upwork CRM
  tools) also need `enable_crm_toolkit` in `wp_mcp_ai_settings`.
- **DuckDuckGo returns no real SERPs.** The default `web_search_provider`
  (`duckduckgo`) hits the free Instant Answer API, which returns empty
  `RelatedTopics` for ordinary queries — so fallback-mode tools that
  depend on `web_search` (`search_upwork_jobs` without an Upwork
  connection, `research_company`, etc.) come back with **0 results** even
  though outbound internet works. Configure a Brave (`BRAVE_API_KEY` env)
  or Tavily key and set `web_search_provider` to it — Brave also supplies
  `published_date`, which the Upwork fallback maps onto `published`.
- **MSYS path gotcha:** `docker exec <ctr> php /tmp/probe.php` mangles
  `/tmp/...` into a Windows path unless prefixed with `MSYS_NO_PATHCONV=1`.
  CLI `php` inside the WP container also defaults to 128M — use
  `php -d memory_limit=512M` when bootstrapping WordPress with Elementor.

---

## MCP Transports & Client Compatibility

The `/wp-json/mcp-ai/v1/mcp` endpoint supports **two transports**, chosen by
the request shape:

| Transport | How it connects | Response channel |
|-----------|-----------------|------------------|
| **Streamable HTTP** (default) | `POST /mcp` JSON-RPC, `Accept` includes `application/json` | JSON body on the POST response, HTTP 200/202 |
| **Legacy HTTP+SSE** (v1.1.55+, flag `WP_MCP_AI_LEGACY_SSE_ENABLED`) | `GET /mcp` with SSE-only `Accept: text/event-stream` (or `?stream=true`) → `event: endpoint` with `session_id`; then `POST /mcp?session_id=...` | POST returns 202; responses arrive on the GET stream as `event: message` frames |

**Discriminator rule:** `Accept` containing `text/event-stream` **and not**
`application/json` → legacy SSE handshake. Mixed `Accept` headers
(`application/json, text/event-stream`) always get JSON — that is deliberate,
because Zed, Cursor, LM Studio and mcp-remote all send the mixed header but
expect JSON responses.

**Session model (legacy SSE):** sessions are owned by the credential that
opened them (SHA-256 hash of the `Authorization` header); message POSTs with
a different credential get 404. Caps: 5 sessions/credential, 20 global,
30-min TTL (`wp_mcp_ai_sse_session_ttl` / `wp_mcp_ai_sse_max_per_credential` /
`wp_mcp_ai_sse_max_total`). Store: `WP_MCP_AI_SSE_Session_Store`
(`includes/rest/class-wp-mcp-ai-sse-session-store.php`).

**`GET /sse` is NOT a message channel** — it streams the assistant directory
(`event: directory`). Legacy SSE clients cannot complete a session there.
`GET /no-sse` returns the directory as JSON.

### Client compatibility quick reference

| Client | What works |
|--------|-----------|
| Zed / Cursor / LM Studio / new SDKs | Native Streamable HTTP (`url` = `/mcp`) |
| Python MCP SDK | `streamable_http_client(url, headers=...)` works; `sse_client(url)` **requires v1.1.55+** for the handshake |
| **`npx nvoos-mcp-bridge` (v1.1.96+)** | The first-party package — `npx -y @<vendor-scope>/nvoos-mcp-bridge nvoos-mcp <url> --token <cred>` relays stdio ↔ Streamable HTTP for Zed / Claude Desktop / Cursor / Codex; `nvoos-mcp-ssh` adds the SSH port-forward for no-public-route sites (byte-identical to `bin/mcp-bridge*.js` via CI) |
| mcp-remote bridge (Claude Desktop, older agents) | `npx -y mcp-remote@latest <url> --header "Authorization: Bearer <token>"` — connects via Streamable HTTP, needs Node 24+ |
| Cloudways Agent 0.19.0 / Codex-style agents | A bare `url:` is treated as **SSE transport** — use the npx bridge package or the mcp-remote stdio bridge, or point at the `/mcp` endpoint on v1.1.55+ |

### mcp-remote stdio bridge pattern (verified)

For agents whose MCP client only speaks legacy SSE over a configured URL
(Cloudways Agent, Claude Desktop). **On v1.1.96+ sites, prefer the first-party
`npx -y @<vendor-scope>/nvoos-mcp-bridge nvoos-mcp <url> --token <cred>`
package** — same stdio relay, zero third-party dependency, byte-synced from
this repo's `bin/`:

```yaml
mcp_servers:
  nv-oos-sophie-agent:
    command: npx
    args:
      - "-y"
      - "mcp-remote@latest"
      - "https://<site>/wp-json/mcp-ai/v1/mcp"
      - "--header"
      - "Authorization: Bearer cred_xxxxx.SECRET"
    enabled: true
```

mcp-remote auto-detects the transport (`http-first` strategy) and exposes the
remote tools over local stdio. **Note:** mcp-remote opens a GET SSE stream
for server-initiated messages and retries it on failure — on pre-1.1.55
servers that GET hits the request rate limiter, and the retry loop can burn
the whole hourly quota (see Rate Limiting below).

### SSH-only sites — `nvoos-mcp-ssh` / `bin/mcp-bridge-ssh.js` (Zed stdio over SSH)

For sites with **no public web route** (SSH is the only way in), use the
repo's own bridge, which owns the SSH port-forward and delegates to
`bin/mcp-bridge.js` (newline-delimited stdio ↔ Streamable HTTP relay). No
manual tunnel, no mcp-remote, no npm dependencies — Zed spawns it as a stdio
context server. **Since v1.1.96 the same bridge ships as an npm package:**
`npx -y @<vendor-scope>/nvoos-mcp-bridge nvoos-mcp-ssh` (identical env
vars below, byte-synced from `bin/`); the Fleet Operator addon's
`generate_zed_json()` emits the ready-to-paste `context_servers` block.

**Prerequisite:** SSH key auth (`ssh <user>@<host> -p <port>` must succeed
non-interactively). Password prompts are impossible for a spawned process
with no TTY.

Zed `context_servers` entry (Settings → AI → MCP Servers → Add Local Server):

```json
{
  "command": "node",
  "args": ["bin/mcp-bridge-ssh.js"],
  "env": {
    "MCP_AI_SSH_USER": "user",
    "MCP_AI_SSH_HOST": "203.0.113.10",
    "MCP_AI_SSH_PORT": "2222",
    "MCP_AI_SSH_REMOTE_PORT": "80",
    "MCP_AI_TOKEN": "op_xxxx.SECRET"
  }
}
```

Key env vars: `MCP_AI_SSH_REMOTE_HOST`/`MCP_AI_SSH_REMOTE_PORT` (web server
from the server's perspective; probe with curl over SSH — Cloudways Apache
may sit on 8080), `MCP_AI_HOST_HEADER` (canonical host override when the
web server 301-redirects on Host), `MCP_AI_SSH_EXTRA_ARGS` (e.g.
`"-i <path-to-ssh-key> -o ProxyJump=bastion"`), `MCP_AI_ENV_FILE` (default
`~/.nvoos-bridge.env` — keep the token out of settings.json).

Operator-credential audience binding is checked against `home_url()` from
the database, not the request Host header, so `http://127.0.0.1:<port>`
requests through the tunnel validate normally.

Orphan-proofing: the bridge holds ssh's stdin open so a hard-killed bridge
closes the pipe and ssh exits — no stray tunnels. Tests:
`node bin/test-mcp-bridge-ssh.js`.

For driving a **Hermes Agent** (Nous Research) itself rather than the NV oOS
console — its WebUI API over public HTTPS — see `bin/hermes-mcp-server.js`
(tools: `hermes_chat`, `hermes_list_sessions`, `hermes_session_detail`,
`hermes_sync_skills`; runbook: `docs/operations/fleet/hermes-operator-setup.md`
§7). The server also auto-syncs `.agents/skills/` to the agent on startup
(`HERMES_SYNC_SKILLS_ON_START=1`, default); the standalone CLI
`bin/sync-skills-to-hermes.js` does the same from cron or a git post-merge hook.

**Verifying a bridge from inside a Zed session:** once any of these bridges
is connected, the remote tools appear as plain functions in the session tool
list (never under the server name), and `list_agents_and_models` will NOT
list the NV oOS assistant — detect enablement by tool-surface signature plus
a live probe, and re-probe rather than trusting earlier checks. See
`design-ai-assistant-admin` → "Detecting NV oOS agent enablement from a
coding-agent session (Zed)".

---

## Rate Limiting & Agent Traffic

Two independent limiters apply to MCP traffic:

1. **General request limiter** — `rate_limit_requests` per
   `rate_limit_window` seconds per user/IP (oOS → Security → Network & Headers).
   GET/HEAD requests are exempt since v1.1.55 (discovery/SSE probes must not
   consume the budget aimed at state-changing traffic).
   **For AI-agent workloads set `rate_limit_requests` to 1000** — the default
   300 is for chat usage, and client retry loops burn requests fast.
   **Guests are keyed by client IP, and `rate_limit_by` picks the bucket.**
   Since **1.2.35** both limiters resolve the key through
   `wp_mcp_ai_get_client_ip()` — `rate_limit_by` accepts `user_id` (guests fall
   back to IP), `ip` or `both`; before that, guests were keyed on raw
   `REMOTE_ADDR` and `rate_limit_by` was read by no enforcement code. Behind
   Cloudflare, nginx or any reverse proxy the forwarded header is honoured
   **only** when the direct peer is on the `wp_mcp_ai_trusted_proxies` filter.
   Without that allowlist the "per-client" limit is one shared bucket, so a
   100/hour setting is an aggregate ceiling for every visitor. Verify by
   sending a request with a forged `CF-Connecting-IP`: if it lands in a
   separate bucket, the proxy is trusted when it should not be; if every
   visitor shares a bucket, it is not trusted when it should be.
2. **Tool execution limiter** — v1.1.55+ settings under oOS → Security →
   **Tool Rate Limiting**: `tool_rate_limit_max` (default 300, 0 = unlimited),
   `tool_rate_limit_window` (default 60s), `tool_rate_limit_exempt_tokens`
   (default **on** — credential-token/agent traffic is exempt because an
   assistant credential is already an explicit grant of its tool set).
   Pre-1.1.55 this was a hardcoded 60 calls/60s with no UI — agents burst
   through it routinely.
3. **Nefarious usage monitor** — a third counter, deliberately namespaced
   (`wp_mcp_ai_nefarious_rate_limit_` transient) away from the chat REST
   limiter (`wp_mcp_ai_rate_limit_`): a shared counter would halve the
   configured chat budget and entangle the two enforcement paths.
   Rate-limit classification uses the dispatching request's real HTTP verb
   (internal dispatches like `rest_do_request`/WP-CLI are classified
   correctly instead of by the ambient request); GET/HEAD stay exempt.
   Custom emitters of `wp_mcp_ai_before_chat_request` may fire the legacy
   2-arg `( $messages, $request_data )` shape — core subscribers tolerate
   both it and the canonical
   `( $assistant_id, $messages, $options, $request )`.

**Symptom of a tripped tool limiter on pre-1.1.55 servers:** tools/call
returns HTTP 500 with a `-32603 "Tool rate limit exceeded"` error body —
which mcp-remote-style SDKs silently drop, so the agent sees no response
at all. With v1.1.55+ the same condition returns a visible JSON-RPC error
(and is unlikely to trip for agent tokens).

---

## AI Safety Settings (enforced from 1.2.35)

`enable_prompt_injection_detector`, `prompt_injection_sensitivity`,
`prompt_injection_mode`, `enable_pii_filter`, `pii_filter_patterns`,
`pii_filter_side` and `pii_filter_mode` were declared in the settings UI,
validated on save and scored by `WP_MCP_AI_Security_Posture` from the day they
shipped — but nothing on the WordPress chat path read them. Only the Laravel
adapter did, so the Security Centre reported coverage the site did not have.
**1.2.35** wires them to `WP_MCP_AI_AI_Safety_Guard`.

- **A dormant setting wakes up on upgrade.** An operator who ticked these while
  they did nothing gets enforcement on the first chat request after upgrading.
  Read the saved values *before* deploying and decide what they should be.
- **`pii_filter_side` defaults to `request`.** `both` also scrubs the
  assistant's own replies, so a brand assistant answering "email
  hello@example.com" returns `[REDACTED_EMAIL]`. Response-side scrubbing is
  DLP, not the OWASP LLM02 ingest control — opt into it deliberately. Use
  `request` for public-facing business assistants.
- **`prompt_injection_mode: flag`** logs and tags without blocking. Watch the
  audit log for a week before moving to `block`, or a benign false positive
  becomes a support ticket.
- **The system prompt is never scrubbed** — it is operator config, not data.
  Request-side redaction therefore rides a transform hook, because a veto hook
  can refuse a message but cannot rewrite it (see `wp-plugin-hooks`).

---

## Restricted Users & Chat Rate Limits (v1.1.60+)

The plugin converts ephemeral rate-limit and token-budget blocks into
**persistent restriction records** (`WP_MCP_AI_Restriction_Registry`) so
admins can review, lift, or add them.

- **Chat rate limit** — the hardcoded 60 req/min chat cap is now filterable:
  `wp_mcp_ai_chat_rate_limit` and `wp_mcp_ai_chat_rate_limit_window`
  (WordPress bridge → `ChatOrchestrator::setChatRateLimit()`).
- **Enforcement hooks** — `wp_mcp_ai_tool_token_limit_exceeded`,
  `wp_mcp_ai_per_session_limit_exceeded`, and the new
  `wp_mcp_ai_rate_limit_exceeded` (fired by the OOS `RateLimiter` adapter)
  feed the registry; records auto-expire on a daily cleanup cron and are
  audit-logged.
- **Admin surfaces** — Token Manager "Restricted Users" panel (Base) with
  one-click lift; Pro Command Center **Restrictions** tab (KPI cards, live
  table, lift actions); dismissible notices toggled from Settings →
  Orchestration → Restriction Notifications (`enable_restriction_admin_notices`).
- **WP-CLI** — `wp mcp-ai restrictions list|lift|add`.
- **REST** — `GET /mcp-ai/v1/restrictions`,
  `GET|POST /mcp-ai/v1/users/{id}/restrictions`,
  `DELETE /mcp-ai/v1/users/{id}/restrictions/{type}`; rate-limited responses
  carry IETF headers (`RateLimit-Policy`, `RateLimit`, `Retry-After`).
- Full reference: `docs/features/security/user-restrictions.md`.

## Conversation Import (v1.1.60+, JetEngine)

Import external AI conversation exports into the JetEngine
`ai_chat_transcripts` CCT (one row per conversation):

- **Formats** — ChatGPT `conversations.json` (incl. ZIP), Google Takeout
  Gemini activity, Claude `conversations.jsonl`, ShareGPT, OpenAI
  fine-tuning JSONL.
- **Tools** — `conversation_import_detect|run|status|delete` (require
  `manage_options`; JetEngine must be active).
- **WP-CLI** — `wp mcp-ai conversation-import detect|import|status|delete`
  (`--dry-run`, `--policy=skip|refresh`, `--resume-token=`).
- **Admin** — upload/preview page with progress reporting; GDPR
  export/erase + retention coverage; optional memory mining via
  `mine_agent_memory`. Guide: `docs/user-guides/conversation-import.md`.

## Agent Identity Bridging & OKF Bundle (v1.1.61+)

- **Agent identity bridging** — `store_agent_context` resolves virtual agent
  keys (e.g. `nvoos-pro-spa-memory-drawer`) to the canonical assistant post
  ID (`WP_MCP_AI_Agent_Identity_Resolver`, alias map in the
  `wp_mcp_ai_agent_id_aliases` option); the envelope echoes
  `original_agent_id` / `agent_id_resolved`. Chat-memory recall merges alias
  buckets (`stored_under` per record) and the memory drawers show
  scope/stored-under chips, the agent ID, and a show-all-scopes toggle.
**OKF bundle.** The `skill-knowledge` bundle is auto-generated from
  bundled skills on bootstrap (and after bundled-skill reinstall), so
  `okf_search` works out of the box (no more "OKF bundle not found").

## OKF Bundle Management & Pro Knowledge Routing (v1.1.62+)

- **Bundle Manager (Base)** — `WP_MCP_AI_OKF_Bundle_Manager` owns the OKF
  bundle lifecycle: create/list/rename/archive/delete, ZipSlip-safe ZIP
  import/export, health stats, log maintenance; `skill-knowledge` is
  protected from tool writes (`okf_protected_bundle` — curated knowledge
  belongs in `site-knowledge`). Admin screen under Assistants:
  `edit.php?post_type=mcp_ai_assistant&page=wp-mcp-ai-okf-bundle-manager`
  (Bundles/Browser/Editor/Import-Export/Validate; `manage_options`).
- **Tools** — three new base tools (`okf_list_bundles`, `okf_validate_bundle`,
  `okf_import_bundle`) plus the `okf_write_concept` provenance schema
  (`resource`/`sources`/`usage_window`/`verified`) — OKF tool surface: 10.
  Two new Pro tools: `okf_enrich_site_content` (`manage_options`) and
  `route_knowledge_query` (`read`).
- **Pro knowledge routing** — `load_skill` resolves `bundle:concept_id`
  names (OKF-to-Skill Bridge, per-assistant grants + trust gating); the
  enrichment agent crawls site content into OKF concepts; the hybrid
  knowledge router classifies queries across OKF / vector / Paper stores.
- **Pro SPA v2 drawer** — in-chat OKF Skills Drawer backed by the read-only
  `mcp-ai-pro/v1/okf` REST surface (bundles, concept browse/search,
  assistant skill grants); `%2F`-encoded concept IDs decode correctly.
- **Vector stores** — all vector-store tools now run on the Responses API
  (no `OpenAI-Beta: assistants=v2` header; `file_batches` ingestion with
  bounded polling + fallback) ahead of the 2026-08-26 Assistants API
  removal.
- Guide: `docs/features/okf-integration.md`; roadmap:
  `docs/project/plans/OKF-BUNDLE-MANAGEMENT-IMPLEMENTATION-PLAN.md`.

## Large OKF concepts: patch, do not rewrite (1.2.33+)

A manifest or ledger that carries one entry per item runs to tens of kilobytes.
`okf_read_concept` returns the whole body, but the **tool result** truncates in
transit — the tool has no cap of its own, so the cut happens at the transport
boundary and moves with the surrounding conversation size. An agent that reads
and then calls `okf_write_concept` writes back only the part it saw and deletes
the rest. Observed on a 46 KB drop manifest: the read stopped mid-design 6, and
the model — correctly — refused to write and created a companion ledger instead.

Two defences (this adds one base tool, so the OKF surface is 11):

- **`okf_patch_concept`** (`edit_posts`) — merges a small JSON patch into the
  fenced JSON block **server-side**. `design_index` targets one entry of a
  `designs` array; omit it to patch the root. Objects merge recursively, arrays
  and scalars replace, `null` deletes the key. Use it for every state write on a
  large concept and never re-send the body.
- **Shrink guard** in `WP_MCP_AI_OKF_Writer::write_concept()` — for
  `drops/YYYY-Wnn` concepts, a write whose `"index":` count is lower than the
  stored file returns `okf_drop_manifest_shrink` instead of deleting entries.
  It is a backstop, not a licence to rewrite: it only catches the case where the
  missing entries happened to be whole designs.

Derive what you can. State that is observable elsewhere — a Woo product exists
with this title and this week's meta — should be recorded by a CLI script, not
by the model. `bin/dj-product-record.php` reads the manifest from disk, matches
products by normalised title, and merges `woo_product_id` / `product_status` /
`product_variant_count` / `created_at`; it is idempotent and safe to cron.

Entity handling: `decode_kses_entities()` is a **single** non-recursive pass
applied after `wp_kses_post()`, so `&` → `&amp;` → `&` and `&amp;amp;` stays
inert. A body that already contains `&amp;` therefore round-trips to `&`; it does
not accumulate.

Prompt-writing trap: `update_schedule()` runs the message through
`sanitize_textarea_field()`, which strips anything shaped like a tag. `concept_id
"drops/<the week>"` is silently reduced to `"drops/"`. Use `[week]` brackets in
agent prompts, never `<week>`.

---

## Artifact Evolution, Addons Page & Storage Worker (v1.1.63+)

- **Artifact evolution Phases A–G (Base + Pro)** — the Continual Harness
  Evolver + Meta-Harness are now a gated Darwinian self-improvement loop for
  skills, prompts, and roles (`includes/harness/class-wp-mcp-ai-artifact-*.php`):
  populations + parent sampling, failure replay + post-mutation verification,
  pre-commit admission gate, holdout-gated deployment with shadow A/B + drift
  rollback, governor + human approval queue + lineage. **Every layer defaults
  off**; the opt-in switches live in Settings → Orchestration Layer
  (`WP_MCP_AI_Evolution_Settings_Bridge`). The `evolve_harness` tool now calls
  the repaired Evolver contract (`analyze_failures()`, component-scoped
  `evolve()`, enforced `dry_run`). Proposal:
  `docs/project/proposals/007-artifact-evolution.md`.
- **Pro Addons page (v1.1.63+)** — NV oOS Pro Dashboard → Addons
  (`/wp-admin/admin.php?page=wp-mcp-ai-addons`) installs/activates standalone
  addons whose ZIPs ship in `build/`; nonce + `install_plugins` + allowlist;
  non-WordPress components listed read-only.
- **Chat storage worker offload** — saves ≥ `wp_mcp_ai_storage_worker_threshold`
  (default 10,000 chars) offload `JSON.stringify` to the browser
  `storage-worker.js`; sync fallback for small saves/unload/worker failure;
  kill switch: `add_filter( 'wp_mcp_ai_storage_worker_threshold',
  '__return_zero' );`. Plan:
  `docs/project/proposals/032-chat-web-workers-wiring-implementation-plan.md`.
- **DeepSeek empty-schema fix** — tool schema `properties` must encode as `{}`
  never `[]`; legacy tools are wrapped before the first register attempt.

## Reasoning Models, Full-Crawl Proxy & Security-Posture Closure (v1.1.65+)

- **OpenAI reasoning-model parameters** — o-series and gpt-5 models reject
  `max_tokens` (o-series also `temperature`); `lib/core`
  `OpenAiCompatibleClient` strips unsupported parameters per model
  (`applyModelConstraints()`) and retries 400 rejections with corrected
  payloads (`sendWithParameterCorrection()`) on sync and streaming paths.
  Do not blanket-add `max_tokens` for reasoning models.
- **Media Worker full-Crawl4AI proxy (031 Phase 3)** — env-gated
  `POST /api/crawl/full` + `GET /api/crawl/full/task/:id` forward to
  `CRAWL4AI_FULL_URL` with SSRF-validated targets, token gating, and
  503/502/400 envelopes; `TEMP_ROOT` is the strict-path sandbox root
  (028 Q5). Worker version stays **v3.2.0** — `package.json` is
  authoritative.
- **Security-posture closure (issue #5972)** — Algorave Tone.js raw eval
  requires per-session confirmation + warning banner; TMA source map
  removed; webhook `__return_true` callbacks carry justification comments.
- **Chat/REST hardening** — legacy top-level `attachments` parameters
  tolerated; custom message roles work via
  `wp_mcp_ai_allowed_message_roles`; orphaned tool messages silently
  discarded; sign-preserving transcript pagination; legacy `input_text`
  segments normalized to `text`.
- **TPM fallback** — token-budget service falls back to the bundled model
  catalog when the rate-limits CCT has no entry (TPM limits work without
  JetEngine).
- **Slash commands & blocks** — toolkit manager re-resolves the handler on
  registration; CSV list args accept `"1,2"` and `"1, 2"`;
  assistant-builder and Pro toolkit blocks register idempotently
  (WP 7.1 notices).

## Release Notes (per version)

Historical per-version release notes (v1.1.66 through v1.1.96) moved to
[RELEASE-NOTES.md](RELEASE-NOTES.md) to keep SKILL.md under the Zed 100KB
skill-size limit. Append new version sections there, not here.

**v1.2.34 operational quick notes** (full detail in RELEASE-NOTES.md):
**v2 onboarding is the default first run** — five presets configure assistants,
tools, models, memory, the OKF pack and monthly cost caps;
`WP_MCP_AI_ONBOARDING_V1` restores the legacy wizard and
`WP_MCP_AI_ONBOARDING_V2=false` disables v2. **DND semantics** — the CRM send
gate treats an absent do-not-disturb row as `clear` and only an unreadable
stored record as `unknown`; `manage_crm_dnd` reads, writes and clears it.
**Bootstrap order** — `includes/bootstrap/oos-autoloader.php` now registers
`Nvoos\Core` before `loader.php`, so a Pro CRM support class can no longer
fatal on `CampaignStoreInterface`. **Workspace snapshot** —
`export_workspace_snapshot`/`import_workspace_snapshot` round-trip a redacted
`nvoos-crm-workspace` bundle; import previews by default and needs
`confirm: true` to apply. Tool count ~413 base + ~1,424 Pro (~1,837 — +4 Pro);
addons 34; skills 98.

**v1.2.7 operational quick notes** (full detail in RELEASE-NOTES.md):
**F&B universalisation + open-format ingestion** (PRs #7094–#7096, Proposal
078) — the F&B toolkit goes multi-tenant: `WP_MCP_AI_Fnb_Tenant_Profile`
de-couples currency (neutral keys + legacy `*_lkr` aliases), `render()`
de-venues both assistant surfaces, a universal single-folder ingestor scores
Drive files to table roles, and `fnb_export_report` (+1 Pro) exports CSV/PDF.
**Sinhala TTS** (PR #7099) — `generate_sinhala_speech` (+1 base) routes via
SpeechGen `si-LK` / Hugging Face MMS / custom webhook. **Pro SPA expansion**
(PRs #7078–#7080) — `#/docs` / `#/media` / `#/documents` iframes; headless
credential auth (#7085) + keep-alive tabs (#7075) + surface fix (#7076).
**Schema hardening** (PRs #7087/#7100/#7104) — boolean `required` hoisting +
empty `properties` as `{}`. **Google Workspace** (PRs #7097/#7101/#7105) —
unified credential resolution + native Sheets reads. **F&B reliability** (PRs
#7091/#7092/#7102/#7103); **team-member slug resolution** (#7088).
**Dependency** (PR #7074) — gateway SDK → 1.31.0. **Skills** — coding-time
73 → 74 (`-universalisation`, `-ingestion`); bundled 76 → 77 (+dictation-app).
Tool count +1 base +1 Pro → ~355 base + ~1,377 Pro (~1,731 total); 12
security classes; 18 providers; 30 addons (all unchanged).

**v1.2.6 operational quick notes** (full detail in RELEASE-NOTES.md):
**Google Drive OAuth restored** (PR #7053) — `drive.readonly` restored
alongside `drive.file` behind `wp_mcp_ai_google_drive_oauth_scope` (the
#6981 per-file narrowing broke `search_drive`/`get_drive_file` + the F&B
tools for pre-existing content). **F&B reader reliability** (PRs #7057/#7060/
#7061/#7062) — Sheets-API-v4 multi-worksheet reads, a `DEMO_WORKBOOK_ID`
fallback, the `spreadsheets.readonly` OAuth scope + actionable Sheets-scope
errors, a CSV exporter, and 18 shipped demo tables. **OCR vLLM** (PR #7055)
— the self-hosted client now speaks the vLLM contract (`extra_body.vllm_xargs`),
base + CG Pro mirror byte-identical. **Drive fixes** (PR #7051) — the
inline-async-tick trait double-declare fatal, response-body logging, and
`folder_id` clearing. **Dictation + SPA** (PRs #7041/#7043–#7050/#7063/#7066/
#7072) — a CDP browser agent, FastConformer, the polish gate, the
`spa-surfaces` endpoint + the drawer-401 credential fix — **no plugin registry
surface**. **Dependency** (PR #7059) — `shell-quote` → 1.12.0. Tool count
unchanged: ~354 base + ~1,376 Pro (~1,730 total); 12 security classes; 18
providers; 30 addons (all unchanged).

**v1.2.5 operational quick notes** (full detail in RELEASE-NOTES.md):
**GTmetrix × WPCode performance toolkit** (PR #7026, Proposal 068) — the
`enable_gtmetrix_toolkit` Pro module registers 23 `gtmetrix_*` tools plus
the read-only `list_wpcode_snippets` (a shared
`WP_MCP_AI_Pro_WPCode_Snippet_Repository` extracted from
`create_wpcode_snippet`); `gtmetrix_install_wpcode_fix` is drafts-only +
chat-restricted; `wp mcp-ai pro gtmetrix seed-assistant`. **Food & Beverage
Phase 9** (PR #7032) — five transactional-table CPTs behind
`enable_fnb_native_storage`, the `fnb_import_table` bridge, and nine
`fnb_pr_*` purchase-request tools on the QMS engine; the F&B admin menu
surfaces via the module registry (#7029) and one-click assistant-pack
seeding (#7033). **Dictation companion + SPA** (PRs #7017–#7040) — hardens
`examples/nvoos-dictate` (capture/hotkey/VAD/credential fixes, whisper
speed, macOS port, local LM Studio/Ollama + video, VLM label polish) and
adds env-driven login presets to `examples/nvoos-pro-spa-vite` (#7031) —
**no plugin registry surface**. **Docs & skills** — coding-time skills
71 → 72 (`mcp-ai-artcraft-ops`, `design-performance-audit`); sub-project
content-graph 1.0.11 wp.org prep (#7014). Tool counts +34 Pro → ~354 base
+ ~1,376 Pro (~1,730 total); 12 security classes; 18 providers; 30 addons
(all unchanged).

**v1.2.3 operational quick notes** (full detail in RELEASE-NOTES.md):
**CORS same-origin enforcement** (PR #6986) — WordPress core reflects any
Origin back with credentials on every REST response, so the "Same Origin"
setting was a silent no-op; the 12th security class `WP_MCP_AI_CORS_Guard`
(priority 20) replaces the reflection in `site` mode (exact-allowlisted
origins echoed — site origin + the `cors_allowed_origins` textarea +
the `wp_mcp_ai_cors_allowed_origins` filter; everything else gets the
site origin with credentials off; scope `/mcp-ai/v1` by default — widen
via `wp_mcp_ai_cors_guard_route_prefixes`). **Standalone SPA WordPress
login** (PR #6993, Proposal 064) — a fourth auth mode via an Application
Password (Basic auth over REST; real user + capabilities mounted; the
Basic header attaches only to the configured site origin). **SPA REST
auth fixes** (PR #6990 — closes #6987, #6985) — transcripts/approvals
accept a pure assistant credential (scoped to the issuing assistant;
`approve`/`deny` stay `manage_options`); the session nonce re-binds the
auth cookie before minting. **Quick wins** (PR #6991) — multi-recipient
`notify_email` (comma/space/semicolon lists), the tool-status CRM slugs,
the pagination fixture fix. **Standalone SPA** (PRs #6994/#6996) —
cookie-mode proxy detection + JSON guards, the zero-dependency
`scripts/serve.mjs` production proxy, `React.lazy` chunk splitting, and
`.env` loading. **npm packages** (PR #6984) — three invalid-ESM dists
rebuilt; the alpha.4 publishes deferred (needs npm auth). Counts
unchanged: ~353 base + ~1,339 Pro (~1,692 total); security classes
11 → 12.

**v1.2.2 operational quick notes** (full detail in RELEASE-NOTES.md):
**Chat profiles with server-enforced read-only mode** (PR #6977, Proposal
015) — `write` + `read-only` built-ins resolved server-side per request
(user meta → site default → write fail-safe; a client can never widen its
own grant; guests default to read-only); the 11th security class
`WP_MCP_AI_Read_Only_Profile_Gate` (priority 0, before the
destructive-ops gate); `GET/POST /mcp-ai/v1/chat-profile` deliberately not
a tool (no mid-run self-elevation); `wp mcp-ai chat-profile` WP-CLI;
settings `chat_profile_enabled`/`default_chat_profile`/`guest_chat_profile`.
**F&B assistant packs A1–A4** (PR #6982, Proposal 062 Phase 4) — `wp mcp
ai pro fnb seed-assistants` imports the four bundles through the shared
portability engine. **Google OAuth production readiness** (PR #6981) —
`drive.file` scope unification behind `wp_mcp_ai_google_drive_oauth_scope`,
Calendar Minimal default, upstream revocation on disconnect. **Pro SPA v2
fixes** (PRs #6974/#6976/#6979). **Sub-projects** — docs-hub 0.5.3 (live
on the wp.org directory) and content-graph 1.0.10. Counts unchanged:
~353 base + ~1,339 Pro (~1,692 total).

**v1.2.1 operational quick notes** (full detail in RELEASE-NOTES.md): the
**Food & Beverage Management Pro Toolkit** (PR #6962, Proposal 062) — 21
`fnb_*` tools behind `enable_fnb_toolkit` (default off), 20/20 Check-totals
oracle vs the demo workbook, 5 schedule + 2 workflow presets. **Docs Hub
content tools** (PR #6964) — five `docs_hub_*` tools with traversal-safe
path validation. **MCP server identity** (PR #6956) — `mcp_server_info`
base tool + `list_mcp_tools` `_meta` + the informational
`X-MCP-Bridge-Name` seam. **Docs Hub checkout upsell** (PR #6963, addon
0.5.1 → 0.5.2) — the Content Graph commerce stack in the wp.org plugin
(follow-up: tag `docs-hub-v0.5.2` + SVN upload). **Fixes** — skill-catalogue
sidecars + GitHub token (#6954) and the Elementor partial-deploy warning
flood (#6961). Counts: ~353 base + ~1,339 Pro (~1,692 total; +1 base
+26 Pro).

**v1.1.99 operational quick notes** (full detail in RELEASE-NOTES.md): the
**SPA UI stack enhancement** (PR #6952, Proposal 060) — toolkit-shell
0.2.0 → 0.3.0 (Radix primitives, TanStack TableView, @dnd-kit Kanban,
RHF+zod FormView, sonner, `--nds-*` tokens) and schedule-anything-spa →
0.2.0 (Tailwind v4, shadcn-style kit, @xyflow/react v12); shipped suites
31/31 + 23/23. The **MCP Gateway gains an OAuth 2.1 resource server** (PR
#6945, Phase 1) — RFC 9728 metadata + `WWW-Authenticate` challenges,
zero-dependency JWT validation, scope site-binding, no token passthrough;
inert until `GATEWAY_OAUTH_ISSUER`; Phases 2–5 deferred (gateway stays
0.1.1). The **Docs Hub Playground demo + wp.org Live Preview** ships (PRs
#6944/#6946–#6949 — the self-activate loader fix, the 10-page wiki seed,
the full-page `/docs/` SPA demo). **Gmail body extraction** is fixed (PR
#6939 — fallback chain + `body_source`/`body_empty_reason`). **Fleet
Operator tokens are masked** (PR #6950). **Figma skills join the default
catalogues** (PR #6938). **Complete-ZIP blueprint stripping fixed** (PRs
#6936/#6940). Counts unchanged: ~352 base + ~1,313 Pro (~1,665 total).

**v1.1.98 operational quick notes** (full detail in RELEASE-NOTES.md): the
**Figma-to-Elementor design-to-build pipeline** (PR #6934, Proposals
057–059 — docs + the new `design-figma-to-elementor` skill, no PHP) — the
7-stage pipeline (Scope → Read → Plan → Tokenize → Build → Verify →
Handoff) rides the shipped MCP Apps / OAuth / A2A / per-toolkit MCP server
machinery (Figma MCP read, Elementor MCP write; drafts only, never
publish); Phase 3 (demo + Verify seed) deferred on live endpoints. The
**Unified Blueprints page is fixed** (PR #6933) — root-anchored `examples`
exclusions stop release builds from stripping all 65 blueprint JSONs, and
the page now gates blueprints on toolkit enablement. The **gateway mirror
sync** gains `workflow_dispatch` + a version guard against stale
promotions (PR #6927). The **dependabot sweep** (PR #6931) resolves 138 of
166 open npm alerts across 17 trees (28 deferred in issue #6930; dashboard
dismissed). Counts unchanged: ~352 base + ~1,313 Pro (~1,665 total).

**v1.1.97 operational quick notes** (full detail in RELEASE-NOTES.md): the
**Proposal 056 harness** (PR #6912, all inert by default) — cascade model
routing now governs both engines from one `wp_mcp_ai_cascade_enabled` switch
(cheap tier + judge-verified escalation; the framework-core `CascadeRouter`
feeds the OOS engine via WordPress `CascadeClassifier`/`CascadeValidator`
adapters, `WP_MCP_AI_Cascade_Executor` gates the legacy chat path, and the
Pro Jev classifier wires in via the proposal-045 routing signal); the new
base tools `run_assistant_eval` (trajectory judges + deterministic checks)
and `scan_assistant_security` (OWASP-informed config audit, masked secret
evidence); **hook profiles** (minimal/standard/strict, master switch + kill
list); the **session distiller** emits the canonical `wp_mcp_ai_memory_stored`
event (MemPalace/CCT/Graphify/recall hydrate); the Pro
`suggest_workflows_from_history` tool mines the harness trace store. The
**OOS parity gaps are closed** (PR #6913) — the destructive-ops gate no
longer 500s on the OOS path (canonical 428/429 envelopes via
`translate_gate_exception()`), the Output Guardrail + Citation Verifier run
at the final payload on all three chat surfaces, and
`bin/check-chat-parity.php` (35 → 38 features) has a `parity-check` CI job.
The **MCP Gateway now negotiates protocol versions** (PR #6914,
`2024-11-05` fallback — Zed and other strict clients connect). The **public
npm publish shipped** (PRs #6907/#6908): all 23 `packages/` are live at
0.1.0-alpha.3 (`nvoos-mcp-bridge` `latest` = alpha.3; nvoos-api/nvoos-sse-client
republished at alpha.4 with valid JS). Tool counts: ~352 base + ~1,313 Pro
(~1,665 total).

**v1.1.96 operational quick notes** (full detail in RELEASE-NOTES.md): the
**`@<vendor-scope>/nvoos-mcp-bridge` npx package** is now the canonical
zero-config path for Zed / Claude Desktop / Cursor / Codex (`npx -y
@<vendor-scope>/nvoos-mcp-bridge nvoos-mcp <url>`; `nvoos-mcp-ssh` for
SSH-only sites) — it supersedes the manual `bin/mcp-bridge*.js` spawns below
(the package syncs byte-identical from `bin/` via CI); the Fleet Operator
addon emits copy-paste Zed / VS Code / Claude Desktop config blocks
(`generate_zed_json()`/`generate_claude_json()`); the new **MCP Gateway
addon** (`addons/mcp-gateway/`, 0.1.0) exposes the whole fleet as one public
streamable-HTTP MCP endpoint (API-key auth + rotation, per-key rate limits,
`<site-slug>.<tool>` namespacing, fail-closed config); **plain front-end
requests no longer load the ~350-tool registry** (lazy defaults via
`wp_mcp_ai_is_plugin_runtime_context()`, ~32 MB/request saved — REST/admin/
AJAX/cron/CLI behave as before) and the OOS engine pre-warm is gated off
page views; the **bootstrap-integrity guard** + fail-soft loader make missing
files after a partial update degrade instead of fataling (one-time admin
notice, self-healing prune, Site Health `wp_mcp_ai_file_integrity`); the
media worker's runtime version strings report 3.4.0 again.

**v1.1.95 operational quick notes** (full detail in RELEASE-NOTES.md): the
four placeholder image tools now run real processing through the media worker
sidecar (**worker 3.4.0** — `/api/image/enhance`, `/api/image/upscale`,
`/api/image/edit` with the new Pro `WP_MCP_AI_Sharp_Image_Processing` /
`WP_MCP_AI_Provider_Image_Edit` traits); the nine-toolkit hardening wave
(PRs #6875–#6893 — shell gating behind `WP_MCP_AI_ALLOW_SHELL_TOOLS`,
`flatten_response_content()` at provider response boundaries, canonical
`WP_Error` envelopes, the media `year_month` traversal closed);
`list_mcp_tools` now labels previously-unlabelled Pro tools via the new
`get_tool_toolkit()` resolver + `wp_mcp_ai_tool_toolkit` filter; inter-step
SSE keepalive frames keep long agentic chat streams alive through proxies;
the Newsletter 9.4.6+ test-bootstrap fatal is fixed.

**v1.1.94 operational quick notes** (full detail in RELEASE-NOTES.md): the
ChatGPT plugin addon (`addons/chatgpt-plugin/`) + the base OAuth 2.1
resource-server contract (`/.well-known/oauth-protected-resource`,
`/.well-known/openai-apps-challenge`, 401 `WWW-Authenticate` on the MCP route,
per-tool `securitySchemes`, the `nvoos_get_profile` tool — +1 base); the
decision-scope guard bounds every Jev dispatch (domain + authority ceiling,
banned domains fail closed, `WPMCPAI.Decisions.ScopeDeclared` sniff fails CI on
undeclared dispatches); the toolkit MCP grant gate now actually runs outside
wp-admin and granted servers' tools flow into chat/`tools/list`; the OOS chat
path reaches tool-slug + hook parity (`?verbose_errors=1` for admins on masked
REST errors with a correlation `ref`; `get_site_health` WP 6.9 fatal fixed;
FlowHub MCP OAuth login rides the connection proxy).

**v1.1.93 operational quick notes** (full detail in RELEASE-NOTES.md): the
media worker doubles as the fleet status service (opt-in `STATUS_ENABLED=1`);
the plugin gains `get_fleet_status`/`get_site_uptime` + `GET
/mcp-ai/v1/status/sites` + `/status fleet`; `wp mcp-ai` grows `tool call`,
`security`, `model`, and nine Pro entity trees (all mutating subcommands
`manage_options`-gated, `docs/operations/wp-cli.md`); FlowHub MCP connections
surface in MCP Apps with proxy inheritance; Media Studio 0.6.1 fixes the
`/ai/generate` 500; the October catalog refresh (v2026.10.03) adds Z.AI and
refreshes defaults (`gemini-3.8-flash`, `gemini-3.8-live`, `gpt-realtime-2.1`).

---

## Plugin Internals Reference

### Bootstrap autoload & performance (v1.2.36+)

- `includes/bootstrap/loader.php` skips loader-guarded class-only requires via
  the Composer classmap (`wp_mcp_ai_class_exists_via_autoload()`); files with
  top-level functions/include-time side effects stay eager in
  `wp_mcp_ai_autoload_side_effect_files()`, enforced by
  `tests/test-loader-autoload-classmap.php` (update both together).
- Pro's `addons/pro/vendor/autoload.php` is lazy-loaded by a prepended
  `spl_autoload_register` shim (`wp_mcp_ai_pro_register_vendor_autoload_shim()`)
  instead of being required in `wp_mcp_ai_pro_init()`; forced before
  `wp_mcp_ai_pro_register_tools()`.
- Admin requests still eagerly register base+Pro tools (~+1,271 files / ~366 ms
  on a full-toolkit site); lazy tool registration is the next candidate.
- Function contract, prefix list, stale-classmap trap, profiling recipe and
  measurements: [reference/bootstrap-autoload-performance.md](reference/bootstrap-autoload-performance.md).

### ACP bridge (v1.2.36)

- `enable_acp_server` (Settings → Orchestration) mounts the ACP bridge under
  `/wp-json/mcp-ai/v1/acp` (unary JSON-RPC), `/acp/prompt` (SSE prompt turns),
  `/acp/permission` and reserved `/acp/tool-result` (404); `/acp/sse` is
  deprecated and answers 410. Requires PHP 8.2+ with `lib/core`; guest tokens
  are rejected, and a disabled feature answers 404.
- Clients connect through the local stdio adapter, not a hosted ACP endpoint:
  `npx -y @nvdigitalsolutions/nvoos-acp@0.1.0` (registry id `nv-oos`), with
  `--setup` / `--check`. Laravel parity lives at `/api/v1/acp*`.
- `acp_require_approval` prompts for policy-`ask` tool calls and fails closed on
  timeout (120 s), cancellation or disconnect. See `docs/features/acp-server.md`
  and `docs/developer/acp-bridge-contract.md`.

### v1.2.38 — Unsloth local AI, Docs Hub 0.13.0, add_logo placement engine

- **Unsloth local AI provider (Proposal 213, #9037)** — the 19th chat
  provider (local, runtime-discovered OpenAI-compatible server; required API
  key never echoed, `enable_tools: false`, default
  `http://localhost:8888/v1`, thinking mode `auto|on|off`, vision):
  `WP_MCP_AI_Unsloth_Client`, settings `enable_unsloth`,
  `unsloth_endpoint_url`, `unsloth_model`, `unsloth_api_key`,
  `unsloth_thinking_mode`; embedded backend order Unsloth → server-side
  llama.cpp → WebLLM; `Providers → Unsloth (Local)`.
- **Docs Hub 0.13.0 (Proposal 212, #9039)** — routing/SEO, `llms.txt` +
  Docs MCP + Markdown export, analytics/feedback, opt-in Ask AI, wp-admin
  docs editor (`nvoos_docs_edit`), opt-in GitHub PR authoring.
- **`graphic_editor_plus` `add_logo`** — 25-box placement grid, size ladder,
  `logo_role`, `logo_allowed_anchors`, `logo_avoid_boxes`.
- **Media Studio 1.0.2** (#9036) and **Vite/semver** advisory bumps (#9038).
- Counts: ~413 base + ~1,453 Pro (~1,866); chat providers 19 (Unsloth);
  addons 34 (Docs Hub 0.13.0, Media Studio 1.0.2); skills 100; catalog
  2026.12.07. Detail: `RELEASE-NOTES.md`.

### v1.2.37 — Robotics Training, Flowhub Order Ahead, durable ACP sessions

- **Pro toolkits:** Robotics Training (`enable_robotics_training_toolkit`,
  `enable_robot_companion`; 24 `robotics_*` tools) and Flowhub Order Ahead
  (`flowhub_orders`, `flowhub_order_status`, `flowhub_order_create`,
  `flowhub_customer_lookup`, `flowhub_customer_sync`; `wp mcp-ai flowhub`).
- **ACP sessions are durable:** `{prefix}mcp_ai_acp_sessions` (30-day TTL,
  stable `iss`/`sub` principals), transcript projection + hourly reconcile
  (`wp mcp-ai acp reconcile`), privacy export/erase; Laravel
  `nvoos_acp_sessions` + `DatabaseAcpSessionStore` + reconcile/prune commands;
  `nvoos-acp` 0.1.3 (bare commands, non-stdio skipped).
- **MCP Gateway 0.5.1** (`GATEWAY_OAUTH_USER_SITES`,
  `GATEWAY_OAUTH_PUBLIC_SITES`, tool titles, OAuth-first landing) and
  **Claude Gateway Plugin 0.1.4** (directory text-scan scrub).
- Counts: ~413 base + ~1,453 Pro (~1,866); addons 34; skills 100; catalog
  2026.12.07. Detail: `RELEASE-NOTES.md`.

### Key Classes

| Class | File | Purpose |
|-------|------|---------|
| `WP_MCP_AI_Tool_Registry` | `includes/class-wp-mcp-ai-tool-registry.php` | Singleton; `get_instance()->get_tools()` returns an **indexed array of tool objects** (slug via `$tool->get_slug()`), not a slug-keyed map |
| `WP_MCP_AI_Credentials` | `includes/class-wp-mcp-ai-credentials.php` | Token issue/validate/revoke (`issue_credential()`, `validate_token()`, `parse_token()`) |
| `WP_MCP_AI_Admin_Settings_Base` | `includes/admin/class-wp-mcp-ai-admin-settings-base.php` | Settings defaults, sensitive field list, `OPTION_NAME = 'wp_mcp_ai_settings'` |
| `WP_MCP_AI_Api_Key_Store` | `includes/security/class-wp-mcp-ai-api-key-store.php` | Encrypted API key storage (AES-256-GCM), transparent plaintext migration |
| `WP_MCP_AI_REST` | `includes/class-wp-mcp-ai-rest.php` | MCP endpoint permission checks, auth methods |

### Key Options

| Option | Content |
|--------|---------|
| `wp_mcp_ai_settings` | All settings including provider API keys, model choices, feature toggles |
| `wp_mcp_ai_credentials` | Credential index (maps `cred_XXXXX` → assistant ID) |
| `wp_mcp_ai_env_keys_checked` | Flag: env var auto-detection has run (prevents re-scan) |
| `wp_mcp_ai_activated_version` | Last activated plugin version (skip heavy re-activation work) |

### Key Post Types

| Post Type | Purpose |
|-----------|---------|
| `mcp_ai_assistant` | AI assistants (meta: `_wp_mcp_ai_tools`, `_wp_mcp_ai_credentials`) |
| `mcp_ai_profession` | Profession templates for creating assistants via admin UI |

### Key Post Meta

| Meta Key | Type | Purpose |
|----------|------|---------|
| `_wp_mcp_ai_tools` | `array` of strings | Tool slugs assigned to the assistant |
| `_wp_mcp_ai_credentials` | `array` of credential records | Issued tokens (hashed) with creation/expiry metadata |
| `_wp_mcp_ai_provider` | `string` | Provider slug (`openai`, `gemini`, `anthropic`, `deepseek`, `ollama`, …) |
| `_wp_mcp_ai_model` | `string` | Model identifier (`gpt-4o-mini`, `gemini-2.5-flash`, …) |
| `_wp_mcp_ai_system_prompt` | `string` | Assistant persona / system prompt |
| `_wp_mcp_ai_temperature` | `float` | Sampling temperature |
| `_wp_mcp_ai_classification` | `string` | Information label; defaults to `internal` |
| `mcp_ai_required_capability` | `string` | Capability gate for tool calls — **no `_wp_` prefix** (`manage_options`, `edit_posts`) |
| `_wp_mcp_ai_vector_store_id` | `string` | OpenAI vector store for RAG |
| `_wp_mcp_ai_memory_files` | `array` | Memory file attachment IDs |
| `_wp_mcp_ai_harness_profile` | `array` (JSON) | Agent-harness profile (memory summary etc.) |

### Toolkit Categories (12 Built-In)

`content_publishing`, `media_processing`, `data_analytics`,
`ecommerce_business`, `developer_technical`, `security_compliance`,
`research_discovery`, `geospatial_location`, `workflow_automation`,
`communication_outreach`, `integration_external`, `ai_model_management`

Additional Pro toolkits are addons under `addons/pro/`.

### Files Changed by Plugin Fix Plan (Aug 2026)

| File | Fix |
|------|-----|
| `docker-compose.yml` | WSL2 comment (relative paths already correct) |
| `includes/integrations/class-wp-mcp-ai-custom-tool-loader.php` | `wp_mkdir_p()` + `is_dir()` guards before writes |
| `includes/paper-store/class-wp-mcp-ai-paper-store-manager.php` | `mkdir()` → `wp_mkdir_p()`, guards before writes |
| `includes/bootstrap/activation.php` | `wp_mcp_ai_auto_detect_env_keys()` + activation hook |

### Integration contracts (updated Aug 2026)

Notable filter/API contract changes from the recent test-suite repair
clusters — relevant when writing integrations against these seams:

| Seam | Contract |
|------|----------|
| `wp_mcp_ai_vendor_package_paths` | Filter on the NPM vendor package-path map in `wp_mcp_ai_check_vendor_packages()`; lets integrations remap/inject package locations (PR #6097) |
| `wp_mcp_ai_chat_transcript_handler` | Now invoked with **7 args** (`$handler, $assistant_id, $messages, $options, $response, $request, $context`) by `WP_MCP_AI_Chat_Transcript_Recorder::resolve_handler()` |
| Chat message `content` shape | The REST validator stores message content as **segments**: `array( array( 'type' => 'text', 'text' => '…' ) )` — affects `/chat-transcripts` payloads and `extract_request_messages()` consumers |
| `WP_MCP_AI_Profession_CPT::sanitize_memory_files()` | Negative IDs now **clamp to 0 and are dropped** (previously `absint()` coerced e.g. `-999` → `999`) — PR #6105 |
| Graphify `on_plugins_loaded` | Admin classes (`NV_oOS_Graphify_Settings`, `NV_oOS_Graphify_Remote_Admin`) are now required defensively before `init()` when `is_admin()` — PR #6106 |

## Development & Test Suite

For the PHPUnit repair workflow — Docker test commands (WP 6.9 + 7.1),
CI log triage, the recurring root-cause patterns, and the cluster-by-cluster
PR conventions — see the dedicated skill
[`mcp-ai-wpoos-test-suite`](../mcp-ai-wpoos-test-suite/SKILL.md) and
`.context/testing.md` for test-writing patterns and the coverage policy.

---

## Troubleshooting

### Client sees fewer tools in `tools/list` after upgrading

**Symptom (v1.2.4+, PR #7007):** an agent client shows a shorter tool
catalog than before — or a single broken tool no longer hides the whole
catalog.

**Cause:** `WP_MCP_AI_Tool_Schema_Auditor` now normalizes every advertised
schema (root `type: object` injected when missing) and **skips-with-reason**
hazardous schemas — bracketed property names (`ids[]`), schemas over the
byte budget (`wp_mcp_ai_tools_list_schema_max_bytes`, default 20 KB), slugs
over 64 chars (`wp_mcp_ai_tools_list_max_slug_length`), root
`oneOf`/`anyOf` without a type. Skipped tools are logged with the reason.
Diagnose with the Site Health direct test (`wp_mcp_ai_tool_schema_auditor`)
or the debug-info field (15-min transient cache). `nvoos_get_profile` now
attaches `structuredContent` whenever its `outputSchema` is advertised, and
the registry fires `wp_mcp_ai_mcp_tools_list_changed` (once per request) so
clients with `listChanged` support can refresh instead of re-polling blindly.

### "invalid volume specification" on Docker start

**Cause:** Windows drive-letter path in a custom compose override
(`F:/GITHUB/...`).
**Fix:** Use WSL path (`/mnt/f/GITHUB/...`). The default `docker-compose.yml`
already uses relative paths (`.`), so this only affects custom setups.

### PHP warnings about file_put_contents / mkdir on startup

**Cause (v1.1.46 and earlier):** Plugin tried to write to `uploads/` subdirs
before they existed.
**Fix:** Upgrade to v1.1.47+ (Fix 2 applied). Quick workaround for older versions:
```bash
docker compose exec -T wordpress mkdir -p /var/www/html/wp-content/uploads/wp-mcp-ai-custom-tools
```

### tools/list returns []

**Cause:** Assistant has no tools assigned in `_wp_mcp_ai_tools` post meta.
**Fix:** Assign tools:
```php
update_post_meta( $assistant_id, '_wp_mcp_ai_tools', array( 'web_search', 'create_post', /* ... */ ) );
```

### tools/list or tools/call returns HTTP 403 (`wp_mcp_ai_assistant_scope_required`)

**Cause (v1.1.90+):** opt-in `mcp_require_assistant_scope` (Security → Access & Identity, default OFF) is on and the request resolves to no assistant (no explicit `assistant_id`, no token-bound assistant, no `default_assistant`).
**Fix:** pass `assistant_id`, bind the credential to an assistant, set `default_assistant`, or turn the toggle off.

### Site echoes any Origin back — CORS "Same Origin" not enforced

**Cause:** WordPress core `rest_send_cors_headers()` (hooked on `rest_pre_serve_request` at priority 10) reflects whatever `Origin` the client sent — plus `Access-Control-Allow-Credentials: true` — on **every** REST response, replacing the plugin's own header. The Security → Network "Same Origin" setting was therefore a silent no-op before v1.2.3 (verified live: a bogus origin was mirrored back on both plugin and core routes).
**Fix (v1.2.3+, PR #6986):** `WP_MCP_AI_CORS_Guard` overrides the reflection at priority 20 in `site` mode — exact-allowlisted origins (site origin + the `cors_allowed_origins` textarea, one origin per line + the `wp_mcp_ai_cors_allowed_origins` filter) are echoed with credentials; everything else gets the site's own origin + credentials off (browsers refuse to read the response). `star` mode is unchanged. Default enforcement scope is `/mcp-ai/v1` only — add `/mcp-ai-pro/v1` via the `wp_mcp_ai_cors_guard_route_prefixes` filter for Pro SPA surfaces. On pre-1.2.3 installs, an exact-allowlist mu-plugin replicating the override is in `docs/operations/deployment/nvoos-pro-spa-velocity-setup.md` §5. Diagnose with:
```bash
curl -s -D - -o /dev/null -H "Origin: https://bogus.example.com" \
  "https://SITE/wp-json/mcp-ai/v1/assistants" | grep -i access-control
```

### MCP App OAuth connect fails with "OAuth 2.0 discovery failed" (v1.1.91+)

**Cause:** the older client only probed the bare `/.well-known/oauth-authorization-server` URL, so path-scoped or RFC 9728-style OAuth servers looked unsupported even when they fully implement OAuth.
**Fix (v1.1.91+):** `discover_metadata()` walks the full chain — RFC 8414 metadata (+ §3.2 path insertion), RFC 9728 protected-resource metadata (every advertised `authorization_servers` entry), the 401 `WWW-Authenticate` probe, OIDC `.well-known/openid-configuration`, then the WordPress REST fallback. The metabox failure alert now shows every attempt (URL → HTTP status / transport error) and the real cURL/DNS/TLS error instead of the generic message — read the `attempts` + `hint` in the alert before assuming the server has no OAuth.

### Provider Connect buttons bounce to the wp-admin dashboard (OAuth redirects)

**Cause:** `wp_safe_redirect()` rejects off-site consent-page hosts missing from the `allowed_redirect_hosts` allowlist and silently falls back to `admin_url()` — the connect click lands on the dashboard instead of the provider's consent page.
**Fix (v1.1.91+):** LinkedIn (`www.linkedin.com`), QuickBooks (`appcenter.intuit.com`), Mailjet (`app.mailjet.com`), and Yahoo Sports (`api.login.yahoo.com`) are now allowlisted via per-provider filters deriving the host from the authorize-endpoint filter. When wiring a **new** OAuth flow, register its consent host the same way — the GitHub/Meta pattern in `includes/integrations/` is the template.

### OAuth connect fails with redirect_uri_mismatch / returns to the bare Remote Sites URL

**Cause:** `add_query_arg()` deliberately leaves array values **unencoded**, so every authorize URL built as `add_query_arg( $params, $authorize_endpoint )` sent the `redirect_uri` value with raw `&` characters. Providers parse everything after the first `&` inside the value as separate top-level parameters — the effective redirect URI becomes the bare `admin.php?page=wp-mcp-ai-remote-sites` and the `oauth_handler` is silently dropped. Sites only "worked" while the bare URI happened to be registered in the console; the callback then landed without `oauth_handler` and `handle_actions()` dropped the code.
**Diagnosis (verified live, <test-site-domain> 2026-10-26):** capture the 302 Location from the `oauth_handler=…_oauth_connect` click — the auth URL shows `redirect_uri=https://…/admin.php?page=wp-mcp-ai-remote-sites&oauth_handler=…` with a **raw** `&` inside the value. Google's error page (`authError` protobuf field 2) echoes the truncated redirect URI; deleting the bare URI from the console and retrying yields `redirect_uri_mismatch`.
**Fix (PR #7242, with the #7240 bare-URL fallback):** `rawurlencode()` the `redirect_uri` value (and space-delimited `scope`) in every authorize-URL builder — the Pro Remote Sites Gmail/Drive/Chat/Teams/Upwork/LinkedIn starts plus the Gmail direct-link button, the shared `WP_MCP_AI_Google_OAuth_Service::build_authorize_url()` (Calendar/Classroom), and the base OAuth manager's `build_google_oauth_url()` fallback (CG Pro + CG-AI platform mirrors byte-identical). `wp_sanitize_redirect()` preserves percent-encoding, so the encoded value reaches the provider intact. `handle_actions()` also gained a bare-URL return fallback that routes `state` + `code`/`error` to the matching callback when a live per-service OAuth state transient exists (all eight flows; Composio excluded — hosted `session_uri` flow) — defense in depth if a provider still returns to the bare URL. CSRF posture is unchanged. State transient keys: `wp_mcp_ai_{gmail|google_drive|google_chat|teams|upwork|linkedin}_oauth_state_<md5(state)>` plus the shared-service keys `wp_mcp_ai_google_calendar_remote_oauth_state_…` / `wp_mcp_ai_google_classroom_remote_oauth_state_…` (`WP_MCP_AI_Google_OAuth_Service::state_transient_key()`). Keep the `oauth_handler` URIs as the canonical console registrations.

### Vision requests fail with "Failed to download image from https://…" (OpenAI/DeepSeek)

**Cause:** pre-1.1.92 clients handed the raw image URL to the provider's servers to download — that fetch fails on hotlink-protected, CDN-fronted, staged, or freshly uploaded media, and the whole request errors (`execution failed: …[image[0]: Failed to download image…`).
**Fix (v1.1.92+):** the WordPress server fetches and inlines the image as a base64 data URL (`WP_MCP_AI_Image_Data_Url` — local attachments read straight off disk, remote URLs downloaded server-side), and the provider receives the bytes instead of a URL. Oversized JPEG/PNG images are downscaled to a 2048px vision-tile cap and opaque PNGs re-encoded as JPEG q82 before inlining (**Chat Client → Features → Inline Image Optimization**, default on — `wp_mcp_ai_image_inline_*` filters fine-tune it; originals are never modified). When inlining is impossible (oversized, non-image MIME, download failure) the original URL is kept as the fallback.

### Vision tools report "OpenAI API key is not configured" despite a configured key

**Cause (pre-1.1.92):** `generate_image_alt_text`/`generate_image_caption`/`analyze_comment_content` read the raw `wp_mcp_ai_settings` option, while the settings dashboard stores keys in the separate `wp_mcp_ai_credentials` option.
**Fix (v1.1.92+):** those tools resolve keys through the merged settings view plus the `WP_MCP_AI_Credential_Resolver` fallback (PR #6845).

### "No AI providers configured" / tools return errors

**Cause:** No API key for the provider, or the provider's enable flag is off.
**Fix:** Set environment variables before starting Docker (Fix 3 auto-detects
them), or set keys via WordPress admin → oOS → Providers tab.

Since the provider-defaults fix (PR #6255), fresh installs keep **all** cloud
providers disabled by default: after adding an API key, also check the
"Enable … Provider" checkbox on Settings → NV oOS → AI Providers (each
provider's subtab), or enter the key via the onboarding wizard, which
auto-enables the provider whose key you provide. Provider dropdowns elsewhere
in admin only list providers that are both **enabled** and **credentialed**
(`WP_MCP_AI_Model_Config::get_available_providers()`), so an enabled-but-keyless
or keyed-but-disabled provider is invisible in dropdowns.

### semantic_content_search returns "No OpenAI API key has been configured"

**Cause (pre-1.2.0):** the tool picked the embedding backend from the
assistant's chat provider and hard-failed on OpenAI. Since v1.2.0 embeddings
are resolved independently of the chat provider — configure **any** embedding
backend:

| Backend | Setting |
|---|---|
| OpenAI | `openai_api_key` |
| Gemini | `gemini_api_key` |
| Ollama (local) | `ollama_endpoint_url` |
| DigitalOcean | `digitalocean_api_key` |

Pin a specific backend with `embedding_provider` (`openai`, `gemini`,
`ollama`, or `digitalocean`). With no backend configured, the tool falls back
to keyword search (`fallback_mode: "keyword"`) instead of failing.

### Credential token invalid (401)

**Cause:** Token malformed, expired, or revoked.
**Check:** Token format must be `cred_XXXXX.SECRET`. Verify with:
```php
$parsed = WP_MCP_AI_Credentials::parse_token( $token );    // null = invalid format
$result = WP_MCP_AI_Credentials::validate_token( $token ); // WP_Error = invalid/expired
```

### web_search uses DuckDuckGo instead of Brave

**Cause:** `web_search_provider` not set to `brave` AND Brave API key not configured.
**Fix:** Ensure `brave_search_api_key` is set (via env var `BRAVE_API_KEY` or admin UI),
then set provider:
```php
$settings = get_option( 'wp_mcp_ai_settings', array() );
$settings['web_search_provider'] = 'brave';
update_option( 'wp_mcp_ai_settings', $settings );
```

### Env var API keys not detected after activation

**Cause:** Plugin was activated before Fix 3 was applied, or the flag
`wp_mcp_ai_env_keys_checked` is already set.
**Fix:** Reset the flag and re-trigger detection:
```php
delete_option( 'wp_mcp_ai_env_keys_checked' );
wp_mcp_ai_auto_detect_env_keys();
```
Or set keys manually via admin UI → oOS → Providers.

### Agent logs "unhandled errors in a TaskGroup (1 sub-exception)" / tools never load

**Cause:** the client is using the legacy SSE transport against `/mcp`, but
the server answers JSON (`SSEError: Expected response with content type
'text/event-stream', got 'application/json'`).
**Fix:** switch the client to Streamable HTTP, use the mcp-remote stdio
bridge (see Transports section), or upgrade the server to v1.1.55+ where
GET `/mcp` with an SSE-only Accept serves a real SSE handshake.

### Tool call responses never come back (agent hangs on tools)

**Cause (pre-v1.1.55):** tool errors are returned as HTTP 400/404/500 with a
JSON-RPC error body; SDKs like the one in mcp-remote **silently drop
non-2xx responses**, so the pending request never resolves. This includes
rate-limit hits and every tool `WP_Error`.
**Fix:** upgrade to v1.1.55+ (errors return HTTP 200 with the JSON-RPC
envelope), or reduce tool-call frequency to avoid the 60/min tool limit.

### Constant "429 ... Failed to open SSE stream: Too Many Requests" from mcp-remote

**Cause:** mcp-remote's GET SSE-stream retry loop consumes the general
`rate_limit_requests` bucket (per user/IP). Each retry counts.
**Fix:** raise `rate_limit_requests` (1000 for agent sites) and upgrade to
v1.1.55+ (GETs exempt from the quota, real SSE stream stops the retry loop).

### `remote_wp_connection` / `ezuite_erp` calls hang, then return 0 bytes

**Cause:** these network-dependent tools route through the async job queue;
`mcp_wait_for_async_tool()` could poll up to 6 minutes (120 polls × 3s),
longer than Cloudflare's ~100s cutoff (524) — the request dies mid-wait.
**Fix:** v1.1.55+ bounds the wait to ~45s (filter `wp_mcp_ai_async_max_polls`,
default 15) and kicks stuck jobs inline (`kick_inline_if_stale`) so hosts
with a dead WP-Cron loopback self-heal; timeouts now surface as visible
errors instead of resets.

### Google tools (Drive/Gmail/Calendar) report "not configured" or "ambiguous" despite a healthy Remote Sites connection

**Cause (pre-fix):** an omitted `connection_id` resolved only through the
base-plugin settings, so a Pro site that stores Google credentials solely
in a Remote Sites connection got `*_missing_credentials` — which assistants
read as "the connection is broken" and then disabled or removed.

**Behaviour now:** credential resolution order for Drive, Gmail and Google
Calendar is (1) explicit `connection_id`, (2) settings-based credentials,
(3) legacy `wp_mcp_ai_google_*` filters, (4) auto-fallback to the only
enabled Remote Sites connection of the right type with complete
credentials. Several enabled connections = a loud
`wp_mcp_ai_{drive,gmail,calendar}_ambiguous_connection` ("enabled and
healthy … will not guess") — pass `connection_id` explicitly.
Settings-based credentials keep priority, and restricted assistants only
auto-resolve among their allowed connections
(`wp_mcp_ai_*_no_allowed_connection`, 403). The admin Connections page
(Tools → Connections → Gmail/Drive/Calendar) mirrors this: a neutral
"No settings-based … credentials — using the Remote Sites connection"
state with the connection list and a "Manage in Remote Sites" link
replaces the misleading red "Credentials Required" block.

### Cloudflare blocks non-browser clients (error 1010) or 524 timeouts

**Cause:** Cloudflare WAF blocks default non-browser user agents (e.g.
Python `urllib`); long synchronous tool calls exceed the ~100s proxy cutoff.
**Fix:** use curl/browser-like user agents for probes, and prefer v1.1.55+
where long tools are bounded or delivered out-of-band (SSE message queue).

### Chat returns a full Cloudflare **520** error page (origin dropped, not 524)

**Distinct from 524.** 520 means Cloudflare could not parse a complete HTTP
response — the origin dropped the connection mid-stream (empty/malformed
body), not a timeout. The chat UI then renders Cloudflare's 520 HTML as the
"response". Symptoms verified on a Cloudways app (2026-10-15):
`/index.php?stream=true&limit=10` appears in `app_php` → `slow_pages` analytics
at 322–372 s, while the app-level PHP-FPM pool had a hidden hard cap.

**Root causes to check (in order):**

1. **App-level `php_admin_value[max_execution_time]` overrides the panel.**
   The Cloudways server `execution_limit` (e.g. 300) is *not* the effective
   value when the app's PHP-FPM pool file sets a lower
   `php_admin_value[max_execution_time]=120`. `php_admin_value` beats both the
   panel and any `ini_set()` from PHP/plugins, and is invisible from the
   Cloudways panel — read the pool file directly. Raise it to comfortably
   exceed the longest observed stream (600+).
2. **Varnish buffers the SSE stream.** On Cloudways Varnish is on by default
   for all apps. `pass` still frames the response and can break a long-lived
   SSE stream; the correct handling is **`pipe`** (raw TCP tunnel) in `vcl_recv`
   for any URL matching `stream=true`. Custom per-app VCL is not self-service
   in the Cloudways panel (typically a support ticket), so the pragmatic
   self-service fix is to disable Varnish on that one app — safe for dynamic
   WP/WooCommerce + chat, which Redis/Breeze serve better anyway.
3. **Proxy timeouts** (nginx `proxy_read_timeout`, often 60 s on Cloudways)
   can also cut the stream — covered by the `send_sse_keepalive()` fix (see
   the test-suite skill, pattern 64).

**Diagnostic shortcut:** Cloudways `analytics_app_php` (`slow_pages` +
`processes`) surfaces the streaming endpoint and a stuck PHP-FPM worker
(e.g. `pool <sys_user>-82`) holding CPU for 300+ s — that's the smoking gun.

### `wp mcp-ai provider list` / `wp mcp-ai chat` fatal (PHP 8, fixed in #6625)

Both commands fataled with a PHP 8 error on builds before the CLI fix:
`provider list` goes through `WP_MCP_AI_CLI_Base_Command::format_output()`,
which passed an inline array literal to `WP_CLI\Formatter`'s by-reference
constructor (a fatal on every command using the base class), and `chat`
constructed the language model router with zero arguments. **Fixed in #6625**
(merged to alpha-working; ships after v1.1.79). On older builds:

- Provider config status → NV oOS settings page; connectivity →
  `wp mcp-ai provider test <slug>`.
- Chat → the REST smoke test instead:
  `POST /wp-json/mcp-ai/v1/chat` with `assistant_id` + `messages`
  (see the provisioning recipe above).

### `wp mcp-ai assistant create --model=…` has no runtime effect

`assistant create|update --model` / `--system-prompt` write legacy
`mcp_ai_model` / `mcp_ai_system_prompt` meta keys, while the chat runtime
reads `_wp_mcp_ai_model` / `_wp_mcp_ai_system_prompt` — the flags are
currently cosmetic. Set the `_wp_mcp_ai_*` keys via `wp post meta update`
(or `wp eval` for the tools array) after creation. `assistant list|get`
read the legacy keys too, so treat their model column as unreliable.

---

## References

- Plugin repo: `https://github.com/<vendor-org>/mcp-ai-wpoos`
- WordPress admin (Docker): `http://localhost:8000/wp-admin` (admin / password)
- MCP endpoint: `http://localhost:8000/wp-json/mcp-ai/v1/mcp`
- Status endpoint (public): `http://localhost:8000/wp-json/mcp-ai/v1/status`
- Settings option: `wp_mcp_ai_settings`
- Activation logic: `includes/bootstrap/activation.php`
- Credentials: `includes/class-wp-mcp-ai-credentials.php`
- API key store: `includes/security/class-wp-mcp-ai-api-key-store.php`
- MCP controller (transports, SSE handshake): `includes/rest/class-wp-mcp-ai-rest-mcp-controller.php`
- Legacy SSE session store: `includes/rest/class-wp-mcp-ai-sse-session-store.php`
- JSON-RPC dispatch & error mapping: `includes/class-wp-mcp-ai-rest-mcp-methods.php`
- Rate limiters: `check_rate_limit()` / `check_tool_rate_limit()` in `includes/class-wp-mcp-ai-rest.php`
- Seeder safety (one-shot, locked, idempotent): `reference/seeder-safety.md`
- Seed data canon: `includes/knowledge-base/teams/`, `includes/professions/`, `includes/class-wp-mcp-ai-task-plan-seeder.php`
- Implementation plans: `docs/developer/implementation-plan-mcp-agent-compat.md`, `docs/developer/legacy-sse-transport-plan.md`

## CLI gotchas (verified on 1.2.31)

- **`wp mcp-ai schedule list|get|run` is gated behind the
  `enable_cron_orchestration` setting**, not the `toolkit list`. The cron event
  `wp_mcp_ai_pro_schedule_exec` can be armed and firing while the CLI still
  refuses with "The Cron-Based Task Orchestration toolkit is not enabled."
  Persist the setting (`wp mcp-ai settings set enable_cron_orchestration 1`) so
  the runtime, the CLI gate and the settings UI all read the same state.
- **There is no `schedule create` subcommand.** Create schedules through
  `WP_MCP_AI_Pro_Schedule_Manager::create_schedule()` via `wp eval-file`.
  `assistant_run` needs `assistant_config.assistant_id` and `.message`; a
  recurring cadence starts one full interval from creation.
- **`wp mcp-ai schedule run` prompts for confirmation** and hangs a
  non-interactive shell. Pass `--yes`, and run long agentic schedules under
  `nohup` with output redirected rather than holding an SSH session open.
- **`scp` is jailed to the home directory even when the SSH shell is not.**
  Upload to the home directory, then `cp` into `wp-content/` over SSH.
- **`wp mcp-ai chat --assistant=<id>` honours the assistant's provider and
  model from 1.2.32** (precedence: explicit flag, then assistant config, then
  router default). On older builds it used only the system prompt and fell
  through to `provider_priority_list`, while still *printing* the assistant's
  provider — so the reported model can be wrong. Re-verify the reported model
  against a provider-specific marker on older builds.
- **Assistant tool assignments are a PHP array**, not a JSON string. Writing a
  JSON string silently sanitises to an empty array, and the assistant then has
  no tools at all.
- **The subcommand is `wp mcp-ai tool call <slug> --args='{…}'`**; there is no
  `tool execute`. For scripts, skip JSON quoting entirely and call
  `WP_MCP_AI_Tool_Registry::get_instance()->execute_tool( $slug, $args, $context )`
  from `wp eval-file`. Note that `$tool->get_definition()` returns only
  name/description — the JSON schema lives in **`get_parameters_schema()`** — and
  the registry aliases slugs (`generate_gemini_image` resolves to the
  `_validated` variant).
- **Image tools treat `mime_type` and `aspect_ratio` as preferences, not
  contracts.** On 1.2.31 `generate_gemini_image` with `mime_type=image/png` and
  `aspect_ratio=3:4` returned a **JPEG at 896 × 1200** with no alpha channel.
  Plan a keying + upscale step for any print-bound asset; never assume the
  returned file is transparent, the requested size, or the requested format.

## Deploying a single patched file to the Complete distro

The `nvdigital-open-operator-system-oos-complete` build **rewrites the text
domain**: the repo says `'mcp-ai-wpoos'`, the shipped plugin says
`'nvdigital-open-operator-system-oos'`. Copying a repo file straight over the
live one silently reverts any live-only change to that file and reintroduces the
wrong domain.

Safe loop (verified against 1.2.31):

1. **Prove the live file matches your base** before patching:
   `git show <base>:path | md5sum` vs `ssh … md5sum <live path>`. If they differ,
   pull the live file down with `ssh … 'cat <live path>' > /tmp/live.php`
   (an `scp` *download* from a `wp-content/` path fails — the jail is
   home-relative) and `diff -u` it against the repo base. On 1.2.31 the only
   difference is usually the text domain.
2. **Build the live candidate**: `sed 's/mcp-ai-wpoos/nvdigital-open-operator-system-oos/g'`
   over your patched file.
3. **Diff the candidate against the live file.** The diff must contain *only*
   your intended change. Anything else means you are about to regress a shipped
   fix — stop and re-derive the patch.
4. **Back up, upload to the home directory, `cp` into place, then verify** with
   `php -l` on the live path and an `md5sum` match against the candidate.
5. Keep the fix on the **PR worktree**, not the shared main worktree. Compare
   `git rev-parse <main HEAD>:path` with `git rev-parse <pr HEAD>:path` first;
   when they match, `cp` the file into the worktree and `git checkout --` the
   shared tree so other agents do not inherit a stray uncommitted edit.

`scp` to an absolute `/home/<user>/…` destination can fail intermittently with
`stat remote: No such file or directory`; a **relative** destination
(`user@host:file.php`) succeeds. Confirm with `md5sum` on both ends rather than
trusting the exit status.

### `vectorize_image` fails with exit code 5 (MISSING_DEPENDENCY)

**Symptom:** every `vectorize_image` call fails with exit code 5 while the
rest of the plugin is healthy — typically on a fresh install, a fresh
worktree, or a freshly packaged ZIP.

**Cause:** `@neplex/vectorizer` is only a JS wrapper. The Rust `.node` ships
in a **per-platform optional npm package**
(`@neplex/vectorizer-linux-x64-gnu`, `-darwin-arm64`, `-win32-x64-msvc`, …).
Root `.npmrc` used to set `omit=optional`, so `npm ci` installed the wrapper
and silently skipped the binary; the postinstall chain ends in `|| true`, so
the package shipped broken.

**Diagnose:**

```bash
ls assets/js/vendor/neplex-vectorizer/vectorizer/*.node
node bin/verify-vectorizer.js
```

**Fix:**

```bash
npm ci --include=optional
npm run install:vectorizer && npm run install:vectorizer:fix
```

`.npmrc` must not set `omit=optional`, and `bin/build-plugin-zip.sh` gates
packaging on `npm run verify:vectorizer` (Step 1b) so a broken ZIP cannot
ship. `npm ci` installs strictly from the lockfile: if the
`@neplex/vectorizer-<platform>` entry is absent, `--include=optional` cannot
resurrect it — regenerate the lock with `npm install --package-lock-only`
first.

## Building an assistant fleet (verified pattern)

Assistant configuration lives in post meta on the `mcp_ai_assistant` post:

| Meta key | Type | Notes |
|---|---|---|
| `_wp_mcp_ai_system_prompt` | string | Role, output contract, failure rules |
| `_wp_mcp_ai_provider` | string | `gemini`, `deepseek`, `openai`, … |
| `_wp_mcp_ai_model` | string | Model id valid for that provider |
| `_wp_mcp_ai_temperature` | float | Absent means "let the router decide" |
| `_wp_mcp_ai_tools` | **array** | PHP array of slugs — never a JSON string |
| `_wp_mcp_ai_primary_roles` | array of int | Profession post IDs; feeds prompt construction |
| `mcp_ai_required_capability` | string | e.g. `edit_posts` |

Rules that prevent silent breakage:

- **Write `_wp_mcp_ai_tools` as an array.** A JSON string sanitises to an empty
  array, so the assistant ends up with no tools at all. The symptom is a capable
  model that can only talk.
- **Filter every tool slug against the live registry** before assigning it.
  Unregistered slugs are accepted silently and never appear at runtime. Read the
  registry as a numerically indexed array of objects and build a slug map.
- **Create idempotently.** Look the assistant up by title before inserting, and
  make the writer create-or-repair so a re-run cannot duplicate a fleet. This is
  the same failure class as runaway seeders.
- **Split providers by job, not by agent.** A cheap text model as the default for
  chat and tool calling, a multimodal model for image and vision work. Image
  tools call their provider API directly, so they keep working even when the
  chat provider belongs to another vendor.
- **Keep the fleet flat.** One orchestrator plus specialists, no recursive
  subagents. Exactly one assistant should hold publish and product-creation
  tools; everyone else is read-only or draft-only.
- **Put durable policy in OKF, not in prompts.** System prompts carry role,
  output contract and failure rules; mutable business rules live in a knowledge
  bundle the agent reads with `okf_search` and `okf_read_concept`.
- **Give agentic runs a budget** and state that an empty reply is a failure
  (see the toolkit-audit skill).

Prefer `wp mcp-ai assistant create --title=… --status=publish --provider=… --model=… --porcelain`
for the record, then set the meta above with `wp eval`. Read back and assert
`count( get_post_meta( $id, '_wp_mcp_ai_tools', true ) )` before trusting it.

## Configuration that actually takes effect

Several settings look applied but are not:

- **`wp_mcp_ai_settings` is the store, but defaults are merged at runtime.**
  The posture report and some CLI gates read the *stored* option, so a value that
  exists only as a default reads as "off" there while the feature is live.
  Persist intended values explicitly.
- **`provider_priority_list` decides who answers** when a call passes no
  provider. Setting `active_provider` alone does not change chat routing. Order
  it deliberately: cheapest capable provider first, fallback second.
- **Toolkits gate tools, not commands.** Enable with
  `wp mcp-ai toolkit enable <key> --user=1 --yes`. Without `--user` the CLI has
  no capability and every enable fails with
  "Required capability: manage_options". Expect the tool count to jump; record
  it before and after.
- **`enable_cron_orchestration` gates the schedule CLI** even when the cron
  event is armed (see the CLI gotchas section).
- **The settings dashboard can silently discard a subtabbed section's fields**
  when the POST carries no subtab: the section's sanitiser returns an empty
  array and every field in it is dropped. Verify any dashboard change with
  `wp mcp-ai settings get <key>`, and fall back to
  `wp mcp-ai settings set <key> <value>` — the CLI writes the same store.
- **OKF bundles** live under `uploads/mcp-ai-wpoos/knowledge/<bundle>`. Write
  with `WP_MCP_AI_OKF_Writer::write_concept( $id, $frontmatter, $body )`, then
  `regenerate_index()` and `validate_bundle()`. Trust tier is derived, not
  declared: any `verified[]` entry whose `by` starts with `human:` yields
  `human-reviewed`, otherwise `machine-confirmed`. Search excludes `draft`
  unless explicitly asked, so publish policy concepts with `status: stable`.

## Related skills

- **Public chat bubble:** `mcp-ai-wpoos-public-chat-bubble` — dedicated public
  assistant, guest-safe settings, light mode, brand gradients, Jobs/attachment
  removal, and the three guest 401s (slash commands, cron-status, chat-sessions).
  Use it when the bubble must be a simple, console-clean chat surface.
