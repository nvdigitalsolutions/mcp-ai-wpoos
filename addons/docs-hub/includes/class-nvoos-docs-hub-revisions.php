<?php
/**
 * NV oOS Docs Hub — Revisions store.
 *
 * File-based revision snapshots that live next to the uploads content folder
 * in `wp-content/uploads/nvoos-docs-hub/revisions/` (removed by uninstall
 * together with the plugin uploads directory). Every editor save, rename and
 * restore snapshots the full original file (frontmatter included) before it
 * is changed.
 *
 * Layout: `revisions/{slug-safe}-{md5-8}/{id}.md` plus `{id}.json` metadata
 * (`id`, `slug`, `created_at`, `timestamp`, `user_id`, `message`, `bytes`).
 * Revision IDs look like `20261218T201530Z-u12-ab12cd`.
 *
 * Safety: slugs and IDs are validated against strict regexes, the revisions
 * directory and per-slug directories are never used through symlinks, every
 * write is atomic, and files are capped at 2 MB.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.12.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Revision snapshots: snapshot, list, get, diff, restore, prune.
 *
 * @since 0.12.0
 */
class NV_oOS_Docs_Hub_Revisions {

	/**
	 * Default number of revisions kept per page.
	 *
	 * @var int
	 */
	const DEFAULT_MAX = 20;

	/**
	 * Minimum revisions kept per page.
	 *
	 * @var int
	 */
	const MIN_MAX = 1;

	/**
	 * Maximum revisions kept per page.
	 *
	 * @var int
	 */
	const MAX_MAX = 100;

	/**
	 * Maximum revision content size in bytes (2 MB).
	 *
	 * @var int
	 */
	const MAX_CONTENT_BYTES = 2097152;

	/**
	 * Maximum combined line count for the LCS diff; larger diffs use a naive
	 * truncated fallback instead of allocating a large DP table.
	 *
	 * @var int
	 */
	const MAX_DIFF_LINES = 1200;

	/**
	 * Maximum DP table cells (old lines × new lines) for the LCS diff.
	 *
	 * @var int
	 */
	const MAX_DIFF_CELLS = 250000;

	/**
	 * Maximum change entries returned by diff().
	 *
	 * @var int
	 */
	const MAX_DIFF_CHANGES = 2000;

	/**
	 * Revision ID pattern.
	 *
	 * @var string
	 */
	const ID_PATTERN = '/^[0-9]{8}T[0-9]{6}Z-u[0-9]+-[a-f0-9]{6}$/';

	/**
	 * Maximum revisions kept per page (settings, clamped 1–100).
	 *
	 * @since 0.12.0
	 *
	 * @param array|null $settings Optional settings.
	 * @return int
	 */
	public static function max_revisions( $settings = null ) {
		$settings = null === $settings ? NV_oOS_Docs_Hub_Plugin::get_settings() : $settings;
		$max      = isset( $settings['revisions_max'] ) ? (int) $settings['revisions_max'] : self::DEFAULT_MAX;
		if ( $max < self::MIN_MAX ) {
			$max = self::DEFAULT_MAX;
		}
		$max = max( self::MIN_MAX, min( self::MAX_MAX, $max ) );

		/**
		 * Filter the maximum number of revisions kept per page.
		 *
		 * @since 0.12.0
		 *
		 * @param int   $max      Maximum revisions.
		 * @param array $settings Plugin settings.
		 */
		return (int) apply_filters( 'nvoos_docs_hub_revisions_max', $max, $settings );
	}

	/**
	 * Absolute path to the revisions root directory.
	 *
	 * @since 0.12.0
	 *
	 * @return string
	 */
	public static function revisions_root() {
		$uploads = wp_upload_dir();
		$base    = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : '';
		if ( '' === $base ) {
			return '';
		}
		return rtrim( $base, '/\\' ) . '/nvoos-docs-hub/revisions';
	}

