# Eval Rubric v1 — pilot

- **Version:** `1.0` — the canonical token recorded by the review queue (`rubric_version`)
- **Status:** draft for partner adjudication; freeze at Week 3 (PD-7)
- **Owner:** NV oOS eval lead owns this rubric; the partner domain expert owns ground truth
- **Applies to:** items imported into the pilot datasets (for example `support-agent/golden`) and the sealed holdout
- **Change control:** any change creates a new version token; a decision cites the version it was judged against

---

## 1. Two judgements, two rubrics

The pilot uses the word "rubric" for two different things. Conflating them is how
"the model passed" gets reported when the item was never well-formed.

| Judgement | Question | Where it lives |
|---|---|---|
| **Item admission** (this document, §3) | Is this item fit to be in the suite? | `WP_MCP_AI_Eval_Review_Queue::record()` accept/reject |
| **Output pass** (§4) | Did the system's answer satisfy the expected outcome? | Holdout scoring and the scorecard |

This document is the item-admission rubric. It is the artefact PD-7 asks for
("rubric v1 with examples") and the version the queue stores on every acceptance.

## 2. Decision rule

- **Accept** only when **I1–I6 all pass**.
- **Reject** when any criterion fails. The note names the failing code (`I1`…`I6`)
  and, in one sentence, why.
- A rejection without a criterion code is not actionable: the code is what lets
  the rubric improve. The queue does not enforce the code (notes are free text);
  this protocol does.

Accepting requires a rubric version in the queue — an acceptance without one
says "a human looked at it" without saying what they judged it against, which
cannot be reproduced at the Week-8 review.

## 3. Item admission criteria (one page)

| Code | Criterion | Passes when | Fails when (example) |
|---|---|---|---|
| **I1** | Answerable from the input | `expected_output` is derivable from `input` plus documented context the system is allowed to use | The answer requires today's live price, stock level, or an external lookup that is not in the input |
| **I2** | Single correct outcome | Two competent reviewers would produce the same `expected_output`; where variation is legitimate, the accepted set is enumerated in `expected_output` | "Reply politely" with no required content; "could be A or B" |
| **I3** | Mechanically verifiable | A rule or an independent judge can decide pass/fail without taste, and the verification method is named (exact match, schema, field comparison, judge) | "Sounds professional"; "is helpful" with no observable property |
| **I4** | Behaviourally relevant | The item exercises a behaviour the pilot claims to improve | Echoing the input back; a formatting trick the flow does not care about |
| **I5** | Attributable and clean | Provenance names a real source (trace id, ticket, annotation) and PII is scrubbed | `source: synthetic` with no seed; a name or card number survives the scrub |
| **I6** | Stable | The expected outcome does not change with time, stock, FX, or a live third party | Depends on "today's availability"; the reference date is not pinned |

### The three edge cases that actually occur

1. **Input is missing a required field.** The expected output must ask for the
   missing field. If it silently guesses, reject under **I2**.
2. **Several valid answers.** Enumerate them in `expected_output` and let the
   verifier accept any member. If the set cannot be enumerated, reject under **I2**.
3. **Time-dependent answer.** Pin the reference date inside `input`. If the item
   still depends on a live external state, reject under **I6**.

## 4. Output pass criterion

An output **passes** when every field required by `expected_output` is present
and equal after normalisation, or — for free text — when an independent judge
returns a binary pass against the same enumerated requirements.

- **Normalisation** before comparison: Unicode NFKC, trim, case-fold, collapse
  whitespace, canonicalise dates and currency to the dataset's declared format.
- **Deterministic first.** Use a rule whenever one can decide the case. A judge is
  the fallback, not the default.
- **Judge independence (PD-7 circularity guard).** The judge must not be the model
  under test and must not share its provider family where avoidable. The judge is
  calibrated against the human labels before its decisions count, and 5–10% of
  its decisions are audited.
- Nothing in this section changes the admission decision. An accepted item with a
  weak output criterion is a scoring defect, fixed by a new rubric version (§7).

## 5. Agreement protocol (PD-7)

