# Proposal 197 — Seamless Onboarding & Cloud Blueprints: Implementation Plan

**Status:** implemented; v2 is the default onboarding
**Date:** 2026-12-11
**Depends on:** `197-seamless-onboarding-cloud-blueprints-proposal.md`
**Scope:** implement the Site Brief, recommendation, five Setup Blueprints,
Cloud and BYOK connection modes, the eight-pillar verifier, the OKF knowledge
pack, cost consent and caps, Setup Health, and the UX/UI refresh.
**Non-goals:** the NV oOS Cloud service itself, billing infrastructure, the
Pro/Complete edition installer, and changes to existing assistant preset
content.

---

## 1. Delivery summary

| Phase | Outcome | Estimate |
|---|---|---|
| 0. Foundations | Feature flags, state schema, Site Profiler, blueprint registry, pricing stub | 2-3 days |
| 1. Recommendation and apply/rollback | Scored recommendation, idempotent blueprint apply, safe rollback | 3-4 days |
| 2. OKF knowledge pack | `site-onboarding` bundle seeded, validated, wired to assistants | 2-3 days |
| 3. Connection modes | BYOK capability probes, cloud device flow, token lifecycle | 5-8 days |
| 4. Wizard UX/UI | Six-step flow, components, responsive and accessible rendering | 6-9 days |
| 5. Verification and Setup Health | Eight pillars, persistence, drift, dashboard widget | 4-6 days |
| 6. Cost consent and caps | Pricing catalog, estimate, consent record, cap enforcement | 3-4 days |
| 7. Hardening and rollout | Security, a11y, E2E, docs, staged flags | 4-6 days |

**Total:** 29-43 person-days, parallelizable across backend and frontend after
Phase 1. Recommended critical path: 0 → 1 → 2 → 3 → 5 → 6 → 7, with UX running
in parallel from Phase 1.

The existing wizard stays shippable throughout. V2 is the default; the legacy
four-step wizard is available through `wp_mcp_ai_onboarding_v1` when needed.

---

## 2. Work breakdown

### Phase 0 — Foundations (2-3 days)

**Tasks**

1. Add feature flags and a single accessor:
   - `WP_MCP_AI_ONBOARDING_V1` constant and `wp_mcp_ai_onboarding_v1_enabled`
     filter (default off; legacy path and kill switch).
   - `WP_MCP_AI_ONBOARDING_V2` constant and `wp_mcp_ai_onboarding_v2_enabled`
     filter (default on; explicit override).
2. Define the state schema and a small read/write helper:
   - `wp_mcp_ai_onboarding_state`
   - `wp_mcp_ai_site_profile`
   - `wp_mcp_ai_onboarding_okf`
3. Implement `WP_MCP_AI_Onboarding_Site_Profiler`:
   - Local signals only: site name, tagline, locale, HTTPS, permalink structure,
     post/page counts, categories, recent titles, WooCommerce counts, active
     integrations, assistant count, theme type, memory and execution limits.
   - Versioned output and a refresh method.
   - No network calls in this phase.
4. Implement `WP_MCP_AI_Onboarding_Blueprints` with the five definitions and
   references to the existing preset slugs. Do not edit `get_presets()`.
5. Add a pricing-catalog stub and a single `wp_mcp_ai_onboarding_pricing_catalog`
   filter.
6. Add unit tests for the profiler and blueprint registry.

**Files**

- New: `includes/admin/class-wp-mcp-ai-onboarding-site-profiler.php`
- New: `includes/admin/class-wp-mcp-ai-onboarding-blueprints.php`
- New: `includes/admin/class-wp-mcp-ai-onboarding-pricing.php` (stub)
- Modified: `includes/admin/settings-dashboard-init.php`
- New tests: `tests/test-onboarding-site-profiler.php`,
  `tests/test-onboarding-blueprints.php`

**Exit criteria**

- Profiler returns a stable, versioned array on a stock site and on a
  WooCommerce site.
- Blueprints reference only existing preset slugs and expose requirement tags.
- No behavior changes when v1 is explicitly enabled.

