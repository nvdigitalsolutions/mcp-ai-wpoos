<?php
/**
 * Tests for the Docs MCP tools (search, read_page, list_pages, submit_feedback).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.7.0
 */

/**
 * Tests for the Docs MCP tools (search, read_page, list_pages, submit_feedback).
 */
class Test_Docs_Hub_MCP_Tools extends WP_UnitTestCase {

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
			'includes/class-nvoos-docs-hub-rate-limiter.php',
			'includes/rest/class-nvoos-docs-hub-rest.php',
			'includes/mcp/class-nvoos-docs-hub-mcp-tools.php',
		) as $file ) {
			require_once $base . $file;
		}

		wp_set_current_user( 0 );
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'site_title' => 'Acme Docs' ) )
		);
		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();

		// DDL is not transactional; create the table once with the harness rewrite suspended.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		NV_oOS_Docs_Hub_Feedback::install();
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );

		$this->seed();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		global $wpdb;
		remove_all_filters( 'nvoos_docs_hub_rate_limits' );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		$table = NV_oOS_Docs_Hub_Feedback::table_name();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM {$table}" );
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();
		wp_set_current_user( 0 );
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		parent::tearDown();
	}

	/**
	 * Seed.
	 */
	private function seed() {
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->clear();

		$pages = array(
			'home'     => array(
				'title'        => 'Home',
				'description'  => 'Landing page',
				'content'      => "---\ntitle: Home\n---\n# Home\n\nBody for home.\n",
				'verification' => array(
					'status'     => 'verified',
					'expiresAt'  => '',
					'expires_at' => null,
					'owner'      => 'docs',
				),
			),
			'guide'    => array(
				'title'       => 'Guide',
				'description' => 'How to install',
				'content'     => "---\ntitle: Guide\n---\n# Guide\n\nIntro.\n\n## Install\n\nRun the installer.\n\n### Details\n\nMore detail.\n\n## Usage\n\nUse the tool.\n",
			),
			'long'     => array(
				'title'       => 'Long',
				'description' => 'Long page',
				'content'     => "# Long\n\n" . str_repeat( 'word ', 120 ),
			),
			'internal' => array(
				'title'       => 'Internal',
				'description' => 'Staff only',
				'content'     => "# Internal\n\nSecret internal notes.\n",
				'audience'    => array( 'editors' ),
			),
			'draft'    => array(
				'title'       => 'Draft',
				'description' => 'Work in progress',
				'content'     => "# Draft\n\nDraft notes.\n",
				'status'      => 'draft',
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
					'description'   => '',
					'source'        => 'uploads',
					'plugin_name'   => 'NV oOS',
					'status'        => 'published',
					'hidden'        => false,
					'noindex'       => false,
					'searchable'    => true,
					'audience'      => array(),
					'owner'         => 'docs',
					'tags'          => array(),
					'keywords'      => array(),
					'type'          => 'reference',
					'boost'         => 1.0,
					'last_modified' => 1700000000,
					'verification'  => array(
						'status'     => 'not_verified',
						'expiresAt'  => '',
						'expires_at' => null,
						'owner'      => '',
					),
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
				'version'       => '0.7.0',
				'built_at'      => time(),
				'cache_version' => 'tools-test-1',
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

		$cache->set_search_index(
			array(
				array(
					'slug'        => 'home',
					'title'       => 'Home',
					'excerpt'     => 'Body for home landing',
					'plugin_name' => 'NV oOS',
					'source'      => 'uploads',
					'tags'        => array( 'start' ),
				),
				array(
					'slug'        => 'guide',
					'title'       => 'Guide',
					'excerpt'     => 'Install instructions',
					'plugin_name' => 'NV oOS',
					'source'      => 'uploads',
					'tags'        => array( 'howto' ),
				),
				array(
					'slug'        => 'internal',
					'title'       => 'Internal',
					'excerpt'     => 'Secret internal notes',
					'plugin_name' => 'NV oOS',
					'source'      => 'uploads',
					'tags'        => array(),
				),
				array(
					'slug'        => 'draft',
					'title'       => 'Draft',
					'excerpt'     => 'Draft notes',
					'plugin_name' => 'NV oOS',
					'source'      => 'uploads',
					'tags'        => array(),
				),
			)
		);
	}

	/**
	 * Admin.
	 */
	private function admin() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		return $admin;
	}

	/**
	 * Test that unknown tool returns error.
	 */
	public function test_unknown_tool_returns_error() {
		$res = NV_oOS_Docs_Hub_MCP_Tools::call( 'bogus', array() );
		$this->assertWPError( $res );
		$this->assertSame( 'unknown_tool', $res->get_error_code() );
	}

	/**
	 * Test that search respects visibility and filters.
	 */
	public function test_search_respects_visibility_and_filters() {
		$guest = NV_oOS_Docs_Hub_MCP_Tools::call( 'search', array( 'query' => 'Body' ) );
		$this->assertIsArray( $guest );
		$this->assertSame( 1, $guest['structuredContent']['total'] );
		$this->assertSame( 'home', $guest['structuredContent']['results'][0]['slug'] );

		$hidden = NV_oOS_Docs_Hub_MCP_Tools::call( 'search', array( 'query' => 'notes' ) );
		$this->assertSame( 0, $hidden['structuredContent']['total'] );

		$this->admin();
		$admin = NV_oOS_Docs_Hub_MCP_Tools::call( 'search', array( 'query' => 'notes' ) );
		$this->assertSame( 2, $admin['structuredContent']['total'] );

		wp_set_current_user( 0 );
		$tagged = NV_oOS_Docs_Hub_MCP_Tools::call(
			'search',
			array(
				'query' => 'Install',
				'tag'   => 'howto',
			)
		);
		$this->assertSame( 1, $tagged['structuredContent']['total'] );
		$none = NV_oOS_Docs_Hub_MCP_Tools::call(
			'search',
			array(
				'query'  => 'Install',
				'source' => 'nope',
			)
		);
		$this->assertSame( 0, $none['structuredContent']['total'] );

		$invalid = NV_oOS_Docs_Hub_MCP_Tools::call( 'search', array( 'query' => '' ) );
		$this->assertWPError( $invalid );
		$this->assertSame( 'invalid_params', $invalid->get_error_code() );
	}

	/**
	 * Test that search without index returns empty result.
	 */
	public function test_search_without_index_returns_empty_result() {
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		$res = NV_oOS_Docs_Hub_MCP_Tools::call( 'search', array( 'query' => 'anything' ) );
		$this->assertIsArray( $res );
		$this->assertSame( 0, $res['structuredContent']['total'] );
	}

	/**
	 * Test that read page by slug and path strips frontmatter.
	 */
	public function test_read_page_by_slug_and_path_strips_frontmatter() {
		$by_slug = NV_oOS_Docs_Hub_MCP_Tools::call( 'read_page', array( 'slug' => 'home' ) );
		$this->assertIsArray( $by_slug );
		$text = $by_slug['content'][0]['text'];
		$this->assertStringContainsString( '# Home', $text );
		$this->assertStringContainsString( 'Body for home.', $text );
		$this->assertStringNotContainsString( 'title: Home', $text );
		$this->assertSame( 'home', $by_slug['structuredContent']['slug'] );
		$this->assertSame( 'verified', $by_slug['structuredContent']['metadata']['verification'] );
		$this->assertSame( NV_oOS_Docs_Hub_Llms::page_md_url( 'home' ), $by_slug['structuredContent']['md_url'] );
		$this->assertFalse( $by_slug['structuredContent']['truncated'] );

		$by_path = NV_oOS_Docs_Hub_MCP_Tools::call( 'read_page', array( 'path' => '/docs/home.md' ) );
		$this->assertSame( 'home', $by_path['structuredContent']['slug'] );
	}

	/**
	 * Test that read page extracts section and truncates.
	 */
	public function test_read_page_extracts_section_and_truncates() {
		$section = NV_oOS_Docs_Hub_MCP_Tools::call(
			'read_page',
			array(
				'slug'    => 'guide',
				'section' => 'install',
			)
		);
		$this->assertIsArray( $section );
		$text = $section['content'][0]['text'];
		$this->assertStringContainsString( '## Install', $text );
		$this->assertStringContainsString( 'Run the installer.', $text );
		$this->assertStringContainsString( '### Details', $text );
		$this->assertStringNotContainsString( '## Usage', $text );

		$missing_section = NV_oOS_Docs_Hub_MCP_Tools::call(
			'read_page',
			array(
				'slug'    => 'guide',
				'section' => 'nope',
			)
		);
		$this->assertWPError( $missing_section );
		$this->assertSame( 'invalid_params', $missing_section->get_error_code() );

		$truncated = NV_oOS_Docs_Hub_MCP_Tools::call(
			'read_page',
			array(
				'slug'      => 'long',
				'max_chars' => 100,
			)
		);
		$this->assertTrue( $truncated['structuredContent']['truncated'] );
		$this->assertSame( 100, strlen( $truncated['content'][0]['text'] ) );
	}

	/**
	 * Test that read page visibility errors.
	 */
	public function test_read_page_visibility_errors() {
		$this->assertWPError( NV_oOS_Docs_Hub_MCP_Tools::call( 'read_page', array( 'slug' => 'internal' ) ) );
		$this->assertSame( 'not_found', NV_oOS_Docs_Hub_MCP_Tools::call( 'read_page', array( 'slug' => 'internal' ) )->get_error_code() );
		$this->assertSame( 'not_found', NV_oOS_Docs_Hub_MCP_Tools::call( 'read_page', array( 'slug' => 'missing' ) )->get_error_code() );

		$empty = NV_oOS_Docs_Hub_MCP_Tools::call( 'read_page', array() );
		$this->assertSame( 'invalid_params', $empty->get_error_code() );

		$this->admin();
		$ok = NV_oOS_Docs_Hub_MCP_Tools::call( 'read_page', array( 'slug' => 'draft' ) );
		$this->assertIsArray( $ok );
		$this->assertSame( 'draft', $ok['structuredContent']['slug'] );
	}

	/**
	 * Test that list pages filters prefix source and visibility.
	 */
	public function test_list_pages_filters_prefix_source_and_visibility() {
		$guest = NV_oOS_Docs_Hub_MCP_Tools::call( 'list_pages', array() );
		$this->assertSame( 3, $guest['structuredContent']['total'] );
		$slugs = array_map(
			static function ( $page ) {
				return $page['slug'];
			},
			$guest['structuredContent']['pages']
		);
		$this->assertContains( 'home', $slugs );
		$this->assertNotContains( 'internal', $slugs );
		$this->assertNotContains( 'draft', $slugs );

		$prefixed = NV_oOS_Docs_Hub_MCP_Tools::call( 'list_pages', array( 'prefix' => 'gu' ) );
		$this->assertSame( 1, $prefixed['structuredContent']['total'] );
		$this->assertSame( 'guide', $prefixed['structuredContent']['pages'][0]['slug'] );

		$none = NV_oOS_Docs_Hub_MCP_Tools::call( 'list_pages', array( 'source' => 'nope' ) );
		$this->assertSame( 0, $none['structuredContent']['total'] );

		$this->admin();
		$admin = NV_oOS_Docs_Hub_MCP_Tools::call( 'list_pages', array() );
		$this->assertSame( 5, $admin['structuredContent']['total'] );
	}

	/**
	 * Test that submit feedback records row and validates.
	 */
	public function test_submit_feedback_records_row_and_validates() {
		global $wpdb;

		$short = NV_oOS_Docs_Hub_MCP_Tools::call(
			'submit_feedback',
			array(
				'slug'    => 'home',
				'message' => 'short',
			)
		);
		$this->assertWPError( $short );
		$this->assertSame( 'invalid_params', $short->get_error_code() );

		$missing = NV_oOS_Docs_Hub_MCP_Tools::call(
			'submit_feedback',
			array(
				'slug'    => 'missing',
				'message' => 'This page is missing a lot of detail.',
			)
		);
		$this->assertWPError( $missing );
		$this->assertSame( 'not_found', $missing->get_error_code() );

		$hidden = NV_oOS_Docs_Hub_MCP_Tools::call(
			'submit_feedback',
			array(
				'slug'    => 'internal',
				'message' => 'This internal page needs an update.',
			)
		);
		$this->assertWPError( $hidden );
		$this->assertSame( 'not_found', $hidden->get_error_code() );

		$ok = NV_oOS_Docs_Hub_MCP_Tools::call(
			'submit_feedback',
			array(
				'slug'    => 'home',
				'kind'    => 'suggestion',
				'message' => 'This page needs a clearer example.',
			)
		);
		$this->assertIsArray( $ok );
		$this->assertTrue( $ok['structuredContent']['recorded'] );

		$table = NV_oOS_Docs_Hub_Feedback::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $ok['structuredContent']['id'] ), ARRAY_A );
		$this->assertIsArray( $row );
		$this->assertSame( 'home', $row['slug'] );
		$this->assertSame( 'agent', $row['kind'] );
		$this->assertSame( 'agent', $row['source_class'] );
		$this->assertSame( 'This page needs a clearer example.', $row['comment'] );
		$this->assertSame( array( 'requested_kind' => 'suggestion' ), json_decode( $row['meta'], true ) );
	}

	/**
	 * Test that submit feedback rate limit.
	 */
	public function test_submit_feedback_rate_limit() {
		$filter = static function ( $limits ) {
			$limits['feedback'] = array(
				'ip'     => 1,
				'site'   => 100,
				'window' => 60,
			);
			return $limits;
		};
		add_filter( 'nvoos_docs_hub_rate_limits', $filter );
		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();

		$args  = array(
			'slug'    => 'home',
			'message' => 'This page needs a clearer example.',
		);
		$first = NV_oOS_Docs_Hub_MCP_Tools::call( 'submit_feedback', $args );
		$this->assertIsArray( $first );

		$second = NV_oOS_Docs_Hub_MCP_Tools::call( 'submit_feedback', $args );
		$this->assertWPError( $second );
		$this->assertSame( 'rate_limited', $second->get_error_code() );
	}

	/**
	 * Test that extract section matches github style anchors.
	 */
	public function test_extract_section_matches_github_style_anchors() {
		$content = "# A\n\n## Use `wp` CLI\n\nRun wp.\n\n## Next\n\nNope.\n";
		$section = NV_oOS_Docs_Hub_MCP_Tools::extract_section( $content, 'use-wp-cli' );
		$this->assertIsString( $section );
		$this->assertStringContainsString( 'Run wp.', $section );
		$this->assertStringNotContainsString( 'Nope.', $section );

		$this->assertNull( NV_oOS_Docs_Hub_MCP_Tools::extract_section( $content, 'missing' ) );
		$this->assertNull( NV_oOS_Docs_Hub_MCP_Tools::extract_section( $content, '' ) );
	}
}
