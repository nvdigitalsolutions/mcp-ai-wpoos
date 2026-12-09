# 177 — Pilot readiness: closing the eight P0 gaps from the 27 November working session

**Status:** **Proposed** (2026-12-03). Pilot-scoped, decision-ready. No production rollout is implied by this document.
**Decision owner:** Product + engineering lead for the partner pilot.
**Companions:** [`docs/reports/2026-12-03-followup-database-toolkit-harness-eval-ml.html`](../../reports/2026-12-03-followup-database-toolkit-harness-eval-ml.html) (the meeting follow-up and gap ledger) · [167](./167-database-toolkit-scoped-access-proposal.md) (database toolkit) · [176](./176-classical-ml-engine-gap-analysis-proposal.md) (ML engine) · [094](./094-mcp-gateway-policy-governance-proposal.md) (gateway policy) · [099](./099-chatgpt-oauth-mcp-connector-proposal.md) (MCP OAuth) · [156](./156-identity-decision.md) (identity surface) · [157](./157-oidc-sso-design.md) (OIDC SSO) · [159](./159-machine-principal-decision.md) (machine principals) · [174](./174-polyglot-boundary-and-cross-language-sdk-proposal.md) (polyglot boundary) · [007](./007-multi-tenant-database-isolation.md) (tenant isolation) · [164](./164-laravel-production-toolkit-parity-proposal.md) (Laravel parity)
**Surfaces (proposed):** `lib/core/src/Domain/Service/Policy/` and `Domain/ValueObject/Policy/` (new, pure policy engine) · `lib/core/src/Application/Tool/ClaimPolicyGuard.php` (new deny-only guard) · `includes/security/class-wp-mcp-ai-claim-policy.php` (new WordPress adapter) · `includes/rest/class-wp-mcp-ai-rest-authenticator.php` (extend claim context) · `addons/mcp-gateway/src/policy/` (claim-aware input) · `addons/pro/lib/database/src/Domain/Service/Database/` (MySQL/MariaDB tenant predicate) · `includes/database/` (tenant scope fields and parity tests) · `includes/measurement/eval/` (dataset foundry, matrix runner) · `addons/pro/includes/eval/` (Pro dataset UI/tools) · `lib/laravel-adapter/src/` (claim adapter, audit sink) · `examples/python-langgraph-agent/` (new) · `packages/nvoos-mcp-client-python/` (new, MIT)
**Related:** [149](./149-datasets-readiness-worksheet.md) (the word "datasets" already has a different meaning in this repo — that track is HuggingFace dataset tools, **not** eval datasets) · [153](./153-assistant-tenant-scope-decision.md) (assistant tenant scope) · [162](./162-file-storage-and-visibility.md) (export storage) · [166](./166-cross-language-documentation-contract-proposal.md) (cross-language docs) · [171](./171-bridge-product-architecture-proposal.md) (product boundary) · [173](./173-use-cases-database-toolkit-doc-enhancement-proposal.md) (database toolkit docs)

---

## 177.1 Executive summary

The 27 November working session produced a clear adoption test: **save time on at least one of four time sinks — prompts, eval datasets, API/tool wrapping, or per-call authorization — without forcing a harness swap.** The follow-up report scored every ask and found eight P0 gaps. This proposal turns those eight gaps into one pilot-scoped program, and adds a ninth, **pilot-adjacent** gap: the partner's primary datastore is MongoDB, so the pilot needs a defensible read-only MongoDB path (G9) that does not move the critical path.

The pilot is deliberately narrow:

| Dimension | Pilot scope |
|---|---|
| **Use cases** | One stable-client flow (healthcare intake or F&B email reporting) and one greenfield MVP flow |
| **Identity** | One OIDC/Auth0 tenant; RS256; JWKS; claims for `sub`, `roles`, `tenant_id`, `assistant_id` |
| **Database** | One client-owned MySQL/MariaDB database with a tenant column (PostgreSQL is the reference engine), plus **read-only** MongoDB for the partner's document store (pilot-adjacent, G9) |
| **Telemetry** | One LangSmith project exported read-only; OTLP/JSON ingest where available |
| **Local model** | One 7B–14B-class local model served over an OpenAI-compatible endpoint |
| **Runtime** | WordPress and Laravel both enforce the same policy; Python stays a client, per Proposal 174 |
| **Duration** | 8 weeks, four workstreams, one squad plus one domain expert |

The eight P0 gaps, restated as build items:

1. **G1 — Claim-aware policy plane.** Token validation exists. The missing layer is a normalized `PolicySubject` derived from claims, a declarative policy, and per-call enforcement at the gateway, REST route, tool guard, and database scope.
2. **G2 — Eval dataset foundry.** A versioned, schema-validated dataset pipeline that ingests traces, synthesizes cases, deduplicates, stratifies, queues review, and pins versions to eval runs.
3. **G3 — Provider matrix.** One suite run across providers and models with pass rate, cost, latency, confidence intervals, and a regression view.
4. **G4 — LangSmith/OTel ingest.** Read-only import of LangSmith datasets/runs and OTLP/JSON traces, with PII scrubbing and provenance.
5. **G5 — MySQL/MariaDB tenant enforcement.** Compiled tenant predicates for structured reads, refusal for raw SQL, index and parity checks.
6. **G6 — Python integration kit.** A thin MIT MCP client plus a LangGraph example; no Python runtime.
7. **G7 — Local eval mode.** Zero-paid-call suite runs with fixed model tags, decoding parameters, hardware manifest, and raw logs.
8. **G8 — WordPress external audit sink.** A tamper-evident, HMAC-chained, off-box audit trail that satisfies the gateway/Laravel pattern already in the repo.
9. **G9 — MongoDB read-only path (pilot-adjacent).** The partner's primary store is MongoDB. The pilot needs a read-only way to expose named collections to an assistant with a database-enforced tenant boundary, refused server-side JavaScript and write stages, and an auditable tool-call trail. The recommended route is MongoDB's own MCP server in read-only mode behind the existing MCP App client; a native sibling tool family is the fallback when per-claim tenant injection is contractually required.

**One-line recommendation:** build the policy plane and the eval data plane first, connect them to the existing database toolkit and MCP gateway, and prove the loop on one MySQL tenant and one LangSmith project before touching the harness. Add MongoDB as a read-only MCP App once PD-11 lands; do not build a Mongo adapter into the SQL toolkit.

**What this proposal does not do:** no Python runtime; **no MongoDB writes** (a read-only MongoDB path is pilot-adjacent — G9); no full HIPAA certification; no production multi-tenant rollout; no replacement of LangGraph or LangSmith; no dataset studio UI beyond a minimal review queue.

---

## 177.2 Problem statement

### 177.2.1 What the meeting established

The recording is paraphrased in the follow-up report. The engineering-relevant findings are:

1. **Prompts do not transfer between clients.** Most logic lives in the prompt, and the same prompt behaves differently across providers. The hard problem is “given a use case, what is the best starting prompt, and how do I improve it from data?”
2. **Eval datasets are the bottleneck.** The team has a harness (LangSmith) but the questions and correct answers are bespoke. Creating the data is the largest time cost.
3. **API/tool wrapping is repetitive.** Every client brings its own auth and API surface. Wrappers, scopes, and MCP connections are written and validated per project.
4. **Authorization is the sharp edge.** Permissions change per client, user, tool, and call. JWT claims must be checked dynamically. Allowed and refused actions must be audited. Logs cannot live only on the WordPress box. HIPAA/PHI rules apply.
5. **The runtime must fit the client.** Python + LangGraph + LangSmith today; clients dictate the stack; the platform must run in the client cloud; a harness swap is not an experiment the team will run.
6. **High-volume services are real.** The vitals example is hundreds to thousands of calls per minute; WordPress is not the runtime for that. Laravel is the intended stateless runtime.

### 177.2.2 What already shipped

The follow-up report verified three builds:

- **Database Toolkit (Proposal 167):** 13 tools, 4 SQL engines, named scopes, principals, capability tiers, row filters, masking, two-step writes, audit, exports, admin console.
- **Harness/Eval:** Layers A–J plus Meta-Harness, trace capture, artifact evolution, eval runner, run store, counterfactual runner, regression detector, prompt versions, annotation export, failure replay, fine-tune curriculum export.
- **ML layer (Proposal 176):** 8 classical estimators, preprocessing, CV, calibration (Platt/Isotonic), PSI drift, leakage detection, explainability, model cards, promotion gates, learned tool scorer, weekly outcome training.

These close the data-access and measurement halves of the problem. They do not close authorization, dataset creation, provider comparison, local eval, Python integration, or WordPress off-box audit.

### 177.2.3 The eight P0 gaps — and one pilot-adjacent gap

| Gap | Engineering problem | Why the existing build is not enough |
|---|---|---|
| **G1 Claim policy** | Normalize heterogeneous claims into one subject; evaluate a declarative policy per call; enforce at four points; log one decision ID. | Auth0/OAuth validation exists, but claim-to-capability/tool/DB/tenant mapping does not. The gateway and the tool layer use different identities. |
| **G2 Dataset foundry** | Convert traces and transcripts into versioned, reviewed, schema-valid cases; pin dataset versions to runs. | Annotation export and failure replay exist, but they start from hand-authored cases. There is no ingest → synthesize → dedupe → stratify → review → version pipeline. |
| **G3 Provider matrix** | Run one suite across N providers/models; report pass, cost, latency, errors, abstention, CI, and regression. | The runner accepts a generator callable, but there is no matrix orchestrator, no per-cell cost/latency report, and no winner per case. |
| **G4 LangSmith/OTel ingest** | Read existing telemetry without a data reset; map runs, examples, feedback, and `gen_ai.*` spans into the eval model. | OTLP export exists; import does not. LangSmith is a source of truth for the partner today. |
| **G5 MySQL tenant** | Compile a mandatory tenant predicate into every structured read; refuse raw SQL; prove index and parity. | The tenant resolver exists, but `assert_tenant_supported()` refuses every engine except PostgreSQL. |
| **G6 Python kit** | Give a Python/LangGraph team a package they can import; keep orchestration where it is. | MCP and REST exist; there is no Python client, auth helper, or LangGraph example. Proposal 174 already decided Python is a client, not an adapter. |
| **G7 Local eval** | Run a suite with no paid API calls; pin model tag, quantization, hardware, and decoding; produce a reproducible report. | Ollama is a provider, but there is no local eval profile, hardware manifest, zero-cost judge default, or reproducibility contract. |
| **G8 WP audit sink** | Ship every decision off-box with HMAC chaining, retry, redaction, retention, and a verifiable export. | The DB audit option is bounded at 500 records; the gateway has an HMAC sink; Laravel has logger/table sinks; WordPress does not. |
| **G9 MongoDB read-only** | Expose named collections read-only with a database-enforced tenant boundary, refused server-side JS and write stages, bounded time and document counts, and an auditable tool-call trail. | The database toolkit is SQL-only; `DatabaseEngineInterface` models a SQL session. MongoDB's own MCP server already ships the read-only, no-server-JS and index-check controls, but it has no inbound auth and defaults telemetry and disk logging on. |

### 177.2.4 Why this is a pilot, not a platform build

The meeting’s adoption test is time saved on a real use case. A platform-wide build would delay that proof and repeat the mistake the partner already rejected. This proposal therefore treats the eight gaps as **pilot enablers**, not as a general-purpose product roadmap:

- Only the claims, datasets, providers, engines, and models needed for the two pilot use cases are in scope.
- The policy engine is deliberately small (JSON rules, no OPA/Cedar dependency) with a seam for a later policy language.
- The dataset foundry is CLI/API-first; the review queue is minimal.
- The Python kit is a client package, not a runtime.
- The audit sink reuses the existing `AuditSinkInterface` and gateway HMAC pattern; it does not invent a new event bus.
- The MySQL tenant work is scoped to structured reads; raw SQL on a tenant scope remains refused.
- The MongoDB path is **read-only**, rides the existing MCP App client, and adds no driver to `lib/core`; it is scheduled only if PD-11 lands and never blocks the SQL demo.

---

## 177.3 Findings — repository facts this proposal is scoped against

