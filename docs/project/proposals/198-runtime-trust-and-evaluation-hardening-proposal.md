# 198 — Runtime Trust & Evaluation Hardening: Proposal

| Field | Value |
|---|---|
| **Status** | ✅ Delivered — Epics 1–7 (Epic 8 parked at its gate) |
| **Date** | 2026-12-11 |
| **Priority** | HIGH for WS1–WS2; MEDIUM for WS3–WS6; EXPERIMENTAL for WS7; CONDITIONAL for WS8 |
| **Estimated effort** | 11–17 engineer-weeks for the committed core (WS1–WS6); +4–6 weeks for WS7–WS8 |
| **Scope** | `lib/core`, `lib/wordpress-adapter`, Pro addon ML/security/incident surfaces, plugin settings, tests, docs |
| **Depends on** | [Proposal 176](176-classical-ml-engine-gap-analysis-proposal.md) (ML engine), [Proposal 177](177-pilot-readiness-gap-closure-proposal.md) (pilot readiness) |
| **Research** | [`198-runtime-trust-and-evaluation-hardening-research.md`](198-runtime-trust-and-evaluation-hardening-research.md) |
| **Plan** | [`198-runtime-trust-and-evaluation-hardening-implementation-plan.md`](198-runtime-trust-and-evaluation-hardening-implementation-plan.md) |
| **Explicit non-goals** | Deep learning, model fine-tuning, ATT&CK/LoRA, HyperFast, a new alert transport, a new deployment system, distributed model parallelism, semantic rulers as decision models |

---

## 1. Executive summary

The runtime already has the right architecture: a framework-agnostic orchestration core, a classical ML engine with calibration and model cards, an eval/promotion lifecycle, and a deterministic knowledge router. What it lacks is **evidence discipline at the boundaries**:

1. Routing and cascade decisions use an uncalibrated confidence constant.
2. Evaluation results are recorded, but not bound to a dataset contract or frozen evidence artifact.
3. Drift monitoring is a single PSI check, not a detector-evaluated capability.
4. Evaluation does not report degradation behaviour, a model baseline, or runtime.
5. Content read from shared tools, peers, and stores is not treated as untrusted.
6. The hybrid knowledge router uses static keyword routing and has no regret measurement.
7. Memory salience is model-assigned rather than calibrated.
8. Incident correlation is manual, with no alert bundling or lifecycle grounding.

This proposal closes those gaps with eight workstreams. WS1–WS6 are the committed core; WS7 is an experimental embedding-based salience instrument; WS8 is conditional on incident volume. Every workstream is feature-flagged, backward compatible, and reversible. Nothing begins before its dependency; no new runtime dependency enters `lib/core`; no new alert or deployment system is introduced.

The expected outcome is not "better AI". It is **auditable, calibrated, reversible decisions**: a model answer carries a calibrated confidence; a promoted model carries a verifiable evidence record; a drift alert is backed by a detector that was evaluated; a tool result from a peer is treated as data, not instruction; a routing change is measured by regret.

---

## 2. Problem statement

### 2.1 Cascade confidence is a magic constant

`lib/core/src/Application/Provider/CascadeRouter.php` accepts a tier-1 answer when the validator's confidence is at least `0.85`:

- `DEFAULT_CONFIDENCE_THRESHOLD = 0.85` (line 53).
- Confidence comes only from `ResponseValidatorInterface`; the provider's token probabilities are never read.
- The threshold is global across models and providers.

The JMIR study found that model self-reported confidence is nearly useless for predicting correctness (AUROC 0.52–0.68) while response-token probability is substantially better (0.71–0.87). The runtime already preserves `choices[0].logprobs` in `OpenAiChatResponse`, but nothing extracts or calibrates it. The current design therefore pays for a validator call and still gates on an uncalibrated number.

### 2.2 Evaluation results are not evidence

`WP_MCP_AI_ML_Eval_Suite::record_model_run()` records `pass_rate`, `error_rate`, `abstention_rate`, and raw metrics. It does not record:

