<?php
/**
 * Tests for the Docs Editor revisions store: snapshot, list, get, prune,
 * diff, restore and slug moves (0.12.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.12.0
 */

/**
 * Tests for the Docs Editor revisions store: snapshot, list, get, prune, diff, restore and slug moves (0.12.0).
 */
class Test_Docs_Hub_Revisions extends WP_UnitTestCase {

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

		foreach ( array(
			'includes/class-nvoos-docs-hub-plugin.php',
			'includes/class-nvoos-docs-hub-frontmatter.php',
			'includes/class-nvoos-docs-hub-edit-log.php',
			'includes/class-nvoos-docs-hub-writer.php',
			'includes/class-nvoos-docs-hub-revisions.php',
		) as $file ) {
			require_once NVOOS_DOCS_HUB_PATH . $file;
		}

		$this->test_uploads = sys_get_temp_dir() . '/nvoos-dh-rev-' . uniqid();
		wp_mkdir_p( $this->test_uploads . '/nvoos-docs-hub/content' );
		$this->content_root = $this->test_uploads . '/nvoos-docs-hub/content';
		add_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );

		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'editor_enabled' => true,
					'revisions_max'  => 3,
				)
			)
		);
		delete_option( NV_oOS_Docs_Hub_Edit_Log::OPTION_KEY );
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		remove_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );
		remove_all_filters( 'nvoos_docs_hub_revisions_max' );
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
	 * Test that snapshot creates files and listing metadata.
	 */
	public function test_snapshot_creates_files_and_listing_metadata() {
		$author = self::factory()->user->create( array( 'display_name' => 'Docs Editor' ) );
		$id     = NV_oOS_Docs_Hub_Revisions::snapshot( 'guides/setup', "---\ntitle: X\n---\n\nBody\n", $author, '  First snapshot  ' );

		$this->assertIsString( $id );
		$this->assertMatchesRegularExpression( NV_oOS_Docs_Hub_Revisions::ID_PATTERN, $id );

		$list = NV_oOS_Docs_Hub_Revisions::list_for( 'guides/setup' );
		$this->assertCount( 1, $list );
		$this->assertSame( $id, $list[0]['id'] );
		$this->assertSame( 'First snapshot', $list[0]['message'] );
		$this->assertSame( $author, $list[0]['user_id'] );
		$this->assertSame( 'Docs Editor', $list[0]['author_name'] );
		$this->assertSame( strlen( "---\ntitle: X\n---\n\nBody\n" ), $list[0]['bytes'] );

		$revision = NV_oOS_Docs_Hub_Revisions::get( 'guides/setup', $id );
		$this->assertIsArray( $revision );
		$this->assertSame( "---\ntitle: X\n---\n\nBody\n", $revision['content'] );
		$this->assertSame( 'guides/setup', $revision['meta']['slug'] );

		// Slug traversal and bogus IDs are rejected.
		$this->assertWPError( NV_oOS_Docs_Hub_Revisions::snapshot( '../evil', 'x' ) );
		$this->assertWPError( NV_oOS_Docs_Hub_Revisions::get( 'guides/setup', '../../etc/passwd' ) );
		$missing = NV_oOS_Docs_Hub_Revisions::get( 'guides/setup', '20260101T000000Z-u1-abcdef' );
		$this->assertWPError( $missing );
		$this->assertSame( 'not_found', $missing->get_error_code() );

		// Oversized snapshots are rejected.
		$big = NV_oOS_Docs_Hub_Revisions::snapshot( 'guides/setup', str_repeat( 'a', NV_oOS_Docs_Hub_Revisions::MAX_CONTENT_BYTES + 1 ) );
		$this->assertWPError( $big );
		$this->assertSame( 'too_large', $big->get_error_code() );
	}

	/**
	 * Test that prune keeps newest revisions only.
	 */
	public function test_prune_keeps_newest_revisions_only() {
		$ids = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$ids[] = NV_oOS_Docs_Hub_Revisions::snapshot( 'prune-me', "version {$i}\n" );
			$this->assertIsString( $ids[ $i ] );
		}
		$list = NV_oOS_Docs_Hub_Revisions::list_for( 'prune-me' );
		$this->assertCount( 3, $list );

		// The newest snapshot must still be readable.
		$first = NV_oOS_Docs_Hub_Revisions::get( 'prune-me', $list[0]['id'] );
		$this->assertIsArray( $first );
		$this->assertStringStartsWith( 'version ', $first['content'] );

		// Revisions are newest first.
		$this->assertGreaterThanOrEqual( $list[1]['timestamp'], $list[0]['timestamp'] );
	}

	/**
	 * Test that diff between revision and current.
	 */
	public function test_diff_between_revision_and_current() {
		$rev_id = NV_oOS_Docs_Hub_Revisions::snapshot(
			'diff-page',
			"---\ntitle: Diff\n---\n\nLine one\nLine two\nLine three\n"
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents(
			$this->content_root . '/diff-page.md',
			"---\ntitle: Diff\n---\n\nLine one\nLine two changed\nLine three\nLine four\n"
		);

		$diff = NV_oOS_Docs_Hub_Revisions::diff( 'diff-page', $rev_id, 'current' );
		$this->assertIsArray( $diff );
		$this->assertSame( 2, $diff['added'] );
		$this->assertSame( 1, $diff['removed'] );
		$this->assertFalse( $diff['truncated'] );

		$types = array_column( $diff['changes'], 'type' );
		$this->assertContains( 'removed', $types );
		$this->assertContains( 'added', $types );
		$this->assertContains( 'equal', $types );

		$removed = array_values(
			array_filter(
				$diff['changes'],
				static function ( $change ) {
					return 'removed' === $change['type'];
				}
			)
		);
		$this->assertSame( 'Line two', $removed[0]['line'] );

		// No changes between a revision and itself: every line is unchanged.
		$empty = NV_oOS_Docs_Hub_Revisions::diff( 'diff-page', $rev_id, $rev_id );
		$this->assertSame( 0, $empty['added'] );
		$this->assertSame( 0, $empty['removed'] );
		$this->assertFalse( $empty['truncated'] );
		foreach ( $empty['changes'] as $change ) {
			$this->assertSame( 'equal', $change['type'] );
		}

		// Unknown endpoint → 404 error.
		$missing = NV_oOS_Docs_Hub_Revisions::diff( 'diff-page', 'current', '20260101T000000Z-u1-abcdef' );
		$this->assertWPError( $missing );
	}

	/**
	 * Test that diff falls back when files are too large for lcs.
	 */
	public function test_diff_falls_back_when_files_are_too_large_for_lcs() {
		$old_lines = array();
		$new_lines = array();
		for ( $i = 0; $i < 900; $i++ ) {
			$old_lines[] = 'old line ' . $i;
			$new_lines[] = 'new line ' . $i;
		}
		$rev_id = NV_oOS_Docs_Hub_Revisions::snapshot( 'huge', implode( "\n", $old_lines ) . "\n" );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents( $this->content_root . '/huge.md', implode( "\n", $new_lines ) . "\n" );

		$diff = NV_oOS_Docs_Hub_Revisions::diff( 'huge', $rev_id, 'current' );
		$this->assertIsArray( $diff );
		$this->assertTrue( $diff['truncated'] );
		$this->assertSame( 900, $diff['added'] );
		$this->assertSame( 900, $diff['removed'] );
	}

	/**
	 * Test that restore snapshots current then writes revision content.
	 */
	public function test_restore_snapshots_current_then_writes_revision_content() {
		$initial = "---\ntitle: Page\n---\n\n# Page\n\nVersion one.\n";
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents( $this->content_root . '/page.md', $initial );
		$rev_one = NV_oOS_Docs_Hub_Revisions::snapshot( 'page', $initial, 0, 'original' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents( $this->content_root . '/page.md', "---\ntitle: Page\n---\n\n# Page\n\nVersion two.\n" );

		$restored = NV_oOS_Docs_Hub_Revisions::restore( 'page', $rev_one, array( 'user_id' => 5 ) );
		$this->assertIsArray( $restored );
		$this->assertSame( 'page', $restored['slug'] );
		$this->assertSame( $rev_one, $restored['revision'] );
		$this->assertNotEmpty( $restored['backup_revision'] );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test fixture read.
		$this->assertSame( $initial, file_get_contents( $this->content_root . '/page.md' ) );

		// Restore created a backup snapshot of the pre-restore content.
		$list = NV_oOS_Docs_Hub_Revisions::list_for( 'page' );
		$this->assertCount( 2, $list );
		$backup = NV_oOS_Docs_Hub_Revisions::get( 'page', $restored['backup_revision'] );
		$this->assertStringContainsString( 'Version two.', $backup['content'] );

		// Audit log records the restore.
		$log = NV_oOS_Docs_Hub_Edit_Log::recent( 1 );
		$this->assertSame( 'restore', $log[0]['action'] );
		$this->assertSame( 'page', $log[0]['slug'] );

		// Restoring an unknown revision fails without touching the file.
		$bad = NV_oOS_Docs_Hub_Revisions::restore( 'page', '20260101T000000Z-u0-abcdef' );
		$this->assertWPError( $bad );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test fixture read.
		$this->assertSame( $initial, file_get_contents( $this->content_root . '/page.md' ) );
	}

	/**
	 * Test that move slug moves history and updates meta.
	 */
	public function test_move_slug_moves_history_and_updates_meta() {
		$id = NV_oOS_Docs_Hub_Revisions::snapshot( 'old', "# Old\n", 0, 'before move' );
		$this->assertTrue( NV_oOS_Docs_Hub_Revisions::move_slug( 'old', 'guides/new' ) );

		$this->assertCount( 0, NV_oOS_Docs_Hub_Revisions::list_for( 'old' ) );
		$list = NV_oOS_Docs_Hub_Revisions::list_for( 'guides/new' );
		$this->assertCount( 1, $list );
		$this->assertSame( $id, $list[0]['id'] );

		$revision = NV_oOS_Docs_Hub_Revisions::get( 'guides/new', $id );
		$this->assertSame( 'guides/new', $revision['meta']['slug'] );
	}

	/**
	 * Test that revisions root symlink is rejected.
	 */
	public function test_revisions_root_symlink_is_rejected() {
		if ( ! function_exists( 'symlink' ) ) {
			$this->markTestSkipped( 'symlink() unavailable' );
		}
		$outside = $this->test_uploads . '/outside-revisions';
		wp_mkdir_p( $outside );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Deliberate suppression on a test path.
		@symlink( $outside, $this->test_uploads . '/nvoos-docs-hub/revisions' );
		if ( ! is_link( $this->test_uploads . '/nvoos-docs-hub/revisions' ) ) {
			$this->markTestSkipped( 'symlink creation not permitted on this filesystem' );
		}

		$result = NV_oOS_Docs_Hub_Revisions::snapshot( 'page', 'content' );
		$this->assertWPError( $result );
		$this->assertSame( 'invalid_path', $result->get_error_code() );
		$this->assertSame( array(), glob( $outside . '/*' ) );
	}

	/**
	 * Test that delete all removes the revisions tree.
	 */
	public function test_delete_all_removes_the_revisions_tree() {
		NV_oOS_Docs_Hub_Revisions::snapshot( 'one', 'a' );
		NV_oOS_Docs_Hub_Revisions::snapshot( 'two', 'b' );
		$root = NV_oOS_Docs_Hub_Revisions::revisions_root();
		$this->assertDirectoryExists( $root );

		NV_oOS_Docs_Hub_Revisions::delete_all();
		$this->assertDirectoryDoesNotExist( $root );
		$this->assertSame( array(), NV_oOS_Docs_Hub_Revisions::list_for( 'one' ) );
	}

	/**
	 * Test that max revisions clamps and filters.
	 */
	public function test_max_revisions_clamps_and_filters() {
		$this->assertSame( 3, NV_oOS_Docs_Hub_Revisions::max_revisions() );

		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array( 'revisions_max' => 500 )
			)
		);
		$this->assertSame( 100, NV_oOS_Docs_Hub_Revisions::max_revisions() );

		add_filter(
			'nvoos_docs_hub_revisions_max',
			static function () {
				return 2;
			}
		);
		$this->assertSame( 2, NV_oOS_Docs_Hub_Revisions::max_revisions() );
	}
}
