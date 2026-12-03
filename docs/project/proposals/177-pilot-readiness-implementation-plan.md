# Proposal 177 — Implementation Plan

**Parent:** [`177-pilot-readiness-gap-closure-proposal.md`](./177-pilot-readiness-gap-closure-proposal.md)
**Companion:** [`177-pilot-readiness-decision-checklist.md`](./177-pilot-readiness-decision-checklist.md) · [`decisions/`](./decisions/README.md)
**Status:** **Proposed** (2026-12-03). Plan-only; no production rollout is implied.
**Delivery model:** one mergeable slice at a time, behind a five-minute green settle.
**Estimate:** 58–88 dev-days · 8 weeks · 2–3 engineers plus one domain expert.

---

## 1. The delivery loop

This plan is executed as a loop, not a waterfall. Each iteration produces one
**slice** — a change small enough to review, validate, and revert on its own.

```mermaid
flowchart LR
    A[Pick next slice] --> B[Build]
    B --> C[Run gates]
    C -->|red| D[Fix root cause]
    D --> C
    C -->|green| E[5-minute settle]
    E -->|new failure| D
    E -->|clean| F[Merge squash]
    F --> A
```

### 1.1 Loop rules

| Rule | Detail |
|---|---|
| **WIP limit** | One slice in flight per workstream; at most three across the pilot. A fourth is a signal to split or defer, not to parallelise harder. |
| **Slice size** | ≤ 3 dev-days. If a slice cannot be described in one sentence and validated in one command, split it. |
| **Definition of green** | Every gate in §5 that the slice touches passes, on the exact commit being merged, with the command's real exit code captured (never through a pipe). |
| **The five-minute settle** | After the last code change, the gates must pass **three consecutive times spanning at least five minutes with no new failure**. Any failure resets the clock. This catches flaky tests, cache-dependent passes, and the "green once" illusion. |
| **Fix, don't advance** | A red gate stops the loop. Fix the root cause, then restart the settle. Do not queue the next slice against a broken base. |
| **Merge is a squash** | One commit per slice into `alpha-working`, with the validation actually run in the PR body. |
| **No auto-merge** | The repo's owner merges, or an explicit written authorisation covers the run. Auto-merge fires before checks finish and has left `alpha-working` red. |
| **Moving on** | After merge, the next slice starts from the updated base. A merged slice is only revisited for a regression, with a new slice ID. |

### 1.2 Why a loop and not phases-only

Phases describe *what* is finished when. The loop describes *how* each piece
becomes safe to keep. The repo's own git history is the argument: squash merges
into a dead base, auto-merge firing before checks, and green-once branches have
all cost recovery time. A slice that is small, gated, and settled is the
cheapest unit that cannot silently disappear.

### 1.3 Slice card

Every slice is opened with this card, either in the PR body or in the tracker:

```text
Slice:        <ID> <one-line outcome>
Workstream:   W1 | W2 | W3 | W4
Depends on:   <slice IDs>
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

---

## 3. Workstreams and slices

Thirty slices across four workstreams. Estimates are engineering days for one
engineer, including tests; they exclude partner waiting time.

### 3.1 W1 — Policy plane (G1)

| ID | Slice | Key surfaces | Depends | Gate | Est |
|---|---|---|---|---|---|
| P1-1 | Policy document schema + loader (versioned, validated) | `lib/core/src/Domain/ValueObject/Policy/`, `Domain/Service/Policy/` | — | Unit: schema rejects unknown effect; loads v1 fixture | 2 |
| P1-2 | `PolicySubject` + claim normaliser | `lib/core/.../Policy/`, WP adapter in `includes/security/` | P1-1, PD-2 | Unit: claim map → subject; missing tenant fails closed | 2 |
| P1-3 | Deterministic evaluator (priority, when, effect, obligations) | `lib/core/.../Policy/` | P1-1, P1-2 | Unit: table-driven truth table; same input → same decision ID | 3 |
| P1-4 | `ClaimPolicyGuard` (deny-only) wired via `addGuard()` | `lib/core/src/Application/Tool/ClaimPolicyGuard.php`, `ToolRegistry` | P1-3 | Unit: deny wins; `require_approval` without ticket denies `approval_required` | 2 |
| P1-5 | REST route enforcement + error envelope | `includes/rest/` | P1-4 | Integration: 401/403/428 shapes; no existence leak | 2 |
| P1-6 | Gateway claim-aware input (subject claims/scopes) | `addons/mcp-gateway/src/policy/` | P1-2 | JS unit: policy match on claims; existing rules unchanged | 2 |
| P1-7 | Database toolkit scope enforcement | `addons/pro/lib/database/...`, `WP_MCP_AI_Database_Tool_Base` | P1-4, D3-3 | Integration: `db` resource denied/allow by scope + tier | 2 |
| P1-8 | Negative-path matrix + decision audit | tests + audit sink | P1-5…P1-7 | 12-case matrix all fail closed; every decision audited | 2 |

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
| D3-4 | Negative tests through the request role | tests | D3-3 | Cross-tenant read/write → 404 / zero rows | 2 |
| D3-5 | PostgreSQL/MySQL parity fixture | tests | D3-3 | Identical results on the same fixture | 2 |
| D3-6 | Performance check (index + row estimates) | tests/bench | D3-1 | p95 within SLO on seeded volume | 1 |

**Workstream total:** ~12 days.

### 3.4 W4 — Audit and Python kit (G8, G6)

| ID | Slice | Key surfaces | Depends | Gate | Est |
|---|---|---|---|---|---|
| A4-1 | Audit envelope + canonical serializer | `lib/core/.../Audit/` | — | Golden JSON fixture; field order stable | 2 |
| A4-2 | Hash chain + per-producer chain store | `lib/core/.../Audit/`, storage | A4-1 | Tamper test breaks verification at the right index | 3 |
| A4-3 | WordPress adapter (`AuditSinkInterface`) + reader | `includes/adapters/` | A4-2 | Site event lands; reader joins by `trace_id` | 2 |
| A4-4 | Retention/export bundle | audit package, CLI | A4-3, PD-6 | Export verifies; retention config applied | 2 |
| A4-5 | Python MCP client (MIT) + token provider | `packages/nvoos-mcp-client-python/` | PD-2 | Unit: auth header, resource param, retry, no token logging | 3 |
| A4-6 | LangGraph example + trace propagation | `examples/python-langgraph-agent/` | A4-5 | Example calls one tool; `trace_id` matches audit | 2 |
| A4-7 | End-to-end demo script | `docs/` + scripts | A4-3, A4-6, P1-5, D3-3 | Script runs clean from a fresh checkout | 2 |

**Workstream total:** ~16 days.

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
| **Docs contract** | `php bin/check-file-docs.php --new-files-only --strict --base=origin/alpha-working` | SPDX + purpose headers on new code files | After the commit exists (the gate reads committed history) |
| **Licence boundary** | `bash bin/check-license-boundary.sh` | MIT in `lib/core/src`; GPL in `includes/`; proprietary in Pro | Before a PR touching those trees |
| **Manual demo** | §11 demo script | The slice is observable end-to-end | Phase exits |

### 5.1 The settle gate

The five-minute rule is mechanical:

```bash
run_gates() {
  composer run test -- --filter <Suite> || return 1
  npm run lint:js || return 1
  pytest packages/nvoos-mcp-client-python -q || return 1
}

passes=0; start=$(date +%s)
for i in 1 2 3; do
  if run_gates; then passes=$((passes+1)); else passes=0; fi
  sleep 110
done
elapsed=$(( $(date +%s) - start ))
if [ "$passes" -eq 3 ] && [ "$elapsed" -ge 300 ]; then
  echo "SETTLE_OK ${elapsed}s"
else
  echo "SETTLE_RESET"; exit 1
fi
```

Three passes, at least five minutes apart in total. Any failure resets the
counter to zero and the loop returns to *fix*. The wait is deliberate: it is
long enough for a flaky test, a cache dependency, or a background job to
surface, and short enough not to stall the day.

**Do not simulate this by running the gates once and waiting.** The value is in
the repetition across a time window.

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

---

## 13. Document control

| Field | Value |
|---|---|
| Document | 177 — Implementation plan |
| Version | 1.0 — proposed |
| Date | 2026-12-03 |
| Status | Proposed; no code implied |
| Slice count | 30 (P1 ×8, E2 ×9, D3 ×6, A4 ×7) |
| Estimate | 66 engineering days + 20–33% contingency |
| Change rule | A change to a slice's outcome or gate requires a new version; a slice may be split without one |
| Not verified | Exact CI script names and container commands vary by package; confirm per slice before claiming a gate |
