<?php
/**
 * Flowhub order postback controller tests.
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
require_once WP_MCP_AI_PRO_PATH . 'includes/rest/class-wp-mcp-ai-flowhub-order-postback-controller.php';

/**
 * Postback controller tests.
 */
class Test_FlowHub_Postback_Controller extends WP_UnitTestCase {

	/**
	 * Controller.
	 *
	 * @var WP_MCP_AI_FlowHub_Order_Postback_Controller
	 */
	protected $controller;

	/**
	 * Local order row ID.
	 *
	 * @var int
	 */
	protected $order_id;

	/**
	 * Secret used in tests.
	 *
	 * @var string
	 */
	protected $secret = 'test-postback-secret';

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		WP_MCP_AI_FlowHub_Orders_Store::install();
		$prefix = $GLOBALS['wpdb']->prefix;
		$GLOBALS['wpdb']->query( "DELETE FROM {$prefix}mcp_ai_flowhub_order_events" );
		$GLOBALS['wpdb']->query( "DELETE FROM {$prefix}mcp_ai_flowhub_orders" );

		delete_option( 'wp_mcp_ai_flowhub_order_settings' );
		WP_MCP_AI_FlowHub_Order_Settings::update(
			array(
				'order_ahead_enabled'        => '1',
				'postback_verification'      => 'hmac',
				'postback_secret'            => $this->secret,
				'postback_tolerance_seconds' => 300,
			)
		);

		$payload        = array(
			'externalCreatedAt' => '2026-12-16T15:04:05+00:00',
			'orderType'         => 'pickup',
			'customer'          => array(
				'firstName' => 'Test',
				'phone'     => '+18765550100',
			),
			'orderItems'        => array(
				array(
					'productId'         => 'prod-1',
					'quantityPurchased' => 1,
				),
			),
		);
		$created        = WP_MCP_AI_FlowHub_Orders_Store::create_or_get(
			'KP-PB-1',
			array(
				'payload'          => $payload,
				'status'           => 'new',
				'flowhub_order_id' => 'fh-pb-1',
				'sync_status'      => 'created',
			)
		);
		$this->order_id = (int) $created['id'];

