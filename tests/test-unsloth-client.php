<?php
/**
 * Tests for WP_MCP_AI_Unsloth_Client.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Test class for the Unsloth client.
 *
 * @group unsloth
 */
class WP_MCP_AI_Unsloth_Client_Tests extends WP_UnitTestCase {

	/**
	 * Client instance.
	 *
	 * @var WP_MCP_AI_Unsloth_Client
	 */
	protected $client;

	/**
	 * Recorded HTTP requests.
	 *
	 * @var array
	 */
	protected $requests = array();

	/**
	 * HTTP response callback.
	 *
	 * @var callable|null
	 */
	protected $responder = null;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->client = new WP_MCP_AI_Unsloth_Client();

		delete_option( WP_MCP_AI_Admin_Settings::OPTION_NAME );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		if ( class_exists( 'WP_MCP_AI_Credential_Resolver' ) ) {
			WP_MCP_AI_Credential_Resolver::clear_cache();
		}
		delete_transient( WP_MCP_AI_Unsloth_Client::MODELS_TRANSIENT );
		delete_transient( WP_MCP_AI_Unsloth_Client::CONNECTIVITY_TRANSIENT );

		$this->requests  = array();
		$this->responder = null;

		add_filter( 'pre_http_request', array( $this, 'intercept_http' ), 10, 3 );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'intercept_http' ), 10 );
		remove_all_filters( 'wp_mcp_ai_unsloth_enable_server_tools' );
		remove_all_filters( 'wp_mcp_ai_unsloth_realtime_stream_enabled' );
		remove_all_filters( 'wp_mcp_ai_unsloth_stream_request_args' );

		delete_option( WP_MCP_AI_Admin_Settings::OPTION_NAME );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		if ( class_exists( 'WP_MCP_AI_Credential_Resolver' ) ) {
			WP_MCP_AI_Credential_Resolver::clear_cache();
		}
		delete_transient( WP_MCP_AI_Unsloth_Client::MODELS_TRANSIENT );
		delete_transient( WP_MCP_AI_Unsloth_Client::CONNECTIVITY_TRANSIENT );

		parent::tearDown();
	}

	/**
	 * Intercept HTTP requests.
	 *
	 * @param mixed  $pre  Pre-empted response.
	 * @param array  $args Request args.
	 * @param string $url  URL.
	 * @return array|WP_Error
	 */
	public function intercept_http( $pre, $args, $url ) {
		$this->requests[] = array(
			'url'  => $url,
			'args' => $args,
		);

		if ( is_callable( $this->responder ) ) {
			return call_user_func( $this->responder, $url, $args );
		}

		return new WP_Error( 'unexpected_http', 'Unexpected HTTP request: ' . $url );
	}

	/**
	 * Update settings.
	 *
	 * @param array $settings Settings.
	 */
	protected function set_settings( array $settings ) {
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		if ( class_exists( 'WP_MCP_AI_Credential_Resolver' ) ) {
			WP_MCP_AI_Credential_Resolver::clear_cache();
		}
	}

	/**
	 * Load a fixture.
	 *
	 * @param string $name Fixture file name.
	 * @return string
	 */
	protected function fixture( $name ) {
		return file_get_contents( __DIR__ . '/fixtures/unsloth/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local JSON test fixture.
	}

	/**
	 * Build a mocked response.
	 *
	 * @param string $body Body.
	 * @param int    $code Status code.
	 * @param array  $headers Extra headers.
	 * @return array
	 */
	protected function mock_response( $body, $code = 200, array $headers = array() ) {
		return array(
			'headers'  => array_merge( array( 'content-type' => 'application/json' ), $headers ),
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
	 * Invoke a protected method via reflection.
	 *
	 * @param string $method   Method name.
	 * @param array  $args     Arguments.
	 * @param object $instance Optional instance.
	 * @return mixed
	 */
	protected function invoke_protected( $method, array $args = array(), $instance = null ) {
		$reflection = new ReflectionClass( WP_MCP_AI_Unsloth_Client::class );
		$call       = $reflection->getMethod( $method );
		$call->setAccessible( true );

		return $call->invokeArgs( $instance ? $instance : $this->client, $args );
	}

	/**
	 * URL normalisation matrix.
	 */
	public function test_url_normalisation_matrix() {
		$matrix = array(
			'http://localhost:8888'              => array( 'http://localhost:8888', 'http://localhost:8888/v1' ),
			'http://localhost:8888/'             => array( 'http://localhost:8888', 'http://localhost:8888/v1' ),
			'http://127.0.0.1:8888/v1'           => array( 'http://127.0.0.1:8888', 'http://127.0.0.1:8888/v1' ),
			'http://127.0.0.1:8888/v1/'          => array( 'http://127.0.0.1:8888', 'http://127.0.0.1:8888/v1' ),
			'https://unsloth.local:8443/base'    => array( 'https://unsloth.local:8443/base', 'https://unsloth.local:8443/base/v1' ),
			'https://unsloth.local:8443/base/v1' => array( 'https://unsloth.local:8443/base', 'https://unsloth.local:8443/base/v1' ),
		);

		foreach ( $matrix as $input => $expected ) {
			$this->client->set_endpoint_url( $input );
			$base = $this->client->get_openai_base();

			$this->assertSame( $expected[0], $this->client->get_api_root(), "Root mismatch for {$input}" );
			$this->assertSame( $expected[1], $base, "Base mismatch for {$input}" );
			$this->assertStringNotContainsString( '/v1/v1', $base, "Double /v1 for {$input}" );
		}

		$this->client->set_endpoint_url( '' );
		$this->assertSame( '', $this->client->get_api_root() );
		$this->assertSame( '', $this->client->get_openai_base() );

		$this->client->set_endpoint_url( 'ftp://localhost:8888' );
		$this->assertSame( '', $this->client->get_openai_base() );

		$this->client->set_endpoint_url( 'not a url' );
		$this->assertSame( '', $this->client->get_openai_base() );
	}

	/**
	 * Model resolution preserves ids exactly.
	 */
	public function test_model_resolution_preserves_exact_ids() {
		$this->set_settings(
			array(
				'unsloth_model' => 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL',
			)
		);

		$this->assertSame(
			'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL',
			$this->invoke_protected( 'resolve_model', array( array() ) ),
			'Configured model must be preserved exactly with slashes and colons.'
		);

		$this->assertSame(
			'override/model:v2',
			$this->invoke_protected( 'resolve_model', array( array( 'model' => 'override/model:v2' ) ) ),
			'Per-request model option wins.'
		);

		$this->set_settings( array( 'unsloth_model' => '' ) );
		$this->assertSame( 'default', $this->invoke_protected( 'resolve_model', array( array() ) ) );
	}

	/**
	 * Instance set_api_key and set_endpoint_url overrides win over settings.
	 */
	public function test_instance_overrides() {
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://10.0.0.1:8888',
				'unsloth_api_key'      => 'sk-from-settings',
			)
		);

		$this->assertSame( 'sk-from-settings', $this->client->get_api_key() );
		$this->assertSame( 'http://10.0.0.1:8888', $this->client->get_endpoint_url() );

		$this->client->set_api_key( 'sk-override' );
		$this->client->set_endpoint_url( 'http://127.0.0.1:9999/v1' );

		$this->assertSame( 'sk-override', $this->client->get_api_key() );
		$this->assertSame( 'http://127.0.0.1:9999', $this->client->get_api_root() );
	}

	/**
	 * Credential resolver fallback resolves the key from the environment variable.
	 */
	public function test_api_key_falls_back_to_credential_resolver() {
		$original = getenv( 'UNSLOTH_API_KEY' );

		$this->set_settings( array( 'unsloth_api_key' => '' ) );
		putenv( 'UNSLOTH_API_KEY=sk-env-fallback' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Exercises env-var fallback.
		if ( class_exists( 'WP_MCP_AI_Credential_Resolver' ) ) {
			WP_MCP_AI_Credential_Resolver::clear_cache();
		}

		try {
			$this->assertSame( 'sk-env-fallback', $this->client->get_api_key() );
			$this->assertSame( 'sk-env-fallback', WP_MCP_AI_Credential_Resolver::get_api_key( 'unsloth' ) );
		} finally {
			if ( false === $original ) {
				putenv( 'UNSLOTH_API_KEY' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Restores the environment variable.
			} else {
				putenv( 'UNSLOTH_API_KEY=' . $original ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Restores the environment variable.
			}
			if ( class_exists( 'WP_MCP_AI_Credential_Resolver' ) ) {
				WP_MCP_AI_Credential_Resolver::clear_cache();
			}
		}
	}

	/**
	 * A connection test short-circuits with no HTTP when endpoint or key is missing.
	 */
	public function test_test_connection_short_circuits_without_http() {
		$this->set_settings( array() );
		$result = $this->client->test_connection();
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_unsloth_not_configured', $result->get_error_code() );
		$this->assertCount( 0, $this->requests );

		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => '',
			)
		);
		$result = $this->client->test_connection();
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_unsloth_unauthorized', $result->get_error_code() );
		$this->assertCount( 0, $this->requests, 'Missing key must not trigger an unauthenticated HTTP request.' );
	}

	/**
	 * A successful connection test caches models and connectivity.
	 */
	public function test_test_connection_success() {
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888/v1',
				'unsloth_api_key'      => 'sk-unsloth-test',
			)
		);

		$this->responder = function () {
			return $this->mock_response( $this->fixture( 'models.json' ), 200 );
		};

		$result = $this->client->test_connection();

		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertSame( 3, $result['model_count'] );
		$this->assertContains( 'unsloth/gemma-3-27b-it-GGUF', $result['models'] );
		$this->assertContains( 'unsloth/gemma-3-27b-it-GGUF', $result['loaded_models'] );
		$this->assertSame( 'http://127.0.0.1:8888/v1', $result['api_base'] );

		$this->assertCount( 1, $this->requests );
		$this->assertSame( 'http://127.0.0.1:8888/v1/models', $this->requests[0]['url'] );
		$this->assertStringNotContainsString( '/v1/v1', $this->requests[0]['url'] );
		$this->assertSame( 'Bearer sk-unsloth-test', $this->requests[0]['args']['headers']['Authorization'] );
		$this->assertGreaterThanOrEqual( 30, (int) $this->requests[0]['args']['timeout'] );

		$cached_models = get_transient( WP_MCP_AI_Unsloth_Client::MODELS_TRANSIENT );
		$this->assertIsArray( $cached_models );
		$this->assertArrayHasKey( 'models', $cached_models );

		$connectivity = get_transient( WP_MCP_AI_Unsloth_Client::CONNECTIVITY_TRANSIENT );
		$this->assertIsArray( $connectivity );
		$this->assertTrue( $connectivity['ok'] );
		$this->assertSame( 3, $connectivity['model_count'] );

		$ids = $this->client->get_cached_model_ids();
		$this->assertContains( 'unsloth/gemma-3-27b-it-GGUF', $ids );
	}

	/**
	 * Connection error mapping and connectivity caching.
	 */
	public function test_test_connection_error_mapping() {
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test',
			)
		);

		$cases = array(
			array( 'error-401.json', 401, 'wp_mcp_ai_unsloth_unauthorized' ),
			array( 'error-403.json', 403, 'wp_mcp_ai_unsloth_unauthorized' ),
			array( 'error-404.json', 404, 'wp_mcp_ai_unsloth_not_found' ),
			array( 'error-400.json', 400, 'wp_mcp_ai_unsloth_bad_request' ),
			array( 'error-500.json', 500, 'wp_mcp_ai_unsloth_server_error' ),
			array( 'error-lost-connection.json', 400, 'wp_mcp_ai_unsloth_server_error' ),
			array( 'error-400.json', 408, 'wp_mcp_ai_unsloth_timeout' ),
			array( 'error-400.json', 504, 'wp_mcp_ai_unsloth_timeout' ),
			array( 'error-400.json', 429, 'wp_mcp_ai_rate_limit_exceeded' ),
		);

		foreach ( $cases as $case ) {
			list( $fixture, $code, $expected ) = $case;

			delete_transient( WP_MCP_AI_Unsloth_Client::CONNECTIVITY_TRANSIENT );
			$this->requests  = array();
			$this->responder = function () use ( $fixture, $code ) {
				return $this->mock_response( $this->fixture( $fixture ), $code );
			};

			$result = $this->client->test_connection();

			$this->assertWPError( $result, "Expected WP_Error for HTTP {$code}" );
			$this->assertSame( $expected, $result->get_error_code(), "Unexpected code for HTTP {$code}" );

			$connectivity = get_transient( WP_MCP_AI_Unsloth_Client::CONNECTIVITY_TRANSIENT );
			$this->assertIsArray( $connectivity );
			$this->assertFalse( $connectivity['ok'] );
			$this->assertSame( $expected, $connectivity['error_code'] );
		}
	}

	/**
	 * Malformed JSON and transport errors.
	 */
	public function test_test_connection_malformed_json_and_transport_error() {
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test',
			)
		);

		$this->responder = function () {
			return $this->mock_response( $this->fixture( 'models-malformed.txt' ), 200 );
		};

		$result = $this->client->test_connection();
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_invalid_response', $result->get_error_code() );

		$this->responder = function () {
			return new WP_Error( 'http_request_failed', 'Connection refused' );
		};

		$result = $this->client->test_connection();
		$this->assertWPError( $result );
		$this->assertContains( $result->get_error_code(), array( 'wp_mcp_ai_http_error', 'wp_mcp_ai_connection_refused' ) );
	}

	/**
	 * Model listing uses cache until forced.
	 */
	public function test_list_models_uses_cache_and_force_refreshes() {
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test',
			)
		);

		$this->responder = function () {
			return $this->mock_response( $this->fixture( 'models.json' ), 200 );
		};

		$first = $this->client->list_models();
		$this->assertCount( 3, $first );
		$this->assertCount( 1, $this->requests );

		// Cached call does not hit HTTP.
		$second = $this->client->list_models();
		$this->assertCount( 3, $second );
		$this->assertCount( 1, $this->requests );

		// Forced call hits HTTP again.
		$this->client->list_models( true );
		$this->assertCount( 2, $this->requests );
	}

	/**
	 * Minimal payload matches the fixture.
	 */
	public function test_minimal_payload_matches_fixture() {
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test',
				'unsloth_model'        => 'gemma-4-26B-A4B-it-GGUF',
			)
		);

		$this->responder = function () {
			return $this->mock_response( $this->fixture( 'chat.json' ), 200 );
		};

		$result = $this->client->create_chat_completion(
			array(
				array(
					'role'    => 'user',
					'content' => 'Hello',
				),
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'unsloth', $result['provider'] );
		$this->assertCount( 1, $this->requests );
		$this->assertSame( 'http://127.0.0.1:8888/v1/chat/completions', $this->requests[0]['url'] );

		$payload = json_decode( $this->requests[0]['args']['body'], true );
		$fixture = json_decode( $this->fixture( 'chat-request-minimal.json' ), true );
		$this->assertSame( $fixture, $payload );
		$this->assertFalse( $payload['enable_tools'] );
		$this->assertArrayNotHasKey( 'enabled_tools', $payload );
		$this->assertArrayNotHasKey( 'session_id', $payload );
		$this->assertArrayNotHasKey( 'enable_thinking', $payload );

		// Response normalisation wraps content into text parts.
		$this->assertSame(
			array(
				array(
					'type' => 'text',
					'text' => 'Hello! How can I help?',
				),
			),
			$result['choices'][0]['message']['content']
		);
	}

	/**
	 * Tool payload carries tools, tool_choice and safety keys.
	 */
	public function test_tool_payload_shape() {
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test',
				'unsloth_model'        => 'Qwen4-35B-A3B-GGUF',
			)
		);

		$this->responder = function () {
			return $this->mock_response( $this->fixture( 'chat-tools.json' ), 200 );
		};

		$fixture = json_decode( $this->fixture( 'chat-request-tools.json' ), true );

		$result = $this->client->create_chat_completion(
			$fixture['messages'],
			array(
				'tools'               => $fixture['tools'],
				'tool_choice'         => 'auto',
				'parallel_tool_calls' => false,
			)
		);

		$this->assertIsArray( $result );
		$payload = json_decode( $this->requests[0]['args']['body'], true );

		$this->assertSame( 'Qwen4-35B-A3B-GGUF', $payload['model'] );
		$this->assertFalse( $payload['stream'] );
		$this->assertFalse( $payload['enable_tools'] );
		$this->assertArrayNotHasKey( 'enabled_tools', $payload );
		$this->assertArrayNotHasKey( 'session_id', $payload );
		$this->assertSame( 'auto', $payload['tool_choice'] );
		$this->assertFalse( $payload['parallel_tool_calls'] );
		$this->assertSame( 'get_weather', $payload['tools'][0]['function']['name'] );

		$this->assertSame( array( 'user', 'assistant', 'tool' ), wp_list_pluck( $payload['messages'], 'role' ) );
		$this->assertSame( 'call_1', $payload['messages'][1]['tool_calls'][0]['id'] );
		$this->assertSame( 'call_1', $payload['messages'][2]['tool_call_id'] );

		// Response tool calls are preserved with JSON string arguments.
		$this->assertSame( 'get_weather', $result['choices'][0]['message']['tool_calls'][0]['function']['name'] );
		$this->assertSame( '{"city":"Paris"}', $result['choices'][0]['message']['tool_calls'][0]['function']['arguments'] );
	}

	/**
	 * Vision payload matches the fixture.
	 */
	public function test_vision_payload_matches_fixture() {
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test',
				'unsloth_model'        => 'gemma-4-26B-A4B-it-GGUF',
			)
		);

		$this->responder = function () {
			return $this->mock_response( $this->fixture( 'chat-vision.json' ), 200 );
		};

		$fixture = json_decode( $this->fixture( 'chat-request-vision.json' ), true );

		$result = $this->client->create_chat_completion( $fixture['messages'] );

		$this->assertIsArray( $result );
		$payload = json_decode( $this->requests[0]['args']['body'], true );
		$this->assertSame( $fixture, $payload );
		$this->assertSame( 'image_url', $payload['messages'][0]['content'][1]['type'] );
	}

	/**
	 * Orphaned tool messages are filtered from the payload.
	 */
	public function test_orphaned_tool_messages_are_filtered() {
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test',
				'unsloth_model'        => 'gemma-4-26B-A4B-it-GGUF',
			)
		);

		$this->responder = function () {
			return $this->mock_response( $this->fixture( 'chat.json' ), 200 );
		};

		$this->client->create_chat_completion(
			array(
				array(
					'role'    => 'user',
					'content' => 'Hi',
				),
				array(
					'role'         => 'tool',
					'tool_call_id' => 'orphan-call',
					'content'      => '{"result":1}',
				),
			)
		);

		$payload = json_decode( $this->requests[0]['args']['body'], true );
		$this->assertSame( array( 'user' ), wp_list_pluck( $payload['messages'], 'role' ) );
	}

	/**
	 * The enable_tools safety filter is opt-in only.
	 */
	public function test_enable_tools_filter_semantics() {
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test',
			)
		);

		$this->responder = function () {
			return $this->mock_response( $this->fixture( 'chat.json' ), 200 );
		};

		add_filter( 'wp_mcp_ai_unsloth_enable_server_tools', '__return_true' );

		$this->client->create_chat_completion(
			array(
				array(
					'role'    => 'user',
					'content' => 'Hi',
				),
			)
		);

		$payload = json_decode( $this->requests[0]['args']['body'], true );
		$this->assertTrue( $payload['enable_tools'] );
		$this->assertArrayNotHasKey( 'enabled_tools', $payload );
		$this->assertArrayNotHasKey( 'session_id', $payload );
	}

	/**
	 * Thinking mode matrix and per-request override precedence.
	 */
	public function test_thinking_mode_matrix() {
		$this->responder = function () {
			return $this->mock_response( $this->fixture( 'chat.json' ), 200 );
		};

		$messages = array(
			array(
				'role'    => 'user',
				'content' => 'Think',
			),
		);

		$modes = array(
			'auto' => null,
			'on'   => true,
			'off'  => false,
		);

		foreach ( $modes as $mode => $expected ) {
			$this->set_settings(
				array(
					'unsloth_endpoint_url'  => 'http://127.0.0.1:8888',
					'unsloth_api_key'       => 'sk-unsloth-test',
					'unsloth_thinking_mode' => $mode,
				)
			);

			$this->requests = array();
			$this->client->create_chat_completion( $messages );
			$payload = json_decode( $this->requests[0]['args']['body'], true );

			if ( null === $expected ) {
				$this->assertArrayNotHasKey( 'enable_thinking', $payload, 'auto must omit enable_thinking' );
			} else {
				$this->assertSame( $expected, $payload['enable_thinking'], "Mode {$mode} mapping" );
			}
		}

		// Per-request overrides win over the setting.
		$this->set_settings(
			array(
				'unsloth_endpoint_url'  => 'http://127.0.0.1:8888',
				'unsloth_api_key'       => 'sk-unsloth-test',
				'unsloth_thinking_mode' => 'on',
			)
		);

		$this->requests = array();
		$this->client->create_chat_completion( $messages, array( 'enable_thinking' => false ) );
		$payload = json_decode( $this->requests[0]['args']['body'], true );
		$this->assertFalse( $payload['enable_thinking'] );

		$this->requests = array();
		$this->client->create_chat_completion( $messages, array( 'thinking_mode' => 'off' ) );
		$payload = json_decode( $this->requests[0]['args']['body'], true );
		$this->assertFalse( $payload['enable_thinking'] );

		$this->requests = array();
		$this->client->create_chat_completion( $messages, array( 'thinking_mode' => 'auto' ) );
		$payload = json_decode( $this->requests[0]['args']['body'], true );
		$this->assertArrayNotHasKey( 'enable_thinking', $payload );
	}

	/**
	 * SSE streaming fixture is parsed and the callback receives each chunk.
	 */
	public function test_stream_parses_sse_fixture() {
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test',
				'unsloth_model'        => 'gemma-4-26B-A4B-it-GGUF',
			)
		);

		add_filter( 'wp_mcp_ai_unsloth_realtime_stream_enabled', '__return_false' );

		$this->responder = function () {
			return $this->mock_response( $this->fixture( 'stream.sse' ), 200, array( 'content-type' => 'text/event-stream' ) );
		};

		$chunks = array();
		$result = $this->client->create_chat_completion(
			array(
				array(
					'role'    => 'user',
					'content' => 'Hi',
				),
			),
			array(
				'stream'          => true,
				'stream_callback' => function ( $chunk ) use ( &$chunks ) {
					$chunks[] = $chunk;
				},
			)
		);

		$this->assertIsArray( $result );
		$this->assertCount( 5, $chunks );

		$payload = json_decode( $this->requests[0]['args']['body'], true );
		$this->assertTrue( $payload['stream'] );
		$this->assertFalse( $payload['enable_tools'] );

		$message = $result['choices'][0]['message'];
		$this->assertSame( 'Hello!', $message['content'][0]['text'] );
		$this->assertSame( 'Thinking...', $message['reasoning_content'] );
		$this->assertSame( 'call_9', $message['tool_calls'][0]['id'] );
		$this->assertSame( 'get_weather', $message['tool_calls'][0]['function']['name'] );
		$this->assertSame( '{"city":"Paris"}', $message['tool_calls'][0]['function']['arguments'] );
		$this->assertSame( 'tool_calls', $result['choices'][0]['finish_reason'] );
		$this->assertSame( 'chatcmpl-unsloth-stream', $result['id'] );
	}

	/**
	 * A streaming request that receives plain JSON falls back to normalisation.
	 */
	public function test_stream_plain_json_fallback() {
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test',
			)
		);

		add_filter( 'wp_mcp_ai_unsloth_realtime_stream_enabled', '__return_false' );

		$this->responder = function () {
			return $this->mock_response( $this->fixture( 'chat.json' ), 200 );
		};

		$result = $this->client->create_chat_completion(
			array(
				array(
					'role'    => 'user',
					'content' => 'Hi',
				),
			),
			array( 'stream' => true )
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'Hello! How can I help?', $result['choices'][0]['message']['content'][0]['text'] );
	}

	/**
	 * Think blocks in content are moved to reasoning_content.
	 */
	public function test_think_block_extraction() {
		$body = wp_json_encode(
			array(
				'id'      => 'chatcmpl-think',
				'model'   => 'reasoning-model',
				'choices' => array(
					array(
						'index'   => 0,
						'message' => array(
							'role'    => 'assistant',
							'content' => '<think>Step one. Step two.</think>Final answer.',
						),
					),
				),
			)
		);

		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test',
			)
		);
		$this->responder = function () use ( $body ) {
			return $this->mock_response( $body, 200 );
		};

		$result = $this->client->create_chat_completion(
			array(
				array(
					'role'    => 'user',
					'content' => 'Hi',
				),
			)
		);

		$this->assertSame( 'Step one. Step two.', $result['choices'][0]['message']['reasoning_content'] );
		$this->assertSame( 'Final answer.', $result['choices'][0]['message']['content'][0]['text'] );
	}

	/**
	 * Chat error mapping and no secrets in messages.
	 */
	public function test_chat_error_mapping() {
		$secret = 'sk-unsloth-never-in-errors';
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => $secret,
			)
		);

		$cases = array(
			array( 'error-401.json', 401, 'wp_mcp_ai_unsloth_unauthorized' ),
			array( 'error-404.json', 404, 'wp_mcp_ai_unsloth_not_found' ),
			array( 'error-500.json', 500, 'wp_mcp_ai_unsloth_server_error' ),
		);

		foreach ( $cases as $case ) {
			list( $fixture, $code, $expected ) = $case;

			$this->responder = function () use ( $fixture, $code ) {
				return $this->mock_response( $this->fixture( $fixture ), $code );
			};

			$result = $this->client->create_chat_completion(
				array(
					array(
						'role'    => 'user',
						'content' => 'Hi',
					),
				)
			);

			$this->assertWPError( $result );
			$this->assertSame( $expected, $result->get_error_code() );
			$this->assertStringNotContainsString( $secret, $result->get_error_message() );
			$this->assertStringNotContainsString( $secret, wp_json_encode( $result->get_error_data() ) );
		}
	}

	/**
	 * Missing messages argument returns a WP_Error without HTTP.
	 */
	public function test_empty_messages_returns_error_without_http() {
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test',
			)
		);

		$result = $this->client->create_chat_completion( array() );
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_missing_messages', $result->get_error_code() );
		$this->assertCount( 0, $this->requests );
	}
}
