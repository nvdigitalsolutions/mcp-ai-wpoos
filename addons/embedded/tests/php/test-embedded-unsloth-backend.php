<?php
/**
 * Tests for the Unsloth Local API embedded backend.
 *
 * @package NV_oOS_Embedded
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   Proprietary
 */

/**
 * Test NV_oOS_Embedded_Unsloth_Backend.
 *
 * @group embedded-unsloth
 */
class Test_Embedded_Unsloth_Backend extends WP_UnitTestCase {

	/**
	 * Recorded HTTP requests.
	 *
	 * @var array
	 */
	private $http_requests = array();

	/**
	 * Callback for the pre_http_request filter.
	 *
	 * @var callable|null
	 */
	private $http_callback = null;

	/**
	 * Original UNSLOTH_API_KEY env value.
	 *
	 * @var string|false
	 */
	private $original_env_key = false;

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

		$this->original_env_key = getenv( 'UNSLOTH_API_KEY' );
		if ( false !== $this->original_env_key ) {
			putenv( 'UNSLOTH_API_KEY' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Isolates backend tests from ambient env keys.
		}

		delete_option( 'wp_mcp_ai_settings' );
		delete_option( 'nvoos_embedded_settings' );
		delete_transient( 'wp_mcp_ai_unsloth_models' );
		delete_transient( 'wp_mcp_ai_unsloth_connectivity' );

		if ( class_exists( 'WP_MCP_AI_Admin_Settings' ) ) {
			WP_MCP_AI_Admin_Settings::reset_settings_cache();
		}
		if ( class_exists( 'WP_MCP_AI_Credential_Resolver' ) ) {
			WP_MCP_AI_Credential_Resolver::clear_cache();
		}

		$this->http_requests = array();
		$this->http_callback = null;

		add_filter( 'pre_http_request', array( $this, 'spy_http_request' ), 10, 3 );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'spy_http_request' ), 10 );

		delete_option( 'wp_mcp_ai_settings' );
		delete_option( 'nvoos_embedded_settings' );
		delete_transient( 'wp_mcp_ai_unsloth_models' );
		delete_transient( 'wp_mcp_ai_unsloth_connectivity' );

		if ( class_exists( 'WP_MCP_AI_Admin_Settings' ) ) {
			WP_MCP_AI_Admin_Settings::reset_settings_cache();
		}
		if ( class_exists( 'WP_MCP_AI_Credential_Resolver' ) ) {
			WP_MCP_AI_Credential_Resolver::clear_cache();
		}

		if ( false !== $this->original_env_key ) {
			putenv( 'UNSLOTH_API_KEY=' . $this->original_env_key ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Restores the environment variable.
		}

		self::reset_registry();

		parent::tearDown();
	}

	/**
	 * Spy on HTTP requests.
	 *
	 * @param mixed  $pre  Pre-empted response.
	 * @param array  $args Request args.
	 * @param string $url  Request URL.
	 * @return array|WP_Error
	 */
	public function spy_http_request( $pre, $args, $url ) {
		$this->http_requests[] = array(
			'url'  => $url,
			'args' => $args,
		);

		if ( is_callable( $this->http_callback ) ) {
			return call_user_func( $this->http_callback, $url, $args );
		}

		return new WP_Error( 'unexpected_http', 'Unexpected HTTP request in test: ' . $url );
	}

	/**
	 * Update base settings and reset caches.
	 *
	 * @param array $settings Settings.
	 */
	private function set_settings( array $settings ) {
		update_option( 'wp_mcp_ai_settings', $settings );
		if ( class_exists( 'WP_MCP_AI_Admin_Settings' ) ) {
			WP_MCP_AI_Admin_Settings::reset_settings_cache();
		}
		if ( class_exists( 'WP_MCP_AI_Credential_Resolver' ) ) {
			WP_MCP_AI_Credential_Resolver::clear_cache();
		}
	}

	/**
	 * Build a mocked wp_remote_* response array.
	 *
	 * @param string $body Fixture body.
	 * @param int    $code Status code.
	 * @return array
	 */
	private function mock_response( $body, $code = 200 ) {
		return array(
			'headers'  => array( 'content-type' => 'application/json' ),
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Load a fixture.
	 *
	 * @param string $name Fixture file name.
	 * @return string
	 */
	private function fixture( $name ) {
		return file_get_contents( dirname( __DIR__, 4 ) . '/tests/fixtures/unsloth/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local JSON test fixture.
	}

	/**
	 * Backend metadata.
	 */
	public function test_backend_metadata() {
		$backend = new NV_oOS_Embedded_Unsloth_Backend();

		$this->assertSame( 'unsloth', $backend->get_slug() );
		$this->assertIsString( $backend->get_label() );
		$this->assertNotSame( '', $backend->get_label() );
		$this->assertIsString( $backend->get_description() );
		$this->assertNotSame( '', $backend->get_description() );
		$this->assertInstanceOf( 'NV_oOS_Embedded_LLM_Backend', $backend );
	}

	/**
	 * Availability matrix with zero HTTP calls.
	 */
	public function test_is_available_matrix_makes_no_http_requests() {
		$backend = new NV_oOS_Embedded_Unsloth_Backend();

		// Nothing configured.
		$this->set_settings( array() );
		$this->assertFalse( $backend->is_available(), 'No endpoint/key should be unavailable.' );

		// Endpoint only, no key.
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
			)
		);
		$this->assertFalse( $backend->is_available(), 'Endpoint without key should be unavailable.' );

		// Key only, no endpoint.
		$this->set_settings(
			array(
				'unsloth_api_key' => 'sk-unsloth-test-key',
			)
		);
		$this->assertFalse( $backend->is_available(), 'Key without endpoint should be unavailable.' );

		// Endpoint + key.
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test-key',
			)
		);
		$this->assertTrue( $backend->is_available(), 'Endpoint + key should be available.' );

		$this->assertCount( 0, $this->http_requests, 'is_available() must never perform HTTP requests.' );
	}

	/**
	 * Requirements shape and state reflection.
	 */
	public function test_get_requirements_shape_and_states() {
		$backend = new NV_oOS_Embedded_Unsloth_Backend();

		$this->set_settings( array() );
		$requirements = $backend->get_requirements();

		$this->assertSame( array( 'client', 'endpoint', 'api_key', 'model' ), array_keys( $requirements ) );

		foreach ( $requirements as $key => $requirement ) {
			$this->assertIsString( $requirement['label'], $key . ' label must be a string.' );
			$this->assertIsBool( $requirement['status'], $key . ' status must be a bool.' );
			$this->assertIsString( $requirement['note'], $key . ' note must be a string.' );
		}

		$this->assertFalse( $requirements['endpoint']['status'] );
		$this->assertFalse( $requirements['api_key']['status'] );

		$secret = 'sk-unsloth-super-secret-value';
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => $secret,
				'unsloth_model'        => 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL',
			)
		);

		$requirements = $backend->get_requirements();

		$this->assertTrue( $requirements['client']['status'] );
		$this->assertTrue( $requirements['endpoint']['status'] );
		$this->assertTrue( $requirements['api_key']['status'] );
		$this->assertTrue( $requirements['model']['status'] );

		$this->assertStringContainsString( 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL', $requirements['model']['note'] );

		$encoded = wp_json_encode( $requirements );
		$this->assertStringNotContainsString( $secret, $encoded, 'Requirements notes must never contain the API key.' );
		$this->assertCount( 0, $this->http_requests );
	}

	/**
	 * Models come from configured + cache + default with no HTTP.
	 */
	public function test_get_available_models_from_cache_configured_and_default_without_http() {
		$configured = 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL';

		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test-key',
				'unsloth_model'        => $configured,
			)
		);

		set_transient(
			'wp_mcp_ai_unsloth_models',
			array(
				'models'     => array(
					array(
						'id'     => 'unsloth/gemma-3-27b-it-GGUF',
						'loaded' => true,
					),
					array(
						'id'     => 'gemma-4-26B-A4B-it-GGUF',
						'loaded' => false,
					),
				),
				'fetched_at' => time(),
			),
			300
		);

		$backend = new NV_oOS_Embedded_Unsloth_Backend();
		$models  = $backend->get_available_models();

		$this->assertArrayHasKey( $configured, $models );
		$this->assertArrayHasKey( 'unsloth/gemma-3-27b-it-GGUF', $models );
		$this->assertArrayHasKey( 'gemma-4-26B-A4B-it-GGUF', $models );
		$this->assertArrayHasKey( 'default', $models );

		$this->assertTrue( $models[ $configured ]['recommended'] );
		$this->assertSame( 'llm', $models[ $configured ]['type'] );
		$this->assertStringContainsString( '[Unsloth]', $models[ $configured ]['label'] );
		$this->assertTrue( $models['unsloth/gemma-3-27b-it-GGUF']['loaded'] );
		$this->assertFalse( $models['gemma-4-26B-A4B-it-GGUF']['loaded'] );
		$this->assertSame( 'Unsloth default model', $models['default']['label'] );
		$this->assertSame( 'llm', $models['default']['type'] );

		$this->assertCount( 0, $this->http_requests, 'get_available_models() must not perform HTTP by default.' );
	}

	/**
	 * Defensive handling of malformed cache shapes.
	 */
	public function test_get_available_models_tolerates_malformed_cache() {
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test-key',
				'unsloth_model'        => 'gemma-4-26B-A4B-it-GGUF',
			)
		);

		$backend = new NV_oOS_Embedded_Unsloth_Backend();

		$malformed = array(
			'not-an-array',
			array( 'models' => 'nope' ),
			array( 'foo' => 'bar' ),
			array( 123, null, array( 'id' => 42 ), array( 'no-id' => 'x' ) ),
		);

		foreach ( $malformed as $cached ) {
			set_transient( 'wp_mcp_ai_unsloth_models', $cached, 300 );
			$models = $backend->get_available_models();
			$this->assertArrayHasKey( 'gemma-4-26B-A4B-it-GGUF', $models );
			$this->assertArrayHasKey( 'default', $models );
		}

		// Plain list of ids is accepted too.
		set_transient( 'wp_mcp_ai_unsloth_models', array( 'plain-id-one', 'plain-id-two' ), 300 );
		$models = $backend->get_available_models();
		$this->assertArrayHasKey( 'plain-id-one', $models );
		$this->assertArrayHasKey( 'plain-id-two', $models );

		$this->assertCount( 0, $this->http_requests );
	}

	/**
	 * Live refresh filter is opt-in and defaults to off.
	 */
	public function test_live_refresh_filter_default_false_and_opt_in() {
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test-key',
			)
		);

		$backend = new NV_oOS_Embedded_Unsloth_Backend();
		$backend->get_available_models();
		$this->assertCount( 0, $this->http_requests, 'Default filter value must keep the model list cache-only.' );

		$this->http_callback = function () {
			return $this->mock_response( $this->fixture( 'models.json' ), 200 );
		};

		add_filter( 'nvoos_embedded_unsloth_live_model_refresh', '__return_true' );
		try {
			$models = $backend->get_available_models();
		} finally {
			remove_filter( 'nvoos_embedded_unsloth_live_model_refresh', '__return_true' );
		}

		$this->assertCount( 1, $this->http_requests );
		$this->assertStringContainsString( '/v1/models', $this->http_requests[0]['url'] );
		$this->assertArrayHasKey( 'unsloth/gemma-3-27b-it-GGUF', $models );
	}

	/**
	 * Chat completion delegates to WP_MCP_AI_Unsloth_Client.
	 */
	public function test_create_chat_completion_delegates_to_base_client() {
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test-key',
			)
		);

		$this->http_callback = function () {
			return $this->mock_response( $this->fixture( 'chat.json' ), 200 );
		};

		$backend = new NV_oOS_Embedded_Unsloth_Backend();
		$result  = $backend->create_chat_completion(
			array(
				array(
					'role'    => 'user',
					'content' => 'Hello',
				),
			),
			array( 'model' => 'gemma-4-26B-A4B-it-GGUF' )
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'unsloth', $result['provider'] );
		$this->assertSame( 'chatcmpl-unsloth-1', $result['id'] );
		$this->assertCount( 1, $this->http_requests );
		$this->assertSame( 'http://127.0.0.1:8888/v1/chat/completions', $this->http_requests[0]['url'] );

		$headers = $this->http_requests[0]['args']['headers'];
		$this->assertSame( 'Bearer sk-unsloth-test-key', $headers['Authorization'] );

		$payload = json_decode( $this->http_requests[0]['args']['body'], true );
		$this->assertFalse( $payload['enable_tools'] );
		$this->assertArrayNotHasKey( 'enabled_tools', $payload );
		$this->assertArrayNotHasKey( 'session_id', $payload );
	}

	/**
	 * API errors propagate as WP_Error without leaking the key.
	 */
	public function test_create_chat_completion_propagates_errors_without_key() {
		$secret = 'sk-unsloth-secret-do-not-leak';
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => $secret,
			)
		);

		$this->http_callback = function () {
			return $this->mock_response( $this->fixture( 'error-401.json' ), 401 );
		};

		$backend = new NV_oOS_Embedded_Unsloth_Backend();
		$result  = $backend->create_chat_completion(
			array(
				array(
					'role'    => 'user',
					'content' => 'Hello',
				),
			),
			array()
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_unsloth_unauthorized', $result->get_error_code() );
		$this->assertStringNotContainsString( $secret, $result->get_error_message() );
	}

	/**
	 * Health status shape and connectivity reflection.
	 */
	public function test_get_health_status_shape_and_connectivity() {
		$secret = 'sk-unsloth-health-secret';
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => $secret,
				'unsloth_model'        => 'gemma-4-26B-A4B-it-GGUF',
			)
		);

		$backend = new NV_oOS_Embedded_Unsloth_Backend();
		$health  = $backend->get_health_status();

		$this->assertSame( 'good', $health['status'] );
		$this->assertIsString( $health['label'] );
		$this->assertIsString( $health['description'] );
		$this->assertIsString( $health['actions'] );
		$this->assertStringContainsString( 'subtab=unsloth', $health['actions'] );
		$this->assertStringContainsString( 'disable-tools', $health['actions'] );
		$this->assertSame( 'nvoos_embedded_unsloth', $health['test']['test'] );
		$this->assertSame( 'good', $health['test']['status'] );
		$this->assertSame( 'green', $health['test']['badge']['color'] );
		$this->assertStringNotContainsString( $secret, wp_json_encode( $health ) );

		// Missing configuration → critical.
		$this->set_settings( array() );
		$health = $backend->get_health_status();
		$this->assertSame( 'critical', $health['status'] );
		$this->assertSame( 'critical', $health['test']['status'] );
		$this->assertSame( 'red', $health['test']['badge']['color'] );

		// Connectivity transient failure is reflected.
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => $secret,
			)
		);
		set_transient(
			'wp_mcp_ai_unsloth_connectivity',
			array(
				'ok'         => false,
				'checked_at' => time(),
				'error_code' => 'wp_mcp_ai_unsloth_unauthorized',
			),
			300
		);

		$health = $backend->get_health_status();
		$this->assertStringContainsString( 'wp_mcp_ai_unsloth_unauthorized', $health['test']['description'] );
		$this->assertStringNotContainsString( $secret, wp_json_encode( $health ) );

		// Connectivity transient success is reflected with model count.
		set_transient(
			'wp_mcp_ai_unsloth_connectivity',
			array(
				'ok'          => true,
				'checked_at'  => time(),
				'model_count' => 3,
			),
			300
		);
		$health = $backend->get_health_status();
		$this->assertStringContainsString( '3', $health['test']['description'] );

		$this->assertCount( 0, $this->http_requests, 'get_health_status() must never perform HTTP requests.' );
	}

	/**
	 * Source-level guards: no shell_exec and the unavailable error code exists.
	 */
	public function test_source_has_no_shell_exec_and_keeps_unavailable_error_code() {
		$file = dirname( __DIR__, 2 ) . '/includes/embedded/class-nvoos-embedded-unsloth-backend.php';
		$src  = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local source file for a regression guard.

		$this->assertStringNotContainsString( 'shell_exec', $src );
		$this->assertStringContainsString( 'embedded_unsloth_unavailable', $src );
	}
}
