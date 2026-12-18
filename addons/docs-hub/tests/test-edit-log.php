<?php
/**
 * Tests for the Docs Editor audit log and uninstall cleanup (0.12.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.12.0
 */

/**
 * Tests for the Docs Editor audit log and uninstall cleanup (0.12.0).
 */
class Test_Docs_Hub_Edit_Log extends WP_UnitTestCase {

	/**
	 * Temporary uploads directory for the test.
	 *
	 * @var string
	 */
	private $test_uploads;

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
			'includes/class-nvoos-docs-hub-frontmatter.php',
			'includes/class-nvoos-docs-hub-edit-log.php',
			'includes/class-nvoos-docs-hub-revisions.php',
		) as $file ) {
			require_once $base . $file;
		}

		$this->test_uploads = sys_get_temp_dir() . '/nvoos-dh-editlog-' . uniqid();
		wp_mkdir_p( $this->test_uploads . '/nvoos-docs-hub/content' );
		add_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );

		delete_option( NV_oOS_Docs_Hub_Edit_Log::OPTION_KEY );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		remove_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );
		delete_option( NV_oOS_Docs_Hub_Edit_Log::OPTION_KEY );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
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
	 * Test that record caps entries and sanitises meta.
	 */
	public function test_record_caps_entries_and_sanitises_meta() {
		$user = self::factory()->user->create( array( 'role' => 'editor' ) );

		$this->assertFalse( NV_oOS_Docs_Hub_Edit_Log::record( 'delete', 'bad', $user ) );
		for ( $i = 0; $i < 205; $i++ ) {
			$this->assertTrue( NV_oOS_Docs_Hub_Edit_Log::record( 'update', 'page-' . $i, $user, array( 'message' => 'Change ' . $i ) ) );
		}

		$all = NV_oOS_Docs_Hub_Edit_Log::all();
		$this->assertCount( NV_oOS_Docs_Hub_Edit_Log::MAX_ENTRIES, $all );
		$this->assertSame( 'page-204', $all[0]['slug'] );
		$this->assertSame( $user, $all[0]['user_id'] );
		$this->assertSame( 'Change 204', $all[0]['meta']['message'] );

		$this->assertCount( NV_oOS_Docs_Hub_Edit_Log::MAX_ENTRIES, NV_oOS_Docs_Hub_Edit_Log::entries_for_user( $user ) );
		$this->assertSame( NV_oOS_Docs_Hub_Edit_Log::MAX_ENTRIES, NV_oOS_Docs_Hub_Edit_Log::anonymise_user( $user ) );
		$this->assertSame( array(), NV_oOS_Docs_Hub_Edit_Log::entries_for_user( $user ) );
		$this->assertSame( 0, (int) NV_oOS_Docs_Hub_Edit_Log::recent( 1 )[0]['user_id'] );

		$rename = NV_oOS_Docs_Hub_Edit_Log::record( 'rename', 'old-slug', $user, array( 'new_slug' => 'new-slug' ) );
		$this->assertTrue( $rename );
		$top = NV_oOS_Docs_Hub_Edit_Log::recent( 1 );
		$this->assertSame( 'new-slug', $top[0]['meta']['new_slug'] );

		NV_oOS_Docs_Hub_Edit_Log::clear();
		$this->assertFalse( get_option( NV_oOS_Docs_Hub_Edit_Log::OPTION_KEY, false ) );
	}

	/**
	 * Test that record propose action sanitises branch and pr url.
	 */
	public function test_record_propose_action_sanitises_branch_and_pr_url() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$ok   = NV_oOS_Docs_Hub_Edit_Log::record(
			'propose',
			'remote-guide',
			$user,
			array(
				'message' => 'Fix typo',
				'branch'  => 'Nvoos-Docs-Fix/One',
				'pr_url'  => 'https://github.com/acme/widgets/pull/12',
			)
		);
		$this->assertTrue( $ok );
		$top = NV_oOS_Docs_Hub_Edit_Log::recent( 1 );
		$this->assertSame( 'propose', $top[0]['action'] );
		$this->assertSame( 'remote-guide', $top[0]['slug'] );
		$this->assertSame( 'nvoos-docs-fix/one', $top[0]['meta']['branch'] );
		$this->assertSame( 'https://github.com/acme/widgets/pull/12', $top[0]['meta']['pr_url'] );
		$this->assertSame( 'Fix typo', $top[0]['meta']['message'] );

		// Non-http(s) URLs are dropped.
		NV_oOS_Docs_Hub_Edit_Log::record( 'propose', 'remote-guide', $user, array( 'pr_url' => 'javascript:alert(1)' ) );
		$top2 = NV_oOS_Docs_Hub_Edit_Log::recent( 1 );
		$this->assertArrayNotHasKey( 'pr_url', $top2[0]['meta'] );
	}

	/**
	 * Test that uninstall removes edit log and revisions.
	 */
	public function test_uninstall_removes_edit_log_and_revisions() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		NV_oOS_Docs_Hub_Edit_Log::record( 'update', 'guides/welcome', $user, array( 'message' => 'Test' ) );
		update_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY, array( 'editor_enabled' => true ) );

		$revision_id = NV_oOS_Docs_Hub_Revisions::snapshot( 'guides/welcome', "---\ntitle: Welcome\n---\n\n# Welcome\n", $user, 'Snapshot' );
		$this->assertIsString( $revision_id );
		$revisions_root = NV_oOS_Docs_Hub_Revisions::revisions_root();
		$this->assertDirectoryExists( $revisions_root );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', true );
		}
		if ( ! function_exists( 'nvoos_docs_hub_uninstall' ) ) {
			require_once NVOOS_DOCS_HUB_PATH . 'uninstall.php';
		}
		nvoos_docs_hub_uninstall();

		$this->assertFalse( get_option( NV_oOS_Docs_Hub_Edit_Log::OPTION_KEY, false ) );
		$this->assertFalse( get_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY, false ) );
		$this->assertDirectoryDoesNotExist( $revisions_root );
	}
}
