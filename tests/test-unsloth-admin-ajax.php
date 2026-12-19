<?php
/**
 * Tests for the Unsloth admin AJAX handlers.
 *
 * Covers the connection test / model fetch endpoints (nonce, capability,
 * missing endpoint, missing key without HTTP, success with bearer auth,
 * error mapping, SSRF policy, /v1 normalisation) and the model selector
 * endpoint accepting `unsloth` as a provider.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Test class for Unsloth AJAX handlers.
 *
 * @group unsloth
 */
class WP_MCP_AI_Unsloth_Admin_Ajax_Tests extends WP_MCP_AI_Ajax_TestCase {

	/**
	 * Nonce action used by the admin settings AJAX handlers.
	 */
	const SETTINGS_NONCE = 'wp-mcp-ai-settings';

	/**
	 * Nonce action accepted by the model-selector handler.
	 */
	const MODEL_SELECTOR_NONCE = 'wp-mcp-ai-model-selector';

	/**
	 * Recorded HTTP requests.
	 *
	 * @var array
	 */
	protected $requests = array();

	/**
	 * Optional responder callable for intercepted HTTP.
	 *
	 * @var callable|null
	 */
	protected $responder = null;

	/**
	 * Previous value of the UNSLOTH_API_KEY environment variable.
	 *
	 * @var string|false
	 */
	protected $previous_env = false;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->requests  = array();
		$this->responder = null;

		// Take full control of pre_http_request so unexpected requests fail loudly
		// instead of receiving the shared base-class generic 200. Install before
		// admin_init so the update checks fired by that action are intercepted
		// deterministically.
		remove_filter( 'pre_http_request', array( $this, 'filter_pre_http_request' ), 10 );
		add_filter( 'pre_http_request', array( $this, 'intercept_http' ), 10, 3 );

		if ( ! did_action( 'admin_init' ) ) {
			do_action( 'admin_init' );
		}

		if ( ! class_exists( 'WP_MCP_AI_Admin_AJAX_Handlers' ) ) {
			require_once WP_MCP_AI_PATH . 'includes/admin/class-wp-mcp-ai-admin-ajax-handlers.php';
		}

		$handlers = new WP_MCP_AI_Admin_AJAX_Handlers();
		$actions  = array(
			'wp_ajax_wp_mcp_ai_test_unsloth_connection',
			'wp_ajax_wp_mcp_ai_fetch_unsloth_models',
			'wp_ajax_wp_mcp_ai_get_models_for_provider',
		);

		foreach ( $actions as $action ) {
			if ( ! has_action( $action ) ) {
				add_action( $action, array( $handlers, 'safe_ajax_handler' ) );
			}
		}

