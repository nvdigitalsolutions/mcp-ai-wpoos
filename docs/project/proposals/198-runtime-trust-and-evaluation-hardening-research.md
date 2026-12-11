# 198 — Runtime Trust & Evaluation Hardening: Research Notes

| Field | Value |
|---|---|
| **Status** | 📚 REFERENCE |
| **Date** | 2026-12-11 |
| **Proposal** | [`198-runtime-trust-and-evaluation-hardening-proposal.md`](198-runtime-trust-and-evaluation-hardening-proposal.md) |
| **Plan** | [`198-runtime-trust-and-evaluation-hardening-implementation-plan.md`](198-runtime-trust-and-evaluation-hardening-implementation-plan.md) |
| **Scope** | Evidence review for confidence calibration, evaluation evidence, drift detection, degradation testing, shared-state trust, hybrid retrieval, semantic rulers, and incident lifecycle |
| **Method** | Full-text review of 11 papers; standards review of OWASP, NIST, MCP, calibration, dataset/model documentation, IR evaluation, and reproducibility practice |

---

## 0. How to read this note

Each source is graded for the strength of evidence it provides, not for how interesting it is:

| Grade | Meaning | Use in this programme |
|---|---|---|
| **A** | Standard, replicated result, or normative external standard | Adopt as a design constraint |
| **B** | Single peer-reviewed study with a clear method and stated limitations | Adopt the mechanism, validate locally before defaulting it on |
| **C** | Prototype, tool paper, simulation-only, or conceptual | Use as architecture reference; do not cite as proof of effect |

The rule for admission into the implementation plan is simple: **a recommendation needs either an A source, or a B source plus a local experiment that can falsify it.** Nothing in this programme is adopted because a paper's abstract sounded relevant.

---

## 1. Papers reviewed

### 1.1 Confidence calibration

**Bentegeac R, Le Guellec B, Kuchcinski G, Amouyel P, Hamroun A. Token Probabilities to Mitigate Large Language Models Overconfidence in Answering Medical Questions: Quantitative Study. *J Med Internet Res.* 2025;27:e64348.**
<https://doi.org/10.2196/64348>

**Grade B.**

| Item | Finding |
|---|---|
| Design | 9 LLMs; 2,522 USMLE/MedQA questions; replication on MedMCQA, MedQA Mainland China, Taiwan, and French datasets; temperature 0 and 0.5; four prompting variants |
| Expressed confidence | Models self-rated 90–100 on the 0–100 scale regardless of correctness; AUROC for predicting correctness 0.52–0.68 |
| Response-token probability | AUROC 0.71 (Phi-3-Mini) to 0.87 (GPT-4o); significantly better than expressed confidence in every model |
| Calibration | All models imperfectly calibrated, generally overconfident; entropy and perplexity underperformed token probability |
| Limitation | Single-token multiple-choice answers only; free-text aggregation is explicitly left open |

**What transfers:** use provider-side token logprobs as a confidence signal; never trust model self-report; calibrate per model; treat the signal as probabilistic, not decisive.

**What does not transfer:** the exact AUROC values, the single-token extraction rule, or the assumption that a threshold tuned on medical MCQs generalises to chat turns.

---

### 1.2 Hybrid retrieval

**Posokhov P, Skrylnikov S, Masliukhin S, Zavgorodniaia A, Koroteeva O, Matveev Y. Query-Adaptive Hybrid Search. *Machine Learning and Knowledge Extraction.* 2026;8(4):91.**
<https://doi.org/10.3390/make8040091>

**Grade B.**

| Item | Finding |
|---|---|
| Method | BM25 + dense fusion; query-driven α prediction from query embedding (101-bin classifier, 1D convolution smoothing); two predictor sizes; antagonist negative sampling |
| Result | MLDR nDCG@10 74.3 vs mGTE-TRM 71.3 and BGE-M3 65.0; MIRACL 67.1; 92.54% of the per-query oracle |
| Mechanism | Long documents favour lexical signals; short passages favour semantic signals; per-query choice beats one global weight by roughly 4 points |
| Cost | The lightweight predictor is a single forward pass; the full predictor is ~300M parameters and still much cheaper than a 7B LLM judge |
| Limitation | BM25-only sparse component; trained predictor requires labelled relevance data; not evaluated on curated structured knowledge |

