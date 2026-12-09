<?php
/**
 * Tests for the print resolution budget.
 *
 * The arithmetic decides whether a source can print at a given width, so the
 * cases are pinned: a 5x enlargement fails, 2x is the warning edge, 1x passes.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group tools
 * @group pro
 * @group ecommerce
 */
class Test_POD_Resolution extends WP_UnitTestCase {

	/**
	 * Load the helper.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/ecommerce/class-wp-mcp-ai-pod-resolution.php';
	}

	/**
	 * A 896 px source across a 12 in art box is 74.7 DPI and 4x enlarged.
	 */
	public function test_low_resolution_source_fails() {
		$result = WP_MCP_AI_POD_Resolution::assess( 896, 3600, 300, 150 );

		$this->assertSame( 12.0, $result['art_in'] );
		$this->assertSame( 74.7, $result['effective_dpi'] );
		$this->assertSame( 4.02, $result['upscale'] );
		$this->assertFalse( $result['passes'] );
		$this->assertSame( 'fail', $result['status'] );
		$this->assertSame( 5.97, $result['max_art_in'] );
	}

	/**
	 * 1800 px at 12 in is exactly the 150 DPI floor: it passes with a warning.
	 */
	public function test_two_times_upscale_is_the_warning_edge() {
		$result = WP_MCP_AI_POD_Resolution::assess( 1800, 3600, 300, 150 );

		$this->assertSame( 150.0, $result['effective_dpi'] );
		$this->assertSame( 2.0, $result['upscale'] );
		$this->assertTrue( $result['passes'] );
		$this->assertSame( 'warn', $result['status'] );
	}

	/**
	 * A source authored at the target size passes cleanly.
	 */
	public function test_native_size_source_passes() {
		$result = WP_MCP_AI_POD_Resolution::assess( 3600, 3600, 300, 150 );

		$this->assertSame( 300.0, $result['effective_dpi'] );
		$this->assertSame( 1.0, $result['upscale'] );
		$this->assertSame( 'pass', $result['status'] );
	}

	/**
	 * A zero-size source cannot be assessed and must fail closed.
	 */
	public function test_missing_source_fails_closed() {
		$result = WP_MCP_AI_POD_Resolution::assess( 0, 3600, 300, 150 );

		$this->assertSame( 0.0, $result['effective_dpi'] );
		$this->assertFalse( $result['passes'] );
		$this->assertSame( 'fail', $result['status'] );
	}

	/**
	 * The maximum art width is the source width divided by the floor.
	 */
	public function test_max_art_inches() {
		$this->assertSame( 5.97, WP_MCP_AI_POD_Resolution::max_art_inches( 896, 150 ) );
		$this->assertSame( 0.0, WP_MCP_AI_POD_Resolution::max_art_inches( 0, 150 ) );
	}
}
