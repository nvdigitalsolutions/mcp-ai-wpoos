<?php
/**
 * Tests for the embedded abilities with the Unsloth backend.
 *
 * @package NV_oOS_Embedded
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   Proprietary
 */

/**
 * Test nvoos-embedded abilities include Unsloth backend/models.
 *
 * @group embedded-unsloth
 */
class Test_Embedded_Abilities_Unsloth extends WP_UnitTestCase {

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
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( 'wp_mcp_ai_settings' );
		delete_option( 'nvoos_embedded_settings' );
		delete_transient( 'wp_mcp_ai_unsloth_models' );
		delete_transient( 'wp_mcp_ai_unsloth_connectivity' );
		$this->reset_caches();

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
	 * Ensure the embedded abilities are registered once.
	 */
	private function ensure_abilities_registered() {
		if ( ! function_exists( 'wp_get_ability' ) || ! function_exists( 'wp_has_ability' ) ) {
			$this->markTestSkipped( 'WordPress Abilities API not available.' );
		}

		$categories = array( 'nvoos-embedded-voice', 'nvoos-embedded-inference', 'nvoos-embedded-vision', 'nvoos-embedded-ocr' );
		$missing    = array();
		foreach ( $categories as $category ) {
			if ( ! wp_has_ability_category( $category ) ) {
				$missing[] = $category;
			}
		}

		if ( ! empty( $missing ) ) {
			$register = static function () use ( $missing ) {
				foreach ( $missing as $category ) {
					if ( ! wp_has_ability_category( $category ) ) {
						wp_register_ability_category(
							$category,
							array(
								'label'       => 'Embedded ' . $category,
								'description' => 'Embedded addon test category.',
							)
						);
					}
				}
			};
			add_action( 'wp_abilities_api_categories_init', $register );
			do_action( 'wp_abilities_api_categories_init' );
			remove_action( 'wp_abilities_api_categories_init', $register );
		}

		if ( ! wp_has_ability( 'nvoos-embedded/get-llm-backends' ) ) {
			global $wp_filter;

			$backup = isset( $wp_filter['wp_abilities_api_init'] ) ? $wp_filter['wp_abilities_api_init'] : null;
			unset( $wp_filter['wp_abilities_api_init'] );

			add_action( 'wp_abilities_api_init', array( 'NV_oOS_Embedded_Abilities', 'register_abilities' ) );
			do_action( 'wp_abilities_api_init' );

			unset( $wp_filter['wp_abilities_api_init'] );
			if ( null !== $backup ) {
				$wp_filter['wp_abilities_api_init'] = $backup;
			}
		}
	}

	/**
	 * The backend-list ability includes Unsloth and reports the active backend.
	 */
	public function test_get_llm_backends_includes_unsloth() {
		$this->ensure_abilities_registered();

		self::reset_registry();
		NV_oOS_Embedded::register_default_backends();

		$this->set_settings(
			array(
				'enable_unsloth'       => true,
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test-key',
			)
		);
		$this->set_embedded_settings( array( 'inference_backend' => 'unsloth' ) );

		$ability = wp_get_ability( 'nvoos-embedded/get-llm-backends' );
		$this->assertNotNull( $ability );

		$result = $ability->execute( new stdClass() );
		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'backends', $result );
		$this->assertSame( 'unsloth', $result['active'] );

		$by_slug = array();
		foreach ( $result['backends'] as $backend ) {
			$by_slug[ $backend['slug'] ] = $backend;
		}

		$this->assertArrayHasKey( 'unsloth', $by_slug );
		$this->assertTrue( $by_slug['unsloth']['available'] );
		$this->assertStringContainsString( 'Unsloth', $by_slug['unsloth']['label'] );
		$this->assertNotSame( '', $by_slug['unsloth']['description'] );
		$this->assertArrayHasKey( 'client_side', $by_slug );
		$this->assertArrayHasKey( 'server_side', $by_slug );

		// When the key is missing, Unsloth is unavailable and no longer active.
		$this->set_settings(
			array(
				'enable_unsloth'       => true,
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
			)
		);

		$result  = $ability->execute( new stdClass() );
		$by_slug = array();
		foreach ( $result['backends'] as $backend ) {
			$by_slug[ $backend['slug'] ] = $backend;
		}

		$this->assertFalse( $by_slug['unsloth']['available'] );
		$this->assertNotSame( 'unsloth', $result['active'] );
	}

	/**
	 * The model-list ability includes Unsloth models and filters by backend/type.
	 */
	public function test_get_model_list_includes_unsloth_models() {
		$this->ensure_abilities_registered();

		self::reset_registry();
		NV_oOS_Embedded::register_default_backends();

		$configured = 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL';
		$cached_id  = 'unsloth/gemma-3-27b-it-GGUF';

		$this->set_settings(
			array(
				'enable_unsloth'       => true,
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test-key',
				'unsloth_model'        => $configured,
			)
		);
		$this->set_embedded_settings( array( 'inference_backend' => 'unsloth' ) );
		set_transient(
			'wp_mcp_ai_unsloth_models',
			array(
				'models' => array(
					array(
						'id'     => $cached_id,
						'loaded' => true,
					),
				),
			),
			300
		);

		$ability = wp_get_ability( 'nvoos-embedded/get-model-list' );
		$this->assertNotNull( $ability );

		// Filter to Unsloth backend only.
		$result = $ability->execute( array( 'backend' => 'unsloth' ) );
		if ( is_wp_error( $result ) ) {
			$this->fail( 'get-model-list returned WP_Error: ' . $result->get_error_message() );
		}
		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'models', $result );
		$this->assertNotEmpty( $result['models'] );

		$slugs = array();
		foreach ( $result['models'] as $model ) {
			$this->assertSame( 'unsloth', $model['backend'] );
			$this->assertSame( 'llm', $model['type'] );
			$slugs[ $model['slug'] ] = $model;
		}

		$this->assertArrayHasKey( $configured, $slugs, 'Slash/colon model id must be preserved exactly.' );
		$this->assertArrayHasKey( $cached_id, $slugs );
		$this->assertArrayHasKey( 'default', $slugs );

		// Type filter includes Unsloth models along with other LLM backends.
		$result = $ability->execute( array( 'type' => 'llm' ) );
		if ( is_wp_error( $result ) ) {
			$this->fail( 'get-model-list (type filter) returned WP_Error: ' . $result->get_error_message() );
		}
		$found = false;
		foreach ( $result['models'] as $model ) {
			if ( 'unsloth' === $model['backend'] && $configured === $model['slug'] ) {
				$found = true;
				break;
			}
		}
		$this->assertTrue( $found, 'Unsloth models should be included when filtering by type=llm.' );

		// Another backend filter contains no Unsloth entries.
		$result = $ability->execute( array( 'backend' => 'client_side' ) );
		if ( is_wp_error( $result ) ) {
			$this->fail( 'get-model-list (client_side) returned WP_Error: ' . $result->get_error_message() );
		}
		foreach ( $result['models'] as $model ) {
			$this->assertNotSame( 'unsloth', $model['backend'] );
		}
	}
}