| # | Fact | Evidence |
|---|---|---|
| F1 | The database toolkit has **13 tools** and supports **PostgreSQL, MySQL, MariaDB, SQLite**. | `addons/pro/includes/tools/database/README.md` |
| F2 | Tenant-filtered scopes are **PostgreSQL-only**: `assert_tenant_supported()` refuses every other engine. | `addons/pro/lib/database/src/Domain/Service/Database/PdoExecutor.php` (`assert_tenant_supported`) |
| F3 | The WordPress REST authenticator already validates **Auth0 bearer tokens** (discovery, JWKS fetch + cache, `iss`/`aud`/scope checks) and maps a subject to a WordPress user. | `includes/rest/class-wp-mcp-ai-rest-authenticator.php`; Proposal 156 §1 |
| F4 | OAuth tokens carry a `scope` string, but `oauth_scope_sufficient()` is **OAuth-only**; Auth0 bearer tokens are checked against one global `auth0_required_scope`, not a per-tool or per-database scope. | `WP_MCP_AI_REST_Authenticator::get_oauth_scope()` / `oauth_scope_sufficient()`; `validate_bearer_token()` (`auth0_required_scope`) |
| F5 | The MCP gateway has a **stateless policy rules engine** with tool glob, site, key, time window, geo, and `deny`/`require_approval` effects. | `addons/mcp-gateway/src/policy/evaluator.js`; Proposal 094 |
| F6 | The gateway has an **HMAC-signed external audit sink**; events never carry tool arguments. | `addons/mcp-gateway/src/audit/sink.js` |
| F7 | The WordPress database audit log is a **bounded option of 500 records**. | `includes/database/class-wp-mcp-ai-db-audit-log.php` (`MAX_RECORDS = 500`) |
| F8 | The eval harness has cases, suites, registry, runner, run store, regression detector, counterfactual runner, and scheduler. | `includes/measurement/eval/README.md`; `docs/reference/measurement/eval-harness.md` |
| F9 | Prompt versions are **immutable snapshots** with restore/promote and a 50-version cap. | `includes/assistants/class-wp-mcp-ai-prompt-versions.php` |
| F10 | Annotation export and failure replay exist, but there is **no dataset foundry, no LangSmith importer, and no provider matrix**. | `addons/pro/includes/tools/class-wp-mcp-ai-tool-export-annotation-dataset.php`; `includes/harness/class-wp-mcp-ai-artifact-failure-replay.php`; no matching classes found |
| F11 | The ML layer is **classical ML**, not prompt/eval optimization. | `addons/pro/includes/ml/README.md`; `lib/core/src/Domain/Ml/README.md` |
| F12 | MCP server and REST surfaces exist; there is **no Python client package**. | Repository tree; Proposal 174 §0.1 (D-9: Python is a client/sidecar, not an engine) |
| F13 | Proposal 174 already decided the polyglot boundary: **the core stays PHP; Python is a client, gateway, or sidecar; shared kernel is data + conformance vectors.** | `docs/project/proposals/174-polyglot-boundary-and-cross-language-sdk-proposal.md` D-1–D-3, D-9 |
| F14 | Proposal 007 already chose **pool/bridge/silo** tenant isolation and the MySQL adaptation: `tenant_where()`, `require_tenant()`, composite `(tenant_type, tenant_id, …)` indexes, fail-closed. | `docs/project/proposals/007-multi-tenant-database-isolation.md` §2.1–§3.3 |
| F15 | Proposal 159 frames machine credentials as **scoped-down principals**, with RFC 8693 token exchange and RFC 8707 resource indicators as the standard mechanisms. | `docs/project/proposals/159-machine-principal-decision.md` §3 |
| F16 | `AuthContext` already carries `userId`, `tokenType`, `scopedAssistantId`, `capabilities`, and metadata; `ToolGuardInterface` is **deny-only**. | `lib/core/src/Domain/Entity/AuthContext.php`; `lib/core/src/Domain/Contract/ToolGuardInterface.php` |
| F17 | `ToolRegistry::addGuard()` is the monotonic, deny-only enforcement point in core; `PreToolDecision` already supports `allow` / `deny` / `ask`. | `lib/core/src/Application/Tool/ToolRegistry.php`; `lib/core/src/Domain/Decision/PreToolDecision.php` |
| F18 | The OTel exporter emits **OTLP/JSON metrics** and deliberately excludes raw prompts/tool arguments. | `includes/measurement/exporters/README.md` |
| F19 | Laravel has `LoggerAuditSink` and `TableAuditLog`; the gateway has an HMAC sink; WordPress has only the bounded option. | `lib/laravel-adapter/src/Database/LoggerAuditSink.php`, `TableAuditLog.php` |
| F20 | The follow-up report already names the eight P0 gaps and the two hardest asks. This proposal is the build plan for that register. | `docs/reports/2026-12-03-followup-database-toolkit-harness-eval-ml.html` §5 |

---

## 177.4 Standards applied

Researched 2026-12-03. Each standard below drives a named decision in §177.5; the source list is in §177.14.

### 177.4.1 MCP is an OAuth 2.1 resource server, not an authorization server

The MCP authorization specification is unambiguous about roles: a protected MCP server **acts as an OAuth 2.1 resource server**, the client is an OAuth client, and the authorization server is separate (it may be co-hosted, but the roles do not merge). When authorization is supported over HTTP, the server:

- **MUST** implement OAuth 2.0 Protected Resource Metadata (RFC 9728) and advertise at least one authorization server;
- **MUST** validate access tokens per OAuth 2.1 §5.2, including **audience** validation that the token was issued specifically for this MCP server (RFC 8707);
- **MUST NOT** accept or transit tokens issued for another resource;
- **MUST** return `401` for missing/invalid/expired tokens and `403` for insufficient scope, with a `WWW-Authenticate` challenge that names the required scope and metadata URL;
- **SHOULD** include the `scope` parameter in the challenge and let clients step up incrementally;
- since the 2026-07-28 revision, **MUST** validate the `iss` parameter on the authorization response (RFC 9207), and **SHOULD** prefer Client ID Metadata Documents (CIMD) over the now-deprecated Dynamic Client Registration.

Independent analyses reach the same operational conclusion: OAuth gets the caller to the door; it does not decide whether this agent may call this tool with these arguments. The Permit analysis puts it as three separate identities that must be preserved — the human, the agent, and the OAuth client — and warns that scope inflation (`mcp.full_access`) is the failure mode that makes policy unenforceable. Token passthrough is explicitly called out as a confused-deputy defect.

**Decision D1 — validate at the edge, enforce at the tool, never pass through.** The gateway and REST edge keep the existing token validation. A new claim normalizer turns validated claims into a `PolicySubject`. The policy engine evaluates that subject against the tool/database resource on every call. Inbound tokens are never forwarded upstream; if an upstream API needs a credential, it is a separate token held outside the agent runtime.

### 177.4.2 Scopes are a coarse label; the tool-call decision is separate

The MCP specification says scopes are a contract for broad capability classes and that servers **MUST** account for scope hierarchies. It does not say a scope is sufficient authorization for a specific tool call. The Permit analysis makes the distinction concrete:

```text
subject:  human user
delegate: agent identity
resource: MCP server instance
action:   tool name
arguments: normalized tool arguments
context:  tenant, repo, environment, risk, consent, session, time
```

A `github.issues.write` scope may admit `create_issue`; it must not automatically admit an issue in a production repository at 2 a.m. after the agent read untrusted content. That second decision belongs at the tool-call layer.

**Decision D2 — scopes are one input, not the decision.** The policy engine evaluates the subject, the resource, the action, the normalized arguments, and the context. The policy is deny-by-default once configured. Deny rules are evaluated before allow rules; `require_approval` is an effect, not an allow.

### 177.4.3 Eval datasets are versioned, trace-first, schema-validated artifacts

The Langfuse golden-dataset guidance is directly applicable to the partner’s problem:

- **One dataset per component or behavior**, not one mega-dataset. Folder-style names keep them organized (`support-agent/golden`, `support-agent/adversarial`).
- **Size by job**: ~10 items to explore an issue; ~10 complex unsolved examples for capability boundaries; 100–1,000 for a full regression set; tens to low hundreds for a per-PR gate.
- **Start from production traces**, not invented examples. CSV import is second; synthetic generation is third and must be reviewed with the same rigor as real items.
- **Enforce structure with JSON Schema** on `input` and `expected_output` from day one; invalid items are rejected at creation/import.
- **Deduplicate before intake**; near-identical phrasings overweight a case in every average.
- **Version automatically**; every add/update/delete creates a version; pin a version when comparing runs across days or weeks; archive rather than delete.
- **Run one experiment per prompt version** against the same pinned dataset; read deltas against a designated baseline.

LangSmith’s dataset docs confirm the same primitives: datasets are versioned by timestamp on every change, versions can be tagged (`prod`), examples can be fetched `as_of` a version or tag, and datasets export as CSV, JSONL, or OpenAI fine-tune format. The UI also supports exporting filtered experiment traces back into a dataset.

**Decision D3 — a dataset is an immutable, versioned artifact with provenance.** The foundry stores a content-addressed version manifest; every eval run records `dataset_version`, `prompt_version`, `provider`, `model`, and decoding parameters. The dataset schema is enforced at intake. Items are archived, not deleted. A run that cannot name its dataset version is not a comparable run.

### 177.4.4 Prompt optimization is evaluation-driven and model-specific

DSPy’s GEPA documentation states the core problem plainly: different models respond differently to the same prompt, phrasing that works on today’s model can stop working when the provider updates it, and hand-tuning does not transfer. GEPA uses a **trainset** for reflective updates, a **valset** for Pareto selection, and a separate **test set** for the final evaluation. The reflection LM can be a stronger model than the student; the `auto` budget controls candidate count; the metric can return text feedback, not just a score. The same DSPy program optimizes differently depending on the model.

The 2026 arXiv evaluation report adds the empirical warning: **generic prompt additions are not monotonic**. In a 30-case-per-suite local ablation, stronger output-contract prompts improved strict extraction but RAG citation/content-compliance declined under some generic-rule conditions; Qwen 2.5 dropped from 26/30 to 9/30 on RAG when generic rules were appended. The report recommends treating prompt edits as empirical interventions, using task-specific acceptance checks, fixed model tags/quantization, temperature 0, raw JSON logs, and Wilson confidence intervals. It also recommends 50–200 cases for a suite that runs on every change, and roughly 400–600 per condition to detect a 5% absolute difference with 95% confidence and 80% power.

**Decision D4 — no prompt “improvement” without a suite and a holdout.** Prompt variants are evaluated against a pinned dataset; the test split is never used for optimization; provider-specific variants are explicit artifacts; a generic prompt edit is presumed a regression risk until proven otherwise.

### 177.4.5 Provider matrices are a first-class eval view

Promptfoo’s core pattern is the one the partner asked for: list multiple providers in one config, run the same prompts and assertions against all of them, and read a matrix view. Its docs and tutorials emphasize cost and latency thresholds, CI integration, and `--no-cache` during development so stale provider responses do not hide regressions.

**Decision D5 — the matrix is a report, not a new harness.** The existing eval runner remains the execution primitive. A matrix orchestrator fans a suite out over provider/model pairs, records per-cell pass/score/cost/latency/error/abstention, computes confidence intervals, and compares each cell to a pinned baseline.

### 177.4.6 Local eval must be reproducible, not merely cheap

The lm-evaluation-harness reproducibility guidance is explicit about what must be recorded: task name and version, `--num_fewshot`, whether `--apply_chat_template` was used, the backend (HF/vLLM/API), and dtype. For local models served behind an OpenAI-compatible API (vLLM, TGI, Ollama), the `local-completions` model type is the documented path.

The 2026 local ablation adds the concrete conditions that made its results reproducible: Ollama 0.18.2 on a Mac mini M4 with 16 GB unified memory, `llama3:8b-instruct-q4_K_M` and `qwen2.5:7b-instruct-q4_K_M`, temperature 0, `num_predict=1024`, one live generation per case, raw JSON logs, deterministic synthetic expansions, and Wilson 95% intervals. It also warns that Ollama version, model build, runtime behavior, hardware state, and future model updates can change outputs, so the run is a reproducibility boundary, not a determinism guarantee.

**Decision D6 — the local eval profile is a manifest plus a run contract.** A local run records model tag, quantization, serving stack/version, hardware class, OS, decoding parameters, dataset version, prompt version, judge configuration, and raw result logs. Paid API calls are zero. Deterministic checks run first; an LLM judge is used only after calibration against human labels, with order randomization and a human-audited sample.

### 177.4.7 Multi-tenant isolation is a database policy plus application enforcement

The OWASP Multi-Tenant Security Cheat Sheet is the best concise statement of the required controls:

- Establish tenant context early from **server-verified** identity and current membership; client-supplied tenant IDs are selectors, never authorization proof.
- Choose an isolation boundary suited to the data: separate databases, separate schemas, or shared tables with row-level policy. For PostgreSQL, use RLS with `FORCE ROW LEVEL SECURITY`, a non-owner and non-`BYPASSRLS` request role, and `SET LOCAL` / `set_config(..., true)` per transaction; re-establish context on every transaction and fail closed if it is missing.
- ORM-level filtering is defense in depth, not the boundary; raw SQL and bulk statements need explicit tenant predicates.
- Scope caches, queues, and object storage by tenant; include tenant identity in rate limits; bind asynchronous work to the producer’s authorized tenant.
- Test the authorization matrix, discover tenant-scoped tables from the schema, assert the request role is not `BYPASSRLS`, and exercise connection reuse across two tenants.

MySQL and MariaDB have **no native row-level security**. The practical equivalents are an application-layer tenant predicate, filtered views, or an external proxy. Proposal 007 already chose the application-layer approach for WordPress: `tenant_where()`, `require_tenant()`, composite `(tenant_type, tenant_id, …)` indexes, and fail-closed behavior.

**Decision D7 — structured reads compile a tenant predicate; raw SQL stays refused.** PostgreSQL keeps RLS/session enforcement. MySQL/MariaDB/SQLite get a compiled `tenant_column = :tenant` predicate on every structured read, a required `tenant_column` in the scope, an index check, and a parity test against PostgreSQL. A tenant-scoped `db_query` remains refused because rewriting caller-authored SQL is not safe.

### 177.4.8 Audit is a chain, not a log buffer

The OpenTelemetry GenAI conventions standardize what a model/tool call looks like: spans such as `invoke_agent`, `chat`, and `execute_tool`; attributes such as `gen_ai.request.model`, `gen_ai.usage.input_tokens`, `gen_ai.usage.output_tokens`, and `gen_ai.response.finish_reasons`; metrics such as `gen_ai.client.operation.duration` and token usage. Crucially, **content capture is opt-in**; by default only metadata is emitted. That is the correct default for a HIPAA-adjacent deployment.

A bounded option or a normal table is not tamper-evident. The production pattern is a hash chain: a monotonic `sequence_number`, `prev_entry_hash`, `entry_hash` (HMAC-SHA256 over a canonical string that covers every mutable field), and an `hmac_schema_version` so the canonical function can evolve without invalidating history. Append under a per-tenant advisory lock; enforce append-only with database permissions and triggers; anchor the latest chain head externally (S3 Object Lock, KMS-signed artifact, or a managed audit service) because HMAC alone does not defend against a compromised application process. The IETF WIMSE AIMS draft’s minimum audit event is a good schema checklist: agent, user/system it acts for, tool/resource, action and decision, timestamp and correlation ID, risk state, and revocations with cause.

Retention has two anchors: HIPAA’s documentation rule at 45 CFR §164.316(b)(2) makes **six years** the working floor for records that evidence Security Rule actions; the EU AI Act Article 26 requires high-risk deployers to keep logs for at least **six months**.

**Decision D8 — one envelope, one chain, one external sink.** Every policy decision, tool execution, database read/write/refusal, gateway decision, dataset change, and eval run emits the same audit envelope. The WordPress adapter writes a bounded local buffer and ships the chained record to an external HTTP/PSR-3/syslog sink with HMAC, retry, redaction, and configurable retention. The chain verifier is a CLI command, and the export bundle includes a `chain_proof.json`.

### 177.4.9 Python is a client, not a second engine

Proposal 174 settled the vocabulary: a non-PHP language cannot be an in-process adapter for the core; it can only be a **client**, a **gateway/proxy**, or a **sidecar**. The shared kernel across languages is data plus conformance vectors, not shared code. Python is explicitly for sidecars and model work, not orchestration.

LangGraph’s MCP integration follows the same shape: `MultiServerMCPClient` loads tools; each `/mcp` request is stateless and uses the API’s normal authentication; per-server/per-user auth belongs on the MCP client; custom auth middleware should apply user-scoped access control before downstream MCP tools are created.

