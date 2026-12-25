<?php
/**
 * Test: standalone MCP server (dual-era JSON-RPC, discovery, routes).
 *
 * @package NV_oOS_Media_Studio
 */

/**
 * Tests for the Media Studio standalone MCP endpoint:
 * `NV_oOS_Media_Studio_MCP`, `_MCP_Tools`, `_MCP_Discovery`, `_MCP_Routes`.
 *
 * @covers NV_oOS_Media_Studio_MCP
 * @covers NV_oOS_Media_Studio_MCP_Tools
 * @covers NV_oOS_Media_Studio_MCP_Discovery
 * @covers NV_oOS_Media_Studio_MCP_Routes
 */
class Test_Media_Studio_MCP extends WP_UnitTestCase {

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$path = dirname( __DIR__ ) . '/includes/mcp/';
		require_once $path . 'class-nvoos-media-studio-mcp.php';
		require_once $path . 'class-nvoos-media-studio-mcp-tools.php';
		require_once $path . 'class-nvoos-media-studio-mcp-discovery.php';
		require_once $path . 'class-nvoos-media-studio-mcp-routes.php';

		delete_option( 'nvoos_media_studio_settings' );
		unset( $_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_MCP_PROTOCOL_VERSION'], $_SERVER['HTTP_MCP_METHOD'], $_SERVER['HTTP_MCP_NAME'] );
	}

	/**
	 * Tear down test fixtures.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		delete_option( 'nvoos_media_studio_settings' );
		unset( $_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_MCP_PROTOCOL_VERSION'], $_SERVER['HTTP_MCP_METHOD'], $_SERVER['HTTP_MCP_NAME'] );
		remove_all_filters( 'nvoos_media_studio_mcp_rate_limit' );
		remove_all_filters( 'nvoos_media_studio_mcp_origin_allowed' );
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
		$this->assertSame( '2026-07-28', NV_oOS_Media_Studio_MCP::PROTOCOL_VERSION );
		$this->assertContains( '2026-07-28', NV_oOS_Media_Studio_MCP::SUPPORTED_VERSIONS );
	}

	/**
	 * Initialize legacy handshake returns capabilities.
	 *
	 * @test
	 */
	public function initialize_legacy_handshake_returns_capabilities() {
		$response = NV_oOS_Media_Studio_MCP::handle_request( $this->body( 'initialize', array( 'protocolVersion' => '2025-06-18' ) ) );
		$decoded  = $this->decode( $response );

		$this->assertSame( 200, $response['status'] );
		$this->assertSame( '2.0', $decoded['jsonrpc'] );
		$this->assertSame( '2025-06-18', $decoded['result']['protocolVersion'] );
		$this->assertArrayHasKey( 'tools', $decoded['result']['capabilities'] );
	}

	/**
	 * Server discover modern returns supported versions.
	 *
	 * @test
	 */
	public function server_discover_modern_returns_supported_versions() {
		$decoded = $this->decode( NV_oOS_Media_Studio_MCP::handle_request( $this->body( 'server/discover' ) ) );

		$this->assertSame( NV_oOS_Media_Studio_MCP::PROTOCOL_VERSION, $decoded['result']['protocolVersion'] );
		$this->assertSame( NV_oOS_Media_Studio_MCP::SUPPORTED_VERSIONS, $decoded['result']['supportedVersions'] );
		$this->assertSame( 'complete', $decoded['result']['resultType'] );
	}

	/**
	 * Tools list returns definitions with ttl.
	 *
	 * @test
	 */
	public function tools_list_returns_definitions_with_ttl() {
		$decoded = $this->decode( NV_oOS_Media_Studio_MCP::handle_request( $this->body( 'tools/list' ) ) );
		$names   = wp_list_pluck( $decoded['result']['tools'], 'name' );

		$this->assertSame( 1, $decoded['id'] );
		$this->assertContains( 'health', $names );
		$this->assertContains( 'ai_capabilities', $names );
		$this->assertContains( 'ai_presets', $names );
		$this->assertContains( 'ai_models', $names );
		$this->assertArrayHasKey( 'ttlMs', $decoded['result'] );
		$this->assertSame( 'public', $decoded['result']['cacheScope'] );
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
		$response = NV_oOS_Media_Studio_MCP::handle_request( $raw );

		$this->assertSame( 202, $response['status'] );
		$this->assertSame( '', $response['body'] );
	}

