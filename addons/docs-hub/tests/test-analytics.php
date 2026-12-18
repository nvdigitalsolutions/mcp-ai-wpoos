<?php
/**
 * Tests for analytics aggregation, CSV export and the Insights screen.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.8.0
 */

/**
 * Tests for analytics aggregation, CSV export and the Insights screen.
 */
class Test_Docs_Hub_Analytics extends WP_UnitTestCase {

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
			'includes/class-nvoos-docs-hub-visibility.php',
			'includes/class-nvoos-docs-hub-cache.php',
			'includes/class-nvoos-docs-hub-llms.php',
			'includes/class-nvoos-docs-hub-feedback.php',
			'includes/class-nvoos-docs-hub-events-installer.php',
			'includes/class-nvoos-docs-hub-events.php',
			'includes/class-nvoos-docs-hub-analytics.php',
			'includes/class-nvoos-docs-hub-audit.php',
			'includes/class-nvoos-docs-hub-rate-limiter.php',
			'includes/rest/class-nvoos-docs-hub-rest.php',
			'includes/admin/class-nvoos-docs-hub-insights.php',
		) as $file ) {
			require_once $base . $file;
		}

		wp_set_current_user( 0 );
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'route_base'        => 'docs',
					'analytics_enabled' => true,
				)
			)
		);

		$this->suspend_query_rewrite();
		NV_oOS_Docs_Hub_Events_Installer::install();
		$this->clean_tables();
		$this->resume_query_rewrite();

		NV_oOS_Docs_Hub_Analytics::clear_cache();
		delete_option( NV_oOS_Docs_Hub_Audit::SNAPSHOT_OPTION );
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		global $wpdb;
		remove_all_filters( 'nvoos_docs_hub_analytics_cache_ttl' );
		remove_all_filters( 'nvoos_docs_hub_insights_capability' );
		$this->suspend_query_rewrite();
		$this->clean_tables();
		$this->resume_query_rewrite();
		NV_oOS_Docs_Hub_Analytics::clear_cache();
		delete_option( NV_oOS_Docs_Hub_Audit::SNAPSHOT_OPTION );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		wp_set_current_user( 0 );
		( new NV_oOS_Docs_Hub_Cache() )->clear();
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
	 * Clean tables.
	 */
	private function clean_tables() {
		global $wpdb;
		foreach ( NV_oOS_Docs_Hub_Events_Installer::tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DELETE FROM {$table}" );
		}
	}

	/**
	 * Update settings.
	 *
	 * @param mixed $overrides Parameter.
	 */
	private function update_settings( $overrides ) {
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), $overrides )
		);
	}

	/**
	 * Test that normalize range swaps defaults and counts days.
	 */
	public function test_normalize_range_swaps_defaults_and_counts_days() {
		$swapped = NV_oOS_Docs_Hub_Analytics::normalize_range( '2026-01-10', '2026-01-01' );
		$this->assertSame( '2026-01-01', $swapped['from'] );
		$this->assertSame( '2026-01-10', $swapped['to'] );
		$this->assertSame( 10, $swapped['days'] );

		$defaults = NV_oOS_Docs_Hub_Analytics::normalize_range( '', '' );
		$this->assertSame( gmdate( 'Y-m-d' ), $defaults['to'] );
		$this->assertSame( gmdate( 'Y-m-d', time() - ( 29 * DAY_IN_SECONDS ) ), $defaults['from'] );
		$this->assertSame( 30, $defaults['days'] );

		$same_day = NV_oOS_Docs_Hub_Analytics::normalize_range( '2026-02-02', '2026-02-02' );
		$this->assertSame( 1, $same_day['days'] );
	}

	/**
	 * Test that summary aggregates metrics and ranges.
	 */
	public function test_summary_aggregates_metrics_and_ranges() {
		// Page views.
		NV_oOS_Docs_Hub_Events::record(
			'page_view',
			array(
				'slug'         => 'home',
				'source_class' => 'human',
			)
		);
		NV_oOS_Docs_Hub_Events::record(
			'page_view',
			array(
				'slug'         => 'home',
				'source_class' => 'human',
			)
		);
		NV_oOS_Docs_Hub_Events::record(
			'page_view',
			array(
				'slug'         => 'home',
				'source_class' => 'human',
			)
		);
		NV_oOS_Docs_Hub_Events::record(
			'page_view',
			array(
				'slug'         => 'guide',
				'source_class' => 'human',
			)
		);
		NV_oOS_Docs_Hub_Events::record(
			'page_view',
			array(
				'slug'         => 'guide',
				'source_class' => 'human',
			)
		);
		NV_oOS_Docs_Hub_Events::record(
			'page_view',
			array(
				'slug'         => 'home',
				'source_class' => 'agent',
			)
		);
		NV_oOS_Docs_Hub_Events::record(
			'page_view',
			array(
				'slug'         => 'home',
				'source_class' => 'agent',
			)
		);
		NV_oOS_Docs_Hub_Events::record(
			'page_view',
			array(
				'slug'         => 'guide',
				'source_class' => 'crawler',
			)
		);

		// Searches and clicks.
		NV_oOS_Docs_Hub_Events::record(
			'search',
			array(
				'query'        => 'alpha',
				'result_slug'  => 'home',
				'source_class' => 'human',
				'meta'         => array( 'result_count' => 2 ),
			)
		);
		NV_oOS_Docs_Hub_Events::record(
			'search',
			array(
				'query'        => 'beta',
				'source_class' => 'human',
				'meta'         => array( 'result_count' => 0 ),
			)
		);
		NV_oOS_Docs_Hub_Events::record(
			'search_click',
			array(
				'query'        => 'alpha',
				'result_slug'  => 'home',
				'source_class' => 'human',
			)
		);

		// Feedback (also bumps feedback_up/down daily metrics).
		NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'    => 'home',
				'kind'    => 'page',
				'rating'  => 1,
				'comment' => 'Good',
			)
		);
		NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'    => 'guide',
				'kind'    => 'page',
				'rating'  => -1,
				'comment' => 'Bad',
			)
		);

		$today = gmdate( 'Y-m-d' );
		$s     = NV_oOS_Docs_Hub_Analytics::summary( $today, $today );

		$this->assertSame( $today, $s['range']['from'] );
		$this->assertSame( 8, $s['views']['total'] );
		$this->assertSame( 5, $s['views']['human'] );
		$this->assertSame( 2, $s['views']['agent'] );
		$this->assertSame( 1, $s['views']['crawler'] );
		$this->assertSame( 0, $s['views']['unknown'] );
		$this->assertSame( 2, $s['pages_viewed'] );
		$this->assertSame(
			array(
				array(
					'slug'  => 'home',
					'views' => 5,
				),
				array(
					'slug'  => 'guide',
					'views' => 3,
				),
			),
			$s['top_pages']
		);

		$this->assertSame( 2, $s['search']['total'] );
		$this->assertSame( 1, $s['search']['clicks'] );
		$this->assertSame( 1, $s['search']['zero_results'] );
		$this->assertSame( 50.0, $s['search']['ctr'] );
		$this->assertSame(
			array(
				array(
					'query' => 'alpha',
					'count' => 1,
				),
				array(
					'query' => 'beta',
					'count' => 1,
				),
			),
			$s['search']['top_queries']
		);
		$this->assertSame(
			array(
				array(
					'query' => 'beta',
					'count' => 1,
				),
			),
			$s['search']['zero_queries']
		);
		$this->assertSame(
			array(
				array(
					'slug'  => 'home',
					'count' => 1,
				),
			),
			$s['search']['top_clicks']
		);

		$this->assertSame( 2, $s['feedback']['total'] );
		$this->assertSame( 1, $s['feedback']['up'] );
		$this->assertSame( 1, $s['feedback']['down'] );
		$this->assertSame( 2, $s['feedback']['open'] );

		$this->assertArrayHasKey( 'content_health', $s );
		$this->assertArrayHasKey( 'generated_at', $s['content_health'] );

		// Old-day data only appears in a range that includes that day.
		NV_oOS_Docs_Hub_Events::bump_daily( 'page_view_human', '', 5, '2020-01-01' );
		$old = NV_oOS_Docs_Hub_Analytics::summary( '2020-01-01', '2020-01-01' );
		$this->assertSame( 5, $old['views']['human'] );
		$this->assertSame( 5, $old['views']['total'] );
		$this->assertSame( 0, $old['search']['total'] );
	}

	/**
	 * Test that summary is cached and clear cache invalidates.
	 */
	public function test_summary_is_cached_and_clear_cache_invalidates() {
		$today = gmdate( 'Y-m-d' );
		NV_oOS_Docs_Hub_Events::record(
			'page_view',
			array(
				'slug'         => 'home',
				'source_class' => 'human',
			)
		);

		$first = NV_oOS_Docs_Hub_Analytics::summary( $today, $today );
		$this->assertSame( 1, $first['views']['human'] );

		// The transient is written for the range key.
		$key = NV_oOS_Docs_Hub_Analytics::CACHE_PREFIX . md5( $today . '|' . $today );
		$this->assertIsArray( get_transient( $key ) );

		// A second write is masked by the cached summary.
		NV_oOS_Docs_Hub_Events::record(
			'page_view',
			array(
				'slug'         => 'home',
				'source_class' => 'human',
			)
		);
		$this->assertSame( 1, NV_oOS_Docs_Hub_Analytics::summary( $today, $today )['views']['human'] );

		// Clearing the cache recomputes.
		NV_oOS_Docs_Hub_Analytics::clear_cache();
		$this->assertFalse( get_transient( $key ) );
		$this->assertSame( 2, NV_oOS_Docs_Hub_Analytics::summary( $today, $today )['views']['human'] );
	}

	/**
	 * Test that csv safe and export datasets.
	 */
	public function test_csv_safe_and_export_datasets() {
		$this->assertSame( "'=SUM(A1)", NV_oOS_Docs_Hub_Analytics::csv_safe( '=SUM(A1)' ) );
		$this->assertSame( "'+1", NV_oOS_Docs_Hub_Analytics::csv_safe( '+1' ) );
		$this->assertSame( "'-1", NV_oOS_Docs_Hub_Analytics::csv_safe( '-1' ) );
		$this->assertSame( "'@cmd", NV_oOS_Docs_Hub_Analytics::csv_safe( '@cmd' ) );
		$this->assertSame( "'\tindented", NV_oOS_Docs_Hub_Analytics::csv_safe( "\tindented" ) );
		$this->assertSame( 'plain text', NV_oOS_Docs_Hub_Analytics::csv_safe( 'plain text' ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_Analytics::csv_safe( '' ) );

		NV_oOS_Docs_Hub_Events::record(
			'page_view',
			array(
				'slug'         => 'home',
				'source_class' => 'human',
			)
		);
		NV_oOS_Docs_Hub_Events::record(
			'search',
			array(
				'query'        => 'alpha',
				'result_slug'  => 'home',
				'source_class' => 'human',
				'meta'         => array( 'result_count' => 1 ),
			)
		);
		NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'    => 'home',
				'kind'    => 'page',
				'rating'  => 1,
				'comment' => '=1+1',
			)
		);

		$events = NV_oOS_Docs_Hub_Analytics::export_csv(
			'events',
			array(
				'from' => gmdate( 'Y-m-d' ),
				'to'   => gmdate( 'Y-m-d' ),
			)
		);
		$lines  = preg_split( '/\r\n|\n/', trim( $events ) );
		$this->assertSame( 'id,type,source_class,slug,query,result_slug,rating,day,created_at', $lines[0] );
		// page_view + search + the feedback event recorded by Feedback::add().
		$this->assertCount( 4, $lines );
		$this->assertStringContainsString( 'page_view', $lines[1] );
		$this->assertStringContainsString( 'search', $lines[2] );
		$this->assertStringContainsString( 'feedback', $lines[3] );

		$feedback = NV_oOS_Docs_Hub_Analytics::export_csv( 'feedback' );
		$this->assertStringStartsWith( 'id,slug,kind,rating,comment,', $feedback );
		$this->assertStringContainsString( "'=1+1", $feedback );

		$searches     = NV_oOS_Docs_Hub_Analytics::export_csv( 'searches' );
		$search_lines = preg_split( '/\r\n|\n/', trim( $searches ) );
		$this->assertSame( 'query,total,zero_results', $search_lines[0] );
		$this->assertSame( 'alpha,1,0', $search_lines[1] );

		// Unknown datasets fall back to events.
		$fallback = NV_oOS_Docs_Hub_Analytics::export_csv( 'bogus' );
		$this->assertStringStartsWith( 'id,type,source_class,slug', $fallback );

		// Empty range yields only the header row.
		$empty = NV_oOS_Docs_Hub_Analytics::export_csv(
			'events',
			array(
				'from' => '2000-01-01',
				'to'   => '2000-01-01',
			)
		);
		$this->assertSame( 'id,type,source_class,slug,query,result_slug,rating,day,created_at', trim( $empty ) );
	}

	/**
	 * Test that insights capability filter and permission.
	 */
	public function test_insights_capability_filter_and_permission() {
		$this->assertSame( 'manage_options', NV_oOS_Docs_Hub_REST::insights_capability() );

		add_filter(
			'nvoos_docs_hub_insights_capability',
			static function () {
				return 'edit_posts';
			}
		);
		$this->assertSame( 'edit_posts', NV_oOS_Docs_Hub_REST::insights_capability() );

		wp_set_current_user( 0 );
		$guest = NV_oOS_Docs_Hub_REST::insights_permission( new WP_REST_Request( 'GET', '/nvoos-docs/v1/feedback' ) );
		$this->assertWPError( $guest );
		$this->assertSame( 'forbidden', $guest->get_error_code() );

		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );
		$this->assertTrue( NV_oOS_Docs_Hub_REST::insights_permission( new WP_REST_Request( 'GET', '/nvoos-docs/v1/feedback' ) ) );
	}

	/**
	 * Test that insights render page notice and escaped feedback.
	 */
	public function test_insights_render_page_notice_and_escaped_feedback() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test backs up the superglobal before setting it.
		$old_get = $_GET;
		try {
			$_GET = array(
				'page' => 'nvoos-docs-hub-insights',
				'tab'  => 'traffic',
			);

			// Analytics disabled: inline notice is shown, page still renders.
			$this->update_settings( array( 'analytics_enabled' => false ) );
			ob_start();
			NV_oOS_Docs_Hub_Insights::render_page();
			$html = (string) ob_get_clean();
			$this->assertStringContainsString( 'Docs Hub Insights', $html );
			$this->assertStringContainsString( 'Documentation analytics are disabled', $html );
			$this->assertStringContainsString( 'Content health', $html );

			// Feedback tab escapes stored HTML.
			$id = NV_oOS_Docs_Hub_Feedback::add(
				array(
					'slug'    => 'home',
					'kind'    => 'page',
					'rating'  => 1,
					'comment' => 'safe',
				)
			);
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( NV_oOS_Docs_Hub_Feedback::table_name(), array( 'comment' => '<b>xss</b>' ), array( 'id' => $id ) );
			NV_oOS_Docs_Hub_Analytics::clear_cache();

			$_GET = array(
				'page'  => 'nvoos-docs-hub-insights',
				'tab'   => 'feedback',
				'range' => '30',
			);
			ob_start();
			NV_oOS_Docs_Hub_Insights::render_page();
			$feedback_html = (string) ob_get_clean();
			$this->assertStringContainsString( '&lt;b&gt;xss&lt;/b&gt;', $feedback_html );
			$this->assertStringNotContainsString( '<b>xss</b>', $feedback_html );

			// Health tab renders content-health cards without analytics.
			$_GET = array(
				'page' => 'nvoos-docs-hub-insights',
				'tab'  => 'health',
			);
			ob_start();
			NV_oOS_Docs_Hub_Insights::render_page();
			$health_html = (string) ob_get_clean();
			$this->assertStringContainsString( 'Content health', $health_html );
			$this->assertStringContainsString( 'Expired verification', $health_html );
			$this->assertStringContainsString( 'Unowned pages', $health_html );
		} finally {
			$_GET = $old_get;
		}
	}
}
