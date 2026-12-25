<?php
declare(strict_types=1);

namespace NvoosContentGraph\Tests\Unit\Mcp;

use WP_UnitTestCase;

/**
 * Unit tests for the standalone Content Graph MCP server.
 *
 * Covers the dual-era JSON-RPC contract (`initialize` + `server/discover`),
 * the read-only tool surface, error/status mapping (unknown tool `-32602` on
 * HTTP 200, notification `202`, `GET` `405`, bad `Origin` `403`), the
 * `mcp_enabled` default-on setting, and the `/mcp` REST fallback route.
 *
 * @since 1.0.14
 *
 * @covers \NV_oOS_Content_Graph_MCP
 * @covers \NV_oOS_Content_Graph_MCP_Tools
 * @covers \NV_oOS_Content_Graph_MCP_Discovery
 * @covers \NV_oOS_Content_Graph_MCP_Routes
 */
class McpTest extends WP_UnitTestCase {

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$path = dirname( __DIR__, 3 ) . '/includes/mcp/';
		require_once $path . 'class-nvoos-content-graph-mcp.php';
		require_once $path . 'class-nvoos-content-graph-mcp-tools.php';
		require_once $path . 'class-nvoos-content-graph-mcp-discovery.php';
		require_once $path . 'class-nvoos-content-graph-mcp-routes.php';

		delete_option( 'nvoos_content_graph_settings' );
		unset( $_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_MCP_PROTOCOL_VERSION'], $_SERVER['HTTP_MCP_METHOD'], $_SERVER['HTTP_MCP_NAME'] );
	}

	/**
	 * Tear down test fixtures.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		delete_option( 'nvoos_content_graph_settings' );
		unset( $_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_MCP_PROTOCOL_VERSION'], $_SERVER['HTTP_MCP_METHOD'], $_SERVER['HTTP_MCP_NAME'] );
		remove_all_filters( 'nvoos_content_graph_mcp_rate_limit' );
		remove_all_filters( 'nvoos_content_graph_mcp_origin_allowed' );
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

	/** @test */
	public function protocol_version_is_2026_07_28(): void {
		$this->assertSame( '2026-07-28', \NV_oOS_Content_Graph_MCP::PROTOCOL_VERSION );
		$this->assertContains( '2026-07-28', \NV_oOS_Content_Graph_MCP::SUPPORTED_VERSIONS );
	}

	/** @test */
	public function initialize_legacy_handshake_returns_capabilities(): void {
		$response = \NV_oOS_Content_Graph_MCP::handle_request( $this->body( 'initialize', array( 'protocolVersion' => '2025-06-18' ) ) );
		$decoded  = $this->decode( $response );

		$this->assertSame( 200, $response['status'] );
		$this->assertSame( '2.0', $decoded['jsonrpc'] );
		$this->assertSame( '2025-06-18', $decoded['result']['protocolVersion'] );
		$this->assertArrayHasKey( 'tools', $decoded['result']['capabilities'] );
	}

	/** @test */
	public function server_discover_modern_returns_supported_versions(): void {
		$decoded = $this->decode( \NV_oOS_Content_Graph_MCP::handle_request( $this->body( 'server/discover' ) ) );

		$this->assertSame( \NV_oOS_Content_Graph_MCP::PROTOCOL_VERSION, $decoded['result']['protocolVersion'] );
		$this->assertSame( \NV_oOS_Content_Graph_MCP::SUPPORTED_VERSIONS, $decoded['result']['supportedVersions'] );
		$this->assertSame( 'complete', $decoded['result']['resultType'] );
	}

	/** @test */
	public function tools_list_returns_read_only_definitions_with_ttl(): void {
		$decoded = $this->decode( \NV_oOS_Content_Graph_MCP::handle_request( $this->body( 'tools/list' ) ) );
		$names   = array_column( $decoded['result']['tools'], 'name' );

		$this->assertSame( 1, $decoded['id'] );
		$this->assertNotEmpty( $names );
		foreach ( array( 'graph_stats', 'query_graph', 'get_node', 'god_nodes', 'shortest_path' ) as $expected ) {
			$this->assertContains( $expected, $names );
		}
		$this->assertArrayHasKey( 'ttlMs', $decoded['result'] );
		$this->assertSame( 'public', $decoded['result']['cacheScope'] );
	}