**What transfers:** per-query weighting, source normalisation, and **oracle-regret evaluation**. The finding that component complementarity matters more than standalone accuracy is directly applicable to OKF/vector/Paper Store routing.

**What does not transfer:** the trained neural predictor. `HybridKnowledgeRouter` has no relevance-labelled corpus at that scale, and a 300M encoder is out of scope for a WordPress plugin.

---

### 1.3 Multi-agent prompt-injection contagion

**Le TD, Dinh TD, Nguyen TLQ, Nguyen CD. Cross-layer contagion of prompt injections in multi-agent swarms: a multiplex microscopic Markov chain approach. *Cybersecurity.* 2026;9:191.**
<https://doi.org/10.1186/s42400-026-00628-w>

**Grade B for the mechanism; the numerical results are simulation-only.**

| Item | Finding |
|---|---|
| Model | Coupled multiplex MMCA: SEIQ on the agent layer, SIS on the tool layer; bipartite agent–tool coupling; three transmission pathways |
| Core claim | Agents that never communicate directly can cross-infect through shared MCP tools — a swarm-level confused-deputy cascade |
| Results | Tool-side controls can dominate agent-side hardening; quarantine is the most sensitive control (removing it raised R₀ from 28.85 to ~1490 in the reported model); sparsest empirical topology showed 1.50× amplification |
| Practical prescriptions | Zero-trust tool provisioning, isolate high-degree shared tools, prioritise tool sandboxing over semantic firewalls, enforce read/write asymmetry, treat tool output as untrusted |
| Limitations | No empirical calibration of any parameter; static symmetric topology; homogeneous transmission rates; semantic attack mechanics abstracted into scalar β; the authors explicitly warn the smooth defence-efficiency assumption is idealised |

**What transfers:** the threat model — **shared state is a communication channel**. The control priorities: capability scoping, read/write separation, quarantine, and untrusted-read handling.

**What does not transfer:** the R₀ formula, the budget-allocation theorem, or any claim that a specific budget split is optimal in production.

---

### 1.4 Semantic rulers

**Abonyi J, Tombor P. Semantic rulers: Continuous measurement of abstract concepts in LLM embedding spaces. *Array.* 2026;32:101249.**
<https://doi.org/10.1016/j.array.2026.101249>

**Grade B.**

| Item | Finding |
|---|---|
| Method | Paired counterfactual anchors generated per block/domain; mean normalised difference → concept vector; projection; quantile calibration to [0,1] |
| Result | Level-guided correlation r ≈ 0.95 for text; multimodal fusion best (MAE 0.0825); cross-architecture consistency across Gemini and OpenAI embeddings |
| External check | r ≈ 0.7666 against GHSL settlement classes on real street imagery |
| Cost | One dot product at inference; matches an LLM judge on the studied tasks at a fraction of the cost |
| Limits | Embedding bias inherited; fails on relational/abstract concepts; linearity is an assumption; direction variance at finite sample; calibration bounds are domain-specific; no human-perceptual validation |

**What transfers:** a cheap, reproducible way to score **concrete, monotonic concept axes** (importance, formality, urgency, brand fit) once anchors are calibrated and versioned.

**What does not transfer:** general "quality" scoring, policy decisions, or any use outside the calibration bounds.

---

### 1.5 Evaluation contracts

**Ekici S, Uyar M, Üstündağ M. Stream Contracts: An Auditable and Reproducible Evaluation Framework for RGB–Depth AAV Detection. *IEEE Access.* 2026;14:152458–152468.**
<https://doi.org/10.1109/ACCESS.2026.3738662>

