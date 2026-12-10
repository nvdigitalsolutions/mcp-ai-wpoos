# CRM Timeline

> WordPress sources and the read tool for the unified contact timeline
> (Proposal 194, P0-A).

## Purpose

Projects the WordPress CRM stores onto the shared `TimelineEntry` shape and
serves `get_contact_timeline`. The merge, dedupe, ordering and cursor live in
`lib/core` (`Nvoos\Core\Application\Crm\ContactTimeline`); this folder supplies
the host-specific sources.

## Public surface

| Symbol | File | Used by |
|---|---|---|
| `WP_MCP_AI_Tool_Get_Contact_Timeline` | `class-wp-mcp-ai-tool-get-contact-timeline.php` | tool registry |
| `WP_MCP_AI_CRM_Timeline_Activity_Source` | `class-wp-mcp-ai-crm-timeline-sources.php` | the tool |
| `WP_MCP_AI_CRM_Timeline_Message_Source` | `class-wp-mcp-ai-crm-timeline-sources.php` | the tool |
| `WP_MCP_AI_CRM_Timeline_Stage_Source` | `class-wp-mcp-ai-crm-timeline-sources.php` | the tool |

## Sources

| Source | Store | Notes |
|---|---|---|
| Activity | `mcp_ai_crm_activity` | Reads both `_activity_contact_id` and the writer-stamped `related_id` + `related_type` vocabulary |
| Message | `mcp_crm_message` | Uses `WP_MCP_AI_CRM_Message_Log::query()`; inbound only, because the log stores inbound messages |
| Stage | `mcp_ai_deal` + `stage_history` | One entry per transition; links on `lead_id` or `_lead_id` |

## Dependency

The shared engine must be present (`lib/core`). `is_available()` checks for
`Nvoos\Core\Application\Crm\ContactTimeline`; a base+Pro install without `lib/`
does not load the sources and does not advertise the tool.

## Tests

`addons/pro/tests/tools/crm/test-crm-timeline.php` covers the three sources,
the type/channel filters, the cursor and the read capability.

## Also load

- [`../README.md`](../README.md) — CRM toolkit module map
- [`../../../docs/project/proposals/194-crm-communications-intelligence-proposal.md`](../../../../../docs/project/proposals/194-crm-communications-intelligence-proposal.md)
- [`.context/security-checklist.md`](../../../../../.context/security-checklist.md)
