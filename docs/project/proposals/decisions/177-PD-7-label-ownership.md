# PD-7 — Dataset label ownership

- **Status:** proposed
- **Date:** 2026-12-03
- **Decision-makers:** Partner domain lead; NV oOS eval lead
- **Consulted:** Partner operations; security reviewer
- **Informed:** Pilot squad
- **Scope:** pilot
- **Parent:** [177 — Decision checklist](../177-pilot-readiness-decision-checklist.md)

## Context and Problem Statement

Labels are the ground truth the scorecard depends on. If the vendor owns them, the evaluation is not independent; if nobody measures agreement, label noise can exceed the effect being measured.

## Decision Drivers

- Domain truth stays with the domain owner.
- Vendor neutrality.
- Measurable label quality before go/no-go.
- Named capacity, because labelling is the bottleneck.

## Considered Options

1. Partner expert labels and adjudicates; NV oOS builds queue and rubric.
2. NV oOS labels.
3. Crowd labelling.
4. Model-assisted labels with human spot checks.

## Decision Outcome

Chosen option (recommended): **Partner expert as labeler of record and adjudicator; NV oOS owns queue, rubric, and QA**, because it keeps ground truth independent while giving the pilot a measured quality gate (κ/α ≥ 0.667, target 0.800, on a 10–15% double-label). If model-assisted labels are used for volume, the agreement statistic is computed on human labels only and the labelling model must not be the model under test.

> This is a stub. Replace `proposed` with `accepted` only after the evidence
> in "More Information" is attached and the confirmation below has passed.

### Consequences

- Good, because the scorecard is defensible to both parties.
- Good, because rubric drift is caught before it contaminates the holdout.
- Bad, because partner time is the critical path; the capacity commitment must be real.

### Confirmation

Double-labeling 10–15% yields Cohen’s κ (or Krippendorff’s α) ≥ 0.667, with 0.800 as the target; adjudication reasons are recorded; the 20% holdout is sealed and hashed.

## Pros and Cons of the Options

### Option 1 — Partner labels + NV oOS QA

- Good, because domain truth and vendor neutrality are preserved.
- Bad, because it depends on partner availability.

### Option 2 — NV oOS labels

- Good, because it is fast.
- Bad, because domain knowledge and independence are compromised.

### Option 3 — Crowd

- Good, because it scales.
- Bad, because QA cost exceeds benefit at pilot scale.

### Option 4 — Model-assisted

- Good, because it handles volume.
- Bad, because it needs the same κ gate and risks circularity.

## More Information

**Evidence to attach**

- Rubric v1 with examples.
- Double-label sample size and κ/α.
- Adjudication log.
- Written capacity commitment.
- Holdout hash.

**Sources**

- Inter-annotator agreement practice (Cohen 1960; Krippendorff)
- [LangSmith — Manage datasets](https://docs.langchain.com/langsmith/manage-datasets)
