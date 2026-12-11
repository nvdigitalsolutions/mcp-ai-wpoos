<?php
/**
 * Tests for onboarding pricing, consent, and caps.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Pricing tests.
 */
class WP_MCP_AI_Onboarding_Pricing_Test extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-blueprints.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-pricing.php';

		delete_option( WP_MCP_AI_Onboarding_Pricing::CONSENT_OPTION );
		delete_option( WP_MCP_AI_Onboarding_Pricing::CAP_OPTION );
		delete_option( WP_MCP_AI_Onboarding_Pricing::ALERT_OPTION );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_Onboarding_Pricing::CONSENT_OPTION );
		delete_option( WP_MCP_AI_Onboarding_Pricing::CAP_OPTION );
		delete_option( WP_MCP_AI_Onboarding_Pricing::ALERT_OPTION );
		wp_clear_scheduled_hook( WP_MCP_AI_Onboarding_Pricing::ALERT_HOOK );
		parent::tearDown();
	}

	/**
	 * The estimate has a coherent range and billing party.
	 */
	public function test_estimate_range() {
		$estimate = WP_MCP_AI_Onboarding_Pricing::estimate( 'storefront_growth', 'byok', 'openai', 'pro' );

		$this->assertArrayHasKey( 'low', $estimate );
		$this->assertArrayHasKey( 'typical', $estimate );
		$this->assertArrayHasKey( 'high', $estimate );
		$this->assertGreaterThanOrEqual( $estimate['typical'], $estimate['high'] );
		$this->assertLessThanOrEqual( $estimate['typical'], $estimate['low'] );
		$this->assertSame( 'USD', $estimate['currency'] );
		$this->assertArrayHasKey( 'breakdown', $estimate );
	}

	/**
	 * A local provider has a zero-cost estimate.
	 */
	public function test_local_provider_estimate_is_zero() {
		$estimate = WP_MCP_AI_Onboarding_Pricing::estimate( 'site_guardian', 'local', 'ollama', 'pro' );

		$this->assertSame( 0.0, (float) $estimate['typical'] );
	}

	/**
	 * Consent requires an explicit acceptance and a positive cap.
	 */
	public function test_consent_validation() {
		$missing = WP_MCP_AI_Onboarding_Pricing::save_consent(
			array(
				'mode'        => 'byok',
				'provider'    => 'openai',
				'blueprint'   => 'content_seo',
				'accepted'    => false,
				'cap_monthly' => 10,
			)
		);
		$this->assertWPError( $missing );

		$no_cap = WP_MCP_AI_Onboarding_Pricing::save_consent(
			array(
				'mode'        => 'byok',
				'provider'    => 'openai',
				'blueprint'   => 'content_seo',
				'accepted'    => true,
				'cap_monthly' => 0,
			)
		);
		$this->assertWPError( $no_cap );

		$valid = WP_MCP_AI_Onboarding_Pricing::save_consent(
			array(
				'mode'             => 'byok',
				'provider'         => 'openai',
				'blueprint'        => 'content_seo',
				'accepted'         => true,
				'cap_monthly'      => 25,
				'estimate_low'     => 5,
				'estimate_typical' => 10,
				'estimate_high'    => 15,
				'currency'         => 'USD',
			)
		);

		$this->assertIsArray( $valid );
		$this->assertTrue( WP_MCP_AI_Onboarding_Pricing::has_consent() );
		$this->assertSame( 25.0, WP_MCP_AI_Onboarding_Pricing::get_cap() );
	}

	/**
	 * The monthly cap is enforced before the hourly assistant budget.
	 */
	public function test_monthly_cap_filter_blocks_usage() {
		add_filter(
			'wp_mcp_ai_cost_tracker_monthly_cap',
			function () {
				return 1.0;
			}
		);

		$result = WP_MCP_AI_Cost_Tracker::check_budget( 0, 2.0 );

		remove_all_filters( 'wp_mcp_ai_cost_tracker_monthly_cap' );

		$this->assertWPError( $result );
		$this->assertSame( 'cost_monthly_cap_exceeded', $result->get_error_code() );
	}

	/**
	 * The monthly cap converts to an hourly assistant budget.
	 */
	public function test_cap_to_hourly_budget() {
		$this->assertSame( 0.0, WP_MCP_AI_Onboarding_Pricing::cap_to_hourly_budget( 0 ) );
		$this->assertGreaterThan( 0, WP_MCP_AI_Onboarding_Pricing::cap_to_hourly_budget( 73 ) );
	}
}
