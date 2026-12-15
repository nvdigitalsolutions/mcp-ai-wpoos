<?php
// phpcs:ignoreFile
/**
 * Team invitations and claim appeals.
 *
 * @package NvoosForgeBridge\Tests
 */

use NvoosForgeBridge\Claims\Invites;
use NvoosForgeBridge\Claims\Keys;
use NvoosForgeBridge\Claims\Repository;
use NvoosForgeBridge\Claims\Schema;
use NvoosForgeBridge\Claims\Tokens;

final class Test_Invites extends WP_UnitTestCase {

	private $owner;
	private $invitee;
	private $other;
	private $post_id;
	private $key;
	private $owner_claim;

	public function set_up(): void {
		parent::set_up();

		Schema::install();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );

		$this->owner   = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->invitee = self::factory()->user->create( array( 'user_email' => 'invitee@example.com' ) );
		$this->other   = self::factory()->user->create( array( 'user_email' => 'other@example.com' ) );

		$this->post_id = self::factory()->post->create(
			array(
				'post_type'   => 'mcp_ai_place',
				'post_status' => 'publish',
				'post_title'  => 'Invited Dispensary',
			)
		);

		$this->key = Keys::store( $this->post_id );

		$this->owner_claim = Repository::create(
			array(
				'listing_key' => $this->key,
				'user_id'     => $this->owner,
				'role'        => 'primary',
				'status'      => 'verified',
				'method'      => 'email',
			)
		);

		Repository::set_status( $this->owner_claim, 'verified', $this->owner, 'email:test' );
		Repository::write_owner( $this->key, $this->owner_claim, $this->owner );
	}

	private function invite( string $email = 'invitee@example.com', string $role = 'manager' ): array {
		$result = Invites::create( $this->key, $this->owner_claim, $this->owner, $email, $role );

		$this->assertIsArray( $result );

		return $result;
	}

	private function token_from( string $url ): string {
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		parse_str( $query, $args );

		return (string) ( $args['token'] ?? '' );
	}

	private function shift_expiry( int $id, string $when ): void {
		global $wpdb;

		$wpdb->update( Schema::table( Schema::TABLE_INVITES ), array( 'expires_at' => $when ), array( 'id' => $id ) );
	}

	public function test_an_invite_stores_only_the_hash() {
		global $wpdb;

		$invite = $this->invite();
		$token  = $this->token_from( (string) $invite['acceptUrl'] );

		$this->assertNotSame( '', $token );

		$stored = (string) $wpdb->get_var(
			$wpdb->prepare( 'SELECT token_hash FROM ' . Schema::table( Schema::TABLE_INVITES ) . ' WHERE id = %d', (int) $invite['id'] )
		);

		$this->assertSame( 64, strlen( $stored ) );
		$this->assertNotSame( $token, $stored );
	}

	public function test_accepting_as_a_read_only_member_cannot_edit() {
		$invite = $this->invite( 'invitee@example.com', 'read_only' );
		$token  = $this->token_from( (string) $invite['acceptUrl'] );

		$result = Invites::accept( $token, $this->invitee );

		$this->assertIsArray( $result );
		$this->assertSame( 'read_only', $result['role'] );

		$request = new WP_REST_Request( 'PATCH', '/nvoos-forge/v1/listings/' . $this->key );
		$mint    = Tokens::mint( $this->invitee );
		$request->set_header( 'authorization', 'Bearer ' . $mint['token'] );
		$request->set_param( 'fields', array( 'listing-announcement' => 'Read-only edit' ) );

		$this->assertSame( 403, rest_do_request( $request )->get_status() );
	}

	public function test_accept_requires_the_invited_address() {
		$invite = $this->invite();
		$token  = $this->token_from( (string) $invite['acceptUrl'] );

		$result = Invites::accept( $token, $this->other );

		$this->assertWPError( $result );
		$this->assertSame( 'nvoos_invite_wrong_account', $result->get_error_code() );
	}

	public function test_accepting_twice_is_idempotent() {
		$invite = $this->invite();
		$token  = $this->token_from( (string) $invite['acceptUrl'] );

		$first  = Invites::accept( $token, $this->invitee );
		$second = Invites::accept( $token, $this->invitee );

		$this->assertSame( $first['claim'], $second['claim'] );
	}

	public function test_a_revoked_invite_cannot_be_accepted() {
		$invite = $this->invite();
		$token  = $this->token_from( (string) $invite['acceptUrl'] );

		Invites::revoke( (int) $invite['id'], $this->owner );

		$result = Invites::accept( $token, $this->invitee );

		$this->assertWPError( $result );
		$this->assertSame( 'nvoos_invite_revoked', $result->get_error_code() );
	}

	public function test_an_expired_invite_cannot_be_accepted() {
		$invite = $this->invite();
		$token  = $this->token_from( (string) $invite['acceptUrl'] );

		$this->shift_expiry( (int) $invite['id'], gmdate( 'Y-m-d H:i:s', time() - 60 ) );

		$result = Invites::accept( $token, $this->invitee );

		$this->assertWPError( $result );
		$this->assertSame( 'nvoos_invite_expired', $result->get_error_code() );
	}

	private function appeal( int $claim_id, int $user_id ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/nvoos-forge/v1/claims/' . $claim_id . '/appeal' );
		$mint    = Tokens::mint( $user_id );
		$request->set_header( 'authorization', 'Bearer ' . $mint['token'] );
		$request->set_param( 'reason', 'The registry shows the licence under our trading name.' );

		return rest_do_request( $request );
	}

	public function test_an_appeal_reopens_a_rejected_claim() {
		Repository::set_status( $this->owner_claim, 'rejected', $this->owner, 'test' );

		$response = $this->appeal( $this->owner_claim, $this->owner );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'pending', (string) Repository::get( $this->owner_claim )['status'] );
	}

	public function test_a_second_appeal_is_rate_limited() {
		Repository::set_status( $this->owner_claim, 'rejected', $this->owner, 'test' );

		$this->appeal( $this->owner_claim, $this->owner );
		Repository::set_status( $this->owner_claim, 'rejected', $this->owner, 'test' );

		$this->assertSame( 429, $this->appeal( $this->owner_claim, $this->owner )->get_status() );
	}

	public function test_only_a_rejected_claim_can_be_appealed() {
		$this->assertSame( 409, $this->appeal( $this->owner_claim, $this->owner )->get_status() );
	}
}
