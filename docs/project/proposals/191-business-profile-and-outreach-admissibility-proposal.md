# Proposal 191 — Business Profile, Import Admissibility & Outreach Context

**Date:** 2026-12-07
**Status:** 📝 Proposed — research complete, no code started.
**Targets:** `addons/pro/includes/tools/crm/` (business-profile store, import gate, pre-send gate upgrades, observability), `addons/pro/includes/admin/class-wp-mcp-ai-crm-settings-page.php` (profile + policy UI), `addons/pro/tests/tools/crm/`, `addons/pro/includes/tools/crm/README.md`, `.agents/skills/design-crm/SKILL.md`, `docs/`.
**Companions:** [Proposal 129 — Outreach & CRM admissibility](./129-outreach-crm-sellbird-hardening-proposal.md) · [129 implementation plan](./129-outreach-crm-sellbird-hardening-implementation-plan.md) · [Proposal 044 — Outbound appointment booking](./044-outbound-appointment-booking.md) · [CRM toolkit README](../../../addons/pro/includes/tools/crm/README.md) · [ICP module README](../../../addons/pro/includes/tools/crm/icp/README.md) · skills `design-crm`, `wp-plugin-options-storage`, `wp-plugin-hooks`, `wp-security-audit`.

> **Licence boundary (read first).** The source repository is **AGPL-3.0-only**. The Pro addon is proprietary. **No source code, prompt text, documentation prose, SQL, config or assets from that repository may be copied into this repository.** This proposal studies *patterns* — data shapes, control flow, thresholds and test discipline — and specifies an independent implementation. The research section paraphrases and cites; it does not reproduce upstream files. The same rule that governed Proposal 129 applies here.

---

## 0. Executive summary

The source repository `https://github.com/AlizayAyesha/leads-marketing-tool` is a small, young, single-author Next.js application (AGPL-3.0-only, v0.1.0, created 2026-10-19, last push 2026-11-05, one star). It is not a competitor and it is not mature. It is still worth studying because it makes four architectural decisions unusually clearly — and three of them are exactly the missing layer in the NV oOS CRM toolkit.

1. **A single typed Business Profile owns the business context.** Sender identity, services, target industries/locations/roles, include/exclude keywords, competitors, agency/recruiter/junior exclusions, a demand-signal requirement and the booking URL all live in one validated object. Discovery queries and the prompt summary are derived from it.
2. **Import is a decision, not a copy.** Every inbound row is classified `skip-non-buyer`, `skip-excluded` or `store`, with a numeric fit score, a status and a human-readable reason. Source lineage is preserved, and Google Maps URLs are stripped to a canonical source URL.
3. **The outreach gate fails closed.** It refuses to send when suppression is *unknown*, when the conversation is already open, when a decision is missing, when the decision says HOLD/REJECT, or when the decision is older than 14 days.
4. **The run says what produced it.** The architecture separates layers with an explicit "owns / must not own" table and records lineage (`source`, `sourceActor`, `sourceUrl`, `sourceRunId`, `sourceDatasetId`, `rawPayload`, `normalizedPayload`, `externalRowId`, `duplicateOfId`). It labels heuristic fallback, and it states its own gap: prompt versioning was not implemented.

NV oOS already has the hard half of this problem, shipped as **Proposal 129** in v1.2.18: the pre-send gate, consent ledger, DNC, deliverability, warmup, signals, sequences, RFC 8058 unsubscribe, an approval outbox, audit and export. The ICP module (v2.11.0) already separates **fit** (stable) from **intent** (volatile) with decay. What the toolkit does **not** have is the **context layer before the gate** and the **import-time disposition**:

- ICP profiles are scoring contracts only; there is no business-level profile that owns sender identity, services, discovery hints and exclusion policy.
- `import_crm_csv` creates every non-duplicate row with `lead_status = new`; there is no fit/exclusion decision, no per-row reason and no lineage.
- The gate checks that evidence *exists*, not that the underlying qualification decision is *fresh*.
- Suppression is a boolean lookup that fails open when the DNC option is malformed; there is no explicit `suppression_unknown` stop.
- A warmup-based daily cap is computed (`daily_cap_for_mailbox()`) but is **not enforced** on the CRM send path, and there is no global outbound kill switch.
- Per-lead skip reasons are returned to the caller but not persisted or exported; audit/run rows do not record `mode`, `provider:model` or `prompt_version`.

**Recommendation:** a four-slice, additive programme (P0–P3, roughly 10–13 dev-days):

| Slice | What ships | Why it matters |
|---|---|---|
| **P0** | Business Profile store + `get_business_profile` / `update_business_profile` + admin section + ownership tables | Gives the gate and the import path one validated source of business truth |
| **P1** | Import gate (`WP_MCP_AI_CRM_Import_Gate`) + lineage helper + fit meta + dry-run report | Stops non-buyers and excluded companies entering sequences; makes every lead explainable |
| **P2** | Gate upgrades: demand signal, 14-day decision freshness, fail-closed suppression, enforced kill switch + daily cap, **versioned settings migration** | Closes the fail-open and stale-decision gaps without silently breaking existing sites |
| **P3** | Skip-reason persistence, export columns, run metadata (`mode` / `provider:model` / `prompt_version`), lead admin columns, skill + README updates | Makes the system auditable and teaches the next agent how to use it |

No default is flipped silently. Existing sites keep their current behaviour under a `legacy` settings profile; new installs get a `strict` profile; adopting strict behaviour is an explicit, previewable admin action. No AGPL code is imported. No scraper, no LinkedIn automation and no LLM enrichment at import are added.

---

## 1. Verified findings

### 1.1 The source repository (studied, not imported)

**Repository:** `AlizayAyesha/leads-marketing-tool` · **Licence:** AGPL-3.0-only · **Version:** 0.1.0 · **Created:** 2026-10-19 · **Last push:** 2026-11-05 · **Stars:** 1 at the time of review.

**Stack:** Next.js 16.3.1, React 19, Prisma 6.19.3, PostgreSQL, Apify (Google Maps discovery), OpenRouter (model calls), Tailwind.

