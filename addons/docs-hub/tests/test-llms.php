<?php
/**
 * Tests for the llms.txt / llms-full.txt generator.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.7.0
 */

/**
 * Tests for the llms.txt / llms-full.txt generator.
 */
class Test_Docs_Hub_Llms extends WP_UnitTestCase {

	/**
	 * Set up the test environment.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->define_constants();
		$base = NVOOS_DOCS_HUB_PATH;
		foreach ( array(
			'includes/class-nvoos-docs-hub-plugin.php',
			'includes/class-nvoos-docs-hub-frontmatter.php',
			'includes/class-nvoos-docs-hub-visibility.php',
			'includes/class-nvoos-docs-hub-cache.php',
			'includes/class-nvoos-docs-hub-llms.php',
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
	 * Define constants.
	 */
	private function define_constants() {
		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '0.7.0' );
		}
		if ( ! defined( 'NVOOS_DOCS_HUB_PATH' ) ) {
			define( 'NVOOS_DOCS_HUB_PATH', dirname( __DIR__ ) . '/' );
		}
	}

	/**
	 * Seed.
	 *
	 * @param mixed $pages Parameter.
	 */
	private function seed( $pages ) {
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->clear();
		$tree     = array(
			array(
				'plugin_name' => 'NV oOS',
				'source'      => 'uploads',
				'pages'       => array(),
			),
		);
		$slug_map = array();
		foreach ( $pages as $slug => $overrides ) {
			$payload = array_merge(
				array(
					'slug'          => $slug,
					'title'         => ucfirst( $slug ),
					'content'       => "---\ntitle: " . ucfirst( $slug ) . "\n---\n# " . ucfirst( $slug ) . "\n\nBody for {$slug}.\n",
					'description'   => 'Description of ' . $slug,
					'source'        => 'uploads',
					'plugin_name'   => 'NV oOS',
					'status'        => 'published',
					'hidden'        => false,
					'noindex'       => false,
					'searchable'    => true,
					'audience'      => array(),
					'owner'         => 'docs',
					'tags'          => array(),
					'keywords'      => array(),
					'type'          => 'reference',
					'boost'         => 1.0,
					'last_modified' => time(),
					'verification'  => array(
						'status'     => 'not_verified',
						'expiresAt'  => '',
						'expires_at' => null,
						'owner'      => '',
					),
				),
				$overrides
			);
			$cache->set_page( $slug, $payload );
			$tree[0]['pages'][] = array(
				'slug'        => $slug,
				'title'       => $payload['title'],
				'source'      => 'uploads',
				'plugin_name' => 'NV oOS',
				'order'       => 1,
			);
			$slug_map[ $slug ]  = $payload;
		}
		$manifest = array(
			'schema'        => 2,
			'version'       => '0.7.0',
			'built_at'      => time(),
			'cache_version' => 'llms-test-1',
			'tree'          => $tree,
			'slug_map'      => $slug_map,
			'total_pages'   => count( $pages ),
			'broken_links'  => array(),
			'lint_summary'  => array(
				'errors'   => 0,
				'warnings' => 0,
				'by_code'  => array(),
			),
		);
		$cache->set_manifest( $manifest );
		return $manifest;
	}

	/**
	 * Test that render directory structure.
	 */
	public function test_render_directory_structure() {
		$manifest = $this->seed(
			array(
				'home'   => array(),
				'secret' => array( 'hidden' => true ),
				'robots' => array( 'noindex' => true ),
			)
		);

		$out   = NV_oOS_Docs_Hub_Llms::render_directory( $manifest );
		$lines = explode( "\n", $out );

		$this->assertSame( '# Acme Docs', $lines[0] );
		$this->assertStringContainsString( '> Everything about Acme.', $out );
		$this->assertStringContainsString( 'Base URL: ' . untrailingslashit( home_url() ) . '/', $out );
		$this->assertStringContainsString( '## NV oOS', $out );
		$this->assertStringContainsString( '- [Home](' . NV_oOS_Docs_Hub_Llms::page_md_url( 'home' ) . '): Description of home', $out );
		$this->assertStringContainsString( '.md)', $out );
		$this->assertStringNotContainsString( 'secret', $out );
		$this->assertStringNotContainsString( 'robots', $out );
	}

	/**
	 * Test that build response headers etag and 304.
	 */
	public function test_build_response_headers_etag_and_304() {
		$this->seed( array( 'home' => array() ) );

		$res = NV_oOS_Docs_Hub_Llms::build_response( 'llms' );
		$this->assertSame( 200, $res['status'] );
		$this->assertStringStartsWith( 'text/markdown', $res['headers']['Content-Type'] );
		$this->assertSame( 'nosniff', $res['headers']['X-Content-Type-Options'] );
		$this->assertArrayHasKey( 'ETag', $res['headers'] );
		$this->assertStringContainsString( 'public', $res['headers']['Cache-Control'] );

		$cached = NV_oOS_Docs_Hub_Llms::build_response( 'llms', $res['headers']['ETag'] );
		$this->assertSame( 304, $cached['status'] );
		$this->assertSame( '', $cached['body'] );
	}

	/**
	 * Test that visibility filtering applies to response.
	 */
	public function test_visibility_filtering_applies_to_response() {
		$this->seed(
			array(
				'public'   => array(),
				'internal' => array( 'audience' => array( 'editors' ) ),
				'draft'    => array( 'status' => 'draft' ),
			)
		);

		$guest = NV_oOS_Docs_Hub_Llms::build_response( 'llms' );
		$this->assertStringContainsString( 'public', $guest['body'] );
		$this->assertStringNotContainsString( 'internal', $guest['body'] );
		$this->assertStringNotContainsString( 'draft', $guest['body'] );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$res = NV_oOS_Docs_Hub_Llms::build_response( 'llms' );
		$this->assertStringContainsString( 'internal', $res['body'] );
		$this->assertStringContainsString( 'draft', $res['body'] );
		$this->assertStringContainsString( 'private, no-store', $res['headers']['Cache-Control'] );
	}

	/**
	 * Test that toggle off returns 404.
	 */
	public function test_toggle_off_returns_404() {
		$this->seed( array( 'home' => array() ) );
		update_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY, array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'llms_txt_enabled' => false ) ) );
		$this->assertSame( 404, NV_oOS_Docs_Hub_Llms::build_response( 'llms' )['status'] );

		update_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY, array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'llms_full_enabled' => false ) ) );
		$this->assertSame( 404, NV_oOS_Docs_Hub_Llms::build_response( 'full' )['status'] );
	}

	/**
	 * Test that full concatenates pages and strips frontmatter.
	 */
	public function test_full_concatenates_pages_and_strips_frontmatter() {
		$this->seed(
			array(
				'home'  => array(),
				'guide' => array(),
			)
		);
		$res = NV_oOS_Docs_Hub_Llms::build_response( 'full' );
		$this->assertSame( 200, $res['status'] );
		$this->assertStringContainsString( "# Home\n", $res['body'] );
		$this->assertStringContainsString( 'Body for home.', $res['body'] );
		$this->assertStringContainsString( "\n---\n", $res['body'] );
		$this->assertStringContainsString( 'Body for guide.', $res['body'] );
		$this->assertStringNotContainsString( "---\ntitle: Home", $res['body'] );
		$this->assertStringNotContainsString( 'title: Home', str_replace( "# Home\n", '', $res['body'] ) );
	}

	/**
	 * Test that full size guard returns 413.
	 */
	public function test_full_size_guard_returns_413() {
		$this->seed( array( 'home' => array() ) );
		$filter = static function () {
			return 20;
		};
		add_filter( 'nvoos_docs_hub_llms_full_max_bytes', $filter );
		$res = NV_oOS_Docs_Hub_Llms::build_response( 'full' );
		remove_filter( 'nvoos_docs_hub_llms_full_max_bytes', $filter );
		$this->assertSame( 413, $res['status'] );
	}

	/**
	 * Test that etag matching supports weak and lists.
	 */
	public function test_etag_matching_supports_weak_and_lists() {
		$etag = 'W/"abc-llms-txt-public"';
		$this->assertTrue( NV_oOS_Docs_Hub_Llms::etag_matches( $etag, $etag ) );
		$this->assertTrue( NV_oOS_Docs_Hub_Llms::etag_matches( '"other", W/"abc-llms-txt-public"', $etag ) );
		$this->assertTrue( NV_oOS_Docs_Hub_Llms::etag_matches( '*', $etag ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Llms::etag_matches( '"nope"', $etag ) );
	}

	/**
	 * Test that url helpers honor home url.
	 */
	public function test_url_helpers_honor_home_url() {
		$this->assertSame( home_url( '/llms.txt' ), NV_oOS_Docs_Hub_Llms::llms_url() );
		$this->assertSame( home_url( '/docs/home.md' ), NV_oOS_Docs_Hub_Llms::page_md_url( 'home' ) );
		$this->assertStringStartsWith( home_url( '/' ), NV_oOS_Docs_Hub_Llms::mcp_url() );
	}
}
