<?php
/**
 * Review queue for dataset items (Proposal 177, E2-5).
 *
 * A review decision is an **event**, not a status column. Every accept or reject
 * appends a row with the reviewer, the rubric version, and an optional note, so
 * the history survives a reversal and the current state is the latest row.
 * Overwriting a status would lose the reason an item was rejected, which is the
 * only thing that lets a rubric improve.
 *
 * Decisions are keyed by `(dataset_id, item_hash)`. Because items are
 * content-addressed, that key is stable across versions: review an item once and
 * every later version containing it inherits the decision. That is the property
 * that makes a 50-case reviewed suite worth the effort.
 *
 * Accepting requires a rubric version. An acceptance without one says "a human
 * looked at it" without saying what they judged it against, which cannot be
 * reproduced and cannot be defended at the Week-8 review.
 *
 * @package WP_MCP_AI
 * @since   1.2.32
 * @license GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Append-only review decisions for eval items.
 */
final class WP_MCP_AI_Eval_Review_Queue {

	/**
	 * The item is fit for the suite.
	 */
	const DECISION_ACCEPTED = 'accepted';

	/**
	 * The item is not fit: wrong expected output, ambiguous input, or off-rubric.
	 */
	const DECISION_REJECTED = 'rejected';

	/**
	 * Per-request table-existence cache.
	 *
	 * @var array<string,bool>
	 */
	private static $table_cache = array();

	/**
	 * Forget the table-existence cache.
	 *
	 * Tests drop and reinstall the schema between cases; a stale `false` would
	 * make every later assertion look like an empty queue.
	 */
	public static function reset_table_cache() {
		self::$table_cache = array();
	}

