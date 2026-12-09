<?php
/**
 * Canvas recipe mirror tests.
 *
 * @package NV_oOS_Media_Studio
 */
class Test_Media_Studio_Canvas_Recipes extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		require_once dirname( __DIR__ ) . '/includes/canvas/class-nvoos-media-studio-canvas-recipes.php';
	}

	/**
	 * Every TS recipe id has a server mirror.
	 */
	public function test_recipe_count_and_backends() {
		$recipes = NV_oOS_Media_Studio_Canvas_Recipes::all();

		$this->assertCount( 23, $recipes );
		$this->assertSame( 'precise-edit', $recipes['relight']['backend'] );
		$this->assertSame( 'decompose', $recipes['game-kit']['backend'] );
		$this->assertSame( 'cutout', $recipes['sticker']['backend'] );
		$this->assertSame( 'upscale', $recipes['quality-upscale']['backend'] );
	}

	/**
	 * Long-running recipes are queued; cheap edits are not.
	 */
	public function test_long_running_classification() {
		$this->assertTrue( NV_oOS_Media_Studio_Canvas_Recipes::is_long_running( 'decompose' ) );
		$this->assertTrue( NV_oOS_Media_Studio_Canvas_Recipes::is_long_running( 'vectorize' ) );
		$this->assertFalse( NV_oOS_Media_Studio_Canvas_Recipes::is_long_running( 'precise-edit', array( 'image_size' => '1K' ) ) );
		$this->assertTrue( NV_oOS_Media_Studio_Canvas_Recipes::is_long_running( 'precise-edit', array( 'image_size' => '4K' ) ) );
	}

	/**
	 * Prompts keep the keep clause and one-change rule.
	 */
	public function test_prompt_rules() {
		$prompt = NV_oOS_Media_Studio_Canvas_Recipes::build_prompt(
			'relight',
			array(
				'change' => 'Match the warm window light from the left',
				'keep'   => 'geometry and background',
			)
		);

		$this->assertStringContainsString( 'Match the warm window light', $prompt );
		$this->assertStringContainsString( 'Keep geometry and background', $prompt );
		$this->assertStringContainsString( 'Change nothing else.', $prompt );

		$cutout = NV_oOS_Media_Studio_Canvas_Recipes::build_prompt( 'cutout', array( 'subject' => 'the kettle' ) );
		$this->assertStringContainsString( 'transparent background', $cutout );

		$decompose = NV_oOS_Media_Studio_Canvas_Recipes::build_prompt( 'decompose', array( 'layers' => array( 'gate', 'cat' ) ) );
		$this->assertStringContainsString( '3 full-canvas registered layers', $decompose );
	}

	/**
	 * Required fields are enforced before dispatch.
	 */
	public function test_required_parameters() {
		$result = NV_oOS_Media_Studio_Canvas_Recipes::validate_params( 'precise-edit', array() );

		$this->assertWPError( $result );
		$this->assertSame( 'nvoos_canvas_missing_parameter', $result->get_error_code() );

		$this->assertTrue(
			NV_oOS_Media_Studio_Canvas_Recipes::validate_params( 'precise-edit', array( 'change' => 'Make it dusk' ) )
		);
	}

	/**
	 * Cost estimates use the resolution ladder.
	 */
	public function test_estimates() {
		$this->assertSame( 0.0504, NV_oOS_Media_Studio_Canvas_Recipes::estimate( 'decompose', array( 'image_size' => '2K' ) ) );
		$this->assertSame( 0.3402, NV_oOS_Media_Studio_Canvas_Recipes::estimate( 'quality-upscale', array( 'target' => '8K' ) ) );
	}
}
