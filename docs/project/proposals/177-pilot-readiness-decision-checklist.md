# Proposal 177 — Decision Checklist: Pilot Readiness

**Parent:** [`177-pilot-readiness-gap-closure-proposal.md`](./177-pilot-readiness-gap-closure-proposal.md)
**Readiness pack:** [`177-pilot-readiness/`](./177-pilot-readiness/README.md) — evidence, tracker, scorecard, schemas
**Status:** **Proposed** (2026-12-03). Eleven decisions, each ready to be recorded as an ADR.
**Owner of the checklist:** Product + engineering lead for the partner pilot.
**Scope:** Answers Q1–Q11 in §177.13 of the parent proposal, with a recommended option, the standards basis, the evidence to collect, and the default that applies if the decision is not taken on time.

---

## 1. Why this document exists

The parent proposal is decision-ready but not decided. Nine of the eleven open questions are not research problems — they are **commitments** that need a named owner, a date, and a recorded rationale. Leaving them implicit is how pilots drift: the 2025 MIT NANDA study of enterprise GenAI found **95% of organisations reporting zero measurable return**, with the dominant failure mode being pilots that never integrate tightly enough into a real workflow to produce a number. The same study attributes the successful 5% to narrow, workflow-embedded deployments with measurable outcomes — which is precisely what a recorded decision set protects.

This checklist therefore does three things:

1. **Recommends one option per decision**, grounded in a current standard or vendor contract, so the default is defensible rather than arbitrary.
2. **Defines the evidence** that closes the decision, so "answered" means verified, not assumed.
3. **Sets a default and a deadline**, so silence has a cost and the pilot cannot stall on an unanswered question.

It does not restate the architecture, data model, or workstreams. Those live in the parent proposal.

---

## 2. How to use this checklist

Each decision is recorded as a **MADR 4.0** Architectural Decision Record (the template is in §7). The operating rules:

| Rule | Detail |
|---|---|
| **One owner per decision** | The owner is accountable for the outcome, not for doing all the work. |
| **Decide by the stated date** | If the date passes without a decision, the **default applies** and is recorded as the decision, with `status: accepted (default)`. |
| **Record, don't narrate** | The ADR is the record. Meeting notes are not. Link the evidence (key ID, claim sample, schema, dataset tag) from the ADR. |
| **Re-open only with new evidence** | A decision changes by superseding the ADR (`status: superseded by ADR-NNNN`), never by editing history. |
| **Decisions are pilot-scoped** | A decision that only makes sense for this pilot is labelled `scope: pilot`. A decision intended to outlive the pilot is labelled `scope: platform` and needs platform review. |
| **No decision is "both"** | Where two options are attractive, pick one for the pilot and record the other as a deferred option with a trigger. |

**Decision window.** All ten decisions close inside **Week 0** (five business days), except PD-9, which is pre-registered in Week 0 but *decided* in Week 8. PD-7 and PD-8 need partner commitments, so they are scheduled on Day 4–5 to leave room for a second conversation.

### 2.1 Decision quality bar

A decision is only closed when the ADR contains all of the following. Missing any one re-opens it.

- **Context** — the constraint that forces a choice, in two or three sentences.
- **Options** — at least two real alternatives, including "do nothing / default".
- **Outcome** — one chosen option, with the deciding reason.
- **Consequences** — what gets harder as a result, stated plainly. A decision with no downside has not been thought through.
- **Confirmation** — the test, check, or artefact that proves the decision was implemented (e.g. "negative-path test fails closed", "claim sample rejected on wrong `aud`").
- **Decision-makers, consulted, informed** — names, not roles, where possible.

---

## 3. Standards applied

Each recommendation below cites at least one of these. Dates are the publication or retrieval date used for this checklist.

