<?php
/**
 * Tests for the onboarding Site Profiler.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Site Profiler tests.
 */
class WP_MCP_AI_Onboarding_Site_Profiler_Test extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-site-profiler.php';
		delete_option( WP_MCP_AI_Onboarding_Site_Profiler::OPTION );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_Onboarding_Site_Profiler::OPTION );
		parent::tearDown();
	}

	/**
	 * The profile has the documented shape.
	 */
	public function test_profile_structure() {
		$profile = WP_MCP_AI_Onboarding_Site_Profiler::build_profile(
			array(
				'goals'       => array( 'content' ),
				'description' => 'A test site.',
				'brand_voice' => 'friendly',
			)
		);

		$this->assertSame( WP_MCP_AI_Onboarding_Site_Profiler::VERSION, $profile['version'] );
		$this->assertArrayHasKey( 'generated_at', $profile );
		$this->assertArrayHasKey( 'brief', $profile );
		$this->assertArrayHasKey( 'site', $profile );
		$this->assertArrayHasKey( 'content', $profile );
		$this->assertArrayHasKey( 'commerce', $profile );
		$this->assertArrayHasKey( 'integrations', $profile );
		$this->assertArrayHasKey( 'signals', $profile );
		$this->assertArrayHasKey( 'type', $profile['site'] );
		$this->assertArrayHasKey( 'store', $profile['signals'] );
	}

	/**
	 * The brief is sanitized and limited to two goals.
	 */
	public function test_brief_sanitization() {
		$brief = WP_MCP_AI_Onboarding_Site_Profiler::sanitize_brief(
			array(
				'goals'       => array( 'content', 'sell', 'research', 'invalid' ),
				'description' => str_repeat( 'a', 700 ),
				'brand_voice' => 'not-a-voice',
			)
		);

		$this->assertCount( 2, $brief['goals'] );
		$this->assertSame( array( 'content', 'sell' ), $brief['goals'] );
		$this->assertSame( 'professional', $brief['brand_voice'] );
		$this->assertLessThanOrEqual( 500, mb_strlen( $brief['description'] ) );
	}

	/**
	 * A local URL is not treated as external.
	 */
	public function test_home_url_is_not_external() {
		$brief = WP_MCP_AI_Onboarding_Site_Profiler::sanitize_brief(
			array(
				'url' => home_url( '/' ),
			)
		);

		$this->assertSame( '', $brief['external_url'] );
	}

	/**
	 * Unsafe external URLs are rejected without an HTTP request.
	 */
	public function test_unsafe_external_url_rejected() {
		$result = WP_MCP_AI_Onboarding_Site_Profiler::summarize_external_url( 'http://localhost/private' );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_onboarding_unsafe_url', $result->get_error_code() );
	}

	/**
	 * The profile is persisted and reused unless forced.
	 */
	public function test_profile_is_persisted() {
		WP_MCP_AI_Onboarding_Site_Profiler::build_profile( array( 'goals' => array( 'content' ) ) );
		$stored = get_option( WP_MCP_AI_Onboarding_Site_Profiler::OPTION );

		$this->assertIsArray( $stored );
		$this->assertSame( WP_MCP_AI_Onboarding_Site_Profiler::VERSION, $stored['version'] );

		$reused = WP_MCP_AI_Onboarding_Site_Profiler::get_profile();
		$this->assertSame( $stored['generated_at'], $reused['generated_at'] );
	}
}
