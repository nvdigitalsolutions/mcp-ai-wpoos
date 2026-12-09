<?php
/**
 * Tests for print_product_match and print_master_preflight.
 *
 * Both tools are deterministic: the matching is arithmetic over the POD
 * product registry and the preflight is a file inspection. Neither calls a
 * model, so these assertions are stable.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group tools
 * @group pro
 * @group ecommerce
 */
class Test_Print_Product_Fit extends WP_UnitTestCase {

	/**
	 * Admin user id.
	 *
	 * @var int
	 */
	protected $user_id;

	/**
	 * Load the tool classes.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->user_id );

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/ecommerce/class-wp-mcp-ai-pro-tool-print-product-match.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/ecommerce/class-wp-mcp-ai-pro-tool-print-master-preflight.php';
	}

	/**
	 * The shipped registry must load and expose the launch ladder.
	 */
	public function test_registry_lists_families() {
		$tool   = new WP_MCP_AI_Pro_Tool_Print_Product_Match();
		$result = $tool->execute( array( 'action' => 'list_families' ), array() );

		$this->assertNotWPError( $result );
		$this->assertTrue( $result['success'] );
		$this->assertCount( 9, $result['families'] );

		$slugs = wp_list_pluck( $result['families'], 'family' );
		$this->assertContains( 'tee_adult', $slugs );
		$this->assertContains( 'tee_aop', $slugs );
		$this->assertContains( 'cap', $slugs );
	}

	/**
	 * A flat spot illustration at 5:6 must route to the adult tee front_large.
	 */
	public function test_flat_illustration_routes_to_tee_front_large() {
		$tool   = new WP_MCP_AI_Pro_Tool_Print_Product_Match();
		$result = $tool->execute(
			array(
				'graphic' => array(
					'medium'      => 'flat spot illustration with negative space',
					'ink_count'   => 3,
					'min_line_mm' => 2.0,
					'aspect'      => '5:6',
					'needs_alpha' => true,
				),
			),
			array()
		);

		$this->assertNotWPError( $result );
		$this->assertNotEmpty( $result['candidates'] );

		$top = $result['candidates'][0];
		$this->assertSame( 'tee_adult', $top['family'] );
		$this->assertSame( 'front_large', $top['placement'] );
		$this->assertSame( 'dtg', $top['technique'] );
	}

	/**
	 * Photographic artwork must never be routed to embroidery.
	 */
	public function test_photographic_artwork_excludes_embroidery() {
		$tool   = new WP_MCP_AI_Pro_Tool_Print_Product_Match();
		$result = $tool->execute(
			array(
				'graphic' => array(
					'medium'       => 'photographic landscape',
					'photographic' => true,
				),
				'limit'   => 20,
			),
			array()
		);

		$this->assertNotWPError( $result );

		foreach ( $result['candidates'] as $candidate ) {
			$this->assertNotSame( 'embroidery', $candidate['technique'] );
		}
	}

	/**
	 * A repeating pattern must only route to techniques that can carry it.
	 */
	public function test_pattern_routes_only_to_all_over_techniques() {
		$tool   = new WP_MCP_AI_Pro_Tool_Print_Product_Match();
		$result = $tool->execute(
			array(
				'graphic' => array(
					'medium'  => 'repeating all-over pattern',
					'pattern' => true,
				),
				'limit'   => 20,
			),
			array()
		);

		$this->assertNotWPError( $result );
		$this->assertNotEmpty( $result['candidates'] );

		foreach ( $result['candidates'] as $candidate ) {
			$this->assertContains( $candidate['technique'], array( 'cut-sew', 'sublimation', 'direct-to-fabric' ) );
		}
	}

	/**
	 * A pattern must route to the verified all-over tee, not only the mug.
	 */
	public function test_pattern_routes_to_the_aop_tee() {
		$tool   = new WP_MCP_AI_Pro_Tool_Print_Product_Match();
		$result = $tool->execute(
			array(
				'graphic' => array(
					'medium'  => 'repeating all-over pattern',
					'pattern' => true,
				),
				'limit'   => 50,
			),
			array()
		);

		$this->assertNotWPError( $result );

		$families = wp_list_pluck( $result['candidates'], 'family' );
		$this->assertContains( 'tee_aop', $families );

		foreach ( $result['candidates'] as $candidate ) {
			if ( 'tee_aop' === $candidate['family'] ) {
				$this->assertSame( 'direct-to-fabric', $candidate['technique'] );

				return;
			}
		}

		$this->fail( 'tee_aop was not among the pattern candidates.' );
	}