**Grade B.**

| Item | Finding |
|---|---|
| Contract | `C = (D, O, L)`: admissible data population/cardinality, decidable co-observability/selection predicate, label ownership/provenance |
| Enforcement | `AssertValid(C)` runs before training; a violation aborts the run |
| Evidence | Every reported metric is bound to a frozen training export; no post-hoc checkpoint selection |
| Finding | Only 44.1% of training depth frames and 10.1% of test frames satisfied strict identity-level pairing; selection rules change **which population** is evaluated, not just how well the model scores |
| Limitation | Vision-domain specifics; single software stack; pairing rule is one defensible definition, not a universal one |

**What transfers:** the contract tuple, pre-run validation, and frozen evidence artifacts. This maps directly onto `MlService::train()`, `WP_MCP_AI_ML_Eval_Suite`, and the promotion gate.

**What does not transfer:** identity pairing, modality rules, or any YOLO-specific result.

---

### 1.6 Online regression and drift

**Abu-Shaira M, Shi W. OLR-WAA: Adaptive and Drift-Resilient Online Regression with Dynamic Weighted Averaging. *Data Science and Engineering.* 2026;11:116–142.**
<https://doi.org/10.1007/s41019-025-00312-y>

**Grade B.**

| Item | Finding |
|---|---|
| Method | Hyperparameter-free online regression; base and incremental hyperplanes combined by EWMA; KPI window with dynamic threshold `z·σ`; drift magnitude relative to the window mean; adaptive smoothing α |
| Result | Matches batch regression in static settings; bridges the gap on drift datasets; conservative updates prioritise stable, high-confidence points |
| Limitation | Regression only — no classification path; base learners are linear; KPI-driven adaptation assumes a meaningful continuous performance signal |

**What transfers:** the **KPI-window drift mechanism** (bounded window, dynamic threshold, drift magnitude, adaptive weight) and the conservative-update idea. The model itself is a poor fit for a binary tool scorer.

---

**Derzsi K, Klingebiel J, Müller D. Concept drift detection in district heating: A characterization framework and detector-centric benchmark. *Energy and AI.* 2026;25:100788.**
<https://doi.org/10.1016/j.egyai.2026.100788>

**Grade B.**

| Item | Finding |
|---|---|
| Design | 8 detectors; 9 scenarios (sudden and incremental, 3 severities); hyperparameter, noise, and real-world robustness studies; detector-centric protocol |
| Detection accuracy | KSWIN (Kolmogorov–Smirnov windowing) ranked highest |
| Downstream utility | Paired Learners gave the best model-improvement result; performance-based methods had lower detection latency |
| Failure modes | ADWIN and DDM were brittle at default/median settings (negative MCC on incremental shape drift) and degraded under noise; incremental shape drift was the hardest case for all methods; maximum MCC 0.32 |
| Practical guidance | Sensitivity parameters are the main source of variability; reference windows must cover seasonality; do not conflate detection accuracy with downstream adaptation gain |

**What transfers:** the **detector-centric evaluation protocol** (MCC, MTTD, false-alarm rate, latency, noise robustness) and the detector shortlist. KSWIN is the first data-distribution candidate; Page-Hinkley or DDM is the first performance-based candidate.

**What does not transfer:** the absolute rankings (smooth seasonal thermal load is not sparse acceptance history) or the specific hyperparameters.

---

### 1.7 Tabular baselines and degradation

**Chanda MSU. Revisiting training-free tabular models: A robustness and efficiency study. *Array.* 2026;31:101049.**
<https://doi.org/10.1016/j.array.2026.101049>

**Grade B.**

| Item | Finding |
|---|---|
| Design | 17 binary-classification datasets; 15 seeds; 13 conditions per dataset; 19,890 evaluations |
| Result | HyperFast default won 0 of 224 conditions; HyperFast tuned won 30, mostly extreme-imbalance + degraded data, at 81–16,191× the inference cost of logistic regression |
| Baselines | Logistic regression won 86 conditions; LightGBM won 61; together 66% of wins |
| Guidance | Start with LR; add a gradient-boosted baseline; report runtime; test under missingness/noise/reduced data; use significance testing |
| Limitation | Synthetic perturbations; fixed/lightly tuned configurations; binary classification only |

