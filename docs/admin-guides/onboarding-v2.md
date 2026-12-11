# Seamless Onboarding (v2) — Admin Guide

**Status:** implemented; v2 is the default onboarding
**Since:** 1.2.34
**Proposal:** `docs/project/proposals/197-seamless-onboarding-cloud-blueprints-proposal.md`

## V2 is the default

The six-step flow is the default onboarding. To use the legacy four-step
wizard, enable v1 with either:

```php
define( 'WP_MCP_AI_ONBOARDING_V1', true );
```

or a filter in a small site plugin:

```php
add_filter( 'wp_mcp_ai_onboarding_v1_enabled', '__return_true' );
```

`WP_MCP_AI_ONBOARDING_V2` set to false also falls back to v1. The v1 flag is the
rollout kill switch; it does not delete any v2 data.

## What the user sees

1. **Brief** — the site URL is pre-filled. The user optionally picks up to two
   goals and writes one sentence. No provider is contacted.
2. **Setup** — the Site Profiler recommends one of five Setup Blueprints and
   shows the reasons. The full assistant preset gallery is available under
   “Customize assistants”. No preset is removed or renamed.
3. **Connect** — choose NV oOS Cloud (Pro or Complete) or a provider key. Cloud
   uses a device code with a paste-key fallback; BYOK validates chat, tool
   calling, and embeddings before continuing.
4. **Review** — the blueprint's plugin-wide defaults are summarized. The user
   sees the estimated monthly range, sets a cap, and accepts the variable cost.
5. **Verify** — eight pillars are checked, set, verified, and configured:
   connection, models, assistants, memory/knowledge, tools, security, cost, and
   first value. Critical failures block launch unless the user explicitly
   overrides.
6. **Launch** — the first-win prompt is shown. “Mark first win complete” records
   activation and closes onboarding.

## The five blueprints

| Blueprint | Existing presets it uses |
|---|---|
| Content and SEO Engine | `content_creator`, `seo_research` (optional `media_creative`) |
| Storefront Growth | `ecommerce`, `customer_support` (optional `media_creative`) |
| Knowledge and Research Hub | `seo_research`, `general` (optional `knowledge_graph`) |
| Site Guardian | `site_admin`, `developer` |
| Media and Creative Studio | `media_creative` (optional `content_creator`) |

Each blueprint records its security profile (`read_only`, `draft_first_writes`, or
`standard`) on the seeded assistants and in the knowledge pack. Runtime
enforcement continues to use the existing chat profile and
destructive-operations gate; onboarding does not silently change global user
permissions.

## OKF knowledge pack

Applying a blueprint creates a `site-onboarding` OKF bundle (multisite:
`site-onboarding-<blog_id>`). It contains the site profile, blueprint overview,
assistant roster, first-win guide, tool guide, cost and security policies, model
and integration references, troubleshooting, and a build note.

The seeded assistants receive the OKF read tools and a short “SITE KNOWLEDGE”
prompt addendum. The pack contains no API keys, cloud tokens, emails, or prompt
transcripts. Rebuilding preserves concepts the user edited.

## Cost consent and caps

- The estimate is a range (low, typical, high) based on the blueprint's usage
  profile and the selected provider or cloud plan.
- The consent checkbox is never pre-checked.
- The consent record stores the mode, provider, blueprint, estimates, cap,
  catalog version, user, and timestamp.
- The monthly cap is converted into an hourly assistant budget and enforced by
  the existing cost tracker.
- Usage alerts are sent at 50%, 80%, and 100% of the cap through a daily cron.

## Rollback

“Start over” on steps 5–6:

- Trashes only assistants whose IDs were recorded by this blueprint and whose
  slug starts with `onboarding-`.
- Restores the settings and preset snapshot.
- Deletes onboarding state, consent, cap, verification, and blueprint
  selections.
- Keeps the OKF knowledge pack and site content.

## Setup Health

The dashboard widget shows healthy checks, the next issue, and links to
re-check or open setup. The verifier also runs a drift check when keys, models,
integrations, assistants, or the plugin version change.

## Troubleshooting

| Symptom | What to check |
|---|---|
| “Connect a provider first” | Finish step 3; the mode must be saved before review. |
| Cloud device code expires | Start the cloud connection again; codes are short-lived. |
| Cloud key cannot connect | Confirm the key is active and the cloud API host is reachable. |
| Tool calling is a warning | Choose a model that supports tools, or accept the warning and verify in a real chat. |
| Embeddings warning | Add an embedding model and provider key, or use a cloud connection. |
| OKF pack failed | Check that `wp-content/uploads` (or the OKF knowledge root) is writable, then rebuild. |
| Security check fails | Review Security Posture quick wins and confirm destructive-operation gating is on. |
| Cost check warns | Ensure every seeded assistant has an hourly budget and the alert cron is scheduled. |

## Developer hooks

| Hook | Purpose |
|---|---|
| `wp_mcp_ai_onboarding_v1_enabled` | Enable the legacy four-step wizard (kill switch). |
| `wp_mcp_ai_onboarding_v2_enabled` | Explicitly disable or re-enable v2. |
| `wp_mcp_ai_onboarding_blueprints` | Add or modify blueprints. |
| `wp_mcp_ai_onboarding_pricing_catalog` | Replace estimated rates with live rates. |
| `wp_mcp_ai_onboarding_probe_result` | Override or mock a provider probe. |
| `wp_mcp_ai_onboarding_okf_bundle_name` | Change the knowledge bundle name. |
| `wp_mcp_ai_onboarding_okf_concepts` | Add or modify generated concepts. |
| `wp_mcp_ai_onboarding_cloud_api_base` | Point at a cloud sandbox. |
| `wp_mcp_ai_onboarding_cloud_client_id` | Change the OAuth client id. |
| `wp_mcp_ai_onboarding_presets` | Existing preset gallery filter. |
| `wp_mcp_ai_onboarding_presets_seeded` | Fires after assistants are seeded. |
