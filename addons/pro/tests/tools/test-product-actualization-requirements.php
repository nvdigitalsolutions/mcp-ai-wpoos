<?php
/**
 * Regression test for defect 13: a capability requirement is not a hard model gate.
 *
 * `product_actualization` declares the capabilities a model must have, so the
 * registry must not reject the call before the tool can pick a capable provider.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group tools
 * @group pro
 * @group ecommerce
 */
class Test_Product_Actualization_Requirements extends WP_UnitTestCase {

	/**
	 * Load the tool class.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/ecommerce/class-wp-mcp-ai-pro-tool-product-actualization.php';
	}

	/**
	 * The requirements must be a capability list, not the legacy required gate.
	 */
	public function test_requirements_are_capability_flags() {
		$tool = new WP_MCP_AI_Pro_Tool_Product_Actualization();
		$req  = $tool->get_model_requirements();

		$this->assertIsArray( $req );
		$this->assertTrue(
			array_is_list( $req ),
			'A plain list means "any model with these capabilities"; the legacy gate is the associative key "required".'
		);
		$this->assertContains( 'image-generation', $req );
	}
}