**Decision D9 — ship a thin Python client and a LangGraph example, not a runtime.** The package owns the wire (`initialize`, `tools/list`, `tools/call`, streaming/SSE fallback, OAuth 2.1 PKCE, audience/resource, refresh), exposes typed tool wrappers generated from `tools/list`, and reuses the conformance vectors from the TypeScript client. It never stores refresh tokens in prompt context and never forwards an inbound token upstream.

### 177.4.10 Standards-to-decision matrix

| Standard / source | Requirement it establishes | Decision |
|---|---|---|
| MCP Authorization spec (2026-07-28) | Resource-server role; RFC 9728 metadata; audience validation; 401/403; no token passthrough; RFC 9207 issuer validation | D1 |
| Permit MCP OAuth analysis | Scopes are coarse; per-call fine-grained authorization; preserve human/agent/client identities | D2 |
| Langfuse golden dataset guide | One dataset per behavior; trace-first; schema; dedupe; version; pin; archive | D3 |
| LangSmith dataset docs | Timestamp versions, tags, `as_of`, CSV/JSONL/OpenAI export, trace-to-dataset | D3, D5 |
| DSPy GEPA docs | Trainset/valset/test; reflection LM; budget; model-specific optimization | D4 |
| arXiv 2601.22025 | Prompt edits are empirical; fixed tags/decoding; Wilson CI; judge calibration | D4, D7 |
| Promptfoo docs | Multi-provider matrix; cost/latency thresholds; CI | D5 |
| lm-evaluation-harness guidance | Record task version, few-shot, backend, dtype; local-completions | D6 |
| OWASP Multi-Tenant Cheat Sheet | Verified tenant context; RLS + role; SET LOCAL; cache/queue/storage scope; tests | D7 |
| OpenTelemetry GenAI conventions | `gen_ai.*` spans/metrics; content capture opt-in | D8 |
| Tracehold HMAC audit design | Sequence/prev/entry HMAC chain; canonical string; schema version; external anchor | D8 |
| HIPAA 45 CFR §164.316(b)(2); EU AI Act Art. 26 | Six-year documentation floor; six-month high-risk log floor | D8 |
| Proposal 174; LangGraph MCP docs | Python is a client; shared vectors; stateless `/mcp`; per-server auth | D9 |
| OWASP NoSQL Security Cheat Sheet | Object-valued fields are injection; no client-controlled operators; no server-side JS; least-privilege role; TLS; field allowlist; audit | D10 |
| MongoDB MCP Server security guidance | Read-only mode **plus** a read-only DB user; no inbound auth (a proxy must authenticate); no pass-through; no impersonation; TLS 1.2+; isolated log/export paths | D10 |
| MongoDB views access control | A view is read-only; querying needs `find` on the view, not on the source collection; the view uses the source indexes | D10 |
| MongoDB read preference and explain | `secondaryPreferred` may be stale; read transactions require `primary`; `executionStats` distinguishes `COLLSCAN` from `IXSCAN` | D10 |

### 177.4.11 Document stores need their own admission model

MongoDB is not a SQL engine behind a different driver, and the pilot treats it accordingly. Five sources set the model.

**OWASP NoSQL Security Cheat Sheet.** The failure mode is not string concatenation; it is an untrusted **object** used as a field value. MongoDB reads `{ "name": { "$ne": "" } }` as an operator, so a filter built from client-supplied JSON is injectable even when the driver is used correctly. The controls are: validate the expected scalar type before building a filter; never pass client-supplied objects through as field values; disallow client-controlled operators (`$where`, `$regex`, `$expr`) unless strictly required and validated; turn off server-side JavaScript; use a least-privilege read-only role; enforce TLS; validate and whitelist field names; audit and alert on `$where`, map-reduce, and large exports.

**MongoDB MCP Server.** MongoDB ships an official MCP server (Apache-2.0; Node 22.13+) whose defaults already implement most of that list: `--readOnly` removes create/update/delete tools; `--disableServerSideJs` defaults to **true**, which refuses `$where`, `$function`, and `$accumulator`; `--indexCheck` rejects collection scans; `--timeoutMs`, `--maxDocumentsPerQuery` (100), and `--maxBytesPerQuery` (16 MB) bound a call; and tool results are wrapped with an untrusted-data warning by default. Two defaults are wrong for a PHI-adjacent pilot and must be changed: **telemetry is enabled**, and **logs are written to disk** (`disk,mcp`). The server also has **no inbound authentication**; MongoDB's own guidance is a reverse proxy that validates OAuth and never passes tokens through. That is the same shape as the NV oOS MCP gateway and the existing MCP App client.

**Read-only is not the same as write-proof.** `aggregate` is classified as a read tool, so `--readOnly` keeps it registered. A pipeline containing `$out` or `$merge` can therefore be attempted; the server asks for confirmation, but in an unattended client the prompt is declined and the operation is not performed. The enforcement that cannot be talked around is a **read-only database role**. `$merge` and `$out` write to the primary even when the pipeline runs on a secondary, so read preference is not a write control.

**MongoDB views are the tenant boundary.** A standard view is a read-only, query-time object defined by an aggregation pipeline, and it uses the underlying collection's indexes. Access control is the decisive property: a user needs `find` on the view namespace and **does not need `find` on the source collection**. A per-tenant view whose pipeline begins with `$match` on the tenant field, plus a per-tenant read-only user granted only that view, gives a database-enforced tenant boundary that does not depend on the model producing a correct filter. This is the MongoDB analogue of PostgreSQL RLS and is stronger than application-side filter injection. It is practical for a pilot with one to three tenants; at high tenant counts it becomes an operational burden, which is when the native family earns its keep.

**Read preference and explain.** `secondaryPreferred` sends reads to eligible secondaries and falls back to the primary, which suits read-only analytics, but it can return stale data; set `maxStalenessSeconds` when freshness matters. Transactions that contain reads must use `primary`, which is one more reason not to pretend MongoDB is a SQL session. For plan quality, `explain('executionStats')` reports `nReturned`, `totalDocsExamined`, and `totalKeysExamined`, and distinguishes `COLLSCAN` from `IXSCAN`; a healthy tenant read has `totalDocsExamined` close to `nReturned`. `explain` bypasses and does not populate the plan cache, so its timing is not a steady-state latency measurement.

**Decision D10 — MongoDB is a sibling tool family, not a database engine, and the official MCP server is the default route.** G9 has two routes. **G9-A (recommended):** run MongoDB's official MCP server with `--readOnly`, server-side JS disabled, `--indexCheck`, a bounded timeout and document count, telemetry disabled, stderr logging, an explicit tool disable list (`export`, `mongodb-logs`, `connect`), a read-only database role, and a tenant-scoped view per tenant; register it through the existing MCP App client and enforce the claim policy at the bridge. **G9-B (fallback):** only when per-claim tenant injection, a field allowlist, or filter-template audit is contractually required, add native `mongo_find`/`mongo_aggregate`/`mongo_describe`/`mongo_explain` tools over a `MongoClientInterface` implemented by a sidecar (PHP's `ext-mongodb` is not bundled and is absent on the current host). In both routes, MongoDB is **never** an implementation of `DatabaseEngineInterface`: that contract is shaped around `begin_statement()`, `session_statements()`, `explain_statement()`, and SQL `:pN` bindings, and a document store leaks at every method.

---

## 177.5 Architecture

### 177.5.1 The policy plane (G1)

```mermaid
flowchart LR
    IDP[OIDC / Auth0] -->|signed JWT| EDGE[Gateway / REST edge]
    EDGE --> VAL[Existing token validation]
    VAL --> NORM[Claim normalizer]
    NORM --> SUBJ[PolicySubject]
    STORE[(Policy profiles + rules)] --> ENGINE[Policy engine]
    SUBJ --> ENGINE
    RES[Tool / DB / MCP resource] --> ENGINE
    CTX[Time / IP / risk / trace] --> ENGINE
    ENGINE --> DEC{Decision}
    DEC -->|allow| GW[Gateway]
    DEC -->|allow| REST[REST route]
    DEC -->|allow| GUARD[Tool guard]
    DEC -->|allow| DB[Database scope]
    DEC -->|deny| DENY[401 / 403 / 404]
    DEC -->|require_approval| ASK[428 / approval ticket]
    DEC --> AUDIT[(Audit sink)]
    GW --> AUDIT
    REST --> AUDIT
    GUARD --> AUDIT
    DB --> AUDIT
```

**Components (pure in `lib/core`):**

| Component | Responsibility |
|---|---|
| `PolicySubject` | Immutable normalized identity: `user_id`, `authenticated`, `token_type`, `roles`, `capabilities`, `scopes`, `tenant_id`, `assistant_id`, `agent_id`, `client_id`, `issuer`, `audience`, `claims` (namespaced, redacted). |
| `PolicyResource` | What is being accessed: `type` (`tool`, `db`, `mcp`, `dataset`, `model`), `id`, `toolkit`, `capability_flags`, `connection_id`, `scope_id`, `tier`. |
| `PolicyAction` | What is being attempted: `execute`, `read`, `write`, `export`, `approve`, `train`, `evaluate`, `ingest`. |
| `PolicyContext` | Time, IP, country, trace ID, session ID, risk score, purpose, approval ticket. |
| `PolicyRule` | `id`, `priority`, `effect` (`allow`, `deny`, `require_approval`), `when` (conditions), `obligations` (tenant filter, redaction, approval reason). |
| `PolicyDocument` | `version`, `default` (`deny`), ordered rules, optional profile metadata. |
| `PolicyEngine` | Pure evaluator: `evaluate(subject, resource, action, context): PolicyDecision`. No I/O, no WordPress symbols. |
| `PolicyDecision` | `effect`, `rule_id`, `reason`, `obligations`, `decision_id`, `policy_version`. |
| `ClaimNormalizer` | Maps validated claims to `PolicySubject`; rejects missing `sub`/`iss`/`aud` for protected routes; never trusts client-supplied tenant/role. |
| `PolicyStoreInterface` | Host-provided store for profiles/documents; WordPress options, Laravel config/DB, or a file. |
| `PolicyDecisionSinkInterface` | Host-provided audit sink; receives every decision. |

**Policy document shape (v1):**

```json
{
  "version": 1,
  "profile": "pilot-default",
  "default": "deny",
  "rules": [
    {
      "id": "viewer-cannot-write",
      "priority": 10,
      "effect": "deny",
      "when": {
        "subject.roles": { "any": ["viewer", "subscriber"] },
        "resource.capability_flags": {
          "any": ["write", "state-changing", "data-destruction", "irreversible", "financial-impact", "access-control-change"]
        }
      },
      "reason": "Viewer cannot execute write or destructive tools."
    },
    {
      "id": "tenant-db-read",
      "priority": 20,
      "effect": "allow",
      "when": {
        "resource.type": "db",
        "resource.tier": "read",
        "resource.connection_id": { "in": ["client-reporting"] },
        "subject.scopes": { "contains": "db:read" },
        "subject.tenant_id": { "exists": true }
      },
      "obligations": {
        "tenant_filter": "subject.tenant_id"
      }
    },
    {
      "id": "admin-db-apply",
      "priority": 30,
      "effect": "require_approval",
      "when": {
        "subject.roles": { "any": ["administrator"] },
        "resource.type": "db",
        "resource.tier": "apply_write"
      },
      "reason": "Database writes require an approval ticket."
    },
    {
      "id": "eval-operator-only",
      "priority": 40,
      "effect": "allow",
      "when": {
        "subject.capabilities": { "contains": "manage_options" },
        "resource.type": "dataset",
        "action": { "in": ["ingest", "synthesize", "version", "export"] }
      }
    }
  ]
}
```

**Evaluation algorithm:**

1. Resolve the subject from the validated auth context. If the route requires authentication and the subject is unauthenticated → `401`.
2. Load the effective policy profile (tenant + assistant/client override). If a protected route has no profile → deny (`policy_not_configured`), except first-party nonce requests, which retain the existing capability path.
3. Match rules by `resource.type`, `action`, and optional `toolkit`/`connection_id`. Conditions are **AND**; array operators (`any`, `in`, `contains`, `exists`, `glob`) are explicit.
4. Sort by `priority` ascending. At equal priority, **deny wins over require_approval, which wins over allow**. The first match returns the decision; no match → `default`.
5. Attach obligations (tenant filter, redaction, approval reason) to the decision.
6. Emit one audit event with `decision_id`, `policy_version`, `rule_id`, subject hash, resource, action, effect, and trace ID.
7. Return the decision to the enforcement point. The decision ID is included in the response `_meta.policy.decision_id`.

**Enforcement points and error mapping:**

| Point | What it enforces | Error shape |
|---|---|---|
| **MCP gateway** | Coarse policy (site/key/tool/time/geo + subject claims/scopes). | `401` invalid token; `403` denied; `428` approval required; `WWW-Authenticate` with `resource_metadata` and `scope` where applicable. |
| **REST route** | Route-level resource + action. | `WP_Error` 401/403/428; no existence leak (404 for cross-tenant objects). |
| **Core `ToolRegistry`** | `ClaimPolicyGuard implements ToolGuardInterface` added via `addGuard()`. Deny-only: a `deny` returns the reason; a `require_approval` with no valid approval ticket denies with `approval_required` (the host maps it to 428); with a ticket it returns null. | `tool_guarded` error with reason; decision ID in context. |
| **WordPress tool gate** | `wp_mcp_ai_before_tool_execute` at priority 4 (before the Necessity Gate at 5). | `WP_Error` 403/428; never a silent allow. |
| **Database toolkit** | `WP_MCP_AI_Database_Tool_Base` evaluates `resource.type=db` with connection/scope/tier before the executor. | `DatabaseRefusal::SCOPE_NOT_ALLOWED` / `TIER_REQUIRED`; approval refusal mapped to `WP_Error` 428. |
| **Laravel** | Same core engine via `AuthProvider` + `ToolRegistry` guard; `AuthContext` metadata carries normalized claims. | Domain error → HTTP 401/403/428. |

**Why a deny-only guard is not a limitation.** The core `ToolGuardInterface` is intentionally monotonic: a guard can only deny, so listener ordering cannot turn a denial back into permission. The policy engine can still return `require_approval`; the guard denies it unless a valid approval ticket is present in the context, and the host maps `approval_required` to 428 or routes it through the existing approval surface. A separate pre-execute listener may also return `PreToolDecision::ask` before the guard. This preserves the existing security contract instead of widening it.

### 177.5.2 The eval data plane (G2, G3, G4, G7)