	/**
	 * Create a revision snapshot of a full file content.
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug     Page slug.
	 * @param string $content  Full file content (frontmatter included).
	 * @param int    $user_id  WordPress user ID.
	 * @param string $message  Optional revision message (≤ 200 chars).
	 * @return string|WP_Error Revision ID or error.
	 */
	public static function snapshot( $slug, $content, $user_id = 0, $message = '' ) {
		$slug = self::normalize_slug( $slug );
		if ( is_wp_error( $slug ) ) {
			return $slug;
		}

		$content = (string) $content;
		if ( strlen( $content ) > self::MAX_CONTENT_BYTES ) {
			return new WP_Error(
				'too_large',
				__( 'The revision snapshot is larger than the 2 MB limit.', 'nvoos-docs-hub' ),
				array( 'status' => 413 )
			);
		}

		$dir = self::slug_dir( $slug, true );
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}

		$user_id = max( 0, (int) $user_id );
		$id      = self::new_id( $user_id );
		$time    = time();

		$written = self::write_atomic( $dir . '/' . $id . '.md', $content );
		if ( is_wp_error( $written ) ) {
			return $written;
		}

		$meta = array(
			'id'         => $id,
			'slug'       => $slug,
			'created_at' => gmdate( 'c', $time ),
			'timestamp'  => $time,
			'user_id'    => $user_id,
			'message'    => trim( substr( sanitize_text_field( (string) $message ), 0, 200 ) ),
			'bytes'      => strlen( $content ),
		);

		$meta_written = self::write_atomic( $dir . '/' . $id . '.json', (string) wp_json_encode( $meta ) );
		if ( is_wp_error( $meta_written ) ) {
			wp_delete_file( $dir . '/' . $id . '.md' );
			return $meta_written;
		}

		self::prune( $slug );

