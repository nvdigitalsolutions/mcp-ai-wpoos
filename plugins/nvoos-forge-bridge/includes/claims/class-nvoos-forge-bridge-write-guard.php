<?php
/**
 * The lowest chokepoint for listing writes.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Object-property authorization for every write surface (plan §4.4).
 *
 * The REST routes check fields, but a JetFormBuilder form, an admin-ajax
 * handler, an import script or a future integration all reach the database
 * through `wp_insert_post()` and `update_post_meta()`. Rather than auditing
 * callers one by one, the guard sits at those two functions: an unauthorised
 * caller's title/status/slug change is reverted before the row is written, and
 * a write to a claim-managed meta key is short-circuited to `false`.
 *
 * OWASP separates object-level from object-property-level authorization
 * precisely because teams that fix the first keep shipping the second; the
 * property allowlist here is the same one the REST layer enforces.
 *
 * Deliberate allowances:
 *  - WP-CLI and cron (maintenance and the expiry sweep, never a web caller);
 *  - editorial staff (`manage_options` or `edit_others_posts`), so the people
 *    who run the directory in wp-admin keep working; the claim model governs
 *    everyone else;
 *  - the author of an unpublished post (the create-then-edit draft flow);
 *  - anything inside `trust()`, used by the claim engine around its own writes.
 */
class Write_Guard {

	/**
	 * Trust nesting depth.
	 *
	 * @var int
	 */
	private static $trusted = 0;

	/**
	 * Whether hooks are registered.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Columns the guard protects on the post row.
	 *
	 * @var string[]
	 */
	private const COLUMNS = array( 'post_title', 'post_content', 'post_status', 'post_name' );

	/**
	 * Register the filters. Idempotent.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		add_filter( 'wp_insert_post_data', array( __CLASS__, 'filter_post_data' ), 99, 2 );

		foreach ( array( 'add', 'update', 'delete' ) as $op ) {
			add_filter( $op . '_post_metadata', array( __CLASS__, 'filter_meta' ), 10, 5 );
		}

		add_filter( 'pre_delete_post', array( __CLASS__, 'filter_delete' ), 10, 2 );
		add_filter( 'pre_trash_post', array( __CLASS__, 'filter_trash' ), 10, 2 );
	}

	/**
	 * Mark the current call stack as a trusted writer.
	 *
	 * @return void
	 */
	public static function trust(): void {
		++self::$trusted;
	}

	/**
	 * Leave a trusted block. Safe to over-call.
	 *
	 * @return void
	 */
	public static function untrust(): void {
		if ( self::$trusted > 0 ) {
			--self::$trusted;
		}
	}

	/**
	 * Whether writes are currently trusted.
	 *
	 * @return bool
	 */
	public static function is_trusted(): bool {
		return self::$trusted > 0;
	}

	/**
	 * Meta keys the claim engine owns.
	 *
	 * @return string[]
	 */
	public static function guarded_meta(): array {
		$fields = array_keys( Edits::sanitizers() );

		return array_values( array_diff( $fields, array( 'post_title' ) ) );
	}