	/**
	 * Text below the embroidery minimum must exclude embroidery placements.
	 */
	public function test_small_text_excludes_embroidery() {
		$tool   = new WP_MCP_AI_Pro_Tool_Print_Product_Match();
		$result = $tool->execute(
			array(
				'graphic' => array(
					'medium'      => 'typographic',
					'text_led'    => true,
					'min_text_mm' => 4.0,
					'ink_count'   => 2,
				),
				'limit'   => 20,
			),
			array()
		);

		$this->assertNotWPError( $result );

		foreach ( $result['candidates'] as $candidate ) {
			$this->assertNotSame( 'embroidery', $candidate['technique'] );
		}
	}

	/**
	 * An unknown family is a typed error, not a silent empty result.
	 */
	public function test_unknown_family_returns_error() {
		$tool   = new WP_MCP_AI_Pro_Tool_Print_Product_Match();
		$result = $tool->execute(
			array(
				'action' => 'get_family',
				'family' => 'does_not_exist',
			),
			array()
		);

		$this->assertWPError( $result );
		$this->assertSame( 'print_product_match_unknown_family', $result->get_error_code() );
	}

	/**
	 * Preflight requires an attachment id.
	 */
	public function test_preflight_requires_attachment() {
		$tool   = new WP_MCP_AI_Pro_Tool_Print_Master_Preflight();
		$result = $tool->execute( array(), array() );

		$this->assertWPError( $result );
		$this->assertSame( 'print_master_preflight_missing_id', $result->get_error_code() );
	}