- which dataset population was admitted,
- which label source produced the target,
- a hash binding the metrics to the rows,
- a metric version,
- the runtime,
- a baseline model comparison,
- degradation results.

`WP_MCP_AI_ML_Promotion_Gate::verify()` trusts the run history but cannot verify that the run was produced under the declared conditions. `MlService::train()` already computes `training_data_hash` and a model card, and already runs `LeakageDetector`, but the gap between "a hash exists" and "an auditable contract was enforced" is the exact gap the Stream Contracts paper formalises. A promotion can currently be based on a summary whose population is unknown.

### 2.3 Drift is one detector, not a capability

`WP_MCP_AI_ML_Drift_Monitor` runs `Nvoos\Core\Domain\Ml\Service\DriftDetector`, which is a PSI implementation. PSI is a reasonable first detector, but:

- it is sensitive to binning and to low counts;
- it measures magnitude more than shape;
- it has never been benchmarked against alternatives on this runtime's data;
- there is no detector-selection setting or ensemble.

The district-heating benchmark found KSWIN best on detection accuracy, Paired Learners best on downstream improvement, and ADWIN/DDM brittle at default settings. The transferable lesson is not "use KSWIN"; it is **evaluate detectors detector-centrically before trusting one**.

### 2.4 Eval lacks degradation, baseline, and runtime

`MlService::metrics()` reports a trivial baseline (majority class or mean prediction). It does not fit a model baseline, does not test missingness/noise/reduced training data, and does not report runtime. The training-free tabular study found logistic regression and LightGBM win most conditions and that "training-free" shifts cost to inference. The runtime's eight estimators are all classical; the missing evidence is whether the chosen estimator beats a simple baseline **under degraded data** and **at what runtime**.

### 2.5 Shared state is not trust-aware

`InputGuard` inspects user input and redacts PII. `ToolResultSanitizer` strips encoded payloads and oversized strings. Neither treats content read from a shared tool, a peer, a Paper Store record, or a retrieved document as **untrusted input**. The contagion paper's core claim — shared tools are a hidden communication channel, so airgapping agents is insufficient — maps directly onto a runtime with mesh peers, shared memory, shared Paper Store, and an MCP gateway. The MCP security guidance adds confused-deputy and token-passthrough risks at the gateway. Today there is no taint label, no read-time inspection, no read/write asymmetry, and no quarantine state.

### 2.6 The hybrid router is static and unmeasured

`HybridKnowledgeRouter` is a keyword table plus token-overlap search. It is deterministic and auditable, which is the right floor. But:

- it always orders matched sources in a fixed order;
- it has no per-query weighting;
- it has no score fusion;
- there is no oracle/regret measurement, so a change cannot be shown to help.

The query-adaptive hybrid search study's transferable result is that per-query weighting beats one global weight and that component complementarity matters. The neural predictor is out of scope; the evaluation discipline is not.

### 2.7 Memory salience is uncalibrated

Importance is assigned as an enum (`low|medium|high|critical`) or a hand-set number. There is no reproducible instrument for "how important/relevant is this memory to the current task". The semantic-rulers method offers a cheap, calibrated projection — but only for concrete, monotonic concepts, and only inside its calibration bounds.

### 2.8 Incident correlation is manual

`WP_MCP_AI_Incident_CPT` already models a lifecycle: `detected → investigating → identified → monitoring → resolved`, with severity `minor|major|critical`. Auto-creation exists for major status transitions. There is no bundling of heterogeneous signals, no taxonomy grounding, and no next-phase suggestion. The LANCE result — 64.76% with CTI grounding versus 0% zero-shot, and a 15–30 point loss per missing sensor — is a strong argument for grounded, multi-source bundles if this surface is active.

---

## 3. Proposed solution

Eight workstreams, each independently shippable and feature-flagged.

