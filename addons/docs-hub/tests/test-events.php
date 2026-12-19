<?php
/**
 * Tests for privacy-first analytics event recording (classification, gating,
 * rollups, ingestion validation, DNT and pruning).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.8.0
 */

/**
 * Tests for privacy-first analytics event recording (classification, gating, rollups, ingestion validation, DNT and pruning).
 */
class Test_Docs_Hub_Events extends WP_UnitTestCase {

	/**
	 * Whether rewrite rules were suspended during the test.
	 *
	 * @var bool
	 */
	private $rewrite_suspended = false;

	/**
	 * Saved values of $_SERVER keys.
	 *
	 * @var array<string, mixed>
	 */
	private $server_backup = array();

	/**
	 * Set up the test environment.
	 */
	public function setUp(): void {
		parent::setUp();
		foreach ( array( 'HTTP_SEC_GPC', 'HTTP_DNT', 'HTTP_ACCEPT', 'HTTP_USER_AGENT', 'REQUEST_URI' ) as $key ) {
			$this->server_backup[ $key ] = isset( $_SERVER[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER[ $key ] ) ) : null;
		}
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
			'includes/class-nvoos-docs-hub-events-installer.php',
			'includes/class-nvoos-docs-hub-events.php',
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

		$this->seed();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		remove_all_filters( 'nvoos_docs_hub_agent_user_agents' );
		remove_all_filters( 'nvoos_docs_hub_respect_dnt' );
		remove_all_filters( 'nvoos_docs_hub_analytics_retention_days' );
		foreach ( array( 'HTTP_SEC_GPC', 'HTTP_DNT', 'HTTP_ACCEPT', 'HTTP_USER_AGENT', 'REQUEST_URI' ) as $key ) {
			if ( null === $this->server_backup[ $key ] ) {
				unset( $_SERVER[ $key ] );
			} else {
				$_SERVER[ $key ] = $this->server_backup[ $key ];
			}
		}
		$this->suspend_query_rewrite();
		$this->clean_tables();
		$this->resume_query_rewrite();
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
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
	 * Seed.
	 */
	private function seed() {
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->clear();

		$pages = array(
			'home'     => array(
				'status'   => 'published',
				'audience' => array(),
			),
			'guide'    => array(
				'status'   => 'published',
				'audience' => array(),
			),
			'internal' => array(
				'status'   => 'published',
				'audience' => array( 'editors' ),
			),
			'draft'    => array(
				'status'   => 'draft',
				'audience' => array(),
			),
		);

		$tree     = array(
			array(
				'plugin_name' => 'NV oOS',
				'source'      => 'uploads',
				'pages'       => array(),
			),
		);
		$slug_map = array();
		foreach ( $pages as $slug => $extra ) {
			$payload = array_merge(
				array(
					'slug'          => $slug,
					'title'         => ucfirst( $slug ),
					'content'       => "# {$slug}\n\nBody.\n",
					'description'   => '',
					'source'        => 'uploads',
					'plugin_name'   => 'NV oOS',
					'last_modified' => time(),
					'hidden'        => false,
					'noindex'       => false,
					'searchable'    => true,
					'tags'          => array(),
				),
				$extra
			);
			$cache->set_page( $slug, $payload );
			$tree[0]['pages'][] = array(
				'slug'        => $slug,
				'title'       => $payload['title'],
				'source'      => 'uploads',
				'plugin_name' => 'NV oOS',
				'order'       => 1,
			);
			$slug_map[ $slug ]  = $payload;
		}
		$cache->set_manifest(
			array(
				'schema'        => 2,
				'version'       => '0.8.0',
				'built_at'      => time(),
				'cache_version' => 'evt-test-1',
				'tree'          => $tree,
				'slug_map'      => $slug_map,
				'total_pages'   => count( $pages ),
				'broken_links'  => array(),
				'lint_summary'  => array(
					'errors'   => 0,
					'warnings' => 0,
					'by_code'  => array(),
				),
			)
		);
	}

	/**
	 * Events count.
	 *
	 * @param mixed $where Parameter.
	 * @param mixed $params Parameter.
	 */
	private function events_count( $where = '1=1', $params = array() ) {
		global $wpdb;
		$table = NV_oOS_Docs_Hub_Events_Installer::events_table();
		$sql   = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		return (int) ( empty( $params ) ? $wpdb->get_var( $sql ) : $wpdb->get_var( $wpdb->prepare( $sql, $params ) ) );
	}

	/**
	 * Daily.
	 *
	 * @param mixed $metric Parameter.
	 * @param mixed $slug Parameter.
	 * @param mixed $day Parameter.
	 */
	private function daily( $metric, $slug = '', $day = '' ) {
		global $wpdb;
		$table = NV_oOS_Docs_Hub_Events_Installer::daily_table();
		$day   = '' !== $day ? $day : gmdate( 'Y-m-d' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT value FROM {$table} WHERE day = %s AND metric = %s AND slug = %s", $day, $metric, $slug ) );
	}

	/**
	 * Test that classify matrix.
	 */
	public function test_classify_matrix() {
		$this->assertSame( 'agent', NV_oOS_Docs_Hub_Events::classify( 'text/markdown, text/html', 'Mozilla/5.0' ) );
		$this->assertSame( 'crawler', NV_oOS_Docs_Hub_Events::classify( 'text/html', 'Mozilla/5.0 (compatible; GPTBot/1.0; +https://openai.com/gptbot)' ) );
		$this->assertSame( 'crawler', NV_oOS_Docs_Hub_Events::classify( 'text/html', 'ClaudeBot/1.0' ) );
		$this->assertSame( 'agent', NV_oOS_Docs_Hub_Events::classify( 'application/json', 'ChatGPT-User/1.0' ) );
		$this->assertSame( 'agent', NV_oOS_Docs_Hub_Events::classify( '', 'curl/8.0.1' ) );
		$this->assertSame( 'agent', NV_oOS_Docs_Hub_Events::classify( '', 'python-requests/2.31.0' ) );
		$this->assertSame( 'agent', NV_oOS_Docs_Hub_Events::classify( '', 'node/20' ) );
		$this->assertSame( 'agent', NV_oOS_Docs_Hub_Events::classify( '', 'Claude-Code/1.0.3' ) );
		$this->assertSame( 'human', NV_oOS_Docs_Hub_Events::classify( 'text/html', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36' ) );
		$this->assertSame( 'unknown', NV_oOS_Docs_Hub_Events::classify( '', '' ) );
		$this->assertSame( 'unknown', NV_oOS_Docs_Hub_Events::classify( '', 'SomeRandomTool/2.0' ) );

		add_filter(
			'nvoos_docs_hub_agent_user_agents',
			static function ( $patterns ) {
				$patterns['crawler'][] = '/mycustombot/i';
				return $patterns;
			}
		);
		$this->assertSame( 'crawler', NV_oOS_Docs_Hub_Events::classify( '', 'MyCustomBot/1.0' ) );
	}

	/**
	 * Test that current source class uses request context.
	 */
	public function test_current_source_class_uses_request_context() {
		$_SERVER['REQUEST_URI']     = '/docs/guide.md';
		$_SERVER['HTTP_ACCEPT']     = 'text/html';
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0';
		$this->assertSame( 'agent', NV_oOS_Docs_Hub_Events::current_source_class() );

		$_SERVER['REQUEST_URI']     = '/wp-json/nvoos-docs/v1/pages/guide';
		$_SERVER['HTTP_ACCEPT']     = 'text/html';
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Safari/605.1.15';
		$this->assertSame( 'human', NV_oOS_Docs_Hub_Events::current_source_class() );

		$_SERVER['REQUEST_URI'] = '/wp-json/nvoos-docs/v1/llms.txt';
		$this->assertSame( 'agent', NV_oOS_Docs_Hub_Events::current_source_class() );
	}

	/**
	 * Test that record is gated when analytics disabled.
	 */
	public function test_record_is_gated_when_analytics_disabled() {
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'analytics_enabled' => false ) )
		);

		$id = NV_oOS_Docs_Hub_Events::record(
			'page_view',
			array(
				'slug'         => 'home',
				'source_class' => 'human',
			)
		);
		$this->assertFalse( $id );
		$this->assertSame( 0, $this->events_count() );
		$this->assertSame( 0, $this->daily( 'page_view_human' ) );
	}

	/**
	 * Test that record page view inserts event and bumps daily.
	 */
	public function test_record_page_view_inserts_event_and_bumps_daily() {
		$id = NV_oOS_Docs_Hub_Events::record(
			'page_view',
			array(
				'slug'         => 'home',
				'source_class' => 'human',
			)
		);
		$this->assertIsInt( $id );
		$this->assertGreaterThan( 0, $id );

		global $wpdb;
		$table = NV_oOS_Docs_Hub_Events_Installer::events_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		$this->assertSame( 'page_view', $row['type'] );
		$this->assertSame( 'human', $row['source_class'] );
		$this->assertSame( 'home', $row['slug'] );
		$this->assertSame( '', $row['query'] );
		$this->assertNull( $row['meta'] );

		$this->assertSame( 1, $this->daily( 'page_view_human' ) );
		$this->assertSame( 1, $this->daily( 'view', 'home' ) );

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
		NV_oOS_Docs_Hub_Events::record(
			'page_read',
			array(
				'slug'         => 'guide',
				'source_class' => 'agent',
				'meta'         => array( 'surface' => 'markdown' ),
			)
		);

		$this->assertSame( 1, $this->daily( 'page_view_human' ) );
		$this->assertSame( 2, $this->daily( 'page_view_agent' ) );
		$this->assertSame( 1, $this->daily( 'page_view_crawler' ) );
		$this->assertSame( 2, $this->daily( 'view', 'home' ) );
		$this->assertSame( 2, $this->daily( 'view', 'guide' ) );
	}

	/**
	 * Test that record feedback bumps metrics and is dnt exempt.
	 */
	public function test_record_feedback_bumps_metrics_and_is_dnt_exempt() {
		$up = NV_oOS_Docs_Hub_Events::record(
			'feedback',
			array(
				'slug'         => 'home',
				'rating'       => 1,
				'source_class' => 'human',
				'meta'         => array( 'kind' => 'page' ),
			)
		);
		$this->assertIsInt( $up );
		NV_oOS_Docs_Hub_Events::record(
			'feedback',
			array(
				'slug'         => 'home',
				'rating'       => -1,
				'source_class' => 'human',
			)
		);

		$this->assertSame( 1, $this->daily( 'feedback_up' ) );
		$this->assertSame( 1, $this->daily( 'feedback_down' ) );

		$_SERVER['HTTP_SEC_GPC'] = '1';
		$this->assertTrue( NV_oOS_Docs_Hub_Events::dnt_request() );
		$this->assertFalse(
			NV_oOS_Docs_Hub_Events::record(
				'page_view',
				array(
					'slug'         => 'home',
					'source_class' => 'human',
				)
			)
		);
		// Feedback is still stored when DNT is set (explicit user submission).
		$fb = NV_oOS_Docs_Hub_Events::record(
			'feedback',
			array(
				'slug'         => 'home',
				'rating'       => 1,
				'source_class' => 'human',
			)
		);
		$this->assertIsInt( $fb );

		add_filter( 'nvoos_docs_hub_respect_dnt', '__return_false' );
		$this->assertFalse( NV_oOS_Docs_Hub_Events::dnt_request() );
	}

	/**
	 * Test that record search and click metrics.
	 */
	public function test_record_search_and_click_metrics() {
		NV_oOS_Docs_Hub_Events::record(
			'search',
			array(
				'query'        => 'install',
				'result_slug'  => 'guide',
				'source_class' => 'human',
				'meta'         => array( 'result_count' => 2 ),
			)
		);
		NV_oOS_Docs_Hub_Events::record(
			'search',
			array(
				'query'        => 'nothing here',
				'source_class' => 'human',
				'meta'         => array( 'result_count' => 0 ),
			)
		);
		NV_oOS_Docs_Hub_Events::record(
			'search_click',
			array(
				'query'        => 'install',
				'result_slug'  => 'guide',
				'source_class' => 'human',
			)
		);

		$this->assertSame( 2, $this->daily( 'search' ) );
		$this->assertSame( 1, $this->daily( 'zero_result' ) );
		$this->assertSame( 1, $this->daily( 'search_click' ) );

		$by_service = NV_oOS_Docs_Hub_Events::record_search( 'install', array( array( 'slug' => 'guide' ) ), 'human', 'search' );
		$this->assertIsInt( $by_service );
		$this->assertSame( 3, $this->daily( 'search' ) );

		$this->assertFalse( NV_oOS_Docs_Hub_Events::record_search( '   ', array(), 'human', 'search' ) );

		// Zero-result inferred when no meta count and no result slug.
		NV_oOS_Docs_Hub_Events::record_search( 'missing', array(), 'human', 'search' );
		$this->assertSame( 2, $this->daily( 'zero_result' ) );

		global $wpdb;
		$table = NV_oOS_Docs_Hub_Events_Installer::events_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $by_service ), ARRAY_A );
		$this->assertSame( 'install', $row['query'] );
		$this->assertSame( 'guide', $row['result_slug'] );
		$this->assertSame(
			array(
				'result_count' => 1,
				'surface'      => 'search',
			),
			json_decode( $row['meta'], true )
		);
	}

	/**
	 * Test that ingest events validates and sanitizes batch.
	 */
	public function test_ingest_events_validates_and_sanitizes_batch() {
		$events = array(
			array(
				'type' => 'page_view',
				'slug' => 'home',
			),
			array(
				'type' => 'page_view',
				'slug' => 'missing',
			),
			array(
				'type' => 'page_view',
				'slug' => 'draft',
			),
			array(
				'type' => 'page_view',
				'slug' => 'internal',
			),
			array(
				'type'  => 'search',
				'query' => 'hello',
				'meta'  => array(
					'surface'  => 'search',
					'ip'       => '1.2.3.4',
					'email'    => 'a@b.c',
					'position' => '2',
					'bogus'    => 'x',
				),
			),
			array(
				'type'        => 'search_click',
				'query'       => 'hello',
				'result_slug' => 'guide',
			),
			array(
				'type'        => 'search_click',
				'query'       => 'hello',
				'result_slug' => 'missing',
			),
			array(
				'type'        => 'search_click',
				'query'       => 'hello',
				'result_slug' => 'draft',
			),
			array(
				'type' => 'evil_type',
				'slug' => 'home',
			),
			'not-an-array',
		);

		$result = NV_oOS_Docs_Hub_Events::ingest_events( $events, 'human' );
		$this->assertSame( 3, $result['accepted'] );
		$this->assertSame( 7, $result['skipped'] );
		$this->assertSame( 3, $this->events_count() );

		global $wpdb;
		$table = NV_oOS_Docs_Hub_Events_Installer::events_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$search_row = $wpdb->get_row( "SELECT * FROM {$table} WHERE type = 'search' ORDER BY id ASC LIMIT 1", ARRAY_A );
		$this->assertSame( 'human', $search_row['source_class'] );
		$meta = json_decode( $search_row['meta'], true );
		$this->assertSame(
			array(
				'position' => 2,
				'surface'  => 'search',
			),
			$meta
		);
		$this->assertArrayNotHasKey( 'ip', $meta );
		$this->assertArrayNotHasKey( 'email', $meta );

		// Long query is truncated to 200 characters.
		$long = NV_oOS_Docs_Hub_Events::ingest_events(
			array(
				array(
					'type'  => 'search',
					'query' => str_repeat( 'q', 300 ),
				),
			),
			'human'
		);
		$this->assertSame( 1, $long['accepted'] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$stored = $wpdb->get_var( "SELECT `query` FROM {$table} WHERE type = 'search' ORDER BY id DESC LIMIT 1" );
		$this->assertSame( 200, strlen( $stored ) );

		// Analytics disabled → no-op.
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'analytics_enabled' => false ) )
		);
		$off = NV_oOS_Docs_Hub_Events::ingest_events(
			array(
				array(
					'type' => 'page_view',
					'slug' => 'home',
				),
			),
			'human'
		);
		$this->assertSame(
			array(
				'accepted' => 0,
				'skipped'  => 0,
			),
			$off
		);
	}

	/**
	 * Test that sanitize meta and clean text.
	 */
	public function test_sanitize_meta_and_clean_text() {
		$meta = NV_oOS_Docs_Hub_Events::sanitize_meta(
			array(
				'position'     => '3',
				'result_count' => 'abc',
				'tokens'       => 42,
				'surface'      => 'MCP!',
				'refusal'      => 1,
				'ip'           => '1.2.3.4',
				'user_agent'   => 'curl/8',
			)
		);
		$this->assertSame(
			array(
				'position' => 3,
				'tokens'   => 42,
				'surface'  => 'mcp',
				'refusal'  => true,
			),
			$meta
		);
		$this->assertSame( 'hello world', NV_oOS_Docs_Hub_Events::clean_text( "hello\x00\nworld", 50 ) );
		$this->assertSame( 5, strlen( NV_oOS_Docs_Hub_Events::clean_text( 'abcdefgh', 5 ) ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_Events::clean_text( array( 'x' ) ) );
	}

	/**
	 * Test that retention days is clamped and filterable.
	 */
	public function test_retention_days_is_clamped_and_filterable() {
		$this->assertSame( 90, NV_oOS_Docs_Hub_Events::retention_days() );
		add_filter(
			'nvoos_docs_hub_analytics_retention_days',
			static function () {
				return 5000;
			}
		);
		$this->assertSame( 365, NV_oOS_Docs_Hub_Events::retention_days() );
	}

	/**
	 * Test that prune removes rows older than retention.
	 */
	public function test_prune_removes_rows_older_than_retention() {
		global $wpdb;
		$events_table = NV_oOS_Docs_Hub_Events_Installer::events_table();
		$daily_table  = NV_oOS_Docs_Hub_Events_Installer::daily_table();

		$old_id = NV_oOS_Docs_Hub_Events::record(
			'page_view',
			array(
				'slug'         => 'home',
				'source_class' => 'human',
			)
		);
		$this->assertIsInt( $old_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $events_table, array( 'day' => '2000-01-01' ), array( 'id' => $old_id ) );
		NV_oOS_Docs_Hub_Events::bump_daily( 'page_view_human', '', 4, '2000-01-01' );

		// One recent row stays.
		$keep_id = NV_oOS_Docs_Hub_Events::record(
			'page_view',
			array(
				'slug'         => 'home',
				'source_class' => 'human',
			)
		);

		$result = NV_oOS_Docs_Hub_Events::prune();
		$this->assertGreaterThanOrEqual( 1, $result['events'] );
		$this->assertGreaterThanOrEqual( 1, $result['daily'] );

		$this->assertSame( 0, $this->events_count( 'day = %s', array( '2000-01-01' ) ) );
		$this->assertSame( 1, $this->events_count( 'id = %d', array( $keep_id ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$old_daily = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$daily_table} WHERE day = %s", '2000-01-01' ) );
		$this->assertSame( 0, $old_daily );
	}
}
