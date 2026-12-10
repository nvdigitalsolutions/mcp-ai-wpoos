# CRM Attribution

> First-touch and last-touch attribution for WordPress (Proposal 194, P0-D).

## Purpose

Stores where a contact came from, once on first contact and again on the most
recent tracked visit. The shared normaliser and merger live in `lib/core`; this
folder owns the WordPress capture path and the read tool.

## Public surface

| Symbol | File | Used by |
|---|---|---|
| `WP_MCP_AI_CRM_Attribution` | `class-wp-mcp-ai-crm-attribution.php` | web-form listener, tracked links |
| `WP_MCP_AI_Tool_Get_Crm_Attribution` | `class-wp-mcp-ai-tool-get-crm-attribution.php` | tool registry |

## Storage

| Meta key | Contents |
|---|---|
| `_crm_attribution_first` | Immutable first touch |
| `_crm_attribution_last` | Most recent touch |

Fields: `landing_url`, `referrer`, `utm_source`, `utm_medium`, `utm_campaign`,
`utm_content`, `utm_term`, `gclid`, `fbclid`, `msclkid`, `dclid`, `fbc`, `fbp`,
`campaign_id`, `source`, `medium`.

## Rules

- Only `http`/`https` URLs are stored; fragments and credentials are stripped.
- A touch with no evidence (no UTM, click id, referrer or landing URL) is not
  stored.
- The first touch is immutable; the last touch is replaced only by a newer one.
- Raw IP and user agent are not stored by default.
- Every capture writes an audit row and fires `wp_mcp_ai_crm_attribution_captured`.

## Tests

`addons/pro/tests/tools/crm/test-crm-attribution.php` covers capture, the
first-touch immutability rule, last-touch replacement and the read tool.

## Also load

- [`../README.md`](../README.md) — CRM toolkit module map
- [`../../../docs/project/proposals/194-crm-communications-intelligence-proposal.md`](../../../../../docs/project/proposals/194-crm-communications-intelligence-proposal.md)
