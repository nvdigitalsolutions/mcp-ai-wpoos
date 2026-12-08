<?php
/**
 * Seed Guard (Content Graph AI Platform).
 *
 * Standalone-mode mirror of the base plugin's WP_MCP_AI_Seed_Guard. Provides
 * the seed registry, an atomic per-dataset lock, a versioned completion gate,
 * and a hard ceiling derived from the registry's expected count.
 *
 * Kept behaviour-compatible with the base class:
 * - same dataset keys,
 * - same gate option names (so the two plugins share completion state and a
 *   site that runs both plugins does not seed twice),
 * - same lock option prefix, so a base-plugin seed and a standalone seed
 *   cannot run at the same time.
 *
 * @package NvoosContentGraphAiPlatform
 * @since 2.0.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

declare(strict_types=1);

namespace NvoosContentGraphAiPlatform\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registry, lock, gate, and ceiling helpers for seeders.
 */
class SeedGuard {

	/**
	 * Registry file, relative to the plugin root.
	 */
	const REGISTRY_FILE = 'data/knowledge-base/seed-registry.json';

	/**
	 * Option-name prefix for the per-dataset lock. Shared with the base plugin.
	 */
	const LOCK_PREFIX = 'wp_mcp_ai_seed_lock_';

	/**
	 * Default lock lifetime in seconds.
	 */
	const LOCK_TTL = 300;

	/**
	 * Fallback ceiling ratio when a dataset does not declare one.
	 */
	const DEFAULT_CEILING_RATIO = 1.1;

	/**
	 * Parsed registry cache.
	 *
	 * @var array|null
	 */
	protected static $registry = null;

	/**
	 * Options already re-checked after clearing the negative cache.
	 *
	 * @var array<string,bool>
	 */
	protected static $probed = array();

	/**
	 * Resolve the registry file path.
	 *
	 * Prefers this plugin's own copy so standalone installs are self-contained,
	 * then the base plugin's copy in monolith mode.
	 *
	 * @return string Empty string when neither exists.
	 */
	protected static function registry_path(): string {
		if ( defined( 'NVOOS_CONTENT_GRAPH_AI_PLATFORM_PATH' ) ) {
			$own = NVOOS_CONTENT_GRAPH_AI_PLATFORM_PATH . self::REGISTRY_FILE;

			if ( file_exists( $own ) ) {
				return $own;
			}
		}

		if ( defined( 'WP_MCP_AI_PATH' ) ) {
			$base = WP_MCP_AI_PATH . 'includes/knowledge-base/seed-registry.json';

			if ( file_exists( $base ) ) {
				return $base;
			}
		}

		return '';
	}

	/**
	 * Load and cache the seed registry.
	 *
	 * @return array
	 */
	public static function registry(): array {
		if ( null !== self::$registry ) {
			return self::$registry;
		}

		self::$registry = array(
			'version'  => '0',
			'datasets' => array(),
		);

		$path = self::registry_path();

		if ( '' === $path ) {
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
	 * @param string $dataset Dataset key.
	 * @return array|null
	 */
	public static function dataset( string $dataset ): ?array {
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
	public static function dataset_version( string $dataset ): string {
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
	 * @return int|null
	 */
	public static function expected_count( string $dataset ): ?int {
		$config = self::dataset( $dataset );

		if ( ! $config || ! isset( $config['expected_count'] ) ) {
			return null;
		}

		return (int) $config['expected_count'];
	}

	/**
	 * Hard ceiling for a dataset.
	 *
	 * @param string $dataset Dataset key.
	 * @return int|null Null when unenforced or unknown.
	 */
	public static function ceiling( string $dataset ): ?int {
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
	public static function count_posts( string $post_type ): int {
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
	 * @param string $dataset Dataset key.
	 * @return int
	 */
	public static function remaining_budget( string $dataset ): int {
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
	 * @return string
	 */
	public static function gate_option( string $dataset ): string {
		$config = self::dataset( $dataset );

		return ( $config && ! empty( $config['gate_option'] ) ) ? (string) $config['gate_option'] : '';
	}

	/**
	 * Whether the dataset has already been seeded.
	 *
	 * Re-reads through the database once when the first read misses, because
	 * the `notoptions` negative cache can keep reporting "absent" after the
	 * row exists.
	 *
	 * @param string $dataset Dataset key.
	 * @return bool
	 */
	public static function is_seeded( string $dataset ): bool {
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
	 * @return bool
	 */
	public static function mark_seeded( string $dataset ): bool {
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
	 * Clear a dataset's completion gate.
	 *
	 * @param string $dataset Dataset key.
	 * @return void
	 */
	public static function clear_gate( string $dataset ): void {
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
	public static function bust_option_cache( string $option ): void {
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/**
	 * Try to take the dataset lock.
	 *
	 * @param string $dataset Dataset key.
	 * @param int    $ttl     Optional lock lifetime in seconds.
	 * @return string|false Lock token on success, false when already locked.
	 */
	public static function acquire( string $dataset, int $ttl = 0 ) {
		$dataset = sanitize_key( $dataset );
		$ttl     = $ttl > 0 ? $ttl : self::LOCK_TTL;
		$option  = self::LOCK_PREFIX . $dataset;
		$now     = time();

		$existing = get_option( $option, null );

		if ( is_array( $existing ) && isset( $existing['expires'] ) && (int) $existing['expires'] > $now ) {
			return false;
		}

		if ( null !== $existing && false !== $existing ) {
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
	 * @return bool
	 */
	public static function release( string $dataset, string $token ): bool {
		$option = self::LOCK_PREFIX . sanitize_key( $dataset );
		$lock   = get_option( $option, null );

		if ( ! is_array( $lock ) || ! isset( $lock['token'] ) || ! hash_equals( (string) $lock['token'], $token ) ) {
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
	public static function is_locked( string $dataset ): bool {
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
	 * a WP_Error on failure.
	 *
	 * @param string   $dataset  Dataset key.
	 * @param callable $callback Callback receiving the dataset key.
	 * @return array{status:string,error?:string}
	 */
	public static function run( string $dataset, callable $callback ): array {
		$dataset = sanitize_key( $dataset );

		if ( null === self::dataset( $dataset ) ) {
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
	 * Drop the parsed-registry and probe caches for this request.
	 *
	 * @return void
	 */
	public static function reset_runtime_state(): void {
		self::$registry = null;
		self::$probed   = array();
	}

	/**
	 * Snapshot of every dataset for diagnostics.
	 *
	 * @return array<string,array>
	 */
	public static function status(): array {
		$registry = self::registry();
		$status   = array();

		foreach ( $registry['datasets'] as $key => $config ) {
			$post_type = isset( $config['post_type'] ) ? (string) $config['post_type'] : '';
			$expected  = isset( $config['expected_count'] ) ? (int) $config['expected_count'] : null;
			$actual    = '' !== $post_type ? self::count_posts( $post_type ) : null;
			$ratio     = isset( $config['ceiling_ratio'] ) ? (float) $config['ceiling_ratio'] : self::DEFAULT_CEILING_RATIO;

			$status[ $key ] = array(
				'label'     => isset( $config['label'] ) ? (string) $config['label'] : $key,
				'post_type' => $post_type,
				'expected'  => $expected,
				'actual'    => $actual,
				'seeded'    => self::is_seeded( $key ),
				'locked'    => self::is_locked( $key ),
				'enforced'  => ! empty( $config['enforce'] ),
				'over'      => ( null !== $expected && null !== $actual && $actual > (int) ceil( $expected * $ratio ) ),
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
	protected static function request_fingerprint(): string {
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
