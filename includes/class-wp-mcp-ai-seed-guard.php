<?php
/**
 * Seed Guard.
 *
 * Single choke point for default-data seeding. Provides the seed registry,
 * an atomic per-dataset lock, a versioned completion gate, and a hard ceiling
 * derived from the registry's expected count.
 *
 * Why this exists: a seeder that runs on `admin_init`, reads a boolean gate,
 * and inserts unconditionally can self-feed. An admin-ajax request fires
 * `admin_init`, the seeder inserts rows, a post-save purge queues a job, the
 * queue runner is itself admin-ajax, and `admin_init` fires again. The lock and
 * the ceiling make that loop terminate even when the gate is unreadable
 * through the `notoptions` negative cache.
 *
 * @package WP_MCP_AI
 * @since   1.2.31
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registry, lock, gate, and ceiling helpers for seeders.
 */
class WP_MCP_AI_Seed_Guard {

	/**
	 * Registry file, relative to the plugin root.
	 */
	const REGISTRY_FILE = 'includes/knowledge-base/seed-registry.json';

	/**
	 * Option-name prefix for the per-dataset lock.
	 */
	const LOCK_PREFIX = 'wp_mcp_ai_seed_lock_';

	/**
	 * Default lock lifetime in seconds.
	 *
	 * Long enough for a full catalogue pass, short enough that a fatal does
	 * not wedge seeding for more than a few minutes.
	 */
	const LOCK_TTL = 300;

	/**
	 * Maximum number of inserts above the expected count, as a ratio.
	 *
	 * Used when a dataset does not declare its own `ceiling_ratio`.
	 */
	const DEFAULT_CEILING_RATIO = 1.1;

	/**
	 * Parsed registry cache.
	 *
	 * @var array|null
	 */
	protected static $registry = null;

	/**
	 * Per-request record of options whose negative cache entry was already
	 * cleared, so the probe runs at most once per option per request.
	 *
	 * @var array<string,bool>
	 */
	protected static $probed = array();

	/**
	 * Load and cache the seed registry.
	 *
	 * Returns an array with a `datasets` key. A missing or malformed file
	 * yields an empty registry rather than a fatal, so a partial deployment
	 * cannot take the site down.
	 *
	 * @return array
	 */
	public static function registry() {
		if ( null !== self::$registry ) {
			return self::$registry;
		}

		self::$registry = array(
			'version'  => '0',
			'datasets' => array(),
		);

		if ( ! defined( 'WP_MCP_AI_PATH' ) ) {
			return self::$registry;
		}

		$path = WP_MCP_AI_PATH . self::REGISTRY_FILE;
		if ( ! file_exists( $path ) ) {
			return self::$registry;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file, not a remote URL.
		$raw = file_get_contents( $path );
		if ( false === $raw || '' === $raw ) {
			return self::$registry;
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) || ! isset( $decoded['datasets'] ) || ! is_array( $decoded['datasets'] ) ) {
			return self::$registry;
		}

		self::$registry = $decoded;

		return self::$registry;
	}

	/**
	 * Get the registry entry for one dataset.
	 *
	 * @param string $dataset Dataset key, e.g. `teams`.
	 * @return array|null
	 */
	public static function dataset( $dataset ) {
		$registry = self::registry();
		$key      = sanitize_key( $dataset );

		if ( isset( $registry['datasets'][ $key ] ) && is_array( $registry['datasets'][ $key ] ) ) {
			return $registry['datasets'][ $key ];
		}

		return null;
	}

	/**
	 * Registry version for a dataset.
	 *
	 * @param string $dataset Dataset key.
	 * @return string
	 */
	public static function dataset_version( $dataset ) {
		$config = self::dataset( $dataset );

		if ( ! $config || empty( $config['version'] ) ) {
			return '0';
		}

		return (string) $config['version'];
	}

	/**
	 * Expected row count for a dataset.
	 *
	 * @param string $dataset Dataset key.
	 * @return int|null Null when the dataset is unknown or declares no count.
	 */
	public static function expected_count( $dataset ) {
		$config = self::dataset( $dataset );

		if ( ! $config || ! isset( $config['expected_count'] ) ) {
			return null;
		}

		return (int) $config['expected_count'];
	}

	/**
	 * Whether the dataset's ceiling is enforced.
	 *
	 * @param string $dataset Dataset key.
	 * @return bool
	 */
	public static function enforces_ceiling( $dataset ) {
		$config = self::dataset( $dataset );

		return (bool) ( $config && ! empty( $config['enforce'] ) );
	}

	/**
	 * Hard ceiling for a dataset: expected count plus the configured headroom.
	 *
	 * @param string $dataset Dataset key.
	 * @return int|null Null when unenforced or unknown.
	 */
	public static function ceiling( $dataset ) {
		$config = self::dataset( $dataset );

		if ( ! $config || ! isset( $config['expected_count'] ) || empty( $config['enforce'] ) ) {
			return null;
		}

		$ratio = isset( $config['ceiling_ratio'] ) ? (float) $config['ceiling_ratio'] : self::DEFAULT_CEILING_RATIO;

		return (int) ceil( (int) $config['expected_count'] * $ratio );
	}

