# Proposal 191 — Implementation Plan (Business Profile & Outreach Admissibility)

**Date:** 2026-12-07
**Status:** ✅ Shipped — P0–P3 landed in #8798 (`70ac35cc17`): business profile, import gate, lineage, suppression, deliverability and export. The unchecked boxes in §9 are the historical merge checklist, not open work.
**Implements:** [Proposal 191 — Business Profile, Import Admissibility & Outreach Context](./191-business-profile-and-outreach-admissibility-proposal.md)
**Companions:** [Proposal 129 plan](./129-outreach-crm-sellbird-hardening-implementation-plan.md) · [CRM toolkit README](../../../addons/pro/includes/tools/crm/README.md) · [ICP README](../../../addons/pro/includes/tools/crm/icp/README.md) · skills `mcp-ai-wpoos-toolkit-creation`, `mcp-ai-wpoos-toolkit-audit`, `wp-plugin-options-storage`, `wp-security-audit`.

---

## 0. Ground rules

1. **Additive only.** No existing tool slug, option key, meta key, hook or default is removed. Existing slugs are extended in place.
2. **Extend the ICP module; do not duplicate it.** The Business Profile owns business context; `WP_MCP_AI_ICP_Scorer` remains the only deep fit/intent scorer.
3. **No silent default flips.** Existing sites stay on a `legacy` settings profile until an admin explicitly adopts `strict`. The migration is versioned, previewed and backed up.
4. **Deterministic import.** The import gate makes no model call and compiles no user-supplied regex.
5. **New Pro code is `@since 3.4.0`.** The ICP family is `2.11.0`; the gate family is `3.3.0`; the next toolkit line is `3.4.0`.
6. **Pro file headers.** Every new Pro file carries the Proprietary docblock and `SPDX-License-Identifier: LicenseRef-Proprietary`.
7. **Tool authoring gates.** Canonical envelope, two-gate sanitisation, `is_available()` gated on `enable_crm_toolkit`, and all registration surfaces updated.
8. **Test before PR.** `php -l`, PHPCS, the CRM PHPUnit suites, the licence-boundary check and the tool-readiness audit must pass locally. Open the PR only when the branch is final.
9. **Never `git add -A`.** Stage only the files this plan names.

---

## 1. Work breakdown

| Slice | Deliverable | Estimate | Depends on |
|---|---|---|---|
| **P0** | Business Profile store, two tools, admin section, ownership tables | 2–3 dev-days | — |
| **P1** | Import gate, lineage helper, fit meta, dry-run report, import call sites | 3–4 dev-days | P0 |
| **P2** | Suppression status, demand/freshness checks, kill switch + cap, settings migration, policy UI | 3–4 dev-days | P0, P1 |
| **P3** | Lead/export visibility, run metadata, admin panel, skill + README updates | 2 dev-days | P1, P2 |
| **Total** | | **10–13 dev-days** | |

Recommended merge order: **P0 → P1 → P2 → P3**, one PR per slice. P0 and P1 can ship without changing any existing behaviour. P2 is the only slice that can block a send; it must not merge until the migration tests pass.

---

## 2. P0 — Business Profile

### 2.1 Files

| File | Action | Responsibility |
|---|---|---|
| `addons/pro/includes/tools/crm/profile/class-wp-mcp-ai-crm-business-profile.php` | New | Store, defaults, schema version, get/save/delete, sanitisers, `profile_health()` |
| `addons/pro/includes/tools/crm/profile/class-wp-mcp-ai-tool-get-business-profile.php` | New | `get_business_profile` tool |
| `addons/pro/includes/tools/crm/profile/class-wp-mcp-ai-tool-update-business-profile.php` | New | `update_business_profile` tool |
| `addons/pro/includes/tools/crm/profile/README.md` | New | Folder README: purpose, public surface, neighbours, `.context` files |
| `addons/pro/includes/tools/crm/init.php` | Edit | Require the three profile classes after the shared engine |
| `addons/pro/mcp-ai-wpoos-pro.php` | Edit | Add both tool classes to the CRM tools map (gated by `enable_crm_toolkit`) |
| `includes/helpers/class-wp-mcp-ai-tool-presets-helper.php` | Edit | Add both slugs to the `sales_crm` preset |
| `lib/core/src/Domain/Service/Safety/ToolCapabilityFlagCatalogue.php` | Edit | Add both slugs with `read-only` / `write` flags |
| `addons/pro/includes/admin/class-wp-mcp-ai-crm-settings-page.php` | Edit | Render the Business Profile section in the Configuration tab; save handler |
| `addons/pro/includes/tools/crm/README.md` | Edit | Ownership table + module map row |
| `addons/pro/includes/tools/crm/icp/README.md` | Edit | Ownership table + link to the profile |
| `addons/pro/tests/tools/crm/test-crm-business-profile.php` | New | Store/sanitiser/health tests |
| `addons/pro/tests/tools/crm/test-crm-business-profile-tools.php` | New | Tool contract tests |

