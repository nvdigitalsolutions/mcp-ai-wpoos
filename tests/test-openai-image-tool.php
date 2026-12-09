<?php
/**
 * Openai Image Tool
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-generate-openai-image.php';
/**
 * Tests for the OpenAI image generation tool.
 */
class WP_MCP_AI_OpenAI_Image_Tool_Test extends WP_UnitTestCase {

	/**
	 * Clean up global state after each test.
	 */
	public function tearDown(): void {
		wp_set_current_user( 0 );
		delete_option( WP_MCP_AI_Admin_Settings::OPTION_NAME );
		parent::tearDown();
	}

	/**
	 * The tool requires an authenticated user or token context.
	 */
	public function test_execute_requires_authentication() {
		$tool   = new WP_MCP_AI_Tool_Generate_OpenAI_Image();
		$result = $tool->execute( array( 'prompt' => 'A friendly robot' ), array() );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_forbidden', $result->get_error_code() );
	}

	/**
	 * The tool must receive the prompt argument before contacting OpenAI.
	 */
	public function test_execute_requires_prompt_argument() {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		$tool   = new WP_MCP_AI_Tool_Generate_OpenAI_Image();
		$result = $tool->execute( array(), array( 'user_id' => $user_id ) );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_missing_prompt', $result->get_error_code() );
	}

	/**
	 * Successful execution stores the generated image as an attachment and returns metadata.
	 */
	public function test_execute_generates_attachment_and_returns_metadata() {
		$settings                   = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['openai_api_key'] = 'sk-test';
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$tool             = new WP_MCP_AI_Tool_Generate_OpenAI_Image();
		$captured_request = null;
		$png_base64       = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9YwH0e0AAAAASUVORK5CYII=';
		$png_binary       = base64_decode( $png_base64 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding test fixture image data.

		$http_stub = function ( $preempt, $args, $url ) use ( &$captured_request, $png_base64 ) {
			$captured_request = array(
				'args' => $args,
				'url'  => $url,
			);

			$payload = array(
				'created' => 456,
				'model'   => 'gpt-image-1',
				'data'    => array(
					array(
						'b64_json'       => $png_base64,
						'revised_prompt' => 'A friendlier robot',
					),
				),
			);

			return array(
				'body'     => wp_json_encode( $payload ),
				'response' => array( 'code' => 200 ),
				'headers'  => array( 'content-type' => 'application/json' ),
			);
		};

		add_filter( 'pre_http_request', $http_stub, 10, 3 );

		$result = $tool->execute(
			array(
				'prompt'          => 'A friendly robot painting a portrait',
				'model'           => 'gpt-image-1',
				'size'            => '1024x1536',
				'quality'         => 'high',
				'format'          => 'png',
				'response_format' => 'b64_json',
				'file_name'       => 'robot-art',
			),
			array( 'user_id' => $user_id )
		);

		remove_filter( 'pre_http_request', $http_stub, 10 );

		$this->assertNotNull( $captured_request );
		$this->assertSame( WP_MCP_AI_OpenAI_Client::IMAGES_ENDPOINT, $captured_request['url'] );

		$payload = json_decode( $captured_request['args']['body'], true );
		$this->assertIsArray( $payload );
		$this->assertArrayNotHasKey( 'response_format', $payload );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'attachment_id', $result );
		$this->assertArrayHasKey( 'url', $result );
		$this->assertNotEmpty( $result['url'] );
		$this->assertStringContainsString( 'wp-content/uploads/', $result['url'] );
		$this->assertSame( 'png', $result['format'] );
		$this->assertSame( '1024x1536', $result['size'] );
		$this->assertSame( 'high', $result['quality'] ); // gpt-image-1 sends 'high' directly.
		$this->assertSame( 'gpt-image-1', $result['model'] );
		// The API currently rejects response_format, so the tool reports the
		// 'url' fallback even when 'b64_json' was requested.
		$this->assertSame( 'url', $result['response_format'] );
		$this->assertSame( 'A friendlier robot', $result['revised_prompt'] );
		$this->assertSame( 456, $result['created'] );

		// Verify text field includes descriptive information.
		$this->assertArrayHasKey( 'text', $result );
		$this->assertStringContainsString( 'Successfully generated image', $result['text'] );
		$this->assertStringContainsString( 'Revised prompt: A friendlier robot', $result['text'] );
		$this->assertStringContainsString( '1024x1536', $result['text'] );
		$this->assertStringContainsString( 'high', $result['text'] ); // gpt-image-1 sends 'high' directly.

		$attachment_id = $result['attachment_id'];
		$this->assertNotEmpty( $attachment_id );
		$this->assertSame( 'attachment', get_post_type( $attachment_id ) );
		$this->assertSame( 'image/png', get_post_mime_type( $attachment_id ) );

		$file_path = get_attached_file( $attachment_id );
		$this->assertFileExists( $file_path );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local attachment file for assertion.
		$this->assertSame( $png_binary, file_get_contents( $file_path ) );

		$this->assertGreaterThan( 0, (int) $result['bytes'] );

		// Verify OpenAI metadata is saved to attachment.
		$openai_meta = get_post_meta( $attachment_id, '_wp_mcp_ai_openai_image_meta', true );
		$this->assertIsArray( $openai_meta );
		$this->assertSame( 'openai', $openai_meta['source'] );
		$this->assertSame( 'A friendly robot painting a portrait', $openai_meta['original_prompt'] );
		$this->assertSame( 'gpt-image-1', $openai_meta['model'] );
		$this->assertSame( 'A friendlier robot', $openai_meta['revised_prompt'] );
		$this->assertSame( 456, $openai_meta['created'] );
		$this->assertSame( 'png', $openai_meta['format'] );

		wp_delete_attachment( $attachment_id, true );
	}

