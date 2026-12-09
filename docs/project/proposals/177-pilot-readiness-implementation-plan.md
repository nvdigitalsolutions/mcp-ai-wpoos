# Proposal 177 — Implementation Plan

**Parent:** [`177-pilot-readiness-gap-closure-proposal.md`](./177-pilot-readiness-gap-closure-proposal.md)
**Companion:** [`177-pilot-readiness-decision-checklist.md`](./177-pilot-readiness-decision-checklist.md) · [`decisions/`](./decisions/README.md)
**Readiness pack:** [`177-pilot-readiness/`](./177-pilot-readiness/README.md) — Week-0 evidence, tracker, scorecard, schemas
**Status:** **Proposed** (2026-12-03; loop revision 2026-12-03). Plan-only; no production rollout is implied.
**Delivery model:** three nested loops — slice, phase, pilot — executed one mergeable slice at a time behind a five-minute green settle.
**Estimate:** 58–88 dev-days · 8 weeks · 2–3 engineers plus one domain expert.
**Standards basis:** DORA's five delivery metrics, OWASP ASVS 5.0, Google's flaky-test practice, Argo Rollouts analysis semantics, Google SRE error-budget policy, and agile stage-gate hybrids. Sources in §12.

---

## 1. The delivery loop

This plan runs three nested loops. The **slice loop** is the unit of change; the
**phase loop** is the unit of commitment; the **pilot loop** is the unit of
evidence. A decision that cannot be reversed inside the slice loop is escalated
to the phase loop; a guardrail breach in the pilot loop freezes feature work and
re-enters the slice loop as a fix.

```mermaid
flowchart TB
    subgraph Slice["Slice loop: hours to days"]
      A[Ready] --> B[Build]
      B --> C[Run gates]
      C -->|red| D[Fix root cause]
      D --> C
      C -->|green| E[Settle: 3 passes over 5 min]
      E -->|failure| D
      E -->|clean| F[Squash merge]
      F --> G[Done]
    end
    subgraph Phase["Phase loop: 1 to 2 weeks"]
      G --> H[Phase exit gate]
      H -->|claim not met| A
      H -->|claim met| I[Retro and re-plan]
    end
    subgraph Pilot["Pilot loop: weekly"]
      I --> J[Scorecard snapshot]
      J -->|guardrail breach| K[Freeze features]
      K --> D
      J -->|no breach| L[Continue]
      L --> A
    end
```

### 1.1 Loop rules

