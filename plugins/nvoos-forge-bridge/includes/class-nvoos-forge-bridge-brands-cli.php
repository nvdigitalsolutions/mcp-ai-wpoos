<?php
/**
 * Brand link maintenance commands.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge;

use NvoosForgeBridge\Claims\Brands;
use NvoosForgeBridge\Claims\Keys;
use NvoosForgeBridge\Claims\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queue, review and decide brand ↔ listing links.
 *
 * Every decision here is a human decision. Nothing in this class can confirm a
 * pair except the explicit `confirm` subcommand.
 */
class Brands_CLI {

	/**
	 * Score every brand against every listing and queue plausible pairs.
	 *
	 * A candidate is a question, not an answer: run `links --status=candidate`
	 * afterwards and decide each row.
	 *
	 * ## OPTIONS
	 *
	 * [--brand=<id>]
	 * : Limit the scan to one brand post id.
	 *
	 * [--max=<number>]
	 * : Candidates kept per brand. Default 25.
	 *
	 * [--dry-run]
	 * : Show what would be queued without writing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp nvoos-brands scan --dry-run
	 *     wp nvoos-brands scan --brand=22878
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function scan( $args, $assoc_args ) {
		Schema::maybe_upgrade();

		$result = Brands::scan(
			array(
				'brand_id'      => isset( $assoc_args['brand'] ) ? (int) $assoc_args['brand'] : 0,
				'max_per_brand' => isset( $assoc_args['max'] ) ? (int) $assoc_args['max'] : 25,
				'dry_run'       => ! empty( $assoc_args['dry-run'] ),
			)
		);

		\WP_CLI::log(
			sprintf(
				/* translators: 1: pairs scored, 2: queued, 3: already decided or queued. */
				__( 'Scored %1$d pairs. Queued %2$d. Skipped %3$d already known.', 'nvoos-forge-bridge' ),
				$result['scanned'],
				$result['queued'],
				$result['skipped']
			)
		);

		if ( ! empty( $assoc_args['dry-run'] ) && $result['candidates'] ) {
			$this->table( $result['candidates'] );
		}

		if ( ! empty( $result['candidates'] ) && empty( $assoc_args['dry-run'] ) ) {
			\WP_CLI::success( __( 'Review the queue with: wp nvoos-brands links --status=candidate', 'nvoos-forge-bridge' ) );
		}
	}

	/**
	 * List links by state.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<status>]
	 * : candidate, confirmed or rejected. Default candidate.
	 *
	 * [--brand=<key>]
	 * : Filter by brand key.
	 *
	 * [--listing=<key>]
	 * : Filter by listing key.
	 *
	 * [--limit=<number>]
	 * : Rows to return. Default 50.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function links( $args, $assoc_args ) {
		$rows = Brands::links(
			array(
				'status'      => isset( $assoc_args['status'] ) ? (string) $assoc_args['status'] : 'candidate',
				'brand_key'   => isset( $assoc_args['brand'] ) ? (string) $assoc_args['brand'] : '',
				'listing_key' => isset( $assoc_args['listing'] ) ? (string) $assoc_args['listing'] : '',
				'limit'       => isset( $assoc_args['limit'] ) ? (int) $assoc_args['limit'] : 50,
			)
		);

		if ( ! $rows ) {
			\WP_CLI::log( __( 'No links in that state.', 'nvoos-forge-bridge' ) );
			return;
		}

		$table = array();

		foreach ( $rows as $row ) {
			$brand_post   = Brands::post_id( (string) $row['brand_key'] );
			$listing_post = Keys::post_id( (string) $row['listing_key'] );

			$table[] = array(
				'score'       => (int) $row['score'],
				'status'      => (string) $row['status'],
				'brand'       => $brand_post ? (string) get_the_title( $brand_post ) : (string) $row['brand_key'],
				'brand_key'   => (string) $row['brand_key'],
				'listing'     => $listing_post ? (string) get_the_title( $listing_post ) : (string) $row['listing_key'],
				'listing_key' => (string) $row['listing_key'],
				'reasons'     => (string) $row['reasons'],
			);
		}

		\WP_CLI\Utils\format_items( 'table', $table, array( 'score', 'status', 'brand', 'brand_key', 'listing', 'listing_key', 'reasons' ) );
	}

	/**
	 * Confirm a pair. This is the only command that grants an affiliation.
	 *
	 * ## OPTIONS
	 *
	 * <brand-key>
	 * : Brand key.
	 *
	 * <listing-key>
	 * : Listing key.
	 *
	 * @param array $args Positional args.
	 * @return void
	 */
	public function confirm( $args ) {
		$this->decide( $args, 'confirmed' );
	}

	/**
	 * Reject a pair. Kept rather than deleted, so a scan does not re-queue it.
	 *
	 * ## OPTIONS
	 *
	 * <brand-key>
	 * : Brand key.
	 *
	 * <listing-key>
	 * : Listing key.
	 *
	 * @param array $args Positional args.
	 * @return void
	 */
	public function reject( $args ) {
		$this->decide( $args, 'rejected' );
	}

	/**
	 * Delete a pair entirely. For a mistaken row, not a dismissal.
	 *
	 * ## OPTIONS
	 *
	 * <brand-key>
	 * : Brand key.
	 *
	 * <listing-key>
	 * : Listing key.
	 *
	 * @param array $args Positional args.
	 * @return void
	 */
	public function unlink( $args ) {
		if ( count( $args ) < 2 ) {
			\WP_CLI::error( __( 'Pass a brand key and a listing key.', 'nvoos-forge-bridge' ) );
		}

		$done = Brands::unlink( (string) $args[0], (string) $args[1] );

		$done
			? \WP_CLI::success( __( 'Link removed.', 'nvoos-forge-bridge' ) )
			: \WP_CLI::warning( __( 'No such link.', 'nvoos-forge-bridge' ) );
	}

	/**
	 * Shared confirm/reject path.
	 *
	 * @param array  $args   Positional args.
	 * @param string $status confirmed|rejected.
	 * @return void
	 */
	private function decide( $args, string $status ) {
		if ( count( $args ) < 2 ) {
			\WP_CLI::error( __( 'Pass a brand key and a listing key.', 'nvoos-forge-bridge' ) );
		}

		$result = Brands::decide( (string) $args[0], (string) $args[1], $status, get_current_user_id() );

		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
		}

		$result
			? \WP_CLI::success( sprintf( /* translators: %s: status. */ __( 'Link %s.', 'nvoos-forge-bridge' ), $status ) )
			: \WP_CLI::warning( __( 'No such link. Scan first, or check the keys.', 'nvoos-forge-bridge' ) );
	}

	/**
	 * Render candidate rows.
	 *
	 * @param array $rows Candidates.
	 * @return void
	 */
	private function table( array $rows ): void {
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'score', 'brand_name', 'listing_name', 'reasons' ) );
	}
}