	/**
	 * The tool should fall back to the configured image defaults when optional arguments are omitted.
	 */
	public function test_execute_uses_configured_defaults_when_arguments_missing() {
		$settings                                 = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['openai_api_key']               = 'sk-test';
		$settings['openai_image_size']            = '1536x1024';
		$settings['openai_image_quality']         = 'high';
		$settings['openai_image_response_format'] = 'url';
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$tool             = new WP_MCP_AI_Tool_Generate_OpenAI_Image();
		$captured_request = null;
		$png_base64       = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9YwH0e0AAAAASUVORK5CYII=';

		$http_stub = function ( $preempt, $args, $url ) use ( &$captured_request, $png_base64 ) {
			$captured_request = array(
				'args' => $args,
				'url'  => $url,
			);

			$payload = array(
				'created' => 999,
				'model'   => 'gpt-image-1',
				'data'    => array(
					array(
						'b64_json' => $png_base64,
					),
				),
			);

			return array(
				'body'     => wp_json_encode( $payload ),
				'response' => array( 'code' => 200 ),
				'headers'  => array( 'content-type' => 'application/json' ),
			);
		};

		add_filter( 'pre_http_request', $http_stub, 10, 3 );

		$result = $tool->execute(
			array(
				'prompt' => 'A robot sketching a blueprint',
			),
			array( 'user_id' => $user_id )
		);

		remove_filter( 'pre_http_request', $http_stub, 10 );

		$this->assertNotNull( $captured_request );
		$this->assertSame( WP_MCP_AI_OpenAI_Client::IMAGES_ENDPOINT, $captured_request['url'] );

		$payload = json_decode( $captured_request['args']['body'], true );
		$this->assertIsArray( $payload );
		$this->assertSame( '1536x1024', $payload['size'] );
		$this->assertSame( 'high', $payload['quality'] ); // gpt-image-1.5 sends 'high' directly
		// response_format is no longer sent for any model by default.
		$this->assertArrayNotHasKey( 'response_format', $payload );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'url', $result );
		$this->assertSame( 'url', $result['response_format'] );

