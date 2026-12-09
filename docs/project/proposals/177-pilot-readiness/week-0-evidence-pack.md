# Week 0 evidence pack

One block per decision. An ADR is accepted only when every artefact is attached
and the acceptance check passes. Never send a secret, a live token, or real PHI;
a redacted sample is the evidence.

---

## PD-1 — Pilot use cases

| Field | Detail |
|---|---|
| **Artefacts** | Two one-page use-case briefs; a four-week baseline table (time per instance, source); one sample input and expected output per flow |
| **Source** | Partner operations; ticketing or timesheets |
| **Acceptance** | Each flow has a frequency, a baseline source, a named owner, and a sample I/O; the pair scores at least 3.5/5 with no criterion at 1 |
| **Owner** | Product lead + partner executive sponsor |
| **Due** | Week 0, Day 2 |

## PD-2 — Identity and claim names

| Field | Detail |
|---|---|
| **Artefacts** | Issuer URL; JWKS endpoint; redacted decoded token; results of the five-case matrix; written confirmation of the IdP plan's ability to emit namespaced claims |
| **Source** | Partner IdP administrator; staging auth logs |
| **Acceptance** | `aud` equals the canonical MCP resource URI; `tenant_id` and `assistant_id` are namespaced; expired, wrong `iss`, wrong `aud`, missing tenant, and non-member all fail closed |
| **Owner** | Platform lead + security reviewer |
| **Due** | Week 0, Day 3 |

## PD-3 — Tenant model and column

| Field | Detail |
|---|---|
| **Artefacts** | DDL for the tenant column and indexes; schema classification row count vs table count; negative-test output through the request role; `EXPLAIN` for the representative query |
| **Source** | Partner DBA; staging database |
| **Acceptance** | `tenant_id` is `NOT NULL`; composite `(tenant_id, id)` index is used; cross-tenant read/write returns 404 and affects zero rows |
| **Owner** | Data/platform lead + client DBA |
| **Due** | Week 0, Day 4 |

## PD-4 — LangSmith read access

| Field | Detail |
|---|---|
| **Artefacts** | Key role and workspace (never the key); one successful dataset and run read; JSONL export SHA-256; dataset version tag; PII-scrub report; written revocation confirmation |
| **Source** | Partner data owner; LangSmith workspace |
| **Acceptance** | Key is `Workspace Viewer` or a custom read-only role; the export hash and tag are recorded; the scrub report shows no unredacted PII |
| **Owner** | Partner data owner + NV oOS eval lead |
| **Due** | Week 0, Day 5 |

## PD-5 — Local model and hardware manifest

| Field | Detail |
|---|---|
| **Artefacts** | Completed `run-manifest.example.json`; three 50-item smoke runs; model digest; p50/p95 latency |
| **Source** | Infrastructure; model host |
| **Acceptance** | Manifest pins revision, quantization, backend, decoding, and hardware; smoke variance ≤ 2 percentage points; zero paid calls |
| **Owner** | Infrastructure lead + eval lead |
| **Due** | Week 0, Day 5 |

## PD-6 — Retention and residency

| Field | Detail |
|---|---|
| **Artefacts** | Signed DPA/BAA or a dated signature commitment; retention configuration; deletion test output; residency confirmation; subprocessor list |
| **Source** | Legal/compliance; partner procurement |
| **Acceptance** | Audit retention meets the 6-year floor where PHI-adjacent, otherwise 2 years with a 6-month AI Act floor; raw traces 30 days; deletion within the agreed SLA |
| **Owner** | Legal/compliance lead + partner |
| **Due** | Week 0, Day 5 |

## PD-7 — Dataset label ownership

| Field | Detail |
|---|---|
| **Artefacts** | Rubric v1 with examples; double-label sample size; Cohen's κ or Krippendorff's α; adjudication log; written hours-per-week commitment; sealed holdout hash |
| **Source** | Partner domain lead; annotation queue |
| **Acceptance** | κ/α ≥ 0.667 on a 10–15% double-label (0.800 target); a named labeler with committed hours; the 20% holdout is sealed and hashed |
| **Owner** | Partner domain lead + NV oOS eval lead |
| **Due** | Week 0, Day 4 |

## PD-8 — Approval flow

| Field | Detail |
|---|---|
| **Artefacts** | Named approvers and hours; ticket schema including `compiled_statement_hash` and expiry; replay test output; dual-control test output; approve/deny audit entries; SQL-preview screenshot with the affected-row estimate |
| **Source** | Product; partner operations |
| **Acceptance** | A ticket cannot be replayed or retargeted; destructive operations need two approvers; timeout denies; every decision is audited |
| **Owner** | Product lead + partner operations lead |
| **Due** | Week 1, Day 3 |

## PD-9 — Go/no-go thresholds

| Field | Detail |
|---|---|
| **Artefacts** | Signed scorecard v1 (from `scorecard-template.md`); baseline run on the pinned dataset; power calculation and N |
| **Source** | Product; eval lead; partner executive |
| **Acceptance** | Signed **before** the baseline; dataset tag and hash recorded; four guardrails are binary; the decision rule names Go / Extend / No-go |
| **Owner** | Product lead + partner executive sponsor |
| **Due** | Week 0, Day 5 (decision in Week 8) |

## PD-10 — Pilot start gate

| Field | Detail |
|---|---|
| **Artefacts** | Signed Week-0 exit checklist; milestone calendar; start date recorded as an ADR |
| **Source** | Program lead |
| **Acceptance** | Every gate item is green, or a red item is documented with a re-plan date; the 8-week clock starts only then |
| **Owner** | Program lead |
| **Due** | At kickoff |

---

## What not to send

- Live API keys, client secrets, or refresh tokens.
- Unredacted token payloads containing personal data.
- Real PHI or customer records. Use a synthetic sample; label it as synthetic.
- Screenshots that include another tenant's data.