### 2.2 Store schema

Option `wp_mcp_ai_crm_business_profiles` (autoload `no`):

```php
array(
  'default' => array(
    'slug'                    => 'default',
    'business_name'           => '',
    'description'             => '',
    'services'                => array(),
    'website_url'             => '',
    'target_industries'       => array(),
    'target_locations'        => array(),
    'target_roles'            => array(),
    'company_size_min'        => 0,
    'company_size_max'        => 0,
    'include_keywords'        => array(),
    'exclude_keywords'        => array(),
    'competitors'             => array(),
    'exclude_agencies'        => false,
    'exclude_tech_companies'  => false,
    'exclude_recruiters'      => false,
    'exclude_junior_roles'    => false,
    'require_demand_signal'   => true,
    'evidence_ttl_days'       => 14,
    'sender_name'             => '',
    'sender_email'            => '',
    'reply_to'                => '',
    'postal_address'          => '',
    'booking_url'             => '',
    'icp_profile_slug'        => '',
    'schema_version'          => 1,
    'updated_at'              => '',
    'updated_by'              => 0,
  ),
)
```

Sanitiser rules:
- Strings: `sanitize_text_field`; description/postal address: `sanitize_textarea_field`.
- Lists: `array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) $value ) ) ) )`; per-item `mb_substr( ..., 0, 80 )`; max 100 items.
- Emails: `sanitize_email` + `is_email`; invalid → keep the previous value and add a settings error.
- URLs: `esc_url_raw` + `wp_parse_url()` scheme check (`http`/`https`).
- Booleans: `(bool)`; integers: `absint`.
- `slug`: `sanitize_key`, must match `^[a-z0-9_-]{1,40}$`.
- Reject unknown keys (allowlist the schema).

### 2.3 Tool contracts

**`get_business_profile`**

| Arg | Type | Required | Default | Notes |
|---|---|---|---|---|
| `profile_slug` | string | no | `default` | Sanitised with `sanitize_key` |

Returns:

```php
array(
  'profile'          => $profile,          // sanitised schema
  'discovery_hints'  => array(            // derived, read-only
      'queries'        => array(),         // e.g. "{service} in {location}"
      'include_terms'  => array(),
      'exclude_terms'  => array(),
  ),
  'profile_health'   => array(
      'sender_domain_matches_site' => true,
      'postal_address_present'     => true,
      'booking_url_valid'          => true,
      'profile_age_days'           => 12,
      'warnings'                   => array(),
  ),
)
```

**`update_business_profile`**

| Arg | Type | Required | Notes |
|---|---|---|---|
| `profile_slug` | string | no | Defaults to `default` |
| `fields` | object | yes | Partial map of schema keys to values |

Rules:
- Unknown keys are rejected with `WP_Error( 'wp_mcp_ai_invalid_profile_field' )` listing the allowed keys.
- Invalid email/URL: the whole update is rejected (no partial write) with a field-specific error.
- On success: `updated_at = gmdate( 'c' )`, `updated_by = get_current_user_id()`, audit `changed[]` (keys only), fire `wp_mcp_ai_crm_business_profile_updated`.
- Returns `profile`, `changed[]`, `profile_health`.

### 2.4 Admin section

In `WP_MCP_AI_CRM_Settings_Page::render_configuration_tab()`, add before the Lead Scoring block:

- A heading "Business Profile" with a short description.
- Fields grouped as in 2.2 (identity, market, discovery, exclusions, policy, sender).
- A read-only "Discovery hints" preview (rendered from `profileDiscoveryQueries()`-equivalent logic).
- A `profile_health` checklist with warning styles.
- A hidden `profile_slug=default` field.
- The section posts to a dedicated `admin-post.php?action=wp_mcp_ai_crm_save_business_profile` handler with its own `check_admin_referer()` nonce and a `current_user_can( 'manage_options' )` check. Do **not** route the profile through the toolkit option's `sanitize_settings()` callback; the profile is a separate option and mixing the two makes the `register_setting` contract surprising.
- No new top-level menu; no new tab. This avoids changing `WP_MCP_AI_Toolkit_Settings_Base::render_tabs()`.

### 2.5 Tests (P0)

| Test file | Cases |
|---|---|
| `test-crm-business-profile.php` | Defaults are complete; save round-trips; unknown keys rejected; invalid email rejected; invalid URL scheme rejected; list caps enforced; `profile_health` detects sender-domain mismatch and missing postal address; `updated_at`/`updated_by` set |
| `test-crm-business-profile-tools.php` | `get_business_profile` returns the canonical envelope; unknown slug → `WP_Error`; `update_business_profile` requires `manage_options`; partial update preserves untouched fields; audit row written; hook fires once |

### 2.6 Exit criteria (P0)