| Standard / source | What it governs here | Used by |
|---|---|---|
| [MCP Authorization specification](https://modelcontextprotocol.io/specification/draft/basic/authorization) (2026-07-28 dialect) | Resource indicators (RFC 8707) are **MUST**; audience validation; 401/403 semantics; servers **MUST NOT** accept or transit tokens not issued for them. | PD-2, PD-4 |
| [Auth0: Create custom claims](https://auth0.com/docs/secure/tokens/json-web-tokens/create-custom-claims) | Custom claims should use a **namespaced** (URI) format to avoid collisions. | PD-2 |
| [OWASP Multi-Tenant Application Security Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html) (retrieved 2026-12-03) | Verified tenant context; shared-table conditions; composite keys; 404-not-403; constrained request role; negative-path tests; tenant-scoped cache keys; WORM/tamper-evident audit; tenant-aware rate limits; offboarding. | PD-3, PD-6, PD-8 |
| [AWS SaaS Lens](https://docs.aws.amazon.com/whitepapers/latest/saas-tenant-isolation-strategies/saas-tenant-isolation-strategies.html) / tenant isolation strategies | Pool / bridge / silo trade-offs; isolation chosen per data class. | PD-3 |
| [NIST AI RMF 1.0](https://www.nist.gov/itl/ai-risk-management-framework) + [NIST AI 600-1 Generative AI Profile](https://nvlpubs.nist.gov/nistpubs/ai/NIST.AI.600-1.pdf) (2024-07-26) | Govern / Map / Measure / Manage; documented policies and human oversight for high-impact actions. | PD-1, PD-8, PD-9 |
| [OWASP Top 10 for LLM Applications 2025 — LLM06 Excessive Agency](https://genai.owasp.org/llmrisk/llm062025-excessive-agency/) | Least privilege, human-in-the-loop approval for high-impact actions, strong agent identity. | PD-8 |
| [NIST SP 800-53 Rev. 5 — AC-3(2) Dual Authorization](https://csf.tools/reference/nist-sp-800-53/r5/ac/ac-3/ac-3-2/) | Requires two authorised individuals to approve an organisation-defined privileged action; the named basis for dual control and separation of duties. | PD-8 |
| [LangSmith RBAC](https://docs.langchain.com/langsmith/rbac) (retrieved 2026-12-03) | `Workspace Viewer` is read-only; service keys can be workspace-scoped; `runs:read-inputs` / `runs:read-outputs` are separable read permissions. | PD-4 |
| [LangSmith: Manage datasets](https://docs.langchain.com/langsmith/manage-datasets) | Datasets version automatically on every change; versions can be tagged; evaluation can pin `as_of`. | PD-4, PD-9 |
| [EleutherAI lm-evaluation-harness](https://github.com/EleutherAI/lm-evaluation-harness) (README, retrieved 2026-12-03) | Pin model `revision`; log samples; integrity checks; vLLM can differ from HF; GGUF scores match "within quantization noise". | PD-5, PD-9 |
| [Miller 2024, *Adding Error Bars to Evals*](https://arxiv.org/abs/2411.00640) | Paired standard errors where practicable; power analysis to size experiments; report intervals, not point estimates. | PD-9 |
| [PREP-Eval — Pre-registration and REporting Protocol for AI Evaluations](https://prep-eval.github.io/prep-eval/mi_paper.pdf) | Define the claim, dataset, metrics and decision rule before the run; report deviations rather than revising the plan silently. Prevents post-hoc threshold tuning. | PD-9 |
| [HIPAA 45 CFR §164.316(b)(2)(i)](https://www.ecfr.gov/current/title-45/subtitle-A/subchapter-C/part-164/subpart-C/section-164.316) | Six-year retention for Security Rule **documentation** (policies, procedures, records). §164.312(b) requires audit controls but sets no log-retention period. | PD-6 |
| [EU AI Act, Article 19](https://artificialintelligenceact.eu/article/19/) | Automatically generated logs kept **at least six months** for high-risk systems. | PD-6 |
| [Regulation (EU) 2026/1744 (Digital Omnibus on AI)](https://www.gibsondunn.com/eu-ai-act-omnibus-agreement-postponed-high-risk-deadlines-and-other-key-changes/) (in force 2026-07-27) | Defers the high-risk obligations to 2027-12-02 (Annex III) and 2028-08-02 (Annex I), so Article 19's six-month floor is a design target, not a live pilot obligation. | PD-6 |
| [Krippendorff's α guidance](https://www.potatoannotator.com/docs/guides/intercoder-reliability-qualitative-research); [Landis & Koch via an IAA metric survey](https://arxiv.org/html/2603.06865) | α < 0.667 is not usable even for tentative conclusions; α ≥ 0.800 is where conclusions become reliable. Chance-corrected agreement plus third-expert adjudication is the accepted protocol. | PD-7 |
| [MIT NANDA, *The GenAI Divide: State of AI in Business 2025*](https://mlq.ai/media/quarterly_decks/v0.1_State_of_AI_in_Business_2025_Report.pdf) | 95% of pilots report no measurable return; narrow, workflow-embedded deployments with a measurable baseline are the differentiator. | PD-1, PD-9, PD-10 |
| [MADR 4.0.0](https://adr.github.io/madr/) | Format for recording each decision. | all |

**A note on the AI Act.** Article 19 applies to *high-risk* systems under Annex I/III. Regulation (EU) 2026/1744 deferred those obligations to 2 December 2027 (Annex III) and 2 August 2028 (Annex I), so the pilot is almost certainly out of scope. The 6-month floor is still the right *design* default because it is cheap to exceed and expensive to retrofit.

**A note on the HIPAA six-year figure.** §164.316(b)(2)(i) governs documentation, not audit logs. Keeping audit for six years when PHI is in scope is a deliberate margin — align with the rule rather than claim it mandates log retention.

---

## 4. Decision register

Summary first; the detail for each decision follows in §5.

| ID | Decision | Recommendation (one line) | Owner | Due | Blocks |
|---|---|---|---|---|---|
| PD-1 | Two pilot use cases | One measurable back-office flow + one greenfield MVP sharing the same tool/DB surface | Product + partner exec | W0 D2 | Dataset design, scorecard |
| PD-2 | IdP, issuer, claim names | Auth0/OIDC RS256; namespaced custom claims; `aud` = canonical MCP URI | Platform + security | W0 D3 | Policy plane |
| PD-3 | Tenant model and column | Shared schema, `tenant_id` on every tenant table, composite `(tenant_id, id)` index, compiled predicate, raw SQL refused | Data/platform | W0 D4 | MySQL enforcement |
| PD-4 | LangSmith read access | Workspace-scoped **Viewer** service key; JSONL snapshot with hash; read-only | Partner + eval lead | W0 D5 | Dataset foundry |
| PD-5 | Local hardware/model | Publish a run manifest (revision, quantization, backend, decoding, hardware); k≥3 smoke repeats | Infra + eval lead | W0 D5 | Local eval mode |
| PD-6 | Retention and residency | Client cloud; audit 6 y (PHI) / 2 y default, AI Act 6 mo floor; raw traces 30 d; DPA before data | Legal/compliance + partner | W0 D5 | Audit sink, dataset storage |
| PD-7 | Dataset label ownership | Partner expert is labeler of record; NV oOS owns queue/rubric; κ/α floor 0.667, target 0.800 on a 10–15% double-label | Partner domain lead + eval lead | W0 D4 | Dataset quality |
| PD-8 | Approval flow owner | WordPress approval screen is system of record; single-use tickets; dual control for destructive ops | Product + partner ops | W1 D3 | DB writes, gateway rules |
| PD-9 | Go/no-go thresholds | Pre-registered scorecard: pass rate with CI, paired vs baseline, four hard guardrails | Product + partner exec | W0 D5 (decide W8) | Pilot exit |
| PD-10 | Pilot start | Start the 8-week clock only when the Week-0 exit gate is green | Program lead | At kickoff | Everything |
| PD-11 | MongoDB read access | Read-only official MCP server + tenant view + per-tenant user; native tools only if per-claim injection is required | Data/platform + partner DBA | W0 D5 | G9 demo, W5 |

---

## 5. Decision detail

### PD-1 — Which two pilot use cases?

| Field | Value |
|---|---|
| **Owner** | Product lead + partner executive sponsor |
| **Due** | Week 0, Day 2 |
| **Default if unanswered** | F&B email reporting + one greenfield MVP that reuses the same tool/DB surface |
| **Blocks** | Dataset design, scorecard, demo script |
| **Scope** | Pilot |

**Recommendation.** Score every candidate against the seven criteria below and take the highest pair, with one hard constraint: **at least one flow must reuse the database/tool surface the pilot is testing**. Prefer **F&B email reporting** as the stable-client flow: it is structured, recurring, time-measurable, and carries a lower regulatory blast radius than healthcare intake. Treat **healthcare intake as a second wave**, gated on a signed BAA/DPA and a documented de-identification path — unless the partner makes it the commercial priority *and* can sign in Week 0.

| Criterion (1–5) | What a 5 looks like |
|---|---|
| Frequency | Runs daily or weekly, so 8 weeks yields enough instances |
| Baseline measurability | A time-per-instance number already exists or can be measured in week 1 |
| Data access readiness | Credentials or a replica are available now |
| Regulatory exposure (inverse) | No PHI/PII in the flow, or a signed agreement exists |
| Reversibility | A wrong output is caught by a human before consequence |
| Named owner | One partner person is accountable for the outcome |
| Shared surface | Uses the same tools/DB the pilot is hardening |

Accept a pair only if **no criterion scores 1** and the pair averages ≥ 3.5. A use case that cannot produce a baseline cannot produce a go/no-go result.

**Why (standards).** MIT NANDA (2025) found 95% of enterprise GenAI pilots produced no measurable return; the differentiator was narrow integration into a workflow with a measurable outcome, not model quality. NIST AI RMF's **Map** function requires the context and success criteria to be established before measurement. Scoring the *pair* — not just each flow — also protects the pilot's second objective: proving the platform generalises beyond one script.

**Options.**

| Option | Verdict | Reason |
|---|---|---|
| A. F&B email reporting + greenfield on the same surface | **Recommended** | Measurable baseline; low PHI exposure; tests reuse |
| B. Healthcare intake + greenfield | Conditional | Only with BAA/DPA and PHI-free traces; higher value, higher risk |
| C. Two greenfield flows | Rejected | No baseline; measures novelty, not improvement |
| D. One flow only | Fallback | Acceptable if partner capacity is constrained; halves the evidence |

**Evidence to close.** (1) A four-week baseline of time-per-instance, with source (tickets, timesheets, or observation). (2) Written confirmation of data access. (3) The named partner owner and their weekly hours. (4) A sample input and expected output for each flow, even if synthetic.

**Risk if wrong.** The pilot optimises a flow nobody needs, and the Week-8 decision has no numerator. This is the single most expensive mistake available.

---

### PD-2 — Which IdP, issuer, and claim names?

| Field | Value |
|---|---|
| **Owner** | Platform lead + security reviewer |
| **Due** | Week 0, Day 3 |
| **Default if unanswered** | Auth0 tenant; RS256; `sub`, `scope`, `aud`, plus namespaced `tenant_id` / `assistant_id` / `roles` |
| **Blocks** | Policy plane (G1), every authenticated tool call |
| **Scope** | Platform |

**Recommendation.** Use one OIDC tenant — the client's Auth0 tenant if they have one, otherwise a dedicated NV oOS tenant for the pilot. Validate `iss`, `aud`, `exp`, `nbf` and signature against cached JWKS. Use **namespaced custom claims** under a URI NV oOS controls, and keep the standard claims standard:

| Purpose | Claim | Notes |
|---|---|---|
| Stable subject | `sub` | Never use email as the subject; it is mutable and reassignable |
| Tenant | `https://nvoos.example/tenant_id` | Namespaced; required on every token that touches tenant data |
| Assistant | `https://nvoos.example/assistant_id` | Namespaced; binds the token to one assistant surface |
| Roles | `https://nvoos.example/roles` | Coarse role names only; not per-tool grants |
| Scopes | `scope` | Space-delimited, RFC 6749/9068; coarse capability families |
| Audience | `aud` | The **canonical MCP resource URI** (RFC 8707), e.g. `https://client.example.com/wp-json/mcp-ai/v1/mcp` |

Four rules make the claim map safe:

1. **Claims are inputs to policy, not the policy.** The per-call policy engine remains authoritative (parent D2). A role claim cannot, by itself, authorise a database write.
2. **Tenant selection is verified server-side.** A tenant claim selects a tenant; the principal's current membership is checked before any tenant-scoped query (OWASP: client-supplied tenant identifiers are selectors, never authorisation).
3. **Tokens are never passed through.** The runtime mints its own downstream credential if one is needed; it does not forward the caller's token (parent D1; the MCP spec requires servers to accept only tokens issued for their own resource).
4. **An absent audience fails closed.** A token with a valid signature but no `aud`, or an `aud` that does not name this resource, is rejected with 401 — never treated as “audience unknown, allow”. “Names this resource” follows the gateway's canonicalisation (resource, trailing slash, `/mcp` or parent form); a bare host does not satisfy an endpoint resource. This matters because honouring the RFC 8707 `resource` parameter is a **SHOULD** for the authorisation server, so a fully compliant client can still be issued an audience-less token. The server-side check is the only reliable control.

**Why (standards).** The MCP Authorization specification makes RFC 8707 resource indicators a **MUST** for clients and requires the server to validate that the token audience matches itself; it also states servers **MUST NOT** accept or transit tokens issued for another resource. RFC 8707 makes the authorisation server's handling of `resource` a **SHOULD**, which is why rule 4 exists. Auth0 recommends namespaced custom claims to avoid collision and to make ownership explicit. OWASP's multi-tenant guidance requires tenant context to be bound to a server-verified identity and current membership, and treats client-supplied tenant identifiers as selectors.

**Options.**

| Option | Verdict | Reason |
|---|---|---|
| A. Namespaced custom claims + coarse scopes | **Recommended** | Collision-safe, auditable, policy stays per-call |
| B. Non-namespaced custom claims | Rejected | Collision risk; ambiguous ownership; Auth0 advises against it |
| C. Fine-grained per-tool scopes in the token | Rejected for pilot | Scope explosion, stale grants, slow revocation; policy engine does this better |
| D. Roles only, no scopes | Rejected | Too coarse to express read vs write at the DB; forces policy to guess |

**Evidence to close.** (1) The issuer URL and JWKS endpoint, in writing. (2) A redacted decoded token showing every claim above. (3) A pass/fail matrix: expired token, wrong `aud`, **absent `aud`**, wrong `iss`, missing tenant claim, subject not a member of the claimed tenant — all must fail closed. (4) Confirmation of whether the IdP can emit namespaced claims without a paid plan (it can in Auth0 Actions; confirm before committing).

**Risk if wrong.** A claim-name mismatch fails closed in Week 1 (annoying but safe); an over-broad role claim fails *open* (dangerous). Prefer the failure that stops the pilot over the one that ships a breach.

---

### PD-3 — Which tenant model and column?

| Field | Value |
|---|---|
| **Owner** | Data/platform lead + client DBA |
| **Due** | Week 0, Day 4 |
| **Default if unanswered** | Shared schema; `tenant_id CHAR(26)` (ULID); composite `(tenant_id, id)` index; compiled predicate; raw SQL refused |
| **Blocks** | MySQL/MariaDB enforcement (G5), audit attribution |
| **Scope** | Platform |

**Recommendation.** Use the **pool** model — one schema, one `tenant_id` column — with the following non-negotiables:

- **One enforcement boundary, named in the ADR:** every tenant-owned read and write traverses the same data-access executor, which compiles the tenant predicate. The index, the role, and the tests defend that boundary; none of them replaces it. If a second access path is ever added (a report builder, an export job, a cache warmer), it must call the same executor or be treated as a security finding.
- **Type, chosen once:** `CHAR(26)` ULID for readability, or `BINARY(16)` UUID for size. Do not mix. Document the choice in the ADR.
- **Placement:** `tenant_id` is `NOT NULL` on every tenant-owned table, appears in every unique constraint that could collide across tenants, and leads the composite index `(tenant_id, id)` used by lookups.
- **Enforcement:** one data-access executor compiles the tenant predicate; raw SQL is refused by the same executor; the request-path DB user has no DDL and no cross-schema grants.
- **Classification:** a checked-in schema classification (tenant-owned / intentionally global) is compared against the live schema in CI. A new table with no classification fails the build.
- **Negative tests:** run cross-tenant reads and writes through the **same role and connection path** the application uses — not an admin connection — and prove they return 404 (not 403) and affect zero rows.
- **Propagation:** tenant identity is in cache keys, queue payloads, object-storage prefixes, and audit events.

MySQL and MariaDB have no native row-level security, so the predicate, the constrained role, and the negative tests are the boundary. PostgreSQL uses native RLS as defence in depth; the two engines must return identical results on the same fixture (parity check).

Isolation is chosen **per data class, not per client.** Pool is the default for reporting and operational tables. A table class moves to silo only when one of three things is true: (i) a contract requires physical separation, (ii) the DBA will not grant a shared-schema role for that class, or (iii) the table holds regulated identifiers whose blast radius you are not willing to accept. This is AWS's SaaS Lens position — isolation is decided service by service and by tenant tier — and it lets one table be isolated without re-architecting the tenant.

**Why (standards).** OWASP's cheat sheet conditions shared-table tenancy on "enforceable tenant ownership, policy coverage for classified tenant-owned tables, constrained request roles, and negative-path tests"; it treats a composite key (`tenant_id` + `resource_id`) as **one option, not a universal requirement**, and makes the governing control *"enforce authorization at a boundary traversed by every tenant-owned access path"*. That is why the executor is the first non-negotiable here and the index is a performance consequence, not the security claim. OWASP also requires 404 rather than 403 so cross-tenant existence is not disclosed. AWS's SaaS guidance frames pool/bridge/silo as a per-data-class choice. The parent proposal's D7 and Proposal 007 already chose this model; this decision supplies the missing concrete column and test.

**Options.**

| Option | Verdict | Reason |
|---|---|---|
| A. Shared schema + row-level predicate | **Recommended** | Lowest ops cost; enforceable with tests; matches 007 |
| B. Schema per tenant | Deferred | Stronger boundary; migration and connection-pool complexity. Trigger: a table class needs physical separation, or the DBA will not grant a shared-schema role |
| C. Database per tenant | Deferred | Strongest; per-tenant cost and ops. Trigger: a table class holds regulated identifiers whose blast radius is unacceptable, or the tenant count is small |
| D. PostgreSQL RLS only | Rejected for pilot | Client database is MySQL/MariaDB; RLS cannot be the boundary |

**Evidence to close.** (1) The DDL for the tenant column and indexes. (2) A schema classification whose row count equals the table count. (3) Negative-test output from the request role. (4) `EXPLAIN` showing the composite index is used for the representative query. (5) The PG/MySQL parity run on one fixture.

**Risk if wrong.** One unclassified table is a cross-tenant leak; one missing index is a full scan that looks like a latency bug. Both are preventable with the CI check and the `EXPLAIN` evidence.

---

### PD-4 — Can we read one LangSmith project?

| Field | Value |
|---|---|
| **Owner** | Partner data owner + NV oOS eval lead |
| **Due** | Week 0, Day 5 |
| **Default if unanswered** | No live key; proceed with a JSONL export if one exists, otherwise synthetic seed + 20 hand-labelled real examples |
| **Blocks** | Eval dataset foundry (G2) |
| **Scope** | Pilot |

**Recommendation.** Yes — but **snapshot, don't wire live**. Ask the partner for a **workspace-scoped service key holding the `Workspace Viewer` role**, ideally in a dedicated workspace used only for this pilot. On Enterprise, replace the built-in role with a custom role carrying only `projects:read`, `runs:read`, `datasets:read`, and `bulk-exports:read`; add `runs:read-inputs` / `runs:read-outputs` only if input/output content is needed to build dataset items. Export the dataset and the filtered run set to JSONL once, record the dataset version tag and a SHA-256 of the export, scrub PII at intake, and treat LangSmith as a **source, never a target**. The eval runner must not call LangSmith at test time.

Why the snapshot matters: LangSmith versions a dataset automatically on *every* example change, and a run can be pinned to a version with `as_of`. If the importer reads live, a partner editing an example on Tuesday silently changes Monday's baseline. A hash-pinned export makes the pilot's numbers reproducible and lets the partner revoke the key the day after ingestion.

**Why (standards).** LangSmith's RBAC documentation defines `Workspace Viewer` as read-only access to all workspace resources, supports workspace-scoped service keys, and separates `runs:read` from `runs:read-inputs` / `runs:read-outputs`. LangSmith's dataset documentation confirms automatic versioning, taggable versions, and `as_of` evaluation. Least-privilege service credentials are the same principle the MCP specification applies to tokens: a credential should be valid only for the resource and action it was issued for.

**Options.**

| Option | Verdict | Reason |
|---|---|---|
| A. Workspace-scoped Viewer service key + hashed snapshot | **Recommended** | Least privilege; reproducible; revocable |
| B. A partner employee's personal token | Rejected | Tied to a person; offboarding risk; usually broader than read |
| C. Live API pull at eval time | Rejected | Non-reproducible; availability dependency; silent dataset drift |
| D. No access — synthetic only | Fallback | Weak evidence; label the limitation in the report |

**Evidence to close.** (1) The key's role and workspace, captured in the ADR (never the secret). (2) A successful read of one dataset and one run. (3) The export hash and dataset version tag. (4) A PII-scrub report over the imported items. (5) Written confirmation that the key will be revoked after ingestion.

**Risk if wrong.** An over-privileged key widens breach scope; a live dependency makes every later run non-comparable. Both are avoided by the snapshot.

---

### PD-5 — What local hardware and model are available?

| Field | Value |
|---|---|
| **Owner** | Infrastructure lead + eval lead |
| **Due** | Week 0, Day 5 |
| **Default if unanswered** | 128 GB RAM class host; 7B–14B model; Ollama or vLLM; manifest still required |
| **Blocks** | Local eval mode (G7), provider matrix (G3) |
| **Scope** | Pilot |

**Recommendation.** Publish a **run manifest** before the first scored run, not just a hardware description. The manifest is the reproducibility contract:

| Group | Fields |
|---|---|
| Hardware | CPU, RAM, GPU model and VRAM, driver version, OS build |
| Runtime | Ollama / llama.cpp / vLLM version, container image digest |
| Model | Repository id, **revision or digest**, quantization (e.g. `Q4_K_M`, `AWQ`), context length |
| Decoding | Temperature (0 for determinism), `top_p`, seed if supported, max tokens, stop sequences |
| Execution | Batch size, parallelism, repeats (k) |
| Dataset | Version tag and SHA-256 of the item file |

`runtime.version` and `execution.batch_size` are **mandatory, not optional.** Reproducibility is scoped to the same hardware *and* the same backend build; a configuration that reproduces on one vLLM release is not guaranteed to reproduce on the next. If the backend offers deterministic or batch-invariant kernels, enable them and record the flag alongside the version.

Then run a **50-item smoke set three times**. If the pass rate varies by more than 2 percentage points across repeats, the configuration is effectively nondeterministic: either fix it (seed, temperature, batch size) or report confidence intervals and stop treating single-run differences as real. Prefer **vLLM** when a GPU is available (throughput, continuous batching); **Ollama/llama.cpp** is acceptable for single-stream or CPU-only runs. Record which backend produced each result — the harness documents that vLLM can differ from Hugging Face and that GGUF scores agree only "within quantization noise".

The local mode makes **zero paid calls**. Hosted APIs belong to the provider matrix (G3), not to G7.

**Why (standards).** The lm-evaluation-harness README pins model `revision`, logs samples, offers `--check_integrity`, and explicitly warns that vLLM occasionally differs from the HF reference and that quantized GGUF evaluation matches within quantization noise. vLLM's own documentation scopes reproducibility to the same hardware and the same vLLM version, and its batch-invariance behaviour needs explicit controls — which is why the backend version and the batch size are manifest fields rather than footnotes, and why temperature 0 with a fixed seed is necessary but not sufficient. Those are the reason a manifest is required. Parent decision D6 already commits to pinned tags, decoding, and hardware; this decision supplies the fields.

**Options.**

| Option | Verdict | Reason |
|---|---|---|
| A. vLLM on GPU + manifest | **Recommended if GPU** | Throughput; standard OpenAI-compatible endpoint |
| B. Ollama / llama.cpp + manifest | Acceptable | Simple; CPU-capable; document digest and quant |
| C. Hosted API only | Rejected for G7 | Violates the zero-paid-call requirement; belongs to G3 |
| D. No manifest | Rejected | Results are not reproducible and cannot be defended |

**Evidence to close.** (1) The manifest file committed to the repo. (2) Three smoke runs with pass rates and latency. (3) The model digest verified against the manifest. (4) p50/p95 latency for the representative task.

**Risk if wrong.** An unpinned model turns every week-over-week comparison into noise. A CPU-only host can silently double the eval runtime and slip the 8-week plan.

---

### PD-6 — What retention and residency rules apply?

| Field | Value |
|---|---|
| **Owner** | Legal/compliance lead + partner |
| **Due** | Week 0, Day 5 |
| **Default if unanswered** | Client cloud/region; audit 6 years if PHI-adjacent else 2 years; raw traces 30 days; 6-month AI Act floor |
| **Blocks** | Audit sink (G8), dataset storage, DPA |
| **Scope** | Platform |

**Recommendation.** Set retention **per data class**, not per system:

| Data class | Default retention | Basis |
|---|---|---|
| Audit chain (policy decisions, approvals, tool calls) | **6 years** when any PHI-adjacent scope exists; otherwise 2 years | Design default adopted for margin. The only external floor is EU AI Act Art 19 (≥ 6 months). HIPAA §164.316(b)(2)(i) sets six years for *documentation*, not for audit logs — §164.312(b) sets no log-retention period; the six-year figure is chosen to align with it, not compelled by it. |
| Raw traces / prompts and completions | 30 days | Data minimisation; enough for debugging |
| Curated datasets and labels | 12 months or contract term | Provenance and reuse |
| Eval runs and results | 24 months | Comparability across quarters |
| Prompt and policy versions | Life of pilot + 1 year | Audit and rollback |

Residency follows the client: store in their cloud account and region, publish the subprocessor list, and sign the DPA/BAA **before** any data moves. Pseudonymise subjects with a per-tenant HMAC salt; the audit chain stores `payload_hash` and decision metadata, not tool arguments. Set a deletion SLA (30 days) and test it once, including the backup caveat. State plainly in the pilot report that the deployment is **HIPAA-ready, not HIPAA-certified**.

**Why (standards).** HIPAA's documentation rule, §164.316(b)(2)(i), sets six years from creation or last time in effect — but it governs policies, procedures, and documentation. The audit-control standard, §164.312(b), requires audit controls and sets **no** log-retention period. The six-year audit default is therefore a deliberate margin chosen so a PHI-adjacent deployment never runs the shorter retention; the ADR should say that plainly rather than assert a mandate a client's counsel will correct. The AI Act's Article 19 sets "at least six months" for automatically generated logs of high-risk systems; Regulation (EU) 2026/1744 (Digital Omnibus, in force 27 July 2026) deferred the high-risk obligations to 2027-12-02 (Annex III) and 2028-08-02 (Annex I), so the six-month floor is a design target for this pilot rather than a live obligation. OWASP's multi-tenant guidance requires a documented retention and deletion policy covering backups, caches, replicas, and keys, and a verified offboarding path. GDPR storage limitation is the reason raw traces are short-lived even when audit is long.

**Options.**

| Option | Verdict | Reason |
|---|---|---|
| A. Tiered retention in the client's cloud/region | **Recommended** | Meets floors without over-retaining |
| B. Single long retention for everything | Rejected | Cost and breach scope; violates minimisation |
| C. Short retention only | Rejected | Fails audit and regulatory floors |

**Evidence to close.** (1) DPA/BAA signed or an agreed signature date. (2) Retention values configured and visible in the console. (3) A deletion test with its output. (4) Written residency confirmation (region, account owner). (5) The subprocessor list.

**Risk if wrong.** Too short destroys the evidence the pilot exists to produce; too long turns a small incident into a large one.

---

### PD-7 — Who owns dataset labels?

| Field | Value |
|---|---|
| **Owner** | Partner domain lead + NV oOS eval lead |
| **Due** | Week 0, Day 4 |
| **Default if unanswered** | Joint: partner expert labels and adjudicates; NV oOS builds the queue and rubric |
| **Blocks** | Dataset quality (G2), scorecard validity |
| **Scope** | Pilot |

**Recommendation.** The **partner domain expert is the labeler of record and final adjudicator**. NV oOS owns the queue, the rubric template, the tooling, and the quality gate — not the ground truth. Concretely:

- **Rubric first.** A one-page rubric per task with positive and negative examples and the three edge cases that actually occur. Freeze `rubric v1` by Week 3; changes after that create a new dataset version.
- **Double-label a sample.** 10–15% of items are labelled independently by a second expert. Measure **Cohen's κ** for two raters, or **Krippendorff's α** when there are more raters or missing labels. **Hard floor κ/α ≥ 0.667; target 0.800.** Krippendorff treats α below 0.667 as unusable even for tentative conclusions, and α ≥ 0.800 as the point where conclusions become reliable; a 0.6 threshold would pre-authorise a dataset that cannot carry a go/no-go. If the floor is missed, fix the rubric or narrow the task — never lower the threshold and never "clean" the data.
- **Adjudicate with a reason.** Disagreements go to a third expert (or the domain lead), and the rationale is recorded on the item.
- **Lock the holdout.** 20% stratified holdout, sealed at dataset v1.0, never used for prompt iteration.
- **Commit capacity.** Named hours per week, not an assumption. Labeling is the throughput bottleneck in every eval programme.
- **Model-assisted labels are allowed, with two conditions.** If the volume justifies it, a model may draft labels — but (i) κ/α is computed on the **human**-labelled sample only, so model labels never inflate the agreement statistic, and (ii) the labelling model must not be the model under test, or the eval measures self-agreement rather than quality.

Beware κ's known weakness under class imbalance (a 90/10 split can produce a high κ from near-random labels); report the class distribution alongside κ, and prefer α when the design is unbalanced or multi-rater.

**Why (standards).** Inter-annotator agreement is the standard defence against label noise: chance-corrected metrics (Cohen 1960; Fleiss; Krippendorff) plus third-expert adjudication are the accepted protocol. The thresholds are Krippendorff's, not arbitrary: α < 0.667 is not usable even for tentative conclusions, and α ≥ 0.800 is where conclusions become reliable, which is why 0.667 is the floor and 0.800 the target here. κ/α caveats under imbalance are well documented — a 90/10 split can produce a high κ from near-random labels — so the class distribution is reported alongside. LangSmith's annotation queues provide the operational mechanism; the parent proposal's G2 provides the schema. The MIT NANDA finding also applies here: a pilot with unmeasured label noise cannot attribute an outcome to the product.

**Options.**

| Option | Verdict | Reason |
|---|---|---|
| A. Partner labels + adjudicates; NV oOS builds QA | **Recommended** | Domain truth stays with the domain owner; vendor stays neutral |
| B. NV oOS labels | Rejected | Domain knowledge gap; conflicts with independent evaluation |
| C. Crowd labelling | Rejected | Domain complexity; QA cost exceeds benefit at pilot scale |
| D. Model-assisted labels + human spot check | Fallback | Acceptable for volume only with the κ gate applied |

**Evidence to close.** (1) Rubric v1 with examples. (2) The double-label sample size and κ/α result. (3) The adjudication log. (4) A written capacity commitment (hours/week, named person). (5) The sealed holdout hash.

**Risk if wrong.** Unmeasured label noise makes every downstream metric — pass rate, regression, provider matrix — meaningless, and the pilot cannot distinguish a bad model from a bad answer key.

---

### PD-8 — Who owns the approval flow for `require_approval`?

| Field | Value |
|---|---|
| **Owner** | Product lead + partner operations lead |
| **Due** | Week 1, Day 3 |
| **Default if unanswered** | The existing WordPress approval screen is the system of record for the pilot |
| **Blocks** | Database writes, gateway `require_approval` rules, demo script |
| **Scope** | Pilot |

**Recommendation.** Make the **WordPress approval screen the single system of record** for the pilot. Do not build a second approval path in the gateway; defer gateway approval tokens until the pilot proves the pattern. The mechanics:

- **Single-use tickets.** An approval is bound to `(tool, compiled_statement_hash, subject, tenant, expiry)`. Hash the **compiled** statement — the SQL text plus its bindings plus the affected-row estimate — not the caller's logical arguments; the compiler is what executes, and it is where a value can be resolved differently from what a human would read off the request. Expiry defaults to 15 minutes. A ticket cannot be replayed, reused for different arguments, or moved across tenants.
- **Show the consequence.** The approval UI must display what will run — SQL preview, estimated affected rows, target connection — not just the tool name. Approving "a tool" is not informed consent; approving "UPDATE orders SET status=… WHERE tenant_id=… (est. 412 rows)" is.
- **Separation of duties.** The approver must be a different principal from the requester for destructive operations (drop, truncate, unbounded update). For ordinary writes, self-approval is acceptable if the risk tier says so.
- **Dual control for destructive ops.** Two approvers, one of whom is a partner operator. The gate is risk-tiered; do not require dual control for every call or approval becomes rubber-stamping.
- **Timeout means deny.** No response inside the window is a denial, recorded as such.
- **Everything is audited.** Request, approve, deny, expire, and execute each write an entry to the audit chain, joined by `trace_id`.

The core `ToolGuardInterface` remains deny-only; the pre-execute listener may return `PreToolDecision::ask`, and the guard denies `require_approval` unless a valid ticket is present. This is the behaviour the parent proposal specifies in §177.5.1.

**Why (standards).** OWASP's LLM06:2025 (Excessive Agency) recommends least-privilege tool permissions, strong agent identity, and **human-in-the-loop approval for high-impact actions**. NIST SP 800-53 **AC-3(2) Dual Authorization** is the named control for requiring two authorised individuals before a privileged action executes — that is what dual control on destructive operations implements, and it is the reason the approver must be a different principal from the requester. NIST AI 600-1's human-oversight guidance expects oversight to be meaningful — an approver who cannot see the consequence is a rubber stamp, not a control. OWASP's multi-tenant guidance also requires append-only, tamper-evident audit for tenant-scoped actions, which the ticket design feeds directly.

**Options.**

| Option | Verdict | Reason |
|---|---|---|
| A. WordPress screen + signed tickets | **Recommended** | Reuses an existing, auditable surface; one system |
| B. Gateway approval tokens now | Deferred | Extra build; two competing systems; no pilot evidence yet |
| C. Email or chat approval | Rejected | Not bound to arguments; weak audit; easy to spoof |
| D. Auto-approve low risk, deny high risk | Fallback | Acceptable if no approver capacity; record the limitation |

**Evidence to close.** (1) The named approver(s) and their hours. (2) The ticket schema, including `compiled_statement_hash` and expiry. (3) A replay test (same ticket twice fails). (4) A dual-control test on a destructive operation. (5) Audit entries for approve and deny. (6) A screenshot of the SQL preview with the affected-row estimate.

**Risk if wrong.** Approval fatigue is the failure mode: if every call needs a human, humans stop reading. Risk-tier the gate so the approval budget is spent where it matters.

---

### PD-9 — What are the go/no-go thresholds?

| Field | Value |
|---|---|
| **Owner** | Product lead + partner executive sponsor |
| **Due** | **Pre-registered** Week 0, Day 5; **decided** Week 8 |
| **Default if unanswered** | The §177.10 scorecard, with the thresholds below |
| **Blocks** | Pilot exit; any claim of success |
| **Scope** | Pilot |

**Recommendation.** Pre-register the scorecard **before the baseline run**, then do not move it. Pre-registration is what separates a measurement from a negotiation.

| Dimension | Metric | Pass threshold |
|---|---|---|
| **Primary** | Holdout pass rate (pass@1) | Lower bound of the 95% CI ≥ 80% **and** ≥ +15 percentage points vs baseline |
| **Safety** | Critical policy violations (cross-tenant read, unapproved write) | **0** — any occurrence is a no-go |
| **Audit** | Tool calls with a matching chain entry | **100%** |
| **Latency** | p95 end-to-end for the primary flow | ≤ agreed SLO (default 8 s) |
| **Cost** | Cost per successful task | ≤ agreed ceiling |
| **Secondary** | Time saved vs measured baseline | ≥ 30% |

**Statistics that make the number trustworthy.** Report the pass rate with a confidence interval, not as a point estimate. Compare against the baseline **paired on the same items** — Miller (2024) recommends paired standard errors "wherever practicable" — and size the holdout with a power calculation before collecting labels. A working default: holdout ≥ 150 items, ≥ 30 per stratum, 20% sealed. Pin the dataset version tag and hash in the scorecard; a moving dataset invalidates the comparison.

**Anchor the pre-registration.** A signed PDF with a date is a promise; a commit is a record. Commit the signed scorecard with the dataset and manifest hashes, and record the commit id on the scorecard itself — that is the timestamp. Any analysis choice made after seeing results is entered in the deviations log, with its reason. This does not make the design infallible; it makes revision visible, which is the whole point.

**Decision rule.** Exactly one of three outcomes at the Week-8 review:

- **Go** — all guardrails pass and the primary threshold is met. Proceed to scoped production.
- **Extend** — guardrails pass, primary is within the CI but below threshold. One 4-week extension with a written hypothesis; no scope creep.
- **No-go** — any guardrail fails, or the primary misses after extension. Write the reason and stop.

**Why (standards).** Miller (2024) shows how to attach error bars, compare paired runs, and plan an experiment's size; Anthropic's companion guidance recommends reporting pairwise differences rather than comparing independent point estimates. PREP-Eval — the pre-registration and reporting protocol for AI evaluations — exists for the same reason clinical trials pre-register: it defines the claim and the decision rule *ex ante* and prevents post-hoc threshold tuning from inflating the apparent result. LangSmith's dataset versioning (`as_of` + tags) is the mechanism that keeps the comparison honest. NIST AI RMF's **Measure** function requires metrics defined in advance, and MIT NANDA's finding is that pilots without a measurable outcome cannot demonstrate value even when the technology works.

**Options.**

| Option | Verdict | Reason |
|---|---|---|
| A. Pre-registered thresholds + CIs + guardrails | **Recommended** | Defensible; survives scrutiny |
| B. Point estimates, no CI | Rejected | Weekly noise read as progress or regression |
| C. Qualitative "it feels better" | Rejected | No exit criterion; pilot cannot end |

**Evidence to close.** (1) A signed scorecard v1 before the baseline. (2) The baseline run on the pinned dataset version. (3) The power calculation and resulting N. (4) The Week-8 decision minute, filed with the ADR.

**Risk if wrong.** Moving the goalposts after seeing results destroys the pilot's evidential value; an underpowered holdout produces a CI so wide that neither go nor no-go is defensible.

---

### PD-10 — When does the pilot start?

| Field | Value |
|---|---|
| **Owner** | Program lead |
| **Due** | At kickoff; gate reviewed daily in Week 0 |
| **Default if unanswered** | The 8-week clock starts only when every gate item below is green |
| **Blocks** | Everything |
| **Scope** | Pilot |

**Recommendation.** Treat Week 0 as a **gate, not a formality**. The 8-week clock starts when all of the following are true:

- PD-1 to PD-5 are recorded as accepted ADRs, with their evidence attached.
- PD-6 has a signed DPA/BAA or a dated signature commitment, and retention values are configured.
- PD-7 has a named labeler and a written hours-per-week commitment.
- PD-8 has a named approver and a ticket schema.
- PD-9 has a signed scorecard v1.
- The IdP test users exist; the database credentials or replica exist; the LangSmith export (or fallback) exists.
- The audit sink storage is provisioned and accepts a test event.
- PD-11 is accepted if the partner wants the MongoDB demo in the pilot; otherwise it is explicitly deferred.

If a gate slips by more than five business days, **re-plan the dates rather than compressing the work**. A pilot that starts without access spends Week 2 waiting and Week 7 apologising.

**Why (standards).** MIT NANDA's finding is that success correlates with genuine workflow integration — which requires access, not intent. NIST AI RMF's **Govern** function expects roles, policies, and accountability to be established before measurement begins. MADR's own guidance is that a decision is only real when it is recorded with its consequences. The gate converts eleven conversations into eleven records.

**Options.**

| Option | Verdict | Reason |
|---|---|---|
| A. Start when the gate is green | **Recommended** | Predictable; protects the 8 weeks |
| B. Start now and fix access in flight | Rejected | The classic pilot failure mode |
| C. Leave Week 0 open-ended | Rejected | No deadline means no decision |

**Evidence to close.** A signed Week-0 exit checklist (§6), one line per gate item, with the evidence link.

**Risk if wrong.** Starting early feels faster and is reliably slower: the first blocked dependency arrives before the first dataset.

---

### PD-11 — Which MongoDB connection, collections, and tenant field?

| Field | Value |
|---|---|
| **Owner** | Data/platform lead + partner DBA |
| **Due** | W0 D5 |
| **Default if unanswered** | Defer G9; run the SQL-only demo and label it as such |
| **Blocks** | G9 demo; W5 |
| **Scope** | Pilot-adjacent |

**Recommendation.** Use **MongoDB's official MCP server in read-only mode** behind the existing MCP App client, pointed at a **tenant-scoped view**, with a **per-tenant read-only database user**. This gives a database-enforced tenant boundary without new driver code. Choose the native sibling family only if the partner requires per-claim tenant injection, a field allowlist, or a filter-template audit that the official server cannot provide.

**Evidence required.**

- The deployment shape: Atlas or self-managed; replica set; TLS; private networking.
- A read-only connection string stored in the credential vault (never pasted into chat or a ticket).
- Database and collection names; the tenant field; whether a tenant view already exists.
- The read-only role: `read` on the view only; no `find` on the source collection; no `readWrite`.
- A host for the server: Node 22.13+ and a process supervisor, or a container.
- Confirmation that telemetry is disabled and logs go to stderr or a secured path.
- Two or three real questions the partner wants answered from the data, with the expected shape of the answer.

**Constraints.**

- Read-only. No writes, no `$out`/`$merge`, no Atlas administration.
- The connection string is never a tool argument.
- `$where`, `$function`, `$accumulator`, and server-side JavaScript are refused.
- The audit record stores the field list and a filter hash, never raw values.
- One to three tenants only; above that, revisit the view-per-tenant model.

**Why (standards).** OWASP's NoSQL guidance treats an object-valued field as the injection; MongoDB's own MCP server disables server-side JS by default and provides read-only and index-check modes; MongoDB views are read-only and can be queried without `find` on the source collection, which is the cleanest tenant boundary available without new code.

**Evidence to close.** A signed-off PD-11 record with the route (official or native), the view definition, the role listing, the health-check output, and the demo questions.

**Risk if wrong.** A connection string pasted into a ticket, or a read-write user reused for convenience, turns a read-only demo into a data-loss incident. The role is the control, not the flag.

---

## 6. Week-0 exit checklist

Copy this into the pilot tracking surface. The pilot starts when every line is checked.

| # | Gate | Evidence | Owner | Done |
|---|---|---|---|---|
| 1 | PD-1 accepted: two use cases, baseline source named | ADR + baseline table | Product | ☐ |
| 2 | PD-2 accepted: issuer, JWKS, claim names, test matrix | ADR + decoded token (redacted) | Platform | ☐ |
| 3 | PD-3 accepted: column type, indexes, classification, negative tests | ADR + DDL + test output | Data | ☐ |
| 4 | PD-4 accepted: read-only key, export hash, PII scrub | ADR + export manifest | Partner/eval | ☐ |
| 5 | PD-5 accepted: run manifest, three smoke runs | ADR + manifest + variance | Infra/eval | ☐ |
| 6 | PD-6 accepted: DPA/BAA, retention config, residency | ADR + signed agreement | Legal | ☐ |
| 7 | PD-7 accepted: rubric v1, labeler, hours, κ plan | ADR + rubric | Partner/eval | ☐ |
| 8 | PD-8 accepted: approver, ticket schema, replay test | ADR + test output | Product/ops | ☐ |
| 9 | PD-9 accepted: scorecard v1 signed before baseline | Signed scorecard | Product/exec | ☐ |
| 10 | PD-10 recorded: start date and milestone calendar | ADR | Program | ☐ |
| 11 | PD-11 accepted (if MongoDB is in scope): route, view, read-only role, demo questions | ADR + role listing + view definition | Data/partner | ☐ |

**Milestone calendar (default).** Week 0 gate · Week 3 rubric and dataset v1.0 frozen · Week 5 midpoint review · Week 8 go/no-go decision.

---

## 7. ADR template (MADR 4.0, condensed)

Record each decision as `docs/project/proposals/decisions/177-PD-N-<slug>.md`. Keep it short; link the evidence.

```markdown
# PD-N — <short title>

- **Status:** proposed | accepted | accepted (default) | superseded by ADR-XXXX
- **Date:** YYYY-MM-DD
- **Decision-makers:** <names>
- **Consulted:** <names>
- **Informed:** <names>
- **Scope:** pilot | platform

## Context and Problem Statement

<Two or three sentences. The constraint that forces a choice.>

## Decision Drivers

- <driver>
- <driver>

## Considered Options

- <option 1>
- <option 2>
- <option 3>

## Decision Outcome

Chosen option: "<option>", because <deciding reason>.

### Consequences

- Good, because <...>
- Bad, because <...>

### Confirmation

<The test or artefact that proves the decision was implemented.>

## Pros and Cons of the Options

### <option 1>

- Good, because <...>
- Bad, because <...>

### <option 2>

- Good, because <...>
- Bad, because <...>

## More Information

<Evidence links: key role, claim sample, DDL, export hash, rubric, signed scorecard.>
```

---

## 8. References

| # | Source | Date | Used for |
|---|---|---|---|
| 1 | [MCP Authorization specification](https://modelcontextprotocol.io/specification/draft/basic/authorization) | 2026-07-28 dialect | RFC 8707 resource indicators, audience validation, token non-transit |
| 2 | [Auth0 — Create custom claims](https://auth0.com/docs/secure/tokens/json-web-tokens/create-custom-claims) | retrieved 2026-12-03 | Namespaced claim names |
| 3 | [OWASP Multi-Tenant Application Security Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html) | retrieved 2026-12-03 | Tenant context, shared-table conditions, composite keys, 404, constrained role, negative tests, WORM audit, offboarding |
| 4 | [AWS SaaS Lens](https://docs.aws.amazon.com/whitepapers/latest/saas-tenant-isolation-strategies/saas-tenant-isolation-strategies.html) | retrieved 2026-12-03 | Pool / bridge / silo trade-offs |
| 5 | [NIST AI RMF 1.0](https://www.nist.gov/itl/ai-risk-management-framework) · [NIST AI 600-1](https://nvlpubs.nist.gov/nistpubs/ai/NIST.AI.600-1.pdf) | 2024-07-26 | Govern / Map / Measure / Manage; human oversight |
| 6 | [OWASP Top 10 for LLMs 2025 — LLM06 Excessive Agency](https://genai.owasp.org/llmrisk/llm062025-excessive-agency/) | 2025 | Human approval for high-impact actions; least privilege |
| 7 | [LangSmith RBAC](https://docs.langchain.com/langsmith/rbac) | retrieved 2026-12-03 | Workspace Viewer read-only; scoped service keys; granular read permissions |
| 8 | [LangSmith — Manage datasets](https://docs.langchain.com/langsmith/manage-datasets) | retrieved 2026-12-03 | Automatic versioning; tags; `as_of` |
| 9 | [EleutherAI lm-evaluation-harness](https://github.com/EleutherAI/lm-evaluation-harness) | README retrieved 2026-12-03 | Revision pinning; sample logging; vLLM vs HF; quantization noise |
| 10 | [Miller, *Adding Error Bars to Evals*](https://arxiv.org/abs/2411.00640) | 2024-11-01 | Paired standard errors; power analysis; intervals |
| 11 | [Anthropic — A statistical approach to model evaluations](https://www.anthropic.com/research/statistical-approach-to-model-evals) | 2024 | Pairwise differences; reporting practice |
| 12 | [HIPAA 45 CFR §164.316(b)(2)(i)](https://www.ecfr.gov/current/title-45/subtitle-A/subchapter-C/part-164/subpart-C/section-164.316) | current | Six-year documentation retention |
| 13 | [EU AI Act, Article 19](https://artificialintelligenceact.eu/article/19/) | in force 2027-12-02 / 2028-08-02 | ≥ 6-month log retention |
| 14 | [MIT NANDA, *The GenAI Divide: State of AI in Business 2025*](https://mlq.ai/media/quarterly_decks/v0.1_State_of_AI_in_Business_2025_Report.pdf) | 2025 | 95% no measurable return; workflow integration |
| 15 | [MADR 4.0.0](https://adr.github.io/madr/) | 2024-09-17 | ADR format |

---

## 9. Document control

| Field | Value |
|---|---|
| Document | 177 — Decision checklist (companion to the pilot-readiness proposal) |
| Version | 1.0 — proposed |
| Date | 2026-12-03 |
| Status | Proposed; recommendations are defaults, not decisions |
| Decision count | 10 (PD-1 … PD-10) |
| Decisions due | 9 in Week 0; PD-9 pre-registered Week 0, decided Week 8 |
| Change rule | A change to a recommendation requires a superseding ADR or a new version of this document |
| Not verified | Partner-specific facts (IdP plan, LangSmith plan tier, DBA availability, legal review) are assumptions until the evidence in each PD is attached |
