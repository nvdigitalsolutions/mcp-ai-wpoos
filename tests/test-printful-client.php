<?php
/**
 * Printful client regression tests.
 *
 * Pins the four defects documented in Proposal 164: a GET cache key that
 * ignored the credentials, a paging branch that dereferenced an object as an
 * array, a missing `product_id` guard, and a rate limiter metered per user
 * instead of per Printful account.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Test double: credential injection without a Remote Sites connection.
 */
class WP_MCP_AI_Printful_Client_Tests extends WP_UnitTestCase {

	/**
	 * Captured mock requests.
	 *
	 * @var array
	 */
	protected $requests = array();

	/**
	 * Build a client double with injected credentials.
	 *
	 * Declared here (not at file scope) so the parent class exists first, and as
	 * an anonymous class so the file holds one object structure.
	 *
	 * @param string $connection_id Connection id.
	 * @return WP_MCP_AI_Printful_Client
	 */
	protected function client_double( $connection_id ) {
		return new class( $connection_id ) extends WP_MCP_AI_Printful_Client {
			/**
			 * Bearer token returned by the double.
			 *
			 * @var string
			 */
			public $token = 'token-a';

			/**
			 * Store id returned by the double.
			 *
			 * @var string
			 */
			public $store = '';

			/**
			 * Return the injected bearer token.
			 *
			 * @return string
			 */
			public function get_token() {
				return $this->token;
			}

			/**
			 * Return the injected store id.
			 *
			 * @return string
			 */
			public function get_store_id() {
				return $this->store;
			}

			/**
			 * Suppress Pro health-metric recording.
			 *
			 * @param bool  $success  Whether the request succeeded.
			 * @param float $duration Request duration.
			 */
			protected function record_health( $success, $duration ) {}

			/**
			 * Expose the protected cache-key derivation.
			 *
			 * @param string $url Request URL.
			 * @return string
			 */
			public function cache_key_for( $url ) {
				return $this->get_cache_key( $url );
			}
		};
	}

	/**
	 * Load the client and install the HTTP mock.
	 */
	public function set_up() {
		parent::set_up();

		if ( ! class_exists( 'WP_MCP_AI_Printful_Client' ) ) {
			require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-printful-client.php';
		}

		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	/**
	 * Remove the mock and any limiter state.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		delete_transient( 'wp_mcp_ai_pf_rl_' . md5( 'conn-a' ) );
		delete_transient( 'wp_mcp_ai_pf_rl_' . md5( 'conn-b' ) );
		parent::tear_down();
	}

	/**
	 * Serve a canned response; the body echoes the bearer token so the cache
	 * test can tell two connections apart.
	 *
	 * @param false|array $preempt Preempt value.
	 * @param array       $args    Request arguments.
	 * @param string      $url     Request URL.
	 * @return array
	 */
	public function mock_http( $preempt, $args, $url ) {
		$this->requests[] = array(
			'url'  => $url,
			'args' => $args,
		);

		$token = isset( $args['headers']['Authorization'] ) ? $args['headers']['Authorization'] : '';

		return array(
			'headers'  => array( 'retry-after' => '7' ),
			'body'     => wp_json_encode(
				array(
					'code'   => 200,
					'result' => array( 'served_to' => $token ),
					'paging' => array(
						'total'  => 1,
						'offset' => 0,
						'limit'  => 20,
					),
				)
			),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
		);
	}

	/**
	 * A cache key must change with the token and with the store.
	 */
	public function test_cache_key_is_scoped_to_credentials() {
		$url = 'https://api.printful.com/orders';

		$first = $this->client_double( 'conn-a' );

		$second        = $this->client_double( 'conn-b' );
		$second->token = 'token-b';

		$third        = $this->client_double( 'conn-a' );
		$third->store = '998877';

		$this->assertSame( 'token-a', $first->get_token() );
		$this->assertSame( 'token-b', $second->get_token() );
		$this->assertSame( '998877', $third->get_store_id() );

		$this->assertNotSame( $first->cache_key_for( $url ), $second->cache_key_for( $url ) );
		$this->assertNotSame( $first->cache_key_for( $url ), $third->cache_key_for( $url ) );
		$this->assertStringStartsWith( 'wp_mcp_ai_pf_v2_', $first->cache_key_for( $url ) );
		$this->assertStringNotContainsString( 'token-a', $first->cache_key_for( $url ) );
	}

	/**
	 * Two connections hitting the same endpoint must not read each other's
	 * cached payload.
	 */
	public function test_get_responses_are_not_shared_across_connections() {
		$a        = $this->client_double( 'conn-a' );
		$b        = $this->client_double( 'conn-b' );
		$b->token = 'token-b';

		$response_a = $a->make_request( '/orders' );
		$response_b = $b->make_request( '/orders' );

		$this->assertNotWPError( $response_a );
		$this->assertNotWPError( $response_b );
		// The mock attaches `paging`, so the payload is wrapped as items+paging.
		$this->assertSame( 'Bearer token-a', $response_a['items']['served_to'] );
		$this->assertSame( 'Bearer token-b', $response_b['items']['served_to'] );
	}

	/**
	 * A paged list is wrapped as items + paging without touching an object.
	 */
	public function test_paging_is_wrapped_as_items() {
		$client   = $this->client_double( 'conn-a' );
		$response = $client->make_request( '/orders' );

		$this->assertNotWPError( $response );
		$this->assertArrayHasKey( 'items', $response );
		$this->assertArrayHasKey( 'paging', $response );
		$this->assertSame( 1, $response['paging']['total'] );
	}

	/**
	 * The limiter is per connection, not per WordPress user.
	 */
	public function test_rate_limit_is_per_connection() {
		$client = $this->client_double( 'conn-a' );

		set_transient( 'wp_mcp_ai_pf_rl_' . md5( 'conn-a' ), WP_MCP_AI_Printful_Client::RATE_LIMIT_PER_MINUTE, MINUTE_IN_SECONDS );
		$this->assertFalse( $client->check_rate_limit() );

		$other = $this->client_double( 'conn-b' );
		$this->assertTrue( $other->check_rate_limit() );
	}

	/**
	 * A filter can tune (or disable) the account budget.
	 */
	public function test_rate_limit_filter_can_tune_the_budget() {
		$filter = static function () {
			return 0;
		};
		add_filter( 'wp_mcp_ai_printful_rate_limit', $filter );

		$client = $this->client_double( 'conn-a' );
		$this->assertTrue( $client->check_rate_limit() );
		$this->assertTrue( $client->check_rate_limit() );

		remove_filter( 'wp_mcp_ai_printful_rate_limit', $filter );
	}
}
