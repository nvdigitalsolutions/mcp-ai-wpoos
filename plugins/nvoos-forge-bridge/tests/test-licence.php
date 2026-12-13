<?php
// phpcs:ignoreFile
/**
 * Licence verification: the SB 378 record, stored as a result.
 *
 * @package NvoosForgeBridge\Tests
 */

use NvoosForgeBridge\Claims\Keys;
use NvoosForgeBridge\Claims\Licence;
use NvoosForgeBridge\Claims\Repository;
use NvoosForgeBridge\Claims\Schema;
use NvoosForgeBridge\Claims\Tokens;
use NvoosForgeBridge\Claims\Write_Guard;

final class Test_Licence extends WP_UnitTestCase {

	private $owner;
	private $admin;
	private $post_id;
	private $key;

	public function set_up(): void {
		parent::set_up();

		Schema::install();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );

		$this->owner = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$this->post_id = self::factory()->post->create(
			array(
				'post_type'   => 'mcp_ai_place',
				'post_status' => 'publish',
				'post_title'  => 'Licensed Dispensary',
			)
		);

		$this->key = Keys::store( $this->post_id );

		Write_Guard::trust();
		update_post_meta( $this->post_id, 'licence_number', 'C10-0000000-LIC' );
		update_post_meta( $this->post_id, 'licence_type', 'Retailer' );
		update_post_meta( $this->post_id, 'licence_state', 'CA' );
		update_post_meta( $this->post_id, 'licence_expires_at', gmdate( 'Y-m-d', time() + ( 90 * DAY_IN_SECONDS ) ) );
		Write_Guard::untrust();
	}

	private function token( int $user_id ): string {
		$mint = Tokens::mint( $user_id );
		$this->assertIsArray( $mint );

		return (string) $mint['token'];
	}

	private function verify_owner(): void {
		$id = Repository::create(
			array(
				'listing_key' => $this->key,
				'user_id'     => $this->owner,
				'role'        => 'primary',
				'status'      => 'verified',
				'method'      => 'email',
			)
		);

		Repository::set_status( $id, 'verified', $this->owner, 'email:test' );
		Repository::write_owner( $this->key, $id, $this->owner );
	}

	public function test_an_owner_licence_change_goes_through_review() {
		$this->verify_owner();

		$request = new WP_REST_Request( 'PATCH', '/nvoos-forge/v1/listings/' . $this->key );
		$request->set_header( 'authorization', 'Bearer ' . $this->token( $this->owner ) );
		$request->set_param( 'fields', array( 'licence_number' => 'c10 0000001 lic' ) );

		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $response->get_data()['applied'] );
		$this->assertSame( 'C10-0000000-LIC', get_post_meta( $this->post_id, 'licence_number', true ) );
	}

	public function test_verification_needs_evidence_and_a_future_expiry() {
		wp_set_current_user( $this->admin );

		$no_evidence = Licence::review(
			$this->post_id,
			array( 'status' => 'verified' ),
			$this->admin
		);

		$this->assertWPError( $no_evidence );

		update_post_meta( $this->post_id, 'licence_expires_at', gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) );

		$expired = Licence::review(
			$this->post_id,
			array( 'status' => 'verified', 'evidence' => 'https://search.cannabis.ca.gov/record/1' ),
			$this->admin
		);

		$this->assertWPError( $expired );
	}

	public function test_a_verification_publishes_the_result() {
		wp_set_current_user( $this->admin );

		$result = Licence::review(
			$this->post_id,
			array(
				'status'   => 'verified',
				'evidence' => 'https://search.cannabis.ca.gov/record/1',
			),
			$this->admin
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'verified', $result['status'] );
		$this->assertSame( 'verified', get_post_meta( $this->post_id, 'licence_status', true ) );
		$this->assertSame( Licence::SOURCE_DEFAULT, get_post_meta( $this->post_id, 'licence_source', true ) );
		$this->assertNotSame( '', (string) get_post_meta( $this->post_id, 'licence_checked_at', true ) );
	}

	public function test_a_rename_makes_the_record_stale() {
		wp_set_current_user( $this->admin );

		Licence::review(
			$this->post_id,
			array( 'status' => 'verified', 'evidence' => 'https://search.cannabis.ca.gov/record/1' ),
			$this->admin
		);

		wp_update_post(
			array(
				'ID'         => $this->post_id,
				'post_title' => 'Renamed Dispensary',
			)
		);

		$this->assertSame( 'stale', Licence::status( $this->post_id )['status'] );
	}

	public function test_the_sweep_expires_a_lapsed_licence() {
		wp_set_current_user( $this->admin );

		Licence::review(
			$this->post_id,
			array( 'status' => 'verified', 'evidence' => 'https://search.cannabis.ca.gov/record/1' ),
			$this->admin
		);

		update_post_meta( $this->post_id, 'licence_expires_at', gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) );

		$this->assertSame( 1, Licence::sweep() );
		$this->assertSame( 'expired', get_post_meta( $this->post_id, Licence::META_STATUS, true ) );
		$this->assertSame( 'expired', get_post_meta( $this->post_id, 'licence_status', true ) );
	}

	public function test_a_non_staff_review_is_refused() {
		$result = Licence::review(
			$this->post_id,
			array( 'status' => 'verified', 'evidence' => 'https://search.cannabis.ca.gov/record/1' ),
			$this->owner
		);

		$this->assertWPError( $result );
	}
}
