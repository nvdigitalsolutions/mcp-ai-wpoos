# 176 — Classical ML Engine: Research Appendix

Companion to [`176-classical-ml-engine-gap-analysis-proposal.md`](176-classical-ml-engine-gap-analysis-proposal.md).

| Field | Value |
|---|---|
| **Date** | 2026-12-02 |
| **Purpose** | Record the external standards and practices used in the gap analysis, with source type and applicability |
| **Method** | Targeted web search plus canonical literature. No benchmark was run; no third-party page was treated as authoritative beyond its stated scope |

---

## 1. How to read this appendix

Sources are labelled by strength:

- **Normative** — a regulation or standard with defined requirements (NIST AI RMF, ISO/IEC 42001, EU AI Act).
- **De facto standard** — widely adopted interface or process that the ecosystem treats as the default (scikit-learn estimator API, MLflow model registry, CRISP-DM).
- **Peer-reviewed / academic** — a published paper or literature review.
- **Vendor guidance** — a library or platform documenting its own design.
- **Practitioner guidance** — engineering blogs and tutorials; useful for heuristics, not authoritative.

The proposal uses these sources to justify *shape* (interfaces, lifecycle, metrics), not to claim a single correct implementation.

---

## 2. Estimator API and model contracts

| Source | Type | What it establishes | Used for |
|---|---|---|---|
| scikit-learn, *Developing scikit-learn estimators* — https://scikit-learn.org/stable/developers/develop.html | De facto | Estimators implement `fit`; regressors implement `predict` and default `score` to R²; classifiers default `score` to accuracy; mixins provide defaults; unsupervised estimators accept `y=None` for pipeline compatibility | Section 7.4 contract; `EstimatorInterface`, `RegressorInterface`, `ClassifierInterface`, `ClustererInterface` |
| scikit-learn, *Metrics and scoring* — https://scikit-learn.org/stable/modules/model_evaluation.html | De facto | Standard metric vocabulary and the rationale for ROC-AUC vs. thresholded metrics | Section 6 metrics mapping; Phase 4 |
| Pedregosa et al. (2011), *Scikit-learn: Machine Learning in Python*, JMLR 12 | Peer-reviewed | The API design and metric conventions are documented and widely reproduced | Context for treating the API as a de facto standard |

**Implication.** A shared `fit/predict/score` contract is not an arbitrary choice; it is the ecosystem default. It also gives the plugin a stable seam for swapping implementations (first-party, Rubix ML adapter, or external service) without changing tools.

---

## 3. Lifecycle and model registry

| Source | Type | What it establishes | Used for |
|---|---|---|---|
| MLflow, *ML Model Registry* — https://mlflow.org/docs/latest/ml/model-registry/ | De facto | Versioned models, aliases (e.g. `@champion`), tags, auditable promotion across environments | Section 8.2 and D2; model store versions/aliases |
| MLflow, *Model Registry Workflows* — https://mlflow.org/docs/latest/ml/model-registry/workflow/ | De facto | Aliases are the recommended way to name the model serving an environment; stages are being superseded by aliases | Recommendation to use `candidate`/`champion` aliases rather than free-text status |
| CRISP-DM (Wirth & Hipp, 2000) | De facto lifecycle | Six phases: business understanding, data understanding, data preparation, modelling, evaluation, deployment | Section 6 lifecycle gap; the observation that current tools begin at "modelling" |
| Data Science PM, *Data Science Maturity Model* — https://www.datascience-pm.com/data-science-maturity-model/ | Practitioner | A lifecycle alone is insufficient; team coordination and operational support matter | Context for the governance and operations phases |

**Implication.** The plugin's existing artifact lifecycle (shadow → admission → verification → deploy) already resembles a registry workflow. Reusing it for models avoids a second, weaker deployment path.

---

## 4. Documentation, risk, and governance