```mermaid
flowchart TB
    subgraph Evidence
        WS2[WS2 Dataset contracts + frozen evidence]
        WS3[WS3 Drift detectors]
        WS4[WS4 Degradation + baselines + runtime]
    end
    subgraph Runtime
        WS1[WS1 Response confidence]
        WS5[WS5 Shared-state trust]
        WS6[WS6 Hybrid router weights + regret]
    end
    subgraph Optional
        WS7[WS7 Semantic rulers]
        WS8[WS8 Incident bundling]
    end
    WS1 --> WS8
    WS2 --> WS3
    WS2 --> WS4
    WS3 --> WS4
    WS1 --> WS6
    WS5 --> WS8
```

### WS1 — Response confidence calibration

**Goal:** replace the global `0.85` with a per-model calibrated confidence signal derived from token logprobs, combined with the existing validator.

**Design:**

- Add `ResponseConfidence` (value: 0..1, source, method, sample size, calibration id, provider, model, in_bounds).
- Add a provider-dialect extractor: OpenAI `choices[0].logprobs.content[]`, Gemini logprob results, Hugging Face token logprobs; a null extractor otherwise.
- Add an aggregation rule (min or geometric mean; versioned per calibration).
- Add an optional calibrator (isotonic, or a temperature-like fallback) fitted on labelled eval cases.
- Extend `CascadeRouter` with a `cascade_confidence_mode` setting: `validator` (default, current behaviour), `response`, or `both`.
- Annotate accepted responses with `nvoos.confidence`; never mutate the provider payload's semantics.

**Enabled by:** the runtime can say "this answer was accepted at calibrated confidence 0.91" and can escalate when the answer token was uncertain, even if a validator approved the text.

### WS2 — Dataset contracts and frozen evidence

**Goal:** every model run and promotion is bound to a validated population and an immutable evidence record.

**Design:**

- Add `DatasetContract`: population predicate, declared cardinality, label source, time/entity scope, content hash, version.
- Validate before training; abort with a typed error on violation.
- Add `EvalEvidence`: run id, model content hash, dataset hash, contract hash, metric version, metrics, baseline, degradation, runtime, code version, frozen timestamp.
- Store evidence in the existing eval run store; expose it through the eval suite and the promotion gate.
- Extend `ModelArtifact` schema to v3 with optional `dataset_contract` and `evaluation_evidence`; hydrate v1/v2 unchanged.
- Promotion gate: evidence must exist, match hashes, and use a supported metric version; rollback keeps its current bypass.

**Enabled by:** an auditor can answer "which rows, which labels, which code, which metrics, and which runtime produced this model?" in one lookup.

### WS3 — Drift detectors

**Goal:** make drift detection a selectable, evaluated capability rather than a single untested PSI check.

**Design:**

- Add `DriftDetectorInterface`, `DriftRequest`, and a generic `DriftSignal` (detector, statistic, threshold, detected, severity, features, metadata).
- Wrap the existing PSI implementation; add KSWIN and Page-Hinkley.
- Add a detector-centric benchmark (MCC, MTTD, false-alarm rate, latency) over synthetic sudden/incremental scenarios.
- Extend the Pro monitor with a `ml_drift_detector` setting: `psi` (default), `kswin`, `page_hinkley`, `ensemble`.
- Ensemble alerts require two detectors to agree or a sustained single-detector signal.
- Keep the existing action payload backward compatible; add keys, do not remove them.

**Enabled by:** a drift alert carries the detector, statistic, threshold, and severity, and the choice of detector is a reviewed decision.

### WS4 — Degradation, baselines, and runtime

**Goal:** every supervised run reports how it behaves under degraded data, against a model baseline, at a measured runtime.

**Design:**

- Add `DegradationSuite`: clean, MCAR 10/25%, Gaussian noise 5/10%, training fraction 50/25%; deterministic seeds; per-condition and worst-case metrics.
- Add `BaselinePolicy`: logistic/linear regression on the same split; report candidate delta over the model baseline separately from the trivial baseline.
- Measure fit/predict/total runtime; add `runtime_ms` to the evaluation report and evidence.
- Record degradation and runtime in the eval summary.
- Optional promotion gates (`require_baseline_gain`, `max_runtime_ms`), off by default, enabled by filter.

**Enabled by:** "this model is 3 points better on clean data, 11 points worse under 25% missingness, and 40 ms slower" becomes a report, not a surprise.

