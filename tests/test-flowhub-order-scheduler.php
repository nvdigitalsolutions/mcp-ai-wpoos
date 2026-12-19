<?php
/**
 * Flowhub Order Ahead scheduler tests.
 *
 * @package WP_MCP_AI_Pro
 * @since   2.5.0
 */

require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-settings.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-oauth.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-payload.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-orders-store.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-scheduler.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-service.php';

/**
 * Scheduler wiring tests.
 */
class Test_FlowHub_Order_Scheduler extends WP_UnitTestCase {

	/**
	 * Hooks owned by the scheduler.
	 *
	 * @var array
	 */
	protected $hooks = array(
		'wp_mcp_ai_flowhub_process_order',
		'wp_mcp_ai_flowhub_pull_order_status',
		'wp_mcp_ai_flowhub_reconcile_single',
		'wp_mcp_ai_flowhub_poll_orders',
		'wp_mcp_ai_flowhub_reconcile',
	);

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		delete_option( 'wp_mcp_ai_flowhub_order_settings' );
		delete_option( 'wp_mcp_ai_flowhub_toolkit_settings' );
		$this->cleanup_schedules();
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		remove_filter( 'cron_schedules', array( 'WP_MCP_AI_FlowHub_Order_Scheduler', 'add_cron_schedules' ) );
		remove_action( 'init', array( 'WP_MCP_AI_FlowHub_Order_Scheduler', 'ensure_recurring' ), 20 );
		$this->cleanup_schedules();
		delete_option( 'wp_mcp_ai_flowhub_order_settings' );
		delete_option( 'wp_mcp_ai_flowhub_toolkit_settings' );
		parent::tearDown();
	}

	/**
	 * Remove scheduled actions/cron events and stored intervals.
	 *
	 * @return void
	 */
	protected function cleanup_schedules() {
		foreach ( $this->hooks as $hook ) {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( $hook, array(), WP_MCP_AI_FlowHub_Order_Scheduler::GROUP );
			}
			wp_clear_scheduled_hook( $hook );
		}
		delete_option( WP_MCP_AI_FlowHub_Order_Scheduler::INTERVALS_OPTION );
	}

	/**
	 * Is a hook scheduled by either Action Scheduler or WP-Cron?
	 *
	 * @param string $hook Hook name.
	 * @return bool
	 */
	protected function is_scheduled( $hook ) {
		if ( function_exists( 'as_next_scheduled_action' ) ) {
			return false !== as_next_scheduled_action( $hook, array(), WP_MCP_AI_FlowHub_Order_Scheduler::GROUP );
		}
		return (bool) wp_next_scheduled( $hook );
	}

	/**
	 * Init registers the handler hooks and recurring bootstrap.
	 */
	public function test_init_registers_hooks() {
		WP_MCP_AI_FlowHub_Order_Scheduler::init();

		$this->assertNotFalse( has_filter( 'cron_schedules', array( 'WP_MCP_AI_FlowHub_Order_Scheduler', 'add_cron_schedules' ) ) );
		$this->assertNotFalse( has_action( 'init', array( 'WP_MCP_AI_FlowHub_Order_Scheduler', 'ensure_recurring' ) ) );

		$handlers = array(
			'wp_mcp_ai_flowhub_process_order'     => 'handle_process_order',
			'wp_mcp_ai_flowhub_pull_order_status' => 'handle_pull_order_status',
			'wp_mcp_ai_flowhub_reconcile_single'  => 'handle_reconcile_single',
			'wp_mcp_ai_flowhub_poll_orders'       => 'handle_poll_orders',
			'wp_mcp_ai_flowhub_reconcile'         => 'handle_reconcile',
		);
		foreach ( $handlers as $hook => $method ) {
			$this->assertNotFalse(
				has_action( $hook, array( 'WP_MCP_AI_FlowHub_Order_Scheduler', $method ) ),
				$hook
			);
		}
	}

	/**
	 * Custom cron intervals reflect the configured settings.
	 */
	public function test_add_cron_schedules() {
		WP_MCP_AI_FlowHub_Order_Settings::update(
			array(
				'order_ahead_enabled' => '1',
				'order_sync_interval' => 120,
				'reconcile_interval'  => 600,
			)
		);

		$schedules = WP_MCP_AI_FlowHub_Order_Scheduler::add_cron_schedules( array() );
		$this->assertSame( 120, $schedules['wp_mcp_ai_flowhub_poll_interval']['interval'] );
		$this->assertSame( 600, $schedules['wp_mcp_ai_flowhub_reconcile_interval']['interval'] );
		$this->assertNotEmpty( $schedules['wp_mcp_ai_flowhub_poll_interval']['display'] );
		$this->assertNotEmpty( $schedules['wp_mcp_ai_flowhub_reconcile_interval']['display'] );

		$non_array = WP_MCP_AI_FlowHub_Order_Scheduler::add_cron_schedules( null );
		$this->assertIsArray( $non_array );
		$this->assertArrayHasKey( 'wp_mcp_ai_flowhub_poll_interval', $non_array );
	}

	/**
	 * Ensure_recurring is a no-op while Order Ahead is disabled.
	 */
	public function test_ensure_recurring_noop_when_disabled() {
		WP_MCP_AI_FlowHub_Order_Settings::update( array( 'order_ahead_enabled' => '0' ) );
		// phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Test registers custom scheduler intervals.
		add_filter( 'cron_schedules', array( 'WP_MCP_AI_FlowHub_Order_Scheduler', 'add_cron_schedules' ) );
		WP_MCP_AI_FlowHub_Order_Scheduler::ensure_recurring();

		$this->assertFalse( $this->is_scheduled( WP_MCP_AI_FlowHub_Order_Service::HOOK_POLL ) );
		$this->assertFalse( $this->is_scheduled( WP_MCP_AI_FlowHub_Order_Service::HOOK_RECONCILE ) );
		$this->assertFalse( get_option( WP_MCP_AI_FlowHub_Order_Scheduler::INTERVALS_OPTION, false ) );
	}

	/**
	 * Ensure_recurring schedules both hooks and records intervals; setting changes reschedule.
	 */
	public function test_ensure_recurring_schedules_and_updates() {
		WP_MCP_AI_FlowHub_Order_Settings::update(
			array(
				'order_ahead_enabled' => '1',
				'order_sync_interval' => 180,
				'reconcile_interval'  => 600,
			)
		);
		// phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Test registers custom scheduler intervals.
		add_filter( 'cron_schedules', array( 'WP_MCP_AI_FlowHub_Order_Scheduler', 'add_cron_schedules' ) );

		WP_MCP_AI_FlowHub_Order_Scheduler::ensure_recurring();

		$this->assertTrue( $this->is_scheduled( WP_MCP_AI_FlowHub_Order_Service::HOOK_POLL ) );
		$this->assertTrue( $this->is_scheduled( WP_MCP_AI_FlowHub_Order_Service::HOOK_RECONCILE ) );
		$intervals = get_option( WP_MCP_AI_FlowHub_Order_Scheduler::INTERVALS_OPTION );
		$this->assertSame( 180, (int) $intervals['poll'] );
		$this->assertSame( 600, (int) $intervals['reconcile'] );

		if ( ! function_exists( 'as_next_scheduled_action' ) ) {
			$next = wp_next_scheduled( WP_MCP_AI_FlowHub_Order_Service::HOOK_POLL );
			$this->assertNotEmpty( $next );
			WP_MCP_AI_FlowHub_Order_Scheduler::ensure_recurring();
			$this->assertSame( $next, wp_next_scheduled( WP_MCP_AI_FlowHub_Order_Service::HOOK_POLL ) );
		}

		WP_MCP_AI_FlowHub_Order_Settings::update(
			array(
				'order_sync_interval' => 240,
				'reconcile_interval'  => 900,
			)
		);
		WP_MCP_AI_FlowHub_Order_Scheduler::ensure_recurring();
		$intervals = get_option( WP_MCP_AI_FlowHub_Order_Scheduler::INTERVALS_OPTION );
		$this->assertSame( 240, (int) $intervals['poll'] );
		$this->assertSame( 900, (int) $intervals['reconcile'] );
	}

	/**
	 * Clear() removes scheduled hooks and stored intervals.
	 */
	public function test_clear_removes_schedules_and_option() {
		WP_MCP_AI_FlowHub_Order_Settings::update(
			array(
				'order_ahead_enabled' => '1',
				'order_sync_interval' => 300,
				'reconcile_interval'  => 600,
			)
		);
		// phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Test registers custom scheduler intervals.
		add_filter( 'cron_schedules', array( 'WP_MCP_AI_FlowHub_Order_Scheduler', 'add_cron_schedules' ) );
		WP_MCP_AI_FlowHub_Order_Scheduler::ensure_recurring();
		$this->assertTrue( $this->is_scheduled( WP_MCP_AI_FlowHub_Order_Service::HOOK_POLL ) );

		WP_MCP_AI_FlowHub_Order_Scheduler::clear();
		$this->assertFalse( $this->is_scheduled( WP_MCP_AI_FlowHub_Order_Service::HOOK_POLL ) );
		$this->assertFalse( $this->is_scheduled( WP_MCP_AI_FlowHub_Order_Service::HOOK_RECONCILE ) );
		$this->assertFalse( get_option( WP_MCP_AI_FlowHub_Order_Scheduler::INTERVALS_OPTION, false ) );
	}
}
