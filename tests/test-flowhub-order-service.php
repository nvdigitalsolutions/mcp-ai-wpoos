<?php
/**
 * FlowHub Order Ahead service tests (mocked HTTP).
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

/**
 * Service tests.
 */
class Test_FlowHub_Order_Service extends WP_UnitTestCase {

	/**
	 * Requests.
	 *
	 * @var array
	 */
	protected $requests = array();

	/**
	 * Queued responses.
	 *
	 * @var array
	 */
	protected $responses = array();

	/**
	 * Status change events captured.
	 *
	 * @var array
	 */
	protected $status_events = array();

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->requests      = array();
		$this->responses     = array();
		$this->status_events = array();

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
				'order_max_attempts'  => 5,
				'order_sync_interval' => 300,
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
		add_action(
			'wp_mcp_ai_flowhub_order_status_changed',
			function ( $row, $old, $new_status, $source ) {
				$this->status_events[] = array( $old, $new_status, $source );
			},
			10,
			4
		);
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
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
	 * Count create-order requests.
	 *
	 * @return int
	 */
	protected function create_request_count() {
		$count = 0;
		foreach ( $this->requests as $req ) {
			if ( false !== strpos( $req['url'], '/order-ahead/v0/create' ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Queue token response.
	 *
	 * @param string $token Token.
	 * @return void
	 */
	protected function queue_token( $token = 'tok-1' ) {
		$this->responses[] = array(
			'code' => 200,
			'body' => array(
				'access_token' => $token,
				'expires_in'   => 3600,
			),
		);
	}

	/**
	 * Build a valid payload.
	 *
	 * @param string $ref External ref.
	 * @return array
	 */
	protected function payload( $ref = 'KP-SVC-1' ) {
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
	 * Enqueue a row and return its ID.
	 *
	 * @param string $ref External ref.
	 * @return int
	 */
	protected function enqueue( $ref = 'KP-SVC-1' ) {
		$id = WP_MCP_AI_FlowHub_Order_Service::enqueue(
			array(
				'external_ref' => $ref,
				'payload'      => $this->payload( $ref ),
			)
		);
		$this->assertNotWPError( $id );
		return (int) $id;
	}

	/**
	 * Enqueue writes a queued row and event; duplicate enqueue is idempotent.
	 */
	public function test_enqueue_writes_row_and_event() {
		$id  = $this->enqueue( 'KP-ENQ-1' );
		$row = WP_MCP_AI_FlowHub_Orders_Store::get( $id );
		$this->assertSame( 'queued', $row['sync_status'] );
		$events = WP_MCP_AI_FlowHub_Orders_Store::get_events( $id );
		$this->assertCount( 1, $events );
		$this->assertSame( 'queued', $events[0]['event_name'] );
		$this->assertTrue( WP_MCP_AI_FlowHub_Orders_Store::verify_chain( $id ) );

		$again = $this->enqueue( 'KP-ENQ-1' );
		$this->assertSame( $id, $again );
		$this->assertCount( 1, WP_MCP_AI_FlowHub_Orders_Store::get_events( $id ) );
	}

	/**
	 * Enqueue refuses when Order Ahead is disabled.
	 */
	public function test_enqueue_disabled() {
		WP_MCP_AI_FlowHub_Order_Settings::update( array( 'order_ahead_enabled' => '0' ) );
		$result = WP_MCP_AI_FlowHub_Order_Service::enqueue(
			array(
				'external_ref' => 'KP-DISABLED',
				'payload'      => $this->payload( 'KP-DISABLED' ),
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_flowhub_order_ahead_disabled', $result->get_error_code() );
	}

	/**
	 * Success path creates once, stores ids and records events.
	 */
	public function test_success_path() {
		$id = $this->enqueue( 'KP-SUCCESS' );
		$this->queue_token();
		$this->responses[] = array(
			'code' => 200,
			'body' => array(
				'customerExternalId' => 'KP-SUCCESS',
				'orderId'            => 'fh-success-1',
				'status'             => 'new',
			),
		);

		WP_MCP_AI_FlowHub_Order_Service::process( $id );

		$row = WP_MCP_AI_FlowHub_Orders_Store::get( $id );
		$this->assertSame( 'created', $row['sync_status'] );
		$this->assertSame( 'new', $row['status'] );
		$this->assertSame( 'fh-success-1', $row['flowhub_order_id'] );
		$this->assertSame( 1, $row['attempts'] );
		$this->assertNotEmpty( $row['synced_at'] );
		$this->assertNull( $row['lock_token'] );
		$this->assertSame( 1, $this->create_request_count() );
		$this->assertTrue( WP_MCP_AI_FlowHub_Orders_Store::verify_chain( $id ) );
		$events = array_column( WP_MCP_AI_FlowHub_Orders_Store::get_events( $id, 20, 'ASC' ), 'event_name' );
		$this->assertSame( array( 'queued', 'created' ), $events );
		$this->assertContains( array( 'queued', 'new', 'create' ), $this->status_events );
	}

	/**
	 * Timeout/5xx → needs_review with a single POST and no auto-retry.
	 */
	public function test_ambiguous_failure_is_needs_review_single_post() {
		$id = $this->enqueue( 'KP-AMBIG' );
		$this->queue_token();
		$this->responses[] = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );

		WP_MCP_AI_FlowHub_Order_Service::process( $id );

		$row = WP_MCP_AI_FlowHub_Orders_Store::get( $id );
		$this->assertSame( 'needs_review', $row['sync_status'] );
		$this->assertNotEmpty( $row['last_error'] );
		$this->assertNull( $row['lock_token'] );
		$this->assertSame( 1, $this->create_request_count() );

		// A second process() call must not submit again.
		WP_MCP_AI_FlowHub_Order_Service::process( $id );
		$this->assertSame( 1, $this->create_request_count() );

		$names = array_column( WP_MCP_AI_FlowHub_Orders_Store::get_events( $id ), 'event_name' );
		$this->assertContains( 'ambiguous_failure', $names );
		$this->assertTrue( WP_MCP_AI_FlowHub_Orders_Store::verify_chain( $id ) );
	}

	/**
	 * Deterministic 4xx → failed terminal with sanitised message, no retry.
	 */
	public function test_validation_4xx_is_failed_no_retry() {
		$id = $this->enqueue( 'KP-422' );
		$this->queue_token();
		$this->responses[] = array(
			'code' => 422,
			'body' => array( 'message' => 'unknown productId' ),
		);

		WP_MCP_AI_FlowHub_Order_Service::process( $id );

		$row = WP_MCP_AI_FlowHub_Orders_Store::get( $id );
		$this->assertSame( 'failed', $row['sync_status'] );
		$this->assertStringContainsString( 'unknown productId', $row['last_error'] );
		$this->assertNull( $row['next_attempt_at'] );
		$this->assertSame( 1, $this->create_request_count() );
		$names = array_column( WP_MCP_AI_FlowHub_Orders_Store::get_events( $id ), 'event_name' );
		$this->assertContains( 'validation_failed', $names );
	}

	/**
	 * 429 → queued with Retry-After backoff; exhausts at max attempts.
	 */
	public function test_429_backoff_and_exhaustion() {
		$id = $this->enqueue( 'KP-429' );
		$this->queue_token();
		$this->responses[] = array(
			'code'    => 429,
			'headers' => array( 'retry-after' => '60' ),
			'body'    => array( 'message' => 'rate limited' ),
		);

		WP_MCP_AI_FlowHub_Order_Service::process( $id );
		$row = WP_MCP_AI_FlowHub_Orders_Store::get( $id );
		$this->assertSame( 'queued', $row['sync_status'] );
		$this->assertSame( 1, $row['attempts'] );
		$this->assertNotEmpty( $row['next_attempt_at'] );
		$this->assertGreaterThan( time() + 30, strtotime( $row['next_attempt_at'] . ' UTC' ) );
		$names = array_column( WP_MCP_AI_FlowHub_Orders_Store::get_events( $id ), 'event_name' );
		$this->assertContains( 'rate_limited', $names );

		// Force the next attempt to be due and at the max attempt ceiling.
		$GLOBALS['wpdb']->update(
			WP_MCP_AI_FlowHub_Orders_Store::orders_table(),
			array(
				'attempts'        => 4,
				'next_attempt_at' => null,
			),
			array( 'id' => $id )
		);
		$this->responses[] = array(
			'code'    => 429,
			'headers' => array( 'retry-after' => '60' ),
			'body'    => array( 'message' => 'rate limited' ),
		);
		WP_MCP_AI_FlowHub_Order_Service::process( $id );
		$row = WP_MCP_AI_FlowHub_Orders_Store::get( $id );
		$this->assertSame( 'failed', $row['sync_status'] );
		$names = array_column( WP_MCP_AI_FlowHub_Orders_Store::get_events( $id ), 'event_name' );
		$this->assertContains( 'retry_exhausted', $names );
	}

	/**
	 * Persistent 401 → failed auth_failed with no retry loop.
	 */
	public function test_persistent_401_fails_without_loop() {
		$id = $this->enqueue( 'KP-401' );
		$this->queue_token( 'tok-1' );
		$this->responses[] = array(
			'code' => 401,
			'body' => array(),
		);
		$this->queue_token( 'tok-2' );
		$this->responses[] = array(
			'code' => 401,
			'body' => array(),
		);

		WP_MCP_AI_FlowHub_Order_Service::process( $id );

		$row = WP_MCP_AI_FlowHub_Orders_Store::get( $id );
		$this->assertSame( 'failed', $row['sync_status'] );
		$this->assertSame( 2, $this->create_request_count() );
		$names = array_column( WP_MCP_AI_FlowHub_Orders_Store::get_events( $id ), 'event_name' );
		$this->assertContains( 'auth_failed', $names );
		$this->assertNotContains( 'ambiguous_failure', $names );
	}

	/**
	 * Refresh_status updates status, fires the action, and never regresses terminals.
	 */
	public function test_refresh_status_and_terminal_non_regression() {
		$created = WP_MCP_AI_FlowHub_Orders_Store::create_or_get(
			'KP-REFRESH',
			array(
				'payload'          => $this->payload( 'KP-REFRESH' ),
				'status'           => 'new',
				'flowhub_order_id' => 'fh-refresh',
				'sync_status'      => 'created',
			)
		);
		$id      = (int) $created['id'];

		$this->queue_token();
		$this->responses[] = array(
			'code' => 200,
			'body' => array( 'status' => 'ready' ),
		);
		$result            = WP_MCP_AI_FlowHub_Order_Service::refresh_status( $id, 'poll' );
		$this->assertIsArray( $result );
		$this->assertTrue( $result['changed'] );
		$this->assertSame( 'ready', $result['status'] );
		$this->assertSame( 'ready', WP_MCP_AI_FlowHub_Orders_Store::get( $id )['status'] );
		$this->assertContains( array( 'new', 'ready', 'poll' ), $this->status_events );

		// Already sold → non-regression.
		$this->responses[] = array(
			'code' => 200,
			'body' => array( 'status' => 'sold' ),
		);
		$sold              = WP_MCP_AI_FlowHub_Order_Service::refresh_status( $id, 'poll' );
		$this->assertTrue( $sold['changed'] );

		$this->responses[] = array(
			'code' => 200,
			'body' => array( 'status' => 'new' ),
		);
		$ignored           = WP_MCP_AI_FlowHub_Order_Service::refresh_status( $id, 'poll' );
		$this->assertFalse( $ignored['changed'] );
		$this->assertTrue( ! empty( $ignored['terminal_ignored'] ) );
		$this->assertSame( 'sold', WP_MCP_AI_FlowHub_Orders_Store::get( $id )['status'] );
		$this->assertTrue( WP_MCP_AI_FlowHub_Orders_Store::verify_chain( $id ) );
	}

	/**
	 * Reconcile dry-run makes no writes; live run matches by Flowhub ID and by ref flag.
	 */
	public function test_reconcile_matching_and_dry_run() {
		$local = WP_MCP_AI_FlowHub_Orders_Store::create_or_get(
			'KP-RECON-1',
			array(
				'payload'          => $this->payload( 'KP-RECON-1' ),
				'status'           => 'new',
				'flowhub_order_id' => 'fh-match-1',
				'sync_status'      => 'created',
				'location_ref'     => 'loc-1',
			)
		);
		$id    = (int) $local['id'];

		$remote = array(
			'code' => 200,
			'body' => array(
				'orders' => array(
					array(
						'id'     => 'fh-match-1',
						'status' => 'ready',
					),
				),
				'meta'   => array( 'total' => 1 ),
			),
		);

		$this->queue_token();
		$this->responses[] = $remote;
		$dry               = WP_MCP_AI_FlowHub_Order_Service::reconcile( 'loc-1', '', true );
		$this->assertIsArray( $dry );
		$this->assertTrue( $dry['dry_run'] );
		$this->assertSame( 1, $dry['fetched'] );
		$this->assertSame( 1, $dry['matched'] );
		$this->assertSame( 'new', WP_MCP_AI_FlowHub_Orders_Store::get( $id )['status'], 'Dry-run must not write.' );
		$request_url = end( $this->requests )['url'];
		$this->assertStringContainsString( '/v1/orders/findByLocationId/loc-1', $request_url );

		$this->responses[] = $remote;
		$live              = WP_MCP_AI_FlowHub_Order_Service::reconcile( 'loc-1', '', false );
		$this->assertSame( 1, $live['matched'] );
		$row = WP_MCP_AI_FlowHub_Orders_Store::get( $id );
		$this->assertSame( 'ready', $row['status'] );
		$this->assertSame( 'matched', $row['reconcile_state'] );
		$names = array_column( WP_MCP_AI_FlowHub_Orders_Store::get_events( $id ), 'event_name' );
		$this->assertContains( 'reconcile_match', $names );

		// Match by external_ref when the P0.11 flag is enabled.
		$by_ref = WP_MCP_AI_FlowHub_Orders_Store::create_or_get(
			'KP-REF-MATCH',
			array(
				'payload'      => $this->payload( 'KP-REF-MATCH' ),
				'status'       => 'new',
				'sync_status'  => 'needs_review',
				'location_ref' => 'loc-1',
			)
		);
		add_filter( 'wp_mcp_ai_flowhub_reconcile_match_by_ref', '__return_true' );
		$this->responses[] = array(
			'code' => 200,
			'body' => array(
				'orders' => array(
					array(
						'id'         => 'fh-ref-1',
						'status'     => 'ready',
						'externalId' => 'KP-REF-MATCH',
					),
				),
			),
		);
		$ref_result        = WP_MCP_AI_FlowHub_Order_Service::reconcile( 'loc-1', '', false );
		remove_filter( 'wp_mcp_ai_flowhub_reconcile_match_by_ref', '__return_true' );
		$this->assertSame( 1, $ref_result['matched'] );
		$ref_row = WP_MCP_AI_FlowHub_Orders_Store::get( (int) $by_ref['id'] );
		$this->assertSame( 'fh-ref-1', $ref_row['flowhub_order_id'] );
		$this->assertSame( 'reconciled', $ref_row['sync_status'] );
		$this->assertSame( 'ready', $ref_row['status'] );
	}

	/**
	 * Reconcile handles the real Orders v1 {total, orders} envelope, sends page/page_size/created_after and paginates by page.
	 */
	public function test_reconcile_real_orders_v1_envelope_and_pagination() {
		$local = WP_MCP_AI_FlowHub_Orders_Store::create_or_get(
			'KP-RECON-REAL',
			array(
				'payload'          => $this->payload( 'KP-RECON-REAL' ),
				'status'           => 'new',
				'flowhub_order_id' => '11111111-1111-4111-8111-111111111111',
				'sync_status'      => 'created',
				'location_ref'     => 'loc-real',
			)
		);

		$this->queue_token();
		$this->responses[] = array(
			'code' => 200,
			'body' => array(
				'total'  => 3,
				'orders' => array(
					array(
						'id'          => '11111111-1111-4111-8111-111111111111',
						'orderStatus' => 'sold',
						'createdAt'   => '2026-12-15T12:00:00Z',
					),
					array(
						'id'          => '22222222-2222-4222-8222-222222222222',
						'orderStatus' => 'sold',
						'createdAt'   => '2026-12-15T12:05:00Z',
					),
				),
			),
		);
		$this->responses[] = array(
			'code' => 200,
			'body' => array(
				'total'  => 3,
				'orders' => array(
					array(
						'id'          => '33333333-3333-4333-8333-333333333333',
						'orderStatus' => 'sold',
						'createdAt'   => '2026-12-15T12:10:00Z',
					),
				),
			),
		);

		$result = WP_MCP_AI_FlowHub_Order_Service::reconcile( 'loc-real', '2026-12-15 06:00:00', true );
		$this->assertIsArray( $result );
		$this->assertSame( 3, $result['fetched'] );
		$this->assertSame( 2, $result['pages'] );
		$this->assertSame( 1, $result['matched'] );

		$order_requests = array_values(
			array_filter(
				$this->requests,
				static function ( $req ) {
					return false !== strpos( $req['url'], '/v1/orders/findByLocationId/loc-real' );
				}
			)
		);
		$this->assertCount( 2, $order_requests );
		$this->assertStringContainsString( 'page=1', $order_requests[0]['url'] );
		$this->assertStringContainsString( 'page_size=200', $order_requests[0]['url'] );
		$this->assertStringContainsString( 'created_after=2026-12-15', $order_requests[0]['url'] );
		$this->assertStringContainsString( 'page=2', $order_requests[1]['url'] );
		$this->assertStringContainsString( 'page_size=200', $order_requests[1]['url'] );
	}

	/**
	 * Operator retry requires needs_review/failed and records an event.
	 */
	public function test_retry_now_requires_confirmable_state() {
		$created = WP_MCP_AI_FlowHub_Orders_Store::create_or_get(
			'KP-RETRY',
			array(
				'payload'     => $this->payload( 'KP-RETRY' ),
				'sync_status' => 'needs_review',
			)
		);
		$id      = (int) $created['id'];
		$this->assertTrue( WP_MCP_AI_FlowHub_Order_Service::retry_now( $id, 'cli' ) );
		$row = WP_MCP_AI_FlowHub_Orders_Store::get( $id );
		$this->assertSame( 'queued', $row['sync_status'] );
		$names = array_column( WP_MCP_AI_FlowHub_Orders_Store::get_events( $id ), 'event_name' );
		$this->assertContains( 'operator_resubmit_confirmed', $names );

		$again = WP_MCP_AI_FlowHub_Order_Service::retry_now( $id, 'cli' );
		$this->assertWPError( $again );
		$this->assertSame( 'wp_mcp_ai_flowhub_retry_not_allowed', $again->get_error_code() );
	}
}
