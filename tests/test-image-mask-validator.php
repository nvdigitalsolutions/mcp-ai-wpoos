<?php
/**
 * Tests for the hard-mask validator.
 *
 * @package WP_MCP_AI
 */

/**
 * Covers the mask constraints enforced before a Nano Banana call.
 */
class Test_Image_Mask_Validator extends WP_UnitTestCase {

	/**
	 * Load the validator and skip without GD.
	 */
	public function set_up() {
		parent::set_up();

		require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-image-mask-validator.php';

		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'The GD extension is required for mask tests.' );
		}
	}

	/**
	 * Build PNG bytes.
	 *
	 * @param int        $width      Width.
	 * @param int        $height     Height.
	 * @param bool       $opaque     Whether the image is opaque.
	 * @param array|null $white_rect Optional white rectangle.
	 * @return string
	 */
	private function png( $width, $height, $opaque = true, $white_rect = null ) {
		$image = imagecreatetruecolor( $width, $height );

		if ( $opaque ) {
			$fill = imagecolorallocate( $image, 120, 80, 40 );
		} else {
			imagealphablending( $image, false );
			imagesavealpha( $image, true );
			$fill = imagecolorallocatealpha( $image, 0, 0, 0, 127 );
		}

		imagefill( $image, 0, 0, $fill );

		if ( is_array( $white_rect ) ) {
			$white = imagecolorallocate( $image, 255, 255, 255 );
			imagefilledrectangle( $image, $white_rect[0], $white_rect[1], $white_rect[2], $white_rect[3], $white );
		}

		ob_start();
		imagepng( $image );
		$bytes = ob_get_clean();
		imagedestroy( $image );

		return $bytes;
	}

	/**
	 * Store bytes as an attachment.
	 *
	 * @param string $bytes Bytes.
	 * @param string $name  File name.
	 * @param string $mime  MIME type.
	 * @return int
	 */
	private function attachment( $bytes, $name, $mime = 'image/png' ) {
		$upload = wp_upload_bits( $name, null, $bytes );

		return wp_insert_attachment(
			array(
				'post_mime_type' => $mime,
				'post_title'     => $name,
				'post_status'    => 'inherit',
			),
			$upload['file']
		);
	}

	/**
	 * A matching mask with a white region passes.
	 */
	public function test_valid_mask_passes() {
		$base = $this->png( 640, 480 );
		$mask = $this->png( 640, 480, true, array( 10, 10, 200, 200 ) );
		$id   = $this->attachment( $mask, 'mask-valid.png' );

		$result = WP_MCP_AI_Image_Mask_Validator::validate_attachment( $id, $base );

		$this->assertIsArray( $result );
		$this->assertSame( 640, $result['width'] );
		$this->assertSame( 480, $result['height'] );
		$this->assertSame( 'image/png', $result['mime_type'] );
		$this->assertNotEmpty( $result['hash'] );
	}

	/**
	 * A dimension mismatch is rejected.
	 */
	public function test_dimension_mismatch_is_rejected() {
		$base = $this->png( 640, 480 );
		$mask = $this->png( 320, 240, true, array( 10, 10, 100, 100 ) );
		$id   = $this->attachment( $mask, 'mask-mismatch.png' );

		$result = WP_MCP_AI_Image_Mask_Validator::validate_attachment( $id, $base );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_mask_dimension_mismatch', $result->get_error_code() );
	}

	/**
	 * A transparent base is rejected.
	 */
	public function test_transparent_base_is_rejected() {
		$base = $this->png( 640, 480, false );
		$mask = $this->png( 640, 480, true, array( 10, 10, 100, 100 ) );
		$id   = $this->attachment( $mask, 'mask-for-transparent-base.png' );

		$result = WP_MCP_AI_Image_Mask_Validator::validate_attachment( $id, $base );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_base_transparent', $result->get_error_code() );
	}

	/**
	 * A mask with no white pixels is rejected.
	 */
	public function test_mask_without_white_pixels_is_rejected() {
		$base = $this->png( 640, 480 );
		$mask = $this->png( 640, 480 );
		$id   = $this->attachment( $mask, 'mask-empty.png' );

		$result = WP_MCP_AI_Image_Mask_Validator::validate_attachment( $id, $base );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_invalid_mask', $result->get_error_code() );
	}

	/**
	 * A JPEG mask is rejected.
	 */
	public function test_jpeg_mask_is_rejected() {
		$base  = $this->png( 640, 480 );
		$image = imagecreatetruecolor( 640, 480 );
		ob_start();
		imagejpeg( $image );
		$jpeg = ob_get_clean();
		imagedestroy( $image );
		$id = $this->attachment( $jpeg, 'mask.jpg', 'image/jpeg' );

		$result = WP_MCP_AI_Image_Mask_Validator::validate_attachment( $id, $base );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_invalid_mask', $result->get_error_code() );
	}

	/**
	 * A base below 512 px is rejected.
	 */
	public function test_small_base_is_rejected() {
		$base = $this->png( 256, 256 );
		$mask = $this->png( 256, 256, true, array( 10, 10, 100, 100 ) );
		$id   = $this->attachment( $mask, 'mask-small.png' );

		$result = WP_MCP_AI_Image_Mask_Validator::validate_attachment( $id, $base );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_base_too_small', $result->get_error_code() );
	}
}
