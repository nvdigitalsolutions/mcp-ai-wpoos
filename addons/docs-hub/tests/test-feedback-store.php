<?php
/**
 * Tests for the feedback store (table install, target normalization, inserts).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.7.0
 */

/**
 * Tests for the feedback store (table install, target normalization, inserts).
 */
class Test_Docs_Hub_Feedback_Store extends WP_UnitTestCase {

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
			define( 'NVOOS_DOCS_HUB_VERSION', '0.7.0' );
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
		) as $file ) {
			require_once $base . $file;
		}

		wp_set_current_user( 0 );
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'route_base' => 'docs' ) )
		);

		$this->suspend_query_rewrite();
		NV_oOS_Docs_Hub_Feedback::install();
		$this->resume_query_rewrite();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		global $wpdb;
		$this->suspend_query_rewrite();
		$table = NV_oOS_Docs_Hub_Feedback::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM {$table}" );
		$this->resume_query_rewrite();
		delete_option( NV_oOS_Docs_Hub_Feedback::DB_VERSION_OPTION );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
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
	 * Test that install creates table and records version.
	 */
	public function test_install_creates_table_and_records_version() {
		global $wpdb;
		$table = NV_oOS_Docs_Hub_Feedback::table_name();
		$this->assertSame( $wpdb->prefix . 'nvoos_docs_feedback', $table );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$found = $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" );
		$this->assertSame( $table, $found );
		$this->assertSame( NV_oOS_Docs_Hub_Feedback::DB_VERSION, get_option( NV_oOS_Docs_Hub_Feedback::DB_VERSION_OPTION ) );

		delete_option( NV_oOS_Docs_Hub_Feedback::DB_VERSION_OPTION );
		NV_oOS_Docs_Hub_Feedback::maybe_install();
		$this->assertSame( NV_oOS_Docs_Hub_Feedback::DB_VERSION, get_option( NV_oOS_Docs_Hub_Feedback::DB_VERSION_OPTION ) );
	}

	/**
	 * Test that normalize target cases.
	 */
	public function test_normalize_target_cases() {
		$this->assertSame( 'home', NV_oOS_Docs_Hub_Feedback::normalize_target( 'home' ) );
		$this->assertSame( 'home', NV_oOS_Docs_Hub_Feedback::normalize_target( '/docs/home.md' ) );
		$this->assertSame( 'guides/install', NV_oOS_Docs_Hub_Feedback::normalize_target( 'https://example.org/docs/guides/install.md?x=1#anchor' ) );
		$this->assertSame( 'nested/page', NV_oOS_Docs_Hub_Feedback::normalize_target( 'docs/nested/page' ) );
		$this->assertSame( 'guide', NV_oOS_Docs_Hub_Feedback::normalize_target( 'docs/guide?x=1' ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_Feedback::normalize_target( '' ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_Feedback::normalize_target( 'Home Page!' ) );
	}

	/**
	 * Test that add validates input.
	 */
	public function test_add_validates_input() {
		$missing_slug = NV_oOS_Docs_Hub_Feedback::add( array( 'comment' => 'Some useful feedback' ) );
		$this->assertWPError( $missing_slug );
		$this->assertSame( 'invalid_params', $missing_slug->get_error_code() );

		$empty = NV_oOS_Docs_Hub_Feedback::add( array( 'slug' => 'home' ) );
		$this->assertWPError( $empty );
		$this->assertSame( 'invalid_params', $empty->get_error_code() );
	}

	/**
	 * Test that add inserts normalized row.
	 */
	public function test_add_inserts_normalized_row() {
		global $wpdb;

		$id = NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'           => '/docs/home.md',
				'kind'           => 'suggestion',
				'rating'         => 5,
				'comment'        => '  Needs work  ',
				'section_anchor' => 'Install Steps',
				'code_hash'      => 'ABC-123def',
				'source_class'   => 'agent',
				'page_url'       => 'https://example.org/docs/home',
				'contact_email'  => 'not-an-email',
				'meta'           => array( 'a' => 1 ),
			)
		);
		$this->assertIsInt( $id );
		$this->assertGreaterThan( 0, $id );

		$table = NV_oOS_Docs_Hub_Feedback::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		$this->assertIsArray( $row );
		$this->assertSame( 'home', $row['slug'] );
		$this->assertSame( 'suggestion', $row['kind'] );
		$this->assertSame( '1', (string) $row['rating'] );
		$this->assertSame( 'Needs work', $row['comment'] );
		$this->assertSame( 'install-steps', $row['section_anchor'] );
		$this->assertSame( 'abc123def', $row['code_hash'] );
		$this->assertSame( 'agent', $row['source_class'] );
		$this->assertSame( 'https://example.org/docs/home', $row['page_url'] );
		$this->assertNull( $row['contact_email'] );
		$this->assertSame( 'open', $row['status'] );
		$this->assertSame( array( 'a' => 1 ), json_decode( $row['meta'], true ) );
		$this->assertSame( gmdate( 'Y-m-d' ), $row['day'] );
	}

	/**
	 * Test that add clamps values and truncates comment.
	 */
	public function test_add_clamps_values_and_truncates_comment() {
		global $wpdb;

		$id = NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'          => 'home',
				'kind'          => 'weird',
				'rating'        => -5,
				'source_class'  => 'weird',
				'contact_email' => 'user@example.com',
			)
		);
		$this->assertIsInt( $id );

		$table = NV_oOS_Docs_Hub_Feedback::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		$this->assertSame( 'page', $row['kind'] );
		$this->assertSame( '-1', (string) $row['rating'] );
		$this->assertSame( 'unknown', $row['source_class'] );
		$this->assertSame( 'user@example.com', $row['contact_email'] );

		$long = NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'    => 'home',
				'comment' => str_repeat( 'a', 2500 ),
			)
		);
		$this->assertIsInt( $long );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$comment = $wpdb->get_var( $wpdb->prepare( "SELECT comment FROM {$table} WHERE id = %d", $long ) );
		$this->assertSame( 2000, strlen( $comment ) );
	}
}
