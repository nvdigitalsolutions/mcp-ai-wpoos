<?php
/**
 * Test: standalone MCP server (dual-era JSON-RPC, discovery, routes).
 *
 * @package NV_oOS_Design_System
 */

/**
 * Tests for the Design System standalone MCP endpoint:
 * `NV_oOS_Design_System_MCP`, `_MCP_Tools`, `_MCP_Discovery`, `_MCP_Routes`.
 *
 * Exercises the dual-era contract (legacy `initialize` + modern
 * `server/discover`), the read-only tool surface, the error/status mapping
 * (unknown tool `-32602` on HTTP 200, notification `202`, `GET` `405`,
 * bad `Origin` `403`), the `mcp_enabled` default-on behavior, and the
 * `/.well-known/mcp*` discovery documents (incl. ETag `304`).
 *
 * @covers NV_oOS_Design_System_MCP
 * @covers NV_oOS_Design_System_MCP_Tools
 * @covers NV_oOS_Design_System_MCP_Discovery
 * @covers NV_oOS_Design_System_MCP_Routes
 */
class Test_Design_System_MCP extends WP_UnitTestCase {

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$path = dirname( __DIR__ ) . '/includes/mcp/';
		require_once $path . 'class-nvoos-nds-mcp.php';
		require_once $path . 'class-nvoos-nds-mcp-tools.php';
		require_once $path . 'class-nvoos-nds-mcp-discovery.php';
		require_once $path . 'class-nvoos-nds-mcp-routes.php';

		delete_option( 'nvoos_nds_settings' );
		unset( $_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_MCP_PROTOCOL_VERSION'], $_SERVER['HTTP_MCP_METHOD'], $_SERVER['HTTP_MCP_NAME'] );
	}

	/**
	 * Tear down test fixtures.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		delete_option( 'nvoos_nds_settings' );
		unset( $_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_MCP_PROTOCOL_VERSION'], $_SERVER['HTTP_MCP_METHOD'], $_SERVER['HTTP_MCP_NAME'] );
		remove_all_filters( 'nvoos_nds_mcp_rate_limit' );
		remove_all_filters( 'nvoos_nds_mcp_origin_allowed' );
		parent::tearDown();
	}

	/**
	 * Decode a response body into an array.
	 *
	 * @param array $response Response array.
	 * @return array
	 */
	private function decode( $response ) {
		return (array) json_decode( (string) $response['body'], true );
	}

