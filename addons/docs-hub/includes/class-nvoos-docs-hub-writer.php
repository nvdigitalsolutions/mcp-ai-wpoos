<?php
/**
 * NV oOS Docs Hub — Safe documentation writer.
 *
 * Handles capability mapping (`nvoos_docs_edit` → filterable WordPress
 * capability, default `manage_options`), the editable-source allowlist
 * (uploaded docs only by default) and all filesystem mutations for the
 * admin Docs Editor: create, update, rename, read and list.
 *
 * Safety invariants:
 *   - every path is validated (lowercase segments, `.md` only, no `..`,
 *     max depth 6, max length 200) and resolved inside the uploads content
 *     root with a symlink check on every existing path segment;
 *   - writes are atomic (temp file in the same directory + rename) and
 *     capped at 1 MB;
 *   - an existing page is only editable when its manifest source is in the
 *     editable-sources allowlist (`uploads` only in this version);
 *   - every failure returns a WP_Error with a status and a machine code.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.12.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Safe writer + capability helpers for the Docs Editor.
 *
 * @since 0.12.0
 */
class NV_oOS_Docs_Hub_Writer {

	/**
	 * Capability checked for editor access (mapped via map_meta_cap).
	 *
	 * @var string
	 */
	const CAPABILITY = 'nvoos_docs_edit';

	/**
	 * Admin page slug of the Docs Editor screen.
	 *
	 * @var string
	 */
	const EDITOR_PAGE_SLUG = 'nvoos-docs-hub-editor';

	/**
	 * Maximum document size in bytes (1 MB).
	 *
	 * @var int
	 */
	const MAX_FILE_BYTES = 1048576;

	/**
	 * Maximum relative path length in characters.
	 *
	 * @var int
	 */
	const MAX_PATH_LENGTH = 200;

	/**
	 * Maximum directory depth below the content root.
	 *
	 * @var int
	 */
	const MAX_DEPTH = 6;

	/**
	 * Maximum number of files scanned when listing editable pages.
	 *
	 * @var int
	 */
	const MAX_LIST_FILES = 5000;

	/**
	 * Register hooks (capability mapping).
	 *
	 * @since 0.12.0
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'map_meta_cap', array( __CLASS__, 'map_meta_cap' ), 10, 4 );
	}

	/**
	 * Map the `nvoos_docs_edit` capability to a real WordPress capability.
	 *
	 * The mapped capability defaults to `manage_options` and can be changed
	 * with the `nvoos_docs_hub_edit_capability` filter (e.g. return
	 * `edit_posts` or a custom role capability for a docs team).
	 *
	 * @since 0.12.0
	 *
	 * @param string[] $caps    Required primitive capabilities.
	 * @param string   $cap     Requested capability.
	 * @param int      $user_id User ID.
	 * @param array    $args    Additional arguments.
	 * @return string[]
	 */
	public static function map_meta_cap( $caps, $cap, $user_id, $args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- WP filter signature.
		if ( self::CAPABILITY !== $cap ) {
			return $caps;
		}
		$mapped = self::mapped_capability();
		if ( '' === $mapped ) {
			return $caps;
		}
		return array( $mapped );
	}

	/**
	 * WordPress capability that grants documentation editing.
	 *
	 * @since 0.12.0
	 *
	 * @return string
	 */
	public static function mapped_capability() {
		return (string) apply_filters( 'nvoos_docs_hub_edit_capability', 'manage_options' );
	}

	/**
	 * Whether the current user can edit documentation.
	 *
	 * @since 0.12.0
	 *
	 * @return bool
	 */
	public static function can_edit() {
		return current_user_can( self::CAPABILITY );
	}

	/**
	 * Whether the Docs Editor feature is enabled in settings.
	 *
	 * @since 0.12.0
	 *
	 * @param array|null $settings Optional settings.
	 * @return bool
	 */
	public static function is_enabled( $settings = null ) {
		$settings = null === $settings ? NV_oOS_Docs_Hub_Plugin::get_settings() : $settings;
		return ! empty( $settings['editor_enabled'] );
	}

	/**
	 * Editable source identifiers.
	 *
	 * Only the uploads content source is writable in this version; the
	 * setting and the `nvoos_docs_hub_editable_sources` filter are
	 * intersected with `['uploads']` so a misconfiguration can never make a
	 * read-only source (base plugin, addons, repo root, .context, remote
	 * repositories) writable.
	 *
	 * @since 0.12.0
	 *
	 * @param array|null $settings Optional settings.
	 * @return string[]
	 */
	public static function editable_sources( $settings = null ) {
		$settings = null === $settings ? NV_oOS_Docs_Hub_Plugin::get_settings() : $settings;
		$raw      = isset( $settings['editor_editable_sources'] ) && is_array( $settings['editor_editable_sources'] )
			? $settings['editor_editable_sources']
			: array( 'uploads' );
		$sources  = array_values( array_intersect( array( 'uploads' ), array_map( 'strval', $raw ) ) );

		/**
		 * Filter the sources editable through the Docs Editor.
		 *
		 * The result is always intersected with the writable allowlist
		 * (`uploads`) so read-only sources can never become editable.
		 *
		 * @since 0.12.0
		 *
		 * @param string[] $sources Editable source identifiers.
		 */
		$sources = (array) apply_filters( 'nvoos_docs_hub_editable_sources', $sources );
		return array_values( array_intersect( array( 'uploads' ), array_map( 'strval', $sources ) ) );
	}