	/**
	 * Append a decision.
	 *
	 * @param int         $dataset_id     Dataset id.
	 * @param string      $item_hash      Content hash (`sha256:…`).
	 * @param string      $decision       One of the DECISION_* constants.
	 * @param string|null $rubric_version Rubric version the item was judged against. Required when accepting.
	 * @param int         $reviewer_id    WordPress user id of the reviewer.
	 * @param string|null $note           Why, in the reviewer's words.
	 * @return int|WP_Error Insert id on success.
	 */
	public static function record( $dataset_id, $item_hash, $decision, $rubric_version, $reviewer_id, $note = null ) {
		$dataset_id = absint( $dataset_id );
		$item_hash  = is_string( $item_hash ) ? trim( $item_hash ) : '';

		if ( ! in_array( $decision, array( self::DECISION_ACCEPTED, self::DECISION_REJECTED ), true ) ) {
			return new WP_Error(
				'wp_mcp_ai_eval_review_bad_decision',
				__( 'A review decision must be "accepted" or "rejected".', 'mcp-ai-wpoos' )
			);
		}

		if ( '' === $item_hash ) {
			return new WP_Error(
				'wp_mcp_ai_eval_review_bad_item',
				__( 'A review decision needs an item hash.', 'mcp-ai-wpoos' )
			);
		}

		$rubric_version = is_string( $rubric_version ) ? trim( $rubric_version ) : '';

		if ( self::DECISION_ACCEPTED === $decision && '' === $rubric_version ) {
			return new WP_Error(
				'wp_mcp_ai_eval_review_rubric_required',
				__( 'An acceptance must record the rubric version it was judged against.', 'mcp-ai-wpoos' )
			);
		}

		if ( absint( $reviewer_id ) < 1 ) {
			return new WP_Error(
				'wp_mcp_ai_eval_review_reviewer_required',
				__( 'A review decision needs a reviewer.', 'mcp-ai-wpoos' )
			);
		}

		if ( ! self::item_exists( $dataset_id, $item_hash ) ) {
			return new WP_Error(
				'wp_mcp_ai_eval_review_unknown_item',
				__( 'That item is not an active member of this dataset.', 'mcp-ai-wpoos' )
			);
		}

		global $wpdb;

		$table = WP_MCP_AI_Eval_Dataset_Schema::reviews_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$inserted = $wpdb->insert(
			$table,
			array(
				'dataset_id'     => $dataset_id,
				'item_hash'      => $item_hash,
				'decision'       => $decision,
				'rubric_version' => '' === $rubric_version ? null : $rubric_version,
				'reviewer_id'    => absint( $reviewer_id ),
				'note'           => is_string( $note ) && '' !== trim( $note ) ? trim( $note ) : null,
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error(
				'wp_mcp_ai_eval_review_insert_failed',
				__( 'Could not record the review decision.', 'mcp-ai-wpoos' )
			);
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * The latest decision for one item, or null when it has never been reviewed.
	 *
	 * @param int    $dataset_id Dataset id.
	 * @param string $item_hash  Content hash.
	 * @return array<string,mixed>|null Row with decision, rubric_version, reviewer_id, note, decided_at.
	 */
	public static function decision( $dataset_id, $item_hash ) {
		$history = self::history( $dataset_id, $item_hash, 1 );

		return array() === $history ? null : $history[0];
	}

	/**
	 * Decisions for one item, newest first.
	 *
	 * @param int    $dataset_id Dataset id.
	 * @param string $item_hash  Content hash.
	 * @param int    $limit      Maximum rows.
	 * @return array<int,array<string,mixed>>
	 */
	public static function history( $dataset_id, $item_hash, $limit = 50 ) {
		global $wpdb;

		$table = WP_MCP_AI_Eval_Dataset_Schema::reviews_table();

		if ( ! self::table_exists( $table ) ) {
			return array();
		}

		$limit = max( 1, min( 500, absint( $limit ) ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; SQL prepared below.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT decision, rubric_version, reviewer_id, note, decided_at FROM ' . $table . ' WHERE dataset_id = %d AND item_hash = %s ORDER BY id DESC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from the schema class.
				absint( $dataset_id ),
				(string) $item_hash,
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Items awaiting a decision, oldest first.
	 *
	 * Returns identifiers rather than payloads: the queue list has no reason to
	 * put expected outputs on a screen, and the caller fetches the body through
	 * the repository when a reviewer opens the item.
	 *
	 * @param int $dataset_id Dataset id.
	 * @param int $limit      Page size.
	 * @param int $offset     Offset.
	 * @return array<int,array<string,mixed>>
	 */
	public static function pending( $dataset_id, $limit = 100, $offset = 0 ) {
		global $wpdb;

		$items   = WP_MCP_AI_Eval_Dataset_Schema::items_table();
		$reviews = WP_MCP_AI_Eval_Dataset_Schema::reviews_table();

		if ( ! self::table_exists( $items ) || ! self::table_exists( $reviews ) ) {
			return array();
		}

		$limit  = max( 1, min( 500, absint( $limit ) ) );
		$offset = absint( $offset );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin tables; SQL prepared below.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT i.item_hash, i.item_id, i.split, i.created_at FROM ' . $items . ' i LEFT JOIN ' . $reviews . ' r ON r.dataset_id = i.dataset_id AND r.item_hash = i.item_hash WHERE i.dataset_id = %d AND i.archived_at IS NULL AND r.id IS NULL ORDER BY i.id ASC LIMIT %d OFFSET %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table names from the schema class.
				absint( $dataset_id ),
				$limit,
				$offset
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Current-state counts for a dataset.
	 *
	 * Counts the **latest** decision per item, not the number of decisions, so a
	 * reversed rejection does not inflate the totals. `MAX(id)` identifies the
	 * latest row because the table is append-only and ids are monotonic.
	 *
	 * @param int $dataset_id Dataset id.
	 * @return array{pending:int,accepted:int,rejected:int}
	 */
	public static function counts( $dataset_id ) {
		global $wpdb;

		$items   = WP_MCP_AI_Eval_Dataset_Schema::items_table();
		$reviews = WP_MCP_AI_Eval_Dataset_Schema::reviews_table();
		$dataset = absint( $dataset_id );

		$counts = array(
			'pending'  => 0,
			'accepted' => 0,
			'rejected' => 0,
		);

		if ( ! self::table_exists( $items ) || ! self::table_exists( $reviews ) ) {
			return $counts;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; SQL prepared below.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . $items . ' WHERE dataset_id = %d AND archived_at IS NULL', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from the schema class.
				$dataset
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; SQL prepared below.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT decision, COUNT(*) AS n FROM ' . $reviews . ' r WHERE r.dataset_id = %d AND r.id = ( SELECT MAX(r2.id) FROM ' . $reviews . ' r2 WHERE r2.dataset_id = r.dataset_id AND r2.item_hash = r.item_hash ) GROUP BY decision', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from the schema class.
				$dataset
			),
			ARRAY_A
		);

		$decided = 0;

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$decision = (string) $row['decision'];
				$n        = (int) $row['n'];

				if ( isset( $counts[ $decision ] ) ) {
					$counts[ $decision ] = $n;
					$decided            += $n;
				}
			}
		}

		$counts['pending'] = max( 0, $total - $decided );

		return $counts;
	}

	/**
	 * Whether an item is an active member of the dataset.
	 *
	 * @param int    $dataset_id Dataset id.
	 * @param string $item_hash  Content hash.
	 * @return bool
	 */
	private static function item_exists( $dataset_id, $item_hash ) {
		global $wpdb;

		$table = WP_MCP_AI_Eval_Dataset_Schema::items_table();

		if ( ! self::table_exists( $table ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table; SQL prepared below.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM ' . $table . ' WHERE dataset_id = %d AND item_hash = %s AND archived_at IS NULL LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from the schema class.
				absint( $dataset_id ),
				(string) $item_hash
			)
		);

		return null !== $found;
	}

	/**
	 * Whether a table exists, cached per request.
	 *
	 * @param string $table Full table name.
	 * @return bool
	 */
	private static function table_exists( $table ) {
		if ( isset( self::$table_cache[ $table ] ) ) {
			return self::$table_cache[ $table ];
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Direct query on a custom plugin table; WP_Query does not support SHOW TABLES.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

		self::$table_cache[ $table ] = ( $found === $table );

		return self::$table_cache[ $table ];
	}
}
