<?php
/**
 * Tests for the [nvoos_docs_assistant] shortcode and nvoos/docs-assistant
 * block (0.11.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.11.0
 */

/**
 * Tests for the [nvoos_docs_assistant] shortcode and nvoos/docs-assistant block (0.11.0).
 */
class Test_Docs_Hub_Assistant_Shortcode extends WP_UnitTestCase {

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
			'includes/block/class-nvoos-docs-hub-block.php',
			'includes/block/class-nvoos-docs-hub-assistant-block.php',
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
		wp_set_current_user( 0 );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		delete_option( NV_oOS_Docs_Hub_Assistant_Settings::KEY_OPTION );
		parent::tearDown();
	}

	/**
	 * Enable assistant.
	 *
	 * @param mixed $overrides Parameter.
	 */
	private function enable_assistant( $overrides = array() ) {
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'assistant_mode'     => 'byok',
					'assistant_provider' => 'ollama',
				),
				$overrides
			)
		);
	}

	/**
	 * Test that shortcode is registered.
	 */
	public function test_shortcode_is_registered() {
		NV_oOS_Docs_Hub_Shortcode::register();
		$this->assertTrue( shortcode_exists( 'nvoos_docs_assistant' ) );
		$this->assertTrue( shortcode_exists( 'nvoos_docs' ) );
	}

	/**
	 * Test that shortcode returns empty when assistant disabled.
	 */
	public function test_shortcode_returns_empty_when_assistant_disabled() {
		$output = NV_oOS_Docs_Hub_Shortcode::render_assistant( array() );
		$this->assertSame( '', $output );
	}

	/**
	 * Test that shortcode renders mount when enabled.
	 */
	public function test_shortcode_renders_mount_when_enabled() {
		$this->enable_assistant(
			array(
				'assistant_starter_questions' => "How do I install?\nHow do I update?",
			)
		);
		$output = NV_oOS_Docs_Hub_Shortcode::render_assistant(
			array(
				'theme'         => 'dark',
				'show_starters' => 'false',
			)
		);

		$this->assertStringContainsString( 'nvoos-docs-hub-assistant-root', $output );
		$this->assertStringContainsString( 'data-theme="dark"', $output );
		$this->assertStringContainsString( 'data-show-starters="false"', $output );
		$this->assertStringContainsString( 'role="region"', $output );
		$this->assertStringContainsString( 'data-config="', $output );

		$this->assertSame( 1, preg_match( '/data-config="([^"]*)"/', $output, $m ) );
		$config = json_decode( html_entity_decode( $m[1], ENT_QUOTES ), true );
		$this->assertTrue( $config['assistant_enabled'] );
		$this->assertSame( array( 'How do I install?', 'How do I update?' ), $config['assistant_starters'] );
	}

	/**
	 * Test that shortcode multiple instances get unique ids.
	 */
	public function test_shortcode_multiple_instances_get_unique_ids() {
		$this->enable_assistant();
		$first  = NV_oOS_Docs_Hub_Shortcode::render_assistant( array() );
		$second = NV_oOS_Docs_Hub_Shortcode::render_assistant( array() );
		$this->assertStringContainsString( 'nvoos-docs-hub-assistant-root-', $first );
		$this->assertStringContainsString( 'nvoos-docs-hub-assistant-root-', $second );
		$this->assertNotSame(
			preg_replace( '/data-config="[^"]*"/', '', $first ),
			preg_replace( '/data-config="[^"]*"/', '', $second )
		);
	}

	/**
	 * Test that shortcode sanitizes attributes.
	 */
	public function test_shortcode_sanitizes_attributes() {
		$this->enable_assistant();
		$output = NV_oOS_Docs_Hub_Shortcode::render_assistant(
			array(
				'theme'         => '<script>alert(1)</script>',
				'show_starters' => 'maybe',
			)
		);
		$this->assertStringNotContainsString( '<script>', $output );
		$this->assertStringContainsString( 'data-theme="auto"', $output );
		$this->assertStringContainsString( 'data-show-starters="false"', $output );
	}

	/**
	 * Test that shortcode does not leak the api key.
	 */
	public function test_shortcode_does_not_leak_the_api_key() {
		$this->enable_assistant(
			array(
				'assistant_provider' => 'openai_compat',
			)
		);
		NV_oOS_Docs_Hub_Assistant_Settings::save_api_key( 'sk-shortcode-secret-9876' );
		$output = NV_oOS_Docs_Hub_Shortcode::render_assistant( array() );
		$this->assertStringNotContainsString( 'sk-shortcode-secret-9876', $output );
	}

	/**
	 * Test that build config assistant defaults when disabled.
	 */
	public function test_build_config_assistant_defaults_when_disabled() {
		$config = NV_oOS_Docs_Hub_Shortcode::build_config();
		$this->assertFalse( $config['assistant_enabled'] );
		$this->assertSame( array(), $config['assistant_starters'] );
		$this->assertSame( '', $config['assistant_support_email'] );
		$this->assertSame( '', $config['assistant_support_url'] );
	}

	/**
	 * Test that assistant block renders via shortcode.
	 */
	public function test_assistant_block_renders_via_shortcode() {
		$this->enable_assistant();
		$enabled = NV_oOS_Docs_Hub_Assistant_Block::render(
			array(
				'theme'         => 'light',
				'show_starters' => 'true',
			)
		);
		$this->assertStringContainsString( 'nvoos-docs-hub-assistant-root', $enabled );
		$this->assertStringContainsString( 'data-theme="light"', $enabled );
		$this->assertStringContainsString( 'data-show-starters="true"', $enabled );

		$this->assertTrue( (bool) preg_match( '/<div[^>]+class="[^"]*nvoos-docs-hub-assistant-root/', $enabled ) );
	}

	/**
	 * Test that assistant block empty when disabled.
	 */
	public function test_assistant_block_empty_when_disabled() {
		$this->assertSame( '', NV_oOS_Docs_Hub_Assistant_Block::render( array() ) );
	}
}
