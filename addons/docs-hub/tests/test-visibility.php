<?php
/**
 * Tests for the Docs Hub visibility service and its surface enforcement.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.6.0
 */

/**
 * Visibility service tests.
 */
class Test_Docs_Hub_Visibility extends WP_UnitTestCase {

	/**
	 * Set up before each test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '0.6.0' );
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

		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-plugin.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-cache.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-visibility.php';

		wp_set_current_user( 0 );
	}

	/**
	 * Tear down after each test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		remove_all_filters( 'nvoos_docs_hub_user_groups' );
		remove_all_filters( 'nvoos_docs_hub_editor_capability' );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		wp_set_current_user( 0 );
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->clear();
		parent::tearDown();
	}

	/**
	 * Guest, subscriber and admin group sets + signature derivation.
	 *
	 * @return void
	 */
	public function test_user_groups_and_signatures() {
		$this->assertSame( array(), NV_oOS_Docs_Hub_Visibility::user_groups() );
		$this->assertSame( 'public', NV_oOS_Docs_Hub_Visibility::signature() );

		$subscriber = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );
		$groups = NV_oOS_Docs_Hub_Visibility::user_groups();
		$this->assertContains( 'logged-in', $groups );
		$this->assertContains( 'subscriber', $groups );
		$this->assertStringStartsWith( 'g:', NV_oOS_Docs_Hub_Visibility::signature() );

		$admin = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$admin_groups = NV_oOS_Docs_Hub_Visibility::user_groups();
		$this->assertContains( 'admin', $admin_groups );
		$this->assertContains( 'logged-in', $admin_groups );

		// Filterable groups affect the signature; only 'logged-in' → 'auth'.
		add_filter(
			'nvoos_docs_hub_user_groups',
			static function () {
				return array( 'logged-in' );
			}
		);
		$this->assertSame( array( 'logged-in' ), NV_oOS_Docs_Hub_Visibility::user_groups() );
		$this->assertSame( 'auth', NV_oOS_Docs_Hub_Visibility::signature() );

