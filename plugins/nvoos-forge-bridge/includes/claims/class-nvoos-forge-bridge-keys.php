<?php
/**
 * Canonical listing identity.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Derives the key claims reference.
 *
 * A claim must survive a re-slug, a re-import or a CMS move, so it never
 * references a post id. The key is the slug plus a short hash of the original
 * identity: readable in an audit trail, stable across a rename that keeps the
 * record.
 */
class Keys {

	const META_KEY   = '_nvoos_listing_key';
	const META_STATE = 'nvoos_claim_status';

	/**
	 * Build a key for a post without writing it.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function for_post( int $post_id ): string {
		$slug = (string) get_post_field( 'post_name', $post_id );
		$slug = '' !== $slug ? sanitize_key( $slug ) : 'listing';

		return $slug . '-' . substr( hash( 'sha256', $post_id . '|' . $slug ), 0, 8 );
	}

	/**
	 * Read the stored key, creating it on first use.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function get( int $post_id ): string {
		$key = (string) get_post_meta( $post_id, self::META_KEY, true );

		if ( '' !== $key ) {
			return $key;
		}

		return self::store( $post_id );
	}

	/**
	 * Persist a key for a post.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function store( int $post_id ): string {
		$key = self::for_post( $post_id );

		update_post_meta( $post_id, self::META_KEY, $key );

		if ( '' === (string) get_post_meta( $post_id, self::META_STATE, true ) ) {
			update_post_meta( $post_id, self::META_STATE, 'unclaimed' );
		}

		return $key;
	}

	/**
	 * Resolve a key back to its post.
	 *
	 * @param string $listing_key Key.
	 * @return int 0 when unknown.
	 */
	public static function post_id( string $listing_key ): int {
		global $wpdb;

		// A direct meta lookup, because `post_type => any` in WP_Query silently
		// excludes post types with exclude_from_search set — which a directory
		// CPT routinely does — and the key is unique by construction.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$post_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
				self::META_KEY,
				$listing_key
			)
		);

		return null === $post_id ? 0 : (int) $post_id;
	}

	/**
	 * Current state flag mirrored onto the listing.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function state( int $post_id ): string {
		$state = (string) get_post_meta( $post_id, self::META_STATE, true );

		return '' !== $state ? $state : 'unclaimed';
	}

	/**
	 * Mirror a state flag onto the listing.
	 *
	 * @param int    $post_id Post id.
	 * @param string $state   unclaimed|pending|verified|disputed|revoked.
	 * @return void
	 */
	public static function set_state( int $post_id, string $state ): void {
		update_post_meta( $post_id, self::META_STATE, sanitize_key( $state ) );
	}
}