```mermaid
flowchart LR
    LS[LangSmith export / API] --> ING[Ingest]
    OTEL[OTLP traces] --> ING
    CHAT[Chat transcripts / annotations] --> ING
    FAIL[Failure replay] --> ING
    ING --> NORM[Normalize + PII scrub]
    NORM --> DEDUPE[Dedupe + stratify]
    DEDUPE --> SYN[Synthesize variants]
    SYN --> REVIEW[Review queue]
    REVIEW --> VER[(Dataset version)]
    VER --> SUITE[Eval suite]
    SUITE --> MATRIX[Provider matrix]
    SUITE --> LOCAL[Local eval]
    MATRIX --> REPORT[Regression + report]
    LOCAL --> REPORT
```

**Dataset item contract:**

```json
{
  "stable_id": "sha256:...",
  "input": { "question": "..." },
  "expected_output": { "answer": "..." },
  "metadata": {
    "intent": "billing",
    "difficulty": "medium",
    "language": "en",
    "failure_mode": "unsupported-claim",
    "tags": ["pilot", "healthcare"]
  },
  "split": "train | val | test",
  "provenance": {
    "source": "langsmith | otel | chat | annotation | failure_replay | synthetic",
    "source_id": "...",
    "source_trace_id": "...",
    "created_at": "..."
  },
  "pii_status": "clean | scrubbed | refused",
  "content_hash": "sha256:..."
}
```

**Pipeline rules:**

1. **Ingest is read-only.** LangSmith and OTel are sources, never targets. The foundry does not write back to LangSmith.
2. **Normalize to the item contract.** Every source maps to `input`/`expected_output`/`metadata`/`split`/`provenance`. Unmapped fields stay in `metadata.raw`.
3. **PII scrub before storage.** `WP_MCP_AI_PII_Filter::scrub()` runs before persistence; a refused item is not stored. The raw trace may be retained in a restricted store with a shorter retention, subject to policy.
4. **Dedupe on intake.** Normalized exact hash first; embedding cosine similarity second (configurable threshold, default 0.92). Keep the hardest variant; archive the rest.
5. **Synthesize only to fill gaps.** Synthetic items are generated from a reviewed seed, carry `provenance.source=synthetic`, and require the same review as real items. The default cap is 30% of a dataset.
6. **Stratify.** Intent, difficulty, language, sentiment, and failure mode are required metadata for the pilot datasets. A dataset without strata cannot be used for a release gate.
7. **Version immutably.** A version is a manifest of item hashes plus a schema hash. Adding, updating, or archiving an item creates a new version. Items are archived, not deleted.
8. **Pin to runs.** Every matrix/local run records the dataset version, prompt version, provider, model, decoding, and judge configuration. A comparison across different dataset versions is labeled, not silently averaged.
9. **Schema on day one.** `input` and `expected_output` have JSON Schemas. Invalid items are rejected at creation/import.

**Provider matrix contract:**

| Field | Meaning |
|---|---|
| `suite` | Eval suite slug |
| `dataset_version` | Pinned version tag/hash |
| `prompt_variants` | Map of variant name → prompt version |
| `providers` | List of `{provider, model, base_url, auth_ref, decoding}` |
| `repetitions` | ≥1; >1 for variance |
| `budget_usd` | Hard ceiling; fail closed |
| `concurrency` | Per-provider cap |
| `report` | Per-cell pass/score/cost/latency/error/abstention; aggregate; CI; winner per case; regression vs baseline |

**Local eval contract:**

| Field | Required |
|---|---|
| Model tag + quantization | Yes |
| Serving stack + version (Ollama/vLLM/TGI) | Yes |
| Hardware class + OS | Yes |
| Temperature / top_p / top_k / seed / max tokens | Yes |
| Dataset version + prompt version | Yes |
| Judge: deterministic / local LLM / none | Yes |
| Raw JSON result path | Yes |
| Paid API calls | Must be 0 |

### 177.5.3 MySQL/MariaDB tenant enforcement (G5)

The current pipeline refuses a tenant-filtered scope on any engine except PostgreSQL. The pilot changes that for **structured reads only**:

1. **Scope gains `tenant_column`.** A tenant-filtered scope must declare the column that carries the tenant (for example `tenant_id`). No column → refuse the scope. The tenant value still comes from the resolver/claims, never from a tool argument.
2. **The grammar compiles the predicate.** `StatementGrammar` adds `tenant_column = :tenant` to `db_select`, `db_aggregate`, `db_search`, `db_profile_table`, `db_explain`, and `db_export`. The predicate is ANDed with the operator's row filter; it cannot be removed by the model.
3. **Raw SQL remains refused.** A tenant-scoped `db_query` cannot be safely rewritten. The executor returns `FILTER_UNMAPPABLE` with a remediation message. This is a deliberate limit, not a missing feature.
4. **Index check.** Before serving a tenant scope, the executor runs `EXPLAIN` and checks that the tenant column is an index condition, not a post-filter. Default is warn; `strict_tenant_index` refuses. The OWASP guidance is explicit that `tenant_id` should lead composite indexes.
5. **Role check.** The connection role is dedicated and least-privileged. PostgreSQL still uses RLS plus a non-`BYPASSRLS` role. MySQL/MariaDB rely on the compiled predicate plus the role's grants; the role must not have `GRANT ALL` or cross-schema access.
6. **Parity harness.** The same fixture runs on PostgreSQL and MySQL/MariaDB; the test asserts identical rows for the same tenant scope, zero rows for a cross-tenant probe, and correct behavior after connection reuse.
7. **Defense in depth.** Cache keys include the tenant; queued work carries the producer's tenant; exports land in a tenant-scoped file path; audit records include the tenant and the predicate template (never the value).

**Implemented (D3-2/D3-3/D3-5).** A scope may declare `tenant_column` as a shorthand; it is compiled as `<column> = <tenant>` on every relation in scope, unless an explicit row-filter rule on the same column already applies. MySQL and MariaDB now serve structured reads (`db_select`, `db_aggregate`, `db_search`, `db_profile_table`, `db_explain`, `db_export`) with that predicate; raw SQL (`db_query`) stays refused. The write compiler refuses any `set` that names the tenant column, so an update cannot move a row into another tenant. The database-tool policy guard evaluates the same `db` resource against the shared profile before the toolkit runs. The schema classification check (`bin/check-tenant-schema.php`) fails an unclassified relation, a missing tenant column, or an index that does not lead with the tenant column, and runs in the `Tenant Schema Classification` workflow. The live `EXPLAIN`-per-read check and the PostgreSQL/MySQL execution fixture remain tied to PD-3's real DDL; their compilation contract is covered by `TenantScopeTest`.

### 177.5.4 Python integration kit (G6)

**Package:** `nvoos-mcp-client` (MIT; per Proposal 174 D-10, the extraction is MIT → MIT). It is a **client**, not an adapter.

| Module | Responsibility |
|---|---|
| `client.py` | Streamable HTTP JSON-RPC, `initialize`, `tools/list`, `tools/call`, SSE fallback, request IDs, timeouts, retries, trace headers. |
| `auth.py` | OAuth 2.1 PKCE, resource parameter (RFC 8707), audience validation, refresh, token provider callback, no token passthrough. |
| `tools.py` | Typed wrappers generated from `tools/list` for an assistant scope; JSON Schema validation; canonical error mapping. |
| `eval.py` | Dataset import/export, matrix request, result parsing; read-only LangSmith import helper. |
| `audit.py` | Trace ID propagation, decision ID capture, redaction helpers. |
| `langgraph.py` | `MultiServerMCPClient` adapter and a `ToolNode` example; per-user token provider. |

**Example:** `examples/python-langgraph-agent/` contains a small StateGraph that calls `db_select` and `run_assistant_eval` through the NV oOS MCP endpoint, with an Auth0 token provider, a tenant claim, and a trace ID. The example must run against the pilot stack, not a mock.

**Non-goals:** no Python orchestrator, no Python tool implementations, no Python policy engine. The shared kernel is the MCP wire plus the conformance vectors from Proposal 174.

### 177.5.5 WordPress external audit sink (G8)

The WordPress adapter implements `AuditSinkInterface` (and, where useful, `AuditReaderInterface`) as a **composite sink**. The chain is **per producer**: the WordPress/Laravel site maintains the tenant chain for site-origin events; the gateway keeps its existing HMAC-signed stream. A unified reader joins the two by `trace_id`; the export bundle can include both. The gateway does not write into the site's chain.

1. A bounded local ring buffer for the admin `db_audit_tail`/audit page (keeps the current 500-record behavior).
2. An external HTTP/PSR-3/syslog writer with HMAC-SHA256 signing, retry/backoff, and a dead-letter file.
3. A chain builder that assigns `sequence`, `prev_hash`, `entry_hash`, and `hmac_schema_version` per tenant.
4. A chain verifier exposed as `wp mcp-ai audit verify --tenant=<id>` and as a REST route for operators.
5. An export bundle containing `events.jsonl`, `MANIFEST.json`, `chain_proof.json`, and a `SIGNATURE` (HMAC over the manifest; a public-key signature is a later upgrade).

**Canonical event envelope:**

```json
{
  "schema": "nvoos.audit.v1",
  "sequence": 123,
  "prev_hash": "sha256:...",
  "entry_hash": "hmac-sha256:...",
  "hmac_schema_version": 1,
  "event_id": "uuid",
  "occurred_at": "2026-12-03T12:00:00Z",
  "tenant_id": "acme",
  "actor": { "type": "user|agent|service", "id": "..." },
  "agent": { "id": "...", "assistant_id": "..." },
  "resource": { "type": "tool|db|mcp|dataset|model", "id": "..." },
  "action": "execute|read|write|export|approve|ingest|evaluate",
  "decision": "allow|deny|require_approval",
  "reason": "rule id + human-readable reason",
  "risk": "low|medium|high|critical",
  "trace_id": "W3C traceparent",
  "policy": { "decision_id": "...", "policy_version": 1, "rule_id": "..." },
  "payload_hash": "sha256:..."
}
```

**Canonical string rules:** cover every mutable field, including actor, agent, tenant, resource, action, decision, reason, risk, trace, policy, and timestamp. Freeze the v1 canonical function once a production row uses it; any change is a v2 + `hmac_schema_version` bump. Use a per-tenant advisory lock (PostgreSQL) or an atomic option/table lock (WordPress) around the append. Enforce append-only at the storage layer where possible.

**Retention:** default 6 years for compliance-relevant events (HIPAA documentation floor), 6 months for high-risk AI operational logs (EU AI Act Article 26 floor), configurable per tenant; archive, do not hard-delete; keep the last hash before any cut.

**OTel mapping:** model/tool calls emit `gen_ai.*` spans and metrics; audit events are OTel logs with the envelope as attributes. Content capture stays off by default; `gen_ai.input.messages`/`output.messages` are opt-in per tenant and never include secrets.

### 177.5.6 MongoDB read-only path (G9)

**Shape.** The assistant never holds a MongoDB connection string. It calls either an MCP App bridge tool (G9-A) or a native sibling tool (G9-B); both sit behind the same claim policy, capability flags, credential vault, approval model, and audit envelope as the SQL tools.

```mermaid
flowchart LR
    A[Assistant tool call] --> B{Claim policy}
    B -->|deny| R[Refusal + audit]
    B -->|allow| C{Route}
    C -->|G9-A| D[MCP App bridge]
    D --> E[Official MongoDB MCP server<br/>readOnly · no server-side JS<br/>indexCheck · timeoutMs]
    E --> F[(Tenant view)]
    C -->|G9-B| G[Native mongo_* tool]
    G --> H[MongoClientInterface]
    H --> I[Sidecar<br/>mongodb driver]
    I --> F
    F --> J[(Client collection)]
    B -.-> K[Audit envelope]
    E -.-> K
    G -.-> K
```

**G9-A — official server behind the MCP App client (recommended).**

| Control | Setting | Why |
|---|---|---|
| Transport | `--transport http` on `127.0.0.1` (or a private container network), registered as an `mcp_server` connection | `WP_MCP_AI_MCP_App_Client` speaks Streamable HTTP only; stdio is not a supported path |
| Read-only | `--readOnly` | Removes create/update/delete tools from registration |
| Server-side JS | `--disableServerSideJs` (default `true`) | Refuses `$where`, `$function`, `$accumulator` |
| Index enforcement | `--indexCheck` | Rejects collection scans; the built-in equivalent of the SQL index check |
| Time bound | `--timeoutMs 5000` | Bounds server selection plus execution |
| Result bound | `--maxDocumentsPerQuery 100`, `--maxBytesPerQuery 16777216` | Caps payload and context cost |
| Tool surface | `--disabledTools export,mongodb-logs,connect` | Removes the file-export path, host logs, and runtime connection switching; the connection string is preconfigured |
| Telemetry | `MDB_MCP_TELEMETRY=disabled` (or `DO_NOT_TRACK=1`) | **Default is enabled**; must be off for client data |
| Logging | `--loggers stderr` (or `mcp`), secured `logPath` | **Default is `disk,mcp`**; logs can contain query patterns and connection strings |
| Exports | `--exportsPath` on a restricted directory, or the export tool disabled | Export files contain client data |
| Database role | Built-in `read` on the tenant view only | The control that `--readOnly` cannot replace |
| Network | Private VPC/peering; TLS 1.2+; port 27017 restricted | MongoDB network guidance |
| Inbound auth | MCP gateway or reverse proxy validates OAuth; no token pass-through | The server has no inbound authentication |

**G9-B — native sibling family (fallback).** The tools are `mongo_find`, `mongo_aggregate`, `mongo_describe`, and `mongo_explain`. They share one `MongoScope` (database, collection or view, `tenant_field`, `allowed_fields`, `max_time_ms`, `read_preference`) and one admission classifier:

- Refuse `$where`, `$function`, `$accumulator`, `$out`, `$merge`, `$unionWith` on an unlisted collection, and any stage not on the allowlist (`$match`, `$project`, `$group`, `$sort`, `$limit`, `$skip`, `$count`, `$unwind`, `$lookup` on a listed collection).
- Refuse an operator that is not on the allowlist (`$eq`, `$in`, `$gt`, `$gte`, `$lt`, `$lte`, `$and`, `$or`, `$exists`, `$regex` with an escaped, anchored pattern). An unknown operator is a refusal, not a passthrough.
- Require a scalar type for every field value; an object value is a refusal.
- Inject the tenant predicate server-side; a scope without `tenant_field` (or a tenant view) is refused.
- Cap pipeline stages (default 12), documents (100), bytes (16 MB), and `maxTimeMS` (5000).
- Never accept a connection string from a tool argument; resolve it from the credential vault by `connection_id`.

