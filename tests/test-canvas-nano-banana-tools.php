<?php
/**
 * Schema and registration tests for the Nano Banana 3 canvas tools.
 *
 * @package WP_MCP_AI
 */

/**
 * Covers the tool contracts added by Proposal 193.
 */
class Test_Canvas_Nano_Banana_Tools extends WP_UnitTestCase {

	/**
	 * Tool classes and expected slugs.
	 *
	 * @return array
	 */
	private function tools() {
		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-edit-gemini-image.php';
		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-decompose-image-layers.php';
		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-vectorize-image-layers.php';
		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-upscale-image-nano-banana.php';
		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-segment-image-objects.php';
		require_once WP_MCP_AI_PATH . 'includes/tools/class-wp-mcp-ai-tool-generate-depth-map.php';

		return array(
			'edit_gemini_image'         => new WP_MCP_AI_Tool_Edit_Gemini_Image(),
			'decompose_image_layers'    => new WP_MCP_AI_Tool_Decompose_Image_Layers(),
			'vectorize_image_layers'    => new WP_MCP_AI_Tool_Vectorize_Image_Layers(),
			'upscale_image_nano_banana' => new WP_MCP_AI_Tool_Upscale_Image_Nano_Banana(),
			'segment_image_objects'     => new WP_MCP_AI_Tool_Segment_Image_Objects(),
			'generate_depth_map'        => new WP_MCP_AI_Tool_Generate_Depth_Map(),
		);
	}

	/**
	 * Every tool exposes its slug and schema.
	 */
	public function test_tools_expose_slugs_and_schemas() {
		foreach ( $this->tools() as $slug => $tool ) {
			$this->assertSame( $slug, $tool->get_slug() );
			$this->assertNotSame( '', $tool->get_name() );
			$this->assertNotSame( '', $tool->get_description() );

			$schema = $tool->get_parameters_schema();
			$this->assertSame( 'object', $schema['type'] );
			$this->assertArrayHasKey( 'attachment_id', $schema['properties'] );

			if ( 'edit_gemini_image' === $slug ) {
				$this->assertContains( 'prompt', $schema['required'] );
			} else {
				$this->assertContains( 'attachment_id', $schema['required'] );
			}
		}
	}

	/**
	 * The edit tool accepts the Nano Banana 3 arguments.
	 */
	public function test_edit_tool_accepts_new_arguments() {
		$schema = ( new WP_MCP_AI_Tool_Edit_Gemini_Image() )->get_parameters_schema();

		foreach ( array( 'image_size', 'background', 'thinking_level', 'mask_attachment_id', 'previous_interaction_id' ) as $key ) {
			$this->assertArrayHasKey( $key, $schema['properties'] );
		}

		$this->assertSame( array( '1K', '2K', '4K', '8K' ), $schema['properties']['image_size']['enum'] );
		$this->assertSame( array( 'auto', 'transparent', 'opaque' ), $schema['properties']['background']['enum'] );
		$this->assertSame( array( 'minimal', 'medium', 'high' ), $schema['properties']['thinking_level']['enum'] );
	}

	/**
	 * All five new tools require Nano Banana 3.
	 */
	public function test_tools_require_nano_banana_3() {
		foreach ( array( 'decompose_image_layers', 'vectorize_image_layers', 'upscale_image_nano_banana', 'segment_image_objects', 'generate_depth_map' ) as $slug ) {
			$tool  = $this->tools()[ $slug ];
			$rules = $tool->get_tool_rules();

			$this->assertContains( 'gemini-nano-banana-3', $rules['model_requirements']['models'], $slug );
		}
	}

	/**
	 * Upscale and decomposition expose the expected enums.
	 */
	public function test_enums_match_the_api() {
		$upscale = ( new WP_MCP_AI_Tool_Upscale_Image_Nano_Banana() )->get_parameters_schema();
		$this->assertSame( array( '2K', '4K', '8K' ), $upscale['properties']['target']['enum'] );

		$decompose = ( new WP_MCP_AI_Tool_Decompose_Image_Layers() )->get_parameters_schema();
		$this->assertSame( 2, $decompose['properties']['layers']['minItems'] );
		$this->assertSame( 5, $decompose['properties']['layers']['maxItems'] );

		$segment = ( new WP_MCP_AI_Tool_Segment_Image_Objects() )->get_parameters_schema();
		$this->assertSame( 10, $segment['properties']['objects']['maxItems'] );

		$depth = ( new WP_MCP_AI_Tool_Generate_Depth_Map() )->get_parameters_schema();
		$this->assertSame( array( 'depth', 'normals', 'instances' ), $depth['properties']['kind']['enum'] );
	}
}