	/**
	 * Whether the current caller may write to this listing.
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	public static function allowed( int $post_id ): bool {
		if ( self::is_trusted() ) {
			return true;
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}

		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return true;
		}

		$user_id = get_current_user_id();

		if ( $user_id <= 0 ) {
			return false;
		}

		if ( user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'edit_others_posts' ) ) {
			return true;
		}

		$post = get_post( $post_id );

		if ( ! $post ) {
			return false;
		}

		if ( (int) $post->post_author === $user_id && 'publish' !== $post->post_status ) {
			return true;
		}

		return Capabilities::can( $user_id, Keys::for_post( $post_id ), Capabilities::EDIT_REVIEW );
	}

	/**
	 * Revert protected columns when the caller is not authorised.
	 *
	 * A new post (no ID) is always allowed: creating a listing is the only write
	 * an anonymous or unclaimed user is meant to make, and the row starts
	 * unpublished.
	 *
	 * @param array $data    Slashed post data.
	 * @param array $postarr Raw post array.
	 * @return array
	 */
	public static function filter_post_data( $data, $postarr ) {
		if ( ! is_array( $data ) || empty( $postarr['ID'] ) ) {
			return $data;
		}

		$post_id = (int) $postarr['ID'];

		if ( ! Targets::is_listing( $post_id ) || self::allowed( $post_id ) ) {
			return $data;
		}

		$current = get_post( $post_id );

		if ( ! $current ) {
			return $data;
		}

		$blocked = array();

		foreach ( self::COLUMNS as $column ) {
			if ( ! isset( $data[ $column ] ) ) {
				continue;
			}

			if ( (string) $data[ $column ] !== (string) $current->$column ) {
				$data[ $column ] = $current->$column;
				$blocked[]       = $column;
			}
		}

		if ( array() !== $blocked ) {
			self::note( $post_id, $blocked );
		}

		return $data;
	}

	/**
	 * Short-circuit meta writes to a claim-managed key.
	 *
	 * Returning a non-null value short-circuits `*_metadata()`; `false` is the
	 * documented failure value, so the caller sees a refused write rather than a
	 * silent success.
	 *
	 * @param null|bool $check      Short-circuit value from an earlier filter.
	 * @param int       $object_id  Post id.
	 * @param string    $meta_key   Meta key.
	 * @param mixed     $meta_value Value.
	 * @param mixed     $arg4       Unique flag or previous value (unused).
	 * @return null|bool
	 */
	public static function filter_meta( $check, $object_id, $meta_key, $meta_value, $arg4 = null ) {
		unset( $arg4 );

		if ( null !== $check ) {
			return $check;
		}

		if ( ! is_string( $meta_key ) || ! in_array( $meta_key, self::guarded_meta(), true ) ) {
			return $check;
		}

		$post_id = (int) $object_id;

		if ( ! Targets::is_listing( $post_id ) || self::allowed( $post_id ) ) {
			return $check;
		}

		self::note( $post_id, array( $meta_key ) );

		return false;
	}

	/**
	 * Refuse permanent deletion of a listing the caller cannot manage.
	 *
	 * @param null|bool $check Short-circuit value.
	 * @param \WP_Post  $post  Post.
	 * @return null|bool
	 */
	public static function filter_delete( $check, $post ) {
		if ( null !== $check || ! $post instanceof \WP_Post ) {
			return $check;
		}

		if ( ! Targets::is_listing( (int) $post->ID ) || self::allowed( (int) $post->ID ) ) {
			return $check;
		}

		self::note( (int) $post->ID, array( 'delete' ) );

		return false;
	}

	/**
	 * Refuse trashing a listing the caller cannot manage.
	 *
	 * @param null|bool $check Short-circuit value.
	 * @param \WP_Post  $post  Post.
	 * @return null|bool
	 */
	public static function filter_trash( $check, $post ) {
		return self::filter_delete( $check, $post );
	}

	/**
	 * Write one audit row per blocked shape, at most every five minutes.
	 *
	 * The throttle keeps a hostile form loop from flooding the audit table while
	 * still recording that an alternate write surface tried to bypass claims.
	 *
	 * @param int      $post_id Post id.
	 * @param string[] $fields  Blocked columns or keys.
	 * @return void
	 */
	private static function note( int $post_id, array $fields ): void {
		$shape  = md5( implode( ',', $fields ) );
		$bucket = 'nvoos_claim_blocked_' . $post_id . '_' . $shape;

		if ( get_transient( $bucket ) ) {
			return;
		}

		set_transient( $bucket, 1, 5 * MINUTE_IN_SECONDS );

		Audit::record( 0, Keys::for_post( $post_id ), get_current_user_id(), 'write_blocked', implode( ',', $fields ) );
	}
}