### Phase 1 — Recommendation and apply/rollback (3-4 days)

**Tasks**

1. Implement `WP_MCP_AI_Onboarding_Recommender`:
   - Weighted scoring from goal chips, integrations, content volume, commerce,
     knowledge graph presence, and media signals.
   - Deterministic reasons for each scoring component.
   - Stable fallback to Content and SEO Engine when signal confidence is low.
2. Add AJAX actions:
   - `wp_mcp_ai_onboarding_profile`
   - `wp_mcp_ai_onboarding_recommend`
   - `wp_mcp_ai_onboarding_apply_blueprint`
   - `wp_mcp_ai_onboarding_rollback_blueprint`
3. Extend `seed_preset_assistants()`:
   - Accept an optional blueprint context.
   - Keep the existing public behavior and return shape.
   - Record created or reused IDs in `wp_mcp_ai_onboarding_seeded`.
   - Apply the blueprint's provider, model, temperature, tools, and capability
     profile.
4. Implement apply:
   - Snapshot `wp_mcp_ai_settings`, `wp_mcp_ai_onboarding_presets`, the
     blueprint option, and touched toolkit toggles.
   - Create or reuse assistants idempotently.
   - Apply model roles, memory, integration flags, security profile, and cost
     defaults.
5. Implement rollback:
   - Trash only recorded `onboarding-*` assistants.
   - Restore the option snapshot.
   - Never touch unrelated or user-created assistants.
6. Tests: idempotent apply, slug collision, missing preset, rollback safety,
   capability and nonce failures.

**Files**

- New: `includes/admin/class-wp-mcp-ai-onboarding-recommender.php`
- Modified: `includes/admin/class-wp-mcp-ai-onboarding-wizard.php`
- Modified: `includes/admin/settings-dashboard-init.php`
- New tests: `tests/test-onboarding-recommender.php`,
  `tests/test-onboarding-blueprint-apply.php`
- Extend: `tests/test-onboarding-wizard.php`

**Exit criteria**

- Applying twice creates no duplicates.
- Rollback removes only seeded assistants and restores the exact snapshot.
- A missing preset produces a warning, not a fatal error.

### Phase 2 — OKF knowledge pack (2-3 days)

**Tasks**

1. Implement `WP_MCP_AI_Onboarding_OKF_Seeder`:
   - Resolve the bundle name with `wp_mcp_ai_onboarding_okf_bundle_name`.
   - Detect an existing bundle with
     `WP_MCP_AI_OKF_Bundle_Manager::bundle_stats()`.
   - Create it with `create_bundle()` when absent; handle the
     `okf_bundle_exists` race by re-reading stats.
   - Write generated concepts with
     `WP_MCP_AI_OKF_Writer::write_concept()`.
   - Use OKF v0.2 frontmatter: `type`, `title`, `description`, `status`,
     `stale_after`, `verified`, `tags`.
2. Generate the concept set:
   - `site/profile`
   - `blueprint/overview`
   - `blueprint/assistants`
   - `guides/first-win`
   - `guides/using-tools`
   - `policies/cost`
   - `policies/security`
   - `reference/models`
   - `reference/integrations`
   - `troubleshooting/common-issues`
   - `changelog/onboarding`
3. Add the assistant prompt addendum and the read tools
   (`okf_browse`, `okf_search`, `okf_read_concept`, `okf_traverse`,
   `okf_list_bundles`). Resolve slugs through the tool registry rather than
   hard-coding class names.
4. Implement conflict handling:
   - Store a hash per generated concept in `wp_mcp_ai_onboarding_okf`.
   - Rewrite only when the stored hash matches the current file hash.
   - Preserve user-edited concepts and report them as user-owned.
5. Implement `wp_mcp_ai_onboarding_okf_rebuild` and validation.
6. Add the `wp_mcp_ai_onboarding_okf_concepts` filter.
7. Tests: create, idempotent rebuild, user edit preserved, no secrets, OKF
   conformance, assistant tool wiring, multisite bundle name.

**Files**

