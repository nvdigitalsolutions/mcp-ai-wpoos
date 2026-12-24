# NV oOS ShedCloud Client (`addons/shed-client`)

**Proposal 200 · Phase 1.** A thin MCP **client** for [ShedCloud](https://shedcloud.dev) that lets an NV oOS assistant deploy, share and query small client apps hosted on Shed (Cloud or self-hosted).

## What this is (and isn't)

- **Is:** a stdio→streamable-HTTP **shim** around Shed's MCP server (`npx shedcloud mcp`), plus the policy mirror that classifies its tools and gates writes.
- **Isn't:** a Shed server, a Shed SDK bundle, or a replacement for the storefront/console. Shed is an external service; **no Shed server code is vendored here** (server is AGPL-3.0; this addon is MIT and client-only).

## Why a shim

Shed's MCP server is **stdio-only** (`src/mcp.js`: newline-delimited JSON-RPC, protocol `2025-06-18`). The NV oOS gateway binds upstreams over HTTP (`NVOOS_SITE_<SLUG>_URL`, `src/utils/upstream.js`). This addon bridges the two: `src/shim.js` presents Shed as a normal streamable-HTTP upstream, holding one long-lived stdio child process.

## How it plugs into the gateway

Bind it as a site slug `shed` — no gateway code change:

```sh
NVOOS_SITE_SHED_URL=https://<shim-host>/mcp
NVOOS_SITE_SHED_TOKEN=<shared-secret>
# Gateway public key bound to the `shed` site:
GATEWAY_PUBLIC_KEYS=<key>=shed
```

Run the shim:

```sh
SHED_CLIENT_TOKEN=<shared-secret> node addons/shed-client/src/shim.js
# listens on :8473 at /mcp
```

Tools appear in the gateway as `shed_shed_deploy`, `shed_shed_share`, … (gateway prefix `shed_` + Shed's own `shed_` tool name).

## The write gate

Every write tool (deploy, share, add/update/remove entries, delete) requires the caller to pass `confirmed: true` — after owner consent. Without it the shim returns a JSON-RPC error and **never forwards** to Shed. `shed_delete` additionally requires `confirm == app` (Shed's own contract). The bridge-only `confirmed` flag is stripped before forwarding.

Classification lives in `src/shed-tools.js` (`SHED_TOOL_POLICY`); `diffTools()` is the drift gate — the upstream is `0.x` and its tool set may change between releases.

## Version pin

`SHED_VERSION` (`src/stdio-transport.js`, default `0.10.0`) pins the `shedcloud` CLI. Bump deliberately and re-run the drift gate. Override for a pilot with `SHED_CLIENT_VERSION`; override the launcher for tests with `SHED_CLIENT_BIN`.

## No credentials

Sign-in stays in `~/.shed/config.json` (or `SHED_TOKEN` for CI), owned by the Shed CLI. This addon never reads or forwards a Shed credential.

## Files

| Path | Role |
|---|---|
| `src/stdio-transport.js` | Spawn `npx shedcloud mcp`, multiplex JSON-RPC by id |
| `src/shed-tools.js` | Tool policy mirror + drift gate |
| `src/policy.js` | Write gate + `confirmed` stripping |
| `src/shim.js` | stdio→streamable-HTTP shim for the gateway |
| `src/index.js` | Public exports |
| `tests/` | Fake MCP server + 8 tests (no real CLI / sign-in) |

## Tests

```sh
cd addons/shed-client && node --test tests/*.test.js
```

Live spike (needs network; no sign-in, no deploy — proves the real
`npx shedcloud@0.10.0 mcp` initialize/tools-list/call contract and the drift
mirror, verified 2026-12-22: 12 tools, zero drift):

```sh
node addons/shed-client/scratch/spike-live.mjs
```

## Licence

MIT (this addon). It does not include, vendor or redistribute Shed's server (AGPL-3.0-only); Shed's SDK is MIT and its fonts SIL OFL 1.1.
