# Audit chain (`includes/audit`)

## Purpose

The WordPress host for the Proposal 177 audit plane. It signs every policy
decision into a per-tenant HMAC chain, keeps the bounded local ring an operator
surface reads, ships events to an external sink, marks expired events archived,
and exports a verifiable bundle.

## Tier

| | |
| --- | --- |
| **Distribution** | Base files, Pro kernel. The schema, external writer, retention and export work without the Pro add-on; the chain store implements `Nvoos\Core\Domain\Contract\AuditChainStoreInterface`, so the audit classes load only after the `Nvoos\Core` autoloader registers in `includes/bootstrap/oos-bridge.php`. |
| **PHP target** | 8.2+ for the chain (the core port uses `readonly` and enums). On PHP 8.1 the bridge returns early and audit is unavailable, like the rest of the engine. |
| **Loaded by** | `includes/bootstrap/oos-bridge.php` (class files), then `wp_mcp_ai_audit_bootstrap()` on `plugins_loaded` priority 55. |

## Public surface

| Symbol | File | Used by |
| --- | --- | --- |
| `WP_MCP_AI_Audit_Chain_Schema` | `class-wp-mcp-ai-audit-chain-schema.php` | bootstrap, CLI, tests |
| `WP_MCP_AI_Audit_Chain_Store` | `class-wp-mcp-ai-audit-chain-store.php` | recorder, export, CLI, composite sink |
| `WP_MCP_AI_Audit_Recorder` | `class-wp-mcp-ai-audit-recorder.php` | `wp_mcp_ai_policy_decision` listener, CLI |
| `WP_MCP_AI_Audit_External_Writer` | `class-wp-mcp-ai-audit-external-writer.php` | recorder, composite sink, cron |
| `WP_MCP_AI_Audit_Composite_Sink` | `class-wp-mcp-ai-audit-composite-sink.php` | operator surfaces, trace reader |
| `WP_MCP_AI_Audit_Retention` | `class-wp-mcp-ai-audit-retention.php` | CLI, cron |
| `WP_MCP_AI_Audit_Export` | `class-wp-mcp-ai-audit-export.php` | CLI, composite sink |
| `wp_mcp_ai_audit_bootstrap()` | `class-wp-mcp-ai-audit-bootstrap.php` | `plugins_loaded` |

## Inputs / outputs / neighbors

- **Reads from:** options `wp_mcp_ai_enable_audit_chain`,
  `wp_mcp_ai_audit_chain_secret`, `wp_mcp_ai_enable_audit_sink`,
  `wp_mcp_ai_audit_sink_url`, `wp_mcp_ai_audit_sink_secret`,
  `wp_mcp_ai_audit_retention_years`,
  `wp_mcp_ai_audit_retention_operational_days`, and the local ring option
  `wp_mcp_ai_database_audit`.
- **Writes to:** the `{prefix}mcp_ai_audit_chain` table, the ring option, the
  dead-letter option, the anchor options, and the export directory.
- **Upstream callers:** `includes/rest/class-wp-mcp-ai-rest-policy-gate.php`
  (via the action), `includes/cli/class-wp-mcp-ai-cli-audit-command.php`.
- **Downstream collaborators:** `Nvoos\Core\Domain\Service\Audit\{AuditChainService,
  AuditExportBundle}` and `Nvoos\Core\Domain\ValueObject\Audit\AuditEvent`;
  `WP_MCP_AI_Db_Audit_Log` when the database toolkit is loaded.
- **Events fired:** `wp_mcp_ai_audit_recorded`,
  `wp_mcp_ai_audit_record_failed`, `wp_mcp_ai_audit_retention_applied`.
- **Events listened to:** `wp_mcp_ai_policy_decision`.

## Conventions

- The chain secret never leaves the site. The external sink key
  (`audit_sink_secret`) is a different value and is only used for the
  `X-NVoOS-Signature` header.
- `append()` is read-then-append; the recorder serialises it with a per-tenant
  `GET_LOCK`. A caller that bypasses the recorder must supply its own lock.
- Retention marks `archived_at`; it never deletes rows, and verification reads
  archived rows too, so the chain never develops an artificial cut.
- An audit write failure is logged and fired; it must not turn a successful
  request into an error unless the site opts into failing closed.
- The export refuses to build a bundle from a chain that does not verify.

## Also Load

- [`.context/conventions.md`](../../.context/conventions.md) — naming and file layout
- [`.context/security-checklist.md`](../../.context/security-checklist.md) — sanitisation and secret-handling rules for the HMAC keys and export paths
- [`.context/rest-api.md`](../../.context/rest-api.md) — the policy gate's decision seam
- [`CLAUDE.md`](../../CLAUDE.md) — PHP compatibility and the canonical tool envelope

## Tests

```bash
vendor/bin/phpunit tests/security/test-audit-chain.php --no-coverage
```
