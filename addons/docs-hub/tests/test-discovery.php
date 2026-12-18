<?php
/**
 * Tests for the MCP discovery documents and server cards.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.7.0
 */

/**
 * Tests for the MCP discovery documents and server cards.
 */
class Test_Docs_Hub_Discovery extends WP_UnitTestCase {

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
			'includes/class-nvoos-docs-hub-discovery.php',
			'includes/rest/class-nvoos-docs-hub-rest.php',
		) as $file ) {
			require_once $base . $file;
		}

		wp_set_current_user( 0 );
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'site_title'       => 'Acme Docs',
					'site_description' => 'Everything about Acme.',
				)
			)
		);
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		parent::tearDown();
	}

	/**
	 * Test that build documents shape.
	 */
	public function test_build_documents_shape() {
		$this->assertNull( NV_oOS_Docs_Hub_Discovery::build( 'unknown' ) );

		$mcp = NV_oOS_Docs_Hub_Discovery::build( 'mcp' );
		$this->assertSame( '1.0.0', $mcp['version'] );
		$this->assertSame( 'http', $mcp['transport'] );
		$this->assertSame( NV_oOS_Docs_Hub_Llms::mcp_url(), $mcp['url'] );
		$this->assertSame( 'none', $mcp['servers'][0]['authentication'] );

		$json = NV_oOS_Docs_Hub_Discovery::build( 'mcp.json' );
		$this->assertArrayHasKey( 'servers', $json );

		$card = NV_oOS_Docs_Hub_Discovery::build( 'server-card.json' );
		$this->assertSame( 'nvoos-docs-hub', $card['name'] );
		$this->assertSame( 'http', $card['transport'] );
		$this->assertSame( 'none', $card['authentication'] );
		$this->assertSame( 'Everything about Acme.', $card['description'] );
		$this->assertCount( 4, $card['tools'] );

		$cards = NV_oOS_Docs_Hub_Discovery::build( 'server-cards.json' );
		$this->assertCount( 1, $cards['servers'] );
		$this->assertSame( 'nvoos-docs-hub', $cards['servers'][0]['name'] );
	}

	/**
	 * Test that build response headers etag and 304.
	 */
	public function test_build_response_headers_etag_and_304() {
		$res = NV_oOS_Docs_Hub_Discovery::build_response( 'server-card.json' );
		$this->assertSame( 200, $res['status'] );
		$this->assertStringStartsWith( 'application/json', $res['headers']['Content-Type'] );
		$this->assertSame( 'nosniff', $res['headers']['X-Content-Type-Options'] );
		$this->assertArrayHasKey( 'ETag', $res['headers'] );
		$this->assertStringContainsString( 'public', $res['headers']['Cache-Control'] );

		$decoded = json_decode( $res['body'], true );
		$this->assertSame( 'nvoos-docs-hub', $decoded['name'] );

		$cached = NV_oOS_Docs_Hub_Discovery::build_response( 'server-card.json', $res['headers']['ETag'] );
		$this->assertSame( 304, $cached['status'] );
		$this->assertSame( '', $cached['body'] );
	}

	/**
	 * Test that disabled returns 404.
	 */
	public function test_disabled_returns_404() {
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'mcp_enabled' => false ) )
		);
		foreach ( NV_oOS_Docs_Hub_Discovery::DOCUMENTS as $name ) {
			$res = NV_oOS_Docs_Hub_Discovery::build_response( $name );
			$this->assertSame( 404, $res['status'] );
		}
	}

	/**
	 * Test that unknown document returns 404.
	 */
	public function test_unknown_document_returns_404() {
		$this->assertSame( 404, NV_oOS_Docs_Hub_Discovery::build_response( 'nope' )['status'] );
	}

	/**
	 * Test that mcp url switches between pretty and rest.
	 */
	public function test_mcp_url_switches_between_pretty_and_rest() {
		$previous = get_option( 'permalink_structure' );
		update_option( 'permalink_structure', '' );
		$rest_url = NV_oOS_Docs_Hub_Llms::mcp_url();
		$this->assertStringContainsString( 'rest_route=', $rest_url );

		update_option( 'permalink_structure', '/%postname%/' );
		$this->assertSame( home_url( '/mcp' ), NV_oOS_Docs_Hub_Llms::mcp_url() );
		update_option( 'permalink_structure', $previous );
	}
}