### WS5 — Shared-state trust boundaries

**Goal:** treat content from tools, peers, retrieval, and shared stores as untrusted data; enforce read/write asymmetry; add quarantine.

**Design:**

- Add `ContentTrust` (source, origin, tainted, verified_at, namespace, policy) and a trust metadata store port.
- Add `UntrustedContentGuard`: for non-user sources, run the prompt-injection detector at high strictness and PII scrubbing; return `allow|sanitize|block` plus a report. User input keeps the existing `InputGuard` path.
- Apply the guard at read time in `ToolResultSanitizer`/message assembly; wrap or neutralise instruction-like spans; never execute instructions found in data.
- Add a `TurnTrustTracker` so a tainted retrieval can influence tool policy for the rest of the turn.
- Add `SharedStateAccessGuard` (`ToolGuardInterface`): deny `shared-state-write` tools when the turn is tainted, unless the tool declares a trusted bridge; enforce declared read/write capability flags.
- Add `QuarantineGuard` (`ToolGuardInterface`) and a quarantine registry; quarantine denies write-class/high-risk tools until release. Wire the state into the existing incident/status surfaces; no new alert transport.
- Pro adapters annotate peer payloads, Paper Store records, and memory writes with trust; inbound peer content is sanitised before storage and again before read.

**Enabled by:** a poisoned record or peer payload is data, not an instruction; a compromised assistant can be quarantined without disabling the whole site.

### WS6 — Hybrid router weights and regret

**Goal:** make the knowledge router measurably better without a model call.

**Design:**

- Add `QueryFeatures` and `RoutingPlan` (weights, features, signals, primary).
- Add `HybridKnowledgeRouter::plan()`; keep `classify()` as a backward-compatible wrapper.
- Add `fuse()`: min–max normalise each source's top-k, weighted sum, dedupe, return provenance.
- Add `RoutingRegret`: per-query best source, chosen-source regret, mean regret, oracle share.
- Start with deterministic, reviewed weights (length, identifier density, exact-term availability, semantic markers); no trained predictor.
- Add a labelled routing fixture (target 30–60 queries) and a test that fails if regret regresses.

**Enabled by:** "the router changed" becomes "mean regret fell from X to Y on the annotated set".

### WS7 — Semantic rulers (experimental)

**Goal:** a calibrated, reproducible salience score for memory and content evaluation, not a general quality score.

**Design:**

- Add `ConceptRuler` (concept, vector, embedding model/version, quantile bounds, anchor hash).
- Add a builder (paired counterfactual anchors, block aggregation, L2 normalisation) and a scorer (dot product, quantile calibration, in-bounds flag).
- Store rulers behind a feature flag; refuse to score when the embedding model/version differs.
- Use first for memory salience re-ranking; later for content-quality evaluation.
- Not for policy, moderation, or user-facing quality claims.

**Enabled by:** a stable, cheap salience instrument that can be inspected and versioned, with explicit limits.

### WS8 — Incident bundling and lifecycle grounding (conditional)

**Goal:** turn heterogeneous alerts into provenance-preserving bundles, map them to the existing incident phases, and suggest the next phase.

**Design:**

- Add an `AlertBundler` (health checks, errors, cron, cost, latency) grouped by entity/time/source.
- Ground the mapping in the incident taxonomy/runbooks (options or OKF), not a fine-tuned model.
- Use the provider with structured output; gate auto-apply on WS1 confidence; suggestions only.
- Evaluate next-phase accuracy and per-source ablation on historical incidents.
- Start only if the incident surface has enough volume to evaluate; otherwise park.

**Enabled by:** incidents are correlated from evidence, and the next phase is a suggestion with a confidence and a provenance trail.

---

## 4. Workstream summary

