<?php
// phpcs:ignoreFile
/**
 * Claim REST surface: auth, edits, moderation, disputes and invariants.
 *
 * @package NvoosForgeBridge\Tests
 */

use NvoosForgeBridge\Claims\Capabilities;
use NvoosForgeBridge\Claims\Keys;
use NvoosForgeBridge\Claims\Repository;
use NvoosForgeBridge\Claims\Schema;
use NvoosForgeBridge\Claims\Session;
use NvoosForgeBridge\Claims\Tokens;
use NvoosForgeBridge\Claims\Write_Guard;

final class Test_Claims_Rest extends WP_UnitTestCase {

	private $owner;
	private $manager;
	private $stranger;
	private $admin;
	private $post_id;
	private $key;

	public function set_up(): void {
		parent::set_up();

		Schema::install();

		// Routes must be declared on rest_api_init; a direct register_rest()
		// call raises _doing_it_wrong, which WP_UnitTestCase fails on.
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );

		$this->owner    = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->manager  = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->stranger = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->admin    = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$this->post_id = self::factory()->post->create(
			array(
				'post_type'   => 'mcp_ai_place',
				'post_status' => 'publish',
				'post_title'  => 'Test Dispensary',
			)
		);

		$this->key = Keys::store( $this->post_id );

		// Fixtures are written as a trusted caller: the guard is active for every
		// request in this suite and an anonymous write is meant to fail.
		Write_Guard::trust();
		update_post_meta( $this->post_id, 'listing-address', '1 Old Road' );
		update_post_meta( $this->post_id, 'listing-announcement', 'Closed Sunday' );
		Write_Guard::untrust();
	}

	private function token( int $user_id ): string {
		$mint = Tokens::mint( $user_id );
		$this->assertIsArray( $mint );

		return (string) $mint['token'];
	}

	private function request( string $method, string $route, string $token = '', $body = null ) {
		$request = new WP_REST_Request( $method, '/nvoos-forge/v1' . $route );

		if ( '' !== $token ) {
			$request->set_header( 'authorization', 'Bearer ' . $token );
		}

		if ( null !== $body ) {
			foreach ( $body as $param => $value ) {
				$request->set_param( $param, $value );
			}
		}

		return rest_do_request( $request );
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

	private function add_manager(): void {
		$id = Repository::create(
			array(
				'listing_key' => $this->key,
				'user_id'     => $this->manager,
				'role'        => 'manager',
				'status'      => 'verified',
				'method'      => 'owner_added',
			)
		);

		Repository::set_status( $id, 'verified', $this->owner, 'owner_added' );
	}

	public function test_mine_requires_a_portal_session() {
		$response = $this->request( 'GET', '/claims/mine' );

		$this->assertSame( 401, $response->get_status() );
	}

	public function test_a_build_credential_cannot_mint_a_session() {
		// The build credential is an application password; it resolves to a WP
		// user but not to a portal token, so every claim route refuses it.
		$response = $this->request( 'GET', '/claims/mine', 'not-a-portal-token' );

		$this->assertSame( 401, $response->get_status() );
	}

	public function test_exchange_returns_a_token_and_replay_fails() {
		$code = '';

		add_filter(
			'nvoos_forge_bridge_claims_send_code',
			static function ( $send, $email, $plain ) use ( &$code ) {
				$code = $plain;
				return false;
			},
			10,
			3
		);

		$user = get_userdata( $this->owner );
		Session::request_code( $user->user_email );

		$this->assertSame( 6, strlen( $code ) );

		$first  = Session::exchange( $user->user_email, $code );
		$second = Session::exchange( $user->user_email, $code );

		$this->assertIsArray( $first );
		$this->assertArrayHasKey( 'assertion', $first );
		$this->assertWPError( $second );
	}

	public function test_live_field_applies_immediately() {
		$this->verify_owner();

		$response = $this->request(
			'PATCH',
			'/listings/' . $this->key,
			$this->token( $this->owner ),
			array( 'fields' => array( 'listing-announcement' => 'Open late Friday' ) )
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Open late Friday', get_post_meta( $this->post_id, 'listing-announcement', true ) );
	}

	public function test_unknown_fields_fail_the_whole_patch() {
		$this->verify_owner();

		$response = $this->request(
			'PATCH',
			'/listings/' . $this->key,
			$this->token( $this->owner ),
			array(
				'fields' => array(
					'listing-announcement' => 'Fine',
					'post_content'         => 'Not allowed',
				),
			)
		);

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( 'Closed Sunday', get_post_meta( $this->post_id, 'listing-announcement', true ) );
	}

	public function test_capabilities_are_rederived_after_a_revocation() {
		$this->verify_owner();
		$this->add_manager();

		$token = $this->token( $this->manager );

		$before = $this->request(
			'PATCH',
			'/listings/' . $this->key,
			$token,
			array( 'fields' => array( 'listing-announcement' => 'Manager says hi' ) )
		);

		$this->assertSame( 200, $before->get_status() );

		foreach ( Repository::for_listing( $this->key ) as $row ) {
			if ( (int) $row['user_id'] === $this->manager ) {
				Repository::set_status( (int) $row['id'], 'revoked', $this->owner, 'test' );
			}
		}

		$after = $this->request(
			'PATCH',
			'/listings/' . $this->key,
			$token,
			array( 'fields' => array( 'listing-announcement' => 'Still here?' ) )
		);

		$this->assertSame( 403, $after->get_status() );
	}

	public function test_sensitive_change_queues_then_applies_on_approval() {
		$this->verify_owner();

		$response = $this->request(
			'PATCH',
			'/listings/' . $this->key,
			$this->token( $this->owner ),
			array( 'fields' => array( 'listing-address' => '2 New Road' ) )
		);

		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( array(), $data['applied'] );
		$this->assertSame( 'listing-address', $data['pending'][0]['field'] );
		$this->assertSame( '1 Old Road', get_post_meta( $this->post_id, 'listing-address', true ) );

		$edit = (int) $data['pending'][0]['edit'];

		$approved = $this->request(
			'POST',
			'/listings/' . $this->key . '/edits/' . $edit . '/approve',
			$this->token( $this->admin )
		);

		$this->assertSame( 200, $approved->get_status() );
		$this->assertSame( '2 New Road', get_post_meta( $this->post_id, 'listing-address', true ) );
	}

	public function test_a_dispute_blocks_sensitive_edits_but_not_live_ones() {
		$this->verify_owner();

		$id = Repository::create(
			array(
				'listing_key' => $this->key,
				'user_id'     => $this->stranger,
				'role'        => 'primary',
				'status'      => 'pending',
				'method'      => 'dispute',
				'dispute_of'  => 1,
			)
		);

		Repository::set_status( $id, 'disputed', $this->stranger, 'dispute:test' );

		$blocked = $this->request(
			'PATCH',
			'/listings/' . $this->key,
			$this->token( $this->owner ),
			array( 'fields' => array( 'listing-address' => '3 Contested Road' ) )
		);

		$this->assertSame( 409, $blocked->get_status() );

		$allowed = $this->request(
			'PATCH',
			'/listings/' . $this->key,
			$this->token( $this->owner ),
			array( 'fields' => array( 'listing-announcement' => 'We are still open' ) )
		);

		$this->assertSame( 200, $allowed->get_status() );
	}

	public function test_a_manager_cannot_transfer() {
		$this->verify_owner();
		$this->add_manager();

		$mine = $this->request( 'GET', '/claims/mine', $this->token( $this->manager ) );
		$this->assertSame( 200, $mine->get_status() );

		$claims = $mine->get_data()['claims'];
		$this->assertNotEmpty( $claims );

		$response = $this->request(
			'POST',
			'/claims/' . (int) $claims[0]['id'] . '/transfer',
			$this->token( $this->manager ),
			array( 'email' => get_userdata( $this->stranger )->user_email )
		);

		$this->assertSame( 403, $response->get_status() );
	}

	public function test_the_database_allows_only_one_primary_owner() {
		$this->verify_owner();

		$second = Repository::create(
			array(
				'listing_key' => $this->key,
				'user_id'     => $this->stranger,
				'role'        => 'primary',
				'status'      => 'verified',
				'method'      => 'email',
			)
		);

		Repository::set_status( $second, 'verified', $this->stranger, 'email:test' );
		Repository::write_owner( $this->key, $second, $this->stranger );

		$owner = Repository::owner( $this->key );

		$this->assertIsArray( $owner );
		$this->assertSame( $this->stranger, (int) $owner['user_id'] );

		global $wpdb;
		$table = Schema::table( Schema::TABLE_OWNER );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE listing_key = %s", $this->key ) );

		$this->assertSame( 1, $rows );
	}

	public function test_claims_state_is_public_and_keyed_by_post_id() {
		$this->verify_owner();

		$response = $this->request( 'GET', '/claims/state' );

		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();

		$this->assertSame( 'verified', $data['claims'][ (string) $this->post_id ] ?? null );
		$this->assertStringNotContainsString( get_userdata( $this->owner )->user_email, (string) wp_json_encode( $data ) );
	}

	public function test_claims_state_omits_unpublished_listings() {
		$this->verify_owner();

		// An authorised status change, not an anonymous one: the write guard
		// refuses the latter by design.
		wp_set_current_user( $this->admin );
		wp_update_post(
			array(
				'ID'          => $this->post_id,
				'post_status' => 'draft',
			)
		);
		wp_set_current_user( 0 );

		$response = $this->request( 'GET', '/claims/state' );

		$this->assertArrayNotHasKey( (string) $this->post_id, $response->get_data()['claims'] );
	}
}