**What transfers:** the default-estimator policy, the degradation conditions, and the reporting requirements. This validates the existing simple-estimator set and exposes the missing gradient-boosted baseline.

**What does not transfer:** adopting HyperFast, or importing LightGBM into a PHP package.

---

### 1.8 Incident lifecycle grounding

**Lin Y-D, Chang C-Y, Sudyana D, et al. LLM-Driven Alert Correlation and Lifecycle Prediction With Threat Intelligence for Attack Forensics. *IEEE Transactions on Machine Learning in Communications and Networking.* 2026;4:1491–1512.**
<https://doi.org/10.1109/TMLCN.2026.3736372>

**Grade B, controlled testbed.**

| Item | Finding |
|---|---|
| Method | Fine-tuned Gemma 3-4B with LoRA adapters; CTI-grounded supervised lifecycles; prompt search by NLL; sliding telemetry bundles |
| Result | Lifecycle recovery 64.76% with CTI and all four sensor channels; 27.82% for LCS without CTI; 0% zero-shot for all LLMs including a security-specialised 8B model |
| Ablation | Removing one sensor cost 15–30 points; no single sensor compensates for the others |
| Prediction | 77.10% next-technique accuracy at beam 3 / repetition penalty 1.0 within a two-second budget; top-k adds 10–15% |
| Limitations | Replay-based synthetic testbed; single-label, single-lifecycle assumption; linear sequences rather than graphs; no cross-organisation validation; possible public-corpus overlap (argued against) |

**What transfers:** the pipeline shape (normalise heterogeneous alerts → provenance-preserving bundle → taxonomy grounding → next-state prediction), the result that **grounding dominates model size**, and the sensor-ablation evaluation.

**What does not transfer:** LoRA fine-tuning, ATT&CK specifics, the absolute accuracy, or the two-second budget.

---

### 1.9 Privacy middleware

**Asimine AI, Ricardo FSD, Torgo F, Choudhary G, Dragoni N. PromptShield: Protecting User Privacy in AI Chatbots. *Software.* 2026;5(2):24.**
<https://doi.org/10.3390/software5020024>

**Grade C.**

| Item | Finding |
|---|---|
| Architecture | Normalise → regex structured PII → xlm-roberta NER → GDPR category mapping → topic/risk prioritisation; user disclosure and retention dashboard |
| Detection | Precision 0.416, recall 0.709, F1 0.525 on 2,000 synthetic PII samples; intentionally recall-first |
| Study | 83-participant survey on privacy concerns and control preferences |
| Limit | Research prototype; synthetic data; no compliance certification; false positives absorbed by human confirmation |

**What transfers:** the layered pipeline order, the GDPR category vocabulary, and the retention/disclosure split. Not the detector.

---

### 1.10 Distributed Ollama inference

**Vake D, Vičič J, Tošić A. Hive: A secure, scalable framework for distributed Ollama inference. *SoftwareX.* 2025;30:102183.**
<https://doi.org/10.1016/j.softx.2025.102183>

**Grade C (tool paper).**

| Item | Finding |
|---|---|
| Architecture | HiveCore proxy (Java, SQLite, tokens, queues) + HiveNode worker (Rust, outbound-only connection, local Ollama) |
| Design | Model-based and worker-targeted queues; client/worker/admin token roles; node states; streaming passthrough; rotation to reduce model switching |
| Limits | No distributed execution across machines; no persistent queue or retry for in-flight tasks; no evaluation of throughput or failure rates |

**What transfers:** the control-plane/worker split, outbound-only connectivity, role-scoped tokens, and model-aware queueing. Not the implementation and not a fault-tolerance claim.

