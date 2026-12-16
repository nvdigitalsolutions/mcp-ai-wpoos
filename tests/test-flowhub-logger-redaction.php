<?php
/**
 * Tests for Flowhub credential redaction in HTTP debug logs.
 *
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */
class WP_MCP_AI_FlowHub_Logger_Redaction_Tests extends WP_UnitTestCase {

	/**
	 * Captured log entries.
	 *
	 * @var array
	 */
	private $captured_entries = array();

	/**
	 * Set up test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		WP_MCP_AI_HTTP::bootstrap();
		$this->captured_entries = array();
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, array( 'enable_logging' => true ) );
		add_filter( 'wp_mcp_ai_log_entry', array( $this, 'capture_log_entry' ), 10, 4 );
	}

	/**
	 * Tear down test environment.
	 */
	public function tearDown(): void {
		remove_filter( 'wp_mcp_ai_log_entry', array( $this, 'capture_log_entry' ), 10 );
		parent::tearDown();
	}

	/**
	 * Capture emitted log entries.
	 *
	 * @param array $entry Prepared log entry.
	 * @return array
	 */
	public function capture_log_entry( $entry ) {
		$this->captured_entries[] = $entry;
		return $entry;
	}

	/**
	 * The Flowhub `key` request header is redacted.
	 */
	public function test_flowhub_key_header_is_redacted() {
		$request_args = array(
			'method'  => 'GET',
			'headers' => array(
				'clientId' => 'client-123',
				'key'      => 'legacy-flowhub-secret',
			),
		);

		do_action(
			'http_api_debug',
			$request_args,
			'request',
			'Requests_Transport_cURL',
			$request_args,
			'https://api.flowhub.co/v1/customers'
		);

		$this->assertCount( 1, $this->captured_entries );
		$headers = $this->captured_entries[0]['context']['request_headers'];
		$this->assertSame( '[redacted]', $headers['key'] );
		$this->assertSame( 'client-123', $headers['clientid'] );
	}

	/**
	 * OAuth token response previews do not leak access_token values.
	 */
	public function test_token_response_preview_redacts_access_token() {
		$request_args = array(
			'method'  => 'POST',
			'headers' => array( 'Content-Type' => 'application/json' ),
		);

		do_action(
			'http_api_debug',
			array(
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => '{"access_token":"eyJhbGciOiJSUzI1NiIsInR5cCI6IkpXVCJ9.abc","token_type":"Bearer","expires_in":3600,"refresh_token":"r3fr3sh"}',
			),
			'response',
			'Requests_Transport_cURL',
			$request_args,
			'https://flowhub.auth0.com/oauth/token'
		);

		$this->assertCount( 1, $this->captured_entries );
		$preview = $this->captured_entries[0]['context']['response_body']['preview'];
		$this->assertStringNotContainsString( 'eyJhbGciOiJSUzI1NiIsInR5cCI6IkpXVCJ9.abc', $preview );
		$this->assertStringNotContainsString( 'r3fr3sh', $preview );
		$this->assertStringContainsString( '[redacted]', $preview );
	}

	/**
	 * Generic JSON secret keys are masked too.
	 */
	public function test_json_secret_fields_are_redacted() {
		$request_args = array( 'method' => 'POST' );

		do_action(
			'http_api_debug',
			array(
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'headers'  => array(),
				'body'     => '{"client_secret":"super-secret","password":"hunter2","token":"tok-123"}',
			),
			'response',
			'Requests_Transport_cURL',
			$request_args,
			'https://example.test/token'
		);

		$preview = $this->captured_entries[0]['context']['response_body']['preview'];
		$this->assertStringNotContainsString( 'super-secret', $preview );
		$this->assertStringNotContainsString( 'hunter2', $preview );
		$this->assertStringNotContainsString( 'tok-123', $preview );
	}
}
