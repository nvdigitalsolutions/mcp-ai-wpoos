<?php
/**
 * Brands and their links to listings.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The brand half of the directory.
 *
 * A brand is a manufacturer or a chain; a listing is a location. One location
 * sells many brands, so the pair is the unit of identity — there is no unique
 * key on either side alone.
 *
 * Two rules this class exists to enforce:
 *
 *  - **A scan never grants anything.** Candidates land in a review queue. Only
 *    decide() can confirm a pair, and only a human calls it.
 *  - **A brand key is not a listing key.** Brands get their own meta key so the
 *    listing key namespace stays exactly what claims and the forge already read.
 *
 * For this corpus the lexical signal is weak on purpose: most brand↔location
 * relationships are commercial ("this shop stocks that brand"), not lexical, and
 * no name matcher can infer them. The queue catches the franchise cases; the
 * owner-declared brand list is the primary source and arrives with the portal.
 */
class Brands {

	const KEY_META = '_nvoos_brand_key';

	const BRAND_POST_TYPE = 'brands';

	/**
	 * Brand post types. Filterable for a site that moves (or forks) the CPT.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		/**
		 * Filter the post types that count as brands.
		 *
		 * @param string[] $types Post types.
		 */
		$types = (array) apply_filters( 'nvoos_forge_bridge_brand_post_types', array( self::BRAND_POST_TYPE ) );