---

## 2. External standards and best practice

| Source | What it establishes | Where it binds |
|---|---|---|
| **OWASP Top 10 for LLM Applications 2025** — <https://genai.owasp.org/llm-top-10/> | LLM01 prompt injection; LLM02 sensitive information disclosure; LLM06 excessive agency; LLM08 vector and embedding weaknesses | Trust boundaries, quarantine, tool scoping, retrieval trust |
| **NIST AI 600-1, Generative AI Profile** — <https://doi.org/10.6028/NIST.AI.600-1> | Risk management across the AI lifecycle; documentation, testing, incident response, and human oversight expectations | Evaluation evidence, drift monitoring, incident lifecycle |
| **MCP Security Best Practices** — <https://modelcontextprotocol.io/specification/2025-06-18/basic/security_best_practices> | Confused deputy, token passthrough, session hijacking, SSRF, local server compromise, scope minimisation | Shared-state trust, mesh/gateway review, per-client consent |
| **Guo C, Pleiss G, Sun Y, Weinberger KQ. On Calibration of Modern Neural Networks. ICML 2017** — <https://arxiv.org/abs/1706.04599> | Modern networks are poorly calibrated; temperature scaling is a strong, simple post-hoc calibrator | Confidence calibration method selection |
| **El-Yaniv R, Wiener Y. On the Foundations of Noise-free Selective Classification. JMLR 2010** — <https://jmlr.org/papers/v11/el-yaniv10a.html> | Risk–coverage trade-off; a reject option trades coverage for accuracy | Threshold selection for confidence gating |
| **Gebru T, et al. Datasheets for Datasets. CACM 2021** — <https://arxiv.org/abs/1803.09010> | Document motivation, composition, collection, and recommended uses of datasets | `DatasetContract` fields |
| **Mitchell M, et al. Model Cards for Model Reporting. FAT* 2019** — <https://arxiv.org/abs/1810.03993> | Document intended use, evaluation conditions, and disaggregated performance | Model card and evidence artifacts |
| **Thakur N, et al. BEIR. NeurIPS 2021** — <https://arxiv.org/abs/2104.08663> | Heterogeneous retrieval evaluation; BM25 is a robust baseline; report per-dataset and average results | Router regret evaluation |
| **NeurIPS Paper Checklist** — <https://neurips.cc/public/guides/PaperChecklist> | Reproducibility, limitations, experimental detail, compute reporting, statistical significance | Evaluation evidence requirements |
| **Gama J, et al. A Survey on Concept Drift Adaptation. ACM CSUR 2014** — <https://doi.org/10.1145/2523813> | Drift taxonomy (sudden, gradual, incremental, recurring) and detector/adaptation families | Drift scenario design and vocabulary |
| **Page ES. Continuous Inspection Schemes. Biometrika 1954** — <https://doi.org/10.1093/biomet/41.1-2.100> | Cumulative-sum change detection | Page-Hinkley detector |
| **Järvelin K, Kekäläinen J. Cumulated Gain-based Evaluation of IR Techniques. ACM TOIS 2002** — <https://doi.org/10.1145/582415.582418> | nDCG | Router ranking metric |

---

## 3. Design notes

### 3.1 Confidence calibration

**Signal.** For OpenAI-compatible responses, the content-token logprobs are in `choices[0].logprobs.content[]`. For Gemini, the response exposes logprob results when `responseLogprobs` is enabled. Hugging Face exposes token logprobs when requested. Providers without logprobs must degrade to the existing validator-only path, not to a fabricated confidence.

**Aggregation.** The JMIR study used a single answer token. Free-text chat needs a defined rule. Candidates:

1. `min` over content tokens — conservative, catches a single uncertain token;
2. geometric mean over content tokens — smooth, length-sensitive;
3. 10th-percentile token probability — robust to a few low-probability function words.

The plan pilots (1) and (2), reports both, and selects per model on the local eval set. The rule is versioned so a stored calibration cannot be applied to a different aggregation.

