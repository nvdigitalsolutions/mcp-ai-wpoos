<?php
/**
 * Regression tests for bootstrap cron migration hooks.
 *
 * @package WP_MCP_AI
 */
class Test_Bootstrap_Cron_Migration extends WP_UnitTestCase {

	/**
	 * The legacy cron migration must stay registered while plugins_loaded runs.
	 *
	 * Removing a callback from inside its own plugins_loaded priority bucket
	 * empties that bucket mid-iteration. WordPress's
	 * WP_Hook::resort_active_iterations() then advances past the next priority,
	 * silently skipping later plugins_loaded callbacks (such as the transcript
	 * retention bootstrap at priority 30).
	 */
	public function test_legacy_cron_migration_does_not_remove_itself_mid_iteration() {
		$legacy_hooks = array(
			'wp_mcp_ai_health_check_cron',
			'wp_mcp_ai_maintenance_monitor_cron',
			'wp_mcp_ai_maintenance_reminder_cron',
			'wp_mcp_ai_delegation_watchdog',
		);

		foreach ( $legacy_hooks as $hook ) {
			$timestamp = wp_next_scheduled( $hook );
			if ( $timestamp ) {
				wp_unschedule_event( $timestamp, $hook );
			}
		}

		wp_mcp_ai_migrate_legacy_five_minute_crons();

		$this->assertSame(
			27,
			has_action( 'plugins_loaded', 'wp_mcp_ai_migrate_legacy_five_minute_crons' ),
			'The legacy cron migration callback must not remove itself from plugins_loaded.'
		);
	}
}
