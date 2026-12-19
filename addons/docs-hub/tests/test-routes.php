<?php
/**
 * Tests for the agent-ready rewrite routes and rate limiter.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.7.0
 */

/**
 * Tests for the agent-ready rewrite routes and rate limiter.
 */
class Test_Docs_Hub_Routes extends WP_UnitTestCase {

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
			'includes/class-nvoos-docs-hub-markdown.php',
			'includes/class-nvoos-docs-hub-skill.php',
			'includes/class-nvoos-docs-hub-discovery.php',
			'includes/class-nvoos-docs-hub-feedback.php',
			'includes/class-nvoos-docs-hub-rate-limiter.php',
			'includes/mcp/class-nvoos-docs-hub-mcp-tools.php',
			'includes/mcp/class-nvoos-docs-hub-mcp.php',
			'includes/class-nvoos-docs-hub-routes.php',
			'includes/shortcode/class-nvoos-docs-hub-shortcode.php',
		) as $file ) {
			require_once $base . $file;
		}

		wp_set_current_user( 0 );
		$this->set_settings( array( 'site_title' => 'Acme Docs' ) );
		delete_option( NV_oOS_Docs_Hub_Routes::REWRITE_VERSION_OPTION );
		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();
		( new NV_oOS_Docs_Hub_Cache() )->clear();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		remove_all_filters( 'nvoos_docs_hub_rate_limits' );
		remove_all_filters( 'nvoos_docs_hub_rate_limit_ip' );
		remove_all_filters( 'nvoos_docs_hub_reserved_route_bases' );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		delete_option( NV_oOS_Docs_Hub_Routes::REWRITE_VERSION_OPTION );
		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		parent::tearDown();
	}

	/**
	 * Set the settings.
	 *
	 * @param mixed $overrides Parameter.
	 */
	private function set_settings( $overrides ) {
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), $overrides )
		);
	}

	/**
	 * Seed.
	 */
	private function seed() {
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->clear();
		$page = array(
			'slug'          => 'home',
			'title'         => 'Home',
			'content'       => "---\ntitle: Home\n---\n# Home\n\nBody for home.\n",
			'description'   => 'Landing page',
			'source'        => 'uploads',
			'plugin_name'   => 'NV oOS',
			'status'        => 'published',
			'hidden'        => false,
			'noindex'       => false,
			'searchable'    => true,
			'audience'      => array(),
			'last_modified' => 1700000000,
			'verification'  => array(
				'status'     => 'not_verified',
				'expiresAt'  => '',
				'expires_at' => null,
				'owner'      => '',
			),
		);
		$cache->set_page( 'home', $page );
		$cache->set_manifest(
			array(
				'schema'        => 2,
				'version'       => '0.7.0',
				'built_at'      => time(),
				'cache_version' => 'routes-test-1',
				'tree'          => array(
					array(
						'plugin_name' => 'NV oOS',
						'source'      => 'uploads',
						'pages'       => array(
							array(
								'slug'        => 'home',
								'title'       => 'Home',
								'source'      => 'uploads',
								'plugin_name' => 'NV oOS',
								'order'       => 1,
							),
						),
					),
				),
				'slug_map'      => array( 'home' => $page ),
				'total_pages'   => 1,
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
	 * Test that query vars are added.
	 */
	public function test_query_vars_are_added() {
		$vars = NV_oOS_Docs_Hub_Routes::query_vars( array( 'p' ) );
		$this->assertContains( 'nvoos_docs_route', $vars );
		$this->assertContains( 'nvoos_docs_slug', $vars );
		$this->assertContains( 'nvoos_docs_wellknown', $vars );
	}

	/**
	 * Test that resolve all routes.
	 */
	public function test_resolve_all_routes() {
		$this->seed();

		$llms = NV_oOS_Docs_Hub_Routes::resolve( 'llms' );
		$this->assertSame( 200, $llms['status'] );
		$this->assertStringStartsWith( 'text/markdown', $llms['headers']['Content-Type'] );

		$full = NV_oOS_Docs_Hub_Routes::resolve( 'llms-full' );
		$this->assertSame( 200, $full['status'] );
		$this->assertStringContainsString( 'Body for home.', $full['body'] );

		$skill = NV_oOS_Docs_Hub_Routes::resolve( 'skill' );
		$this->assertSame( 200, $skill['status'] );
		$this->assertStringContainsString( '## Capabilities', $skill['body'] );

		$md = NV_oOS_Docs_Hub_Routes::resolve( 'markdown', 'home' );
		$this->assertSame( 200, $md['status'] );
		$this->assertStringContainsString( '# Home', $md['body'] );

		$card = NV_oOS_Docs_Hub_Routes::resolve( 'discovery', 'server-card.json' );
		$this->assertSame( 200, $card['status'] );
		$data = json_decode( $card['body'], true );
		$this->assertSame( 'nvoos-docs-hub', $data['name'] );

		$missing = NV_oOS_Docs_Hub_Routes::resolve( 'does-not-exist' );
		$this->assertSame( 404, $missing['status'] );
	}

	/**
	 * Test that resolve mcp with body.
	 */
	public function test_resolve_mcp_with_body() {
		$this->seed();
		$response = NV_oOS_Docs_Hub_Routes::resolve(
			'mcp',
			'',
			array(
				'body' => wp_json_encode(
					array(
						'jsonrpc' => '2.0',
						'id'      => 1,
						'method'  => 'ping',
					)
				),
			)
		);
		$this->assertSame( 200, $response['status'] );
		$data = json_decode( $response['body'], true );
		$this->assertSame( 1, $data['id'] );
		$this->assertArrayHasKey( 'result', $data );
	}

	/**
	 * Test that has base collision reserved and page.
	 */
	public function test_has_base_collision_reserved_and_page() {
		$this->assertFalse( NV_oOS_Docs_Hub_Routes::has_base_collision() );

		$this->set_settings( array( 'route_base' => 'wp-json' ) );
		$this->assertTrue( NV_oOS_Docs_Hub_Routes::has_base_collision() );

		$this->set_settings( array( 'route_base' => 'handbook' ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Routes::has_base_collision() );

		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_name'   => 'handbook',
				'post_title'  => 'Handbook',
			)
		);
		$this->assertTrue( NV_oOS_Docs_Hub_Routes::has_base_collision() );
		wp_delete_post( $page_id, true );
	}

	/**
	 * Test that register rules adds rules and flushes once.
	 */
	public function test_register_rules_adds_rules_and_flushes_once() {
		global $wp_rewrite;
		$fired = 0;
		$count = static function () use ( &$fired ) {
			++$fired;
		};
		add_action( 'nvoos_docs_hub_rewrite_flushed', $count );

		NV_oOS_Docs_Hub_Routes::register_rules();
		NV_oOS_Docs_Hub_Routes::register_rules();
		remove_action( 'nvoos_docs_hub_rewrite_flushed', $count );

		$this->assertSame( 1, $fired );
		$this->assertNotSame( '', (string) get_option( NV_oOS_Docs_Hub_Routes::REWRITE_VERSION_OPTION ) );
		$this->assertArrayHasKey( '^llms\.txt$', $wp_rewrite->extra_rules_top );
		$this->assertArrayHasKey( '^llms-full\.txt$', $wp_rewrite->extra_rules_top );
		$this->assertArrayHasKey( '^skill\.md$', $wp_rewrite->extra_rules_top );
		$this->assertArrayHasKey( '^mcp/?$', $wp_rewrite->extra_rules_top );
		$this->assertArrayHasKey( '^\.well-known/mcp/server-card\.json$', $wp_rewrite->extra_rules_top );
		$this->assertArrayHasKey( '^docs/llms\.txt$', $wp_rewrite->extra_rules_top );
		$this->assertArrayHasKey( '^docs/([a-z0-9_\-\/]{1,200})\.md$', $wp_rewrite->extra_rules_top );

		NV_oOS_Docs_Hub_Routes::reset_rewrite_flag();
		$this->assertFalse( get_option( NV_oOS_Docs_Hub_Routes::REWRITE_VERSION_OPTION ) );
	}

	/**
	 * Test that base collision skips route base rules.
	 */
	public function test_base_collision_skips_route_base_rules() {
		global $wp_rewrite;
		$this->set_settings( array( 'route_base' => 'wp-content' ) );
		$wp_rewrite->extra_rules_top = array();
		NV_oOS_Docs_Hub_Routes::register_rules();

		$this->assertArrayHasKey( '^llms\.txt$', $wp_rewrite->extra_rules_top );
		$this->assertArrayNotHasKey( '^wp-content/llms\.txt$', $wp_rewrite->extra_rules_top );
		$this->assertArrayNotHasKey( '^wp-content/([a-z0-9_\-\/]{1,200})\.md$', $wp_rewrite->extra_rules_top );
	}

	/**
	 * Test that rate limiter blocks after limit and resets.
	 */
	public function test_rate_limiter_blocks_after_limit_and_resets() {
		$filter = static function ( $limits ) {
			$limits['mcp'] = array(
				'ip'     => 2,
				'site'   => 100,
				'window' => 60,
			);
			return $limits;
		};
		add_filter( 'nvoos_docs_hub_rate_limits', $filter );

		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();
		$first = NV_oOS_Docs_Hub_Rate_Limiter::hit( 'mcp' );
		$this->assertTrue( $first['allowed'] );
		$this->assertSame( 1, $first['remaining'] );

		$second = NV_oOS_Docs_Hub_Rate_Limiter::hit( 'mcp' );
		$this->assertTrue( $second['allowed'] );
		$this->assertSame( 0, $second['remaining'] );

		$third = NV_oOS_Docs_Hub_Rate_Limiter::hit( 'mcp' );
		$this->assertFalse( $third['allowed'] );
		$this->assertGreaterThanOrEqual( 1, $third['retry_after'] );

		remove_filter( 'nvoos_docs_hub_rate_limits', $filter );
		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();
		$this->assertTrue( NV_oOS_Docs_Hub_Rate_Limiter::hit( 'mcp' )['allowed'] );
	}

	/**
	 * Test that shortcode config exposes connect ai surfaces.
	 */
	public function test_shortcode_config_exposes_connect_ai_surfaces() {
		$output = NV_oOS_Docs_Hub_Shortcode::render( array() );
		$this->assertSame( 1, preg_match( '/data-config="([^"]+)"/', $output, $matches ) );
		$config = json_decode( html_entity_decode( $matches[1] ), true );

		$this->assertTrue( $config['enabled'] );
		$this->assertTrue( $config['mcp_enabled'] );
		$this->assertTrue( $config['llms_enabled'] );
		$this->assertTrue( $config['markdown_enabled'] );
		$this->assertSame( NV_oOS_Docs_Hub_Llms::mcp_url(), $config['mcp_url'] );
		$this->assertSame( NV_oOS_Docs_Hub_Llms::llms_url(), $config['llms_url'] );
		$this->assertSame( untrailingslashit( home_url( '/docs' ) ), $config['markdown_base_url'] );
		$this->assertArrayHasKey( 'Connect AI', $config['strings'] );
		$this->assertArrayHasKey( 'Copy MCP server URL', $config['strings'] );
		$this->assertArrayHasKey( 'View this page as Markdown', $config['strings'] );

		$this->set_settings(
			array(
				'mcp_enabled'      => false,
				'llms_txt_enabled' => false,
			)
		);
		$output = NV_oOS_Docs_Hub_Shortcode::render( array() );
		$this->assertSame( 1, preg_match( '/data-config="([^"]+)"/', $output, $matches ) );
		$config = json_decode( html_entity_decode( $matches[1] ), true );
		$this->assertFalse( $config['mcp_enabled'] );
		$this->assertFalse( $config['llms_enabled'] );
		$this->assertTrue( $config['enabled'] );
		$this->assertTrue( $config['markdown_enabled'] );
	}

	/**
	 * Test that client hash is salted not raw ip.
	 */
	public function test_client_hash_is_salted_not_raw_ip() {
		$previous               = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : null;
		$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
		$hash                   = NV_oOS_Docs_Hub_Rate_Limiter::client_hash();
		$this->assertSame( 24, strlen( $hash ) );
		$this->assertStringNotContainsString( '203.0.113.9', $hash );
		if ( null === $previous ) {
			unset( $_SERVER['REMOTE_ADDR'] );
		} else {
			$_SERVER['REMOTE_ADDR'] = $previous;
		}
	}
}
