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
		$this->assertArrayHasKey( 'logo_role', $schema['properties'] );
		$this->assertSame( 'primary', $schema['properties']['logo_role']['default'] );
		$this->assertContains( 'primary', $schema['properties']['logo_role']['enum'] );
		$this->assertContains( 'secondary', $schema['properties']['logo_role']['enum'] );
		$this->assertArrayHasKey( 'logo_size_ladder', $schema['properties'] );
		$this->assertTrue( $schema['properties']['logo_size_ladder']['default'] );
		$this->assertArrayHasKey( 'logo_safe_inset', $schema['properties'] );
		$this->assertArrayHasKey( 'logo_brand_name', $schema['properties'] );
		$this->assertArrayHasKey( 'logo_vision_analysis', $schema['properties'] );
		$this->assertArrayHasKey( 'logo_duplicate_check', $schema['properties'] );
		$this->assertArrayHasKey( 'logo_reserved_corners', $schema['properties'] );
		$this->assertContains( 'top-right', $schema['properties']['logo_reserved_corners']['items']['enum'] );
		$this->assertArrayHasKey( 'logo_allowed_anchors', $schema['properties'] );
		$this->assertSame( 'array', $schema['properties']['logo_allowed_anchors']['type'] );
		$this->assertArrayHasKey( 'logo_avoid_boxes', $schema['properties'] );
		$this->assertSame( 'array', $schema['properties']['logo_avoid_boxes']['type'] );
		$this->assertSame( 'object', $schema['properties']['logo_avoid_boxes']['items']['type'] );
		$this->assertContains( 'width', $schema['properties']['logo_avoid_boxes']['items']['required'] );
		$this->assertContains( 'top-center', $schema['properties']['logo_position']['enum'] );
		$this->assertContains( 'middle-left', $schema['properties']['logo_position']['enum'] );
		$this->assertContains( 'custom', $schema['properties']['logo_position']['enum'] );
		$this->assertArrayHasKey( 'logo_anchor', $schema['properties'] );
		$this->assertArrayHasKey( 'x', $schema['properties']['logo_anchor']['properties'] );
		$this->assertArrayHasKey( 'y', $schema['properties']['logo_anchor']['properties'] );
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
		$this->assertContains( 'logo_anchor', $rules['parameter_constraints']['optional_fields'] );
		$this->assertContains( 'logo_safe_inset', $rules['parameter_constraints']['optional_fields'] );
		$this->assertContains( 'logo_reserved_corners', $rules['parameter_constraints']['optional_fields'] );
		$this->assertContains( 'logo_allowed_anchors', $rules['parameter_constraints']['optional_fields'] );
		$this->assertContains( 'logo_avoid_boxes', $rules['parameter_constraints']['optional_fields'] );
		$this->assertContains( 'logo_role', $rules['parameter_constraints']['optional_fields'] );
		$this->assertContains( 'logo_size_ladder', $rules['parameter_constraints']['optional_fields'] );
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
	 * Test that edge anchors and custom anchor fractions resolve to the expected coordinates.
	 */
	public function test_calculate_safe_position_supports_edge_anchors_and_custom_fractions() {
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

		$coords = $method->invoke( $tool, $image, $logo, 'top-center', 20, $inset );
		$this->assertSame( 486, $coords['x'] );
		$this->assertSame( 108, $coords['y'] );

		$coords = $method->invoke( $tool, $image, $logo, 'bottom-center', 20, $inset );
		$this->assertSame( 486, $coords['x'] );
		$this->assertSame( 1188, $coords['y'] );

		$coords = $method->invoke( $tool, $image, $logo, 'middle-left', 20, $inset );
		$this->assertSame( 108, $coords['x'] );
		$this->assertSame( 648, $coords['y'] );

		$coords = $method->invoke( $tool, $image, $logo, 'middle-right', 20, $inset );
		$this->assertSame( 864, $coords['x'] );
		$this->assertSame( 648, $coords['y'] );

		// Custom anchor fractions use the available travel inside the safe area.
		$coords = $method->invoke(
			$tool,
			$image,
			$logo,
			'custom',
			20,
			$inset,
			array(
				'x' => 0,
				'y' => 1,
			)
		);
		$this->assertSame( 108, $coords['x'] );
		$this->assertSame( 1188, $coords['y'] );

		$coords = $method->invoke(
			$tool,
			$image,
			$logo,
			'custom',
			20,
			$inset,
			array(
				'x' => 0.5,
				'y' => 0.5,
			)
		);
		$this->assertSame( 486, $coords['x'] );
		$this->assertSame( 648, $coords['y'] );

		// Out-of-range fractions clamp to the safe rectangle.
		$coords = $method->invoke(
			$tool,
			$image,
			$logo,
			'custom',
			20,
			$inset,
			array(
				'x' => 1.8,
				'y' => -2,
			)
		);
		$this->assertSame( 864, $coords['x'] );
		$this->assertSame( 108, $coords['y'] );
	}

	/**
	 * Test the anchor grid covers corners, edge midpoints, centre and a 5x5 grid.
	 */
	public function test_get_logo_candidate_anchors_covers_anchors_and_grid() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'get_logo_candidate_anchors' );
		$method->setAccessible( true );

		$anchors = $method->invoke( $tool );
		$this->assertCount( 25, $anchors );

		$keys = array_column( $anchors, 'key' );
		$this->assertSame( 'bottom-right', $keys[0] );
		$this->assertContains( 'top-center', $keys );
		$this->assertContains( 'middle-left', $keys );
		$this->assertContains( 'center', $keys );
		$this->assertContains( '0.25,0.25', $keys );

		// Canonical anchors keep their names; non-canonical grid points are fractional.
		$by_key = array_column( $anchors, null, 'key' );
		$this->assertSame( 'top-center', $by_key['top-center']['name'] );
		$this->assertSame( '', $by_key['0.25,0.25']['name'] );
		$this->assertTrue( $by_key['center']['interior'] );
		$this->assertFalse( $by_key['top-center']['interior'] );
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
	 * Test reserved corners are skipped and contrast breaks ties toward legibility.
	 */
	public function test_choose_best_corner_skips_reserved_corners() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'choose_best_corner' );
		$method->setAccessible( true );

		$scores = array(
			'top-left'     => 1.0,
			'top-right'    => 2.0,
			'bottom-left'  => 3.0,
			'bottom-right' => 4.0,
		);

		// Reserved corner (house logo already top-left) is skipped for the second logo.
		$chosen = $method->invoke( $tool, $scores, array(), '', array( 'top-left' ) );
		$this->assertSame( 'top-right', $chosen['corner'] );
		$this->assertContains( 'top-left', $chosen['blocked'] );

		// A vision recommendation on a reserved corner is ignored.
		$chosen = $method->invoke( $tool, $scores, array(), 'top-left', array( 'top-left' ) );
		$this->assertSame( 'top-right', $chosen['corner'] );

		// Contrast maps tip a tie toward the corner where the logo reads best.
		$tied   = array_fill_keys( array( 'top-left', 'top-right', 'bottom-left', 'bottom-right' ), 2.0 );
		$chosen = $method->invoke(
			$tool,
			$tied,
			array(),
			'',
			array(),
			array(
				'top-left'     => 1.0,
				'top-right'    => 9.0,
				'bottom-left'  => 2.0,
				'bottom-right' => 3.0,
			)
		);
		$this->assertSame( 'top-right', $chosen['corner'] );
	}

	/**
	 * Test anchor selection honours reserved/blocked anchors, symmetry and vision priors.
	 */
	public function test_choose_best_anchor_prefers_symmetry_and_honours_vision_priors() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'choose_best_anchor' );
		$method->setAccessible( true );

		$mk = function ( $key, $cost ) {
			return array(
				'name' => $key,
				'key'  => $key,
				'x'    => 0.0,
				'y'    => 0.0,
				'cost' => $cost,
			);
		};

		$candidates = array(
			$mk( 'bottom-right', 1.0 ),
			$mk( 'top-left', 1.0 ),
			$mk( 'bottom-left', 1.1 ),
			$mk( 'top-right', 1.2 ),
			$mk( 'top-center', 5.0 ),
		);

		// Ties keep the house-corner order.
		$chosen = $method->invoke( $tool, $candidates );
		$this->assertSame( 'bottom-right', $chosen['key'] );

		// A reserved anchor is skipped and its mirror gets the symmetry bonus.
		$chosen = $method->invoke( $tool, $candidates, array(), '', array( 'top-left' ) );
		$this->assertSame( 'top-right', $chosen['key'] );
		$this->assertContains( 'top-left', $chosen['blocked'] );

		// A vision recommendation nudges its anchor to the top.
		$chosen = $method->invoke( $tool, $candidates, array(), 'bottom-left' );
		$this->assertSame( 'bottom-left', $chosen['key'] );

		// Blocked wins over a recommendation.
		$chosen = $method->invoke( $tool, $candidates, array( 'bottom-left' ), 'bottom-left' );
		$this->assertSame( 'bottom-right', $chosen['key'] );

		// Vision corner scores tune the corner anchors.
		$chosen = $method->invoke(
			$tool,
			$candidates,
			array(),
			'',
			array(),
			array(
				'corner_scores' => array(
					'top-left'     => 10.0,
					'bottom-right' => 0.0,
				),
			)
		);
		$this->assertSame( 'bottom-right', $chosen['key'] );

		// A vision-supplied fractional anchor competes with the grid candidates.
		$with_anchor = array_merge( $candidates, array( $mk( 'vision-anchor', 1.9 ) ) );
		$chosen      = $method->invoke( $tool, $with_anchor );
		$this->assertSame( 'vision-anchor', $chosen['key'] );
	}

	/**
	 * Test a secondary logo prefers the lower perimeter and skips the mirror bonus.
	 */
	public function test_secondary_logo_role_prefers_lower_perimeter_without_mirror_bonus() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'choose_best_anchor' );
		$method->setAccessible( true );

		$mk = function ( $key, $x, $y, $cost ) {
			return array(
				'name' => $key,
				'key'  => $key,
				'x'    => $x,
				'y'    => $y,
				'cost' => $cost,
			);
		};

		$candidates = array(
			$mk( 'bottom-right', 1.0, 1.0, 0.95 ),
			$mk( 'top-left', 0.0, 0.0, 1.0 ),
			$mk( 'bottom-left', 0.0, 1.0, 1.1 ),
			$mk( 'top-right', 1.0, 0.0, 1.2 ),
		);

		// Primary logo with the top-left corner reserved: its mirror (top-right)
		// gets the symmetry bonus... here the reserved anchor is top-right, so
		// top-left receives the mirror bonus and beats the slightly cheaper bottom-right.
		$primary = $method->invoke( $tool, $candidates, array(), '', array( 'top-right' ), array(), 'primary' );
		$this->assertSame( 'top-left', $primary['key'] );

		// Secondary logo: no mirror bonus and the top-row penalty sends it to the
		// quiet lower perimeter even though top-left scores better on cost alone.
		$secondary = $method->invoke( $tool, $candidates, array(), '', array( 'top-right' ), array(), 'secondary' );
		$this->assertSame( 'bottom-right', $secondary['key'] );

		// An interior spot is penalised too, so the lower corners stay preferred.
		$with_interior = array_merge(
			$candidates,
			array(
				$mk( '0.50,0.50', 0.5, 0.5, 0.90 ),
			)
		);
		$secondary     = $method->invoke( $tool, $with_interior, array(), '', array(), array(), 'secondary' );
		$this->assertSame( 'bottom-right', $secondary['key'] );
	}

	/**
	 * Test the allowed-anchor whitelist parses names and fractional grid keys.
	 */
	public function test_normalise_allowed_anchor_list_parses_names_and_fractions() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'normalise_allowed_anchor_list' );
		$method->setAccessible( true );

		$list = $method->invoke(
			$tool,
			array(
				'upper-right',
				'0.75,0.00',
				'0.75, 0',
				array(
					'x' => 0.5,
					'y' => 1,
				),
				'not-an-anchor',
				'top-right',
			)
		);

		$keys   = array_column( $list, 'key' );
		$by_key = array_column( $list, null, 'key' );

		$this->assertSame( array( 'top-right', '0.75,0.00', '0.50,1.00' ), $keys );
		$this->assertSame( 'top-right', $by_key['top-right']['name'] );
		$this->assertSame( '', $by_key['0.75,0.00']['name'] );
		$this->assertSame( 0.75, $by_key['0.75,0.00']['x'] );
		$this->assertSame( 1.0, $by_key['0.50,1.00']['y'] );
	}

	/**
	 * Test a secondary logo tries the bottom perimeter at the 4.5:1 target and
	 * then at the 3:1 floor before any top-row anchor.
	 */
	public function test_secondary_anchor_policy_prefers_bottom_perimeter_even_at_floor() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'choose_logo_anchor_policy_rung' );
		$method->setAccessible( true );

		$mk   = function ( $key, $x, $y, $contrast, $conflict, $busyness, $cost ) {
			return array(
				'name'     => $key,
				'key'      => $key,
				'x'        => $x,
				'y'        => $y,
				'contrast' => $contrast,
				'conflict' => $conflict,
				'busyness' => $busyness,
				'cost'     => $cost,
			);
		};
		$rung = function ( $scale, $width, $candidates ) {
			return array(
				'scale'     => $scale,
				'width'     => $width,
				'height'    => (int) round( $width / 2 ),
				'engine'    => array( 'candidates' => $candidates ),
				'candidate' => $candidates[0],
			);
		};

		$top_target   = $mk( 'top-right', 1.0, 0.0, 5.5, 0.0, 0.4, 1.5 );
		$bottom_floor = $mk( 'bottom-right', 1.0, 1.0, 3.2, 0.0, 0.4, 3.0 );

		// The top corner reaches 4.5:1, the bottom footer only the 3:1 floor: the
		// secondary signature still stays on the lower perimeter.
		$rungs    = array(
			$rung( 0.20, 160, array( $bottom_floor, $top_target ) ),
			$rung( 0.1667, 133, array( $bottom_floor, $top_target ) ),
		);
		$selected = $method->invoke( $tool, $rungs, array(), '', array(), array(), 'secondary', array() );
		$this->assertSame( 'bottom-right', $selected['candidate']['key'] );
		$this->assertSame( 'contrast_floor', $selected['reason'] );
		$this->assertSame( 'role', $selected['policy'] );
		$this->assertSame( 0, $selected['index'] );

		// A bottom corner that reaches the preferred 4.5:1 target wins even when
		// that only happens on a smaller rung, before the larger top target.
		$bottom_small_target = $mk( 'bottom-left', 0.0, 1.0, 5.0, 0.0, 0.4, 2.5 );
		$bottom_big_fail     = $mk( 'bottom-right', 1.0, 1.0, 2.2, 0.0, 0.4, 4.0 );
		$rungs               = array(
			$rung( 0.20, 160, array( $bottom_big_fail, $top_target ) ),
			$rung( 0.1667, 133, array( $bottom_small_target, $top_target ) ),
		);
		$selected            = $method->invoke( $tool, $rungs, array(), '', array(), array(), 'secondary', array() );
		$this->assertSame( 'bottom-left', $selected['candidate']['key'] );
		$this->assertSame( 'gates_met', $selected['reason'] );
		$this->assertSame( 1, $selected['index'] );

		// When no bottom anchor passes, the top corner is used.
		$rungs    = array(
			$rung( 0.20, 160, array( $bottom_big_fail, $top_target ) ),
		);
		$selected = $method->invoke( $tool, $rungs, array(), '', array(), array(), 'secondary', array() );
		$this->assertSame( 'top-right', $selected['candidate']['key'] );
		$this->assertSame( 'gates_met', $selected['reason'] );
		$this->assertSame( 'role', $selected['policy'] );
	}

	/**
	 * Test the allowed-anchor whitelist pins the search and falls back to the
	 * lowest-cost rung at the allowed anchors when no rung passes the gates.
	 */
	public function test_allowed_anchor_policy_restricts_search_and_falls_back_to_lowest_cost() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'choose_logo_anchor_policy_rung' );
		$method->setAccessible( true );

		$mk   = function ( $key, $x, $y, $contrast, $conflict, $busyness, $cost ) {
			return array(
				'name'     => $key,
				'key'      => $key,
				'x'        => $x,
				'y'        => $y,
				'contrast' => $contrast,
				'conflict' => $conflict,
				'busyness' => $busyness,
				'cost'     => $cost,
			);
		};
		$rung = function ( $scale, $width, $candidates ) {
			return array(
				'scale'     => $scale,
				'width'     => $width,
				'height'    => (int) round( $width / 2 ),
				'engine'    => array( 'candidates' => $candidates ),
				'candidate' => $candidates[0],
			);
		};

		$allowed     = array(
			array(
				'key'  => 'top-right',
				'name' => 'top-right',
				'x'    => 1.0,
				'y'    => 0.0,
			),
		);
		$top_busy    = $mk( 'top-right', 1.0, 0.0, 6.0, 0.4, 0.4, 9.0 );
		$top_clean   = $mk( 'top-right', 1.0, 0.0, 6.0, 0.0, 0.4, 1.5 );
		$bottom_best = $mk( 'bottom-right', 1.0, 1.0, 6.0, 0.0, 0.4, 0.5 );

		// The whitelist pins the search to top-right and the ladder steps down to
		// the clean rung even though another anchor scores better.
		$rungs    = array(
			$rung( 0.20, 160, array( $top_busy, $bottom_best ) ),
			$rung( 0.1667, 133, array( $top_clean, $bottom_best ) ),
		);
		$selected = $method->invoke( $tool, $rungs, array(), '', array(), array(), 'primary', $allowed );
		$this->assertSame( 'top-right', $selected['candidate']['key'] );
		$this->assertSame( 'gates_met', $selected['reason'] );
		$this->assertSame( 'allowed', $selected['policy'] );
		$this->assertSame( 1, $selected['index'] );

		// No allowed anchor passes the gates: the lowest-cost allowed rung wins.
		$allowed_bl = array(
			array(
				'key'  => 'bottom-left',
				'name' => 'bottom-left',
				'x'    => 0.0,
				'y'    => 1.0,
			),
		);
		$bl_big     = $mk( 'bottom-left', 0.0, 1.0, 2.0, 0.3, 0.5, 8.0 );
		$bl_small   = $mk( 'bottom-left', 0.0, 1.0, 2.0, 0.3, 0.5, 5.0 );
		$rungs      = array(
			$rung( 0.20, 160, array( $bl_big, $bottom_best ) ),
			$rung( 0.1667, 133, array( $bl_small, $bottom_best ) ),
		);
		$selected   = $method->invoke( $tool, $rungs, array(), '', array(), array(), 'primary', $allowed_bl );
		$this->assertSame( 'bottom-left', $selected['candidate']['key'] );
		$this->assertSame( 'lowest_cost', $selected['reason'] );
		$this->assertFalse( $selected['passed'] );
		$this->assertSame( 'allowed', $selected['policy'] );
		$this->assertSame( 1, $selected['index'] );
	}

	/**
	 * Test the vision prompt describes the secondary role as a subtle lower mark.
	 */
	public function test_vision_prompt_describes_secondary_logo_role() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'build_logo_analysis_prompt' );
		$method->setAccessible( true );

		$primary   = $method->invoke( $tool, array(), array(), 'primary' );
		$secondary = $method->invoke( $tool, array(), array(), 'secondary' );

		$this->assertStringContainsString( 'PRIMARY featured brand', $primary );
		$this->assertStringContainsString( 'SECONDARY supporting mark', $secondary );
		$this->assertStringContainsString( 'quiet lower perimeter', $secondary );
	}

	/**
	 * Test the size ladder keeps the largest legible rung and falls back cleanly.
	 */
	public function test_choose_logo_scale_rung_prefers_largest_legible_rung() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'choose_logo_scale_rung' );
		$method->setAccessible( true );

		$mk = function ( $scale, $width, $contrast, $conflict, $busyness, $cost ) {
			return array(
				'scale'     => $scale,
				'width'     => $width,
				'height'    => (int) round( $width / 2 ),
				'candidate' => array(
					'key'      => 'top-left',
					'contrast' => $contrast,
					'conflict' => $conflict,
					'busyness' => $busyness,
					'cost'     => $cost,
				),
			);
		};

		// Clean frame: the largest rung passes every gate.
		$chosen = $method->invoke( $tool, array( $mk( 0.20, 216, 7.0, 0.02, 0.6, 1.8 ), $mk( 0.1667, 180, 7.0, 0.0, 0.3, 1.6 ) ) );
		$this->assertSame( 0, $chosen['index'] );
		$this->assertSame( 'gates_met', $chosen['reason'] );
		$this->assertTrue( $chosen['passed'] );
		$this->assertSame( 216, $chosen['width'] );

		// A headline crosses the largest logo box: step down to the first clean rung.
		$chosen = $method->invoke(
			$tool,
			array(
				$mk( 0.20, 216, 7.0, 0.35, 2.1, 9.5 ),
				$mk( 0.1667, 180, 6.0, 0.04, 1.2, 2.1 ),
				$mk( 0.15, 162, 6.0, 0.0, 0.4, 1.7 ),
			)
		);
		$this->assertSame( 1, $chosen['index'] );
		$this->assertSame( 'gates_met', $chosen['reason'] );
		$this->assertSame( 180, $chosen['width'] );

		// Contrast between the 3:1 floor and the 4.5:1 target: keep the larger rung
		// when no smaller rung reaches the preferred target.
		$chosen = $method->invoke( $tool, array( $mk( 0.20, 216, 3.4, 0.02, 0.5, 2.0 ), $mk( 0.1667, 180, 3.2, 0.02, 0.4, 2.1 ) ) );
		$this->assertSame( 0, $chosen['index'] );
		$this->assertSame( 'contrast_floor', $chosen['reason'] );
		$this->assertTrue( $chosen['passed'] );

		// A smaller rung that reaches the 4.5:1 target beats a larger floor-only rung.
		$chosen = $method->invoke( $tool, array( $mk( 0.20, 216, 3.4, 0.02, 0.5, 2.0 ), $mk( 0.1667, 180, 4.8, 0.03, 0.6, 2.2 ) ) );
		$this->assertSame( 1, $chosen['index'] );
		$this->assertSame( 'gates_met', $chosen['reason'] );

		// No rung passes: lowest-cost rung wins and ties keep the larger rung.
		$chosen = $method->invoke( $tool, array( $mk( 0.20, 216, 2.1, 0.4, 6.0, 4.0 ), $mk( 0.1667, 180, 2.1, 0.3, 5.0, 3.1 ) ) );
		$this->assertSame( 1, $chosen['index'] );
		$this->assertSame( 'lowest_cost', $chosen['reason'] );
		$this->assertFalse( $chosen['passed'] );

		$chosen = $method->invoke( $tool, array( $mk( 0.20, 216, 2.1, 0.4, 6.0, 4.0 ), $mk( 0.1667, 180, 2.1, 0.4, 6.0, 4.0 ) ) );
		$this->assertSame( 0, $chosen['index'] );

		$this->assertNull( $method->invoke( $tool, array() ) );
	}

	/**
	 * Test the local heuristic penalises a logo box that a headline or product edge crosses.
	 */
	public function test_score_corner_placement_penalises_logo_box_conflict() {
		$busy_image_id = $this->create_busy_corner_image( 'busy-score-image.png', 800, 600 );
		$editor        = wp_get_image_editor( get_attached_file( $busy_image_id ) );
		$logo          = wp_get_image_editor( get_attached_file( $this->test_logo_id ) );

		if ( is_wp_error( $editor ) || is_wp_error( $logo ) ) {
			wp_delete_attachment( $busy_image_id, true );
			$this->markTestSkipped( 'Image editor unavailable.' );
		}

		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'score_corner_placement' );
		$method->setAccessible( true );

		$insets = array(
			'top'    => 60,
			'right'  => 60,
			'bottom' => 60,
			'left'   => 60,
		);
		$result = $method->invoke(
			$tool,
			$editor,
			$logo,
			array(
				'width'  => 80,
				'height' => 40,
			),
			$insets
		);

		$this->assertArrayHasKey( 'scores', $result );
		$this->assertArrayHasKey( 'contrast', $result );
		$this->assertArrayHasKey( 'conflict', $result );
		$this->assertGreaterThan( 0.1, $result['conflict']['top-left'] );
		$this->assertLessThan( 0.05, $result['conflict']['top-right'] );
		$this->assertGreaterThan( $result['scores']['top-right'], $result['scores']['top-left'] );

		wp_delete_attachment( $busy_image_id, true );
	}

	/**
	 * Test the candidate-grid search leaves busy corners for a calmer edge anchor.
	 */
	public function test_score_logo_candidates_picks_non_corner_anchor_when_corners_are_busy() {
		$image_id = $this->create_busy_corners_image( 'busy-corners-image.png', 800, 600 );
		$editor   = wp_get_image_editor( get_attached_file( $image_id ) );
		$logo     = wp_get_image_editor( get_attached_file( $this->test_logo_id ) );

		if ( is_wp_error( $editor ) || is_wp_error( $logo ) ) {
			wp_delete_attachment( $image_id, true );
			$this->markTestSkipped( 'Image editor unavailable.' );
		}

		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$score      = $reflection->getMethod( 'score_logo_candidates' );
		$score->setAccessible( true );
		$choose = $reflection->getMethod( 'choose_best_anchor' );
		$choose->setAccessible( true );

		$insets = array(
			'top'    => 60,
			'right'  => 60,
			'bottom' => 60,
			'left'   => 60,
		);

		$engine = $score->invoke(
			$tool,
			$editor,
			$logo,
			array(
				'width'  => 80,
				'height' => 40,
			),
			$insets
		);
		$this->assertSame( 25, $engine['count'] );
		$this->assertCount( 25, $engine['candidates'] );

		$by_key = array();
		foreach ( $engine['candidates'] as $candidate ) {
			$by_key[ $candidate['key'] ] = $candidate;
		}
		$this->assertGreaterThan( 0.1, $by_key['top-left']['conflict'] );
		$this->assertGreaterThan( 0.1, $by_key['bottom-right']['conflict'] );
		$this->assertLessThan( 0.05, $by_key['top-center']['conflict'] );

		// The busy corners are abandoned for the calm top-centre anchor.
		$chosen = $choose->invoke( $tool, $engine['candidates'] );
		$this->assertNotContains( $chosen['key'], array( 'top-left', 'top-right', 'bottom-left', 'bottom-right' ) );
		$this->assertSame( 'top-center', $chosen['key'] );

		wp_delete_attachment( $image_id, true );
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
	 * Test the busyness-driven size ladder steps the logo down on busy artwork.
	 */
	public function test_size_ladder_steps_down_when_larger_rungs_are_busy() {
		$image_id = $this->create_size_ladder_image( 'ladder-image.png', 800, 600 );
		$tool     = new WP_MCP_AI_Tool_Graphic_Editor_Plus();

		$result = $tool->execute(
			array(
				'operation'            => 'add_logo',
				'attachment_id'        => $image_id,
				'logo_attachment_id'   => $this->test_logo_id,
				'logo_position'        => 'auto',
				'logo_scale'           => 0.2,
				'logo_vision_analysis' => false,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'add_logo', $result['operation'] );
		$this->assertSame( 'bottom-right', $result['logo_position'] );
		$this->assertSame( 120, $result['logo_width'] );
		$this->assertSame( 60, $result['logo_height'] );
		$this->assertEqualsWithDelta( 0.15, $result['logo_scale'], 0.0001 );
		$this->assertSame( 620, $result['coordinates']['x'] );
		$this->assertSame( 480, $result['coordinates']['y'] );
		$this->assertSame( 0.2, $result['placement']['scale_requested'] );
		$this->assertEqualsWithDelta( 0.15, $result['placement']['scale_used'], 0.0001 );
		$this->assertSame( 'gates_met', $result['placement']['scale_reason'] );

		$ladder = $result['placement']['scale_ladder'];
		$this->assertIsArray( $ladder );
		$this->assertCount( 3, $ladder );
		$this->assertSame( 160, $ladder[0]['width'] );
		$this->assertFalse( $ladder[0]['passed'] );
		$this->assertFalse( $ladder[0]['chosen'] );
		$this->assertFalse( $ladder[1]['passed'] );
		$this->assertFalse( $ladder[1]['chosen'] );
		$this->assertSame( 120, $ladder[2]['width'] );
		$this->assertTrue( $ladder[2]['passed'] );
		$this->assertTrue( $ladder[2]['chosen'] );

		wp_delete_attachment( $result['attachment_id'], true );

		// Disabling the ladder keeps the requested size on the same artwork.
		$fixed = $tool->execute(
			array(
				'operation'            => 'add_logo',
				'attachment_id'        => $image_id,
				'logo_attachment_id'   => $this->test_logo_id,
				'logo_position'        => 'auto',
				'logo_scale'           => 0.2,
				'logo_size_ladder'     => false,
				'logo_vision_analysis' => false,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $fixed );
		$this->assertSame( 160, $fixed['logo_width'] );
		$this->assertSame( 0.2, $fixed['logo_scale'] );
		$this->assertNull( $fixed['placement']['scale_ladder'] );
		$this->assertNull( $fixed['placement']['scale_reason'] );

		wp_delete_attachment( $fixed['attachment_id'], true );
		wp_delete_attachment( $image_id, true );
	}

	/**
	 * Test the secondary role starts 25% smaller and returns its role metadata.
	 */
	public function test_secondary_logo_role_uses_smaller_scale() {
		$image_id = $this->create_busy_corner_image( 'secondary-role-image.png', 800, 600 );
		$tool     = new WP_MCP_AI_Tool_Graphic_Editor_Plus();

		$primary = $tool->execute(
			array(
				'operation'            => 'add_logo',
				'attachment_id'        => $image_id,
				'logo_attachment_id'   => $this->test_logo_id,
				'logo_position'        => 'auto',
				'logo_scale'           => 0.2,
				'logo_vision_analysis' => false,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $primary );
		$this->assertSame( 'primary', $primary['logo_role'] );
		$this->assertSame( 160, $primary['logo_width'] );
		$this->assertSame( 'primary', $primary['placement']['role'] );
		$this->assertSame( 1.0, $primary['placement']['scale_role_factor'] );
		$this->assertSame( 0.2, $primary['placement']['scale_requested'] );

		$secondary = $tool->execute(
			array(
				'operation'            => 'add_logo',
				'attachment_id'        => $image_id,
				'logo_attachment_id'   => $this->test_logo_id,
				'logo_position'        => 'auto',
				'logo_scale'           => 0.2,
				'logo_role'            => 'secondary',
				'logo_vision_analysis' => false,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $secondary );
		$this->assertSame( 'secondary', $secondary['logo_role'] );
		$this->assertSame( 'secondary', $secondary['placement']['role'] );
		$this->assertSame( 120, $secondary['logo_width'] );
		$this->assertSame( 60, $secondary['logo_height'] );
		$this->assertEqualsWithDelta( 0.15, $secondary['logo_scale'], 0.0001 );
		$this->assertSame( 0.2, $secondary['placement']['scale_requested'] );
		$this->assertEqualsWithDelta( 0.15, $secondary['placement']['scale_used'], 0.0001 );
		$this->assertSame( 0.75, $secondary['placement']['scale_role_factor'] );
		$this->assertSame( 'gates_met', $secondary['placement']['scale_reason'] );
		$this->assertSame( 'bottom-right', $secondary['logo_position'] );

		wp_delete_attachment( $primary['attachment_id'], true );
		wp_delete_attachment( $secondary['attachment_id'], true );
		wp_delete_attachment( $image_id, true );
	}

	/**
	 * Test logo_allowed_anchors pins auto placement while the size ladder still runs.
	 */
	public function test_allowed_anchors_pin_auto_placement_and_keep_the_ladder() {
		$image_id = $this->create_size_ladder_image( 'allowed-ladder-image.png', 800, 600 );
		$tool     = new WP_MCP_AI_Tool_Graphic_Editor_Plus();

		$result = $tool->execute(
			array(
				'operation'            => 'add_logo',
				'attachment_id'        => $image_id,
				'logo_attachment_id'   => $this->test_logo_id,
				'logo_position'        => 'auto',
				'logo_scale'           => 0.2,
				'logo_allowed_anchors' => array( 'bottom-right' ),
				'logo_vision_analysis' => false,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'add_logo', $result['operation'] );
		$this->assertSame( 'bottom-right', $result['logo_position'] );
		$this->assertSame( 120, $result['logo_width'] );
		$this->assertEqualsWithDelta( 0.15, $result['logo_scale'], 0.0001 );
		$this->assertSame( 'gates_met', $result['placement']['scale_reason'] );
		$this->assertSame( 'allowed', $result['placement']['anchor_policy'] );
		$this->assertSame( array( 'bottom-right' ), $result['placement']['allowed_anchors'] );

		wp_delete_attachment( $result['attachment_id'], true );
		wp_delete_attachment( $image_id, true );
	}

	/**
	 * Test a fractional allowed anchor pins a custom 5x5 grid point.
	 */
	public function test_allowed_anchor_fraction_pins_grid_point() {
		$image_id = $this->create_busy_corner_image( 'allowed-grid-image.png', 800, 600 );
		$tool     = new WP_MCP_AI_Tool_Graphic_Editor_Plus();

		$result = $tool->execute(
			array(
				'operation'            => 'add_logo',
				'attachment_id'        => $image_id,
				'logo_attachment_id'   => $this->test_logo_id,
				'logo_position'        => 'auto',
				'logo_scale'           => 0.2,
				'logo_allowed_anchors' => array( '0.75,0.00' ),
				'logo_vision_analysis' => false,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'custom', $result['logo_position'] );
		$this->assertSame( '0.75,0.00', $result['placement']['anchor_key'] );
		$this->assertSame(
			array(
				'x' => 0.75,
				'y' => 0.0,
			),
			$result['logo_anchor']
		);
		$this->assertSame( 'allowed', $result['placement']['anchor_policy'] );
		$this->assertSame( array( '0.75,0.00' ), $result['placement']['allowed_anchors'] );
		$this->assertSame( 160, $result['logo_width'] );
		// 800x600 with 60 px insets and a 160x80 logo: travel = 520x400.
		$this->assertSame( 60 + 390, $result['coordinates']['x'] );
		$this->assertSame( 60, $result['coordinates']['y'] );

		wp_delete_attachment( $result['attachment_id'], true );
		wp_delete_attachment( $image_id, true );
	}

	/**
	 * Test solid-background detection classifies whole, partial and busy artwork.
	 */
	public function test_detect_logo_background_classifies_artwork_backdrops() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'detect_logo_background' );
		$method->setAccessible( true );

		$whole_id = $this->create_background_fixture_image( 'background-whole.png', 'whole', 800, 600 );
		$editor   = wp_get_image_editor( get_attached_file( $whole_id ) );
		$this->assertNotWPError( $editor );
		$whole = $method->invoke( $tool, $editor );
		$this->assertIsArray( $whole );
		$this->assertSame( 'whole', $whole['kind'] );
		$this->assertSame( array( 255, 255, 255 ), $whole['bg_rgb'] );
		$this->assertLessThanOrEqual( 1.5, $whole['flatness'] );
		$this->assertGreaterThanOrEqual( 0.9, min( $whole['edges'] ) );
		$this->assertContains( 'top-left', $whole['solid_corners'] );
		$this->assertContains( 'bottom-right', $whole['solid_corners'] );
		wp_delete_attachment( $whole_id, true );

		$partial_id = $this->create_background_fixture_image( 'background-partial.png', 'partial', 800, 600 );
		$editor     = wp_get_image_editor( get_attached_file( $partial_id ) );
		$this->assertNotWPError( $editor );
		$partial = $method->invoke( $tool, $editor );
		$this->assertIsArray( $partial );
		$this->assertSame( 'partial', $partial['kind'] );
		$this->assertGreaterThan( 0.7, $partial['coverage'] );
		$this->assertSame( 1.0, $partial['edges']['left'] );
		$this->assertLessThan( 0.1, $partial['edges']['right'] );
		$this->assertContains( 'top-left', $partial['solid_corners'] );
		$this->assertContains( 'bottom-left', $partial['solid_corners'] );
		$this->assertNotContains( 'top-right', $partial['solid_corners'] );
		wp_delete_attachment( $partial_id, true );

		$busy_id = $this->create_background_fixture_image( 'background-busy.png', 'busy', 800, 600 );
		$editor  = wp_get_image_editor( get_attached_file( $busy_id ) );
		$this->assertNotWPError( $editor );
		$busy = $method->invoke( $tool, $editor );
		$this->assertIsArray( $busy );
		$this->assertSame( 'none', $busy['kind'] );
		$this->assertLessThan( 0.35, $busy['coverage'] );
		wp_delete_attachment( $busy_id, true );
	}

	/**
	 * Test co-brand separation rejects same-row pairs unless spaced symmetric corners.
	 */
	public function test_logo_separation_violation_rules() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'logo_separation_violation' );
		$method->setAccessible( true );

		$logo_size = array(
			'width'  => 120,
			'height' => 60,
		);

		$candidate_top_left = array(
			'key'    => 'top-left',
			'coords' => array(
				'x' => 60,
				'y' => 60,
			),
		);

		// Same-row side-by-side with a non-symmetric anchor: rejected.
		$avoid_top_center = array(
			array(
				'x'          => 500,
				'y'          => 60,
				'width'      => 200,
				'height'     => 60,
				'anchor_key' => 'top-center',
			),
		);
		$this->assertTrue( $method->invoke( $tool, $candidate_top_left, $logo_size, $avoid_top_center ) );

		// Symmetric corner pair with a full logo-height gap: allowed.
		$avoid_top_right = array(
			array(
				'x'          => 500,
				'y'          => 60,
				'width'      => 200,
				'height'     => 60,
				'anchor_key' => 'top-right',
			),
		);
		$this->assertFalse( $method->invoke( $tool, $candidate_top_left, $logo_size, $avoid_top_right ) );

		// Symmetric pair without a full logo-height gap: rejected.
		$avoid_top_right_close = array(
			array(
				'x'          => 200,
				'y'          => 60,
				'width'      => 200,
				'height'     => 60,
				'anchor_key' => 'top-right',
			),
		);
		$this->assertTrue( $method->invoke( $tool, $candidate_top_left, $logo_size, $avoid_top_right_close ) );

		// Different row: allowed regardless of anchor keys.
		$avoid_bottom_center = array(
			array(
				'x'          => 300,
				'y'          => 480,
				'width'      => 200,
				'height'     => 60,
				'anchor_key' => 'bottom-center',
			),
		);
		$this->assertFalse( $method->invoke( $tool, $candidate_top_left, $logo_size, $avoid_bottom_center ) );

		// Overlapping the avoid box: always rejected.
		$avoid_overlap = array(
			array(
				'x'          => 100,
				'y'          => 60,
				'width'      => 200,
				'height'     => 60,
				'anchor_key' => 'top-right',
			),
		);
		$this->assertTrue( $method->invoke( $tool, $candidate_top_left, $logo_size, $avoid_overlap ) );
	}

	/**
	 * Test the solid-patch rescue moves a colliding secondary mark onto clean space.
	 */
	public function test_solid_patch_rescue_moves_colliding_logo_onto_clean_backdrop() {
		$image_id = $this->create_background_fixture_image( 'rescue-backdrop.png', 'rescue', 800, 600 );
		$tool     = new WP_MCP_AI_Tool_Graphic_Editor_Plus();

		$result = $tool->execute(
			array(
				'operation'            => 'add_logo',
				'attachment_id'        => $image_id,
				'logo_attachment_id'   => $this->test_logo_id,
				'logo_position'        => 'auto',
				'logo_role'            => 'secondary',
				'logo_scale'           => 0.2,
				'logo_vision_analysis' => false,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'add_logo', $result['operation'] );
		$this->assertTrue( $result['placement']['solid_zone'] );
		$this->assertSame( 'middle-left', $result['logo_position'] );
		$this->assertContains( $result['placement']['background']['kind'], array( 'whole', 'partial' ) );
		// 800x600 with 60 px insets and a 120x60 logo: the clean mid-left box sits on the safe edge, vertically centred.
		$this->assertSame( 60, $result['coordinates']['x'] );
		$this->assertSame( 270, $result['coordinates']['y'] );
		wp_delete_attachment( $result['attachment_id'], true );

		// A primary mark picks the clean box directly without needing the rescue.
		$primary = $tool->execute(
			array(
				'operation'            => 'add_logo',
				'attachment_id'        => $image_id,
				'logo_attachment_id'   => $this->test_logo_id,
				'logo_position'        => 'auto',
				'logo_role'            => 'primary',
				'logo_scale'           => 0.2,
				'logo_vision_analysis' => false,
			),
			array( 'user_id' => $this->user_id )
		);
		$this->assertIsArray( $primary );
		$this->assertFalse( $primary['placement']['solid_zone'] );
		$this->assertSame( 'none', $primary['placement']['separation'] );
		$this->assertContains( $primary['placement']['background']['kind'], array( 'whole', 'partial' ) );
		wp_delete_attachment( $primary['attachment_id'], true );
		wp_delete_attachment( $image_id, true );
	}

	/**
	 * Test logo_avoid_boxes keeps a secondary mark off a row owned by the vendor brand.
	 */
	public function test_avoid_boxes_keep_secondary_logo_off_vendor_row() {
		$image_id = $this->create_background_fixture_image( 'separation-backdrop.png', 'separation', 800, 600 );
		$tool     = new WP_MCP_AI_Tool_Graphic_Editor_Plus();

		// Without avoid boxes the clean bottom-centre lane beside the vendor mark wins.
		$control = $tool->execute(
			array(
				'operation'            => 'add_logo',
				'attachment_id'        => $image_id,
				'logo_attachment_id'   => $this->test_logo_id,
				'logo_position'        => 'auto',
				'logo_role'            => 'secondary',
				'logo_scale'           => 0.2,
				'logo_vision_analysis' => false,
			),
			array( 'user_id' => $this->user_id )
		);
		$this->assertIsArray( $control );
		$this->assertSame( 'bottom-center', $control['logo_position'] );
		$this->assertSame( 'none', $control['placement']['separation'] );
		wp_delete_attachment( $control['attachment_id'], true );

		// With the vendor box at bottom-left, bottom-centre (ad-hoc side-by-side) is
		// rejected and the signature moves to a clean box on another row.
		$separated = $tool->execute(
			array(
				'operation'            => 'add_logo',
				'attachment_id'        => $image_id,
				'logo_attachment_id'   => $this->test_logo_id,
				'logo_position'        => 'auto',
				'logo_role'            => 'secondary',
				'logo_scale'           => 0.2,
				'logo_avoid_boxes'     => array(
					array(
						'x'          => 60,
						'y'          => 480,
						'width'      => 200,
						'height'     => 60,
						'anchor_key' => 'bottom-left',
					),
				),
				'logo_vision_analysis' => false,
			),
			array( 'user_id' => $this->user_id )
		);
		$this->assertIsArray( $separated );
		$this->assertSame( 'enforced', $separated['placement']['separation'] );
		$this->assertSame( 'middle-left', $separated['logo_position'] );
		$this->assertContains( $separated['placement']['background']['kind'], array( 'whole', 'partial' ) );
		wp_delete_attachment( $separated['attachment_id'], true );
		wp_delete_attachment( $image_id, true );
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
	 * Test a custom logo anchor places the logo at the requested safe-area fraction.
	 */
	public function test_custom_anchor_position_places_logo_at_fraction() {
		$tool   = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$result = $tool->execute(
			array(
				'operation'            => 'add_logo',
				'attachment_id'        => $this->test_image_id,
				'logo_attachment_id'   => $this->test_logo_id,
				'logo_position'        => 'custom',
				'logo_anchor'          => array(
					'x' => 0.5,
					'y' => 1,
				),
				'logo_scale'           => 0.1,
				'logo_margin'          => 20,
				'logo_vision_analysis' => false,
			),
			array( 'user_id' => $this->user_id )
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'custom', $result['logo_position'] );
		$this->assertSame( 'explicit', $result['placement']['source'] );
		$this->assertSame(
			array(
				'x' => 0.5,
				'y' => 1.0,
			),
			$result['logo_anchor']
		);

		// 800x600 with 60px insets and an 80x40 logo: travel = 600x440.
		$this->assertSame( 60 + 300, $result['coordinates']['x'] );
		$this->assertSame( 60 + 440, $result['coordinates']['y'] );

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
	 * Test vision recommended_anchor parsing clamps fractions and ignores invalid values.
	 */
	public function test_normalise_logo_analysis_reads_recommended_anchor() {
		$tool       = new WP_MCP_AI_Tool_Graphic_Editor_Plus();
		$reflection = new ReflectionClass( $tool );
		$method     = $reflection->getMethod( 'normalise_logo_analysis' );
		$method->setAccessible( true );

		$analysis = $method->invoke(
			$tool,
			array(
				'recommended_anchor' => array(
					'x' => 0.25,
					'y' => 1.7,
				),
			)
		);
		$this->assertSame( 0.25, $analysis['recommended_anchor']['x'] );
		$this->assertSame( 1.0, $analysis['recommended_anchor']['y'] );

		$analysis = $method->invoke(
			$tool,
			array(
				'recommended_anchor' => 'not-an-anchor',
			)
		);
		$this->assertNull( $analysis['recommended_anchor'] );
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
	 * Helper function to create a test image with noisy checkerboard corners and a clean middle.
	 *
	 * @param string $filename Filename.
	 * @param int    $width    Image width.
	 * @param int    $height   Image height.
	 * @return int Attachment ID.
	 */
	protected function create_busy_corners_image( $filename, $width, $height ) {
		$image = imagecreatetruecolor( $width, $height );
		imagesavealpha( $image, true );
		imagealphablending( $image, false );

		$white = imagecolorallocate( $image, 255, 255, 255 );
		$black = imagecolorallocate( $image, 0, 0, 0 );
		imagefill( $image, 0, 0, $white );

		$cw      = (int) round( $width * 0.22 );
		$ch      = (int) round( $height * 0.22 );
		$origins = array(
			array( 0, 0 ),
			array( $width - $cw, 0 ),
			array( 0, $height - $ch ),
			array( $width - $cw, $height - $ch ),
		);

		foreach ( $origins as $origin ) {
			for ( $y = 0; $y < $ch; $y += 8 ) {
				for ( $x = 0; $x < $cw; $x += 8 ) {
					$color = ( ( intdiv( $x, 8 ) + intdiv( $y, 8 ) ) % 2 ) ? $black : $white;
					imagefilledrectangle( $image, $origin[0] + $x, $origin[1] + $y, $origin[0] + $x + 7, $origin[1] + $y + 7, $color );
				}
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
	 * Create a test image whose only calm spot fits the smallest ladder rung.
	 *
	 * A full-frame checkerboard is busiest for the larger logo boxes; a white
	 * window at the bottom-right safe anchor is sized exactly for the smallest
	 * rung (scale 0.75 of 0.20 on an 800x600 canvas -> 120x60 for the 2:1 logo),
	 * with a black frame where the middle rung's box would sit so it collides.
	 *
	 * @param string $filename Filename.
	 * @param int    $width    Image width.
	 * @param int    $height   Image height.
	 * @return int Attachment ID.
	 */
	protected function create_size_ladder_image( $filename, $width, $height ) {
		$image = imagecreatetruecolor( $width, $height );
		imagesavealpha( $image, true );
		imagealphablending( $image, false );

		$white = imagecolorallocate( $image, 255, 255, 255 );
		$black = imagecolorallocate( $image, 0, 0, 0 );

		for ( $y = 0; $y < $height; $y += 8 ) {
			for ( $x = 0; $x < $width; $x += 8 ) {
				$color = ( ( intdiv( $x, 8 ) + intdiv( $y, 8 ) ) % 2 ) ? $black : $white;
				imagefilledrectangle( $image, $x, $y, min( $width - 1, $x + 7 ), min( $height - 1, $y + 7 ), $color );
			}
		}

		// Calm window exactly the size of the smallest rung at the bottom-right anchor.
		$inset   = (int) round( min( $width, $height ) * 0.10 );
		$small_w = (int) round( $width * 0.2 * 0.75 );
		$small_h = (int) round( $small_w / 2 );
		$win_x   = $width - $inset - $small_w;
		$win_y   = $height - $inset - $small_h;

		// Black frame where the middle rung's box would sit so it collides.
		$mid_w = (int) round( $width * 0.2 * 0.8333 );
		$mid_h = (int) round( $mid_w / 2 );
		$mid_x = $width - $inset - $mid_w;
		$mid_y = $height - $inset - $mid_h;
		imagefilledrectangle( $image, $mid_x, $mid_y, $win_x + $small_w - 1, $win_y - 1, $black );
		imagefilledrectangle( $image, $mid_x, $mid_y, $win_x - 1, $win_y + $small_h - 1, $black );

		imagefilledrectangle( $image, $win_x, $win_y, $width - $inset - 1, $height - $inset - 1, $white );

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
	 * Create a fixture image for solid-background detection and separation tests.
	 *
	 * Modes:
	 * - whole:      white canvas with a centred dark product block.
	 * - partial:    left 75% white, right 25% black photo block.
	 * - busy:       four-colour vertical stripes (no dominant background).
	 * - rescue:     white with a sparse grey dot band across the bottom row.
	 * - separation: white with black blocks over both bottom corners.
	 *
	 * @param string $filename Filename.
	 * @param string $mode     Fixture mode.
	 * @param int    $width    Image width.
	 * @param int    $height   Image height.
	 * @return int Attachment ID.
	 */
	protected function create_background_fixture_image( $filename, $mode, $width = 800, $height = 600 ) {
		$image = imagecreatetruecolor( $width, $height );
		imagesavealpha( $image, true );
		imagealphablending( $image, false );

		$white = imagecolorallocate( $image, 255, 255, 255 );
		$black = imagecolorallocate( $image, 0, 0, 0 );
		$gray  = imagecolorallocate( $image, 128, 128, 128 );
		imagefill( $image, 0, 0, $white );

		if ( 'whole' === $mode ) {
			$bw = (int) round( $width * 0.4 );
			$bh = (int) round( $height * 0.4 );
			imagefilledrectangle(
				$image,
				(int) round( ( $width - $bw ) / 2 ),
				(int) round( ( $height - $bh ) / 2 ),
				(int) round( ( $width + $bw ) / 2 ) - 1,
				(int) round( ( $height + $bh ) / 2 ) - 1,
				$black
			);
		} elseif ( 'partial' === $mode ) {
			imagefilledrectangle( $image, (int) round( $width * 0.75 ), 0, $width - 1, $height - 1, $black );
		} elseif ( 'busy' === $mode ) {
			$palette = array(
				imagecolorallocate( $image, 255, 0, 0 ),
				imagecolorallocate( $image, 0, 255, 0 ),
				imagecolorallocate( $image, 0, 0, 255 ),
				imagecolorallocate( $image, 255, 255, 0 ),
			);
			for ( $x = 0; $x < $width; $x += 4 ) {
				$color = $palette[ intdiv( $x, 4 ) % 4 ];
				imagefilledrectangle( $image, $x, 0, min( $width - 1, $x + 3 ), $height - 1, $color );
			}
		} elseif ( 'rescue' === $mode ) {
			$band_top = (int) round( $height * 0.77 );
			for ( $y = $band_top; $y < $height; $y += 10 ) {
				for ( $x = 0; $x < $width; $x += 10 ) {
					imagefilledrectangle( $image, $x, $y, min( $width - 1, $x + 1 ), min( $height - 1, $y + 1 ), $gray );
				}
			}
		} elseif ( 'separation' === $mode ) {
			imagefilledrectangle( $image, 0, 440, 280, $height - 1, $black );
			imagefilledrectangle( $image, 520, 440, $width - 1, $height - 1, $black );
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