```bash
php -l addons/pro/includes/tools/crm/profile/class-wp-mcp-ai-crm-business-profile.php
php -l addons/pro/includes/tools/crm/profile/class-wp-mcp-ai-tool-get-business-profile.php
php -l addons/pro/includes/tools/crm/profile/class-wp-mcp-ai-tool-update-business-profile.php
vendor/bin/phpcs --standard=phpcs.xml.dist \
  addons/pro/includes/tools/crm/profile \
  addons/pro/includes/admin/class-wp-mcp-ai-crm-settings-page.php
vendor/bin/phpunit --filter 'Test_CRM_Business_Profile' --no-coverage
bash bin/check-license-boundary.sh
```

- Both tools appear in `list_mcp_tools` when `enable_crm_toolkit` is on and disappear when it is off.
- The admin section saves and reloads without a PHP notice.
- The README ownership table is present in both READMEs.

---

## 3. P1 — Import gate

### 3.1 Files

| File | Action | Responsibility |
|---|---|---|
| `addons/pro/includes/tools/crm/profile/class-wp-mcp-ai-crm-import-gate.php` | New | `decide()`, normalisation, scoring, disposition, run report |
| `addons/pro/includes/tools/crm/profile/class-wp-mcp-ai-crm-lineage.php` | New | Lineage normalisation + meta read/write helpers |
| `addons/pro/includes/tools/crm/compliance/class-wp-mcp-ai-tool-import-crm-csv.php` | Edit | New args, per-row decision, dry-run report, lineage write |
| `addons/pro/includes/tools/crm/linkedin/class-wp-mcp-ai-tool-import-linkedin-profile.php` | Edit | Label the created lead; never skip |
| `addons/pro/includes/tools/crm/inbound/class-wp-mcp-ai-tool-import-gmail-to-crm.php` | Edit | Label the created lead; never skip |
| `addons/pro/includes/tools/crm/leads/class-wp-mcp-ai-tool-create-lead.php` | Edit | Label the created lead; never skip |
| `addons/pro/tests/tools/crm/test-crm-import-gate.php` | New | Decision matrix, thresholds, confidence |
| `addons/pro/tests/tools/crm/test-crm-import-csv-profile.php` | New | Dry-run parity, skip reasons, lineage meta |
| `addons/pro/tests/tools/crm/test-crm-lineage.php` | New | Normalisation, hash, duplicate pointer |

### 3.2 Decision contract

```php
$decision = WP_MCP_AI_CRM_Import_Gate::decide( $row, $context );

// $decision:
array(
  'disposition' => 'store',          // store|skip_non_buyer|skip_excluded|skip_duplicate|skip_suppressed|review
  'fit_status'  => 'fit',            // fit|marginal|unfit|unknown
  'fit_score'   => 78,               // 0–100
  'fit_reason'  => 'industry+location match; website present',
  'confidence'  => 'verified',       // verified|inferred|unknown
  'codes'       => array( 'industry_match', 'location_match', 'website_present' ),
)
```

`$context` carries `profile_slug`, `source`, `source_run_id`, `dry_run`, and an optional `existing_lead_id`.

### 3.3 Scoring and status (native weights)

Score only what is known. Missing dimensions add zero and reduce confidence; they never subtract.

| Dimension | Weight | Match rule |
|---|---|---|
| Industry | 30 | Normalised token/substring match against `target_industries` |
| Location | 20 | Normalised match against `target_locations` |
| Role/persona | 20 | Normalised match against `target_roles` |
| Company size | 15 | Row size within `[company_size_min, company_size_max]` when both are set |
| Website/domain | 10 | A non-empty website or resolvable company domain |
| Contactable email | 5 | `is_email()` and not a generic/role inbox |
| **Negative** | **−40** | Confirmed competitor, excluded keyword, excluded company type, excluded seniority |

Status thresholds:
- `fit`: score ≥ 70.
- `marginal`: 40–69.
- `unfit`: < 40 **and** a confirmed negative. A low score without a confirmed negative is `unknown`, not `unfit`.
- `unknown`: fewer than two dimensions evaluated, or no profile.

Confidence:
- `verified`: ≥ 3 dimensions confirmed **and** a valid contact channel.
- `inferred`: 2 dimensions confirmed.
- `unknown`: < 2 dimensions.

Generic/role inboxes: `info@`, `sales@`, `hello@`, `contact@`, `support@`, `admin@`, `office@`, `team@`, `enquiries@`, `hello@`. A generic inbox does not add the contactable-email points but does not disqualify; it lowers confidence one step.

Non-buyer signals (deterministic list, filterable): job-board domains, university/student domains, `careers@`, `jobs@`, `recruitment@`, `noreply@`, and rows whose company field is empty **and** whose email is a free-mail domain. These produce `skip_non_buyer` only when at least two signals agree; one signal produces `review`.

### 3.4 Lead meta written by the gate

