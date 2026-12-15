<?php
/**
 * Tests for the onboarding recommender.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Recommender tests.
 */
class WP_MCP_AI_Onboarding_Recommender_Test extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-blueprints.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-recommender.php';

		delete_option( WP_MCP_AI_Onboarding_Recommender::OPTION );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_Onboarding_Recommender::OPTION );
		parent::tearDown();
	}

	/**
	 * Build a synthetic profile.
	 *
	 * @param array $overrides Overrides.
	 * @return array
	 */
	private function profile( $overrides = array() ) {
		$defaults = array(
			'brief'        => array(
				'goals'       => array(),
				'description' => '',
			),
			'site'         => array( 'type' => 'business' ),
			'content'      => array(
				'posts'       => 0,
				'pages'       => 0,
				'attachments' => 0,
			),
			'commerce'     => array(
				'active'   => false,
				'products' => 0,
			),
			'integrations' => array(),
			'signals'      => array(
				'store'     => 0,
				'content'   => 0,
				'knowledge' => 0,
				'media'     => 0,
			),
		);

		return array_replace_recursive( $defaults, $overrides );
	}

	/**
	 * WooCommerce signals recommend Storefront Growth.
	 */
	public function test_woocommerce_recommends_storefront() {
		$result = WP_MCP_AI_Onboarding_Recommender::recommend(
			$this->profile(
				array(
					'commerce' => array(
						'active'   => true,
						'products' => 84,
					),
					'signals'  => array( 'store' => 1 ),
				)
			)
		);

		$this->assertSame( 'storefront_growth', $result['recommended'] );
		$this->assertNotEmpty( $result['reasons']['storefront_growth'] );
	}

	/**
	 * A Content Graph signal recommends the Knowledge and Research Hub.
	 */
	public function test_content_graph_recommends_knowledge() {
		$result = WP_MCP_AI_Onboarding_Recommender::recommend(
			$this->profile(
				array(
					'content'      => array( 'posts' => 60 ),
					'integrations' => array( 'content_graph' => true ),
					'signals'      => array( 'knowledge' => 1 ),
				)
			)
		);

		$this->assertSame( 'knowledge_research', $result['recommended'] );
	}

	/**
	 * Goal chips strongly influence the recommendation.
	 */
	public function test_goal_chip_influences_recommendation() {
		$result = WP_MCP_AI_Onboarding_Recommender::recommend(
			$this->profile(
				array(
					'brief' => array( 'goals' => array( 'visuals' ) ),
				)
			)
		);

		$this->assertSame( 'media_studio', $result['recommended'] );
	}

	/**
	 * An empty profile falls back to the safe content setup.
	 */
	public function test_empty_profile_falls_back_to_content() {
		$result = WP_MCP_AI_Onboarding_Recommender::recommend( $this->profile() );

		$this->assertSame( 'content_seo', $result['recommended'] );
		$this->assertArrayHasKey( 'content_seo', $result['scores'] );
	}
}
