# Registry staging — NV oOS (`nv-oos`)

This folder holds the **staged** `agentclientprotocol/registry` entry for the
NV oOS ACP adapter. It is intentionally kept inside the adapter package so the
manifest and icon are versioned alongside the code they describe.

**Submitted upstream:** [agentclientprotocol/registry#876](https://github.com/agentclientprotocol/registry/pull/876)
("Add nv-oos agent", opened 2026-12-14) — **open, awaiting maintainer review**.
Until it merges, `nv-oos` is not yet in the ACP registry that Zed's external-agent
catalog reads. Submission gates:

1. ✅ `@nvdigitalsolutions/nvoos-acp@0.1.0` published to npm with provenance (now at 0.1.3).
2. ✅ `verify_agents.py --auth-check --agent nv-oos` passed in a Linux container (`Auth OK: nvoos-connect(agent)`).
3. ✅ `build_registry.py` validation passed (including URL validation).

Validation status: `build_registry.py --agents nv-oos` accepted the entry;
`verify_agents.py --auth-check --agent nv-oos` was run after the npm publish
(on Windows the verifier fails to spawn `npx` without its `.cmd` shim,
`FileNotFoundError` — use a Linux container/WSL).

The upstream PR carries this folder's `agent.json` and `icon.svg` as `nv-oos/`.

Notes:

- `distribution.npx.package` is pinned to the exact version (`@0.1.0`), never
  `@latest`; the registry's hourly job bumps it to the latest npm release
  (currently 0.1.3) after merge.
- `icon.svg` is 16×16 and uses only `fill="currentColor"` so it follows the
  client's theme.
- `license` is `MIT` (matching the repo's `packages/` default) and `license_url`
  points at `packages/nvoos-acp/LICENSE` on `alpha-working`; the registry build
  validates that URL returns HTTP 200 once the package is merged and published.
- The adapter reads per-user configuration from
  `~/.config/nvoos-acp/config.json` (0600) or `NVOOS_*` environment variables;
  nothing secret lives in `agent.json`.
