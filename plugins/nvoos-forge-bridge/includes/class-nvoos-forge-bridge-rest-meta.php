<?php
/**
 * Public read contract: expose claimable-listing meta to the REST API.
 *
 * A forged site builds from the CMS's own REST collections, so the directory
 * fields have to travel as `meta` on every listing record. Registering a key
 * with `show_in_rest` is not enough on its own: WordPress only adds the
 * `meta` property to a post type's REST schema when that type supports
 * `custom-fields`. Without the support the response carries no meta at all,
 * and a directory rebuilds with zero places while every other field still
 * arrives — a silent, total data loss.
 *
 * Writes stay on the claims surface. That path calls `update_post_meta()`
 * directly, so `auth_callback => '__return_false'` here closes only the core
 * REST write route. Reads are unaffected: `WP_REST_Meta_Fields::get_value()`
 * consults `auth_callback` for protected meta only, and these keys carry no
 * leading underscore.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge;

/**
 * Registers the claimable-listing meta keys for REST reads.
 */
final class REST_Meta {

	/**
	 * Filter the public meta contract (`meta key` => `REST type`).
	 *
	 * @var string
	 */
	public const FILTER = 'nvoos_forge_bridge_public_meta';

	/**
	 * Claimable-listing meta, as `key => REST type`.
	 *
	 * Every value is stored as a string: `Edits::current()` returns one, and
	 * the `ids` sanitizer joins a list on commas. The declared type therefore
	 * matches the stored shape. Declaring a richer type (`array`, `integer`)
	 * makes `register_meta()` reject values that are legitimately strings, so
	 * the readers coerce instead.
	 *
	 * These are the same fields the bridge already sanitises and the claims
	 * surface already governs; publishing them adds no new write surface.
	 *
	 * @var array<string, string>
	 */
	public const FIELDS = array(
		'listing-headline'     => 'string',
		'listing-announcement' => 'string',
		'listing-address'      => 'string',
		'listing-gps'          => 'string',
		'listing-phone'        => 'string',
		'listing-email'        => 'string',
		'listing-website'      => 'string',
		'listing-logo'         => 'string',
		'listing-gallery'      => 'string',
		'instagram-username'   => 'string',
		'facebook-username'    => 'string',
		'linkedin-username'    => 'string',
		'twitter-username'     => 'string',
	);

	/**
	 * Register the hooks. Idempotent and late-load immune.
	 *
	 * @return void
	 */
	public static function init(): void {
		// The listing post type belongs to JetEngine and is registered on
		// `init`, so run late enough that post_type_exists() is truthful.
		add_action( 'init', array( __CLASS__, 'register' ), 20 );
		if ( did_action( 'init' ) ) {
			self::register();
		}
	}

	/**
	 * Register the meta keys for every claimable post type.
	 *
	 * @return void
	 */
	public static function register(): void {
		/**
		 * Filter the public meta contract.
		 *
		 * Return an empty array to publish nothing.
		 *
		 * @param array<string, string> $fields Meta key => REST type.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- self::FILTER is the prefixed constant 'nvoos_forge_bridge_public_meta'.
		$fields = (array) apply_filters( self::FILTER, self::FIELDS );
		if ( array() === $fields ) {
			return;
		}

		$post_types = array_values( array_filter( Claims\Targets::post_types(), 'post_type_exists' ) );
		if ( array() === $post_types ) {
			return;
		}

		foreach ( $post_types as $post_type ) {
			// `show_in_rest` is inert without this: WP_REST_Posts_Controller
			// adds the `meta` schema property only for a type that supports
			// custom-fields (developer.wordpress.org/reference/functions/register_meta).
			if ( ! post_type_supports( $post_type, 'custom-fields' ) ) {
				add_post_type_support( $post_type, 'custom-fields' );
			}

			foreach ( $fields as $key => $type ) {
				$key  = (string) $key;
				$type = is_string( $type ) && '' !== $type ? $type : 'string';
				if ( '' === $key ) {
					continue;
				}

				register_post_meta(
					$post_type,
					$key,
					array(
						'type'          => $type,
						'single'        => true,
						'show_in_rest'  => true,
						// The claims surface owns writes; core REST is read-only.
						'auth_callback' => '__return_false',
					)
				);
			}
		}
	}
}
