<?php
/**
 * Tests for the Docs Editor REST controller (0.12.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.12.0
 */

/**
 * Tests for the Docs Editor REST controller (0.12.0).
 */
class Test_Docs_Hub_Editor_REST extends WP_UnitTestCase {

	/**
	 * REST server instance.
	 *
	 * @var WP_REST_Server
	 */
	protected $server;

	/**
	 * Temporary uploads directory for the test.
	 *
	 * @var string
	 */
	private $test_uploads;

	/**
	 * Editable content root directory.
	 *
	 * @var string
	 */
	private $content_root;

	/**
	 * Seeded remote cache file path.
	 *
	 * @var string
	 */
	private $remote_cache_file;

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	private $admin;

	/**
	 * Set up the test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '0.12.0' );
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
			'includes/class-nvoos-docs-hub-scanner.php',
			'includes/class-nvoos-docs-hub-frontmatter.php',
			'includes/class-nvoos-docs-hub-visibility.php',
			'includes/class-nvoos-docs-hub-indexer.php',
			'includes/class-nvoos-docs-hub-search-indexer.php',
			'includes/class-nvoos-docs-hub-llms.php',
			'includes/class-nvoos-docs-hub-cache.php',
			'includes/class-nvoos-docs-hub-lint.php',
			'includes/class-nvoos-docs-hub-renderer.php',
			'includes/class-nvoos-docs-hub-redirects.php',
			'includes/class-nvoos-docs-hub-audit.php',
			'includes/class-nvoos-docs-hub-edit-log.php',
			'includes/class-nvoos-docs-hub-writer.php',
			'includes/class-nvoos-docs-hub-revisions.php',
			'includes/jobs/class-nvoos-docs-hub-rebuild-state.php',
			'includes/jobs/class-nvoos-docs-hub-rebuild-job.php',
			'includes/jobs/class-nvoos-docs-hub-rebuild-pipeline.php',
			'includes/rest/class-nvoos-docs-hub-editor-rest.php',
			'includes/class-nvoos-docs-hub-github-pr.php',
		) as $file ) {
			require_once $base . $file;
		}

		$this->test_uploads = sys_get_temp_dir() . '/nvoos-dh-editor-rest-' . uniqid();
		wp_mkdir_p( $this->test_uploads . '/nvoos-docs-hub/content/guides' );
		$this->content_root = $this->test_uploads . '/nvoos-docs-hub/content';
		add_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );

		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'editor_enabled'          => true,
					'editor_editable_sources' => array( 'uploads' ),
					'revisions_max'           => 5,
					'public_access'           => true,
				)
			)
		);

		delete_option( NV_oOS_Docs_Hub_Edit_Log::OPTION_KEY );
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		NV_oOS_Docs_Hub_Rebuild_State::reset();
		NV_oOS_Docs_Hub_Writer::register();

		// Seed a remote page (cached copy + manifest entry) for PR-authoring tests (0.13.0).
		wp_mkdir_p( $this->test_uploads . '/nvoos-docs-hub/remote' );
		$this->remote_cache_file = $this->test_uploads . '/nvoos-docs-hub/remote/remote123.md';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test fixture.
		file_put_contents(
			$this->remote_cache_file,
			"---\ntitle: Remote Guide\ndescription: Imported guide\n---\n\n# Remote Guide\n\nRemote body.\n"
		);
		$base_sha = str_repeat( 'a', 40 );
		( new NV_oOS_Docs_Hub_Cache() )->set_manifest(
			array(
				'schema'   => 2,
				'slug_map' => array(
					'remote-guide' => array(
						'title'         => 'Remote Guide',
						'source'        => 'remote',
						'relative_path' => 'docs/guide.md',
						'path'          => $this->remote_cache_file,
						'status'        => 'published',
						'type'          => 'how-to',
						'remote_url'    => 'https://github.com/acme/widgets/blob/' . $base_sha . '/docs/guide.md',
						'repo_owner'    => 'acme',
						'repo_name'     => 'widgets',
						'repo_ref'      => $base_sha,
						'repo_path'     => 'docs/guide.md',
					),
				),
			)
		);

		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );

		$this->seed_page(
			'guides/welcome.md',
			"---\ntitle: Welcome\ndescription: A welcome guide\n---\n\n# Welcome\n\nHello.\n"
		);

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init', $wp_rest_server );
		NV_oOS_Docs_Hub_Editor_REST::register_routes();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		remove_all_filters( 'nvoos_docs_hub_edit_capability' );
		remove_all_filters( 'nvoos_docs_hub_editable_sources' );
		remove_all_filters( 'nvoos_docs_hub_revisions_max' );
		remove_all_filters( 'pre_http_request' );
		remove_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_set_current_user( 0 );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		delete_option( NV_oOS_Docs_Hub_Edit_Log::OPTION_KEY );
		delete_option( NV_oOS_Docs_Hub_GitHub_PR::TOKEN_OPTION );
		NV_oOS_Docs_Hub_Rebuild_State::reset();
		wp_clear_scheduled_hook( NV_oOS_Docs_Hub_Rebuild_Pipeline::TICK_HOOK );
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		$this->remove_directory( $this->test_uploads );
		parent::tearDown();
	}

	/**
	 * Filter upload dir.
	 *
	 * @param mixed $uploads Parameter.
	 */
	public function filter_upload_dir( $uploads ) {
		$uploads['basedir'] = $this->test_uploads;
		$uploads['baseurl'] = 'http://example.com/uploads';
		return $uploads;
	}