- New: `includes/admin/class-wp-mcp-ai-onboarding-okf-seeder.php`
- Modified: `includes/admin/class-wp-mcp-ai-onboarding-wizard.php`
- New tests: `tests/test-onboarding-okf-seeder.php`

**Exit criteria**

- A fresh apply creates a valid `site-onboarding` bundle with all concepts.
- `okf_read_concept` can read `site/profile` and `blueprint/overview`.
- Every seeded assistant has the OKF read tools and the prompt addendum.
- A rebuild preserves a user-edited concept and updates generated ones.

### Phase 3 — Connection modes (5-8 days)

**Tasks**

1. BYOK capability probes:
   - Models list or provider metadata.
   - Minimal chat completion (`max_tokens` 1).
   - Tool-calling probe with a trivial function schema.
   - Embedding probe with one short input.
   - Vision, image, and speech metadata checks; expensive probes are opt-in.
   - Cache results with a TTL; invalidate on key or model change.
2. Cloud client:
   - Device authorization start and poll.
   - Token exchange, encrypted storage, refresh rotation, revoke.
   - Entitlements and capabilities.
   - Usage estimate and usage read.
   - Paste-key fallback.
3. Model-role resolution:
   - Primary, fast, vision, embedding, image, speech.
   - Secondary provider suggestion when a role is missing.
4. Local provider detection and "Use local model".
5. Error mapping with actionable messages and no secret echo.
6. Tests with mocked HTTP:
   - Device flow success, pending, expiry, denial.
   - Token refresh and revoke.
   - Capability gaps and fallback.
   - Invalid key, quota, region, and network failure.
7. Manual matrix: OpenAI, Gemini, Anthropic, Ollama, one cloud sandbox.

**Files**

- New: `includes/admin/class-wp-mcp-ai-onboarding-cloud-client.php`
- Modified: `includes/admin/class-wp-mcp-ai-onboarding-wizard.php`
- New tests: `tests/test-onboarding-cloud-client.php`,
  `tests/test-onboarding-capability-probes.php`

**Exit criteria**

- Cloud connects through device flow and survives a token refresh.
- BYOK reports chat, tools, and embeddings accurately.
- No key or token appears in an AJAX response, log, or transient.

### Phase 4 — Wizard UX/UI (6-9 days)

**Tasks**

1. Build the six-step render flow in the controller:
   - Site Brief
   - Recommendation
   - Connection
   - Configure and consent
   - Verify
   - Launch
2. Add the focus-mode shell:
   - Slim header with progress.
   - Sticky footer with one primary action.
   - Context rail that collapses below 1100px.
   - Hide unrelated notices only on the wizard screen.
3. Implement the component set from the proposal:
   `WizardShell`, `StepHeader`, `ProgressRail`, `GoalChip`, `SiteBriefForm`,
   `RecommendationCard`, `ChoiceCard`, `ProviderGrid`, `DeviceCodePanel`,
   `ConfigSummary`, `CostPanel`, `PillarRow`, `FirstWinCard`,
   `SetupHealthWidget`.
4. Add `assets/js/onboarding-wizard-v2.js` for the new flow. Keep the existing
   `onboarding-wizard.js` for the fallback path. Use the existing jQuery
   pattern, but isolate state per step and use `fetch` or `wp.ajax` with
   explicit loading states.
5. Add `assets/css/onboarding-wizard.css` with scoped tokens under
   `.wp-mcp-ai-wizard-wrap`. Enqueue only on the wizard screen.
6. Implement focus management, live regions, keyboard behavior, and error
   summary.
7. Add the ASCII-layout-equivalent responsive behavior:
   - 1100px breakpoint for the two-column layout.
   - 782px breakpoint for the sticky footer and single-column cards.
   - 320px reflow check.
8. Add a "Save & exit" path and resume state.
9. Manual UX review against the screen-by-screen specification.

**Files**

- New: `assets/js/onboarding-wizard-v2.js`
- New: `assets/css/onboarding-wizard.css`
- Modified: `includes/admin/class-wp-mcp-ai-onboarding-wizard.php`
- Modified: `assets/js/onboarding-wizard.js` only for shared helpers

**Exit criteria**

