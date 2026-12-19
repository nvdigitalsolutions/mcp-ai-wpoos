<?php
/**
 * Tests for Phase 2 REST endpoints: events ingestion, public feedback,
 * admin feedback list/dismiss, CSV export and search logging.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.8.0
 */

/**
 * Tests for Phase 2 REST endpoints: events ingestion, public feedback, admin feedback list/dismiss, CSV export and search logging.
 */
class Test_Docs_Hub_Feedback_REST extends WP_UnitTestCase {

	/**
	 * REST server instance.
	 *
	 * @var WP_REST_Server
	 */
	protected $server;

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
			'includes/class-nvoos-docs-hub-rate-limiter.php',
			'includes/rest/class-nvoos-docs-hub-rest.php',
		) as $file ) {
			require_once $base . $file;
		}

		wp_set_current_user( 0 );
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'route_base'             => 'docs',
					'public_access'          => true,
					'analytics_enabled'      => false,
					'feedback_enabled'       => true,
					'feedback_types'         => array( 'page', 'section', 'code' ),
					'feedback_collect_email' => false,
				)
			)
		);

		$this->suspend_query_rewrite();
		NV_oOS_Docs_Hub_Events_Installer::install();
		$this->clean_tables();
		$this->resume_query_rewrite();

		$this->seed();
		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init', $wp_rest_server );
		NV_oOS_Docs_Hub_REST::register_routes();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		remove_all_filters( 'nvoos_docs_hub_rate_limits' );
		remove_all_filters( 'nvoos_docs_hub_feedback_kinds' );
		unset( $_SERVER['HTTP_SEC_GPC'], $_SERVER['HTTP_DNT'] );
		$this->suspend_query_rewrite();
		$this->clean_tables();
		$this->resume_query_rewrite();
		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();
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
				'cache_version' => 'fr-test-1',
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
	 * Post json.
	 *
	 * @param mixed $path Parameter.
	 * @param mixed $body Parameter.
	 * @param mixed $headers Parameter.
	 */
	private function post_json( $path, $body, $headers = array() ) {
		$request = new WP_REST_Request( 'POST', '/nvoos-docs/v1' . $path );
		$request->set_header( 'content-type', 'application/json' );
		foreach ( $headers as $name => $value ) {
			$request->set_header( $name, $value );
		}
		$request->set_body( wp_json_encode( $body ) );
		return $this->server->dispatch( $request );
	}

	/**
	 * Submit feedback.
	 *
	 * @param mixed $body Parameter.
	 * @param mixed $headers Parameter.
	 */
	private function submit_feedback( $body, $headers = array() ) {
		return $this->post_json( '/feedback', $body, $headers );
	}

	/**
	 * Error code.
	 *
	 * @param mixed $response Parameter.
	 */
	private function error_code( $response ) {
		$data = $response->get_data();
		return is_array( $data ) && isset( $data['code'] ) ? $data['code'] : '';
	}

	/**
	 * Feedback count.
	 */
	private function feedback_count() {
		global $wpdb;
		$table = NV_oOS_Docs_Hub_Feedback::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * Test that post feedback disabled returns 403.
	 */
	public function test_post_feedback_disabled_returns_403() {
		$this->update_settings( array( 'feedback_enabled' => false ) );

		$response = $this->submit_feedback(
			array(
				'slug'   => 'home',
				'rating' => 'up',
			)
		);
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'feedback_disabled', $this->error_code( $response ) );
		$this->assertSame( 0, $this->feedback_count() );
	}

	/**
	 * Test that post feedback validation errors.
	 */
	public function test_post_feedback_validation_errors() {
		$response = $this->submit_feedback(
			array(
				'slug'   => 'Home Page!',
				'rating' => 'up',
			)
		);
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'invalid_slug', $this->error_code( $response ) );

		$response = $this->submit_feedback(
			array(
				'slug'   => 'missing',
				'rating' => 'up',
			)
		);
		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'not_found', $this->error_code( $response ) );

		// Guest cannot read a draft or audience-restricted page.
		$response = $this->submit_feedback(
			array(
				'slug'   => 'draft',
				'rating' => 'up',
			)
		);
		$this->assertSame( 404, $response->get_status() );
		$response = $this->submit_feedback(
			array(
				'slug'   => 'internal',
				'rating' => 'up',
			)
		);
		$this->assertSame( 404, $response->get_status() );

		$response = $this->submit_feedback(
			array(
				'slug'   => 'home',
				'kind'   => 'agent',
				'rating' => 'up',
			)
		);
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'invalid_kind', $this->error_code( $response ) );

		$response = $this->submit_feedback(
			array(
				'slug'   => 'home',
				'rating' => 'sideways',
			)
		);
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'invalid_rating', $this->error_code( $response ) );

		$response = $this->submit_feedback( array( 'slug' => 'home' ) );
		$this->assertSame( 400, $response->get_status() );

		// Section/code kinds require the corresponding feedback_types setting.
		$this->update_settings( array( 'feedback_types' => array( 'page' ) ) );
		$response = $this->submit_feedback(
			array(
				'slug'           => 'home',
				'kind'           => 'section',
				'rating'         => 'up',
				'section_anchor' => 'install',
			)
		);
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'invalid_kind', $this->error_code( $response ) );
	}

	/**
	 * Test that post feedback success and fields.
	 */
	public function test_post_feedback_success_and_fields() {
		$response = $this->submit_feedback(
			array(
				'slug'           => '/docs/home.md',
				'kind'           => 'section',
				'rating'         => 'up',
				'comment'        => 'Clear instructions',
				'section_anchor' => 'Install Steps',
				'code_hash'      => 'abc123def456',
				'page_url'       => 'https://example.org/docs/home',
				'reason'         => 'outdated',
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertTrue( $data['recorded'] );
		$this->assertGreaterThan( 0, $data['id'] );

		$row = NV_oOS_Docs_Hub_Feedback::get( $data['id'] );
		$this->assertSame( 'home', $row['slug'] );
		$this->assertSame( 'section', $row['kind'] );
		$this->assertSame( '1', (string) $row['rating'] );
		$this->assertSame( 'Clear instructions', $row['comment'] );
		$this->assertSame( 'install-steps', $row['section_anchor'] );
		$this->assertSame( 'abc123def456', $row['code_hash'] );
		$this->assertSame( 'https://example.org/docs/home', $row['page_url'] );
		$this->assertContains( $row['source_class'], array( 'human', 'agent', 'crawler', 'unknown' ) );
		$meta = json_decode( $row['meta'], true );
		$this->assertSame( 'outdated', $meta['reason'] );

		// Comment-only feedback (no rating) is allowed for page kind.
		$comment_only = $this->submit_feedback(
			array(
				'slug'    => 'guide',
				'comment' => 'Could use an example.',
			)
		);
		$this->assertSame( 200, $comment_only->get_status() );
	}

	/**
	 * Test that post feedback honeypot and rate limit.
	 */
	public function test_post_feedback_honeypot_and_rate_limit() {
		$before = $this->feedback_count();
		$hp     = $this->submit_feedback(
			array(
				'slug'          => 'home',
				'rating'        => 'up',
				'nvoos_docs_hp' => 'spam',
			)
		);
		$this->assertSame( 200, $hp->get_status() );
		$this->assertSame(
			array(
				'recorded' => true,
				'id'       => 0,
			),
			$hp->get_data()
		);
		$this->assertSame( $before, $this->feedback_count() );

		add_filter(
			'nvoos_docs_hub_rate_limits',
			static function ( $limits ) {
				$limits['feedback']['ip'] = 1;
				return $limits;
			}
		);
		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();

		$first = $this->submit_feedback(
			array(
				'slug'   => 'home',
				'rating' => 'up',
			)
		);
		$this->assertSame( 200, $first->get_status() );
		$second = $this->submit_feedback(
			array(
				'slug'   => 'home',
				'rating' => 'up',
			)
		);
		$this->assertSame( 429, $second->get_status() );
		$headers = $second->get_headers();
		$this->assertArrayHasKey( 'Retry-After', $headers );
		$this->assertGreaterThanOrEqual( 1, (int) $headers['Retry-After'] );
	}

	/**
	 * Test that post feedback email only when enabled.
	 */
	public function test_post_feedback_email_only_when_enabled() {
		$response = $this->submit_feedback(
			array(
				'slug'   => 'home',
				'rating' => 'down',
				'email'  => 'alice@example.com',
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$row = NV_oOS_Docs_Hub_Feedback::get( $response->get_data()['id'] );
		$this->assertNull( $row['contact_email'] );

		$this->update_settings( array( 'feedback_collect_email' => true ) );

		$invalid = $this->submit_feedback(
			array(
				'slug'   => 'home',
				'rating' => 'down',
				'email'  => 'not-an-email',
			)
		);
		$this->assertSame( 400, $invalid->get_status() );
		$this->assertSame( 'invalid_email', $this->error_code( $invalid ) );

		$valid = $this->submit_feedback(
			array(
				'slug'   => 'home',
				'rating' => 'down',
				'email'  => 'alice@example.com',
			)
		);
		$this->assertSame( 200, $valid->get_status() );
		$row2 = NV_oOS_Docs_Hub_Feedback::get( $valid->get_data()['id'] );
		$this->assertSame( 'alice@example.com', $row2['contact_email'] );

		// Comment is truncated to 2000 chars.
		$long = $this->submit_feedback(
			array(
				'slug'    => 'home',
				'comment' => str_repeat( 'x', 2500 ),
			)
		);
		$this->assertSame( 200, $long->get_status() );
		$row3 = NV_oOS_Docs_Hub_Feedback::get( $long->get_data()['id'] );
		$this->assertSame( 2000, strlen( $row3['comment'] ) );
	}

	/**
	 * Test that feedback list permissions filters and pagination.
	 */
	public function test_feedback_list_permissions_filters_and_pagination() {
		$up_home    = NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'    => 'home',
				'kind'    => 'page',
				'rating'  => 1,
				'comment' => 'Great',
			)
		);
		$down_guide = NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'           => 'guide',
				'kind'           => 'section',
				'rating'         => -1,
				'comment'        => 'Confusing',
				'section_anchor' => 'install',
			)
		);
		NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'    => 'home',
				'kind'    => 'suggestion',
				'rating'  => 0,
				'comment' => 'Add diagrams',
			)
		);
		NV_oOS_Docs_Hub_Feedback::dismiss( $down_guide );

		wp_set_current_user( 0 );
		$guest = $this->server->dispatch( new WP_REST_Request( 'GET', '/nvoos-docs/v1/feedback' ) );
		$this->assertSame( 403, $guest->get_status() );

		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );
		$denied = $this->server->dispatch( new WP_REST_Request( 'GET', '/nvoos-docs/v1/feedback' ) );
		$this->assertSame( 403, $denied->get_status() );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		$all = $this->server->dispatch( new WP_REST_Request( 'GET', '/nvoos-docs/v1/feedback' ) );
		$this->assertSame( 200, $all->get_status() );
		$data = $all->get_data();
		$this->assertSame( 3, $data['total'] );
		$this->assertSame( 1, $data['pages'] );
		$this->assertCount( 3, $data['items'] );
		$this->assertArrayHasKey( 'dismissed_at', $data['items'][0] );

		$by_kind = new WP_REST_Request( 'GET', '/nvoos-docs/v1/feedback' );
		$by_kind->set_param( 'kind', 'section' );
		$res = $this->server->dispatch( $by_kind );
		$this->assertSame( 1, $res->get_data()['total'] );

		$by_rating = new WP_REST_Request( 'GET', '/nvoos-docs/v1/feedback' );
		$by_rating->set_param( 'rating', 'down' );
		$this->assertSame( 1, $this->server->dispatch( $by_rating )->get_data()['total'] );

		$by_slug = new WP_REST_Request( 'GET', '/nvoos-docs/v1/feedback' );
		$by_slug->set_param( 'slug', 'home' );
		$this->assertSame( 2, $this->server->dispatch( $by_slug )->get_data()['total'] );

		$open = new WP_REST_Request( 'GET', '/nvoos-docs/v1/feedback' );
		$open->set_param( 'dismissed', 'open' );
		$this->assertSame( 2, $this->server->dispatch( $open )->get_data()['total'] );

		$dismissed = new WP_REST_Request( 'GET', '/nvoos-docs/v1/feedback' );
		$dismissed->set_param( 'dismissed', 'dismissed' );
		$this->assertSame( 1, $this->server->dispatch( $dismissed )->get_data()['total'] );

		$paged = new WP_REST_Request( 'GET', '/nvoos-docs/v1/feedback' );
		$paged->set_param( 'per_page', 1 );
		$paged->set_param( 'page', 2 );
		$paged_res = $this->server->dispatch( $paged );
		$this->assertCount( 1, $paged_res->get_data()['items'] );
		$this->assertSame( 3, $paged_res->get_data()['pages'] );

		// Date filter excludes everything outside the range.
		$old = new WP_REST_Request( 'GET', '/nvoos-docs/v1/feedback' );
		$old->set_param( 'since', '2000-01-01' );
		$old->set_param( 'until', '2000-01-02' );
		$this->assertSame( 0, $this->server->dispatch( $old )->get_data()['total'] );
	}

	/**
	 * Test that feedback dismiss and csv export.
	 */
	public function test_feedback_dismiss_and_csv_export() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$id = NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'    => 'home',
				'kind'    => 'page',
				'rating'  => 1,
				'comment' => '=CMD("calc")',
			)
		);

		// Missing nonce → 403.
		$no_nonce = $this->post_json( '/feedback/dismiss', array( 'id' => $id ) );
		$this->assertSame( 403, $no_nonce->get_status() );
		$this->assertSame( 'invalid_nonce', $this->error_code( $no_nonce ) );

		$nonce = wp_create_nonce( 'wp_rest' );
		$ok    = $this->post_json( '/feedback/dismiss', array( 'id' => $id ), array( 'X-WP-Nonce' => $nonce ) );
		$this->assertSame( 200, $ok->get_status() );
		$this->assertSame(
			array(
				'dismissed' => true,
				'id'        => $id,
			),
			$ok->get_data()
		);
		$row = NV_oOS_Docs_Hub_Feedback::get( $id );
		$this->assertNotNull( $row['dismissed_at'] );

		$missing = $this->post_json( '/feedback/dismiss', array( 'id' => 999999 ), array( 'X-WP-Nonce' => $nonce ) );
		$this->assertSame( 404, $missing->get_status() );
		$bad_id = $this->post_json( '/feedback/dismiss', array( 'id' => 0 ), array( 'X-WP-Nonce' => $nonce ) );
		$this->assertSame( 400, $bad_id->get_status() );

		// CSV export requires the nonce (via _wpnonce param or header).
		$no = new WP_REST_Request( 'GET', '/nvoos-docs/v1/insights/export' );
		$no->set_param( 'dataset', 'feedback' );
		$this->assertSame( 403, $this->server->dispatch( $no )->get_status() );

		$export = new WP_REST_Request( 'GET', '/nvoos-docs/v1/insights/export' );
		$export->set_param( 'dataset', 'feedback' );
		$export->set_param( '_wpnonce', $nonce );
		$res = $this->server->dispatch( $export );
		$this->assertSame( 200, $res->get_status() );
		$body = $res->get_data();
		$this->assertIsString( $body );
		$lines = preg_split( '/\r\n|\n/', trim( $body ) );
		$this->assertSame( 'id,slug,kind,rating,comment,section_anchor,code_hash,source_class,page_url,contact_email,status,dismissed_at,created_at,day', $lines[0] );
		$this->assertStringContainsString( "'=CMD(\"\"calc\"\")", $body );
		$headers = $res->get_headers();
		$this->assertStringContainsString( 'text/csv', $headers['Content-Type'] );
		$this->assertStringContainsString( 'docs-hub-feedback-', $headers['Content-Disposition'] );

		$bad = new WP_REST_Request( 'GET', '/nvoos-docs/v1/insights/export' );
		$bad->set_param( 'dataset', 'nope' );
		$bad->set_param( '_wpnonce', $nonce );
		$bad_res = $this->server->dispatch( $bad );
		$this->assertSame( 400, $bad_res->get_status() );
		$this->assertSame( 'invalid_dataset', $this->error_code( $bad_res ) );
	}

	/**
	 * Test that events endpoint gating ingestion and limits.
	 */
	public function test_events_endpoint_gating_ingestion_and_limits() {
		// Analytics disabled → 204 no-op.
		$off = $this->post_json(
			'/events',
			array(
				'events' => array(
					array(
						'type' => 'page_view',
						'slug' => 'home',
					),
				),
			)
		);
		$this->assertSame( 204, $off->get_status() );

		$this->update_settings( array( 'analytics_enabled' => true ) );

		$on = $this->post_json(
			'/events',
			array(
				'events' => array(
					array(
						'type' => 'page_view',
						'slug' => 'home',
					),
					array(
						'type' => 'page_view',
						'slug' => 'missing',
					),
				),
			)
		);
		$this->assertSame( 200, $on->get_status() );
		$this->assertSame(
			array(
				'accepted' => 1,
				'skipped'  => 1,
			),
			$on->get_data()
		);

		// DNT opt-out → 204.
		$_SERVER['HTTP_SEC_GPC'] = '1';
		$dnt                     = $this->post_json(
			'/events',
			array(
				'events' => array(
					array(
						'type' => 'page_view',
						'slug' => 'home',
					),
				),
			)
		);
		$this->assertSame( 204, $dnt->get_status() );
		unset( $_SERVER['HTTP_SEC_GPC'] );

		$invalid = $this->post_json( '/events', array( 'nope' => array() ) );
		$this->assertSame( 400, $invalid->get_status() );
		$this->assertSame( 'invalid_events', $this->error_code( $invalid ) );

		$too_many = $this->post_json(
			'/events',
			array(
				'events' => array_fill(
					0,
					26,
					array(
						'type' => 'page_view',
						'slug' => 'home',
					)
				),
			)
		);
		$this->assertSame( 400, $too_many->get_status() );
		$this->assertSame( 'too_many_events', $this->error_code( $too_many ) );

		$request = new WP_REST_Request( 'POST', '/nvoos-docs/v1/events' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'events' => array(
						array(
							'type' => 'page_view',
							'slug' => 'home',
							'pad'  => str_repeat( 'a', 17000 ),
						),
					),
				)
			)
		);
		$large = $this->server->dispatch( $request );
		$this->assertSame( 413, $large->get_status() );
		$this->assertSame( 'payload_too_large', $this->error_code( $large ) );

		add_filter(
			'nvoos_docs_hub_rate_limits',
			static function ( $limits ) {
				$limits['events']['ip'] = 1;
				return $limits;
			}
		);
		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();
		$first = $this->post_json(
			'/events',
			array(
				'events' => array(
					array(
						'type' => 'page_view',
						'slug' => 'home',
					),
				),
			)
		);
		$this->assertSame( 200, $first->get_status() );
		$limited = $this->post_json(
			'/events',
			array(
				'events' => array(
					array(
						'type' => 'page_view',
						'slug' => 'home',
					),
				),
			)
		);
		$this->assertSame( 429, $limited->get_status() );
		$this->assertArrayHasKey( 'Retry-After', $limited->get_headers() );
	}

	/**
	 * Test that search endpoint logs search event when enabled.
	 */
	public function test_search_endpoint_logs_search_event_when_enabled() {
		$this->update_settings( array( 'analytics_enabled' => true ) );

		$request = new WP_REST_Request( 'GET', '/nvoos-docs/v1/search' );
		$request->set_param( 'q', 'install guide' );
		$response = $this->server->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );

		global $wpdb;
		$table = NV_oOS_Docs_Hub_Events_Installer::events_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( "SELECT * FROM {$table} WHERE type = 'search' ORDER BY id DESC LIMIT 1", ARRAY_A );
		$this->assertIsArray( $row );
		$this->assertSame( 'install guide', $row['query'] );
		$meta = json_decode( $row['meta'], true );
		$this->assertSame( 'rest', $meta['surface'] );
		$this->assertSame( 0, $meta['result_count'] );

		// Disabled → nothing logged.
		$this->update_settings( array( 'analytics_enabled' => false ) );
		$request2 = new WP_REST_Request( 'GET', '/nvoos-docs/v1/search' );
		$request2->set_param( 'q', 'another query' );
		$this->server->dispatch( $request2 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE type = 'search'" );
		$this->assertSame( 1, $count );
	}
}
