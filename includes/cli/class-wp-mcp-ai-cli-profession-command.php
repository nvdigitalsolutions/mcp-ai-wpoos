<?php
/**
 * WP-CLI `mcp-ai profession` seeding commands for NV oOS.
 *
 * Profession seeding writes posts, so it is never run implicitly under
 * WP-CLI. WP-CLI 3.0 executes `wp plugin *` / `wp theme *` commands in an
 * admin context, which fires `admin_init`; the seeder's first real admin
 * request (or these commands) is the deliberate path instead.
 *
 * @package WP_MCP_AI
 * @since 1.2.31
 *
 * @license GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

if ( ! class_exists( 'WP_MCP_AI_CLI_Profession_Command' ) ) {
	/**
	 * Profession catalogue seeding commands.
	 *
	 * @since 1.2.31
	 */
	class WP_MCP_AI_CLI_Profession_Command {

		/**
		 * Show profession seeding state.
		 *
		 * ## OPTIONS
		 *
		 * [--format=<format>]
		 * : Render the output in a particular format.
		 * ---
		 * default: table
		 * options:
		 *   - table
		 *   - json
		 *   - yaml
		 *   - csv
		 * ---
		 *
		 * ## EXAMPLES
		 *
		 *     # Show seeding state and profession counts.
		 *     $ wp mcp-ai profession status
		 *
		 * @when after_wp_load
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Associative arguments.
		 */
		public static function status( $args, $assoc_args ) {
			$format = \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );
			$counts = wp_count_posts( WP_MCP_AI_Profession_CPT::POST_TYPE );

			$items = array(
				array(
					'key'   => 'seeded',
					'value' => get_option( WP_MCP_AI_Profession_Seeder::SEEDED_OPTION, false ) ? 'yes' : 'no',
				),
				array(
					'key'   => 'published',
					'value' => isset( $counts->publish ) ? (int) $counts->publish : 0,
				),
				array(
					'key'   => 'defaults_resynced',
					'value' => get_option( 'wp_mcp_ai_professions_defaults_resynced_4_1', false ) ? 'yes' : 'no',
				),
				array(
					'key'   => 'datasets_synced',
					'value' => get_option( 'wp_mcp_ai_professions_datasets_synced', false ) ? 'yes' : 'no',
				),
			);

			\WP_CLI\Utils\format_items( $format, $items, array( 'key', 'value' ) );
		}

		/**
		 * Seed the default profession catalogue.
		 *
		 * Safe to re-run: professions are matched by slug and updated instead
		 * of duplicated. Use --force to clear the seeded flag first.
		 *
		 * Seeding writes posts. On a host where a page-cache plugin purges
		 * through WP_Filesystem() on post save and resolves to the FTP
		 * transport under WP-CLI, run this with
		 * `--skip-plugins=<cache-plugin>`.
		 *
		 * ## OPTIONS
		 *
		 * [--force]
		 * : Clear the seeded flag and re-run the seed pass.
		 *
		 * ## EXAMPLES
		 *
		 *     # Seed the catalogue.
		 *     $ wp mcp-ai profession seed
		 *
		 *     # Re-run the seed pass after a settings reset.
		 *     $ wp mcp-ai profession seed --force
		 *
		 * @when after_wp_load
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Associative arguments.
		 */
		public static function seed( $args, $assoc_args ) {
			self::require_manage_options();

			if ( (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false ) ) {
				delete_option( WP_MCP_AI_Profession_Seeder::SEEDED_OPTION );
			}

			WP_CLI::log( __( 'Seeding the default profession catalogue...', 'mcp-ai-wpoos' ) );
			WP_MCP_AI_Profession_Seeder::seed_professions();

			if ( get_option( WP_MCP_AI_Profession_Seeder::SEEDED_OPTION, false ) ) {
				WP_CLI::success( __( 'Profession catalogue seeded.', 'mcp-ai-wpoos' ) );
				return;
			}

			WP_CLI::warning( __( 'Profession seeding did not complete. Check the NV oOS log for details.', 'mcp-ai-wpoos' ) );
		}

		/**
		 * Resync the default model settings on existing professions.
		 *
		 * ## OPTIONS
		 *
		 * [--force]
		 * : Clear the resync flag and run the pass again.
		 *
		 * ## EXAMPLES
		 *
		 *     $ wp mcp-ai profession resync-defaults
		 *
		 * @when after_wp_load
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Associative arguments.
		 */
		public static function resync_defaults( $args, $assoc_args ) {
			self::require_manage_options();

			if ( (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false ) ) {
				delete_option( 'wp_mcp_ai_professions_defaults_resynced_4_1' );
			}

			WP_MCP_AI_Profession_Seeder::resync_profession_defaults();
			WP_CLI::success( __( 'Profession default settings resynced.', 'mcp-ai-wpoos' ) );
		}

		/**
		 * Assign dataset recommendations to professions that lack them.
		 *
		 * ## OPTIONS
		 *
		 * [--force]
		 * : Clear the sync flag and run the pass again.
		 *
		 * ## EXAMPLES
		 *
		 *     $ wp mcp-ai profession resync-datasets
		 *
		 * @when after_wp_load
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Associative arguments.
		 */
		public static function resync_datasets( $args, $assoc_args ) {
			self::require_manage_options();

			if ( (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false ) ) {
				delete_option( 'wp_mcp_ai_professions_datasets_synced' );
			}

			WP_MCP_AI_Profession_Seeder::resync_profession_datasets();
			WP_CLI::success( __( 'Profession datasets resynced.', 'mcp-ai-wpoos' ) );
		}

		/**
		 * Abort unless the current user can manage options.
		 *
		 * @return void
		 */
		private static function require_manage_options() {
			if ( current_user_can( 'manage_options' ) ) {
				return;
			}

			WP_CLI::error( __( 'The manage_options capability is required.', 'mcp-ai-wpoos' ) );
		}
	}
}
