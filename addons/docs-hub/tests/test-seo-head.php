<?php
/**
 * Tests for the SEO head builder (Phase 4 / 0.10.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.10.0
 */

/**
 * Tests for the SEO head builder (Phase 4 / 0.10.0).
 */
class Test_Docs_Hub_Seo_Head extends WP_UnitTestCase {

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
			'includes/class-nvoos-docs-hub-llms.php',
			'includes/class-nvoos-docs-hub-search-indexer.php',
			'includes/class-nvoos-docs-hub-seo.php',
		) as $file ) {
			require_once $base . $file;
		}

		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'site_title' => 'Acme Docs',
					'org_name'   => 'Acme Corp',
				)
			)
		);
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		remove_all_filters( 'nvoos_docs_hub_seo_head' );
		remove_all_filters( 'nvoos_docs_hub_seo_title' );
		remove_all_filters( 'nvoos_docs_hub_seo_title_separator' );
		remove_all_filters( 'nvoos_docs_hub_seo_description' );
		remove_all_filters( 'nvoos_docs_hub_seo_canonical' );
		remove_all_filters( 'nvoos_docs_hub_seo_robots' );
		parent::tearDown();
	}

	/**
	 * Payload.
	 *
	 * @param mixed $overrides Parameter.
	 */
	private function payload( $overrides = array() ) {
		return array_merge(
			array(
				'slug'           => 'guide',
				'title'          => 'Getting Started',
				'description'    => 'Learn the basics.',
				'content'        => "# Getting Started\n\nBody text.\n",
				'last_modified'  => 1700000000,
				'status'         => 'published',
				'source'         => 'uploads',
				'hidden'         => false,
				'noindex'        => false,
				'audience'       => array(),
				'tags'           => array( 'setup', 'intro' ),
				'keywords'       => array( 'install', 'quickstart' ),
				'frontmatter'    => array(),
				'structuredData' => array(),
				'prev'           => array(
					'slug'  => 'home',
					'title' => 'Home',
				),
				'next'           => array(
					'slug'  => 'advanced',
					'title' => 'Advanced',
				),
			),
			$overrides
		);
	}

	/**
	 * Test that build head includes title description canonical robots og twitter.
	 */
	public function test_build_head_includes_title_description_canonical_robots_og_twitter() {
		$html = NV_oOS_Docs_Hub_Seo::build_head(
			'guide',
			$this->payload(),
			array( 'url' => 'https://example.com/docs/guide' )
		);

		$this->assertStringContainsString( '<title>Getting Started — Acme Docs</title>', $html );
		$this->assertStringContainsString( '<meta name="description" content="Learn the basics." />', $html );
		$this->assertStringContainsString( '<link rel="canonical" href="https://example.com/docs/guide" />', $html );
		$this->assertStringContainsString( '<meta name="robots" content="index, follow, max-image-preview:large" />', $html );
		$this->assertStringContainsString( '<meta property="og:type" content="article" />', $html );
		$this->assertStringContainsString( '<meta property="og:title" content="Getting Started" />', $html );
		$this->assertStringContainsString( '<meta property="og:description" content="Learn the basics." />', $html );
		$this->assertStringContainsString( '<meta property="og:url" content="https://example.com/docs/guide" />', $html );
		$this->assertStringContainsString( '<meta property="og:site_name" content="Acme Docs" />', $html );
		$this->assertStringContainsString( '<meta name="twitter:card" content="summary" />', $html );
		$this->assertStringContainsString( '<meta name="twitter:title" content="Getting Started" />', $html );
		$this->assertStringContainsString( '<meta name="keywords" content="install, quickstart, setup, intro" />', $html );
		$this->assertStringContainsString( '<link rel="prev" href="' . home_url( '/docs/home' ) . '" />', $html );
		$this->assertStringContainsString( '<link rel="next" href="' . home_url( '/docs/advanced' ) . '" />', $html );
	}

	/**
	 * Test that noindex pages mark robots noindex and omit json ld graph.
	 */
	public function test_noindex_pages_mark_robots_noindex_and_omit_json_ld_graph() {
		$payload = $this->payload( array( 'noindex' => true ) );
		$html    = NV_oOS_Docs_Hub_Seo::build_head( 'guide', $payload, array( 'url' => 'https://example.com/docs/guide' ) );

		$this->assertStringContainsString( '<meta name="robots" content="noindex, follow" />', $html );
		$this->assertStringContainsString( '<link rel="canonical" href="https://example.com/docs/guide" />', $html );
		$this->assertSame( array(), NV_oOS_Docs_Hub_Seo::json_ld( 'guide', $payload, array( 'url' => 'https://example.com/docs/guide' ) ) );
	}

	/**
	 * Test that hidden draft context and audience pages are noindex.
	 */
	public function test_hidden_draft_context_and_audience_pages_are_noindex() {
		foreach ( array(
			array( 'hidden' => true ),
			array( 'status' => 'draft' ),
			array( 'source' => 'context' ),
			array( 'audience' => array( 'editors' ) ),
		) as $case ) {
			$payload = $this->payload( $case );
			$this->assertSame( 'noindex, follow', NV_oOS_Docs_Hub_Seo::robots( 'guide', $payload ), wp_json_encode( $case ) );
		}
		$this->assertSame( 'index, follow, max-image-preview:large', NV_oOS_Docs_Hub_Seo::robots( 'guide', $this->payload() ) );
	}

	/**
	 * Test that canonical override and escaping.
	 */
	public function test_canonical_override_and_escaping() {
		$payload = $this->payload(
			array(
				'title'       => 'A "quoted" <title> & ünïcode',
				'canonical'   => 'https://other.example/canonical',
				'description' => '',
				'content'     => "# T\n\nThis page explains **how** to install the plugin safely with `wp-cli` and stay secure.\n",
			)
		);
		$html    = NV_oOS_Docs_Hub_Seo::build_head( 'guide', $payload, array( 'url' => 'https://example.com/docs/guide' ) );

		$this->assertStringContainsString( '<link rel="canonical" href="https://other.example/canonical" />', $html );
		$this->assertStringNotContainsString( '<title> &', $html );
		$this->assertStringContainsString( '&quot;quoted&quot;', $html );
		$this->assertStringContainsString( '&lt;title&gt;', $html );
		$this->assertStringContainsString( 'ünïcode', $html );
		// Description falls back to a trimmed excerpt from content.
		$this->assertSame( 1, preg_match( '/<meta name="description" content="([^"]+)"/', $html, $m ) );
		$this->assertNotSame( '', $m[1] );
		$this->assertLessThanOrEqual( 155, strlen( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) ) );
		$this->assertStringNotContainsString( '**how**', $m[1] );
	}

	/**
	 * Test that og image from default setting and frontmatter override.
	 */
	public function test_og_image_from_default_setting_and_frontmatter_override() {
		$settings                     = NV_oOS_Docs_Hub_Plugin::get_settings();
		$settings['og_image_default'] = 'https://cdn.example/og.png';
		update_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY, $settings );

		$html = NV_oOS_Docs_Hub_Seo::build_head( 'guide', $this->payload(), array( 'url' => 'https://example.com/docs/guide' ) );
		$this->assertStringContainsString( '<meta property="og:image" content="https://cdn.example/og.png" />', $html );
		$this->assertStringContainsString( '<meta name="twitter:card" content="summary_large_image" />', $html );

		$payload                = $this->payload();
		$payload['frontmatter'] = array( 'og_image' => 'https://cdn.example/custom.png' );
		$html                   = NV_oOS_Docs_Hub_Seo::build_head( 'guide', $payload, array( 'url' => 'https://example.com/docs/guide' ) );
		$this->assertStringContainsString( '<meta property="og:image" content="https://cdn.example/custom.png" />', $html );
	}

	/**
	 * Test that search head is noindex without canonical.
	 */
	public function test_search_head_is_noindex_without_canonical() {
		$html = NV_oOS_Docs_Hub_Seo::build_search_head();
		$this->assertStringContainsString( '<title>Search — Acme Docs</title>', $html );
		$this->assertStringContainsString( '<meta name="robots" content="noindex, follow" />', $html );
		$this->assertStringNotContainsString( 'rel="canonical"', $html );
	}

	/**
	 * Test that default canonical uses route url.
	 */
	public function test_default_canonical_uses_route_url() {
		$html = NV_oOS_Docs_Hub_Seo::build_head( 'guides/install', $this->payload( array( 'slug' => 'guides/install' ) ) );
		$this->assertStringContainsString( '<link rel="canonical" href="' . home_url( '/docs/guides/install' ) . '" />', $html );
	}

	/**
	 * Test that filters apply.
	 */
	public function test_filters_apply() {
		add_filter(
			'nvoos_docs_hub_seo_title',
			static function ( $title ) {
				return 'Custom ' . $title;
			}
		);
		add_filter(
			'nvoos_docs_hub_seo_title_separator',
			static function () {
				return ' | ';
			}
		);
		$html = NV_oOS_Docs_Hub_Seo::build_head( 'guide', $this->payload(), array( 'url' => 'https://example.com/docs/guide' ) );
		$this->assertStringContainsString( '<title>Custom Getting Started | Acme Docs</title>', $html );

		add_filter(
			'nvoos_docs_hub_seo_head',
			static function ( $head ) {
				return $head . '<meta name="x-test" content="1" />' . "\n";
			}
		);
		$html = NV_oOS_Docs_Hub_Seo::build_head( 'guide', $this->payload(), array( 'url' => 'https://example.com/docs/guide' ) );
		$this->assertStringContainsString( '<meta name="x-test" content="1" />', $html );
	}
}
