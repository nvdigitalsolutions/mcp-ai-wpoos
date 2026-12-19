<?php
/**
 * Flowhub Order Ahead WP-CLI tests.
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
 * CLI command tests.
 */
class Test_FlowHub_Order_CLI extends WP_UnitTestCase {

	/**
	 * CLI instance.
	 *
	 * @var WP_MCP_AI_FlowHub_CLI
	 */
	protected $cli;

	/**
	 * Administrator ID.
	 *
	 * @var int
	 */
	protected $admin_id;

	/**
	 * Subscriber ID.
	 *
	 * @var int
	 */
	protected $subscriber_id;

	/**
	 * Temporary JSON files created by tests.
	 *
	 * @var array
	 */
	protected $temp_files = array();

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		require_once __DIR__ . '/fixtures/flowhub/wp-cli-stub.php';
		if ( ! class_exists( 'WP_MCP_AI_FlowHub_CLI' ) ) {
			require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-cli.php';
		}
		$this->temp_files    = array();
		$this->admin_id      = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$this->subscriber_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$this->cli           = new WP_MCP_AI_FlowHub_CLI();

		WP_MCP_AI_FlowHub_Orders_Store::install();
		$this->reset_env();
	}

	/**
	 * Reset DB rows, options and output between scenarios.
	 *
	 * @return void
	 */
	protected function reset_env() {
		WP_CLI::$lines = array();
		$prefix        = $GLOBALS['wpdb']->prefix;
		$GLOBALS['wpdb']->query( "DELETE FROM {$prefix}mcp_ai_flowhub_order_events" );
		$GLOBALS['wpdb']->query( "DELETE FROM {$prefix}mcp_ai_flowhub_orders" );
		delete_option( 'wp_mcp_ai_flowhub_order_settings' );
		delete_option( 'wp_mcp_ai_flowhub_toolkit_settings' );

		WP_MCP_AI_FlowHub_Order_Settings::update(
			array(
				'order_ahead_enabled' => '1',
				'oauth_enabled'       => '1',
				'oauth_client_id'     => 'test-client',
				'oauth_client_secret' => 'test-secret',
				'oauth_token_url'     => 'https://auth.test/oauth/token',
				'oauth_audience'      => 'https://api.flowhub.co',
				'location_import_id'  => 'loc-1',
			)
		);
		wp_set_current_user( $this->admin_id );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		foreach ( $this->temp_files as $file ) {
			if ( file_exists( $file ) ) {
				wp_delete_file( $file );
			}
		}
		$prefix = $GLOBALS['wpdb']->prefix;
		$GLOBALS['wpdb']->query( "DELETE FROM {$prefix}mcp_ai_flowhub_order_events" );
		$GLOBALS['wpdb']->query( "DELETE FROM {$prefix}mcp_ai_flowhub_orders" );
		delete_option( 'wp_mcp_ai_flowhub_order_settings' );
		delete_option( 'wp_mcp_ai_flowhub_toolkit_settings' );
		WP_CLI::$lines = array();
		wp_set_current_user( 0 );

		// The orders store opens its own MySQL transaction and COMMITs, which
		// implicitly commits wp-phpunit's per-test transaction. Commit this
		// cleanup explicitly so the harness ROLLBACK cannot restore the rows
		// and options deleted above.
		self::commit_transaction();
		parent::tearDown();
	}

	/**
	 * Write a temporary JSON order file.
	 *
	 * @param string $ref External ref.
	 * @return string Path.
	 */
	protected function temp_order_file( $ref ) {
		$file = wp_tempnam( 'flowhub-order-cli' );
		$data = array(
			'external_ref' => $ref,
			'order_type'   => 'pickup',
			'customer'     => array(
				'name'  => 'Jane Smith',
				'phone' => '876-555-1234',
			),
			'items'        => array(
				array(
					'product_id' => 'prod-1',
					'quantity'   => 1,
				),
			),
		);
		file_put_contents( $file, wp_json_encode( $data ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writes a temporary JSON fixture for the CLI test.
		$this->temp_files[] = $file;
		return $file;
	}

	/**
	 * Assert a callable throws a RuntimeException with a given substring.
	 *
	 * @param callable $callback   Callback.
	 * @param string   $substring Expected message substring.
	 * @return void
	 */
	protected function assertCliError( $callback, $substring ) {
		try {
			$callback();
		} catch ( RuntimeException $e ) {
			$this->assertStringContainsString( $substring, $e->getMessage() );
			return;
		}
		$this->fail( 'Expected WP_CLI::error() was not raised.' );
	}

	/**
	 * WP-CLI order commands: capability gates, create, status, list, retry.
	 */
	public function test_cli_order_commands() {
		$this->scenario_requires_capability();
		$this->scenario_order_create_dry_run_confirm_and_duplicate();
		$this->scenario_order_create_file_errors();
		$this->scenario_order_status_and_list_json();
		$this->scenario_order_list_empty_text();
		$this->scenario_order_retry_validation();
	}

	/**
	 * Mutating CLI verbs require manage_options.
	 */
	protected function scenario_requires_capability() {
		$this->reset_env();
		wp_set_current_user( $this->subscriber_id );
		$this->assertCliError(
			function () {
				$this->cli->order_list( array(), array( 'format' => 'json' ) );
			},
			'not allowed'
		);
	}

	/**
	 * Order create: dry run default, confirm queues, duplicate refused.
	 */
	protected function scenario_order_create_dry_run_confirm_and_duplicate() {
		$this->reset_env();
		$file = $this->temp_order_file( 'KP-CLI-1' );

		$this->cli->order_create( array(), array( 'file' => $file ) );
		$json = null;
		foreach ( WP_CLI::$lines as $line ) {
			$decoded = json_decode( $line, true );
			if ( is_array( $decoded ) && isset( $decoded['dry_run'] ) ) {
				$json = $decoded;
			}
		}
		$this->assertIsArray( $json );
		$this->assertTrue( $json['dry_run'] );
		$this->assertNotEmpty( $json['payload_hash'] );
		$this->assertEmpty( WP_MCP_AI_FlowHub_Orders_Store::list_rows() );

		WP_CLI::$lines = array();
		$this->cli->order_create(
			array(),
			array(
				'file'    => $file,
				'confirm' => true,
			)
		);
		$messages = implode( "\n", WP_CLI::$lines );
		$this->assertStringContainsString( 'Order queued', $messages );
		$rows = WP_MCP_AI_FlowHub_Orders_Store::list_rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'KP-CLI-1', $rows[0]['external_ref'] );

		$this->assertCliError(
			function () use ( $file ) {
				$this->cli->order_create(
					array(),
					array(
						'file'    => $file,
						'confirm' => true,
					)
				);
			},
			'already exists'
		);
	}

	/**
	 * Order create rejects missing files and non-object JSON.
	 */
	protected function scenario_order_create_file_errors() {
		$this->reset_env();
		$this->assertCliError(
			function () {
				$this->cli->order_create( array(), array( 'file' => 'C:/does-not-exist-flowhub.json' ) );
			},
			'File not found'
		);

		$file = wp_tempnam( 'flowhub-order-bad' );
		file_put_contents( $file, '"not-an-object"' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writes a malformed temporary JSON fixture for the CLI test.
		$this->temp_files[] = $file;
		$this->assertCliError(
			function () use ( $file ) {
				$this->cli->order_create( array(), array( 'file' => $file ) );
			},
			'valid JSON object'
		);
	}

	/**
	 * Order status and order list JSON output.
	 */
	protected function scenario_order_status_and_list_json() {
		$this->reset_env();
		WP_MCP_AI_FlowHub_Orders_Store::create_or_get(
			'KP-CLI-ROW-1',
			array(
				'payload'     => WP_MCP_AI_FlowHub_Order_Payload::from_input(
					array(
						'external_ref' => 'KP-CLI-ROW-1',
						'order_type'   => 'pickup',
						'customer'     => array(
							'name'  => 'Jane Smith',
							'phone' => '876-555-1234',
						),
						'items'        => array(
							array(
								'product_id' => 'prod-1',
								'quantity'   => 1,
							),
						),
					)
				),
				'status'      => 'new',
				'sync_status' => 'queued',
			)
		);

		WP_CLI::$lines = array();
		$this->cli->order_status( array( 'KP-CLI-ROW-1' ), array( 'format' => 'json' ) );
		$status = json_decode( end( WP_CLI::$lines ), true );
		$this->assertIsArray( $status );
		$this->assertSame( 'KP-CLI-ROW-1', $status['order']['external_ref'] );
		$this->assertIsArray( $status['events'] );

		WP_CLI::$lines = array();
		$this->cli->order_list( array(), array( 'format' => 'json' ) );
		$list = json_decode( end( WP_CLI::$lines ), true );
		$this->assertIsArray( $list );
		$this->assertCount( 1, $list );
		$this->assertSame( 'KP-CLI-ROW-1', $list[0]['external_ref'] );

		$this->assertCliError(
			function () {
				$this->cli->order_status( array( 'KP-MISSING' ), array( 'format' => 'json' ) );
			},
			'Order not found'
		);

		$this->assertCliError(
			function () {
				$this->cli->order_status( array(), array( 'format' => 'json' ) );
			},
			'Provide an order ID'
		);
	}

	/**
	 * Order list reports empty state in text mode.
	 */
	protected function scenario_order_list_empty_text() {
		$this->reset_env();
		WP_CLI::$lines = array();
		$this->cli->order_list( array(), array() );
		$this->assertStringContainsString( 'No orders found', implode( "\n", WP_CLI::$lines ) );
	}

	/**
	 * Order retry validates args, confirm and unknown rows.
	 */
	protected function scenario_order_retry_validation() {
		$this->reset_env();
		$this->assertCliError(
			function () {
				$this->cli->order_retry( array(), array() );
			},
			'Provide a local order row ID'
		);

		$this->assertCliError(
			function () {
				$this->cli->order_retry( array( '1' ), array() );
			},
			'--confirm'
		);

		$this->assertCliError(
			function () {
				$this->cli->order_retry( array( '999999' ), array( 'confirm' => true ) );
			},
			'not found'
		);
	}
}