**Canonical envelope mapping.** Both routes emit the standard audit envelope with `resource.type = "mongo"`, `resource.id = "<database>.<collection-or-view>"`, `action = "read"`, the tool name, the field list, and a hash of the normalized filter/pipeline. The raw filter is **not** stored, because it can contain PHI; the hash plus the field list is enough to reproduce a complaint and compare behaviour across runs.

**Prerequisites and failure modes.** G9-A needs Node 22.13+ on the host or a sidecar container, and a place to run a long-lived process (systemd, supervisor, PM2, or Docker). The current dev host has Node 24 and **no `ext-mongodb`**, which is why G9-B requires a sidecar rather than a PHP driver. If neither Node nor a sidecar host is available, G9 is deferred; the SQL demo is labelled as SQL-only.

---

## 177.6 Data model

### 177.6.1 Policy tables

| Table / option | Columns | Notes |
|---|---|---|
| `policy_profile` | `id`, `tenant_id`, `slug`, `version`, `document_json`, `status`, `created_by`, `created_at` | One active profile per tenant/assistant; source-controlled JSON is also allowed. |
| `policy_rule` | `id`, `profile_id`, `priority`, `effect`, `when_json`, `obligations_json`, `reason` | Optional normalization of the document for querying; the document remains authoritative. |
| `policy_decision_log` | `decision_id`, `tenant_id`, `subject_hash`, `resource_type`, `resource_id`, `action`, `effect`, `rule_id`, `reason`, `policy_version`, `trace_id`, `created_at` | Local index for the console; the external audit chain is authoritative. |

### 177.6.2 Eval dataset tables

| Table | Columns | Notes |
|---|---|---|
| `eval_dataset` | `id`, `slug`, `tenant_id`, `label`, `description`, `schema_json`, `current_version_id`, `status`, `created_by`, `created_at` | One dataset per behavior/component. |
| `eval_dataset_version` | `id`, `dataset_id`, `version`, `manifest_hash`, `schema_hash`, `item_count`, `tag`, `notes`, `created_by`, `created_at` | Immutable; `tag` supports `prod`, `pilot`, etc. |
| `eval_dataset_item` | `id`, `dataset_id`, `stable_id`, `input_json`, `expected_json`, `metadata_json`, `split`, `status`, `provenance_json`, `pii_status`, `content_hash`, `supersedes_id`, `created_at` | Items are immutable; an update creates a new row and marks the old one superseded. |
| `eval_dataset_item_version` | `version_id`, `item_id`, `state` | Manifest join; `state` is `active`/`archived` at that version. |
| `eval_label_task` | `id`, `item_id`, `assignee_id`, `status`, `labels_json`, `notes`, `due_at`, `created_at` | Minimal review queue. |
| `eval_trace` | `id`, `source`, `source_id`, `trace_json`, `pii_status`, `created_at` | Raw trace store; restricted retention. |
| `eval_matrix_run` | `id`, `suite_slug`, `dataset_version_id`, `prompt_variants_json`, `providers_json`, `status`, `budget_usd`, `started_at`, `finished_at`, `report_json` | One run per matrix. |
| `eval_matrix_cell` | `run_id`, `provider`, `model`, `case_id`, `pass`, `score`, `cost_usd`, `latency_ms`, `error`, `output_hash` | Per-cell; no raw output unless explicitly enabled. |

These are custom tables (`{prefix}mcp_ai_eval_*` on WordPress, Laravel migrations on the Laravel runtime), not CPTs: the volume, version manifest, and per-cell matrix rows are relational, and the eval runner already stores runs outside post meta. WordPress uses `dbDelta` migrations with an explicit rollback note; Laravel uses the existing migration path.

### 177.6.3 Tenant scope fields

| Field | Type | Meaning |
|---|---|---|
| `tenant_column` | string | Column that carries the tenant. Required for a tenant-filtered scope. |
| `tenant_type` | string, optional | Discriminator for multi-type tenants (007 vocabulary). |
| `tenant_resolver` | host filter | Returns the verified tenant; never a tool argument. |
| `strict_tenant_index` | bool | Refuse if `EXPLAIN` does not show the tenant column as an index condition. |

### 177.6.4 Audit chain fields

| Field | Type | Meaning |
|---|---|---|
| `sequence` | integer | Monotonic per tenant. |
| `prev_hash` | string | Previous `entry_hash`; genesis is 64 zeros. |
| `entry_hash` | string | HMAC-SHA256 over the canonical string. |
| `hmac_schema_version` | integer | Dispatch for canonical v1/v2. |
| `payload_hash` | string | SHA-256 of the redacted payload; raw payload is not stored in the chain. |

### 177.6.5 MongoDB scope fields (G9)

MongoDB needs no new SQL table. The scope is stored on the existing connection registry, next to the credential-vault reference.

| Field | Type | Meaning |
|---|---|---|
| `connection_id` | string | Vault key; the connection string is never a tool argument. |
| `database` | string | Database name. |
| `collection` | string | Collection **or tenant view** exposed to the assistant. |
| `tenant_field` | string, optional | Field that carries the tenant for G9-B injection; required unless `collection` is a tenant view. |
| `allowed_fields` | string[] | Projection allowlist; a field outside the list is dropped or refused. |
| `max_time_ms` | integer | Per-call `maxTimeMS`, default 5000. |
| `max_documents` | integer | Default 100. |
| `read_preference` | string | Default `secondaryPreferred`; `primary` for read-your-writes demos. |
| `require_view` | bool | Default on for G9-A: the connection must point at a view, not a base collection. |

The tenant value never comes from a tool argument. In G9-A it is the view's `$match`; in G9-B it is injected from the verified claims.

---

## 177.7 API and tool surfaces

### 177.7.1 REST routes

| Method | Route | Permission | Purpose |
|---|---|---|---|
| `GET` | `/mcp-ai/v1/policy/profiles` | `manage_options` | List profiles and versions. |
| `POST` | `/mcp-ai/v1/policy/profiles` | `manage_options` | Create/update a profile (validation + dry-run). |
| `POST` | `/mcp-ai/v1/policy/evaluate` | `manage_options` | Evaluate a subject/resource/action without executing; returns decision + rule + obligations. |
| `GET` | `/mcp-ai/v1/policy/decisions` | `manage_options` | Recent decision log, filterable by tenant/effect/rule. |
| `POST` | `/mcp-ai/v1/policy/verify` | `manage_options` | Re-run the policy test matrix (allow/deny/approval cases). |
| `POST` | `/mcp-ai/v1/eval/datasets` | `manage_options` | Create a dataset + schema. |
| `POST` | `/mcp-ai/v1/eval/datasets/{id}/ingest` | `manage_options` | Ingest LangSmith/OTel/chat/annotation source. |
| `POST` | `/mcp-ai/v1/eval/datasets/{id}/synthesize` | `manage_options` | Generate reviewed candidate variants from seeds. |
| `GET` | `/mcp-ai/v1/eval/datasets/{id}/items` | `manage_options` | List items with filters (split/status/provenance). |
| `POST` | `/mcp-ai/v1/eval/datasets/{id}/versions` | `manage_options` | Freeze a version/tag. |
| `POST` | `/mcp-ai/v1/eval/matrix` | `manage_options` | Run a provider matrix. |
| `GET` | `/mcp-ai/v1/eval/matrix/{run}` | `manage_options` | Read a matrix report. |
| `GET` | `/mcp-ai/v1/audit/events` | `manage_options` | Local audit view; external sink is authoritative. |
| `POST` | `/mcp-ai/v1/audit/verify` | `manage_options` | Verify the chain for a tenant. |

All write routes use nonces for first-party requests and capability + policy checks for external tokens. The policy route itself is operator-only; it must not be callable by an assistant.

### 177.7.2 MCP tools

| Tool slug | Tier | Purpose |
|---|---|---|
| `policy_explain` | operator | Explain a decision for a subject/resource/action; never executes the target. |
| `policy_simulate` | operator | Evaluate a candidate policy document against recorded calls; no enforcement. |
| `eval_dataset_create` | operator | Create a dataset with schema. |
| `eval_dataset_ingest` | operator | Ingest a source; returns counts and PII refusals. |
| `eval_dataset_synthesize` | operator | Generate candidate variants with provenance. |
| `eval_dataset_version` | operator | Freeze/tag a version. |
| `eval_dataset_export` | operator | Export JSONL/CSV to the host file store. |
| `run_eval_matrix` | operator | Run a provider matrix; returns a run id and report. |
| `import_langsmith_dataset` | operator | Read-only import from LangSmith; no write-back. |
| `local_eval_run` | operator | Run a suite against a local model; zero paid calls. |

The operator tools require `manage_options` and are excluded from assistant tool selection by default. The pilot may expose `run_eval_matrix` to a trusted operator assistant after the guard test matrix passes.

**G9 tool surface.** With G9-A, the upstream server's read tools are exposed through the existing MCP App bridge under a connection-scoped prefix (`mcp_app_<app>_<tool>`, e.g. `mcp_app_mongodb_find` and `mcp_app_mongodb_aggregate`); write tools are absent because the server started with `--readOnly`. With G9-B, four native operator tools are registered instead: `mongo_find`, `mongo_aggregate`, `mongo_describe`, `mongo_explain`. In both routes the tools are operator tier by default and are not selectable by an assistant until the negative matrix passes.

### 177.7.3 WP-CLI

```bash
wp mcp-ai policy evaluate --subject=user:42 --resource=tool:db_select --action=execute
wp mcp-ai policy simulate --profile=pilot-default --calls=recorded.jsonl
wp mcp-ai policy verify --tenant=acme
wp mcp-ai eval dataset create --slug=pilot-healthcare-golden --schema=dataset.schema.json
wp mcp-ai eval dataset ingest --slug=pilot-healthcare-golden --source=langsmith --project=...
wp mcp-ai eval dataset synthesize --slug=pilot-healthcare-golden --cap=0.30
wp mcp-ai eval dataset version --slug=pilot-healthcare-golden --tag=pilot-1
wp mcp-ai eval matrix --suite=pilot-healthcare --dataset=pilot-1 --providers=providers.json
wp mcp-ai eval local --suite=pilot-healthcare --dataset=pilot-1 --model=qwen2.5:7b-instruct-q4_K_M
wp mcp-ai audit verify --tenant=acme
wp mcp-ai mongo ping --connection=pilot-mongo
wp mcp-ai mongo describe --connection=pilot-mongo --database=app --collection=orders
wp mcp-ai mongo find --connection=pilot-mongo --view=orders_acme --limit=10 --fields=id,status,total
wp mcp-ai mongo explain --connection=pilot-mongo --view=orders_acme --filter='{"status":"open"}'
```

### 177.7.4 Python package surface

```python
from nvoos_mcp_client import NvoosClient, TokenProvider

client = NvoosClient(
    base_url="https://client.example.com/wp-json/mcp-ai/v1/mcp",
    token_provider=TokenProvider.from_auth0(...),
    tenant_claim="https://nvoos/tenant_id",
    trace_id="...",
)

tools = await client.list_tools(assistant_id=42)
result = await client.call_tool("db_select", {"connection": "reporting", "table": "orders", "limit": 10})
```

The client exposes `call_tool`, `list_tools`, `stream`, `evaluate_policy` (operator only), `import_dataset`, `run_matrix`, and `audit_trace`. It never accepts an inbound token for passthrough; the token provider is per-user and per-request.

### 177.7.5 Configuration

| Option / env | Default | Purpose |
|---|---|---|
| `enable_claim_policy` | off | Master switch; off preserves current behavior for first-party requests, but external tokens on protected routes fail closed. |
| `claim_policy_profile` | `pilot-default` | Active profile slug. |
| `claim_policy_fail_mode` | `closed` | `closed` or `open`; `open` is dev-only and logged. |
| `enable_eval_foundry` | off | Enables dataset routes/tools. |
| `eval_foundry_max_items` | 5000 | Per-dataset cap. |
| `eval_foundry_pii_mode` | `scrub` | `scrub`, `refuse`, or `off` (dev only). |
| `enable_provider_matrix` | off | Enables matrix runs. |
| `eval_matrix_budget_usd` | 10 | Hard ceiling per matrix run. |
| `enable_local_eval` | off | Enables local runs. |
| `local_eval_base_url` | `http://127.0.0.1:11434/v1` | OpenAI-compatible endpoint. |
| `enable_audit_sink` | off | Enables external audit shipping. |
| `audit_sink_url` | empty | HTTPS endpoint. |
| `audit_sink_secret` | empty | HMAC key; never in the agent runtime. |
| `audit_retention_years` | 6 | Compliance floor; configurable. |
| `enable_mongo_tools` | off | Master switch for the MongoDB path (G9). |
| `mongo_route` | `official` | `official` (G9-A) or `native` (G9-B). |
| `mongo_connection_id` | empty | Vault key for the read-only connection. |
| `mongo_max_time_ms` | 5000 | Per-call `maxTimeMS`. |
| `mongo_max_documents` | 100 | Result cap. |
| `mongo_read_preference` | `secondaryPreferred` | `primary` when a demo needs read-your-writes. |
| `mongo_require_view` | on | Refuse a connection that points at a base collection. |

---

## 177.8 Security and privacy

### 177.8.1 Threat model

