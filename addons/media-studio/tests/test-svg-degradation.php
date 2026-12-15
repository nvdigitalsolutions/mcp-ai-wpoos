<?php
/**
 * SVG degradation tests (Proposal 196 hardening).
 *
 * @package NV_oOS_Media_Studio
 */
class Test_Media_Studio_SVG_Degradation extends WP_UnitTestCase {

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
	 * Without a sanitiser the route degrades to 415, not 500.
	 */
	public function test_svg_route_returns_415_without_a_sanitiser() {
		if ( class_exists( 'WP_MCP_AI_SVG_Sanitizer' ) || class_exists( 'NV_oOS_Media_Studio_SVG_Sanitizer' ) ) {
			$this->markTestSkipped( 'An SVG sanitiser is loaded in this environment.' );
		}

		$upload = wp_upload_bits(
			'canvas-layer-' . wp_generate_password( 6, false ) . '.svg',
			null,
			'<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>'
		);

		$this->assertEmpty( $upload['error'] );

		$attachment_id = (int) wp_insert_attachment(
			array(
				'post_mime_type' => 'image/svg+xml',
				'post_title'     => 'SVG layer',
				'post_status'    => 'inherit',
			),
			$upload['file']
		);

		$response = rest_do_request( new WP_REST_Request( 'GET', '/nvoos-media-studio/v1/canvas/svg/' . $attachment_id ) );

		$this->assertSame( 415, $response->get_status() );
		$this->assertSame( 'nvoos_canvas_svg_unsupported', $response->get_data()['code'] );
	}

	/**
	 * The capability payload advertises SVG and mask-validation state.
	 */
	public function test_capabilities_advertise_svg_and_mask_validation() {
		$caps = NV_oOS_Media_Studio_AI_Service::get_capabilities();

		$this->assertArrayHasKey( 'svg', $caps );
		$this->assertIsBool( $caps['svg'] );

		$this->assertArrayHasKey( 'mask_validation', $caps );
		$this->assertContains( $caps['mask_validation'], array( 'nv-oos', 'local' ) );
	}
}