- The full flow works with keyboard only and with a screen reader.
- No layout breaks at 320px, 782px, 1100px, or 1440px.
- The fallback wizard still loads when `wp_mcp_ai_onboarding_v1` is enabled.

### Phase 5 — Verification and Setup Health (4-6 days)

**Tasks**

1. Implement `WP_MCP_AI_Onboarding_Verifier`:
   - Pillar registry with a common interface.
   - `check`, `set`, `verify`, and `persist` stages.
   - Status transitions and timestamps.
   - Probe version and TTL.
2. Implement the eight pillars:
   - Connection and entitlement.
   - Model capability and roles.
   - Assistants and prompts.
   - Memory and knowledge, including OKF existence, conformance, concept reads,
     and assistant tool wiring.
   - Tools and integrations.
   - Security and guardrails.
   - Cost and operations.
   - First value.
3. Add AJAX actions:
   - `wp_mcp_ai_onboarding_verify`
   - `wp_mcp_ai_onboarding_verify_all`
4. Implement gating:
   - Critical pillars must be verified or explicitly overridden.
   - Non-critical failures never trap the user.
5. Implement drift checks:
   - Daily cron plus on-demand.
   - Invalidate on key, model, plugin, assistant hash, catalog, or plugin
     version change.
6. Add the dashboard Setup Health widget and the plugin action link.
7. Tests: state transitions, critical gating, drift invalidation, repeated
   checks, probe timeouts.

**Files**

- New: `includes/admin/class-wp-mcp-ai-onboarding-verifier.php`
- Modified: `includes/admin/class-wp-mcp-ai-onboarding-wizard.php`
- Modified: `includes/admin/settings-dashboard-init.php`
- New tests: `tests/test-onboarding-verifier.php`

**Exit criteria**

- All eight pillars report accurate status on the manual matrix.
- A critical failure blocks launch until fixed or overridden.
- Setup Health reflects the latest state and the next fix.

### Phase 6 — Cost consent and caps (3-4 days)

**Tasks**

1. Complete `WP_MCP_AI_Onboarding_Pricing`:
   - Catalog versions and currency.
   - Estimate formula with low, typical, and high bands.
   - Blueprint usage assumptions.
2. Implement consent storage and validation:
   - Mode, provider, tier, blueprint, range, cap, catalog version, user,
     timestamp, checkbox version.
   - Re-consent on material change.
3. Integrate with `WP_MCP_AI_Cost_Tracker`:
   - Default cap on.
   - Alerts at 50, 80, and 100 percent.
   - Hard block at the cap.
   - Explicit confirmation to remove a cap.
4. Gate the first billable action on consent.
5. Add the cost panel UX states and copy review.
6. Tests: estimate math, consent required, cap enforcement, re-consent, removal
   confirmation.

**Files**

- Modified: `includes/admin/class-wp-mcp-ai-onboarding-pricing.php`
- Modified: `includes/admin/class-wp-mcp-ai-onboarding-wizard.php`
- New tests: `tests/test-onboarding-pricing.php`,
  `tests/test-onboarding-cost-consent.php`

**Exit criteria**

- No billable call can run without a consent record.
- A hard cap blocks the call with an actionable error.
- Consent is auditable and survives a catalog version change.

### Phase 7 — Hardening and rollout (4-6 days)

**Tasks**

1. Security tests:
   - CSRF and capability failures on every AJAX action.
   - SSRF attempts against the external URL profiler.
   - Secret redaction in errors, logs, and OKF concepts.
   - Token revocation and expired-token handling.
2. Accessibility audit:
   - Keyboard-only run.
   - Screen-reader run on the verification step.
   - 200 percent zoom and 320px reflow.
   - Contrast and reduced motion.
3. i18n:
   - All new strings use `mcp-ai-wpoos`.
   - Translator comments for placeholders.
   - Regenerate the POT file.
4. Documentation:
   - Admin guide for the new flow.
   - Developer guide for hooks and blueprint definitions.
   - Update the proposal status and changelog.
5. CI:
   - PHPCS, PHPUnit, JS lint.
   - New tests in the default suite.
