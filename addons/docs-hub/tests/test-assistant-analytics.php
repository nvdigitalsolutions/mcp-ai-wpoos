<?php
/**
 * Tests for assistant analytics summary, CSV export, feedback kind `ai` and
 * the Insights Assistant tab (0.11.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.11.0
 */

/**
 * Tests for assistant analytics summary, CSV export, feedback kind `ai` and the Insights Assistant tab (0.11.0).
 */
class Test_Docs_Hub_Assistant_Analytics extends WP_UnitTestCase {

	/**
	 * Set up the test environment.
	 */
	public function setUp(): void {
		parent::setUp();
		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '0.11.0' );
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
			'includes/class-nvoos-docs-hub-frontmatter.php',
			'includes/class-nvoos-docs-hub-visibility.php',
			'includes/class-nvoos-docs-hub-cache.php',
			'includes/class-nvoos-docs-hub-llms.php',
			'includes/class-nvoos-docs-hub-feedback.php',
			'includes/class-nvoos-docs-hub-events-installer.php',
			'includes/class-nvoos-docs-hub-events.php',
			'includes/class-nvoos-docs-hub-analytics.php',
			'includes/class-nvoos-docs-hub-rate-limiter.php',
			'includes/assistant/interface-nvoos-docs-hub-assistant-provider.php',
			'includes/assistant/class-nvoos-docs-hub-assistant-settings.php',
			'includes/assistant/abstract-nvoos-docs-hub-assistant-provider.php',
			'includes/assistant/class-nvoos-docs-hub-assistant.php',
			'includes/rest/class-nvoos-docs-hub-rest.php',
			'includes/admin/class-nvoos-docs-hub-insights.php',
		) as $file ) {
			require_once NVOOS_DOCS_HUB_PATH . $file;
		}

		wp_set_current_user( 0 );
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'analytics_enabled' => true,
					'feedback_enabled'  => true,
				)
			)
		);
		$this->suspend_query_rewrite();
		NV_oOS_Docs_Hub_Events_Installer::install();
		$this->clean_tables();
		$this->resume_query_rewrite();
		NV_oOS_Docs_Hub_Analytics::clear_cache();
		( new NV_oOS_Docs_Hub_Cache() )->clear();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		wp_set_current_user( 0 );
		unset( $_GET['tab'] );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		NV_oOS_Docs_Hub_Analytics::clear_cache();
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		$this->suspend_query_rewrite();
		$this->clean_tables();
		$this->resume_query_rewrite();
		parent::tearDown();
	}

	/**
	 * Suspend query rewrite.
	 */
	private function suspend_query_rewrite() {
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
	}

	/**
	 * Resume query rewrite.
	 */
	private function resume_query_rewrite() {
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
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
	 * Seed cache.
	 */
	private function seed_cache() {
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->set_manifest(
			array(
				'schema'        => 2,
				'cache_version' => 'cv-analytics-1',
				'built_at'      => time(),
				'tree'          => array(),
				'slug_map'      => array(
					'deploy-guide' => array(
						'slug'     => 'deploy-guide',
						'title'    => 'Deploying the Plugin',
						'source'   => 'base',
						'status'   => 'published',
						'audience' => array(),
					),
				),
				'total_pages'   => 1,
				'broken_links'  => array(),
			)
		);
	}

	/**
	 * Test that summary includes assistant metrics.
	 */
	public function test_summary_includes_assistant_metrics() {
		NV_oOS_Docs_Hub_Events::record(
			'ai_answer',
			array(
				'source_class' => 'human',
				'meta'         => array(
					'model'  => 'GPT 4o',
					'tokens' => 15,
					'cited'  => array( 'deploy-guide', 'install-guide' ),
				),
			)
		);
		NV_oOS_Docs_Hub_Events::record(
			'ai_answer',
			array(
				'source_class' => 'human',
				'meta'         => array( 'refusal' => true ),
			)
		);
		NV_oOS_Docs_Hub_Events::record( 'ai_feedback', array( 'rating' => 1 ) );
		NV_oOS_Docs_Hub_Events::record( 'ai_feedback', array( 'rating' => -1 ) );
		NV_oOS_Docs_Hub_Analytics::clear_cache();

		$today     = gmdate( 'Y-m-d' );
		$summary   = NV_oOS_Docs_Hub_Analytics::summary( $today, $today );
		$assistant = $summary['assistant'];

		$this->assertSame( 2, $assistant['answers'] );
		$this->assertSame( 1, $assistant['refusals'] );
		$this->assertSame( 15, $assistant['tokens'] );
		$this->assertSame( 1, $assistant['feedback_up'] );
		$this->assertSame( 1, $assistant['feedback_down'] );
		$this->assertSame( 50.0, $assistant['satisfaction'] );
		$this->assertNotEmpty( $assistant['top_cited'] );
		$cited_slugs = array_column( $assistant['top_cited'], 'slug' );
		$this->assertContains( 'deploy-guide', $cited_slugs );
		$this->assertContains( 'install-guide', $cited_slugs );
	}

	/**
	 * Test that export csv assistant dataset.
	 */
	public function test_export_csv_assistant_dataset() {
		NV_oOS_Docs_Hub_Events::record(
			'ai_answer',
			array(
				'source_class' => 'human',
				'meta'         => array(
					'tokens' => 12,
					'cited'  => array( 'deploy-guide' ),
				),
			)
		);
		NV_oOS_Docs_Hub_Analytics::clear_cache();
		$today = gmdate( 'Y-m-d' );

		$csv   = NV_oOS_Docs_Hub_Analytics::export_csv(
			'assistant',
			array(
				'from' => $today,
				'to'   => $today,
			)
		);
		$lines = array_filter( explode( "\n", trim( $csv ) ) );
		$this->assertSame( 'metric,slug,total', $lines[0] );
		$joined = implode( "\n", $lines );
		$this->assertStringContainsString( 'ai_answer,,1', $joined );
		$this->assertStringContainsString( 'ai_cited,deploy-guide,1', $joined );
		$this->assertStringContainsString( 'ai_tokens,,12', $joined );

		// Events CSV also includes assistant events.
		$events_csv = NV_oOS_Docs_Hub_Analytics::export_csv(
			'events',
			array(
				'from' => $today,
				'to'   => $today,
			)
		);
		$this->assertStringContainsString( 'ai_answer', $events_csv );
	}

	/**
	 * Test that feedback kind ai recorded and exported.
	 */
	public function test_feedback_kind_ai_recorded_and_exported() {
		$this->seed_cache();
		$id = NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'   => 'deploy-guide',
				'kind'   => 'ai',
				'rating' => 1,
			)
		);
		$this->assertIsInt( $id );

		$rows = NV_oOS_Docs_Hub_Feedback::query( array( 'kind' => 'ai' ) );
		$this->assertCount( 1, $rows['items'] );
		$this->assertSame( 'ai', $rows['items'][0]['kind'] );

		$today = gmdate( 'Y-m-d' );
		$csv   = NV_oOS_Docs_Hub_Analytics::export_csv(
			'feedback',
			array(
				'from' => $today,
				'to'   => $today,
			)
		);
		$this->assertStringContainsString( ',ai,', $csv );
	}

	/**
	 * Test that insights assistant tab renders.
	 */
	public function test_insights_assistant_tab_renders() {
		$this->seed_cache();
		NV_oOS_Docs_Hub_Events::record(
			'ai_answer',
			array(
				'source_class' => 'human',
				'meta'         => array(
					'tokens'   => 7,
					'cited'    => array( 'deploy-guide' ),
					'refusal'  => true,
					'question' => 'How do I deploy?',
				),
			)
		);
		NV_oOS_Docs_Hub_Analytics::clear_cache();

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$_GET['tab'] = 'assistant';

		ob_start();
		NV_oOS_Docs_Hub_Insights::render_page();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Top cited pages', $html );
		$this->assertStringContainsString( 'deploy-guide', $html );
		$this->assertStringContainsString( 'Export assistant CSV', $html );
		$this->assertStringContainsString( 'Recent assistant refusals', $html );
		$this->assertStringContainsString( 'How do I deploy?', $html );
	}
}
