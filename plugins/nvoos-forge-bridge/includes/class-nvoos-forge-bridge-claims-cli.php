<?php
/**
 * Claim maintenance commands.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge;

use NvoosForgeBridge\Claims\Keys;
use NvoosForgeBridge\Claims\Repository;
use NvoosForgeBridge\Claims\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Backfill, inspect and expire claims.
 */
class Claims_CLI {

	/**
	 * Give every existing listing a canonical key and an unclaimed state.
	 *
	 * No owner is assigned: the accounts that authored the imported listings are
	 * editorial staff, and granting ownership to them would recreate the
	 * "one account owns everything" problem the claim flow exists to solve.
	 *
	 * ## OPTIONS
	 *
	 * [--post-type=<type>]
	 * : Post type to backfill. Default listings.
	 *
	 * [--dry-run]
	 * : Report what would change.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function backfill( $args, $assoc_args ) {
		Schema::maybe_upgrade();

		$post_type = isset( $assoc_args['post-type'] ) ? (string) $assoc_args['post-type'] : 'listings';
		$dry_run   = ! empty( $assoc_args['dry-run'] );

		$posts = get_posts(
			array(
				'post_type'        => $post_type,
				'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
				'numberposts'      => -1,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);

		$created = 0;
		$kept    = 0;

		foreach ( $posts as $post_id ) {
			$existing = (string) get_post_meta( (int) $post_id, Keys::META_KEY, true );

			if ( '' !== $existing ) {
				$kept++;
				continue;
			}

			if ( ! $dry_run ) {
				Keys::store( (int) $post_id );
			}

			$created++;
		}

		\WP_CLI::log(
			sprintf(
				'%s: %d keyed, %d already had one (%d posts scanned).',
				$dry_run ? 'dry run' : 'backfilled',
				$created,
				$kept,
				count( $posts )
			)
		);
	}

	/**
	 * Claim counts.
	 *
	 * @return void
	 */
	public function status() {
		$counts = Repository::status_counts();

		if ( ! $counts ) {
			\WP_CLI::log( 'No claims recorded.' );
			return;
		}

		foreach ( $counts as $status => $n ) {
			\WP_CLI::log( sprintf( '%-10s %d', $status, $n ) );
		}
	}

	/**
	 * Flag verified claims that are past their re-verification date.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function expire( $args, $assoc_args ) {
		$dry_run = ! empty( $assoc_args['dry-run'] );
		$rows    = Repository::expiring( 500 );

		foreach ( $rows as $claim ) {
			$listing_key = (string) $claim['listing_key'];
			$post_id     = Keys::post_id( $listing_key );

			if ( ! $dry_run ) {
				Repository::set_status( (int) $claim['id'], 'pending', null );
				Claims\Audit::record( (int) $claim['id'], $listing_key, null, 'expired' );

				if ( $post_id ) {
					Keys::set_state( $post_id, 'pending' );
				}
			}

			\WP_CLI::log( sprintf( '%s %s', $dry_run ? 'would expire' : 'expired', $listing_key ) );
		}

		\WP_CLI::success( sprintf( '%d claim(s) %s.', count( $rows ), $dry_run ? 'due' : 'expired' ) );
	}
}
