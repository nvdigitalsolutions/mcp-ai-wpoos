<?php
/**
 * Test Embedded Provider Diagnostics Page Visibility
 *
 * Tests that the embedded provider section on the diagnostics page is visible
 * when the Pro addon is active, using the correct detection pattern.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   Proprietary
 */

/**
 * Test embedded provider diagnostics visibility.
 */
class WP_MCP_AI_Embedded_Provider_Diagnostics_Visibility_Test extends WP_MCP_AI_Ajax_TestCase {

	/**
	 * Set up test.
	 */
	public function setUp(): void {
		parent::setUp();
		delete_option( 'wp_mcp_ai_settings' );

		// Ensure the diagnostic class is loaded.
		if ( ! class_exists( 'WP_MCP_AI_Provider_Diagnostics' ) ) {
			require_once WP_MCP_AI_PATH . 'includes/admin/class-wp-mcp-ai-provider-diagnostics.php';
		}

		// The per-test hook restore drops wp_ajax_ registrations added at file
		// load; init() is idempotent so re-registering keeps the AJAX action
		// available for dispatch().
		WP_MCP_AI_Provider_Diagnostics::init();
	}

	/**
	 * Tear down test.
	 */
	public function tearDown(): void {
		delete_option( 'wp_mcp_ai_settings' );
		parent::tearDown();
	}

	/**
	 * Test that the embedded provider section is visible when Pro is active.
	 *
	 * This test verifies that the diagnostics page uses the correct Pro version
	 * detection pattern (WP_MCP_AI_PRO_VERSION) instead of the old base version
	 * pattern.
	 */
	public function test_embedded_section_visible_with_pro_version() {
		// Skip if Pro addon is not active.
		if ( ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			$this->markTestSkipped( 'Pro addon not active' );
		}

		// Get the diagnostics page output.
		ob_start();
		WP_MCP_AI_Provider_Diagnostics::render_page();
		$output = ob_get_clean();

		// Verify that the embedded provider section is present.
		$this->assertStringContainsString(
			'Embedded LLM (Local AI - Pro)',
			$output,
			'Embedded LLM section should be visible when Pro addon is active'
		);

		// Verify that the test button is present.
		$this->assertStringContainsString(
			'Test Embedded LLM Connection',
			$output,
			'Test Embedded LLM Connection button should be present'
		);

		// Verify that the embedded test result div is present.
		$this->assertStringContainsString(
			'embedded-test-result',
			$output,
			'embedded-test-result div should be present'
		);
	}

	/**
	 * Test that the embedded provider test endpoint works with Pro version.
	 *
	 * This test verifies that the test_embedded method correctly checks for
	 * WP_MCP_AI_PRO_VERSION instead of WP_MCP_AI_BASE_VERSION.
	 */
	public function test_embedded_test_endpoint_requires_pro_version() {
		// Create an admin user.
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );

		$response = $this->dispatch(
			'wp_mcp_ai_test_provider',
			array(
				'nonce'    => wp_create_nonce( 'wp-mcp-ai-provider-diagnostic' ),
				'provider' => 'embedded',
			)
		);

		$this->assertIsArray( $response, 'AJAX handler should return a JSON response.' );

		// If Pro is not active, the test should fail with a specific message.
		if ( ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			$this->assertAjaxError( $response, 'Request should fail when Pro is not active' );
			$this->assertStringContainsString(
				'only available in the Pro version',
				$response['data']['message'],
				'Error message should mention Pro version requirement'
			);
		} elseif ( ! $response['success'] ) {
			// If Pro is active, the test may succeed or fail due to other reasons,
			// but it must NOT fail with "Pro version required".
			$this->assertStringNotContainsString(
				'only available in the Pro version',
				$response['data']['message'],
				'Error message should NOT mention Pro version requirement when Pro is active'
			);
		}

		// Clean up.
		wp_set_current_user( 0 );
	}

	/**
	 * Test that the correct constant is used for detection.
	 *
	 * This is a regression test to ensure we're using WP_MCP_AI_PRO_VERSION
	 * and not WP_MCP_AI_BASE_VERSION for embedded provider detection.
	 *
	 * Note: This test validates behavior rather than implementation details.
	 * If the diagnostics page shows the embedded section when Pro is active
	 * and hides it when Pro is not active, then the correct constant is being used.
	 */
	public function test_diagnostic_uses_correct_pro_detection_constant() {
		// Skip if Pro addon is not active.
		if ( ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			$this->markTestSkipped( 'Pro addon not active' );
		}

		// Get the diagnostics page output.
		ob_start();
		WP_MCP_AI_Provider_Diagnostics::render_page();
		$output = ob_get_clean();

		// If Pro is active, the embedded section should be visible.
		$this->assertStringContainsString(
			'Embedded LLM (Local AI - Pro)',
			$output,
			'When Pro is active, embedded section should be visible (correct constant is used)'
		);
	}
}