| File / area | What it actually does | Transferable pattern |
|---|---|---|
| `src/lib/business/profile.ts` | Defines a typed `BusinessProfile`: `businessName`, `description`, `services[]`, `targetIndustries[]`, `targetLocations[]`, `targetRoles[]`, `includeKeywords[]`, `excludeKeywords[]`, `competitors[]`, `excludeAgencies`, `excludeTechCompanies`, `excludeRecruiters`, `excludeJuniorRoles`, `requireDemandSignal`, `bookingUrl`. Compiles regexes, derives `profileDiscoveryQueries()` and `profilePromptSummary()`. | One validated business context; derive discovery hints and prompt context from it; keep exclusions explicit. |
| `src/lib/leads/import-policy.ts` | `decideImportLead()` returns `skip-non-buyer`, `skip-excluded` or `store`. Strips Google Maps URLs to a canonical `sourceUrl`. Stores `profileFitStatus`, `profileFitScore`, `profileFitReason`. Score is transparent: base 30 + industry 25 + location 15 + website 20 + email 15. | Import must produce a disposition, a score and a reason for every row — not just a row. |
| `src/lib/outreach/gate.ts` | `canEnterOutreach()` is fail-closed: `SUPPRESSION_UNKNOWN`, `SUPPRESSED`, `CONVERSATION_OPEN`, `DECISION_MISSING`, `DECISION_GATE` (HOLD/REJECT), `DECISION_STALE` (`DECISION_FRESH_MS = 14 days`). | Unknown suppression is a stop, not a pass; stale qualification is a stop; reason codes are stable. |
| `src/lib/intelligence/evaluate.ts` | `evaluateLead()` composes signals → opportunity → solution → score → commercial qualification. `shouldDraft` requires QUALIFIED + a solution + contactable + commercial priority. | Drafting is a downstream consequence of a complete qualification, not a default. |
| `docs/architecture/{overview,data,brain,agents}.md` | A layer table with **"owns"** and **"must not own"** columns; lineage fields (`source`, `sourceActor`, `sourceUrl`, `sourceRunId`, `sourceDatasetId`, `rawPayload`, `normalizedPayload`, `externalRowId`, `duplicateOfId`); labelled heuristic fallback; honest adapters (`available:false`, never invent endpoints). | Document layer ownership; record provenance; label fallback; never fake a provider. |

**What the source itself gets wrong (and we should not copy):**

- **User-supplied regexes.** Keywords are compiled into regular expressions without a documented ReDoS guard. A native implementation must use normalised token/substring matching, or `preg_quote()` with strict length caps.
- **Scoring is one-dimensional.** It produces a single fit score; it does not separate fit from intent, does not model confidence, and does not treat `unknown` as distinct from poor fit. NV oOS's ICP module is already ahead here.
- **No prompt versioning.** The architecture review says so explicitly. Proposal 091 shipped `WP_MCP_AI_Prompt_Versions`; we should reuse it rather than repeat the gap.
- **No suppression backend contract.** A boolean "is suppressed" cannot express "I could not check". Our native version must return a three-state status.
- **No evidence-time semantics.** The gate checks that a decision exists and is younger than 14 days, but the source has no evidence TTL or confirmed-signal model; NV oOS's signal store and Proposal 129's evidence check are stronger.

### 1.2 What NV oOS already has (do not re-propose)

| Capability | Where it lives today | State |
|---|---|---|
| ICP profiles (7 dimensions, weights) | `addons/pro/includes/tools/crm/icp/class-wp-mcp-ai-icp-profile.php` — option `wp_mcp_ai_icp_profiles`, autoload `no` | Shipped `@since 2.11.0` |
| Fit vs intent scoring with decay | `addons/pro/includes/tools/crm/icp/class-wp-mcp-ai-icp-scorer.php` — `DECAY_RATE 0.15`, `DECAY_PERIOD_DAYS 30`, separate `fit_score` / `intent_score`, 60/40 composite | Shipped `@since 2.11.0`; do not change weights |
| ICP tools + admin | `class-wp-mcp-ai-tool-compute-icp-score.php`, `class-wp-mcp-ai-tool-manage-icp-profile.php`, `addons/pro/includes/admin/class-wp-mcp-ai-icp-admin-page.php` | Shipped `@since 2.11.0` |
| Pre-send gate (content, recipient, DNC, evidence) | `addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-pre-send-gate.php` — option `wp_mcp_ai_crm_gate_settings`; stable `REASON_*` codes; `require_evidence => false`, `require_verified => false` by default | Shipped `@since 3.3.0` (Proposal 129) |
| DNC / suppression | `WP_MCP_AI_CRM_Engine::check_dnc( $identifier, $channel )` — boolean; `wp_mcp_ai_crm_dnc_list` option; returns `false` when the option is not an array | Fail-open on a malformed store |
| Deliverability / warmup | `addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-deliverability.php` — `warmup_paused` → cap 0; `daily_cap_for_mailbox()`; `counter_key()`, `sent_today()`, `increment_counter()` | Cap is **computed**; no CRM send tool calls `increment_counter()` or enforces the cap |
| Send paths | `crm/outbound/class-wp-mcp-ai-tool-send-lead-{email,sms,whatsapp,dm}.php` | All four call the pre-send gate; none enforces a global kill switch or daily cap |
| CSV import | `addons/pro/includes/tools/crm/compliance/class-wp-mcp-ai-tool-import-crm-csv.php` — slug `import_crm_csv`, dry-run default, 500-row cap, email/phone dedupe | Creates every non-duplicate row with `lead_status = new`; no profile decision, no lineage |
| Lead CRUD | `addons/pro/includes/tools/crm/leads/*` | Existing slugs; `create_lead` validates email/phone and links a company |
| Signals + evidence | `crm/class-wp-mcp-ai-crm-signals.php`, `class-wp-mcp-ai-crm-signals-db.php`, `collect_prospect_signals`, `explain_prospect_fit` | Confirmed/observed signal model exists |
| Consent / opt-out / unsubscribe | `crm/class-wp-mcp-ai-crm-consent.php`, `crm/class-wp-mcp-ai-crm-unsubscribe.php`, `crm/class-wp-mcp-ai-crm-opt-out-detector.php`, compliance tools | Strong; RFC 8058 route shipped |
| Audit | `crm/class-wp-mcp-ai-crm-audit.php` | Append-only rolling buffer; no `mode` / `provider:model` / `prompt_version` context |
| Outreach CSV export | `crm/leads/class-wp-mcp-ai-tool-export-outreach-csv.php` | Emits `booking_url` from `_oa_booking_url`; no fit/lineage/gate columns |
| Booking URL | `WP_MCP_AI_CRM_Agent_Guard` reads `_oa_booking_url`, falling back to option `wp_mcp_ai_crm_booking_url` | Scattered; not part of a business profile |
| Sender identity / postal address | `WP_MCP_AI_CRM_Engine` consent settings (`physical_address`); merge tokens `sender_name`, `sender_company`, `sender_email`, `signature` | Scattered across settings and merge tokens |
| Prompt versions | `WP_MCP_AI_Prompt_Versions` (Proposal 091) | Exists; not wired into CRM signal/fit tools |