| Source | Type | What it establishes | Used for |
|---|---|---|---|
| Mitchell et al. (2019), *Model Cards for Model Reporting*, FAT* | Peer-reviewed / de facto | Model documentation should state intended use, factors, metrics, evaluation data, ethical considerations, and caveats | Section 6 and G11; Phase 5 model cards |
| NIST, *AI Risk Management Framework 1.0* — https://www.nist.gov/itl/ai-risk-management-framework | Normative (voluntary US) | Govern, Map, Measure, Manage functions; measurement and documentation expectations | G11; mapping table |
| NIST, *AI RMF to ISO/IEC 42001 Crosswalk* — https://airc.nist.gov/docs/NIST_AI_RMF_to_ISO_IEC_42001_Crosswalk.pdf | Normative crosswalk | Aligns NIST functions with ISO management-system controls | G11; avoiding duplicate governance work |
| ISO/IEC 42001:2023 | Normative | AI management system requirements, including documented technical controls (e.g. A.6.2.7 technical documentation) | G11; model documentation requirement |
| EU AI Act, Regulation (EU) 2024/1689, Annex IV | Normative (if high-risk) | Technical documentation for each AI system, including intended purpose, data, metrics, and risk management | G11; flag for regulated deployments |
| *AI Model Cards: What Regulators Expect* — https://www.aipolicydesk.com/blog/ai-model-cards-documentation-regulators-2026 | Practitioner | Summarises the convergence of EU AI Act, California AB 2013, and NIST expectations on model documentation | Cross-check that model cards are not merely a vendor convention |

**Implication.** Model cards are the cheapest credible governance artifact. They can be generated from the model store (algorithm, params, training window, metrics, seed, PII flags) rather than authored manually.

---

## 5. Metrics and evaluation practice

| Source | Type | What it establishes | Used for |
|---|---|---|---|
| scikit-learn metrics — https://scikit-learn.org/stable/modules/model_evaluation.html | De facto | Accuracy, precision, recall, F1, ROC-AUC; MAE, MSE, RMSE, R²; threshold-independent vs. threshold-dependent evaluation | G3; Phase 0 and Phase 4 |
| *Evaluation Metrics for Classification and Regression* — https://dev.to/anurag629/evaluation-metrics-for-classification-and-regression-a-comprehensive-guide-47hb | Practitioner | Practical metric selection: MAE vs. RMSE vs. MAPE; accuracy vs. F1 vs. AUC | Counter-metric table in Section 8.4 |
| Aman AI, *Evaluation Metrics* — https://aman.ai/primers/ai/evaluation-metrics/ | Practitioner | Summarises the standard metric set and trade-offs | Cross-check |
| Kohavi (1995), *A Study of Cross-Validation and Bootstrap for Accuracy Estimation and Model Selection*, IJCAI | Peer-reviewed | k-fold cross-validation is generally preferable to a single holdout for model selection | G3, G6; CV recommendation |
| *A review of machine learning with small and limited data*, Journal of Big Data (2025) — https://link.springer.com/article/10.1186/s40537-025-01346-9 | Peer-reviewed | Small datasets require careful validation; k-fold and leave-one-out are discussed as remedies for unstable holdout estimates | Section 6 small-data row; CV default |
| Statohub, *Train Test Split: A Data Leakage Checklist* — https://statohub.com/train-test-split/ | Practitioner | As datasets shrink, prefer cross-validation over a single large holdout; small test sets have high variance | G6; validation policy |

**Implication.** A single `score()` number is insufficient. The engine should return a report object containing the metric set, the split policy, and the baseline comparison, so tools can explain *why* a model is trusted.

---

## 6. Clustering validation

| Source | Type | What it establishes | Used for |
|---|---|---|---|
| Arthur & Vassilvitskii (2007), *k-means++: The Advantages of Careful Seeding*, SODA | Peer-reviewed | Careful seeding improves both speed and solution quality over random initialisation | K-means gap; Phase 1 |
| Rousseeuw (1987), *Silhouettes: a graphical aid to the interpretation and validation of cluster analysis*, J. Comput. Appl. Math. | Peer-reviewed | Silhouette coefficient `(b − a) / max(a, b)` measures cohesion vs. separation; mean silhouette supports k selection | K-means gap; `silhouette` output |
| *K-Means Clustering [Algorithm, K-Means++, Elbow Method and Silhouette]* — https://master-statistics.com/machine-learning/k-means/ | Practitioner | Inertia always decreases with k; elbow and silhouette should be used together; silhouette near 0 indicates boundary points | Validation policy in the proposal |
| *Comparison of Methods to Inform K-Means Clustering* — https://towardsdatascience.com/comparison-of-methods-to-inform-k-means-clustering-a830cdc8db50/ | Practitioner | Elbow and silhouette can disagree; internal and external validation measure different things | Recommendation to report more than one diagnostic |

