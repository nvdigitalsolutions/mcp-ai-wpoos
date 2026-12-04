# JetFormBuilder Integration

## Purpose

Connect JetFormBuilder submissions to NV oOS Pro services: the `nvoos_sync`
action forwards a submission to the sync engine, and the `nvoos_reservation`
action creates an F&B/booking reservation through the reservation service.

## Tier

| | |
|---|---|
| **Distribution** | Pro |
| **PHP target** | 8.1+ |
| **Loaded by** | `addons/pro/includes/class-wp-mcp-ai-pro-module-registry.php` (`jetformbuilder_integration` module) |
| **Optional dependencies** | JetFormBuilder (the module registers only when its action base is available; the action class is required lazily from `jet-form-builder/actions/register`) |

## Public Surface

| Symbol | File | Used by |
|---|---|---|
| `WP_MCP_AI_JFB_Integration` | `jetformbuilder/class-wp-mcp-ai-jfb-integration.php` | Pro module registry |
| `WP_MCP_AI_JFB_Sync_Engine` | `jetformbuilder/class-wp-mcp-ai-jfb-sync-engine.php` | `WP_MCP_AI_JFB_Action_Nvoos_Sync` |
| `WP_MCP_AI_JFB_Action_Nvoos_Sync` | `jetformbuilder/class-wp-mcp-ai-jfb-action-nvoos-sync.php` | JetFormBuilder action registry |
| `WP_MCP_AI_JFB_Action_Nvoos_Reservation` | `jetformbuilder/class-wp-mcp-ai-jfb-action-reservation.php` | JetFormBuilder action registry |
| `WP_MCP_AI_JFB_Action_Helpers` (trait) | `jetformbuilder/trait-wp-mcp-ai-jfb-action-helpers.php` | both actions |

## Inputs / Outputs / Neighbors

- **Reads from:** the JetFormBuilder request array (`$_POST` through JFB), form
  settings, and the configured sync sinks.
- **Writes to:** the reservation service tables (through
  `addons/pro/includes/tools/calendar-booking/`), the sync sinks, and the
  action-editor assets.
- **Upstream callers:** the Pro module registry.
- **Downstream collaborators:** the calendar-booking reservation service and
  the sync engine sinks.
- **Events fired:** `wp_mcp_ai_jfb_submission` (`WP_MCP_AI_JFB_Sync_Engine::HOOK`);
  `wp_mcp_ai_jfb_sync_payload` (`WP_MCP_AI_JFB_Sync_Engine::PAYLOAD_FILTER`).
- **Events listened to:** `jet-form-builder/actions/register`,
  `jet-form-builder/editor-assets/before`.

## Conventions

- Actions extend JetFormBuilder's `Base` action; nothing here may fatal when
  JetFormBuilder is inactive.
- The action class loads lazily from the register callback, so plugin
  activation order cannot disable it before JFB's autoloader is ready.
- Input sanitisation and output escaping follow the canonical rules
  (`.context/security-checklist.md`); the reservation action reuses the
  reservation service rather than writing tables directly.

## Tests

```bash
vendor/bin/phpunit addons/pro/tests/integrations/
```

Current slices: `test-jfb-sync-engine.php` and
`test-jfb-reservation-action.php`.

## Also Load

- [`.context/conventions.md`](../../../.context/conventions.md) — naming, style, PHP compat
- [`.context/security-checklist.md`](../../../.context/security-checklist.md) — security
- [`.context/tool-registry.md`](../../../.context/tool-registry.md) — tool/action registration patterns

## See Also

- Parent: [`addons/pro/includes/`](../)
- Siblings: [`adapters/`](../adapters/), [`tools/calendar-booking/`](../tools/calendar-booking/)
- Proposals: 183 (appointments + F&B reservations), 184 (Crocoblock suite)
