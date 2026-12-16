<?php
/**
 * FlowHub Order Ahead transport tests (mocked HTTP).
 *
 * @package WP_MCP_AI_Pro
 * @since   2.5.0
 */

require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-settings.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-oauth.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-payload.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-transport.php';

/**
 * Order Ahead transport tests.
 */
class Test_FlowHub_Order_Ahead_Client extends WP_UnitTestCase {

	/**
	 * Recorded HTTP requests.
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
	 * Baseline count of callbacks registered on http_api_curl (the base plugin
	 * registers persistent network/interface hooks there).
	 *
	 * @var int
	 */
	protected $curl_hook_baseline = 0;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->requests           = array();
		$this->responses          = array();
		$this->curl_hook_baseline = $this->http_api_curl_hook_count();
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
		delete_option( 'wp_mcp_ai_flowhub_order_settings' );
		delete_option( 'wp_mcp_ai_flowhub_toolkit_settings' );
		parent::tearDown();
	}

	/**
	 * Count callbacks currently registered on the http_api_curl hook.
	 *
	 * @return int
	 */
	protected function http_api_curl_hook_count() {
		global $wp_filter;
		$count = 0;
		if ( isset( $wp_filter['http_api_curl'] ) && ! empty( $wp_filter['http_api_curl']->callbacks ) ) {
			foreach ( $wp_filter['http_api_curl']->callbacks as $callbacks ) {
				$count += count( $callbacks );
			}
		}
		return $count;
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
			'url'               => $url,
			'method'            => isset( $args['method'] ) ? $args['method'] : 'GET',
			'args'              => $args,
			'proxy_hook_active' => $this->http_api_curl_hook_count() > $this->curl_hook_baseline,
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
	 * Queue a token response.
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
	 * Create order sends POST with bearer token and JSON body.
	 */
	public function test_create_order_ahead_request_shape() {
		$payload = WP_MCP_AI_FlowHub_Order_Payload::from_input(
			array(
				'external_ref' => 'KP-261216-AB12',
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
		$this->assertIsArray( $payload );

		$this->queue_token( 'tok-create' );
		$this->responses[] = array(
			'code' => 200,
			'body' => array(
				'customerExternalId' => 'KP-261216-AB12',
				'orderId'            => 'fh-order-0001',
				'status'             => 'new',
			),
		);

		$transport = new WP_MCP_AI_FlowHub_Order_Transport();
		$result    = $transport->create_order_ahead( $payload );

		$this->assertIsArray( $result );
		$this->assertSame( 'fh-order-0001', $result['orderId'] );
		$this->assertCount( 2, $this->requests );

		$create = $this->requests[1];
		$this->assertSame( 'POST', $create['method'] );
		$this->assertSame( 'https://api.flowhub.co/order-ahead/v0/create', $create['url'] );
		$this->assertSame( 'Bearer tok-create', $create['args']['headers']['Authorization'] );
		$sent = json_decode( $create['args']['body'], true );
		$this->assertSame( 'pickup', $sent['orderType'] );
		$this->assertSame( '+18765551234', $sent['customer']['phone'] );
		$this->assertSame( 'prod-1', $sent['orderItems'][0]['productId'] );
	}

	/**
	 * A 401 refreshes the token once and retries once.
	 */
	public function test_401_refreshes_once_and_retries() {
		$this->queue_token( 'tok-old' );
		$this->responses[] = array(
			'code' => 401,
			'body' => array( 'message' => 'jwt expired' ),
		);
		$this->queue_token( 'tok-new' );
		$this->responses[] = array(
			'code' => 200,
			'body' => array(
				'orderId' => 'fh-1',
				'status'  => 'new',
			),
		);

		$transport = new WP_MCP_AI_FlowHub_Order_Transport();
		$result    = $transport->get_order_status( 'fh-1' );
		$this->assertIsArray( $result );
		$this->assertSame( 'fh-1', $result['orderId'] );

		$this->assertCount( 4, $this->requests );
		$this->assertSame( 'https://auth.test/oauth/token', $this->requests[0]['url'] );
		$this->assertSame( 'Bearer tok-old', $this->requests[1]['args']['headers']['Authorization'] );
		$this->assertSame( 'https://auth.test/oauth/token', $this->requests[2]['url'] );
		$this->assertSame( 'Bearer tok-new', $this->requests[3]['args']['headers']['Authorization'] );
		$this->assertStringContainsString( '/order-ahead/v0/orderStatus/fh-1', $this->requests[3]['url'] );
	}

	/**
	 * A second 401 after refresh returns auth_failed with no further attempts.
	 */
	public function test_second_401_is_auth_failed() {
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

		$transport = new WP_MCP_AI_FlowHub_Order_Transport();
		$result    = $transport->get_order_status( 'fh-2' );
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_flowhub_auth_failed', $result->get_error_code() );
		$status_requests = array_filter(
			$this->requests,
			function ( $req ) {
				return false !== strpos( $req['url'], 'orderStatus' );
			}
		);
		$this->assertCount( 2, $status_requests, 'Only one retry after the refresh.' );
	}

	/**
	 * Error classification: 429, 5xx, 4xx, transport errors.
	 */
	public function test_error_classification() {
		$transport = new WP_MCP_AI_FlowHub_Order_Transport();
		$payload   = array(
			'externalCreatedAt' => '2026-12-16T15:04:05+00:00',
			'customer'          => array( 'firstName' => 'Jane' ),
			'orderItems'        => array(
				array(
					'productId'         => 'p',
					'quantityPurchased' => 1,
				),
			),
		);

		// 429 with Retry-After.
		$this->queue_token();
		$this->responses[] = array(
			'code'    => 429,
			'headers' => array( 'retry-after' => '120' ),
			'body'    => array( 'message' => 'slow down' ),
		);
		$rate              = $transport->create_order_ahead( $payload );
		$this->assertWPError( $rate );
		$this->assertSame( 'wp_mcp_ai_flowhub_rate_limited', $rate->get_error_code() );
		$this->assertSame( 120, $rate->get_error_data()['retry_after'] );

		// 503 ambiguous.
		$this->responses[] = array(
			'code' => 503,
			'body' => array( 'message' => 'unavailable' ),
		);
		$unavailable       = $transport->create_order_ahead( $payload );
		$this->assertWPError( $unavailable );
		$this->assertSame( 'wp_mcp_ai_flowhub_unavailable', $unavailable->get_error_code() );
		$this->assertTrue( ! empty( $unavailable->get_error_data()['ambiguous'] ) );

		// 422 validation.
		$this->responses[] = array(
			'code' => 422,
			'body' => array( 'message' => 'invalid product' ),
		);
		$validation        = $transport->create_order_ahead( $payload );
		$this->assertWPError( $validation );
		$this->assertSame( 'wp_mcp_ai_flowhub_validation', $validation->get_error_code() );
		$this->assertStringContainsString( 'invalid product', $validation->get_error_message() );

		// Network error ambiguous.
		$this->responses[] = new WP_Error( 'http_request_failed', 'cURL error 28: timeout' );
		$network           = $transport->create_order_ahead( $payload );
		$this->assertWPError( $network );
		$this->assertSame( 'wp_mcp_ai_flowhub_unavailable', $network->get_error_code() );
		$this->assertTrue( ! empty( $network->get_error_data()['ambiguous'] ) );
	}

	/**
	 * Check_connection calls only verified endpoints and returns structured output.
	 */
	public function test_check_connection_uses_verified_endpoints_only() {
		// Disable OAuth so the check uses legacy + v1 key reads only.
		WP_MCP_AI_FlowHub_Order_Settings::update(
			array(
				'oauth_enabled'       => '0',
				'oauth_client_id'     => '',
				'oauth_client_secret' => '',
			)
		);
		$this->responses[] = array(
			'code' => 200,
			'body' => array( 'data' => array() ),
		);
		$this->responses[] = array(
			'code' => 200,
			'body' => array( 'data' => array() ),
		);

		$transport = WP_MCP_AI_FlowHub_Order_Transport::from_settings();
		$result    = $transport->check_connection();

		$this->assertIsArray( $result );
		foreach ( array( 'ok', 'legacy', 'orders_v1', 'oauth', 'proxy', 'message' ) as $key ) {
			$this->assertArrayHasKey( $key, $result );
		}
		$this->assertTrue( $result['legacy']['ok'] );
		$this->assertTrue( $result['orders_v1']['ok'] );
		$this->assertCount( 2, $this->requests );
		$this->assertSame( 'https://api.flowhub.co/v0/locations/loc-1/inventoryNonZero?limit=1', $this->requests[0]['url'] );
		$this->assertSame( 'https://api.flowhub.co/v1/customers?limit=1', $this->requests[1]['url'] );
		$this->assertSame( 'legacy-client', $this->requests[0]['args']['headers']['clientId'] );
		$this->assertSame( 'legacy-key', $this->requests[0]['args']['headers']['key'] );
	}

	/**
	 * Api_root_url derivation from standard and custom base URLs.
	 */
	public function test_api_root_url_derivation() {
		$t1 = new WP_MCP_AI_FlowHub_Order_Transport( '', '', 'https://api.flowhub.co/v0/' );
		$this->assertSame( 'https://api.flowhub.co/', $t1->api_root_url() );
		$this->assertSame( 'https://api.flowhub.co/v1/', $t1->business_base_url() );

		$t2 = new WP_MCP_AI_FlowHub_Order_Transport( '', '', 'https://proxy.example.test/flowhub/v0/' );
		$this->assertSame( 'https://proxy.example.test/flowhub/', $t2->api_root_url() );

		$t3 = new WP_MCP_AI_FlowHub_Order_Transport( '', '', 'https://api.flowhub.co/' );
		$this->assertSame( 'https://api.flowhub.co/', $t3->api_root_url() );
	}

	/**
	 * Proxy hook is present only during requests.
	 */
	public function test_proxy_hook_lifecycle() {
		$transport         = new WP_MCP_AI_FlowHub_Order_Transport( 'legacy-client', 'legacy-key', 'https://api.flowhub.co/v0/', null, 'loc-1', 'http://proxy.example:8080', 'user:pass' );
		$this->responses[] = array(
			'code' => 500,
			'body' => array( 'message' => 'err' ),
		);

		$result = $transport->request_json( 'GET', 'v1/customers', null, 'key', array( 'query' => array( 'limit' => 1 ) ) );
		$this->assertWPError( $result );
		$this->assertTrue( $this->requests[0]['proxy_hook_active'] );
		$this->assertSame( $this->curl_hook_baseline, $this->http_api_curl_hook_count() );
	}
}
