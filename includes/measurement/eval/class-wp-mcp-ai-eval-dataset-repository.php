<?php
/**
 * Eval Dataset Repository
 *
 * Persists the Proposal 177 dataset foundry against the tables owned by
 * {@see WP_MCP_AI_Eval_Dataset_Schema}: dataset containers, content-addressed
 * items, immutable version manifests, and pinned eval runs.
 *
 * ## Contracts
 *
 * The repository speaks the core value objects — `DatasetVersion`, `EvalItem`,
 * and `EvalRunRecord` — so the plugin and `nvoos/core` cannot drift on what a
 * version hash or a run pin means. Those classes are autoloaded by
 * `includes/bootstrap/oos-bridge.php` on PHP 8.2+; a build without `lib/` simply
 * never calls this repository.
 *
 * ## Integrity rules
 *
 * - A version may only be saved when every hash in its manifest exists as an
 *   item in the same dataset. There are no foreign keys (WordPress portability),
 *   so this check is the referential integrity.
 * - A stored manifest is re-validated on read, and its recomputed content hash
 *   must match the `content_hash` column. A tampered row fails closed.
 * - A run may only be saved when it pins the exact version row passed in, and a
 *   `run_id` may never be reused for a different dataset version.
 * - Items are archived, never deleted, so historical versions keep resolving.
 *
 * ## Failure model
 *
 * Caller mistakes raise `InvalidArgumentException` (unknown dataset, missing
 * items, unpinned run). Storage failures raise `RuntimeException`. Read methods
 * return `null` when the table or row is absent. No method returns a partial
 * object.
 *
 * @package WP_MCP_AI
 * @since   1.2.29
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Nvoos\Core\Domain\Service\Eval\EvalItemValidator;
use Nvoos\Core\Domain\ValueObject\Eval\DatasetVersion;
use Nvoos\Core\Domain\ValueObject\Eval\EvalItem;
use Nvoos\Core\Domain\ValueObject\Eval\EvalRunRecord;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core eval value objects expose PSR-4 camelCase properties.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are thrown, never echoed to output.

/**
 * Read/write repository for eval datasets, versions, items, and run pins.
 */
class WP_MCP_AI_Eval_Dataset_Repository {

	/**
	 * Per-request table-existence cache.
	 *
	 * @var array<string,bool>
	 */
	private static $table_cache = array();

	/**
	 * Clear the table-existence cache (tests only).
	 *
	 * @return void
	 */
	public static function reset_table_cache() {
		self::$table_cache = array();
	}

