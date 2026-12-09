# Proposal 177 — Pilot Readiness Pack

**Parent:** [`../177-pilot-readiness-gap-closure-proposal.md`](../177-pilot-readiness-gap-closure-proposal.md)
**Checklist:** [`../177-pilot-readiness-decision-checklist.md`](../177-pilot-readiness-decision-checklist.md)
**Plan:** [`../177-pilot-readiness-implementation-plan.md`](../177-pilot-readiness-implementation-plan.md)
**Status:** Ready for Week 0 (2026-12-03). Partner-dependent items are marked below.

---

## 1. What this pack is

The proposal, checklist, and plan are decision and delivery documents. This pack
is the **operational layer** that makes Week 0 closable: the evidence to collect,
the tracker to run, the templates to fill, and the tests to execute.

It does **not** make the pilot live. Three things still require the partner:
identity access, database access, and labelled data. The pack makes each of
those a single meeting with a binary acceptance check instead of an open-ended
conversation.

---

## 2. Readiness status

| Area | Status | What is ready | What is missing |
|---|---|---|---|
| **Decisions** | 🟡 Amber | Ten ADR stubs, each with recommendation, evidence list, and confirmation | Partner answers for PD-1…PD-9 |
| **Identity** | 🔴 Red | Claim map, namespaced claim spec, five-case negative matrix | Issuer URL, JWKS, test users, plan confirmation |
| **Database** | 🔴 Red | Column/index spec, classification rule, negative matrix | Read-only account, schema, DBA review |
| **Data** | 🟡 Amber | Dataset item schema, manifest, importer contract | LangSmith key/export and labeler capacity |
| **Policy** | 🟢 Green | Versioned policy profile example and evaluator contract | Code slices P1-1…P1-8 (Phase 1) |
| **Eval** | 🟢 Green | Item schema, dataset manifest, scorecard template | Live dataset and labels |
| **Audit** | 🟢 Green | Event envelope and chain-proof example | Storage endpoint and retention sign-off |
| **Compliance** | 🟡 Amber | Retention tiers, DPA/BAA checklist, pseudonymisation rule | Signed agreement and residency confirmation |
| **Delivery loop** | 🟢 Green | Loop rules, tracker, settle script, gate tiers | Team staffing for Phase 1 |

**Green** = an artefact in this pack closes it. **Amber** = we can prepare, the
partner must confirm. **Red** = blocked until the partner supplies access.

---

## 3. Contents

| File | Purpose | Ties to |
|---|---|---|
| [`week-0-evidence-pack.md`](./week-0-evidence-pack.md) | Per-decision artefact list, source, acceptance check, owner, due date | PD-1…PD-10 |
| [`pilot-tracker.csv`](./pilot-tracker.csv) | 37 slices with state, owner, dependency, estimate, gate | Plan §3 |
| [`scorecard-template.md`](./scorecard-template.md) | Pre-registration template with thresholds and signature block | PD-9, plan §4.2 |
| [`eval-item.schema.json`](./eval-item.schema.json) | Generic item envelope: input, expected output, split, provenance | E2-2 |
| [`eval-rubric-v1.md`](./eval-rubric-v1.md) | Item-admission rubric v1 with examples, agreement protocol, and change control | E2-5, PD-7 |
| [`dataset-manifest.example.json`](./dataset-manifest.example.json) | Version, tag, hash, split counts, rubric, labelling quality | E2-6 |
| [`run-manifest.example.json`](./run-manifest.example.json) | Hardware, runtime, model revision, decoding, repeats | PD-5, E2-8 |
| [`policy-profile.example.json`](./policy-profile.example.json) | The pilot policy profile, aligned with proposal Appendix A | P1-1 |
| [`audit-event.example.json`](./audit-event.example.json) | Audit envelope, aligned with proposal Appendix C | A4-1 |
| [`negative-test-matrix.md`](./negative-test-matrix.md) | Twelve fail-closed cases and their expected results | PD-2, PD-3, PD-8 |
| [`mongo/`](./mongo/) | PD-11 intake sheet, synthetic MongoDB fixture, and the M5 gate | PD-11, M5-1…M5-4 |

---

## 4. Week 0 sequence

| Day | Action | Output | Owner |
|---|---|---|---|
| 1 | Send the partner the evidence pack; book one 60-minute decision session | Meeting booked; owners named | Program lead |
| 2 | Close PD-1 (use cases + baseline source) | ADR accepted; baseline table | Product |
| 3 | Close PD-2 (issuer, claim names, test users) | ADR accepted; redacted token | Platform |
| 4 | Close PD-3 and PD-7 (tenant column; labeler capacity) | ADRs accepted; DDL + rubric | Data / partner |
| 5 | Close PD-4, PD-5, PD-6, PD-9 (access, manifest, retention, scorecard) | ADRs accepted; signed scorecard | Partner / legal / eval |
| 6–10 | Run the negative matrix against the staging surface; fix claim map only | 12/12 fail closed | Platform |
| 10 | Week-0 gate review | Signed checklist; 8-week clock starts or re-plan | Program lead |

If a red item is still red at the gate, do **not** start the clock. Run Phase 0
skeleton work on synthetic data and re-book the decision session.

---

## 5. Rules for this pack

- Every artefact is **evidence**, not narrative. A meeting note does not close a
  decision; a decoded token, DDL, export hash, or signed scorecard does.
- Never attach a secret. Record the key's **role and workspace**, never the key.
- The pack is pilot-scoped. A template that becomes a platform contract moves to
  the parent proposal in a later version.
- Keep the tracker honest. A slice is `done` only when its gate has passed three
  times over five minutes and the change is merged.