		return array_values( array_filter( array_map( 'strval', $types ) ) );
	}

	/**
	 * Build a stable key without writing it.
	 *
	 * Mirrors Keys::for_post() so a brand survives a re-slug the same way a
	 * listing does, while hashing a different prefix so the two namespaces can
	 * never collide.
	 *
	 * @param int $post_id Brand post id.
	 * @return string
	 */
	public static function for_post( int $post_id ): string {
		$slug = (string) get_post_field( 'post_name', $post_id );
		$slug = '' !== $slug ? sanitize_key( $slug ) : 'brand';

		return $slug . '-' . substr( hash( 'sha256', 'brand|' . $post_id . '|' . $slug ), 0, 8 );
	}

	/**
	 * Read the stored key, creating it on first use.
	 *
	 * @param int $post_id Brand post id.
	 * @return string
	 */
	public static function key( int $post_id ): string {
		$key = (string) get_post_meta( $post_id, self::KEY_META, true );

		if ( '' !== $key ) {
			return $key;
		}

		$key = self::for_post( $post_id );
		update_post_meta( $post_id, self::KEY_META, $key );

		return $key;
	}

	/**
	 * Resolve a key back to its brand post.
	 *
	 * @param string $brand_key Brand key.
	 * @return int 0 when unknown.
	 */
	public static function post_id( string $brand_key ): int {
		global $wpdb;

		if ( '' === $brand_key ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$post_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
				self::KEY_META,
				$brand_key
			)
		);

		return null === $post_id ? 0 : (int) $post_id;
	}

	/**
	 * Brand post ids.
	 *
	 * @return int[]
	 */
	public static function post_ids(): array {
		$ids = get_posts(
			array(
				'post_type'        => self::post_types(),
				'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
				'numberposts'      => -1,
				'fields'           => 'ids',
				'suppress_filters' => false,
			)
		);

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * The fields the matcher and the queue need for a brand.
	 *
	 * @param int $post_id Brand post id.
	 * @return array{brand_key:string,brand_name:string,brand_slug:string,brand_website:string}
	 */
	public static function identity( int $post_id ): array {
		return array(
			'brand_key'     => self::key( $post_id ),
			'brand_name'    => (string) get_the_title( $post_id ),
			'brand_slug'    => (string) get_post_field( 'post_name', $post_id ),
			'brand_website' => (string) get_post_meta( $post_id, 'brand-website', true ),
		);
	}

	/**
	 * The fields the matcher needs for a listing.
	 *
	 * @param int $post_id Listing post id.
	 * @return array{listing_key:string,listing_name:string,listing_slug:string,listing_website:string}
	 */
	public static function listing_identity( int $post_id ): array {
		return array(
			'listing_key'     => Keys::get( $post_id ),
			'listing_name'    => (string) get_the_title( $post_id ),
			'listing_slug'    => (string) get_post_field( 'post_name', $post_id ),
			'listing_website' => (string) get_post_meta( $post_id, 'listing-website', true ),
		);
	}

	/**
	 * Write a candidate. This method cannot write any other status.
	 *
	 * The narrow signature is the invariant: there is no parameter that turns a
	 * machine guess into a confirmed affiliation.
	 *
	 * @param string $brand_key   Brand key.
	 * @param string $listing_key Listing key.
	 * @param int    $score       Score 0–100.
	 * @param string $reasons     Human-readable why.
	 * @return int|\WP_Error Row id; 0 when the pair already exists.
	 */
	public static function candidate( string $brand_key, string $listing_key, int $score, string $reasons ) {
		global $wpdb;

		if ( '' === $brand_key || '' === $listing_key ) {
			return new \WP_Error( 'nvoos_brand_pair', __( 'A brand and a listing are both required.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
		}

		$table = Schema::table( Schema::TABLE_BRAND_LINKS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE brand_key = %s AND listing_key = %s LIMIT 1',
				$table,
				$brand_key,
				$listing_key
			)
		);

		if ( null !== $existing ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok = $wpdb->insert(
			$table,
			array(
				'brand_key'   => $brand_key,
				'listing_key' => $listing_key,
				'status'      => 'candidate',
				'score'       => max( 0, min( 100, $score ) ),
				'reasons'     => substr( $reasons, 0, 191 ),
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s' )
		);

		if ( ! $ok ) {
			return new \WP_Error( 'nvoos_brand_insert', __( 'Could not queue that candidate.', 'nvoos-forge-bridge' ), array( 'status' => 500 ) );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Confirm or reject a pair. The only path to a decided status.
	 *
	 * @param string $brand_key   Brand key.
	 * @param string $listing_key Listing key.
	 * @param string $status      confirmed|rejected.
	 * @param int    $actor       User id.
	 * @return bool|\WP_Error True when a row changed.
	 */
	public static function decide( string $brand_key, string $listing_key, string $status, int $actor ) {
		global $wpdb;

		if ( ! in_array( $status, array( 'confirmed', 'rejected' ), true ) ) {
			return new \WP_Error( 'nvoos_brand_status', __( 'Decide between confirmed and rejected.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
		}

		$table = Schema::table( Schema::TABLE_BRAND_LINKS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->update(
			$table,
			array(
				'status'     => $status,
				'decided_at' => gmdate( 'Y-m-d H:i:s' ),
				'decided_by' => $actor,
			),
			array(
				'brand_key'   => $brand_key,
				'listing_key' => $listing_key,
			),
			array( '%s', '%s', '%d' ),
			array( '%s', '%s' )
		);

		if ( false === $rows ) {
			return new \WP_Error( 'nvoos_brand_decide', __( 'Could not record that decision.', 'nvoos-forge-bridge' ), array( 'status' => 500 ) );
		}

		return $rows > 0;
	}

	/**
	 * Remove a pair entirely. For a mis-click, not a decision — a dismissal is
	 * `rejected`, which keeps the history.
	 *
	 * @param string $brand_key   Brand key.
	 * @param string $listing_key Listing key.
	 * @return bool
	 */
	public static function unlink( string $brand_key, string $listing_key ): bool {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_BRAND_LINKS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->delete(
			$table,
			array(
				'brand_key'   => $brand_key,
				'listing_key' => $listing_key,
			),
			array( '%s', '%s' )
		);

		return is_int( $rows ) && $rows > 0;
	}

	/**
	 * Rows for display, highest score first.
	 *
	 * @param array{status?:string,brand_key?:string,listing_key?:string,limit?:int} $args Filters.
	 * @return array<int,array<string,mixed>>
	 */
	public static function links( array $args = array() ): array {
		global $wpdb;

		$table  = Schema::table( Schema::TABLE_BRAND_LINKS );
		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = (string) $args['status'];
		}

		if ( ! empty( $args['brand_key'] ) ) {
			$where[]  = 'brand_key = %s';
			$params[] = (string) $args['brand_key'];
		}

		if ( ! empty( $args['listing_key'] ) ) {
			$where[]  = 'listing_key = %s';
			$params[] = (string) $args['listing_key'];
		}

		$limit     = isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : 100;
		$where_sql = 'WHERE ' . implode( ' AND ', $where );
		$params[]  = $limit;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where_sql is assembled from fixed 'column = %s' fragments, the table passes through %i, $limit uses %d and $params is spread into prepare().
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i {$where_sql} ORDER BY score DESC, id DESC LIMIT %d",
				$table,
				...$params
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Confirmed brands for a listing, as public identity.
	 *
	 * @param string $listing_key Listing key.
	 * @return array<int,array{key:string,name:string,slug:string,logo:int}>
	 */
	public static function for_listing( string $listing_key ): array {
		$out = array();

		foreach ( self::links(
			array(
				'status'      => 'confirmed',
				'listing_key' => $listing_key,
				'limit'       => 100,
			)
		) as $row ) {
			$post_id = self::post_id( (string) $row['brand_key'] );

			if ( ! $post_id ) {
				continue;
			}

			$out[] = array(
				'key'  => (string) $row['brand_key'],
				'name' => (string) get_the_title( $post_id ),
				'slug' => (string) get_post_field( 'post_name', $post_id ),
				'logo' => (int) get_post_meta( $post_id, 'brand-logo', true ),
			);
		}

		return $out;
	}

	/**
	 * Score every brand against every listing and queue the plausible pairs.
	 *
	 * Idempotent: a pair that already exists in any state is never re-queued and
	 * never overwritten, so a confirmed affiliation cannot be demoted by a later
	 * scan and a rejection does not come back next week.
	 *
	 * @param array{brand_id?:int,dry_run?:bool,max_per_brand?:int} $args Options.
	 * @return array{scanned:int,queued:int,skipped:int,candidates:array<int,array<string,mixed>>}
	 */
	public static function scan( array $args = array() ): array {
		$brand_ids = ! empty( $args['brand_id'] ) ? array( (int) $args['brand_id'] ) : self::post_ids();
		$dry_run   = ! empty( $args['dry_run'] );
		$max       = isset( $args['max_per_brand'] ) ? (int) $args['max_per_brand'] : Brand_Matcher::MAX_PER_BRAND;

		$listing_ids = get_posts(
			array(
				'post_type'        => Targets::post_types(),
				'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
				'numberposts'      => -1,
				'fields'           => 'ids',
				'suppress_filters' => false,
			)
		);
		$listing_ids = array_map( 'intval', is_array( $listing_ids ) ? $listing_ids : array() );

		$listings = array();
		foreach ( $listing_ids as $listing_id ) {
			$listings[] = self::listing_identity( $listing_id );
		}

		$scanned    = 0;
		$queued     = 0;
		$skipped    = 0;
		$candidates = array();

		foreach ( $brand_ids as $brand_id ) {
			$brand = self::identity( $brand_id );

			if ( '' === $brand['brand_name'] ) {
				continue;
			}

			$seen = array();
			foreach ( self::links(
				array(
					'brand_key' => $brand['brand_key'],
					'limit'     => 500,
				)
			) as $row ) {
				$seen[ (string) $row['listing_key'] ] = true;
			}

			$scored = array();

			foreach ( $listings as $listing ) {
				++$scanned;

				if ( isset( $seen[ $listing['listing_key'] ] ) ) {
					++$skipped;
					continue;
				}

				$result = Brand_Matcher::compare( $brand, $listing );

				if ( $result['score'] < Brand_Matcher::THRESHOLD ) {
					continue;
				}

				$scored[] = array(
					'brand_key'    => $brand['brand_key'],
					'brand_name'   => $brand['brand_name'],
					'listing_key'  => $listing['listing_key'],
					'listing_name' => $listing['listing_name'],
					'score'        => $result['score'],
					'reasons'      => $result['reasons'],
				);
			}

			usort(
				$scored,
				static function ( $a, $b ) {
					return $b['score'] <=> $a['score'];
				}
			);

			foreach ( array_slice( $scored, 0, max( 1, $max ) ) as $row ) {
				$candidates[] = $row;

				if ( ! $dry_run ) {
					$written = self::candidate( $row['brand_key'], $row['listing_key'], (int) $row['score'], (string) $row['reasons'] );

					if ( is_int( $written ) ) {
						$queued += $written > 0 ? 1 : 0;
					}
				}
			}
		}

		return array(
			'scanned'    => $scanned,
			'queued'     => $queued,
			'skipped'    => $skipped,
			'candidates' => $candidates,
		);
	}
}