| Key | Type | Notes |
|---|---|---|
| `_crm_profile_slug` | string | Profile used for the decision |
| `_crm_profile_fit_status` | string | `fit` / `marginal` / `unfit` / `unknown` |
| `_crm_profile_fit_score` | int | 0–100 |
| `_crm_profile_fit_reason` | string | ≤ 240 chars |
| `_crm_profile_fit_confidence` | string | `verified` / `inferred` / `unknown` |
| `_crm_profile_fit_at` | string | UTC ISO-8601; freshness anchor |
| `_crm_import_disposition` | string | `store` / `review` / `skip_*` |
| `_crm_source` | string | `csv` / `linkedin` / `gmail` / `manual` / connector slug |
| `_crm_source_url` | string | Canonical URL, `esc_url_raw` |
| `_crm_source_actor` | int | User ID or `0` for a connector |
| `_crm_source_run_id` | string | `sanitize_key` + timestamp, e.g. `csv-20261207T101500Z-a1b2c3` |
| `_crm_source_dataset_id` | string | Optional |
| `_crm_source_row_id` | string | Optional |
| `_crm_duplicate_of` | int | Existing lead ID when deduped |
| `_crm_raw_payload_hash` | string | `hash( 'sha256', wp_json_encode( $row ) )` |

Rules:
- Skip decisions do **not** create a lead. Their reason lives in the run report (bounded).
- `review` decisions **do** create a lead, with `lead_status = new` and `_crm_import_disposition = review`; the admin filter exposes them.
- Lineage meta is written exactly once at creation. Re-import does not overwrite it; it appends to the run report instead.

### 3.5 `import_crm_csv` changes

New arguments:

| Arg | Type | Default | Notes |
|---|---|---|---|
| `apply_profile_gate` | bool | `true` when a default profile exists, else `false` | When false, rows are stored and labelled `unknown` |
| `profile_slug` | string | `default` | Profile used |
| `source_run_id` | string | generated | Override for a caller-supplied run ID |
| `source_url` | string | `''` | Optional dataset URL (not fetched) |

Response additions:

```php
array(
  'created'   => 12,
  'skipped'   => 8,
  'would_create' => 12,          // dry run
  'decisions' => array(          // one per row, bounded to the 500-row cap
      array( 'row' => 2, 'disposition' => 'skip_excluded', 'codes' => array( 'competitor' ) ),
  ),
  'report'    => array(
      'run_id'   => 'csv-...',
      'profile'  => 'default',
      'counts'   => array( 'store' => 12, 'review' => 2, 'skip_excluded' => 4, 'skip_duplicate' => 2 ),
      'top_codes'=> array( 'industry_match' => 9, 'competitor' => 4 ),
  ),
)
```

Dry-run parity requirement: the `counts` from a dry run must equal the `counts` from the real run for the same input and profile. The test asserts this.

### 3.6 Run report storage

- `wp_mcp_ai_crm_last_import_run` — the current run summary (counts, top codes, started/finished, actor, profile, source).
- `wp_mcp_ai_crm_import_run_history` — rolling 20 summaries, each ≤ 2 KB.
- Row-level decisions are **not** stored beyond the last run (bounded to 500 rows). If an operator needs a permanent per-row audit, they export the CSV and keep it.
- The report never stores raw row values, only row numbers and codes.

### 3.7 Tests (P1)

| Test file | Cases |
|---|---|
| `test-crm-import-gate.php` | Industry/location/role/size/website/email weights; negative −40; `fit`/`marginal`/`unfit`/`unknown` thresholds; unknown ≠ unfit; confidence transitions; generic inbox lowers confidence; two non-buyer signals skip, one reviews; no profile → `unknown` + `store` |
| `test-crm-import-csv-profile.php` | Default gate on when a profile exists; dry-run counts equal real counts; `skip_excluded` creates no lead; `review` creates a lead; duplicate skips and records `_crm_duplicate_of`; lineage meta written; `apply_profile_gate=false` stores all rows with `unknown` |
| `test-crm-lineage.php` | Source normalisation; maps URL canonicalisation; hash stability; bounded arrays; no raw payload meta |

### 3.8 Exit criteria (P1)

```bash
vendor/bin/phpcs --standard=phpcs.xml.dist \
  addons/pro/includes/tools/crm/profile \
  addons/pro/includes/tools/crm/compliance/class-wp-mcp-ai-tool-import-crm-csv.php
vendor/bin/phpunit --filter 'Test_CRM_Import|Test_CRM_Lineage' --no-coverage
```

- A 500-row fixture imports with every row labelled, and the dry-run counts match.
- A competitor row is skipped, not created.
- A duplicate is skipped and the existing lead is untouched.
- No raw payload is written to post meta.

---

## 4. P2 — Gate upgrades

### 4.1 Files

