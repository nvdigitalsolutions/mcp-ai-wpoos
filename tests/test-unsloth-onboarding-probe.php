<?php
/**
 * Tests for WP_MCP_AI_Onboarding_Provider_Probe with the Unsloth provider.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Test class for the Unsloth onboarding probe.
 *
 * @group unsloth
 */
class WP_MCP_AI_Unsloth_Onboarding_Probe_Tests extends WP_UnitTestCase {

	/**
	 * Recorded HTTP requests.
	 *
	 * @var array
	 */
	protected $requests = array();

	/**
	 * Optional responder callable.
	 *
	 * @var callable|null
	 */
	protected $responder = null;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		delete_option( WP_MCP_AI_Admin_Settings::OPTION_NAME );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		WP_MCP_AI_Onboarding_Provider_Probe::clear_cache( 'unsloth' );

		$this->requests  = array();
		$this->responder = null;

		add_filter( 'pre_http_request', array( $this, 'intercept_http' ), 10, 3 );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'intercept_http' ), 10 );
		delete_option( WP_MCP_AI_Admin_Settings::OPTION_NAME );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		WP_MCP_AI_Onboarding_Provider_Probe::clear_cache( 'unsloth' );
		parent::tearDown();
	}

	/**
	 * Intercept HTTP.
	 *
	 * @param mixed  $pre  Pre-empted value.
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
	 * Load fixture content.
	 *
	 * @param string $name File name.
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
		WP_MCP_AI_Onboarding_Provider_Probe::clear_cache( 'unsloth' );
	}

	/**
	 * Missing endpoint fails cleanly without HTTP.
	 */
	public function test_probe_missing_endpoint_returns_error() {
		$result = WP_MCP_AI_Onboarding_Provider_Probe::probe( 'unsloth', true );

		$this->assertSame( 'failed', $result['status'] );
		$this->assertSame( 'missing_endpoint', $result['error_code'] );
		$this->assertStringContainsString( 'Unsloth endpoint URL', $result['message'] );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * Missing key fails with auth_failed and no HTTP.
	 */
	public function test_probe_missing_key_returns_auth_failed_without_http() {
		$this->set_settings( array( 'unsloth_endpoint_url' => 'http://127.0.0.1:8888' ) );

		$result = WP_MCP_AI_Onboarding_Provider_Probe::probe( 'unsloth', true );

		$this->assertSame( 'failed', $result['status'] );
		$this->assertSame( 'auth_failed', $result['error_code'] );
		$this->assertStringContainsString( 'Settings → API', $result['message'] );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * Successful probe hits /v1/models with bearer auth, uses the first model
	 * when none is configured, and sends enable_tools=false on chat/tool probes.
	 */
	public function test_probe_success_sends_bearer_and_invariants() {
		$key         = 'sk-unsloth-probe-key';
		$models_body = $this->fixture( 'models.json' );
		$chat_body   = $this->fixture( 'chat.json' );

		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => $key,
			)
		);

		$this->responder = function ( $url ) use ( $models_body, $chat_body ) {
			if ( false !== strpos( $url, '/models' ) ) {
				return $this->http_response( 200, $models_body );
			}
			return $this->http_response( 200, $chat_body );
		};

		$result = WP_MCP_AI_Onboarding_Provider_Probe::probe( 'unsloth', true );

		$this->assertSame( 'verified', $result['status'] );
		$this->assertTrue( $result['capabilities']['chat'] );
		$this->assertTrue( $result['capabilities']['tool_calling'] );
		$this->assertSame( 'unsloth/gemma-3-27b-it-GGUF', $result['model'] );
		$this->assertContains( 'unsloth/gemma-3-27b-it-GGUF', $result['models'] );

		$this->assertGreaterThanOrEqual( 3, count( $this->requests ) );

		$models_request = $this->requests[0];
		$this->assertSame( 'http://127.0.0.1:8888/v1/models', $models_request['url'] );
		$this->assertSame( 'Bearer ' . $key, $models_request['args']['headers']['Authorization'] );

		$chat_request = $this->requests[1];
		$this->assertSame( 'http://127.0.0.1:8888/v1/chat/completions', $chat_request['url'] );
		$chat_payload = json_decode( $chat_request['args']['body'], true );
		$this->assertFalse( $chat_payload['enable_tools'] );
		$this->assertSame( 'unsloth/gemma-3-27b-it-GGUF', $chat_payload['model'] );
		$this->assertArrayNotHasKey( 'enabled_tools', $chat_payload );
		$this->assertArrayNotHasKey( 'session_id', $chat_payload );

		$tools_request = $this->requests[2];
		$tools_payload = json_decode( $tools_request['args']['body'], true );
		$this->assertFalse( $tools_payload['enable_tools'] );
		$this->assertArrayNotHasKey( 'enabled_tools', $tools_payload );

		$this->assertStringNotContainsString( $key, (string) wp_json_encode( $result ) );
	}

	/**
	 * An endpoint ending in /v1 is not doubled.
	 */
	public function test_probe_normalises_v1_endpoint() {
		$models_body = $this->fixture( 'models.json' );
		$chat_body   = $this->fixture( 'chat.json' );

		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888/v1',
				'unsloth_api_key'      => 'sk-unsloth-probe-key',
				'unsloth_model'        => 'Qwen4-35B-A3B-GGUF',
			)
		);

		$this->responder = function ( $url ) use ( $models_body, $chat_body ) {
			if ( false !== strpos( $url, '/models' ) ) {
				return $this->http_response( 200, $models_body );
			}
			return $this->http_response( 200, $chat_body );
		};

		$result = WP_MCP_AI_Onboarding_Provider_Probe::probe( 'unsloth', true );

		$this->assertSame( 'verified', $result['status'] );
		$this->assertSame( 'http://127.0.0.1:8888/v1/models', $this->requests[0]['url'] );
		$this->assertStringNotContainsString( '/v1/v1', $this->requests[0]['url'] );
		$this->assertSame( 'Qwen4-35B-A3B-GGUF', $result['model'] );
	}

	/**
	 * With no models published the configured model falls back to 'default'.
	 */
	public function test_probe_default_model_fallback_when_models_empty() {
		$models_body = $this->fixture( 'models-minimal.json' );
		$chat_body   = $this->fixture( 'chat.json' );

		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-probe-key',
			)
		);

		$this->responder = function ( $url ) use ( $models_body, $chat_body ) {
			if ( false !== strpos( $url, '/models' ) ) {
				return $this->http_response( 200, $models_body );
			}
			return $this->http_response( 200, $chat_body );
		};

		$result = WP_MCP_AI_Onboarding_Provider_Probe::probe( 'unsloth', true );

		$this->assertSame( 'default', $result['model'] );
		$chat_payload = json_decode( $this->requests[1]['args']['body'], true );
		$this->assertSame( 'default', $chat_payload['model'] );
	}

	/**
	 * A 401 on the models request maps to auth_failed.
	 */
	public function test_probe_401_returns_auth_failed() {
		$error_body = $this->fixture( 'error-401.json' );

		$this->set_settings(
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-wrong-key',
			)
		);

		$this->responder = function () use ( $error_body ) {
			return $this->http_response( 401, $error_body );
		};

		$result = WP_MCP_AI_Onboarding_Provider_Probe::probe( 'unsloth', true );

		$this->assertSame( 'failed', $result['status'] );
		$this->assertSame( 'auth_failed', $result['error_code'] );
		$this->assertFalse( $result['capabilities']['chat'] );
	}
}