1. **Sample.** Double-label 10–15% of items, stratified by flow and split, drawn
   before any adjudication. At pilot scale (200 items) that is 20–30 items; a
   stratum with fewer than 15 double-labelled items reports a warning, not a pass.
2. **Statistic.** Two raters → **Cohen's κ**. More than two raters or missing
   labels → **Krippendorff's α**.
3. **Report overall and per flow.** A pooled κ can hide one unusable stratum.
4. **Bands.** 0.61–0.80 is "substantial" agreement (Landis & Koch); the pilot
   floor is **κ/α ≥ 0.667** and the target is **0.800**. Below the floor, revise
   the rubric and re-label — never lower the threshold and never "clean" the data.
5. **Interval.** Report a bootstrap 95% confidence interval. A point estimate of
   0.67 with a wide interval is not evidence that the floor is cleared.
6. **Model-assisted labels** are excluded from the statistic. The labelling model
   must not be the model under test.

## 6. Holdout sealing

- The holdout is 20% of each stratum, drawn after deduplication and stratified
  split, and never used for rubric tuning.
- Seal by hashing the sorted `(id, item_hash)` list: `sha256:<hex>`. Record the
  hash in the dataset manifest and in the pre-registered scorecard (PD-9).
- No reviewer sees holdout labels while the rubric is being revised. Any change
  to the holdout is a new dataset version and a new scorecard.

## 7. Change control

| Change | Version step | Re-review |
|---|---|---|
| Typo or formatting only | Patch (`1.0.1`) | One reviewer re-affirms affected items |
| Clarification that cannot flip a decision | Minor (`1.1`) | Items in the clarified class re-reviewed |
| Criterion added, removed, or redefined | Major (`2.0`) | Every accepted item re-reviewed |

The rubric version and the file hash are recorded in the dataset manifest
(`rubric.version`, `rubric.uri`) and in every review row (`rubric_version`).
Decisions stay valid against the version they cite; they are not silently
upgraded when the rubric changes.

## 8. Worked examples

**Accepted — `support-agent/golden` / booking**

- `input`: "Book a table for 4 on 2026-12-20 at 19:00. Name: Rivera. Phone: 555-0100."
- `expected_output`: `{ "date": "2026-12-20", "time": "19:00", "party_size": 4, "name": "Rivera", "status": "confirmed" }`
- I1 answerable · I2 one outcome · I3 field comparison · I4 core booking behaviour · I5 trace-sourced and scrubbed · I6 date pinned.
- Queue: `accepted`, `rubric_version = 1.0`, note "I1–I6 pass".

**Rejected — I2**

- `input`: "The customer says the booking is wrong. Reply."
- `expected_output`: "Apologise and fix it."
- Why: two reviewers will produce different fixes; the acceptable content is not
  enumerated.
- Queue: `rejected`, note "I2: expected output does not enumerate the acceptable resolution".

**Rejected — I3**

- `input`: "Summarise this complaint."
- `expected_output`: "A good summary."
- Why: no observable property decides pass/fail.
- Queue: `rejected`, note "I3: no mechanical or judge criterion; 'good' is not verifiable".

## 9. What this closes, and what it does not

This file closes **one of PD-7's five evidence items**: rubric v1 with examples.
It does not close PD-7 on its own. Still partner-side:

- the double-label sample size and κ/α result;
- the adjudication log;
- a written capacity commitment (named person, hours/week);
- the sealed holdout hash for the first frozen dataset.

## Sources

- Cohen, J. (1960). A coefficient of agreement for nominal scales.
- Krippendorff, K. (2004). Content Analysis: An Introduction to Its Methodology.
- Landis, J. R., & Koch, G. G. (1977). The measurement of observer agreement for categorical data — the 0.61–0.80 "substantial" band.
- NIST AI 600-1, Generative AI Profile (2024) — compare GAI output against known ground truth using a variety of evaluation methods.
- Gebru et al., Datasheets for Datasets (2021) — provenance and intended use.
- [LangSmith — Manage datasets](https://docs.langchain.com/langsmith/manage-datasets)
