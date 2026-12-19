<?php
/**
 * Tests for the extended REST /search endpoint (Search 2.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.9.0
 */

/**
 * REST search endpoint tests.
 */
class Test_Docs_Hub_REST_Search extends WP_UnitTestCase {

	/**
	 * REST server instance.
	 *
	 * @var WP_REST_Server
	 */
	protected $server;

	/**
	 * Temporary uploads root.
	 *
	 * @var string
	 */
	private $test_uploads;

	/**
	 * Set up before each test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '0.9.0' );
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

		foreach ( array(
			'includes/class-nvoos-docs-hub-plugin.php',
			'includes/class-nvoos-docs-hub-frontmatter.php',
			'includes/class-nvoos-docs-hub-visibility.php',
			'includes/class-nvoos-docs-hub-search-indexer.php',
			'includes/class-nvoos-docs-hub-search.php',
			'includes/class-nvoos-docs-hub-cache.php',
			'includes/class-nvoos-docs-hub-llms.php',
			'includes/rest/class-nvoos-docs-hub-rest.php',
		) as $file ) {
			require_once NVOOS_DOCS_HUB_PATH . $file;
		}

		$this->test_uploads = sys_get_temp_dir() . '/nvoos-dh-rest-search-' . uniqid();
		wp_mkdir_p( $this->test_uploads );
		add_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );

		wp_set_current_user( 0 );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		( new NV_oOS_Docs_Hub_Cache() )->clear();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init', $wp_rest_server );
		NV_oOS_Docs_Hub_REST::register_routes();

		$this->seed();
	}

	/**
	 * Tear down after each test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		remove_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );
		wp_set_current_user( 0 );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		$this->remove_directory( $this->test_uploads );
		parent::tearDown();
	}

	/**
	 * Redirect uploads at the temp directory.
	 *
	 * @param array $uploads Upload dir info.
	 * @return array
	 */
	public function filter_upload_dir( $uploads ) {
		$uploads['basedir'] = $this->test_uploads;
		$uploads['baseurl'] = 'http://example.com/uploads';
		return $uploads;
	}

	/**
	 * Seed a manifest and a schema v2 search bundle.
	 *
	 * @return void
	 */
	private function seed() {
		$cache = new NV_oOS_Docs_Hub_Cache();
		$docs  = array(
			array(
				'slug'        => 'deploy-guide',
				'title'       => 'Deploying the Plugin',
				'description' => 'How to deploy to production.',
				'tags'        => array( 'ops' ),
				'keywords'    => array( 'deploy' ),
				'type'        => 'how-to',
				'source'      => 'base',
				'plugin_name' => 'Core',
				'boost'       => 1.0,
				'headings'    => array(
					array(
						'text'   => 'Run',
						'anchor' => 'run',
					),
				),
				'chunks'      => array(
					array(
						'text'   => 'Run the deploy command to publish. The deployment pipeline uploads assets.',
						'anchor' => 'run',
					),
				),
			),
			array(
				'slug'        => 'install-guide',
				'title'       => 'Install Guide',
				'description' => 'Get started quickly.',
				'tags'        => array( 'setup' ),
				'keywords'    => array(),
				'type'        => 'tutorial',
				'source'      => 'uploads',
				'plugin_name' => 'Core',
				'boost'       => 1.0,
				'chunks'      => array(
					array(
						'text'   => 'Install the docs hub and deploy it with one click.',
						'anchor' => 'install',
					),
				),
			),
			array(
				'slug'        => 'context-secret',
				'title'       => 'Context Deploy Notes',
				'description' => '',
				'tags'        => array(),
				'type'        => 'reference',
				'source'      => 'context',
				'plugin_name' => 'Context',
				'boost'       => 1.0,
				'chunks'      => array(
					array(
						'text'   => 'Deploy secrets stored in context.',
						'anchor' => '',
					),
				),
			),
			array(
				'slug'        => 'draft-page',
				'title'       => 'Deploy Draft',
				'description' => '',
				'tags'        => array(),
				'type'        => 'reference',
				'source'      => 'base',
				'plugin_name' => 'Core',
				'boost'       => 1.0,
				'status'      => 'draft',
				'chunks'      => array(
					array(
						'text'   => 'Deploy draft notes.',
						'anchor' => '',
					),
				),
			),
		);

		$cache->set_manifest(
			array(
				'schema'        => 2,
				'cache_version' => 'cv-test-1',
				'built_at'      => time(),
				'tree'          => array(),
				'slug_map'      => array(),
				'total_pages'   => 0,
				'broken_links'  => array(),
			)
		);
		$cache->set_search_bundle( NV_oOS_Docs_Hub_Search_Indexer::build_bundle( $docs, array( 'cache_version' => 'cv-test-1' ) ) );
	}

