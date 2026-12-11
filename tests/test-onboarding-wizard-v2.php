<?php
/**
 * Tests for the v2 onboarding controller shell.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * V2 wizard shell tests.
 */
class WP_MCP_AI_Onboarding_Wizard_V2_Test extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-wizard.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-wizard-v2.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-blueprints.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-site-profiler.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-recommender.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-pricing.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-provider-probe.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-cloud-client.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-okf-seeder.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-verifier.php';
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		remove_all_filters( 'wp_mcp_ai_onboarding_v2_enabled' );
		remove_all_filters( 'wp_mcp_ai_onboarding_v1_enabled' );
		parent::tearDown();
	}

	/**
	 * V2 is the default and the v1 flag is the legacy opt-out.
	 */
	public function test_v2_flag_is_filterable() {
		$this->assertTrue( WP_MCP_AI_Onboarding_Wizard::is_v2_enabled() );
		$this->assertFalse( WP_MCP_AI_Onboarding_Wizard::is_v1_enabled() );

		add_filter( 'wp_mcp_ai_onboarding_v1_enabled', '__return_true' );
		$this->assertTrue( WP_MCP_AI_Onboarding_Wizard::is_v1_enabled() );
		$this->assertFalse( WP_MCP_AI_Onboarding_Wizard::is_v2_enabled() );
		remove_all_filters( 'wp_mcp_ai_onboarding_v1_enabled' );

		add_filter( 'wp_mcp_ai_onboarding_v2_enabled', '__return_false' );
		$this->assertFalse( WP_MCP_AI_Onboarding_Wizard::is_v2_enabled() );
	}

	/**
	 * The v2 wizard renders the first step without a fatal.
	 */
	public function test_v2_renders_first_step() {
		add_filter( 'wp_mcp_ai_onboarding_v2_enabled', '__return_true' );

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );

		$wizard = new WP_MCP_AI_Onboarding_Wizard();

		ob_start();
		$wizard->render_wizard_page();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'wp-mcp-ai-wizard-v2', $html );
		$this->assertStringContainsString( 'wp-mcp-ai-v2-brief-form', $html );
		$this->assertStringContainsString( 'Analyze my site', $html );
	}

	/**
	 * Every v2 step renders without a fatal once the state is populated.
	 */
	public function test_v2_renders_all_steps() {
		add_filter( 'wp_mcp_ai_onboarding_v2_enabled', '__return_true' );

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );

		$profile = WP_MCP_AI_Onboarding_Site_Profiler::build_profile( array( 'goals' => array( 'content' ) ) );
		$this->assertIsArray( $profile );

		WP_MCP_AI_Onboarding_Blueprints::set_selected( 'content_seo' );
		update_option( 'wp_mcp_ai_onboarding_presets', array( 'content_creator', 'seo_research' ) );
		update_option(
			'wp_mcp_ai_onboarding_state',
			array(
				'profile_built' => true,
				'blueprint'     => 'content_seo',
				'mode'          => 'byok',
				'provider'      => 'openai',
				'tier'          => 'pro',
			)
		);

		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => 'mcp_ai_assistant',
				'post_title'  => 'Content Assistant',
				'post_name'   => 'onboarding-content-creator',
				'post_status' => 'publish',
			)
		);
		update_option(
			'wp_mcp_ai_onboarding_seeded',
			array(
				'blueprint'  => 'content_seo',
				'assistants' => array(
					'content_creator' => $assistant_id,
					'seo_research'    => $assistant_id,
				),
			)
		);

		$wizard = new WP_MCP_AI_Onboarding_Wizard();

		foreach ( range( 1, 6 ) as $step ) {
			$_GET['step'] = $step;

			ob_start();
			$wizard->render_wizard_page();
			$html = ob_get_clean();

			$this->assertStringContainsString( 'wp-mcp-ai-wizard-v2', $html, 'Step ' . $step . ' did not render.' );
		}

		unset( $_GET['step'] );
		delete_option( 'wp_mcp_ai_onboarding_state' );
		delete_option( 'wp_mcp_ai_onboarding_presets' );
		delete_option( 'wp_mcp_ai_onboarding_seeded' );
	}

	/**
	 * The v2 flow has six steps.
	 */
	public function test_v2_step_count() {
		$this->assertSame( 6, WP_MCP_AI_Onboarding_Wizard_V2::STEPS );
	}

	/**
	 * The public wizard URL helper supports v2 steps.
	 */
	public function test_wizard_url_is_public() {
		$wizard = new WP_MCP_AI_Onboarding_Wizard();
		$url    = $wizard->wizard_url( 4 );

		$this->assertStringContainsString( 'page=wp-mcp-ai-getting-started', $url );
		$this->assertStringContainsString( 'step=4', $url );
	}

	/**
	 * The seeding method is publicly callable with an optional context.
	 */
	public function test_seeding_method_is_public() {
		$method = new ReflectionMethod( 'WP_MCP_AI_Onboarding_Wizard', 'seed_preset_assistants' );

		$this->assertTrue( $method->isPublic() );
		$this->assertGreaterThanOrEqual( 1, $method->getNumberOfParameters() );
	}
}
