<?php
/**
 * Tests for alias + rename-history redirects (Phase 4 / 0.10.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.10.0
 */

/**
 * Tests for alias + rename-history redirects (Phase 4 / 0.10.0).
 */
class Test_Docs_Hub_Redirects extends WP_UnitTestCase {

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
			'includes/class-nvoos-docs-hub-redirects.php',
		) as $file ) {
			require_once $base . $file;
		}

		wp_set_current_user( 0 );
		( new NV_oOS_Docs_Hub_Cache() )->clear();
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
	 * Manifest.
	 *
	 * @param mixed $slug_map Parameter.
	 */
	private function manifest( $slug_map ) {
		return array(
			'schema'        => 2,
			'cache_version' => 'redir-test-1',
			'tree'          => array(
				array(
					'plugin_name' => 'NV oOS',
					'source'      => 'uploads',
					'pages'       => array_map(
						static function ( $slug ) {
							return array(
								'slug'  => $slug,
								'title' => ucfirst( $slug ),
							);
						},
						array_keys( $slug_map )
					),
				),
			),
			'slug_map'      => $slug_map,
			'total_pages'   => count( $slug_map ),
		);
	}

	/**
	 * Seed manifest.
	 *
	 * @param mixed $slug_map Parameter.
	 */
	private function seed_manifest( $slug_map ) {
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->set_manifest( $this->manifest( $slug_map ) );
	}

	/**
	 * Test that normalize slug.
	 */
	public function test_normalize_slug() {
		$this->assertSame( 'guide', NV_oOS_Docs_Hub_Redirects::normalize_slug( '/docs/guide.md' ) );
		$this->assertSame( 'legacy/guide', NV_oOS_Docs_Hub_Redirects::normalize_slug( '/legacy/guide.md' ) );
		$this->assertSame( 'old-guide', NV_oOS_Docs_Hub_Redirects::normalize_slug( 'OLD-Guide/' ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_Redirects::normalize_slug( 'bad slug!' ) );
	}

	/**
	 * Test that alias map normalises and respects existing slugs.
	 */
	public function test_alias_map_normalises_and_respects_existing_slugs() {
		$slug_map = array(
			'guide'      => array(
				'slug'        => 'guide',
				'source'      => 'uploads',
				'aliases'     => array( 'old-guide', '/legacy/guide.md', 'guide', 'other-page', 'docs/ancient' ),
				'frontmatter' => array( 'redirect_from' => array( '/docs/older.md' ) ),
			),
			'other-page' => array(
				'slug'   => 'other-page',
				'source' => 'uploads',
			),
		);
		$map      = NV_oOS_Docs_Hub_Redirects::alias_map( $this->manifest( $slug_map ) );

		$this->assertSame( 'guide', $map['old-guide'] );
		$this->assertSame( 'guide', $map['legacy/guide'] );
		$this->assertSame( 'guide', $map['ancient'] );
		$this->assertSame( 'guide', $map['older'] );
		$this->assertArrayNotHasKey( 'guide', $map );
		// Existing slugs always win over aliases.
		$this->assertArrayNotHasKey( 'other-page', $map );
	}

	/**
	 * Test that resolve alias and unknown.
	 */
	public function test_resolve_alias_and_unknown() {
		$this->seed_manifest(
			array(
				'guide' => array(
					'slug'    => 'guide',
					'source'  => 'uploads',
					'aliases' => array( 'old-guide' ),
				),
			)
		);

		$this->assertSame( 'guide', NV_oOS_Docs_Hub_Redirects::resolve( 'old-guide' ) );
		$this->assertNull( NV_oOS_Docs_Hub_Redirects::resolve( 'guide' ) );
		$this->assertNull( NV_oOS_Docs_Hub_Redirects::resolve( 'nope' ) );
	}

	/**
	 * Test that history recorded on rename by relative path.
	 */
	public function test_history_recorded_on_rename_by_relative_path() {
		$previous = $this->manifest(
			array(
				'old-slug' => array(
					'slug'          => 'old-slug',
					'source'        => 'uploads',
					'relative_path' => 'docs/guide.md',
					'title'         => 'Guide',
				),
				'stable'   => array(
					'slug'          => 'stable',
					'source'        => 'uploads',
					'relative_path' => 'docs/stable.md',
					'title'         => 'Stable',
				),
			)
		);
		$new      = $this->manifest(
			array(
				'guide'  => array(
					'slug'          => 'guide',
					'source'        => 'uploads',
					'relative_path' => 'docs/guide.md',
					'title'         => 'Guide',
				),
				'stable' => array(
					'slug'          => 'stable',
					'source'        => 'uploads',
					'relative_path' => 'docs/stable.md',
					'title'         => 'Stable',
				),
			)
		);

		NV_oOS_Docs_Hub_Redirects::record_history( $previous, $new );
		$cache = new NV_oOS_Docs_Hub_Cache();
		$this->assertSame( array( 'old-slug' => 'guide' ), $cache->get_slug_history() );

		( new NV_oOS_Docs_Hub_Cache() )->set_manifest( $new );
		$this->assertSame( 'guide', NV_oOS_Docs_Hub_Redirects::resolve( 'old-slug' ) );
		$this->assertNull( NV_oOS_Docs_Hub_Redirects::resolve( 'stable' ) );
	}

	/**
	 * Test that history pruned to limit.
	 */
	public function test_history_pruned_to_limit() {
		$history = array();
		for ( $i = 0; $i < 200; $i++ ) {
			$history[ 'old-' . $i ] = 'page-' . $i;
		}
		( new NV_oOS_Docs_Hub_Cache() )->set_slug_history( $history );
		// A new rename must push the oldest entry out.
		$previous = $this->manifest(
			array(
				'renamed-old' => array(
					'slug'          => 'renamed-old',
					'source'        => 'uploads',
					'relative_path' => 'docs/x.md',
				),
			)
		);
		$new      = $this->manifest(
			array(
				'renamed-new' => array(
					'slug'          => 'renamed-new',
					'source'        => 'uploads',
					'relative_path' => 'docs/x.md',
				),
			)
		);
		NV_oOS_Docs_Hub_Redirects::record_history( $previous, $new );

		$stored = ( new NV_oOS_Docs_Hub_Cache() )->get_slug_history();
		$this->assertCount( 200, $stored );
		$this->assertArrayNotHasKey( 'old-0', $stored );
		$this->assertSame( 'renamed-new', $stored['renamed-old'] );
	}

	/**
	 * Test that multi hop and loop guard and missing target.
	 */
	public function test_multi_hop_and_loop_guard_and_missing_target() {
		$this->seed_manifest(
			array(
				'final' => array(
					'slug'   => 'final',
					'source' => 'uploads',
				),
			)
		);
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->set_slug_history(
			array(
				'old'    => 'middle',
				'middle' => 'final',
				'x'      => 'y',
				'y'      => 'x',
				'gone'   => 'nowhere',
			)
		);

		$this->assertSame( 'final', NV_oOS_Docs_Hub_Redirects::resolve( 'old' ) );
		$this->assertSame( 'final', NV_oOS_Docs_Hub_Redirects::resolve( 'middle' ) );
		$this->assertNull( NV_oOS_Docs_Hub_Redirects::resolve( 'x' ) );
		$this->assertNull( NV_oOS_Docs_Hub_Redirects::resolve( 'gone' ) );
	}

	/**
	 * Test that build map combines aliases and history.
	 */
	public function test_build_map_combines_aliases_and_history() {
		$this->seed_manifest(
			array(
				'guide' => array(
					'slug'    => 'guide',
					'source'  => 'uploads',
					'aliases' => array( 'alias-guide' ),
				),
			)
		);
		( new NV_oOS_Docs_Hub_Cache() )->set_slug_history(
			array(
				'old-guide' => 'guide',
				'dead'      => 'missing',
			)
		);

		$map = NV_oOS_Docs_Hub_Redirects::build_map();
		$this->assertSame( 'guide', $map['alias-guide'] );
		$this->assertSame( 'guide', $map['old-guide'] );
		$this->assertArrayNotHasKey( 'dead', $map );
	}

	/**
	 * Test that redirect response builds 301 location with query.
	 */
	public function test_redirect_response_builds_301_location_with_query() {
		$res = NV_oOS_Docs_Hub_Redirects::redirect_response( 'https://example.com/docs/guide', 301, 'ref=1&x=2' );
		$this->assertSame( 301, $res['status'] );
		$this->assertSame( 'https://example.com/docs/guide?ref=1&x=2', $res['headers']['Location'] );
		$this->assertSame( '', $res['body'] );
	}
}