**Implication.** Returning only cluster assignments is not enough. The engine should return centroids, inertia, mean silhouette, and cluster sizes, and should support multiple restarts.

---

## 7. Tree ensembles and SVM

| Source | Type | What it establishes | Used for |
|---|---|---|---|
| Breiman (2001), *Random Forests*, Machine Learning 45 | Peer-reviewed | Bagging + random feature selection; OOB error as a built-in estimate | Random forest gap; OOB metric |
| Cortes & Vapnik (1995), *Support-Vector Networks*, Machine Learning 20 | Peer-reviewed | Maximum-margin classifiers and kernel methods | SVM gap |
| Rubix ML, *Random Forest* — https://github.com/RubixML/ML/blob/master/src/Classifiers/RandomForest.php | Vendor | A PHP implementation exists and exposes feature importances for tree ensembles | Build-vs-buy note; feature importance expectation |
| Rubix ML project — https://github.com/RubixML/ML | Vendor | 40+ supervised/unsupervised algorithms, ETL, training, cross-validation, production tooling in PHP | Build-vs-buy note |

**Implication.** PHP is a viable runtime for these algorithms at WordPress data scales, but not for arbitrary scale. The proposal therefore adds row/feature ceilings and an optional external adapter rather than pretending PHP is unlimited.

---

## 8. Drift and monitoring

| Source | Type | What it establishes | Used for |
|---|---|---|---|
| Encord, *What is model drift?* — https://encord.com/blog/model-drift-best-practices/ | Practitioner | Distinguishes data drift, concept drift, and performance degradation; recommends metric selection and data-quality checks | G9; drift taxonomy |
| DataCamp, *Understanding Data Drift and Model Drift* — https://www.datacamp.com/tutorial/understanding-data-drift-model-drift | Practitioner | Continuous monitoring, retraining, and drift-robust models are the standard responses | Retraining schedule |
| *Monitoring and Managing Model Drift in Production ML Systems* — https://diogoribeiro7.github.io/machine-learning/techniques_moniitoring_managing_model_drift_production/ | Practitioner | Prioritisation order: schema/null checks → prediction distribution → realised performance → feature drift → multivariate drift | Section 8.5 monitoring order |
| Aerospike, *Model Drift in Machine Learning* — https://aerospike.com/blog/model-drift-machine-learning/ | Vendor | Data refresh and frequent retraining mitigate drift | Retraining policy |

**Implication.** The plugin already has the right storage (`mcp_ai_metric_events`) and the right alerting pattern (eval regression detector). Drift monitoring should write into those rather than invent a new observability stack.

---

## 9. Engineering-debt and production-readiness frames

These are not web-search results but canonical references that shaped the gap taxonomy.

| Source | Type | What it establishes | Used for |
|---|---|---|---|
| Sculley et al. (2015), *Hidden Technical Debt in Machine Learning Systems*, NeurIPS | Peer-reviewed | Data dependencies, feedback loops, undeclared consumers, pipeline jungles, and configuration debt dominate real ML systems | G2, G5, G6, G13; the "engine not tool-local code" argument |
| Breck et al. (2017), *The ML Test Score: A Rubric for ML Production Readiness and Technical Debt Reduction*, IEEE Big Data | Peer-reviewed | 28 tests across data, model, infrastructure, and monitoring; production readiness is measurable | Phase exit criteria and test strategy |
| Zinkevich (2017), *Rules of Machine Learning: Best Practices for ML Engineering* (Google) | Practitioner / vendor | Start with a simple heuristic and a metric; do not over-engineer before measuring | The "interim hardening" and pilot-first recommendations |

**Implication.** The proposal deliberately sequences metrics and evaluation before algorithm breadth. Adding six algorithms without evaluation would increase debt, not capability.

---

## 10. What the research does *not* establish

To keep the analysis honest:

- **No benchmark was executed.** Performance claims about PHP are directional and should be validated in Phase 0/3 benchmarks.
- **No third-party library audit was performed.** Rubix ML is assessed from its public documentation and repository, not a code review.
- **No legal review was performed.** NIST/ISO/EU references indicate documentation expectations; whether a specific NV oOS deployment is "high-risk" under the EU AI Act is a deployment-specific legal question.
- **Metric thresholds are not universal.** The proposal recommends baseline-relative gates (via the existing regression detector) rather than fixed thresholds, because acceptable F1/RMSE depends on the business surface.
- **Search snippets were used for orientation.** Where a claim matters to implementation, the proposal cites the underlying standard or paper rather than a blog summary.

