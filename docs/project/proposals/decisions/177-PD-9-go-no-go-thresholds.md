# PD-9 — Go/no-go thresholds

- **Status:** proposed
- **Date:** 2026-12-03
- **Decision-makers:** Product lead; partner executive sponsor
- **Consulted:** NV oOS eval lead; partner domain lead
- **Informed:** Pilot squad; partner leadership
- **Scope:** pilot
- **Parent:** [177 — Decision checklist](../177-pilot-readiness-decision-checklist.md)

## Context and Problem Statement

Without pre-registered thresholds, the Week-8 decision becomes a negotiation. Point estimates from small holdouts are noisy enough that week-over-week movement can be mistaken for progress.

## Decision Drivers

- Pre-registration before the baseline.
- Intervals, not point estimates.
- Paired comparison on the same items.
- Hard guardrails that cannot be averaged away.

## Considered Options

1. Pre-registered thresholds with confidence intervals and guardrails.
2. Point estimates only.
3. Qualitative judgement.

## Decision Outcome

Chosen option (recommended): **A pre-registered scorecard: 95% CI lower bound ≥ 80% and ≥ +15 points paired vs baseline, with zero critical violations, 100% audit completeness, latency and cost ceilings**, because it makes the decision reproducible and prevents goalpost movement.

> This is a stub. Replace `proposed` with `accepted` only after the evidence
> in "More Information" is attached and the confirmation below has passed.

### Consequences

- Good, because the result survives external scrutiny.
- Good, because guardrails stop a “successful” pilot that breached isolation.
- Bad, because a small holdout produces wide intervals; the power calculation must be done in Week 0.

### Confirmation

Scorecard v1 is signed and committed before the baseline, and the commit id is recorded as the pre-registration anchor alongside the dataset and manifest hashes; the power calculation and N are recorded; post-hoc analysis is logged as a deviation; the Week-8 decision minute names one of Go, Extend, or No-go.

## Pros and Cons of the Options

### Option 1 — Pre-registered with CIs

- Good, because it is defensible.
- Bad, because it requires statistical discipline.

### Option 2 — Point estimates

- Good, because it is simple.
- Bad, because noise reads as signal.

### Option 3 — Qualitative

- Good, because it is fast.
- Bad, because the pilot cannot end.

## More Information

**Evidence to attach**

- Signed scorecard v1.
- Baseline run on the pinned dataset version.
- Power calculation.
- Week-8 decision minute.

**Sources**

- [Miller, Adding Error Bars to Evals (2024)](https://arxiv.org/abs/2411.00640)
- [Anthropic — A statistical approach to model evaluations](https://www.anthropic.com/research/statistical-approach-to-model-evals)
- [LangSmith — Manage datasets](https://docs.langchain.com/langsmith/manage-datasets)
