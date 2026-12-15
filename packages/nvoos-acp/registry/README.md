# Registry staging — NV oOS (`nv-oos`)

This folder holds the **staged** `agentclientprotocol/registry` entry for the
NV oOS ACP adapter. It is intentionally kept inside the adapter package so the
manifest and icon are versioned alongside the code they describe.

**It has not been submitted upstream.** Submission is gated on:

1. `@nvdigitalsolutions/nvoos-acp@0.1.0` being published to npm with provenance.
2. `verify_agents.py --auth-check --agent nv-oos` passing in a registry checkout.
3. `build_registry.py` validation passing.

Local validation status (2026-12-14): `SKIP_URL_VALIDATION=1 build_registry.py`
accepted the entry (`Added agent: nv-oos v0.1.0`, 48 agents built).
`verify_agents.py --auth-check --agent nv-oos` cannot pass until the package is
published to npm (and on Windows the verifier also fails to spawn `npx` without
its `.cmd` shim, `FileNotFoundError`).

To submit, copy `nv-oos/` (this folder's `agent.json` and `icon.svg`) to
`nv-oos/` in a fork of `agentclientprotocol/registry` and open a pull request.

Notes:

- `distribution.npx.package` is pinned to the exact version (`@0.1.0`), never
  `@latest`; the registry's hourly job bumps it from npm after merge.
- `icon.svg` is 16×16 and uses only `fill="currentColor"` so it follows the
  client's theme.
- `license` is `MIT` (matching the repo's `packages/` default) and `license_url`
  points at `packages/nvoos-acp/LICENSE` on `alpha-working`; the registry build
  validates that URL returns HTTP 200 once the package is merged and published.
- The adapter reads per-user configuration from
  `~/.config/nvoos-acp/config.json` (0600) or `NVOOS_*` environment variables;
  nothing secret lives in `agent.json`.
