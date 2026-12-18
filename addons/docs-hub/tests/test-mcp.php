<?php
/**
 * Tests for the Docs MCP JSON-RPC server.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.7.0
 */

/**
 * Tests for the Docs MCP JSON-RPC server.
 */
class Test_Docs_Hub_MCP extends WP_UnitTestCase {

	/**
	 * Set up the test environment.
	 */
	public function setUp(): void {
		parent::setUp();
		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '0.7.0' );
		}
		if ( ! defined( 'NVOOS_DOCS_HUB_PATH' ) ) {
			define( 'NVOOS_DOCS_HUB_PATH', dirname( __DIR__ ) . '/' );
		}
		if ( ! defined( 'NVOOS_DOCS_HUB_URL' ) ) {
			define( 'NVOOS_DOCS_HUB_URL', 'http://example.com/wp-content/plugins/nvoos-docs-hub/' );
		}
		if ( ! defined( 'NVOOS_DOCS_HUB_FILE' ) ) {
			define( 'NVOOS_DOCS_HUB_FILE', NVOOS_DOCS_HUB_PATH . 'nvoos-docs-hub.php' );
		}

		$base = NVOOS_DOCS_HUB_PATH;
		foreach ( array(
			'includes/class-nvoos-docs-hub-plugin.php',
			'includes/class-nvoos-docs-hub-frontmatter.php',
			'includes/class-nvoos-docs-hub-visibility.php',
			'includes/class-nvoos-docs-hub-cache.php',
			'includes/class-nvoos-docs-hub-llms.php',
			'includes/class-nvoos-docs-hub-feedback.php',
			'includes/class-nvoos-docs-hub-rate-limiter.php',
			'includes/mcp/class-nvoos-docs-hub-mcp-tools.php',
			'includes/mcp/class-nvoos-docs-hub-mcp.php',
			'includes/rest/class-nvoos-docs-hub-rest.php',
		) as $file ) {
			require_once $base . $file;
		}

		wp_set_current_user( 0 );
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'site_title' => 'Acme Docs' ) )
		);
		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();
		// DDL is not transactional; create the table once with the harness rewrite suspended.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		NV_oOS_Docs_Hub_Feedback::install();
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		remove_all_filters( 'nvoos_docs_hub_rate_limits' );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();
		parent::tearDown();
	}

	/**
	 * Call.
	 *
	 * @param mixed $payload Parameter.
	 * @param mixed $raw Parameter.
	 */
	private function call( $payload, $raw = false ) {
		$body             = $raw ? $payload : wp_json_encode( $payload );
		$response         = NV_oOS_Docs_Hub_MCP::handle_request( $body );
		$response['json'] = json_decode( $response['body'], true );
		return $response;
	}

	/**
	 * Test that initialize negotiates protocol version.
	 */
	public function test_initialize_negotiates_protocol_version() {
		$res = $this->call(
			array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => 'initialize',
				'params'  => array( 'protocolVersion' => '2025-03-26' ),
			)
		);

		$this->assertSame( 200, $res['status'] );
		$this->assertStringContainsString( 'application/json', $res['headers']['Content-Type'] );
		$this->assertSame( '2.0', $res['json']['jsonrpc'] );
		$this->assertSame( 1, $res['json']['id'] );
		$this->assertSame( '2025-03-26', $res['json']['result']['protocolVersion'] );
		$this->assertSame( 'nvoos-docs-hub', $res['json']['result']['serverInfo']['name'] );
		$this->assertArrayHasKey( 'tools', $res['json']['result']['capabilities'] );
		$this->assertArrayHasKey( 'resources', $res['json']['result']['capabilities'] );

		$fallback = $this->call(
			array(
				'jsonrpc' => '2.0',
				'id'      => 2,
				'method'  => 'initialize',
				'params'  => array( 'protocolVersion' => '1999-01-01' ),
			)
		);
		$this->assertSame( NV_oOS_Docs_Hub_MCP::PROTOCOL_VERSION, $fallback['json']['result']['protocolVersion'] );
	}

	/**
	 * Test that ping returns empty result object.
	 */
	public function test_ping_returns_empty_result_object() {
		$res = $this->call(
			array(
				'jsonrpc' => '2.0',
				'id'      => 7,
				'method'  => 'ping',
			)
		);
		$this->assertSame( 200, $res['status'] );
		$this->assertSame( 7, $res['json']['id'] );
		$this->assertStringContainsString( '"result":{}', $res['body'] );
		$this->assertSame( 'no-store', $res['headers']['Cache-Control'] );
	}

	/**
	 * Test that tools list exposes four tools with schemas.
	 */
	public function test_tools_list_exposes_four_tools_with_schemas() {
		$res   = $this->call(
			array(
				'jsonrpc' => '2.0',
				'id'      => 'list',
				'method'  => 'tools/list',
			)
		);
		$tools = $res['json']['result']['tools'];
		$names = array_map(
			static function ( $tool ) {
				return $tool['name'];
			},
			$tools
		);
		$this->assertSame( array( 'search', 'read_page', 'list_pages', 'submit_feedback' ), $names );
		foreach ( $tools as $tool ) {
			$this->assertSame( 'object', $tool['inputSchema']['type'] );
			$this->assertArrayHasKey( 'annotations', $tool );
		}
	}

	/**
	 * Test that notification returns 202 without body.
	 */
	public function test_notification_returns_202_without_body() {
		$res = $this->call(
			array(
				'jsonrpc' => '2.0',
				'method'  => 'notifications/initialized',
			)
		);
		$this->assertSame( 202, $res['status'] );
		$this->assertSame( '', $res['body'] );
	}

	/**
	 * Test that invalid json returns parse error.
	 */
	public function test_invalid_json_returns_parse_error() {
		$res = $this->call( '{', true );
		$this->assertSame( 200, $res['status'] );
		$this->assertSame( -32700, $res['json']['error']['code'] );
		$this->assertNull( $res['json']['id'] );
	}

	/**
	 * Test that invalid request and unknown method.
	 */
	public function test_invalid_request_and_unknown_method() {
		$wrong_version = $this->call(
			array(
				'jsonrpc' => '1.0',
				'id'      => 1,
				'method'  => 'ping',
			)
		);
		$this->assertSame( -32600, $wrong_version['json']['error']['code'] );

		$missing_method = $this->call(
			array(
				'jsonrpc' => '2.0',
				'id'      => 2,
			)
		);
		$this->assertSame( -32600, $missing_method['json']['error']['code'] );

		$unknown = $this->call(
			array(
				'jsonrpc' => '2.0',
				'id'      => 3,
				'method'  => 'nope/nope',
			)
		);
		$this->assertSame( -32601, $unknown['json']['error']['code'] );
		$this->assertStringContainsString( 'nope/nope', $unknown['json']['error']['message'] );
	}

	/**
	 * Test that tools call unknown tool and missing name.
	 */
	public function test_tools_call_unknown_tool_and_missing_name() {
		$missing = $this->call(
			array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => 'tools/call',
				'params'  => array( 'arguments' => array() ),
			)
		);
		$this->assertSame( -32602, $missing['json']['error']['code'] );

		$unknown = $this->call(
			array(
				'jsonrpc' => '2.0',
				'id'      => 2,
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => 'not_a_tool',
					'arguments' => array(),
				),
			)
		);
		$this->assertSame( -32602, $unknown['json']['error']['code'] );
		$this->assertStringContainsString( 'not_a_tool', $unknown['json']['error']['message'] );
	}

	/**
	 * Test that tools call execution error returns is error result.
	 */
	public function test_tools_call_execution_error_returns_is_error_result() {
		$res = $this->call(
			array(
				'jsonrpc' => '2.0',
				'id'      => 5,
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => 'read_page',
					'arguments' => array( 'slug' => 'missing' ),
				),
			)
		);
		$this->assertArrayNotHasKey( 'error', $res['json'] );
		$this->assertTrue( $res['json']['result']['isError'] );
		$this->assertSame( 'text', $res['json']['result']['content'][0]['type'] );
	}

	/**
	 * Test that disabled mcp returns 404.
	 */
	public function test_disabled_mcp_returns_404() {
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'mcp_enabled' => false ) )
		);
		$res = $this->call(
			array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => 'ping',
			)
		);
		$this->assertSame( 404, $res['status'] );
		$this->assertSame( '', $res['body'] );
	}

	/**
	 * Test that oversized body returns 413.
	 */
	public function test_oversized_body_returns_413() {
		$res = NV_oOS_Docs_Hub_MCP::handle_request( str_repeat( 'a', NV_oOS_Docs_Hub_MCP::MAX_BODY_BYTES + 1 ) );
		$this->assertSame( 413, $res['status'] );
		$data = json_decode( $res['body'], true );
		$this->assertSame( -32700, $data['error']['code'] );
	}

	/**
	 * Test that rate limit returns 429 with retry after.
	 */
	public function test_rate_limit_returns_429_with_retry_after() {
		$filter = static function ( $limits ) {
			$limits['mcp'] = array(
				'ip'     => 1,
				'site'   => 100,
				'window' => 60,
			);
			return $limits;
		};
		add_filter( 'nvoos_docs_hub_rate_limits', $filter );
		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();

		$payload = array(
			'jsonrpc' => '2.0',
			'id'      => 1,
			'method'  => 'ping',
		);
		$first   = $this->call( $payload );
		$this->assertSame( 200, $first['status'] );

		$second = $this->call( $payload );
		$this->assertSame( 429, $second['status'] );
		$this->assertArrayHasKey( 'Retry-After', $second['headers'] );
		$this->assertSame( -32000, $second['json']['error']['code'] );

		remove_filter( 'nvoos_docs_hub_rate_limits', $filter );
	}
}
