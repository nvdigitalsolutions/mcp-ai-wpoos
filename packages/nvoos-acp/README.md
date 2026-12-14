# @nvdigitalsolutions/nvoos-acp

ACP v1 stdio adapter for NV oOS — drive an assistant on a **WordPress** or **Laravel** site from Zed, JetBrains and any [Agent Client Protocol](https://agentclientprotocol.com/) client.

- **Registry id:** `nv-oos`
- **Protocol:** ACP v1 (stable), stdio transport
- **Runtime:** Node.js ≥ 18, **zero runtime dependencies**
- **License:** MIT

The adapter is the generic, local half of the integration: the official ACP Registry lists *agent distributions* spawned locally over stdio, not hosted assistants. You configure your site URL, assistant and credential per user; the adapter calls a private, versioned HTTP bridge on your NV oOS site (WordPress plugin or Laravel runtime). See [`docs/developer/acp-bridge-contract.md`](../../docs/developer/acp-bridge-contract.md).

## Install

From an ACP client, point the agent command at npm:

```jsonc
// Zed settings.json (agent_servers)
{
  "agent_servers": {
    "nvoos": {
      "command": "npx",
      "args": ["-y", "@nvdigitalsolutions/nvoos-acp@0.1.3"]
    }
  }
}
```

Or install globally:

```sh
npm install -g @nvdigitalsolutions/nvoos-acp
nvoos-acp --version
```

Once the registry listing is live, selecting **NV oOS** in the ACP Registry uses the same pinned `npx` invocation (`registry/nv-oos/agent.json`).

## Connect a site

Pick one of three ways; all resolve the same profile (`~/.config/nvoos-acp/config.json`, mode `0600`).

### 1. Terminal setup (recommended)

```sh
npx -y @nvdigitalsolutions/nvoos-acp@0.1.3 --setup
```

Prompts for the site URL, the credential (hidden input), and an optional assistant id, validates against the host bridge (`initialize` must report `_meta.nvoos.bridgeVersion: 1`), and writes the profile. Non-interactive pipes are supported for provisioning.

This is also advertised by the adapter as the `nvoos-setup` terminal auth method when the client declares `clientCapabilities.auth.terminal: true`.

### 2. From the editor

When no valid profile exists, the adapter offers the `nvoos-connect` agent auth method. It opens a loopback-only page on `127.0.0.1` where you enter the site URL, credential, and optional assistant id. The form never echoes the credential back.

### 3. Environment variables (CI / heads)

```sh
export NVOOS_SITE_URL="https://example.com"
export NVOOS_TOKEN="cred_…"          # WordPress assistant credential or Laravel token
export NVOOS_ASSISTANT="123"         # optional assistant id
export NVOOS_BACKEND="wp"            # optional: wp | laravel (auto-detected otherwise)
```

Precedence: CLI flags → environment → profile. `--token` is accepted but warns because argv is visible in shell history and process listings.

### Credentials

- **WordPress:** an NV oOS assistant credential (`cred_…`). `enable_acp_server` must be enabled on the site.
- **Laravel:** a Sanctum or assistant bearer token with the estate/assistant scopes the bridge routes require.
- HTTPS is required everywhere except `http://localhost` / `http://127.0.0.1`; `--allow-insecure` is a development-only override for other plain-HTTP hosts.

## Verify

```sh
npx -y @nvdigitalsolutions/nvoos-acp@0.1.3 --check
```

Prints site, backend (`wp` / `laravel`), bridge version, and (when configured) the assistant id/name to **stderr**; exits non-zero on failure. `--check` creates a temporary session to resolve the assistant name and deletes it again.

## CLI reference

| Flag | Description |
|---|---|
| *(none)* | Run the ACP v1 agent over stdio (stdout carries only NDJSON JSON-RPC) |
| `--setup` | Terminal auth: cycle prompts, validate, save profile |
| `--check` | Connectivity/auth diagnostics on stderr |
| `--profile <name>` | Select a named profile (default `default`) |
| `--site <url>` | Override site URL |
| `--token <credential>` | Override credential (prefer `NVOOS_TOKEN` or `--setup`) |
| `--backend <wp\|laravel>` | Force the host bridge base path |
| `--assistant <id>` | Default assistant id for new sessions |
| `--config <path>` | Config file path |
| `--cwd <path>` | Default working directory for `session/new` |
| `--allow-insecure` | Allow `http://` for non-localhost hosts (dev only) |
| `--verbose` / `--debug` | Verbose diagnostics (stderr only) |
| `--version`, `--help` | Print version / usage |

### Environment variables

| Variable | Purpose |
|---|---|
| `NVOOS_SITE_URL` | Site root URL (`https://…`) |
| `NVOOS_TOKEN` | Bearer credential |
| `NVOOS_BACKEND` | `wp` or `laravel` (skips auto-detection) |
| `NVOOS_ASSISTANT` | Default assistant id |
| `NVOOS_PROFILE` | Profile name |
| `NVOOS_ACP_CONFIG` | Config file path override |
| `NVOOS_ACP_DEBUG` | Enable verbose stderr diagnostics |

## Configuration file

`~/.config/nvoos-acp/config.json` (directory `0700`, file `0600`; overridden by `NVOOS_ACP_CONFIG` or `--config`):

```json
{
  "version": 1,
  "default_profile": "default",
  "profiles": {
    "default": {
      "site_url": "https://example.com",
      "backend": "wp",
      "assistant_id": 0,
      "token": "cred_…",
      "cwd": "/"
    }
  }
}
```

- The file is written atomically (temp file + rename) with mode `0600`.
- On POSIX systems the adapter **refuses** to read a config file that is readable by group/others (`chmod 600 ~/.config/nvoos-acp/config.json`).
- `logout` removes the credential from the active profile without deleting the rest of the config.

## What the adapter supports

Advertised ACP v1 capabilities (truthful — unsupported features fail closed):

- `initialize`, `authenticate`, `logout`
- `session/new`, `session/load` (with replayed history as `session/update` notifications), `session/list`, `session/resume`, `session/close`, `session/delete`, `session/set_config_option`
- `session/prompt` over the host SSE stream; updates relayed as `session/update`
- `session/cancel` (notification or request) and `$/cancel_request`
- `session/request_permission` with options `allow_once`, `allow_always`, `reject_once`, `reject_always`; unknown option ids, unknown outcomes, client errors, disconnects and timeouts fail closed as denial
- Prompt content: `text`, embedded `resource`, `resource_link` (image/audio are rejected as not advertised)
- Client **stdio** MCP servers passed to `session/new` / `session/load` are launched and initialised locally by the adapter in parallel (MCP `initialize` handshake, then `notifications/initialized`); the host receives an empty `mcpServers` list. `command` may be an absolute path or a bare executable name resolved via PATH (Windows `.cmd`/`.bat` shims such as `npx` are invoked through `cmd.exe`). Non-stdio transports (`http`/`sse`/`acp`, or URL-based entries) are skipped (logged at debug level) because the adapter only launches stdio servers locally; relative paths and malformed entries are rejected with `-32602`, and a stdio server that fails to start is skipped with a warning on stderr so it cannot block the session. `env` values stay in the child environment and are never echoed. Bridging those MCP tools into remote assistant turns is a follow-up.

Not in v1: ACP v2 preview, Streamable HTTP transport, binaries.

For the full wire contract between adapter and host, see [`docs/developer/acp-bridge-contract.md`](../../docs/developer/acp-bridge-contract.md) and [`docs/features/acp-server.md`](../../docs/features/acp-server.md).

## Security notes

- stdout is reserved for JSON-RPC; every diagnostic goes to stderr.
- Credentials never appear on stdout, in stderr logs, error messages, `_meta`, or session history; token-shaped values are redacted defensively.
- Client MCP server `env` values are passed only to the spawned child process and never echoed in logs, errors, stdout, or session results.
- The loopback connect server binds `127.0.0.1:0` only and accepts a bounded request body.
- Permissions fail closed on any ambiguity.

## Conformance

- **ACP TCK v0.5.0 (protocol v1)**: `CONFORMANT` — 38/38 mandatory, 14/14 advertised-capability, 21/21 advisory, 4/4 informational requirements passed, 0 failures (run against the real `bin/nvoos-acp.js` backed by `test/tck-host.mjs`, with `--auth-method nvoos-connect --cancel-prompt hang`).
- **Registry build validation**: `SKIP_URL_VALIDATION=1 build_registry.py` accepted the staged `registry/nv-oos` entry (`Added agent: nv-oos v0.1.0`). The `verify_agents.py --auth-check` gate requires the package to be published to npm first.
- **Unit/integration**: `npm test` — 48 tests, 0 failures.

## Troubleshooting

| Symptom | Fix |
|---|---|
| `ACP is disabled on this host` / HTTP 404 with `acp_disabled` | Enable **Enable ACP Server** (`enable_acp_server`) on the NV oOS site. |
| `Authentication failed (HTTP 401/403)` | Re-run `--setup` or update `NVOOS_TOKEN`; confirm the credential belongs to an active assistant/user on that site. |
| `ACP bridge endpoint was not found (HTTP 404)` | Wrong base path or `enable_acp_server` is off. Let the adapter auto-detect (omit `NVOOS_BACKEND`) or set `--backend wp|laravel`. |
| `This host does not advertise the NV oOS ACP bridge v1` | Update the NV oOS plugin/runtime on the site; the adapter requires `_meta.nvoos.bridgeVersion: 1`. |
| `Unsupported ACP bridge version N` | Upgrade the adapter; it speaks bridge version 1. |
| `Config file … is readable by other users` | `chmod 600 ~/.config/nvoos-acp/config.json` (and `chmod 700` the directory). |
| `No NV oOS site is configured` / `No NV oOS credential is configured` | Run `--setup`, choose the `nvoos-connect` auth method, or set `NVOOS_SITE_URL` + `NVOOS_TOKEN`. |
| Loopback connect page never finishes | The flow times out after 5 minutes. Run `nvoos-acp --setup` in a terminal instead. |
| Need diagnostics | Re-run with `--verbose` (or `NVOOS_ACP_DEBUG=1`); logs go to stderr and are redacted. |

## Development

```sh
npm run build        # tsc → dist/
npm run typecheck
npm test             # builds, then runs node --test against a local mock host
npm run pack:dry-run # verify only dist/, bin/, README.md and LICENSE ship
```

Tests use Node's built-in test runner (`node --test`) with a zero-dependency mock host (`test/mock-host.mjs`) that implements both WordPress and Laravel bridge base paths, SSE prompt streaming, permission resolution, and failure modes.

Opt-in end-to-end checks run against live Docker hosts when explicit env vars are present (credentials are never committed):

```sh
NVOOS_ACP_E2E_WP_URL=http://localhost:8000 \
NVOOS_ACP_E2E_WP_TOKEN=cred_… \
NVOOS_ACP_E2E_WP_ASSISTANT=123 \
npm run test:e2e

NVOOS_ACP_E2E_LARAVEL_URL=http://localhost:8001 \
NVOOS_ACP_E2E_LARAVEL_TOKEN=… \
NVOOS_ACP_E2E_LARAVEL_ASSISTANT=123 \
npm run test:e2e
```

### Registry entry

The staged `agentclientprotocol/registry` manifest and 16×16 monochrome icon live in [`registry/nv-oos/`](./registry/nv-oos/). They are not submitted upstream yet; see [`registry/README.md`](./registry/README.md) for the submission gates.

## License

MIT. See [LICENSE](./LICENSE).