| WS | Priority | Effort | Flag | Default | Reversible |
|---|---|---|---|---|---|
| WS1 Confidence | HIGH | 2–3 wks | `enable_response_confidence` | off | yes |
| WS2 Contracts/evidence | HIGH | 2–3 wks | `enable_dataset_contracts` | off | yes |
| WS3 Drift | MEDIUM | 2 wks | `ml_drift_detector` | `psi` | yes |
| WS4 Degradation | MEDIUM | 1–2 wks | `enable_ml_degradation_suite` | off | yes |
| WS5 Trust | HIGH | 3–4 wks | `enable_shared_state_trust` | off | yes |
| WS6 Router | MEDIUM | 1–2 wks | `enable_router_weights` | off | yes |
| WS7 Rulers | EXPERIMENTAL | 2–3 wks | `enable_semantic_rulers` | off | yes |
| WS8 Incidents | CONDITIONAL | 2–3 wks | `enable_alert_bundling` | off | yes |

---

## 5. Benefits

**Engineering:**

- Calibrated confidence replaces a magic constant; routing decisions become explainable.
- Evaluation becomes evidence-based; promotion becomes auditable.
- Drift detection becomes a capability with a benchmark, not a single untested statistic.
- Shared-state trust closes a class of confused-deputy attacks that airgapping cannot.
- Router changes become measurable instead of argued.

**Product:**

- Operators can answer "why did the assistant escalate?" and "why was this model promoted?".
- Incident correlation can be grounded in the site's own taxonomy and evidence.
- Privacy and provenance controls align with GDPR-style retention and audit expectations.

**Risk:**

- No model is promoted on an unverifiable summary.
- No peer/tool content is trusted by default.
- No drift alert is treated as meaningful without a detector and a threshold.

---

## 6. Risks and mitigations

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Logprobs unavailable or provider-specific | High | Medium | Null extractor; degrade to validator-only; never fabricate confidence; document capability matrix |
| Free-text aggregation is not validated | Medium | High | Pilot min vs geometric mean on the eval set; version the rule; refuse to calibrate across rules |
| Calibration data too small | High | Medium | Require ≥50 labelled cases; mark `uncalibrated`; keep the existing threshold as fallback |
| Schema v3 breaks stored artifacts | Medium | High | `SUPPORTED_SCHEMA_VERSIONS` includes 1/2/3; default fields; round-trip tests for v1/v2 |
| Contracts add friction to `ml_train` | Medium | Medium | Optional argument; default contract derived from rows; warn before failing |
| Drift detector false alarms | Medium | High | Detector-centric benchmark; ensemble/sustained signal; alert-only, no auto-retrain |
| Trust guard false positives | Medium | High | Apply only to non-user sources; preserve structure; log verdicts; allowlist/policy overrides; no blocking of user input |
| Read/write asymmetry breaks legitimate flows | Medium | High | Capability flags with explicit trusted-bridge exception; staged rollout; audit mode first |
| Quarantine abused or over-broad | Low | High | Admin capability required; TTL; audit log; release flow; deny only write-class/high-risk |
| Router weights overfit a small fixture | Medium | Medium | Hand-set weights; 30–60 queries; report regret; revert on regression |
| Semantic rulers misused as quality scores | Medium | High | Feature flag; documentation; out-of-bounds refusal; memory-only initial scope |
| Incident bundler has insufficient data | Medium | Medium | Conditional gate; park if <30 incidents/quarter |
| Scope creep / reading replaces shipping | High | High | Phase gates; WS1–WS2 first; optional streams require a separate approval |

---

## 7. Rollout

**Stage 0 — Foundations (week 1).** Value objects, interfaces, flags, metric versioning, test fixtures. No behaviour change.

**Stage 1 — Confidence + evidence (weeks 2–5).** WS1 and WS2. Both off by default; shadow mode records confidence and evidence without acting. Calibrate on the existing eval set. Enable per assistant only after the reliability report passes.

**Stage 2 — Drift + degradation (weeks 6–8).** WS3 and WS4. Run detectors in shadow; compare MCC/MTTD/FAR; keep PSI as default until the local benchmark justifies a change. Degradation suite on by default for new runs (report only, no gate).

**Stage 3 — Trust (weeks 9–12).** WS5. Start in `log` mode: annotate trust, record would-be blocks, do not deny. Then enable `warn` for tool/peer content, then `block` for high-confidence injection patterns. Quarantine manual-only first.

