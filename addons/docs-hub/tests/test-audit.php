<?php
/**
 * Tests for content-health auditing and the verification frontmatter writer.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.8.0
 */

/**
 * Tests for content-health auditing and the verification frontmatter writer.
 */
class Test_Docs_Hub_Audit extends WP_UnitTestCase {

	/**
	 * Set up the test environment.
	 */
	public function setUp(): void {
		parent::setUp();
		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '0.8.0' );
		}
		if ( ! defined( 'NVOOS_DOCS_HUB_PATH' ) ) {
			define( 'NVOOS_DOCS_HUB_PATH', dirname( __DIR__ ) . '/' );
		}
		$base = NVOOS_DOCS_HUB_PATH;
		foreach ( array(
			'includes/class-nvoos-docs-hub-plugin.php',
			'includes/class-nvoos-docs-hub-frontmatter.php',
			'includes/class-nvoos-docs-hub-visibility.php',
			'includes/class-nvoos-docs-hub-cache.php',
			'includes/class-nvoos-docs-hub-llms.php',
			'includes/class-nvoos-docs-hub-feedback.php',
			'includes/class-nvoos-docs-hub-audit.php',
		) as $file ) {
			require_once $base . $file;
		}

		wp_set_current_user( 0 );
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'route_base'           => 'docs',
					'review_interval_days' => 90,
				)
			)
		);
		delete_option( NV_oOS_Docs_Hub_Audit::SNAPSHOT_OPTION );
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		remove_all_filters( 'nvoos_docs_hub_verify_sources' );
		remove_all_filters( 'nvoos_docs_hub_verify_base_dir' );
		delete_option( NV_oOS_Docs_Hub_Audit::SNAPSHOT_OPTION );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * Build the manifest.
	 */
	private function make_manifest() {
		$now   = time();
		$pages = array(
			'expired' => array(
				'title'         => 'Expired Page',
				'verification'  => array(
					'status'    => 'expired',
					'expiresAt' => '2020-01-01',
					'owner'     => 'team-a',
				),
				'owner'         => 'team-a',
				'last_modified' => $now,
			),
			'stale'   => array(
				'title'         => 'Stale Page',
				'verification'  => array( 'status' => 'verified' ),
				'owner'         => 'docs',
				'last_modified' => $now - ( 200 * DAY_IN_SECONDS ),
			),
			'unowned' => array(
				'title'         => 'Unowned Page',
				'verification'  => array( 'status' => 'not_verified' ),
				'owner'         => '',
				'last_modified' => $now,
			),
			'fresh'   => array(
				'title'         => 'Fresh Page',
				'verification'  => array( 'status' => 'verified' ),
				'owner'         => 'docs',
				'last_modified' => $now,
			),
			'custom'  => array(
				'title'                => 'Custom Interval',
				'verification'         => array( 'status' => 'verified' ),
				'owner'                => 'docs',
				'last_modified'        => $now - ( 10 * DAY_IN_SECONDS ),
				'review_interval_days' => 5,
			),
		);

		$tree_pages = array();
		$slug_map   = array();
		foreach ( $pages as $slug => $data ) {
			$tree_pages[]      = array(
				'slug'        => $slug,
				'title'       => $data['title'],
				'source'      => 'uploads',
				'plugin_name' => 'NV oOS',
				'order'       => 1,
			);
			$slug_map[ $slug ] = array_merge(
				array(
					'slug'        => $slug,
					'source'      => 'uploads',
					'plugin_name' => 'NV oOS',
				),
				$data
			);
		}

		return array(
			'schema'        => 2,
			'version'       => '0.8.0',
			'built_at'      => $now,
			'cache_version' => 'audit-1',
			'tree'          => array(
				array(
					'plugin_name' => 'NV oOS',
					'source'      => 'uploads',
					'pages'       => $tree_pages,
				),
			),
			'slug_map'      => $slug_map,
			'total_pages'   => count( $pages ),
			'broken_links'  => array(
				array(
					'source' => 'fresh',
					'target' => 'missing-a',
				),
				array(
					'source' => 'fresh',
					'target' => 'missing-b',
				),
			),
			'lint_summary'  => array(
				'errors'   => 3,
				'warnings' => 4,
				'by_code'  => array(),
			),
		);
	}

	/**
	 * Test that compute counts expired stale unowned broken and lint.
	 */
	public function test_compute_counts_expired_stale_unowned_broken_and_lint() {
		$summary = NV_oOS_Docs_Hub_Audit::compute( $this->make_manifest() );

		$this->assertSame( 5, $summary['total_pages'] );
		$this->assertSame( 1, $summary['expired'] );
		$this->assertSame( 'expired', $summary['expired_pages'][0]['slug'] );
		$this->assertSame( '2020-01-01', $summary['expired_pages'][0]['expiresAt'] );
		$this->assertSame( 2, $summary['stale'] );
		$stale_slugs = array_column( $summary['stale_pages'], 'slug' );
		$this->assertContains( 'stale', $stale_slugs );
		$this->assertContains( 'custom', $stale_slugs );
		$this->assertGreaterThanOrEqual( 200, (int) $summary['stale_pages'][0]['age_days'] );
		$this->assertSame( 1, $summary['unowned'] );
		$this->assertSame( 'unowned', $summary['unowned_pages'][0]['slug'] );
		$this->assertSame( 2, $summary['broken_links'] );
		$this->assertSame(
			array(
				'errors'   => 3,
				'warnings' => 4,
			),
			$summary['lint']
		);
		$this->assertGreaterThan( 0, $summary['generated_at'] );
	}

	/**
	 * Test that compute with no manifest returns default shape.
	 */
	public function test_compute_with_no_manifest_returns_default_shape() {
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		$summary = NV_oOS_Docs_Hub_Audit::compute();
		$this->assertSame( 0, $summary['total_pages'] );
		$this->assertSame( array(), $summary['expired_pages'] );
		$this->assertSame( 0, $summary['generated_at'] );
		$this->assertArrayHasKey( 'lint', $summary );
	}

	/**
	 * Test that refresh stores snapshot and get summary reads it.
	 */
	public function test_refresh_stores_snapshot_and_get_summary_reads_it() {
		$manifest = $this->make_manifest();
		$summary  = NV_oOS_Docs_Hub_Audit::refresh( $manifest );
		$this->assertSame( 5, $summary['total_pages'] );

		$stored = get_option( NV_oOS_Docs_Hub_Audit::SNAPSHOT_OPTION );
		$this->assertIsArray( $stored );
		$this->assertSame( 5, $stored['total_pages'] );

		// Snapshot is returned without recomputing (even if the manifest changes).
		$fetched = NV_oOS_Docs_Hub_Audit::get_summary();
		$this->assertSame( $stored['generated_at'], $fetched['generated_at'] );
		$this->assertSame( 2, $fetched['stale'] );
	}

	/**
	 * Build the verify dir.
	 */
	private function make_verify_dir() {
		$dir = sys_get_temp_dir() . '/nvoos-verify-' . uniqid( 't', true );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Test fixture directory.
		mkdir( $dir, 0777, true );
		add_filter(
			'nvoos_docs_hub_verify_base_dir',
			static function () use ( $dir ) {
				return $dir;
			}
		);
		return $dir;
	}

	/**
	 * Test that verify writes and replaces frontmatter block.
	 */
	public function test_verify_writes_and_replaces_frontmatter_block() {
		$dir      = $this->make_verify_dir();
		$file     = $dir . '/guide.md';
		$original = "---\ntitle: Guide\nowner: top-level\nverification:\n  status: not_verified\n  owner: docs-team\n---\n\n# Guide\n\nBody text.\n";
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents( $file, $original );

		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->clear();
		$cache->set_page(
			'guide',
			array(
				'slug'          => 'guide',
				'title'         => 'Guide',
				'content'       => $original,
				'source'        => 'uploads',
				'relative_path' => 'guide.md',
			)
		);

		$result = NV_oOS_Docs_Hub_Audit::verify(
			'guide',
			array(
				'days'        => 30,
				'verified_by' => 7,
			)
		);
		$this->assertIsArray( $result );
		$this->assertSame( 'verified', $result['status'] );
		$this->assertSame( gmdate( 'Y-m-d', time() + ( 30 * DAY_IN_SECONDS ) ), $result['expiresAt'] );
		$this->assertSame( 7, $result['verifiedBy'] );
		$this->assertNotSame( '', $result['verifiedAt'] );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test fixture read.
		$written = file_get_contents( $file );
		$this->assertSame( 1, substr_count( $written, 'verification:' ) );
		$this->assertStringContainsString( 'title: Guide', $written );
		$this->assertStringContainsString( 'owner: top-level', $written );
		$this->assertStringContainsString( '  owner: docs-team', $written );
		$this->assertStringContainsString( '  status: verified', $written );
		$this->assertStringContainsString( '  verifiedBy: 7', $written );
		$this->assertStringContainsString( '  verifiedAt: "', $written );
		$this->assertStringContainsString( 'Body text.', $written );

		$parsed = ( new NV_oOS_Docs_Hub_Frontmatter() )->parse( $written );
		$this->assertSame( 'Guide', $parsed['data']['title'] );
		$this->assertSame( 'verified', $parsed['data']['verification']['status'] );
		$this->assertSame( 7, $parsed['data']['verification']['verifiedBy'] );
		$this->assertSame( $result['expiresAt'], $parsed['data']['verification']['expiresAt'] );
		$this->assertSame( $result['verifiedAt'], $parsed['data']['verification']['verifiedAt'] );

		// Re-verifying replaces the block rather than duplicating it.
		$second = NV_oOS_Docs_Hub_Audit::verify( 'guide', array( 'days' => 60 ) );
		$this->assertSame( gmdate( 'Y-m-d', time() + ( 60 * DAY_IN_SECONDS ) ), $second['expiresAt'] );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test fixture read.
		$written2 = file_get_contents( $file );
		$this->assertSame( 1, substr_count( $written2, 'verification:' ) );
		$parsed2 = ( new NV_oOS_Docs_Hub_Frontmatter() )->parse( $written2 );
		$this->assertSame( $second['expiresAt'], $parsed2['data']['verification']['expiresAt'] );

		// --no-verify clears the expiry.
		$cleared = NV_oOS_Docs_Hub_Audit::verify( 'guide', array( 'no_verify' => true ) );
		$this->assertSame( 'not_verified', $cleared['status'] );
		$this->assertSame( '', $cleared['expiresAt'] );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test fixture read.
		$written3 = file_get_contents( $file );
		$this->assertStringNotContainsString( 'expiresAt:', $written3 );
		$this->assertSame( 1, substr_count( $written3, 'verification:' ) );

		// Invalid status is rejected without writing.
		$invalid = NV_oOS_Docs_Hub_Audit::verify( 'guide', array( 'status' => 'bogus' ) );
		$this->assertWPError( $invalid );
		$this->assertSame( 'invalid_status', $invalid->get_error_code() );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test fixture read.
		$this->assertSame( $written3, file_get_contents( $file ) );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture cleanup.
		unlink( $file );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Test fixture cleanup.
		rmdir( $dir );
	}

	/**
	 * Test that verify rejects unsafe or uneditable targets.
	 */
	public function test_verify_rejects_unsafe_or_uneditable_targets() {
		$dir     = $this->make_verify_dir();
		$outside = sys_get_temp_dir() . '/nvoos-outside-' . uniqid( 'o', true ) . '.md';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents( $outside, "# Outside\n" );
		symlink( $outside, $dir . '/link.md' );

		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->clear();
		$pages = array(
			'remote'   => array(
				'source'        => 'github',
				'relative_path' => 'docs/remote.md',
			),
			'escape'   => array(
				'source'        => 'uploads',
				'relative_path' => '../evil.md',
			),
			'absolute' => array(
				'source'        => 'uploads',
				'relative_path' => '/etc/passwd',
			),
			'missing'  => array(
				'source'        => 'uploads',
				'relative_path' => 'missing.md',
			),
			'link'     => array(
				'source'        => 'uploads',
				'relative_path' => 'link.md',
			),
			'nopath'   => array(
				'source'        => 'uploads',
				'relative_path' => '',
			),
		);
		foreach ( $pages as $slug => $data ) {
			$cache->set_page(
				$slug,
				array_merge(
					array(
						'slug'  => $slug,
						'title' => ucfirst( $slug ),
					),
					$data
				)
			);
		}

		$remote = NV_oOS_Docs_Hub_Audit::verify( 'remote' );
		$this->assertWPError( $remote );
		$this->assertSame( 'not_editable', $remote->get_error_code() );

		$escape = NV_oOS_Docs_Hub_Audit::verify( 'escape' );
		$this->assertWPError( $escape );
		$this->assertSame( 'invalid_path', $escape->get_error_code() );

		$absolute = NV_oOS_Docs_Hub_Audit::verify( 'absolute' );
		$this->assertWPError( $absolute );
		$this->assertSame( 'invalid_path', $absolute->get_error_code() );

		$missing = NV_oOS_Docs_Hub_Audit::verify( 'missing' );
		$this->assertWPError( $missing );
		$this->assertSame( 'not_found', $missing->get_error_code() );

		$link = NV_oOS_Docs_Hub_Audit::verify( 'link' );
		$this->assertWPError( $link );
		$this->assertSame( 'invalid_path', $link->get_error_code() );

		$nopath = NV_oOS_Docs_Hub_Audit::verify( 'nopath' );
		$this->assertWPError( $nopath );
		$this->assertSame( 'not_editable', $nopath->get_error_code() );

		$unknown = NV_oOS_Docs_Hub_Audit::verify( 'does-not-exist' );
		$this->assertWPError( $unknown );
		$this->assertSame( 'not_found', $unknown->get_error_code() );

		$invalid_slug = NV_oOS_Docs_Hub_Audit::verify( 'Bad Slug!' );
		$this->assertWPError( $invalid_slug );
		$this->assertSame( 'invalid_params', $invalid_slug->get_error_code() );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture cleanup.
		unlink( $dir . '/link.md' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture cleanup.
		unlink( $outside );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Test fixture cleanup.
		rmdir( $dir );
	}

	/**
	 * Test that frontmatter parses verification metadata fields.
	 */
	public function test_frontmatter_parses_verification_metadata_fields() {
		$content = "---\ntitle: Sample\nverification:\n  status: verified\n  expiresAt: \"2027-01-01\"\n  verifiedAt: \"2026-12-18T00:00:00+00:00\"\n  verifiedBy: 12\n---\n\nBody\n";
		$parsed  = ( new NV_oOS_Docs_Hub_Frontmatter() )->parse( $content );
		$v       = $parsed['data']['verification'];
		$this->assertSame( 'verified', $v['status'] );
		$this->assertSame( '2027-01-01', $v['expiresAt'] );
		$this->assertSame( '2026-12-18T00:00:00+00:00', $v['verifiedAt'] );
		$this->assertSame( 12, $v['verifiedBy'] );
	}
}
