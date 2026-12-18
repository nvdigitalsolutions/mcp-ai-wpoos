<?php
/**
 * Tests for AI assistant settings, secret storage and readiness (0.11.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.11.0
 */

/**
 * Tests for AI assistant settings, secret storage and readiness (0.11.0).
 */
class Test_Docs_Hub_Assistant_Settings extends WP_UnitTestCase {

	/**
	 * Set up the test environment.
	 */
	public function setUp(): void {
		parent::setUp();
		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '0.11.0' );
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
		foreach ( array(
			'includes/class-nvoos-docs-hub-plugin.php',
			'includes/class-nvoos-docs-hub-rate-limiter.php',
			'includes/class-nvoos-docs-hub-llms.php',
			'includes/assistant/interface-nvoos-docs-hub-assistant-provider.php',
			'includes/assistant/class-nvoos-docs-hub-assistant-settings.php',
			'includes/shortcode/class-nvoos-docs-hub-shortcode.php',
			'includes/admin/class-nvoos-docs-hub-settings.php',
		) as $file ) {
			require_once NVOOS_DOCS_HUB_PATH . $file;
		}
		wp_set_current_user( 0 );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		delete_option( NV_oOS_Docs_Hub_Assistant_Settings::KEY_OPTION );
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		remove_all_filters( 'nvoos_docs_hub_assistant_nvoos_available' );
		wp_set_current_user( 0 );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		delete_option( NV_oOS_Docs_Hub_Assistant_Settings::KEY_OPTION );
		parent::tearDown();
	}

	/**
	 * Test that defaults are off and not ready.
	 */
	public function test_defaults_are_off_and_not_ready() {
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		$this->assertSame( 'off', $settings['assistant_mode'] );
		$this->assertSame( 'openai_compat', $settings['assistant_provider'] );
		$this->assertSame( 700, $settings['assistant_max_tokens'] );
		$this->assertSame( 0, $settings['assistant_daily_request_cap'] );
		$this->assertSame( 30, $settings['assistant_timeout'] );
		$this->assertFalse( $settings['analytics_store_questions'] );
		$this->assertFalse( NV_oOS_Docs_Hub_Assistant_Settings::is_ready() );
		$this->assertFalse( NV_oOS_Docs_Hub_Assistant_Settings::is_enabled() );
		$this->assertSame( '', NV_oOS_Docs_Hub_Assistant_Settings::get_api_key() );
		$this->assertSame( 'none', NV_oOS_Docs_Hub_Assistant_Settings::get_api_key_source() );
	}

	/**
	 * Test that sanitize fields validates and clamps.
	 */
	public function test_sanitize_fields_validates_and_clamps() {
		$long = str_repeat( 'a', 300 );
		$out  = NV_oOS_Docs_Hub_Assistant_Settings::sanitize_fields(
			array(
				'assistant_mode'              => 'bogus',
				'assistant_provider'          => 'nope',
				'assistant_model'             => '  ' . $long,
				'assistant_base_url'          => 'http://api.example.com/v1',
				'assistant_starter_questions' => "First question\n\n" . $long . "\nThree\nFour\nFive\nSix\nSeven\nEight",
				'assistant_support_email'     => 'not-an-email',
				'assistant_support_url'       => 'ftp://example.com/help',
				'assistant_max_tokens'        => '99999',
				'assistant_daily_request_cap' => '999999',
				'assistant_timeout'           => '1',
				'analytics_store_questions'   => '1',
			)
		);

		$this->assertSame( 'off', $out['assistant_mode'] );
		$this->assertSame( 'openai_compat', $out['assistant_provider'] );
		$this->assertSame( 200, strlen( $out['assistant_model'] ) );
		$this->assertSame( '', $out['assistant_base_url'] );
		$this->assertSame( '', $out['assistant_support_email'] );
		$this->assertSame( '', $out['assistant_support_url'] );
		$this->assertSame( 2000, $out['assistant_max_tokens'] );
		$this->assertSame( 100000, $out['assistant_daily_request_cap'] );
		$this->assertSame( 30, $out['assistant_timeout'] );
		$this->assertTrue( $out['analytics_store_questions'] );

		$lines = explode( "\n", $out['assistant_starter_questions'] );
		$this->assertCount( 6, $lines );
		$this->assertSame( 'First question', $lines[0] );
		$this->assertSame( 160, strlen( $lines[1] ) );

		$ok = NV_oOS_Docs_Hub_Assistant_Settings::sanitize_fields(
			array(
				'assistant_base_url'    => 'https://api.openai.com/v1/',
				'assistant_timeout'     => '500',
				'assistant_max_tokens'  => '5',
				'assistant_support_url' => 'https://example.com/help',
			)
		);
		$this->assertSame( 'https://api.openai.com/v1', $ok['assistant_base_url'] );
		$this->assertSame( 120, $ok['assistant_timeout'] );
		$this->assertSame( 700, $ok['assistant_max_tokens'] );
		$this->assertSame( 'https://example.com/help', $ok['assistant_support_url'] );

		// Loopback HTTP is allowed for local models.
		$loop = NV_oOS_Docs_Hub_Assistant_Settings::sanitize_base_url( 'http://127.0.0.1:11434/' );
		$this->assertSame( 'http://127.0.0.1:11434', $loop );
		$this->assertSame( '', NV_oOS_Docs_Hub_Assistant_Settings::sanitize_base_url( 'https://user:pass@api.example.com/v1' ) );
	}

	/**
	 * Test that api key preserved masked and cleared.
	 */
	public function test_api_key_preserved_masked_and_cleared() {
		$out = NV_oOS_Docs_Hub_Assistant_Settings::sanitize_fields(
			array(
				'assistant_mode'     => 'byok',
				'assistant_provider' => 'openai_compat',
				'assistant_api_key'  => ' sk-secret-abcd1234 ',
			)
		);
		$this->assertSame( 'byok', $out['assistant_mode'] );
		$this->assertArrayNotHasKey( 'assistant_api_key', $out );
		$this->assertSame( 'sk-secret-abcd1234', get_option( NV_oOS_Docs_Hub_Assistant_Settings::KEY_OPTION ) );
		$this->assertSame( 'sk-secret-abcd1234', NV_oOS_Docs_Hub_Assistant_Settings::get_api_key() );
		$this->assertSame( 'option', NV_oOS_Docs_Hub_Assistant_Settings::get_api_key_source() );
		$this->assertSame( '••••1234', NV_oOS_Docs_Hub_Assistant_Settings::mask_key( 'sk-secret-abcd1234' ) );
		$this->assertSame( '••••', NV_oOS_Docs_Hub_Assistant_Settings::mask_key( 'abc' ) );

		// Empty input preserves the existing key.
		NV_oOS_Docs_Hub_Assistant_Settings::sanitize_fields(
			array(
				'assistant_mode'    => 'byok',
				'assistant_api_key' => '',
			)
		);
		$this->assertSame( 'sk-secret-abcd1234', get_option( NV_oOS_Docs_Hub_Assistant_Settings::KEY_OPTION ) );

		// Clear checkbox removes it.
		NV_oOS_Docs_Hub_Assistant_Settings::sanitize_fields(
			array(
				'assistant_mode'          => 'byok',
				'assistant_api_key_clear' => '1',
			)
		);
		$this->assertFalse( get_option( NV_oOS_Docs_Hub_Assistant_Settings::KEY_OPTION ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_Assistant_Settings::get_api_key() );
	}

	/**
	 * Test that api key option is not autoloaded or in settings.
	 */
	public function test_api_key_option_is_not_autoloaded_or_in_settings() {
		NV_oOS_Docs_Hub_Assistant_Settings::save_api_key( 'sk-test-9999' );
		$alloptions = wp_load_alloptions();
		$this->assertArrayNotHasKey( NV_oOS_Docs_Hub_Assistant_Settings::KEY_OPTION, $alloptions );

		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		$this->assertArrayNotHasKey( 'assistant_api_key', $settings );
		$this->assertStringNotContainsString( 'sk-test-9999', wp_json_encode( $settings ) );
	}

	/**
	 * Test that nvoos mode unavailable falls back to off.
	 */
	public function test_nvoos_mode_unavailable_falls_back_to_off() {
		add_filter( 'nvoos_docs_hub_assistant_nvoos_available', '__return_false' );
		$this->assertFalse( NV_oOS_Docs_Hub_Assistant_Settings::is_nvoos_available() );
		$out = NV_oOS_Docs_Hub_Assistant_Settings::sanitize_fields( array( 'assistant_mode' => 'nvoos' ) );
		$this->assertSame( 'off', $out['assistant_mode'] );
		$mode = NV_oOS_Docs_Hub_Assistant_Settings::get_mode( array( 'assistant_mode' => 'nvoos' ) );
		$this->assertSame( 'off', $mode );
		remove_filter( 'nvoos_docs_hub_assistant_nvoos_available', '__return_false' );
	}

	/**
	 * Test that nvoos mode selectable when available.
	 */
	public function test_nvoos_mode_selectable_when_available() {
		add_filter( 'nvoos_docs_hub_assistant_nvoos_available', '__return_true' );
		$out = NV_oOS_Docs_Hub_Assistant_Settings::sanitize_fields( array( 'assistant_mode' => 'nvoos' ) );
		$this->assertSame( 'nvoos', $out['assistant_mode'] );
		$this->assertTrue( NV_oOS_Docs_Hub_Assistant_Settings::is_ready( array( 'assistant_mode' => 'nvoos' ) ) );
		remove_filter( 'nvoos_docs_hub_assistant_nvoos_available', '__return_true' );
	}

	/**
	 * Test that byok readiness rules.
	 */
	public function test_byok_readiness_rules() {
		$base = array(
			'assistant_mode'     => 'byok',
			'assistant_provider' => 'openai_compat',
		);
		$this->assertFalse( NV_oOS_Docs_Hub_Assistant_Settings::is_ready( $base ) );

		NV_oOS_Docs_Hub_Assistant_Settings::save_api_key( 'sk-abc-1234' );
		$this->assertTrue( NV_oOS_Docs_Hub_Assistant_Settings::is_ready( $base ) );

		// Ollama needs no key.
		NV_oOS_Docs_Hub_Assistant_Settings::clear_api_key();
		$ollama = array(
			'assistant_mode'     => 'byok',
			'assistant_provider' => 'ollama',
		);
		$this->assertTrue( NV_oOS_Docs_Hub_Assistant_Settings::is_ready( $ollama ) );
	}

	/**
	 * Test that sanitize settings merges assistant fields.
	 */
	public function test_sanitize_settings_merges_assistant_fields() {
		$sanitized = NV_oOS_Docs_Hub_Settings::sanitize_settings(
			array(
				'enabled'                     => '1',
				'public_access'               => '1',
				'assistant_mode'              => 'byok',
				'assistant_provider'          => 'anthropic',
				'assistant_model'             => 'claude-test',
				'assistant_api_key'           => 'sk-ant-5678',
				'assistant_timeout'           => '45',
				'assistant_starter_questions' => "How do I install?\nWhere are the logs?",
			)
		);
		$this->assertSame( 'byok', $sanitized['assistant_mode'] );
		$this->assertSame( 'anthropic', $sanitized['assistant_provider'] );
		$this->assertSame( 'claude-test', $sanitized['assistant_model'] );
		$this->assertSame( 45, $sanitized['assistant_timeout'] );
		$this->assertSame( "How do I install?\nWhere are the logs?", $sanitized['assistant_starter_questions'] );
		$this->assertArrayNotHasKey( 'assistant_api_key', $sanitized );
		$this->assertSame( 'sk-ant-5678', get_option( NV_oOS_Docs_Hub_Assistant_Settings::KEY_OPTION ) );
	}

	/**
	 * Test that render api key field never echoes raw key.
	 */
	public function test_render_api_key_field_never_echoes_raw_key() {
		NV_oOS_Docs_Hub_Assistant_Settings::save_api_key( 'sk-secret-abcd1234' );
		ob_start();
		NV_oOS_Docs_Hub_Settings::render_assistant_api_key();
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'sk-secret-abcd1234', $html );
		$this->assertStringContainsString( '••••1234', $html );
		$this->assertStringContainsString( 'type="password"', $html );
		$this->assertStringContainsString( 'assistant_api_key', $html );
		$this->assertStringContainsString( 'Clear the saved API key', $html );
		$this->assertStringContainsString( 'value=""', $html );
	}

	/**
	 * Test that build config never localizes the key.
	 */
	public function test_build_config_never_localizes_the_key() {
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'assistant_mode'              => 'byok',
					'assistant_provider'          => 'openai_compat',
					'assistant_starter_questions' => "How do I install?\nHow do I update?",
					'assistant_support_email'     => 'help@example.org',
					'assistant_support_url'       => 'https://example.org/support',
				)
			)
		);
		NV_oOS_Docs_Hub_Assistant_Settings::save_api_key( 'sk-config-secret-4321' );

		$config = NV_oOS_Docs_Hub_Shortcode::build_config();
		$json   = wp_json_encode( $config );

		$this->assertTrue( $config['assistant_enabled'] );
		$this->assertSame( array( 'How do I install?', 'How do I update?' ), $config['assistant_starters'] );
		$this->assertSame( 'help@example.org', $config['assistant_support_email'] );
		$this->assertSame( 'https://example.org/support', $config['assistant_support_url'] );
		$this->assertStringNotContainsString( 'sk-config-secret-4321', $json );
	}
}