**Stage 4 — Router + optional (weeks 13–17).** WS6, then WS7 behind a flag. WS8 only if the incident volume gate is met.

**Rollback:** every workstream has a flag; no data migration is destructive; schema v3 is additive; drift detector selection is a setting; quarantine is TTL-bound.

---

## 8. Success metrics

| Workstream | Metric | Target |
|---|---|---|
| WS1 | AUROC of confidence vs correctness | ≥0.70 on the local labelled set |
| WS1 | ECE improvement over self-report | ≥30% relative reduction |
| WS1 | p95 extraction + calibration overhead | ≤50 ms |
| WS2 | Promotions with valid evidence | 100% of new promotions |
| WS2 | Hash mismatch escapes | 0 |
| WS3 | Detector benchmark | KSWIN ≥ PSI on sudden shift; PH lower MTTD |
| WS3 | False-alarm rate | No increase vs PSI baseline |
| WS4 | Runs with baseline + runtime + degradation | 100% of new supervised runs |
| WS5 | Seeded injection payloads reaching the model unmarked | 0 of 20 |
| WS5 | Legitimate tool results corrupted | 0 |
| WS6 | Mean regret vs current router | Improvement on the annotated set; no `classify()` regression |
| WS7 | Ruler monotonicity | Spearman ρ ≥0.8 on the anchor ladder |
| WS8 | Next-phase accuracy vs baseline | ≥15 points over the no-bundle baseline, if enabled |

---

## 9. Decisions required

| ID | Decision | Recommendation |
|---|---|---|
| D1 | Free-text confidence aggregation | Pilot `min` and geometric mean; choose per model; version the rule |
| D2 | Confidence default | Off by default; opt-in per assistant after calibration |
| D3 | Artifact schema | v3 additive, hydrate v1/v2 unchanged |
| D4 | Drift default | Keep PSI default; KSWIN opt-in; ensemble after local benchmark |
| D5 | Trust enforcement mode | `log → warn → block`; quarantine manual first |
| D6 | Router weights | Hand-set, reviewed; no trained predictor in this proposal |
| D7 | Semantic ruler scope | Memory salience only; experimental; no decisions |
| D8 | Incident bundler | Go only if ≥30 incidents/quarter and labelled history exists |

---

## 10. What we are not doing

- No LoRA fine-tuning, ATT&CK taxonomy, or model training inside the plugin.
- No HyperFast, no LightGBM dependency, no deep-learning estimator.
- No neural α predictor for retrieval.
- No semantic ruler as a decision model or user-facing quality score.
- No new alert transport, deployment system, or database table.
- No adoption of Hive's implementation; only its control-plane patterns if distributed inference is ever built.
- No change to `classify()` output, tool response envelopes, or existing action payloads.

---

## 11. References

The evidence table, grades, and standards are in the research note. Key sources:

- Bentegeac et al., *J Med Internet Res* 2025. <https://doi.org/10.2196/64348>
- Posokhov et al., *Mach Learn Knowl Extr* 2026. <https://doi.org/10.3390/make8040091>
- Le et al., *Cybersecurity* 2026. <https://doi.org/10.1186/s42400-026-00628-w>
- Abonyi & Tombor, *Array* 2026. <https://doi.org/10.1016/j.array.2026.101249>
- Ekici et al., *IEEE Access* 2026. <https://doi.org/10.1109/ACCESS.2026.3738662>
- Derzsi et al., *Energy and AI* 2026. <https://doi.org/10.1016/j.egyai.2026.100788>
- Chanda, *Array* 2026. <https://doi.org/10.1016/j.array.2026.101049>
- Lin et al., *IEEE TMLCN* 2026. <https://doi.org/10.1109/TMLCN.2026.3736372>
- OWASP Top 10 for LLM Applications 2025. <https://genai.owasp.org/llm-top-10/>
- NIST AI 600-1. <https://doi.org/10.6028/NIST.AI.600-1>
- MCP Security Best Practices. <https://modelcontextprotocol.io/specification/2025-06-18/basic/security_best_practices>