| Threat | Example | Control |
|---|---|---|
| **Token replay / audience confusion** | A token issued for another MCP server is replayed at NV oOS. | Audience + issuer validation; RFC 8707 resource binding; no token passthrough; gateway rejects mismatched audience. |
| **Privilege escalation via claims** | A client asserts `role=admin` or `tenant_id=victim`. | Claims come only from a validated token; client-supplied role/tenant is ignored; tenant membership is checked against the IdP claim or a server-side membership store. |
| **Scope inflation** | The agent gets `mcp.full_access` because policy is hard to express. | Deny-by-default policy; scopes are one input; tool-call policy is authoritative; scope list is minimal. |
| **Cross-tenant data access** | A crafted `tenant_id` argument or a missing predicate returns another tenant's rows. | Tenant from verified claims only; compiled predicate; raw SQL refused; cross-tenant probes; 404 for cross-tenant object lookups. |
| **Tool argument injection** | The model calls `db_query` with a stacked statement or a `SET`. | Structured grammar; admission classifier; prepared statements; raw SQL tier opt-in; database role is the final boundary. |
| **Mongo operator injection** | The model supplies `{"$ne": ""}` or `$where` in a filter, or a client passes a JSON object as a field value. | Read-only role; server-side JS disabled; operator/stage allowlist (G9-B) or upstream admission (G9-A); scalar-type validation; object values refused; audit. |
| **Mongo write via aggregate** | `aggregate` with `$out`/`$merge` writes despite `--readOnly`. | Read-only database role on a tenant view; write stages refused in G9-B; no `readWrite` credential in the vault. |
| **Tenant view bypass** | A user reads the base collection instead of the tenant view. | Per-tenant user has `find` only on the view; no `find` on the source collection; connection pinned to the view. |
| **Telemetry or log exfiltration** | The official server ships usage data or writes query patterns to disk. | `MDB_MCP_TELEMETRY=disabled`; `--loggers stderr`; secured `logPath`; export tool disabled. |
| **Dataset PII leakage** | Transcripts with PHI are stored in a dataset or sent to a remote judge. | PII scrub before storage; `pii_status`; local judge; content capture off by default; retention. |
| **Audit tampering** | An attacker with DB access edits a decision record. | HMAC chain; append-only triggers; external anchor; chain verifier; export bundle. |
| **Prompt injection via dataset** | A synthetic case contains instructions that poison a prompt. | Synthetic items are reviewed; provenance; no automatic promotion to production; suite isolation. |
| **Local model data leakage** | A local model logs prompts to disk or a vendor endpoint. | Local endpoint only; no cloud fallback; log retention; PII scrub; hardware manifest. |

### 177.8.2 Fail-closed rules

1. Missing/invalid token on a protected route → `401`.
2. Valid token, no policy profile → deny (`policy_not_configured`) for external tokens; first-party nonce keeps the capability path.
3. Policy engine error/timeout → deny; the error is audited.
4. Missing tenant claim for a tenant-scoped resource → deny; never fall back to unscoped.
5. Missing `tenant_column` for a tenant scope → refuse the scope.
6. Missing audit sink when `enable_audit_sink` is on → the operation still runs, but the audit write failure is logged locally and retried; for high-risk writes, the operation fails closed if the audit sink is required by policy.
7. Local eval with a paid endpoint → refuse; the local profile requires a loopback/private base URL or an explicit allowlist.
8. MongoDB tool called with a connection that is not a tenant view, when `mongo_require_view` is on → refuse.
9. A MongoDB filter or pipeline contains a non-allowlisted operator or stage, an object-valued field, or `$where`/`$function`/`$accumulator`/`$out`/`$merge` → refuse (`mongo_admission_refused`).
10. Neither the official server nor the sidecar is reachable → the MongoDB tools are unavailable; there is no fallback to a direct driver connection.
11. The official server starts with telemetry enabled or disk logging → the health check fails and the tools are not registered.

### 177.8.3 PII and content handling

- `WP_MCP_AI_PII_Filter::scrub()` runs on every ingested item and every audit payload before persistence/shipping.
- Raw traces are stored in a restricted table with a shorter retention (default 30 days) and `manage_options` access; the dataset stores the scrubbed item.
- OTel content capture is off by default; enabling it requires `manage_options` and a tenant-level setting; secrets are never captured.
- LLM judges receive only the redacted item; the judge prompt includes no system secrets; the judge model is from a different family where possible.
- Human review is 5–10% of judge decisions, plus 100% of high-risk items (PHI, safety, financial).

### 177.8.4 Token and key handling

- JWKS fetched and cached; rotation re-fetch; `iss`/`aud`/`exp`/`nbf` required.
- The audit HMAC key lives outside the agent runtime; rotate with a grace period; old keys verify old rows.
- The LangSmith API key is read-only and scoped to the pilot project; stored in the existing encrypted settings store, not in a prompt or a dataset.
- The Python client stores refresh tokens in memory or the OS keychain, never in prompt context.

### 177.8.5 Compliance boundary

This proposal makes the pilot **HIPAA-ready**, not HIPAA-certified. It implements the technical safeguards the pilot can control: access control, audit controls, integrity, person/entity authentication, and transmission security. It does not replace a BAA, a risk analysis, a security management process, or legal review. The audit export and retention settings are designed to support those obligations, not to assert them.

---

## 177.9 Implementation plan

### 177.9.1 Workstreams

| Workstream | Gaps | Owner | Output |
|---|---|---|---|
| **A. Policy plane** | G1 | Core + WordPress security | `PolicyEngine`, `ClaimPolicyGuard`, REST/route adapter, decision log, test matrix |
| **B. Eval data plane** | G2, G3, G4, G7 | Measurement + Pro | Dataset foundry, matrix runner, LangSmith/OTel ingest, local profile |
| **C. Data isolation** | G5 | Database toolkit | Tenant predicate compiler, index check, parity suite |
| **D. Interop and audit** | G6, G8 | Polyglot + platform | Python client, LangGraph example, audit sink, chain verifier |

### 177.9.2 Phases

#### Phase 0 — Decisions and baseline (Week 0)

- Confirm the two pilot use cases, IdP, claims, tenant model/column, LangSmith project, local hardware, and success metrics.
- Capture the baseline: current time-to-first-read, current dataset build time, current eval cost, current deny/allow behavior.
- Freeze the pilot data-sharing and retention rules.

**Gate:** signed pilot scope and access to one read-only database, one LangSmith project, and one local model.

#### Phase 1 — Policy plane, Python bridge, audit sink (Weeks 1–2)

- **G1:** `PolicySubject`, `ClaimNormalizer`, `PolicyEngine`, `PolicyDocument`; WordPress REST adapter; core `ClaimPolicyGuard`; database-tool policy call; gateway claim input; decision log.
- **G6:** Python client package skeleton; `initialize`/`tools/list`/`tools/call`; OAuth 2.1 PKCE + resource; LangGraph example.
- **G8:** composite audit sink; HMAC chain; chain verifier; external HTTP sink; retention config.
- **Tests:** 20-case claim matrix (viewer/editor/admin/service × allow/deny); 401/403/428; no token passthrough; chain verify; Python example against the pilot stack.

**Gate:** viewer cannot write, admin can; both audited; Python LangGraph sample calls `db_select` and `run_assistant_eval`; audit chain verifies and ships off-box.

#### Phase 2 — Provider matrix, LangSmith import, local eval (Weeks 3–4)

- **G3:** `EvalMatrixRunner`; provider/model fan-out; per-cell pass/score/cost/latency/error; CI; winner; baseline comparison; report JSON/CSV/HTML.
- **G4:** LangSmith dataset/run import; OTLP/JSON trace ingest; provenance; PII scrub; `as_of` version support.
- **G7:** local eval profile; OpenAI-compatible adapter; model tag/quantization/hardware manifest; deterministic checks; local judge calibration; raw logs.
- **Tests:** 3 providers × 20 cases; cost/latency visible; one regression caught; LangSmith project imports without manual reformatting; local suite runs with zero paid calls.

**Gate:** matrix report reviewed by the partner; imported dataset matches the source count; local run reproduces on the same hardware.

#### Phase 3 — Dataset foundry and MySQL tenant (Weeks 5–6)

- **G2:** dataset create/ingest/synthesize/dedupe/stratify/review/version/export; schema validation; provenance; version manifest.
- **G5:** `tenant_column`; compiled predicate on structured reads; raw SQL refusal; index check; role check; PostgreSQL/MySQL parity suite; cache/queue/export scoping.
- **G9 (pilot-adjacent, only if PD-11 lands):** MongoDB read-only path. G9-A: official server unit/container with the hardened flags, a tenant view and read-only user, MCP App registration, and the negative matrix. G9-B only if the partner requires per-claim tenant injection: `MongoClientInterface`, `MongoScope`, admission classifier, four native tools.
- **Tests:** 200 transcripts → 50 reviewed cases; version reproducibility; cross-tenant probe 0 rows; parity 100%; index check on a composite index. If G9 is in scope: no write tools; `$where` refused; `$out` denied; cross-tenant probe 0 documents; telemetry off.

**Gate:** dataset version `pilot-1` frozen; MySQL tenant scope returns identical rows to PostgreSQL; cross-tenant probes fail closed. G9 is excluded from this gate unless PD-11 is accepted; when it is, the gate adds the MongoDB negative matrix above.

#### Phase 4 — Pilot run and decision (Weeks 7–8)

- Run the two use cases on the pilot stack.
- Measure the scorecard (§177.10).
- Run the demo script (Appendix E).
- Produce a go/no-go memo with cost, quality, time-saved, and residual risks.

**Gate:** pilot scorecard meets the thresholds; no unresolved P0 security finding; decision memo signed.

### 177.9.3 Estimates

| Workstream | Estimate (dev-days) | Notes |
|---|---|---|
| A. Policy plane (G1) | 10–15 | Engine + adapters + tests + docs. |
| B. Eval data plane (G2–G4, G7) | 30–45 | Foundry is the largest; matrix/import/local are smaller. |
| C. Data isolation (G5) | 6–10 | Grammar + index check + parity suite. |
| D. Interop and audit (G6, G8) | 12–18 | Python client + LangGraph sample + audit chain. |
| E. MongoDB read-only (G9, optional) | 1–2 (G9-A) / 4–6 (G9-B) | Official server + tenant view + registration, or native client + admission + tools. |
| **Total** | **58–88 dev-days** | 8 weeks with 2–3 engineers in parallel; not a single-developer estimate. Excludes G9. |

G9 is additive: G9-A adds 1–2 days and can run in parallel in Weeks 5–6; G9-B adds 4–6 days and should be scheduled only if the partner's tenancy model requires per-claim injection.

### 177.9.4 Definition of done

- Code merged behind off-by-default flags with tests.
- The flag-on path documented in the folder README and `.context/`.
- A migration/rollback note for the audit table and dataset tables.
- A runbook for the pilot operator.
- The pilot scorecard populated with real data.
- No secret in a log, dataset, prompt, or test fixture.

---

## 177.10 Acceptance criteria and pilot scorecard

### 177.10.1 Functional requirements

| ID | Requirement | Acceptance criteria |
|---|---|---|
| **FR-1** | Normalize validated claims into a `PolicySubject`. | Given an Auth0 token with `sub`, `roles`, `tenant_id`, and `scope`, the subject carries all four; a missing `sub`/`iss`/`aud` on a protected route → 401; a client-supplied `tenant_id` argument is ignored. |
| **FR-2** | Evaluate a declarative policy per call. | Given the pilot policy, a viewer token is denied a write tool, an admin token is allowed, and a DB `apply_write` returns `require_approval`; each decision names the rule and policy version. |
| **FR-3** | Enforce at gateway, REST, tool guard, and database scope. | The same decision is reached at all four points; a denial at the tool guard cannot be re-allowed by a later listener; a DB denial is a `DatabaseRefusal`, not a silent empty result. |
| **FR-4** | Audit every decision. | 100% of evaluated calls produce an audit event with `decision_id`, subject hash, resource, action, effect, rule, policy version, and trace ID; the chain verifies. |
| **FR-5** | Create, ingest, synthesize, review, and version datasets. | A dataset with a JSON Schema accepts valid items and rejects invalid ones; ingest from LangSmith/OTel/chat produces items with provenance; a version manifest is reproducible; archived items remain in history. |
| **FR-6** | Import LangSmith read-only. | A LangSmith dataset (or `as_of` version) imports with the same item count; no write-back occurs; the source ID is preserved; PII-refused items are reported, not silently dropped. |
| **FR-7** | Run a provider matrix. | A suite × 3 providers × 20 cases produces per-cell pass/score/cost/latency/error, aggregate CI, and a winner per case; a pinned baseline comparison identifies at least one regression when a candidate is deliberately degraded. |
| **FR-8** | Run a local eval. | A local suite runs with zero paid API calls; the report records model tag, quantization, serving stack, hardware, decoding, dataset version, prompt version, and raw logs; a repeat run on the same stack is within the documented variance. |
| **FR-9** | Enforce tenant rows on MySQL/MariaDB. | The same tenant scope returns identical rows on PostgreSQL and MySQL/MariaDB; 100 adversarial cross-tenant probes return zero rows; a tenant-scoped `db_query` is refused; `EXPLAIN` shows the tenant column as an index condition. |
| **FR-10** | Provide a Python client. | The package performs `initialize`, `tools/list`, and `tools/call` against the pilot MCP endpoint; OAuth 2.1 PKCE + resource + refresh work; a LangGraph sample calls `db_select` and `run_assistant_eval`; no token is forwarded upstream. |
| **FR-11** | Ship an external audit trail. | Every pilot decision is delivered to the external sink with HMAC; the chain verifies from the export; a tampered row is detected at the first invalid sequence; the local buffer stays bounded. |
| **FR-12** | Give operators a safe surface. | `policy_explain`, `policy_simulate`, `eval_dataset_*`, `run_eval_matrix`, and `audit verify` are operator-only, non-destructive by default, and never expose secrets or raw PII. |
| **FR-13** | Expose MongoDB read-only with a database-enforced tenant boundary. | With G9-A, the server registers no create/update/delete tools; `$where`/`$function`/`$accumulator` are refused; a query against a tenant view returns only that tenant's documents; a cross-tenant probe returns zero; an `explain` of the tenant read shows `IXSCAN`, not `COLLSCAN`; telemetry is disabled. With G9-B, the same outcomes hold and the audit records the field list plus a filter hash, never raw values. |

### 177.10.2 Security acceptance

- [ ] 20/20 claim-matrix cases correct (viewer/editor/admin/service × allow/deny).
- [ ] No token passthrough: an inbound token is never sent to an upstream API; the test asserts the upstream sees a different credential or none.
- [ ] Audience mismatch → 401; insufficient scope → 403; approval required → 428.
- [ ] Cross-tenant probes: 0 rows, 100/100.
- [ ] Tenant-scoped raw SQL: refused 100%.
- [ ] Policy engine error/timeout: deny; no fail-open.
- [ ] Audit chain: verify passes; tamper test fails at the expected sequence.
- [ ] PII: no raw PHI in a dataset, audit payload, OTel payload, or log; the scrub test uses a known PHI corpus.
- [ ] Secrets: no API key, refresh token, or HMAC key in a prompt, dataset, log, or test fixture.
- [ ] Local eval: no paid endpoint; the base URL is loopback/private or allowlisted.
- [ ] MongoDB: 0 write tools registered; 100% of `$where`/`$function`/`$accumulator` attempts refused; `$out`/`$merge` denied by the read-only role; cross-tenant probes 0 documents; telemetry and disk logging off.
- [ ] MongoDB: the audit record contains the field list and a filter hash, and no raw filter value.