| File | Action | Responsibility |
|---|---|---|
| `addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-suppression.php` | New | Three-state suppression contract + filter |
| `addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-pre-send-gate.php` | Edit | New constants, settings, checks, strict/legacy mode |
| `addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-deliverability.php` | Edit | `can_send_now()`, `record_send()`, global cap, kill switch |
| `addons/pro/includes/tools/crm/outbound/class-wp-mcp-ai-tool-send-lead-email.php` | Edit | Pre-check + record |
| `addons/pro/includes/tools/crm/outbound/class-wp-mcp-ai-tool-send-lead-sms.php` | Edit | Pre-check + record |
| `addons/pro/includes/tools/crm/outbound/class-wp-mcp-ai-tool-send-lead-whatsapp.php` | Edit | Pre-check + record |
| `addons/pro/includes/tools/crm/outbound/class-wp-mcp-ai-tool-send-lead-dm.php` | Edit | Pre-check + record |
| `addons/pro/includes/admin/class-wp-mcp-ai-crm-settings-page.php` | Edit | Gate policy section + adoption preview/button |
| `addons/pro/tests/tools/crm/test-crm-suppression.php` | New | Three-state contract |
| `addons/pro/tests/tools/crm/test-crm-pre-send-gate.php` | Extend | New codes and freshness |
| `addons/pro/tests/tools/crm/test-crm-deliverability.php` | Extend | Kill switch + enforced cap |
| `addons/pro/tests/tools/crm/test-crm-gate-settings-migration.php` | New | Legacy/strict migration |

### 4.2 Suppression status

```php
WP_MCP_AI_CRM_Suppression::status( $identifier, $channel = 'all' );
// 'clear' | 'suppressed' | 'unknown'
```

Resolution order:
1. `apply_filters( 'wp_mcp_ai_crm_suppression_status', null, $identifier, $channel )` — a non-null valid value wins.
2. DNC option (`wp_mcp_ai_crm_dnc_list`): missing → `unknown`; not an array → `unknown`; match → `suppressed`; no match → continue.
3. Consent ledger (`WP_MCP_AI_CRM_Consent`): a revoked channel → `suppressed`.
4. Otherwise `clear`.

Compatibility: `WP_MCP_AI_CRM_Engine::check_dnc()` becomes:

```php
return 'suppressed' === WP_MCP_AI_CRM_Suppression::status( $identifier, $channel );
```

The gate uses `status()` directly so it can distinguish `clear` from `unknown`.

### 4.3 New gate constants and settings

```php
const REASON_SUPPRESSION_UNKNOWN = 'suppression_unknown';
const REASON_SUPPRESSION_UNVERIFIED = 'suppression_unverified'; // lenient warning
const REASON_DECISION_MISSING = 'decision_missing';
const REASON_DECISION_STALE = 'decision_stale';
const REASON_DECISION_GATE = 'decision_gate';
const REASON_EVIDENCE_STALE = 'evidence_stale';
const REASON_OUTBOUND_DISABLED = 'outbound_disabled';
const REASON_DAILY_CAP = 'daily_cap_reached';
```

Settings added to `WP_MCP_AI_CRM_Pre_Send_Gate::defaults()`:

| Key | Strict | Legacy | Notes |
|---|---|---|---|
| `settings_profile` | `strict` | `legacy` | Selected by the migration |
| `require_demand_signal` | `true` | `false` | |
| `decision_ttl_days` | `14` | `14` | Inactive until required |
| `evidence_ttl_days` | `14` | `14` | Inactive until required |
| `suppression_mode` | `strict` | `lenient` | |
| `outbound_enabled` | `true` | `true` | |
| `global_daily_cap` | `200` | `0` | `0` = use warmup cap only |

**Authoritative vs advisory:** the gate settings above are the enforcement contract. The Business Profile's `require_demand_signal` and `evidence_ttl_days` are advisory defaults used by the adoption preview; they do not enforce anything by themselves.

Check order inside `check()` (new steps in bold):
1. Missing fields / channel / recipient.
2. Recipient match.
3. Deliverability (existing `require_verified` path).
4. **Suppression status** (replaces the boolean DNC block).
5. Subject/body/length/merge/banned/link/html/pixel/postal (existing).
6. **Demand signal + decision freshness** (when required).
7. **Evidence freshness** (when required).

Reason ordering matters: suppression and decision checks run **before** content checks so a blocked lead is blocked for the right reason, not for a missing merge tag.

### 4.4 Freshness anchors

| Anchor | Written by | Used for |
|---|---|---|
| `_crm_profile_fit_at` | Import gate (P1) | Import decision freshness |
| `_crm_last_qualified_at` | `explain_prospect_fit` | Qualification decision freshness |
| Newest confirmed signal `observed_at` | `collect_prospect_signals` | Demand-signal freshness |
| `_crm_personalization_evidence` timestamp | Existing evidence meta | Evidence freshness |

The gate uses the **newest** available anchor. If none exists and a requirement is on, it returns `decision_missing`.

### 4.5 Deliverability kill switch and enforced cap

Add to `WP_MCP_AI_CRM_Deliverability`:

```php
public static function can_send_now( $mailbox = '' ) {
    $settings = self::get_settings();
    if ( empty( $settings['outbound_enabled'] ) ) {
        return new WP_Error( 'wp_mcp_ai_outbound_disabled', 'Outbound is disabled.' );
    }
    $cap = self::daily_cap_for_mailbox( $mailbox );
    $global = absint( $settings['global_daily_cap'] ?? 0 );
    if ( $global > 0 && self::sent_today_global() >= $global ) {
        return new WP_Error( 'wp_mcp_ai_daily_cap_reached', 'Global daily cap reached.' );
    }
    if ( $cap > 0 && self::sent_today( $mailbox ) >= $cap ) {
        return new WP_Error( 'wp_mcp_ai_daily_cap_reached', 'Mailbox daily cap reached.' );
    }
    return true;
}

public static function record_send( $mailbox = '', $message_id = '' ) {
    // Idempotent per message ID; increments the mailbox and global counters.
}
```

- `sent_today_global()` reads a global counter key (`wp_mcp_ai_crm_send_counter_global_<Ymd>`), created in the same commit.
- `record_send()` is called only after the channel reports success; a failed send does not consume cap.
- The counter uses UTC (`gmdate( 'Ymd' )`), matching the existing per-mailbox key.

### 4.6 Send tool integration

In each of the four send tools, in this order:

1. `$gate = WP_MCP_AI_CRM_Pre_Send_Gate::check( $payload );` — unchanged position.
2. If the gate returns `WP_Error`, return it.
3. `$can = WP_MCP_AI_CRM_Deliverability::can_send_now( $mailbox );` — return the `WP_Error` if not `true`.
4. Perform the channel send.
5. On success, `WP_MCP_AI_CRM_Deliverability::record_send( $mailbox, $message_id );`.
6. Store `_crm_last_gate_result` (P3) with `allowed=true`.

Do **not** move the gate after the cap check: a suppressed recipient should be reported as suppressed, not as "cap reached". The cap is a throughput control, not an admissibility control.

### 4.7 Settings migration

New option `wp_mcp_ai_crm_gate_settings_version` (int).

| State | Action |
|---|---|
| No gate option, no version | Save strict defaults; version `2` |
| Gate option exists, no version | Set `settings_profile = legacy`; version `1`; do not rewrite existing keys |
| Version `1` + adoption confirmed | Backup to `wp_mcp_ai_crm_gate_settings_backup`; apply strict defaults for the **new keys only**; set `strict`; version `2` |
| Version `2` | No-op |

Adoption UI:
- A "Gate policy" section in the CRM Configuration tab.
- Shows the current profile and a diff table (`key`, `current`, `strict`).
- A `preview=1` link renders the diff; a confirm button submits a nonce-protected action.
- The adoption action never overwrites a key the operator has explicitly customised; it only fills keys that still equal the legacy default or are absent. Customised keys are listed as "kept".
- After adoption, a notice says which keys changed and where the backup lives.

Filter: `wp_mcp_ai_crm_gate_default_profile` (`legacy` | `strict`) for hosts that want to choose programmatically.

### 4.8 Tests (P2)

| Test file | Cases |
|---|---|
| `test-crm-suppression.php` | Missing option → `unknown`; corrupt option → `unknown`; DNC match → `suppressed`; consent revoke → `suppressed`; filter override → wins; clean → `clear` |
| `test-crm-pre-send-gate.php` | Strict unknown blocks with `suppression_unknown`; lenient unknown passes with `suppression_unverified`; missing decision → `decision_missing`; 15-day-old decision → `decision_stale`; 13-day-old → passes; evidence older than TTL → `evidence_stale`; decision `hold`/`reject` → `decision_gate`; legacy mode keeps old behaviour |
| `test-crm-deliverability.php` | `outbound_enabled=false` → `outbound_disabled`; warmup cap 0 → `daily_cap_reached`; global cap reached → `daily_cap_reached`; `record_send` increments once per message ID; failed send does not increment |
| `test-crm-gate-settings-migration.php` | New install → strict/v2; existing option → legacy/v1; adoption → strict/v2 + backup; customised keys preserved; version 2 no-op |

### 4.9 Exit criteria (P2)

```bash
vendor/bin/phpcs --standard=phpcs.xml.dist \
  addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-suppression.php \
  addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-pre-send-gate.php \
  addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-deliverability.php \
  addons/pro/includes/tools/crm/outbound
vendor/bin/phpunit --filter 'Test_CRM_Suppression|Test_CRM_Pre_Send_Gate|Test_CRM_Deliverability|Test_CRM_Gate_Settings_Migration' --no-coverage
```

- A fresh install blocks an unknown-suppression send; a legacy site does not.
- A 15-day-old decision is blocked only when `require_demand_signal` is on.
- The kill switch blocks all four channels.
- The cap counter increments only on a successful send.

---

## 5. P3 — Observability, export and skill

### 5.1 Files

