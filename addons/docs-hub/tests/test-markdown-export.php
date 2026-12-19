<?php
/**
 * Tests for the Markdown export endpoint (rewrite + REST fallback).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.7.0
 */

/**
 * Tests for the Markdown export endpoint (rewrite + REST fallback).
 */
class Test_Docs_Hub_Markdown_Export extends WP_UnitTestCase {

	/**
	 * REST server instance.
	 *
	 * @var WP_REST_Server
	 */
	protected $server;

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
			'includes/class-nvoos-docs-hub-markdown.php',
			'includes/class-nvoos-docs-hub-skill.php',
			'includes/class-nvoos-docs-hub-discovery.php',
			'includes/class-nvoos-docs-hub-feedback.php',
			'includes/class-nvoos-docs-hub-rate-limiter.php',
			'includes/mcp/class-nvoos-docs-hub-mcp-tools.php',
			'includes/mcp/class-nvoos-docs-hub-mcp.php',
			'includes/rest/class-nvoos-docs-hub-rest.php',
		) as $file ) {
			require_once $base . $file;
		}

		wp_set_current_user( 0 );
		$this->seed();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init', $wp_rest_server );
		NV_oOS_Docs_Hub_REST::register_routes();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tearDown();
	}

	/**
	 * Seed.
	 */
	private function seed() {
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->clear();
		$pages = array(
			'home'     => array(
				'status'   => 'published',
				'audience' => array(),
			),
			'internal' => array(
				'status'   => 'published',
				'audience' => array( 'editors' ),
			),
			'draft'    => array(
				'status'   => 'draft',
				'audience' => array(),
			),
		);
		$tree  = array(
			array(
				'plugin_name' => 'NV oOS',
				'source'      => 'uploads',
				'pages'       => array(),
			),
		);
		$map   = array();
		foreach ( $pages as $slug => $extra ) {
			$payload = array_merge(
				array(
					'slug'          => $slug,
					'title'         => ucfirst( $slug ),
					'content'       => "---\ntitle: " . ucfirst( $slug ) . "\n---\n# " . ucfirst( $slug ) . "\n\nMarkdown body for {$slug}.\n",
					'description'   => '',
					'source'        => 'uploads',
					'plugin_name'   => 'NV oOS',
					'last_modified' => 1700000000,
					'hidden'        => false,
					'noindex'       => false,
					'searchable'    => true,
					'tags'          => array(),
					'verification'  => array(
						'status'     => 'not_verified',
						'expiresAt'  => '',
						'expires_at' => null,
						'owner'      => '',
					),
				),
				$extra
			);
			$cache->set_page( $slug, $payload );
			$tree[0]['pages'][] = array(
				'slug'        => $slug,
				'title'       => $payload['title'],
				'source'      => 'uploads',
				'plugin_name' => 'NV oOS',
				'order'       => 1,
			);
			$map[ $slug ]       = $payload;
		}
		$cache->set_manifest(
			array(
				'schema'        => 2,
				'version'       => '0.7.0',
				'built_at'      => time(),
				'cache_version' => 'md-test-1',
				'tree'          => $tree,
				'slug_map'      => $map,
				'total_pages'   => count( $pages ),
				'broken_links'  => array(),
				'lint_summary'  => array(
					'errors'   => 0,
					'warnings' => 0,
					'by_code'  => array(),
				),
			)
		);
	}

	/**
	 * Test that markdown response headers and clean content.
	 */
	public function test_markdown_response_headers_and_clean_content() {
		$res = NV_oOS_Docs_Hub_Markdown::build_response( 'home' );

		$this->assertSame( 200, $res['status'] );
		$this->assertStringStartsWith( 'text/markdown', $res['headers']['Content-Type'] );
		$this->assertStringContainsString( 'rel="alternate"; type="text/markdown"', $res['headers']['Link'] );
		$this->assertStringContainsString( 'rel="describedby"', $res['headers']['Link'] );
		$this->assertStringContainsString( NV_oOS_Docs_Hub_Llms::page_md_url( 'home' ), $res['headers']['Link'] );
		$this->assertStringContainsString( NV_oOS_Docs_Hub_Llms::llms_url(), $res['headers']['Link'] );
		$this->assertArrayHasKey( 'ETag', $res['headers'] );
		$this->assertSame( 'nosniff', $res['headers']['X-Content-Type-Options'] );
		$this->assertStringContainsString( '# Home', $res['body'] );
		$this->assertStringNotContainsString( 'title: Home', $res['body'] );
	}

	/**
	 * Test that frontmatter flag includes raw frontmatter.
	 */
	public function test_frontmatter_flag_includes_raw_frontmatter() {
		$res = NV_oOS_Docs_Hub_Markdown::build_response( 'home', '', true );
		$this->assertStringContainsString( "---\ntitle: Home", $res['body'] );
	}

	/**
	 * Test that etag 304.
	 */
	public function test_etag_304() {
		$first = NV_oOS_Docs_Hub_Markdown::build_response( 'home' );
		$again = NV_oOS_Docs_Hub_Markdown::build_response( 'home', $first['headers']['ETag'] );
		$this->assertSame( 304, $again['status'] );
		$this->assertSame( '', $again['body'] );
	}

	/**
	 * Test that unknown and restricted pages return 404.
	 */
	public function test_unknown_and_restricted_pages_return_404() {
		$this->assertSame( 404, NV_oOS_Docs_Hub_Markdown::build_response( 'nope' )['status'] );
		$this->assertSame( 404, NV_oOS_Docs_Hub_Markdown::build_response( 'internal' )['status'] );
		$this->assertSame( 404, NV_oOS_Docs_Hub_Markdown::build_response( 'draft' )['status'] );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$this->assertSame( 200, NV_oOS_Docs_Hub_Markdown::build_response( 'draft' )['status'] );
		$this->assertSame( 200, NV_oOS_Docs_Hub_Markdown::build_response( 'internal' )['status'] );
	}

	/**
	 * Test that rest markdown fallback.
	 */
	public function test_rest_markdown_fallback() {
		$request = new WP_REST_Request( 'GET', '/nvoos-docs/v1/pages/home.md' );
		$request->set_param( 'slug', 'home' );
		$response = $this->server->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertIsString( $response->get_data() );
		$this->assertStringContainsString( 'Markdown body for home.', $response->get_data() );

		$alias = $this->server->dispatch( new WP_REST_Request( 'GET', '/nvoos-docs/v1/markdown/home' ) );
		$this->assertSame( 200, $alias->get_status() );
	}

	/**
	 * Test that rest llms and discovery fallbacks.
	 */
	public function test_rest_llms_and_discovery_fallbacks() {
		$llms = $this->server->dispatch( new WP_REST_Request( 'GET', '/nvoos-docs/v1/llms.txt' ) );
		$this->assertSame( 200, $llms->get_status() );
		$this->assertIsString( $llms->get_data() );
		$this->assertStringContainsString( '# ', $llms->get_data() );

		$card = $this->server->dispatch( new WP_REST_Request( 'GET', '/nvoos-docs/v1/discovery/server-card.json' ) );
		$this->assertSame( 200, $card->get_status() );
		$this->assertIsArray( $card->get_data() );
		$this->assertArrayHasKey( 'tools', $card->get_data() );
	}
}
