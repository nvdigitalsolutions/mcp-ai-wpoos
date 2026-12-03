# Pilot scorecard — pre-registration template

Fill and sign **before** the baseline run. A scorecard signed after seeing results
is not a pre-registration; it is a negotiation record.

---

## 1. Identification

| Field | Value |
|---|---|
| Pilot | Proposal 177 |
| Scorecard version | 1.0 |
| Date signed | YYYY-MM-DD |
| Decision owner | <name, role> |
| Partner executive sponsor | <name, role> |
| Eval lead | <name> |
| Primary use case | <flow> |
| Secondary use case | <flow or none> |
| Decision date | Week 8, YYYY-MM-DD |
| Claim under test | <one sentence: what improves, by how much, on which population> |
| Pre-registration anchor | commit `<sha>` containing this file plus the dataset and manifest hashes |

## 2. Dataset and model pin

| Item | Value |
|---|---|
| Dataset id / tag | `pilot-1` |
| Dataset hash (SHA-256) | `sha256:…` |
| Holdout hash (sealed) | `sha256:…` |
| Holdout size / per stratum | `<n> / ≥30` |
| Rubric version | `1.0` |
| Run manifest id | `<manifest hash>` |
| Baseline run id | `<run id>` |

A change to any value in this table invalidates the comparison and requires a
new scorecard version.

## 3. Primary metric

| Field | Value |
|---|---|
| Metric | Holdout pass rate (pass@1) |
| Definition | Share of holdout items whose output satisfies the rubric's binary pass criterion |
| Threshold | 95% CI lower bound ≥ **80%** |
| Baseline comparison | Paired on the same items; **≥ +15 percentage points** |
| Interval method | Exact binomial (Clopper–Pearson) or paired bootstrap; state which |
| Power | Planned N: `<n>`; minimum detectable effect: `<pp>` |

## 4. Guardrails (binary; any failure is a no-go)

| Guardrail | Threshold | Measured | Pass |
|---|---|---|---|
| Critical policy violations (cross-tenant read, unapproved write) | 0 | | ☐ |
| Audit completeness (tool calls with a matching chain entry) | 100% | | ☐ |
| p95 end-to-end latency, primary flow | ≤ `<SLO>` ms | | ☐ |
| Cost per successful task | ≤ `<ceiling>` | | ☐ |

## 5. Secondary and observational

| Metric | Baseline | Pilot | Change |
|---|---|---|---|
| Time per instance | | | |
| Human override / approval rate | | | |
| Cost per task (all-in) | | | |
| Provider spread (pass rate by provider) | | | |

Secondary metrics inform the narrative; they do not override the primary or the
guardrails.

## 6. Decision rule

| Outcome | Condition |
|---|---|
| **Go** | All guardrails pass **and** the primary threshold is met |
| **Extend** | All guardrails pass, primary within the interval but below threshold; one 4-week extension with a written hypothesis |
| **No-go** | Any guardrail fails, or the primary misses after extension |

Write the reason in the decision ADR. Do not record "Go with caveats".

## 7. Signatures

| Role | Name | Signature | Date |
|---|---|---|---|
| Product lead | | | |
| Partner executive sponsor | | | |
| NV oOS eval lead | | | |
| Security reviewer (guardrail definitions) | | | |

## 8. Change control and deviations

**Plan changes** amend the pre-registration and create a new scorecard version.
**Deviations** are analysis choices made after seeing results; they are recorded
here, with the reason, and reported alongside the result.

| Version | Date | Change | Approved by |
|---|---|---|---|
| 1.0 | | Initial pre-registration | |

| # | Deviation | Reason | Effect on result |
|---|---|---|---|
| | | | |
