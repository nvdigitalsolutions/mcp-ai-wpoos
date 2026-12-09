<?php
/**
 * WP-CLI audit commands.
 *
 * Operator surface for the Proposal 177 audit chain: verify, export, retain,
 * and inspect a tenant's events. Every command requires `manage_options`.
 *
 * @package WP_MCP_AI
 * @since   1.2.29
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core audit value objects expose PSR-4 camelCase properties.
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI output is plain text.

require_once __DIR__ . '/class-wp-mcp-ai-cli-base-command.php';

if ( ! class_exists( 'WP_MCP_AI_CLI_Audit_Command' ) ) {
	/**
	 * Audit chain CLI.
	 */
	class WP_MCP_AI_CLI_Audit_Command extends WP_MCP_AI_CLI_Base_Command {

		/**
		 * Verify a tenant's audit chain.
		 *
		 * ## OPTIONS
		 *
		 * --tenant=<id>
		 * : Tenant id.
		 *
		 * ## EXAMPLES
		 *
		 *     wp mcp-ai audit verify --tenant=acme
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Associative arguments.
		 * @when after_wp_load
		 */
		public function verify( $args, $assoc_args ) {
			$this->require_capability( 'manage_options' );

			$tenant_id = isset( $assoc_args['tenant'] ) ? trim( (string) $assoc_args['tenant'] ) : '';

			if ( '' === $tenant_id ) {
				WP_CLI::error( 'Provide --tenant=<id>.' );
			}

			$adapter = new WP_MCP_AI_Audit_Composite_Sink();
			$result  = $adapter->verify( $tenant_id );

			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result->get_error_message() );
			}

			if ( ! $result->valid ) {
				WP_CLI::error(
					sprintf(
						'Audit chain invalid for tenant "%s" at sequence %d: %s',
						$tenant_id,
						(int) $result->firstInvalidSequence,
						(string) $result->reason
					)
				);
			}

			WP_CLI::success(
				sprintf(
					'Audit chain verified for tenant "%s": %d events.',
					$tenant_id,
					(int) $result->total
				)
			);
		}

		/**
		 * Export a tenant's audit chain.
		 *
		 * ## OPTIONS
		 *
		 * --tenant=<id>
		 * : Tenant id.
		 *
		 * [--output=<directory>]
		 * : Destination directory. Defaults to a timestamped path under uploads.
		 *
		 * ## EXAMPLES
		 *
		 *     wp mcp-ai audit export --tenant=acme --output=/tmp/audit-acme
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Associative arguments.
		 * @when after_wp_load
		 */
		public function export( $args, $assoc_args ) {
			$this->require_capability( 'manage_options' );

			$tenant_id = isset( $assoc_args['tenant'] ) ? trim( (string) $assoc_args['tenant'] ) : '';
			$output    = isset( $assoc_args['output'] ) ? (string) $assoc_args['output'] : '';

			if ( '' === $tenant_id ) {
				WP_CLI::error( 'Provide --tenant=<id>.' );
			}

			$result = WP_MCP_AI_Audit_Export::export( $tenant_id, $output );

			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result->get_error_message() );
			}

			WP_CLI::success(
				sprintf(
					'Exported %d events to %s.',
					(int) $result['event_count'],
					(string) $result['directory']
				)
			);

			WP_CLI::log( 'Files: ' . implode( ', ', $result['files'] ) );
			WP_CLI::log( 'Head hash: ' . (string) $result['head_hash'] );
		}

		/**
		 * Plan or apply audit retention.
		 *
		 * ## OPTIONS
		 *
		 * [--tenant=<id>]
		 * : Tenant id. Defaults to every tenant with a chain.
		 *
		 * [--apply]
		 * : Mark expired events archived. Without this flag the command is a dry run.
		 *
		 * ## EXAMPLES
		 *
		 *     wp mcp-ai audit retain --tenant=acme
		 *     wp mcp-ai audit retain --tenant=acme --apply
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Associative arguments.
		 * @when after_wp_load
		 */
		public function retain( $args, $assoc_args ) {
			$this->require_capability( 'manage_options' );

			if ( ! WP_MCP_AI_Audit_Chain_Schema::tables_exist() ) {
				WP_CLI::error( 'The audit chain table does not exist.' );
			}

			$tenant_id = isset( $assoc_args['tenant'] ) ? trim( (string) $assoc_args['tenant'] ) : '';
			$apply     = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'apply', false );

			$tenants = '' !== $tenant_id ? array( $tenant_id ) : WP_MCP_AI_Audit_Chain_Store::tenant_ids();

			if ( array() === $tenants ) {
				WP_CLI::warning( 'No audit chain tenants found.' );
				return;
			}

			$rows = array();

			foreach ( $tenants as $tenant ) {
				$plan = $apply ? WP_MCP_AI_Audit_Retention::apply( $tenant ) : WP_MCP_AI_Audit_Retention::plan( $tenant );

				foreach ( $plan['bands'] as $name => $band ) {
					$rows[] = array(
						'tenant'   => $tenant,
						'category' => $name,
						'cutoff'   => (string) $band['cutoff'],
						'eligible' => (int) $band['eligible'],
						'anchor'   => null !== $band['anchor'] ? (int) $band['anchor']['sequence'] : 0,
						'applied'  => $apply ? (int) $plan['archived'] : 0,
					);
				}
			}

			$this->format_output( $rows, $this->get_format( $assoc_args ) );

			if ( ! $apply ) {
				WP_CLI::log( 'Dry run. Re-run with --apply to mark these events archived.' );
			}
		}

		/**
		 * Show recent events for a tenant.
		 *
		 * ## OPTIONS
		 *
		 * --tenant=<id>
		 * : Tenant id.
		 *
		 * [--limit=<n>]
		 * : Maximum events. Default: 20.
		 *
		 * [--format=<format>]
		 * : Output format. Default: table.
		 *
		 * ## EXAMPLES
		 *
		 *     wp mcp-ai audit tail --tenant=acme --limit=10
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Associative arguments.
		 * @when after_wp_load
		 */
		public function tail( $args, $assoc_args ) {
			$this->require_capability( 'manage_options' );

			$tenant_id = isset( $assoc_args['tenant'] ) ? trim( (string) $assoc_args['tenant'] ) : '';
			$limit     = isset( $assoc_args['limit'] ) ? absint( $assoc_args['limit'] ) : 20;

			if ( '' === $tenant_id ) {
				WP_CLI::error( 'Provide --tenant=<id>.' );
			}

			$store  = new WP_MCP_AI_Audit_Chain_Store( $tenant_id );
			$events = $store->tail( max( 1, $limit ) );
			$rows   = array();

			foreach ( array_reverse( $events ) as $event ) {
				$rows[] = array(
					'sequence'    => (int) ( $event['sequence'] ?? 0 ),
					'occurred_at' => (string) ( $event['occurred_at'] ?? '' ),
					'decision'    => (string) ( $event['decision'] ?? '' ),
					'risk'        => (string) ( $event['risk'] ?? '' ),
					'action'      => (string) ( $event['action'] ?? '' ),
					'trace_id'    => (string) ( $event['trace_id'] ?? '' ),
					'entry_hash'  => (string) ( $event['entry_hash'] ?? '' ),
				);
			}

			$this->format_output( $rows, $this->get_format( $assoc_args ) );
		}
	}
}
