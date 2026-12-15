<?php
// phpcs:ignoreFile
/**
 * Claim expiry and dispute resolution.
 *
 * @package NvoosForgeBridge\Tests
 */

use NvoosForgeBridge\Claims\Expiry;
use NvoosForgeBridge\Claims\Keys;
use NvoosForgeBridge\Claims\Repository;
use NvoosForgeBridge\Claims\Schema;
use NvoosForgeBridge\Claims\Tokens;

final class Test_Claims_Lifecycle extends WP_UnitTestCase {

	private $owner;
	private $challenger;
	private $admin;
	private $post_id;
	private $key;

	public function set_up(): void {
		parent::set_up();

		Schema::install();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );

		add_filter( 'pre_wp_mail', '__return_true' );

		$this->owner      = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->challenger = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->admin      = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$this->post_id = self::factory()->post->create(
			array(
				'post_type'   => 'mcp_ai_place',
				'post_status' => 'publish',
				'post_title'  => 'Lifecycle Dispensary',
			)
		);

		$this->key = Keys::store( $this->post_id );
	}

	private function verified_owner(): int {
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
		Keys::set_state( $this->post_id, 'claimed' );

		return $id;
	}

	private function shift_expiry( int $claim_id, string $when ): void {
		global $wpdb;

		$wpdb->update(
			Schema::table( Schema::TABLE_CLAIMS ),
			array( 'expires_at' => $when ),
			array( 'id' => $claim_id )
		);
	}

	private function token( int $user_id ): string {
		$mint = Tokens::mint( $user_id );
		$this->assertIsArray( $mint );

		return (string) $mint['token'];
	}

	public function test_an_expired_claim_releases_the_owner_row_and_state() {
		$id = $this->verified_owner();
		$this->shift_expiry( $id, gmdate( 'Y-m-d H:i:s', time() - 3600 ) );

		$result = Expiry::run();

		$this->assertSame( 1, $result['expired'] );
		$this->assertSame( 'expired', (string) Repository::get( $id )['status'] );
		$this->assertNull( Repository::owner( $this->key ) );
		$this->assertSame( 'unclaimed', Keys::state( $this->post_id ) );
	}

	public function test_the_thirty_day_warning_is_sent_once() {
		$id = $this->verified_owner();
		$this->shift_expiry( $id, gmdate( 'Y-m-d H:i:s', time() + ( 10 * DAY_IN_SECONDS ) ) );

		$first  = Expiry::run();
		$second = Expiry::run();

		$this->assertSame( 1, $first['warned'] );
		$this->assertSame( 0, $second['warned'] );
		$this->assertSame( 'verified', (string) Repository::get( $id )['status'] );
	}

	public function test_a_dispute_cannot_be_won_before_verification() {
		$owner_id = $this->verified_owner();

		$challenge = Repository::create(
			array(
				'listing_key' => $this->key,
				'user_id'     => $this->challenger,
				'role'        => 'primary',
				'status'      => 'pending',
				'method'      => 'dispute',
				'dispute_of'  => $owner_id,
			)
		);

		Repository::set_status( $owner_id, 'disputed', $this->challenger, 'dispute:test' );

		$request = new WP_REST_Request( 'POST', '/nvoos-forge/v1/claims/' . $owner_id . '/resolve' );
		$request->set_header( 'authorization', 'Bearer ' . $this->token( $this->admin ) );
		$request->set_param( 'outcome', 'challenger' );

		$response = rest_do_request( $request );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'disputed', (string) Repository::get( $owner_id )['status'] );
		$this->assertSame( $this->owner, (int) Repository::owner( $this->key )['user_id'] );
		$this->assertSame( 'pending', (string) Repository::get( $challenge )['status'] );
	}

	public function test_upholding_a_dispute_restores_the_sitting_owner() {
		$owner_id = $this->verified_owner();

		$challenge = Repository::create(
			array(
				'listing_key' => $this->key,
				'user_id'     => $this->challenger,
				'role'        => 'primary',
				'status'      => 'pending',
				'method'      => 'dispute',
				'dispute_of'  => $owner_id,
			)
		);

		Repository::set_status( $owner_id, 'disputed', $this->challenger, 'dispute:test' );

		$request = new WP_REST_Request( 'POST', '/nvoos-forge/v1/claims/' . $owner_id . '/resolve' );
		$request->set_header( 'authorization', 'Bearer ' . $this->token( $this->admin ) );
		$request->set_param( 'outcome', 'uphold' );
		$request->set_param( 'reason', 'Same address, same licence.' );

		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'verified', (string) Repository::get( $owner_id )['status'] );
		$this->assertSame( 'rejected', (string) Repository::get( $challenge )['status'] );
		$this->assertSame( $this->owner, (int) Repository::owner( $this->key )['user_id'] );
		$this->assertSame( 'claimed', Keys::state( $this->post_id ) );
	}
}
