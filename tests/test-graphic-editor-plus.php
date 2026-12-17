<?php
/**
 * Tests for Graphic Editor Plus tool.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-graphic-editor-plus.php';

/**
 * Test class for Graphic Editor Plus tool.
 */
class WP_MCP_AI_Graphic_Editor_Plus_Test extends WP_UnitTestCase {

	/**
	 * Test user ID.
	 *
	 * @var int
	 */
	protected $user_id;

	/**
	 * Test image attachment ID.
	 *
	 * @var int
	 */
	protected $test_image_id;

	/**
	 * Test logo attachment ID.
	 *
	 * @var int
	 */
	protected $test_logo_id;

	/**
	 * Set up test fixtures.
	 */
	public function setUp(): void {
		parent::setUp();

		// Create test user with upload capabilities.
		$this->user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $this->user_id );

		// Create test images.
		$this->test_image_id = $this->create_test_image( 'test-image.png', 800, 600 );
		$this->test_logo_id  = $this->create_test_image( 'test-logo.png', 200, 100 );
	}

	/**
	 * Clean up after tests.
	 */
	public function tearDown(): void {
		// Clean up attachments.
		if ( $this->test_image_id ) {
			wp_delete_attachment( $this->test_image_id, true );
		}
		if ( $this->test_logo_id ) {
			wp_delete_attachment( $this->test_logo_id, true );
		}

		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * Test that tool has correct slug.
	 */
	public function test_get_slug() {
		$tool = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$this->assertSame( 'graphic_editor_plus', $tool->get_slug() );
	}

	/**
	 * Test that tool has correct name.
	 */
	public function test_get_name() {
		$tool = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$this->assertIsString( $tool->get_name() );
		$this->assertNotEmpty( $tool->get_name() );
	}

	/**
	 * Test that tool has correct description.
	 */
	public function test_get_description() {
		$tool = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$this->assertIsString( $tool->get_description() );
		$this->assertNotEmpty( $tool->get_description() );
	}

	/**
	 * Test that tool has valid parameters schema.
	 */
	public function test_get_parameters_schema() {
		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$schema = $tool->get_parameters_schema();

		$this->assertIsArray( $schema );
		$this->assertArrayHasKey( 'type', $schema );
		$this->assertSame( 'object', $schema['type'] );
		$this->assertArrayHasKey( 'properties', $schema );
		$this->assertArrayHasKey( 'operation', $schema['properties'] );
		$this->assertArrayHasKey( 'logo_attachment_id', $schema['properties'] );
		$this->assertArrayHasKey( 'target_width', $schema['properties'] );
		$this->assertArrayHasKey( 'expand_direction', $schema['properties'] );
	}

	/**
	 * Test that tool has correct capability flags.
	 */
	public function test_get_capability_flags() {
		$tool  = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$flags = $tool->get_capability_flags();

		$this->assertIsArray( $flags );
		$this->assertContains( 'requires-capability', $flags );
		$this->assertContains( 'write', $flags );
		$this->assertContains( 'mixed-mode', $flags );
		$this->assertContains( 'pro-tool', $flags );
	}

	/**
	 * Test that unauthenticated users cannot execute tool.
	 */
	public function test_execute_requires_authentication() {
		wp_set_current_user( 0 );
		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$result = $tool->execute(
			array(
				'operation'     => 'add_logo',
				'attachment_id' => $this->test_image_id,
			),
			array( 'user_id' => 0 )
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_forbidden', $result->get_error_code() );
	}

	/**
	 * Test that users without upload_files capability cannot execute tool.
	 */
	public function test_execute_requires_upload_files_capability() {
		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber_id );

		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$result = $tool->execute(
			array(
				'operation'     => 'add_logo',
				'attachment_id' => $this->test_image_id,
			),
			array( 'user_id' => $subscriber_id )
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_forbidden', $result->get_error_code() );

		wp_delete_user( $subscriber_id );
	}

	/**
	 * Test that invalid operation returns error.
	 */
	public function test_execute_invalid_operation() {
		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$result = $tool->execute(
			array(
				'operation'     => 'invalid_operation',
				'attachment_id' => $this->test_image_id,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_invalid_operation', $result->get_error_code() );
	}

	/**
	 * Test add logo operation with valid parameters.
	 */
	public function test_execute_add_logo_success() {
		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$result = $tool->execute(
			array(
				'operation'          => 'add_logo',
				'attachment_id'      => $this->test_image_id,
				'logo_attachment_id' => $this->test_logo_id,
				'logo_position'      => 'bottom-left',
				'logo_scale'         => 0.2,
				'logo_margin'        => 20,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'attachment_id', $result );
		$this->assertArrayHasKey( 'url', $result );
		$this->assertArrayHasKey( 'operation', $result );
		$this->assertSame( 'add_logo', $result['operation'] );
		$this->assertArrayHasKey( 'logo_position', $result );
		$this->assertSame( 'bottom-left', $result['logo_position'] );
		$this->assertArrayHasKey( 'text', $result );

		// Clean up created attachment.
		if ( isset( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Test add logo operation without logo source returns error.
	 */
	public function test_execute_add_logo_missing_logo() {
		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$result = $tool->execute(
			array(
				'operation'     => 'add_logo',
				'attachment_id' => $this->test_image_id,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_missing_logo', $result->get_error_code() );
	}

	/**
	 * Test resize graphic operation with valid parameters.
	 */
	public function test_execute_resize_graphic_success() {
		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$result = $tool->execute(
			array(
				'operation'      => 'resize_graphic',
				'attachment_id'  => $this->test_image_id,
				'target_width'   => 400,
				'target_height'  => 300,
				'output_format'  => 'png',
				'maintain_ratio' => true,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'attachment_id', $result );
		$this->assertArrayHasKey( 'url', $result );
		$this->assertArrayHasKey( 'operation', $result );
		$this->assertSame( 'resize_graphic', $result['operation'] );
		$this->assertArrayHasKey( 'original_width', $result );
		$this->assertArrayHasKey( 'original_height', $result );
		$this->assertArrayHasKey( 'new_width', $result );
		$this->assertArrayHasKey( 'new_height', $result );
		$this->assertArrayHasKey( 'output_format', $result );
		$this->assertSame( 'png', $result['output_format'] );
		$this->assertArrayHasKey( 'text', $result );

		// Clean up created attachment.
		if ( isset( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Test resize graphic with different format conversion.
	 */
	public function test_execute_resize_graphic_format_conversion() {
		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$result = $tool->execute(
			array(
				'operation'      => 'resize_graphic',
				'attachment_id'  => $this->test_image_id,
				'target_width'   => 400,
				'output_format'  => 'jpg',
				'maintain_ratio' => true,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'output_format', $result );
		// jpg should be converted to jpeg internally.
		$this->assertSame( 'jpeg', $result['output_format'] );

		// Clean up created attachment.
		if ( isset( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Test resize graphic without dimensions returns error.
	 */
	public function test_execute_resize_graphic_missing_dimensions() {
		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$result = $tool->execute(
			array(
				'operation'     => 'resize_graphic',
				'attachment_id' => $this->test_image_id,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_missing_dimensions', $result->get_error_code() );
	}

	/**
	 * Test expand scene operation with valid parameters.
	 */
	public function test_execute_expand_scene_success() {
		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$result = $tool->execute(
			array(
				'operation'        => 'expand_scene',
				'attachment_id'    => $this->test_image_id,
				'expand_direction' => 'all',
				'expand_pixels'    => 50,
				'background_color' => 'transparent',
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'attachment_id', $result );
		$this->assertArrayHasKey( 'url', $result );
		$this->assertArrayHasKey( 'operation', $result );
		$this->assertSame( 'expand_scene', $result['operation'] );
		$this->assertArrayHasKey( 'direction', $result );
		$this->assertSame( 'all', $result['direction'] );
		$this->assertArrayHasKey( 'pixels', $result );
		$this->assertSame( 50, $result['pixels'] );
		$this->assertArrayHasKey( 'original_width', $result );
		$this->assertArrayHasKey( 'original_height', $result );
		$this->assertArrayHasKey( 'new_width', $result );
		$this->assertArrayHasKey( 'new_height', $result );
		$this->assertSame( $result['original_width'] + 100, $result['new_width'] );
		$this->assertSame( $result['original_height'] + 100, $result['new_height'] );
		$this->assertArrayHasKey( 'text', $result );

		// Clean up created attachment.
		if ( isset( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Test expand scene operation with invalid direction returns error.
	 */
	public function test_execute_expand_scene_invalid_direction() {
		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$result = $tool->execute(
			array(
				'operation'        => 'expand_scene',
				'attachment_id'    => $this->test_image_id,
				'expand_direction' => 'diagonal',
				'expand_pixels'    => 50,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_invalid_direction', $result->get_error_code() );
	}

	/**
	 * Test position calculation for different positions.
	 */
	public function test_calculate_position() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$image_size = array(
			'width'  => 1000,
			'height' => 800,
		);
		$logo_size  = array(
			'width'  => 200,
			'height' => 100,
		);
		$margin     = 20;
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'calculate_position' );
		$method->setAccessible( true );

		// Test bottom-left.
		$coords = $method->invoke( $tool, $image_size, $logo_size, 'bottom-left', $margin );
		$this->assertSame( 20, $coords['x'] );
		$this->assertSame( 680, $coords['y'] ); // 800 - 100 - 20 margin from bottom edge.

		// Test top-right.
		$coords = $method->invoke( $tool, $image_size, $logo_size, 'top-right', $margin );
		$this->assertSame( 780, $coords['x'] );
		$this->assertSame( 20, $coords['y'] );

		// Test center.
		$coords = $method->invoke( $tool, $image_size, $logo_size, 'center', $margin );
		$this->assertSame( 400, $coords['x'] );
		$this->assertSame( 350, $coords['y'] );
	}

	/**
	 * Test expansion calculation for different directions.
	 */
	public function test_calculate_expansion() {
		$tool          = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$original_size = array(
			'width'  => 800,
			'height' => 600,
		);
		$pixels        = 50;
		$reflection    = new ReflectionClass( $tool );
		$method        = $reflection->getMethod( 'calculate_expansion' );
		$method->setAccessible( true );

		// Test 'all' direction.
		$expansion = $method->invoke( $tool, $original_size, 'all', $pixels );
		$this->assertSame( 900, $expansion['new_width'] );
		$this->assertSame( 700, $expansion['new_height'] );
		$this->assertSame( 50, $expansion['offset_x'] );
		$this->assertSame( 50, $expansion['offset_y'] );

		// Test 'left' direction.
		$expansion = $method->invoke( $tool, $original_size, 'left', $pixels );
		$this->assertSame( 850, $expansion['new_width'] );
		$this->assertSame( 600, $expansion['new_height'] );
		$this->assertSame( 50, $expansion['offset_x'] );
		$this->assertSame( 0, $expansion['offset_y'] );

		// Test 'horizontal' direction.
		$expansion = $method->invoke( $tool, $original_size, 'horizontal', $pixels );
		$this->assertSame( 900, $expansion['new_width'] );
		$this->assertSame( 600, $expansion['new_height'] );
		$this->assertSame( 50, $expansion['offset_x'] );
	}

	/**
	 * Test hex color parsing.
	 */
	public function test_parse_hex_color() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'parse_hex_color' );
		$method->setAccessible( true );

		// Test 6-digit hex.
		$color = $method->invoke( $tool, '#FF0000' );
		$this->assertSame( 255, $color['r'] );
		$this->assertSame( 0, $color['g'] );
		$this->assertSame( 0, $color['b'] );

		// Test 6-digit hex without #.
		$color = $method->invoke( $tool, '00FF00' );
		$this->assertSame( 0, $color['r'] );
		$this->assertSame( 255, $color['g'] );
		$this->assertSame( 0, $color['b'] );

		// Test 3-digit hex.
		$color = $method->invoke( $tool, '#F0F' );
		$this->assertSame( 255, $color['r'] );
		$this->assertSame( 0, $color['g'] );
		$this->assertSame( 255, $color['b'] );

		// Test invalid hex.
		$color = $method->invoke( $tool, 'ZZZZZZ' );
		$this->assertWPError( $color );
	}

	/**
	 * Test AI operations require prompt parameter.
	 */
	public function test_ai_operations_require_prompt() {
		$ai_operations = array( 'ai_enhance', 'ai_style', 'ai_background', 'ai_retouch' );

		foreach ( $ai_operations as $operation ) {
			$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
			$result = $tool->execute(
				array(
					'operation'     => $operation,
					'attachment_id' => $this->test_image_id,
				),
				array( 'user_id' => $this->user_id )
			);

			$this->assertWPError( $result, "Operation {$operation} should require prompt" );
			$this->assertSame( 'wp_mcp_ai_missing_prompt', $result->get_error_code() );
		}
	}

	/**
	 * Test AI enhance operation with mocked Gemini response.
	 */
	public function test_execute_ai_enhance_with_mock() {
		// Set up Gemini API key.
		$settings                   = array();
		$settings['gemini_api_key'] = 'test-api-key';
		update_option( 'wp_mcp_ai_settings', $settings );

		$png_base64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwsB9YwH0e0AAAAASUVORK5CYII=';

		// Mock HTTP response.
		$http_stub = function ( $preempt, $args, $url ) use ( $png_base64 ) {
			// Only intercept Gemini API calls.
			if ( false === strpos( $url, 'generativelanguage.googleapis.com' ) ) {
				return $preempt;
			}

			$payload = array(
				'candidates' => array(
					array(
						'content' => array(
							'parts' => array(
								array(
									'inlineData' => array(
										'data'     => $png_base64,
										'mimeType' => 'image/png',
									),
								),
							),
						),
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

		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$result = $tool->execute(
			array(
				'operation'     => 'ai_enhance',
				'attachment_id' => $this->test_image_id,
				'prompt'        => 'enhance brightness and contrast',
			),
			array( 'user_id' => $this->user_id )
		);

		remove_filter( 'pre_http_request', $http_stub, 10 );
		delete_option( 'wp_mcp_ai_settings' );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'attachment_id', $result );
		$this->assertArrayHasKey( 'operation', $result );
		$this->assertSame( 'ai_enhance', $result['operation'] );
		$this->assertArrayHasKey( 'prompt', $result );
		$this->assertArrayHasKey( 'text', $result );

		// Clean up.
		if ( isset( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Test AI style operation with mocked Gemini response.
	 */
	public function test_execute_ai_style_with_mock() {
		// Set up Gemini API key.
		$settings                   = array();
		$settings['gemini_api_key'] = 'test-api-key';
		update_option( 'wp_mcp_ai_settings', $settings );

		$png_base64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwsB9YwH0e0AAAAASUVORK5CYII=';

		// Mock HTTP response.
		$http_stub = function ( $preempt, $args, $url ) use ( $png_base64 ) {
			if ( false === strpos( $url, 'generativelanguage.googleapis.com' ) ) {
				return $preempt;
			}

			$payload = array(
				'candidates' => array(
					array(
						'content' => array(
							'parts' => array(
								array(
									'inlineData' => array(
										'data'     => $png_base64,
										'mimeType' => 'image/png',
									),
								),
							),
						),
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

		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$result = $tool->execute(
			array(
				'operation'     => 'ai_style',
				'attachment_id' => $this->test_image_id,
				'prompt'        => 'convert to watercolor painting',
			),
			array( 'user_id' => $this->user_id )
		);

		remove_filter( 'pre_http_request', $http_stub, 10 );
		delete_option( 'wp_mcp_ai_settings' );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'operation', $result );
		$this->assertSame( 'ai_style', $result['operation'] );

		// Clean up.
		if ( isset( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Test AI background operation requires prompt.
	 */
	public function test_execute_ai_background_requires_prompt() {
		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$result = $tool->execute(
			array(
				'operation'     => 'ai_background',
				'attachment_id' => $this->test_image_id,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_missing_prompt', $result->get_error_code() );
	}

	/**
	 * Test AI retouch operation requires prompt.
	 */
	public function test_execute_ai_retouch_requires_prompt() {
		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$result = $tool->execute(
			array(
				'operation'     => 'ai_retouch',
				'attachment_id' => $this->test_image_id,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_missing_prompt', $result->get_error_code() );
	}

	/**
	 * Test that parameters schema exposes content-aware logo options.
	 */
	public function test_get_parameters_schema_exposes_content_aware_logo_options() {
		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$schema = $tool->get_parameters_schema();

		$this->assertContains( 'auto', $schema['properties']['logo_position']['enum'] );
		$this->assertSame( 'auto', $schema['properties']['logo_position']['default'] );
		$this->assertSame( 0.10, $schema['properties']['logo_scale']['default'] );
		$this->assertArrayHasKey( 'logo_safe_inset', $schema['properties'] );
		$this->assertArrayHasKey( 'logo_brand_name', $schema['properties'] );
		$this->assertArrayHasKey( 'logo_vision_analysis', $schema['properties'] );
		$this->assertArrayHasKey( 'logo_duplicate_check', $schema['properties'] );
	}

	/**
	 * Test that tool rules declare analyze_image as an optional dependency.
	 */
	public function test_get_tool_rules_lists_analyze_image_as_optional_dependency() {
		$tool  = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$rules = $tool->get_tool_rules();

		$this->assertArrayHasKey( 'dependencies', $rules );
		$this->assertContains( 'analyze_image', $rules['dependencies']['optional'] );
		$this->assertContains( 'logo_position', $rules['parameter_constraints']['optional_fields'] );
		$this->assertContains( 'logo_safe_inset', $rules['parameter_constraints']['optional_fields'] );
	}

	/**
	 * Test that safe insets follow the 10% shorter-side rule and vertical safe zones.
	 */
	public function test_calculate_safe_insets_standard_and_vertical_formats() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'calculate_safe_insets' );
		$method->setAccessible( true );

		// 4:5 feed post: 10% of the shorter side (1080) on every edge.
		$insets = $method->invoke(
			$tool,
			array(
				'width'  => 1080,
				'height' => 1350,
			)
		);
		$this->assertSame( 108, $insets['top'] );
		$this->assertSame( 108, $insets['right'] );
		$this->assertSame( 108, $insets['bottom'] );
		$this->assertSame( 108, $insets['left'] );

		// 9:16 vertical format: larger top/bottom margins (12% of height) and a wider right margin.
		$insets = $method->invoke(
			$tool,
			array(
				'width'  => 1080,
				'height' => 1920,
			)
		);
		$this->assertSame( 230, $insets['top'] );
		$this->assertSame( 230, $insets['bottom'] );
		$this->assertSame( 108, $insets['left'] );
		$this->assertSame( 108, $insets['right'] );

		// Explicit override (including 0 to disable the safe zone).
		$insets = $method->invoke(
			$tool,
			array(
				'width'  => 1080,
				'height' => 1350,
			),
			40
		);
		$this->assertSame( 40, $insets['top'] );

		$insets = $method->invoke(
			$tool,
			array(
				'width'  => 1080,
				'height' => 1350,
			),
			0
		);
		$this->assertSame( 0, $insets['top'] );
	}

	/**
	 * Test that safe position math keeps the logo inside the safe area and never flush.
	 */
	public function test_calculate_safe_position_never_places_logo_flush() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'calculate_safe_position' );
		$method->setAccessible( true );

		$image = array(
			'width'  => 1080,
			'height' => 1350,
		);
		$logo  = array(
			'width'  => 108,
			'height' => 54,
		);
		$inset = array(
			'top'    => 108,
			'right'  => 108,
			'bottom' => 108,
			'left'   => 108,
		);

		$coords = $method->invoke( $tool, $image, $logo, 'bottom-left', 20, $inset );
		$this->assertSame( 108, $coords['x'] );
		$this->assertSame( 1188, $coords['y'] );

		$coords = $method->invoke( $tool, $image, $logo, 'top-right', 20, $inset );
		$this->assertSame( 864, $coords['x'] );
		$this->assertSame( 108, $coords['y'] );

		// A larger explicit margin wins over the safe inset.
		$coords = $method->invoke( $tool, $image, $logo, 'top-left', 200, $inset );
		$this->assertSame( 200, $coords['x'] );
		$this->assertSame( 200, $coords['y'] );

		// Center stays centered.
		$coords = $method->invoke( $tool, $image, $logo, 'center', 20, $inset );
		$this->assertSame( 486, $coords['x'] );
		$this->assertSame( 648, $coords['y'] );
	}

	/**
	 * Test corner selection prefers the calmest corner, honours blocked corners and recommendations.
	 */
	public function test_choose_best_corner_prefers_calmest_and_skips_blocked() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'choose_best_corner' );
		$method->setAccessible( true );

		$scores = array(
			'top-left'     => 9.0,
			'top-right'    => 1.0,
			'bottom-left'  => 4.0,
			'bottom-right' => 8.0,
		);

		$chosen = $method->invoke( $tool, $scores );
		$this->assertSame( 'top-right', $chosen['corner'] );

		// Blocked corner is avoided.
		$chosen = $method->invoke( $tool, $scores, array( 'top-right' ) );
		$this->assertSame( 'bottom-left', $chosen['corner'] );

		// Ties follow the preferred order (bottom-right first).
		$chosen = $method->invoke(
			$tool,
			array(
				'top-left'     => 0.0,
				'top-right'    => 0.0,
				'bottom-left'  => 0.0,
				'bottom-right' => 0.0,
			)
		);
		$this->assertSame( 'bottom-right', $chosen['corner'] );

		// A non-blocked recommendation from vision is trusted.
		$chosen = $method->invoke( $tool, $scores, array( 'bottom-left' ), 'top-left' );
		$this->assertSame( 'top-left', $chosen['corner'] );

		// A blocked recommendation is ignored.
		$chosen = $method->invoke( $tool, $scores, array( 'top-left' ), 'top-left' );
		$this->assertSame( 'top-right', $chosen['corner'] );
	}

	/**
	 * Test auto placement falls back to local corner analysis when vision is disabled.
	 */
	public function test_auto_placement_uses_heuristic_when_vision_disabled() {
		$busy_image_id = $this->create_busy_corner_image( 'busy-image.png', 800, 600 );

		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$result = $tool->execute(
			array(
				'operation'            => 'add_logo',
				'attachment_id'        => $busy_image_id,
				'logo_attachment_id'   => $this->test_logo_id,
				'logo_position'        => 'auto',
				'logo_scale'           => 0.1,
				'logo_vision_analysis' => false,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'add_logo', $result['operation'] );
		$this->assertSame( 'bottom-right', $result['logo_position'] );
		$this->assertSame( 'heuristic', $result['placement']['source'] );
		$this->assertFalse( $result['placement']['vision_used'] );

		// 800x600 -> 10% of the shorter side = 60px safe inset.
		$this->assertSame( 60, $result['logo_safe_inset']['top'] );
		$this->assertSame( 800 - 80 - 60, $result['coordinates']['x'] );
		$this->assertSame( 600 - 40 - 60, $result['coordinates']['y'] );

		if ( isset( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
		wp_delete_attachment( $busy_image_id, true );
	}

	/**
	 * Test auto placement uses AI vision results when available.
	 */
	public function test_auto_placement_uses_vision_when_available() {
		$tool = new class() extends WP_MCP_AI_Tool_Graphic_Editor_Plus {
			/**
			 * Stub vision analysis.
			 *
			 * @param array $arguments Tool arguments.
			 * @param array $logo_args Logo arguments.
			 * @param array $context   Execution context.
			 * @return array
			 */
			protected function analyse_logo_placement_with_vision( $arguments, $logo_args, $context = array() ) {
				return array(
					'existing_logos'     => array(
						array(
							'label'      => 'Carolina Herrera',
							'position'   => 'top-left',
							'confidence' => 0.9,
						),
					),
					'corner_scores'      => array(
						'top-left'     => 9.0,
						'top-right'    => 2.0,
						'bottom-left'  => 5.0,
						'bottom-right' => 6.0,
					),
					'blocked_corners'    => array( 'top-left' ),
					'recommended_corner' => 'top-right',
					'reason'             => 'Top-right is calm.',
				);
			}
		};

		$result = $tool->execute(
			array(
				'operation'          => 'add_logo',
				'attachment_id'      => $this->test_image_id,
				'logo_attachment_id' => $this->test_logo_id,
				'logo_position'      => 'auto',
				'logo_scale'         => 0.1,
				'logo_brand_name'    => 'Pepe Jeans',
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'top-right', $result['logo_position'] );
		$this->assertSame( 'vision', $result['placement']['source'] );
		$this->assertTrue( $result['placement']['vision_used'] );
		$this->assertSame( 'Top-right is calm.', $result['placement']['reason'] );
		$this->assertSame( 800 - 80 - 60, $result['coordinates']['x'] );
		$this->assertSame( 60, $result['coordinates']['y'] );

		if ( isset( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Test duplicate-logo check skips the overlay when the source already contains the brand logo.
	 */
	public function test_duplicate_logo_check_skips_overlay() {
		$tool = new class() extends WP_MCP_AI_Tool_Graphic_Editor_Plus {
			/**
			 * Stub vision analysis.
			 *
			 * @param array $arguments Tool arguments.
			 * @param array $logo_args Logo arguments.
			 * @param array $context   Execution context.
			 * @return array
			 */
			protected function analyse_logo_placement_with_vision( $arguments, $logo_args, $context = array() ) {
				return array(
					'existing_logos'     => array(
						array(
							'label'      => 'Pepe Jeans',
							'position'   => 'top-right',
							'confidence' => 0.95,
						),
					),
					'corner_scores'      => array(
						'top-left'     => 3.0,
						'top-right'    => 9.0,
						'bottom-left'  => 4.0,
						'bottom-right' => 5.0,
					),
					'blocked_corners'    => array( 'top-right' ),
					'recommended_corner' => 'top-left',
					'reason'             => 'Logo already present top-right.',
				);
			}
		};

		$result = $tool->execute(
			array(
				'operation'          => 'add_logo',
				'attachment_id'      => $this->test_image_id,
				'logo_attachment_id' => $this->test_logo_id,
				'logo_position'      => 'auto',
				'logo_brand_name'    => 'Pepe Jeans',
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $result );
		$this->assertTrue( $result['skipped'] );
		$this->assertSame( 'duplicate_logo', $result['skip_reason'] );
		$this->assertSame( $this->test_image_id, $result['attachment_id'] );
		$this->assertSame( wp_get_attachment_url( $this->test_image_id ), $result['url'] );
		$this->assertSame( 'Pepe Jeans', $result['duplicate_logo']['label'] );
		$this->assertStringContainsString( 'already contains', $result['message'] );
	}

	/**
	 * Test duplicate-logo check can be disabled and placement avoids the existing logo's corner.
	 */
	public function test_duplicate_logo_check_can_be_disabled() {
		$tool = new class() extends WP_MCP_AI_Tool_Graphic_Editor_Plus {
			/**
			 * Stub vision analysis.
			 *
			 * @param array $arguments Tool arguments.
			 * @param array $logo_args Logo arguments.
			 * @param array $context   Execution context.
			 * @return array
			 */
			protected function analyse_logo_placement_with_vision( $arguments, $logo_args, $context = array() ) {
				return array(
					'existing_logos'     => array(
						array(
							'label'      => 'Pepe Jeans',
							'position'   => 'top-right',
							'confidence' => 0.95,
						),
					),
					'corner_scores'      => array(
						'top-left'     => 3.0,
						'top-right'    => 9.0,
						'bottom-left'  => 4.0,
						'bottom-right' => 5.0,
					),
					'blocked_corners'    => array( 'top-right' ),
					'recommended_corner' => 'top-left',
					'reason'             => 'Logo already present top-right.',
				);
			}
		};

		$result = $tool->execute(
			array(
				'operation'            => 'add_logo',
				'attachment_id'        => $this->test_image_id,
				'logo_attachment_id'   => $this->test_logo_id,
				'logo_position'        => 'auto',
				'logo_scale'           => 0.1,
				'logo_brand_name'      => 'Pepe Jeans',
				'logo_duplicate_check' => false,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $result );
		$this->assertFalse( $result['skipped'] );
		$this->assertNotSame( $this->test_image_id, $result['attachment_id'] );
		$this->assertSame( 'top-left', $result['logo_position'] );

		if ( isset( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Test explicit positions still honour the safe inset unless it is explicitly disabled.
	 */
	public function test_explicit_position_applies_safe_inset() {
		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$result = $tool->execute(
			array(
				'operation'            => 'add_logo',
				'attachment_id'        => $this->test_image_id,
				'logo_attachment_id'   => $this->test_logo_id,
				'logo_position'        => 'bottom-left',
				'logo_scale'           => 0.1,
				'logo_margin'          => 20,
				'logo_vision_analysis' => false,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'bottom-left', $result['logo_position'] );
		$this->assertSame( 'explicit', $result['placement']['source'] );
		$this->assertSame( 60, $result['coordinates']['x'] );
		$this->assertSame( 600 - 40 - 60, $result['coordinates']['y'] );

		if ( isset( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}

		// Explicitly disabling the safe inset restores legacy pixel-accurate placement.
		$result = $tool->execute(
			array(
				'operation'            => 'add_logo',
				'attachment_id'        => $this->test_image_id,
				'logo_attachment_id'   => $this->test_logo_id,
				'logo_position'        => 'bottom-left',
				'logo_scale'           => 0.1,
				'logo_margin'          => 20,
				'logo_safe_inset'      => 0,
				'logo_vision_analysis' => false,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $result );
		$this->assertSame( 20, $result['coordinates']['x'] );
		$this->assertSame( 600 - 40 - 20, $result['coordinates']['y'] );

		if ( isset( $result['attachment_id'] ) ) {
			wp_delete_attachment( $result['attachment_id'], true );
		}
	}

	/**
	 * Test vision JSON parsing tolerates code fences and surrounding prose.
	 */
	public function test_parse_vision_json_strips_code_fences_and_prose() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'parse_vision_json' );
		$method->setAccessible( true );

		$json = '{"existing_logos":[],"corner_scores":{"top-left":1,"top-right":2,"bottom-left":3,"bottom-right":4},"blocked_corners":[],"recommended_corner":"bottom-right","reason":"Quiet corner."}';

		$parsed = $method->invoke( $tool, "```json\n" . $json . "\n```" );
		$this->assertIsArray( $parsed );
		$this->assertSame( 'bottom-right', $parsed['recommended_corner'] );

		$parsed = $method->invoke( $tool, 'Here is the analysis: ' . $json . ' Done.' );
		$this->assertIsArray( $parsed );
		$this->assertSame( 'Quiet corner.', $parsed['reason'] );

		$this->assertSame( array(), $method->invoke( $tool, 'not json at all' ) );
	}

	/**
	 * Test vision analysis normalisation blocks corners with existing logos and clamps scores.
	 */
	public function test_normalise_logo_analysis_blocks_existing_logo_corners() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'normalise_logo_analysis' );
		$method->setAccessible( true );

		$analysis = $method->invoke(
			$tool,
			array(
				'existing_logos'     => array(
					array(
						'label'      => 'Pepe Jeans',
						'position'   => 'Upper Right',
						'confidence' => 1.7,
					),
					'Carolina Herrera logo',
				),
				'corner_scores'      => array(
					'top-left'     => 12,
					'top-right'    => -3,
					'bottom-left'  => '4.5',
					'bottom-right' => 'not-a-number',
				),
				'blocked_corners'    => array( 'lower-left' ),
				'recommended_corner' => 'right-bottom',
				'reason'             => '  Right side is busy.  ',
			)
		);

		$this->assertCount( 2, $analysis['existing_logos'] );
		$this->assertSame( 'top-right', $analysis['existing_logos'][0]['position'] );
		$this->assertSame( 1.0, $analysis['existing_logos'][0]['confidence'] );
		$this->assertContains( 'top-right', $analysis['blocked_corners'] );
		$this->assertContains( 'bottom-left', $analysis['blocked_corners'] );
		$this->assertSame( 10.0, $analysis['corner_scores']['top-left'] );
		$this->assertSame( 0.0, $analysis['corner_scores']['top-right'] );
		$this->assertSame( 4.5, $analysis['corner_scores']['bottom-left'] );
		$this->assertArrayNotHasKey( 'bottom-right', $analysis['corner_scores'] );
		$this->assertSame( 'bottom-right', $analysis['recommended_corner'] );
		$this->assertSame( 'Right side is busy.', $analysis['reason'] );
	}

	/**
	 * Test existing-logo matching compares brand terms against detected labels.
	 */
	public function test_find_matching_existing_logo_matches_brand_tokens() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'find_matching_existing_logo' );
		$method->setAccessible( true );

		$existing = array(
			array(
				'label'    => 'Carolina Herrera',
				'position' => 'top-left',
			),
			array(
				'label'    => 'Pepe Jeans London',
				'position' => 'top-right',
			),
		);

		$match = $method->invoke( $tool, $existing, array( 'pepe', 'jeans' ) );
		$this->assertIsArray( $match );
		$this->assertSame( 'Pepe Jeans London', $match['label'] );

		$match = $method->invoke( $tool, $existing, array( 'rabanne' ) );
		$this->assertNull( $match );

		// No brand terms means no duplicate conclusion.
		$this->assertNull( $method->invoke( $tool, $existing, array() ) );
	}

	/**
	 * Create a test image with a busy (checkerboard) top-left corner and flat elsewhere.
	 *
	 * @param string $filename Filename.
	 * @param int    $width    Image width.
	 * @param int    $height   Image height.
	 * @return int Attachment ID.
	 */
	protected function create_busy_corner_image( $filename, $width, $height ) {
		$image = imagecreatetruecolor( $width, $height );
		imagesavealpha( $image, true );
		imagealphablending( $image, false );

		$white = imagecolorallocate( $image, 255, 255, 255 );
		$black = imagecolorallocate( $image, 0, 0, 0 );
		imagefill( $image, 0, 0, $white );

		// Checkerboard noise in the top-left corner where the logo must not go.
		$max_x = (int) round( $width * 0.3 );
		$max_y = (int) round( $height * 0.3 );
		for ( $y = 0; $y < $max_y; $y += 8 ) {
			for ( $x = 0; $x < $max_x; $x += 8 ) {
				$color = ( ( intdiv( $x, 8 ) + intdiv( $y, 8 ) ) % 2 ) ? $black : $white;
				imagefilledrectangle( $image, $x, $y, $x + 7, $y + 7, $color );
			}
		}

		$upload_dir = wp_upload_dir();
		$temp_file  = $upload_dir['path'] . '/' . $filename;
		imagepng( $image, $temp_file );
		imagedestroy( $image );

		$attachment = array(
			'guid'           => $upload_dir['url'] . '/' . $filename,
			'post_mime_type' => 'image/png',
			'post_title'     => preg_replace( '/\.[^.]+$/', '', $filename ),
			'post_content'   => '',
			'post_status'    => 'inherit',
		);

		$attach_id = wp_insert_attachment( $attachment, $temp_file );

		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attach_data = wp_generate_attachment_metadata( $attach_id, $temp_file );
		wp_update_attachment_metadata( $attach_id, $attach_data );

		return $attach_id;
	}

	/**
	 * Helper function to create a test image attachment.
	 *
	 * @param string $filename Filename.
	 * @param int    $width    Image width.
	 * @param int    $height   Image height.
	 * @return int Attachment ID.
	 */
	protected function create_test_image( $filename, $width, $height ) {
		// Create a simple PNG image.
		$image = imagecreatetruecolor( $width, $height );

		// Enable alpha channel.
		imagesavealpha( $image, true );
		imagealphablending( $image, false );

		// Fill with a color (red for main image, blue for logo).
		$color = ( false !== strpos( $filename, 'logo' ) )
			? imagecolorallocatealpha( $image, 0, 0, 255, 50 )  // Semi-transparent blue.
			: imagecolorallocate( $image, 255, 0, 0 );          // Red.

		imagefill( $image, 0, 0, $color );

		// Save to temp file.
		$upload_dir = wp_upload_dir();
		$temp_file  = $upload_dir['path'] . '/' . $filename;
		imagepng( $image, $temp_file );
		imagedestroy( $image );

		// Create attachment.
		$attachment = array(
			'guid'           => $upload_dir['url'] . '/' . $filename,
			'post_mime_type' => 'image/png',
			'post_title'     => preg_replace( '/\.[^.]+$/', '', $filename ),
			'post_content'   => '',
			'post_status'    => 'inherit',
		);

		$attach_id = wp_insert_attachment( $attachment, $temp_file );

		// Generate attachment metadata.
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attach_data = wp_generate_attachment_metadata( $attach_id, $temp_file );
		wp_update_attachment_metadata( $attach_id, $attach_data );

		return $attach_id;
	}
}
