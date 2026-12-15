<?php
/**
 * Tests for the onboarding OKF knowledge pack.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * OKF seeder tests.
 */
class WP_MCP_AI_Onboarding_OKF_Seeder_Test extends WP_UnitTestCase {

	/**
	 * Bundle name used by the test.
	 *
	 * @var string
	 */
	private $bundle = '';

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		foreach ( array(
			'class-wp-mcp-ai-okf-parser.php',
			'class-wp-mcp-ai-okf-reader.php',
			'class-wp-mcp-ai-okf-writer.php',
			'class-wp-mcp-ai-okf-bundle-manager.php',
		) as $file ) {
			require_once dirname( __DIR__ ) . '/includes/okf/' . $file;
		}

		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-blueprints.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-pricing.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-okf-seeder.php';

		$this->bundle = 'site-onboarding-test-' . strtolower( wp_generate_password( 6, false, false ) );
		add_filter(
			'wp_mcp_ai_onboarding_okf_bundle_name',
			function () {
				return $this->bundle;
			}
		);

		delete_option( WP_MCP_AI_Onboarding_OKF_Seeder::OPTION );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		remove_all_filters( 'wp_mcp_ai_onboarding_okf_bundle_name' );

		if ( $this->bundle && class_exists( 'WP_MCP_AI_OKF_Bundle_Manager' ) ) {
			$manager = new WP_MCP_AI_OKF_Bundle_Manager();
			$manager->delete_bundle( $this->bundle );
		}

		delete_option( WP_MCP_AI_Onboarding_OKF_Seeder::OPTION );
		parent::tearDown();
	}

	/**
	 * Build a synthetic profile.
	 *
	 * @return array
	 */
	private function profile() {
		return array(
			'version'      => 1,
			'generated_at' => gmdate( 'c' ),
			'brief'        => array(
				'goals'       => array( 'content' ),
				'description' => 'My key is sk-abcdef1234567890 and this is a content site.',
			),
			'site'         => array(
				'name'   => 'Test Site',
				'url'    => home_url( '/' ),
				'type'   => 'content',
				'locale' => 'en_US',
			),
			'content'      => array(
				'posts'          => 42,
				'pages'          => 5,
				'top_categories' => array( 'News', 'Guides' ),
				'attachments'    => 12,
			),
			'commerce'     => array(
				'active'   => false,
				'products' => 0,
			),
			'integrations' => array(
				'okf' => true,
			),
			'signals'      => array(
				'store'     => 0,
				'content'   => 1,
				'knowledge' => 0.4,
				'media'     => 0.1,
			),
		);
	}

	/**
	 * Seeding creates a valid, readable pack and redacts secrets.
	 */
	public function test_seed_creates_valid_pack() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => 'mcp_ai_assistant',
				'post_title'  => 'Test Assistant',
				'post_name'   => 'onboarding-test',
				'post_status' => 'publish',
			)
		);

		$result = WP_MCP_AI_Onboarding_OKF_Seeder::seed(
			$this->profile(),
			'content_seo',
			array( 'content_creator' => $assistant_id ),
			array(
				'presets'  => array( 'content_creator' => array( 'label' => 'Content Writer' ) ),
				'tools'    => array( 'create_post', 'search_content' ),
				'estimate' => array(
					'typical'  => 12,
					'currency' => 'USD',
				),
			)
		);

		$this->assertNotWPError( $result );
		$this->assertTrue( WP_MCP_AI_Onboarding_OKF_Seeder::exists() );
		$this->assertNotEmpty( $result['written'] );

		$concept = WP_MCP_AI_Onboarding_OKF_Seeder::read_concept( 'site/profile' );
		$this->assertNotWPError( $concept );
		$this->assertStringContainsString( 'Test Site', $concept['body'] );
		$this->assertStringNotContainsString( 'sk-abcdef1234567890', $concept['body'] );

		$overview = WP_MCP_AI_Onboarding_OKF_Seeder::read_concept( 'blueprint/overview' );
		$this->assertNotWPError( $overview );

		$wired = WP_MCP_AI_Onboarding_OKF_Seeder::wire_assistants( array( $assistant_id ), $this->bundle );
		$this->assertContains( $assistant_id, $wired['updated'] );

		$prompt = get_post_meta( $assistant_id, '_wp_mcp_ai_system_prompt', true );
		$this->assertStringContainsString( 'SITE KNOWLEDGE', $prompt );
	}

	/**
	 * Re-seeding is idempotent.
	 */
	public function test_reseed_is_idempotent() {
		$first  = WP_MCP_AI_Onboarding_OKF_Seeder::seed( $this->profile(), 'content_seo', array(), array() );
		$second = WP_MCP_AI_Onboarding_OKF_Seeder::seed( $this->profile(), 'content_seo', array(), array() );

		$this->assertNotWPError( $first );
		$this->assertNotWPError( $second );
		$this->assertSame( count( $first['written'] ), count( $second['written'] ) );

		$validation = WP_MCP_AI_Onboarding_OKF_Seeder::validate();
		$this->assertNotWPError( $validation );
		$this->assertTrue( $validation['conformant'] );
	}
}
