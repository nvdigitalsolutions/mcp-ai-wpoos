<?php
/**
 * Tests for the onboarding verifier.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Verifier tests.
 */
class WP_MCP_AI_Onboarding_Verifier_Test extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-blueprints.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-pricing.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-provider-probe.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-cloud-client.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-okf-seeder.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-verifier.php';

		delete_option( WP_MCP_AI_Onboarding_Verifier::OPTION );
		delete_option( WP_MCP_AI_Onboarding_Blueprints::SELECTED_OPTION );
		delete_option( 'wp_mcp_ai_onboarding_state' );
		delete_option( 'wp_mcp_ai_onboarding_seeded' );
		delete_option( 'wp_mcp_ai_onboarding_first_win' );
		delete_option( WP_MCP_AI_Onboarding_Pricing::CONSENT_OPTION );
		delete_option( WP_MCP_AI_Onboarding_Pricing::CAP_OPTION );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_Onboarding_Verifier::OPTION );
		delete_option( WP_MCP_AI_Onboarding_Blueprints::SELECTED_OPTION );
		delete_option( 'wp_mcp_ai_onboarding_state' );
		delete_option( 'wp_mcp_ai_onboarding_seeded' );
		delete_option( 'wp_mcp_ai_onboarding_first_win' );
		delete_option( WP_MCP_AI_Onboarding_Pricing::CONSENT_OPTION );
		delete_option( WP_MCP_AI_Onboarding_Pricing::CAP_OPTION );
		wp_clear_scheduled_hook( WP_MCP_AI_Onboarding_Pricing::ALERT_HOOK );
		parent::tearDown();
	}

	/**
	 * Seed a minimal applied setup.
	 *
	 * @return int Assistant id.
	 */
	private function seed_setup() {
		WP_MCP_AI_Onboarding_Blueprints::set_selected( 'content_seo' );
		update_option(
			'wp_mcp_ai_onboarding_state',
			array(
				'mode'      => 'byok',
				'provider'  => 'openai',
				'blueprint' => 'content_seo',
			)
		);
		update_option(
			'wp_mcp_ai_settings',
			array(
				'default_provider'                => 'openai',
				'default_model'                   => 'gpt-test',
				'openai_api_key'                  => 'sk-test',
				'openai_embedding_model'          => 'text-embedding-3-small',
				'require_confirm_destructive_ops' => true,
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
		update_post_meta( $assistant_id, '_wp_mcp_ai_provider', 'openai' );
		update_post_meta( $assistant_id, '_wp_mcp_ai_model', 'gpt-test' );
		update_post_meta( $assistant_id, '_wp_mcp_ai_tools', array() );

		$seo_assistant_id = self::factory()->post->create(
			array(
				'post_type'   => 'mcp_ai_assistant',
				'post_title'  => 'SEO Assistant',
				'post_name'   => 'onboarding-seo-research',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $seo_assistant_id, '_wp_mcp_ai_provider', 'openai' );
		update_post_meta( $seo_assistant_id, '_wp_mcp_ai_model', 'gpt-test' );
		update_post_meta( $seo_assistant_id, '_wp_mcp_ai_tools', array() );

		update_option(
			'wp_mcp_ai_onboarding_seeded',
			array(
				'blueprint'  => 'content_seo',
				'assistants' => array(
					'content_creator' => $assistant_id,
					'seo_research'    => $seo_assistant_id,
				),
			)
		);

		WP_MCP_AI_Onboarding_Pricing::save_consent(
			array(
				'mode'        => 'byok',
				'provider'    => 'openai',
				'blueprint'   => 'content_seo',
				'accepted'    => true,
				'cap_monthly' => 25,
			)
		);
		update_post_meta( $assistant_id, 'wp_mcp_ai_hourly_budget', WP_MCP_AI_Onboarding_Pricing::cap_to_hourly_budget( 25 ) );
		update_post_meta( $seo_assistant_id, 'wp_mcp_ai_hourly_budget', WP_MCP_AI_Onboarding_Pricing::cap_to_hourly_budget( 25 ) );
		WP_MCP_AI_Onboarding_Pricing::schedule_alerts();

		return $assistant_id;
	}

	/**
	 * The assistants pillar verifies a seeded assistant.
	 */
	public function test_assistants_pillar_verifies() {
		$this->seed_setup();

		$result = WP_MCP_AI_Onboarding_Verifier::verify_pillar( 'assistants' );

		$this->assertSame( 'verified', $result['status'] );
		$this->assertNotEmpty( $result['details']['created'] );
	}

	/**
	 * The cost pillar verifies consent, cap, budgets, and alerts.
	 */
	public function test_cost_pillar_verifies() {
		$this->seed_setup();

		$result = WP_MCP_AI_Onboarding_Verifier::verify_pillar( 'cost' );

		$this->assertSame( 'verified', $result['status'] );
		$this->assertSame( 25.0, (float) $result['details']['cap'] );
	}

	/**
	 * Missing consent fails the cost pillar.
	 */
	public function test_cost_pillar_fails_without_consent() {
		$this->seed_setup();
		delete_option( WP_MCP_AI_Onboarding_Pricing::CONSENT_OPTION );
		delete_option( WP_MCP_AI_Onboarding_Pricing::CAP_OPTION );

		$result = WP_MCP_AI_Onboarding_Verifier::verify_pillar( 'cost' );

		$this->assertSame( 'failed', $result['status'] );
	}

	/**
	 * The first-value pillar starts pending and can be marked verified.
	 */
	public function test_first_value_marking() {
		WP_MCP_AI_Onboarding_Blueprints::set_selected( 'content_seo' );

		$result = WP_MCP_AI_Onboarding_Verifier::verify_pillar( 'first_value' );
		$this->assertSame( 'pending', $result['status'] );

		WP_MCP_AI_Onboarding_Verifier::mark_first_value();
		$result = WP_MCP_AI_Onboarding_Verifier::verify_pillar( 'first_value' );
		$this->assertSame( 'verified', $result['status'] );
	}

	/**
	 * Critical pillars are blueprint-aware.
	 */
	public function test_critical_pillars() {
		$this->assertTrue( WP_MCP_AI_Onboarding_Verifier::is_critical( 'connection', 'content_seo' ) );
		$this->assertTrue( WP_MCP_AI_Onboarding_Verifier::is_critical( 'models', 'content_seo' ) );
		$this->assertTrue( WP_MCP_AI_Onboarding_Verifier::is_critical( 'assistants', 'content_seo' ) );
		$this->assertTrue( WP_MCP_AI_Onboarding_Verifier::is_critical( 'cost', 'content_seo' ) );
		$this->assertTrue( WP_MCP_AI_Onboarding_Verifier::is_critical( 'security', 'content_seo' ) );
		$this->assertFalse( WP_MCP_AI_Onboarding_Verifier::is_critical( 'security', 'site_guardian' ) );
	}
}