	/** @test */
	public function read_only_tools_are_marked_read_only(): void {
		foreach ( \NV_oOS_Content_Graph_MCP_Tools::definitions() as $tool ) {
			$this->assertTrue( ! empty( $tool['annotations']['readOnlyHint'] ), $tool['name'] . ' should be read-only by default.' );
		}
	}

	/** @test */
	public function notifications_get_a_202_with_no_body(): void {
		$raw      = (string) wp_json_encode( array( 'jsonrpc' => '2.0', 'method' => 'notifications/initialized' ) );
		$response = \NV_oOS_Content_Graph_MCP::handle_request( $raw );

		$this->assertSame( 202, $response['status'] );
		$this->assertSame( '', $response['body'] );
	}

	/** @test */
	public function unknown_tool_is_32602_on_http_200(): void {
		$response = \NV_oOS_Content_Graph_MCP::handle_request( $this->body( 'tools/call', array( 'name' => 'no_such_tool' ) ) );
		$decoded  = $this->decode( $response );

		$this->assertSame( 200, $response['status'] );
		$this->assertSame( -32602, $decoded['error']['code'] );
	}

	/** @test */
	public function tools_call_graph_stats_returns_text_content(): void {
		$response = \NV_oOS_Content_Graph_MCP::handle_request(
			$this->body( 'tools/call', array( 'name' => 'graph_stats', 'arguments' => array() ) )
		);
		$decoded  = $this->decode( $response );

		$this->assertSame( 200, $response['status'] );
		$this->assertSame( 'text', $decoded['result']['content'][0]['type'] );
	}

	/** @test */
	public function invalid_json_is_a_parse_error(): void {
		$decoded = $this->decode( \NV_oOS_Content_Graph_MCP::handle_request( '{not json' ) );
		$this->assertSame( -32700, $decoded['error']['code'] );
	}

	/** @test */
	public function oversized_body_is_413(): void {
		$raw      = str_repeat( 'a', \NV_oOS_Content_Graph_MCP::MAX_BODY_BYTES + 1 );
		$response = \NV_oOS_Content_Graph_MCP::handle_request( $raw );
		$this->assertSame( 413, $response['status'] );
	}

	/** @test */
	public function mcp_endpoint_defaults_to_enabled(): void {
		delete_option( 'nvoos_content_graph_settings' );
		$this->assertTrue( \NV_oOS_Content_Graph_MCP::is_enabled() );

		update_option( 'nvoos_content_graph_settings', array( 'mcp_enabled' => false ) );
		$this->assertFalse( \NV_oOS_Content_Graph_MCP::is_enabled() );
	}

	/** @test */
	public function disabled_mcp_returns_404(): void {
		update_option( 'nvoos_content_graph_settings', array( 'mcp_enabled' => false ) );
		$response = \NV_oOS_Content_Graph_MCP::handle_request( $this->body( 'initialize' ) );
		$this->assertSame( 404, $response['status'] );
	}

	/** @test */
	public function method_not_allowed_is_405_with_allow_post(): void {
		$response = \NV_oOS_Content_Graph_MCP::method_not_allowed();
		$this->assertSame( 405, $response['status'] );
		$this->assertSame( 'POST', $response['headers']['Allow'] );
	}

	/** @test */
	public function bad_origin_is_rejected_with_403(): void {
		$_SERVER['HTTP_ORIGIN'] = 'https://evil.example';
		$response               = \NV_oOS_Content_Graph_MCP::check_origin();

		$this->assertIsArray( $response );
		$this->assertSame( 403, $response['status'] );
	}

	/** @test */
	public function discovery_card_serves_etag_and_304_on_re_match(): void {
		$first = \NV_oOS_Content_Graph_MCP_Discovery::build_response( 'server-card.json' );

		$this->assertSame( 200, $first['status'] );
		$this->assertArrayHasKey( 'ETag', $first['headers'] );
		$payload = json_decode( $first['body'], true );
		$this->assertSame( 'nvoos-content-graph', $payload['name'] );

		$second = \NV_oOS_Content_Graph_MCP_Discovery::build_response( 'server-card.json', $first['headers']['ETag'] );
		$this->assertSame( 304, $second['status'] );
	}
}