6. Rollout:
   - Internal, 10 percent, 50 percent, 100 percent.
   - Kill switch verified.
   - Fallback wizard verified after a forced error.

**Files**

- Docs under `docs/admin-guides/` and `docs/developer/`
- Changelog and `readme.txt` where applicable

**Exit criteria**

- All CI gates pass.
- The manual security and accessibility checklists pass.
- The kill switch restores the old wizard without data loss.

---

## 3. File map

### New files

| Path | Purpose |
|---|---|
| `includes/admin/class-wp-mcp-ai-onboarding-site-profiler.php` | Deterministic site signals and optional consented external URL summary |
| `includes/admin/class-wp-mcp-ai-onboarding-blueprints.php` | Five blueprint definitions and requirement metadata |
| `includes/admin/class-wp-mcp-ai-onboarding-recommender.php` | Scoring, reasons, and fallback |
| `includes/admin/class-wp-mcp-ai-onboarding-okf-seeder.php` | OKF bundle creation, concepts, assistant wiring, validation |
| `includes/admin/class-wp-mcp-ai-onboarding-verifier.php` | Pillar registry, probes, states, drift |
| `includes/admin/class-wp-mcp-ai-onboarding-pricing.php` | Catalog, estimate, consent, cap integration |
| `includes/admin/class-wp-mcp-ai-onboarding-cloud-client.php` | Device flow, tokens, entitlements, capabilities, usage |
| `assets/js/onboarding-wizard-v2.js` | New flow behavior and state |
| `assets/css/onboarding-wizard.css` | Scoped wizard styles and tokens |
| `tests/test-onboarding-site-profiler.php` | Profiler unit tests |
| `tests/test-onboarding-blueprints.php` | Blueprint registry tests |
| `tests/test-onboarding-recommender.php` | Scoring tests |
| `tests/test-onboarding-blueprint-apply.php` | Apply and rollback tests |
| `tests/test-onboarding-okf-seeder.php` | OKF pack tests |
| `tests/test-onboarding-cloud-client.php` | Cloud client tests |
| `tests/test-onboarding-capability-probes.php` | BYOK probe tests |
| `tests/test-onboarding-verifier.php` | Pillar and drift tests |
| `tests/test-onboarding-pricing.php` | Estimate and consent tests |
| `tests/test-onboarding-cost-consent.php` | Consent and cap tests |

### Modified files

| Path | Change |
|---|---|
| `includes/admin/class-wp-mcp-ai-onboarding-wizard.php` | New steps, AJAX, renderers, state, fallback switch |
| `includes/admin/settings-dashboard-init.php` | Require the new classes |
| `assets/js/onboarding-wizard.js` | Shared helpers only; no behavior change for the fallback |
| `tests/test-onboarding-wizard.php` | Extend existing coverage |
| `docs/project/proposals/197-seamless-onboarding-cloud-blueprints-proposal.md` | Status update on completion |

### Do not change

- The preset definitions returned by `get_presets()`.
- The existing `wp_mcp_ai_onboarding_presets` and
  `wp_mcp_ai_onboarding_complete` option semantics.
- Existing provider key storage and masking behavior.
- Existing assistant slugs or user-created assistants.

---

## 4. Data contracts

### 4.1 Onboarding state

```json
{
  "version": 1,
  "step": "verify",
  "mode": "cloud_complete",
  "tier": "complete",
  "blueprint": "storefront_growth",
  "started_at": "2026-12-11T09:55:00Z",
  "updated_at": "2026-12-11T10:05:00Z",
  "completed_at": null,
  "skipped_steps": ["customize_assistants"],
  "flags": { "site_briefed": true, "consent": true }
}
```

### 4.2 Site profile