**Calibration.** Fit an isotonic or Platt map from raw confidence to empirical correctness on a held-out eval set. Report expected calibration error (ECE), Brier score, and a reliability curve. Refuse to fit with fewer than 50 labelled cases per model; mark the result `uncalibrated` otherwise. Per Guo et al., a one-parameter temperature-like map is the fallback when data are scarce.

**Threshold.** Choose by risk–coverage, not by a round number. Given a target selective accuracy, pick the lowest threshold that meets it on the calibration set, and report the resulting coverage. The existing `0.85` becomes a per-model calibrated value, not a global default.

### 3.2 Dataset contracts and frozen evidence

A **contract** is a declarative tuple:

- **Population** — required fields, target column, time window, entity/tenant scope, allowed label sources.
- **Cardinality** — the declared row count before training.
- **Label ownership** — how the label was produced and when; forbids eval labels appearing in training rows.
- **Fingerprint** — canonical hash of the selected rows and the contract itself.

Validation runs before fitting and aborts with a typed error. The contract hash, dataset hash, metric version, model content hash, and code version form an **evidence record**. The promotion gate verifies the record rather than trusting a summary. This is the Stream Contracts tuple adapted to tabular/agent data.

The existing `training_data_hash` and `model_card` already carry part of this. The change is to make the contract explicit, validated, and bound to the eval run.

### 3.3 Drift detection

**Detectors:**

| Detector | Family | Signal | Strength | Weakness |
|---|---|---|---|---|
| PSI | Distribution | Binned feature shift | Already implemented; interpretable | Needs bins; insensitive to shape change at low counts |
| KSWIN | Distribution | Windowed Kolmogorov–Smirnov statistic | Best detection accuracy in the benchmark; non-parametric | Needs a reference window; slower to confirm |
| Page-Hinkley | Performance | Cumulative deviation of a error/mean signal | Low latency; simple | Sensitive to calibration; noise-sensitive |

**Evaluation protocol:** detector-centric, not adaptation-centric. For a labelled drift stream, compute MCC against ground-truth drift windows, mean time to detection (MTTD), false-alarm rate, and computational cost. Evaluate separately from downstream retrain gain. Require an ensemble or a sustained signal before acting.

**Operating rule:** reference windows must cover the seasonality of the signal. For weekly acceptance history, 8–12 weeks is the starting point, not 7 days. Sensitivity is the main tuning parameter; set it from the local benchmark, not from the paper.

### 3.4 Degradation, baselines, and runtime

**Conditions:** clean, MCAR missingness (10%/25%), Gaussian feature noise (5%/10% of feature standard deviation), training-fraction reduction (50%/25%). Deterministic seeds; report mean and worst case.

**Baseline policy:** logistic regression for classification, linear regression for regression, fitted on the same split. Report the candidate's delta over the model baseline, separate from the trivial majority/mean baseline that already exists. Do not gate promotion on baseline gain by default; report first, gate opt-in.

**Runtime:** measure fit, predict, and total wall-clock time. Store `runtime_ms` in the evidence record. A model that cannot report its inference cost is not promotable to a latency-sensitive alias.

### 3.5 Shared-state trust

The contagion paper's mechanism maps to a **taint model**:

- Every content item carries `source` (`user`, `tool`, `peer`, `retrieval`, `system`), `origin`, `tainted`, and `verified_at`.
- User input is handled by the existing `InputGuard`; the new guard applies to non-user sources.
- Untrusted content is inspected at **read** time, not only at write time. A poisoned Paper Store record or peer payload is dangerous when it enters an agent's context.
- Read/write asymmetry: a tool that writes shared state may not also be the unrestricted reader of that state in the same trust domain. This is enforced with capability flags plus a runtime guard, not with a naming convention.
- Quarantine is a state on the principal/assistant: write-class and high-risk tools are denied until released. This is a `ToolGuardInterface`, so it composes with the existing policy pipeline.
- The MCP confused-deputy and token-passthrough guidance applies to the gateway/mesh review: per-client consent, audience-bound tokens, no token passthrough, session binding.