| File | Action | Responsibility |
|---|---|---|
| `addons/pro/includes/tools/crm/outbound/class-wp-mcp-ai-tool-send-lead-{email,sms,whatsapp,dm}.php` | Edit | Store `_crm_last_gate_result` after each attempt |
| `addons/pro/includes/class-wp-mcp-ai-lead-cpt.php` | Edit | `Profile fit` + `Last gate` columns; fit-status filter |
| `addons/pro/includes/tools/crm/leads/class-wp-mcp-ai-tool-export-outreach-csv.php` | Edit | New columns |
| `addons/pro/includes/tools/crm/collectors/class-wp-mcp-ai-tool-collect-prospect-signals.php` | Edit | `mode`/`provider`/`model`/`prompt_version`/`run_id` |
| `addons/pro/includes/tools/crm/leads/class-wp-mcp-ai-tool-explain-prospect-fit.php` | Edit | Same metadata + `_crm_last_qualified_at` |
| `addons/pro/includes/tools/crm/class-wp-mcp-ai-crm-audit.php` | Edit | Optional `context[]` on `record()` |
| `addons/pro/includes/admin/class-wp-mcp-ai-crm-command-center-page.php` | Edit | Read-only "Import runs" panel |
| `addons/pro/includes/tools/crm/README.md` | Edit | Document the new columns, meta and panel |
| `.agents/skills/design-crm/SKILL.md` | Edit | Business profile + import gate section (body only) |
| `addons/pro/tests/tools/crm/test-crm-export-profile-columns.php` | New | Export shape |
| `addons/pro/tests/tools/crm/test-crm-run-metadata.php` | New | Audit/run metadata |

### 5.2 `_crm_last_gate_result`

```php
array(
  'at'      => '2026-12-07T10:15:00Z',
  'kind'    => 'sequence',          // one_off|sequence|marketing
  'channel' => 'email',
  'allowed' => false,
  'codes'   => array( 'decision_stale' ),
)
```

- Bounded to the last 5 attempts (`array_slice`).
- Written by the send tools after `check()` returns (allowed or blocked).
- Rendered in the lead list and exported as a comma-joined `last_gate_codes`.

### 5.3 Export columns

Add after the existing columns:

`profile_fit_status`, `profile_fit_score`, `profile_fit_confidence`, `profile_fit_reason`, `import_disposition`, `source`, `source_url`, `source_run_id`, `last_gate_codes`, `last_gate_at`.

Rules:
- CSV injection guard: prefix any cell starting with `=`, `+`, `-`, `@` with `'`, as the existing exporter does.
- No raw payload column.
- The export remains gated by `export_crm_data`.

### 5.4 Run metadata

- `collect_prospect_signals`: add `mode` (`heuristic` | `model`), `provider`, `model`, `prompt_version`, `run_id`. When the tool runs without a model, `mode=heuristic` and `provider`/`model` are empty strings.
- `explain_prospect_fit`: same fields; also write `_crm_last_qualified_at` so P2 freshness has an anchor.
- `WP_MCP_AI_CRM_Audit::record( $action, $args, $context = array() )`: the new optional third argument merges into the audit row. Allowed keys: `mode`, `provider`, `model`, `prompt_version`, `run_id`. Unknown keys are dropped.
- `prompt_version` resolution: `WP_MCP_AI_Prompt_Versions::current( $prompt_slug )` when a prompt is registered; otherwise the tool constant (`signal-eval-v1`, `fit-explain-v1`).

### 5.5 Admin "Import runs" panel

On `WP_MCP_AI_CRM_Command_Center_Page`, a read-only card:
- Last 20 runs: time, actor, profile, source, counts by disposition, top 3 codes.
- A "View last run" link that renders the bounded row-level decisions.
- No actions; no raw row content.

### 5.6 Skill and README updates

`.agents/skills/design-crm/SKILL.md` — add a section after "Lead dedup, companies, signals":

- Business Profile store + option key.
- The two tools and their capability requirements.
- The import gate disposition/status/confidence codes.
- The new gate reason codes.
- The strict/legacy migration rule.
- The precedence rule (import triage → ICP deep score → gate → send).

**Do not change the frontmatter.** The skills description budget was 45,976 / 46,000 bytes (24 bytes headroom) at the time of writing; body text is not counted against that budget, but any frontmatter edit needs a compensating trim.

### 5.7 Tests (P3)

| Test file | Cases |
|---|---|
| `test-crm-export-profile-columns.php` | Header order; values match meta; missing meta → empty cells; CSV injection guard; no raw payload |
| `test-crm-run-metadata.php` | `collect_prospect_signals` returns metadata; `explain_prospect_fit` writes `_crm_last_qualified_at`; audit context accepts only allowed keys; prompt version falls back to the tool constant |

### 5.8 Exit criteria (P3)

```bash
vendor/bin/phpcs --standard=phpcs.xml.dist \
  addons/pro/includes/tools/crm/leads \
  addons/pro/includes/tools/crm/collectors \
  addons/pro/includes/tools/crm/outbound \
  addons/pro/includes/class-wp-mcp-ai-lead-cpt.php
vendor/bin/phpunit --filter 'Test_CRM_Export_Profile|Test_CRM_Run_Metadata' --no-coverage
```

