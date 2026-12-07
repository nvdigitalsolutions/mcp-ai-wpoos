# Business Profile Module

> One validated business context for the CRM toolkit: identity, target market,
> discovery hints, exclusion policy and sender identity.
> **Status:** P0 — business profile store and tools.

## Why this module exists

The ICP module (`../icp/`) owns **scoring** profiles: fit/intent weights,
decay and thresholds. Those profiles are plural and segment-specific.

This module owns the **business** profile: the singular facts the import gate
and the pre-send gate need before any score exists — who is sending, from
which address, offering what, to whom, and which companies/roles are excluded.
It is deliberately separate so the gate still works when no ICP profile has
been configured.

## Public surface

| Symbol | File | Used by |
|---|---|---|
| `WP_MCP_AI_CRM_Business_Profile` | `class-wp-mcp-ai-crm-business-profile.php` | Import gate, pre-send gate, admin settings |
| `WP_MCP_AI_Tool_Get_Business_Profile` | `class-wp-mcp-ai-tool-get-business-profile.php` | Tool registry (`get_business_profile`) |
| `WP_MCP_AI_Tool_Update_Business_Profile` | `class-wp-mcp-ai-tool-update-business-profile.php` | Tool registry (`update_business_profile`) |

## Storage

Option `wp_mcp_ai_crm_business_profiles` (autoload `no`), keyed by profile slug.
The `default` slug is the site default. Each profile carries
`schema_version`, `updated_at` and `updated_by`.

No CPT and no custom table. The option is bounded: 24 fields, list fields are
capped at 100 items × 80 characters, and no raw prospect payload is stored.

## Owns / must not own

| Layer | Owns | Must not own |
|---|---|---|
| Business Profile | Business identity, sender identity, discovery hints, exclusion policy | Scores, consent, sends |
| ICP module | Fit/intent scores, weights, decay | Sender identity, gate decisions |
| Import gate | Import disposition, coarse fit label, lineage | Sending, consent, deep scoring |
| Pre-send gate | Admissibility verdict + reason codes | Profile editing, scores, delivery |
| Send tools | Channel delivery + counters | Policy, evidence, suppression |
| Audit | Append-only record of what happened | Business rules |

**Precedence:** the import gate produces a coarse `profile_fit_*` label; the
ICP scorer produces the deep two-axis `fit_score` / `intent_score`; the
pre-send gate consumes both. The gate settings are authoritative for
enforcement; the profile's `require_demand_signal` and `evidence_ttl_days` are
advisory defaults.

## Inputs / outputs / neighbours

- **Inputs:** business identity, services, target industries/locations/roles,
  include/exclude keywords, competitors, exclusion flags, sender identity,
  postal address, booking URL.
- **Outputs:** the sanitised profile, derived discovery hints, and a
  `profile_health` block (sender-domain match, postal address, booking URL,
  profile age, completeness, warnings).
- **Neighbours:** `../icp/` (scoring), `../leads/` (lead records),
  `../class-wp-mcp-ai-crm-pre-send-gate.php` (admissibility).

## Conventions

- No user-supplied regular expressions; keyword matching is token/substring.
- URLs are validated with `esc_url_raw` and an `http`/`https` scheme allowlist.
- Emails are validated with `sanitize_email` + `is_email`.
- Reads require `edit_posts`; writes require `manage_options`.
- Profile changes are audited by changed key only, never by full value.

## Tests

- `addons/pro/tests/tools/crm/test-crm-business-profile.php`
- `addons/pro/tests/tools/crm/test-crm-business-profile-tools.php`

## Also load

- [`../icp/README.md`](../icp/README.md) — the scoring contract this module
  complements, not replaces.
- [`../README.md`](../README.md) — parent CRM toolkit index.
- [`.context/conventions.md`](../../../../../.context/conventions.md)
- [`.context/tool-registry.md`](../../../../../.context/tool-registry.md)
