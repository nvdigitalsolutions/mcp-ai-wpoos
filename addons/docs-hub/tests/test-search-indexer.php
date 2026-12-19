<?php
/**
 * Tests for the schema v2 search indexer (chunker, stats, bundle, budget).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.9.0
 */

/**
 * Search indexer tests.
 */
class Test_Docs_Hub_Search_Indexer extends WP_UnitTestCase {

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
			'includes/class-nvoos-docs-hub-scanner.php',
			'includes/class-nvoos-docs-hub-frontmatter.php',
			'includes/class-nvoos-docs-hub-indexer.php',
			'includes/class-nvoos-docs-hub-search-indexer.php',
			'includes/class-nvoos-docs-hub-cache.php',
			'includes/class-nvoos-docs-hub-visibility.php',
			'includes/jobs/class-nvoos-docs-hub-rebuild-state.php',
			'includes/jobs/class-nvoos-docs-hub-rebuild-job.php',
		) as $file ) {
			require_once NVOOS_DOCS_HUB_PATH . $file;
		}

		$this->test_uploads = sys_get_temp_dir() . '/nvoos-dh-idx-' . uniqid();
		wp_mkdir_p( $this->test_uploads );
		add_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
	}

	/**
	 * Tear down after each test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		remove_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );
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
	 * Plain-text stripping keeps inline code tokens and drops HTML.
	 *
	 * @return void
	 */
	public function test_plain_text_and_tokenize() {
		$markdown = "---\ntitle: Ignored\n---\n\n# Title\n\nUse `wp-json` and **bold** [link](https://example.com) text.\n";
		$plain    = NV_oOS_Docs_Hub_Search_Indexer::plain_text( $markdown );

		$this->assertStringContainsString( 'Title', $plain );
		$this->assertStringContainsString( 'wp-json', $plain );
		$this->assertStringContainsString( 'bold', $plain );
		$this->assertStringContainsString( 'link', $plain );
		$this->assertStringNotContainsString( '**', $plain );
		$this->assertStringNotContainsString( 'https://example.com', $plain );
		$this->assertStringNotContainsString( 'title: Ignored', $plain );

		$tokens = NV_oOS_Docs_Hub_Search_Indexer::tokenize( 'Use wp-json and class_name v1.2' );
		$this->assertContains( 'wp-json', $tokens );
		$this->assertContains( 'wp', $tokens );
		$this->assertContains( 'json', $tokens );
		$this->assertContains( 'class_name', $tokens );
		$this->assertContains( 'name', $tokens );
		$this->assertContains( 'v1.2', $tokens );
	}

	/**
	 * Chunks split at H2/H3 with github-slugger anchors and duplicate suffixes.
	 *
	 * @return void
	 */
	public function test_build_chunks_headings_and_anchors() {
		$markdown = "# Main\n\nIntro paragraph for the page with plenty of words so it stands alone as a chunk.\n\n## Setup\n\nSetup paragraph with enough detail to describe installation and configuration steps.\n\n### Details\n\nDetail paragraph describing the finer points of the setup and its options clearly.\n\n## Setup\n\nSecond setup section repeating the heading name to check duplicate anchors work.\n";
		$chunks   = NV_oOS_Docs_Hub_Search_Indexer::build_chunks( $markdown );

		$this->assertNotEmpty( $chunks );
		$this->assertSame( '', $chunks[0]['anchor'], 'H1 resets the anchor to empty' );

		$anchors = array_column( $chunks, 'anchor' );
		$this->assertContains( 'setup', $anchors );
		$this->assertContains( 'details', $anchors );
		$this->assertContains( 'setup-1', $anchors, 'Duplicate headings get a numeric suffix' );

		foreach ( $chunks as $chunk ) {
			$this->assertArrayHasKey( 'text', $chunk );
			$this->assertArrayHasKey( 'anchor', $chunk );
			$this->assertStringNotContainsString( '##', $chunk['text'] );
		}
	}

	/**
	 * Fenced code blocks stay atomic and headings inside them are not parsed.
	 *
	 * @return void
	 */
	public function test_build_chunks_code_fence_atomic() {
		$markdown = "# Code\n\n## Example\n\n```php\n\$x = \"## not a heading\";\necho \$x;\n```\n\nTail text.\n";
		$chunks   = NV_oOS_Docs_Hub_Search_Indexer::build_chunks( $markdown );
		$anchors  = array_column( $chunks, 'anchor' );

		$this->assertNotContains( 'not-a-heading', $anchors, 'Headings inside code fences must not become anchors' );

		$found = false;
		foreach ( $chunks as $chunk ) {
			if ( false !== strpos( $chunk['text'], 'not a heading' ) ) {
				$found = true;
				$this->assertStringContainsString( 'echo $x;', $chunk['text'], 'Code content must remain in one chunk' );
				$this->assertSame( 'example', $chunk['anchor'] );
			}
		}
		$this->assertTrue( $found, 'Code fence content should be indexed' );
	}

	/**
	 * Long text is split into bounded chunks and the chunk cap applies.
	 *
	 * @return void
	 */
	public function test_build_chunks_respects_max_and_cap() {
		$long   = "# Long\n\n" . str_repeat( 'word ', 400 );
		$args   = array(
			'max_chars'  => 200,
			'min_chars'  => 40,
			'max_chunks' => 100,
		);
		$chunks = NV_oOS_Docs_Hub_Search_Indexer::build_chunks( $long, $args );

		$this->assertGreaterThan( 1, count( $chunks ) );
		foreach ( $chunks as $chunk ) {
			$this->assertLessThanOrEqual( 240, NV_oOS_Docs_Hub_Search_Indexer::length( $chunk['text'] ) );
		}

		$capped = NV_oOS_Docs_Hub_Search_Indexer::build_chunks( $long, array_merge( $args, array( 'max_chunks' => 3 ) ) );
		$this->assertSame( 3, count( $capped ) );
	}

	/**
	 * Document frequency counts documents, not term occurrences.
	 *
	 * @return void
	 */
	public function test_compute_stats_and_build_bundle() {
		$docs = array(
			array(
				'slug'   => 'doc-one',
				'title'  => 'Alpha Beta',
				'tags'   => array( 'gamma' ),
				'chunks' => array(
					array(
						'text'   => 'beta delta',
						'anchor' => '',
					),
				),
			),
			array(
				'slug'        => 'doc-two',
				'title'       => 'Alpha',
				'description' => 'delta',
				'chunks'      => array(),
			),
		);

		$stats = NV_oOS_Docs_Hub_Search_Indexer::compute_stats( $docs );
		$this->assertSame( 2, $stats['total_docs'] );
		$this->assertSame( 2, $stats['doc_freq']['alpha'] );
		$this->assertSame( 1, $stats['doc_freq']['beta'] );
		$this->assertSame( 1, $stats['doc_freq']['gamma'] );
		$this->assertSame( 2, $stats['doc_freq']['delta'] );

		$bundle = NV_oOS_Docs_Hub_Search_Indexer::build_bundle( $docs, array( 'cache_version' => 'cv-123' ) );
		$this->assertSame( 2, $bundle['schema'] );
		$this->assertSame( 'cv-123', $bundle['cache_version'] );
		$this->assertSame( 2, $bundle['total_docs'] );
		$this->assertSame( $stats['doc_freq'], $bundle['doc_freq'] );
		$this->assertCount( 2, $bundle['docs'] );
		$this->assertFalse( $bundle['truncated'] );
	}

	/**
	 * Size budget drops chunks/docs deterministically and flags truncation.
	 *
	 * @return void
	 */
	public function test_enforce_size_budget_truncates() {
		$big_chunk = str_repeat( 'lorem ipsum dolor sit amet ', 20 );
		$docs      = array(
			array(
				'slug'   => 'low',
				'title'  => 'Low Priority',
				'boost'  => 0.5,
				'chunks' => array(
					array(
						'text'   => $big_chunk,
						'anchor' => 'one',
					),
					array(
						'text'   => $big_chunk,
						'anchor' => 'two',
					),
					array(
						'text'   => $big_chunk,
						'anchor' => 'three',
					),
				),
			),
			array(
				'slug'   => 'high',
				'title'  => 'High Priority',
				'boost'  => 5.0,
				'chunks' => array(
					array(
						'text'   => 'short chunk',
						'anchor' => '',
					),
				),
			),
		);

		$fired = 0;
		// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Callback signature.
		$cb = static function ( $bundle ) use ( &$fired ) {
			++$fired;
		};
		add_action( 'nvoos_docs_hub_search_index_truncated', $cb );

		$budget_cb = static function () {
			return 1200;
		};
		add_filter( 'nvoos_docs_hub_search_index_max_bytes', $budget_cb );

		$bundle = NV_oOS_Docs_Hub_Search_Indexer::build_bundle( $docs );
		$this->assertGreaterThan( 1200, strlen( (string) wp_json_encode( $bundle ) ) );

		$out = NV_oOS_Docs_Hub_Search_Indexer::enforce_size_budget( $bundle );

		remove_filter( 'nvoos_docs_hub_search_index_max_bytes', $budget_cb );
		remove_action( 'nvoos_docs_hub_search_index_truncated', $cb );

		$this->assertTrue( $out['truncated'] );
		$this->assertLessThanOrEqual( 1200, strlen( (string) wp_json_encode( $out ) ) );
		$this->assertGreaterThanOrEqual( 1, $fired );

		// Under budget: unchanged and not truncated.
		$roomy = NV_oOS_Docs_Hub_Search_Indexer::build_bundle( array( $docs[1] ), array( 'cache_version' => 'x' ) );
		$same  = NV_oOS_Docs_Hub_Search_Indexer::enforce_size_budget( $roomy, 99999999 );
		$this->assertFalse( $same['truncated'] );
		$this->assertCount( 1, $same['docs'] );
	}

	/**
	 * Finalize_staged computes stats and records a lint warning when trimmed.
	 *
	 * @return void
	 */
	public function test_finalize_staged_adds_stats_and_warning() {
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->use_staging( true );
		$cache->set_manifest(
			array(
				'cache_version' => 'staged-cv',
				'lint_summary'  => array(
					'errors'   => 0,
					'warnings' => 0,
					'by_code'  => array(),
				),
				'slug_map'      => array(),
			)
		);
		$big = str_repeat( 'foo bar baz ', 200 );
		$cache->set_search_bundle(
			array(
				'schema' => 2,
				'docs'   => array(
					array(
						'slug'   => 'one',
						'title'  => 'One',
						'chunks' => array(
							array(
								'text'   => $big,
								'anchor' => '',
							),
						),
					),
				),
			)
		);

		$budget_cb = static function () {
			return 500;
		};
		add_filter( 'nvoos_docs_hub_search_index_max_bytes', $budget_cb );

		$bundle = NV_oOS_Docs_Hub_Search_Indexer::finalize_staged( $cache );

		remove_filter( 'nvoos_docs_hub_search_index_max_bytes', $budget_cb );

		$this->assertIsArray( $bundle );
		$this->assertSame( 2, $bundle['schema'] );
		$this->assertSame( 'staged-cv', $bundle['cache_version'] );
		$this->assertTrue( $bundle['truncated'] );
		$this->assertArrayHasKey( 'doc_freq', $bundle );

		$manifest = $cache->get_manifest();
		$this->assertSame( 1, (int) $manifest['lint_summary']['warnings'] );
		$this->assertSame( 1, (int) $manifest['lint_summary']['by_code']['search_index_truncated'] );

		$cache->use_staging( false );
	}

	/**
	 * The search-truncation lint warning can be acknowledged via filter.
	 *
	 * @return void
	 */
	public function test_finalize_staged_truncation_warning_filter() {
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->use_staging( true );
		$cache->set_manifest(
			array(
				'cache_version' => 'staged-cv',
				'lint_summary'  => array(
					'errors'   => 0,
					'warnings' => 0,
					'by_code'  => array(),
				),
				'slug_map'      => array(),
			)
		);
		$big   = str_repeat( 'foo bar baz ', 200 );
		$cache->set_search_bundle(
			array(
				'schema' => 2,
				'docs'   => array(
					array(
						'slug'   => 'one',
						'title'  => 'One',
						'chunks' => array(
							array(
								'text'   => $big,
								'anchor' => '',
							),
						),
					),
				),
			)
		);

		$budget_cb = static function () {
			return 500;
		};
		$ack_cb    = static function () {
			return false;
		};
		add_filter( 'nvoos_docs_hub_search_index_max_bytes', $budget_cb );
		add_filter( 'nvoos_docs_hub_lint_search_truncation_warning', $ack_cb );

		$bundle = NV_oOS_Docs_Hub_Search_Indexer::finalize_staged( $cache );

		remove_filter( 'nvoos_docs_hub_search_index_max_bytes', $budget_cb );
		remove_filter( 'nvoos_docs_hub_lint_search_truncation_warning', $ack_cb );

		$this->assertIsArray( $bundle );
		$this->assertTrue( $bundle['truncated'] );

		$manifest = $cache->get_manifest();
		$this->assertSame( 0, (int) $manifest['lint_summary']['warnings'] );
		$this->assertArrayNotHasKey( 'search_index_truncated', $manifest['lint_summary']['by_code'] );

		$cache->use_staging( false );
	}

	/**
	 * Sync rebuild writes both the legacy rows (with chunks) and the v2 bundle.
	 *
	 * @return void
	 */
	public function test_sync_rebuild_writes_v2_bundle() {
		$content_dir = $this->test_uploads . '/nvoos-docs-hub/content';
		wp_mkdir_p( $content_dir );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents(
			$content_dir . '/visible.md',
			"---\ntitle: Visible Page\ndescription: Visible summary.\n---\n\n# Visible Page\n\n## Install\n\nInstall the plugin today with a single click.\n"
		);

		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'sources'      => array( 'uploads' ),
					'remote_repos' => array(),
				)
			)
		);

		$result = NV_oOS_Docs_Hub_Rebuild_Job::run();
		$this->assertTrue( $result['success'] );

		$cache  = new NV_oOS_Docs_Hub_Cache();
		$bundle = $cache->get_search_bundle();
		$this->assertIsArray( $bundle );
		$this->assertSame( 2, $bundle['schema'] );
		$this->assertNotEmpty( $bundle['cache_version'] );
		$this->assertSame( 1, $bundle['total_docs'] );
		$this->assertNotEmpty( $bundle['doc_freq'] );

		$docs = $bundle['docs'];
		$this->assertSame( 'visible', $docs[0]['slug'] );
		$this->assertNotEmpty( $docs[0]['chunks'] );
		$this->assertSame( 'install', $docs[0]['chunks'][0]['anchor'] );

		$legacy = $cache->get_search_index();
		$this->assertIsArray( $legacy );
		$this->assertNotEmpty( $legacy[0]['chunks'] );
	}

	/**
	 * Search settings sanitize bounds, booleans and synonym normalization.
	 *
	 * @return void
	 */
	public function test_search_settings_sanitize() {
		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-search.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/admin/class-nvoos-docs-hub-settings.php';

		$base = NV_oOS_Docs_Hub_Plugin::get_settings();

		$high = NV_oOS_Docs_Hub_Settings::sanitize_settings(
			array_merge(
				$base,
				array(
					'search_max_results'   => 999,
					'search_fuzzy_enabled' => false,
					'search_page_enabled'  => true,
					'search_synonyms'      => "deploy => release, ship\nbad line\nDeploy => Publish, !!!\n",
				)
			)
		);
		$this->assertSame( 50, $high['search_max_results'] );
		$this->assertFalse( $high['search_fuzzy_enabled'] );
		$this->assertTrue( $high['search_page_enabled'] );
		$this->assertSame( 'deploy => release, ship, publish', $high['search_synonyms'] );

		$low = NV_oOS_Docs_Hub_Settings::sanitize_settings(
			array_merge(
				$base,
				array(
					'search_max_results'   => 0,
					'search_fuzzy_enabled' => true,
					'search_page_enabled'  => false,
					'search_synonyms'      => '   ',
				)
			)
		);
		$this->assertSame( 20, $low['search_max_results'] );
		$this->assertTrue( $low['search_fuzzy_enabled'] );
		$this->assertFalse( $low['search_page_enabled'] );
		$this->assertSame( '', $low['search_synonyms'] );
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
