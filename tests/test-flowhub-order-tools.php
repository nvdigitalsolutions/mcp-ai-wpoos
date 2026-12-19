<?php
/**
 * Flowhub Order Ahead tool tests.
 *
 * @package WP_MCP_AI_Pro
 * @since   2.5.0
 */

if ( ! class_exists( 'WP_MCP_AI_Flowhub_Client' ) ) {
	require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-flowhub-client.php';
}
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-settings.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-oauth.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-payload.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-orders-store.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-scheduler.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-service.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-transport.php';

require_once WP_MCP_AI_PRO_PATH . 'includes/tools/flowhub/class-wp-mcp-ai-pro-tool-flowhub-orders.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/tools/flowhub/class-wp-mcp-ai-pro-tool-flowhub-order-status.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/tools/flowhub/class-wp-mcp-ai-pro-tool-flowhub-order-create.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/tools/flowhub/class-wp-mcp-ai-pro-tool-flowhub-customer-lookup.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/tools/flowhub/class-wp-mcp-ai-pro-tool-flowhub-customer-sync.php';

/**
 * Tool contract and execution tests.
 */
class Test_FlowHub_Order_Tools extends WP_UnitTestCase {

	/**
	 * Recorded HTTP requests.
	 *
	 * @var array
	 */
	protected $requests = array();

