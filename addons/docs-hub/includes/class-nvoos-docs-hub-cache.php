<?php
/**
 * NV oOS Docs Hub — Cache
 *
 * Manages filesystem and transient caching for the documentation
 * manifest, per-page payloads, and search index.
 *
 * @package NV_oOS_Docs_Hub
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cache manager for the Docs Hub addon.
 *
 * @since 1.0.0
 */
class NV_oOS_Docs_Hub_Cache {

	/**
	 * Transient key prefix.
	 *
	 * @var string
	 */
	const TRANSIENT_PREFIX = 'nvoos_dh_';

	/**
	 * Transient TTL in seconds (1 hour).
	 *
	 * @var int
	 */
	const TRANSIENT_TTL = 3600;

	/**
	 * Cache directory relative to uploads basedir.
	 *
	 * @var string
	 */
	const CACHE_DIR = 'nvoos-docs-hub';

	/**
	 * Sub-directory used as the staging namespace during a chunked rebuild.
	 *
	 * Pages are written here first, then atomically swapped into the live
	 * cache once every phase succeeds. This eliminates the historical
	 * "blank docs while rebuilding" window.
	 *
	 * @var string
	 */
	const STAGING_DIR = '_staging';

	/**
	 * Slug rename-history file (persists across staging promotions).
	 *
	 * @var string
	 */
	const SLUG_HISTORY_FILE = 'slug-history.json';

	/**
	 * Cached upload directory path.
	 *
	 * @var string|null
	 */
	private $upload_dir = null;

	/**
	 * Whether read/write operations target the staging namespace instead of
	 * the live cache. Toggle via use_staging().
	 *
	 * @var bool
	 */
	private $staging = false;

	/**
	 * Switch this instance to read/write the staging namespace.
	 *
	 * Subsequent get_/set_ calls go to <upload>/<CACHE_DIR>/_staging/...
	 * instead of <upload>/<CACHE_DIR>/...
	 *
	 * @since 1.2.0
	 *
	 * @param bool $on Enable (true) or disable (false).
	 * @return self
	 */
	public function use_staging( $on = true ) {
		$this->staging = (bool) $on;
		return $this;
	}