```json
{
  "version": 1,
  "generated_at": "2026-12-11T09:56:00Z",
  "site": {
    "url": "https://example.com",
    "name": "Acme Studio",
    "tagline": "Handmade goods",
    "locale": "en_US",
    "type": "store"
  },
  "content": {
    "posts": 42,
    "pages": 9,
    "categories": 6,
    "top_categories": ["Lighting", "Textiles"],
    "recent_titles": ["..."]
  },
  "commerce": { "active": true, "products": 84, "currency": "USD" },
  "integrations": {
    "woocommerce": true,
    "rank_math": true,
    "elementor": false,
    "jetengine": false,
    "content_graph": false
  },
  "capabilities": {
    "https": true,
    "memory_limit": "256M",
    "max_execution_time": 30
  },
  "signals": { "store": 0.9, "content": 0.7, "knowledge": 0.2, "media": 0.4 }
}
```

### 4.3 Blueprint definition

The schema is defined in the proposal, section 8.1. Implementation notes:

- `presets` must be existing slugs; unknown slugs fail validation at registry
  load and are reported, not silently dropped.
- `tier` is advisory for UI gating; capability checks decide execution.
- `cost_profile` maps to the pricing estimator's usage assumptions.
- `okf.concepts` lists the concepts the seeder must generate for the blueprint.

### 4.4 Verification result

```json
{
  "version": 1,
  "blueprint": "storefront_growth",
  "mode": "cloud_complete",
  "checked_at": "2026-12-11T10:05:00Z",
  "pillars": {
    "connection": { "status": "verified", "checked_at": "...", "details": {} },
    "models": { "status": "warning", "message": "Embeddings unavailable" },
    "assistants": { "status": "verified", "details": { "created": [101, 102] } },
    "memory": { "status": "verified", "details": { "embeddings": "ok", "okf": { "bundle": "site-onboarding", "concepts": 11 } } },
    "tools": { "status": "verified" },
    "security": { "status": "verified" },
    "cost": { "status": "verified" },
    "first_value": { "status": "pending" }
  }
}
```

### 4.5 OKF metadata

```json
{
  "bundle": "site-onboarding",
  "okf_version": "0.2",
  "generated_hashes": {
    "site/profile": "sha256:...",
    "blueprint/overview": "sha256:..."
  },
  "user_edited": ["guides/using-tools"],
  "last_built_at": "2026-12-11T10:00:00Z",
  "conformance": "pass"
}
```

### 4.6 Consent record

Defined in the proposal, section 10.3. Implementation adds:

- `consent_id` UUID for audit references.
- `checkbox_text_version` to detect copy changes.
- `catalog_version` and `plugin_version`.
- Optional `cloud_subscription_id` when available.

---

## 5. Verification probes

| Pillar | Probe | Cost | Timeout | Cache |
|---|---|---|---|---|
| Connection | Auth endpoint or models list; cloud entitlements | Free | 10s | 5 min |
| Models | One-token chat; trivial tool call; one-input embedding | Minimal | 20s | 5 min |
| Assistants | Load each seeded assistant; resolve every tool slug | Free | 5s | Until config hash changes |
| OKF | `bundle_stats`, read `site/profile` and `blueprint/overview`, conformance check | Free | 5s | Until rebuild or profile change |
| Tools | One read-only tool per required toolkit | Free or minimal | 15s | 5 min |
| Security | Security posture scan; simulated destructive op blocked | Free | 10s | 5 min |
| Cost | Consent read-back; cap read-back; simulated over-cap block | Free | 5s | 1 min |
| First value | Blueprint-specific action | Varies; confirmation for billable | 60s | Not cached |

Rules:

- Never run an image or speech generation probe automatically.
- Batch independent probes and return incremental statuses.
- Abort a probe at its timeout and mark it `warning`, not `failed`, unless the
  pillar is critical.
- Record a probe version so a plugin update can invalidate old results.

---

## 6. OKF implementation notes

1. **Load order:** guard with `class_exists( 'WP_MCP_AI_OKF_Bundle_Manager' )`.
   The OKF bootstrap loads the classes; onboarding runs later.
2. **Bundle path:** `bundle_stats()` returns the descriptor and path. Use it
   instead of assuming a filesystem layout.
3. **Create race:** `create_bundle()` returns `okf_bundle_exists` when another
   request won. Re-read `bundle_stats()` and continue.
4. **Concept writes:** `write_concept()` requires a `type`. Use the types in the
   proposal's concept table. Keep bodies small and cross-linked.
