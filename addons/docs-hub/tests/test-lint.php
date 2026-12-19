<?php
/**
 * Tests for the Docs Hub lint engine, REST endpoint, exit codes and manifest
 * lint summary.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.6.0
 */

/**
 * Lint tests.
 */
class Test_Docs_Hub_Lint extends WP_UnitTestCase {

	/**
	 * Temporary directory for fixture files.
	 *
	 * @var string
	 */
	private $test_dir;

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
		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-indexer.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-cache.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/jobs/class-nvoos-docs-hub-rebuild-state.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/jobs/class-nvoos-docs-hub-rebuild-job.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-lint.php';

		$this->test_dir = sys_get_temp_dir() . '/nvoos-dh-lint-' . uniqid();
		wp_mkdir_p( $this->test_dir );

		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
	}

	/**
	 * Tear down after each test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		$this->remove_directory( $this->test_dir );
		parent::tearDown();
	}

	/**
	 * Write fixture files and return an indexer slug_map.
	 *
	 * @param array $files filename => content.
	 * @return array slug_map
	 */
	private function build_slug_map( $files ) {
		$entries = array();
		foreach ( $files as $filename => $content ) {
			$path = $this->test_dir . '/' . $filename;
			$dir  = dirname( $path );
			wp_mkdir_p( $dir );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
			file_put_contents( $path, $content );
			$entries[] = array(
				'path'          => $path,
				'source'        => 'uploads',
				'plugin_name'   => 'Test',
				'relative_path' => $filename,
			);
		}

		$indexer = new NV_oOS_Docs_Hub_Indexer();
		$indexer->build_manifest( $entries, false );
		return $indexer->get_slug_map();
	}

	/**
	 * Collect item codes for a slug.
	 *
	 * @param array  $result Lint result.
	 * @param string $slug   Slug.
	 * @return string[] Codes.
	 */
	private function codes_for( $result, $slug ) {
		$codes = array();
		foreach ( $result['items'] as $item ) {
			if ( $item['slug'] === $slug ) {
				$codes[] = $item['code'];
			}
		}
		return $codes;
	}

	/**
	 * A well-formed page produces no lint items.
	 *
	 * @return void
	 */
	public function test_clean_page_has_no_items() {
		$content = "---\ntitle: Clean Page\ndescription: A clean page.\nowner: docs-team\ntype: how-to\nstatus: published\nboost: 1\n---\n\n# Clean Page\n\nSome words. See [Install](#install).\n\n## Install\n\n![Diagram](diagram.png)\n\n```php\necho 1;\n```\n";
		$map     = $this->build_slug_map( array( 'clean.md' => $content ) );
		$result  = NV_oOS_Docs_Hub_Lint::run( $map );

		$this->assertSame( array(), $this->codes_for( $result, 'clean' ) );
		$this->assertSame( 0, $result['counts']['errors'] );
		$this->assertSame( 0, $result['counts']['warnings'] );
	}

	/**
	 * Malformed frontmatter, missing title and invalid enums are errors.
	 *
	 * @return void
	 */
	public function test_errors_frontmatter_title_types_status() {
		$files  = array(
			'bad-yaml.md'  => "---\ntitle: Ok\nthis is not yaml\n---\n\n# Bad YAML\n",
			'no-title.md'  => "Just a paragraph with no heading.\n",
			'no-desc.md'   => "---\ntitle: No Desc\nowner: team\n---\n\n# No Desc\n",
			'bad-enums.md' => "---\ntitle: Bad Enums\ndescription: x\nowner: team\ntype: bogus\nstatus: archived\nboost: 99\n---\n\n# Bad Enums\n",
		);
		$result = NV_oOS_Docs_Hub_Lint::run( $this->build_slug_map( $files ) );

		$this->assertContains( 'frontmatter_parse_error', $this->codes_for( $result, 'bad-yaml' ) );
		$no_title_codes = $this->codes_for( $result, 'no-title' );
		$this->assertContains( 'missing_title', $no_title_codes );
		// A leading paragraph is a usable derived excerpt, so the no-title
		// page is not missing a description.
		$this->assertNotContains( 'missing_description', $no_title_codes );
		// A heading-only page has no frontmatter description and no opening
		// paragraph to derive one from.
		$this->assertContains( 'missing_description', $this->codes_for( $result, 'no-desc' ) );

		$enum_codes = $this->codes_for( $result, 'bad-enums' );
		$this->assertContains( 'invalid_type', $enum_codes );
		$this->assertContains( 'invalid_status', $enum_codes );
		$this->assertContains( 'invalid_boost', $enum_codes );

		// All error items carry the full shape.
		foreach ( $result['items'] as $item ) {
			$this->assertArrayHasKey( 'level', $item );
			$this->assertArrayHasKey( 'code', $item );
			$this->assertArrayHasKey( 'slug', $item );
			$this->assertArrayHasKey( 'relative_path', $item );
			$this->assertArrayHasKey( 'message', $item );
		}
	}

	/**
	 * Duplicate titles, multiple H1s, hierarchy skips, unlabeled fences,
	 * missing alt text and broken anchors produce warnings.
	 *
	 * @return void
	 */
	public function test_warnings_structure_and_duplicates() {
		$files  = array(
			'dup-a.md'  => "---\ntitle: Shared Title\ndescription: d\nowner: o\n---\n\n# Shared Title\n",
			'dup-b.md'  => "---\ntitle: Shared Title\ndescription: d\nowner: o\n---\n\n# Shared Title\n",
			'struct.md' => "---\ntitle: Struct\ndescription: d\nowner: o\n---\n\n# One\n\n# Two\n\n#### Deep jump\n\n![](no-alt.png)\n\n```\ncode without label\n```\n\n[Missing](#does-not-exist)\n",
		);
		$result = NV_oOS_Docs_Hub_Lint::run( $this->build_slug_map( $files ) );

		$this->assertContains( 'duplicate_title', $this->codes_for( $result, 'dup-a' ) );
		$this->assertContains( 'duplicate_title', $this->codes_for( $result, 'dup-b' ) );

		$struct = $this->codes_for( $result, 'struct' );
		$this->assertContains( 'multiple_h1', $struct );
		$this->assertContains( 'heading_hierarchy_skip', $struct );
		$this->assertContains( 'unlabeled_code_fence', $struct );
		$this->assertContains( 'image_missing_alt', $struct );
		$this->assertContains( 'broken_anchor', $struct );
	}

	/**
	 * Expired verification, missing owner, stale mtime and long pages warn.
	 *
	 * @return void
	 */
	public function test_warnings_verification_owner_stale_length() {
		$files = array(
			'old.md'  => "---\ntitle: Old\nverification:\n  status: verified\n  expiresAt: \"2020-01-01\"\n---\n\n# Old\n",
			'long.md' => "---\ntitle: Long\ndescription: d\nowner: o\n---\n\n# Long\n\n" . str_repeat( 'word ', 5100 ),
		);
		$map   = $this->build_slug_map( $files );

		// Age the old page 200 days.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Test fixture timestamp.
		touch( $this->test_dir . '/old.md', time() - ( 200 * DAY_IN_SECONDS ) );

		$result = NV_oOS_Docs_Hub_Lint::run( $map );
		$old    = $this->codes_for( $result, 'old' );
		$this->assertContains( 'verification_expired', $old );
		$this->assertContains( 'missing_owner', $old );
		$this->assertContains( 'missing_description', $old );
		$this->assertContains( 'stale_page', $old );

		$this->assertContains( 'page_too_long', $this->codes_for( $result, 'long' ) );
	}

	/**
	 * Strict exit-code semantics.
	 *
	 * @return void
	 */
	public function test_exit_code_semantics() {
		$clean   = array(
			'counts' => array(
				'errors'   => 0,
				'warnings' => 0,
			),
		);
		$warn    = array(
			'counts' => array(
				'errors'   => 0,
				'warnings' => 2,
			),
		);
		$errored = array(
			'counts' => array(
				'errors'   => 1,
				'warnings' => 5,
			),
		);

		$this->assertSame( 0, NV_oOS_Docs_Hub_Lint::exit_code( $clean, false ) );
		$this->assertSame( 0, NV_oOS_Docs_Hub_Lint::exit_code( $clean, true ) );
		$this->assertSame( 0, NV_oOS_Docs_Hub_Lint::exit_code( $warn, false ) );
		$this->assertSame( 1, NV_oOS_Docs_Hub_Lint::exit_code( $warn, true ) );
		$this->assertSame( 1, NV_oOS_Docs_Hub_Lint::exit_code( $errored, false ) );
		$this->assertSame( 1, NV_oOS_Docs_Hub_Lint::exit_code( $errored, true ) );
	}

	/**
	 * REST /lint is admin-only and returns the documented envelope.
	 *
	 * @return void
	 */
	public function test_rest_lint_permissions_and_shape() {
		require_once NVOOS_DOCS_HUB_PATH . 'includes/jobs/class-nvoos-docs-hub-rebuild-pipeline.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/rest/class-nvoos-docs-hub-rest.php';

		$map   = $this->build_slug_map(
			array( 'page.md' => "---\ntitle: Page\ndescription: d\nowner: o\n---\n\n# Page\n" )
		);
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->set_manifest(
			array(
				'version'  => '0.6.0',
				'tree'     => array(),
				'slug_map' => $map,
			)
		);

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
		NV_oOS_Docs_Hub_REST::register_routes();

		wp_set_current_user( 0 );
		$guest = $wp_rest_server->dispatch( new WP_REST_Request( 'GET', '/nvoos-docs/v1/lint' ) );
		$this->assertSame( 403, $guest->get_status() );

		$subscriber = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );
		$sub = $wp_rest_server->dispatch( new WP_REST_Request( 'GET', '/nvoos-docs/v1/lint' ) );
		$this->assertSame( 403, $sub->get_status() );

		$admin = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$response = $wp_rest_server->dispatch( new WP_REST_Request( 'GET', '/nvoos-docs/v1/lint' ) );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertArrayHasKey( 'items', $data );
		$this->assertArrayHasKey( 'counts', $data );
		$this->assertArrayHasKey( 'generated_at', $data );
		$this->assertArrayHasKey( 'errors', $data['counts'] );
		$this->assertArrayHasKey( 'warnings', $data['counts'] );
		$this->assertSame( 'private, no-store', $response->get_headers()['Cache-Control'] );

		$wp_rest_server = null;
	}

	/**
	 * Attach_lint_summary writes lint_summary into the manifest.
	 *
	 * @return void
	 */
	public function test_manifest_lint_summary_attachment() {
		$map   = $this->build_slug_map(
			array( 'page.md' => "---\ntitle: Page\n---\n\n# Page\n" )
		);
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->set_manifest(
			array(
				'version'  => '0.6.0',
				'tree'     => array(),
				'slug_map' => $map,
			)
		);

		NV_oOS_Docs_Hub_Rebuild_Job::attach_lint_summary( $cache, $map );

		$manifest = $cache->get_manifest();
		$this->assertArrayHasKey( 'lint_summary', $manifest );
		$this->assertArrayHasKey( 'errors', $manifest['lint_summary'] );
		$this->assertArrayHasKey( 'warnings', $manifest['lint_summary'] );
		$this->assertArrayHasKey( 'by_code', $manifest['lint_summary'] );
		$this->assertGreaterThan( 0, $manifest['lint_summary']['warnings'] );
	}

	/**
	 * Inline code mentioning <img> or Markdown image syntax must not be
	 * reported as an image missing alt text, while raw HTML images without
	 * alt text are still flagged.
	 *
	 * @return void
	 */
	public function test_inline_code_images_are_not_flagged_missing_alt() {
		$map = $this->build_slug_map(
			array(
				'inline-code.md' => "---\ntitle: Inline Code Images\ndescription: d\nowner: o\n---\n\n# Inline Code Images\n\nRenders `<img>` tags for attachments.\n\nUse `![](no-alt.png)` syntax in examples.\n",
				'raw-image.md'   => "---\ntitle: Raw Image\ndescription: d\nowner: o\n---\n\n# Raw Image\n\n<img src=\"example.png\">\n",
			)
		);

		$result = NV_oOS_Docs_Hub_Lint::run( $map );

		$this->assertNotContains( 'image_missing_alt', $this->codes_for( $result, 'inline-code' ) );
		$this->assertContains( 'image_missing_alt', $this->codes_for( $result, 'raw-image' ) );
	}

	/**
	 * Plain-text (.txt) pages are not Markdown and must skip the Markdown
	 * structure rules: heading/title checks, code fences, images and anchors.
	 *
	 * @return void
	 */
	public function test_plain_text_pages_skip_markdown_rules() {
		$txt = "# comment one\n# comment two\n# comment three\n\n```\nunlabeled code\n```\n\n![](no-alt.png)\n\n[Missing](#does-not-exist)\n";

		$map    = $this->build_slug_map( array( 'notes.txt' => $txt ) );
		$result = NV_oOS_Docs_Hub_Lint::run( $map );
		$codes  = $this->codes_for( $result, 'notes' );

		$this->assertNotContains( 'missing_title', $codes );
		$this->assertNotContains( 'multiple_h1', $codes );
		$this->assertNotContains( 'heading_hierarchy_skip', $codes );
		$this->assertNotContains( 'unlabeled_code_fence', $codes );
		$this->assertNotContains( 'image_missing_alt', $codes );
		$this->assertNotContains( 'broken_anchor', $codes );
	}

	/**
	 * Markdown pages keep the Markdown structure rules.
	 *
	 * @return void
	 */
	public function test_markdown_pages_keep_markdown_rules() {
		$md = "---\ntitle: Notes\ndescription: d\nowner: o\n---\n\n# Notes\n\n# Second H1\n\n```\nunlabeled code\n```\n\n![](no-alt.png)\n\n[Missing](#does-not-exist)\n";

		$result = NV_oOS_Docs_Hub_Lint::run( $this->build_slug_map( array( 'notes.md' => $md ) ) );
		$codes  = $this->codes_for( $result, 'notes' );

		$this->assertContains( 'multiple_h1', $codes );
		$this->assertContains( 'unlabeled_code_fence', $codes );
		$this->assertContains( 'image_missing_alt', $codes );
		$this->assertContains( 'broken_anchor', $codes );
	}

	/**
	 * Inline code examples of anchor links are not real links.
	 *
	 * @return void
	 */
	public function test_inline_code_anchor_links_are_not_flagged() {
		$md = "---\ntitle: Anchors\ndescription: d\nowner: o\n---\n\n# Anchors\n\nWrite `](#somewhere)` to document a fragment link.\n\n[Real broken link](#still-missing)\n";

		$result = NV_oOS_Docs_Hub_Lint::run( $this->build_slug_map( array( 'anchors.md' => $md ) ) );
		$items  = array_values(
			array_filter(
				$result['items'],
				function ( $item ) {
					return 'anchors' === $item['slug'] && 'broken_anchor' === $item['code'];
				}
			)
		);

		$this->assertCount( 1, $items );
		$this->assertStringContainsString( '#still-missing', $items[0]['message'] );
	}

	/**
	 * The opening paragraph satisfies missing_description, while the
	 * generated manifest description is also accepted.
	 *
	 * @return void
	 */
	public function test_opening_paragraph_satisfies_missing_description() {
		$files  = array(
			'excerpt.md' => "---\ntitle: Excerpt\nowner: team\n---\n\n# Excerpt\n\nThe opening paragraph doubles as the description.\n",
			'empty.md'   => "---\ntitle: Empty\nowner: team\n---\n\n# Empty\n\n```\ncode only\n```\n",
		);
		$result = NV_oOS_Docs_Hub_Lint::run( $this->build_slug_map( $files ) );

		$this->assertNotContains( 'missing_description', $this->codes_for( $result, 'excerpt' ) );
		$this->assertContains( 'missing_description', $this->codes_for( $result, 'empty' ) );
	}

	/**
	 * nvoos_docs_hub_default_owner supplies the owner when frontmatter has none,
	 * and the indexer stores it on the manifest entry.
	 *
	 * @return void
	 */
	public function test_default_owner_filter_applies_to_lint_and_manifest() {
		$filter = static function () {
			return 'Docs Team';
		};
		add_filter( 'nvoos_docs_hub_default_owner', $filter );

		try {
			$map    = $this->build_slug_map(
				array( 'unowned.md' => "---\ntitle: Unowned\ndescription: d\n---\n\n# Unowned\n" )
			);
			$result = NV_oOS_Docs_Hub_Lint::run( $map );

			$this->assertSame( 'Docs Team', $map['unowned']['owner'] );
			$this->assertNotContains( 'missing_owner', $this->codes_for( $result, 'unowned' ) );
		} finally {
			remove_filter( 'nvoos_docs_hub_default_owner', $filter );
		}
	}

	/**
	 * nvoos_docs_hub_lint_max_words is filterable and 0 disables the check.
	 *
	 * @return void
	 */
	public function test_max_words_filter() {
		$map    = $this->build_slug_map(
			array( 'long.md' => "---\ntitle: Long\ndescription: d\nowner: o\n---\n\n# Long\n\n" . str_repeat( 'word ', 5100 ) )
		);
		$result = NV_oOS_Docs_Hub_Lint::run( $map );
		$this->assertContains( 'page_too_long', $this->codes_for( $result, 'long' ) );

		$raise = static function () {
			return 10000;
		};
		add_filter( 'nvoos_docs_hub_lint_max_words', $raise );
		try {
			$raised = NV_oOS_Docs_Hub_Lint::run( $map );
			$this->assertNotContains( 'page_too_long', $this->codes_for( $raised, 'long' ) );
		} finally {
			remove_filter( 'nvoos_docs_hub_lint_max_words', $raise );
		}

		$disable = static function () {
			return 0;
		};
		add_filter( 'nvoos_docs_hub_lint_max_words', $disable );
		try {
			$disabled = NV_oOS_Docs_Hub_Lint::run( $map );
			$this->assertNotContains( 'page_too_long', $this->codes_for( $disabled, 'long' ) );
		} finally {
			remove_filter( 'nvoos_docs_hub_lint_max_words', $disable );
		}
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