	/**
	 * Seed page.
	 *
	 * @param mixed $relative Parameter.
	 * @param mixed $full Parameter.
	 */
	private function seed_page( $relative, $full ) {
		$path = $this->content_root . '/' . $relative;
		wp_mkdir_p( dirname( $path ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test fixture.
		file_put_contents( $path, $full );
		return $path;
	}

	/**
	 * Remove directory.
	 *
	 * @param mixed $dir Parameter.
	 */
	private function remove_directory( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = scandir( $dir );
		foreach ( is_array( $items ) ? $items : array() as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $dir . '/' . $item;
			if ( is_link( $path ) || is_file( $path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture cleanup.
				unlink( $path );
			} elseif ( is_dir( $path ) ) {
				$this->remove_directory( $path );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Test fixture cleanup.
		rmdir( $dir );
	}

	/**
	 * Request.
	 *
	 * @param mixed $route Parameter.
	 * @param mixed $params Parameter.
	 * @param mixed $method Parameter.
	 * @param mixed $with_nonce Parameter.
	 */
	private function request( $route, $params = array(), $method = 'POST', $with_nonce = true ) {
		$request = new WP_REST_Request( $method, '/nvoos-docs/v1' . $route );
		$request->set_header( 'content-type', 'application/json' );
		if ( $with_nonce ) {
			$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		}
		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} else {
			foreach ( $params as $key => $value ) {
				$request->set_param( $key, $value );
			}
		}
		return $this->server->dispatch( $request );
	}

	/**
	 * Test that routes require enabled capability and nonce.
	 */
	public function test_routes_require_enabled_capability_and_nonce() {
		$pages = $this->request( '/editor/pages', array(), 'GET' );
		$this->assertSame( 200, $pages->get_status() );
		$this->assertSame( 'no-store', $pages->get_headers()['Cache-Control'] );

		$no_nonce = $this->request( '/editor/pages', array(), 'GET', false );
		$this->assertSame( 403, $no_nonce->get_status() );
		$this->assertSame( 'invalid_nonce', $no_nonce->get_data()['code'] );

		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );
		$forbidden = $this->request( '/editor/pages', array(), 'GET' );
		$this->assertSame( 403, $forbidden->get_status() );
		$this->assertSame( 'forbidden', $forbidden->get_data()['code'] );

		wp_set_current_user( $this->admin );
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'editor_enabled' => false ) )
		);
		$disabled = $this->request( '/editor/pages', array(), 'GET' );
		$this->assertSame( 403, $disabled->get_status() );
		$this->assertSame( 'editor_disabled', $disabled->get_data()['code'] );
	}

	/**
	 * Test that get pages lists editable pages and metadata.
	 */
	public function test_get_pages_lists_editable_pages_and_metadata() {
		$response = $this->request( '/editor/pages', array(), 'GET' );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();

		$this->assertTrue( $data['enabled'] );
		$this->assertTrue( $data['can_edit'] );
		$this->assertSame( array( 'uploads' ), $data['editable_sources'] );
		$this->assertSame( 5, $data['revisions_max'] );
		$this->assertContains( 'how-to', $data['types'] );
		$this->assertContains( 'draft', $data['statuses'] );
		$this->assertContains( 'verified', $data['verification_statuses'] );

		$slugs = wp_list_pluck( $data['pages'], 'slug' );
		$this->assertContains( 'guides/welcome', $slugs );
	}