	/**
	 * A tiny transparent PNG must fail the dimension check for front_large.
	 */
	public function test_preflight_fails_undersized_master() {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'GD is required for the pixel analysis checks.' );
		}

		$image = imagecreatetruecolor( 120, 144 );
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		$transparent = imagecolorallocatealpha( $image, 0, 0, 0, 127 );
		imagefilledrectangle( $image, 0, 0, 120, 144, $transparent );
		$ink = imagecolorallocatealpha( $image, 181, 68, 44, 0 );
		imagefilledrectangle( $image, 30, 30, 90, 110, $ink );

		ob_start();
		imagepng( $image );
		$png = ob_get_clean();
		imagedestroy( $image );

		$upload = wp_upload_bits( 'preflight-test.png', null, $png );
		$this->assertFalse( $upload['error'] );

		$attachment_id = self::factory()->attachment->create_upload_object( $upload['file'] );
		$this->assertGreaterThan( 0, $attachment_id );

		$tool   = new WP_MCP_AI_Pro_Tool_Print_Master_Preflight();
		$result = $tool->execute(
			array(
				'attachment_id' => $attachment_id,
				'family'        => 'tee_adult',
				'placement'     => 'front_large',
			),
			array()
		);

		$this->assertNotWPError( $result );
		$this->assertFalse( $result['passed'] );

		$checks = wp_list_pluck( $result['checks'], 'status', 'id' );
		$this->assertSame( 'fail', $checks['dimensions'] );
		$this->assertSame( 'pass', $checks['alpha'] );
		$this->assertSame( 'pass', $checks['format'] );
		$this->assertSame( 'pass', $checks['colour_count'] );
	}

	/**
	 * A JPEG has no alpha, so front_large must fail the transparency check.
	 */
	public function test_preflight_fails_opaque_jpeg_for_dtg() {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'GD is required for the pixel analysis checks.' );
		}

		$image = imagecreatetruecolor( 450, 540 );
		$fill  = imagecolorallocate( $image, 255, 255, 255 );
		imagefilledrectangle( $image, 0, 0, 450, 540, $fill );

		ob_start();
		imagejpeg( $image );
		$jpeg = ob_get_clean();
		imagedestroy( $image );

		$upload = wp_upload_bits( 'preflight-test.jpg', null, $jpeg );
		$this->assertFalse( $upload['error'] );

		$attachment_id = self::factory()->attachment->create_upload_object( $upload['file'] );
		$this->assertGreaterThan( 0, $attachment_id );

		$tool   = new WP_MCP_AI_Pro_Tool_Print_Master_Preflight();
		$result = $tool->execute(
			array(
				'attachment_id' => $attachment_id,
				'family'        => 'tee_adult',
				'placement'     => 'front_large',
			),
			array()
		);

		$this->assertNotWPError( $result );
		$this->assertFalse( $result['passed'] );

		$checks = wp_list_pluck( $result['checks'], 'status', 'id' );
		$this->assertSame( 'fail', $checks['alpha'] );
	}

	/**
	 * A panel JPEG is not band-counted: compression noise is not an ink.
	 */
	public function test_preflight_skips_band_count_for_panel_jpeg() {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'GD is required for the pixel analysis checks.' );
		}

		$image = imagecreatetruecolor( 2550, 900 );
		$dark  = imagecolorallocate( $image, 25, 25, 25 );
		$warm  = imagecolorallocate( $image, 227, 82, 43 );

		imagefilledrectangle( $image, 0, 0, 2550, 900, $dark );
		imagefilledrectangle( $image, 300, 200, 2250, 700, $warm );

		ob_start();
		imagejpeg( $image, null, 95 );
		$jpeg = ob_get_clean();
		imagedestroy( $image );

		$upload = wp_upload_bits( 'panel-preflight-test.jpg', null, $jpeg );
		$this->assertFalse( $upload['error'] );

		$attachment_id = self::factory()->attachment->create_upload_object( $upload['file'] );
		$this->assertGreaterThan( 0, $attachment_id );

		$tool   = new WP_MCP_AI_Pro_Tool_Print_Master_Preflight();
		$result = $tool->execute(
			array(
				'attachment_id' => $attachment_id,
				'family'        => 'mug',
				'placement'     => 'default',
			),
			array()
		);

		$this->assertNotWPError( $result );

		$checks = wp_list_pluck( $result['checks'], 'status', 'id' );
		$this->assertSame( 'pass', $checks['format'] );
		$this->assertSame( 'skip', $checks['alpha'] );
		$this->assertSame( 'skip', $checks['colour_count'] );
		$this->assertSame( 'pass', $checks['dimensions'] );
	}

	/**
	 * Recorded source resolution is reported, and a soft build is not double-failed.
	 */
	public function test_preflight_reports_recorded_source_resolution() {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'GD is required for the pixel analysis checks.' );
		}

		$image = imagecreatetruecolor( 450, 540 );
		$ink   = imagecolorallocate( $image, 25, 25, 25 );
		imagefilledrectangle( $image, 30, 30, 420, 510, $ink );

		ob_start();
		imagepng( $image );
		$png = ob_get_clean();
		imagedestroy( $image );

		$upload = wp_upload_bits( 'source-dpi-test.png', null, $png );
		$this->assertFalse( $upload['error'] );

		$attachment_id = self::factory()->attachment->create_upload_object( $upload['file'] );
		$this->assertGreaterThan( 0, $attachment_id );

		$args = array(
			'attachment_id' => $attachment_id,
			'family'        => 'tee_adult',
			'placement'     => 'front_large',
		);
		$tool = new WP_MCP_AI_Pro_Tool_Print_Master_Preflight();

		$result = $tool->execute( $args, array() );
		$checks = wp_list_pluck( $result['checks'], 'status', 'id' );
		$this->assertSame( 'skip', $checks['source_resolution'] );

		update_post_meta( $attachment_id, '_wp_mcp_ai_effective_dpi', 75 );
		$result = $tool->execute( $args, array() );
		$checks = wp_list_pluck( $result['checks'], 'status', 'id' );
		$this->assertSame( 'fail', $checks['source_resolution'] );

		update_post_meta( $attachment_id, '_wp_mcp_ai_allow_soft', 1 );
		$result = $tool->execute( $args, array() );
		$checks = wp_list_pluck( $result['checks'], 'status', 'id' );
		$this->assertSame( 'skip', $checks['source_resolution'] );

		delete_post_meta( $attachment_id, '_wp_mcp_ai_allow_soft' );
		update_post_meta( $attachment_id, '_wp_mcp_ai_effective_dpi', 300 );
		$result = $tool->execute( $args, array() );
		$checks = wp_list_pluck( $result['checks'], 'status', 'id' );
		$this->assertSame( 'pass', $checks['source_resolution'] );
		$this->assertSame( 300.0, $result['measurements']['effective_source_dpi'] );
	}
}
