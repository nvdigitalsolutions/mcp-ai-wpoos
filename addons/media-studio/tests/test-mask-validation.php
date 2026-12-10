<?php
/**
 * Mask validation tests (Proposal 196 hardening).
 *
 * Covers the regression where an empty or mis-sized mask was accepted when
 * the NV oOS base validator was not loaded.
 *
 * @package NV_oOS_Media_Studio
 */
class Test_Media_Studio_Mask_Validation extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once dirname( __DIR__ ) . '/nvoos-media-studio.php';

		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user_id );

		do_action( 'rest_api_init', rest_get_server() );

		if ( ! function_exists( 'wp_upload_bits' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
	}

	/**
	 * Remove the validator filter between tests.
	 */
	public function tearDown(): void {
		remove_all_filters( 'nvoos_media_studio_mask_validator' );
		parent::tearDown();
	}

	/**
	 * Build a PNG mask fixture.
	 *
	 * @param int  $width  Width.
	 * @param int  $height Height.
	 * @param bool $draw   Whether to draw an opaque region.
	 * @return string Raw PNG bytes.
	 */
	private function mask_png( $width, $height, $draw = true ) {
		if ( ! function_exists( 'imagecreatetruecolor' ) ) {
			$this->markTestSkipped( 'GD is required for mask fixtures.' );
		}

		$image = imagecreatetruecolor( $width, $height );
		imagealphablending( $image, false );
		imagesavealpha( $image, true );

		$transparent = imagecolorallocatealpha( $image, 0, 0, 0, 127 );
		imagefilledrectangle( $image, 0, 0, $width - 1, $height - 1, $transparent );

		if ( $draw ) {
			$opaque = imagecolorallocatealpha( $image, 255, 255, 255, 0 );
			imagefilledrectangle( $image, 0, 0, (int) floor( $width / 2 ), $height - 1, $opaque );
		}

		ob_start();
		imagepng( $image );
		$bytes = ob_get_clean();
		imagedestroy( $image );

		return $bytes;
	}

	/**
	 * Write bytes to a temporary file.
	 *
	 * @param string $bytes Bytes.
	 * @return string Path.
	 */
	private function temp_file( $bytes ) {
		$path = wp_tempnam( 'nvoos-mask-test' );
		file_put_contents( $path, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.

		return $path;
	}

	/**
	 * Create a base image attachment.
	 *
	 * @param int $width  Width.
	 * @param int $height Height.
	 * @return int
	 */
	private function create_base_image( $width, $height ) {
		$bytes  = $this->mask_png( $width, $height, true );
		$upload = wp_upload_bits( 'mask-base-' . wp_generate_password( 8, false ) . '.png', null, $bytes );

		$this->assertEmpty( $upload['error'] );

		return (int) wp_insert_attachment(
			array(
				'post_mime_type' => 'image/png',
				'post_title'     => 'Mask base',
				'post_status'    => 'inherit',
			),
			$upload['file']
		);
	}

	/**
	 * Upload a mask through REST.
	 *
	 * @param string $data_url Data URL.
	 * @param int    $base_id  Base attachment.
	 * @return WP_REST_Response
	 */
	private function upload_mask( $data_url, $base_id = 0 ) {
		$request = new WP_REST_Request( 'POST', '/nvoos-media-studio/v1/canvas/masks' );
		$request->set_body_params(
			array(
				'data_url'           => $data_url,
				'base_attachment_id' => $base_id,
			)
		);

		return rest_do_request( $request );
	}

	/**
	 * An empty mask is rejected — the regression this hardening fixes.
	 */
	public function test_empty_mask_is_rejected() {
		$bytes = $this->mask_png( 40, 40, false );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PNG bytes encoded as a data URL for the upload route.
		$response = $this->upload_mask( 'data:image/png;base64,' . base64_encode( $bytes ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'nvoos_canvas_invalid_mask', $response->get_data()['code'] );
	}

	/**
	 * A valid mask is accepted without a base image (local path).
	 */
	public function test_valid_mask_is_accepted_without_a_base() {
		$bytes = $this->mask_png( 40, 40, true );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PNG bytes encoded as a data URL for the upload route.
		$response = $this->upload_mask( 'data:image/png;base64,' . base64_encode( $bytes ) );

		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();

		$this->assertTrue( $data['validated'] );
		$this->assertContains( $data['validator'], array( 'local', 'structural' ) );
		$this->assertArrayHasKey( 'coverage', $data );
	}

	/**
	 * The local validator enforces base-image dimensions.
	 */
	public function test_local_validator_rejects_dimension_mismatch() {
		$base_id = $this->create_base_image( 40, 30 );
		$bytes   = $this->mask_png( 20, 20, true );
		$path    = $this->temp_file( $bytes );

		$result = NV_oOS_Media_Studio_Mask_Validator::validate( $path, $bytes, $base_id );

		wp_delete_file( $path );

		$this->assertWPError( $result );
		$this->assertSame( 'nvoos_canvas_invalid_mask', $result->get_error_code() );
	}

	/**
	 * The local validator accepts a mask that matches the base.
	 */
	public function test_local_validator_accepts_matching_base() {
		$base_id = $this->create_base_image( 40, 30 );
		$bytes   = $this->mask_png( 40, 30, true );
		$path    = $this->temp_file( $bytes );

		$result = NV_oOS_Media_Studio_Mask_Validator::validate( $path, $bytes, $base_id );

		wp_delete_file( $path );

		$this->assertIsArray( $result );
		$this->assertContains( $result['validator'], array( 'local', 'structural' ) );
	}

	/**
	 * The aspect-ratio guard rejects slivers.
	 */
	public function test_local_validator_rejects_extreme_aspect_ratio() {
		$bytes = $this->mask_png( 400, 10, true );
		$path  = $this->temp_file( $bytes );

		$result = NV_oOS_Media_Studio_Mask_Validator::validate( $path, $bytes, 0 );

		wp_delete_file( $path );

		$this->assertWPError( $result );
		$this->assertSame( 'nvoos_canvas_invalid_mask', $result->get_error_code() );
	}

	/**
	 * A non-PNG payload is rejected even when the path ends in .png.
	 */
	public function test_local_validator_rejects_non_png() {
		if ( ! function_exists( 'imagecreate' ) ) {
			$this->markTestSkipped( 'GD is required for mask fixtures.' );
		}

		$image = imagecreate( 40, 40 );
		ob_start();
		imagegif( $image );
		$bytes = ob_get_clean();
		imagedestroy( $image );

		$path   = $this->temp_file( $bytes );
		$result = NV_oOS_Media_Studio_Mask_Validator::validate( $path, $bytes, 0 );

		wp_delete_file( $path );

		$this->assertWPError( $result );
		$this->assertSame( 'nvoos_canvas_invalid_mask', $result->get_error_code() );
	}

	/**
	 * A filter can reject a mask.
	 */
	public function test_filter_can_reject() {
		add_filter(
			'nvoos_media_studio_mask_validator',
			static function () {
				return new WP_Error( 'blocked', 'Blocked by policy.', array( 'status' => 400 ) );
			}
		);

		$bytes = $this->mask_png( 40, 40, true );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PNG bytes encoded as a data URL for the upload route.
		$response = $this->upload_mask( 'data:image/png;base64,' . base64_encode( $bytes ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'blocked', $response->get_data()['code'] );
	}

	/**
	 * A filter can accept a mask and name itself.
	 */
	public function test_filter_can_accept() {
		add_filter(
			'nvoos_media_studio_mask_validator',
			static function () {
				return array( 'validator' => 'custom' );
			}
		);

		$bytes = $this->mask_png( 40, 40, true );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PNG bytes encoded as a data URL for the upload route.
		$response = $this->upload_mask( 'data:image/png;base64,' . base64_encode( $bytes ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'custom', $response->get_data()['validator'] );
	}
}
