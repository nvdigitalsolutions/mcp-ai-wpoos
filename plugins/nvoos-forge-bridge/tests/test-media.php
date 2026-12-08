<?php
// phpcs:ignoreFile
/**
 * Media-inventory tests — shape, filtering, gating, caching and the bounded
 * alt-text write-back.
 *
 * The route exists so a forged frontend can build its media manifest without
 * WP-CLI: dimensions, parent product, orientation and alt text all come back
 * in one bounded, cacheable payload.
 *
 * @package NvoosForgeBridge
 */

use NvoosForgeBridge\Settings;

/**
 * Media inventory suite.
 */
class Test_Forge_Bridge_Media extends WP_UnitTestCase {

	/**
	 * REST server.
	 *
	 * @var WP_REST_Server
	 */
	protected $server;

	/**
	 * Reset options + cache, boot the REST server, drop the user.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		foreach ( Settings::option_keys() as $option ) {
			delete_option( $option );
		}
		delete_transient( 'nvoos_forge_bridge_media_inventory' );

		global $wp_rest_server;
		$wp_rest_server = null;
		$this->server   = rest_get_server();
		wp_set_current_user( 0 );
	}

	/**
	 * Teardown.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tearDown();
	}

	/**
	 * Create an image attachment with stored dimensions.
	 *
	 * @param int    $parent Parent post id.
	 * @param int    $width  Width.
	 * @param int    $height Height.
	 * @param string $alt    Alt text.
	 * @return int
	 */
	private function make_image( int $parent = 0, int $width = 1920, int $height = 1280, string $alt = '' ): int {
		$id = (int) self::factory()->attachment->create_object(
			'image-' . wp_generate_uuid4() . '.jpg',
			$parent,
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Editorial shot',
			)
		);
		wp_update_attachment_metadata(
			$id,
			array(
				'width'  => $width,
				'height' => $height,
				'file'   => 'editorial.jpg',
			)
		);
		if ( '' !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		}
		return $id;
	}

	/**
	 * GET /media.
	 *
	 * @param array<string, mixed> $params Query params.
	 * @param string               $token  Optional media token.
	 * @return WP_REST_Response
	 */
	private function get_media( array $params = array(), string $token = '' ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/nvoos-forge/v1/media' );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		if ( '' !== $token ) {
			$request->set_header( 'X-Forge-Media-Token', $token );
		}
		return $this->server->dispatch( $request );
	}

	/**
	 * The inventory is on by default and carries the fields the manifest needs.
	 *
	 * @return void
	 */
	public function test_inventory_is_on_by_default_and_reports_dimensions() {
		$id = $this->make_image( 0, 1920, 1280, 'Model at the beach' );

		$response = $this->get_media();
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertTrue( $data['enabled'] );
		$this->assertSame( 1, $data['total'] );
		$this->assertFalse( $data['truncated'] );

		$item = $data['items'][0];
		$this->assertSame( $id, $item['id'] );
		$this->assertSame( 1920, $item['width'] );
		$this->assertSame( 1280, $item['height'] );
		$this->assertSame( 'landscape', $item['orientation'] );
		$this->assertSame( 'image/jpeg', $item['mime'] );
		$this->assertSame( 'Model at the beach', $item['alt'] );
		$this->assertSame( 0, $item['parent'] );
	}

	/**
	 * The parent product/page is resolved, so curation can key off it.
	 *
	 * @return void
	 */
	public function test_inventory_resolves_the_parent_post() {
		$parent = (int) self::factory()->post->create(
			array(
				'post_title' => 'Jamaican Classic Tee',
				'post_type'  => 'page',
			)
		);
		$this->make_image( $parent );

		$data = $this->get_media()->get_data();
		$item = $data['items'][0];

		$this->assertSame( $parent, $item['parent'] );
		$this->assertSame( 'Jamaican Classic Tee', $item['parentTitle'] );
		$this->assertSame( 'page', $item['parentType'] );
	}

	/**
	 * `attached=none` is the editorial-shot query.
	 *
	 * @return void
	 */
	public function test_attached_filter_selects_unattached_shots() {
		$parent = (int) self::factory()->post->create( array( 'post_title' => 'Parent' ) );
		$used   = $this->make_image( $parent );
		$free   = $this->make_image( 0 );

		$data = $this->get_media( array( 'attached' => 'none' ) )->get_data();
		$this->assertSame( 1, $data['total'] );
		$this->assertSame( $free, $data['items'][0]['id'] );

		$data = $this->get_media( array( 'attached' => 'only' ) )->get_data();
		$this->assertSame( 1, $data['total'] );
		$this->assertSame( $used, $data['items'][0]['id'] );
	}

	/**
	 * `min_width` filters out the small size-guide art.
	 *
	 * @return void
	 */
	public function test_min_width_filter() {
		$this->make_image( 0, 344, 344 );
		$this->make_image( 0, 1920, 1280 );

		$data = $this->get_media( array( 'min_width' => 1200 ) )->get_data();
		$this->assertSame( 1, $data['total'] );
		$this->assertSame( 1920, $data['items'][0]['width'] );
	}

	/**
	 * Pagination is bounded and stable.
	 *
	 * @return void
	 */
	public function test_pagination_reports_the_filtered_total() {
		for ( $i = 0; $i < 3; $i++ ) {
			$this->make_image();
		}

		$data = $this->get_media(
			array(
				'per_page' => 2,
				'page'     => 2,
			)
		)->get_data();

		$this->assertSame( 3, $data['total'] );
		$this->assertSame( 1, $data['count'] );
		$this->assertSame( 2, $data['page'] );
	}

	/**
	 * Disabling the route is a clear 403, not an empty list.
	 *
	 * @return void
	 */
	public function test_disabled_route_refuses() {
		update_option( Settings::OPTION_MEDIA_ENABLED, '0' );

		$response = $this->get_media();
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'nvoos_forge_bridge_media_disabled', $response->get_data()['code'] );
	}

	/**
	 * A configured token must match exactly.
	 *
	 * @return void
	 */
	public function test_token_gate() {
		update_option( Settings::OPTION_MEDIA_TOKEN, 'shared-secret' );

		$this->assertSame( 401, $this->get_media()->get_status() );
		$this->assertSame( 401, $this->get_media( array(), 'wrong' )->get_status() );
		$this->assertSame( 200, $this->get_media( array(), 'shared-secret' )->get_status() );
	}

	/**
	 * Alt write-back requires upload_files.
	 *
	 * @return void
	 */
	public function test_alt_write_requires_capability() {
		$id      = $this->make_image();
		$request = new WP_REST_Request( 'POST', '/nvoos-forge/v1/media/alt' );
		$request->set_body_params(
			array(
				'items' => array(
					array(
						'id'  => $id,
						'alt' => 'Model in a vintage record store',
					),
				),
			)
		);

		$response = $this->server->dispatch( $request );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( '', (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
	}

	/**
	 * An editor can fill alt text, and the cached inventory reflects it.
	 *
	 * @return void
	 */
	public function test_alt_write_updates_meta_and_flushes_the_inventory() {
		$id = $this->make_image();
		$this->assertSame( 1, $this->get_media()->get_data()['total'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'POST', '/nvoos-forge/v1/media/alt' );
		$request->set_body_params(
			array(
				'items' => array(
					array(
						'id'  => $id,
						'alt' => 'Model in a vintage record store',
					),
					array(
						'id'  => 999999,
						'alt' => 'Missing attachment',
					),
				),
			)
		);

		$response = $this->server->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 1, $response->get_data()['updated'] );
		$this->assertSame( 1, $response->get_data()['skipped'] );
		$this->assertSame(
			'Model in a vintage record store',
			(string) get_post_meta( $id, '_wp_attachment_image_alt', true )
		);

		wp_set_current_user( 0 );
		$item = $this->get_media()->get_data()['items'][0];
		$this->assertSame( 'Model in a vintage record store', $item['alt'] );
	}

	/**
	 * A new attachment invalidates the cached inventory.
	 *
	 * @return void
	 */
	public function test_new_attachment_flushes_the_inventory() {
		$this->make_image();
		$this->assertSame( 1, $this->get_media()->get_data()['total'] );

		$this->make_image();
		$this->assertSame( 2, $this->get_media()->get_data()['total'] );
	}

	/**
	 * The write route rejects an empty payload instead of silently no-oping.
	 *
	 * @return void
	 */
	public function test_alt_write_rejects_an_empty_payload() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'POST', '/nvoos-forge/v1/media/alt' );
		$request->set_body_params( array( 'items' => array() ) );

		$response = $this->server->dispatch( $request );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'nvoos_forge_bridge_media_alt_invalid', $response->get_data()['code'] );
	}
}
