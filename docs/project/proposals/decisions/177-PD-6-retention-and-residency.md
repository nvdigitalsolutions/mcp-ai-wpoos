# PD-6 — Retention and residency

- **Status:** proposed
- **Date:** 2026-12-03
- **Decision-makers:** Legal/compliance lead; partner
- **Consulted:** Security reviewer; client DBA
- **Informed:** Pilot squad
- **Scope:** platform
- **Parent:** [177 — Decision checklist](../177-pilot-readiness-decision-checklist.md)

## Context and Problem Statement

Audit and dataset storage need retention periods and a residency rule before any data moves. HIPAA sets a six-year documentation floor; the EU AI Act sets a six-month log floor for high-risk systems from 2027/2028.

## Decision Drivers

- Meet the strictest applicable floor without over-retaining.
- Keep raw traces short-lived.
- Client-controlled residency and a subprocessor list.
- A tested deletion path.

## Considered Options

1. Tiered retention in the client cloud/region.
2. Single long retention for everything.
3. Short retention only.

## Decision Outcome

Chosen option (recommended): **Tiered retention: audit 6 years (PHI-adjacent) or 2 years, raw traces 30 days, datasets 12 months, runs 24 months**, because it satisfies the HIPAA and AI Act floors while applying data minimisation to raw prompts and completions.

> This is a stub. Replace `proposed` with `accepted` only after the evidence
> in "More Information" is attached and the confirmation below has passed.

### Consequences

- Good, because the audit evidence survives the pilot and the review.
- Good, because raw-content exposure is bounded.
- Bad, because tiering needs configuration discipline and a deletion test.

### Confirmation

Retention values are configured and visible; a deletion test removes a test dataset within the SLA; residency and subprocessors are recorded.

## Pros and Cons of the Options

### Option 1 — Tiered retention

- Good, because it matches each data class to its floor.
- Bad, because it is more configuration than a single number.

### Option 2 — One long period

- Good, because it is simple.
- Bad, because it inflates cost and breach scope.

### Option 3 — Short only

- Good, because minimisation is strong.
- Bad, because it destroys the audit evidence the pilot needs.

## More Information

**Evidence to attach**

- DPA/BAA signed or a dated signature commitment.
- Retention configuration.
- Deletion test output.
- Residency confirmation and subprocessor list.

**Sources**

- [HIPAA 45 CFR §164.316(b)(2)(i)](https://www.ecfr.gov/current/title-45/subtitle-A/subchapter-C/part-164/subpart-C/section-164.316)
- [EU AI Act, Article 19](https://artificialintelligenceact.eu/article/19/)
- [OWASP Multi-Tenant Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html)