		if ( ! empty( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Models that support response formats (via filter) should send the configured value to OpenAI.
	 *
	 * Since the OpenAI API currently rejects response_format for all models, the method
	 * defaults to false. This test re-enables it via the filter to verify the plumbing works.
	 */
	public function test_execute_respects_response_format_for_supported_models() {
		$settings                                 = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['openai_api_key']               = 'sk-test';
		$settings['openai_image_model']           = 'dall-e-3';
		$settings['openai_image_response_format'] = 'url';
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		// Re-enable response_format for dall-e-3 via filter to prove the plumbing works.
		$filter_enable = function ( $supported, $model ) {
			if ( 'dall-e-3' === $model ) {
				return true;
			}
			return $supported;
		};
		add_filter( 'wp_mcp_ai_image_model_supports_response_format', $filter_enable, 10, 2 );

		$tool             = new WP_MCP_AI_Tool_Generate_OpenAI_Image();
		$captured_request = null;
		$png_base64       = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9YwH0e0AAAAASUVORK5CYII=';
		$png_binary       = base64_decode( $png_base64 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding test fixture image data.
		$image_url        = 'https://example.com/generated.png';

		$http_stub = function ( $preempt, $args, $url ) use ( &$captured_request, $png_binary, $image_url ) {
			if ( WP_MCP_AI_OpenAI_Client::IMAGES_ENDPOINT === $url ) {
				$captured_request = array(
					'args' => $args,
					'url'  => $url,
				);

				$payload = array(
					'created' => 321,
					'model'   => 'dall-e-3',
					'data'    => array(
						array(
							'url'            => $image_url,
							'revised_prompt' => 'A helpful assistant robot',
						),
					),
				);

				return array(
					'body'     => wp_json_encode( $payload ),
					'response' => array( 'code' => 200 ),
					'headers'  => array( 'content-type' => 'application/json' ),
				);
			}

			if ( $image_url === $url ) {
				return array(
					'body'     => $png_binary,
					'response' => array( 'code' => 200 ),
					'headers'  => array( 'content-type' => 'image/png' ),
				);
			}

			return $preempt;
		};

		add_filter( 'pre_http_request', $http_stub, 10, 3 );

		$result = $tool->execute(
			array(
				'prompt' => 'A robotic assistant drafting schematics',
			),
			array( 'user_id' => $user_id )
		);

		remove_filter( 'pre_http_request', $http_stub, 10 );
		remove_filter( 'wp_mcp_ai_image_model_supports_response_format', $filter_enable, 10 );

		$this->assertNotNull( $captured_request );

		$this->assertIsArray( $result );
		$this->assertSame( 'dall-e-3', $result['model'] );
		$this->assertSame( 'url', $result['response_format'] );
		$this->assertSame( 'A helpful assistant robot', $result['revised_prompt'] );

		if ( ! empty( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * The tool should clamp custom timeouts to the documented schema maximum.
	 */
	public function test_execute_clamps_timeout_to_schema_maximum() {
		$settings                   = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['openai_api_key'] = 'sk-test';
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$tool             = new WP_MCP_AI_Tool_Generate_OpenAI_Image();
		$captured_request = null;
		$png_base64       = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9YwH0e0AAAAASUVORK5CYII=';

		$http_stub = function ( $preempt, $args, $url ) use ( &$captured_request, $png_base64 ) {
			$captured_request = array(
				'args' => $args,
				'url'  => $url,
			);

			$payload = array(
				'created' => 123,
				'model'   => 'gpt-image-1',
				'data'    => array(
					array(
						'b64_json' => $png_base64,
					),
				),
			);

			return array(
				'body'     => wp_json_encode( $payload ),
				'response' => array( 'code' => 200 ),
				'headers'  => array( 'content-type' => 'application/json' ),
			);
		};

		add_filter( 'pre_http_request', $http_stub, 10, 3 );

		$result = $tool->execute(
			array(
				'prompt'  => 'An image with a custom timeout',
				'timeout' => 999,
			),
			array( 'user_id' => $user_id )
		);

		remove_filter( 'pre_http_request', $http_stub, 10 );

		$this->assertNotNull( $captured_request );
		$this->assertSame( 300, $captured_request['args']['timeout'] );

		if ( ! empty( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * The tool should use the model returned by OpenAI if it differs from the requested model.
	 */
	public function test_execute_uses_model_from_api_response() {
		$settings                   = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['openai_api_key'] = 'sk-test';
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$tool             = new WP_MCP_AI_Tool_Generate_OpenAI_Image();
		$captured_request = null;
		$png_base64       = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9YwH0e0AAAAASUVORK5CYII=';

		$http_stub = function ( $preempt, $args, $url ) use ( &$captured_request, $png_base64 ) {
			$captured_request = array(
				'args' => $args,
				'url'  => $url,
			);

			// Simulate OpenAI returning a different model (e.g., due to fallback or upgrade).
			$payload = array(
				'created' => 789,
				'model'   => 'dall-e-3',
				'data'    => array(
					array(
						'b64_json' => $png_base64,
					),
				),
			);

			return array(
				'body'     => wp_json_encode( $payload ),
				'response' => array( 'code' => 200 ),
				'headers'  => array( 'content-type' => 'application/json' ),
			);
		};

		add_filter( 'pre_http_request', $http_stub, 10, 3 );

		$result = $tool->execute(
			array(
				'prompt' => 'A test image',
				'model'  => 'gpt-image-1',
			),
			array( 'user_id' => $user_id )
		);

		remove_filter( 'pre_http_request', $http_stub, 10 );

		$this->assertNotNull( $captured_request );
		$payload = json_decode( $captured_request['args']['body'], true );
		$this->assertSame( 'gpt-image-1', $payload['model'] );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'model', $result );
		// The result should reflect the model actually returned by OpenAI.
		$this->assertSame( 'dall-e-3', $result['model'] );

		if ( ! empty( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * The tool should include inline base64 content for immediate rendering.
	 */
	/**
	 * Test that execute() does NOT include inline content payload by default.
	 *
	 * Inline content (base64 encoded image data) should not be included in the
	 * default response to prevent bloating tool results sent to chat clients and LLMs.
	 */
	public function test_execute_does_not_include_inline_content_by_default() {
		$settings                   = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['openai_api_key'] = 'sk-test';
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$tool       = new WP_MCP_AI_Tool_Generate_OpenAI_Image();
		$png_base64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9YwH0e0AAAAASUVORK5CYII=';
		$png_binary = base64_decode( $png_base64 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding test fixture image data.

		// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- pre_http_request filter signature requires all three parameters.
		$http_stub = function ( $preempt, $args, $url ) use ( $png_base64 ) {
			$payload = array(
				'created' => time(),
				'model'   => 'gpt-image-1',
				'data'    => array(
					array(
						'b64_json'       => $png_base64,
						'revised_prompt' => 'A test image',
					),
				),
			);

			return array(
				'body'     => wp_json_encode( $payload ),
				'response' => array( 'code' => 200 ),
				'headers'  => array( 'content-type' => 'application/json' ),
			);
		};

		add_filter( 'pre_http_request', $http_stub, 10, 3 );

		$result = $tool->execute(
			array( 'prompt' => 'A test image' ),
			array( 'user_id' => $user_id )
		);

		remove_filter( 'pre_http_request', $http_stub, 10 );

		$this->assertIsArray( $result );
		// Verify that inline content is NOT included by default to prevent bloating responses.
		$this->assertArrayNotHasKey( 'content', $result, 'Inline base64 content should not be included by default' );
		// Verify that essential metadata is still present.
		$this->assertArrayHasKey( 'attachment_id', $result );
		$this->assertArrayHasKey( 'url', $result );
		$this->assertArrayHasKey( 'file_name', $result );

		if ( ! empty( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Test that gpt-image-1 model accepts 'medium' quality (its default).
	 */
	public function test_gpt_image_1_accepts_medium_quality() {
		$settings                   = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['openai_api_key'] = 'sk-test';
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$tool             = new WP_MCP_AI_Tool_Generate_OpenAI_Image();
		$captured_request = null;
		$png_base64       = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9YwH0e0AAAAASUVORK5CYII=';

		$http_stub = function ( $preempt, $args, $url ) use ( &$captured_request, $png_base64 ) {
			$captured_request = array(
				'args' => $args,
				'url'  => $url,
			);

			$payload = array(
				'created' => 123,
				'model'   => 'gpt-image-1',
				'data'    => array(
					array(
						'b64_json' => $png_base64,
					),
				),
			);

			return array(
				'body'     => wp_json_encode( $payload ),
				'response' => array( 'code' => 200 ),
				'headers'  => array( 'content-type' => 'application/json' ),
			);
		};

		add_filter( 'pre_http_request', $http_stub, 10, 3 );

		$result = $tool->execute(
			array(
				'prompt'  => 'A test image',
				'model'   => 'gpt-image-1',
				'quality' => 'medium',
			),
			array( 'user_id' => $user_id )
		);

		remove_filter( 'pre_http_request', $http_stub, 10 );

		$this->assertNotNull( $captured_request );
		$payload = json_decode( $captured_request['args']['body'], true );
		$this->assertSame( 'medium', $payload['quality'] ); // gpt-image-1 sends 'medium' directly.
		$this->assertSame( 'medium', $result['quality'] ); // Result reports actual value.

		if ( ! empty( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Test that gpt-image-1 model accepts 'high' quality.
	 */
	public function test_gpt_image_1_accepts_high_quality() {
		$settings                   = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['openai_api_key'] = 'sk-test';
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$tool             = new WP_MCP_AI_Tool_Generate_OpenAI_Image();
		$captured_request = null;
		$png_base64       = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9YwH0e0AAAAASUVORK5CYII=';

		$http_stub = function ( $preempt, $args, $url ) use ( &$captured_request, $png_base64 ) {
			$captured_request = array(
				'args' => $args,
				'url'  => $url,
			);

			$payload = array(
				'created' => 123,
				'model'   => 'gpt-image-1',
				'data'    => array(
					array(
						'b64_json' => $png_base64,
					),
				),
			);

			return array(
				'body'     => wp_json_encode( $payload ),
				'response' => array( 'code' => 200 ),
				'headers'  => array( 'content-type' => 'application/json' ),
			);
		};

		add_filter( 'pre_http_request', $http_stub, 10, 3 );

		$result = $tool->execute(
			array(
				'prompt'  => 'A high quality test image',
				'model'   => 'gpt-image-1',
				'quality' => 'high',
			),
			array( 'user_id' => $user_id )
		);

		remove_filter( 'pre_http_request', $http_stub, 10 );

		$this->assertNotNull( $captured_request );
		$payload = json_decode( $captured_request['args']['body'], true );
		$this->assertSame( 'high', $payload['quality'] ); // gpt-image-1 sends 'high' directly.
		$this->assertSame( 'high', $result['quality'] ); // Result reports actual value.

		if ( ! empty( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Test that invalid quality for gpt-image-1 falls back to model default (medium).
	 */
	public function test_gpt_image_1_invalid_quality_falls_back_to_default() {
		$settings                   = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['openai_api_key'] = 'sk-test';
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$tool             = new WP_MCP_AI_Tool_Generate_OpenAI_Image();
		$captured_request = null;
		$png_base64       = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9YwH0e0AAAAASUVORK5CYII=';

		$http_stub = function ( $preempt, $args, $url ) use ( &$captured_request, $png_base64 ) {
			$captured_request = array(
				'args' => $args,
				'url'  => $url,
			);

			$payload = array(
				'created' => 123,
				'model'   => 'gpt-image-1',
				'data'    => array(
					array(
						'b64_json' => $png_base64,
					),
				),
			);

			return array(
				'body'     => wp_json_encode( $payload ),
				'response' => array( 'code' => 200 ),
				'headers'  => array( 'content-type' => 'application/json' ),
			);
		};

		add_filter( 'pre_http_request', $http_stub, 10, 3 );

		// Try to use 'standard' (valid for DALL-E) with gpt-image-1 (should fall back to 'medium').
		$result = $tool->execute(
			array(
				'prompt'  => 'A test image with invalid quality',
				'model'   => 'gpt-image-1',
				'quality' => 'standard',
			),
			array( 'user_id' => $user_id )
		);

		remove_filter( 'pre_http_request', $http_stub, 10 );

		$this->assertNotNull( $captured_request );
		$payload = json_decode( $captured_request['args']['body'], true );
		// 'standard' should be converted to 'medium' for gpt-image-1.
		$this->assertSame( 'medium', $payload['quality'] );
		$this->assertSame( 'medium', $result['quality'] );

		if ( ! empty( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Test that DALL-E 3 accepts 'standard' quality parameter.
	 */
	public function test_dalle_3_accepts_standard_quality() {
		$settings                   = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['openai_api_key'] = 'sk-test';
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$tool             = new WP_MCP_AI_Tool_Generate_OpenAI_Image();
		$captured_request = null;
		$png_base64       = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9YwH0e0AAAAASUVORK5CYII=';

		$http_stub = function ( $preempt, $args, $url ) use ( &$captured_request, $png_base64 ) {
			$captured_request = array(
				'args' => $args,
				'url'  => $url,
			);

			$payload = array(
				'created' => 123,
				'model'   => 'dall-e-3',
				'data'    => array(
					array(
						'b64_json' => $png_base64,
					),
				),
			);

			return array(
				'body'     => wp_json_encode( $payload ),
				'response' => array( 'code' => 200 ),
				'headers'  => array( 'content-type' => 'application/json' ),
			);
		};

		add_filter( 'pre_http_request', $http_stub, 10, 3 );

		// DALL-E 3 accepts 'standard' quality.
		$result = $tool->execute(
			array(
				'prompt'  => 'A standard quality test image',
				'model'   => 'dall-e-3',
				'quality' => 'standard',
			),
			array( 'user_id' => $user_id )
		);

		remove_filter( 'pre_http_request', $http_stub, 10 );

		$this->assertNotNull( $captured_request );
		$payload = json_decode( $captured_request['args']['body'], true );
		// DALL-E 3 should accept 'standard' as-is.
		$this->assertSame( 'standard', $payload['quality'] );
		$this->assertSame( 'standard', $result['quality'] );

		if ( ! empty( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Test that DALL-E 3 accepts 'hd' quality parameter.
	 */
	public function test_dalle_3_accepts_hd_quality() {
		$settings                   = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['openai_api_key'] = 'sk-test';
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$tool             = new WP_MCP_AI_Tool_Generate_OpenAI_Image();
		$captured_request = null;
		$png_base64       = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9YwH0e0AAAAASUVORK5CYII=';

		$http_stub = function ( $preempt, $args, $url ) use ( &$captured_request, $png_base64 ) {
			$captured_request = array(
				'args' => $args,
				'url'  => $url,
			);

			$payload = array(
				'created' => 123,
				'model'   => 'dall-e-3',
				'data'    => array(
					array(
						'b64_json' => $png_base64,
					),
				),
			);

			return array(
				'body'     => wp_json_encode( $payload ),
				'response' => array( 'code' => 200 ),
				'headers'  => array( 'content-type' => 'application/json' ),
			);
		};

		add_filter( 'pre_http_request', $http_stub, 10, 3 );

		// DALL-E 3 accepts 'hd' quality.
		$result = $tool->execute(
			array(
				'prompt'  => 'A high-def test image',
				'model'   => 'dall-e-3',
				'quality' => 'hd',
			),
			array( 'user_id' => $user_id )
		);

		remove_filter( 'pre_http_request', $http_stub, 10 );

		$this->assertNotNull( $captured_request );
		$payload = json_decode( $captured_request['args']['body'], true );
		// DALL-E 3 should accept 'hd' as-is.
		$this->assertSame( 'hd', $payload['quality'] );
		$this->assertSame( 'hd', $result['quality'] );

		if ( ! empty( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Test that DALL-E 3 with invalid quality falls back to 'standard'.
	 */
	public function test_dalle_3_invalid_quality_falls_back_to_standard() {
		$settings                   = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['openai_api_key'] = 'sk-test';
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$tool             = new WP_MCP_AI_Tool_Generate_OpenAI_Image();
		$captured_request = null;
		$png_base64       = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9YwH0e0AAAAASUVORK5CYII=';

		$http_stub = function ( $preempt, $args, $url ) use ( &$captured_request, $png_base64 ) {
			$captured_request = array(
				'args' => $args,
				'url'  => $url,
			);

			$payload = array(
				'created' => 123,
				'model'   => 'dall-e-3',
				'data'    => array(
					array(
						'b64_json' => $png_base64,
					),
				),
			);

			return array(
				'body'     => wp_json_encode( $payload ),
				'response' => array( 'code' => 200 ),
				'headers'  => array( 'content-type' => 'application/json' ),
			);
		};

		add_filter( 'pre_http_request', $http_stub, 10, 3 );

		// DALL-E 3 doesn't accept 'medium', should fall back to 'standard'.
		$result = $tool->execute(
			array(
				'prompt'  => 'Test image with invalid quality for DALL-E',
				'model'   => 'dall-e-3',
				'quality' => 'medium',
			),
			array( 'user_id' => $user_id )
		);

		remove_filter( 'pre_http_request', $http_stub, 10 );

		$this->assertNotNull( $captured_request );
		$payload = json_decode( $captured_request['args']['body'], true );
		// 'medium' is invalid for DALL-E 3, should fall back to 'standard'.
		$this->assertSame( 'standard', $payload['quality'] );
		$this->assertSame( 'standard', $result['quality'] );

		if ( ! empty( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Test that quality sanitization guards against invalid values.
	 */
	public function test_quality_sanitization_guards_against_invalid_values() {
		$settings                   = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['openai_api_key'] = 'sk-test';
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$tool       = new WP_MCP_AI_Tool_Generate_OpenAI_Image();
		$png_base64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9YwH0e0AAAAASUVORK5CYII=';

		// For gpt-image-1 (the default model), the allowed vocabulary is
		// low/medium/high/auto. DALL-E values ('standard', 'hd') and invalid
		// values are not in that vocabulary and fall back to 'medium'.
		// The list uses numeric entries so the null quality case (which would
		// collide with the empty-string key in a keyed array) stays covered.
		$test_cases = array(
			array( 'standard', 'medium' ), // DALL-E value not valid for gpt-image-1.
			array( 'hd', 'medium' ),       // DALL-E value not valid for gpt-image-1.
			array( 'ultra', 'medium' ),    // Invalid value, fallback to default.
			array( 'best', 'medium' ),     // Invalid value, fallback to default.
			array( '', 'medium' ),         // Empty value, fallback to default.
			array( null, 'medium' ),       // Null value, fallback to default.
			array( 'invalid', 'medium' ),  // Invalid value, fallback to default.
		);

		foreach ( $test_cases as $test_case ) {
			$invalid_quality  = $test_case[0];
			$expected_quality = $test_case[1];
			$captured_request = null;

			$http_stub = function ( $preempt, $args, $url ) use ( &$captured_request, $png_base64 ) {
				$captured_request = array(
					'args' => $args,
					'url'  => $url,
				);

				$payload = array(
					'created' => time(),
					'model'   => 'gpt-image-1',
					'data'    => array(
						array(
							'b64_json' => $png_base64,
						),
					),
				);

				return array(
					'body'     => wp_json_encode( $payload ),
					'response' => array( 'code' => 200 ),
					'headers'  => array( 'content-type' => 'application/json' ),
				);
			};

			add_filter( 'pre_http_request', $http_stub, 10, 3 );

			$result = $tool->execute(
				array(
					'prompt'  => 'Test image with invalid quality',
					'quality' => $invalid_quality,
				),
				array( 'user_id' => $user_id )
			);

			remove_filter( 'pre_http_request', $http_stub, 10 );

			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Test failure message formatting.
			$this->assertNotNull( $captured_request, 'Request not captured for quality: ' . var_export( $invalid_quality, true ) );
			$payload = json_decode( $captured_request['args']['body'], true );
			// For gpt-image-1, invalid or DALL-E qualities fall back to the model default.
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Test failure message formatting.
			$this->assertSame( $expected_quality, $payload['quality'], "Quality should be '{$expected_quality}' for value: " . var_export( $invalid_quality, true ) );

			if ( ! empty( $result['attachment_id'] ) ) {
				wp_delete_attachment( $result['attachment_id'], true );
			}
		}
	}

	/**
	 * Test that the tool returns estimated usage and cost data for UI display.
	 */
	public function test_execute_returns_usage_and_cost_data() {
		$settings                   = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['openai_api_key'] = 'sk-test';
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$tool       = new WP_MCP_AI_Tool_Generate_OpenAI_Image();
		$png_base64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9YwH0e0AAAAASUVORK5CYII=';

		// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- pre_http_request filter signature requires all three parameters.
		$http_stub = function ( $preempt, $args, $url ) use ( $png_base64 ) {
			$payload = array(
				'created' => 123,
				'model'   => 'gpt-image-1',
				'data'    => array(
					array(
						'b64_json' => $png_base64,
					),
				),
			);

			return array(
				'body'     => wp_json_encode( $payload ),
				'response' => array( 'code' => 200 ),
				'headers'  => array( 'content-type' => 'application/json' ),
			);
		};

		add_filter( 'pre_http_request', $http_stub, 10, 3 );

		$result = $tool->execute(
			array(
				'prompt'  => 'A test image',
				'model'   => 'gpt-image-1',
				'size'    => '1024x1024',
				'quality' => 'medium',
			),
			array( 'user_id' => $user_id )
		);

		remove_filter( 'pre_http_request', $http_stub, 10 );

		$this->assertIsArray( $result );

		// Verify usage data is present and estimated.
		$this->assertArrayHasKey( 'usage', $result, 'Result should include usage data' );
		$this->assertIsArray( $result['usage'] );
		$this->assertArrayHasKey( 'prompt_tokens', $result['usage'] );
		$this->assertArrayHasKey( 'completion_tokens', $result['usage'] );
		$this->assertArrayHasKey( 'total_tokens', $result['usage'] );
		$this->assertArrayHasKey( 'is_estimated', $result['usage'] );
		$this->assertTrue( $result['usage']['is_estimated'], 'Usage should be marked as estimated' );
		$this->assertGreaterThan( 0, $result['usage']['total_tokens'], 'Total tokens should be greater than 0' );

		// Verify cost data is present and estimated.
		$this->assertArrayHasKey( 'cost', $result, 'Result should include cost data' );
		$this->assertIsArray( $result['cost'] );
		$this->assertArrayHasKey( 'cost_usd', $result['cost'] );
		$this->assertArrayHasKey( 'is_estimated', $result['cost'] );
		$this->assertArrayHasKey( 'provider', $result['cost'] );
		$this->assertArrayHasKey( 'model', $result['cost'] );
		$this->assertTrue( $result['cost']['is_estimated'], 'Cost should be marked as estimated' );
		$this->assertGreaterThan( 0, $result['cost']['cost_usd'], 'Cost should be greater than 0' );
		$this->assertSame( 'openai', $result['cost']['provider'] );
		$this->assertSame( 'gpt-image-1', $result['cost']['model'] );

		// Verify provider is set at top level for normalization functions.
		$this->assertArrayHasKey( 'provider', $result );
		$this->assertSame( 'openai', $result['provider'] );

		if ( ! empty( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Test that style parameter is only sent for DALL-E 3 model.
	 * gpt-image-1, gpt-image-1.5, and dall-e-2 should NOT send style parameter.
	 */
	public function test_style_parameter_only_sent_for_dalle_3() {
		$settings                   = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['openai_api_key'] = 'sk-test';
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$tool       = new WP_MCP_AI_Tool_Generate_OpenAI_Image();
		$png_base64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9YwH0e0AAAAASUVORK5CYII=';

		$models_to_test = array(
			'gpt-image-1'   => false, // Should NOT include style.
			'gpt-image-1.5' => false, // Should NOT include style.
			'dall-e-2'      => false, // Should NOT include style.
			'dall-e-3'      => true,  // Should include style.
		);

		foreach ( $models_to_test as $model => $should_include_style ) {
			$captured_request = null;

			$http_stub = function ( $preempt, $args, $url ) use ( &$captured_request, $png_base64, $model ) {
				$captured_request = array(
					'args' => $args,
					'url'  => $url,
				);

				$payload = array(
					'created' => time(),
					'model'   => $model,
					'data'    => array(
						array(
							'b64_json' => $png_base64,
						),
					),
				);

				return array(
					'body'     => wp_json_encode( $payload ),
					'response' => array( 'code' => 200 ),
					'headers'  => array( 'content-type' => 'application/json' ),
				);
			};

			add_filter( 'pre_http_request', $http_stub, 10, 3 );

			$result = $tool->execute(
				array(
					'prompt' => 'Test image with style parameter',
					'model'  => $model,
					'style'  => 'vivid', // Always provide style parameter.
				),
				array( 'user_id' => $user_id )
			);

			remove_filter( 'pre_http_request', $http_stub, 10 );

			$this->assertNotNull( $captured_request, "Request not captured for model: {$model}" );
			$payload = json_decode( $captured_request['args']['body'], true );
			$this->assertIsArray( $payload );

			if ( $should_include_style ) {
				$this->assertArrayHasKey( 'style', $payload, "Style parameter should be included for {$model}" );
				$this->assertSame( 'vivid', $payload['style'], "Style should be 'vivid' for {$model}" );
			} else {
				$this->assertArrayNotHasKey( 'style', $payload, "Style parameter should NOT be included for {$model}" );
			}

			if ( ! empty( $result['attachment_id'] ) ) {
				wp_delete_attachment( $result['attachment_id'], true );
			}
		}
	}

	/**
	 * Test that image_model_supports_style() returns correct values for different models.
	 */
	public function test_image_model_supports_style() {
		// DALL-E 3 should support style.
		$this->assertTrue( WP_MCP_AI_OpenAI_Client::image_model_supports_style( 'dall-e-3' ) );
		$this->assertTrue( WP_MCP_AI_OpenAI_Client::image_model_supports_style( 'DALL-E-3' ) ); // Case insensitive.

		// Other models should NOT support style.
		$this->assertFalse( WP_MCP_AI_OpenAI_Client::image_model_supports_style( 'gpt-image-1' ) );
		$this->assertFalse( WP_MCP_AI_OpenAI_Client::image_model_supports_style( 'gpt-image-1.5' ) );
		$this->assertFalse( WP_MCP_AI_OpenAI_Client::image_model_supports_style( 'gpt-image-2' ) );
		$this->assertFalse( WP_MCP_AI_OpenAI_Client::image_model_supports_style( 'GPT-IMAGE-2' ) ); // Case insensitive.
		$this->assertFalse( WP_MCP_AI_OpenAI_Client::image_model_supports_style( 'GPT-IMAGE-1.5' ) ); // Case insensitive.
		$this->assertFalse( WP_MCP_AI_OpenAI_Client::image_model_supports_style( 'dall-e-2' ) );
		$this->assertFalse( WP_MCP_AI_OpenAI_Client::image_model_supports_style( 'DALL-E-2' ) );
	}

	/**
	 * Test that gpt-image-2.6-sunburst is the current default model (gpt-image-2
	 * shuts down 2027-02-10) and that DALL-E 3 remains the DALL·E-family
	 * reference for quality + response_format handling.
	 */
	public function test_gpt_image_1_is_default_model() {
		// Tool default model is gpt-image-2.6-sunburst.
		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-generate-openai-image.php';
		$this->assertSame( 'gpt-image-2.6-sunburst', WP_MCP_AI_Tool_Generate_OpenAI_Image::DEFAULT_MODEL );

		// dall-e-3 should NOT support response_format (the API currently rejects it).
		$this->assertFalse( WP_MCP_AI_OpenAI_Client::image_model_supports_response_format( 'dall-e-3' ) );
		$this->assertFalse( WP_MCP_AI_OpenAI_Client::image_model_supports_response_format( 'DALL-E-3' ) );

		// Quality normalization: dall-e-3 accepts standard/hd, maps gpt-image values.
		$captured_request = null;
		$png_base64       = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9YwH0e0AAAAASUVORK5CYII=';
		$filter_callback  = function ( $preempt, $args, $url ) use ( &$captured_request, $png_base64 ) {
			if ( WP_MCP_AI_OpenAI_Client::IMAGES_ENDPOINT !== $url ) {
				// The client downloads the image URL returned in the response;
				// answer that second request with the raw PNG bytes.
				return array(
					'headers'  => array(
						'content-type' => 'image/png',
					),
					'body'     => base64_decode( $png_base64 ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding test fixture image data.
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
				);
			}

			$captured_request = $args;
			return array(
				'headers'  => array(
					'content-type' => 'application/json',
				),
				'body'     => wp_json_encode(
					array(
						'data' => array(
							array(
								'url' => 'https://example.com/generated.png',
							),
						),
					)
				),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
			);
		};
		add_filter( 'pre_http_request', $filter_callback, 10, 3 );

		try {
			$defaults                   = WP_MCP_AI_Admin_Settings::get_default_settings();
			$defaults['openai_api_key'] = 'sk-test';
			update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $defaults );

			$client = new WP_MCP_AI_OpenAI_Client();

			// Sending gpt-image 'high' value with dall-e-3 should be remapped to 'hd'.
			$result = $client->generate_image(
				'A 2K poster with crisp text.',
				array(
					'model'   => 'dall-e-3',
					'quality' => 'high',
				)
			);

			$this->assertNotInstanceOf( 'WP_Error', $result );
			$this->assertNotNull( $captured_request );
			$payload = json_decode( $captured_request['body'], true );
			$this->assertSame( 'dall-e-3', $payload['model'] );
			$this->assertSame( 'hd', $payload['quality'] ); // 'high' mapped to 'hd' for DALL·E.
			// dall-e-3 must NOT receive a response_format parameter.
			$this->assertArrayNotHasKey( 'response_format', $payload );
		} finally {
			remove_filter( 'pre_http_request', $filter_callback, 10 );
		}
	}
}
