<?php
// phpcs:ignoreFile
/**
 * Public read contract: listing meta reaches REST, and stays read-only there.
 *
 * @package NvoosForgeBridge\Tests
 */

use NvoosForgeBridge\REST_Meta;

final class Test_REST_Meta extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		if ( ! post_type_exists( 'listings' ) ) {
			register_post_type(
				'listings',
				array(
					'public'       => true,
					'show_in_rest' => true,
					'rest_base'    => 'listings',
					'supports'     => array( 'title', 'editor' ),
				)
			);
		}

		// Registered meta is process-global; start from a clean contract.
		foreach ( array_keys( REST_Meta::FIELDS ) as $key ) {
			unregister_meta_key( 'post', $key, 'listings' );
		}
		remove_all_filters( REST_Meta::FILTER );
	}

	public function test_registration_adds_custom_fields_support_and_registers_the_keys(): void {
		// The prerequisite: without it register_meta()'s show_in_rest is inert
		// and the REST record carries no meta at all.
		$this->assertFalse( post_type_supports( 'listings', 'custom-fields' ) );

		REST_Meta::register();

		$this->assertTrue( post_type_supports( 'listings', 'custom-fields' ) );

		$registered = get_registered_meta_keys( 'post', 'listings' );
		$this->assertArrayHasKey( 'listing-address', $registered );
		$this->assertArrayHasKey( 'listing-gps', $registered );
		$this->assertTrue( (bool) $registered['listing-address']['show_in_rest'] );
		$this->assertSame( 'string', $registered['listing-address']['type'] );
		$this->assertTrue( (bool) $registered['listing-address']['single'] );
	}

	public function test_listing_meta_travels_on_the_rest_record(): void {
		REST_Meta::register();

		$post_id = self::factory()->post->create(
			array(
				'post_type'   => 'listings',
				'post_status' => 'publish',
				'post_title'  => 'Farmacy Santa Ana',
			)
		);
		// The exact shapes the staging database stores.
		update_post_meta( $post_id, 'listing-address', '7031 Foothill Blvd, Tujunga, CA 91042, USA' );
		update_post_meta( $post_id, 'listing-gps', '34.2481695,-118.2865999' );
		update_post_meta( $post_id, 'listing-logo', '22571' );

		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/listings/' . $post_id ) );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertArrayHasKey( 'meta', $data );
		$this->assertSame( '7031 Foothill Blvd, Tujunga, CA 91042, USA', $data['meta']['listing-address'] );
		$this->assertSame( '34.2481695,-118.2865999', $data['meta']['listing-gps'] );
		$this->assertSame( '22571', $data['meta']['listing-logo'] );
	}

	public function test_an_empty_contract_publishes_nothing(): void {
		add_filter( REST_Meta::FILTER, '__return_empty_array' );

		REST_Meta::register();

		$registered = get_registered_meta_keys( 'post', 'listings' );
		$this->assertArrayNotHasKey( 'listing-address', $registered );
		$this->assertFalse( post_type_supports( 'listings', 'custom-fields' ) );
	}

	public function test_core_rest_cannot_write_the_meta(): void {
		// Status quo preserved: an unregistered key is ignored by the REST
		// controller, and the claims surface keeps sole ownership of writes.
		REST_Meta::register();

		$post_id = self::factory()->post->create(
			array(
				'post_type'   => 'listings',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $post_id, 'listing-address', 'The real address' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/listings/' . $post_id );
		$request->set_body_params( array( 'meta' => array( 'listing-address' => 'Injected' ) ) );
		rest_do_request( $request );

		$this->assertSame( 'The real address', get_post_meta( $post_id, 'listing-address', true ) );
	}
}
