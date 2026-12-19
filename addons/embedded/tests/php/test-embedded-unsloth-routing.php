<?php
/**
 * Tests for Unsloth backend routing, classification and UI integration.
 *
 * @package NV_oOS_Embedded
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   Proprietary
 */

/**
 * Test Unsloth routing across the embedded addon and base/Pro integrations.
 *
 * @group embedded-unsloth
 */
class Test_Embedded_Unsloth_Routing extends WP_UnitTestCase {

	/**
	 * Load the embedded addon once.
	 */
	private static function load_embedded_addon() {
		if ( ! class_exists( 'NV_oOS_Embedded' ) ) {
			require_once dirname( __DIR__, 2 ) . '/nvoos-embedded.php';
		}
	}

	/**
	 * Replace the backend registry singleton.
	 */
	private static function reset_registry() {
		$reflection = new ReflectionClass( 'NV_oOS_Embedded_Backend_Registry' );
		$property   = $reflection->getProperty( 'instance' );
		$property->setAccessible( true );
		$property->setValue( null, null );
	}

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		self::load_embedded_addon();
		self::reset_registry();

		delete_option( 'wp_mcp_ai_settings' );
		delete_option( 'nvoos_embedded_settings' );
		delete_transient( 'wp_mcp_ai_unsloth_models' );
		delete_transient( 'wp_mcp_ai_unsloth_connectivity' );
		$this->reset_caches();

		// Simulate the hook registration performed in on_plugins_loaded().
		add_filter( 'wp_mcp_ai_is_embedded_server_model', array( 'NV_oOS_Embedded', 'is_embedded_server_model' ), 10, 2 );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		remove_filter( 'wp_mcp_ai_is_embedded_server_model', array( 'NV_oOS_Embedded', 'is_embedded_server_model' ), 10 );

		delete_option( 'wp_mcp_ai_settings' );
		delete_option( 'nvoos_embedded_settings' );
		delete_transient( 'wp_mcp_ai_unsloth_models' );
		delete_transient( 'wp_mcp_ai_unsloth_connectivity' );
		$this->reset_caches();

		unset( $_POST['subtab_pro_providers'] );

		self::reset_registry();