	/**
	 * Dispatch a search request.
	 *
	 * @param array  $params Request params.
	 * @param string $method HTTP method.
	 * @return WP_REST_Response
	 */
	private function request( $params = array(), $method = 'GET' ) {
		$request = new WP_REST_Request( $method, '/nvoos-docs/v1/search' );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return $this->server->dispatch( $request );
	}

	/**
	 * Response shape carries the legacy fields plus v2 fields.
	 *
	 * @return void
	 */
	public function test_search_shape_and_back_compat() {
		$response = $this->request( array( 'q' => 'deploy' ) );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertArrayHasKey( 'results', $data );
		$this->assertArrayHasKey( 'total', $data );
		$this->assertArrayHasKey( 'query', $data );
		$this->assertArrayHasKey( 'limit', $data );
		$this->assertArrayHasKey( 'offset', $data );
		$this->assertSame( 20, $data['limit'] );
		$this->assertSame( 0, $data['offset'] );
		$this->assertSame( 'deploy', $data['query'] );
		$this->assertGreaterThanOrEqual( 2, $data['total'] );

		$slugs = array_column( $data['results'], 'slug' );
		$this->assertContains( 'deploy-guide', $slugs );
		$this->assertContains( 'install-guide', $slugs );
		$this->assertNotContains( 'draft-page', $slugs );
		$this->assertNotContains( 'context-secret', $slugs );

		$first = $data['results'][0];
		foreach ( array( 'slug', 'title', 'description', 'snippet', 'highlights', 'anchor', 'score', 'match_type', 'url', 'md_url', 'source', 'plugin_name', 'type', 'excerpt' ) as $key ) {
			$this->assertArrayHasKey( $key, $first, "Missing result key: {$key}" );
		}
		$this->assertSame( $first['snippet'], $first['excerpt'] );
		$this->assertSame( 'deploy-guide', $first['slug'] );
		$this->assertSame( 'title', $first['match_type'] );
	}

	/**
	 * Filters and pagination work through REST.
	 *
	 * @return void
	 */
	public function test_search_filters_and_pagination() {
		$uploads = $this->request(
			array(
				'q'      => 'deploy',
				'source' => 'uploads',
			)
		);
		$this->assertSame( array( 'install-guide' ), array_column( $uploads->get_data()['results'], 'slug' ) );

		$type = $this->request(
			array(
				'q'    => 'deploy',
				'type' => 'how-to',
			)
		);
		$this->assertSame( array( 'deploy-guide' ), array_column( $type->get_data()['results'], 'slug' ) );

		$tag = $this->request(
			array(
				'q'   => 'deploy',
				'tag' => 'ops',
			)
		);
		$this->assertSame( array( 'deploy-guide' ), array_column( $tag->get_data()['results'], 'slug' ) );

		$first  = $this->request(
			array(
				'q'      => 'deploy',
				'limit'  => 1,
				'offset' => 0,
			)
		);
		$second = $this->request(
			array(
				'q'      => 'deploy',
				'limit'  => 1,
				'offset' => 1,
			)
		);
		$full   = $this->request( array( 'q' => 'deploy' ) );

		$first_data = $first->get_data();
		$this->assertCount( 1, $first_data['results'] );
		$this->assertSame( 1, $first_data['limit'] );
		$this->assertSame( 0, $first_data['offset'] );
		$this->assertSame( $full->get_data()['total'], $first_data['total'] );

		$second_data = $second->get_data();
		$this->assertSame( 1, $second_data['offset'] );
		$this->assertSame( $full->get_data()['results'][1]['slug'], $second_data['results'][0]['slug'] );

		$clamped = $this->request(
			array(
				'q'     => 'deploy',
				'limit' => 999,
			)
		);
		$this->assertSame( 50, $clamped->get_data()['limit'] );
	}

	/**
	 * Invalid type filter returns 400 invalid_type.
	 *
	 * @return void
	 */
	public function test_invalid_type_returns_400() {
		$response = $this->request(
			array(
				'q'    => 'deploy',
				'type' => 'bogus',
			)
		);
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'invalid_type', $response->get_data()['code'] );