5. **Redaction:** run a secret-pattern scrub before writing. Cover provider key
   prefixes, bearer tokens, and long alphanumeric secrets. Record the redaction
   count in the build log.
6. **Conflict handling:** compare the stored generated hash with the current
   file hash. If they differ, treat the concept as user-edited; do not
   overwrite. Offer "Rebuild knowledge pack" with an explicit confirmation.
7. **Assistant wiring:** resolve the registered OKF tool slugs through
   `WP_MCP_AI_Tool_Registry` and merge them into `_wp_mcp_ai_tools`. Append the
   prompt addendum to `_wp_mcp_ai_system_prompt`; do not modify the preset
   definition.
8. **Validation:** run the bundle validator and store `conformance` plus a
   short issue list. Broken links are warnings.
9. **Multisite:** default bundle name `site-onboarding-<blog_id>`; the filter can
   override it. Never write across sites.
10. **Rollback:** keep the bundle by default. Delete only on explicit "Remove
    this setup" confirmation, and only concepts recorded as generated.

---

## 7. UX implementation notes

- **Rendering:** server-render each step in PHP for no-JS resilience; use JS for
  progressive enhancement, validation, polling, and inline expansion.
- **State:** keep a small client-side state object per step (`mode`, `tier`,
  `blueprint`, `estimates`, `pillars`). Do not duplicate server state.
- **Primary action:** exactly one per screen. The footer owns it; inline cards
  use secondary styling.
- **Focus:** on step change, focus the H1. On inline expansion, focus the first
  field. On error, focus the error summary.
- **Live regions:** one polite region for verification and connection status;
  do not announce every poll tick.
- **Cost panel:** text equivalents for the range bar; the cap is never hidden.
- **Consent:** unchecked by default; the primary action stays disabled until
  checked and required fields are valid.
- **Loading:** after three seconds, show "Still working" with a specific
  explanation; never leave an indefinite spinner.
- **Motion:** respect `prefers-reduced-motion`; no confetti.
- **Scope:** all CSS under `.wp-mcp-ai-wizard-wrap`; no global admin overrides.
- **Fallback:** if the v2 script fails to initialize, the server-rendered form
  still submits through the existing step handler.

---

## 8. Backward compatibility

| Area | Guarantee |
|---|---|
| Existing wizard | Remains available through `wp_mcp_ai_onboarding_v1`; same steps, options, and behavior. |
| Presets | `get_presets()` is unchanged; existing slugs and content remain. |
| Seeding | The old call path still creates assistants exactly as before. The new context argument is optional. |
| Options | Existing options keep their names and semantics. New options are additive and non-autoloaded. |
| Provider keys | Existing storage, masking, and save logic are reused. |
| In-progress users | Saved provider key and preset selection are preserved; the new flow resumes from the equivalent state. |
| Completed users | Not forced into onboarding; one-time notice links to Setup Health. |
| Uninstall | New options are removed only under the existing full-removal preference. |

---

## 9. Test plan

### Unit tests

- Profiler signals on stock, WooCommerce, and Content Graph sites.
- Recommendation scores and fallback.
- Blueprint validation and preset references.
- OKF concept generation, hash tracking, redaction, user-edit preservation.
- Pricing formula and consent validation.
- Verifier state transitions and gating.
- Capability probe parsing and error mapping.

### Integration tests

- Apply, re-apply, and rollback on a real WordPress test install.
- OKF bundle creation and `okf_read_concept` retrieval.
- Assistant prompt addendum and tool merge.
- Cloud device flow with mocked HTTP.
- Consent required before a billable action; cap blocks.
- AJAX capability and nonce failures.

### Security tests

- SSRF: `localhost`, private IPs, link-local, metadata endpoint, non-HTTP
  schemes, redirect chains.
- Secret redaction in logs, AJAX responses, diagnostics, and OKF concepts.
- CSRF on every mutation.
- Token revocation and expired-token behavior.
- Multisite isolation.

### Accessibility and UX

- Keyboard-only completion.
- Screen-reader announcement of step changes and verification status.
- 200 percent zoom, 320px reflow, 1100px two-column layout.
- Contrast and reduced motion.
- Error summary and field-level errors.