---

## 11. Search log

Queries run on 2026-12-02 (Brave-backed search tools):

1. `scikit-learn estimator API design fit predict score conventions best practices`
2. `MLflow model registry best practices model versioning staging production aliases`
3. `CRISP-DM data science lifecycle MLOps maturity levels model governance`
4. `Rubix ML PHP machine learning library k-means random forest performance`
5. `model cards NIST AI Risk Management Framework ISO IEC 42001 model documentation requirements`
6. `classification evaluation metrics accuracy precision recall F1 ROC AUC regression RMSE MAE R2 standard practice`
7. `k-means++ initialization silhouette score elbow method cluster validation best practice`
8. `small dataset machine learning cross-validation train test split rules of thumb minimum samples per feature`
9. `model drift monitoring production machine learning data drift concept drift best practices`

Repo inspection commands are listed in Appendix B of the proposal.

---

## 12. Source-to-decision trace

| Decision | Primary sources |
|---|---|
| Shared `fit/predict/score` contract | scikit-learn estimator docs; Pedregosa et al. |
| Engine in `lib/core`, not orchestration | Sculley et al. (debt); repo dependency direction; CRISP-DM separation of modelling from deployment |
| Four generic tools under `data_analytics` | scikit-learn API composability; existing toolkit registry design |
| Reuse harness artifact lifecycle | MLflow registry workflow; existing `WP_MCP_AI_Artifact_*` classes |
| K-means++ + silhouette | Arthur & Vassilvitskii; Rousseeuw; practitioner cross-checks |
| CV over single holdout | Kohavi; small-data review; leakage checklist |
| Model cards in Phase 5 | Mitchell et al.; NIST AI RMF; ISO/IEC 42001; EU AI Act Annex IV |
| Drift monitoring via metric event store | Encord; DataCamp; practitioner prioritisation guidance |
| Phase ordering (metrics before breadth) | Breck et al. ML Test Score; Zinkevich rules |

---

## 13. Runtime, queueing, and calibration research (Part II)

Part II adds runtime profiles, async execution, caching, calibration, and governance. These sources justify those additions. They supplement, and do not replace, the sources in §2–§9.

| Source | Type | What it establishes | Used for |
|---|---|---|---|
| Laravel, *Queues* — https://laravel.com/docs/12.x/queues | Vendor documentation (normative for the framework) | `tries`, `backoff`, `timeout`, `retryUntil`, `maxExceptions`, `retry_after`; the timeout must be shorter than `retry_after`; unique jobs require a lock-capable cache; `WithoutOverlapping`; `Bus::batch()`; `after_commit`; failover connections; `queue:monitor` | §22.4 job table; §30.4 PR 13; async failure semantics |
| Laravel, *Horizon* — https://laravel.com/docs/12.x/horizon | Vendor documentation | Redis queue dashboard, metrics, supervision | §23.2 service matrix; observability |
| RabbitMQ, *Queues* — https://www.rabbitmq.com/docs/queues | Vendor documentation | Durable queues, TTL, priorities (1–10), single active consumer, prefetch/ack, DLX, declaration equivalence | §23.3 contract; `ml.train` single-active-consumer; DLQ policy |
| RabbitMQ, *Consumers* — https://www.rabbitmq.com/docs/consumers | Vendor documentation | Manual acknowledgement, prefetch, consumer overload | §23.3 ack/nack; §29.1 failure matrix |
| scikit-learn, *Cross-validation* — https://scikit-learn.org/stable/modules/cross_validation.html | De facto standard | `TimeSeriesSplit` expanding window; `GroupKFold`; stratified folds; preprocessing must be fit on train only; shuffling time-ordered data inflates scores | §24.8 temporal/group enforcement; §27.1 leakage checks |
| scikit-learn, *Probability calibration* — https://scikit-learn.org/stable/modules/calibration.html | De facto standard | Platt sigmoid vs isotonic; calibrator must be fit on data disjoint from training; Brier/log-loss limitations; random forests and SVMs are typically miscalibrated; isotonic needs ~1,000+ samples | §24.5 calibration; §27.3 thresholds |
| OWASP, *Machine Learning Security Top 10* — https://owasp.org/www-project-machine-learning-security-top-10/ | Draft community standard | Threat classes: input manipulation, data poisoning, model inversion, membership inference, model theft, supply chain, model skewing, output integrity, overuse | §28.1 threat model |
| MITRE ATLAS — https://atlas.mitre.org/ | Knowledge base | Adversarial tactics and techniques for AI systems | Cross-check for §28.1; not a control catalogue |
| NIST AI RMF 1.0 — https://www.nist.gov/itl/ai-risk-management-framework | Normative (voluntary US) | Govern/Map/Measure/Manage; documentation and measurement | §28.4 governance artifacts |
| MLflow Model Registry — https://mlflow.org/docs/latest/ml/model-registry/ | De facto standard | Aliases for environment promotion; immutable versions | §27.8 lifecycle |