	/**
	 * Test that get page returns body frontmatter lint and revisions.
	 */
	public function test_get_page_returns_body_frontmatter_lint_and_revisions() {
		$response = $this->request( '/editor/page', array( 'slug' => 'guides/welcome' ), 'GET' );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();

		$this->assertSame( 'guides/welcome', $data['slug'] );
		$this->assertSame( 'guides/welcome.md', $data['relative_path'] );
		$this->assertSame( 'uploads', $data['source'] );
		$this->assertStringContainsString( '# Welcome', $data['content'] );
		$this->assertStringNotContainsString( 'title: Welcome', $data['content'] );
		$this->assertSame( 'Welcome', $data['frontmatter']['title'] );
		$this->assertSame( 'A welcome guide', $data['frontmatter']['description'] );
		$this->assertArrayHasKey( 'items', $data['lint'] );
		$this->assertIsArray( $data['revisions'] );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
	}

	/**
	 * Test that get page rejects invalid slug and missing page.
	 */
	public function test_get_page_rejects_invalid_slug_and_missing_page() {
		$invalid = $this->request( '/editor/page', array( 'slug' => '../../etc/passwd' ), 'GET' );
		$this->assertSame( 400, $invalid->get_status() );
		$this->assertSame( 'invalid_slug', $invalid->get_data()['code'] );

		$missing = $this->request( '/editor/page', array( 'slug' => 'guides/missing' ), 'GET' );
		$this->assertSame( 404, $missing->get_status() );
		$this->assertSame( 'not_found', $missing->get_data()['code'] );
	}

	/**
	 * Test that save update writes file snapshots and enqueues rebuild.
	 */
	public function test_save_update_writes_file_snapshots_and_enqueues_rebuild() {
		$response = $this->request(
			'/editor/save',
			array(
				'slug'        => 'guides/welcome',
				'content'     => "# Welcome\n\nUpdated body.",
				'frontmatter' => array(
					'title'       => 'Welcome',
					'description' => 'Updated desc',
				),
				'status'      => 'publish',
				'message'     => 'Fix typo',
			)
		);
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$data = $response->get_data();

		$this->assertSame( 'guides/welcome', $data['slug'] );
		$this->assertSame( 'published', $data['status'] );
		$this->assertFalse( $data['unchanged'] );
		$this->assertNotEmpty( $data['revision_id'] );
		$this->assertIsArray( $data['rebuild'] );
		$this->assertArrayHasKey( 'job_id', $data['rebuild'] );
		$this->assertArrayHasKey( 'lint', $data );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );

		$path = $this->content_root . '/guides/welcome.md';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test fixture read.
		$raw    = file_get_contents( $path );
		$parser = new NV_oOS_Docs_Hub_Frontmatter();
		$parsed = $parser->parse( $raw );
		$this->assertSame( 'Updated desc', $parsed['data']['description'] );
		$this->assertStringContainsString( 'Updated body.', $raw );

		// The previous content was snapshotted.
		$revisions = NV_oOS_Docs_Hub_Revisions::list_for( 'guides/welcome' );
		$this->assertCount( 1, $revisions );
		$snapshot = NV_oOS_Docs_Hub_Revisions::get( 'guides/welcome', $revisions[0]['id'] );
		$this->assertStringContainsString( 'Hello.', $snapshot['content'] );
		$this->assertSame( 'Fix typo', $snapshot['meta']['message'] );

		// Edit audit log recorded the update for the current user.
		$log = NV_oOS_Docs_Hub_Edit_Log::recent( 1 );
		$this->assertSame( 'update', $log[0]['action'] );
		$this->assertSame( 'guides/welcome', $log[0]['slug'] );
		$this->assertSame( $this->admin, $log[0]['user_id'] );