### 3.6 Hybrid retrieval

**Features:** query length, token count, identifier/code density, digit ratio, question form, language, exact-term availability, semantic markers.

**Weights:** start deterministic (hand-set per source, approved), not trained. The paper's contribution that transfers is the *per-query* weighting and the evaluation, not the neural predictor.

**Fusion:** min–max normalise each source's top-k scores, weighted sum, dedupe by record id, return provenance. Keep `classify()` unchanged for backward compatibility; add `plan()` and `fuse()`.

**Regret:** for a labelled query set, compute the best source per query and the rank of the chosen source. Report mean regret and oracle share. This is the metric that tells you whether routing changes are real.

### 3.7 Semantic rulers

**Method:** generate paired anchors per concept across blocks; embed; average normalised differences; L2 normalise; store the vector with the embedding model id/version and quantile bounds; score by dot product and quantile calibration.

**Use:** memory salience re-ranking and content-quality evaluation only. Not policy, not moderation, not a user-facing "quality" claim.

**Guardrails:** refuse if the embedding model or version differs from the ruler; flag scores outside the calibration bounds; recompute anchors when the embedding model changes; require a human-reviewed anchor set before enabling.

### 3.8 Incident lifecycle

The existing incident phases — `detected → investigating → identified → monitoring → resolved` — are a lifecycle taxonomy. Bundle alerts by entity/time/source, preserve provenance, map the bundle to a phase, and predict the next phase. Ground the mapping in the incident taxonomy and runbooks (the LANCE result: grounding dominates model size). Suggestions only; never auto-close.

---

## 4. What we deliberately do not adopt

| Rejected | Reason |
|---|---|
| LoRA fine-tuning of a 4B model | Out of scope for a WordPress plugin; the transferable result is grounding, not training |
| ATT&CK-specific lifecycle labels | The repo has its own incident taxonomy; importing ATT&CK adds a dependency without evidence |
| HyperFast | Falsified as a general default in the benchmark |
| PromptShield detector | F1 0.525 on synthetic PII; the architecture is useful, the detector is not production-grade |
| Neural α predictor | No labelled relevance corpus; 300M encoder is out of scope |
| Semantic Ruler as a decision model | The authors explicitly disclaim this; the linearity and bias limits are material |
| R₀ / budget-allocation theorem | Simulation-only and uncalibrated; use the threat model, not the arithmetic |
| Hive implementation | A Java/Rust sidecar is the wrong shape for this runtime; use the design patterns if distributed inference is ever built |
| LightGBM in PHP | Not justified; document the gap instead |

---

## 5. Evidence gaps and experiments to run before defaulting anything on

| Experiment | Owner | Pass criterion |
|---|---|---|
| Logprob confidence reliability on 200+ labelled chat turns | WS1 | AUROC ≥ 0.70 and ECE improves over self-report; p95 overhead ≤ 50 ms |
| Calibration stability across providers | WS1 | Per-model thresholds differ but ordering is stable; no provider silently falls back to fabricated confidence |
| Contract hash stability | WS2 | Same rows + same contract → same hash across processes; changed rows → different hash |
| Promotion refusal | WS2 | A model with missing or mismatched evidence cannot be promoted |
| Drift detector benchmark on synthetic scenarios | WS3 | KSWIN ≥ PSI on sudden shift; PH has lower MTTD; ensemble false alarms below the single-detector rate |
| Degradation suite determinism | WS4 | Same seed + same data → identical metrics; LR baseline present for every supervised run |
| Prompt-injection neutralisation in tool output | WS5 | 20 seeded payloads: 0 reach the model unmarked; 0 legitimate tool results corrupted |
| Read/write asymmetry | WS5 | A write tool cannot read the same namespace in the same tainted turn without a declared bridge |
| Router regret | WS6 | Mean regret improves over the current keyword router on the annotated set; `classify()` output is unchanged |
| Ruler monotonicity | WS7 | Spearman ρ ≥ 0.8 on the anchor ladder; out-of-bounds flagged; version mismatch refused |