**Conclusion:** Proposal 129 already built the *admissibility* half at send time. Proposal 191 adds the *context* half before send time and the *disposition* half at import time. It must extend the existing modules, not fork them.

---

## 2. Industry standards synthesis

Research date: 2026-12-07. Citations are in §10.

### 2.1 Two-axis qualification, confidence and negative scoring

The 2026 B2B lead-qualification literature converges on a model that is more disciplined than the source repo's single score:

- **Fit and intent are separate axes.** A 2026 ICP-scoring framework splits the score into six buckets — firmographic (35), technographic (15), persona (15), behavioral (20), buying signals (15) and negative signals (subtract) — and recommends showing fit and intent separately in a matrix rather than collapsing them. It sets tiers at 80+ (priority), 60–79 (nurture) and below 60 (disqualify/review), decays behavioral signals by 10–20% per 30 days, subtracts for confirmed negatives, and recalibrates quarterly.
- **Confidence is a first-class field.** A second framework layers ICP fit, persona fit, intent and opportunity evidence, and labels every claim Verified, Inferred, Stale or Unknown. Two rules matter most for us: **unknown is not the same as poor fit**, and **negative scoring is only legitimate for confirmed facts**. High-intent/low-fit accounts go to a manual review queue, not to deletion.
- **Stage transitions are contracts.** Inquiry → MQL → SAL → SQL → PQL transitions require named evidence; back-testing and incrementality checks prevent a score that looks precise but predicts nothing.

**Native implication.** The import gate must emit `status` + `score` + `reason` + `confidence`, and `unknown` must route to review rather than silently discard. The existing ICP module already satisfies the two-axis requirement at depth; the import gate is a coarse triage layer and must not pretend to replace it.

### 2.2 Consent, legitimate interest and recipient type

Cold B2B outreach is lawful in some jurisdictions and effectively opt-in in others. The operational rules we must encode:

- **CAN-SPAM (US):** seven requirements, including truthful header information, a truthful subject, identification as an advertisement where required, a valid physical postal address, a clear opt-out mechanism, honouring opt-out within **10 business days**, and no harvesting. Civil penalties are indexed and were cited at **$53,088 per email** in 2025–2026 guidance.
- **GDPR (EU/UK):** B2B email can rely on **Article 6(1)(f) legitimate interests**, but only with a documented **legitimate-interest assessment** (LIA): purpose test, necessity test and balancing test. **Freelancers and sole traders are consumers**, not businesses; generic inboxes (`info@`, `sales@`) are generally lower-risk than named individuals; **Germany's UWG effectively requires opt-in** for email marketing.
- **CASL (Canada):** express or implied consent with a defined expiry; penalties up to **CAD 10M** per violation. **UK PECR:** corporate subscribers can be emailed with an opt-out, but sole traders and partnerships are treated as individuals. **Australia:** consent-based, with penalties cited at **AUD 1.38M**.
- **2026 tracking-pixel rulings:** the CNIL (July 2026) and the Garante (October 2026) treat open-tracking pixels as requiring consent. The gate already rejects tracking pixels; the business profile and docs should say why.

**Native implication.** The business profile must own the **postal address** and **sender identity** that CAN-SPAM requires, and the import gate should capture recipient type (`company`, `sole_trader`, `unknown`) when the source data allows it. Suppression must be strict by default for new installs because "we could not check" is not a lawful basis.

### 2.3 Bulk-sender authentication and one-click unsubscribe

- **Gmail and Yahoo** treat roughly **5,000 messages/day to personal Gmail accounts** as the bulk-sender threshold, but Yahoo's product director is explicit that the number is not the point — any organisation sending mass mail regularly should behave like a bulk sender. Bulk senders must use **SPF and DKIM**, publish **DMARC at `p=none` or stricter**, support **one-click unsubscribe (RFC 8058)** and honour it within **two days**, and keep the spam-complaint rate below **0.3%** (with **0.1%** the practical danger line).
- **Microsoft** adopted the same authentication baseline for Outlook.com/Hotmail.com/Live.com from **5 May 2025** (>5,000/day, SPF+DKIM, DMARC `p=none` aligned), but requires only a visible, functional unsubscribe link — not RFC 8058.
- **RFC 8058 mechanics (verified against the RFC):** the message carries one `List-Unsubscribe` header containing **one HTTPS URI** (it may also contain a `mailto:` URI) and one `List-Unsubscribe-Post` header with the exact value `List-Unsubscribe=One-Click`. The message must have a valid **DKIM** signature covering both headers. The POST must not include cookies or authorization, the sender must not return an HTTPS redirect, and the URI should contain an opaque, hard-to-forge identifier.

**Native implication.** The gate already rejects tracking pixels and the unsubscribe module already emits RFC 8058 headers. What is missing is (a) the sender identity/postal address being available as one validated object and (b) the **enforcement** of the daily cap the deliverability module already computes.

### 2.4 Provenance, layer ownership and run metadata

Across the 2026 tooling reviews, the difference between a demo and an operable outbound system is not the model — it is **provenance and reproducibility**:

- Every record should answer: where did this come from, which run produced it, which external row, and what was it deduplicated against?
- Every generated judgement should say whether it was **heuristic** or **model-produced**, which **provider:model** produced it, and which **prompt version** was used.
- Layers should publish what they **own** and what they **must not own**, so that a lead record never becomes the place where scoring, sending and consent logic all mutate the same fields.

**Native implication.** Add a lineage helper and persist `mode`, `provider`, `model`, `prompt_version` and `run_id` on the relevant audit/run records. Reuse `WP_MCP_AI_Prompt_Versions`; do not invent a parallel versioning store.

---

## 3. Gap analysis