		// Group cap at 50.
		remove_all_filters( 'nvoos_docs_hub_user_groups' );
		add_filter(
			'nvoos_docs_hub_user_groups',
			static function () {
				return array_map(
					static function ( $n ) {
						return 'group-' . $n;
					},
					range( 1, 80 )
				);
			}
		);
		$this->assertCount( NV_oOS_Docs_Hub_Visibility::MAX_GROUPS, NV_oOS_Docs_Hub_Visibility::user_groups() );
	}

	/**
	 * Entry-level signature_for_meta hashes sorted audience groups.
	 *
	 * @return void
	 */
	public function test_signature_for_meta() {
		$this->assertSame( 'public', NV_oOS_Docs_Hub_Visibility::signature_for_meta( array() ) );
		$sig_a = NV_oOS_Docs_Hub_Visibility::signature_for_meta( array( 'audience' => array( 'b', 'a' ) ) );
		$sig_b = NV_oOS_Docs_Hub_Visibility::signature_for_meta( array( 'audience' => array( 'a', 'b' ) ) );
		$this->assertStringStartsWith( 'g:', $sig_a );
		$this->assertSame( $sig_a, $sig_b );
	}

	/**
	 * Read matrix: public, draft, audience, .context, hidden and public_access.
	 *
	 * @return void
	 */
	public function test_can_read_matrix() {
		$public  = array(
			'slug'   => 'public',
			'status' => 'published',
			'source' => 'base',
		);
		$draft   = array(
			'slug'   => 'draft',
			'status' => 'draft',
			'source' => 'base',
		);
		$gated   = array(
			'slug'     => 'gated',
			'status'   => 'published',
			'source'   => 'base',
			'audience' => array( 'engineering' ),
		);
		$context = array(
			'slug'   => 'private',
			'status' => 'published',
			'source' => 'context',
		);
		$hidden  = array(
			'slug'   => 'hidden',
			'status' => 'published',
			'source' => 'base',
			'hidden' => true,
		);

		// Guest.
		wp_set_current_user( 0 );
		$this->assertTrue( NV_oOS_Docs_Hub_Visibility::can_read( 'public', $public ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Visibility::can_read( 'draft', $draft ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Visibility::can_read( 'gated', $gated ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Visibility::can_read( 'private', $context ) );
		$this->assertTrue( NV_oOS_Docs_Hub_Visibility::can_read( 'hidden', $hidden ) );

		// Subscriber.
		$subscriber = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );
		$this->assertTrue( NV_oOS_Docs_Hub_Visibility::can_read( 'public', $public ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Visibility::can_read( 'draft', $draft ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Visibility::can_read( 'gated', $gated ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Visibility::can_read( 'private', $context ) );

		// Group membership via filter.
		add_filter(
			'nvoos_docs_hub_user_groups',
			static function ( $groups ) {
				$groups[] = 'engineering';
				return $groups;
			}
		);
		$this->assertTrue( NV_oOS_Docs_Hub_Visibility::can_read( 'gated', $gated ) );
		remove_all_filters( 'nvoos_docs_hub_user_groups' );

		// Editor capability (filterable) unlocks drafts.
		$editor = $this->factory->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );
		$this->assertFalse( NV_oOS_Docs_Hub_Visibility::can_read( 'draft', $draft ) );
		add_filter(
			'nvoos_docs_hub_editor_capability',
			static function () {
				return 'edit_posts';
			}
		);
		$this->assertTrue( NV_oOS_Docs_Hub_Visibility::can_read( 'draft', $draft ) );
		remove_all_filters( 'nvoos_docs_hub_editor_capability' );

		// Admin sees everything.
		$admin = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$this->assertTrue( NV_oOS_Docs_Hub_Visibility::can_read( 'draft', $draft ) );
		$this->assertTrue( NV_oOS_Docs_Hub_Visibility::can_read( 'gated', $gated ) );
		$this->assertTrue( NV_oOS_Docs_Hub_Visibility::can_read( 'private', $context ) );

		// public_access disabled blocks guests for audience-free pages.
		wp_set_current_user( 0 );
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'public_access' => false ) )
		);
		$this->assertFalse( NV_oOS_Docs_Hub_Visibility::can_read( 'public', $public ) );
	}

	/**
	 * Build a manifest fixture with mixed visibility.
	 *
	 * @return array
	 */
	private function manifest_fixture() {
		$entries = array(
			'public'          => array(
				'slug'     => 'public',
				'title'    => 'Public',
				'source'   => 'base',
				'status'   => 'published',
				'audience' => array(),
			),
			'draft'           => array(
				'slug'     => 'draft',
				'title'    => 'Draft',
				'source'   => 'base',
				'status'   => 'draft',
				'audience' => array(),
			),
			'gated'           => array(
				'slug'     => 'gated',
				'title'    => 'Gated',
				'source'   => 'base',
				'status'   => 'published',
				'audience' => array( 'engineering' ),
			),
			'hidden'          => array(
				'slug'     => 'hidden',
				'title'    => 'Hidden',
				'source'   => 'base',
				'status'   => 'published',
				'hidden'   => true,
				'audience' => array(),
			),
			'context-private' => array(
				'slug'     => 'context-private',
				'title'    => 'Private',
				'source'   => 'context',
				'status'   => 'published',
				'audience' => array(),
			),
		);

		$tree = array(
			array(
				'source'      => 'base',
				'plugin_name' => 'Core',
				'group_key'   => 'base|Core',
				'pages'       => array(
					array(
						'slug'  => 'public',
						'title' => 'Public',
						'order' => 1,
					),
					array(
						'slug'  => 'draft',
						'title' => 'Draft',
						'order' => 2,
					),
					array(
						'slug'  => 'gated',
						'title' => 'Gated',
						'order' => 3,
					),
				),
			),
			array(
				'source'      => 'context',
				'plugin_name' => 'Context',
				'group_key'   => 'context|Context',
				'pages'       => array(
					array(
						'slug'  => 'context-private',
						'title' => 'Private',
						'order' => 1,
					),
				),
			),
		);

		return array(
			'schema'        => 2,
			'version'       => '0.6.0',
			'built_at'      => time(),
			'cache_version' => 'fixture',
			'total_pages'   => 5,
			'broken_links'  => array(),
			'tree'          => $tree,
			'slug_map'      => $entries,
		);
	}

	/**
	 * Manifest filtering matrix: guest, subscriber, group member, admin.
	 *
	 * @return void
	 */
	public function test_filter_manifest_matrix() {
		$manifest = $this->manifest_fixture();

		wp_set_current_user( 0 );
		$guest     = NV_oOS_Docs_Hub_Visibility::filter_manifest( $manifest );
		$guest_out = array_column( $guest['tree'][0]['pages'], 'slug' );
		$this->assertSame( array( 'public' ), $guest_out );
		$this->assertNotContains( 'context', array_column( $guest['tree'], 'source' ) );
		$this->assertSame( array( 'public' ), array_keys( $guest['slug_map'] ) );
		$this->assertSame( 1, $guest['total_pages'] );

		$subscriber = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );
		$sub = NV_oOS_Docs_Hub_Visibility::filter_manifest( $manifest );
		$this->assertSame( array( 'public' ), array_column( $sub['tree'][0]['pages'], 'slug' ) );

		add_filter(
			'nvoos_docs_hub_user_groups',
			static function ( $groups ) {
				$groups[] = 'engineering';
				return $groups;
			}
		);
		$grouped = NV_oOS_Docs_Hub_Visibility::filter_manifest( $manifest );
		$this->assertSame( array( 'public', 'gated' ), array_column( $grouped['tree'][0]['pages'], 'slug' ) );
		$this->assertSame( 2, $grouped['total_pages'] );
		remove_all_filters( 'nvoos_docs_hub_user_groups' );

		$admin = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$admin_view = NV_oOS_Docs_Hub_Visibility::filter_manifest( $manifest );
		$sources    = array_column( $admin_view['tree'], 'source' );
		$this->assertContains( 'base', $sources );
		$this->assertContains( 'context', $sources );
		$base_slugs = array_column( $admin_view['tree'][0]['pages'], 'slug' );
		$this->assertSame( array( 'public', 'draft', 'gated' ), $base_slugs );
		// hidden is excluded from the manifest even for admins.
		$this->assertArrayNotHasKey( 'hidden', $admin_view['slug_map'] );
		// public + draft + gated + context-private.
		$this->assertSame( 4, $admin_view['total_pages'] );
	}

	/**
	 * Legacy manifests with string slug_map values filter without error.
	 *
	 * @return void
	 */
	public function test_filter_manifest_legacy_string_slug_map() {
		$manifest = array(
			'tree'     => array(
				array(
					'source'      => 'base',
					'plugin_name' => 'Core',
					'pages'       => array(
						array(
							'slug'  => 'readme',
							'title' => 'README',
							'order' => 0,
						),
					),
				),
			),
			'slug_map' => array( 'readme' => 'readme' ),
		);

		wp_set_current_user( 0 );
		$filtered = NV_oOS_Docs_Hub_Visibility::filter_manifest( $manifest );
		$this->assertArrayHasKey( 'readme', $filtered['slug_map'] );
		$this->assertSame( 1, $filtered['total_pages'] );
	}

	/**
	 * Search index filtering matrix.
	 *
	 * @return void
	 */
	public function test_filter_search_index_matrix() {
		$entries  = array(
			array(
				'slug'       => 'public',
				'title'      => 'Public',
				'source'     => 'base',
				'status'     => 'published',
				'searchable' => true,
			),
			array(
				'slug'       => 'draft',
				'title'      => 'Draft',
				'source'     => 'base',
				'status'     => 'draft',
				'searchable' => true,
			),
			array(
				'slug'       => 'gated',
				'title'      => 'Gated',
				'source'     => 'base',
				'status'     => 'published',
				'searchable' => true,
				'audience'   => array( 'engineering' ),
			),
			array(
				'slug'       => 'hidden',
				'title'      => 'Hidden',
				'source'     => 'base',
				'status'     => 'published',
				'hidden'     => true,
				'searchable' => true,
			),
			array(
				'slug'       => 'no-search',
				'title'      => 'No search',
				'source'     => 'base',
				'status'     => 'published',
				'searchable' => false,
			),
			array(
				'slug'       => 'context-private',
				'title'      => 'Private',
				'source'     => 'context',
				'status'     => 'published',
				'searchable' => true,
			),
		);
		$manifest = array( 'slug_map' => array() );

		wp_set_current_user( 0 );
		$guest = NV_oOS_Docs_Hub_Visibility::filter_search_index( $entries, $manifest );
		$this->assertSame( array( 'public' ), array_column( $guest, 'slug' ) );

		$subscriber = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );
		add_filter(
			'nvoos_docs_hub_user_groups',
			static function ( $groups ) {
				$groups[] = 'engineering';
				return $groups;
			}
		);
		$grouped = NV_oOS_Docs_Hub_Visibility::filter_search_index( $entries, $manifest );
		$this->assertSame( array( 'public', 'gated' ), array_column( $grouped, 'slug' ) );
		remove_all_filters( 'nvoos_docs_hub_user_groups' );

		$admin = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$admin_view = NV_oOS_Docs_Hub_Visibility::filter_search_index( $entries, $manifest );
		$this->assertSame( array( 'public', 'draft', 'gated', 'context-private' ), array_column( $admin_view, 'slug' ) );
	}

	/**
	 * Cache header policy and suffix helpers.
	 *
	 * @return void
	 */
	public function test_cache_headers_and_suffix() {
		$public = NV_oOS_Docs_Hub_Visibility::cache_headers( 'public', 'abc123' );
		$this->assertSame( 'public, max-age=300', $public['Cache-Control'] );
		$this->assertSame( 'W/"abc123"', $public['ETag'] );

		$auth = NV_oOS_Docs_Hub_Visibility::cache_headers( 'auth' );
		$this->assertSame( 'private, no-store', $auth['Cache-Control'] );
		$this->assertArrayNotHasKey( 'ETag', $auth );

		$this->assertSame( '', NV_oOS_Docs_Hub_Visibility::cache_suffix( 'public' ) );
		$this->assertSame( '-auth', NV_oOS_Docs_Hub_Visibility::cache_suffix( 'auth' ) );
		$this->assertSame( '-g-abc123', NV_oOS_Docs_Hub_Visibility::cache_suffix( 'g:abc123' ) );
	}

	/**
	 * Cache adapters segregate non-public signatures from the public canonical files.
	 *
	 * @return void
	 */
	public function test_cache_signature_segregation() {
		$cache   = new NV_oOS_Docs_Hub_Cache();
		$public  = array( 'marker' => 'public' );
		$private = array( 'marker' => 'auth' );

		$this->assertTrue( $cache->set_manifest( $public ) );
		$this->assertTrue( $cache->set_manifest( $private, 'auth' ) );

		$this->assertSame( $public, $cache->get_manifest() );
		$this->assertSame( $private, $cache->get_manifest( 'auth' ) );

		$upload = wp_upload_dir();
		$dir    = $upload['basedir'] . '/nvoos-docs-hub';
		$this->assertFileExists( $dir . '/manifest.json' );
		$this->assertFileExists( $dir . '/manifest-auth.json' );

		$cache->set_search_index( array( array( 'slug' => 'public' ) ) );
		$cache->set_search_index( array( array( 'slug' => 'private' ) ), 'auth' );
		$this->assertSame( array( array( 'slug' => 'public' ) ), $cache->get_search_index() );
		$this->assertSame( array( array( 'slug' => 'private' ) ), $cache->get_search_index( 'auth' ) );
		$this->assertFileExists( $dir . '/search-index-auth.json' );
	}

	/**
	 * Sitemap entries include only public + indexable pages.
	 *
	 * @return void
	 */
	public function test_sitemap_entries_filtering() {
		$manifest                        = $this->manifest_fixture();
		$manifest['slug_map']['noindex'] = array(
			'slug'    => 'noindex',
			'source'  => 'base',
			'status'  => 'published',
			'noindex' => true,
		);
		$manifest['tree'][0]['pages'][]  = array(
			'slug'  => 'noindex',
			'title' => 'Noindex',
			'order' => 9,
		);

		$entries = NV_oOS_Docs_Hub_Visibility::sitemap_entries( $manifest );
		$slugs   = array_column( $entries, 'slug' );
		$this->assertSame( array( 'public' ), $slugs );
	}

	/**
	 * REST endpoints apply the shared visibility filter and cache headers.
	 *
	 * @return void
	 */
	public function test_rest_enforces_visibility_and_cache_headers() {
		require_once NVOOS_DOCS_HUB_PATH . 'includes/jobs/class-nvoos-docs-hub-rebuild-state.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/jobs/class-nvoos-docs-hub-rebuild-job.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/jobs/class-nvoos-docs-hub-rebuild-pipeline.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/rest/class-nvoos-docs-hub-rest.php';

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
		NV_oOS_Docs_Hub_REST::register_routes();

		$manifest = $this->manifest_fixture();
		$cache    = new NV_oOS_Docs_Hub_Cache();
		$cache->set_manifest( $manifest );

		// Guest manifest: public only + public cache header + ETag.
		wp_set_current_user( 0 );
		$response = $wp_rest_server->dispatch( new WP_REST_Request( 'GET', '/nvoos-docs/v1/manifest' ) );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( array( 'public' ), array_keys( $data['slug_map'] ) );
		$this->assertSame( 'public, max-age=300', $response->get_headers()['Cache-Control'] );
		$this->assertArrayHasKey( 'ETag', $response->get_headers() );

		// Subscriber manifest: same filtered content, private no-store.
		$subscriber = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );
		$response = $wp_rest_server->dispatch( new WP_REST_Request( 'GET', '/nvoos-docs/v1/manifest' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'private, no-store', $response->get_headers()['Cache-Control'] );
		$this->assertSame( array( 'public' ), array_keys( $response->get_data()['slug_map'] ) );

		// Page visibility: draft page → 404 for guests, 403 for logged-in, 200 for admin.
		$cache->set_page(
			'draft',
			array(
				'slug'          => 'draft',
				'title'         => 'Draft',
				'content'       => '# Draft',
				'source'        => 'base',
				'plugin_name'   => 'Core',
				'status'        => 'draft',
				'audience'      => array(),
				'tags'          => array(),
				'description'   => '',
				'last_modified' => 123,
				'relative_path' => 'draft.md',
				'toc'           => array(),
				'prev'          => null,
				'next'          => null,
			)
		);

		wp_set_current_user( 0 );
		$guest_page = $wp_rest_server->dispatch( new WP_REST_Request( 'GET', '/nvoos-docs/v1/pages/draft' ) );
		$this->assertSame( 404, $guest_page->get_status() );

		wp_set_current_user( $subscriber );
		$sub_page = $wp_rest_server->dispatch( new WP_REST_Request( 'GET', '/nvoos-docs/v1/pages/draft' ) );
		$this->assertSame( 403, $sub_page->get_status() );

		$admin = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$admin_page = $wp_rest_server->dispatch( new WP_REST_Request( 'GET', '/nvoos-docs/v1/pages/draft' ) );
		$this->assertSame( 200, $admin_page->get_status() );

		$wp_rest_server = null;
	}
}
