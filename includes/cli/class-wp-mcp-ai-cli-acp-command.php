<?php
/**
 * WP-CLI command for the ACP transcript projection.
 *
 * Reconciles ACP session rows whose transcript projection is pending or failed
 * (or previously skipped). See Proposal 209.
 *
 * @package WP_MCP_AI
 * @since   1.2.37
 * @author  NV Digital Solutions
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

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output is plain text.

require_once __DIR__ . '/class-wp-mcp-ai-cli-base-command.php';

if ( ! class_exists( 'WP_MCP_AI_CLI_ACP_Command' ) ) {

	/**
	 * Manage ACP session transcript projections.
	 */
	class WP_MCP_AI_CLI_ACP_Command extends WP_MCP_AI_CLI_Base_Command {

		/**
		 * Reconcile ACP sessions into the transcript CCT.
		 *
		 * ## OPTIONS
		 *
		 * [--limit=<number>]
		 * : Maximum sessions to process in this run.
		 * ---
		 * default: 100
		 * ---
		 *
		 * [--force]
		 * : Also retry sessions previously recorded as skipped (for example
		 * after activating JetEngine).
		 *
		 * [--dry-run]
		 * : List candidate sessions without writing.
		 *
		 * ## EXAMPLES
		 *
		 *     $ wp mcp-ai acp reconcile
		 *     $ wp mcp-ai acp reconcile --force --limit=500
		 *     $ wp mcp-ai acp reconcile --dry-run
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Associative arguments.
		 * @when after_wp_load
		 */
		public function reconcile( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
			$this->require_capability( 'manage_options' );

			$store_file     = WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-session-store.php';
			$projector_file = WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-transcript-projector.php';
			$manager_file   = WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-session-manager.php';

			if ( ! file_exists( $store_file ) || ! file_exists( $projector_file ) || ! file_exists( $manager_file ) ) {
				WP_CLI::error( 'ACP session files are unavailable.' );
			}

			require_once $store_file;
			require_once $projector_file;
			require_once $manager_file;

			if ( ! class_exists( 'WP_MCP_AI_ACP_Session_Manager' ) ) {
				WP_CLI::error( 'ACP core is unavailable on this site.' );
			}

			$limit   = isset( $assoc_args['limit'] ) ? max( 1, absint( $assoc_args['limit'] ) ) : 100;
			$force   = ! empty( $assoc_args['force'] );
			$dry_run = ! empty( $assoc_args['dry-run'] );

			$result = WP_MCP_AI_ACP_Session_Manager::reconcile_projections( $limit, $force, $dry_run );

			if ( $dry_run ) {
				$candidates = isset( $result['candidates'] ) && is_array( $result['candidates'] ) ? $result['candidates'] : array();

				if ( empty( $candidates ) ) {
					WP_CLI::success( 'No ACP sessions need projection.' );
					return;
				}

				WP_CLI::line(
					sprintf(
						/* translators: %d: number of candidate sessions */
						__( '%d ACP session(s) need projection:', 'mcp-ai-wpoos' ),
						count( $candidates )
					)
				);

				foreach ( $candidates as $candidate ) {
					WP_CLI::line( '  - ' . $candidate );
				}

				return;
			}

			WP_CLI::line(
				sprintf(
					'Scanned: %d, synced: %d, skipped: %d, failed: %d',
					(int) ( $result['scanned'] ?? 0 ),
					(int) ( $result['synced'] ?? 0 ),
					(int) ( $result['skipped'] ?? 0 ),
					(int) ( $result['failed'] ?? 0 )
				)
			);

			if ( ! empty( $result['failed'] ) ) {
				WP_CLI::warning( 'Some ACP sessions could not be projected; they will be retried on the next reconciliation run.' );
				return;
			}

			WP_CLI::success( 'ACP transcript projection reconciled.' );
		}
	}
}

WP_CLI::add_command( 'mcp-ai acp', 'WP_MCP_AI_CLI_ACP_Command' );
