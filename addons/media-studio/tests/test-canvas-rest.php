<?php
/**
 * Canvas REST route tests.
 *
 * @package NV_oOS_Media_Studio
 */
class Test_Media_Studio_Canvas_REST extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once dirname( __DIR__ ) . '/nvoos-media-studio.php';

		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user_id );

		$server = rest_get_server();
		do_action( 'rest_api_init', $server );
	}

	/**
	 * Create a document through REST.
	 *
	 * @return array
	 */
	private function create_document() {
		$request = new WP_REST_Request( 'POST', '/nvoos-media-studio/v1/canvas/documents' );
		$request->set_body_params(
			array(
				'title'  => 'REST canvas',
				'width'  => 800,
				'height' => 600,
			)
		);

		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );

		return $response->get_data();
	}

	/**
	 * The recipe and brand endpoints are readable by editors.
	 */
	public function test_read_endpoints() {
		$recipes = rest_do_request( new WP_REST_Request( 'GET', '/nvoos-media-studio/v1/canvas/recipes' ) );
		$this->assertSame( 200, $recipes->get_status() );
		$this->assertCount( 23, $recipes->get_data()['recipes'] );

		$brand = rest_do_request( new WP_REST_Request( 'GET', '/nvoos-media-studio/v1/canvas/brand' ) );
		$this->assertSame( 200, $brand->get_status() );
		$this->assertArrayHasKey( 'available', $brand->get_data() );
	}

	/**
	 * Create/load/save round-trip and conflict detection.
	 */
	public function test_document_round_trip_and_conflict() {
		$created = $this->create_document();

		$load = rest_do_request(
			new WP_REST_Request( 'GET', '/nvoos-media-studio/v1/canvas/documents/' . $created['id'] )
		);
		$this->assertSame( 200, $load->get_status() );

		$document          = $created['document'];
		$document['title'] = 'REST canvas v2';
		$save              = new WP_REST_Request( 'PATCH', '/nvoos-media-studio/v1/canvas/documents/' . $created['id'] );
		$save->set_body_params(
			array(
				'document'   => $document,
				'updated_at' => $created['updated_at'],
			)
		);
		$saved = rest_do_request( $save );
		$this->assertSame( 200, $saved->get_status() );

		$stale = new WP_REST_Request( 'PATCH', '/nvoos-media-studio/v1/canvas/documents/' . $created['id'] );
		$stale->set_body_params(
			array(
				'document'   => $document,
				'updated_at' => '1999-01-01T00:00:00+00:00',
			)
		);
		$this->assertSame( 409, rest_do_request( $stale )->get_status() );

		wp_delete_post( $created['id'], true );
	}

	/**
	 * Non-PNG masks are rejected.
	 */
	public function test_invalid_mask_rejected() {
		$request = new WP_REST_Request( 'POST', '/nvoos-media-studio/v1/canvas/masks' );
		$request->set_body_params( array( 'data_url' => 'data:image/jpeg;base64,AAAA' ) );

		$this->assertSame( 400, rest_do_request( $request )->get_status() );
	}

	/**
	 * Provenance is exposed for a document.
	 */
	public function test_provenance_endpoint() {
		$created = $this->create_document();
		$request = new WP_REST_Request( 'GET', '/nvoos-media-studio/v1/canvas/documents/' . $created['id'] . '/provenance' );
		$data    = rest_do_request( $request )->get_data();

		$this->assertArrayHasKey( 'provenance', $data );
		$this->assertArrayHasKey( 'brand_audit', $data );

		wp_delete_post( $created['id'], true );
	}
}