	/**
	 * Whether a source identifier is editable.
	 *
	 * @since 0.12.0
	 *
	 * @param string     $source   Source identifier (uploads, base, addons, root, context, remote).
	 * @param array|null $settings Optional settings.
	 * @return bool
	 */
	public static function source_is_editable( $source, $settings = null ) {
		return in_array( (string) $source, self::editable_sources( $settings ), true );
	}

	/**
	 * Absolute path to the uploads content root (realpath), or '' when unavailable.
	 *
	 * @since 0.12.0
	 *
	 * @return string
	 */
	public static function allowed_root() {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Plugin' ) ) {
			return '';
		}
		$dir = NV_oOS_Docs_Hub_Plugin::uploads_docs_dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		$real = realpath( $dir );
		return false === $real ? '' : $real;
	}

	/**
	 * Admin editor URL for a page slug.
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug Optional page slug.
	 * @return string
	 */
	public static function editor_url( $slug = '' ) {
		$url = admin_url( 'options-general.php?page=' . self::EDITOR_PAGE_SLUG );
		if ( '' !== (string) $slug ) {
			$url = add_query_arg( 'slug', rawurlencode( (string) $slug ), $url );
		}
		return $url;
	}

	/**
	 * Derive a slug from a relative Markdown path (mirrors the indexer).
	 *
	 * @since 0.12.0
	 *
	 * @param string $relative_path Relative path (e.g. guides/setup.md).
	 * @return string
	 */
	public static function derive_slug_from_relative( $relative_path ) {
		$path = preg_replace( '#^docs/#i', '', (string) $relative_path );
		$path = preg_replace( '/\.[a-z]+$/i', '', (string) $path );
		$path = strtolower( (string) $path );
		$path = preg_replace( '/[^a-z0-9\/\-]/', '-', $path );
		$path = preg_replace( '/-{2,}/', '-', (string) $path );
		return trim( (string) $path, '/-' );
	}

	/**
	 * Validate a page slug.
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug Raw slug.
	 * @return string|WP_Error Sanitized slug or error.
	 */
	public static function sanitize_slug( $slug ) {
		$slug    = str_replace( '\\', '/', trim( (string) $slug ) );
		$slug    = trim( $slug, '/' );
		$invalid = new WP_Error(
			'invalid_slug',
			__( 'The page slug is not valid.', 'nvoos-docs-hub' ),
			array( 'status' => 400 )
		);
		if ( '' === $slug || strlen( $slug ) > 200 || false !== strpos( $slug, '..' ) || false !== strpos( $slug, '//' ) ) {
			return $invalid;
		}
		if ( ! preg_match( '#^[a-z0-9_\-\/]+$#', $slug ) ) {
			return $invalid;
		}
		if ( substr_count( $slug, '/' ) > self::MAX_DEPTH ) {
			return $invalid;
		}
		return $slug;
	}

	/**
	 * Validate a relative Markdown path for a new/renamed file.
	 *
	 * @since 0.12.0
	 *
	 * @param string $relative_path Raw relative path.
	 * @return string|WP_Error Normalized path or error.
	 */
	public static function sanitize_relative_path( $relative_path ) {
		$relative = str_replace( '\\', '/', trim( (string) $relative_path ) );
		$invalid  = new WP_Error(
			'invalid_path',
			__( 'Use lowercase letters, digits, hyphens and underscores for the file path, ending in .md — with no leading slash and no ".." segments.', 'nvoos-docs-hub' ),
			array( 'status' => 400 )
		);
		if ( '' === $relative || '/' === $relative[0] ) {
			return $invalid;
		}
		if ( strlen( $relative ) > self::MAX_PATH_LENGTH ) {
			return $invalid;
		}
		if ( false !== strpos( $relative, '..' ) || false !== strpos( $relative, '//' ) ) {
			return $invalid;
		}
		if ( ! preg_match( '#^[a-z0-9][a-z0-9_\-]*(?:/[a-z0-9][a-z0-9_\-]*)*\.md$#', $relative ) ) {
			return $invalid;
		}
		if ( ( count( explode( '/', $relative ) ) - 1 ) > self::MAX_DEPTH ) {
			return $invalid;
		}
		return $relative;
	}

	/**
	 * Compose a full Markdown document from a body and frontmatter data.
	 *
	 * @since 0.12.0
	 *
	 * @param string $content     Markdown body (without frontmatter).
	 * @param array  $frontmatter Raw frontmatter data.
	 * @return string
	 */
	public static function compose( $content, $frontmatter = array() ) {
		$body = self::normalize_body( $content );
		$yaml = '';
		if ( is_array( $frontmatter ) && ! empty( $frontmatter ) ) {
			if ( ! class_exists( 'NV_oOS_Docs_Hub_Frontmatter' ) ) {
				$file = __DIR__ . '/class-nvoos-docs-hub-frontmatter.php';
				if ( is_readable( $file ) ) {
					require_once $file;
				}
			}
			if ( class_exists( 'NV_oOS_Docs_Hub_Frontmatter' ) ) {
				$parser = new NV_oOS_Docs_Hub_Frontmatter();
				$yaml   = $parser->dump( $frontmatter );
			}
		}
		if ( '' === $yaml ) {
			return '' === $body ? '' : $body . "\n";
		}
		$prefix = "---\n" . $yaml . "---\n";
		return '' === $body ? $prefix : $prefix . "\n" . $body . "\n";
	}

	/**
	 * Normalize a Markdown body: UTF-8 clean, LF line endings, no leading or
	 * trailing blank lines, no surrounding whitespace-only content.
	 *
	 * @since 0.12.0
	 *
	 * @param string $content Raw body.
	 * @return string
	 */
	public static function normalize_body( $content ) {
		$content = (string) $content;
		if ( function_exists( 'wp_check_invalid_utf8' ) ) {
			$content = wp_check_invalid_utf8( $content, true );
		}
		$content = str_replace( array( "\r\n", "\r" ), "\n", (string) $content );
		$content = str_replace( "\0", '', $content );
		$content = trim( $content, "\n" );
		return $content;
	}

	/**
	 * Find the editable page record for a slug.
	 *
	 * Looks the slug up in the cached manifest first (so stored relative paths
	 * and non-derived slugs are honoured), then falls back to the uploads
	 * root file `{slug}.md` so a freshly created page is editable before the
	 * async rebuild has promoted a new manifest.
	 *
	 * @since 0.12.0
	 *
	 * @param string     $slug     Page slug.
	 * @param array|null $settings Optional settings.
	 * @return array|WP_Error `{ slug, path, relative_path, source, entry, root }`.
	 */
	public static function get_page( $slug, $settings = null ) {
		$slug = self::sanitize_slug( $slug );
		if ( is_wp_error( $slug ) ) {
			return $slug;
		}

		$root = self::allowed_root();
		if ( '' === $root ) {
			return new WP_Error(
				'invalid_root',
				__( 'The documentation content folder is not available.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}

		$slug_map = self::manifest_slug_map();
		if ( isset( $slug_map[ $slug ] ) && is_array( $slug_map[ $slug ] ) ) {
			$entry  = $slug_map[ $slug ];
			$source = isset( $entry['source'] ) ? (string) $entry['source'] : '';
			if ( ! self::source_is_editable( $source, $settings ) ) {
				return new WP_Error(
					'not_editable',
					__( 'This page comes from a read-only source and cannot be edited here.', 'nvoos-docs-hub' ),
					array( 'status' => 403 )
				);
			}
			$path = isset( $entry['path'] ) ? (string) $entry['path'] : '';
			if ( '' !== $path && file_exists( $path ) && ! is_link( $path ) ) {
				$real = realpath( $path );
				if ( false !== $real && self::is_within_root( $real, $root ) && is_file( $real ) ) {
					$relative = isset( $entry['relative_path'] ) && '' !== (string) $entry['relative_path']
						? (string) $entry['relative_path']
						: $slug . '.md';
					return array(
						'slug'          => $slug,
						'path'          => $real,
						'relative_path' => $relative,
						'source'        => $source,
						'entry'         => $entry,
						'root'          => $root,
					);
				}
			}
			// The manifest entry is stale (file renamed/deleted): fall through
			// to the direct uploads-root lookup below.
		}

		// Fallback: uploads root `{slug}.md`.
		$relative = self::sanitize_relative_path( $slug . '.md' );
		if ( ! is_wp_error( $relative ) ) {
			$candidate = $root . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $relative );
			if ( file_exists( $candidate ) && ! is_link( $candidate ) && is_file( $candidate ) ) {
				$safe = self::assert_no_symlinks( $root, $relative );
				$real = realpath( $candidate );
				if ( true === $safe && false !== $real && self::is_within_root( $real, $root ) ) {
					return array(
						'slug'          => $slug,
						'path'          => $real,
						'relative_path' => $relative,
						'source'        => 'uploads',
						'entry'         => array(
							'slug'          => $slug,
							'relative_path' => $relative,
							'source'        => 'uploads',
						),
						'root'          => $root,
					);
				}
			}
		}

		return new WP_Error(
			'not_found',
			__( 'Documentation page not found.', 'nvoos-docs-hub' ),
			array( 'status' => 404 )
		);
	}

	/**
	 * Read a page for editing: body without frontmatter plus parsed frontmatter.
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug Page slug.
	 * @return array|WP_Error
	 */
	public static function read_for_edit( $slug ) {
		$page = self::get_page( $slug );
		if ( is_wp_error( $page ) ) {
			return $page;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file inside the uploads content root.
		$raw = file_get_contents( $page['path'] );
		if ( false === $raw ) {
			return new WP_Error(
				'read_failed',
				__( 'The documentation file could not be read.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}

		if ( ! class_exists( 'NV_oOS_Docs_Hub_Frontmatter' ) ) {
			$file = __DIR__ . '/class-nvoos-docs-hub-frontmatter.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
		$parser = new NV_oOS_Docs_Hub_Frontmatter();
		$parsed = $parser->parse( $raw );
		$body   = self::strip_frontmatter_block( $raw );
		$body   = self::normalize_body( $body );

		$title = isset( $page['entry']['title'] ) ? trim( (string) $page['entry']['title'] ) : '';
		if ( '' === $title && isset( $parsed['data']['title'] ) && is_scalar( $parsed['data']['title'] ) ) {
			$title = trim( (string) $parsed['data']['title'] );
		}
		if ( '' === $title && preg_match( '/^#\s+(.+)$/m', $body, $m ) ) {
			$title = trim( wp_strip_all_tags( $m[1] ) );
		}
		if ( '' === $title ) {
			$title = basename( $page['relative_path'], '.md' );
		}

		return array(
			'slug'               => $page['slug'],
			'relative_path'      => $page['relative_path'],
			'source'             => $page['source'],
			'title'              => $title,
			'last_modified'      => (int) filemtime( $page['path'] ),
			'bytes'              => strlen( $raw ),
			'content'            => $body,
			'frontmatter'        => $parsed['data'],
			'frontmatter_errors' => $parsed['errors'],
		);
	}

	/**
	 * List editable pages (manifest uploads pages merged with files on disk).
	 *
	 * Scans the uploads content folder so pages created after the last rebuild
	 * still appear in the editor list.
	 *
	 * @since 0.12.0
	 *
	 * @param array|null $settings Optional settings.
	 * @return array<int,array>
	 */
	public static function list_pages( $settings = null ) {
		if ( ! self::source_is_editable( 'uploads', $settings ) ) {
			return array();
		}
		$root = self::allowed_root();
		if ( '' === $root ) {
			return array();
		}

		$pages        = array();
		$by_relative  = array();
		$manifest_map = self::manifest_slug_map();

		foreach ( $manifest_map as $slug => $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$source = isset( $entry['source'] ) ? (string) $entry['source'] : '';
			if ( ! self::source_is_editable( $source, $settings ) ) {
				continue;
			}
			$path = isset( $entry['path'] ) ? (string) $entry['path'] : '';
			$real = '' !== $path && file_exists( $path ) && ! is_link( $path ) ? realpath( $path ) : false;
			if ( false === $real || ! self::is_within_root( $real, $root ) || ! is_file( $real ) ) {
				continue;
			}
			$relative                 = isset( $entry['relative_path'] ) && '' !== (string) $entry['relative_path']
				? (string) $entry['relative_path']
				: (string) $slug . '.md';
			$pages[ (string) $slug ]  = array(
				'slug'          => (string) $slug,
				'title'         => isset( $entry['title'] ) ? (string) $entry['title'] : '',
				'relative_path' => $relative,
				'status'        => isset( $entry['status'] ) ? (string) $entry['status'] : 'published',
				'type'          => isset( $entry['type'] ) ? (string) $entry['type'] : '',
				'last_modified' => (int) filemtime( $real ),
				'bytes'         => (int) filesize( $real ),
				'in_manifest'   => true,
			);
			$by_relative[ $relative ] = true;
		}

		// Scan the uploads root for Markdown files not yet in the manifest.
		$scanned = 0;
		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS )
			);
			foreach ( $iterator as $item ) {
				if ( ++$scanned > self::MAX_LIST_FILES ) {
					break;
				}
				if ( ! $item->isFile() || $item->isLink() || 'md' !== strtolower( $item->getExtension() ) ) {
					continue;
				}
				$real = realpath( $item->getPathname() );
				if ( false === $real || ! self::is_within_root( $real, $root ) ) {
					continue;
				}
				$relative = ltrim( str_replace( $root, '', $real ), '/\\' );
				$relative = str_replace( '\\', '/', $relative );
				$valid    = self::sanitize_relative_path( $relative );
				if ( is_wp_error( $valid ) || isset( $by_relative[ $valid ] ) ) {
					continue;
				}
				$slug = self::derive_slug_from_relative( $valid );
				if ( '' === $slug || isset( $pages[ $slug ] ) ) {
					continue;
				}
				$by_relative[ $valid ] = true;

				// Read at most 64 KB to derive title/status for unsynced files.
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- local file inside the uploads content root.
				$raw            = (string) @file_get_contents( $real, false, null, 0, 65536 );
				$parsed         = self::parse_light( $raw );
				$pages[ $slug ] = array(
					'slug'          => $slug,
					'title'         => $parsed['title'],
					'relative_path' => $valid,
					'status'        => $parsed['status'],
					'type'          => $parsed['type'],
					'last_modified' => (int) filemtime( $real ),
					'bytes'         => (int) filesize( $real ),
					'in_manifest'   => false,
				);
			}
		} catch ( Throwable $e ) {
			// Unreadable directory — return whatever the manifest provided.
			unset( $e );
		}

		ksort( $pages, SORT_STRING );
		return array_values( $pages );
	}

	/**
	 * Create a new Markdown page.
	 *
	 * @since 0.12.0
	 *
	 * @param string $relative_path Relative path ending in `.md`.
	 * @param string $content       Markdown body (without frontmatter).
	 * @param array  $frontmatter   Raw frontmatter data.
	 * @param array  $args          Optional: `user_id`, `message`.
	 * @return array|WP_Error `{ slug, relative_path, bytes, revision_id, unchanged }`.
	 */
	public static function create( $relative_path, $content, $frontmatter = array(), $args = array() ) {
		$relative = self::sanitize_relative_path( $relative_path );
		if ( is_wp_error( $relative ) ) {
			return $relative;
		}

		$full = self::compose( $content, $frontmatter );
		if ( '' === trim( $full ) ) {
			return new WP_Error(
				'invalid_content',
				__( 'The page content is empty.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}
		if ( strlen( $full ) > self::MAX_FILE_BYTES ) {
			return new WP_Error(
				'too_large',
				__( 'The page is larger than the 1 MB limit.', 'nvoos-docs-hub' ),
				array( 'status' => 413 )
			);
		}

		$root = self::allowed_root();
		if ( '' === $root ) {
			return new WP_Error(
				'invalid_root',
				__( 'The documentation content folder is not available.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}
		if ( ! self::source_is_editable( 'uploads' ) ) {
			return new WP_Error(
				'not_editable',
				__( 'The uploaded documentation source is not editable.', 'nvoos-docs-hub' ),
				array( 'status' => 403 )
			);
		}

		$target = self::resolve_target_path( $relative, $root, true );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		if ( file_exists( $target ) || is_link( $target ) ) {
			return new WP_Error(
				'already_exists',
				__( 'A documentation page already exists at that path.', 'nvoos-docs-hub' ),
				array( 'status' => 409 )
			);
		}

		$written = self::write_atomic( $target, $full );
		if ( is_wp_error( $written ) ) {
			return $written;
		}

		$slug    = self::derive_slug_from_relative( $relative );
		$user_id = isset( $args['user_id'] ) ? (int) $args['user_id'] : get_current_user_id();
		$message = isset( $args['message'] ) ? (string) $args['message'] : '';
		if ( class_exists( 'NV_oOS_Docs_Hub_Edit_Log' ) ) {
			NV_oOS_Docs_Hub_Edit_Log::record( 'create', $slug, $user_id, array( 'message' => $message ) );
		}

		return array(
			'slug'          => $slug,
			'relative_path' => $relative,
			'bytes'         => (int) $written['bytes'],
			'revision_id'   => '',
			'unchanged'     => false,
		);
	}

	/**
	 * Update an existing editable page.
	 *
	 * Snapshots the current file content into the revisions store before the
	 * write. Returns `unchanged: true` (no write, no snapshot) when the body
	 * and frontmatter are identical to what is already on disk.
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug        Page slug.
	 * @param string $content     Markdown body (without frontmatter).
	 * @param array  $frontmatter Raw frontmatter data.
	 * @param array  $args        Optional: `user_id`, `message`.
	 * @return array|WP_Error
	 */
	public static function update( $slug, $content, $frontmatter = array(), $args = array() ) {
		$page = self::get_page( $slug );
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

		$frontmatter = is_array( $frontmatter ) ? $frontmatter : array();

		// No-op detection: identical body + equivalent frontmatter.
		$parsed_current = self::parse_current( $current_raw );
		$current_body   = self::normalize_body( self::strip_frontmatter_block( $current_raw ) );
		$provided_body  = self::normalize_body( $content );
		if ( $current_body === $provided_body && $parsed_current['data'] == $frontmatter ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- array equality compares key/value pairs regardless of key order.
			return array(
				'slug'          => $page['slug'],
				'relative_path' => $page['relative_path'],
				'bytes'         => strlen( $current_raw ),
				'revision_id'   => '',
				'unchanged'     => true,
			);
		}

		$full = self::compose( $content, $frontmatter );
		if ( strlen( $full ) > self::MAX_FILE_BYTES ) {
			return new WP_Error(
				'too_large',
				__( 'The page is larger than the 1 MB limit.', 'nvoos-docs-hub' ),
				array( 'status' => 413 )
			);
		}

		$user_id     = isset( $args['user_id'] ) ? (int) $args['user_id'] : get_current_user_id();
		$message     = isset( $args['message'] ) ? (string) $args['message'] : '';
		$revision_id = '';

		if ( class_exists( 'NV_oOS_Docs_Hub_Revisions' ) ) {
			$snapshot = NV_oOS_Docs_Hub_Revisions::snapshot( $page['slug'], $current_raw, $user_id, $message );
			if ( is_wp_error( $snapshot ) ) {
				return $snapshot;
			}
			$revision_id = (string) $snapshot;
		}

		$target = self::resolve_target_path( $page['relative_path'], $page['root'], false );
		if ( is_wp_error( $target ) ) {
			return $target;
		}

		$written = self::write_atomic( $target, $full );
		if ( is_wp_error( $written ) ) {
			return $written;
		}

		if ( class_exists( 'NV_oOS_Docs_Hub_Edit_Log' ) ) {
			NV_oOS_Docs_Hub_Edit_Log::record(
				'update',
				$page['slug'],
				$user_id,
				array(
					'revision' => $revision_id,
					'message'  => $message,
				)
			);
		}

		return array(
			'slug'          => $page['slug'],
			'relative_path' => $page['relative_path'],
			'bytes'         => (int) $written['bytes'],
			'revision_id'   => $revision_id,
			'unchanged'     => false,
		);
	}

	/**
	 * Rename a page: write the new file, add the old slug as an alias, then
	 * delete the old file.
	 *
	 * The frontmatter `slug` key is removed so the new slug is derived from
	 * the new file path; `aliases` gains the old slug so the Phase 4 redirect
	 * layer 301s old URLs to the new page.
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug     Current page slug.
	 * @param string $new_slug New slug (lowercase letters, digits, hyphens, slashes).
	 * @param array  $args     Optional: `user_id`, `message`.
	 * @return array|WP_Error `{ old_slug, new_slug, relative_path, bytes }`.
	 */
	public static function rename( $slug, $new_slug, $args = array() ) {
		$page = self::get_page( $slug );
		if ( is_wp_error( $page ) ) {
			return $page;
		}

		$new_slug = self::sanitize_slug( $new_slug );
		if ( is_wp_error( $new_slug ) ) {
			return $new_slug;
		}
		if ( $new_slug === $page['slug'] ) {
			return new WP_Error(
				'invalid_slug',
				__( 'The new slug must differ from the current slug.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		$new_relative = self::sanitize_relative_path( $new_slug . '.md' );
		if ( is_wp_error( $new_relative ) || self::derive_slug_from_relative( $new_relative ) !== $new_slug ) {
			return new WP_Error(
				'invalid_slug',
				__( 'The new slug may only contain lowercase letters, digits, hyphens and single slashes (no underscores, double hyphens or leading "docs/").', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		$root = $page['root'];

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file inside the uploads content root.
		$current_raw = file_get_contents( $page['path'] );
		if ( false === $current_raw ) {
			return new WP_Error(
				'read_failed',
				__( 'The documentation file could not be read.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}

		$target = self::resolve_target_path( $new_relative, $root, true );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		if ( file_exists( $target ) || is_link( $target ) ) {
			$existing_real = realpath( $target );
			if ( false === $existing_real || $existing_real !== $page['path'] ) {
				return new WP_Error(
					'already_exists',
					__( 'A documentation page already exists at that path.', 'nvoos-docs-hub' ),
					array( 'status' => 409 )
				);
			}
		}
		$existing_real = realpath( $target );
		if ( false !== $existing_real && $existing_real === $page['path'] ) {
			return new WP_Error(
				'invalid_slug',
				__( 'The new slug resolves to the same file as the current slug.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		$parsed = self::parse_current( $current_raw );
		$fm     = is_array( $parsed['data'] ) ? $parsed['data'] : array();
		unset( $fm['slug'] );

		$aliases = array();
		if ( isset( $fm['aliases'] ) ) {
			if ( is_array( $fm['aliases'] ) ) {
				$aliases = array_map( 'strval', $fm['aliases'] );
			} elseif ( is_scalar( $fm['aliases'] ) ) {
				$aliases = array( (string) $fm['aliases'] );
			}
		}
		$aliases[]     = (string) $page['slug'];
		$fm['aliases'] = array_values( array_unique( array_filter( array_map( 'trim', $aliases ), 'strlen' ) ) );

		$body     = self::normalize_body( self::strip_frontmatter_block( $current_raw ) );
		$new_full = self::compose( $body, $fm );
		if ( strlen( $new_full ) > self::MAX_FILE_BYTES ) {
			return new WP_Error(
				'too_large',
				__( 'The page is larger than the 1 MB limit.', 'nvoos-docs-hub' ),
				array( 'status' => 413 )
			);
		}

		$user_id = isset( $args['user_id'] ) ? (int) $args['user_id'] : get_current_user_id();
		$message = isset( $args['message'] ) && '' !== (string) $args['message']
			? (string) $args['message']
			: sprintf( 'Before rename to %s', $new_slug );

		if ( class_exists( 'NV_oOS_Docs_Hub_Revisions' ) ) {
			$snapshot = NV_oOS_Docs_Hub_Revisions::snapshot( $page['slug'], $current_raw, $user_id, $message );
			if ( is_wp_error( $snapshot ) ) {
				return $snapshot;
			}
		}

		$written = self::write_atomic( $target, $new_full );
		if ( is_wp_error( $written ) ) {
			return $written;
		}

		// Delete the old file; roll back the new file if the old one cannot
		// be removed so the rename is never half-applied.
		if ( ! is_link( $page['path'] ) && is_file( $page['path'] ) && self::is_within_root( $page['path'], $root ) ) {
			wp_delete_file( $page['path'] );
		}
		if ( file_exists( $page['path'] ) ) {
			wp_delete_file( $target );
			return new WP_Error(
				'rename_failed',
				__( 'The page could not be renamed because the original file could not be removed.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}

		if ( class_exists( 'NV_oOS_Docs_Hub_Revisions' ) ) {
			NV_oOS_Docs_Hub_Revisions::move_slug( $page['slug'], $new_slug );
		}

		if ( class_exists( 'NV_oOS_Docs_Hub_Edit_Log' ) ) {
			NV_oOS_Docs_Hub_Edit_Log::record(
				'rename',
				$page['slug'],
				$user_id,
				array(
					'new_slug' => $new_slug,
					'message'  => $message,
				)
			);
		}

		return array(
			'old_slug'      => $page['slug'],
			'new_slug'      => $new_slug,
			'relative_path' => $new_relative,
			'bytes'         => (int) $written['bytes'],
		);
	}

	/**
	 * Replace a page's complete file content (frontmatter included).
	 *
	 * Low-level write used by the revisions restore path after it has taken
	 * its own safety snapshot. Performs the same containment, symlink, size
	 * and atomic-write checks as update().
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug        Page slug.
	 * @param string $full_content Full file content (frontmatter + body).
	 * @return array|WP_Error
	 */
	public static function write_full_file( $slug, $full_content ) {
		$page = self::get_page( $slug );
		if ( is_wp_error( $page ) ) {
			return $page;
		}

		$full_content = (string) $full_content;
		if ( '' === trim( $full_content ) ) {
			return new WP_Error(
				'invalid_content',
				__( 'The revision content is empty.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}
		if ( strlen( $full_content ) > self::MAX_FILE_BYTES ) {
			return new WP_Error(
				'too_large',
				__( 'The page is larger than the 1 MB limit.', 'nvoos-docs-hub' ),
				array( 'status' => 413 )
			);
		}

		$target = self::resolve_target_path( $page['relative_path'], $page['root'], false );
		if ( is_wp_error( $target ) ) {
			return $target;
		}

		$written = self::write_atomic( $target, $full_content );
		if ( is_wp_error( $written ) ) {
			return $written;
		}

		return array(
			'slug'          => $page['slug'],
			'relative_path' => $page['relative_path'],
			'bytes'         => (int) $written['bytes'],
		);
	}

	// Path safety + atomic writes.

	/**
	 * Whether a resolved path sits inside a root directory.
	 *
	 * @since 0.12.0
	 *
	 * @param string $path Resolved path.
	 * @param string $root Resolved root.
	 * @return bool
	 */
	public static function is_within_root( $path, $root ) {
		$root = rtrim( (string) $root, '/\\' );
		$path = (string) $path;
		if ( '' === $root || '' === $path ) {
			return false;
		}
		return $path === $root || 0 === strpos( $path, $root . DIRECTORY_SEPARATOR );
	}

	/**
	 * Reject any symlink among the path segments below the root.
	 *
	 * @since 0.12.0
	 *
	 * @param string $root     Resolved content root.
	 * @param string $relative Relative path (forward slashes).
	 * @return true|WP_Error
	 */
	private static function assert_no_symlinks( $root, $relative ) {
		$current = rtrim( (string) $root, '/\\' );
		foreach ( explode( '/', (string) $relative ) as $segment ) {
			if ( '' === $segment ) {
				continue;
			}
			$current .= DIRECTORY_SEPARATOR . $segment;
			if ( is_link( $current ) ) {
				return new WP_Error(
					'invalid_path',
					__( 'The documentation path contains a symbolic link and cannot be edited.', 'nvoos-docs-hub' ),
					array( 'status' => 400 )
				);
			}
		}
		return true;
	}

	/**
	 * Resolve a validated relative path to an absolute path inside the root.
	 *
	 * Walks every segment, rejecting symlinks and non-directory parents;
	 * optionally creates missing parent directories; then requires the
	 * resolved parent directory to be inside the root.
	 *
	 * @since 0.12.0
	 *
	 * @param string $relative   Validated relative path.
	 * @param string $root       Resolved content root.
	 * @param bool   $create_dirs Whether to create missing parent directories.
	 * @return string|WP_Error Absolute target path.
	 */
	private static function resolve_target_path( $relative, $root, $create_dirs ) {
		$segments = explode( '/', (string) $relative );
		$count    = count( $segments );
		$current  = rtrim( (string) $root, '/\\' );

		foreach ( $segments as $index => $segment ) {
			$current .= DIRECTORY_SEPARATOR . $segment;
			if ( is_link( $current ) ) {
				return new WP_Error(
					'invalid_path',
					__( 'The documentation path contains a symbolic link and cannot be edited.', 'nvoos-docs-hub' ),
					array( 'status' => 400 )
				);
			}
			if ( $index < $count - 1 ) {
				if ( file_exists( $current ) && ! is_dir( $current ) ) {
					return new WP_Error(
						'invalid_path',
						__( 'A file exists where a directory is required for this path.', 'nvoos-docs-hub' ),
						array( 'status' => 400 )
					);
				}
				if ( ! is_dir( $current ) ) {
					if ( ! $create_dirs || ! wp_mkdir_p( $current ) ) {
						return new WP_Error(
							'write_failed',
							__( 'The documentation directory could not be created.', 'nvoos-docs-hub' ),
							array( 'status' => 500 )
						);
					}
				}
				if ( is_link( $current ) ) {
					return new WP_Error(
						'invalid_path',
						__( 'The documentation path contains a symbolic link and cannot be edited.', 'nvoos-docs-hub' ),
						array( 'status' => 400 )
					);
				}
			}
		}

		$parent_real = realpath( dirname( $current ) );
		if ( false === $parent_real || ! self::is_within_root( $parent_real, $root ) ) {
			return new WP_Error(
				'invalid_path',
				__( 'The documentation path resolves outside the content folder.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		return $current;
	}

	/**
	 * Write a file atomically (temp file in the same directory + rename).
	 *
	 * @since 0.12.0
	 *
	 * @param string $path     Target absolute path.
	 * @param string $contents Full file contents.
	 * @return array|WP_Error `{ bytes }`.
	 */
	private static function write_atomic( $path, $contents ) {
		if ( is_link( $path ) ) {
			return new WP_Error(
				'invalid_path',
				__( 'The documentation path contains a symbolic link and cannot be edited.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}
		$dir = dirname( $path );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink,WordPress.PHP.NoSilencedErrors.Discouraged -- atomic temp file name; WP_Filesystem is not available in all contexts.
		$tmp = $dir . DIRECTORY_SEPARATOR . '.nvoos-docs-tmp-' . wp_generate_password( 12, false ) . '.md';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- atomic write via temp file + rename.
		$bytes = @file_put_contents( $tmp, $contents, LOCK_EX );
		if ( false === $bytes || strlen( $contents ) !== $bytes ) {
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			return new WP_Error(
				'write_failed',
				__( 'The documentation file could not be written.', 'nvoos-docs-hub' ),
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
				__( 'The documentation file could not be written.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}
		wp_delete_file( $tmp );
		return array( 'bytes' => (int) $bytes );
	}

	/**
	 * Strip a leading frontmatter block from a document.
	 *
	 * @since 0.12.0
	 *
	 * @param string $content Raw document.
	 * @return string Remaining body.
	 */
	private static function strip_frontmatter_block( $content ) {
		$content = (string) $content;
		if ( preg_match( '/^---[ \t]*\r?\n.*?\r?\n---[ \t]*(?:\r?\n|$)/s', $content ) ) {
			return (string) preg_replace( '/^---[ \t]*\r?\n.*?\r?\n---[ \t]*(?:\r?\n|$)/s', '', $content, 1 );
		}
		return $content;
	}

	/**
	 * Parse a document's frontmatter (ensures the parser class is loaded).
	 *
	 * @since 0.12.0
	 *
	 * @param string $raw Raw document.
	 * @return array{data:array,errors:array}
	 */
	private static function parse_current( $raw ) {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Frontmatter' ) ) {
			$file = __DIR__ . '/class-nvoos-docs-hub-frontmatter.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Frontmatter' ) ) {
			return array(
				'data'   => array(),
				'errors' => array(),
			);
		}
		$parser = new NV_oOS_Docs_Hub_Frontmatter();
		return $parser->parse( $raw );
	}

	/**
	 * Lightweight title/status/type parse for unsynced files in list_pages().
	 *
	 * @since 0.12.0
	 *
	 * @param string $raw Raw content (possibly truncated).
	 * @return array{title:string,status:string,type:string}
	 */
	private static function parse_light( $raw ) {
		$parsed = self::parse_current( $raw );
		$data   = is_array( $parsed['data'] ) ? $parsed['data'] : array();

		$title = isset( $data['title'] ) && is_scalar( $data['title'] ) ? trim( (string) $data['title'] ) : '';
		if ( '' === $title ) {
			$body = self::strip_frontmatter_block( (string) $raw );
			if ( preg_match( '/^#\s+(.+)$/m', $body, $m ) ) {
				$title = trim( wp_strip_all_tags( $m[1] ) );
			}
		}

		$status = isset( $data['status'] ) && is_scalar( $data['status'] ) ? strtolower( trim( (string) $data['status'] ) ) : '';
		if ( ! in_array( $status, array( 'published', 'draft', 'deprecated' ), true ) ) {
			$status = 'published';
		}

		$type = isset( $data['type'] ) && is_scalar( $data['type'] ) ? strtolower( trim( (string) $data['type'] ) ) : '';
		if ( ! in_array( $type, array( 'tutorial', 'how-to', 'reference', 'explanation' ), true ) ) {
			$type = '';
		}

		return array(
			'title'  => $title,
			'status' => $status,
			'type'   => $type,
		);
	}

	/**
	 * Cached manifest slug map (empty when no manifest is available).
	 *
	 * @since 0.12.0
	 *
	 * @return array
	 */
	private static function manifest_slug_map() {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Cache' ) ) {
			$file = __DIR__ . '/class-nvoos-docs-hub-cache.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Cache' ) ) {
			return array();
		}
		try {
			$cache    = new NV_oOS_Docs_Hub_Cache();
			$manifest = $cache->get_manifest();
		} catch ( Throwable $e ) {
			unset( $e );
			return array();
		}
		if ( ! is_array( $manifest ) || ! isset( $manifest['slug_map'] ) || ! is_array( $manifest['slug_map'] ) ) {
			return array();
		}
		return $manifest['slug_map'];
	}
}
