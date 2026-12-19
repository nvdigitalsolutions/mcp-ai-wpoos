<?php
/**
 * Tests for the Phase 2 schema installer (tables, upgrades, drop).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.8.0
 */

/**
 * Tests for the Phase 2 schema installer (tables, upgrades, drop).
 */
class Test_Docs_Hub_Events_Schema extends WP_UnitTestCase {

	/**
	 * Whether rewrite rules were suspended during the test.
	 *
	 * @var bool
	 */
	private $rewrite_suspended = false;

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
		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-events-installer.php';

		$this->suspend_query_rewrite();
		NV_oOS_Docs_Hub_Events_Installer::install();
		$this->resume_query_rewrite();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		$this->suspend_query_rewrite();
		NV_oOS_Docs_Hub_Events_Installer::drop_tables();
		$this->resume_query_rewrite();
		parent::tearDown();
	}

	/**
	 * Suspend query rewrite.
	 */
	private function suspend_query_rewrite() {
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->rewrite_suspended = true;
	}

	/**
	 * Resume query rewrite.
	 */
	private function resume_query_rewrite() {
		if ( ! $this->rewrite_suspended ) {
			return;
		}
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->rewrite_suspended = false;
	}

	/**
	 * Test that install creates three tables version and columns.
	 */
	public function test_install_creates_three_tables_version_and_columns() {
		global $wpdb;

		$installer = 'NV_oOS_Docs_Hub_Events_Installer';
		$this->assertSame(
			array(
				$wpdb->prefix . 'nvoos_docs_feedback',
				$wpdb->prefix . 'nvoos_docs_events',
				$wpdb->prefix . 'nvoos_docs_daily',
			),
			$installer::tables()
		);

		foreach ( $installer::tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$found = $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" );
			$this->assertSame( $table, $found, "Table {$table} should exist." );
		}

		$this->assertSame( '2', $installer::DB_VERSION );
		$this->assertSame( $installer::DB_VERSION, get_option( $installer::DB_VERSION_OPTION ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$feedback_cols = $wpdb->get_col( 'SHOW COLUMNS FROM ' . $installer::feedback_table() );
		foreach ( array( 'id', 'slug', 'kind', 'rating', 'comment', 'section_anchor', 'code_hash', 'source_class', 'page_url', 'contact_email', 'status', 'meta', 'dismissed_at', 'created_at', 'day' ) as $column ) {
			$this->assertContains( $column, $feedback_cols, "Feedback table missing {$column}." );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$event_cols = $wpdb->get_col( 'SHOW COLUMNS FROM ' . $installer::events_table() );
		foreach ( array( 'id', 'type', 'source_class', 'slug', 'query', 'result_slug', 'rating', 'meta', 'created_at', 'day' ) as $column ) {
			$this->assertContains( $column, $event_cols, "Events table missing {$column}." );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$daily_cols = $wpdb->get_col( 'SHOW COLUMNS FROM ' . $installer::daily_table() );
		foreach ( array( 'day', 'metric', 'slug', 'value' ) as $column ) {
			$this->assertContains( $column, $daily_cols, "Daily table missing {$column}." );
		}

		// Analytics storage must never include raw IP or user-agent columns.
		foreach ( array( 'ip', 'user_agent', 'ua', 'referer', 'cookie' ) as $forbidden ) {
			$this->assertNotContains( $forbidden, $event_cols );
			$this->assertNotContains( $forbidden, $feedback_cols );
		}
	}

	/**
	 * Test that repeat install is idempotent.
	 */
	public function test_repeat_install_is_idempotent() {
		global $wpdb;

		$this->suspend_query_rewrite();
		NV_oOS_Docs_Hub_Events_Installer::install();
		NV_oOS_Docs_Hub_Events_Installer::install();
		$this->resume_query_rewrite();

		foreach ( NV_oOS_Docs_Hub_Events_Installer::tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$cols = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" );
			$this->assertSame( count( $cols ), count( array_unique( $cols ) ), "{$table} should not gain duplicate columns." );
		}
	}

	/**
	 * Test that maybe upgrade noops when current and upgrades when behind.
	 */
	public function test_maybe_upgrade_noops_when_current_and_upgrades_when_behind() {
		$fired = 0;
		$cb    = static function () use ( &$fired ) {
			++$fired;
		};
		add_action( 'nvoos_docs_hub_schema_installed', $cb );

		// Option already at current version after setUp() → no-op.
		NV_oOS_Docs_Hub_Events_Installer::maybe_upgrade();
		$this->assertSame( 0, $fired );

		// Behind → rebuilds and refires.
		delete_option( NV_oOS_Docs_Hub_Events_Installer::DB_VERSION_OPTION );
		$this->suspend_query_rewrite();
		NV_oOS_Docs_Hub_Events_Installer::maybe_upgrade();
		$this->resume_query_rewrite();
		$this->assertSame( 1, $fired );
		$this->assertSame(
			NV_oOS_Docs_Hub_Events_Installer::DB_VERSION,
			get_option( NV_oOS_Docs_Hub_Events_Installer::DB_VERSION_OPTION )
		);

		remove_action( 'nvoos_docs_hub_schema_installed', $cb );
	}

	/**
	 * Test that drop tables removes tables and option.
	 */
	public function test_drop_tables_removes_tables_and_option() {
		global $wpdb;

		$this->suspend_query_rewrite();
		NV_oOS_Docs_Hub_Events_Installer::drop_tables();
		$this->resume_query_rewrite();

		foreach ( NV_oOS_Docs_Hub_Events_Installer::tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$this->assertNull( $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ), "{$table} should be dropped." );
		}
		$this->assertFalse( get_option( NV_oOS_Docs_Hub_Events_Installer::DB_VERSION_OPTION ) );
	}
}
