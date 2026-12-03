# PD-8 — Approval flow ownership

- **Status:** proposed
- **Date:** 2026-12-03
- **Decision-makers:** Product lead; partner operations lead
- **Consulted:** Security reviewer; NV oOS tool-registry owner
- **Informed:** Pilot squad
- **Scope:** pilot
- **Parent:** [177 — Decision checklist](../177-pilot-readiness-decision-checklist.md)

## Context and Problem Statement

`require_approval` needs a human path for database writes and gateway rules. Building a second approval system in the gateway would split the audit trail before the pilot has evidence the pattern is needed.

## Decision Drivers

- One system of record.
- Approvals bound to arguments, not tool names.
- Separation of duties for destructive operations.
- Every decision in the audit chain.

## Considered Options

1. WordPress approval screen with single-use tickets.
2. Gateway approval tokens now.
3. Email or chat approval.
4. Auto-approve low risk, deny high risk.

## Decision Outcome

Chosen option (recommended): **WordPress approval screen as the system of record, with single-use tickets bound to tool, arguments hash, subject, tenant, and expiry**, because it reuses an existing auditable surface, keeps one approval system, and matches the deny-only guard contract.

> This is a stub. Replace `proposed` with `accepted` only after the evidence
> in "More Information" is attached and the confirmation below has passed.

### Consequences

- Good, because request, approve, deny, expire, and execute share one audit trail.
- Good, because the SQL preview makes approval informed.
- Bad, because the WordPress screen becomes pilot-critical; its availability is now part of the SLO.

### Confirmation

A ticket cannot be replayed; a destructive operation requires two approvers; timeout denies; approve and deny both write audit entries.

## Pros and Cons of the Options

### Option 1 — WordPress screen + tickets

- Good, because it is one auditable system.
- Bad, because it couples the pilot to the WordPress admin surface.

### Option 2 — Gateway tokens

- Good, because it is closer to the long-term target.
- Bad, because it is extra build and a second system before any evidence.

### Option 3 — Email/chat

- Good, because it needs no build.
- Bad, because it is unbound and weakly auditable.

### Option 4 — Auto-approve low risk

- Good, because it reduces approval fatigue.
- Bad, because it must be tightly risk-tiered.

## More Information

**Evidence to attach**

- Named approvers and hours.
- Ticket schema with `compiled_statement_hash` and expiry.
- Replay test, dual-control test, audit entries.
- SQL preview screenshot with the affected-row estimate.

**Sources**

- [OWASP LLM06:2025 Excessive Agency](https://genai.owasp.org/llmrisk/llm062025-excessive-agency/)
- [NIST AI 600-1](https://nvlpubs.nist.gov/nistpubs/ai/NIST.AI.600-1.pdf)
- Parent proposal §177.5.1
