# PD-1 — Pilot use cases

- **Status:** proposed
- **Date:** 2026-12-03
- **Decision-makers:** Product lead; partner executive sponsor
- **Consulted:** Partner domain lead; NV oOS eval lead
- **Informed:** Pilot squad
- **Scope:** pilot
- **Parent:** [177 — Decision checklist](../177-pilot-readiness-decision-checklist.md)

## Context and Problem Statement

The pilot needs two flows: one stable-client flow with an existing baseline, and one greenfield MVP. At least one must use the database/tool surface the pilot is hardening, or the pilot measures two unrelated systems.

## Decision Drivers

- A measurable baseline must exist before Week 1.
- Regulatory exposure should be low enough to avoid blocking on agreements.
- Both flows should exercise the same policy, DB, and eval surfaces.
- One named partner owner per flow.

## Considered Options

1. F&B email reporting + greenfield on the same surface.
2. Healthcare intake + greenfield (conditional on BAA/DPA and PHI-free traces).
3. Two greenfield flows.
4. One flow only (fallback).

## Decision Outcome

Chosen option (recommended): **F&B email reporting + one greenfield MVP sharing the same surface**, because it is structured, recurring, time-measurable, and carries a lower regulatory blast radius; healthcare intake moves to a second wave unless a signed agreement exists in Week 0.

> This is a stub. Replace `proposed` with `accepted` only after the evidence
> in "More Information" is attached and the confirmation below has passed.

### Consequences

- Good, because the baseline is cheap to measure and does not depend on PHI handling.
- Good, because reuse exercises the platform rather than a single script.
- Bad, because the partner may value healthcare more; the commercial story must explain the sequencing.

### Confirmation

A scoring sheet (seven criteria, 1–5) exists for every candidate; the chosen pair has no score of 1 and averages at least 3.5; the baseline source is named.

## Pros and Cons of the Options

### Option 1 — F&B + greenfield

- Good, because it satisfies baseline, reuse, and low exposure at once.
- Bad, because F&B may be lower value to the partner.

### Option 2 — Healthcare + greenfield

- Good, because it is often the highest-value flow.
- Bad, because it needs a signed agreement and a de-identification path before Week 1.

### Option 3 — Two greenfield flows

- Good, because it is easy to start.
- Bad, because there is no baseline, so go/no-go has no numerator.

### Option 4 — One flow

- Good, because it halves the evidence burden.
- Bad, because it cannot show generalisation.

## More Information

**Evidence to attach**

- Four-week baseline of time-per-instance, with source.
- Written confirmation of data access.
- Named partner owner and weekly hours.
- One sample input and expected output per flow (synthetic acceptable).

**Sources**

- [MIT NANDA, The GenAI Divide (2025)](https://mlq.ai/media/quarterly_decks/v0.1_State_of_AI_in_Business_2025_Report.pdf)
- [NIST AI RMF 1.0](https://www.nist.gov/itl/ai-risk-management-framework)
