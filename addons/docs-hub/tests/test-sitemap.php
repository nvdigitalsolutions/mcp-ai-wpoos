<?php
/**
 * Tests for canonical sitemap URLs in route mode (Phase 4 / 0.10.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.10.0
 */

/**
 * Tests for canonical sitemap URLs in route mode (Phase 4 / 0.10.0).
 */
class Test_Docs_Hub_Sitemap extends WP_UnitTestCase {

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
			'includes/class-nvoos-docs-hub-sitemap-provider.php',
		) as $file ) {
			require_once $base . $file;
		}

		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'route_mode_enabled' => true,
					'route_base'         => 'docs',
					'public_access'      => true,
				)
			)
		);
		$this->seed();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		parent::tearDown();
	}

	/**
	 * Seed.
	 */
	private function seed() {
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->clear();
		$pages = array(
			'home'    => array(
				'status'        => 'published',
				'hidden'        => false,
				'noindex'       => false,
				'audience'      => array(),
				'last_modified' => 1700000000,
			),
			'guide'   => array(
				'status'        => 'published',
				'hidden'        => false,
				'noindex'       => false,
				'audience'      => array(),
				'last_modified' => 1700000100,
			),
			'secret'  => array(
				'status'        => 'published',
				'hidden'        => false,
				'noindex'       => false,
				'audience'      => array( 'editors' ),
				'last_modified' => 1700000200,
			),
			'hidden'  => array(
				'status'        => 'published',
				'hidden'        => true,
				'noindex'       => false,
				'audience'      => array(),
				'last_modified' => 1700000300,
			),
			'noindex' => array(
				'status'        => 'published',
				'hidden'        => false,
				'noindex'       => true,
				'audience'      => array(),
				'last_modified' => 1700000400,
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
			$page               = array_merge(
				array(
					'slug'        => $slug,
					'title'       => ucfirst( $slug ),
					'source'      => 'uploads',
					'plugin_name' => 'NV oOS',
				),
				$extra
			);
			$tree[0]['pages'][] = $page;
			$map[ $slug ]       = $page;
		}
		$cache->set_manifest(
			array(
				'schema'        => 2,
				'cache_version' => 'sitemap-test-1',
				'tree'          => $tree,
				'slug_map'      => $map,
				'total_pages'   => count( $map ),
			)
		);
	}

	/**
	 * Test that sitemap uses canonical route urls and visibility rules.
	 */
	public function test_sitemap_uses_canonical_route_urls_and_visibility_rules() {
		$provider = new NV_oOS_Docs_Hub_Sitemap_Provider();
		$urls     = $provider->get_url_list( 1 );

		$locs = wp_list_pluck( $urls, 'loc' );
		$this->assertContains( home_url( '/docs/home' ), $locs );
		$this->assertContains( home_url( '/docs/guide' ), $locs );
		// Restricted, hidden and noindex pages are excluded.
		$this->assertNotContains( home_url( '/docs/secret' ), $locs );
		$this->assertNotContains( home_url( '/docs/hidden' ), $locs );
		$this->assertNotContains( home_url( '/docs/noindex' ), $locs );
		foreach ( $locs as $loc ) {
			$this->assertStringNotContainsString( '#/', $loc );
		}

		$by_loc = array();
		foreach ( $urls as $url ) {
			$by_loc[ $url['loc'] ] = $url;
		}
		$this->assertSame( gmdate( 'c', 1700000000 ), $by_loc[ home_url( '/docs/home' ) ]['lastmod'] );
		$this->assertSame( 1, $provider->get_max_num_pages() );
	}

	/**
	 * Test that sitemap is empty when route mode disabled.
	 */
	public function test_sitemap_is_empty_when_route_mode_disabled() {
		$settings                       = NV_oOS_Docs_Hub_Plugin::get_settings();
		$settings['route_mode_enabled'] = false;
		update_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY, $settings );

		$provider = new NV_oOS_Docs_Hub_Sitemap_Provider();
		$this->assertSame( array(), $provider->get_url_list( 1 ) );
		$this->assertSame( 0, $provider->get_max_num_pages() );
	}
}