| # | Capability | Source pattern | NV oOS today | Gap | Slice |
|---|---|---|---|---|---|
| G1 | Business-level identity and sender context | `BusinessProfile` | ICP profiles are scoring-only; sender identity is split across consent settings, merge tokens and `_oa_booking_url` | No single validated store | P0 |
| G2 | Discovery hints derived from the profile | `profileDiscoveryQueries()` | None | Hints absent (data only; no scraper) | P0 |
| G3 | Import disposition per row | `decideImportLead()` | `import_crm_csv` creates every non-duplicate row | No skip/store decision | P1 |
| G4 | Fit status/score/reason on the lead | `profileFitStatus/Score/Reason` | ICP score exists, but not an import label or reason | No per-lead triage label | P1 |
| G5 | Source lineage and dedupe pointer | `source*`, `externalRowId`, `duplicateOfId` | No lineage on the CRM lead path | Missing provenance | P1 |
| G6 | Demand-signal requirement | `requireDemandSignal` | `require_evidence` exists but defaults `false` | Default policy gap | P2 |
| G7 | Decision freshness | 14-day `DECISION_STALE` | Gate checks presence, not age | Stale qualification can pass | P2 |
| G8 | Fail-closed unknown suppression | `SUPPRESSION_UNKNOWN` | `check_dnc()` returns boolean; malformed option → `false` | Fails open | P2 |
| G9 | Global kill switch + enforced daily cap | Not in source; industry baseline | Cap computed, not enforced; no kill switch | No hard stop | P2 |
| G10 | Skip-reason observability | Reasons returned per decision | Per-call only; not persisted or exported | No audit trail | P3 |
| G11 | Run metadata | `mode`, lineage, prompt-version gap | No `mode`/`provider:model`/`prompt_version` on CRM audit rows | Not reproducible | P3 |
| G12 | Layer ownership documentation | "Owns / must not own" table | Not documented for this module | Layer bleed risk | P0 |

**Explicitly not a gap:** the gate itself, deliverability checks, send windows, RFC 8058 unsubscribe, consent ledger, opt-out detection, signal storage, sequences and the audit ledger. Proposal 129 shipped those; this proposal composes them.

---

## 4. Proposed solution

### 4.1 Architecture decision: extend the ICP module, do not duplicate it

There are two tempting designs, and only one is right:

| Option | Verdict | Reason |
|---|---|---|
| Add business-identity fields to `WP_MCP_AI_ICP_Profile` | ❌ Reject | ICP profiles are plural (per segment/market) and their sanitiser is a scoring contract. Sender identity, postal address and booking URL are singular business facts. Mixing them makes the scoring schema unstable and forces the gate to depend on a scoring profile existing. |
| Create a separate **Business Profile** store, optionally linked to an ICP profile | ✅ Adopt | Correct cardinality; the gate and import path work without a scoring profile; the ICP scorer stays untouched; a link lets the import gate optionally call `WP_MCP_AI_ICP_Scorer` for a deeper score. |

The Business Profile store follows the same pattern as the ICP store: a single option (`wp_mcp_ai_crm_business_profiles`, autoload `no`), a `default` slug, typed sanitisers, an `updated_at`/`updated_by` stamp and a schema version. Multiple profiles are supported in the data model (multi-brand), but the admin UI starts with one default profile; a `profile_slug` argument on the tools selects another.

**Precedence rule (documented in the README):**

1. The **import gate** produces a coarse `profile_fit_*` label from the Business Profile.
2. The **ICP scorer** produces the deep, two-axis `fit_score` / `intent_score` when an ICP profile is linked.
3. The **pre-send gate** consumes both plus evidence/suppression; it never recomputes them.
4. The **send tools** consume the gate result; they never rewrite the profile or the score.

### 4.2 Slice P0 — Business Profile (the context layer)

**Stored fields**

| Group | Fields |
|---|---|
| Identity | `business_name`, `description`, `services[]`, `website_url` |
| Market | `target_industries[]`, `target_locations[]`, `target_roles[]`, `company_size_min`, `company_size_max` |
| Discovery hints | `include_keywords[]`, `exclude_keywords[]`, `competitors[]` |
| Exclusions | `exclude_agencies`, `exclude_tech_companies`, `exclude_recruiters`, `exclude_junior_roles` |
| Policy defaults | `require_demand_signal` (bool), `evidence_ttl_days` (default 14) |
| Sender identity | `sender_name`, `sender_email`, `reply_to`, `postal_address`, `booking_url` |
| Linkage | `icp_profile_slug` (optional), `default_currency` (optional, for future exports) |
| Meta | `schema_version`, `updated_at`, `updated_by` |

**Validation rules**

- All strings pass `sanitize_text_field`; long text passes `sanitize_textarea_field`; lists are normalised arrays with per-item length caps (e.g. 80 chars) and a total-count cap (e.g. 100).
- `sender_email` / `reply_to` pass `sanitize_email` + `is_email`; a sender domain that does not match the site domain produces a **warning**, not a hard failure (agencies legitimately send from a client domain).
- `booking_url` / `website_url` pass `esc_url_raw` with an `http`/`https` scheme allowlist. **No remote fetch**, so there is no SSRF surface.
- **No user-supplied regular expressions.** Matching uses lowercased token/substring comparison with `preg_quote()` only where a pattern is unavoidable, and with strict length caps. This is a deliberate improvement over the source repo.

**Precedence of policy fields.** The profile's `require_demand_signal` and `evidence_ttl_days` are **advisory defaults**. Enforcement lives in the gate settings (`wp_mcp_ai_crm_gate_settings`), which remain authoritative. The adoption preview uses the profile's values to recommend a strict configuration; it never flips the gate on its own.

**Tools**

| Slug | Class | Capability | Behaviour |
|---|---|---|---|
| `get_business_profile` | `WP_MCP_AI_Tool_Get_Business_Profile` | `edit_posts` (filterable via the CRM capability map) | Returns the default profile or the requested `profile_slug`; includes derived `discovery_hints` and a `profile_health` block |
| `update_business_profile` | `WP_MCP_AI_Tool_Update_Business_Profile` | `manage_options` | Partial update; validates; writes `updated_at`/`updated_by`; audits changed keys only; returns the sanitised profile and `changed[]` |

Both return the canonical envelope (success array or `WP_Error`) and obey the two-gate sanitisation rule. They are gated by `enable_crm_toolkit` in `is_available()`.

**Admin surface**

Add a **Business Profile** section at the top of the existing CRM Configuration tab (`WP_MCP_AI_CRM_Settings_Page::render_configuration_tab()`), not a new top-level page. It renders the identity, market, exclusion and sender fields, a `profile_health` checklist (sender domain vs site domain, postal address present, booking URL valid, profile age) and a "Copy discovery hints" read-only block. Saving uses a dedicated nonce-protected `admin-post.php` handler (`wp_mcp_ai_crm_save_business_profile`) with a `manage_options` check; the profile is a separate option and is not mixed into the toolkit option's sanitisation callback. A dedicated tab is a later option if the field count grows.

**Hooks and audit**