| Rule | Detail |
|---|---|
| **WIP limit** | One slice in flight per workstream; at most three across the pilot. Cycle time is `WIP / throughput` (Little's Law), so a fourth in-flight slice makes every slice slower, not faster. |
| **Batch size** | ≤ 3 dev-days. DORA's guidance is to make each change as small as possible: smaller changes are easier to rationalise, review, and recover from, and they improve both throughput and stability. |
| **Definition of green** | Every gate the slice touches passes on the exact commit being merged, with the command's real exit code captured (never through a pipe). |
| **Settle** | After the last change, three consecutive green runs spanning at least five minutes. This mirrors `consecutiveSuccessLimit: 3` in a canary analysis and Google's three-in-a-row flaky threshold. |
| **Failure limit** | Zero. Any failure resets the settle, even if the same command passed a minute earlier. "Rerun until green" is not a merge strategy. |
| **Inconclusive is not a pass** | If a gate cannot evaluate (infrastructure down, metric missing), it is *inconclusive*: pause and escalate. A canary analysis pauses on inconclusive, and so does this loop. |
| **Fix, don't advance** | A red gate stops the loop. Fix the root cause, then restart the settle. Do not queue the next slice against a broken base. |
| **Merge is a squash** | One commit per slice into `alpha-working`, with the validation actually run in the PR body. |
| **No auto-merge** | The owner merges, or an explicit written authorisation covers the run. Auto-merge fires before checks finish and has left `alpha-working` red. |
| **Freeze a mergeable branch** | Once the PR is mergeable, stop pushing to it. New work goes on a fresh branch; a squash merge captures the branch state at merge time. |
| **Moving on** | After merge, the next slice starts from the updated base. A merged slice is revisited only for a regression, with a new slice ID. |
| **Blocked policy** | Blocked > 4 h: mark it and ask. > 1 business day: escalate to the program lead. > 3 days: descope, split, or swap the slice. The loop never idles on an unowned blocker. |

### 1.2 Why a loop, and why these limits

DORA's research finds that speed and stability are **not** a trade-off: teams
that work in small batches do better on both throughput and instability. Its
five metrics are change lead time, deployment frequency, failed-deployment
recovery time, change fail rate, and deployment rework rate. The first three
measure throughput; the last two measure instability. The loop uses them as
review signals, not targets — DORA explicitly warns that setting a metric as a
goal invites gaming (Goodhart's law).

Little's Law gives the WIP limit its arithmetic: average cycle time equals work
in progress divided by throughput. With one slice per workstream, the queue
cannot grow faster than the team can finish.

Phases still exist, but as an **agile stage-gate hybrid**: the gates sit at
phase boundaries and ask for testable claims, while the work inside a phase runs
in the loop. A gate that says "validate the policy plane" is not a gate; a gate
that says "a cross-tenant read through the request role returns 404" is.

### 1.3 Loop telemetry

Review weekly; act on a trigger, do not chase a number.

| Metric | Definition | Review trigger | First response |
|---|---|---|---|
| Change lead time | First commit → merged | > 3 days for two slices | Split the slice; check review latency |
| Deployment frequency | Merges per week | < 3 | Find the constraint; do not raise WIP |
| Failed-deployment recovery time | Revert or fix → green base | > 1 business day | Swarm the fix; freeze dependent slices |
| Change fail rate | Slices needing a revert or hotfix ÷ merges | > 15% | Tighten the gate that should have caught it |
| Deployment rework rate | Unplanned fixes ÷ merges | > 10% | Root-cause the rework; add a regression test |
| First-pass gate rate | Slices green on the first settle | < 70% | Inspect the top failing gate, not the team |
| Flake rate | Failing runs that pass on the same code | > 2% | Quarantine per §1.4 |
| Blocked age | Time a slice sits blocked | > 1 business day | Escalate per §1.1 |

Keep throughput and instability metrics together. A team that improves lead time
while the change fail rate rises has moved the cost, not removed it. Never
compare one pilot's numbers with another team's; DORA's metrics are per
application or service.

### 1.4 Flaky tests and quarantine

Google's published experience is the cautionary baseline: about **1.5% of test
runs** are flaky, roughly **16% of tests** show some flakiness, and **84% of
pass→fail transitions** involve a flaky test. The practical consequences are
that a single red run proves little and a rerun proves less.

Policy:

- **Any failure resets the settle.** Triage it before rerunning.
- **Classify.** A test that passes and fails on the same code is flaky, not
  broken. Record the run IDs.
- **Quarantine with an owner.** Tag the test, file an issue, assign an owner,
  and set a **five-business-day** fix SLA. Excluding a test without an issue is
  how a real race condition disappears from the suite.
- **Keep a report-only run.** Quarantined tests still run nightly and report;
  they do not gate merges. Google notes that quarantine can mask real bugs, so
  the nightly signal is the counterweight.
- **Dry-run new gates.** A new check runs in report-only mode for one week
  before it can block a merge (the `dryRun` idea from progressive delivery).
- **Never "rerun until green".** That converts a signal into noise and is the
  behaviour the three-run settle exists to prevent.

### 1.5 Blocked and inconclusive states

A slice has exactly one state: `ready`, `building`, `gating`, `settling`,
`mergeable`, `done`, `blocked`, or `inconclusive`.

- **Blocked** means an external dependency is missing. The owner is named, the
  unblock action is written, and the age is tracked.
- **Inconclusive** means a gate could not produce a verdict. It is not a pass;
  it pauses the loop and escalates to the program lead.
- **Descope** is a valid outcome. A slice that cannot be finished inside its
  estimate is split, deferred, or replaced — never silently absorbed.

### 1.6 Slice card

Every slice is opened with this card, either in the PR body or in the tracker:

```text
Slice:        <ID> <one-line outcome>
Workstream:   W1 | W2 | W3 | W4
Depends on:   <slice IDs and decision IDs>
Files:        <expected paths>
Gate:         <commands from §5>
Evidence:     <test output, hash, screenshot>
Rollback:     revert the squash commit; no data migration in this slice
```

A slice that changes a schema or a stored format must name a forward-only
migration and a rollback note. Additive migrations are preferred; destructive
ones require a two-slice sequence (expand, then contract).

---

## 2. Preconditions

The loop does not start until the Week-0 gate in
[PD-10](./decisions/177-PD-10-pilot-start-gate.md) is green. The short form:

- PD-1…PD-9 recorded with evidence attached.
- DPA/BAA signed or dated; retention configured.
- IdP test users, DB credentials or replica, and the LangSmith export exist.
- Named labeler with weekly hours; named approver.
- Scorecard v1 signed **before** the baseline.

If a precondition is missing, the loop can still run **Phase 0 skeleton work**
(interfaces, schemas, test harness) against synthetic data. It cannot run the
pilot flow.

### 2.1 Definition of Ready

A slice is not started until all seven are true:

| # | Ready check |
|---|---|
| 1 | The outcome is one sentence, observable, and tied to a gap (G1–G8). |
| 2 | The files or packages it will touch are named. |
| 3 | The gate command is named and has been run once on the base. |
| 4 | Every dependency (slice or PD decision) is closed or explicitly stubbed. |
| 5 | The rollback is named; schema changes are expand-only. |
| 6 | The estimate is ≤ 3 dev-days; otherwise it is split. |
| 7 | One owner is named, and their capacity is real for the week. |

A slice that fails any check is not Ready. Starting it anyway is how WIP grows
without throughput.

---

## 3. Workstreams and slices

Thirty-seven slices across five workstreams — four on the critical path, plus W5
(MongoDB) which attaches only if PD-11 lands. Estimates are engineering days for
one engineer, including tests; they exclude partner waiting time.

### 3.1 W1 — Policy plane (G1)

| ID | Slice | Key surfaces | Depends | Gate | Est |
|---|---|---|---|---|---|
| P1-1 | Policy document schema + loader (versioned, validated) | `lib/core/src/Domain/ValueObject/Policy/`, `Domain/Service/Policy/` | — | Unit: schema rejects unknown effect; loads v1 fixture | 2 |
| P1-2 | `PolicySubject` + claim normaliser | `lib/core/.../Policy/`, WP adapter in `includes/security/` | P1-1, PD-2 | Unit: claim map → subject; missing tenant fails closed | 2 |
| P1-3 | Deterministic evaluator (priority, when, effect, obligations) | `lib/core/.../Policy/` | P1-1, P1-2 | Unit: table-driven truth table; same input → same decision ID | 3 |
| P1-4 | `ClaimPolicyGuard` (deny-only) wired via `addGuard()` | `lib/core/src/Application/Tool/ClaimPolicyGuard.php`, `ToolRegistry` | P1-3 | Unit: deny wins; `require_approval` without ticket denies `approval_required` | 2 |
| P1-5 | REST route enforcement + error envelope | `includes/rest/` | P1-4 | Integration: 401/403/428 shapes; no existence leak | 2 |
| P1-6 | Gateway claim-aware input (subject claims/scopes) | `addons/mcp-gateway/src/policy/` | P1-2 | JS unit: policy match on claims; existing rules unchanged | 2 |
| P1-7 | Database toolkit scope enforcement | `includes/class-wp-mcp-ai-db-policy-guard.php`, `WP_MCP_AI_Database_Tool_Base` | P1-4, D3-3 | Integration: `db` resource denied/allow by scope + tier | 2 |
| P1-8 | Negative-path matrix + decision audit | `tests/security/test-policy-negative-matrix.php` | P1-5…P1-7 | 12-case matrix all fail closed; every decision audited | 2 |

**Workstream total:** ~17 days.

### 3.2 W2 — Eval data plane (G2, G3, G4, G7)

| ID | Slice | Key surfaces | Depends | Gate | Est |
|---|---|---|---|---|---|
| E2-1 | Dataset tables + migrations (WP `dbDelta`, Laravel migration) | `includes/measurement/eval/`, Laravel migrations | PD-3 | Migration up/down/rollback note; table names match §177.6 | 2 |
| E2-2 | Item contract + schema validation + provenance | eval package | E2-1 | Reject item without `input`/`expected_output`; provenance required | 2 |
| E2-3 | JSONL importer (LangSmith) + PII scrub + hash | eval package, `addons/pro/includes/eval/` | E2-2, PD-4 | Fixture import: count, hash, scrub report | 3 |
| E2-4 | Dedupe, stratification, split | eval package | E2-2 | Duplicate fixture collapses; split ratios honoured | 2 |
| E2-5 | Review queue + rubric attachment | Pro eval UI/tools | E2-2, PD-7 | Queue accepts/rejects; rubric version stored per item | 3 |
| E2-6 | Version, tag, and hash pinning to runs | eval package, run store | E2-1, E2-3 | Run records dataset tag + hash; `as_of`-style read | 2 |
| E2-7 | Provider matrix runner (report over existing runner) | eval package | E2-6 | Same suite across 2 providers; pass rate, cost, latency, CI | 3 |
| E2-8 | Local mode manifest + smoke repeats | eval package | PD-5, E2-6 | Manifest recorded; 3×50 smoke variance reported | 2 |
| E2-9 | Regression view + counterfactual integration | eval package | E2-7 | Regression detected on injected failure; counterfactual links | 2 |

**Workstream total:** ~21 days.

### 3.3 W3 — Database enforcement (G5)

| ID | Slice | Key surfaces | Depends | Gate | Est |
|---|---|---|---|---|---|
| D3-1 | Tenant column + indexes + migration | `includes/database/`, client schema | PD-3 | DDL diff; `EXPLAIN` uses composite index | 2 |
| D3-2 | Schema classification + CI check | `bin/`, CI workflow | D3-1 | Unclassified table fails; classified passes | 2 |
| D3-3 | Compiled predicate + raw-SQL refusal | `addons/pro/lib/database/src/.../PdoExecutor.php` | D3-1 | Raw SQL refused; structured read gets predicate | 3 |
| D3-4 | Negative tests through the request role | `tests/database/postgres/TenantNegativeTest.php` | D3-3 | Cross-tenant read/write → 404 / zero rows | 2 |
| D3-5 | PostgreSQL/MySQL parity fixture | tests | D3-3 | Identical results on the same fixture | 2 |
| D3-6 | Performance check (index + row estimates) | tests/bench | D3-1 | p95 within SLO on seeded volume | 1 |

**Workstream total:** ~12 days.

### 3.4 W4 — Audit and Python kit (G8, G6)

| ID | Slice | Key surfaces | Depends | Gate | Est |
|---|---|---|---|---|---|
| A4-1 | Audit envelope + canonical serializer | `lib/core/.../Audit/` | — | Golden JSON fixture; field order stable | 2 |
| A4-2 | Hash chain + per-producer chain store | `lib/core/.../Audit/`, storage | A4-1 | Tamper test breaks verification at the right index | 3 |
| A4-3 | WordPress adapter (chain store, composite sink, reader) + recorder | `includes/audit/` | A4-2 | Site event lands; reader joins by `trace_id` | 2 |
| A4-4 | Retention/export bundle | audit package, CLI | A4-3, PD-6 | Export verifies; retention config applied | 2 |
| A4-5 | Python MCP client (MIT) + token provider | `packages/nvoos-mcp-client-python/` | PD-2 | Unit: auth header, resource param, retry, no token logging | 3 |
| A4-6 | LangGraph example + trace propagation | `examples/python-langgraph-agent/` | A4-5 | Example calls one tool; `trace_id` matches audit | 2 |
| A4-7 | End-to-end demo script | `docs/` + scripts | A4-3, A4-6, P1-5, D3-3 | Script runs clean from a fresh checkout | 2 |

**Workstream total:** ~16 days.

### 3.5 W5 — MongoDB read-only (G9, pilot-adjacent)

W5 runs only if **PD-11** lands. It is not on the critical path and does not
start before the SQL path passes P3. Two routes; choose one at PD-11.

**G9-A — official MongoDB MCP server behind the MCP App client (default).**

| ID | Slice | Key surfaces | Depends | Gate | Est |
|---|---|---|---|---|---|
| M5-1 | Hardened server unit/container (`--readOnly`, no server-side JS, `--indexCheck`, `--timeoutMs`, `--maxDocumentsPerQuery`, telemetry off, stderr logging, disabled `export`/`mongodb-logs`/`connect`) | deployment unit + docs | PD-11 | `--dryRun` shows no write tools; health check passes | 1 |
| M5-2 | Tenant view + per-tenant read-only user | client DB migration | M5-1 | User can `find` the view; `find` on the source collection is denied; cross-tenant probe 0 docs | 1 |
| M5-3 | MCP App registration + discover + tool bridge | `addons/pro/includes/mcp-apps/`, connection registry | M5-1, PD-2 | `discover` and `list_tools` show read tools only; bridge call returns rows | 1 |
| M5-4 | Negative matrix + audit redaction | tests | M5-2, M5-3 | `$where` refused; `$out` denied; no write tool; filter value absent from audit | 1 |

**G9-B — native sibling family (only if PD-11 requires per-claim injection).**

| ID | Slice | Key surfaces | Depends | Gate | Est |
|---|---|---|---|---|---|
| M5-5 | `MongoClientInterface` + sidecar adapter (mocked in tests) | `addons/pro/lib/mongo/` | PD-11 | Driver abstraction; no connection string in a log | 2 |
| M5-6 | `MongoScope` + admission classifier + tenant injection | mongo package | M5-5 | Unknown operator refused 100%; missing tenant field refuses; cross-tenant 0 docs | 2 |
| M5-7 | `mongo_find`, `mongo_describe`, `mongo_explain`, `mongo_aggregate` | Pro tools | M5-6 | Tools registered; capability flags set; stage cap enforced | 2 |

**Workstream total:** 4 days (G9-A) or 10 days (G9-B), excluding partner waiting.

**Grand total:** ~66 engineering days before contingency. At 20–33% contingency
for integration and partner waiting: **79–88 days**, inside the parent
proposal's 58–88 range at the upper end, with the lower end reachable if
P1-6/P1-7 and E2-5 are descoped to the pilot minimum.

---

## 4. Phase plan

Phases are cumulative; each phase's exit gate names what must be demonstrable,
not merely merged.

| Phase | Weeks | Slices | Exit gate |
|---|---|---|---|
| **P0 — Readiness** | W0 | PD-1…PD-9 records; P1-1, E2-1/E2-2 skeleton | Week-0 checklist signed; schema fixtures load; synthetic dataset ingests |
| **P1 — Enforce** | W1–W2 | P1-1…P1-5, D3-1…D3-4 | Policy denies/permits by claim; cross-tenant access fails closed through the request role; every decision audited |
| **P2 — Measure** | W3–W5 | E2-1…E2-7, P1-6…P1-8 | Dataset v1.0 frozen with rubric; provider matrix report with CIs; gateway claims enforced |
| **P3 — Prove** | W5–W6 | E2-8, E2-9, A4-1…A4-7 | Local mode reproduces a run; audit chain verifies; Python example calls a tool end-to-end |
| **P4 — Pilot** | W7–W8 | Fixes only; run the pilot | Scorecard computed on the pinned holdout; Go / Extend / No-go recorded |

**G9 placement.** W5 attaches to P3 (or P4 if PD-11 lands late) and runs in
parallel. It is excluded from the P3 exit gate unless PD-11 is accepted; when
accepted, the P3 gate adds "no MongoDB write tools; `$where` refused;
cross-tenant probe 0 documents".

### 4.1 Weekly shape

| Week | Build focus | Partner dependency | Demo at end of week |
|---|---|---|---|
| 0 | Decisions, skeletons, fixtures | IdP, DB access, LangSmith export, DPA | Gate review |
| 1 | Policy schema, subject, evaluator | Test users | Deny-by-claim demo (synthetic) |
| 2 | Guard, REST, DB predicate, negative matrix | DBA review | Cross-tenant attempt fails closed |
| 3 | Importer, dedupe, review queue | Labeler starts | 50-item dataset with rubric |
| 4 | Version pinning, matrix runner | Second labeler for κ | Two-provider report |
| 5 | Local mode, regression view, gateway claims | Model host | Local run + matrix |
| 6 | Audit chain, Python client, demo script | Audit storage | End-to-end demo |
| 7 | Pilot run, fixes | Approver active | Midpoint review |
| 8 | Final run, scorecard, report | Executive review | Go / Extend / No-go |

**Critical path:** PD-6 (DPA) → E2-3 (import) → PD-7 (labels) → E2-6 (freeze) →
P4 (scorecard). A slip in the DPA or in labeler capacity moves the decision
date; it does not move the build.

### 4.2 Phase gates as testable claims

Each gate is a 30-minute review with the evidence pre-read; the demo confirms,
it does not substitute. Write the gate as a claim that can fail:

| Phase | Testable claim |
|---|---|
| P0 | The Week-0 checklist is signed; two schema fixtures load; a synthetic import returns a counted, hashed result. |
| P1 | A cross-tenant read through the request role returns 404; the policy matrix passes 12/12; every decision has an audit entry. |
| P2 | Dataset v1.0 has a tag and hash; κ/α ≥ 0.667 on the double-label; the two-provider report includes intervals. |
| P3 | A local run reproduces the pass rate within 2 pp; a tamper test breaks verification at the modified index; the Python example's `trace_id` matches the audit entry. |
| P4 | The scorecard is computed on the pinned holdout with intervals; all four guardrails pass; the decision ADR is filed. |

If a claim cannot be evaluated, the gate is **inconclusive**, not passed.

---

## 5. Validation matrix

Run the gates for what the slice touches. Capture the real exit code; never read
a gate through a pipe (a piped command's status is the pipe's, and a no-files
lint run can look clean).

| Layer | Command (repo form) | What it proves | When |
|---|---|---|---|
| **PHP unit / integration** | `composer run test` or `vendor/bin/phpunit tests/<file>.php` | Contract behaviour, WP_Error envelopes | Every PHP slice |
| **PHP style** | `composer run lint` | WPCS on changed plugin files | Every PHP slice |
| **PHP compatibility** | `composer run lint:compat` | PHP 8.1–8.4 compatibility | Before a PR |
| **JS unit** | the package's own `npm test` (Vitest) | Gateway policy, SPA surfaces | Every JS slice |
| **JS lint** | `npm run lint:js` | WordPress ESLint | Every JS slice |
| **Python** | `pytest packages/nvoos-mcp-client-python` | Client auth, retry, redaction | Every Python slice |
| **Security negative matrix** | dedicated test file per workstream | Fail-closed behaviour: wrong `aud`, missing tenant, cross-tenant read/write, ticket replay, raw SQL | Every security-relevant slice |
| **MongoDB negative matrix** | the MCP App contract test (G9-A) or `vendor/bin/phpunit tests/measurement/test-mongo-*.php` (G9-B) | No write tools; `$where`/`$function`/`$out` refused; tenant view isolates; audit redacts values | Every G9 slice |
| **Docs contract** | `php bin/check-file-docs.php --new-files-only --strict --base=origin/alpha-working` | SPDX + purpose headers on new code files | After the commit exists (the gate reads committed history) |
| **Licence boundary** | `bash bin/check-license-boundary.sh` | MIT in `lib/core/src`; GPL in `includes/`; proprietary in Pro | Before a PR touching those trees |
| **Manual demo** | §11 demo script | The slice is observable end-to-end | Phase exits |

### 5.1 The settle gate

The settle has three parameters, borrowed from canary analysis: a **failure
limit of zero**, a **consecutive-success limit of three**, and a **minimum
window of five minutes**. A failure resets the successes to zero; an
inconclusive result pauses rather than passes.

```bash
run_gates() {
  composer run test -- --filter <Suite> || return 1
  npm run lint:js || return 1
  pytest packages/nvoos-mcp-client-python -q || return 1
}

successes=0
start=$(date +%s)
for i in 1 2 3; do
  if run_gates; then
    successes=$((successes + 1))
  else
    echo "SETTLE_FAIL at pass $i"; exit 1
  fi
  sleep 110
done
elapsed=$(( $(date +%s) - start ))
if [ "$successes" -eq 3 ] && [ "$elapsed" -ge 300 ]; then
  echo "SETTLE_OK ${elapsed}s"
else
  echo "SETTLE_INCONCLUSIVE ${elapsed}s"; exit 1
fi
```

Three passes over at least five minutes. The repetition catches the failure
modes a single run cannot: flaky tests, cache-dependent passes, background jobs,
and time-of-check/time-of-use drift. It is the same shape as a canary analysis
that requires N consecutive good measurements before promotion.

**Do not simulate this by running the gates once and waiting.** The value is in
the repetition across a time window.

### 5.2 Gate tiers

Running the whole repository for every slice is how a 15-minute gate becomes a
45-minute one and the loop dies. Use three tiers:

| Tier | Runs | Budget | When |
|---|---|---|---|
| **Fast** | affected unit tests, changed-file lint, type check | < 2 min | Before each commit |
| **Slice** | targeted suite, security negative matrix, docs/licence gates | < 15 min | Before the settle |
| **Phase** | full suite, compatibility, manual demo | < 60 min | Phase exit only |

The repo's own git guidance is the reason: the full WPCS run is 7,000+ files and
reports pre-existing findings CI never sees. Scope to changed files for the
slice tier; keep the full run for the phase gate.

### 5.3 Security verification (ASVS 5.0)

The negative matrix is not ad hoc. Map it to OWASP ASVS 5.0.0 (published
2025-05-30) and cite versioned identifiers (`v5.0.0-…`) when a specific
requirement is claimed.

| Area | ASVS 5.0 chapter | Slice proof |
|---|---|---|
| Injection and encoding | V1 Encoding and Sanitization | Raw SQL refused (D3-3); tool arguments sanitised at entry (P1-5) |
| Validation and business logic | V2 Validation and Business Logic | Policy document schema (P1-1); dataset item schema (E2-2) |
| Authentication | V6 Authentication | Expired, wrong `iss`, and wrong `aud` tokens rejected (P1-2) |
| Authorization | V8 Authorization | Cross-tenant read/write returns 404 or zero rows (D3-4); policy guard denies (P1-4) |
| Tokens | V9 Self-contained Tokens; V10 OAuth and OIDC | Namespaced claims, audience binding (PD-2, P1-2) |
| Logging | V16 Security Logging and Error Handling | Every decision has a chained entry (A4-1…A4-3) |
| Data protection | V14 Data Protection | PII scrub at ingest (E2-3); retention enforced (PD-6) |

Do not claim "ASVS compliant". The pilot verifies a scoped subset; the mapping
is the evidence trail for what was verified.

---

## 6. Merge, rollout, rollback

### 6.1 Merge policy

| Rule | Detail |
|---|---|
| Branch from the remote base | `git switch -c feat/177-<slice> origin/alpha-working` — never from the local base in a shared worktree |
| Stage explicitly | Named paths only; never `git add -A` |
| PR base | `alpha-working` |
| PR body | What changed, gates actually run with counts, rollback note |
| Checks | Run the local gates before opening; open the PR only when the branch is final |
| Merge | Squash, one commit per slice |
| Who merges | The owner, or under explicit written authorisation for this run |
| No auto-merge | It fires before checks finish |

### 6.2 Progressive rollout inside the pilot

The pilot still needs a blast-radius control even though it is not production:

| Capability | Flag / mode | Default | Promotion |
|---|---|---|---|
| Claim policy | `policy_mode = shadow \| enforce` | `shadow` for week 1 | Enforce after the negative matrix passes and one week of shadow decisions match expectations |
| Audit sink | `audit_sink = local \| external` | `local` | External after chain verification passes |
| Provider matrix | `matrix_enabled = on \| off` | `on` in CI, `off` in chat | N/A |
| Python kit | example only | — | Not wired into the pilot flow |

Shadow mode means: evaluate the policy, log the decision, do not block. It is
the cheapest way to find a claim-map error without stopping a demo. Every
shadow decision still writes an audit entry, so the comparison is real.

Tenant rollout is sequential: enable tenant A, verify its audit chain and
negative tests, then tenant B. There is no big-bang enablement.

### 6.3 Rollback

| Failure | Rollback | Time |
|---|---|---|
| Policy denies legitimate traffic | Set `policy_mode=shadow` | < 1 min |
| Audit sink unreachable | Fail closed for writes; reads continue; switch to `local` if the contract allows | < 5 min |
| Migration defect | Forward-fix migration; never destructive down-migration in the pilot | 1 slice |
| Bad dataset version | Pin the previous tag; archive, never delete | < 5 min |
| Python client defect | Disable the example; it is not on the runtime path | immediate |

Destructive schema changes are split into **expand** and **contract** slices, so
a rollback never needs to restore dropped data.

### 6.4 Error budget and abort triggers

The pilot has a small SLO set: p95 latency for the primary flow, error rate,
audit completeness, and critical policy violations. They are reviewed weekly
with the scorecard.

Borrowing the SRE error-budget policy: when a budget is exhausted, feature work
freezes and the team fixes reliability first; only security and P0 fixes are
allowed until the service is back inside the SLO. In this plan that means:

| Trigger | Response |
|---|---|
| Any critical policy violation | Immediate freeze; fix and re-run the negative matrix; no promotion |
| Audit completeness < 100% | Freeze writes; repair the sink; verify the chain |
| p95 > 2× SLO for two consecutive windows | Freeze feature slices; profile and fix |
| Error rate > 2× baseline for two windows | Abort the tenant promotion; roll back the flag |
| Scorecard guardrail breached | `No-go` or `Extend`; never "Go with caveats" |

The promotion sequence is a canary in miniature: **shadow → tenant A → tenant
B → enforce all**. Each promotion requires a clean window; a failed analysis
aborts back to the previous step, exactly as an automated canary would.

---

## 7. Traceability

Every gap from the parent proposal maps to slices and to a proof. A gap is
closed only when the proof is reproducible from a clean checkout.

| Gap | Outcome | Slices | Proof |
|---|---|---|---|
| **G1** Claim-aware policy plane | Claims normalised, policy evaluated per call, deny by default | P1-1…P1-8 | 12-case negative matrix passes; every decision has an audit entry |
| **G2** Eval dataset foundry | Versioned, schema-valid, deduped, stratified dataset with provenance | E2-1…E2-6 | Dataset v1.0 tag + hash; schema rejects invalid items; split ratios hold |
| **G3** Provider matrix | One suite across providers with pass rate, cost, latency, intervals | E2-7 | Report over two providers; paired comparison on the same items |
| **G4** LangSmith/OTel ingest | Read-only import with provenance and PII scrubbing | E2-3 | Import count + hash + scrub report on a fixture |
| **G5** MySQL tenant enforcement | Compiled predicate, raw SQL refused, parity with PostgreSQL | D3-1…D3-6 | Cross-tenant reads/writes fail closed through the request role; parity fixture identical |
| **G6** Python integration kit | Thin MIT client + LangGraph example; no runtime | A4-5, A4-6 | Example calls one tool; `trace_id` matches the audit entry |
| **G7** Local eval mode | Reproducible zero-paid-call runs with a manifest | E2-8 | Three runs of 50 items; variance ≤ 2 pp; manifest committed |
| **G8** External audit sink | Tamper-evident chain, per producer, joined by `trace_id` | A4-1…A4-4 | Tamper test breaks verification at the modified index; export verifies |

### 7.1 What is explicitly not in this plan

- Production rollout, pricing, or multi-tenant onboarding beyond the pilot.
- A Python runtime, a second policy engine, or a second approval system.
- Fine-tuning, model training, or a Model Foundry track.
- MongoDB writes, change streams, or Atlas administration.
- NoSQL engines other than MongoDB.
- A native MongoDB adapter when the official server already satisfies PD-11.
- Any claim of HIPAA certification. The pilot produces evidence; certification
  is a separate programme.

---

## 8. Staffing

| Role | Allocation | Owns |
|---|---|---|
| Platform engineer (policy) | 1.0 FTE, weeks 1–3 | W1 |
| Eval engineer | 1.0 FTE, weeks 2–7 | W2 |
| Data engineer | 0.6 FTE, weeks 0–3 | W3 |
| Security reviewer | 0.2 FTE, weeks 0–4 | Negative matrix, threat review |
| Partner domain expert | 4–6 h/week, weeks 2–6 | Labels, rubric, adjudication |
| Partner approver | On demand, weeks 2–8 | `require_approval` decisions |
| Program lead | 0.5 FTE, weeks 0–8 | Loop, decisions, reporting |
| Executive sponsor | Decision points | Week-0 gate, Week-8 decision |

**Two engineers is the minimum** for the 8-week plan; the third (data) can be
part-time. With one engineer, cut E2-5 (review UI) and P1-6 (gateway claims) and
run 12 weeks. The plan is honest about this trade rather than pretending the
work compresses.

---

## 9. Risk controls

| Risk | Trigger | Control (slice) |
|---|---|---|
| Partner access or DPA slips | Week-0 gate not green | Start Phase 0 skeleton on synthetic data; do not start the clock (PD-10) |
| Labeler capacity is lower than committed | Queue age > 3 days at Week 4 | Reduce E2-5 scope; increase double-label to protect quality, not volume |
| Claim names or IdP plan differ | P1-2 negative matrix fails | Fix the map, not the policy; keep the five-case matrix as the regression |
| MySQL predicate bypass | D3-4 finds a path | Add the path to the classification and negative suite; block the slice |
| Model nondeterminism | Smoke variance > 2 pp | Pin decoding/seed/backend; report CIs (E2-8) |
| LangSmith schema changes | Import fixture fails | Snapshot format is ours; adapt the mapper, not the dataset |
| Audit storage unavailable | A4-3 write fails | Fail closed for writes; local buffer only if the contract permits |
| Scope creep | A slice needs > 3 days | Split the slice; defer the extra to a named follow-up |
| Approval fatigue | Approvals > 20/day | Risk-tier PD-8; auto-allow low-risk reads; never auto-allow writes |
| Evaluation overfitting | Holdout touched during prompt work | Sealed holdout hash; any touch invalidates the scorecard |
| Staff turnover | A workstream has no owner | The slice card and ADR are the handover; no slice is owned by memory |
| "Green once" | Gates pass once, then fail | The five-minute settle; no merge before it |

### 9.1 Loop anti-patterns

| Anti-pattern | Symptom | Correction |
|---|---|---|
| Giant slice | A "slice" spans a week and three packages | Split by outcome; if it cannot split, it is a phase |
| Long-lived branch | The branch is older than the base it targets | Rebase from `origin/alpha-working`; merge smaller |
| Rerun until green | A red test is retried until it passes | Triage; quarantine with an owner if flaky |
| Quarantine without owner | A test disappears from the gate | Issue + owner + five-day SLA |
| Gate theatre | The gate runs but nobody reads the evidence | 30-minute gate with pre-read; claims must be falsifiable |
| Metrics as targets | Lead time improves while fail rate rises | Review throughput and instability together |
| Shadow forever | Policy stays in shadow past week 1 | Promotion requires a date and a clean window |
| Demo-driven gate | A good demo substitutes for the claim | Evidence first; demo confirms |
| Silent scope creep | "While we're here" additions | New slice ID, or defer |

---

## 10. Definition of done

### 10.1 Slice

- The slice card is complete and the outcome is observable.
- The gates named in the card pass three times over ≥ 5 minutes.
- The change is merged as one squash commit with the validation in the PR body.
- No unrelated file changed; no TODO left in the diff without an issue link.

### 10.2 Phase

- Every slice in the phase is merged.
- The phase exit gate in §4 is demonstrated live, not described.
- The demo script still runs from a clean checkout.
- The risk table has no unowned row introduced by the phase.

### 10.3 Pilot

- The scorecard is computed on the pinned holdout, with intervals.
- All four guardrails pass (zero critical violations, 100% audit completeness,
  latency, cost).
- The Go / Extend / No-go decision is recorded as an ADR with its reasoning.
- The pilot report states what was not proven, in plain language.

---

## 11. Runbook

Copy/paste forms. Replace `<...>`; do not run a gate through a pipe.

```bash
# 1. Start a slice from the remote base
git fetch origin +refs/heads/alpha-working:refs/remotes/origin/alpha-working
git switch -c feat/177-<slice> origin/alpha-working

# 2. Build, then run the gates that the slice touches
composer run test -- --filter <Suite>     # PHP
npm run lint:js                           # JS
pytest packages/nvoos-mcp-client-python -q

# 3. Commit first if the docs contract applies to new code files
git add -- <explicit paths>
GIT_EDITOR=true git commit -F /tmp/msg.txt

# 4. Docs + licence gates (after the commit exists)
php bin/check-file-docs.php --new-files-only --strict --base=origin/alpha-working
bash bin/check-license-boundary.sh

# 5. Settle: three green passes over >= 5 minutes (see §5.1)

# 6. Push the explicit ref and open the PR when the branch is final
git push origin feat/177-<slice>:refs/heads/feat/177-<slice>
gh pr create --base alpha-working --body-file /tmp/pr-body.md

# 7. Squash-merge after the settle and the owner's go-ahead
gh pr merge <n> --squash --delete-branch
```

**Windows/WSL notes.** The terminal runs `sh`, not `cmd`. Use `git --no-pager`
for read-only git, `GIT_EDITOR=true` for anything that can open an editor, and
`MSYS_NO_PATHCONV=1` when a `ref:path` argument is mangled. Do not `git reset
--hard` in the shared worktree.

---

## 12. References

| # | Source | Used for |
|---|---|---|
| 1 | [`177-pilot-readiness-gap-closure-proposal.md`](./177-pilot-readiness-gap-closure-proposal.md) | Scope, gaps, architecture, FRs |
| 2 | [`177-pilot-readiness-decision-checklist.md`](./177-pilot-readiness-decision-checklist.md) | PD-1…PD-10, standards basis |
| 3 | [`decisions/`](./decisions/README.md) | Recorded outcomes |
| 4 | [MCP Authorization specification](https://modelcontextprotocol.io/specification/draft/basic/authorization) | Audience binding, token handling |
| 5 | [OWASP Multi-Tenant Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html) | Tenant isolation, audit, tests |
| 6 | [OWASP LLM06:2025](https://genai.owasp.org/llmrisk/llm062025-excessive-agency/) | Human approval, least privilege |
| 7 | [NIST AI RMF 1.0](https://www.nist.gov/itl/ai-risk-management-framework) · [AI 600-1](https://nvlpubs.nist.gov/nistpubs/ai/NIST.AI.600-1.pdf) | Govern / Map / Measure / Manage |
| 8 | [LangSmith RBAC](https://docs.langchain.com/langsmith/rbac) · [datasets](https://docs.langchain.com/langsmith/manage-datasets) | Read-only access, version pinning |
| 9 | [lm-evaluation-harness](https://github.com/EleutherAI/lm-evaluation-harness) | Reproducibility, quantization caveats |
| 10 | [Miller 2024](https://arxiv.org/abs/2411.00640) · [Anthropic](https://www.anthropic.com/research/statistical-approach-to-model-evals) | Intervals, paired comparisons, power |
| 11 | [HIPAA §164.316](https://www.ecfr.gov/current/title-45/subtitle-A/subchapter-C/part-164/subpart-C/section-164.316) · [EU AI Act Art 19](https://artificialintelligenceact.eu/article/19/) | Retention floors |
| 12 | [MIT NANDA 2025](https://mlq.ai/media/quarterly_decks/v0.1_State_of_AI_in_Business_2025_Report.pdf) | Pilot scoping and measurable outcomes |
| 13 | [MADR 4.0.0](https://adr.github.io/madr/) | Decision records |
| 14 | [Unleash — progressive delivery](https://www.getunleash.io/blog/how-to-implement-progressive-delivery-with-feature-flags) | Trunk-based slices, flags, canary |
| 15 | [DORA — software delivery performance metrics](https://dora.dev/guides/dora-metrics-four-keys/) (updated 2026-01-05) | Five metrics; small batches; Goodhart warning |
| 16 | [Google Testing Blog — Flaky Tests at Google](https://testing.googleblog.com/2016/05/flaky-tests-at-google-and-how-we.html) (2016-05-27) | Flake rates; three-in-a-row; quarantine |
| 17 | [Argo Rollouts — Analysis and Progressive Delivery](https://argo-rollouts.readthedocs.io/en/stable/features/analysis/) | failureLimit, consecutiveSuccessLimit, dryRun, inconclusive |
| 18 | [Google SRE Workbook — Error Budget Policy](https://sre.google/workbook/error-budget-policy/) | Change freeze when the budget is exhausted |
| 19 | [OWASP ASVS 5.0.0](https://owasp.org/www-project-application-security-verification-standard/) (published 2025-05-30) | Versioned security requirements |
| 20 | [Agile–Stage-Gate hybrid research](https://www.projectmanagement.com/content/attachments/jwoolcott_260515093635.pdf) | Gates at phase level; testable claims |

---

## 13. Document control

| Field | Value |
|---|---|
| Document | 177 — Implementation plan |
| Version | 1.1 — proposed (loop revision) |
| Date | 2026-12-03 |
| Standards research | 2026-12-03: DORA, Google Testing Blog, Argo Rollouts, SRE Workbook, OWASP ASVS 5.0, agile stage-gate |
| Status | Proposed; no code implied |
| Slice count | 30 (P1 ×8, E2 ×9, D3 ×6, A4 ×7) |
| Estimate | 66 engineering days + 20–33% contingency |
| Change rule | A change to a slice's outcome or gate requires a new version; a slice may be split without one |
| Not verified | Exact CI script names and container commands vary by package; confirm per slice before claiming a gate |
