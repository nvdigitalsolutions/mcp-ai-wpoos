# Pilot decisions (Proposal 177)

This folder holds the eleven decision records defined in
[`177-pilot-readiness-decision-checklist.md`](../177-pilot-readiness-decision-checklist.md).

PD-2 and PD-3 are drafted in full, with a filled evidence checklist and a failure-mode
acceptance test, because they are the only two decisions that change code. The rest are
**stubs**: `status: proposed` until the evidence listed under "More Information" is
attached and the confirmation has passed. Silence past the due date applies the
recommendation as `accepted (default)`.

| Decision | Scope | Decision-makers |
|---|---|---|
| [PD-1 — Pilot use cases](177-PD-1-pilot-use-cases.md) | pilot | Product lead; partner executive sponsor |
| [PD-2 — Identity and claim names](177-PD-2-identity-and-claims.md) | platform | Platform lead; security reviewer |
| [PD-3 — Tenant model and column](177-PD-3-tenant-model.md) | platform | Data/platform lead; client DBA |
| [PD-4 — LangSmith read access](177-PD-4-langsmith-access.md) | pilot | Partner data owner; NV oOS eval lead |
| [PD-5 — Local model and hardware manifest](177-PD-5-local-model-manifest.md) | pilot | Infrastructure lead; NV oOS eval lead |
| [PD-6 — Retention and residency](177-PD-6-retention-and-residency.md) | platform | Legal/compliance lead; partner |
| [PD-7 — Dataset label ownership](177-PD-7-label-ownership.md) | pilot | Partner domain lead; NV oOS eval lead |
| [PD-8 — Approval flow ownership](177-PD-8-approval-flow.md) | pilot | Product lead; partner operations lead |
| [PD-9 — Go/no-go thresholds](177-PD-9-go-no-go-thresholds.md) | pilot | Product lead; partner executive sponsor |
| [PD-10 — Pilot start gate](177-PD-10-pilot-start-gate.md) | pilot | Program lead |
| [PD-11 — MongoDB read access](177-PD-11-mongodb-read-access.md) | pilot-adjacent | Data/platform lead; partner DBA |

## Recording a decision

Each record has **two gates**, so a decision is never blocked by code it unblocks:

1. **Decision evidence → `accepted`.** Attach the facts the partner must supply (key
   role, redacted claim sample, DDL, export hash, rubric, signed scorecard) to the
   "Decision evidence" table and tick each row.
2. Change `Status` to `accepted`, or `accepted (default)` if the due date passed
   without a decision.
3. **Confirmation evidence → `verified`.** When the blocked slices land, run the
   runtime tests named under "Confirmation evidence", tick them, and set
   `Verified: yes`. This never reopens the decision.
4. If the outcome changes later, write a new ADR and mark this one
   `superseded by ADR-…`; never edit history.

Format: [MADR 4.0](https://adr.github.io/madr/). Parent: Proposal 177.