		parent::tearDown();
	}

	/**
	 * Clear settings and credential caches.
	 */
	private function reset_caches() {
		if ( class_exists( 'WP_MCP_AI_Admin_Settings' ) ) {
			WP_MCP_AI_Admin_Settings::reset_settings_cache();
		}
		if ( class_exists( 'WP_MCP_AI_Credential_Resolver' ) ) {
			WP_MCP_AI_Credential_Resolver::clear_cache();
		}
	}

	/**
	 * Update base settings and reset caches.
	 *
	 * @param array $settings Settings.
	 */
	private function set_settings( array $settings ) {
		update_option( 'wp_mcp_ai_settings', $settings );
		$this->reset_caches();
	}

	/**
	 * Update embedded addon settings and reset caches.
	 *
	 * @param array $settings Settings.
	 */
	private function set_embedded_settings( array $settings ) {
		update_option( 'nvoos_embedded_settings', $settings );
		$this->reset_caches();
	}

	/**
	 * Build a stub backend implementing the interface.
	 *
	 * @param string $slug      Backend slug.
	 * @param bool   $available Availability.
	 * @return NV_oOS_Embedded_LLM_Backend
	 */
	private function make_stub_backend( $slug, $available ) {
		return new class( $slug, $available ) implements NV_oOS_Embedded_LLM_Backend {
			/**
			 * Slug.
			 *
			 * @var string
			 */
			private $slug;

			/**
			 * Availability.
			 *
			 * @var bool
			 */
			private $available;

			/**
			 * Constructor.
			 *
			 * @param string $slug      Slug.
			 * @param bool   $available Availability.
			 */
			public function __construct( $slug, $available ) {
				$this->slug      = $slug;
				$this->available = $available;
			}

			/**
			 * Get slug.
			 *
			 * @return string
			 */
			public function get_slug() {
				return $this->slug;
			}

			/**
			 * Get label.
			 *
			 * @return string
			 */
			public function get_label() {
				return 'Stub ' . $this->slug;
			}

			/**
			 * Get description.
			 *
			 * @return string
			 */
			public function get_description() {
				return 'Stub backend';
			}

			/**
			 * Availability.
			 *
			 * @return bool
			 */
			public function is_available() {
				return $this->available;
			}

			/**
			 * Requirements.
			 *
			 * @return array
			 */
			public function get_requirements() {
				return array();
			}

			/**
			 * Chat completion.
			 *
			 * @param array $messages Messages.
			 * @param array $options  Options.
			 * @return array
			 */
			public function create_chat_completion( array $messages, array $options ) {
				return array(
					'backend' => $this->slug,
					'model'   => isset( $options['model'] ) ? $options['model'] : '',
				);
			}

			/**
			 * Models.
			 *
			 * @return array
			 */
			public function get_available_models() {
				return array();
			}

			/**
			 * Health status.
			 *
			 * @return array
			 */
			public function get_health_status() {
				return array(
					'status'      => 'good',
					'label'       => 'Stub ' . $this->slug,
					'description' => '',
					'test'        => array( 'test' => 'stub_' . $this->slug ),
				);
			}
		};
	}

	/**
	 * Register the real Unsloth backend plus controlled stubs for ordering tests.
	 *
	 * @param bool $server_available Server-side availability.
	 * @param bool $client_available Client-side availability.
	 */
	private function register_order_test_backends( $server_available, $client_available ) {
		self::reset_registry();
		$registry = NV_oOS_Embedded_Backend_Registry::get_instance();
		$registry->register_llm_backend( new NV_oOS_Embedded_Unsloth_Backend() );
		$registry->register_llm_backend( $this->make_stub_backend( 'server_side', $server_available ) );
		$registry->register_llm_backend( $this->make_stub_backend( 'client_side', $client_available ) );
	}

	/**
	 * Configure an available Unsloth provider.
	 *
	 * @param array $overrides Overrides.
	 * @return array Settings.
	 */
	private function configured_unsloth_settings( array $overrides = array() ) {
		return array_merge(
			array(
				'enable_unsloth'       => true,
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test-key',
			),
			$overrides
		);
	}

	/**
	 * Registration includes unsloth when the base client exists.
	 */
	public function test_registration_includes_unsloth_backend() {
		if ( ! class_exists( 'WP_MCP_AI_Unsloth_Client' ) ) {
			$this->markTestSkipped( 'Base Unsloth client class not loaded.' );
		}

		self::reset_registry();
		NV_oOS_Embedded::register_default_backends();

		$registry = NV_oOS_Embedded_Backend_Registry::get_instance();
		$backends = $registry->get_all_llm_backends();

		$this->assertTrue( $registry->has_llm_backend( 'unsloth' ) );
		$this->assertArrayHasKey( 'client_side', $backends );
		$this->assertArrayHasKey( 'server_side', $backends );
		$this->assertArrayHasKey( 'unsloth', $backends );
		$this->assertInstanceOf( 'NV_oOS_Embedded_Unsloth_Backend', $backends['unsloth'] );
	}

	/**
	 * Registration via the nvoos_embedded_backends_init action.
	 */
	public function test_registration_via_backends_init_action() {
		if ( ! class_exists( 'WP_MCP_AI_Unsloth_Client' ) ) {
			$this->markTestSkipped( 'Base Unsloth client class not loaded.' );
		}

		self::reset_registry();
		add_action( 'nvoos_embedded_backends_init', array( 'NV_oOS_Embedded', 'register_default_backends' ) );
		try {
			do_action( 'nvoos_embedded_backends_init' );
		} finally {
			remove_action( 'nvoos_embedded_backends_init', array( 'NV_oOS_Embedded', 'register_default_backends' ) );
		}

		$registry = NV_oOS_Embedded_Backend_Registry::get_instance();
		$this->assertTrue( $registry->has_llm_backend( 'unsloth' ) );
	}

	/**
	 * Explicit selection returns the Unsloth backend when available.
	 */
	public function test_explicit_unsloth_selection_when_available() {
		$this->register_order_test_backends( true, true );
		$this->set_settings( $this->configured_unsloth_settings() );
		$this->set_embedded_settings( array( 'inference_backend' => 'unsloth' ) );

		$registry = NV_oOS_Embedded_Backend_Registry::get_instance();
		$active   = $registry->get_active_llm_backend();

		$this->assertNotNull( $active );
		$this->assertSame( 'unsloth', $active->get_slug() );
	}

	/**
	 * Explicit selection falls through to auto when Unsloth is unavailable.
	 */
	public function test_explicit_unsloth_unavailable_falls_through_to_auto() {
		$this->register_order_test_backends( false, true );
		$this->set_settings( array( 'enable_unsloth' => true ) );
		$this->set_embedded_settings( array( 'inference_backend' => 'unsloth' ) );

		$registry = NV_oOS_Embedded_Backend_Registry::get_instance();
		$active   = $registry->get_active_llm_backend();

		$this->assertNotNull( $active );
		$this->assertSame( 'client_side', $active->get_slug() );
	}

	/**
	 * Auto prefers Unsloth when enabled and available.
	 */
	public function test_auto_prefers_unsloth_when_enabled_and_available() {
		$this->register_order_test_backends( true, true );
		$this->set_settings( $this->configured_unsloth_settings() );
		$this->set_embedded_settings( array( 'inference_backend' => 'auto' ) );

		$registry = NV_oOS_Embedded_Backend_Registry::get_instance();
		$active   = $registry->get_active_llm_backend();

		$this->assertSame( 'unsloth', $active->get_slug() );
	}

	/**
	 * Auto falls back to server_side when Unsloth is disabled or unavailable.
	 */
	public function test_auto_falls_back_to_server_side_when_unsloth_disabled_or_unavailable() {
		$this->register_order_test_backends( true, true );

		// Enabled + configured, but enable_unsloth is false.
		$this->set_settings(
			$this->configured_unsloth_settings( array( 'enable_unsloth' => false ) )
		);
		$this->set_embedded_settings( array( 'inference_backend' => 'auto' ) );

		$registry = NV_oOS_Embedded_Backend_Registry::get_instance();
		$this->assertSame( 'server_side', $registry->get_active_llm_backend()->get_slug() );

		// enable_unsloth true but endpoint missing → Unsloth unavailable.
		$this->set_settings(
			array(
				'enable_unsloth'  => true,
				'unsloth_api_key' => 'sk-unsloth-test-key',
			)
		);
		$this->assertSame( 'server_side', $registry->get_active_llm_backend()->get_slug() );
	}

	/**
	 * Auto falls back to client_side when server-side is unavailable.
	 */
	public function test_auto_falls_back_to_client_side_when_server_unavailable() {
		$this->register_order_test_backends( false, true );
		$this->set_settings( array( 'enable_unsloth' => false ) );
		$this->set_embedded_settings( array( 'inference_backend' => 'auto' ) );

		$registry = NV_oOS_Embedded_Backend_Registry::get_instance();
		$this->assertSame( 'client_side', $registry->get_active_llm_backend()->get_slug() );
	}

	/**
	 * Defensive base-settings fallback when the canonical option is unset/auto.
	 */
	public function test_defensive_base_settings_fallback_for_backend_selection() {
		$this->register_order_test_backends( true, true );

		// Empty canonical settings, mirrored Pro field says unsloth.
		$this->set_settings(
			$this->configured_unsloth_settings( array( 'embedded_inference_backend' => 'unsloth' ) )
		);
		delete_option( 'nvoos_embedded_settings' );
		$this->reset_caches();

		$registry = NV_oOS_Embedded_Backend_Registry::get_instance();
		$this->assertSame( 'unsloth', $registry->get_active_llm_backend()->get_slug() );

		// Canonical value wins over the mirrored field when it is not auto.
		$this->set_embedded_settings( array( 'inference_backend' => 'client_side' ) );
		$this->assertSame( 'client_side', $registry->get_active_llm_backend()->get_slug() );
	}

	/**
	 * Server-side classifier handles Unsloth ids, llama.cpp slugs and WebLLM ids.
	 */
	public function test_server_side_model_classifier() {
		$configured = 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL';
		$cached_id  = 'unsloth/gemma-3-27b-it-GGUF';

		self::reset_registry();
		NV_oOS_Embedded::register_default_backends();

		$this->set_settings(
			$this->configured_unsloth_settings(
				array(
					'unsloth_model' => $configured,
				)
			)
		);
		$this->set_embedded_settings( array( 'inference_backend' => 'unsloth' ) );
		set_transient(
			'wp_mcp_ai_unsloth_models',
			array(
				'models' => array(
					array( 'id' => $cached_id ),
				),
			),
			300
		);

		$this->assertTrue( NV_oOS_Embedded::is_server_side_embedded_model( $configured ) );
		$this->assertTrue( (bool) apply_filters( 'wp_mcp_ai_is_embedded_server_model', false, $configured ) );

		$this->assertTrue( NV_oOS_Embedded::is_server_side_embedded_model( 'default' ) );
		$this->assertTrue( NV_oOS_Embedded::is_server_side_embedded_model( $cached_id ) );

		// llama.cpp GGUF catalogue slug remains server-side.
		$this->assertTrue( NV_oOS_Embedded::is_server_side_embedded_model( 'qwen2-0.5b-instruct-q4_k_m' ) );

		// WebLLM ids are not server-side.
		$this->assertFalse( NV_oOS_Embedded::is_server_side_embedded_model( 'Llama-3.2-1B-Instruct-q4f16_1-MLC' ) );

		// Exact comparison — case-mangled ids do not match.
		$this->assertFalse( NV_oOS_Embedded::is_server_side_embedded_model( strtolower( $configured ) ) );
		$this->assertFalse( NV_oOS_Embedded::is_server_side_embedded_model( '' ) );
	}

	/**
	 * Classifier is false for Unsloth ids when Unsloth is not available.
	 */
	public function test_server_side_classifier_false_when_unsloth_unavailable() {
		self::reset_registry();
		NV_oOS_Embedded::register_default_backends();

		$this->set_settings(
			array(
				'enable_unsloth' => false,
				'unsloth_model'  => 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL',
			)
		);
		$this->set_embedded_settings( array( 'inference_backend' => 'client_side' ) );

		$this->assertFalse( NV_oOS_Embedded::is_server_side_embedded_model( 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL' ) );
		$this->assertFalse( NV_oOS_Embedded::is_server_side_embedded_model( 'default' ) );
	}

	/**
	 * Effective embedded settings expose backend + Unsloth model.
	 */
	public function test_effective_settings_backend_and_model() {
		$this->register_order_test_backends( true, true );

		$this->set_settings(
			$this->configured_unsloth_settings(
				array(
					'unsloth_model'         => 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL',
					'embedded_model'        => 'Llama-3.2-1B-Instruct-q4f16_1-MLC',
					'embedded_server_model' => 'server-model-x',
				)
			)
		);
		$this->set_embedded_settings( array( 'inference_backend' => 'unsloth' ) );

		$effective = WP_MCP_AI_Admin_Settings::get_embedded_provider_effective_settings();
		$this->assertSame( 'unsloth', $effective['backend'] );
		$this->assertSame( 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL', $effective['model'] );

		// Blank unsloth_model resolves to `default`.
		$this->set_settings( $this->configured_unsloth_settings( array( 'unsloth_model' => '' ) ) );
		$effective = WP_MCP_AI_Admin_Settings::get_embedded_provider_effective_settings();
		$this->assertSame( 'unsloth', $effective['backend'] );
		$this->assertSame( 'default', $effective['model'] );

		// Non-Unsloth backend keeps the embedded_model logic (default when unset).
		$this->set_embedded_settings( array( 'inference_backend' => 'client_side' ) );
		$effective = WP_MCP_AI_Admin_Settings::get_embedded_provider_effective_settings();
		$this->assertSame( 'client_side', $effective['backend'] );
		$this->assertSame( WP_MCP_AI_Admin_Settings::DEFAULT_EMBEDDED_MODEL, $effective['model'] );
	}

	/**
	 * Model service lists Unsloth models when active and leaves defaults unchanged otherwise.
	 */
	public function test_model_service_includes_unsloth_models_when_active() {
		if ( ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			$this->markTestSkipped( 'Pro addon not active' );
		}

		$configured = 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL';
		$cached_id  = 'unsloth/gemma-3-27b-it-GGUF';

		self::reset_registry();
		NV_oOS_Embedded::register_default_backends();

		if ( ! class_exists( 'WP_MCP_AI_Model_Service' ) ) {
			require_once WP_MCP_AI_PATH . 'includes/services/class-wp-mcp-ai-model-service.php';
		}

		$service = new WP_MCP_AI_Model_Service();

		// Unsloth not configured/active → no Unsloth entries (existing count unchanged).
		$this->set_settings( array( 'enable_embedded' => true ) );
		$this->set_embedded_settings( array( 'inference_backend' => 'client_side' ) );
		$models = $service->get_models_for_provider( 'embedded' );
		foreach ( array_keys( $models ) as $model_id ) {
			$this->assertStringNotContainsString( '[Unsloth]', $models[ $model_id ] );
		}
		$this->assertArrayNotHasKey( $configured, $models );

		// Unsloth active.
		$this->set_settings(
			$this->configured_unsloth_settings(
				array(
					'unsloth_model' => $configured,
				)
			)
		);
		$this->set_embedded_settings( array( 'inference_backend' => 'unsloth' ) );
		set_transient(
			'wp_mcp_ai_unsloth_models',
			array(
				'models' => array(
					array( 'id' => $cached_id ),
				),
			),
			300
		);

		$models = $service->get_models_for_provider( 'embedded' );
		$this->assertArrayHasKey( $configured, $models );
		$this->assertArrayHasKey( $cached_id, $models );
		$this->assertArrayHasKey( 'default', $models );
		$this->assertStringContainsString( '[Unsloth]', $models[ $configured ] );
		$this->assertStringContainsString( '[Unsloth]', $models[ $cached_id ] );
		$this->assertArrayHasKey( 'Llama-3.2-1B-Instruct-q4f16_1-MLC', $models, 'Existing WebLLM models must remain listed.' );

		$this->assertTrue( $service->validate_model_for_provider( $configured, 'embedded' ) );
		$this->assertWPError( $service->validate_model_for_provider( 'not-a-real-model', 'embedded' ) );

		// Dedicated provider listing.
		$unsloth_models = $service->get_models_for_provider( 'unsloth' );
		$this->assertArrayHasKey( $configured, $unsloth_models );
		$this->assertArrayHasKey( $cached_id, $unsloth_models );
		$this->assertStringContainsString( '[Unsloth]', $unsloth_models[ $configured ] );
	}

	/**
	 * Provider availability lists embedded and unsloth when configured.
	 */
	public function test_available_providers_include_embedded_and_unsloth() {
		if ( ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			$this->markTestSkipped( 'Pro addon not active' );
		}

		self::reset_registry();
		NV_oOS_Embedded::register_default_backends();

		$this->set_settings(
			$this->configured_unsloth_settings(
				array(
					'enable_embedded' => true,
					'unsloth_model'   => '',
				)
			)
		);
		$this->set_embedded_settings( array( 'inference_backend' => 'unsloth' ) );

		$available = WP_MCP_AI_Admin_Settings::get_available_providers();

		$this->assertArrayHasKey( 'embedded', $available );
		$this->assertArrayHasKey( 'unsloth', $available );
		$this->assertSame( 'Unsloth (Local)', $available['unsloth'] );
	}

	/**
	 * Pro Providers subtab save bridge mirrors embedded_inference_backend.
	 */
	public function test_pro_section_sanitize_bridges_inference_backend() {
		if ( ! class_exists( 'WP_MCP_AI_Section_Pro_Providers' ) ) {
			$this->markTestSkipped( 'Pro addon not active' );
		}

		update_option(
			'nvoos_embedded_settings',
			array(
				'enabled'           => true,
				'enable_voice_mode' => true,
				'inference_backend' => 'auto',
			)
		);

		$section = new WP_MCP_AI_Section_Pro_Providers();

		// Import-mode call (no submitted form): valid value.
		$sanitized = $section->sanitize( array( 'embedded_inference_backend' => 'unsloth' ) );
		$this->assertSame( 'unsloth', $sanitized['embedded_inference_backend'] );

		$stored = get_option( 'nvoos_embedded_settings' );
		$this->assertSame( 'unsloth', $stored['inference_backend'] );
		$this->assertTrue( $stored['enabled'], 'Other embedded settings must be preserved.' );
		$this->assertTrue( $stored['enable_voice_mode'], 'Other embedded settings must be preserved.' );

		// Invalid value falls back to auto.
		$sanitized = $section->sanitize( array( 'embedded_inference_backend' => 'bogus' ) );
		$this->assertSame( 'auto', $sanitized['embedded_inference_backend'] );
		$stored = get_option( 'nvoos_embedded_settings' );
		$this->assertSame( 'auto', $stored['inference_backend'] );

		// Form-submission path.
		$_POST['subtab_pro_providers'] = 'embedded';
		$_POST['wp_mcp_ai_settings']   = array( 'embedded_inference_backend' => 'server_side' );
		$sanitized                     = $section->sanitize( array( 'embedded_inference_backend' => 'server_side' ) );
		$this->assertSame( 'server_side', $sanitized['embedded_inference_backend'] );
		$stored = get_option( 'nvoos_embedded_settings' );
		$this->assertSame( 'server_side', $stored['inference_backend'] );
	}

	/**
	 * Pro status card renders configuration without ever printing the key.
	 */
	public function test_pro_status_card_renders_without_secret() {
		if ( ! class_exists( 'WP_MCP_AI_Section_Pro_Providers' ) ) {
			$this->markTestSkipped( 'Pro addon not active' );
		}

		$secret = 'sk-unsloth-status-card-secret';
		$this->set_settings(
			array(
				'enable_unsloth'       => true,
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_model'        => 'gemma-4-26B-A4B-it-GGUF',
				'unsloth_api_key'      => $secret,
			)
		);
		set_transient(
			'wp_mcp_ai_unsloth_connectivity',
			array(
				'ok'          => true,
				'checked_at'  => time(),
				'model_count' => 2,
			),
			300
		);

		$section = new WP_MCP_AI_Section_Pro_Providers();

		ob_start();
		$section->render_embedded_unsloth_status( array() );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'http://127.0.0.1:8888', $html );
		$this->assertStringContainsString( 'gemma-4-26B-A4B-it-GGUF', $html );
		$this->assertStringContainsString( 'Configured', $html );
		$this->assertStringContainsString( 'subtab=unsloth', $html );
		$this->assertStringContainsString( 'disable-tools', $html );
		$this->assertStringNotContainsString( $secret, $html );

		// Missing configuration state.
		$this->set_settings( array() );
		delete_transient( 'wp_mcp_ai_unsloth_connectivity' );

		ob_start();
		$section->render_embedded_unsloth_status( array() );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'Not configured', $html );
		$this->assertStringContainsString( 'Missing', $html );
		$this->assertStringContainsString( 'Not tested yet', $html );
	}

	/**
	 * Embedded diagnostics card reflects the active Unsloth backend.
	 */
	public function test_embedded_diagnostics_card_shows_unsloth_backend_details() {
		if ( ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			$this->markTestSkipped( 'Pro addon not active' );
		}

		$secret = 'sk-unsloth-diagnostics-card-secret';

		self::reset_registry();
		NV_oOS_Embedded::register_default_backends();

		$this->set_settings(
			$this->configured_unsloth_settings(
				array(
					'unsloth_model'   => 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL',
					'unsloth_api_key' => $secret,
				)
			)
		);
		$this->set_embedded_settings( array( 'inference_backend' => 'unsloth' ) );
		set_transient(
			'wp_mcp_ai_unsloth_connectivity',
			array(
				'ok'         => false,
				'checked_at' => time(),
				'error_code' => 'wp_mcp_ai_unsloth_unauthorized',
			),
			300
		);

		ob_start();
		WP_MCP_AI_Provider_Diagnostics::render_page();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'Embedded LLM (Local AI - Pro)', $html );
		$this->assertStringContainsString( 'Inference Backend', $html );
		$this->assertStringContainsString( 'unsloth', $html );
		$this->assertStringContainsString( 'Unsloth Endpoint URL', $html );
		$this->assertStringContainsString( 'http://127.0.0.1:8888', $html );
		$this->assertStringContainsString( 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL', $html );
		$this->assertStringContainsString( 'API key configured', $html );
		$this->assertStringContainsString( 'Failed (wp_mcp_ai_unsloth_unauthorized)', $html );
		$this->assertStringNotContainsString( $secret, $html );
	}
}
