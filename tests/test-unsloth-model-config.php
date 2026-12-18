<?php
/**
 * Tests for Unsloth availability in model config and the model config renderer.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Test Unsloth model-config availability.
 *
 * @group unsloth
 */
class WP_MCP_AI_Unsloth_Model_Config_Tests extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->reset_settings( array() );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_Admin_Settings::OPTION_NAME );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		parent::tearDown();
	}

	/**
	 * Set settings and clear caches.
	 *
	 * @param array $settings Settings.
	 */
	protected function reset_settings( array $settings ) {
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
	}

	/**
	 * Provider is unavailable when disabled or endpoint missing.
	 */
	public function test_provider_absent_when_disabled_or_endpoint_empty() {
		if ( ! class_exists( 'WP_MCP_AI_Model_Config' ) ) {
			$this->markTestSkipped( 'Model config class not loaded.' );
		}

		// Nothing configured.
		$this->reset_settings( array() );
		$providers = WP_MCP_AI_Model_Config::get_available_providers();
		$this->assertArrayNotHasKey( 'unsloth', $providers );

		// Enabled but no endpoint.
		$this->reset_settings( array( 'enable_unsloth' => true ) );
		$providers = WP_MCP_AI_Model_Config::get_available_providers();
		$this->assertArrayNotHasKey( 'unsloth', $providers );

		// Endpoint set but disabled.
		$this->reset_settings(
			array(
				'enable_unsloth'       => false,
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
			)
		);
		$providers = WP_MCP_AI_Model_Config::get_available_providers();
		$this->assertArrayNotHasKey( 'unsloth', $providers );
	}

	/**
	 * Provider is listed when enabled and endpoint set, even without a key or model.
	 */
	public function test_provider_present_when_enabled_and_endpoint_set() {
		if ( ! class_exists( 'WP_MCP_AI_Model_Config' ) ) {
			$this->markTestSkipped( 'Model config class not loaded.' );
		}

		$this->reset_settings(
			array(
				'enable_unsloth'       => true,
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
			)
		);

		$providers = WP_MCP_AI_Model_Config::get_available_providers();

		$this->assertArrayHasKey( 'unsloth', $providers );
		$this->assertSame( 'Unsloth (Local)', $providers['unsloth'] );
	}

	/**
	 * Renderer availability matrix for Unsloth.
	 */
	public function test_renderer_availability_matrix() {
		if ( ! class_exists( 'WP_MCP_AI_Model_Config_Renderer' ) ) {
			require_once WP_MCP_AI_PATH . 'includes/admin/class-wp-mcp-ai-model-config-renderer.php';
		}

		$method = new ReflectionMethod( 'WP_MCP_AI_Model_Config_Renderer', 'get_models_from_service' );
		$method->setAccessible( true );

		// Endpoint set, model set → group present with configured model.
		$this->reset_settings(
			array(
				'enable_unsloth'       => true,
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test',
				'unsloth_model'        => 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL',
			)
		);

		$groups = $method->invoke( null, false, false );
		$this->assertArrayHasKey( 'unsloth_group', $groups );
		$this->assertSame( 'Unsloth (Local)', $groups['unsloth_group']['label'] );
		$this->assertArrayHasKey(
			'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL',
			$groups['unsloth_group']['options']
		);

		// Endpoint set, model empty → group absent ("check" requires both).
		$this->reset_settings(
			array(
				'enable_unsloth'       => true,
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
			)
		);
		$groups = $method->invoke( null, false, false );
		$this->assertArrayNotHasKey( 'unsloth_group', $groups );

		// Model set, endpoint empty → group absent.
		$this->reset_settings(
			array(
				'enable_unsloth' => true,
				'unsloth_model'  => 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL',
			)
		);
		$groups = $method->invoke( null, false, false );
		$this->assertArrayNotHasKey( 'unsloth_group', $groups );
	}

	/**
	 * Renderer treats unsloth as a local provider for capability detection and badges.
	 */
	public function test_renderer_handles_unsloth_as_local_provider() {
		$file   = WP_MCP_AI_PATH . 'includes/admin/class-wp-mcp-ai-model-config-renderer.php';
		$source = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local source file for a regression guard.

		$this->assertStringContainsString( '.wp-mcp-ai-model-provider-badge.unsloth', $source );
		$this->assertStringContainsString( "'unsloth' === \$provider", $source );
	}
}