- `wp_mcp_ai_crm_business_profile_updated` (action: `$slug`, `$profile`, `$changed_keys`).
- `WP_MCP_AI_CRM_Audit` row: actor, profile slug, changed keys — **not** the full values.

**Ownership documentation**

Add an "Owns / must not own" table to `addons/pro/includes/tools/crm/README.md` and `crm/icp/README.md`:

| Layer | Owns | Must not own |
|---|---|---|
| Business Profile | Business identity, sender identity, discovery hints, exclusion policy | Scores, consent, sends |
| ICP module | Fit/intent scores, weights, decay | Sender identity, gate decisions |
| Import gate | Import disposition, coarse fit label, lineage | Sending, consent, deep scoring |
| Pre-send gate | Admissibility verdict + reason codes | Profile editing, scores, delivery |
| Send tools | Channel delivery + counters | Policy, evidence, suppression |
| Audit | Append-only record of what happened | Business rules |

### 4.3 Slice P1 — Import as a decision (the disposition layer)

**New engine:** `WP_MCP_AI_CRM_Import_Gate` (class file under `crm/profile/`). It is deterministic, takes **no** model call, and returns one decision per row:

```text
decide( array $row, array $context ): array
  disposition: store | skip_non_buyer | skip_excluded | skip_duplicate | skip_suppressed | review
  fit_status:  fit | marginal | unfit | unknown
  fit_score:   0–100
  fit_reason:  short human-readable string
  confidence:  verified | inferred | unknown
  codes:       string[]   // stable, snake_case
}
```

**Algorithm (independent implementation, six steps)**

1. **Normalise.** Trim and lower-case the comparison fields; canonicalise the website domain; normalise the email; extract the company name. If `source_url` is a maps URL, strip it to the canonical place URL (store both only if the second adds information).
2. **Exclusions first.** If a competitor, excluded keyword, excluded company type or excluded seniority matches, return `skip_excluded` / `unfit` with a confirmed reason. Negative decisions require a **confirmed** match; a fuzzy hint becomes `review`, not `unfit`.
3. **Dimension score.** Score only what is known, with transparent weights: industry match 30, location match 20, role/persona match 20, company-size fit 15, website/domain present 10, contactable email 5. Missing dimensions add zero but **reduce confidence**; they never subtract.
4. **Confidence.** `verified` when at least three dimensions are confirmed and a contact channel is valid; `inferred` when two are known; `unknown` when fewer than two are evaluated. **Unknown is not poor fit.**
5. **Status.** `fit` ≥ 70; `marginal` 40–69; `unfit` < 40 **with** a confirmed negative; `unknown` when confidence is `unknown`.
6. **Disposition.** `skip_excluded` for confirmed exclusions; `skip_duplicate` when an existing lead matches email/phone; `skip_suppressed` when DNC/consent says suppressed; `skip_non_buyer` when the row is clearly not a buyer (e.g. a job board, a generic inbox with no company, a student profile); `review` when confidence is `unknown` but the row is plausible; otherwise `store`.

**Call sites and behaviour**

| Entry point | Behaviour |
|---|---|
| `import_crm_csv` | New args: `apply_profile_gate` (default `true` when a default profile exists), `profile_slug`, `source_run_id`, `source_url`. Dry run returns per-row decisions + aggregate counts; real run creates only `store` rows and records the rest in the run report. |
| `import_linkedin_profile` | Labels the created lead (`profile_fit_*`) but never skips; LinkedIn import is an explicit single-record action. |
| `import_gmail_to_crm` | Labels the created lead; never skips. |
| `create_lead` | Labels the created lead; never skips. Manual creation stays unblocked. |

**Lead meta written by the gate**

| Meta key | Meaning |
|---|---|
| `_crm_profile_slug` | Business profile used |
| `_crm_profile_fit_status` | `fit` / `marginal` / `unfit` / `unknown` |
| `_crm_profile_fit_score` | 0–100 |
| `_crm_profile_fit_reason` | Short reason |
| `_crm_profile_fit_confidence` | `verified` / `inferred` / `unknown` |
| `_crm_profile_fit_at` | UTC timestamp; also the decision-freshness anchor |
| `_crm_import_disposition` | `store` / `review` / `skip_*` |
| `_crm_source` | `csv` / `linkedin` / `gmail` / `manual` / connector slug |
| `_crm_source_url` | Canonical source URL |
| `_crm_source_actor` | User or connector that ran the import |
| `_crm_source_run_id` | Import run identifier |
| `_crm_source_dataset_id` | Optional external dataset/table |
| `_crm_source_row_id` | Optional external row identifier |
| `_crm_duplicate_of` | Existing lead ID when deduped |
| `_crm_raw_payload_hash` | SHA-256 of the raw row — no raw PII by default |

**Run report**

A bounded option (`wp_mcp_ai_crm_last_import_run`, plus a rolling 20-run history) stores: run ID, actor, profile slug, started/finished, row counts by disposition and by code histogram, and the first N row-level reasons (bounded to the 500-row import cap). The report is read-only and is surfaced in the admin (P3) and returned by the import tool response. Raw row content is **not** stored.

**Dedupe**

Reuse `WP_MCP_AI_CRM_Identity::find_lead_by_email()` and the existing phone lookup. A duplicate is skipped, and the existing lead's lineage gains `_crm_duplicate_seen[]` (bounded) or is left unchanged; the run report records the pointer. Never merge automatically.

### 4.4 Slice P2 — Gate upgrades (fail closed, stay fresh, enforce the cap)

#### 4.4.1 Three-state suppression

Replace the boolean-only check with a **status contract**:

```text
WP_MCP_AI_CRM_Suppression::status( string $identifier, string $channel ): string
  → 'clear' | 'suppressed' | 'unknown'
```

- `clear`: the DNC store was read, the consent ledger was read, and no suppression applies.
- `suppressed`: a DNC entry or consent revocation applies to this identifier/channel.
- `unknown`: the store is missing/corrupt, a registered backend threw, or the check could not run. A filter (`wp_mcp_ai_crm_suppression_status`) may return `unknown`.

The gate gains `REASON_SUPPRESSION_UNKNOWN = 'suppression_unknown'`. In `strict` mode an `unknown` blocks the send; in `lenient` mode it allows the send but adds a warning code (`suppression_unverified`) so the operator can see it. `check_dnc()` stays as a thin compatibility wrapper over `status() === 'suppressed'`; existing callers are unchanged.

#### 4.4.2 Demand signal and decision freshness

New settings (defaults depend on the settings profile, see 4.4.4):

