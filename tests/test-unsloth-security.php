<?php
/**
 * Security regression locks for the Unsloth provider.
 *
 * Locks the non-negotiables: Unsloth always requires credentials, the SSRF
 * host policy is unchanged, chat payloads always opt out of server-side tools
 * unless the advanced filter explicitly overrides it, thinking mode resolution
 * is bounded, and API keys never appear in error output.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Test class for Unsloth security invariants.
 *
 * @group unsloth
 * @group security
 */
class WP_MCP_AI_Unsloth_Security_Tests extends WP_UnitTestCase {

	/**
	 * Recorded HTTP requests.
	 *
	 * @var array
	 */
	protected $requests = array();

	/**
	 * Optional responder.
	 *
	 * @var callable|null
	 */
	protected $responder = null;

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
		putenv( 'UNSLOTH_API_KEY' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Isolates security tests from ambient env keys.

		delete_option( WP_MCP_AI_Admin_Settings::OPTION_NAME );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		WP_MCP_AI_Credential_Resolver::clear_cache();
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
		remove_all_filters( 'wp_mcp_ai_allowed_ai_provider_hosts' );
		remove_all_filters( 'wp_mcp_ai_unsloth_enable_server_tools' );

		if ( false === $this->previous_env || null === $this->previous_env ) {
			putenv( 'UNSLOTH_API_KEY' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Restores the environment variable.
		} else {
			putenv( 'UNSLOTH_API_KEY=' . $this->previous_env ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Restores the environment variable.
		}

		delete_option( WP_MCP_AI_Admin_Settings::OPTION_NAME );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		WP_MCP_AI_Credential_Resolver::clear_cache();
		delete_transient( WP_MCP_AI_Unsloth_Client::MODELS_TRANSIENT );
		delete_transient( WP_MCP_AI_Unsloth_Client::CONNECTIVITY_TRANSIENT );

		parent::tearDown();
	}

	/**
	 * Intercept HTTP.
	 *
	 * @param mixed  $pre  Pre-empted.
	 * @param array  $args Args.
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
	 * Faux response.
	 *
	 * @param int    $code Status.
	 * @param string $body Body.
	 * @return array
	 */
	protected function http_response( $code, $body ) {
		return array(
			'headers'  => array( 'content-type' => 'application/json' ),
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => 200 === $code ? 'OK' : 'Error',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Load fixture.
	 *
	 * @param string $name File.
	 * @return string
	 */
	protected function fixture( $name ) {
		return (string) file_get_contents( dirname( __DIR__ ) . '/tests/fixtures/unsloth/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local JSON test fixture.
	}

	/**
	 * Seed settings.
	 *
	 * @param array $settings Settings.
	 */
	protected function set_settings( array $settings ) {
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		WP_MCP_AI_Credential_Resolver::clear_cache();
	}

	/**
	 * Unsloth is never in the no-key provider set.
	 */
	public function test_resolver_does_not_treat_unsloth_as_no_key_provider() {
		$this->assertFalse( WP_MCP_AI_Credential_Resolver::has_credentials( 'unsloth' ) );
		$this->assertNull( WP_MCP_AI_Credential_Resolver::get_api_key( 'unsloth' ) );
		$this->assertSame( 'none', WP_MCP_AI_Credential_Resolver::get_key_source( 'unsloth' ) );

		$this->set_settings( array( 'unsloth_api_key' => 'sk-unsloth-sec' ) );

		$this->assertTrue( WP_MCP_AI_Credential_Resolver::has_credentials( 'unsloth' ) );
		$this->assertSame( 'sk-unsloth-sec', WP_MCP_AI_Credential_Resolver::get_api_key( 'unsloth' ) );
	}

	/**
	 * The API key is a registered sensitive field.
	 */
	public function test_sensitive_fields_include_unsloth_api_key() {
		$fields = WP_MCP_AI_Admin_Settings_Base::get_sensitive_fields();
		$this->assertContains( 'unsloth_api_key', $fields );
	}

	/**
	 * The SSRF validator policy for Unsloth endpoints.
	 */
	public function test_ssrf_validator_policy() {
		$this->assertTrue( wp_mcp_ai_validate_ai_provider_url( 'http://127.0.0.1:8888/v1/models' ) );
		$this->assertTrue( wp_mcp_ai_validate_ai_provider_url( 'http://localhost:8888/v1/models' ) );
		$this->assertTrue( wp_mcp_ai_validate_ai_provider_url( 'http://host.docker.internal:8888/v1/models' ) );

		$metadata = wp_mcp_ai_validate_ai_provider_url( 'http://169.254.169.254/latest/meta-data' );
		$this->assertWPError( $metadata );
		$this->assertSame( 'wp_mcp_ai_blocked_host', $metadata->get_error_code() );

		$lan = wp_mcp_ai_validate_ai_provider_url( 'http://192.168.1.42:8888/v1/models' );
		$this->assertWPError( $lan );
		$this->assertSame( 'wp_mcp_ai_blocked_host', $lan->get_error_code() );
		$this->assertStringContainsString( 'wp_mcp_ai_allowed_ai_provider_hosts', $lan->get_error_message() );

		add_filter(
			'wp_mcp_ai_allowed_ai_provider_hosts',
			static function ( $hosts ) {
				$hosts   = is_array( $hosts ) ? $hosts : array();
				$hosts[] = '192.168.1.42';
				return $hosts;
			}
		);

		$this->assertTrue( wp_mcp_ai_validate_ai_provider_url( 'http://192.168.1.42:8888/v1/models' ) );
	}

	/**
	 * Chat payload invariants: enable_tools is false, never enabled_tools/session_id.
	 */
	public function test_chat_payload_always_disables_server_tools() {
		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-test',
				'unsloth_model'        => 'gemma-4-26B-A4B-it-GGUF',
			)
		);

		$chat            = $this->fixture( 'chat.json' );
		$this->responder = function () use ( $chat ) {
			return $this->http_response( 200, $chat );
		};

		$client = new WP_MCP_AI_Unsloth_Client();
		$client->create_chat_completion(
			array(
				array(
					'role'    => 'user',
					'content' => 'Hello',
				),
			),
			array( 'enable_tools' => true )
		);

		$this->assertCount( 1, $this->requests );
		$payload = json_decode( $this->requests[0]['args']['body'], true );
		$this->assertFalse( $payload['enable_tools'], 'Options must not be able to enable Unsloth host tools.' );
		$this->assertArrayNotHasKey( 'enabled_tools', $payload );
		$this->assertArrayNotHasKey( 'session_id', $payload );

		// The advanced filter can explicitly opt in.
		add_filter( 'wp_mcp_ai_unsloth_enable_server_tools', '__return_true' );

		$client->create_chat_completion(
			array(
				array(
					'role'    => 'user',
					'content' => 'Hello again',
				),
			)
		);

		$this->assertCount( 2, $this->requests );
		$payload = json_decode( $this->requests[1]['args']['body'], true );
		$this->assertTrue( $payload['enable_tools'] );
		$this->assertArrayNotHasKey( 'enabled_tools', $payload );
		$this->assertArrayNotHasKey( 'session_id', $payload );
	}

	/**
	 * Thinking mode resolution: auto omits the key, on/off send the bool, per-request overrides win.
	 */
	public function test_thinking_mode_matrix_and_override() {
		$chat            = $this->fixture( 'chat.json' );
		$this->responder = function () use ( $chat ) {
			return $this->http_response( 200, $chat );
		};

		$messages = array(
			array(
				'role'    => 'user',
				'content' => 'Hi',
			),
		);

		// auto (default) omits enable_thinking.
		$this->set_settings(
			array(
				'unsloth_endpoint_url'  => 'http://127.0.0.1:8888',
				'unsloth_api_key'       => 'sk-unsloth-test',
				'unsloth_thinking_mode' => 'auto',
			)
		);
		$client = new WP_MCP_AI_Unsloth_Client();
		$client->create_chat_completion( $messages );
		$payload = json_decode( $this->requests[0]['args']['body'], true );
		$this->assertArrayNotHasKey( 'enable_thinking', $payload );

		// on sends true.
		$this->set_settings(
			array(
				'unsloth_endpoint_url'  => 'http://127.0.0.1:8888',
				'unsloth_api_key'       => 'sk-unsloth-test',
				'unsloth_thinking_mode' => 'on',
			)
		);
		$client = new WP_MCP_AI_Unsloth_Client();
		$client->create_chat_completion( $messages );
		$payload = json_decode( $this->requests[1]['args']['body'], true );
		$this->assertTrue( $payload['enable_thinking'] );

		// off sends false.
		$this->set_settings(
			array(
				'unsloth_endpoint_url'  => 'http://127.0.0.1:8888',
				'unsloth_api_key'       => 'sk-unsloth-test',
				'unsloth_thinking_mode' => 'off',
			)
		);
		$client = new WP_MCP_AI_Unsloth_Client();
		$client->create_chat_completion( $messages );
		$payload = json_decode( $this->requests[2]['args']['body'], true );
		$this->assertFalse( $payload['enable_thinking'] );

		// Per-request enable_thinking overrides the setting.
		$client->create_chat_completion( $messages, array( 'enable_thinking' => true ) );
		$payload = json_decode( $this->requests[3]['args']['body'], true );
		$this->assertTrue( $payload['enable_thinking'] );

		// Invalid settings value falls back to auto.
		$this->set_settings(
			array(
				'unsloth_endpoint_url'  => 'http://127.0.0.1:8888',
				'unsloth_api_key'       => 'sk-unsloth-test',
				'unsloth_thinking_mode' => 'bogus',
			)
		);
		$client = new WP_MCP_AI_Unsloth_Client();
		$this->assertSame( 'auto', $client->get_thinking_mode() );
		$client->create_chat_completion( $messages );
		$payload = json_decode( $this->requests[4]['args']['body'], true );
		$this->assertArrayNotHasKey( 'enable_thinking', $payload );
	}

	/**
	 * API keys never appear in error output.
	 */
	public function test_api_key_never_appears_in_error_output() {
		$key = 'sk-unsloth-super-secret-value';

		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => $key,
				'unsloth_model'        => 'gemma-4-26B-A4B-it-GGUF',
			)
		);

		$error_body      = $this->fixture( 'error-401.json' );
		$this->responder = function () use ( $error_body ) {
			return $this->http_response( 401, $error_body );
		};

		$client = new WP_MCP_AI_Unsloth_Client();
		$result = $client->create_chat_completion(
			array(
				array(
					'role'    => 'user',
					'content' => 'Hello',
				),
			)
		);

		$this->assertWPError( $result );

		$encoded = wp_json_encode(
			array(
				'message' => $result->get_error_message(),
				'code'    => $result->get_error_code(),
				'data'    => $result->get_error_data(),
			)
		);
		$this->assertStringNotContainsString( $key, (string) $encoded );
	}
}
