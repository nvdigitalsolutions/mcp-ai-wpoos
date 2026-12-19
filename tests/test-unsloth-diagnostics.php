<?php
/**
 * Tests for the Unsloth row on the AI Provider Connectivity Diagnostics page.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Test class for the Unsloth diagnostics card and AJAX test provider path.
 *
 * @group unsloth
 */
class WP_MCP_AI_Unsloth_Diagnostics_Tests extends WP_MCP_AI_Ajax_TestCase {

	/**
	 * Nonce action used by the provider diagnostic AJAX handler.
	 */
	const DIAG_NONCE = 'wp-mcp-ai-provider-diagnostic';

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

		remove_filter( 'pre_http_request', array( $this, 'filter_pre_http_request' ), 10 );

		if ( ! class_exists( 'WP_MCP_AI_Provider_Diagnostics' ) ) {
			require_once WP_MCP_AI_PATH . 'includes/admin/class-wp-mcp-ai-provider-diagnostics.php';
		}
		WP_MCP_AI_Provider_Diagnostics::init();

		$this->previous_env = getenv( 'UNSLOTH_API_KEY' );
		putenv( 'UNSLOTH_API_KEY' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Isolates diagnostics tests from ambient env keys.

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
	 * Intercept outbound HTTP.
	 *
	 * @param mixed  $pre  Pre-empted value.
	 * @param array  $args Args.
	 * @param string $url  URL.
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
	 * Faux HTTP response.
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
	 * Load a fixture.
	 *
	 * @param string $name File name.
	 * @return string
	 */
	protected function fixture( $name ) {
		return (string) file_get_contents( dirname( __DIR__ ) . '/tests/fixtures/unsloth/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local JSON test fixture.
	}

	/**
	 * Run render_page() and return the Unsloth card markup.
	 *
	 * @return string
	 */
	protected function render_unsloth_card() {
		ob_start();
		WP_MCP_AI_Provider_Diagnostics::render_page();
		$html = (string) ob_get_clean();

		$start = strpos( $html, '6b. Unsloth (Local AI)' );
		$this->assertNotFalse( $start, 'Unsloth card heading should be present.' );
		$end = strpos( $html, '<!-- Cloudflare Workers AI -->', $start );
		$this->assertNotFalse( $end, 'Unsloth card should be followed by the Cloudflare card.' );

		return substr( $html, $start, $end - $start );
	}

	/**
	 * Unconfigured card shows the missing state and a disabled button.
	 */
	public function test_card_shows_unconfigured_state() {
		$card = $this->render_unsloth_card();

		$this->assertStringContainsString( 'Not Configured', $card );
		$this->assertStringContainsString( 'API key missing', $card );
		$this->assertStringContainsString( 'data-provider="unsloth"', $card );
		$this->assertStringContainsString( 'disabled', $card );
		$this->assertStringContainsString( 'subtab=unsloth', $card );
	}

	/**
	 * Configured card shows the configuration without leaking the key.
	 */
	public function test_card_shows_configured_state_without_leaking_key() {
		$key = 'sk-unsloth-super-secret-key-987654';

		update_option(
			WP_MCP_AI_Admin_Settings::OPTION_NAME,
			array(
				'enable_unsloth'       => true,
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_model'        => 'unsloth/gemma-3-27b-it-GGUF',
				'unsloth_api_key'      => $key,
			)
		);
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		WP_MCP_AI_Credential_Resolver::clear_cache();

		$card = $this->render_unsloth_card();

		$this->assertStringContainsString( 'http://127.0.0.1:8888', $card );
		$this->assertStringContainsString( 'unsloth/gemma-3-27b-it-GGUF', $card );
		$this->assertStringContainsString( 'API key configured', $card );
		$this->assertStringContainsString( '--disable-tools', $card );
		$this->assertStringContainsString( 'data-provider="unsloth"', $card );
		$this->assertStringNotContainsString( 'disabled', $this->extract_unsloth_button( $card ) );
		$this->assertStringNotContainsString( $key, $card, 'The stored API key must never appear in the diagnostics markup.' );
		$this->assertStringNotContainsString( 'super-secret', $card );
	}

	/**
	 * Extract the Unsloth test button markup.
	 *
	 * @param string $card Card HTML.
	 * @return string
	 */
	protected function extract_unsloth_button( $card ) {
		if ( ! preg_match( '/<button[^>]*data-provider="unsloth"[^>]*>/s', $card, $m ) ) {
			$this->fail( 'Unsloth test button not found.' );
		}
		return $m[0];
	}

	/**
	 * Dispatch the provider diagnostic AJAX action as admin.
	 *
	 * @param array $payload Extra payload.
	 * @return array
	 */
	protected function dispatch_diagnostic( array $payload = array() ) {
		$this->as_admin();

		return $this->dispatch(
			'wp_mcp_ai_test_provider',
			array_merge(
				array(
					'nonce'    => wp_create_nonce( self::DIAG_NONCE ),
					'provider' => 'unsloth',
				),
				$payload
			)
		);
	}

	/**
	 * Diagnostic AJAX rejects an invalid nonce.
	 */
	public function test_diagnostic_ajax_rejects_invalid_nonce() {
		$this->as_admin();

		$response = $this->dispatch(
			'wp_mcp_ai_test_provider',
			array(
				'nonce'    => 'invalid',
				'provider' => 'unsloth',
			)
		);

		$this->assertAjaxForbidden( $response );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * Missing endpoint returns guidance without HTTP.
	 */
	public function test_diagnostic_ajax_missing_endpoint() {
		$response = $this->dispatch_diagnostic();

		$this->assertAjaxError( $response );
		$this->assertStringContainsString( 'endpoint URL is not configured', $response['data']['message'] );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * Missing key returns unauthorized guidance without sending HTTP.
	 */
	public function test_diagnostic_ajax_missing_key_short_circuits() {
		update_option(
			WP_MCP_AI_Admin_Settings::OPTION_NAME,
			array( 'unsloth_endpoint_url' => 'http://127.0.0.1:8888' )
		);
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		WP_MCP_AI_Credential_Resolver::clear_cache();

		$response = $this->dispatch_diagnostic();

		$this->assertAjaxError( $response );
		$this->assertStringContainsString( 'Settings → API', $response['data']['message'] );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * Success returns model counts and sends the bearer header.
	 */
	public function test_diagnostic_ajax_success() {
		$key     = 'sk-unsloth-diag-key';
		$fixture = $this->fixture( 'models.json' );

		update_option(
			WP_MCP_AI_Admin_Settings::OPTION_NAME,
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => $key,
			)
		);
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		WP_MCP_AI_Credential_Resolver::clear_cache();

		$this->responder = function () use ( $fixture ) {
			return $this->http_response( 200, $fixture );
		};

		$response = $this->dispatch_diagnostic();

		$this->assertAjaxSuccess( $response );
		$this->assertSame( 3, $response['data']['model_count'] );
		$this->assertCount( 3, $response['data']['models'] );
		$this->assertSame( array( 'unsloth/gemma-3-27b-it-GGUF' ), $response['data']['loaded_models'] );
		$this->assertCount( 1, $this->requests );
		$this->assertSame( 'Bearer ' . $key, $this->requests[0]['args']['headers']['Authorization'] );
		$this->assertStringNotContainsString( $key, (string) wp_json_encode( $response ) );
	}

	/**
	 * A 401 from the server maps to key guidance with no secret echoed.
	 */
	public function test_diagnostic_ajax_401_guidance() {
		$key     = 'sk-unsloth-wrong-key';
		$fixture = $this->fixture( 'error-401.json' );

		update_option(
			WP_MCP_AI_Admin_Settings::OPTION_NAME,
			array(
				'unsloth_endpoint_url' => 'http://127.0.0.1:8888',
				'unsloth_api_key'      => $key,
			)
		);
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		WP_MCP_AI_Credential_Resolver::clear_cache();

		$this->responder = function () use ( $fixture ) {
			return $this->http_response( 401, $fixture );
		};

		$response = $this->dispatch_diagnostic();

		$this->assertAjaxError( $response );
		$this->assertStringContainsString( 'Settings → API', $response['data']['message'] );
		$this->assertStringNotContainsString( $key, (string) wp_json_encode( $response ) );
	}
}