| Setting | Default (strict / new installs) | Default (legacy / existing sites) | Meaning |
|---|---|---|---|
| `require_demand_signal` | `true` | `false` | Require at least one confirmed signal or a fresh qualification decision. **Authoritative**; the Business Profile value is advisory only |
| `decision_ttl_days` | `14` | `14` (inactive until required) | Maximum age of the qualification decision |
| `evidence_ttl_days` | `14` | `14` (inactive until required) | Maximum age of the evidence that satisfies the gate. **Authoritative**; the profile value is advisory only |
| `suppression_mode` | `strict` | `lenient` | Whether `unknown` blocks |
| `outbound_enabled` | `true` | `true` | Global kill switch |
| `global_daily_cap` | `200` | `0` (use warmup cap only) | Hard ceiling across all mailboxes |

Freshness rules, evaluated only when the corresponding requirement is on:

- **Decision present?** If `require_demand_signal` is on and there is no `_crm_profile_fit_at` and no confirmed signal, block with `REASON_DECISION_MISSING`.
- **Decision fresh?** If `now - anchor > decision_ttl_days * DAY_IN_SECONDS`, block with `REASON_DECISION_STALE`. The anchor is the newest of `_crm_profile_fit_at`, `_crm_last_qualified_at` (set by `explain_prospect_fit`) and the newest confirmed signal's `observed_at`.
- **Evidence fresh?** If `require_evidence` or `require_demand_signal` is on and the stored evidence is older than `evidence_ttl_days`, block with `REASON_EVIDENCE_STALE` (a new code; `REASON_EVIDENCE` remains "missing").
- **Decision gate?** If a qualification decision is `hold` or `reject`, block with `REASON_DECISION_GATE`.

This is deliberately narrower than inventing a second approval workflow. The approval outbox from Proposal 129 remains the only approval mechanism; 191 adds freshness to the *qualification* decision that the gate already depends on.

#### 4.4.3 Kill switch and enforced daily cap

- `WP_MCP_AI_CRM_Deliverability::can_send_now( string $mailbox = '' ): true|WP_Error` returns:
  - `outbound_disabled` when `outbound_enabled` is false;
  - `daily_cap_reached` when the warmup cap (`daily_cap_for_mailbox()`) or `global_daily_cap` is reached;
  - `true` otherwise.
- `record_send( string $mailbox )` increments the per-mailbox daily counter and the global counter **after** a successful send. It is idempotent per message ID where the channel supplies one.
- All four CRM send tools call `can_send_now()` before the pre-send gate and `record_send()` after success. The outbound-booking engine keeps its own existing global cap; it is not refactored in this slice.
- The cap is checked against **today in UTC**, consistent with the existing counter key.

#### 4.4.4 Settings migration (the part that keeps existing sites working)

A new option `wp_mcp_ai_crm_gate_settings_version` (int) and a `settings_profile` key inside `wp_mcp_ai_crm_gate_settings`:

| Situation | Result |
|---|---|
| Option absent (new install) | `settings_profile = strict`, version `2`; all strict defaults |
| Option present, version absent (existing site) | `settings_profile = legacy`, version `1`; **old defaults unchanged** |
| Version `1` + admin clicks "Adopt strict defaults" | Preview diff → confirm → `strict`, version `2`; a backup of the previous settings is stored in `wp_mcp_ai_crm_gate_settings_backup` |
| Version `2` | No migration |

The admin section renders the current profile, the diff between legacy and strict, and the adoption button. A filter `wp_mcp_ai_crm_gate_default_profile` lets a host choose `legacy` or `strict` programmatically. **No site changes behaviour on upgrade without an explicit action.**

### 4.5 Slice P3 — Observability, export and skill

**Per-lead visibility**

- Every send attempt stores `_crm_last_gate_result` = `{ at, kind, codes[], allowed }` (bounded to the last 5 attempts). This turns the gate's reason codes into a durable record without a new table.
- The lead admin list gains `Profile fit` and `Last gate` columns; `_crm_profile_fit_status` is filterable via a dropdown.
- A read-only "Import runs" panel on the CRM dashboard shows the last 20 runs: counts by disposition, top codes, profile used and actor.

**Export columns**

`export_outreach_csv` gains (additive, in this order after the existing columns): `profile_fit_status`, `profile_fit_score`, `profile_fit_confidence`, `profile_fit_reason`, `import_disposition`, `source`, `source_url`, `source_run_id`, `last_gate_codes`, `last_gate_at`. No raw payload column is added. The export remains capability-gated (`export_crm_data`).

**Run metadata**

- `collect_prospect_signals` and `explain_prospect_fit` accept/return `mode` (`heuristic` | `model`), `provider`, `model`, `prompt_version` and `run_id`.
- `WP_MCP_AI_CRM_Audit::record()` gains an optional `context[]` argument for these fields. Audit rows continue to store identifiers and counts, never prompt bodies or PII.
- `prompt_version` is read from `WP_MCP_AI_Prompt_Versions` when the tool uses a registered prompt; otherwise the tool returns its own constant (e.g. `signal-eval-v1`).

**Skill and README updates**

- Extend `.agents/skills/design-crm/SKILL.md` with a "Business profile and import gate" section: the store, the two tools, the meta keys, the disposition codes, the gate reason codes and the migration rule. **Body only; do not change the frontmatter** (the skills description budget is at 45,976 / 46,000 bytes — 24 bytes headroom at the time of writing).
- Update `addons/pro/includes/tools/crm/README.md` and `crm/icp/README.md` with the ownership table and the precedence rule from 4.1.
- Update `docs/CRM_TOOLKIT_ENHANCEMENT_PLAN.md` with a short pointer to this proposal and the new slice names.

---

## 5. Data model and storage

| Store | Type | Autoload | Content | Retention |
|---|---|---|---|---|
| `wp_mcp_ai_crm_business_profiles` | option (array) | `no` | Profiles keyed by slug; `default` slug | Until deleted; profile age surfaced in health |
| `wp_mcp_ai_crm_gate_settings` | option (array) | `no` | Existing gate settings + `settings_profile`, new policy keys | Until deleted |
| `wp_mcp_ai_crm_gate_settings_version` | option (int) | `no` | Migration marker (`1` legacy, `2` strict) | Permanent |
| `wp_mcp_ai_crm_gate_settings_backup` | option (array) | `no` | Pre-adoption snapshot | Overwritten on the next adoption |
| `wp_mcp_ai_crm_last_import_run` | option (array) | `no` | Aggregates + bounded row reasons for the last run | Overwritten each run |
| `wp_mcp_ai_crm_import_run_history` | option (array) | `no` | Last 20 run summaries (≤2 KB each) | Rolling |
| Lead post meta | post meta | n/a | Fit/lineage/gate keys from 4.3 and 4.5 | Life of the lead |

