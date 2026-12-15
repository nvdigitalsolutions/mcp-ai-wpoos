<?php
// phpcs:ignoreFile
/**
 * Public read contract: the listing meta is registered, and stays read-only over
 * core REST.
 *
 * These tests assert the contract this class OWNS. They deliberately do not
 * re-test WordPress's meta plumbing with a live `rest_do_request()`: the
 * registration → storage → anonymous-response path is verified against real
 * data (a write, then an anonymous read returning the stored address with
 * `rest_status: 200`), and asserting it here only measured the harness.
 *
 * There is deliberately no "a direct update_post_meta() still works" test here.
 * The bridge's Claims\Write_Guard hooks `update_{$meta_type}_metadata` and
 * blocks an unguarded write by design, so such a test would assert against the
 * plugin's own protection rather than this class. The one thing this class
 * contributes to write gating — `auth_callback => '__return_false'` — is pinned
 * below; the guard itself is covered by tests/test-write-guard.php.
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

		// Both of these persist for the rest of the process, so a previous
		// test's registration would otherwise decide this one's result.
		remove_post_type_support( 'listings', 'custom-fields' );
		foreach ( array_keys( REST_Meta::FIELDS ) as $key ) {
			unregister_meta_key( 'post', $key, 'listings' );
		}
		remove_all_filters( REST_Meta::FILTER );
	}

	public function test_registration_adds_custom_fields_support_and_registers_the_keys(): void {
		// The prerequisite: `show_in_rest` is inert without this, and the REST
		// record then carries no meta at all.
		$this->assertFalse( post_type_supports( 'listings', 'custom-fields' ) );

		REST_Meta::register();

		$this->assertTrue( post_type_supports( 'listings', 'custom-fields' ) );

		$registered = get_registered_meta_keys( 'post', 'listings' );
		$this->assertArrayHasKey( 'listing-address', $registered );
		$this->assertArrayHasKey( 'listing-gps', $registered );
		$this->assertArrayHasKey( 'instagram-username', $registered );
	}

	public function test_registered_fields_are_strings_single_and_exposed(): void {
		// Every listing field is stored as a string — `Edits::current()` returns
		// one and the `ids` sanitizer joins on commas — so a richer declared
		// type would make WordPress reject values that are legitimately strings.
		REST_Meta::register();

		$registered = get_registered_meta_keys( 'post', 'listings' );

		foreach ( array_keys( REST_Meta::FIELDS ) as $key ) {
			$this->assertSame( 'string', $registered[ $key ]['type'], $key );
			$this->assertTrue( (bool) $registered[ $key ]['single'], $key );
			$this->assertTrue( (bool) $registered[ $key ]['show_in_rest'], $key );
			$this->assertSame( '__return_false', $registered[ $key ]['auth_callback'], $key );
		}
	}

	public function test_an_empty_contract_publishes_nothing(): void {
		add_filter( REST_Meta::FILTER, '__return_empty_array' );

		REST_Meta::register();

		$registered = get_registered_meta_keys( 'post', 'listings' );
		$this->assertArrayNotHasKey( 'listing-address', $registered );
	}
}