	/**
	 * Get the manifest from cache.
	 *
	 * Public keeps the historic `manifest.json` file and transient key;
	 * non-public signatures read suffixed artifacts (`manifest-{sig}.json`).
	 *
	 * @since 1.0.0
	 * @since 0.6.0 Accepts a visibility signature.
	 *
	 * @param string $signature Visibility signature (default 'public').
	 * @return array|false
	 */
	public function get_manifest( $signature = 'public' ) {
		$suffix        = $this->signature_suffix( $signature );
		$transient_key = self::TRANSIENT_PREFIX . 'manifest' . str_replace( '-', '_', $suffix );

		// In staging mode, never hit the live transient — always read
		// directly from the staging filesystem so the async rebuild
		// pipeline operates on its own copy.
		if ( ! $this->staging ) {
			$cached = get_transient( $transient_key );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		$data = $this->read_json( 'manifest' . $suffix . '.json' );
		if ( false !== $data && ! $this->staging ) {
			set_transient( $transient_key, $data, self::TRANSIENT_TTL );
		}
		return $data;
	}

	/**
	 * Store the manifest in cache.
	 *
	 * @since 1.0.0
	 * @since 0.6.0 Accepts a visibility signature.
	 *
	 * @param array  $manifest  Manifest data.
	 * @param string $signature Visibility signature (default 'public').
	 * @return bool
	 */
	public function set_manifest( $manifest, $signature = 'public' ) {
		$suffix        = $this->signature_suffix( $signature );
		$transient_key = self::TRANSIENT_PREFIX . 'manifest' . str_replace( '-', '_', $suffix );
		$result        = $this->write_json( 'manifest' . $suffix . '.json', $manifest );
		// Only set the live transient when writing to the live cache.
		// Staging writes must not pollute the live transient, otherwise
		// get_manifest() in live mode would see partial staged data.
		if ( $result && ! $this->staging ) {
			set_transient( $transient_key, $manifest, self::TRANSIENT_TTL );
		}
		return $result;
	}

	/**
	 * Get a page payload from cache.
	 *
	 * @since 1.0.0
	 *
	 * @param string $slug Page slug.
	 * @return array|false
	 */
	public function get_page( $slug ) {
		// In staging mode, never hit the live transient — always read
		// directly from the staging filesystem so the async rebuild
		// pipeline operates on its own copy (same contract as
		// get_manifest()/get_search_index()).
		$transient_key = self::TRANSIENT_PREFIX . 'p_' . md5( $slug );
		if ( ! $this->staging ) {
			$cached = get_transient( $transient_key );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		$filename = 'pages/' . $this->slug_to_filename( $slug ) . '.json';
		$data     = $this->read_json( $filename );
		if ( false !== $data && ! $this->staging ) {
			set_transient( $transient_key, $data, self::TRANSIENT_TTL );
		}
		return $data;
	}

	/**
	 * Store a page payload in cache.
	 *
	 * @since 1.0.0
	 *
	 * @param string $slug    Page slug.
	 * @param array  $payload Page payload.
	 * @return bool
	 */
	public function set_page( $slug, $payload ) {
		$filename = 'pages/' . $this->slug_to_filename( $slug ) . '.json';
		$result   = $this->write_json( $filename, $payload );
		// Only set the live transient when writing to the live cache.
		// Staging writes must not pollute the live transient, otherwise
		// live page reads would serve incomplete staged payloads before
		// the staging cache is promoted.
		if ( $result && ! $this->staging ) {
			$transient_key = self::TRANSIENT_PREFIX . 'p_' . md5( $slug );
			set_transient( $transient_key, $payload, self::TRANSIENT_TTL );
		}
		return $result;
	}

	/**
	 * Get the search index from cache.
	 *
	 * @since 1.0.0
	 * @since 0.6.0 Accepts a visibility signature.
	 *
	 * @param string $signature Visibility signature (default 'public').
	 * @return array|false
	 */
	public function get_search_index( $signature = 'public' ) {
		$suffix        = $this->signature_suffix( $signature );
		$transient_key = self::TRANSIENT_PREFIX . 'search' . str_replace( '-', '_', $suffix );

		// In staging mode, never hit the live transient.
		if ( ! $this->staging ) {
			$cached = get_transient( $transient_key );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		$data = $this->read_json( 'search-index' . $suffix . '.json' );
		if ( false !== $data && ! $this->staging ) {
			set_transient( $transient_key, $data, self::TRANSIENT_TTL );
		}
		return $data;
	}

	/**
	 * Store the search index in cache.
	 *
	 * @since 1.0.0
	 * @since 0.6.0 Accepts a visibility signature.
	 *
	 * @param array  $index     Search index data.
	 * @param string $signature Visibility signature (default 'public').
	 * @return bool
	 */
	public function set_search_index( $index, $signature = 'public' ) {
		$suffix        = $this->signature_suffix( $signature );
		$transient_key = self::TRANSIENT_PREFIX . 'search' . str_replace( '-', '_', $suffix );
		$result        = $this->write_json( 'search-index' . $suffix . '.json', $index );
		if ( $result && ! $this->staging ) {
			set_transient( $transient_key, $index, self::TRANSIENT_TTL );
		}
		// The schema v2 bundle is derived from the legacy rows at finalize
		// time. Writing a fresh legacy index invalidates any previously built
		// bundle so callers fall back to the rows until finalize rebuilds it.
		if ( $result ) {
			$this->invalidate_search_bundle( $signature );
		}
		return $result;
	}

	/**
	 * Get the schema v2 search bundle from cache.
	 *
	 * @since 0.9.0
	 *
	 * @param string $signature Visibility signature (default 'public').
	 * @return array|false
	 */
	public function get_search_bundle( $signature = 'public' ) {
		$suffix        = $this->signature_suffix( $signature );
		$transient_key = self::TRANSIENT_PREFIX . 'search_bundle' . str_replace( '-', '_', $suffix );

		if ( ! $this->staging ) {
			$cached = get_transient( $transient_key );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		$data = $this->read_json( 'search-bundle' . $suffix . '.json' );
		if ( false !== $data && ! $this->staging ) {
			set_transient( $transient_key, $data, self::TRANSIENT_TTL );
		}
		return $data;
	}

	/**
	 * Store the schema v2 search bundle in cache.
	 *
	 * @since 0.9.0
	 *
	 * @param array  $bundle    Search bundle.
	 * @param string $signature Visibility signature (default 'public').
	 * @return bool
	 */
	public function set_search_bundle( $bundle, $signature = 'public' ) {
		$suffix        = $this->signature_suffix( $signature );
		$transient_key = self::TRANSIENT_PREFIX . 'search_bundle' . str_replace( '-', '_', $suffix );
		$result        = $this->write_json( 'search-bundle' . $suffix . '.json', $bundle );
		if ( $result && ! $this->staging ) {
			set_transient( $transient_key, $bundle, self::TRANSIENT_TTL );
		}
		return $result;
	}

	/**
	 * Remove a cached search bundle so the next read rebuilds it.
	 *
	 * @since 0.9.0
	 *
	 * @param string $signature Visibility signature.
	 * @return void
	 */
	private function invalidate_search_bundle( $signature ) {
		$suffix        = $this->signature_suffix( $signature );
		$transient_key = self::TRANSIENT_PREFIX . 'search_bundle' . str_replace( '-', '_', $suffix );
		if ( ! $this->staging ) {
			delete_transient( $transient_key );
		}
		$dir = $this->get_upload_dir();
		if ( $dir ) {
			$file = $dir . DIRECTORY_SEPARATOR . 'search-bundle' . $suffix . '.json';
			if ( file_exists( $file ) ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Clear all cached data.
	 *
	 * Deletes all JSON files in the cache directory and clears transients.
	 * When `$preserve_remote` is true, the per-file remote content cache is
	 * kept so the next rebuild does not re-fetch every Markdown file from
	 * GitHub — useful after a plugin update, which only changes local
	 * docs and leaves the remote refs untouched.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $preserve_remote Keep cached remote file content.
	 * @return void
	 */
	public function clear( $preserve_remote = false ) {
		$dir = $this->get_live_dir();
		if ( ! $dir ) {
			return;
		}

		// Delete manifest, search index, and any other top-level JSON blobs.
		$root_jsons = glob( $dir . '/*.json' );
		if ( ! empty( $root_jsons ) ) {
			foreach ( $root_jsons as $file ) {
				wp_delete_file( $file );
			}
		}

		// Delete any cached llms.txt / llms-full.txt variants.
		$llms_txts = glob( $dir . '/llms*.txt' );
		if ( ! empty( $llms_txts ) ) {
			foreach ( $llms_txts as $file ) {
				wp_delete_file( $file );
			}
		}

		// Delete page cache files.
		$pages_dir  = $dir . '/pages';
		$page_jsons = is_dir( $pages_dir ) ? glob( $pages_dir . '/*.json' ) : array();
		if ( ! empty( $page_jsons ) ) {
			foreach ( $page_jsons as $file ) {
				wp_delete_file( $file );
			}
		}

		// Clear the staging namespace so any half-finished rebuild starts fresh.
		$this->clear_staging();

		if ( ! $preserve_remote ) {
			// Delete remote content cache files (individual .md files fetched from
			// GitHub). The next rebuild will re-fetch them.
			$remote_dir = $dir . '/remote';
			$remote_mds = is_dir( $remote_dir ) ? glob( $remote_dir . '/*.md' ) : array();
			if ( ! empty( $remote_mds ) ) {
				foreach ( $remote_mds as $file ) {
					wp_delete_file( $file );
				}
			}
		}

		// Clear transients.
		delete_transient( self::TRANSIENT_PREFIX . 'manifest' );
		delete_transient( self::TRANSIENT_PREFIX . 'search' );
		delete_transient( self::TRANSIENT_PREFIX . 'search_bundle' );
		delete_transient( 'nvoos_dh_llms_full_available' );

		// Page transients are md5-keyed and cannot be enumerated with
		// delete_transient() — wildcard-clean them via the options table so
		// cleared (or deleted) pages can never be served from the transient
		// fast-path until their TTL expires.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . self::TRANSIENT_PREFIX . 'p_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . self::TRANSIENT_PREFIX . 'p_' ) . '%',
				$wpdb->esc_like( '_transient_' . self::TRANSIENT_PREFIX . 'manifest' ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . self::TRANSIENT_PREFIX . 'manifest' ) . '%',
				$wpdb->esc_like( '_transient_' . self::TRANSIENT_PREFIX . 'search' ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . self::TRANSIENT_PREFIX . 'search' ) . '%',
				$wpdb->esc_like( '_transient_' . self::TRANSIENT_PREFIX . 'llms' ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . self::TRANSIENT_PREFIX . 'llms' ) . '%',
				$wpdb->esc_like( '_transient_' . self::TRANSIENT_PREFIX . 'rl_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_' . self::TRANSIENT_PREFIX . 'rl_' ) . '%'
			)
		);
	}

	/**
	 * Get the persisted slug rename history (old slug → current slug).
	 *
	 * @since 0.10.0
	 *
	 * @return array<string,string>
	 */
	public function get_slug_history() {
		$data = $this->read_json( self::SLUG_HISTORY_FILE );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Persist the slug rename history.
	 *
	 * @since 0.10.0
	 *
	 * @param array<string,string> $map Old slug → current slug.
	 * @return bool
	 */
	public function set_slug_history( $map ) {
		$clean = array();
		foreach ( (array) $map as $from => $to ) {
			$from = (string) $from;
			$to   = (string) $to;
			if ( '' !== $from && '' !== $to && $from !== $to ) {
				$clean[ $from ] = $to;
			}
		}
		return $this->write_json( self::SLUG_HISTORY_FILE, $clean );
	}

	/**
	 * Get the build timestamp from the manifest.
	 *
	 * @since 1.0.0
	 *
	 * @return int Unix timestamp, or 0 if not built.
	 */
	public function get_last_built() {
		$manifest = $this->get_manifest();
		if ( ! is_array( $manifest ) || empty( $manifest['built_at'] ) ) {
			return 0;
		}
		return (int) $manifest['built_at'];
	}

	/**
	 * Check whether the cache is stale relative to the given file paths.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $file_paths List of absolute file paths to check.
	 * @return bool True if cache is stale or has never been built.
	 */
	public function is_stale( $file_paths ) {
		$last_built = $this->get_last_built();
		if ( 0 === $last_built ) {
			return true;
		}

		foreach ( $file_paths as $path ) {
			if ( ! file_exists( $path ) ) {
				continue;
			}
			$mtime = filemtime( $path );
			if ( false !== $mtime && $mtime > $last_built ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Convert a slug to a filesystem-safe filename.
	 *
	 * Slashes in slugs become `--` to remain within a flat directory.
	 *
	 * @since 1.0.0
	 *
	 * @param string $slug Page slug.
	 * @return string
	 */
	private function slug_to_filename( $slug ) {
		return preg_replace( '#/#', '--', $slug );
	}

	/**
	 * Get the absolute path to the cache upload directory, creating it if needed.
	 *
	 * Honours the staging toggle: when staging is on, returns the
	 * `_staging` sub-directory.
	 *
	 * @since 1.0.0
	 *
	 * @return string|false False on failure.
	 */
	private function get_upload_dir() {
		$base_dir = $this->get_live_dir();
		if ( false === $base_dir ) {
			return false;
		}

		if ( ! $this->staging ) {
			return $base_dir;
		}

		$staging = $base_dir . DIRECTORY_SEPARATOR . self::STAGING_DIR;
		if ( ! wp_mkdir_p( $staging ) ) {
			return false;
		}
		wp_mkdir_p( $staging . DIRECTORY_SEPARATOR . 'pages' );

		return $staging;
	}

	/**
	 * Get (and lazily create) the live cache directory.
	 *
	 * Always returns the non-staging directory regardless of the staging
	 * toggle — used by clear_staging() and promote_staging().
	 *
	 * @since 1.2.0
	 *
	 * @return string|false False on failure.
	 */
	private function get_live_dir() {
		if ( null !== $this->upload_dir ) {
			return $this->upload_dir;
		}

		$upload_info = wp_upload_dir();
		$base        = $upload_info['basedir'];
		$dir         = $base . DIRECTORY_SEPARATOR . self::CACHE_DIR;

		// The cache directory itself must never be a symlink: a link here
		// would redirect cache writes and deletes into an external target.
		// Remove only the link (its target is left untouched) and let
		// wp_mkdir_p() recreate a real directory.
		if ( is_link( $dir ) ) {
			wp_delete_file( $dir );
		}

		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		// Also create pages subdirectory.
		wp_mkdir_p( $dir . DIRECTORY_SEPARATOR . 'pages' );

		// Write security guards on first use.
		$htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			file_put_contents( $htaccess, "Deny from all\n" );  // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		// IIS / Windows Server equivalent.
		$web_config = $dir . DIRECTORY_SEPARATOR . 'web.config';
		if ( ! file_exists( $web_config ) ) {
			file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				$web_config,
				"<?xml version=\"1.0\" encoding=\"utf-8\"?>\n" .
				"<configuration>\n" .
				"  <system.webServer>\n" .
				"    <security>\n" .
				"      <requestFiltering>\n" .
				"        <hiddenSegments>\n" .
				"          <add segment=\"nvoos-docs-hub\" />\n" .
				"        </hiddenSegments>\n" .
				"      </requestFiltering>\n" .
				"    </security>\n" .
				"  </system.webServer>\n" .
				"</configuration>\n"
			);
		}

		$index_guard = $dir . DIRECTORY_SEPARATOR . 'index.php';
		if ( ! file_exists( $index_guard ) ) {
			file_put_contents( $index_guard, "<?php\n// Silence is golden.\n" );  // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		$this->upload_dir = $dir;
		return $dir;
	}

	/**
	 * Delete every artefact in the staging namespace.
	 *
	 * @since 1.2.0
	 *
	 * @return void
	 */
	public function clear_staging() {
		$live = $this->get_live_dir();
		if ( ! $live ) {
			return;
		}
		$staging = $live . DIRECTORY_SEPARATOR . self::STAGING_DIR;
		if ( ! is_dir( $staging ) ) {
			return;
		}
		$this->rm_rf( $staging );
	}

	/**
	 * Promote the staging namespace to the live cache atomically.
	 *
	 * Writes manifest + search-index + page payloads from `_staging/`
	 * into the live cache, then clears staging. Existing live files are
	 * overwritten; orphaned page files (slugs that no longer exist) are
	 * removed so the live cache cleanly reflects the new manifest.
	 *
	 * Transients for the manifest and search index are refreshed to keep
	 * fast-path reads aligned with the on-disk truth.
	 *
	 * @since 1.2.0
	 *
	 * @return bool True on success, false when staging is empty or unwritable.
	 */
	public function promote_staging() {
		$live = $this->get_live_dir();
		if ( ! $live ) {
			return false;
		}
		$staging = $live . DIRECTORY_SEPARATOR . self::STAGING_DIR;
		if ( ! is_dir( $staging ) ) {
			return false;
		}

		// 1. Read staged manifest + search index + v2 bundle.
		$manifest      = $this->read_path( $staging . DIRECTORY_SEPARATOR . 'manifest.json' );
		$search_index  = $this->read_path( $staging . DIRECTORY_SEPARATOR . 'search-index.json' );
		$search_bundle = $this->read_path( $staging . DIRECTORY_SEPARATOR . 'search-bundle.json' );

		if ( ! is_array( $manifest ) ) {
			return false;
		}

		// 2. Determine valid page filenames from the staged slug map.
		$valid_filenames = array();
		if ( isset( $manifest['slug_map'] ) && is_array( $manifest['slug_map'] ) ) {
			foreach ( array_keys( $manifest['slug_map'] ) as $slug ) {
				$valid_filenames[ $this->slug_to_filename( $slug ) . '.json' ] = true;
			}
		}

		// 3. Move staged page files into live.
		$staged_pages = is_dir( $staging . '/pages' ) ? glob( $staging . '/pages/*.json' ) : array();
		$live_pages   = $live . DIRECTORY_SEPARATOR . 'pages';
		wp_mkdir_p( $live_pages );

		if ( ! empty( $staged_pages ) ) {
			foreach ( $staged_pages as $src ) {
				$basename = basename( $src );
				$dst      = $live_pages . DIRECTORY_SEPARATOR . $basename;
				// PHP rename() is atomic on the same filesystem.
				if ( ! @rename( $src, $dst ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.rename_rename -- atomic same-volume move; cross-volume copy fallback below.
					$contents = file_get_contents( $src ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
					if ( false !== $contents ) {
						file_put_contents( $dst, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
						wp_delete_file( $src );
					}
				}
			}
		}

		// 4. Remove orphaned live page files (slugs that disappeared).
		$existing = glob( $live_pages . '/*.json' );
		if ( ! empty( $existing ) ) {
			foreach ( $existing as $file ) {
				if ( empty( $valid_filenames[ basename( $file ) ] ) ) {
					wp_delete_file( $file );
				}
			}
		}

		// 4b. Invalidate page transients for every slug touched by the swap.
		// Page transients are md5-keyed and would otherwise keep serving
		// stale payloads — or payloads for pages that no longer exist —
		// until their TTL expires. Promoted slugs are known exactly; orphaned
		// filenames are reversed best-effort (the slug<->filename mapping is
		// lossy in reverse, but a wrong-key delete is a harmless cache miss).
		if ( isset( $manifest['slug_map'] ) && is_array( $manifest['slug_map'] ) ) {
			foreach ( array_keys( $manifest['slug_map'] ) as $slug ) {
				delete_transient( self::TRANSIENT_PREFIX . 'p_' . md5( (string) $slug ) );
			}
		}
		if ( ! empty( $existing ) ) {
			foreach ( $existing as $file ) {
				$basename = basename( $file );
				if ( ! empty( $valid_filenames[ $basename ] ) ) {
					continue;
				}
				$orphan_slug = preg_replace( '/\.json$/', '', $basename );
				delete_transient( self::TRANSIENT_PREFIX . 'p_' . md5( str_replace( '--', '/', (string) $orphan_slug ) ) );
			}
		}

		// 5. Write manifest + search-index into live (and refresh transients).
		$this->write_json( 'manifest.json', $manifest );
		set_transient( self::TRANSIENT_PREFIX . 'manifest', $manifest, self::TRANSIENT_TTL );

		if ( is_array( $search_index ) ) {
			$this->write_json( 'search-index.json', $search_index );
			set_transient( self::TRANSIENT_PREFIX . 'search', $search_index, self::TRANSIENT_TTL );
		}

		if ( is_array( $search_bundle ) ) {
			$this->write_json( 'search-bundle.json', $search_bundle );
			set_transient( self::TRANSIENT_PREFIX . 'search_bundle', $search_bundle, self::TRANSIENT_TTL );
		} else {
			delete_transient( self::TRANSIENT_PREFIX . 'search_bundle' );
			$stale_bundle = $live . DIRECTORY_SEPARATOR . 'search-bundle.json';
			if ( file_exists( $stale_bundle ) ) {
				wp_delete_file( $stale_bundle );
			}
		}

		// 5b. Remove stale llms.txt variants so the next request regenerates
		// them for the new cache_version.
		$stale_llms = glob( $live . '/llms*.txt' );
		if ( ! empty( $stale_llms ) ) {
			foreach ( $stale_llms as $stale_file ) {
				wp_delete_file( $stale_file );
			}
		}

		// 6. Tear down staging.
		$this->rm_rf( $staging );

		return true;
	}

	/**
	 * Filesystem-safe cache suffix for a visibility signature.
	 *
	 * Public returns an empty suffix so the historic filenames and transient
	 * keys remain byte-for-byte compatible.
	 *
	 * @since 0.6.0
	 *
	 * @param string $signature Visibility signature.
	 * @return string
	 */
	private function signature_suffix( $signature ) {
		if ( class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ) {
			return NV_oOS_Docs_Hub_Visibility::cache_suffix( $signature );
		}
		$signature = (string) $signature;
		if ( '' === $signature || 'public' === $signature ) {
			return '';
		}
		$safe = trim( (string) preg_replace( '/[^A-Za-z0-9-]+/', '-', str_replace( ':', '-', $signature ) ), '-' );
		return '' === $safe ? '-private' : '-' . $safe;
	}

	/**
	 * Read and decode a JSON file by absolute path.
	 *
	 * @since 1.2.0
	 *
	 * @param string $path Absolute file path.
	 * @return array|false
	 */
	private function read_path( $path ) {
		if ( ! file_exists( $path ) ) {
			return false;
		}
		$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $contents ) {
			return false;
		}
		$decoded = json_decode( $contents, true );
		return is_array( $decoded ) ? $decoded : false;
	}

	/**
	 * Recursively remove a directory.
	 *
	 * @since 1.2.0
	 *
	 * @param string $dir Absolute directory path.
	 * @return void
	 */
	private function rm_rf( $dir ) {
		if ( is_link( $dir ) ) {
			// Delete the link itself — never follow it into its target.
			wp_delete_file( $dir );
			return;
		}
		if ( ! is_dir( $dir ) ) {
			return;
		}

		// Containment guard: resolve the path and refuse to recurse into
		// anything outside the plugin cache directory. A symlinked
		// sub-directory must not redirect deletion elsewhere on disk.
		$cache_root = realpath( $this->get_live_dir() );
		$real_dir   = realpath( $dir );
		if ( false === $cache_root || false === $real_dir ) {
			return;
		}
		if ( $real_dir !== $cache_root && 0 !== strpos( $real_dir, $cache_root . DIRECTORY_SEPARATOR ) ) {
			return;
		}

		$entries = array_diff( scandir( $real_dir ), array( '.', '..' ) );
		foreach ( $entries as $entry ) {
			$path = $real_dir . DIRECTORY_SEPARATOR . $entry;
			if ( is_link( $path ) ) {
				// Delete the link itself — never follow it into its target.
				wp_delete_file( $path );
			} elseif ( is_dir( $path ) ) {
				$this->rm_rf( $path );
			} else {
				wp_delete_file( $path );
			}
		}
		// rmdir is intentionally suppressed — non-empty corner cases shouldn't fatal.
		@rmdir( $real_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- no WP API for rmdir; suppressed, non-empty dirs fall through.
	}

	/**
	 * Read and decode a JSON file from the cache directory.
	 *
	 * @since 1.0.0
	 *
	 * @param string $relative_path Path relative to cache directory.
	 * @return array|false
	 */
	private function read_json( $relative_path ) {
		$dir = $this->get_upload_dir();
		if ( ! $dir ) {
			return false;
		}

		$file = $dir . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $relative_path );

		if ( ! file_exists( $file ) ) {
			return false;
		}

		$contents = file_get_contents( $file );  // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $contents ) {
			return false;
		}

		$decoded = json_decode( $contents, true );
		if ( ! is_array( $decoded ) ) {
			return false;
		}

		return $decoded;
	}

	/**
	 * Encode data as JSON and write to a cache file.
	 *
	 * @since 1.0.0
	 *
	 * @param string $relative_path Path relative to cache directory.
	 * @param array  $data          Data to encode.
	 * @return bool
	 */
	private function write_json( $relative_path, $data ) {
		$dir = $this->get_upload_dir();
		if ( ! $dir ) {
			return false;
		}

		$file     = $dir . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $relative_path );
		$file_dir = dirname( $file );

		if ( ! wp_mkdir_p( $file_dir ) ) {
			return false;
		}

		$encoded = wp_json_encode( $data );
		if ( false === $encoded ) {
			return false;
		}

		$result = file_put_contents( $file, $encoded );  // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		return false !== $result;
	}
}