		// Saving identical content is a no-op: no revision and no rebuild.
		$again = $this->request(
			'/editor/save',
			array(
				'slug'        => 'guides/welcome',
				'content'     => "# Welcome\n\nUpdated body.",
				'frontmatter' => array(
					'title'       => 'Welcome',
					'description' => 'Updated desc',
				),
				'status'      => 'publish',
			)
		);
		$this->assertSame( 200, $again->get_status() );
		$this->assertTrue( $again->get_data()['unchanged'] );
		$this->assertNull( $again->get_data()['rebuild'] );
	}

	/**
	 * Test that save create new page and reject duplicate and traversal.
	 */
	public function test_save_create_new_page_and_reject_duplicate_and_traversal() {
		$created = $this->request(
			'/editor/save',
			array(
				'new_path'    => 'guides/new-page.md',
				'content'     => "# New Page\n\nBody.",
				'frontmatter' => array(
					'title'       => 'New Page',
					'description' => 'New desc',
				),
			)
		);
		$this->assertSame( 200, $created->get_status(), wp_json_encode( $created->get_data() ) );
		$this->assertSame( 'guides/new-page', $created->get_data()['slug'] );
		$this->assertFileExists( $this->content_root . '/guides/new-page.md' );
		$this->assertArrayHasKey( 'job_id', $created->get_data()['rebuild'] );

		$log = NV_oOS_Docs_Hub_Edit_Log::recent( 1 );
		$this->assertSame( 'create', $log[0]['action'] );

		$duplicate = $this->request(
			'/editor/save',
			array(
				'new_path'    => 'guides/new-page.md',
				'content'     => "# Duplicate\n\nBody.",
				'frontmatter' => array( 'title' => 'Duplicate' ),
			)
		);
		$this->assertSame( 409, $duplicate->get_status() );
		$this->assertSame( 'already_exists', $duplicate->get_data()['code'] );

		$traversal = $this->request(
			'/editor/save',
			array(
				'new_path'    => '../evil.md',
				'content'     => '# Evil',
				'frontmatter' => array( 'title' => 'Evil' ),
			)
		);
		$this->assertSame( 400, $traversal->get_status() );
		$this->assertSame( 'invalid_path', $traversal->get_data()['code'] );

		$missing = $this->request(
			'/editor/save',
			array(
				'content'     => '# Nothing',
				'frontmatter' => array( 'title' => 'Nothing' ),
			)
		);
		$this->assertSame( 400, $missing->get_status() );
		$this->assertSame( 'invalid_path', $missing->get_data()['code'] );
	}

	/**
	 * Test that save draft status hides page from public manifest after rebuild.
	 */
	public function test_save_draft_status_hides_page_from_public_manifest_after_rebuild() {
		$created = $this->request(
			'/editor/save',
			array(
				'new_path'    => 'guides/draft-page.md',
				'content'     => "# Draft Page\n\nSecret.",
				'frontmatter' => array(
					'title'       => 'Draft Page',
					'description' => 'Draft desc',
				),
				'status'      => 'draft',
			)
		);
		$this->assertSame( 200, $created->get_status(), wp_json_encode( $created->get_data() ) );
		$this->assertSame( 'draft', $created->get_data()['status'] );

		$run = NV_oOS_Docs_Hub_Rebuild_Job::run();
		$this->assertTrue( $run['success'] );

		$manifest = ( new NV_oOS_Docs_Hub_Cache() )->get_manifest();
		$this->assertIsArray( $manifest );
		$this->assertArrayHasKey( 'guides/draft-page', $manifest['slug_map'] );

		// Logged-out visitor: the draft page is stripped from the public manifest.
		wp_set_current_user( 0 );
		$public = NV_oOS_Docs_Hub_Visibility::filter_manifest( $manifest );
		$this->assertArrayNotHasKey( 'guides/draft-page', $public['slug_map'] );
		$this->assertArrayHasKey( 'guides/welcome', $public['slug_map'] );
	}

	/**
	 * Test that save rejects invalid status type and oversize content.
	 */
	public function test_save_rejects_invalid_status_type_and_oversize_content() {
		$invalid_status = $this->request(
			'/editor/save',
			array(
				'slug'        => 'guides/welcome',
				'content'     => '# Welcome',
				'frontmatter' => array( 'title' => 'Welcome' ),
				'status'      => 'bogus',
			)
		);
		$this->assertSame( 400, $invalid_status->get_status() );
		$this->assertSame( 'invalid_status', $invalid_status->get_data()['code'] );

		$invalid_type = $this->request(
			'/editor/save',
			array(
				'slug'        => 'guides/welcome',
				'content'     => '# Welcome',
				'frontmatter' => array(
					'title' => 'Welcome',
					'type'  => 'novel',
				),
			)
		);
		$this->assertSame( 400, $invalid_type->get_status() );
		$this->assertSame( 'invalid_type', $invalid_type->get_data()['code'] );

		$invalid_verify = $this->request(
			'/editor/save',
			array(
				'slug'        => 'guides/welcome',
				'content'     => '# Welcome',
				'frontmatter' => array(
					'title'        => 'Welcome',
					'verification' => array( 'status' => 'trusted' ),
				),
			)
		);
		$this->assertSame( 400, $invalid_verify->get_status() );
		$this->assertSame( 'invalid_verification_status', $invalid_verify->get_data()['code'] );

		$oversize = $this->request(
			'/editor/save',
			array(
				'slug'        => 'guides/welcome',
				'content'     => str_repeat( 'a', 1100000 ),
				'frontmatter' => array( 'title' => 'Welcome' ),
			)
		);
		$this->assertSame( 413, $oversize->get_status() );
		$this->assertSame( 'too_large', $oversize->get_data()['code'] );
	}

	/**
	 * Test that save sanitizes frontmatter keys and keeps lists.
	 */
	public function test_save_sanitizes_frontmatter_keys_and_keeps_lists() {
		$response = $this->request(
			'/editor/save',
			array(
				'slug'        => 'guides/welcome',
				'content'     => "# Welcome\n\nSanitized.",
				'frontmatter' => array(
					'title'            => 'Welcome',
					'description'      => 'Sanitized desc',
					'tags'             => array( 'setup', 'install' ),
					'bad key!<script>' => 'x',
					'verification'     => array(
						'status'    => 'verified',
						'expiresAt' => '2030-01-01',
					),
				),
			)
		);
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test fixture read.
		$raw    = file_get_contents( $this->content_root . '/guides/welcome.md' );
		$parser = new NV_oOS_Docs_Hub_Frontmatter();
		$parsed = $parser->parse( $raw );

		$this->assertSame( array( 'setup', 'install' ), $parsed['data']['tags'] );
		$this->assertArrayHasKey( 'badkeyscript', $parsed['data'] );
		$this->assertArrayNotHasKey( 'bad key!<script>', $parsed['data'] );
		$this->assertSame( 'verified', $parsed['data']['verification']['status'] );
		$this->assertSame( '2030-01-01', $parsed['data']['verification']['expiresAt'] );
	}

	/**
	 * Test that preview renders sanitized html and lint items.
	 */
	public function test_preview_renders_sanitized_html_and_lint_items() {
		$content  = "# Preview\n\n<script>alert(1)</script>\n\n[bad](javascript:alert(1))\n\n![](img/missing.png)\n\nHello **world**.";
		$response = $this->request(
			'/editor/preview',
			array(
				'content'     => $content,
				'frontmatter' => array( 'title' => 'Preview' ),
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();

		$this->assertStringNotContainsString( '<script', $data['html'] );
		$this->assertStringNotContainsString( 'javascript:', $data['html'] );
		$this->assertStringContainsString( '<strong>world</strong>', $data['html'] );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );

		$codes = wp_list_pluck( $data['lint']['items'], 'code' );
		$this->assertContains( 'image_missing_alt', $codes );
		// The body paragraph supplies a derived description, so the metadata
		// warning asserted here is the missing owner instead.
		$this->assertContains( 'missing_owner', $codes );
	}

	/**
	 * Test that rename moves file adds alias moves revisions and enqueues rebuild.
	 */
	public function test_rename_moves_file_adds_alias_moves_revisions_and_enqueues_rebuild() {
		// Create a revision first so we can verify revisions follow the rename.
		$update = $this->request(
			'/editor/save',
			array(
				'slug'        => 'guides/welcome',
				'content'     => "# Welcome\n\nRenamed soon.",
				'frontmatter' => array(
					'title'       => 'Welcome',
					'description' => 'A welcome guide',
				),
			)
		);
		$this->assertSame( 200, $update->get_status() );

		$rename = $this->request(
			'/editor/rename',
			array(
				'slug'     => 'guides/welcome',
				'new_slug' => 'guides/start-here',
			)
		);
		$this->assertSame( 200, $rename->get_status(), wp_json_encode( $rename->get_data() ) );
		$data = $rename->get_data();

		$this->assertSame( 'guides/welcome', $data['old_slug'] );
		$this->assertSame( 'guides/start-here', $data['new_slug'] );
		$this->assertArrayHasKey( 'job_id', $data['rebuild'] );
		$this->assertFileDoesNotExist( $this->content_root . '/guides/welcome.md' );
		$this->assertFileExists( $this->content_root . '/guides/start-here.md' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test fixture read.
		$raw    = file_get_contents( $this->content_root . '/guides/start-here.md' );
		$parser = new NV_oOS_Docs_Hub_Frontmatter();
		$parsed = $parser->parse( $raw );
		$this->assertContains( 'guides/welcome', $parsed['data']['aliases'] );
		$this->assertArrayNotHasKey( 'slug', $parsed['data'] );

		$this->assertNotEmpty( NV_oOS_Docs_Hub_Revisions::list_for( 'guides/start-here' ) );
		$this->assertSame( array(), NV_oOS_Docs_Hub_Revisions::list_for( 'guides/welcome' ) );

		$log = NV_oOS_Docs_Hub_Edit_Log::recent( 1 );
		$this->assertSame( 'rename', $log[0]['action'] );
		$this->assertSame( 'guides/welcome', $log[0]['slug'] );
		$this->assertSame( 'guides/start-here', $log[0]['meta']['new_slug'] );

		$bad = $this->request(
			'/editor/rename',
			array(
				'slug'     => 'guides/start-here',
				'new_slug' => 'Guides/Bad Slug',
			)
		);
		$this->assertSame( 400, $bad->get_status() );
		$this->assertSame( 'invalid_slug', $bad->get_data()['code'] );
	}

	/**
	 * Test that revisions list diff and restore endpoints.
	 */
	public function test_revisions_list_diff_and_restore_endpoints() {
		$v2 = $this->request(
			'/editor/save',
			array(
				'slug'        => 'guides/welcome',
				'content'     => "# Welcome\n\nVersion 2\n\nSecond line.",
				'frontmatter' => array(
					'title'       => 'Welcome',
					'description' => 'A welcome guide',
				),
			)
		);
		$this->assertSame( 200, $v2->get_status() );
		$rev_a = $v2->get_data()['revision_id'];

		$v3 = $this->request(
			'/editor/save',
			array(
				'slug'        => 'guides/welcome',
				'content'     => "# Welcome\n\nVersion 3\n\nThird line.",
				'frontmatter' => array(
					'title'       => 'Welcome',
					'description' => 'A welcome guide',
				),
			)
		);
		$this->assertSame( 200, $v3->get_status() );
		$this->assertNotEmpty( $rev_a );

		$list = $this->request( '/editor/revisions', array( 'slug' => 'guides/welcome' ), 'GET' );
		$this->assertSame( 200, $list->get_status() );
		$revisions = $list->get_data()['revisions'];
		$this->assertCount( 2, $revisions );
		$this->assertGreaterThanOrEqual( $revisions[1]['timestamp'], $revisions[0]['timestamp'] );

		$diff = $this->request(
			'/editor/diff',
			array(
				'slug' => 'guides/welcome',
				'from' => $rev_a,
				'to'   => 'current',
			),
			'GET'
		);
		$this->assertSame( 200, $diff->get_status() );
		$diff_data = $diff->get_data();
		$this->assertGreaterThan( 0, $diff_data['added'] );
		$this->assertGreaterThan( 0, $diff_data['removed'] );

		$added_lines   = array();
		$removed_lines = array();
		foreach ( $diff_data['changes'] as $change ) {
			if ( 'added' === $change['type'] ) {
				$added_lines[] = $change['line'];
			} elseif ( 'removed' === $change['type'] ) {
				$removed_lines[] = $change['line'];
			}
		}
		$this->assertContains( 'Version 3', $added_lines );
		$this->assertContains( 'Hello.', $removed_lines );

		$restore = $this->request(
			'/editor/restore',
			array(
				'slug' => 'guides/welcome',
				'id'   => $rev_a,
			)
		);
		$this->assertSame( 200, $restore->get_status(), wp_json_encode( $restore->get_data() ) );
		$restore_data = $restore->get_data();
		$this->assertSame( $rev_a, $restore_data['revision'] );
		$this->assertNotEmpty( $restore_data['backup_revision'] );
		$this->assertArrayHasKey( 'job_id', $restore_data['rebuild'] );
		$this->assertStringContainsString( 'Hello.', $restore_data['content'] );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test fixture read.
		$this->assertStringContainsString( 'Hello.', file_get_contents( $this->content_root . '/guides/welcome.md' ) );

		$missing = $this->request(
			'/editor/restore',
			array(
				'slug' => 'guides/welcome',
				'id'   => '20200101T000000Z-u1-abcdef',
			)
		);
		$this->assertSame( 404, $missing->get_status() );
		$this->assertSame( 'not_found', $missing->get_data()['code'] );

		$invalid = $this->request(
			'/editor/restore',
			array(
				'slug' => 'guides/welcome',
				'id'   => 'nope',
			)
		);
		$this->assertSame( 404, $invalid->get_status() );
	}

	/**
	 * Test that non editable manifest source is rejected.
	 */
	public function test_non_editable_manifest_source_is_rejected() {
		$readonly_path = $this->test_uploads . '/readonly.md';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents( $readonly_path, "---\ntitle: Read Only\n---\n\n# Read Only\n" );

		( new NV_oOS_Docs_Hub_Cache() )->set_manifest(
			array(
				'version'  => NVOOS_DOCS_HUB_VERSION,
				'slug_map' => array(
					'readonly-page' => array(
						'source'        => 'base',
						'path'          => $readonly_path,
						'relative_path' => 'readonly.md',
						'title'         => 'Read Only',
					),
				),
			)
		);

		$read = $this->request( '/editor/page', array( 'slug' => 'readonly-page' ), 'GET' );
		$this->assertSame( 403, $read->get_status() );
		$this->assertSame( 'not_editable', $read->get_data()['code'] );

		$write = $this->request(
			'/editor/save',
			array(
				'slug'        => 'readonly-page',
				'content'     => '# Changed',
				'frontmatter' => array( 'title' => 'Changed' ),
			)
		);
		$this->assertSame( 403, $write->get_status() );
		$this->assertSame( 'not_editable', $write->get_data()['code'] );
	}

	/**
	 * Test that media endpoint requires media class and upload capability.
	 */
	public function test_media_endpoint_requires_media_class_and_upload_capability() {
		$response = $this->request( '/editor/media', array() );
		$this->assertSame( 501, $response->get_status() );
		$this->assertSame( 'media_unavailable', $response->get_data()['code'] );
	}

	/**
	 * Enable or disable GitHub PR authoring and its write token for a test.
	 *
	 * @param bool $enabled Whether the mode should be enabled.
	 */
	private function enable_pr( $enabled = true ) {
		$settings                           = NV_oOS_Docs_Hub_Plugin::get_settings();
		$settings['github_pr_mode_enabled'] = (bool) $enabled;
		update_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY, $settings );
		if ( $enabled ) {
			update_option( NV_oOS_Docs_Hub_GitHub_PR::TOKEN_OPTION, 'ghp_test_secret_token_1234', false );
		} else {
			delete_option( NV_oOS_Docs_Hub_GitHub_PR::TOKEN_OPTION );
		}
	}

	/**
	 * Mock github flow.
	 */
	private function mock_github_flow() {
		$responses = array(
			array( 200, array( 'default_branch' => 'main' ) ),
			array( 200, array( 'object' => array( 'sha' => str_repeat( '1', 40 ) ) ) ),
			array( 201, array( 'ref' => 'refs/heads/nvoos-docs-remote-guide-20261218-120000' ) ),
			array(
				200,
				array(
					'sha'  => 'file-sha-1',
					'type' => 'file',
				),
			),
			array( 200, array( 'commit' => array( 'sha' => str_repeat( '2', 40 ) ) ) ),
			array(
				201,
				array(
					'html_url' => 'https://github.com/acme/widgets/pull/7',
					'number'   => 7,
				),
			),
		);
		$index     = 0;
		add_filter(
			'pre_http_request',
			static function ( $preempt, $args, $url ) use ( &$index, $responses ) {
				if ( 0 !== strpos( (string) $url, 'https://api.github.com/' ) ) {
					return new WP_Error( 'unexpected_host', 'Unexpected URL: ' . $url );
				}
				$next = $responses[ min( $index, count( $responses ) - 1 ) ];
				++$index;
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $next[1] ),
					'response' => array(
						'code'    => (int) $next[0],
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);
	}

	/**
	 * Test that get pages includes remote pages when pr authoring is available.
	 */
	public function test_get_pages_includes_remote_pages_when_pr_authoring_is_available() {
		$pages = $this->request( '/editor/pages', array(), 'GET' )->get_data();
		$this->assertFalse( $pages['github_pr']['enabled'] );
		$this->assertFalse( $pages['github_pr']['available'] );
		$slugs = wp_list_pluck( $pages['pages'], 'slug' );
		$this->assertNotContains( 'remote-guide', $slugs );

		$this->enable_pr( true );
		$enabled = $this->request( '/editor/pages', array(), 'GET' )->get_data();
		$this->assertTrue( $enabled['github_pr']['enabled'] );
		$this->assertTrue( $enabled['github_pr']['available'] );

		$by_slug = array();
		foreach ( $enabled['pages'] as $row ) {
			$by_slug[ $row['slug'] ] = $row;
		}
		$this->assertArrayHasKey( 'remote-guide', $by_slug );
		$this->assertTrue( $by_slug['remote-guide']['propose'] );
		$this->assertFalse( $by_slug['remote-guide']['editable'] );
		$this->assertSame( 'acme', $by_slug['remote-guide']['remote']['owner'] );
		$this->assertSame( 'widgets', $by_slug['remote-guide']['remote']['repo'] );
		$this->assertArrayHasKey( 'guides/welcome', $by_slug );
		$this->assertTrue( $by_slug['guides/welcome']['editable'] );
		$this->assertFalse( $by_slug['guides/welcome']['propose'] );
	}

	/**
	 * Test that get page returns remote page when pr authoring is available.
	 */
	public function test_get_page_returns_remote_page_when_pr_authoring_is_available() {
		$disabled = $this->request( '/editor/page', array( 'slug' => 'remote-guide' ), 'GET' );
		$this->assertSame( 403, $disabled->get_status() );
		$this->assertSame( 'not_editable', $disabled->get_data()['code'] );

		$this->enable_pr( true );
		$response = $this->request( '/editor/page', array( 'slug' => 'remote-guide' ), 'GET' );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$data = $response->get_data();
		$this->assertSame( 'remote', $data['source'] );
		$this->assertFalse( $data['editable'] );
		$this->assertTrue( $data['propose'] );
		$this->assertSame( 'acme', $data['remote']['owner'] );
		$this->assertSame( 'docs/guide.md', $data['remote']['path'] );
		$this->assertStringContainsString( '# Remote Guide', $data['content'] );
		$this->assertSame( 'Remote Guide', $data['frontmatter']['title'] );
		$this->assertIsArray( $data['lint'] );
		$this->assertSame( array(), $data['revisions'] );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
	}

	/**
	 * Test that propose requires confirmation enabled setting and token.
	 */
	public function test_propose_requires_confirmation_enabled_setting_and_token() {
		$this->enable_pr( true );
		$missing_confirm = $this->request(
			'/editor/propose',
			array(
				'slug'        => 'remote-guide',
				'content'     => '# X',
				'frontmatter' => array(),
			)
		);
		$this->assertSame( 400, $missing_confirm->get_status() );
		$this->assertSame( 'confirmation_required', $missing_confirm->get_data()['code'] );

		delete_option( NV_oOS_Docs_Hub_GitHub_PR::TOKEN_OPTION );
		$no_token = $this->request(
			'/editor/propose',
			array(
				'slug'        => 'remote-guide',
				'content'     => '# X',
				'frontmatter' => array(),
				'confirm'     => true,
			)
		);
		$this->assertSame( 403, $no_token->get_status() );
		$this->assertSame( 'pr_token_missing', $no_token->get_data()['code'] );

		$this->enable_pr( false );
		$disabled = $this->request(
			'/editor/propose',
			array(
				'slug'        => 'remote-guide',
				'content'     => '# X',
				'frontmatter' => array(),
				'confirm'     => true,
			)
		);
		$this->assertSame( 403, $disabled->get_status() );
		$this->assertSame( 'pr_disabled', $disabled->get_data()['code'] );
	}

	/**
	 * Test that propose opens pull request and logs edit entry.
	 */
	public function test_propose_opens_pull_request_and_logs_edit_entry() {
		$this->enable_pr( true );
		$this->mock_github_flow();
		$response = $this->request(
			'/editor/propose',
			array(
				'slug'        => 'remote-guide',
				'content'     => "# Remote Guide\n\nUpdated remotely.",
				'frontmatter' => array(
					'title'  => 'Remote Guide',
					'status' => 'published',
				),
				'message'     => 'Improve intro',
				'confirm'     => true,
			)
		);
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$data = $response->get_data();
		$this->assertSame( 'https://github.com/acme/widgets/pull/7', $data['pr_url'] );
		$this->assertSame( 7, $data['pr_number'] );
		$this->assertSame( 'main', $data['base'] );
		$this->assertStringStartsWith( 'nvoos-docs-remote-guide-', $data['branch'] );
		$this->assertSame( 'docs/guide.md', $data['relative_path'] );
		$this->assertIsArray( $data['lint'] );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );

		$log = NV_oOS_Docs_Hub_Edit_Log::recent( 5 );
		$this->assertCount( 1, $log );
		$this->assertSame( 'propose', $log[0]['action'] );
		$this->assertSame( 'remote-guide', $log[0]['slug'] );
		$this->assertSame( $this->admin, $log[0]['user_id'] );
		$this->assertSame( $data['branch'], $log[0]['meta']['branch'] );
		$this->assertSame( 'https://github.com/acme/widgets/pull/7', $log[0]['meta']['pr_url'] );
		$this->assertSame( 'Improve intro', $log[0]['meta']['message'] );
	}

	/**
	 * Test that propose rejects non remote pages and invalid frontmatter.
	 */
	public function test_propose_rejects_non_remote_pages_and_invalid_frontmatter() {
		$this->enable_pr( true );
		$not_remote = $this->request(
			'/editor/propose',
			array(
				'slug'        => 'guides/welcome',
				'content'     => '# X',
				'frontmatter' => array(),
				'confirm'     => true,
			)
		);
		$this->assertSame( 400, $not_remote->get_status() );
		$this->assertSame( 'not_remote', $not_remote->get_data()['code'] );

		$bad = $this->request(
			'/editor/propose',
			array(
				'slug'        => 'remote-guide',
				'content'     => '# X',
				'frontmatter' => array( 'status' => 'bogus' ),
				'confirm'     => true,
			)
		);
		$this->assertSame( 400, $bad->get_status() );
		$this->assertSame( 'invalid_status', $bad->get_data()['code'] );
	}
}