- The export contains the ten new columns in the documented order.
- A blocked send leaves a `_crm_last_gate_result` with the right codes.
- Audit rows carry `mode`/`provider`/`model`/`prompt_version`/`run_id` when supplied.
- The skill section is present; `npm run validate:skills` still passes (body-only change should not move the byte count).

---

## 6. Validation matrix

| Gate | Command | Applies to |
|---|---|---|
| PHP syntax | `php -l <changed-file>` for each changed PHP file | All slices |
| PHPCS | `vendor/bin/phpcs --standard=phpcs.xml.dist addons/pro/includes/tools/crm addons/pro/includes/admin/class-wp-mcp-ai-crm-settings-page.php addons/pro/includes/class-wp-mcp-ai-lead-cpt.php` | All slices |
| PHP compatibility | `vendor/bin/phpcs --standard=PHPCompatibilityWP --runtime-set testVersion 8.1-8.4 --extensions=php addons/pro/includes/tools/crm/profile` | All new files |
| PHPUnit (targeted) | `vendor/bin/phpunit --filter '<suite-filter>' --no-coverage` | Per slice |
| Licence boundary | `bash bin/check-license-boundary.sh` | Every slice with new Pro files |
| Tool readiness | `php bin/audit-tool-readiness.php --json` | P0 (new slugs) |
| Folder READMEs | `composer run docs:check-folder-readmes` | P0 (new folder) |
| Skills budget | `cd examples/nvoos-service-exchange && npm run validate:skills` | P3 (body-only, must stay ≤ 46,000 B) |
| Full CRM suite (pre-PR) | `vendor/bin/phpunit --filter 'Test_CRM' --no-coverage` | Final PR |

If Docker is the only way to run the WordPress test suite in this environment, use the repo's existing Docker test runner; record the exact command in the PR body. Do not claim a suite passed without running it.

---

## 7. Rollout and rollback

| Slice | Rollout | Rollback |
|---|---|---|
| **P0** | Additive tools and admin section; no existing path reads the profile yet | Remove the tool map entries and the three files; the option remains inert |
| **P1** | Gate applies only when a default profile exists; `apply_profile_gate` can be set `false`; dry-run remains the default | Set `apply_profile_gate=false` globally via filter; meta stays but is ignored |
| **P2** | Existing sites `legacy`; new installs `strict`; adoption is explicit | Set `settings_profile=legacy` (and keep version `2`), or set `suppression_mode=lenient`; kill switch is available for emergencies |
| **P3** | Additive columns and read-only panel | Remove the columns/panel; the meta remains harmless |

**Emergency stop:** `outbound_enabled=false` in the gate settings blocks all four CRM send channels immediately. `manage_sending_warmup` with `action=pause` remains a per-mailbox alternative.

---

## 8. Open decisions

| # | Question | Recommendation | Why |
|---|---|---|---|
| Q1 | Should `require_demand_signal` and `suppression_mode=strict` apply to **new installs only**, or be opt-in for everyone? | New installs only; existing sites opt in | Flipping either on an existing site can stop an active campaign on upgrade. A previewable adoption action is safer. |
| Q2 | Should `global_daily_cap` default to `200` or `0` for new installs? | `200` for new installs, `0` for existing | 200 is a conservative cold-email ceiling for a single operator; existing sites keep their warmup-derived cap. |
| Q3 | Should skipped import rows be stored for review? | No; keep them in the run report only | A skipped row is not a lead. Storing it would create a second, parallel lead table and duplicate PII. Dry-run is the review mechanism. |
| Q4 | Should the Business Profile get its own admin tab? | No; a section in the Configuration tab | The field count is moderate, and this avoids changing the shared `WP_MCP_AI_Toolkit_Settings_Base::render_tabs()` contract. |
| Q5 | Should multi-brand profiles be exposed in the UI now? | Data model yes; UI starts with one `default` profile | The schema supports multiple slugs; the UI can add a selector later without a migration. |
| Q6 | Should the import gate call the ICP scorer automatically when a profile is linked? | Yes, but only as an optional enrichment in a later slice | The coarse gate must stay deterministic and fast; the ICP scorer adds value but also cost/complexity. Keep P1 deterministic. |

---

## 9. Definition of done

- [ ] All P0–P3 acceptance criteria in the proposal are satisfied.
- [ ] Every new Pro file has the Proprietary header and SPDX line.
- [ ] Both new slugs are in the Pro tools map, the `sales_crm` preset and the capability-flag catalogue.
- [ ] The CRM and ICP READMEs contain the ownership table and precedence rule.
- [ ] `design-crm/SKILL.md` documents the profile, tools, meta keys, reason codes and migration.
- [ ] No existing tool slug, option key, meta key or hook is removed.
- [ ] Existing-site behaviour is unchanged until strict defaults are adopted.
- [ ] No AGPL code, prompts, docs or assets are present.
- [ ] PHP lint, PHPCS, targeted PHPUnit, licence boundary and tool-readiness checks pass locally.
- [ ] The PR body records the commands run and any suites that could not be run.
- [ ] The PR is opened against `alpha-working` only when the branch is final.