	/**
	 * A JSON-RPC request body.
	 *
	 * @param string $method JSON-RPC method.
	 * @param array  $params Method params.
	 * @return string
	 */
	private function body( $method, $params = array() ) {
		return (string) wp_json_encode(
			array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => $method,
				'params'  => $params,
			)
		);
	}

	/**
	 * Protocol version is 2026 07 28.
	 *
	 * @test
	 */
	public function protocol_version_is_2026_07_28() {
		$this->assertSame( '2026-07-28', NV_oOS_Design_System_MCP::PROTOCOL_VERSION );
		$this->assertContains( '2026-07-28', NV_oOS_Design_System_MCP::SUPPORTED_VERSIONS );
	}

	/**
	 * Initialize legacy handshake returns capabilities.
	 *
	 * @test
	 */
	public function initialize_legacy_handshake_returns_capabilities() {
		$response = NV_oOS_Design_System_MCP::handle_request( $this->body( 'initialize', array( 'protocolVersion' => '2025-06-18' ) ) );
		$decoded  = $this->decode( $response );

		$this->assertSame( 200, $response['status'] );
		$this->assertSame( '2.0', $decoded['jsonrpc'] );
		$this->assertSame( '2025-06-18', $decoded['result']['protocolVersion'] );
		$this->assertArrayHasKey( 'tools', $decoded['result']['capabilities'] );
		$this->assertNotEmpty( $decoded['result']['serverInfo']['name'] );
	}

	/**
	 * Server discover modern returns supported versions.
	 *
	 * @test
	 */
	public function server_discover_modern_returns_supported_versions() {
		$decoded = $this->decode( NV_oOS_Design_System_MCP::handle_request( $this->body( 'server/discover' ) ) );

		$this->assertSame( NV_oOS_Design_System_MCP::PROTOCOL_VERSION, $decoded['result']['protocolVersion'] );
		$this->assertSame( NV_oOS_Design_System_MCP::SUPPORTED_VERSIONS, $decoded['result']['supportedVersions'] );
		$this->assertSame( 'complete', $decoded['result']['resultType'] );
		$this->assertArrayHasKey( 'ttlMs', $decoded['result'] );
		$this->assertArrayHasKey( 'cacheScope', $decoded['result'] );
	}

	/**
	 * Tools list returns definitions with ttl and cache scope.
	 *
	 * @test
	 */
	public function tools_list_returns_definitions_with_ttl_and_cache_scope() {
		$decoded = $this->decode( NV_oOS_Design_System_MCP::handle_request( $this->body( 'tools/list' ) ) );

		$this->assertSame( 1, $decoded['id'] );
		$this->assertIsArray( $decoded['result']['tools'] );
		$this->assertNotEmpty( $decoded['result']['tools'] );
		$this->assertArrayHasKey( 'ttlMs', $decoded['result'] );
		$this->assertSame( 'public', $decoded['result']['cacheScope'] );

		$names = wp_list_pluck( $decoded['result']['tools'], 'name' );
		$this->assertContains( 'list_tokens', $names );
		$this->assertContains( 'get_token', $names );
		$this->assertContains( 'audit_contrast', $names );
	}

	/**
	 * Notifications get a 202 with no body.
	 *
	 * @test
	 */
	public function notifications_get_a_202_with_no_body() {
		$raw      = (string) wp_json_encode(
			array(
				'jsonrpc' => '2.0',
				'method'  => 'notifications/initialized',
			)
		);
		$response = NV_oOS_Design_System_MCP::handle_request( $raw );

		$this->assertSame( 202, $response['status'] );
		$this->assertSame( '', $response['body'] );
	}

	/**
	 * Unknown tool is 32602 on http 200.
	 *
	 * @test
	 */
	public function unknown_tool_is_32602_on_http_200() {
		$response = NV_oOS_Design_System_MCP::handle_request( $this->body( 'tools/call', array( 'name' => 'no_such_tool' ) ) );
		$decoded  = $this->decode( $response );

		$this->assertSame( 200, $response['status'] );
		$this->assertSame( -32602, $decoded['error']['code'] );
	}

	/**
	 * Tools call list tokens returns text content.
	 *
	 * @test
	 */
	public function tools_call_list_tokens_returns_text_content() {
		$response = NV_oOS_Design_System_MCP::handle_request(
			$this->body(
				'tools/call',
				array(
					'name'      => 'list_tokens',
					'arguments' => array(),
				)
			)
		);
		$decoded  = $this->decode( $response );

		$this->assertSame( 200, $response['status'] );
		$this->assertArrayHasKey( 'content', $decoded['result'] );
		$this->assertSame( 'text', $decoded['result']['content'][0]['type'] );
	}

	/**
	 * Unknown method is 32601.
	 *
	 * @test
	 */
	public function unknown_method_is_32601() {
		$decoded = $this->decode( NV_oOS_Design_System_MCP::handle_request( $this->body( 'does/not/exist' ) ) );

		$this->assertSame( -32601, $decoded['error']['code'] );
	}

	/**
	 * Invalid json is a parse error.
	 *
	 * @test
	 */
	public function invalid_json_is_a_parse_error() {
		$decoded = $this->decode( NV_oOS_Design_System_MCP::handle_request( '{not json' ) );

		$this->assertSame( -32700, $decoded['error']['code'] );
	}

	/**
	 * Oversized body is 413.
	 *
	 * @test
	 */
	public function oversized_body_is_413() {
		$raw      = str_repeat( 'a', NV_oOS_Design_System_MCP::MAX_BODY_BYTES + 1 );
		$response = NV_oOS_Design_System_MCP::handle_request( $raw );

		$this->assertSame( 413, $response['status'] );
	}

	/**
	 * Mcp endpoint defaults to enabled.
	 *
	 * @test
	 */
	public function mcp_endpoint_defaults_to_enabled() {
		delete_option( 'nvoos_nds_settings' );
		$this->assertTrue( NV_oOS_Design_System_MCP::is_enabled() );

		update_option( 'nvoos_nds_settings', array( 'mcp_enabled' => false ) );
		$this->assertFalse( NV_oOS_Design_System_MCP::is_enabled() );
	}

	/**
	 * Disabled mcp returns 404.
	 *
	 * @test
	 */
	public function disabled_mcp_returns_404() {
		update_option( 'nvoos_nds_settings', array( 'mcp_enabled' => false ) );
		$response = NV_oOS_Design_System_MCP::handle_request( $this->body( 'initialize' ) );

		$this->assertSame( 404, $response['status'] );
	}

	/**
	 * Method not allowed is 405 with allow post.
	 *
	 * @test
	 */
	public function method_not_allowed_is_405_with_allow_post() {
		$response = NV_oOS_Design_System_MCP::method_not_allowed();

		$this->assertSame( 405, $response['status'] );
		$this->assertSame( 'POST', $response['headers']['Allow'] );
	}

	/**
	 * Bad origin is rejected with 403.
	 *
	 * @test
	 */
	public function bad_origin_is_rejected_with_403() {
		$_SERVER['HTTP_ORIGIN'] = 'https://evil.example';
		$response               = NV_oOS_Design_System_MCP::check_origin();

		$this->assertIsArray( $response );
		$this->assertSame( 403, $response['status'] );
	}

	/**
	 * Same host origin is allowed.
	 *
	 * @test
	 */
	public function same_host_origin_is_allowed() {
		$host                   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$_SERVER['HTTP_ORIGIN'] = 'https://' . $host;
		$this->assertNull( NV_oOS_Design_System_MCP::check_origin() );
	}

	/**
	 * Discovery card serves etag and 304 on re match.
	 *
	 * @test
	 */
	public function discovery_card_serves_etag_and_304_on_re_match() {
		$first = NV_oOS_Design_System_MCP_Discovery::build_response( 'server-card.json' );

		$this->assertSame( 200, $first['status'] );
		$this->assertArrayHasKey( 'ETag', $first['headers'] );
		$payload = json_decode( $first['body'], true );
		$this->assertSame( 'nvoos-design-system', $payload['name'] );
		$this->assertSame( 'http', $payload['transport'] );

		$second = NV_oOS_Design_System_MCP_Discovery::build_response( 'server-card.json', $first['headers']['ETag'] );
		$this->assertSame( 304, $second['status'] );
		$this->assertSame( '', $second['body'] );
	}

	/**
	 * Discovery unknown document is 404.
	 *
	 * @test
	 */
	public function discovery_unknown_document_is_404() {
		$response = NV_oOS_Design_System_MCP_Discovery::build_response( 'nope' );
		$this->assertSame( 404, $response['status'] );
	}

	/**
	 * Read only tools are marked read only.
	 *
	 * @test
	 */
	public function read_only_tools_are_marked_read_only() {
		foreach ( NV_oOS_Design_System_MCP_Tools::definitions() as $tool ) {
			$this->assertTrue(
				! empty( $tool['annotations']['readOnlyHint'] ),
				$tool['name'] . ' should be read-only by default.'
			);
		}
	}
}
