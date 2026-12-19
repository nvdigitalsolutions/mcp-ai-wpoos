<?php
/**
 * Sweep regression assertions for Unsloth across provider list surfaces.
 *
 * Covers model-config provider slugs, REST validation, cost calculator, CLI
 * maps, logger event types, model-integrity self-hosted handling, activation
 * env-key detection and the professional selector allowlist.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Test class for Unsloth provider list surfaces.
 *
 * @group unsloth
 */
class WP_MCP_AI_Unsloth_Provider_Lists_Tests extends WP_UnitTestCase {

	/**
	 * Previous UNSLOTH_API_KEY environment value.
	 *
	 * @var string|false
	 */
	protected $previous_env = false;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->previous_env = getenv( 'UNSLOTH_API_KEY' );
		putenv( 'UNSLOTH_API_KEY' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Isolates provider-list tests from ambient env keys.

		delete_option( WP_MCP_AI_Admin_Settings::OPTION_NAME );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		remove_all_filters( 'wp_mcp_ai_provider_endpoint' );

		if ( false === $this->previous_env || null === $this->previous_env ) {
			putenv( 'UNSLOTH_API_KEY' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Restores the environment variable.
		} else {
			putenv( 'UNSLOTH_API_KEY=' . $this->previous_env ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Restores the environment variable.
		}

		delete_option( WP_MCP_AI_Admin_Settings::OPTION_NAME );
		delete_option( 'wp_mcp_ai_unsloth_api_key' );
		delete_option( 'wp_mcp_ai_env_keys_checked' );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();

		parent::tearDown();
	}

	/**
	 * Model config provider slugs include unsloth alongside catalogue providers.
	 */
	public function test_model_config_provider_slugs_include_unsloth() {
		$slugs = WP_MCP_AI_Model_Config::get_all_provider_slugs();

		$this->assertIsArray( $slugs );
		$this->assertContains( 'unsloth', $slugs );
		$this->assertContains( 'openai', $slugs );

		$sorted = $slugs;
		sort( $sorted );
		$this->assertSame( $sorted, $slugs, 'Provider slugs should be sorted.' );

		$this->assertSame( 1, count( array_keys( $slugs, 'unsloth', true ) ), 'unsloth must appear exactly once.' );
	}

	/**
	 * The REST validator accepts unsloth and falls back to openai for unknown providers.
	 */
	public function test_rest_validator_accepts_unsloth_provider() {
		$validator = new WP_MCP_AI_REST_Validator();

		$options = $validator->sanitize_options( array( 'provider' => 'unsloth' ), array() );
		$this->assertSame( 'unsloth', $options['provider'] );

		$fallback = $validator->sanitize_options( array( 'provider' => 'not_a_real_provider' ), array() );
		$this->assertSame( 'openai', $fallback['provider'] );
	}

	/**
	 * Cost calculator treats Unsloth as zero-cost local inference.
	 */
	public function test_cost_calculator_unsloth_is_zero_cost() {
		$this->assertSame( 0.0, (float) WP_MCP_AI_Cost_Calculator::calculate_cost( 'unsloth', 'unsloth/gemma-3-27b-it-GGUF', 10000, 5000 ) );
		$this->assertSame( 0.0, (float) WP_MCP_AI_Cost_Calculator::calculate_cost( 'unsloth', 'default', 1000, 1000 ) );

		$pricing = WP_MCP_AI_Cost_Calculator::get_model_pricing( 'unsloth', 'any-model-id' );
		$this->assertIsArray( $pricing );
		$this->assertSame( 0.0, (float) $pricing['input'] );
		$this->assertSame( 0.0, (float) $pricing['output'] );
	}

	/**
	 * The CLI provider command labels and client maps include Unsloth.
	 *
	 * The command class only loads under WP_CLI, so assert on the source
	 * (matching tests/test-wp-cli-command-tree.php).
	 */
	public function test_cli_provider_maps_include_unsloth() {
		$path = WP_MCP_AI_PATH . 'includes/cli/class-wp-mcp-ai-cli-provider-command.php';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local plugin file for assertion.
		$source = (string) file_get_contents( $path );

		$this->assertStringContainsString( "'unsloth'      => 'Unsloth (Local AI)'", $source );
		$this->assertStringContainsString( "'unsloth'      => 'WP_MCP_AI_Unsloth_Client'", $source );
		$this->assertTrue( class_exists( 'WP_MCP_AI_Unsloth_Client' ) );
	}

	/**
	 * The logger granular settings accept Unsloth API event types.
	 */
	public function test_logger_accepts_unsloth_event_types() {
		update_option(
			WP_MCP_AI_Admin_Settings::OPTION_NAME,
			array(
				'enable_logging'     => true,
				'enable_api_logging' => true,
			)
		);
		WP_MCP_AI_Admin_Settings::reset_settings_cache();

		$reflection = new ReflectionClass( 'WP_MCP_AI_Logger' );
		$method     = $reflection->getMethod( 'should_log_event_type' );
		$method->setAccessible( true );

		$this->assertTrue( $method->invoke( null, 'unsloth_request' ) );
		$this->assertTrue( $method->invoke( null, 'unsloth_response' ) );
		$this->assertTrue( $method->invoke( null, 'unsloth_completion_request' ) );
		$this->assertTrue( $method->invoke( null, 'unsloth_completion_response' ) );
	}

	/**
	 * Model integrity verifier treats Unsloth as self-hosted for TLS policy.
	 */
	public function test_model_integrity_verifier_treats_unsloth_as_self_hosted() {
		$reflection = new ReflectionClass( 'WP_MCP_AI_Model_Integrity_Verifier' );
		$method     = $reflection->getMethod( 'verify_endpoint_tls' );
		$method->setAccessible( true );

		// No endpoint configured — deferred.
		$this->assertTrue( $method->invoke( null, 'unsloth' ) );

		// Plain HTTP on a non-localhost host is rejected.
		add_filter(
			'wp_mcp_ai_provider_endpoint',
			static function ( $endpoint, $provider ) {
				return 'unsloth' === $provider ? 'http://192.168.1.42:8888' : $endpoint;
			},
			10,
			2
		);

		$result = $method->invoke( null, 'unsloth' );
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_endpoint_not_https', $result->get_error_code() );

		// HTTPS on a non-localhost host is accepted.
		remove_all_filters( 'wp_mcp_ai_provider_endpoint' );
		add_filter(
			'wp_mcp_ai_provider_endpoint',
			static function ( $endpoint, $provider ) {
				return 'unsloth' === $provider ? 'https://unsloth.example.com:8888' : $endpoint;
			},
			10,
			2
		);

		$this->assertTrue( $method->invoke( null, 'unsloth' ) );

		// Localhost over HTTP is accepted.
		remove_all_filters( 'wp_mcp_ai_provider_endpoint' );
		add_filter(
			'wp_mcp_ai_provider_endpoint',
			static function ( $endpoint, $provider ) {
				return 'unsloth' === $provider ? 'http://127.0.0.1:8888' : $endpoint;
			},
			10,
			2
		);

		$this->assertTrue( $method->invoke( null, 'unsloth' ) );
	}

	/**
	 * Activation environment detection maps UNSLOTH_API_KEY to the setting key.
	 */
	public function test_activation_env_map_detects_unsloth_api_key() {
		if ( ! function_exists( 'wp_mcp_ai_auto_detect_env_keys' ) ) {
			require_once WP_MCP_AI_PATH . 'includes/bootstrap/activation.php';
		}

		putenv( 'UNSLOTH_API_KEY=sk-unsloth-from-env' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Exercises activation env-key detection.
		delete_option( 'wp_mcp_ai_env_keys_checked' );
		delete_option( 'wp_mcp_ai_settings' );
		delete_option( 'wp_mcp_ai_unsloth_api_key' );

		wp_mcp_ai_auto_detect_env_keys();

		$settings = get_option( 'wp_mcp_ai_settings', array() );
		$this->assertArrayHasKey( 'unsloth_api_key', $settings );
		$this->assertSame( 'sk-unsloth-from-env', $settings['unsloth_api_key'] );
	}

	/**
	 * The professional selector allowlist includes Unsloth with its local label.
	 */
	public function test_professional_selector_allowlist_includes_unsloth() {
		$reflection = new ReflectionClass( 'WP_MCP_AI_Professional_Selector_Shortcode' );
		$instance   = $reflection->newInstanceWithoutConstructor();
		$method     = $reflection->getMethod( 'get_available_providers' );
		$method->setAccessible( true );

		$providers = $method->invoke( $instance );

		$this->assertArrayHasKey( 'unsloth', $providers );
		$this->assertStringContainsString( 'Unsloth', $providers['unsloth'] );
	}
}
