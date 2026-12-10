# CRM Campaigns and Segments

> Saved rules, one-off campaigns and their performance.

## Purpose

This folder holds the WordPress half of Proposal 194 P0-C. The rule engine,
the campaign state machine, the audience snapshot, the batch planner and the
three tool implementations live in `lib/core`; this folder supplies the
WordPress stores and the capability-checked wrappers, so a campaign and a
sequence never grow two send paths.

| Class | File | Used by |
| --- | --- | --- |
| `WP_MCP_AI_CRM_Segment_Store` | `class-wp-mcp-ai-crm-segment-store.php` | segment tool |
| `WP_MCP_AI_CRM_Campaign_Store` | `class-wp-mcp-ai-crm-campaign-store.php` | campaign tools, runner |
| `WP_MCP_AI_CRM_Campaign_Runner` | `class-wp-mcp-ai-crm-campaign-runner.php` | schedule job / manual run |
| `WP_MCP_AI_Tool_Manage_Crm_Segment` | `class-wp-mcp-ai-tool-manage-crm-segment.php` | tool registry |
| `WP_MCP_AI_Tool_Manage_Crm_Campaign` | `class-wp-mcp-ai-tool-manage-crm-campaign.php` | tool registry |
| `WP_MCP_AI_Tool_Get_Crm_Campaign_Performance` | `class-wp-mcp-ai-tool-get-crm-campaign-performance.php` | tool registry |

## Loading

`crm/init.php` requires this folder only when
`Nvoos\Core\Domain\Contract\SegmentStoreInterface` and `CampaignStoreInterface`
exist. A build without `lib/core` therefore loads no class whose `implements`
clause would fatal, and the three tools report themselves unavailable.

## Segments

- Stored in the option `wp_mcp_ai_crm_segments` (`version` + `segments`), with
  `autoload = no`.
- A saved rule must contain at least one condition; an empty `all` rule would
  match every lead and is refused at save time.
- Evaluation is a **bounded scan**: one query for leads, one for their deals,
  one for their last activity. The preview reports `scanned` and `truncated` so
  a partial count is never presented as the total.
- The contact row maps `lifecycle_stage`, `lead_status`, `pipeline_stage`
  (deal stage, then lead meta), `tags`, `lead_score`, `fit_score`,
  `intent_score`, `engagement_score`, the three consent flags, `source`,
  `timezone`, `last_activity_days`, `created_days` and `profile_fit_status`.
  `wp_mcp_ai_crm_segment_contact_row` adds a field family without forking the
  store; `wp_mcp_ai_crm_segment_tags` is the tag seam.

## Campaigns

- Stored as the hidden post type `mcp_ai_crm_campaign`; the post slug is the
  campaign id and the title is its name. Lifecycle, channels, content,
  snapshot, audience, counters and the capped result log live in `_crm_campaign_*`
  meta.
- Every transition is checked by `CampaignStateMachine`; `completed` and
  `cancelled` are terminal. Deleting trashes the post.
- `storeSnapshot()` freezes the audience defined by
  `AudienceSnapshot`; delivery must re-check consent, DND, suppression and the
  send window per recipient at send time, because the snapshot is a plan, not
  a permission.

## Runner

`WP_MCP_AI_CRM_Campaign_Runner::run( $id )`:

1. Moves a `scheduled` campaign to `running` (any other non-running state is
   refused).
2. Uses the frozen audience, or freezes one from the campaign segment
   (`matching_ids` + `snapshotSegment` + `storeSnapshot`).
3. Asks `CampaignPlanner` for recipient×channel units, with consent, DND,
   suppression, the send window and deliverability checked per unit.
4. Dispatches through `send_lead_email`, `send_lead_sms` and
   `send_lead_whatsapp` with `campaign_id`, so the pre-send gate records
   `kind = marketing` and every existing block applies unchanged.
5. Records each outcome, then completes the campaign, or pauses it when the
   plan deferred units for a later run.

The `wp_mcp_ai_crm_campaign_dispatch` filter can short-circuit one dispatch
(tests and host overrides); it is not a second transport.