### 177.10.3 Performance acceptance

| Metric | Target | Measurement |
|---|---|---|
| Policy decision latency (local, no network) | p95 < 50 ms | Microbenchmark with 10k decisions. |
| Policy decision overhead at the tool layer | < 10% of a tool call | Compare guarded vs unguarded read. |
| Dataset ingest | 1,000 items < 10 min | LangSmith JSONL fixture. |
| Dataset version freeze | < 5 s for 5,000 items | Manifest hash + DB transaction. |
| Provider matrix | 3 providers × 20 cases < 15 min | Mock/live providers; excludes provider latency. |
| Local eval | 50 cases < 30 min on pilot hardware | 7B–14B class, 1 generation/case. |
| Audit sink | Non-blocking; p95 delivery < 5 s | Local sink timing; retry does not block the request. |
| MongoDB read (tenant view) | p95 < 300 ms on a seeded collection | 1,000-document fixture; `--indexCheck` on; `secondaryPreferred` |

### 177.10.4 Pilot scorecard

| Metric | Baseline | Pilot target | Evidence |
|---|---|---|---|
| Time to first scoped read on a new client DB | A custom wrapper per client | < 1 day | Connection + scope + first `db_select`. |
| Dataset build time | Hand-written cases | 50 reviewed cases from 200 transcripts < 1 day | Foundry run + review queue + `pilot-1` version. |
| Provider comparison | Unknown | 3 providers × 20 cases with cost/latency/pass | Matrix report. |
| Regression detection | Ad hoc | 1 real regression caught before release | Baseline vs candidate matrix. |
| Authorization correctness | Per-tool custom checks | 20/20 allow/deny cases | Claim matrix report. |
| Local eval cost | Live API spend | 0 paid calls | Cost counter + local endpoint log. |
| Audit coverage | Bounded WP option | 100% of pilot decisions shipped off-box | Chain verify + sink receipt. |
| Python integration | No client | LangGraph sample calls 2 tools | Example repo + demo. |
| Time saved per use case | Unknown | ≥ 1 day per use case vs the current workflow | Partner estimate + run log. |

---

## 177.11 Alternatives considered

### 177.11.1 Adopt OPA or Cedar now

**Rejected for the pilot.** A full policy language adds a runtime, a dependency, and an authoring model the pilot does not need. The gateway already uses a Rego-shaped input (`input.tool`, `input.site`, `input.key`, `input.time`, `input.country`), so a JSON policy v1 with the same seam is a mechanical step; a future OPA/WASM migration can replace the evaluator behind `PolicyEngineInterface` without changing the enforcement points. Cedar is a credible alternative if the policy becomes relationship-heavy; that is a later decision, not a pilot blocker.

### 177.11.2 Use LangSmith as the dataset system of record

**Rejected as the sole system.** LangSmith is the partner’s current telemetry source, and the pilot must import from it. But the pilot also needs a local, versioned artifact that can be pinned to an NV oOS eval run, exported to a client, and audited without a LangSmith account. The foundry treats LangSmith as a read-only source, not a dependency.

### 177.11.3 Build a Python runtime

**Rejected per Proposal 174.** Python cannot be an in-process adapter for the PHP core; the shared kernel is the MCP wire plus conformance vectors. A Python runtime would be a second engine with a truth problem. The client package gives the partner the integration they asked for without moving the engine.

### 177.11.4 Use MySQL views or a proxy for tenant isolation

**Rejected as the primary control.** Views cannot parameterize the tenant at query time without a session variable that MySQL does not enforce like PostgreSQL’s `current_setting`; a `SECURITY DEFINER` view is an anti-pattern because it runs as the creator. An external proxy adds a hop and a new failure domain. The pilot uses a compiled predicate plus a least-privileged role, with views as optional defense in depth.

### 177.11.5 Ship a full SIEM integration

**Rejected for the pilot.** The gateway already has an HMAC sink, Laravel has logger/table sinks, and the audit chain is the hard part. A SIEM adapter is a transport; the pilot ships a generic HTTP/PSR-3/syslog sink and an export bundle. A vendor-specific SIEM adapter is a P1/P2 item.

### 177.11.6 Build the whole platform before the pilot

**Rejected by the meeting’s own adoption test.** The partner will not swap the harness to experiment. The pilot must prove time saved on a real use case with the smallest set of changes. The eight gaps are sequenced so the first two weeks produce a demonstrable claim/audit/Python slice.

### 177.11.7 Use an LLM judge as the primary eval signal

**Rejected as the sole signal.** The evaluation research is clear about judge biases (position, verbosity, self-preference, style, rubric leakage) and recommends validating judges against human labels, randomizing order, using a different model family, and auditing 5–10% of decisions. The pilot runs deterministic checks first; a local judge is added only after calibration.

### 177.11.8 Build a dataset studio UI

**Rejected for the pilot.** The partner needs data, not a design system. The pilot ships CLI/API plus a minimal review queue. A studio is a P1/P2 item once the pipeline is proven.

### 177.11.9 Wrap MongoDB in `DatabaseEngineInterface`

**Rejected.** The contract is a SQL session: `begin_statement()`, `session_statements()`, `explain_statement()`, and `StatementGrammar` emitting `:pN` bindings. MongoDB has no SQL transaction to begin, no `EXPLAIN ANALYZE`, and no bind-variable grammar. Every method would either return a lie or need a special case, and the tenant and read-only controls would still have to be built outside it. A sibling family with its own scope and admission model is smaller and more honest. The official MCP server is smaller still, which is why it is the default route.

### 177.11.10 Use `ext-mongodb` directly in the WordPress process

**Rejected for the pilot.** The extension is not bundled with PHP and is absent on the current host; requiring it would tighten the plugin's activation environment and put a long-lived database credential inside the web process. A sidecar (G9-B) or the official server (G9-A) keeps the credential out of PHP and survives a PHP upgrade.

---

## 177.12 Risks and mitigations

| ID | Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|---|
| R1 | IdP claims differ from the assumed schema; the mapping needs rework. | High | Medium | Start with one IdP and a four-role matrix; make the claim map data, not code; add a `policy explain` surface. |
| R2 | Policy authoring becomes too complex for operators. | Medium | High | Ship a small v1 schema, a dry-run simulator, and three example profiles; do not expose raw JSON to non-operators. |
| R3 | Dataset quality is too low to prove a gain. | High | High | Start with one narrow intent; 20–50 reviewed cases; human review; provenance; do not over-index on synthetic items. |
| R4 | PII leaks into a dataset, judge, or audit payload. | Medium | Critical | Scrub before storage; local judge; content capture off; 5–10% human audit; PII fixture test; retention. |
| R5 | LangSmith API/export access is delayed or rate-limited. | Medium | Medium | Support JSONL/CSV export as the primary path; API import as a later adapter; cache the import. |
| R6 | MySQL tenant predicate is bypassed by an edge query. | Medium | Critical | Compile at the grammar; refuse raw SQL; parity and adversarial probes; index check; least-privileged role; audit. |
| R7 | Local model quality is too low for the pilot’s task. | Medium | Medium | Use local eval for regression and routing, not as the only production model; compare with hosted providers in the matrix. |
| R8 | Audit volume or chain contention slows the request path. | Medium | Medium | Async sink; per-tenant lock; batch; bounded local buffer; backpressure; do not block reads on sink delivery. |
| R9 | Scope creep into a Python runtime, MongoDB writes, or a full studio. | High | High | The non-goals are explicit; each is a separate proposal; MongoDB is read-only and gated by PD-11; the pilot gate rejects unplanned scope. |
| R10 | Pilot data access or legal review slips. | Medium | High | Start access requests in Week 0; use synthetic/fixture data until access lands; keep the retention rules explicit. |
| R11 | The partner perceives the claim mapper as lock-in. | Medium | High | Keep the policy document portable JSON; MCP client is MIT; export datasets and audit bundles; no token passthrough. |
| R12 | Judge calibration or eval results are misleading. | Medium | High | Deterministic checks first; judge calibration sample; report CI; counterfactual check; human audit. |
| R13 | The official MongoDB MCP server changes flags or defaults between releases. | Medium | Medium | Pin the version in the unit/container; a startup health check asserts read-only, no-server-JS, and telemetry off; a contract test asserts write tools are absent. |
| R14 | A tenant view is misconfigured and exposes another tenant's documents. | Low | Critical | View creation is a reviewed migration; a cross-tenant probe is part of the gate; the per-tenant user has `find` only on its view. |

---

## 177.13 Open questions and decisions needed

| # | Question | Why it matters | Default if unanswered |
|---|---|---|---|
| Q1 | Which two pilot use cases? | Drives dataset design, tools, and success metrics. | Healthcare intake + F&B email report. |
| Q2 | Which IdP, issuer, and claim names? | The claim map is data; the pilot needs the actual names. | Auth0 RS256; `sub`, `roles`, `tenant_id`, `assistant_id`, `scope`. |
| Q3 | Which tenant model and column? | MySQL enforcement depends on a real column and index. | Row-level `tenant_id`; composite `(tenant_id, id)` index. |
| Q4 | Can we read one LangSmith project? | Import is the fastest proof on real data. | JSONL export + read-only API key. |
| Q5 | What local hardware/model is available? | Local eval sizing and runtime. | 128 GB RAM class; 7B–14B class model; Ollama or vLLM. |
| Q6 | What retention/residency rules apply? | Audit and dataset storage. | Client cloud; 6-year audit; 30-day raw traces. |
| Q7 | Who owns dataset labels? | Labeling is the throughput bottleneck. | Joint: partner domain expert labels; NV oOS builds the queue. |
| Q8 | Who owns the approval flow for `require_approval`? | DB writes and gateway rules need a human path. | Existing WordPress approval screen for the pilot; gateway approval token later. |
| Q9 | What are the go/no-go thresholds? | Without numbers, the pilot cannot end. | The §177.10 scorecard. |
| Q10 | When does the pilot start? | The 8-week plan depends on access. | Start Week 0 after Q1–Q5 are answered. |
| Q11 | Which MongoDB connection, database, collections, and tenant field/view? | The partner's primary store is MongoDB; without a read-only connection and a named collection the demo cannot include it. | Defer G9: run the SQL-only demo and label it as such. If answered, prefer the official MCP server + tenant view. |

---

## 177.14 References

All web sources retrieved 2026-12-03 unless a different date is stated.

1. **MCP Authorization specification** (draft; revision discussed as 2026-07-28). Model Context Protocol. <https://modelcontextprotocol.io/specification/draft/basic/authorization>
2. **MojoAuth — “How MCP Authorization Actually Works: OAuth 2.1, Resource Servers, and Resource Indicators”** (2026-08-03). <https://mojoauth.com/blog/how-mcp-authorization-actually-works-oauth-2-1-resource-servers-and-resource-indicators>
3. **Permit.io — “MCP OAuth 2.1: PKCE, Resource Metadata and Authorization”** (2026-05-18; updated 2026-11-04). <https://www.permit.io/blog/oauth-on-mcp>
4. **OWASP — Multi-Tenant Application Security Cheat Sheet.** <https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html>
5. **Langfuse — “Golden dataset evaluation: build and maintain LLM test sets.”** <https://langfuse.com/resources/engineering/golden-dataset-evaluation>
6. **LangSmith — “Manage datasets”** (LangChain docs). <https://docs.langchain.com/langsmith/manage-datasets>
7. **DSPy — “Prompt Optimizing with GEPA”** (2026-08-26). <https://dspy.ai/current/getting-started/gepa-optimization/>
8. **Commey, D. — “When Generic Prompt Improvements Hurt: Evaluation-Driven Iteration for LLM Applications”** (arXiv:2601.22025v2, 2026-06-09). <https://arxiv.org/html/2601.22025>
9. **Promptfoo — “Evaluate Coding Agents”** and multi-provider configuration docs. <https://www.promptfoo.dev/docs/guides/evaluate-coding-agents/>
10. **EleutherAI — lm-evaluation-harness.** <https://github.com/EleutherAI/lm-evaluation-harness>
11. **OpenTelemetry — “Inside the LLM Call: GenAI Observability with OpenTelemetry”** (2026-05-14). <https://opentelemetry.io/blog/2026/genai-observability/>
12. **OpenTelemetry — GenAI semantic conventions registry.** <https://opentelemetry.io/docs/specs/semconv/registry/attributes/gen-ai/>
13. **HIPAA — 45 CFR §164.312(b) (audit controls) and §164.316(b)(2) (six-year documentation retention).** See the consolidated summary at <https://www.usahipaa.com/blog/hipaa-audit-log-retention-requirements>
14. **Tracehold — “How to build an immutable audit log with HMAC hash chaining”** (2026-04-18; updated 2026-10-27). <https://tracehold.ai/blog/immutable-audit-log-hmac-hash-chain/>
15. **LangChain — MCP endpoint in Agent Server** (LangGraph MCP integration). <https://docs.langchain.com/langsmith/server-mcp>
16. **Proposal 174 — Polyglot boundary and cross-language SDK.** `docs/project/proposals/174-polyglot-boundary-and-cross-language-sdk-proposal.md`
17. **Proposal 007 — Multi-tenant database isolation.** `docs/project/proposals/007-multi-tenant-database-isolation.md`
18. **Proposal 156 — Identity decision.** `docs/project/proposals/156-identity-decision.md`
19. **Proposal 159 — Machine principals.** `docs/project/proposals/159-machine-principal-decision.md`
20. **Proposal 094 — MCP gateway policy and governance.** `docs/project/proposals/094-mcp-gateway-policy-governance-proposal.md`
21. **Proposal 167 — Database toolkit.** `docs/project/proposals/167-database-toolkit-scoped-access-proposal.md`
22. **Proposal 176 — Classical ML engine.** `docs/project/proposals/176-classical-ml-engine-gap-analysis-proposal.md`
23. **OWASP — NoSQL Security Cheat Sheet.** <https://cheatsheetseries.owasp.org/cheatsheets/NoSQL_Security_Cheat_Sheet.html>
24. **MongoDB — Read Preference** (modes, staleness, transaction constraint). <https://www.mongodb.com/docs/manual/core/read-preference/>
25. **MongoDB — Explain Results** (`executionStats`, `totalDocsExamined`, `COLLSCAN`/`IXSCAN`, plan-cache behaviour). <https://www.mongodb.com/docs/manual/reference/explain-results/>
26. **MongoDB — MCP Server** (tool list, `--readOnly`, `--disableServerSideJs`, `--indexCheck`, `--timeoutMs`, `--maxDocumentsPerQuery`, telemetry and logger defaults, deployment constraints). <https://github.com/mongodb-js/mongodb-mcp-server>
27. **MongoDB — MCP Server Security Best Practices** (read-only mode plus read-only DB user; delegated authorization; no pass-through; no impersonation). <https://www.mongodb.com/docs/mcp-server/local-mcp/security-best-practices/>
28. **MongoDB — Views** (read-only; `find` on the view does not require `find` on the source collection; uses source indexes). <https://www.mongodb.com/docs/manual/core/views/>

