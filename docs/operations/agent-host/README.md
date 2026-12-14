# Agent Host Operations

Runbooks for the machine that runs coding agents (T3 Code, Claude Code, Codex) and reaches NV oOS over a private network path.

## What's here

- **[coding-agent-mcp-tools.md](coding-agent-mcp-tools.md)** — give a coding agent a scoped, auditable set of NV oOS MCP tools: choose an assistant credential or an External Operator credential, configure Claude Code and Codex, and verify server-side filtering, read-only refusal, and audit attribution.

## Related

- [Proposal 207 — Tailscale remote agent access](../../project/proposals/207-tailscale-remote-agent-access-proposal.md) — the agent-host topology, Tailscale Serve, T3 managed policy, and threat model.
- [Proposal 207 research ledger](../../project/proposals/207-tailscale-remote-agent-access-research.md) — sources and evidence labels.
- [Fleet operations](../fleet/) — Hermes Fleet Operator setup and server settings baseline.
- [Security](../security/) — authentication, hardening, and prompt-injection controls.
- [Proposal 024 — Hermes Agent Fleet Operator](../../project/proposals/024-hermes-agent-fleet-operator-implementation-plan.md) — the External Operators implementation and its 2026-12-14 reconciliation.