**Why options and not a CPT:** the ICP store, gate settings and deliverability settings are already options; a new CPT would add admin surface, capability mapping and REST registration for what is configuration plus a bounded run log. The lead itself is already the CPT. If the run history outgrows an option, it graduates to a custom table in a later proposal.

**Querying:** the lead admin column filter uses `meta_query` on `_crm_profile_fit_status`; no new index is required at expected volumes. If a site exceeds ~50k leads, add a `meta_key` index via the existing database upgrade path (not in this proposal).

**PII and retention:** the business profile stores business contact data (sender name/email/postal address), not prospect personal data. Import lineage stores a hash of the raw row, not the row. Run history stores counts and short reasons; if a reason embeds a prospect name, it is truncated and the lead ID is used instead.

---

## 6. Tool surface

| Slug | Class | Read/Write | Capability | Envelope | Notes |
|---|---|---|---|---|---|
| `get_business_profile` | `WP_MCP_AI_Tool_Get_Business_Profile` | Read | `edit_posts` (CRM map) | Success array | Returns `profile`, `discovery_hints`, `profile_health` |
| `update_business_profile` | `WP_MCP_AI_Tool_Update_Business_Profile` | Write | `manage_options` | Success array | Partial update; audits changed keys; returns `changed[]` |
| `import_crm_csv` (existing) | `WP_MCP_AI_Tool_Import_CRM_Csv` | Write | `import_crm_data` | Success array | New args: `apply_profile_gate`, `profile_slug`, `source_run_id`, `source_url`; response gains `decisions[]` and `report` |
| `preview_pre_send_gate` (existing) | unchanged | Read | existing | Success array | Response surfaces the new reason codes |
| `export_outreach_csv` (existing) | unchanged | Read | `export_crm_data` | Success array | New columns from 4.5 |
| `explain_prospect_fit` / `collect_prospect_signals` (existing) | unchanged | Read/Write | existing | Success array | New `mode`/`provider`/`model`/`prompt_version`/`run_id` fields |

**Not added:** a new import tool, a new scoring tool, a new approval tool, a new suppression tool. The existing slugs are extended. This keeps the registry and the capability-flag catalogue small.

**Tool authoring gates (enforced):**

- Canonical envelope: success array or `WP_Error`; never `array( 'success' => false, ... )`.
- Two-gate sanitisation: sanitise every `$arguments[...]` at entry; escape every value at exit.
- Every new Pro file carries the Proprietary header and `SPDX-License-Identifier: LicenseRef-Proprietary`.
- `is_available()` is gated on `enable_crm_toolkit` (and `enable_outbound_booking_toolkit` where booking URL behaviour is involved).
- New slugs are added to the Pro tools map, the `sales_crm` preset where appropriate, and `ToolCapabilityFlagCatalogue`.

---

## 7. Security and compliance

| Concern | Control |
|---|---|
| **Fail-closed behaviour** | Only in `strict` mode; `unknown` suppression and stale/missing decisions block. `legacy` mode preserves current behaviour with warning codes. |
| **Silent default changes** | Prevented by the versioned settings migration (4.4.4); adoption is previewed and backed up. |
| **ReDoS** | No user-supplied regex; token/substring matching with length caps; `preg_quote()` where a pattern is required. |
| **SSRF** | The profile stores URLs but never fetches them. Import does not fetch `source_url`. |
| **XSS / output escaping** | Profile values are escaped on admin render (`esc_html`, `esc_attr`, `esc_url`); tool responses return raw sanitised data and the chat surface escapes. |
| **Capability bypass** | Every tool checks the CRM capability map; `update_business_profile` requires `manage_options`; the settings page reuses the existing nonce and capability checks. |
| **PII leakage** | Audit stores identifiers and codes, not bodies or raw rows; export is capability-gated; raw payload is a hash by default. |
| **Consent** | Import does not imply consent. Sequence enrollment still goes through the consent ledger and the gate. `skip_suppressed` prevents importing a known-suppressed contact. |
| **CAN-SPAM** | `postal_address` is a first-class profile field; `require_postal_address` can be enabled per site; the gate already checks it for sequences/marketing. |
| **GDPR / PECR / CASL** | The profile carries sender identity; the gate enforces suppression and evidence; a documented LIA remains the operator's responsibility. The admin help text links to the LIA guidance. |
| **RFC 8058** | Already implemented; the profile supplies the sender identity and booking URL the message needs. |
| **Bulk-sender rules** | SPF/DKIM/DMARC are site-level; the enforced daily cap and complaint-aware warmup are the toolkit's contribution. |
| **Licence** | No AGPL code, prompts, docs or assets. Patterns only. The source is cited as "studied, not imported". |

---

## 8. Risks and non-goals

### 8.1 Risks and mitigations

| Risk | Likelihood | Mitigation |
|---|---|---|
| Existing sites experience a behaviour change after upgrade | Medium | Versioned settings migration; `legacy` profile by default for existing sites; adoption is explicit and previewed |
| Import gate produces false negatives (skips a good lead) | Medium | `unknown` routes to `review`, not `skip`; dry-run is the default already; thresholds are filterable; never delete a row silently |
| Duplicate scoring confuses operators | Medium | Documented precedence (import = coarse triage, ICP = deep score, gate = admissibility); admin labels distinguish the two |
| Business profile goes stale | Medium | `updated_at` + health checklist; admin notice after 180 days; gate warns (does not block) on a stale profile |
| Lead meta bloat | Low | Bounded keys, bounded arrays, no raw payload, last-5 gate results only |
| Profile data is read by an assistant with broad tools | Low | Read tool requires `edit_posts`; update requires `manage_options`; the profile contains business contact data only |
| The run history option grows | Low | Rolling 20 runs, ≤2 KB each; graduates to a table if needed |

### 8.2 Non-goals

- **No web scraping, Google Maps discovery, Apify or crawler integration.** The source's discovery pipeline is not part of this proposal. Discovery hints are stored data; acting on them is a separate proposal.
- **No LinkedIn browser automation.** It violates LinkedIn's terms; the existing manual/webhook hand-off stays.
- **No LLM enrichment at import.** The gate is deterministic. A model-assisted enrichment path can be proposed separately, with its own consent and cost controls.
- **No new CPT or custom table.** Options + lead meta only.
- **No change to ICP weights, decay or thresholds.**
- **No reimplementation of Proposal 129's gate, consent, deliverability or unsubscribe.**
- **No auto-send, auto-approval or automatic sequence enrollment.**
- **No AGPL code, prompts, documentation prose or assets.**
- **No default flip without an explicit migration.**

