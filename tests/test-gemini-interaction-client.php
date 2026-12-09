<?php
/**
 * Tests for the Gemini Interactions API transport.
 *
 * @package WP_MCP_AI
 */

/**
 * Covers request shaping and response normalisation.
 */
class Test_Gemini_Interaction_Client extends WP_UnitTestCase {

	/**
	 * Configure a fake key.
	 */
	public function set_up() {
		parent::set_up();
		update_option( 'wp_mcp_ai_settings', array( 'gemini_api_key' => 'test_key' ) );
	}

	/**
	 * The transport sends Api-Revision and normalises ordered image blocks.
	 */
	public function test_interaction_create_normalises_steps() {
		$captured = null;
		$headers  = null;

		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( &$captured, &$headers ) {
				if ( false === strpos( $url, '/interactions' ) ) {
					return $preempt;
				}

				$captured = json_decode( $args['body'], true );
				$headers  = $args['headers'];

				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode(
						array(
							'id'    => 'int_123',
							'steps' => array(
								array(
									'type'    => 'model_output',
									'content' => array(
										array(
											'type'      => 'image',
											'mime_type' => 'image/png',
											'data'      => base64_encode( 'layer-one' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Test fixture payload.
										),
										array(
											'type'      => 'image',
											'mime_type' => 'image/png',
											'data'      => base64_encode( 'layer-two' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Test fixture payload.
										),
										array(
											'type' => 'text',
											'text' => 'ok',
										),
									),
								),
							),
							'usage' => array( 'total_tokens' => 42 ),
						)
					),
				);
			},
			10,
			3
		);

		$client = new WP_MCP_AI_Gemini_Client();
		$result = $client->interaction_create(
			array(
				'model'             => 'gemini-nano-banana-3',
				'input'             => 'test',
				'response_format'   => array(
					'type'       => 'image',
					'image_size' => '2K',
				),
				'generation_config' => array( 'thinking_level' => 'high' ),
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'int_123', $result['id'] );
		$this->assertCount( 2, $result['images'] );
		$this->assertSame( 'layer-one', base64_decode( $result['images'][0]['data'] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Test fixture payload.
		$this->assertSame( 'layer-two', base64_decode( $result['images'][1]['data'] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Test fixture payload.
		$this->assertSame( 'ok', $result['text'] );
		$this->assertArrayHasKey( 'usage', $result );
		$this->assertSame( '2026-05-20', $headers['Api-Revision'] );
		$this->assertSame( 'gemini-nano-banana-3', $captured['model'] );
		$this->assertSame( '2K', $captured['response_format']['image_size'] );
	}

	/**
	 * Upstream errors become a typed WP_Error.
	 */
	public function test_interaction_create_maps_errors() {
		add_filter(
			'pre_http_request',
			static function ( $preempt, $args, $url ) {
				if ( false === strpos( $url, '/interactions' ) ) {
					return $preempt;
				}

				return array(
					'response' => array( 'code' => 400 ),
					'body'     => wp_json_encode(
						array(
							'error' => array(
								'message' => 'Mask dimensions do not match.',
								'status'  => 'INVALID_ARGUMENT',
							),
						)
					),
				);
			},
			10,
			3
		);

		$client = new WP_MCP_AI_Gemini_Client();
		$result = $client->interaction_create(
			array(
				'model' => 'gemini-nano-banana-3',
				'input' => 'test',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_gemini_interaction_error', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
	}

	/**
	 * The Interactions endpoint reports `error.code`, not `error.status`.
	 *
	 * Verified live on 2026-12-10: an invalid body returns
	 * `{error:{message:"…", code:"invalid_request"}}`.
	 */
	public function test_interaction_create_reads_interactions_error_code() {
		add_filter(
			'pre_http_request',
			static function ( $preempt, $args, $url ) {
				if ( false === strpos( $url, '/interactions' ) ) {
					return $preempt;
				}

				return array(
					'response' => array( 'code' => 400 ),
					'body'     => wp_json_encode(
						array(
							'error' => array(
								'message' => 'Invalid JSON payload: syntax error in request body.',
								'code'    => 'invalid_request',
							),
						)
					),
				);
			},
			10,
			3
		);

		$client = new WP_MCP_AI_Gemini_Client();
		$result = $client->interaction_create(
			array(
				'model' => 'gemini-nano-banana-3',
				'input' => 'test',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_gemini_interaction_error', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertSame( 'invalid_request', $result->get_error_data()['code'] );
	}

	/**
	 * Empty input is rejected before dispatch.
	 */
	public function test_interaction_create_rejects_empty_input() {
		$client = new WP_MCP_AI_Gemini_Client();
		$result = $client->interaction_create(
			array(
				'model' => 'gemini-nano-banana-3',
				'input' => '',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_missing_gemini_input', $result->get_error_code() );
	}

	/**
	 * The transport is opt-in by default.
	 */
	public function test_interactions_are_disabled_by_default() {
		$client = new WP_MCP_AI_Gemini_Client();

		$this->assertFalse( $client->is_interactions_enabled() );

		add_filter( 'wp_mcp_ai_gemini_interactions_enabled', '__return_true' );
		$this->assertTrue( $client->is_interactions_enabled() );
	}
}