		$empty = $this->request( array( 'q' => '' ) );
		$this->assertSame( 400, $empty->get_status() );
		$this->assertSame( 'missing_query', $empty->get_data()['code'] );
	}

	/**
	 * Responses carry a weak ETag and honour If-None-Match with 304.
	 *
	 * @return void
	 */
	public function test_etag_and_304() {
		$first   = $this->request( array( 'q' => 'deploy' ) );
		$headers = $first->get_headers();
		$this->assertArrayHasKey( 'ETag', $headers );
		$this->assertArrayHasKey( 'Cache-Control', $headers );
		$this->assertStringStartsWith( 'W/"', $headers['ETag'] );
		$this->assertStringContainsString( 'public', $headers['Cache-Control'] );

		$second = new WP_REST_Request( 'GET', '/nvoos-docs/v1/search' );
		$second->set_param( 'q', 'deploy' );
		$second->set_header( 'If-None-Match', $headers['ETag'] );
		$not_modified = $this->server->dispatch( $second );
		$this->assertSame( 304, $not_modified->get_status() );

		$other = new WP_REST_Request( 'GET', '/nvoos-docs/v1/search' );
		$other->set_param( 'q', 'install' );
		$other->set_header( 'If-None-Match', $headers['ETag'] );
		$fresh = $this->server->dispatch( $other );
		$this->assertSame( 200, $fresh->get_status() );
		$this->assertNotSame( $headers['ETag'], $fresh->get_headers()['ETag'] );
	}

	/**
	 * Visibility is preserved: drafts and context stay hidden from guests.
	 *
	 * @return void
	 */
	public function test_visibility() {
		$guest = $this->request( array( 'q' => 'deploy' ) )->get_data();
		$this->assertNotContains( 'context', array_column( $guest['results'], 'source' ) );
		$this->assertNotContains( 'draft-page', array_column( $guest['results'], 'slug' ) );

		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );
		$sub = $this->request( array( 'q' => 'deploy' ) )->get_data();
		$this->assertNotContains( 'context-secret', array_column( $sub['results'], 'slug' ) );
		$this->assertNotContains( 'draft-page', array_column( $sub['results'], 'slug' ) );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$admin_data = $this->request( array( 'q' => 'deploy' ) )->get_data();
		$slugs      = array_column( $admin_data['results'], 'slug' );
		$this->assertContains( 'context-secret', $slugs );
		$this->assertContains( 'draft-page', $slugs );

		// Non-public responses must not be publicly cacheable.
		$headers = $this->request( array( 'q' => 'deploy' ) )->get_headers();
		$this->assertArrayNotHasKey( 'ETag', $headers );
		$this->assertStringContainsString( 'private', $headers['Cache-Control'] );
	}

	/**
	 * Legacy v1 index rows remain searchable after the upgrade.
	 *
	 * @return void
	 */
	public function test_legacy_index_rows_still_work() {
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->clear();
		$cache->set_search_index(
			array(
				array(
					'slug'        => 'home',
					'title'       => 'Home',
					'excerpt'     => 'Body for home landing',
					'plugin_name' => 'Core',
					'source'      => 'uploads',
					'tags'        => array( 'start' ),
				),
				array(
					'slug'        => 'guide',
					'title'       => 'Public installation guide',
					'excerpt'     => 'How to install the plugin on any site.',
					'plugin_name' => 'Core',
					'source'      => 'base',
				),
			)
		);

		$body = $this->request( array( 'q' => 'Body' ) )->get_data();
		$this->assertSame( 1, $body['total'] );
		$this->assertSame( 'home', $body['results'][0]['slug'] );
		$this->assertSame( $body['results'][0]['snippet'], $body['results'][0]['excerpt'] );

		$install = $this->request( array( 'q' => 'installation' ) )->get_data();
		$this->assertContains( 'guide', array_column( $install['results'], 'slug' ) );
	}

	/**
	 * The search_max_results setting supplies the default limit when omitted.
	 *
	 * @return void
	 */
	public function test_default_limit_uses_setting() {
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'search_max_results' => 5 ) )
		);

		$response = $this->request( array( 'q' => 'deploy' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 5, $response->get_data()['limit'] );

		$explicit = $this->request(
			array(
				'q'     => 'deploy',
				'limit' => 3,
			)
		);
		$this->assertSame( 3, $explicit->get_data()['limit'] );
	}

	/**
	 * A missing index returns the stable empty envelope with fallback flag.
	 *
	 * @return void
	 */
	public function test_no_index_envelope() {
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		$response = $this->request( array( 'q' => 'deploy' ) );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( array(), $data['results'] );
		$this->assertSame( 0, $data['total'] );
		$this->assertSame( 'deploy', $data['query'] );
		$this->assertSame( 20, $data['limit'] );
		$this->assertSame( 0, $data['offset'] );
		$this->assertTrue( ! empty( $data['fallback'] ) );
	}

	/**
	 * Recursively remove a directory.
	 *
	 * @param string $dir Directory.
	 * @return void
	 */
	private function remove_directory( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$files = array_diff( scandir( $dir ), array( '.', '..' ) );
		foreach ( $files as $file ) {
			$path = $dir . DIRECTORY_SEPARATOR . $file;
			if ( is_dir( $path ) && ! is_link( $path ) ) {
				$this->remove_directory( $path );
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture cleanup.
				unlink( $path );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Test fixture cleanup.
		rmdir( $dir );
	}
}