### 8.3 AGPL-3.0 policy applied to this source

The project's licence policy is directional, not blanket:

- An AGPL work may be **studied** for patterns and reimplemented independently. This proposal uses only this pattern (precedent: Imbue).
- An AGPL component may run as an **arm's-length service** across a network boundary, never linked into `lib/core`, `includes/`, `addons/pro` or `lib/laravel-adapter` (precedent: the OpenStock sidecar).
- An AGPL component may ship as its **own standalone AGPL artefact** with its own distribution and notices (precedent: the Algorave addon).
- A runtime **download** of an AGPL component is acceptable only with explicit operator consent, checksum pinning and a documented licence notice (precedent: Ultralytics).
- Copying AGPL source, prompts, documentation prose or assets into a proprietary tree is **never** acceptable.

No network service is deployed and no code is linked for this source. The repository is cited, paraphrased and left where it is.

---

## 9. Acceptance criteria

1. A default business profile can be created, read and partially updated through the tools and the admin section; invalid emails/URLs are rejected; a profile update writes an audit row with changed keys only.
2. `profile_health` reports sender-domain mismatch, missing postal address, invalid booking URL and profile age without blocking a save.
3. `import_crm_csv` with a default profile labels **every** row with `disposition`, `fit_status`, `fit_score`, `fit_reason` and `confidence`; a dry run's counts match the real run's counts.
4. Imported leads persist the lineage meta from 4.3; a duplicate is skipped and the run report records the existing lead ID.
5. With `require_demand_signal` on: a lead with no decision/signal blocks with `decision_missing`; a decision older than `decision_ttl_days` blocks with `decision_stale`; a fresh confirmed signal passes.
6. With `suppression_mode = strict`: a malformed/missing suppression store blocks with `suppression_unknown`; with `lenient`, it passes with `suppression_unverified`.
7. The global kill switch blocks all four send channels with `outbound_disabled`; the daily cap blocks with `daily_cap_reached`; the counter increments only after a successful send.
8. An existing site upgraded from the previous release keeps its previous gate behaviour (`legacy`); a new install gets `strict`; the adoption action previews the diff, backs up the old settings and changes behaviour only on confirm.
9. `export_outreach_csv` includes the new columns and no raw payload; the export remains capability-gated.
10. `collect_prospect_signals` and `explain_prospect_fit` return `mode`, `provider`, `model`, `prompt_version` and `run_id`; audit rows carry the same context.
11. The CRM and ICP READMEs contain the ownership table and precedence rule; `design-crm/SKILL.md` documents the profile, tools, meta keys and reason codes.
12. Validation passes: `php -l` on changed files, PHPCS, the CRM PHPUnit suites, `bash bin/check-license-boundary.sh`, and `php bin/audit-tool-readiness.php` with no new failures.
13. No AGPL code, prompts, docs or assets are present; the licence note appears in the proposal and the README.

---

## 10. References

1. Source repository — `https://github.com/AlizayAyesha/leads-marketing-tool` (AGPL-3.0-only, v0.1.0, reviewed 2026-12-07). Studied, not imported.
2. Digital Applied — "B2B ICP Scoring Framework: 2026 Lead Qualification Playbook" — `https://www.digitalapplied.com/blog/b2b-icp-scoring-framework-2026-lead-qualification-playbook` (six buckets, fit/intent matrix, decay, tiers, negative scoring, quarterly recalibration).
3. Searcle — "B2B Lead Qualification Framework: ICP Fit, Persona Fit, Intent & Opportunity Evidence" — `https://www.searcle.ai/insights/b2b-lead-qualification-framework-icp` (four layers, Verified/Inferred/Stale/Unknown, unknown ≠ poor fit, stage contracts, back-testing).
4. Scrap.io — "Cold Email Compliance" — `https://scrap.io/cold-email-compliance` (CAN-SPAM rules and penalties, GDPR Art. 6(1)(f) and LIA, freelancers as consumers, Germany UWG, CASL, PECR, Australia, 2026 tracking-pixel rulings).
5. Mailgun / Sinch — "State of Email Deliverability 2025", chapter "The year of Yahooglesoft" — `https://www.mailgun.com/state-of-email-deliverability/chapter/yahoogle-bulk-senders/` (5,000/day definition, SPF+DKIM, DMARC `p=none`, RFC 8058, two-day processing, 0.1%/0.3% complaint thresholds, Microsoft's May 2025 baseline).
6. IETF — RFC 8058, "Signaling One-Click Functionality for List Email Headers" — `https://www.rfc-editor.org/rfc/rfc8058.html` (one HTTPS URI, `List-Unsubscribe-Post: List-Unsubscribe=One-Click`, DKIM coverage, no redirects, no cookies/auth).
7. IETF — RFC 2369, "The Use of URLs as Meta-Syntax for Core Mail List Commands" — `https://www.rfc-editor.org/rfc/rfc2369.html`.
8. UK Information Commissioner's Office — "Legitimate interests" guidance — `https://ico.org.uk/for-organisations/uk-gdpr-guidance-and-resources/lawful-basis/legitimate-interests/` (purpose, necessity and balancing tests).
9. US Federal Trade Commission — "CAN-SPAM Act: A Compliance Guide for Business" — `https://www.ftc.gov/business-guidance/resources/can-spam-act-compliance-guide-business`.
10. Google Workspace — "Email sender guidelines" — `https://support.google.com/a/answer/81126`.
11. Yahoo — "Sender best practices" — `https://senders.yahooinc.com/best-practices/`.
12. Internal — [Proposal 129](./129-outreach-crm-sellbird-hardening-proposal.md) (pre-send gate, RFC 8058, deliverability, signals), [Proposal 044](./044-outbound-appointment-booking.md) (outbound booking engine), [Proposal 091](./091-dify-parity-gap-fill-proposal.md) (prompt versions), [CRM toolkit README](../../../addons/pro/includes/tools/crm/README.md), [ICP README](../../../addons/pro/includes/tools/crm/icp/README.md).

---

**Implementation plan:** [191 — Business Profile & Outreach Admissibility implementation plan](./191-business-profile-and-outreach-admissibility-implementation-plan.md)