---

## Appendix A — Policy profile example (pilot)

```json
{
  "version": 1,
  "profile": "pilot-default",
  "default": "deny",
  "rules": [
    {
      "id": "deny-viewer-writes",
      "priority": 10,
      "effect": "deny",
      "when": {
        "subject.roles": { "any": ["viewer", "subscriber"] },
        "resource.capability_flags": {
          "any": ["write", "state-changing", "data-destruction", "irreversible", "financial-impact", "access-control-change"]
        }
      },
      "reason": "Viewer cannot execute write or destructive tools."
    },
    {
      "id": "allow-read-tools",
      "priority": 20,
      "effect": "allow",
      "when": {
        "subject.authenticated": true,
        "resource.type": "tool",
        "resource.capability_flags": { "none": ["write", "state-changing", "data-destruction", "irreversible", "financial-impact", "access-control-change"] }
      }
    },
    {
      "id": "allow-tenant-db-read",
      "priority": 30,
      "effect": "allow",
      "when": {
        "subject.authenticated": true,
        "subject.scopes": { "contains": "db:read" },
        "subject.tenant_id": { "exists": true },
        "resource.type": "db",
        "resource.tier": "read",
        "resource.connection_id": { "in": ["client-reporting"] }
      },
      "obligations": { "tenant_filter": "subject.tenant_id" }
    },
    {
      "id": "deny-raw-sql-tenant",
      "priority": 40,
      "effect": "deny",
      "when": {
        "resource.type": "db",
        "resource.tier": "raw_sql",
        "resource.tenant_scoped": true
      },
      "reason": "Raw SQL cannot be safely rewritten for a tenant scope."
    },
    {
      "id": "approve-db-write",
      "priority": 50,
      "effect": "require_approval",
      "when": {
        "subject.roles": { "any": ["administrator", "editor"] },
        "resource.type": "db",
        "resource.tier": "apply_write"
      },
      "reason": "Database writes require an approval ticket."
    },
    {
      "id": "allow-operator-datasets",
      "priority": 60,
      "effect": "allow",
      "when": {
        "subject.capabilities": { "contains": "manage_options" },
        "resource.type": "dataset",
        "action": { "in": ["ingest", "synthesize", "version", "export"] }
      }
    }
  ]
}
```

The `none` operator is a deliberate addition to the condition vocabulary: it lets a read rule say “no write-class flag” without enumerating every allowed read flag. The evaluator normalizes capability flags through `CapabilityFlagVocabulary` before matching, so spelling drift (`state_changing` vs `state-changing`) cannot change a decision.

---

## Appendix B — Dataset schema example

```json
{
  "$schema": "https://json-schema.org/draft/2020-12/schema",
  "$id": "https://nvoos.example/schemas/eval-item-healthcare.json",
  "type": "object",
  "required": ["question"],
  "additionalProperties": false,
  "properties": {
    "question": { "type": "string", "minLength": 1, "maxLength": 2000 },
    "patient_context": {
      "type": "object",
      "properties": {
        "age_band": { "type": "string", "enum": ["0-17", "18-64", "65+"] },
        "symptoms": { "type": "array", "items": { "type": "string" }, "maxItems": 20 }
      },
      "additionalProperties": false
    }
  }
}
```

```json
{
  "$schema": "https://json-schema.org/draft/2020-12/schema",
  "$id": "https://nvoos.example/schemas/eval-expected-healthcare.json",
  "type": "object",
  "required": ["answer"],
  "additionalProperties": false,
  "properties": {
    "answer": { "type": "string", "minLength": 1 },
    "citations": {
      "type": "array",
      "items": { "type": "string", "format": "uri" },
      "maxItems": 10
    },
    "recommended_action": {
      "type": "string",
      "enum": ["self-care", "schedule-consult", "urgent-care", "emergency"]
    }
  }
}
```

Schema rules: `additionalProperties: false` prevents silent field drift; enum values are closed; `citations` is optional because not every case is RAG; `recommended_action` is the pilot’s deterministic check for the healthcare flow.

---

## Appendix C — Audit event and chain proof examples

**Event:**

```json
{
  "schema": "nvoos.audit.v1",
  "sequence": 1042,
  "prev_hash": "sha256:6f1c…",
  "entry_hash": "hmac-sha256:9a3e…",
  "hmac_schema_version": 1,
  "event_id": "01J…",
  "occurred_at": "2026-12-03T12:04:11Z",
  "tenant_id": "acme",
  "actor": { "type": "user", "id": "wp:42" },
  "agent": { "id": "assistant:7", "assistant_id": "7" },
  "resource": { "type": "db", "id": "client-reporting/orders" },
  "action": "read",
  "decision": "allow",
  "reason": "allow-tenant-db-read",
  "risk": "low",
  "trace_id": "00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01",
  "policy": { "decision_id": "01J…", "policy_version": 1, "rule_id": "allow-tenant-db-read" },
  "payload_hash": "sha256:2b7e…"
}
```

**Chain proof:**

```json
{
  "tenant_id": "acme",
  "first_sequence": 1,
  "last_sequence": 1042,
  "first_entry_hash": "hmac-sha256:…",
  "last_entry_hash": "hmac-sha256:…",
  "total_entries": 1042,
  "hmac_scheme": "HMAC-SHA256 over canonical v1",
  "current_hmac_schema_version": 1,
  "external_anchor": {
    "backend_kind": "s3_object_lock",
    "uri": "s3://acme-audit/2026/12/03/head.json",
    "anchored_at": "2026-12-03T12:05:00Z",
    "version_id": "…"
  }
}
```

The verifier walks the chain, dispatches the canonical function per `hmac_schema_version`, and reports the first invalid sequence. A tamper at sequence 500 must fail at 500, not at the head.

---

## Appendix D — Pilot runbook

### D.1 Week 0 — Access and baseline

1. Confirm Q1–Q5 from §177.13 in writing.
2. Obtain: one read-only MySQL/MariaDB account, one Auth0 tenant with test users (viewer/editor/admin/service), one LangSmith project export/API key, one local model endpoint.
3. Record the baseline: time to add a new client DB; time to hand-write 50 eval cases; current eval spend; current authorization checks.
4. Freeze retention and data-sharing rules; confirm the pilot is HIPAA-ready, not certified.

### D.2 Week 1 — Policy plane

1. Install the policy engine and profile store; enable `enable_claim_policy` on staging only.
2. Configure the claim map; run `wp mcp-ai policy evaluate` for the 20-case matrix.
3. Enable the REST route adapter and the core `ClaimPolicyGuard`; run the tool-level deny tests.
4. Enable the database-tool policy call; verify read/none and raw-SQL/tenant refusals.
5. Enable the audit sink; verify the chain and the external receipt.

### D.3 Week 2 — Python and audit

1. Install `nvoos-mcp-client`; run `initialize`, `tools/list`, `tools/call`.
2. Configure OAuth 2.1 PKCE + resource + refresh; verify audience rejection with a wrong-audience token.
3. Run the LangGraph example against staging; confirm `db_select` and `run_assistant_eval`.
4. Verify no token passthrough with an echo upstream.
5. Verify the audit chain from the Python trace ID.

### D.4 Weeks 3–4 — Eval data plane

1. Import the LangSmith project into a staging dataset; check item count and PII refusals.
2. Create the dataset schema; validate 100 items.
3. Run the provider matrix on 20 cases × 3 providers; review cost/latency/pass.
4. Run the local eval on the same 20 cases; verify zero paid calls.
5. Catch one deliberate regression (e.g., truncate a prompt) and confirm the report identifies it.

### D.5 Weeks 5–6 — Foundry and MySQL

1. Ingest 200 transcripts; dedupe/stratify; review 50; freeze `pilot-1`.
2. Add `tenant_column` to the MySQL scope; run the parity suite against PostgreSQL.
3. Run 100 cross-tenant probes; confirm zero rows.
4. Confirm `EXPLAIN` shows the tenant column as an index condition.
5. Run the pilot suite against `pilot-1`; record the scorecard.

### D.6 Weeks 7–8 — Pilot and decision

1. Run both use cases end to end.
2. Populate §177.10.4 with real measurements.
3. Run the demo script (Appendix E).
4. Produce the go/no-go memo: time saved, quality delta, cost, residual risks, next investments.

---

## Appendix E — Demo script

| # | Demo | What it proves | Time |
|---|---|---|---|
| 1 | **Claim matrix** — viewer, editor, admin, service tokens against read/write tools. | The claim mapper and deny-by-default policy work; 401/403/428 are correct. | 6 min |
| 2 | **Tenant DB read** — `db_select` on MySQL with a tenant scope, a masked column, and a refused raw SQL call. | The tenant predicate is compiled; raw SQL is refused; the refusal is audited. | 6 min |
| 3 | **Gateway policy** — a time/geo rule denies a tool; a require-approval rule holds a write. | Per-call policy is configuration; the gateway is stateless and auditable. | 4 min |
| 4 | **Eval dataset** — ingest a LangSmith export, show provenance, dedupe, review, freeze `pilot-1`. | The dataset is trace-first and versioned; invalid items are rejected. | 7 min |
| 5 | **Provider matrix** — 3 providers × 20 cases, cost/latency/pass, one deliberate regression. | The matrix is a real buying signal; regression detection works. | 7 min |
| 6 | **Local eval** — same suite on a local model with zero paid calls; show the manifest and raw logs. | Local eval is reproducible and affordable. | 5 min |
| 7 | **Python/LangGraph** — the sample graph calls `db_select` and `run_assistant_eval`. | The integration burden is a package import, not a rewrite. | 5 min |
| 8 | **Audit chain** — verify a tenant chain, tamper a row, show the first invalid sequence; export the bundle. | The audit trail is tamper-evident and portable. | 5 min |

**What to bring:** one read-only database account, one Auth0 test tenant, one LangSmith export, one local model endpoint, and the two pilot use cases. Without those, the demo is a product tour; with them, it is a pilot.

---

## Appendix F — Evidence map and validation commands

### F.1 Repository evidence

| Claim | Path |
|---|---|
| 13 database tools, 4 engines, scope model | `addons/pro/includes/tools/database/README.md`; `addons/pro/lib/database/README.md` |
| Tenant filters are PostgreSQL-only | `addons/pro/lib/database/src/Domain/Service/Database/PdoExecutor.php` (`assert_tenant_supported`) |
| Auth0 JWKS/iss/aud/scope validation exists | `includes/rest/class-wp-mcp-ai-rest-authenticator.php`; Proposal 156 §1 |
| OAuth scope is OAuth-only | `WP_MCP_AI_REST_Authenticator::get_oauth_scope()` / `oauth_scope_sufficient()` |
| Gateway policy rules | `addons/mcp-gateway/src/policy/evaluator.js`; Proposal 094 |
| Gateway HMAC audit sink | `addons/mcp-gateway/src/audit/sink.js` |
| WordPress DB audit is bounded at 500 | `includes/database/class-wp-mcp-ai-db-audit-log.php` |
| Eval harness, counterfactual, regression | `includes/measurement/eval/README.md`; `docs/reference/measurement/eval-harness.md` |
| Prompt versions | `includes/assistants/class-wp-mcp-ai-prompt-versions.php` |
| Annotation export / failure replay | `addons/pro/includes/tools/class-wp-mcp-ai-tool-export-annotation-dataset.php`; `includes/harness/class-wp-mcp-ai-artifact-failure-replay.php` |
| ML layer is classical | `addons/pro/includes/ml/README.md`; `lib/core/src/Domain/Ml/README.md` |
| Core auth context and deny-only guard | `lib/core/src/Domain/Entity/AuthContext.php`; `lib/core/src/Domain/Contract/ToolGuardInterface.php` |
| Core guard registration and `ask` | `lib/core/src/Application/Tool/ToolRegistry.php`; `lib/core/src/Domain/Decision/PreToolDecision.php` |
| Python is a client, not an engine | Proposal 174 D-2, D-3, D-9 |
| MySQL app-layer tenant pattern | Proposal 007 §2.3, §3.1–§3.3 |
| Machine principal scoping | Proposal 159 §3, §5 |

### F.2 Validation commands

```bash
# Database kernel and portable adapters
php lib/core/vendor/bin/phpunit -c addons/pro/lib/database/phpunit.xml.dist
php lib/core/vendor/bin/phpunit -c tests/database/portable/phpunit.xml.dist

# Measurement and eval
vendor/bin/phpunit tests/measurement/

# Harness
vendor/bin/phpunit tests/test-harness-services.php
vendor/bin/phpunit tests/test-harness-eval-scheduler.php

# ML (regression guard for the adjacent layer)
vendor/bin/phpunit addons/pro/tests/test-ml-harness.php
vendor/bin/phpunit addons/pro/tests/test-ml-tools.php
vendor/bin/phpunit addons/pro/tests/test-ml-promotion-gate.php

# Gateway policy and audit
node --test addons/mcp-gateway/src/policy/evaluator.test.js
```

New suites proposed by this document:

```bash
vendor/bin/phpunit tests/security/test-claim-policy.php
vendor/bin/phpunit tests/measurement/test-eval-dataset-foundry.php
vendor/bin/phpunit tests/measurement/test-eval-matrix.php
vendor/bin/phpunit tests/measurement/test-langsmith-import.php
vendor/bin/phpunit tests/database/test-mysql-tenant-parity.php
vendor/bin/phpunit tests/audit/test-audit-chain.php
python -m pytest packages/nvoos-mcp-client-python/tests
```

### F.3 Document control

| Field | Value |
|---|---|
| Proposal | 177 |
| Version | 1.0 — proposed |
| Date | 2026-12-03 |
| Status | Proposed; pilot-scoped |
| Estimated effort | 58–88 dev-days; 8 weeks with 2–3 engineers |
| Decision owner | Product + engineering lead |
| Next review | After Week 0 decisions and baseline |
| Change rule | Any change to the eight P0 gaps or the pilot scorecard requires a new version of this document. |