		$this->previous_env = getenv( 'UNSLOTH_API_KEY' );
		putenv( 'UNSLOTH_API_KEY' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Isolates AJAX tests from ambient env keys.

		delete_option( WP_MCP_AI_Admin_Settings::OPTION_NAME );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		WP_MCP_AI_Credential_Resolver::clear_cache();
		delete_transient( WP_MCP_AI_Unsloth_Client::MODELS_TRANSIENT );
		delete_transient( WP_MCP_AI_Unsloth_Client::CONNECTIVITY_TRANSIENT );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'intercept_http' ), 10 );
		remove_all_filters( 'wp_mcp_ai_allowed_ai_provider_hosts' );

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
	 * Intercept outbound HTTP requests.
	 *
	 * @param mixed  $pre  Pre-empted response.
	 * @param array  $args Request arguments.
	 * @param string $url  Request URL.
	 * @return array|WP_Error
	 */
	public function intercept_http( $pre, $args, $url ) {
		// Ignore unrelated platform HTTP (e.g. wp.org update checks fired by
		// the AJAX harness's admin_init) so it neither pollutes the request log
		// nor fails the update API's array_walk().
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( ! in_array( $host, array( '127.0.0.1', 'localhost', 'host.docker.internal', '192.168.1.42', '169.254.169.254' ), true ) ) {
			return array(
				'headers'  => array( 'content-type' => 'application/json' ),
				'body'     => '{}',
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		}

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
	 * Build a faux wp_remote_* response.
	 *
	 * @param int    $code HTTP status code.
	 * @param string $body Response body.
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
	 * Load a JSON fixture from tests/fixtures/unsloth.
	 *
	 * @param string $name File name.
	 * @return string
	 */
	protected function fixture( $name ) {
		return (string) file_get_contents( dirname( __DIR__ ) . '/tests/fixtures/unsloth/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local JSON test fixture.
	}

	/**
	 * Convenience: dispatch a settings-authenticated Unsloth action as admin.
	 *
	 * @param string $action  Action name without the wp_ajax_ prefix.
	 * @param array  $payload Extra POST payload (nonce added automatically).
	 * @return array
	 */
	protected function dispatch_as_admin( $action, array $payload = array() ) {
		$this->as_admin();

		return $this->dispatch(
			$action,
			array_merge(
				array( 'nonce' => wp_create_nonce( self::SETTINGS_NONCE ) ),
				$payload
			)
		);
	}

	/**
	 * A bad nonce is rejected before any work happens.
	 */
	public function test_connection_test_rejects_invalid_nonce() {
		$this->as_admin();

		$response = $this->dispatch(
			'wp_mcp_ai_test_unsloth_connection',
			array(
				'nonce'        => 'not-a-valid-nonce',
				'endpoint_url' => 'http://127.0.0.1:8888',
				'api_key'      => 'sk-unsloth-test',
			)
		);

		$this->assertAjaxForbidden( $response );
		$this->assertCount( 0, $this->requests, 'No HTTP should be sent when the nonce is invalid.' );
	}

	/**
	 * A subscriber cannot use the endpoint.
	 */
	public function test_connection_test_requires_manage_options() {
		$this->as_subscriber();

		$response = $this->dispatch(
			'wp_mcp_ai_test_unsloth_connection',
			array(
				'nonce'        => wp_create_nonce( self::SETTINGS_NONCE ),
				'endpoint_url' => 'http://127.0.0.1:8888',
				'api_key'      => 'sk-unsloth-test',
			)
		);

		$this->assertAjaxError( $response );
		$this->assertStringContainsString( 'permission', strtolower( $response['data']['message'] ) );
		$this->assertCount( 0, $this->requests, 'No HTTP should be sent for insufficient permissions.' );
	}

	/**
	 * A missing endpoint returns an actionable error without HTTP.
	 */
	public function test_missing_endpoint_returns_error_without_http() {
		$response = $this->dispatch_as_admin(
			'wp_mcp_ai_test_unsloth_connection',
			array( 'api_key' => 'sk-unsloth-test' )
		);

		$this->assertAjaxError( $response );
		$this->assertSame( 'missing_endpoint', $response['data']['code'] );
		$this->assertStringContainsString( 'endpoint', strtolower( $response['data']['message'] ) );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * A missing key short-circuits (zero HTTP) and flags needs_key.
	 */
	public function test_missing_api_key_short_circuits_without_http() {
		$response = $this->dispatch_as_admin(
			'wp_mcp_ai_test_unsloth_connection',
			array( 'endpoint_url' => 'http://127.0.0.1:8888' )
		);

		$this->assertAjaxError( $response );
		$this->assertSame( 'needs_key', $response['data']['code'] );
		$this->assertTrue( $response['data']['needs_key'] );
		$this->assertStringContainsString( 'Settings → API', $response['data']['message'] );
		$this->assertCount( 0, $this->requests, 'An unauthenticated request must not be sent to Unsloth.' );
	}

	/**
	 * Success returns parsed models, sends the bearer header and never echoes the key.
	 */
	public function test_connection_test_success_sends_bearer_and_never_echoes_key() {
		$key             = 'sk-unsloth-test-key-123';
		$fixture         = $this->fixture( 'models.json' );
		$this->responder = function () use ( $fixture ) {
			return $this->http_response( 200, $fixture );
		};

		$response = $this->dispatch_as_admin(
			'wp_mcp_ai_test_unsloth_connection',
			array(
				'endpoint_url' => 'http://127.0.0.1:8888',
				'api_key'      => $key,
			)
		);

		$this->assertAjaxSuccess( $response );
		$data = $response['data'];

		$this->assertTrue( $data['has_key'] );
		$this->assertSame( 3, $data['model_count'] );
		$this->assertSame(
			array(
				'unsloth/gemma-3-27b-it-GGUF',
				'gemma-4-26B-A4B-it-GGUF',
				'Qwen4-35B-A3B-GGUF',
			),
			$data['models']
		);
		$this->assertSame( array( 'unsloth/gemma-3-27b-it-GGUF' ), $data['loaded_models'] );
		$this->assertArrayHasKey( 'message', $data );

		$this->assertCount( 1, $this->requests );
		$this->assertSame( 'http://127.0.0.1:8888/v1/models', $this->requests[0]['url'] );
		$this->assertSame( 'Bearer ' . $key, $this->requests[0]['args']['headers']['Authorization'] );
		$this->assertGreaterThanOrEqual( 30, (int) $this->requests[0]['args']['timeout'] );

		$this->assertStringNotContainsString( $key, (string) wp_json_encode( $response ), 'The API key must never be echoed back.' );

		$this->assertNotFalse( get_transient( WP_MCP_AI_Unsloth_Client::MODELS_TRANSIENT ) );
		$connectivity = get_transient( WP_MCP_AI_Unsloth_Client::CONNECTIVITY_TRANSIENT );
		$this->assertIsArray( $connectivity );
		$this->assertTrue( $connectivity['ok'] );
	}

	/**
	 * Fetch models action works with saved endpoint + key and no posted values.
	 */
	public function test_fetch_models_action_uses_saved_settings() {
		update_option(
			WP_MCP_AI_Admin_Settings::OPTION_NAME,
			array(
				'enable_unsloth'       => true,
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => 'sk-unsloth-saved-key',
				'unsloth_model'        => '',
			)
		);
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		WP_MCP_AI_Credential_Resolver::clear_cache();

		$fixture         = $this->fixture( 'models.json' );
		$this->responder = function () use ( $fixture ) {
			return $this->http_response( 200, $fixture );
		};

		$response = $this->dispatch_as_admin( 'wp_mcp_ai_fetch_unsloth_models' );

		$this->assertAjaxSuccess( $response );
		$this->assertTrue( $response['data']['has_key'] );
		$this->assertCount( 3, $response['data']['models'] );
		$this->assertCount( 1, $this->requests );
		$this->assertSame( 'Bearer sk-unsloth-saved-key', $this->requests[0]['args']['headers']['Authorization'] );
		$this->assertStringNotContainsString( 'sk-unsloth-saved-key', (string) wp_json_encode( $response ) );
	}

	/**
	 * A `/v1` suffix on the endpoint is normalised (no `/v1/v1`).
	 */
	public function test_v1_endpoint_is_normalised_without_duplicating_v1() {
		$fixture         = $this->fixture( 'models.json' );
		$this->responder = function () use ( $fixture ) {
			return $this->http_response( 200, $fixture );
		};

		$response = $this->dispatch_as_admin(
			'wp_mcp_ai_fetch_unsloth_models',
			array(
				'endpoint_url' => 'http://127.0.0.1:8888/v1',
				'api_key'      => 'sk-unsloth-test',
			)
		);

		$this->assertAjaxSuccess( $response );
		$this->assertCount( 1, $this->requests );
		$this->assertSame( 'http://127.0.0.1:8888/v1/models', $this->requests[0]['url'] );
		$this->assertStringNotContainsString( '/v1/v1', $this->requests[0]['url'] );
	}

	/**
	 * 401 maps to actionable key guidance without leaking the key.
	 */
	public function test_401_maps_to_key_guidance() {
		$key             = 'sk-unsloth-wrong-key';
		$fixture         = $this->fixture( 'error-401.json' );
		$this->responder = function () use ( $fixture ) {
			return $this->http_response( 401, $fixture );
		};

		$response = $this->dispatch_as_admin(
			'wp_mcp_ai_test_unsloth_connection',
			array(
				'endpoint_url' => 'http://127.0.0.1:8888',
				'api_key'      => $key,
			)
		);

		$this->assertAjaxError( $response );
		$this->assertSame( 'wp_mcp_ai_unsloth_unauthorized', $response['data']['code'] );
		$this->assertStringContainsString( 'Settings → API', $response['data']['message'] );
		$this->assertStringNotContainsString( $key, (string) wp_json_encode( $response ) );
	}

	/**
	 * 404 maps to endpoint/port guidance.
	 */
	public function test_404_maps_to_endpoint_guidance() {
		$fixture         = $this->fixture( 'error-404.json' );
		$this->responder = function () use ( $fixture ) {
			return $this->http_response( 404, $fixture );
		};

		$response = $this->dispatch_as_admin(
			'wp_mcp_ai_test_unsloth_connection',
			array(
				'endpoint_url' => 'http://127.0.0.1:8888',
				'api_key'      => 'sk-unsloth-test',
			)
		);

		$this->assertAjaxError( $response );
		$this->assertSame( 'wp_mcp_ai_unsloth_not_found', $response['data']['code'] );
		$this->assertStringContainsString( '404', $response['data']['message'] );
		$this->assertStringContainsString( '/v1/models', $response['data']['message'] );
	}

	/**
	 * 500 maps to the server-crash guidance.
	 */
	public function test_500_maps_to_server_error_guidance() {
		$fixture         = $this->fixture( 'error-500.json' );
		$this->responder = function () use ( $fixture ) {
			return $this->http_response( 500, $fixture );
		};

		$response = $this->dispatch_as_admin(
			'wp_mcp_ai_test_unsloth_connection',
			array(
				'endpoint_url' => 'http://127.0.0.1:8888',
				'api_key'      => 'sk-unsloth-test',
			)
		);

		$this->assertAjaxError( $response );
		$this->assertSame( 'wp_mcp_ai_unsloth_server_error', $response['data']['code'] );
		$this->assertStringContainsString( 'Reload the model', $response['data']['message'] );
	}

	/**
	 * Transport failures produce connection guidance rather than a stack trace.
	 */
	public function test_transport_error_maps_to_connection_guidance() {
		$this->responder = function () {
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 30000 milliseconds' );
		};

		$response = $this->dispatch_as_admin(
			'wp_mcp_ai_test_unsloth_connection',
			array(
				'endpoint_url' => 'http://127.0.0.1:8888',
				'api_key'      => 'sk-unsloth-test',
			)
		);

		$this->assertAjaxError( $response );
		$this->assertNotEmpty( $response['data']['code'] );
		$this->assertNotEmpty( $response['data']['message'] );
		$this->assertStringNotContainsString( 'sk-unsloth-test', (string) wp_json_encode( $response ) );
	}

	/**
	 * Cloud metadata addresses are blocked before any request is sent.
	 */
	public function test_ssrf_blocks_cloud_metadata_endpoint() {
		$response = $this->dispatch_as_admin(
			'wp_mcp_ai_test_unsloth_connection',
			array(
				'endpoint_url' => 'http://169.254.169.254',
				'api_key'      => 'sk-unsloth-test',
			)
		);

		$this->assertAjaxError( $response );
		$this->assertSame( 'wp_mcp_ai_blocked_host', $response['data']['code'] );
		$this->assertStringContainsString( 'metadata', strtolower( $response['data']['message'] ) );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * Private LAN hosts are blocked by default.
	 */
	public function test_ssrf_blocks_private_lan_host_without_filter() {
		$response = $this->dispatch_as_admin(
			'wp_mcp_ai_test_unsloth_connection',
			array(
				'endpoint_url' => 'http://192.168.1.42:8888',
				'api_key'      => 'sk-unsloth-test',
			)
		);

		$this->assertAjaxError( $response );
		$this->assertSame( 'wp_mcp_ai_blocked_host', $response['data']['code'] );
		$this->assertStringContainsString( 'wp_mcp_ai_allowed_ai_provider_hosts', $response['data']['message'] );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * The allowed-hosts filter whitelists a private LAN host.
	 */
	public function test_ssrf_allows_private_lan_host_when_whitelisted() {
		add_filter(
			'wp_mcp_ai_allowed_ai_provider_hosts',
			static function ( $hosts ) {
				$hosts   = is_array( $hosts ) ? $hosts : array();
				$hosts[] = '192.168.1.42';
				return $hosts;
			}
		);

		$fixture         = $this->fixture( 'models.json' );
		$this->responder = function () use ( $fixture ) {
			return $this->http_response( 200, $fixture );
		};

		$response = $this->dispatch_as_admin(
			'wp_mcp_ai_test_unsloth_connection',
			array(
				'endpoint_url' => 'http://192.168.1.42:8888',
				'api_key'      => 'sk-unsloth-test',
			)
		);

		$this->assertAjaxSuccess( $response );
		$this->assertCount( 1, $this->requests );
		$this->assertSame( 'http://192.168.1.42:8888/v1/models', $this->requests[0]['url'] );
	}

	/**
	 * The SSRF validator allows loopback, localhost and Docker hostnames.
	 */
	public function test_ssrf_validator_allows_local_hosts() {
		$this->assertTrue( wp_mcp_ai_validate_ai_provider_url( 'http://127.0.0.1:8888/v1/models' ) );
		$this->assertTrue( wp_mcp_ai_validate_ai_provider_url( 'http://localhost:8888/v1/models' ) );
		$this->assertTrue( wp_mcp_ai_validate_ai_provider_url( 'http://host.docker.internal:8888/v1/models' ) );

		$blocked = wp_mcp_ai_validate_ai_provider_url( 'http://169.254.169.254/latest/meta-data' );
		$this->assertWPError( $blocked );
		$this->assertSame( 'wp_mcp_ai_blocked_host', $blocked->get_error_code() );

		$private = wp_mcp_ai_validate_ai_provider_url( 'http://192.168.1.42:8888/v1/models' );
		$this->assertWPError( $private );
		$this->assertSame( 'wp_mcp_ai_blocked_host', $private->get_error_code() );
	}

	/**
	 * The get_models_for_provider AJAX handler accepts unsloth and returns prefixed model entries.
	 */
	public function test_get_models_for_provider_accepts_unsloth() {
		update_option(
			WP_MCP_AI_Admin_Settings::OPTION_NAME,
			array(
				'enable_unsloth'       => true,
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_model'        => 'unsloth/gemma-3-27b-it-GGUF',
			)
		);
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		WP_MCP_AI_Credential_Resolver::clear_cache();

		$this->as_admin();

		$response = $this->dispatch(
			'wp_mcp_ai_get_models_for_provider',
			array(
				'nonce'    => wp_create_nonce( self::MODEL_SELECTOR_NONCE ),
				'provider' => 'unsloth',
			)
		);

		$this->assertAjaxSuccess( $response );
		$this->assertArrayHasKey( 'models', $response['data'] );
		$this->assertArrayHasKey( 'unsloth/gemma-3-27b-it-GGUF', $response['data']['models'] );
		$this->assertStringContainsString( '[Unsloth]', $response['data']['models']['unsloth/gemma-3-27b-it-GGUF'] );
	}

	/**
	 * The get_models_for_provider AJAX handler rejects an unknown provider.
	 */
	public function test_get_models_for_provider_rejects_unknown_provider() {
		$this->as_admin();

		$response = $this->dispatch(
			'wp_mcp_ai_get_models_for_provider',
			array(
				'nonce'    => wp_create_nonce( self::MODEL_SELECTOR_NONCE ),
				'provider' => 'definitely_not_a_provider',
			)
		);

		$this->assertAjaxError( $response );
		$this->assertStringContainsString( 'Invalid provider', $response['data']['message'] );
	}
}