---

## 6. References

1. Bentegeac R, et al. Token Probabilities to Mitigate LLMs Overconfidence. *J Med Internet Res.* 2025;27:e64348. <https://doi.org/10.2196/64348>
2. Posokhov P, et al. Query-Adaptive Hybrid Search. *Mach Learn Knowl Extr.* 2026;8(4):91. <https://doi.org/10.3390/make8040091>
3. Le TD, et al. Cross-layer contagion of prompt injections in multi-agent swarms. *Cybersecurity.* 2026;9:191. <https://doi.org/10.1186/s42400-026-00628-w>
4. Abonyi J, Tombor P. Semantic rulers. *Array.* 2026;32:101249. <https://doi.org/10.1016/j.array.2026.101249>
5. Ekici S, Uyar M, Üstündağ M. Stream Contracts. *IEEE Access.* 2026;14:152458–152468. <https://doi.org/10.1109/ACCESS.2026.3738662>
6. Abu-Shaira M, Shi W. OLR-WAA. *Data Sci Eng.* 2026;11:116–142. <https://doi.org/10.1007/s41019-025-00312-y>
7. Derzsi K, Klingebiel J, Müller D. Concept drift detection in district heating. *Energy AI.* 2026;25:100788. <https://doi.org/10.1016/j.egyai.2026.100788>
8. Chanda MSU. Revisiting training-free tabular models. *Array.* 2026;31:101049. <https://doi.org/10.1016/j.array.2026.101049>
9. Lin Y-D, et al. LLM-Driven Alert Correlation and Lifecycle Prediction. *IEEE Trans Mach Learn Commun Netw.* 2026;4:1491–1512. <https://doi.org/10.1109/TMLCN.2026.3736372>
10. Asimine AI, et al. PromptShield. *Software.* 2026;5(2):24. <https://doi.org/10.3390/software5020024>
11. Vake D, Vičič J, Tošić A. Hive. *SoftwareX.* 2025;30:102183. <https://doi.org/10.1016/j.softx.2025.102183>
12. OWASP Top 10 for LLM Applications 2025. <https://genai.owasp.org/llm-top-10/>
13. NIST AI 600-1. <https://doi.org/10.6028/NIST.AI.600-1>
14. Model Context Protocol Security Best Practices. <https://modelcontextprotocol.io/specification/2025-06-18/basic/security_best_practices>
15. Guo C, et al. On Calibration of Modern Neural Networks. ICML 2017. <https://arxiv.org/abs/1706.04599>
16. El-Yaniv R, Wiener Y. On the Foundations of Noise-free Selective Classification. JMLR 2010. <https://jmlr.org/papers/v11/el-yaniv10a.html>
17. Gebru T, et al. Datasheets for Datasets. *CACM.* 2021. <https://arxiv.org/abs/1803.09010>
18. Mitchell M, et al. Model Cards for Model Reporting. FAT* 2019. <https://arxiv.org/abs/1810.03993>
19. Thakur N, et al. BEIR. NeurIPS 2021. <https://arxiv.org/abs/2104.08663>
20. NeurIPS Paper Checklist. <https://neurips.cc/public/guides/PaperChecklist>
21. Gama J, et al. A Survey on Concept Drift Adaptation. *ACM CSUR.* 2014. <https://doi.org/10.1145/2523813>
22. Page ES. Continuous Inspection Schemes. *Biometrika.* 1954;41(1/2):100–115. <https://doi.org/10.1093/biomet/41.1-2.100>
23. Järvelin K, Kekäläinen J. Cumulated Gain-based Evaluation of IR Techniques. *ACM TOIS.* 2002;20(4):422–446. <https://doi.org/10.1145/582415.582418>
