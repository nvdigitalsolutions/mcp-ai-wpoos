<?php
/**
 * Tests for Unsloth settings: defaults, sanitisation, connectors and sections.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Test Unsloth settings integration.
 *
 * @group unsloth
 */
class WP_MCP_AI_Unsloth_Settings_Tests extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		delete_option( WP_MCP_AI_Admin_Settings::OPTION_NAME );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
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
	 * Default values exist for the five Unsloth settings.
	 */
	public function test_default_settings_include_unsloth_keys() {
		$defaults = WP_MCP_AI_Admin_Settings_Base::get_default_settings();

		$this->assertArrayHasKey( 'enable_unsloth', $defaults );
		$this->assertFalse( $defaults['enable_unsloth'] );
		$this->assertArrayHasKey( 'unsloth_endpoint_url', $defaults );
		$this->assertSame( '', $defaults['unsloth_endpoint_url'] );
		$this->assertArrayHasKey( 'unsloth_model', $defaults );
		$this->assertSame( '', $defaults['unsloth_model'] );
		$this->assertArrayHasKey( 'unsloth_api_key', $defaults );
		$this->assertSame( '', $defaults['unsloth_api_key'] );
		$this->assertArrayHasKey( 'unsloth_thinking_mode', $defaults );
		$this->assertSame( 'auto', $defaults['unsloth_thinking_mode'] );
	}

	/**
	 * The API key is a sensitive field.
	 */
	public function test_sensitive_fields_include_unsloth_api_key() {
		$fields = WP_MCP_AI_Admin_Settings_Base::get_sensitive_fields();

		$this->assertContains( 'unsloth_api_key', $fields );
	}

	/**
	 * Sanitisation preserves exact values and validates the enum.
	 */
	public function test_sanitize_settings_matrix() {
		$admin_settings = new WP_MCP_AI_Admin_Settings();

		$sanitized = $admin_settings->sanitize_settings(
			array(
				'enable_unsloth'        => '1',
				'unsloth_endpoint_url'  => ' http://192.168.1.42:8888 ',
				'unsloth_model'         => ' unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL ',
				'unsloth_thinking_mode' => 'ON',
				'unsloth_api_key'       => 'sk-unsloth-plaintext-key',
			)
		);

		$this->assertTrue( $sanitized['enable_unsloth'] );
		$this->assertSame( 'http://192.168.1.42:8888', $sanitized['unsloth_endpoint_url'] );
		$this->assertSame( 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL', $sanitized['unsloth_model'] );
		$this->assertSame( 'on', $sanitized['unsloth_thinking_mode'] );

		$stored_key = WP_MCP_AI_Admin_Settings_Base::maybe_decrypt_sensitive_setting_value( $sanitized['unsloth_api_key'] );
		$this->assertSame( 'sk-unsloth-plaintext-key', $stored_key );

		// Invalid thinking mode falls back to auto.
		$sanitized = $admin_settings->sanitize_settings(
			array(
				'unsloth_thinking_mode' => 'bogus',
			)
		);
		$this->assertSame( 'auto', $sanitized['unsloth_thinking_mode'] );

		// Off is preserved.
		$sanitized = $admin_settings->sanitize_settings(
			array(
				'unsloth_thinking_mode' => 'off',
			)
		);
		$this->assertSame( 'off', $sanitized['unsloth_thinking_mode'] );

		// Checkbox absent → false.
		$sanitized = $admin_settings->sanitize_settings( array() );
		$this->assertFalse( $sanitized['enable_unsloth'] );
	}

	/**
	 * The masked placeholder preserves the stored secret.
	 */
	public function test_masked_placeholder_preserves_stored_key() {
		update_option(
			WP_MCP_AI_Admin_Settings::OPTION_NAME,
			array(
				'unsloth_api_key' => 'sk-unsloth-stored-secret',
			)
		);

		$admin_settings = new WP_MCP_AI_Admin_Settings();
		$sanitized      = $admin_settings->sanitize_settings(
			array(
				'unsloth_api_key' => WP_MCP_AI_Admin_Settings_Base::MASKED_SECRET_PLACEHOLDER,
			)
		);

		$this->assertSame( 'sk-unsloth-stored-secret', $sanitized['unsloth_api_key'] );
	}

	/**
	 * Connector definitions include unsloth.
	 */
	public function test_connector_definitions_include_unsloth() {
		$method = new ReflectionMethod( 'WP_MCP_AI_Admin_Settings', 'get_connector_definitions' );
		$method->setAccessible( true );
		$definitions = $method->invoke( null );

		$this->assertArrayHasKey( 'unsloth', $definitions );
		$connector = $definitions['unsloth'];

		$this->assertArrayHasKey( 'label', $connector );
		$this->assertArrayHasKey( 'required_options', $connector );
		$this->assertContains( 'unsloth_endpoint_url', $connector['required_options'] );
		$this->assertContains( 'unsloth_api_key', $connector['required_options'] );
		$this->assertArrayHasKey( 'fields', $connector );
		$this->assertArrayHasKey( 'unsloth_endpoint_url', $connector['fields'] );
		$this->assertArrayHasKey( 'unsloth_api_key', $connector['fields'] );
	}

	/**
	 * Providers section fields and subtab are wired.
	 */
	public function test_providers_section_fields_and_subtab() {
		$section = new WP_MCP_AI_Section_Providers();
		$fields  = $section->get_fields();

		$this->assertArrayHasKey( 'enable_unsloth', $fields );
		$this->assertSame( 'checkbox', $fields['enable_unsloth']['type'] );

		$this->assertArrayHasKey( 'unsloth_endpoint_url', $fields );
		$this->assertSame( 'url', $fields['unsloth_endpoint_url']['type'] );
		$this->assertSame( 'http://127.0.0.1:8888', $fields['unsloth_endpoint_url']['placeholder'] );

		$this->assertArrayHasKey( 'unsloth_model', $fields );
		$this->assertSame( 'text', $fields['unsloth_model']['type'] );

		$this->assertArrayHasKey( 'unsloth_api_key', $fields );
		$this->assertSame( 'password', $fields['unsloth_api_key']['type'] );

		$this->assertArrayHasKey( 'unsloth_thinking_mode', $fields );
		$this->assertSame( 'select', $fields['unsloth_thinking_mode']['type'] );
		$this->assertSame( array( 'auto', 'on', 'off' ), array_keys( $fields['unsloth_thinking_mode']['options'] ) );

		// Subtab group.
		$reflection = new ReflectionClass( $section );
		$method     = $reflection->getMethod( 'get_subtab_groups' );
		$method->setAccessible( true );
		$groups = $method->invoke( $section );

		$this->assertArrayHasKey( 'unsloth', $groups );
		$this->assertSame( 'Unsloth (Local)', $groups['unsloth']['label'] );
		$this->assertSame(
			array( 'enable_unsloth', 'unsloth_endpoint_url', 'unsloth_model', 'unsloth_api_key', 'unsloth_thinking_mode' ),
			$groups['unsloth']['fields']
		);
	}

	/**
	 * Section validation accepts a valid URL and rejects a malformed one.
	 */
	public function test_providers_section_validate_unsloth_url() {
		$section = new WP_MCP_AI_Section_Providers();

		$valid = $section->validate(
			array( 'unsloth_endpoint_url' => 'http://127.0.0.1:8888' )
		);
		$this->assertIsArray( $valid );
		$this->assertSame( 'http://127.0.0.1:8888', $valid['unsloth_endpoint_url'] );

		$invalid = $section->validate(
			array( 'unsloth_endpoint_url' => 'not a url' )
		);
		$this->assertWPError( $invalid );
	}

	/**
	 * Legacy renderers mask the key and escape values.
	 */
	public function test_legacy_renderers_mask_key_and_escape_values() {
		$secret = 'sk-unsloth-legacy-secret';
		update_option(
			WP_MCP_AI_Admin_Settings::OPTION_NAME,
			array(
				'unsloth_endpoint_url'  => 'http://127.0.0.1:8888',
				'unsloth_model'         => 'gemma-4-26B-A4B-it-GGUF',
				'unsloth_api_key'       => $secret,
				'unsloth_thinking_mode' => 'off',
			)
		);
		WP_MCP_AI_Admin_Settings::reset_settings_cache();

		$admin_settings = new WP_MCP_AI_Admin_Settings();

		ob_start();
		$admin_settings->render_unsloth_api_key_field();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'type="password"', $output );
		$this->assertStringContainsString( 'value="' . WP_MCP_AI_Admin_Settings_Base::MASKED_SECRET_PLACEHOLDER . '"', $output );
		$this->assertStringNotContainsString( $secret, $output );

		ob_start();
		$admin_settings->render_unsloth_endpoint_url_field();
		$endpoint_html = ob_get_clean();
		$this->assertStringContainsString( 'value="http://127.0.0.1:8888"', $endpoint_html );
		$this->assertStringContainsString( 'wp-mcp-ai-test-unsloth-connection', $endpoint_html );

		ob_start();
		$admin_settings->render_unsloth_model_field();
		$model_html = ob_get_clean();
		$this->assertStringContainsString( 'value="gemma-4-26B-A4B-it-GGUF"', $model_html );
		$this->assertStringContainsString( 'wp-mcp-ai-fetch-unsloth-models', $model_html );

		ob_start();
		$admin_settings->render_unsloth_thinking_mode_field();
		$thinking_html = ob_get_clean();
		$this->assertStringContainsString( '<select', $thinking_html );
		$this->assertStringContainsString( 'value="off"', $thinking_html );
		$this->assertStringContainsString( "selected='selected'", $thinking_html );
	}

	/**
	 * Priority list sanitiser accepts unsloth.
	 */
	public function test_priority_list_sanitiser_accepts_unsloth() {
		$section = new WP_MCP_AI_Section_Providers();
		$method  = new ReflectionMethod( $section, 'sanitize_provider_priority_list' );
		$method->setAccessible( true );

		$result = $method->invoke( $section, array( 'unsloth', 'openai', 'unsloth', 'invalid-provider' ) );

		$this->assertContains( 'unsloth', $result );
		$this->assertSame( 'unsloth', $result[0] );
		$this->assertContains( 'openai', $result );
		$this->assertNotContains( 'invalid-provider', $result );
		$this->assertSame( array_unique( $result ), array_values( array_unique( $result ) ) );
	}

	/**
	 * Custom filter default URL is applied to the endpoint field default.
	 */
	public function test_custom_filter_default_unsloth_endpoint_url() {
		add_filter(
			'wp_mcp_ai_default_unsloth_endpoint_url',
			function () {
				return 'http://custom.unsloth:8899';
			}
		);

		try {
			$section = new WP_MCP_AI_Section_Providers();
			$fields  = $section->get_fields();
			$this->assertSame( 'http://custom.unsloth:8899', $fields['unsloth_endpoint_url']['default'] );
		} finally {
			remove_all_filters( 'wp_mcp_ai_default_unsloth_endpoint_url' );
		}
	}
}