	/**
	 * Ensure a dataset container exists and return its id.
	 *
	 * @param string $dataset_key Stable dataset key (e.g. `support-agent/golden`).
	 * @param string $label       Human-readable label.
	 * @param int    $created_by  WordPress user id, or 0 for system-created.
	 * @return int Dataset id.
	 *
	 * @throws \InvalidArgumentException When the key is malformed.
	 * @throws \RuntimeException         When the table is missing or the insert fails.
	 */
	public static function ensure_dataset( $dataset_key, $label = '', $created_by = 0 ) {
		$dataset_key = (string) $dataset_key;

		if ( ! self::is_valid_dataset_key( $dataset_key ) ) {
			throw new \InvalidArgumentException(
				'Dataset keys must be 1–191 lowercase characters (a-z, 0-9, dot, underscore, dash, slash) and start with a letter or digit.'
			);
		}

		$existing = self::get_dataset( $dataset_key );

		if ( null !== $existing ) {
			return (int) $existing['id'];
		}

		$table = WP_MCP_AI_Eval_Dataset_Schema::datasets_table();
		self::assert_table( $table );

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$inserted = $wpdb->insert(
			$table,
			array(
				'dataset_key' => $dataset_key,
				'label'       => (string) $label,
				'created_by'  => absint( $created_by ),
			)
		);

		if ( false === $inserted ) {
			// A concurrent request may have created it between the read and the write.
			$existing = self::get_dataset( $dataset_key );

			if ( null !== $existing ) {
				return (int) $existing['id'];
			}

			throw new \RuntimeException( 'Could not create the eval dataset row.' );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Find a dataset by key.
	 *
	 * @param string $dataset_key Dataset key.
	 * @return array<string,mixed>|null
	 */
	public static function get_dataset( $dataset_key ) {
		$table = WP_MCP_AI_Eval_Dataset_Schema::datasets_table();

		if ( ! self::table_exists( $table ) ) {
			return null;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . $table . ' WHERE dataset_key = %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from the schema class.
				(string) $dataset_key
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Find a dataset by id.
	 *
	 * @param int $dataset_id Dataset id.
	 * @return array<string,mixed>|null
	 */
	public static function get_dataset_by_id( $dataset_id ) {
		$table = WP_MCP_AI_Eval_Dataset_Schema::datasets_table();

		if ( ! self::table_exists( $table ) ) {
			return null;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . $table . ' WHERE id = %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from the schema class.
				absint( $dataset_id )
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Save an item, idempotent by content hash.
	 *
	 * @param int      $dataset_id Dataset id.
	 * @param EvalItem $item       Validated item.
	 * @return int Item row id.
	 *
	 * @throws \RuntimeException When the table is missing or the insert fails.
	 */
	public static function save_item( $dataset_id, EvalItem $item ) {
		self::assert_dataset( $dataset_id );

		$dataset_id = absint( $dataset_id );
		$item_hash  = $item->contentHash();
		$existing   = self::item_id_by_hash( $dataset_id, $item_hash );

		if ( null !== $existing ) {
			return $existing;
		}

		$table = WP_MCP_AI_Eval_Dataset_Schema::items_table();
		$row   = array(
			'dataset_id'         => $dataset_id,
			'item_hash'          => $item_hash,
			'item_id'            => $item->id,
			'split'              => $item->split,
			'input_payload'      => self::encode( $item->input ),
			'expected_payload'   => self::encode( $item->expectedOutput ),
			'metadata_payload'   => self::encode( $item->metadata ),
			'provenance_payload' => self::encode( $item->provenance ),
			'rubric_version'     => $item->rubricVersion,
		);

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$inserted = $wpdb->insert( $table, self::without_nulls( $row ) );

		if ( false === $inserted ) {
			$existing = self::item_id_by_hash( $dataset_id, $item_hash );

			if ( null !== $existing ) {
				return $existing;
			}

			throw new \RuntimeException( 'Could not insert the eval item.' );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Fetch one item by content hash.
	 *
	 * @param int    $dataset_id Dataset id.
	 * @param string $item_hash  Content hash (`sha256:…`).
	 * @return EvalItem|null
	 */
	public static function get_item( $dataset_id, $item_hash ) {
		$table = WP_MCP_AI_Eval_Dataset_Schema::items_table();

		if ( ! self::table_exists( $table ) ) {
			return null;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . $table . ' WHERE dataset_id = %d AND item_hash = %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from the schema class.
				absint( $dataset_id ),
				(string) $item_hash
			),
			ARRAY_A
		);

		return is_array( $row ) ? self::hydrate_item( $row ) : null;
	}

	/**
	 * List a dataset's non-archived items.
	 *
	 * @param int $dataset_id Dataset id.
	 * @param int $limit      Maximum rows (1–5000).
	 * @param int $offset     Offset.
	 * @return EvalItem[]
	 */
	public static function active_items( $dataset_id, $limit = 1000, $offset = 0 ) {
		$table = WP_MCP_AI_Eval_Dataset_Schema::items_table();

		if ( ! self::table_exists( $table ) ) {
			return array();
		}

		$limit  = max( 1, min( 5000, absint( $limit ) ) );
		$offset = absint( $offset );

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . $table . ' WHERE dataset_id = %d AND archived_at IS NULL ORDER BY item_id ASC LIMIT %d OFFSET %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from the schema class.
				absint( $dataset_id ),
				$limit,
				$offset
			),
			ARRAY_A
		);

		$items = array();

		foreach ( (array) $rows as $row ) {
			$items[] = self::hydrate_item( $row );
		}

		return $items;
	}

	/**
	 * Archive an item without deleting it.
	 *
	 * Historical versions keep resolving archived items; only new manifests
	 * should omit them.
	 *
	 * @param int    $dataset_id Dataset id.
	 * @param string $item_hash  Content hash.
	 * @return bool True when a row was archived by this call.
	 */
	public static function archive_item( $dataset_id, $item_hash ) {
		$table = WP_MCP_AI_Eval_Dataset_Schema::items_table();

		if ( ! self::table_exists( $table ) ) {
			return false;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$updated = $wpdb->update(
			$table,
			array( 'archived_at' => current_time( 'mysql', true ) ),
			array(
				'dataset_id' => absint( $dataset_id ),
				'item_hash'  => (string) $item_hash,
			)
		);

		return false !== $updated && $updated > 0;
	}

	/**
	 * Save a version manifest, idempotent by content hash.
	 *
	 * Every item hash in the manifest must already be stored for the dataset.
	 *
	 * @param int            $dataset_id Dataset id.
	 * @param DatasetVersion $version    Validated version.
	 * @return int Version row id.
	 *
	 * @throws \InvalidArgumentException When the dataset is unknown or items are missing.
	 * @throws \RuntimeException         When the table is missing or the insert fails.
	 */
	public static function save_version( $dataset_id, DatasetVersion $version ) {
		self::assert_dataset( $dataset_id );

		$dataset_id = absint( $dataset_id );
		$missing    = self::missing_item_hashes( $dataset_id, $version->itemHashes );

		if ( array() !== $missing ) {
			throw new \InvalidArgumentException(
				sprintf(
					'Cannot save version "%s": %d item(s) are not stored for this dataset (first missing: %s).',
					$version->tag,
					count( $missing ),
					$missing[0]
				)
			);
		}

		$existing = self::version_id_by_hash( $dataset_id, $version->contentHash );

		if ( null !== $existing ) {
			return $existing;
		}

		$table = WP_MCP_AI_Eval_Dataset_Schema::versions_table();
		$row   = array(
			'dataset_id'   => $dataset_id,
			'tag'          => $version->tag,
			'schema_hash'  => $version->schemaHash,
			'content_hash' => $version->contentHash,
			'parent_hash'  => $version->parentHash,
			'item_count'   => count( $version->itemHashes ),
			'manifest'     => self::encode( $version->toArray() ),
		);

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$inserted = $wpdb->insert( $table, self::without_nulls( $row ) );

		if ( false === $inserted ) {
			$existing = self::version_id_by_hash( $dataset_id, $version->contentHash );

			if ( null !== $existing ) {
				return $existing;
			}

			throw new \RuntimeException( 'Could not insert the dataset version.' );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Fetch one version by tag, content hash, or both.
	 *
	 * When only a tag is given, the newest row with that tag wins — tags are
	 * moving labels, so a run should also record the hash.
	 *
	 * @param int    $dataset_id   Dataset id.
	 * @param string $tag          Tag filter, or ''.
	 * @param string $content_hash Content hash filter, or ''.
	 * @return DatasetVersion|null
	 *
	 * @throws \InvalidArgumentException When neither filter is provided.
	 */
	public static function get_version( $dataset_id, $tag = '', $content_hash = '' ) {
		$tag          = (string) $tag;
		$content_hash = (string) $content_hash;

		if ( '' === $tag && '' === $content_hash ) {
			throw new \InvalidArgumentException( 'A version lookup needs a tag, a content hash, or both.' );
		}

		$table = WP_MCP_AI_Eval_Dataset_Schema::versions_table();

		if ( ! self::table_exists( $table ) ) {
			return null;
		}

		$sql  = 'SELECT * FROM ' . $table . ' WHERE dataset_id = %d';
		$args = array( absint( $dataset_id ) );

		if ( '' !== $content_hash ) {
			$sql   .= ' AND content_hash = %s';
			$args[] = $content_hash;
		}

		if ( '' !== $tag ) {
			$sql   .= ' AND tag = %s';
			$args[] = $tag;
		}

		$sql .= ' ORDER BY created_at DESC, id DESC LIMIT 1';

		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- SQL assembled from fixed fragments; values are prepared.

		return is_array( $row ) ? self::hydrate_version( $row ) : null;
	}

	/**
	 * Fetch a version row by content hash.
	 *
	 * @param int    $dataset_id   Dataset id.
	 * @param string $content_hash Content hash.
	 * @return array<string,mixed>|null
	 */
	public static function get_version_row( $dataset_id, $content_hash ) {
		$table = WP_MCP_AI_Eval_Dataset_Schema::versions_table();

		if ( ! self::table_exists( $table ) ) {
			return null;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . $table . ' WHERE dataset_id = %d AND content_hash = %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from the schema class.
				absint( $dataset_id ),
				(string) $content_hash
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * List a dataset's versions, newest first.
	 *
	 * @param int $dataset_id Dataset id.
	 * @param int $limit      Maximum rows (1–500).
	 * @return array<int,array<string,mixed>>
	 */
	public static function versions_for_dataset( $dataset_id, $limit = 50 ) {
		$table = WP_MCP_AI_Eval_Dataset_Schema::versions_table();

		if ( ! self::table_exists( $table ) ) {
			return array();
		}

		$limit = max( 1, min( 500, absint( $limit ) ) );

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, tag, schema_hash, content_hash, parent_hash, item_count, created_at FROM ' . $table . ' WHERE dataset_id = %d ORDER BY created_at DESC, id DESC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from the schema class.
				absint( $dataset_id ),
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Rehydrate every item listed by a version manifest.
	 *
	 * Archived items are included: a version is immutable, so it must keep
	 * resolving the items it was built from.
	 *
	 * @param int            $dataset_id Dataset id.
	 * @param DatasetVersion $version    Version whose manifest to read.
	 * @return EvalItem[]
	 *
	 * @throws \RuntimeException When stored items do not match the manifest or fail validation.
	 */
	public static function items_for_version( $dataset_id, DatasetVersion $version ) {
		$table = WP_MCP_AI_Eval_Dataset_Schema::items_table();

		self::assert_table( $table );

		global $wpdb;

		$items = array();

		foreach ( array_chunk( $version->itemHashes, 200 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$args         = array_merge( array( absint( $dataset_id ) ), $chunk );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM ' . $table . " WHERE dataset_id = %d AND item_hash IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders are generated from a fixed format list.
					$args
				),
				ARRAY_A
			);

			foreach ( (array) $rows as $row ) {
				$items[] = self::hydrate_item( $row );
			}
		}

		if ( count( $items ) !== count( $version->itemHashes ) ) {
			throw new \RuntimeException( 'Stored items do not match the version manifest.' );
		}

		usort(
			$items,
			static function ( EvalItem $left, EvalItem $right ) {
				return strcmp( $left->id, $right->id );
			}
		);

		return $items;
	}

	/**
	 * Save a run pin.
	 *
	 * The run must pin the version passed in, and the version must already be
	 * stored. Re-saving the same run id with the same pin is a no-op; reusing a
	 * run id for a different version is refused.
	 *
	 * @param int            $dataset_id Dataset id.
	 * @param DatasetVersion $version    Version the run was measured against.
	 * @param EvalRunRecord  $run        Run record.
	 * @return int Run row id.
	 *
	 * @throws \InvalidArgumentException When the run does not pin the version or the version is not stored.
	 * @throws \RuntimeException         When the table is missing or the insert fails.
	 */
	public static function save_run( $dataset_id, DatasetVersion $version, EvalRunRecord $run ) {
		self::assert_dataset( $dataset_id );

		$dataset_id = absint( $dataset_id );

		if ( ! $run->pins( $version ) ) {
			throw new \InvalidArgumentException( 'The run does not pin this dataset version (tag or hash mismatch).' );
		}

		$version_id = self::version_id_by_hash( $dataset_id, $version->contentHash );

		if ( null === $version_id ) {
			throw new \InvalidArgumentException( 'Save the dataset version before its runs.' );
		}

		$existing = self::get_run( $run->runId );

		if ( null !== $existing ) {
			if ( self::same_pin( $existing, $run, $version_id ) ) {
				return (int) self::run_row_id( $run->runId );
			}

			throw new \InvalidArgumentException(
				sprintf( 'Run id "%s" is already pinned to a different dataset version.', $run->runId )
			);
		}

		$started = strtotime( $run->startedAt );

		if ( false === $started ) {
			throw new \InvalidArgumentException( 'The run start time is not a valid date.' );
		}

		$table = WP_MCP_AI_Eval_Dataset_Schema::runs_table();
		$row   = array(
			'run_id'             => $run->runId,
			'dataset_id'         => $dataset_id,
			'dataset_version_id' => $version_id,
			'dataset_tag'        => $run->datasetTag,
			'dataset_hash'       => $run->datasetHash,
			'prompt_version'     => $run->promptVersion,
			'provider'           => $run->provider,
			'model'              => $run->model,
			'decoding'           => self::encode( $run->decoding ),
			'judge'              => $run->judge,
			'repetitions'        => $run->repetitions,
			'started_at'         => gmdate( 'Y-m-d H:i:s', $started ),
			'trace_id'           => $run->traceId,
		);

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$inserted = $wpdb->insert( $table, self::without_nulls( $row ) );

		if ( false === $inserted ) {
			$existing = self::get_run( $run->runId );

			if ( null !== $existing && self::same_pin( $existing, $run, $version_id ) ) {
				return (int) self::run_row_id( $run->runId );
			}

			throw new \RuntimeException( 'Could not insert the eval run pin.' );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Fetch a run pin by run id.
	 *
	 * @param string $run_id Run id.
	 * @return EvalRunRecord|null
	 *
	 * @throws \RuntimeException When a stored row fails validation.
	 */
	public static function get_run( $run_id ) {
		$table = WP_MCP_AI_Eval_Dataset_Schema::runs_table();

		if ( ! self::table_exists( $table ) ) {
			return null;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . $table . ' WHERE run_id = %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from the schema class.
				(string) $run_id
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		$data = array(
			'schema'         => EvalRunRecord::SCHEMA,
			'run_id'         => $row['run_id'],
			'dataset'        => array(
				'tag'  => $row['dataset_tag'],
				'hash' => $row['dataset_hash'],
			),
			'prompt_version' => $row['prompt_version'],
			'provider'       => $row['provider'],
			'model'          => $row['model'],
			'decoding'       => self::decode( $row['decoding'] ),
			'judge'          => $row['judge'],
			'repetitions'    => (int) $row['repetitions'],
			'started_at'     => self::to_iso8601( $row['started_at'] ),
			'trace_id'       => $row['trace_id'],
		);

		try {
			return EvalRunRecord::fromArray( $data );
		} catch ( \Throwable $exception ) {
			throw new \RuntimeException( 'Stored eval run pin failed validation: ' . $exception->getMessage(), 0, $exception );
		}
	}

	/**
	 * List the runs pinned to a version row, newest first.
	 *
	 * @param int $dataset_version_id Version row id.
	 * @param int $limit              Maximum rows (1–500).
	 * @return array<int,array<string,mixed>>
	 */
	public static function runs_for_version( $dataset_version_id, $limit = 100 ) {
		$table = WP_MCP_AI_Eval_Dataset_Schema::runs_table();

		if ( ! self::table_exists( $table ) ) {
			return array();
		}

		$limit = max( 1, min( 500, absint( $limit ) ) );

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, run_id, dataset_tag, dataset_hash, prompt_version, provider, model, judge, repetitions, started_at, trace_id FROM ' . $table . ' WHERE dataset_version_id = %d ORDER BY started_at DESC, id DESC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from the schema class.
				absint( $dataset_version_id ),
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Whether a dataset key is well formed.
	 *
	 * @param string $dataset_key Candidate key.
	 * @return bool
	 */
	private static function is_valid_dataset_key( $dataset_key ) {
		return 1 === preg_match( '#^[a-z0-9][a-z0-9._/-]{0,190}$#', $dataset_key );
	}

	/**
	 * Assert that the dataset exists.
	 *
	 * @param int $dataset_id Dataset id.
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the dataset does not exist.
	 */
	private static function assert_dataset( $dataset_id ) {
		if ( null === self::get_dataset_by_id( $dataset_id ) ) {
			throw new \InvalidArgumentException( sprintf( 'Dataset %d does not exist.', absint( $dataset_id ) ) );
		}
	}

	/**
	 * Assert that a table exists.
	 *
	 * @param string $table Full table name.
	 * @return void
	 *
	 * @throws \RuntimeException When the table is missing.
	 */
	private static function assert_table( $table ) {
		if ( ! self::table_exists( $table ) ) {
			throw new \RuntimeException(
				'The eval dataset tables are not installed. Run WP_MCP_AI_Eval_Dataset_Schema::install().'
			);
		}
	}

	/**
	 * Cached table-existence check.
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

	/**
	 * Item row id for a content hash, if present.
	 *
	 * @param int    $dataset_id Dataset id.
	 * @param string $item_hash  Content hash.
	 * @return int|null
	 */
	private static function item_id_by_hash( $dataset_id, $item_hash ) {
		$table = WP_MCP_AI_Eval_Dataset_Schema::items_table();

		if ( ! self::table_exists( $table ) ) {
			return null;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$id = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM ' . $table . ' WHERE dataset_id = %d AND item_hash = %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from the schema class.
				absint( $dataset_id ),
				(string) $item_hash
			)
		);

		return null === $id ? null : (int) $id;
	}

	/**
	 * Version row id for a content hash, if present.
	 *
	 * @param int    $dataset_id   Dataset id.
	 * @param string $content_hash Content hash.
	 * @return int|null
	 */
	private static function version_id_by_hash( $dataset_id, $content_hash ) {
		$table = WP_MCP_AI_Eval_Dataset_Schema::versions_table();

		if ( ! self::table_exists( $table ) ) {
			return null;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$id = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM ' . $table . ' WHERE dataset_id = %d AND content_hash = %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from the schema class.
				absint( $dataset_id ),
				(string) $content_hash
			)
		);

		return null === $id ? null : (int) $id;
	}

	/**
	 * Item hashes from a manifest that are not stored for the dataset.
	 *
	 * @param int               $dataset_id Dataset id.
	 * @param array<int,string> $hashes     Manifest item hashes.
	 * @return list<string>
	 */
	private static function missing_item_hashes( $dataset_id, array $hashes ) {
		$table = WP_MCP_AI_Eval_Dataset_Schema::items_table();

		if ( ! self::table_exists( $table ) ) {
			return $hashes;
		}

		global $wpdb;

		$found = array();

		foreach ( array_chunk( $hashes, 200 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$args         = array_merge( array( absint( $dataset_id ) ), $chunk );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_col(
				$wpdb->prepare(
					'SELECT item_hash FROM ' . $table . " WHERE dataset_id = %d AND item_hash IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders are generated from a fixed format list.
					$args
				)
			);

			foreach ( (array) $rows as $hash ) {
				$found[ $hash ] = true;
			}
		}

		$missing = array();

		foreach ( $hashes as $hash ) {
			if ( ! isset( $found[ $hash ] ) ) {
				$missing[] = $hash;
			}
		}

		return $missing;
	}

	/**
	 * Run row id for a run id.
	 *
	 * @param string $run_id Run id.
	 * @return int
	 */
	private static function run_row_id( $run_id ) {
		$table = WP_MCP_AI_Eval_Dataset_Schema::runs_table();

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$id = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM ' . $table . ' WHERE run_id = %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from the schema class.
				(string) $run_id
			)
		);

		return null === $id ? 0 : (int) $id;
	}

	/**
	 * Whether a stored run matches the incoming pin.
	 *
	 * @param EvalRunRecord $existing   Stored run.
	 * @param EvalRunRecord $incoming   Incoming run.
	 * @param int           $version_id Version row id.
	 * @return bool
	 */
	private static function same_pin( EvalRunRecord $existing, EvalRunRecord $incoming, $version_id ) {
		if (
			$existing->datasetHash !== $incoming->datasetHash
			|| $existing->datasetTag !== $incoming->datasetTag
		) {
			return false;
		}

		$row = self::get_run_row( $existing->runId );

		return null !== $row && (int) $row['dataset_version_id'] === (int) $version_id;
	}

	/**
	 * Raw run row for a run id.
	 *
	 * @param string $run_id Run id.
	 * @return array<string,mixed>|null
	 */
	private static function get_run_row( $run_id ) {
		$table = WP_MCP_AI_Eval_Dataset_Schema::runs_table();

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . $table . ' WHERE run_id = %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from the schema class.
				(string) $run_id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Rebuild an item from a row, validating the contract.
	 *
	 * @param array<string,mixed> $row Item row.
	 * @return EvalItem
	 *
	 * @throws \RuntimeException When the row fails validation.
	 */
	private static function hydrate_item( array $row ) {
		$data = array(
			'id'              => $row['item_id'],
			'input'           => self::decode( $row['input_payload'] ),
			'expected_output' => self::decode( $row['expected_payload'] ),
			'split'           => $row['split'],
			'provenance'      => self::decode( $row['provenance_payload'] ),
			'metadata'        => self::decode( $row['metadata_payload'] ),
			'rubric_version'  => $row['rubric_version'],
		);

		try {
			return EvalItemValidator::fromArray( $data );
		} catch ( \Throwable $exception ) {
			throw new \RuntimeException( 'Stored eval item failed validation: ' . $exception->getMessage(), 0, $exception );
		}
	}

	/**
	 * Rebuild a version from a row, validating the manifest against its columns.
	 *
	 * @param array<string,mixed> $row Version row.
	 * @return DatasetVersion
	 *
	 * @throws \RuntimeException When the row fails validation.
	 */
	private static function hydrate_version( array $row ) {
		$manifest = self::decode( $row['manifest'] );

		if ( array() === $manifest ) {
			throw new \RuntimeException( 'Stored dataset manifest is empty.' );
		}

		try {
			$version = DatasetVersion::fromArray( $manifest );
		} catch ( \Throwable $exception ) {
			throw new \RuntimeException( 'Stored dataset version failed validation: ' . $exception->getMessage(), 0, $exception );
		}

		if ( $version->contentHash !== $row['content_hash'] ) {
			throw new \RuntimeException( 'Stored manifest does not match its content hash column.' );
		}

		return $version;
	}

	/**
	 * Drop null values so column defaults apply.
	 *
	 * `$wpdb->insert()` renders a null value as an empty string for `%s`, which
	 * breaks nullable DATETIME columns under strict SQL mode. Omitting the
	 * column lets the database apply its own NULL default.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	private static function without_nulls( array $row ) {
		return array_filter(
			$row,
			static function ( $value ) {
				return null !== $value;
			}
		);
	}

	/**
	 * Encode a payload for storage.
	 *
	 * @param array<mixed> $value Payload.
	 * @return string
	 *
	 * @throws \RuntimeException When the payload cannot be encoded.
	 */
	private static function encode( array $value ) {
		$json = wp_json_encode( $value );

		if ( false === $json ) {
			throw new \RuntimeException( 'Could not encode an eval payload as JSON.' );
		}

		return $json;
	}

	/**
	 * Decode a stored payload.
	 *
	 * @param mixed $json Stored JSON, or null.
	 * @return array<mixed>
	 *
	 * @throws \RuntimeException When the stored value is not a JSON object.
	 */
	private static function decode( $json ) {
		if ( null === $json || '' === $json ) {
			return array();
		}

		$decoded = json_decode( (string) $json, true );

		if ( ! is_array( $decoded ) ) {
			throw new \RuntimeException( 'Stored eval payload is not valid JSON.' );
		}

		return $decoded;
	}

	/**
	 * Render a stored UTC datetime as ISO 8601.
	 *
	 * @param mixed $value Stored value.
	 * @return string
	 */
	private static function to_iso8601( $value ) {
		$date = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', (string) $value, new \DateTimeZone( 'UTC' ) );

		return false === $date ? (string) $value : $date->format( 'c' );
	}
}