	/**
	 * Count posts of a type across every non-trash status.
	 *
	 * @param string $post_type Post type slug.
	 * @return int
	 */
	public static function count_posts( $post_type ) {
		if ( ! post_type_exists( $post_type ) ) {
			return 0;
		}

		$counts = wp_count_posts( $post_type );

		if ( ! is_object( $counts ) ) {
			return 0;
		}

		$total = 0;

		foreach ( array( 'publish', 'draft', 'pending', 'private', 'future' ) as $status ) {
			if ( isset( $counts->{$status} ) ) {
				$total += (int) $counts->{$status};
			}
		}

		return $total;
	}

	/**
	 * Remaining insert budget before the ceiling is hit.
	 *
	 * Returns a very large number when the dataset does not enforce a ceiling,
	 * so callers can decrement unconditionally.
	 *
	 * @param string $dataset Dataset key.
	 * @return int
	 */
	public static function remaining_budget( $dataset ) {
		$ceiling = self::ceiling( $dataset );

		if ( null === $ceiling ) {
			return PHP_INT_MAX;
		}

		$config  = self::dataset( $dataset );
		$current = ( $config && ! empty( $config['post_type'] ) )
			? self::count_posts( (string) $config['post_type'] )
			: 0;

		return max( 0, $ceiling - $current );
	}

	/**
	 * Gate option name for a dataset.
	 *
	 * @param string $dataset Dataset key.
	 * @return string Empty string when the dataset is unknown.
	 */
	public static function gate_option( $dataset ) {
		$config = self::dataset( $dataset );

		return ( $config && ! empty( $config['gate_option'] ) ) ? (string) $config['gate_option'] : '';
	}

	/**
	 * Whether the dataset has already been seeded.
	 *
	 * A false reading is re-checked once against the database after clearing
	 * the `notoptions` negative cache. That cache can keep returning "option
	 * does not exist" long after the row was written, which is exactly how a
	 * completed seed can look unfinished and re-run.
	 *
	 * @param string $dataset Dataset key.
	 * @return bool
	 */
	public static function is_seeded( $dataset ) {
		$gate = self::gate_option( $dataset );

		if ( '' === $gate ) {
			return false;
		}

		if ( get_option( $gate, false ) ) {
			return true;
		}

		if ( isset( self::$probed[ $gate ] ) ) {
			return false;
		}

		self::$probed[ $gate ] = true;
		self::bust_option_cache( $gate );

		return (bool) get_option( $gate, false );
	}

	/**
	 * Mark a dataset as seeded and record the registry version.
	 *
	 * @param string $dataset Dataset key.
	 * @return bool True when a gate option was written.
	 */
	public static function mark_seeded( $dataset ) {
		$config = self::dataset( $dataset );

		if ( ! $config || empty( $config['gate_option'] ) ) {
			return false;
		}

		update_option( (string) $config['gate_option'], true, false );

		if ( ! empty( $config['version_option'] ) ) {
			update_option( (string) $config['version_option'], self::dataset_version( $dataset ), false );
		}

		self::bust_option_cache( (string) $config['gate_option'] );

		return true;
	}

	/**
	 * Clear a dataset's completion gate so the next run seeds again.
	 *
	 * @param string $dataset Dataset key.
	 * @return void
	 */
	public static function clear_gate( $dataset ) {
		$gate = self::gate_option( $dataset );

		if ( '' === $gate ) {
			return;
		}

		delete_option( $gate );
		self::bust_option_cache( $gate );
	}