### 13.1 What these sources change in the plan

1. **Queue semantics are not interchangeable.** Action Scheduler, Laravel queues, and RabbitMQ have different retry, timeout, and acknowledgement models. The plan now declares a per-runtime profile instead of pretending one queue abstraction covers all three.
2. **Temporal validation is mandatory, not optional.** scikit-learn's documentation is explicit that shuffled CV on time-ordered data produces unreasonable correlation between train and test. The plan promotes `time_key` to a split-policy override.
3. **Calibration is a first-class output.** Random forests and SVMs are documented as poorly calibrated; exposing raw `predict_proba` as a business confidence is a correctness bug.
4. **RabbitMQ needs a consumer contract, not just a client.** The previous implementation had a client and a worker that disagreed on the message shape. The fix is a versioned contract with dual-key compatibility and an idempotency guard.
5. **Laravel is the operational reference.** Laravel's queue documentation already specifies the retry/timeout/unique semantics the ML jobs need; the plan reuses them rather than reimplementing a scheduler.

### 13.2 What the research does *not* establish

- **No load test was run.** The SLO table in §29.2 is directional. Phase 0 must benchmark on the target Cloudways plan.
- **No Laravel deployment was exercised.** The job table is derived from framework documentation and the existing adapter, not from a production run.
- **The OWASP ML Top 10 is a draft.** It is used as a threat checklist, not a compliance claim.
- **No legal review.** Model cards and audit events indicate documentation readiness; they do not determine whether a deployment is high-risk under the EU AI Act.

### 13.3 Search log (Part II)

Queries and canonical pages consulted on 2026-12-02:

1. Laravel 12 *Queues* documentation (full page) — retry, backoff, timeout, unique, overlap, batching, failover, monitoring, testing.
2. RabbitMQ 4.4 *Queues* documentation (full page) — durability, TTL, priorities, single active consumer, prefetch, DLX.
3. scikit-learn *Cross-validation* documentation (full page) — `TimeSeriesSplit`, grouped and stratified splitters, preprocessing leakage.
4. scikit-learn *Probability calibration* documentation (full page) — Platt, isotonic, Brier, reliability.
5. OWASP Machine Learning Security Top 10 project page — scope and threat classes.
6. Targeted web search (rate-limited after the first query): “Laravel queues best practices idempotent jobs retry backoff timeout unique jobs”.
7. Repo inspection: `lib/laravel-adapter/src/ServiceProvider/NvoosServiceProvider.php`, `Adapter/QueueClient.php`, `Jobs/NvoosToolJob.php`, `docker/laravel/app-skeleton/config/queue.php`, `routes/console.php`.

### 13.4 Updated source-to-decision trace

| Decision | Primary sources |
|---|---|
| D10 one engine, two runtime profiles | Laravel queue docs; repo adapter inspection; scikit-learn estimator contract |
| Temporal split override | scikit-learn CV docs; small-data literature in §5 |
| Calibration defaults | scikit-learn calibration docs |
| Laravel job table (tries/backoff/timeout/unique) | Laravel queue docs |
| RabbitMQ dual-shape contract + DLQ + single active consumer | RabbitMQ queue docs; repo worker inspection |
| OWASP threat checklist | OWASP ML Top 10 (draft); MITRE ATLAS |
| Model card + audit as governance | NIST AI RMF; ISO/IEC 42001; Mitchell et al. |
| Model registry aliases | MLflow registry docs |
