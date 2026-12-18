<?php
/**
 * Tests for the Docs Editor writer, capability mapping, path containment,
 * frontmatter round-trips and the admin file listing (0.12.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.12.0
 */

/**
 * Tests for the Docs Editor writer, capability mapping, path containment, frontmatter round-trips and the admin file listing (0.12.0).
 */
class Test_Docs_Hub_Writer extends WP_UnitTestCase {

	/**
	 * Temporary uploads root for the tests.
	 *
	 * @var string
	 */
	private $test_uploads;

	/**
	 * Content root inside the temp uploads.
	 *
	 * @var string
	 */
	private $content_root;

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

		foreach ( array(
			'includes/class-nvoos-docs-hub-plugin.php',
			'includes/class-nvoos-docs-hub-cache.php',
			'includes/class-nvoos-docs-hub-frontmatter.php',
			'includes/class-nvoos-docs-hub-edit-log.php',
			'includes/class-nvoos-docs-hub-writer.php',
			'includes/class-nvoos-docs-hub-revisions.php',
		) as $file ) {
			require_once NVOOS_DOCS_HUB_PATH . $file;
		}

		$this->test_uploads = sys_get_temp_dir() . '/nvoos-dh-writer-' . uniqid();
		wp_mkdir_p( $this->test_uploads . '/nvoos-docs-hub/content' );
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
				)
			)
		);

		delete_option( NV_oOS_Docs_Hub_Edit_Log::OPTION_KEY );
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		NV_oOS_Docs_Hub_Writer::register();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		remove_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );
		remove_all_filters( 'nvoos_docs_hub_edit_capability' );
		remove_all_filters( 'nvoos_docs_hub_editable_sources' );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		delete_option( NV_oOS_Docs_Hub_Edit_Log::OPTION_KEY );
		wp_set_current_user( 0 );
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
	 * Test that capability maps to manage options for administrators.
	 */
	public function test_capability_maps_to_manage_options_for_administrators() {
		$admin      = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$editor     = self::factory()->user->create( array( 'role' => 'editor' ) );
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		wp_set_current_user( $admin );
		$this->assertTrue( NV_oOS_Docs_Hub_Writer::can_edit() );

		wp_set_current_user( $editor );
		$this->assertFalse( NV_oOS_Docs_Hub_Writer::can_edit() );

		wp_set_current_user( $subscriber );
		$this->assertFalse( NV_oOS_Docs_Hub_Writer::can_edit() );

		// The mapped capability is filterable (e.g. let Editors edit docs).
		add_filter(
			'nvoos_docs_hub_edit_capability',
			static function () {
				return 'edit_others_posts';
			}
		);
		wp_set_current_user( $editor );
		$this->assertTrue( NV_oOS_Docs_Hub_Writer::can_edit() );

		wp_set_current_user( $subscriber );
		$this->assertFalse( NV_oOS_Docs_Hub_Writer::can_edit() );
	}

	/**
	 * Test that editable sources default to uploads and cannot be widened.
	 */
	public function test_editable_sources_default_to_uploads_and_cannot_be_widened() {
		$this->assertSame( array( 'uploads' ), NV_oOS_Docs_Hub_Writer::editable_sources() );
		$this->assertTrue( NV_oOS_Docs_Hub_Writer::source_is_editable( 'uploads' ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Writer::source_is_editable( 'base' ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Writer::source_is_editable( 'addons' ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Writer::source_is_editable( 'context' ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Writer::source_is_editable( 'remote' ) );

		// A filter or setting can never make a read-only source writable.
		add_filter(
			'nvoos_docs_hub_editable_sources',
			static function () {
				return array( 'uploads', 'base', 'root' );
			}
		);
		$this->assertSame( array( 'uploads' ), NV_oOS_Docs_Hub_Writer::editable_sources() );
		$this->assertFalse( NV_oOS_Docs_Hub_Writer::source_is_editable( 'base' ) );
	}

	/**
	 * Test that editor disabled by default.
	 */
	public function test_editor_disabled_by_default() {
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		$this->assertFalse( $settings['editor_enabled'] );
		$this->assertSame( array( 'uploads' ), $settings['editor_editable_sources'] );
		$this->assertSame( 20, $settings['revisions_max'] );
		$this->assertFalse( NV_oOS_Docs_Hub_Writer::is_enabled() );
	}

	/**
	 * Test that sanitize relative path rejects traversal and invalid names.
	 */
	public function test_sanitize_relative_path_rejects_traversal_and_invalid_names() {
		$invalid = array(
			'../evil.md',
			'guides/../../evil.md',
			'/etc/passwd.md',
			'Guides/Setup.md',
			'guides/setup.txt',
			'guides/setup',
			'guides//setup.md',
			'.hidden.md',
			'guides/a/b/c/d/e/f/g/h.md',
			str_repeat( 'a', 198 ) . '.md',
		);
		foreach ( $invalid as $path ) {
			$this->assertWPError( NV_oOS_Docs_Hub_Writer::sanitize_relative_path( $path ), $path );
		}

		$this->assertSame( 'guides/getting_started.md', NV_oOS_Docs_Hub_Writer::sanitize_relative_path( 'guides/getting_started.md' ) );
		$this->assertSame( 'guides/getting-started.md', NV_oOS_Docs_Hub_Writer::sanitize_relative_path( 'guides\\getting-started.md' ) );
		$this->assertSame( 'a/b/c/d/e/f.md', NV_oOS_Docs_Hub_Writer::sanitize_relative_path( 'a/b/c/d/e/f.md' ) );
	}

	/**
	 * Test that sanitize slug.
	 */
	public function test_sanitize_slug() {
		$this->assertSame( 'guides/setup', NV_oOS_Docs_Hub_Writer::sanitize_slug( '/guides/setup/' ) );
		$this->assertWPError( NV_oOS_Docs_Hub_Writer::sanitize_slug( '../etc' ) );
		$this->assertWPError( NV_oOS_Docs_Hub_Writer::sanitize_slug( 'Uppercase' ) );
		$this->assertWPError( NV_oOS_Docs_Hub_Writer::sanitize_slug( '' ) );
	}

	/**
	 * Test that create writes frontmatter and body and derives slug.
	 */
	public function test_create_writes_frontmatter_and_body_and_derives_slug() {
		$result = NV_oOS_Docs_Hub_Writer::create(
			'guides/setup.md',
			"# Setup Guide\n\nHello <script>alert(1)</script>.\n",
			array(
				'title'  => 'Setup Guide',
				'status' => 'draft',
				'tags'   => array( 'install', 'start' ),
			),
			array(
				'user_id' => 7,
				'message' => 'Initial draft',
			)
		);
		$this->assertIsArray( $result );
		$this->assertSame( 'guides/setup', $result['slug'] );
		$this->assertTrue( '' === $result['revision_id'] );

		$file = $this->content_root . '/guides/setup.md';
		$this->assertFileExists( $file );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test fixture read.
		$raw = file_get_contents( $file );
		$this->assertStringStartsWith( "---\n", $raw );
		$this->assertStringContainsString( "title: Setup Guide\n", $raw );
		$this->assertStringContainsString( 'status: draft', $raw );
		$this->assertStringContainsString( "# Setup Guide\n\nHello <script>alert(1)</script>.", $raw );

		// Duplicate create is rejected.
		$dup = NV_oOS_Docs_Hub_Writer::create( 'guides/setup.md', 'Body' );
		$this->assertWPError( $dup );
		$this->assertSame( 'already_exists', $dup->get_error_code() );

		// Empty content is rejected.
		$empty = NV_oOS_Docs_Hub_Writer::create( 'guides/empty.md', "   \n" );
		$this->assertWPError( $empty );
		$this->assertSame( 'invalid_content', $empty->get_error_code() );

		// Log records the create.
		$log = NV_oOS_Docs_Hub_Edit_Log::recent( 5 );
		$this->assertNotEmpty( $log );
		$this->assertSame( 'create', $log[0]['action'] );
		$this->assertSame( 'guides/setup', $log[0]['slug'] );
		$this->assertSame( 7, $log[0]['user_id'] );
	}

	/**
	 * Test that create rejects symlink components and oversized content.
	 */
	public function test_create_rejects_symlink_components_and_oversized_content() {
		$outside = $this->test_uploads . '/outside';
		wp_mkdir_p( $outside );
		if ( function_exists( 'symlink' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Deliberate suppression on a test path.
			@symlink( $outside, $this->content_root . '/linked' );
			if ( is_link( $this->content_root . '/linked' ) ) {
				$result = NV_oOS_Docs_Hub_Writer::create( 'linked/evil.md', '# Evil' );
				$this->assertWPError( $result );
				$this->assertSame( 'invalid_path', $result->get_error_code() );
				$this->assertFileDoesNotExist( $outside . '/evil.md' );
			}
		}

		$big = NV_oOS_Docs_Hub_Writer::create( 'big.md', str_repeat( 'a', NV_oOS_Docs_Hub_Writer::MAX_FILE_BYTES + 10 ) );
		$this->assertWPError( $big );
		$this->assertSame( 'too_large', $big->get_error_code() );
	}

	/**
	 * Test that read for edit splits body and frontmatter.
	 */
	public function test_read_for_edit_splits_body_and_frontmatter() {
		$raw = "---\ntitle: Deploy Guide\ndescription: How to deploy\nowner: ops\nunknown_key: kept\n---\n\n# Deploy Guide\n\nRun it.\n";
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents( $this->content_root . '/deploy.md', $raw );

		$read = NV_oOS_Docs_Hub_Writer::read_for_edit( 'deploy' );
		$this->assertIsArray( $read );
		$this->assertSame( 'deploy', $read['slug'] );
		$this->assertSame( 'deploy.md', $read['relative_path'] );
		$this->assertSame( 'Deploy Guide', $read['frontmatter']['title'] );
		$this->assertSame( 'kept', $read['frontmatter']['unknown_key'] );
		$this->assertSame( "# Deploy Guide\n\nRun it.", $read['content'] );
		$this->assertSame( 'Deploy Guide', $read['title'] );

		$missing = NV_oOS_Docs_Hub_Writer::get_page( 'nope/missing' );
		$this->assertWPError( $missing );
		$this->assertSame( 'not_found', $missing->get_error_code() );
	}

	/**
	 * Test that update snapshots revision and detects unchanged.
	 */
	public function test_update_snapshots_revision_and_detects_unchanged() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents(
			$this->content_root . '/guide.md',
			"---\ntitle: Guide\nstatus: published\n---\n\n# Guide\n\nOriginal body.\n"
		);

		$read = NV_oOS_Docs_Hub_Writer::read_for_edit( 'guide' );

		// Saving the same values is a no-op (no write, no revision).
		$same = NV_oOS_Docs_Hub_Writer::update( 'guide', $read['content'], $read['frontmatter'] );
		$this->assertIsArray( $same );
		$this->assertTrue( $same['unchanged'] );
		$this->assertSame( '', $same['revision_id'] );
		$this->assertCount( 0, NV_oOS_Docs_Hub_Revisions::list_for( 'guide' ) );

		// Change body + frontmatter.
		$fm                = $read['frontmatter'];
		$fm['description'] = 'Updated description';
		$updated           = NV_oOS_Docs_Hub_Writer::update(
			'guide',
			"# Guide\n\nNew body.\n",
			$fm,
			array(
				'user_id' => 3,
				'message' => 'Tighten copy',
			)
		);

		$this->assertIsArray( $updated );
		$this->assertFalse( $updated['unchanged'] );
		$this->assertNotEmpty( $updated['revision_id'] );
		$this->assertMatchesRegularExpression( NV_oOS_Docs_Hub_Revisions::ID_PATTERN, $updated['revision_id'] );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test fixture read.
		$after = file_get_contents( $this->content_root . '/guide.md' );
		$this->assertStringContainsString( 'New body.', $after );
		$this->assertStringContainsString( 'Updated description', $after );

		// The revision holds the original full document.
		$revisions = NV_oOS_Docs_Hub_Revisions::list_for( 'guide' );
		$this->assertCount( 1, $revisions );
		$this->assertSame( 'Tighten copy', $revisions[0]['message'] );
		$this->assertSame( 3, $revisions[0]['user_id'] );
		$rev = NV_oOS_Docs_Hub_Revisions::get( 'guide', $revisions[0]['id'] );
		$this->assertStringContainsString( 'Original body.', $rev['content'] );

		// Audit log appended an update entry (newest first).
		$log = NV_oOS_Docs_Hub_Edit_Log::recent( 5 );
		$this->assertSame( 'update', $log[0]['action'] );
		$this->assertSame( 'guide', $log[0]['slug'] );
	}

	/**
	 * Test that update rejects non editable manifest source.
	 */
	public function test_update_rejects_non_editable_manifest_source() {
		$base_file = $this->test_uploads . '/base-doc.md';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents( $base_file, "---\ntitle: Base\n---\n\nBody\n" );

		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->set_manifest(
			array(
				'slug_map' => array(
					'base-page'    => array(
						'slug'          => 'base-page',
						'title'         => 'Base',
						'source'        => 'base',
						'path'          => $base_file,
						'relative_path' => 'docs/base.md',
					),
					'uploads-page' => array(
						'slug'          => 'uploads-page',
						'title'         => 'Uploads',
						'source'        => 'uploads',
						'path'          => $this->content_root . '/upload.md',
						'relative_path' => 'upload.md',
					),
				),
			)
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents( $this->content_root . '/upload.md', "---\ntitle: Uploads\n---\n\nBody\n" );

		$r = NV_oOS_Docs_Hub_Writer::update( 'base-page', 'Hacked' );
		$this->assertWPError( $r );
		$this->assertSame( 'not_editable', $r->get_error_code() );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test fixture read.
		$this->assertStringContainsString( 'Body', file_get_contents( $base_file ) );

		$ok = NV_oOS_Docs_Hub_Writer::update( 'uploads-page', "Body changed\n" );
		$this->assertIsArray( $ok );
		$this->assertSame( 'uploads-page', $ok['slug'] );
	}

	/**
	 * Test that rename writes new file adds alias and deletes old.
	 */
	public function test_rename_writes_new_file_adds_alias_and_deletes_old() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents(
			$this->content_root . '/old-page.md',
			"---\ntitle: Old Page\nslug: old-page\n---\n\n# Old Page\n\nBody stays.\n"
		);

		$renamed = NV_oOS_Docs_Hub_Writer::rename( 'old-page', 'guides/new-page' );
		$this->assertIsArray( $renamed );
		$this->assertSame( 'old-page', $renamed['old_slug'] );
		$this->assertSame( 'guides/new-page', $renamed['new_slug'] );
		$this->assertSame( 'guides/new-page.md', $renamed['relative_path'] );

		$this->assertFileDoesNotExist( $this->content_root . '/old-page.md' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test fixture read.
		$raw = file_get_contents( $this->content_root . '/guides/new-page.md' );
		$this->assertStringContainsString( 'aliases:', $raw );
		$this->assertStringContainsString( '- old-page', $raw );
		$this->assertStringNotContainsString( 'slug: old-page', $raw );
		$this->assertStringContainsString( 'Body stays.', $raw );

		// Revisions moved with the page.
		$revisions = NV_oOS_Docs_Hub_Revisions::list_for( 'guides/new-page' );
		$this->assertCount( 1, $revisions );
		$rev = NV_oOS_Docs_Hub_Revisions::get( 'guides/new-page', $revisions[0]['id'] );
		$this->assertStringContainsString( 'old-page', $rev['content'] );

		// Audit log records the rename.
		$log = NV_oOS_Docs_Hub_Edit_Log::recent( 1 );
		$this->assertSame( 'rename', $log[0]['action'] );
		$this->assertSame( 'old-page', $log[0]['slug'] );
		$this->assertSame( 'guides/new-page', $log[0]['meta']['new_slug'] );

		// Invalid rename targets.
		$same = NV_oOS_Docs_Hub_Writer::rename( 'guides/new-page', 'guides/new-page' );
		$this->assertWPError( $same );
		$this->assertSame( 'invalid_slug', $same->get_error_code() );

		$underscore = NV_oOS_Docs_Hub_Writer::rename( 'guides/new-page', 'guides/new_page' );
		$this->assertWPError( $underscore );
		$this->assertSame( 'invalid_slug', $underscore->get_error_code() );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents( $this->content_root . '/taken.md', "# Taken\n" );
		$taken = NV_oOS_Docs_Hub_Writer::rename( 'guides/new-page', 'taken' );
		$this->assertWPError( $taken );
		$this->assertSame( 'already_exists', $taken->get_error_code() );
	}

	/**
	 * Test that list pages merges manifest and unsynced uploads.
	 */
	public function test_list_pages_merges_manifest_and_unsynced_uploads() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents( $this->content_root . '/unsynced.md', "---\ntitle: Unsynced\nstatus: draft\ntype: how-to\n---\n\n# Unsynced\n" );
		wp_mkdir_p( $this->content_root . '/sub' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents( $this->content_root . '/sub/in-manifest.md', "# In Manifest\n" );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents( $this->test_uploads . '/outside.md', "# Outside\n" );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Deliberate suppression on a test path.
		@symlink( $this->test_uploads . '/outside.md', $this->content_root . '/linked.md' );

		$base_file = $this->test_uploads . '/base-doc.md';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents( $base_file, "# Base\n" );
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->set_manifest(
			array(
				'slug_map' => array(
					'sub/in-manifest' => array(
						'slug'          => 'sub/in-manifest',
						'title'         => 'In Manifest',
						'source'        => 'uploads',
						'path'          => $this->content_root . '/sub/in-manifest.md',
						'relative_path' => 'sub/in-manifest.md',
						'status'        => 'published',
						'type'          => 'reference',
					),
					'base-page'       => array(
						'slug'          => 'base-page',
						'title'         => 'Base',
						'source'        => 'base',
						'path'          => $base_file,
						'relative_path' => 'docs/base.md',
					),
				),
			)
		);

		$pages = NV_oOS_Docs_Hub_Writer::list_pages();
		$slugs = array_column( $pages, 'slug' );
		$this->assertContains( 'sub/in-manifest', $slugs );
		$this->assertContains( 'unsynced', $slugs );
		$this->assertNotContains( 'base-page', $slugs );
		$this->assertNotContains( 'linked', $slugs );

		$by_slug = array();
		foreach ( $pages as $page ) {
			$by_slug[ $page['slug'] ] = $page;
		}
		$this->assertSame( 'Unsynced', $by_slug['unsynced']['title'] );
		$this->assertSame( 'draft', $by_slug['unsynced']['status'] );
		$this->assertSame( 'how-to', $by_slug['unsynced']['type'] );
		$this->assertFalse( $by_slug['unsynced']['in_manifest'] );
		$this->assertTrue( $by_slug['sub/in-manifest']['in_manifest'] );
		$this->assertSame( 'reference', $by_slug['sub/in-manifest']['type'] );
	}

	/**
	 * Test that edit log caps entries and anonymises users.
	 */
	public function test_edit_log_caps_entries_and_anonymises_users() {
		for ( $i = 0; $i < 230; $i++ ) {
			NV_oOS_Docs_Hub_Edit_Log::record( 'update', 'page-' . $i, 11, array( 'message' => 'm' . $i ) );
		}
		$this->assertCount( NV_oOS_Docs_Hub_Edit_Log::MAX_ENTRIES, NV_oOS_Docs_Hub_Edit_Log::all() );
		$this->assertSame( 'page-229', NV_oOS_Docs_Hub_Edit_Log::recent( 1 )[0]['slug'] );

		$this->assertSame( 200, NV_oOS_Docs_Hub_Edit_Log::anonymise_user( 11 ) );
		$this->assertCount( 0, NV_oOS_Docs_Hub_Edit_Log::entries_for_user( 11 ) );
		$this->assertSame( 0, NV_oOS_Docs_Hub_Edit_Log::all()[0]['user_id'] );

		NV_oOS_Docs_Hub_Edit_Log::clear();
		$this->assertSame( array(), NV_oOS_Docs_Hub_Edit_Log::all() );
	}
}