		return $id;
	}

	/**
	 * List revisions for a page, newest first.
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug Page slug.
	 * @return array<int,array> Entries: `{ id, created_at, timestamp, user_id, author_name, message, bytes }`.
	 */
	public static function list_for( $slug ) {
		$slug = self::normalize_slug( $slug );
		if ( is_wp_error( $slug ) ) {
			return array();
		}
		$dir = self::slug_dir( $slug, false );
		if ( is_wp_error( $dir ) || ! is_dir( $dir ) || is_link( $dir ) ) {
			return array();
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_scandir -- local revisions directory.
		$files = @scandir( $dir );
		if ( ! is_array( $files ) ) {
			return array();
		}

		$entries = array();
		foreach ( $files as $file ) {
			if ( '.json' !== substr( $file, -5 ) ) {
				continue;
			}
			$id = substr( $file, 0, -5 );
			if ( ! preg_match( self::ID_PATTERN, $id ) ) {
				continue;
			}
			if ( ! is_file( $dir . '/' . $id . '.md' ) ) {
				continue;
			}
			$meta      = self::read_meta( $dir, $id );
			$ts        = isset( $meta['timestamp'] ) ? (int) $meta['timestamp'] : 0;
			$entries[] = array(
				'id'          => $id,
				'created_at'  => isset( $meta['created_at'] ) && '' !== (string) $meta['created_at'] ? (string) $meta['created_at'] : gmdate( 'c', $ts ),
				'timestamp'   => $ts,
				'user_id'     => isset( $meta['user_id'] ) ? (int) $meta['user_id'] : 0,
				'author_name' => self::author_name( isset( $meta['user_id'] ) ? (int) $meta['user_id'] : 0 ),
				'message'     => isset( $meta['message'] ) ? (string) $meta['message'] : '',
				'bytes'       => isset( $meta['bytes'] ) ? (int) $meta['bytes'] : (int) filesize( $dir . '/' . $id . '.md' ),
			);
		}

		usort(
			$entries,
			static function ( $a, $b ) {
				if ( $a['timestamp'] !== $b['timestamp'] ) {
					return $b['timestamp'] <=> $a['timestamp'];
				}
				return strcmp( $b['id'], $a['id'] );
			}
		);

		return $entries;
	}

	/**
	 * Fetch one revision (full content + metadata).
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug Page slug.
	 * @param string $id   Revision ID.
	 * @return array|WP_Error `{ id, content, meta }`.
	 */
	public static function get( $slug, $id ) {
		$slug = self::normalize_slug( $slug );
		if ( is_wp_error( $slug ) ) {
			return $slug;
		}
		if ( ! is_string( $id ) || ! preg_match( self::ID_PATTERN, $id ) ) {
			return new WP_Error(
				'not_found',
				__( 'Revision not found.', 'nvoos-docs-hub' ),
				array( 'status' => 404 )
			);
		}
		$dir = self::slug_dir( $slug, false );
		if ( is_wp_error( $dir ) ) {
			return new WP_Error(
				'not_found',
				__( 'Revision not found.', 'nvoos-docs-hub' ),
				array( 'status' => 404 )
			);
		}
		$file = $dir . '/' . $id . '.md';
		if ( is_link( $file ) || ! is_file( $file ) ) {
			return new WP_Error(
				'not_found',
				__( 'Revision not found.', 'nvoos-docs-hub' ),
				array( 'status' => 404 )
			);
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local revision file.
		$content = file_get_contents( $file );
		if ( false === $content ) {
			return new WP_Error(
				'not_found',
				__( 'Revision not found.', 'nvoos-docs-hub' ),
				array( 'status' => 404 )
			);
		}
		return array(
			'id'      => $id,
			'content' => $content,
			'meta'    => self::read_meta( $dir, $id ),
		);
	}

	/**
	 * Line-based diff between two revisions or a revision and the current file.
	 *
	 * Either endpoint may be the literal string `current`.
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug Page slug.
	 * @param string $from Source endpoint (`current` or revision ID).
	 * @param string $to   Target endpoint (`current` or revision ID).
	 * @return array|WP_Error `{ slug, from, to, changes, added, removed, truncated }`.
	 */
	public static function diff( $slug, $from, $to ) {
		$slug = self::normalize_slug( $slug );
		if ( is_wp_error( $slug ) ) {
			return $slug;
		}

		$from_content = self::endpoint_content( $slug, (string) $from );
		if ( is_wp_error( $from_content ) ) {
			return $from_content;
		}
		$to_content = self::endpoint_content( $slug, (string) $to );
		if ( is_wp_error( $to_content ) ) {
			return $to_content;
		}

		$old = self::to_lines( $from_content );
		$new = self::to_lines( $to_content );

		$result         = self::compute_diff( $old, $new );
		$result['slug'] = $slug;
		$result['from'] = (string) $from;
		$result['to']   = (string) $to;
		return $result;
	}

	/**
	 * Restore a revision: snapshot the current content, then write the
	 * revision content back to the page file.
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug Page slug.
	 * @param string $id   Revision ID.
	 * @param array  $args Optional: `user_id`, `message`.
	 * @return array|WP_Error `{ slug, revision, backup_revision, relative_path, bytes }`.
	 */
	public static function restore( $slug, $id, $args = array() ) {
		$slug = self::normalize_slug( $slug );
		if ( is_wp_error( $slug ) ) {
			return $slug;
		}

		$revision = self::get( $slug, $id );
		if ( is_wp_error( $revision ) ) {
			return $revision;
		}

		if ( ! class_exists( 'NV_oOS_Docs_Hub_Writer' ) ) {
			return new WP_Error(
				'editor_unavailable',
				__( 'The documentation writer is not available.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}

		$page = NV_oOS_Docs_Hub_Writer::get_page( $slug );
		if ( is_wp_error( $page ) ) {
			return $page;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file inside the uploads content root.
		$current_raw = file_get_contents( $page['path'] );
		if ( false === $current_raw ) {
			return new WP_Error(
				'read_failed',
				__( 'The documentation file could not be read.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}

		$user_id = isset( $args['user_id'] ) ? (int) $args['user_id'] : get_current_user_id();
		$message = isset( $args['message'] ) && '' !== (string) $args['message']
			? (string) $args['message']
			: sprintf( 'Before restoring revision %s', $id );

		$backup_id = self::snapshot( $slug, $current_raw, $user_id, $message );
		if ( is_wp_error( $backup_id ) ) {
			return $backup_id;
		}

		$written = NV_oOS_Docs_Hub_Writer::write_full_file( $slug, $revision['content'] );
		if ( is_wp_error( $written ) ) {
			return $written;
		}

		if ( class_exists( 'NV_oOS_Docs_Hub_Edit_Log' ) ) {
			NV_oOS_Docs_Hub_Edit_Log::record(
				'restore',
				$slug,
				$user_id,
				array(
					'revision' => $id,
					'message'  => isset( $args['message'] ) ? (string) $args['message'] : '',
				)
			);
		}

		return array(
			'slug'            => $slug,
			'revision'        => $id,
			'backup_revision' => (string) $backup_id,
			'relative_path'   => $page['relative_path'],
			'bytes'           => (int) $written['bytes'],
		);
	}

	/**
	 * Prune revisions beyond the configured maximum (oldest removed first).
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug Page slug.
	 * @return int Number of revisions deleted.
	 */
	public static function prune( $slug ) {
		$slug = self::normalize_slug( $slug );
		if ( is_wp_error( $slug ) ) {
			return 0;
		}
		$dir = self::slug_dir( $slug, false );
		if ( is_wp_error( $dir ) || ! is_dir( $dir ) ) {
			return 0;
		}
		$max     = self::max_revisions();
		$entries = self::list_for( $slug );
		if ( count( $entries ) <= $max ) {
			return 0;
		}
		$deleted = 0;
		foreach ( array_slice( $entries, $max ) as $entry ) {
			$id = (string) $entry['id'];
			if ( ! preg_match( self::ID_PATTERN, $id ) ) {
				continue;
			}
			$md = $dir . '/' . $id . '.md';
			$js = $dir . '/' . $id . '.json';
			if ( is_file( $md ) && ! is_link( $md ) ) {
				wp_delete_file( $md );
				++$deleted;
			}
			if ( is_file( $js ) && ! is_link( $js ) ) {
				wp_delete_file( $js );
			}
		}
		return $deleted;
	}

	/**
	 * Move the revision history of one slug to another (used on rename).
	 *
	 * @since 0.12.0
	 *
	 * @param string $old_slug Old slug.
	 * @param string $new_slug New slug.
	 * @return bool True when a directory was moved.
	 */
	public static function move_slug( $old_slug, $new_slug ) {
		$old_slug = self::normalize_slug( $old_slug );
		$new_slug = self::normalize_slug( $new_slug );
		if ( is_wp_error( $old_slug ) || is_wp_error( $new_slug ) ) {
			return false;
		}
		$old_dir = self::slug_dir( $old_slug, false );
		$new_dir = self::slug_dir( $new_slug, false );
		if ( is_wp_error( $old_dir ) || is_wp_error( $new_dir ) ) {
			return false;
		}
		if ( ! is_dir( $old_dir ) || is_link( $old_dir ) || file_exists( $new_dir ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename,WordPress.PHP.NoSilencedErrors.Discouraged -- same-filesystem directory move inside the plugin revisions folder.
		if ( ! @rename( $old_dir, $new_dir ) ) {
			return false;
		}

		// Update the stored slug in each metadata file.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_scandir -- local revisions directory.
		$files = @scandir( $new_dir );
		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				if ( '.json' !== substr( $file, -5 ) ) {
					continue;
				}
				$path = $new_dir . '/' . $file;
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- local revision metadata.
				$meta = json_decode( (string) @file_get_contents( $path ), true );
				if ( is_array( $meta ) ) {
					$meta['slug'] = $new_slug;
					self::write_atomic( $path, (string) wp_json_encode( $meta ) );
				}
			}
		}
		return true;
	}

	/**
	 * Delete every stored revision (uninstall helper / tests).
	 *
	 * @since 0.12.0
	 *
	 * @return void
	 */
	public static function delete_all() {
		$root = self::revisions_root();
		if ( '' === $root || ! is_dir( $root ) ) {
			return;
		}
		if ( is_link( $root ) ) {
			wp_delete_file( $root );
			return;
		}
		$real_root = realpath( $root );
		if ( false === $real_root ) {
			return;
		}
		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $real_root, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach ( $iterator as $item ) {
				if ( $item->isLink() ) {
					wp_delete_file( $item->getPathname() );
				} elseif ( $item->isDir() ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- local revisions directory cleanup.
					@rmdir( $item->getPathname() );
				} else {
					wp_delete_file( $item->getPathname() );
				}
			}
		} catch ( Throwable $e ) {
			unset( $e );
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir,WordPress.PHP.NoSilencedErrors.Discouraged -- local revisions root cleanup.
		@rmdir( $real_root );
	}

	// Internals.

	/**
	 * Validate and normalize a slug for revision storage.
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug Slug.
	 * @return string|WP_Error
	 */
	private static function normalize_slug( $slug ) {
		$slug = str_replace( '\\', '/', trim( (string) $slug ) );
		$slug = trim( $slug, '/' );
		if ( '' === $slug || strlen( $slug ) > 200 || false !== strpos( $slug, '..' ) || false !== strpos( $slug, '//' ) || ! preg_match( '#^[a-z0-9_\-\/]+$#', $slug ) ) {
			return new WP_Error(
				'invalid_slug',
				__( 'The page slug is not valid.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}
		return $slug;
	}

	/**
	 * Directory for one slug's revisions.
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug   Validated slug.
	 * @param bool   $create Whether to create the directory.
	 * @return string|WP_Error
	 */
	private static function slug_dir( $slug, $create ) {
		$root = self::revisions_root();
		if ( '' === $root ) {
			return new WP_Error(
				'revisions_unavailable',
				__( 'The revisions folder is not available.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}
		if ( is_link( $root ) ) {
			return new WP_Error(
				'invalid_path',
				__( 'The revisions folder is not usable.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}
		if ( $create ) {
			if ( ! is_dir( $root ) ) {
				$uploads = wp_upload_dir();
				$base    = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : '';
				$parent  = $base . '/nvoos-docs-hub';
				if ( is_link( $parent ) || ! wp_mkdir_p( $root ) ) {
					return new WP_Error(
						'revisions_unavailable',
						__( 'The revisions folder could not be created.', 'nvoos-docs-hub' ),
						array( 'status' => 500 )
					);
				}
			}
		} elseif ( ! is_dir( $root ) ) {
			return new WP_Error(
				'not_found',
				__( 'Revision not found.', 'nvoos-docs-hub' ),
				array( 'status' => 404 )
			);
		}
		if ( is_link( $root ) ) {
			return new WP_Error(
				'invalid_path',
				__( 'The revisions folder is not usable.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}

		$dir = $root . '/' . str_replace( '/', '__', $slug ) . '-' . substr( md5( $slug ), 0, 8 );
		if ( is_link( $dir ) ) {
			return new WP_Error(
				'invalid_path',
				__( 'The revisions folder is not usable.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}
		if ( $create && ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return new WP_Error(
				'revisions_unavailable',
				__( 'The revisions folder could not be created.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}
		return $dir;
	}

	/**
	 * Generate a new revision ID.
	 *
	 * @since 0.12.0
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private static function new_id( $user_id ) {
		$random = substr( md5( uniqid( '', true ) . wp_generate_password( 12, false ) ), 0, 6 );
		return gmdate( 'Ymd\THis\Z' ) . '-u' . max( 0, (int) $user_id ) . '-' . $random;
	}

	/**
	 * Read a revision's metadata JSON.
	 *
	 * @since 0.12.0
	 *
	 * @param string $dir Revision directory.
	 * @param string $id  Revision ID.
	 * @return array
	 */
	private static function read_meta( $dir, $id ) {
		$path = $dir . '/' . $id . '.json';
		$meta = array();
		if ( is_file( $path ) && ! is_link( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- local revision metadata.
			$decoded = json_decode( (string) @file_get_contents( $path ), true );
			if ( is_array( $decoded ) ) {
				$meta = $decoded;
			}
		}
		if ( ! isset( $meta['timestamp'] ) ) {
			// Fall back to parsing the ID timestamp.
			if ( preg_match( '/^([0-9]{4})([0-9]{2})([0-9]{2})T([0-9]{2})([0-9]{2})([0-9]{2})Z/', $id, $m ) ) {
				$ts                 = gmmktime( (int) $m[4], (int) $m[5], (int) $m[6], (int) $m[2], (int) $m[3], (int) $m[1] );
				$meta['timestamp']  = (int) $ts;
				$meta['created_at'] = gmdate( 'c', (int) $ts );
			}
		}
		return $meta;
	}

	/**
	 * Resolve a diff endpoint (`current` or a revision ID) to content.
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug     Validated slug.
	 * @param string $endpoint `current` or revision ID.
	 * @return string|WP_Error
	 */
	private static function endpoint_content( $slug, $endpoint ) {
		if ( 'current' === $endpoint ) {
			if ( ! class_exists( 'NV_oOS_Docs_Hub_Writer' ) ) {
				return new WP_Error(
					'editor_unavailable',
					__( 'The documentation writer is not available.', 'nvoos-docs-hub' ),
					array( 'status' => 500 )
				);
			}
			$page = NV_oOS_Docs_Hub_Writer::get_page( $slug );
			if ( is_wp_error( $page ) ) {
				return $page;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file inside the uploads content root.
			$content = file_get_contents( $page['path'] );
			if ( false === $content ) {
				return new WP_Error(
					'read_failed',
					__( 'The documentation file could not be read.', 'nvoos-docs-hub' ),
					array( 'status' => 500 )
				);
			}
			return $content;
		}
		$revision = self::get( $slug, $endpoint );
		if ( is_wp_error( $revision ) ) {
			return $revision;
		}
		return (string) $revision['content'];
	}

	/**
	 * Split content into normalized lines.
	 *
	 * @since 0.12.0
	 *
	 * @param string $content Content.
	 * @return string[]
	 */
	private static function to_lines( $content ) {
		$content = str_replace( array( "\r\n", "\r" ), "\n", (string) $content );
		$content = rtrim( $content, "\n" );
		if ( '' === $content ) {
			return array();
		}
		return explode( "\n", $content );
	}

	/**
	 * Compute a bounded line diff (LCS when small enough, naive fallback otherwise).
	 *
	 * @since 0.12.0
	 *
	 * @param string[] $old Old lines.
	 * @param string[] $new New lines.
	 * @return array{changes:array,added:int,removed:int,truncated:bool}
	 */
	private static function compute_diff( $old, $new ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.newFound -- Old/new diff pair.
		$old_count = count( $old );
		$new_count = count( $new );

		if ( 0 === $old_count && 0 === $new_count ) {
			return array(
				'changes'   => array(),
				'added'     => 0,
				'removed'   => 0,
				'truncated' => false,
			);
		}

		if ( ( $old_count + $new_count ) > self::MAX_DIFF_LINES || ( $old_count * $new_count ) > self::MAX_DIFF_CELLS ) {
			$changes = array();
			$limit   = self::MAX_DIFF_CHANGES;
			foreach ( $old as $i => $line ) {
				if ( count( $changes ) >= $limit ) {
					break;
				}
				$changes[] = array(
					'type'     => 'removed',
					'line'     => (string) $line,
					'old_line' => $i + 1,
					'new_line' => null,
				);
			}
			foreach ( $new as $j => $line ) {
				if ( count( $changes ) >= $limit ) {
					break;
				}
				$changes[] = array(
					'type'     => 'added',
					'line'     => (string) $line,
					'old_line' => null,
					'new_line' => $j + 1,
				);
			}
			return array(
				'changes'   => $changes,
				'added'     => $new_count,
				'removed'   => $old_count,
				'truncated' => true,
			);
		}

		// Classic LCS table (bounded by MAX_DIFF_CELLS).
		$lcs = array();
		for ( $i = 0; $i <= $old_count; $i++ ) {
			$lcs[ $i ] = array_fill( 0, $new_count + 1, 0 );
		}
		for ( $i = $old_count - 1; $i >= 0; $i-- ) {
			for ( $j = $new_count - 1; $j >= 0; $j-- ) {
				if ( $old[ $i ] === $new[ $j ] ) {
					$lcs[ $i ][ $j ] = $lcs[ $i + 1 ][ $j + 1 ] + 1;
				} else {
					$lcs[ $i ][ $j ] = max( $lcs[ $i + 1 ][ $j ], $lcs[ $i ][ $j + 1 ] );
				}
			}
		}

		$changes   = array();
		$truncated = false;
		$i         = 0;
		$j         = 0;
		while ( $i < $old_count || $j < $new_count ) {
			if ( count( $changes ) >= self::MAX_DIFF_CHANGES ) {
				$truncated = true;
				break;
			}
			if ( $i < $old_count && $j < $new_count && $old[ $i ] === $new[ $j ] ) {
				$changes[] = array(
					'type'     => 'equal',
					'line'     => (string) $old[ $i ],
					'old_line' => $i + 1,
					'new_line' => $j + 1,
				);
				++$i;
				++$j;
			} elseif ( $j < $new_count && ( $i >= $old_count || $lcs[ $i ][ $j + 1 ] >= $lcs[ $i + 1 ][ $j ] ) ) {
				$changes[] = array(
					'type'     => 'added',
					'line'     => (string) $new[ $j ],
					'old_line' => null,
					'new_line' => $j + 1,
				);
				++$j;
			} else {
				$changes[] = array(
					'type'     => 'removed',
					'line'     => (string) $old[ $i ],
					'old_line' => $i + 1,
					'new_line' => null,
				);
				++$i;
			}
		}

		$added   = 0;
		$removed = 0;
		foreach ( $changes as $change ) {
			if ( 'added' === $change['type'] ) {
				++$added;
			} elseif ( 'removed' === $change['type'] ) {
				++$removed;
			}
		}
		if ( $truncated ) {
			// Count the remaining lines not included in the truncated output.
			$added   = max( $added, $new_count - $j );
			$removed = max( $removed, $old_count - $i );
		}

		return array(
			'changes'   => $changes,
			'added'     => (int) $added,
			'removed'   => (int) $removed,
			'truncated' => (bool) $truncated,
		);
	}

	/**
	 * Display name of a revision author.
	 *
	 * @since 0.12.0
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private static function author_name( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return '';
		}
		$user = get_userdata( $user_id );
		if ( is_object( $user ) && isset( $user->display_name ) ) {
			return (string) $user->display_name;
		}
		return '';
	}

	/**
	 * Write a file atomically inside a revisions directory.
	 *
	 * @since 0.12.0
	 *
	 * @param string $path     Full path.
	 * @param string $contents Contents.
	 * @return array|WP_Error `{ bytes }`.
	 */
	private static function write_atomic( $path, $contents ) {
		if ( is_link( $path ) ) {
			return new WP_Error(
				'invalid_path',
				__( 'The revision path is not usable.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}
		$dir = dirname( $path );
		$tmp = $dir . '/.tmp-' . wp_generate_password( 12, false );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- atomic write via temp file + rename.
		$bytes = @file_put_contents( $tmp, $contents, LOCK_EX );
		if ( false === $bytes || strlen( $contents ) !== $bytes ) {
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			return new WP_Error(
				'write_failed',
				__( 'The revision could not be written.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename,WordPress.PHP.NoSilencedErrors.Discouraged -- atomic replace on the same filesystem.
		if ( ! @rename( $tmp, $path ) ) {
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			return new WP_Error(
				'write_failed',
				__( 'The revision could not be written.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}
		return array( 'bytes' => (int) $bytes );
	}
}
