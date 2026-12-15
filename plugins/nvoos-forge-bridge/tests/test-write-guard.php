<?php
// phpcs:ignoreFile
/**
 * The write guard: one object-property check for every surface.
 *
 * @package NvoosForgeBridge\Tests
 */

use NvoosForgeBridge\Claims\Keys;
use NvoosForgeBridge\Claims\Repository;
use NvoosForgeBridge\Claims\Schema;
use NvoosForgeBridge\Claims\Write_Guard;

final class Test_Write_Guard extends WP_UnitTestCase {

	private $owner;
	private $stranger;
	private $post_id;
	private $key;

	public function set_up(): void {
		parent::set_up();

		Schema::install();

		$this->owner    = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->stranger = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		$this->post_id = self::factory()->post->create(
			array(
				'post_type'   => 'mcp_ai_place',
				'post_status' => 'publish',
				'post_title'  => 'Guarded Dispensary',
			)
		);

		$this->key = Keys::store( $this->post_id );

		Write_Guard::trust();
		update_post_meta( $this->post_id, 'listing-address', '1 Guarded Road' );
		Write_Guard::untrust();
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

	public function test_an_anonymous_title_change_is_reverted() {
		wp_set_current_user( 0 );

		wp_update_post(
			array(
				'ID'         => $this->post_id,
				'post_title' => 'Defaced',
			)
		);

		$this->assertSame( 'Guarded Dispensary', get_the_title( $this->post_id ) );
	}

	public function test_an_anonymous_meta_write_is_refused() {
		wp_set_current_user( 0 );

		$result = update_post_meta( $this->post_id, 'listing-address', '2 Wrong Road' );

		$this->assertFalse( $result );
		$this->assertSame( '1 Guarded Road', get_post_meta( $this->post_id, 'listing-address', true ) );
	}

	public function test_an_anonymous_status_change_is_reverted() {
		wp_set_current_user( 0 );

		wp_update_post(
			array(
				'ID'          => $this->post_id,
				'post_status' => 'draft',
			)
		);

		$this->assertSame( 'publish', get_post_status( $this->post_id ) );
	}

	public function test_a_stranger_cannot_write_to_a_claimed_listing() {
		$this->verify_owner();
		wp_set_current_user( $this->stranger );

		$meta = update_post_meta( $this->post_id, 'listing-phone', '555-0000' );

		wp_update_post(
			array(
				'ID'         => $this->post_id,
				'post_title' => 'Stranger Title',
			)
		);

		$this->assertFalse( $meta );
		$this->assertSame( 'Guarded Dispensary', get_the_title( $this->post_id ) );
	}

	public function test_a_verified_owner_can_write() {
		$this->verify_owner();
		wp_set_current_user( $this->owner );

		$meta = update_post_meta( $this->post_id, 'listing-address', '3 Right Road' );

		wp_update_post(
			array(
				'ID'         => $this->post_id,
				'post_title' => 'Owner Title',
			)
		);

		$this->assertTrue( $meta );
		$this->assertSame( '3 Right Road', get_post_meta( $this->post_id, 'listing-address', true ) );
		$this->assertSame( 'Owner Title', get_the_title( $this->post_id ) );
	}

	public function test_the_engine_can_write_with_no_current_user() {
		wp_set_current_user( 0 );

		Write_Guard::trust();
		$result = update_post_meta( $this->post_id, 'listing-address', '4 Engine Road' );
		Write_Guard::untrust();

		$this->assertTrue( $result );
		$this->assertSame( '4 Engine Road', get_post_meta( $this->post_id, 'listing-address', true ) );
	}

	public function test_the_guard_releases_after_a_trusted_block() {
		wp_set_current_user( 0 );

		Write_Guard::trust();
		Write_Guard::untrust();

		$this->assertFalse( Write_Guard::is_trusted() );
		$this->assertFalse( update_post_meta( $this->post_id, 'listing-address', '5 Leaked Road' ) );
	}

	public function test_other_post_types_are_untouched() {
		$post = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		wp_set_current_user( 0 );

		$result = update_post_meta( $post, 'listing-address', 'Not a listing' );

		// A first write returns the new meta id, an update returns true.
		$this->assertNotFalse( $result );
	}

	public function test_the_author_can_edit_their_own_draft() {
		$draft = self::factory()->post->create(
			array(
				'post_type'   => 'mcp_ai_place',
				'post_status' => 'draft',
				'post_author' => $this->owner,
			)
		);

		wp_set_current_user( $this->owner );

		wp_update_post(
			array(
				'ID'         => $draft,
				'post_title' => 'My Draft',
			)
		);

		$this->assertSame( 'My Draft', get_the_title( $draft ) );
	}

	public function test_an_anonymous_delete_is_refused() {
		wp_set_current_user( 0 );

		wp_delete_post( $this->post_id, true );

		$this->assertInstanceOf( WP_Post::class, get_post( $this->post_id ) );
	}
}