		$this->controller       = new WP_MCP_AI_FlowHub_Order_Postback_Controller();
		$_SERVER['REMOTE_ADDR'] = '203.0.113.' . wp_rand( 1, 250 );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( 'wp_mcp_ai_flowhub_order_settings' );
		parent::tearDown();
	}

	/**
	 * Build a REST request.
	 *
	 * @param string $body Body.
	 * @return WP_REST_Request
	 */
	protected function make_request( $body ) {
		$request = new WP_REST_Request( 'POST', '/mcp-ai-pro/v1/flowhub/order-postback' );
		$request->set_body( $body );
		return $request;
	}

	/**
	 * Sign a request with Standard Webhooks headers.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $body    Body.
	 * @param string          $id      Webhook ID.
	 * @param int             $ts      Timestamp.
	 * @param string          $secret  Secret.
	 * @return void
	 */
	protected function sign_standard( $request, $body, $id, $ts, $secret = '' ) {
		$secret = '' !== $secret ? $secret : $this->secret;
		$sig    = base64_encode( hash_hmac( 'sha256', $id . '.' . $ts . '.' . $body, $secret, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Standard Webhooks HMAC signature encoding for the test request.
		$request->set_header( 'webhook-id', $id );
		$request->set_header( 'webhook-timestamp', (string) $ts );
		$request->set_header( 'webhook-signature', 'v1,' . $sig );
	}

	/**
	 * Valid HMAC postback is accepted, records a hash-only event, schedules a pull,
	 * never trusts the body status and dedupes replays.
	 */
	public function test_valid_hmac_verify_then_pull_and_replay_dedupe() {
		$body = wp_json_encode(
			array(
				'orderId' => 'fh-pb-1',
				'status'  => 'delivered',
				'note'    => 'jane@example.com should never be stored',
			)
		);
		$id   = 'msg_' . wp_generate_uuid4();
		$ts   = time();

		$request = $this->make_request( $body );
		$this->sign_standard( $request, $body, $id, $ts );
		$this->assertTrue( $this->controller->verify_request( $request ) );

		$response = $this->controller->handle( $request );
		$this->assertInstanceOf( 'WP_REST_Response', $response );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'received' => true ), $response->get_data() );

		// Body status is never applied directly.
		$this->assertSame( 'new', WP_MCP_AI_FlowHub_Orders_Store::get( $this->order_id )['status'] );

		$events = WP_MCP_AI_FlowHub_Orders_Store::get_events( $this->order_id );
		$this->assertCount( 1, $events );
		$this->assertSame( 'postback_received', $events[0]['event_name'] );
		$event_json = wp_json_encode( $events[0]['data'] );
		$this->assertStringNotContainsString( 'jane@example.com', $event_json );
		$this->assertStringNotContainsString( 'delivered', $event_json );
		$this->assertArrayHasKey( 'payload_hash', $events[0]['data'] );

		$scheduled = function_exists( 'as_has_scheduled_action' ) && function_exists( 'as_schedule_single_action' )
			? as_has_scheduled_action( WP_MCP_AI_FlowHub_Order_Service::HOOK_PULL, array( 'fh-pb-1' ), WP_MCP_AI_FlowHub_Order_Service::GROUP )
			: wp_next_scheduled( WP_MCP_AI_FlowHub_Order_Service::HOOK_PULL, array( 'fh-pb-1' ) );
		$this->assertNotEmpty( $scheduled, 'Async status pull must be scheduled.' );

		// Replay of the same webhook-id is accepted but not processed twice.
		$replay_req = $this->make_request( $body );
		$this->sign_standard( $replay_req, $body, $id, time() );
		$this->assertTrue( $this->controller->verify_request( $replay_req ) );
		$replay_resp = $this->controller->handle( $replay_req );
		$this->assertSame( 200, $replay_resp->get_status() );
		$this->assertCount( 1, WP_MCP_AI_FlowHub_Orders_Store::get_events( $this->order_id ) );
	}

	/**
	 * Stale timestamps and bad signatures are rejected without state changes.
	 */
	public function test_hmac_rejections() {
		$body = wp_json_encode(
			array(
				'orderId' => 'fh-pb-1',
				'status'  => 'ready',
			)
		);

		$stale = $this->make_request( $body );
		$this->sign_standard( $stale, $body, 'msg_stale', time() - 1000 );
		$res = $this->controller->verify_request( $stale );
		$this->assertWPError( $res );
		$this->assertSame( 'wp_mcp_ai_flowhub_postback_stale', $res->get_error_code() );
		$this->assertSame( 401, $res->get_error_data()['status'] );

		$bad = $this->make_request( $body );
		$this->sign_standard( $bad, $body, 'msg_bad', time(), 'wrong-secret' );
		$res = $this->controller->verify_request( $bad );
		$this->assertWPError( $res );
		$this->assertSame( 'wp_mcp_ai_flowhub_postback_unauthorized', $res->get_error_code() );

		$missing = $this->make_request( $body );
		$res     = $this->controller->verify_request( $missing );
		$this->assertWPError( $res );

		// Signature value without the Standard Webhooks v1 prefix is rejected.
		$no_prefix = $this->make_request( $body );
		$ts        = time();
		$id        = 'msg_no_prefix';
		$raw_sig   = base64_encode( hash_hmac( 'sha256', $id . '.' . $ts . '.' . $body, $this->secret, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Standard Webhooks HMAC signature encoding for the test request.
		$no_prefix->set_header( 'webhook-id', $id );
		$no_prefix->set_header( 'webhook-timestamp', (string) $ts );
		$no_prefix->set_header( 'webhook-signature', $raw_sig );
		$res = $this->controller->verify_request( $no_prefix );
		$this->assertWPError( $res );
		$this->assertSame( 'wp_mcp_ai_flowhub_postback_unauthorized', $res->get_error_code() );

		// A replay marker in the body cannot bypass verification.
		$bypass = $this->make_request(
			wp_json_encode(
				array(
					'orderId'         => 'fh-pb-1',
					'_flowhub_replay' => 1,
				)
			)
		);
		$res    = $this->controller->verify_request( $bypass );
		$this->assertWPError( $res );

		$this->assertSame( 'new', WP_MCP_AI_FlowHub_Orders_Store::get( $this->order_id )['status'] );
	}

	/**
	 * Custom X-Flowhub-Signature header over timestamp.body is accepted.
	 */
	public function test_custom_flowhub_signature_header() {
		$body = wp_json_encode(
			array(
				'orderId' => 'fh-pb-1',
				'status'  => 'ready',
			)
		);
		$ts   = time();
		$sig  = hash_hmac( 'sha256', $ts . '.' . $body, $this->secret );

		$request = $this->make_request( $body );
		$request->set_header( 'x-flowhub-timestamp', (string) $ts );
		$request->set_header( 'x-flowhub-signature', 'sha256=' . $sig );
		$this->assertTrue( $this->controller->verify_request( $request ) );
	}

	/**
	 * Token mode: valid token passes, wrong token fails, malformed JSON → 400.
	 */
	public function test_token_mode_and_malformed_json() {
		WP_MCP_AI_FlowHub_Order_Settings::update( array( 'postback_verification' => 'token' ) );
		$this->controller = new WP_MCP_AI_FlowHub_Order_Postback_Controller();

		$request = $this->make_request( '{not-json' );
		$request->set_param( 'token', $this->secret );
		$this->assertTrue( $this->controller->verify_request( $request ) );
		$res = $this->controller->handle( $request );
		$this->assertWPError( $res );
		$this->assertSame( 'wp_mcp_ai_flowhub_invalid_json', $res->get_error_code() );
		$this->assertSame( 400, $res->get_error_data()['status'] );

		$wrong = $this->make_request( wp_json_encode( array( 'orderId' => 'fh-pb-1' ) ) );
		$wrong->set_param( 'token', 'nope' );
		$res = $this->controller->verify_request( $wrong );
		$this->assertWPError( $res );
		$this->assertSame( 403, $res->get_error_data()['status'] );

		$missing = $this->make_request( wp_json_encode( array( 'orderId' => 'fh-pb-1' ) ) );
		$res     = $this->controller->verify_request( $missing );
		$this->assertWPError( $res );

		$header_token = $this->make_request( wp_json_encode( array( 'orderId' => 'fh-pb-1' ) ) );
		$header_token->set_header( 'x-flowhub-token', $this->secret );
		$this->assertTrue( $this->controller->verify_request( $header_token ) );
	}

	/**
	 * Missing orderId → 400; oversized body → 413; rate limit → 429.
	 */
	public function test_missing_order_id_oversize_and_rate_limit() {
		WP_MCP_AI_FlowHub_Order_Settings::update( array( 'postback_verification' => 'token' ) );
		$this->controller = new WP_MCP_AI_FlowHub_Order_Postback_Controller();

		$missing = $this->make_request( wp_json_encode( array( 'status' => 'ready' ) ) );
		$missing->set_param( 'token', $this->secret );
		$this->assertTrue( $this->controller->verify_request( $missing ) );
		$res = $this->controller->handle( $missing );
		$this->assertWPError( $res );
		$this->assertSame( 'wp_mcp_ai_flowhub_missing_order_id', $res->get_error_code() );
		$this->assertSame( 400, $res->get_error_data()['status'] );

		$_SERVER['REMOTE_ADDR'] = '198.51.100.' . wp_rand( 1, 250 );
		$big                    = $this->make_request( str_repeat( 'a', 65537 ) );
		$big->set_param( 'token', $this->secret );
		$res = $this->controller->verify_request( $big );
		$this->assertWPError( $res );
		$this->assertSame( 'wp_mcp_ai_flowhub_payload_too_large', $res->get_error_code() );
		$this->assertSame( 413, $res->get_error_data()['status'] );

		$_SERVER['REMOTE_ADDR'] = '198.51.100.77';
		add_filter( 'wp_mcp_ai_flowhub_postback_rate_limit', '__return_zero' );
		$limited = $this->make_request( wp_json_encode( array( 'orderId' => 'fh-pb-1' ) ) );
		$limited->set_param( 'token', 'wrong-token' );
		$res = $this->controller->verify_request( $limited );
		remove_filter( 'wp_mcp_ai_flowhub_postback_rate_limit', '__return_zero' );
		$this->assertWPError( $res );
		$this->assertSame( 'wp_mcp_ai_flowhub_rate_limited', $res->get_error_code() );
		$this->assertSame( 429, $res->get_error_data()['status'] );

		// Valid callbacks are exempt from the failure budget even when it is zero.
		$_SERVER['REMOTE_ADDR'] = '198.51.100.78';
		add_filter( 'wp_mcp_ai_flowhub_postback_rate_limit', '__return_zero' );
		$ok = $this->make_request( wp_json_encode( array( 'orderId' => 'fh-pb-1' ) ) );
		$ok->set_param( 'token', $this->secret );
		$this->assertTrue( $this->controller->verify_request( $ok ) );
		remove_filter( 'wp_mcp_ai_flowhub_postback_rate_limit', '__return_zero' );
	}

	/**
	 * Route is registered with a verification permission callback (never __return_true).
	 */
	public function test_route_registered_with_verification_callback() {
		// rest_api_init may already have fired earlier in the suite (before this
		// test's controller hooked itself), so fire the action again to let the
		// controller register its route on the server.
		$server = rest_get_server();
		do_action( 'rest_api_init', $server );

		$routes = $server->get_routes();
		$this->assertArrayHasKey( '/mcp-ai-pro/v1/flowhub/order-postback', $routes );
		$route = $routes['/mcp-ai-pro/v1/flowhub/order-postback'][0];
		$this->assertNotSame( '__return_true', $route['permission_callback'] );
		$this->assertNotSame( '', $route['permission_callback'] );
	}
}
