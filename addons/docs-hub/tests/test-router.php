<?php
/**
 * Tests for the route-mode front controller (Phase 4 / 0.10.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.10.0
 */

/**
 * Tests for the route-mode front controller (Phase 4 / 0.10.0).
 */
class Test_Docs_Hub_Router extends WP_UnitTestCase {

	/**
	 * Set up the test environment.
	 */
	public function setUp(): void {
		parent::setUp();
		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '0.10.0' );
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
			'includes/class-nvoos-docs-hub-search-indexer.php',
			'includes/class-nvoos-docs-hub-renderer.php',
			'includes/class-nvoos-docs-hub-seo.php',
			'includes/class-nvoos-docs-hub-redirects.php',
			'includes/class-nvoos-docs-hub-markdown.php',
			'includes/class-nvoos-docs-hub-skill.php',
			'includes/class-nvoos-docs-hub-discovery.php',
			'includes/class-nvoos-docs-hub-feedback.php',
			'includes/class-nvoos-docs-hub-rate-limiter.php',
			'includes/mcp/class-nvoos-docs-hub-mcp-tools.php',
			'includes/mcp/class-nvoos-docs-hub-mcp.php',
			'includes/class-nvoos-docs-hub-routes.php',
			'includes/class-nvoos-docs-hub-router.php',
			'includes/shortcode/class-nvoos-docs-hub-shortcode.php',
		) as $file ) {
			require_once $base . $file;
		}

		wp_set_current_user( 0 );
		$this->set_permalink_structure( '/%postname%/' );
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'route_mode_enabled' => true,
					'route_base'         => 'docs',
					'site_title'         => 'Acme Docs',
					'org_name'           => 'Acme Corp',
					'public_access'      => true,
					'enabled'            => true,
				)
			)
		);
		delete_option( NV_oOS_Docs_Hub_Routes::REWRITE_VERSION_OPTION );
		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();
		$this->seed();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		delete_option( NV_oOS_Docs_Hub_Routes::REWRITE_VERSION_OPTION );
		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * Set the settings.
	 *
	 * @param mixed $overrides Parameter.
	 */
	private function set_settings( $overrides ) {
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), $overrides )
		);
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
				'aliases'  => array(),
			),
			'guide'    => array(
				'status'   => 'published',
				'audience' => array(),
				'aliases'  => array( 'old-guide' ),
			),
			'draft'    => array(
				'status'   => 'draft',
				'audience' => array(),
				'aliases'  => array(),
			),
			'internal' => array(
				'status'   => 'published',
				'audience' => array( 'editors' ),
				'aliases'  => array(),
			),
			'secret'   => array(
				'status'   => 'published',
				'audience' => array(),
				'source'   => 'context',
				'aliases'  => array(),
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
					'slug'           => $slug,
					'title'          => ucfirst( $slug ),
					'content'        => "---\ntitle: " . ucfirst( $slug ) . "\n---\n# " . ucfirst( $slug ) . "\n\nHello **world** from {$slug}.\n",
					'description'    => ucfirst( $slug ) . ' description.',
					'source'         => 'uploads',
					'plugin_name'    => 'NV oOS',
					'status'         => 'published',
					'hidden'         => false,
					'noindex'        => false,
					'searchable'     => true,
					'audience'       => array(),
					'aliases'        => array(),
					'relative_path'  => 'docs/' . $slug . '.md',
					'last_modified'  => 1700000000,
					'frontmatter'    => array(),
					'structuredData' => array(),
					'breadcrumbs'    => array(
						array(
							'label' => 'NV oOS',
							'slug'  => null,
						),
						array(
							'label' => ucfirst( $slug ),
							'slug'  => null,
						),
					),
					'prev'           => null,
					'next'           => null,
					'tags'           => array(),
					'keywords'       => array(),
					'verification'   => array(
						'status'     => 'not_verified',
						'expiresAt'  => '',
						'expires_at' => null,
						'owner'      => '',
					),
				),
				$extra
			);
			// Copy audience/source overrides onto the payload as well.
			$payload['audience'] = $extra['audience'];
			if ( isset( $extra['source'] ) ) {
				$payload['source'] = $extra['source'];
			}
			$map[ $slug ]       = array(
				'slug'          => $slug,
				'title'         => $payload['title'],
				'source'        => $payload['source'],
				'status'        => $payload['status'],
				'hidden'        => false,
				'noindex'       => false,
				'audience'      => $payload['audience'],
				'aliases'       => $extra['aliases'],
				'relative_path' => $payload['relative_path'],
				'frontmatter'   => array(),
			);
			$tree[0]['pages'][] = array(
				'slug'  => $slug,
				'title' => $payload['title'],
			);
			$cache->set_page( $slug, $payload );
		}
		$cache->set_manifest(
			array(
				'schema'        => 2,
				'cache_version' => 'router-test-1',
				'tree'          => $tree,
				'slug_map'      => $map,
				'total_pages'   => count( $map ),
			)
		);
	}

	/**
	 * Config from.
	 *
	 * @param mixed $html Parameter.
	 */
	private function config_from( $html ) {
		$this->assertSame( 1, preg_match( '/data-config="([^"]+)"/', $html, $m ), 'data-config attribute missing' );
		$config = json_decode( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), true );
		$this->assertIsArray( $config );
		return $config;
	}

	/**
	 * Test that route mode gate requires setting and no base collision.
	 */
	public function test_route_mode_gate_requires_setting_and_no_base_collision() {
		$this->assertTrue( NV_oOS_Docs_Hub_Router::is_route_mode_enabled() );

		$this->set_settings( array( 'route_mode_enabled' => false ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Router::is_route_mode_enabled() );
		$this->assertSame( 404, NV_oOS_Docs_Hub_Routes::resolve( 'page', 'guide' )['status'] );

		$this->set_settings( array( 'route_mode_enabled' => true ) );
		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_name'   => 'docs',
				'post_title'  => 'Docs',
			)
		);
		$this->assertFalse( NV_oOS_Docs_Hub_Router::is_route_mode_enabled() );
		$this->assertSame( 404, NV_oOS_Docs_Hub_Routes::resolve( 'page', 'guide' )['status'] );
		wp_delete_post( $page_id, true );
		$this->assertTrue( NV_oOS_Docs_Hub_Router::is_route_mode_enabled() );
	}

	/**
	 * Test that page response is full html document with seo jsonld and prerender.
	 */
	public function test_page_response_is_full_html_document_with_seo_jsonld_and_prerender() {
		$res = NV_oOS_Docs_Hub_Routes::resolve( 'page', 'guide' );

		$this->assertSame( 200, $res['status'] );
		$this->assertStringStartsWith( 'text/html', $res['headers']['Content-Type'] );
		$this->assertSame( 'nosniff', $res['headers']['X-Content-Type-Options'] );
		$this->assertSame( 'Accept', $res['headers']['Vary'] );
		$this->assertArrayHasKey( 'ETag', $res['headers'] );
		$this->assertStringContainsString( 'public, max-age=300', $res['headers']['Cache-Control'] );
		$this->assertStringContainsString( NV_oOS_Docs_Hub_Llms::page_md_url( 'guide' ), $res['headers']['Link'] );
		$this->assertStringContainsString( 'rel="alternate"; type="text/markdown"', $res['headers']['Link'] );
		$this->assertStringContainsString( NV_oOS_Docs_Hub_Llms::llms_url(), $res['headers']['Link'] );
		$this->assertStringContainsString( 'rel="describedby"', $res['headers']['Link'] );

		$body = $res['body'];
		$this->assertStringContainsString( '<!doctype html>', $body );
		$this->assertStringContainsString( '<html lang="', $body );
		$this->assertStringContainsString( '<meta charset="', $body );
		$this->assertStringContainsString( 'name="viewport"', $body );
		$this->assertStringContainsString( '<title>Guide — Acme Docs</title>', $body );
		$this->assertStringContainsString( '<meta name="description" content="Guide description." />', $body );
		$this->assertStringContainsString( '<link rel="canonical" href="' . home_url( '/docs/guide' ) . '" />', $body );
		$this->assertStringContainsString( '<meta name="robots" content="index, follow, max-image-preview:large" />', $body );
		$this->assertStringContainsString( '<meta property="og:title" content="Guide" />', $body );
		$this->assertStringContainsString( '<script type="application/ld+json">', $body );
		$this->assertStringContainsString( '"@type":"TechArticle"', $body );
		$this->assertStringContainsString( 'docs-hub.css', $body );
		$this->assertStringContainsString( 'docs-hub.js', $body );
		$this->assertStringContainsString( 'class="dh-prerender"', $body );
		$this->assertStringContainsString( '<h1 id="guide">Guide</h1>', $body );
		$this->assertStringContainsString( 'Hello <strong>world</strong> from guide.', $body );

		$config = $this->config_from( $body );
		$this->assertSame( 'browser', $config['router'] );
		$this->assertSame( '/docs', $config['route_base_path'] );
		$this->assertSame( home_url( '/docs' ), $config['route_base_url'] );
		$this->assertSame( '/guide', $config['initial_route'] );
	}

	/**
	 * Test that page response 404 for unknown draft restricted and context pages.
	 */
	public function test_page_response_404_for_unknown_draft_restricted_and_context_pages() {
		$this->assertSame( 404, NV_oOS_Docs_Hub_Routes::resolve( 'page', 'nope' )['status'] );
		$this->assertSame( 404, NV_oOS_Docs_Hub_Routes::resolve( 'page', 'draft' )['status'] );
		$this->assertSame( 404, NV_oOS_Docs_Hub_Routes::resolve( 'page', 'internal' )['status'] );
		$this->assertSame( 404, NV_oOS_Docs_Hub_Routes::resolve( 'page', 'secret' )['status'] );
		$this->assertStringContainsString( 'noindex', strtolower( NV_oOS_Docs_Hub_Routes::resolve( 'page', 'nope' )['body'] ) );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$this->assertSame( 200, NV_oOS_Docs_Hub_Routes::resolve( 'page', 'draft' )['status'] );
		$this->assertSame( 200, NV_oOS_Docs_Hub_Routes::resolve( 'page', 'internal' )['status'] );
		$this->assertSame( 200, NV_oOS_Docs_Hub_Routes::resolve( 'page', 'secret' )['status'] );
		wp_set_current_user( 0 );
	}

	/**
	 * Test that page response etag 304.
	 */
	public function test_page_response_etag_304() {
		$first = NV_oOS_Docs_Hub_Routes::resolve( 'page', 'guide' );
		$this->assertSame( 200, $first['status'] );
		$etag = $first['headers']['ETag'];

		$second = NV_oOS_Docs_Hub_Routes::resolve(
			'page',
			'guide',
			array( 'if_none_match' => $etag )
		);
		$this->assertSame( 304, $second['status'] );
		$this->assertSame( '', $second['body'] );
		$this->assertSame( $etag, $second['headers']['ETag'] );

		$miss = NV_oOS_Docs_Hub_Routes::resolve(
			'page',
			'guide',
			array( 'if_none_match' => 'W/"other"' )
		);
		$this->assertSame( 200, $miss['status'] );
	}

	/**
	 * Test that page response negotiates markdown accept header.
	 */
	public function test_page_response_negotiates_markdown_accept_header() {
		$md = NV_oOS_Docs_Hub_Routes::resolve(
			'page',
			'guide',
			array( 'accept' => 'text/markdown' )
		);
		$this->assertSame( 200, $md['status'] );
		$this->assertStringStartsWith( 'text/markdown', $md['headers']['Content-Type'] );
		$this->assertSame( 'Accept', $md['headers']['Vary'] );
		$this->assertStringContainsString( '# Guide', $md['body'] );
		$this->assertStringNotContainsString( 'title: Guide', $md['body'] );

		$html = NV_oOS_Docs_Hub_Routes::resolve(
			'page',
			'guide',
			array( 'accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8' )
		);
		$this->assertStringStartsWith( 'text/html', $html['headers']['Content-Type'] );

		$weighted = NV_oOS_Docs_Hub_Routes::resolve(
			'page',
			'guide',
			array( 'accept' => 'text/markdown;q=0.5, text/html;q=0.9' )
		);
		$this->assertStringStartsWith( 'text/html', $weighted['headers']['Content-Type'] );

		$star = NV_oOS_Docs_Hub_Routes::resolve(
			'page',
			'guide',
			array( 'accept' => '*/*' )
		);
		$this->assertStringStartsWith( 'text/html', $star['headers']['Content-Type'] );
	}

	/**
	 * Test that page route redirects alias and preserves query string.
	 */
	public function test_page_route_redirects_alias_and_preserves_query_string() {
		$res = NV_oOS_Docs_Hub_Routes::resolve(
			'page',
			'old-guide',
			array( 'query_string' => 'ref=1' )
		);
		$this->assertSame( 301, $res['status'] );
		$this->assertSame( home_url( '/docs/guide' ) . '?ref=1', $res['headers']['Location'] );
		$this->assertSame( '', $res['body'] );

		$md = NV_oOS_Docs_Hub_Routes::resolve( 'markdown', 'old-guide' );
		$this->assertSame( 301, $md['status'] );
		$this->assertSame( NV_oOS_Docs_Hub_Llms::page_md_url( 'guide' ), $md['headers']['Location'] );
	}

	/**
	 * Test that search route returns noindex shell.
	 */
	public function test_search_route_returns_noindex_shell() {
		$res = NV_oOS_Docs_Hub_Routes::resolve( 'search' );
		$this->assertSame( 200, $res['status'] );
		$this->assertStringStartsWith( 'text/html', $res['headers']['Content-Type'] );
		$this->assertArrayHasKey( 'ETag', $res['headers'] );
		$this->assertSame( 'Accept', $res['headers']['Vary'] );

		$body = $res['body'];
		$this->assertStringContainsString( '<title>Search — Acme Docs</title>', $body );
		$this->assertStringContainsString( '<meta name="robots" content="noindex, follow" />', $body );
		$this->assertStringNotContainsString( 'rel="canonical"', $body );
		$this->assertStringNotContainsString( 'application/ld+json', $body );
		$this->assertStringContainsString( '<noscript>', $body );
		$this->assertStringContainsString( 'type="search"', $body );

		$config = $this->config_from( $body );
		$this->assertSame( 'browser', $config['router'] );
		$this->assertSame( '/search', $config['initial_route'] );

		$again = NV_oOS_Docs_Hub_Routes::resolve(
			'search',
			'',
			array( 'if_none_match' => $res['headers']['ETag'] )
		);
		$this->assertSame( 304, $again['status'] );
		$this->assertSame( '', $again['body'] );
	}

	/**
	 * Test that rewrite rules include route rules when enabled.
	 */
	public function test_rewrite_rules_include_route_rules_when_enabled() {
		global $wp_rewrite;
		$wp_rewrite->extra_rules_top = array();
		NV_oOS_Docs_Hub_Routes::register_rules();

		$this->assertArrayHasKey( '^docs/([a-z0-9_\-\/]{1,200})\.md$', $wp_rewrite->extra_rules_top );
		$this->assertArrayHasKey( '^docs/([a-z0-9_\-\/]{1,200})/?$', $wp_rewrite->extra_rules_top );
		$this->assertArrayHasKey( '^docs/search/?$', $wp_rewrite->extra_rules_top );
		$this->assertStringContainsString( 'nvoos_docs_route=page', $wp_rewrite->extra_rules_top['^docs/([a-z0-9_\-\/]{1,200})/?$'] );
		$this->assertStringContainsString( 'nvoos_docs_route=search', $wp_rewrite->extra_rules_top['^docs/search/?$'] );

		// Search rule is registered after the page rule so it wins at the top.
		$keys       = array_keys( $wp_rewrite->extra_rules_top );
		$page_pos   = array_search( '^docs/([a-z0-9_\-\/]{1,200})/?$', $keys, true );
		$search_pos = array_search( '^docs/search/?$', $keys, true );
		$this->assertTrue( false !== $page_pos && false !== $search_pos );
		$this->assertLessThan( $page_pos, $search_pos );

		$version_on = get_option( NV_oOS_Docs_Hub_Routes::REWRITE_VERSION_OPTION );

		$this->set_settings( array( 'route_mode_enabled' => false ) );
		$wp_rewrite->extra_rules_top = array();
		NV_oOS_Docs_Hub_Routes::register_rules();

		$this->assertArrayHasKey( '^docs/([a-z0-9_\-\/]{1,200})\.md$', $wp_rewrite->extra_rules_top );
		$this->assertArrayNotHasKey( '^docs/([a-z0-9_\-\/]{1,200})/?$', $wp_rewrite->extra_rules_top );
		$this->assertArrayNotHasKey( '^docs/search/?$', $wp_rewrite->extra_rules_top );
		$this->assertNotSame( $version_on, get_option( NV_oOS_Docs_Hub_Routes::REWRITE_VERSION_OPTION ) );
	}

	/**
	 * Test that collision skips html rules.
	 */
	public function test_collision_skips_html_rules() {
		global $wp_rewrite;
		$page_id                     = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_name'   => 'docs',
				'post_title'  => 'Docs',
			)
		);
		$wp_rewrite->extra_rules_top = array();
		NV_oOS_Docs_Hub_Routes::register_rules();

		$this->assertArrayNotHasKey( '^docs/([a-z0-9_\-\/]{1,200})/?$', $wp_rewrite->extra_rules_top );
		$this->assertArrayNotHasKey( '^docs/search/?$', $wp_rewrite->extra_rules_top );
		wp_delete_post( $page_id, true );
	}
}
