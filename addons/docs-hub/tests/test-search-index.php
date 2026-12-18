<?php
/**
 * Tests for the enriched search-index entries (schema v2 metadata).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.6.0
 */

/**
 * Search-index shape + filtering tests.
 */
class Test_Docs_Hub_Search_Index extends WP_UnitTestCase {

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
		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-scanner.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-indexer.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-cache.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/jobs/class-nvoos-docs-hub-rebuild-state.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/jobs/class-nvoos-docs-hub-rebuild-job.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-visibility.php';

		$this->test_uploads = sys_get_temp_dir() . '/nvoos-dh-search-' . uniqid();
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
	 * The shared entry builder emits the enriched index shape.
	 *
	 * @return void
	 */
	public function test_build_search_index_entry_shape() {
		$payload = array(
			'slug'        => 'guide',
			'title'       => 'Guide',
			'content'     => "# Guide\n\nInstall the plugin today.",
			'toc'         => array(
				array(
					'level'  => 1,
					'text'   => 'Guide',
					'anchor' => 'guide',
				),
				array(
					'level'  => 2,
					'text'   => 'Install',
					'anchor' => 'install',
				),
			),
			'source'      => 'base',
			'plugin_name' => 'Core',
		);
		$entry   = array(
			'title'                => 'Guide',
			'description'          => 'How to install.',
			'tags'                 => array( 'install', 'setup' ),
			'keywords'             => array( 'installation', 'onboarding' ),
			'type'                 => 'how-to',
			'status'               => 'published',
			'audience'             => array(),
			'searchable'           => true,
			'boost'                => 1.5,
			'source'               => 'base',
			'plugin_name'          => 'Core',
			'visibility_signature' => 'public',
		);

		$row = NV_oOS_Docs_Hub_Rebuild_Job::build_search_index_entry( 'guide', $payload, $entry );

		$this->assertIsArray( $row );
		$this->assertSame( 'guide', $row['slug'] );
		$this->assertSame( 'Guide', $row['title'] );
		$this->assertStringContainsString( 'Install the plugin today.', $row['excerpt'] );
		$this->assertSame( 'How to install.', $row['description'] );
		$this->assertSame( array( 'install', 'setup' ), $row['tags'] );
		$this->assertSame( array( 'installation', 'onboarding' ), $row['keywords'] );
		$this->assertSame(
			array(
				array(
					'text'   => 'Guide',
					'anchor' => 'guide',
				),
				array(
					'text'   => 'Install',
					'anchor' => 'install',
				),
			),
			$row['headings']
		);
		$this->assertSame( 'how-to', $row['type'] );
		$this->assertSame( 'base', $row['source'] );
		$this->assertSame( 'Core', $row['plugin_name'] );
		$this->assertSame( 'public', $row['visibility_signature'] );
		$this->assertTrue( $row['searchable'] );
		$this->assertSame( 1.5, $row['boost'] );
	}

	/**
	 * Hidden, searchable:false and audience entries behave as designed.
	 *
	 * @return void
	 */
	public function test_build_search_index_entry_exclusions_and_signature() {
		$payload = array(
			'slug'    => 'page',
			'title'   => 'Page',
			'content' => 'Body text.',
			'toc'     => array(),
		);

		$this->assertNull(
			NV_oOS_Docs_Hub_Rebuild_Job::build_search_index_entry( 'page', $payload, array( 'hidden' => true ) )
		);
		$this->assertNull(
			NV_oOS_Docs_Hub_Rebuild_Job::build_search_index_entry( 'page', $payload, array( 'searchable' => false ) )
		);

		$gated = NV_oOS_Docs_Hub_Rebuild_Job::build_search_index_entry(
			'page',
			$payload,
			array(
				'audience' => array( 'engineering', 'support' ),
				'status'   => 'draft',
			)
		);
		$this->assertIsArray( $gated );
		$this->assertStringStartsWith( 'g:', $gated['visibility_signature'] );
		$this->assertSame( array( 'engineering', 'support' ), $gated['audience'] );
		$this->assertSame( 'draft', $gated['status'] );
	}

	/**
	 * Full sync rebuild indexes enriched metadata and skips hidden/searchable:false.
	 *
	 * @return void
	 */
	public function test_sync_rebuild_enriches_search_index() {
		$content_dir = $this->test_uploads . '/nvoos-docs-hub/content';
		wp_mkdir_p( $content_dir );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents(
			$content_dir . '/visible.md',
			"---\ntitle: Visible Page\ndescription: Visible summary.\ntags: [alpha, beta]\nkeywords: [install]\ntype: tutorial\nboost: 2\n---\n\n# Visible Page\n\n## Setup\n\nInstall now.\n"
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents(
			$content_dir . '/hidden.md',
			"---\ntitle: Hidden Page\nhidden: true\n---\n\n# Hidden\n"
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents(
			$content_dir . '/nosearch.md',
			"---\ntitle: No Search\nsearchable: false\n---\n\n# No Search\n"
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

		$cache = new NV_oOS_Docs_Hub_Cache();
		$index = $cache->get_search_index();
		$this->assertIsArray( $index );

		$by_slug = array();
		foreach ( $index as $row ) {
			$by_slug[ $row['slug'] ] = $row;
		}

		$this->assertArrayHasKey( 'visible', $by_slug );
		$this->assertArrayNotHasKey( 'hidden', $by_slug );
		$this->assertArrayNotHasKey( 'nosearch', $by_slug );

		$row = $by_slug['visible'];
		$this->assertSame( 'Visible summary.', $row['description'] );
		$this->assertSame( array( 'alpha', 'beta' ), $row['tags'] );
		$this->assertSame( array( 'install' ), $row['keywords'] );
		$this->assertSame( 'tutorial', $row['type'] );
		$this->assertSame( 'uploads', $row['source'] );
		$this->assertEquals( 2.0, $row['boost'] );
		$this->assertNotEmpty( $row['headings'] );
		$this->assertSame( 'Setup', $row['headings'][1]['text'] );
		$this->assertSame( 'setup', $row['headings'][1]['anchor'] );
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
