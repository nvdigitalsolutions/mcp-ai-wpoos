<?php
/**
 * Tests for the skill.md generator and explicit override.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.7.0
 */

/**
 * Tests for the skill.md generator and explicit override.
 */
class Test_Docs_Hub_Skill extends WP_UnitTestCase {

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
			'includes/class-nvoos-docs-hub-skill.php',
		) as $file ) {
			require_once $base . $file;
		}

		wp_set_current_user( 0 );
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'site_title'       => 'Acme Docs',
					'site_description' => 'Everything about Acme.',
				)
			)
		);
		$this->seed();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		remove_all_filters( 'nvoos_docs_hub_skill_file' );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		parent::tearDown();
	}

	/**
	 * Seed.
	 */
	private function seed() {
		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->clear();
		$tree     = array(
			array(
				'plugin_name' => 'NV oOS',
				'source'      => 'uploads',
				'pages'       => array(),
			),
		);
		$slug_map = array();
		foreach ( array( 'home', 'guide' ) as $slug ) {
			$payload = array(
				'slug'          => $slug,
				'title'         => ucfirst( $slug ),
				'content'       => '# ' . ucfirst( $slug ) . "\n\nBody.\n",
				'description'   => 'Desc',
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
				'cache_version' => 'skill-test-1',
				'tree'          => $tree,
				'slug_map'      => $slug_map,
				'total_pages'   => 2,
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
	 * Test that generated skill md shape.
	 */
	public function test_generated_skill_md_shape() {
		$res = NV_oOS_Docs_Hub_Skill::build_response();
		$this->assertSame( 200, $res['status'] );
		$this->assertStringStartsWith( 'text/markdown', $res['headers']['Content-Type'] );
		$this->assertArrayHasKey( 'ETag', $res['headers'] );
		$this->assertStringContainsString( 'public', $res['headers']['Cache-Control'] );

		$body = $res['body'];
		$this->assertStringStartsWith( "---\nname: acme-docs-docs\n", $body );
		$this->assertStringContainsString( 'description: Everything about Acme.', $body );
		$this->assertStringContainsString( 'license: GPL-3.0-or-later', $body );
		$this->assertStringContainsString( 'generator: nvoos-docs-hub', $body );
		$this->assertStringContainsString( '## Overview', $body );
		$this->assertStringContainsString( '## Capabilities', $body );
		$this->assertStringContainsString( '## Entry points', $body );
		$this->assertStringContainsString( '- NV oOS (2 pages)', $body );
		$this->assertStringContainsString( '## Constraints', $body );
		$this->assertStringContainsString( NV_oOS_Docs_Hub_Llms::llms_url(), $body );
		$this->assertStringContainsString( NV_oOS_Docs_Hub_Llms::mcp_url(), $body );

		$cached = NV_oOS_Docs_Hub_Skill::build_response( $res['headers']['ETag'] );
		$this->assertSame( 304, $cached['status'] );
		$this->assertSame( '', $cached['body'] );
	}

	/**
	 * Test that disabled returns 404.
	 */
	public function test_disabled_returns_404() {
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'skill_md_enabled' => false ) )
		);
		$this->assertSame( 404, NV_oOS_Docs_Hub_Skill::build_response()['status'] );
	}

	/**
	 * Test that explicit override via filter.
	 */
	public function test_explicit_override_via_filter() {
		$file = wp_tempnam( 'skill.md' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents( $file, "# Custom Skill\n\nCustom body.\n" );
		$filter = static function () use ( $file ) {
			return $file;
		};
		add_filter( 'nvoos_docs_hub_skill_file', $filter );

		$res = NV_oOS_Docs_Hub_Skill::build_response();
		$this->assertSame( 200, $res['status'] );
		$this->assertSame( "# Custom Skill\n\nCustom body.\n", $res['body'] );

		remove_filter( 'nvoos_docs_hub_skill_file', $filter );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture cleanup.
		unlink( $file );
	}

	/**
	 * Test that explicit override over size cap is ignored.
	 */
	public function test_explicit_override_over_size_cap_is_ignored() {
		$file = wp_tempnam( 'big-skill.md' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture file write.
		file_put_contents( $file, str_repeat( 'a', NV_oOS_Docs_Hub_Skill::MAX_BYTES + 1 ) );
		$filter = static function () use ( $file ) {
			return $file;
		};
		add_filter( 'nvoos_docs_hub_skill_file', $filter );

		$res = NV_oOS_Docs_Hub_Skill::build_response();
		$this->assertStringContainsString( '## Capabilities', $res['body'] );

		remove_filter( 'nvoos_docs_hub_skill_file', $filter );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture cleanup.
		unlink( $file );
	}

	/**
	 * Test that missing explicit file falls back to generated.
	 */
	public function test_missing_explicit_file_falls_back_to_generated() {
		$filter = static function () {
			return sys_get_temp_dir() . '/does-not-exist-skill.md';
		};
		add_filter( 'nvoos_docs_hub_skill_file', $filter );

		$res = NV_oOS_Docs_Hub_Skill::build_response();
		$this->assertStringContainsString( '## Overview', $res['body'] );

		remove_filter( 'nvoos_docs_hub_skill_file', $filter );
	}
}