	/**
	 * Queued mock responses.
	 *
	 * @var array
	 */
	protected $responses = array();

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
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->requests      = array();
		$this->responses     = array();
		$this->admin_id      = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$this->subscriber_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );

		WP_MCP_AI_FlowHub_Orders_Store::install();
		$prefix = $GLOBALS['wpdb']->prefix;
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
		update_option(
			'wp_mcp_ai_flowhub_toolkit_settings',
			array(
				'client_id'    => 'legacy-client',
				'api_key'      => 'legacy-key',
				'api_base_url' => 'https://api.flowhub.co/v0/',
				'location_id'  => 'loc-1',
			)
		);
		WP_MCP_AI_FlowHub_OAuth::invalidate();
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		WP_MCP_AI_FlowHub_OAuth::invalidate();
		$prefix = $GLOBALS['wpdb']->prefix;
		$GLOBALS['wpdb']->query( "DELETE FROM {$prefix}mcp_ai_flowhub_order_events" );
		$GLOBALS['wpdb']->query( "DELETE FROM {$prefix}mcp_ai_flowhub_orders" );
		delete_option( 'wp_mcp_ai_flowhub_order_settings' );
		delete_option( 'wp_mcp_ai_flowhub_toolkit_settings' );

		// The orders store opens its own MySQL transaction and COMMITs, which
		// implicitly commits wp-phpunit's per-test transaction. Commit this
		// cleanup explicitly so the harness ROLLBACK cannot restore the rows
		// and options deleted above.
		self::commit_transaction();
		parent::tearDown();
	}

	/**
	 * Mock HTTP.
	 *
	 * @param false|array $pre  Pre.
	 * @param array       $args Args.
	 * @param string      $url  URL.
	 * @return array|WP_Error
	 */
	public function mock_http( $pre, $args, $url ) {
		$this->requests[] = array(
			'url'    => $url,
			'method' => isset( $args['method'] ) ? $args['method'] : 'GET',
			'args'   => $args,
		);
		if ( empty( $this->responses ) ) {
			return new WP_Error( 'http_request_failed', 'No mock queued.' );
		}
		$next = array_shift( $this->responses );
		if ( is_wp_error( $next ) ) {
			return $next;
		}
		return array(
			'headers'  => isset( $next['headers'] ) ? $next['headers'] : array(),
			'body'     => isset( $next['body'] ) ? ( is_string( $next['body'] ) ? $next['body'] : wp_json_encode( $next['body'] ) ) : '',
			'response' => array(
				'code'    => isset( $next['code'] ) ? (int) $next['code'] : 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Queue an OAuth token response.
	 *
	 * @param string $token Access token.
	 * @return void
	 */
	protected function queue_token( $token = 'tok-tool-1' ) {
		$this->responses[] = array(
			'code' => 200,
			'body' => array(
				'access_token' => $token,
				'expires_in'   => 3600,
			),
		);
	}

	/**
	 * Queue a JSON API response.
	 *
	 * @param array|string $body Response body.
	 * @param int          $code Status code.
	 * @return void
	 */
	protected function queue_response( $body, $code = 200 ) {
		$this->responses[] = array(
			'code' => $code,
			'body' => $body,
		);
	}

	/**
	 * Context for the admin user.
	 *
	 * @return array
	 */
	protected function admin_context() {
		return array( 'user_id' => $this->admin_id );
	}

	/**
	 * Load a JSON fixture as an array.
	 *
	 * @param string $name Fixture filename.
	 * @return array
	 */
	protected function fixture( $name ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local JSON fixture in a test.
		return json_decode( file_get_contents( __DIR__ . '/fixtures/flowhub/' . $name ), true );
	}

	/**
	 * Build a valid order payload.
	 *
	 * @param string $ref External reference.
	 * @return array
	 */
	protected function payload( $ref = 'KP-TOOL-1' ) {
		return WP_MCP_AI_FlowHub_Order_Payload::from_input(
			array(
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
			)
		);
	}

	/**
	 * Build valid order-create tool arguments.
	 *
	 * @param string $ref External reference.
	 * @return array
	 */
	protected function create_args( $ref = 'KP-TOOL-CREATE-1' ) {
		return array(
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
	}

	/**
	 * All five tools keyed by expected slug.
	 *
	 * @return array
	 */
	protected function tools_by_slug() {
		return array(
			'flowhub_orders'          => new WP_MCP_AI_Pro_Tool_FlowHub_Orders(),
			'flowhub_order_status'    => new WP_MCP_AI_Pro_Tool_FlowHub_Order_Status(),
			'flowhub_order_create'    => new WP_MCP_AI_Pro_Tool_FlowHub_Order_Create(),
			'flowhub_customer_lookup' => new WP_MCP_AI_Pro_Tool_FlowHub_Customer_Lookup(),
			'flowhub_customer_sync'   => new WP_MCP_AI_Pro_Tool_FlowHub_Customer_Sync(),
		);
	}

	/**
	 * Slugs, capability and schema contracts.
	 */
	public function test_tool_identity_and_capability() {
		foreach ( $this->tools_by_slug() as $slug => $tool ) {
			$this->assertSame( $slug, $tool->get_slug() );
			$this->assertSame( 'manage_options', $tool->get_required_capability() );
			$this->assertIsArray( $tool->get_capability_flags() );
			$this->assertContains( 'pro', $tool->get_capability_flags() );
			$schema = $tool->get_parameters_schema();
			$this->assertIsArray( $schema );
			$this->assertSame( 'object', $schema['type'] );
		}
	}

	/**
	 * Every tool rejects users without manage_options.
	 */
	public function test_tools_require_manage_options() {
		foreach ( $this->tools_by_slug() as $slug => $tool ) {
			$result = $tool->execute( array(), array( 'user_id' => $this->subscriber_id ) );
			$this->assertWPError( $result, $slug );
			$this->assertSame( 'wp_mcp_ai_flowhub_forbidden', $result->get_error_code(), $slug );
		}
	}

	/**
	 * Flowhub_orders list/get plus error paths.
	 */
	public function test_orders_tool_list_get_and_errors() {
		$tool = new WP_MCP_AI_Pro_Tool_FlowHub_Orders();

		$empty = $tool->execute( array( 'action' => 'list' ), $this->admin_context() );
		$this->assertIsArray( $empty );
		$this->assertTrue( $empty['success'] );
		$this->assertSame( 0, $empty['data']['count'] );

		$created = WP_MCP_AI_FlowHub_Orders_Store::create_or_get(
			'KP-TOOL-1',
			array(
				'payload'     => $this->payload( 'KP-TOOL-1' ),
				'status'      => 'new',
				'sync_status' => 'queued',
			)
		);
		$this->assertIsArray( $created );

		$list = $tool->execute(
			array(
				'action'      => 'list',
				'sync_status' => 'queued',
			),
			$this->admin_context()
		);
		$this->assertIsArray( $list );
		$this->assertTrue( $list['success'] );
		$this->assertSame( 1, $list['data']['count'] );
		$this->assertSame( 'KP-TOOL-1', $list['data']['items'][0]['external_ref'] );

		$get = $tool->execute(
			array(
				'action'       => 'get',
				'external_ref' => 'KP-TOOL-1',
			),
			$this->admin_context()
		);
		$this->assertIsArray( $get );
		$this->assertTrue( $get['success'] );
		$this->assertSame( 'KP-TOOL-1', $get['data']['order']['external_ref'] );
		$this->assertTrue( $get['data']['chain_valid'] );

		$by_id = $tool->execute(
			array(
				'action' => 'get',
				'id'     => (int) $created['id'],
			),
			$this->admin_context()
		);
		$this->assertIsArray( $by_id );
		$this->assertTrue( $by_id['success'] );
		$this->assertSame( (int) $created['id'], (int) $by_id['data']['order']['id'] );

		$invalid = $tool->execute( array( 'action' => 'delete' ), $this->admin_context() );
		$this->assertWPError( $invalid );
		$this->assertSame( 'wp_mcp_ai_flowhub_invalid_action', $invalid->get_error_code() );

		$missing = $tool->execute(
			array(
				'action'       => 'get',
				'external_ref' => 'KP-NOPE',
			),
			$this->admin_context()
		);
		$this->assertWPError( $missing );
		$this->assertSame( 'wp_mcp_ai_flowhub_order_not_found', $missing->get_error_code() );
	}

	/**
	 * Flowhub_order_status validation and local lookup.
	 */
	public function test_order_status_tool() {
		$tool = new WP_MCP_AI_Pro_Tool_FlowHub_Order_Status();

		$missing = $tool->execute( array(), $this->admin_context() );
		$this->assertWPError( $missing );
		$this->assertSame( 'wp_mcp_ai_flowhub_missing_identifier', $missing->get_error_code() );

		$unknown = $tool->execute( array( 'external_ref' => 'KP-UNKNOWN' ), $this->admin_context() );
		$this->assertWPError( $unknown );
		$this->assertSame( 'wp_mcp_ai_flowhub_order_not_found', $unknown->get_error_code() );

		WP_MCP_AI_FlowHub_Orders_Store::create_or_get(
			'KP-STATUS-1',
			array(
				'payload'     => $this->payload( 'KP-STATUS-1' ),
				'status'      => 'ready',
				'sync_status' => 'created',
			)
		);

		$result = $tool->execute( array( 'external_ref' => 'KP-STATUS-1' ), $this->admin_context() );
		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertSame( 'KP-STATUS-1', $result['data']['order']['external_ref'] );
		$this->assertTrue( $result['data']['chain_valid'] );
		$this->assertNull( $result['data']['expected_kaya_status'] );

		$no_id = $tool->execute(
			array(
				'external_ref' => 'KP-STATUS-1',
				'live'         => true,
			),
			$this->admin_context()
		);
		$this->assertWPError( $no_id );
		$this->assertSame( 'wp_mcp_ai_flowhub_no_order_id', $no_id->get_error_code() );
	}

	/**
	 * Flowhub_order_create dry-run, confirmation gate, queueing and duplicates.
	 */
	public function test_order_create_tool_gates_and_queue() {
		$tool = new WP_MCP_AI_Pro_Tool_FlowHub_Order_Create();
		$args = $this->create_args();

		$dry = $tool->execute( $args, $this->admin_context() );
		$this->assertIsArray( $dry );
		$this->assertTrue( $dry['success'] );
		$this->assertTrue( $dry['data']['dry_run'] );
		$this->assertTrue( $dry['data']['confirmation_required'] );
		$this->assertNotEmpty( $dry['data']['payload_hash'] );
		$this->assertEmpty( WP_MCP_AI_FlowHub_Orders_Store::list_rows() );

		$live_no_confirm = $tool->execute(
			array_merge( $args, array( 'dry_run' => false ) ),
			$this->admin_context()
		);
		$this->assertWPError( $live_no_confirm );
		$this->assertSame( 'wp_mcp_ai_flowhub_confirmation_required', $live_no_confirm->get_error_code() );
		$this->assertEmpty( WP_MCP_AI_FlowHub_Orders_Store::list_rows() );

		$queued = $tool->execute(
			array_merge(
				$args,
				array(
					'dry_run' => false,
					'confirm' => true,
				)
			),
			$this->admin_context()
		);
		$this->assertIsArray( $queued );
		$this->assertTrue( $queued['success'] );
		$this->assertSame( 'queued', $queued['data']['sync_status'] );
		$this->assertGreaterThan( 0, $queued['data']['order_row_id'] );
		$row = WP_MCP_AI_FlowHub_Orders_Store::get( $queued['data']['order_row_id'] );
		$this->assertSame( 'KP-TOOL-CREATE-1', $row['external_ref'] );

		$duplicate = $tool->execute( $args, $this->admin_context() );
		$this->assertWPError( $duplicate );
		$this->assertSame( 'wp_mcp_ai_flowhub_duplicate_ref', $duplicate->get_error_code() );
	}

	/**
	 * Flowhub_order_create rejects invalid payloads.
	 */
	public function test_order_create_tool_validation() {
		$tool = new WP_MCP_AI_Pro_Tool_FlowHub_Order_Create();

		$missing_items = $tool->execute(
			array(
				'external_ref' => 'KP-NO-ITEMS',
				'order_type'   => 'pickup',
				'customer'     => array(
					'name'  => 'Jane Smith',
					'phone' => '876-555-1234',
				),
			),
			$this->admin_context()
		);
		$this->assertWPError( $missing_items );

		$bad_phone = $tool->execute(
			array(
				'external_ref' => 'KP-BAD-PHONE',
				'order_type'   => 'pickup',
				'customer'     => array(
					'name'  => 'Jane Smith',
					'phone' => 'not-a-phone',
				),
				'items'        => array(
					array(
						'product_id' => 'prod-1',
						'quantity'   => 1,
					),
				),
			),
			$this->admin_context()
		);
		$this->assertWPError( $bad_phone );
	}

	/**
	 * Flowhub_customer_lookup validation errors.
	 */
	public function test_customer_lookup_tool_validation() {
		$tool = new WP_MCP_AI_Pro_Tool_FlowHub_Customer_Lookup();

		$invalid = $tool->execute(
			array(
				'by'    => 'address',
				'value' => 'x',
			),
			$this->admin_context()
		);
		$this->assertWPError( $invalid );
		$this->assertSame( 'wp_mcp_ai_flowhub_invalid_lookup', $invalid->get_error_code() );

		$missing = $tool->execute( array( 'by' => 'phone' ), $this->admin_context() );
		$this->assertWPError( $missing );
		$this->assertSame( 'wp_mcp_ai_flowhub_missing_value', $missing->get_error_code() );

		$bad_email = $tool->execute(
			array(
				'by'    => 'email',
				'value' => 'not-an-email',
			),
			$this->admin_context()
		);
		$this->assertWPError( $bad_email );
		$this->assertSame( 'wp_mcp_ai_flowhub_invalid_email', $bad_email->get_error_code() );

		$bad_phone = $tool->execute(
			array(
				'by'    => 'phone',
				'value' => 'abc',
			),
			$this->admin_context()
		);
		$this->assertWPError( $bad_phone );
	}

	/**
	 * Flowhub_customer_lookup by phone (mocked OAuth + API).
	 */
	public function test_customer_lookup_by_phone() {
		$tool = new WP_MCP_AI_Pro_Tool_FlowHub_Customer_Lookup();
		$this->queue_token();
		$this->queue_response( $this->fixture( 'customers-list.json' ) );

		$result = $tool->execute(
			array(
				'by'    => 'phone',
				'value' => '876-555-0100',
			),
			$this->admin_context()
		);
		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertSame( 'phone', $result['data']['by'] );
		$this->assertSame( 'cust-0001', $result['data']['result']['data'][0]['id'] );
		$this->assertNotEmpty( $this->requests );
		$found = false;
		foreach ( $this->requests as $request ) {
			if ( false !== strpos( $request['url'], 'customers/findByPhoneNumber' ) ) {
				$found = true;
				$this->assertStringContainsString( 'phone_number=', $request['url'] );
				$this->assertStringNotContainsString( '?phone=', $request['url'] );
			}
			$this->assertNotEmpty( $request['args']['reject_unsafe_urls'] ?? false, $request['url'] );
		}
		$this->assertTrue( $found );
	}

	/**
	 * API error messages redact configured OAuth secrets.
	 */
	public function test_customer_lookup_redacts_secret_in_error() {
		$tool = new WP_MCP_AI_Pro_Tool_FlowHub_Customer_Lookup();
		$this->queue_token();
		$this->queue_response( array( 'message' => 'Rejected credential test-secret for lookup' ), 400 );

		$result = $tool->execute(
			array(
				'by'    => 'email',
				'value' => 'test@example.com',
			),
			$this->admin_context()
		);
		$this->assertWPError( $result );
		$this->assertStringNotContainsString( 'test-secret', $result->get_error_message() );
		$this->assertStringContainsString( '[redacted]', $result->get_error_message() );
	}

	/**
	 * Flowhub_customer_lookup by email (mocked OAuth + API).
	 */
	public function test_customer_lookup_by_email() {
		$tool = new WP_MCP_AI_Pro_Tool_FlowHub_Customer_Lookup();
		$this->queue_token();
		$this->queue_response( $this->fixture( 'customers-list.json' ) );

		$result = $tool->execute(
			array(
				'by'    => 'email',
				'value' => 'test@example.com',
			),
			$this->admin_context()
		);
		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertSame( 'email', $result['data']['by'] );
		$this->assertSame( 'cust-0001', $result['data']['result']['data'][0]['id'] );
		$email_url = '';
		foreach ( $this->requests as $request ) {
			if ( false !== strpos( $request['url'], 'v1/customers' ) ) {
				$email_url = $request['url'];
			}
		}
		$this->assertStringContainsString( 'page_size=', $email_url );
		$this->assertStringNotContainsString( 'email=', $email_url );
	}

	/**
	 * Flowhub_customer_lookup by email filters out unmatched customers returned by the unfiltered endpoint.
	 */
	public function test_customer_lookup_by_email_filters_unmatched_customers() {
		$tool = new WP_MCP_AI_Pro_Tool_FlowHub_Customer_Lookup();
		$this->queue_token();
		$this->queue_response(
			array(
				'status' => 200,
				'data'   => array(
					array(
						'id'    => 'cust-other',
						'email' => 'other@example.com',
						'name'  => 'Other',
					),
					array(
						'id'    => 'cust-match',
						'email' => 'Test@Example.com',
						'name'  => 'Match',
					),
				),
			)
		);
		$result = $tool->execute(
			array(
				'by'    => 'email',
				'value' => 'test@example.com',
			),
			$this->admin_context()
		);
		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$matches = $result['data']['result']['data'];
		$this->assertCount( 1, $matches );
		$this->assertSame( 'cust-match', $matches[0]['id'] );
	}

	/**
	 * Flowhub_customer_lookup by id (mocked OAuth + API).
	 */
	public function test_customer_lookup_by_id() {
		$tool = new WP_MCP_AI_Pro_Tool_FlowHub_Customer_Lookup();
		$this->queue_token();
		$this->queue_response(
			array(
				'id'        => 'cust-0001',
				'firstName' => 'Test',
			)
		);

		$result = $tool->execute(
			array(
				'by'    => 'id',
				'value' => 'cust-0001',
			),
			$this->admin_context()
		);
		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertSame( 'cust-0001', $result['data']['result']['id'] );
	}

	/**
	 * Flowhub_customer_sync validation and dry-run.
	 */
	public function test_customer_sync_tool_validation_and_dry_run() {
		$tool = new WP_MCP_AI_Pro_Tool_FlowHub_Customer_Sync();

		$bad_action = $tool->execute( array( 'action' => 'delete' ), $this->admin_context() );
		$this->assertWPError( $bad_action );
		$this->assertSame( 'wp_mcp_ai_flowhub_invalid_action', $bad_action->get_error_code() );

		$update_no_id = $tool->execute(
			array(
				'action'     => 'update',
				'first_name' => 'Jane',
			),
			$this->admin_context()
		);
		$this->assertWPError( $update_no_id );
		$this->assertSame( 'wp_mcp_ai_flowhub_invalid_customer', $update_no_id->get_error_code() );

		$no_fields = $tool->execute( array( 'action' => 'create' ), $this->admin_context() );
		$this->assertWPError( $no_fields );
		$this->assertSame( 'wp_mcp_ai_flowhub_missing_fields', $no_fields->get_error_code() );

		$bad_email = $tool->execute(
			array(
				'action' => 'create',
				'email'  => 'nope',
			),
			$this->admin_context()
		);
		$this->assertWPError( $bad_email );
		$this->assertSame( 'wp_mcp_ai_flowhub_invalid_email', $bad_email->get_error_code() );

		$bad_phone = $tool->execute(
			array(
				'action' => 'create',
				'phone'  => 'abc',
			),
			$this->admin_context()
		);
		$this->assertWPError( $bad_phone );

		$dry = $tool->execute(
			array(
				'action'     => 'create',
				'first_name' => 'Jane',
				'last_name'  => 'Smith',
				'email'      => 'jane@example.com',
				'phone'      => '876-555-1234',
				'street1'    => '1 Main St',
				'city'       => 'Kingston',
			),
			$this->admin_context()
		);
		$this->assertIsArray( $dry );
		$this->assertTrue( $dry['success'] );
		$this->assertTrue( $dry['data']['dry_run'] );
		$this->assertSame( 'create', $dry['data']['action'] );
		$this->assertSame( 'Jane', $dry['data']['fields']['firstName'] );
		$this->assertSame( '+18765551234', $dry['data']['fields']['phone'] );
		$this->assertSame( 'Kingston', $dry['data']['fields']['address']['city'] );
		$this->assertEmpty( $this->requests );
	}

	/**
	 * Flowhub_customer_sync live write needs confirm.
	 */
	public function test_customer_sync_tool_requires_confirmation() {
		$tool = new WP_MCP_AI_Pro_Tool_FlowHub_Customer_Sync();
		$res  = $tool->execute(
			array(
				'action'     => 'create',
				'first_name' => 'Jane',
				'dry_run'    => false,
			),
			$this->admin_context()
		);
		$this->assertWPError( $res );
		$this->assertSame( 'wp_mcp_ai_flowhub_confirmation_required', $res->get_error_code() );
		$this->assertEmpty( $this->requests );
	}

	/**
	 * Flowhub_customer_sync creates a customer when confirmed.
	 */
	public function test_customer_sync_tool_create() {
		$tool = new WP_MCP_AI_Pro_Tool_FlowHub_Customer_Sync();
		$this->queue_token();
		$this->queue_response(
			array(
				'id'        => 'cust-new-1',
				'firstName' => 'Jane',
			)
		);

		$result = $tool->execute(
			array(
				'action'     => 'create',
				'first_name' => 'Jane',
				'last_name'  => 'Smith',
				'email'      => 'jane@example.com',
				'phone'      => '876-555-1234',
				'street1'    => '1 Main St',
				'city'       => 'Kingston',
				'store_id'   => 'store-1',
				'dry_run'    => false,
				'confirm'    => true,
			),
			$this->admin_context()
		);
		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertSame( 'create', $result['data']['action'] );
		$this->assertSame( 'cust-new-1', $result['data']['result']['id'] );

		$api_request = null;
		foreach ( $this->requests as $request ) {
			if ( false !== strpos( $request['url'], 'v1/customer' ) && false === strpos( $request['url'], 'customers' ) ) {
				$api_request = $request;
			}
		}
		$this->assertNotNull( $api_request );
		$this->assertSame( 'POST', $api_request['method'] );
		$body = json_decode( $api_request['args']['body'], true );
		$this->assertSame( 'Jane', $body['firstName'] );
		$this->assertSame( '+18765551234', $body['phone'] );
		$this->assertSame( 'Kingston', $body['address']['city'] );
	}

	/**
	 * Flowhub_customer_sync updates a customer when confirmed.
	 */
	public function test_customer_sync_tool_update() {
		$tool = new WP_MCP_AI_Pro_Tool_FlowHub_Customer_Sync();
		$this->queue_token();
		$this->queue_response(
			array(
				'id'       => 'cust-0001',
				'lastName' => 'Updated',
			)
		);

		$result = $tool->execute(
			array(
				'action'      => 'update',
				'customer_id' => 'cust-0001',
				'last_name'   => 'Updated',
				'email'       => 'updated@example.com',
				'street1'     => '2 Main St',
				'city'        => 'Kingston',
				'dry_run'     => false,
				'confirm'     => true,
			),
			$this->admin_context()
		);
		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertSame( 'update', $result['data']['action'] );
		$this->assertSame( 'cust-0001', $result['data']['customer_id'] );

		$api_request = null;
		foreach ( $this->requests as $request ) {
			if ( false !== strpos( $request['url'], 'v1/customer/cust-0001' ) ) {
				$api_request = $request;
			}
		}
		$this->assertNotNull( $api_request );
		$this->assertSame( 'PUT', $api_request['method'] );
		$body = json_decode( $api_request['args']['body'], true );
		$this->assertSame( 'Updated', $body['lastName'] );
		$this->assertSame( 'updated@example.com', $body['email'] );
		$this->assertSame( '2 Main St', $body['address']['street1'] );
	}
}
