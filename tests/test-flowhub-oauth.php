<?php
/**
 * FlowHub OAuth2 token lifecycle tests.
 *
 * @package WP_MCP_AI_Pro
 * @since   2.5.0
 */

require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-settings.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-oauth.php';

/**
 * OAuth tests.
 */
class Test_FlowHub_OAuth extends WP_UnitTestCase {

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
	 * Baseline count of callbacks registered on http_api_curl (the base plugin
	 * registers persistent network/interface hooks there).
	 *
	 * @var int
	 */
	protected $curl_hook_baseline = 0;

	/**
	 * Set up mocks.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->requests           = array();
		$this->responses          = array();
		$this->curl_hook_baseline = $this->http_api_curl_hook_count();
		update_option(
			'wp_mcp_ai_flowhub_order_settings',
			array_merge( WP_MCP_AI_FlowHub_Order_Settings::defaults(), array( 'order_ahead_enabled' => true ) )
		);
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		delete_option( 'wp_mcp_ai_flowhub_order_settings' );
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
	 * Mock HTTP callback.
	 *
	 * @param false|array $pre  Preempt value.
	 * @param array       $args Request args.
	 * @param string      $url  URL.
	 * @return array|WP_Error
	 */
	public function mock_http( $pre, $args, $url ) {
		$this->requests[] = array(
			'url'               => $url,
			'args'              => $args,
			'proxy_hook_active' => $this->http_api_curl_hook_count() > $this->curl_hook_baseline,
		);
		if ( empty( $this->responses ) ) {
			return new WP_Error( 'http_request_failed', 'No mock response queued.' );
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
	 * Config for tests.
	 *
	 * @param array $overrides Overrides.
	 * @return array
	 */
	protected function config( array $overrides = array() ) {
		return array_merge(
			array(
				'token_url'     => 'https://flowhub.auth0.com/oauth/token',
				'client_id'     => 'test-client-id',
				'client_secret' => 'test-client-secret',
				'audience'      => 'https://api.flowhub.co',
				'auth_style'    => 'body',
				'proxy_url'     => '',
				'proxy_auth'    => '',
			),
			$overrides
		);
	}

	/**
	 * Valid token response is cached encrypted and reused.
	 */
	public function test_token_is_cached_encrypted_and_reused() {
		$this->responses[] = array(
			'code' => 200,
			'body' => array(
				'access_token' => 'tok-abcdef1234567890',
				'expires_in'   => 3600,
				'token_type'   => 'Bearer',
			),
		);
		$config            = $this->config();

		$first = WP_MCP_AI_FlowHub_OAuth::get_token( false, $config );
		$this->assertSame( 'tok-abcdef1234567890', $first );
		$this->assertCount( 1, $this->requests );
		$this->assertSame( 'https://flowhub.auth0.com/oauth/token', $this->requests[0]['url'] );

		$second = WP_MCP_AI_FlowHub_OAuth::get_token( false, $config );
		$this->assertSame( 'tok-abcdef1234567890', $second );
		$this->assertCount( 1, $this->requests, 'Second call must hit the cache.' );

		$key    = WP_MCP_AI_FlowHub_OAuth::token_transient_key( $config );
		$cached = get_transient( $key );
		$this->assertIsArray( $cached );
		$this->assertNotSame( 'tok-abcdef1234567890', $cached['token'], 'Token must be encrypted at rest.' );
		$this->assertGreaterThan( time() + 3000, (int) $cached['expires_at'] );
	}

	/**
	 * Expires_in under 60 seconds clamps the cache lifetime to at least 60.
	 */
	public function test_expires_in_clamped_to_minimum() {
		$this->responses[] = array(
			'code' => 200,
			'body' => array(
				'access_token' => 'short-lived-token',
				'expires_in'   => 30,
			),
		);
		$config            = $this->config();
		$token             = WP_MCP_AI_FlowHub_OAuth::get_token( true, $config );
		$this->assertSame( 'short-lived-token', $token );
		$cached = get_transient( WP_MCP_AI_FlowHub_OAuth::token_transient_key( $config ) );
		$this->assertGreaterThanOrEqual( time() + 55, (int) $cached['expires_at'] );
		$this->assertLessThanOrEqual( time() + 65, (int) $cached['expires_at'] );
	}

	/**
	 * An expired cached token triggers a refresh.
	 */
	public function test_expired_cached_token_refreshes() {
		$config = $this->config();
		set_transient(
			WP_MCP_AI_FlowHub_OAuth::token_transient_key( $config ),
			array(
				'token'      => WP_MCP_AI_FlowHub_Order_Settings::encrypt_secret( 'old-token' ),
				'expires_at' => time() - 10,
			),
			60
		);
		$this->responses[] = array(
			'code' => 200,
			'body' => array(
				'access_token' => 'new-token',
				'expires_in'   => 3600,
			),
		);
		$token             = WP_MCP_AI_FlowHub_OAuth::get_token( false, $config );
		$this->assertSame( 'new-token', $token );
		$this->assertCount( 1, $this->requests );
	}

	/**
	 * With a lock held and a token already cached, a second caller waits/returns cache.
	 */
	public function test_single_flight_returns_cached_token_while_locked() {
		$config = $this->config();
		$slot   = substr( hash( 'sha256', $config['token_url'] . '|' . $config['client_id'] . '|' . $config['audience'] ), 0, 32 );
		set_transient(
			WP_MCP_AI_FlowHub_OAuth::token_transient_key( $config ),
			array(
				'token'      => WP_MCP_AI_FlowHub_Order_Settings::encrypt_secret( 'cached-token' ),
				'expires_at' => time() + 3600,
			),
			3600
		);
		add_option( 'mcp_ai_flowhub_oauth_lock_' . $slot, time(), '', 'no' );

		$token = WP_MCP_AI_FlowHub_OAuth::get_token( false, $config );
		$this->assertSame( 'cached-token', $token );
		$this->assertCount( 0, $this->requests );

		delete_option( 'mcp_ai_flowhub_oauth_lock_' . $slot );
	}

	/**
	 * A lock with no cache times out with a sanitised auth error and no HTTP call.
	 */
	public function test_lock_conflict_times_out() {
		$config = $this->config();
		$slot   = substr( hash( 'sha256', $config['token_url'] . '|' . $config['client_id'] . '|' . $config['audience'] ), 0, 32 );
		add_option( 'mcp_ai_flowhub_oauth_lock_' . $slot, time(), '', 'no' );
		add_filter( 'wp_mcp_ai_flowhub_oauth_lock_wait_ms', '__return_zero' );

		$result = WP_MCP_AI_FlowHub_OAuth::get_token( false, $config );
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_flowhub_auth_failed', $result->get_error_code() );
		$this->assertCount( 0, $this->requests );

		remove_filter( 'wp_mcp_ai_flowhub_oauth_lock_wait_ms', '__return_zero' );
		delete_option( 'mcp_ai_flowhub_oauth_lock_' . $slot );
	}

	/**
	 * Proxy hook is active during the request and removed afterwards (success and failure).
	 */
	public function test_proxy_hook_cleanup() {
		$config            = $this->config( array( 'proxy_url' => 'http://proxy.example:8080' ) );
		$this->responses[] = array(
			'code' => 200,
			'body' => array(
				'access_token' => 'proxy-token',
				'expires_in'   => 3600,
			),
		);
		WP_MCP_AI_FlowHub_OAuth::get_token( true, $config );
		$this->assertTrue( $this->requests[0]['proxy_hook_active'] );
		$this->assertSame( $this->curl_hook_baseline, $this->http_api_curl_hook_count(), 'Proxy hook must be removed after a success.' );

		WP_MCP_AI_FlowHub_OAuth::invalidate( $config );
		$this->responses[] = new WP_Error( 'http_request_failed', 'timeout' );
		$fail              = WP_MCP_AI_FlowHub_OAuth::get_token( true, $config );
		$this->assertWPError( $fail );
		$this->assertSame( $this->curl_hook_baseline, $this->http_api_curl_hook_count(), 'Proxy hook must be removed after a failure.' );
	}

	/**
	 * Failed token requests are negatively cached and redact the secret.
	 */
	public function test_negative_cache_and_redaction() {
		$config            = $this->config();
		$this->responses[] = array(
			'code' => 401,
			'body' => array(
				'error'             => 'access_denied',
				'error_description' => 'Bad client_secret test-client-secret for client test-client-id',
			),
		);

		$first = WP_MCP_AI_FlowHub_OAuth::get_token( true, $config );
		$this->assertWPError( $first );
		$this->assertSame( 'wp_mcp_ai_flowhub_auth_failed', $first->get_error_code() );
		$this->assertStringNotContainsString( 'test-client-secret', $first->get_error_message() );
		$this->assertCount( 1, $this->requests );

		$second = WP_MCP_AI_FlowHub_OAuth::get_token( false, $config );
		$this->assertWPError( $second );
		$this->assertCount( 1, $this->requests, 'Negative cache must suppress the second request.' );
	}

	/**
	 * Invalidating clears the cached token.
	 */
	public function test_invalidate_clears_cache() {
		$config            = $this->config();
		$this->responses[] = array(
			'code' => 200,
			'body' => array(
				'access_token' => 'tok-1',
				'expires_in'   => 3600,
			),
		);
		$this->assertSame( 'tok-1', WP_MCP_AI_FlowHub_OAuth::get_token( true, $config ) );
		WP_MCP_AI_FlowHub_OAuth::invalidate( $config );
		$this->assertFalse( get_transient( WP_MCP_AI_FlowHub_OAuth::token_transient_key( $config ) ) );

		$this->responses[] = array(
			'code' => 200,
			'body' => array(
				'access_token' => 'tok-2',
				'expires_in'   => 3600,
			),
		);
		$this->assertSame( 'tok-2', WP_MCP_AI_FlowHub_OAuth::get_token( false, $config ) );
		$this->assertCount( 2, $this->requests );
	}
}