### Manual matrix

- Cloud Pro sandbox.
- Cloud Complete sandbox.
- BYOK OpenAI.
- BYOK Gemini.
- BYOK Anthropic.
- Ollama local.
- No key, cloud unavailable.
- WooCommerce active and inactive.
- Content Graph active and inactive.
- Multisite.

### Commands

```bash
composer run lint
vendor/bin/phpunit tests/test-onboarding-wizard.php
vendor/bin/phpunit tests/test-onboarding-site-profiler.php
vendor/bin/phpunit tests/test-onboarding-blueprints.php
vendor/bin/phpunit tests/test-onboarding-recommender.php
vendor/bin/phpunit tests/test-onboarding-blueprint-apply.php
vendor/bin/phpunit tests/test-onboarding-okf-seeder.php
vendor/bin/phpunit tests/test-onboarding-cloud-client.php
vendor/bin/phpunit tests/test-onboarding-verifier.php
vendor/bin/phpunit tests/test-onboarding-pricing.php
npm run lint:js
composer run pot
```

---

## 10. Rollout and rollback

### Rollout

1. V2 ships as the default onboarding.
2. Internal and staging dogfood.
3. Use the v1 flag per cohort for any regression; retain the kill switch for one
   release cycle.

### Kill switch

- Enable `wp_mcp_ai_onboarding_v1`; the legacy wizard loads.
- Keep new options in place; they are ignored by the old flow.
- No data deletion on downgrade.

### Data rollback

- Blueprint rollback restores the snapshot and trashes only seeded assistants.
- OKF pack is retained by default; explicit removal deletes only generated
  concepts.
- Cloud disconnect revokes the token and keeps local settings.

---

## 11. Estimates and dependencies

| Phase | Days | Depends on | Parallel with |
|---|---|---|---|
| 0. Foundations | 2-3 | — | — |
| 1. Recommendation and apply/rollback | 3-4 | 0 | UX shell (4) |
| 2. OKF knowledge pack | 2-3 | 0, 1 | UX shell (4) |
| 3. Connection modes | 5-8 | 0 | UX shell (4) |
| 4. Wizard UX/UI | 6-9 | 0, 1 | 2, 3 |
| 5. Verification and Setup Health | 4-6 | 1, 2, 3 | 6 |
| 6. Cost consent and caps | 3-4 | 0, 1 | 5 |
| 7. Hardening and rollout | 4-6 | all | — |

Critical path: 0 → 1 → 2 → 3 → 5 → 6 → 7. UX can run in parallel after the
blueprint registry stabilizes.

External dependencies:

- Cloud API host, OAuth authorization server, and sandbox credentials.
- Final pricing catalog and entitlement mapping.
- Provider API keys for the manual matrix.
- Product decision on default caps and consent copy.

---

## 12. Definition of done

- [ ] The legacy wizard still works when `wp_mcp_ai_onboarding_v1` is enabled.
- [ ] A new user completes the flow with a pre-filled URL, one connection
      action, and default acceptance in under five minutes.
- [ ] All five blueprints apply idempotently and can be rolled back.
- [ ] The existing preset gallery is unchanged and fully selectable.
- [ ] A valid `site-onboarding` OKF bundle exists; `site/profile` and
      `blueprint/overview` are readable; assistants have OKF read tools and the
      prompt addendum.
- [ ] Cloud device flow and paste-key fallback both work.
- [ ] BYOK capability probes cover chat, tools, and embeddings; expensive
      modalities are marked configured.
- [ ] All eight pillars are checked, set, verified, and configured with
      remediation.
- [ ] Cost estimate, consent, cap, and alerts are enforced; no billable call
      runs without consent.
- [ ] Setup Health shows status, next fix, drift, and re-check.
- [ ] No secret appears in logs, AJAX responses, diagnostics, or OKF concepts.
- [ ] PHPCS, PHPUnit, and JS lint pass; the accessibility checklist passes.
- [ ] Documentation and changelog are updated; the kill switch is verified.