	/**
	 * Drop an option and the `notoptions` negative cache entry.
	 *
	 * @param string $option Option name.
	 * @return void
	 */
	public static function bust_option_cache( $option ) {
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/**
	 * Try to take the dataset lock.
	 *
	 * `add_option()` is the atomic primitive here: `option_name` is UNIQUE in
	 * the options table, so exactly one concurrent request can insert the lock
	 * row. An expired lock is removed and retried once, which bounds recovery
	 * for a process that died before releasing.
	 *
	 * @param string $dataset Dataset key.
	 * @param int    $ttl     Optional lock lifetime in seconds.
	 * @return string|false Lock token on success, false when already locked.
	 */
	public static function acquire( $dataset, $ttl = 0 ) {
		$dataset = sanitize_key( $dataset );
		$ttl     = (int) $ttl > 0 ? (int) $ttl : self::LOCK_TTL;
		$option  = self::LOCK_PREFIX . $dataset;
		$now     = time();

		$existing = get_option( $option, null );

		if ( is_array( $existing ) && isset( $existing['expires'] ) && (int) $existing['expires'] > $now ) {
			return false;
		}

		if ( null !== $existing && false !== $existing ) {
			// Expired or malformed lock; take it over.
			delete_option( $option );
		}

		$token = wp_generate_uuid4();
		$lock  = array(
			'token'   => $token,
			'expires' => $now + $ttl,
			'started' => $now,
			'owner'   => self::request_fingerprint(),
		);

		if ( ! add_option( $option, $lock, '', 'no' ) ) {
			return false;
		}

		return $token;
	}

	/**
	 * Release a lock only when this request still owns it.
	 *
	 * @param string $dataset Dataset key.
	 * @param string $token   Token returned by acquire().
	 * @return bool True when the lock was removed.
	 */
	public static function release( $dataset, $token ) {
		$dataset = sanitize_key( $dataset );
		$option  = self::LOCK_PREFIX . $dataset;
		$lock    = get_option( $option, null );

		if ( ! is_array( $lock ) || ! isset( $lock['token'] ) || ! hash_equals( (string) $lock['token'], (string) $token ) ) {
			return false;
		}

		delete_option( $option );

		return true;
	}

	/**
	 * Whether a dataset is currently locked by any request.
	 *
	 * @param string $dataset Dataset key.
	 * @return bool
	 */
	public static function is_locked( $dataset ) {
		$option = self::LOCK_PREFIX . sanitize_key( $dataset );
		$lock   = get_option( $option, null );

		if ( ! is_array( $lock ) || ! isset( $lock['expires'] ) ) {
			return false;
		}

		return (int) $lock['expires'] > time();
	}

	/**
	 * Run a seeding callback under the lock and the gate.
	 *
	 * The callback receives the dataset key and must return true on success or
	 * a WP_Error on failure. Returning a WP_Error leaves the gate unset so the
	 * next scheduled pass can retry; the lock is always released.
	 *
	 * @param string   $dataset  Dataset key.
	 * @param callable $callback Callback receiving the dataset key.
	 * @return array {
	 *     @type string $status One of skipped, locked, seeded, failed.
	 *     @type string $error  Error message when status is failed.
	 * }
	 */
	public static function run( $dataset, $callback ) {
		$dataset = sanitize_key( $dataset );

		if ( ! self::dataset( $dataset ) ) {
			return array(
				'status' => 'failed',
				'error'  => sprintf( 'Unknown seed dataset "%s".', $dataset ),
			);
		}

		if ( self::is_seeded( $dataset ) ) {
			return array( 'status' => 'skipped' );
		}

		$token = self::acquire( $dataset );

		if ( false === $token ) {
			return array(
				'status' => 'locked',
				'error'  => sprintf( 'Seed dataset "%s" is already running.', $dataset ),
			);
		}

		try {
			$result = call_user_func( $callback, $dataset );

			if ( is_wp_error( $result ) ) {
				return array(
					'status' => 'failed',
					'error'  => $result->get_error_message(),
				);
			}

			if ( false === $result ) {
				return array(
					'status' => 'failed',
					'error'  => sprintf( 'Seed callback for "%s" returned false.', $dataset ),
				);
			}

			self::mark_seeded( $dataset );

			return array( 'status' => 'seeded' );
		} catch ( \Throwable $error ) {
			return array(
				'status' => 'failed',
				'error'  => $error->getMessage(),
			);
		} finally {
			self::release( $dataset, $token );
		}
	}

	/**
	 * Drop the parsed-registry and probe caches held for this request.
	 *
	 * Call after mutating gate options in a long-running process (WP-CLI
	 * seeding loops, integration tests) so the next read reflects the database.
	 *
	 * @return void
	 */
	public static function reset_runtime_state() {
		self::$registry = null;
		self::$probed   = array();
	}

	/**
	 * Snapshot of every dataset for diagnostics (Site Health, WP-CLI).
	 *
	 * @return array<string,array>
	 */
	public static function status() {
		$registry = self::registry();
		$status   = array();

		foreach ( $registry['datasets'] as $key => $config ) {
			$post_type = isset( $config['post_type'] ) ? (string) $config['post_type'] : '';
			$expected  = isset( $config['expected_count'] ) ? (int) $config['expected_count'] : null;
			$actual    = '' !== $post_type ? self::count_posts( $post_type ) : null;

			$status[ $key ] = array(
				'label'     => isset( $config['label'] ) ? (string) $config['label'] : $key,
				'post_type' => $post_type,
				'expected'  => $expected,
				'actual'    => $actual,
				'seeded'    => self::is_seeded( $key ),
				'locked'    => self::is_locked( $key ),
				'enforced'  => self::enforces_ceiling( $key ),
				'over'      => ( null !== $expected && null !== $actual && $actual > (int) ceil( $expected * ( isset( $config['ceiling_ratio'] ) ? (float) $config['ceiling_ratio'] : self::DEFAULT_CEILING_RATIO ) ) ),
			);
		}

		return $status;
	}

	/**
	 * Short fingerprint of the current process, stored in the lock payload for
	 * diagnostics. Never used for authorisation.
	 *
	 * @return string
	 */
	protected static function request_fingerprint() {
		$parts = array();

		if ( function_exists( 'gethostname' ) ) {
			$parts[] = (string) gethostname();
		}

		if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$parts[] = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		$parts[] = (string) getmypid();

		return substr( md5( implode( '|', $parts ) ), 0, 12 );
	}
}