	/**
	 * Unknown tool is 32602 on http 200.
	 *
	 * @test
	 */
	public function unknown_tool_is_32602_on_http_200() {
		$response = NV_oOS_Media_Studio_MCP::handle_request( $this->body( 'tools/call', array( 'name' => 'no_such_tool' ) ) );
		$decoded  = $this->decode( $response );

		$this->assertSame( 200, $response['status'] );
		$this->assertSame( -32602, $decoded['error']['code'] );
	}

	/**
	 * Tools call health returns text content.
	 *
	 * @test
	 */
	public function tools_call_health_returns_text_content() {
		$response = NV_oOS_Media_Studio_MCP::handle_request(
			$this->body(
				'tools/call',
				array(
					'name'      => 'health',
					'arguments' => array(),
				)
			)
		);
		$decoded  = $this->decode( $response );

		$this->assertSame( 200, $response['status'] );
		$this->assertSame( 'text', $decoded['result']['content'][0]['type'] );
	}

	/**
	 * Invalid json is a parse error.
	 *
	 * @test
	 */
	public function invalid_json_is_a_parse_error() {
		$decoded = $this->decode( NV_oOS_Media_Studio_MCP::handle_request( '{not json' ) );
		$this->assertSame( -32700, $decoded['error']['code'] );
	}

	/**
	 * Oversized body is 413.
	 *
	 * @test
	 */
	public function oversized_body_is_413() {
		$raw      = str_repeat( 'a', NV_oOS_Media_Studio_MCP::MAX_BODY_BYTES + 1 );
		$response = NV_oOS_Media_Studio_MCP::handle_request( $raw );
		$this->assertSame( 413, $response['status'] );
	}

	/**
	 * Mcp endpoint defaults to enabled.
	 *
	 * @test
	 */
	public function mcp_endpoint_defaults_to_enabled() {
		delete_option( 'nvoos_media_studio_settings' );
		$this->assertTrue( NV_oOS_Media_Studio_MCP::is_enabled() );

		update_option( 'nvoos_media_studio_settings', array( 'mcp_enabled' => false ) );
		$this->assertFalse( NV_oOS_Media_Studio_MCP::is_enabled() );
	}

	/**
	 * Disabled mcp returns 404.
	 *
	 * @test
	 */
	public function disabled_mcp_returns_404() {
		update_option( 'nvoos_media_studio_settings', array( 'mcp_enabled' => false ) );
		$response = NV_oOS_Media_Studio_MCP::handle_request( $this->body( 'initialize' ) );
		$this->assertSame( 404, $response['status'] );
	}

	/**
	 * Method not allowed is 405 with allow post.
	 *
	 * @test
	 */
	public function method_not_allowed_is_405_with_allow_post() {
		$response = NV_oOS_Media_Studio_MCP::method_not_allowed();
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
		$response               = NV_oOS_Media_Studio_MCP::check_origin();

		$this->assertIsArray( $response );
		$this->assertSame( 403, $response['status'] );
	}

	/**
	 * Discovery card serves etag and 304 on re match.
	 *
	 * @test
	 */
	public function discovery_card_serves_etag_and_304_on_re_match() {
		$first = NV_oOS_Media_Studio_MCP_Discovery::build_response( 'server-card.json' );

		$this->assertSame( 200, $first['status'] );
		$this->assertArrayHasKey( 'ETag', $first['headers'] );
		$payload = json_decode( $first['body'], true );
		$this->assertSame( 'nvoos-media-studio', $payload['name'] );

		$second = NV_oOS_Media_Studio_MCP_Discovery::build_response( 'server-card.json', $first['headers']['ETag'] );
		$this->assertSame( 304, $second['status'] );
	}

	/**
	 * Read only tools are marked read only.
	 *
	 * @test
	 */
	public function read_only_tools_are_marked_read_only() {
		foreach ( NV_oOS_Media_Studio_MCP_Tools::definitions() as $tool ) {
			$this->assertTrue( ! empty( $tool['annotations']['readOnlyHint'] ), $tool['name'] . ' should be read-only by default.' );
		}
	}
}
