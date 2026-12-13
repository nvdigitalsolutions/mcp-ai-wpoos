<?php
/**
 * Which post types count as claimable listings.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One answer to "is this a listing", shared by the REST routes and the guard.
 *
 * The staging CPT is `mcp_ai_place`; `listings` and `places` are kept for older
 * and forked installs. The filter is the extension point, not a constant, so a
 * site moving CPTs does not need a code change.
 */
class Targets {

	/**
	 * Claimable post types.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		/**
		 * Filter the post types that count as claimable listings.
		 *
		 * @param string[] $types Post types.
		 */
		$types = (array) apply_filters(
			'nvoos_forge_bridge_claim_post_types',
			array( 'mcp_ai_place', 'listings', 'places' )
		);

		return array_values( array_filter( array_map( 'strval', $types ) ) );
	}

	/**
	 * Whether a post is a listing.
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	public static function is_listing( int $post_id ): bool {
		return $post_id > 0 && in_array( (string) get_post_type( $post_id ), self::post_types(), true );
	}
}
