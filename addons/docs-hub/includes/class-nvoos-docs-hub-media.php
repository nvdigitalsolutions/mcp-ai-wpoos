<?php
/**
 * NV oOS Docs Hub — Docs Editor media uploads + relative asset serving.
 *
 * Handles image uploads stored inside the uploads content folder
 * (png/jpg/jpeg/webp/gif/avif — SVG and everything else are rejected,
 * 5 MB cap) and serves content-relative assets through the guarded public
 * route `/{route_base}/_assets/{relative_path}` with containment, symlink
 * rejection, MIME allowlist, cache headers and `nosniff`.
 *
 * Assets are never indexed as pages (the scanner only reads `.md`/`.txt`).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.12.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Media upload + asset serving.
 *
 * @since 0.12.0
 */
class NV_oOS_Docs_Hub_Media {

	/**
	 * Maximum upload size in bytes (5 MB).
	 *
	 * @var int
	 */
	const MAX_BYTES = 5242880;

	/**
	 * Public asset route segment: `/{route_base}/_assets/{relative_path}`.
	 *
	 * @var string
	 */
	const ASSET_ROUTE = '_assets';

	/**
	 * Maximum folder depth below the content root for uploads.
	 *
	 * @var int
	 */
	const MAX_DIRECTORY_DEPTH = 6;

	/**
	 * Default upload folder below the content root.
	 *
	 * @var string
	 */
	const DEFAULT_DIRECTORY = 'assets';

	/**
	 * Allowed extensions and their MIME types.
	 *
	 * @var array<string,string>
	 */
	const ALLOWED = array(
		'png'  => 'image/png',
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'webp' => 'image/webp',
		'gif'  => 'image/gif',
		'avif' => 'image/avif',
	);

	/**
	 * Maximum upload size after filters.
	 *
	 * @since 0.12.0
	 *
	 * @return int
	 */
	public static function max_bytes() {
		/**
		 * Filter the maximum Docs Editor upload size in bytes.
		 *
		 * @since 0.12.0
		 *
		 * @param int $max_bytes Default 5 MB.
		 */
		return max( 1, (int) apply_filters( 'nvoos_docs_hub_media_max_bytes', self::MAX_BYTES ) );
	}

	/**
	 * Allowed image extensions after filters (always intersected with the
	 * hard allowlist so SVG/PHP/etc. can never be enabled by a filter).
	 *
	 * @since 0.12.0
	 *
	 * @return string[]
	 */
	public static function allowed_extensions() {
		/**
		 * Filter the allowed Docs Editor image extensions.
		 *
		 * @since 0.12.0
		 *
		 * @param string[] $extensions Allowed extensions.
		 */
		$exts = (array) apply_filters( 'nvoos_docs_hub_media_extensions', array_keys( self::ALLOWED ) );
		$exts = array_map( 'strtolower', array_map( 'strval', $exts ) );
		return array_values( array_intersect( array_keys( self::ALLOWED ), $exts ) );
	}

	/**
	 * Public base URL for relative assets, or '' when the route base collides.
	 *
	 * @since 0.12.0
	 *
	 * @return string
	 */
	public static function asset_base_url() {
		if ( class_exists( 'NV_oOS_Docs_Hub_Routes' ) && NV_oOS_Docs_Hub_Routes::has_base_collision() ) {
			return '';
		}
		$base = class_exists( 'NV_oOS_Docs_Hub_Llms' ) ? NV_oOS_Docs_Hub_Llms::route_base() : 'docs';
		$url  = untrailingslashit( home_url( '/' . $base . '/' . self::ASSET_ROUTE ) );

		/**
		 * Filter the public asset base URL.
		 *
		 * @since 0.12.0
		 *
		 * @param string $url Asset base URL.
		 */
		return (string) apply_filters( 'nvoos_docs_hub_asset_base_url', $url );
	}

	/**
	 * Build the public URL for a relative asset path.
	 *
	 * @since 0.12.0
	 *
	 * @param string $relative_path Path relative to the content root.
	 * @return string URL, or '' when the path is invalid.
	 */
	public static function asset_url( $relative_path ) {
		$relative = self::sanitize_relative_asset_path( $relative_path );
		if ( '' === $relative ) {
			return '';
		}
		$base = self::asset_base_url();
		if ( '' === $base ) {
			return '';
		}
		$encoded = implode( '/', array_map( 'rawurlencode', explode( '/', $relative ) ) );
		return rtrim( $base, '/' ) . '/' . $encoded;
	}

	/**
	 * Validate a relative asset path (extension allowlist, no traversal).
	 *
	 * @since 0.12.0
	 *
	 * @param string $path Relative path.
	 * @return string Normalized path, or '' when invalid.
	 */
	public static function sanitize_relative_asset_path( $path ) {
		$path = str_replace( '\\', '/', trim( (string) $path ) );
		$path = ltrim( $path, '/' );
		if ( '' === $path || strlen( $path ) > 240 || false !== strpos( $path, "\0" ) ) {
			return '';
		}
		if ( false !== strpos( $path, '..' ) || false !== strpos( $path, '//' ) ) {
			return '';
		}
		if ( ! preg_match( '#^[A-Za-z0-9][A-Za-z0-9_\-]*(?:/[A-Za-z0-9][A-Za-z0-9_\-]*)*\.(png|jpe?g|webp|gif|avif)$#i', $path ) ) {
			return '';
		}
		if ( substr_count( $path, '/' ) > self::MAX_DIRECTORY_DEPTH + 1 ) {
			return '';
		}
		$ext = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, self::allowed_extensions(), true ) ) {
			return '';
		}
		return $path;
	}

	/**
	 * Build a 404 WP_Error for missing/invalid assets.
	 *
	 * @since 0.12.0
	 *
	 * @return WP_Error
	 */
	private static function not_found() {
		return new WP_Error(
			'not_found',
			__( 'Asset not found.', 'nvoos-docs-hub' ),
			array( 'status' => 404 )
		);
	}

	/**
	 * Resolve a relative asset path to a real file inside the content root.
	 *
	 * Rejects traversal, symlinked segments, non-files and anything whose
	 * realpath escapes the uploads content root.
	 *
	 * @since 0.12.0
	 *
	 * @param string $relative Relative asset path.
	 * @return string|WP_Error Absolute real path or 404 error.
	 */
	public static function resolve_asset_path( $relative ) {
		$relative = rawurldecode( (string) $relative );
		$relative = self::sanitize_relative_asset_path( $relative );
		if ( '' === $relative ) {
			return self::not_found();
		}
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Writer' ) ) {
			return self::not_found();
		}
		$root = NV_oOS_Docs_Hub_Writer::allowed_root();
		if ( '' === $root ) {
			return self::not_found();
		}

		$probe = $root;
		foreach ( explode( '/', $relative ) as $segment ) {
			$probe .= DIRECTORY_SEPARATOR . $segment;
			if ( is_link( $probe ) ) {
				return self::not_found();
			}
		}
		if ( ! is_file( $probe ) ) {
			return self::not_found();
		}
		$real = realpath( $probe );
		if ( false === $real ) {
			return self::not_found();
		}
		$root_prefix = rtrim( $root, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
		if ( 0 !== strpos( $real, $root_prefix ) ) {
			return self::not_found();
		}
		return $real;
	}

	/**
	 * MIME type for an allowed asset path.
	 *
	 * @since 0.12.0
	 *
	 * @param string $path File path or name.
	 * @return string MIME type, or '' when not allowed.
	 */
	public static function mime_for( $path ) {
		$ext = strtolower( (string) pathinfo( (string) $path, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, self::allowed_extensions(), true ) ) {
			return '';
		}
		return isset( self::ALLOWED[ $ext ] ) ? self::ALLOWED[ $ext ] : '';
	}

	/**
	 * Build a 404 response array for the route dispatcher.
	 *
	 * @since 0.12.0
	 *
	 * @return array{status:int,headers:array<string,string>,body:string}
	 */
	private static function plain_404() {
		if ( class_exists( 'NV_oOS_Docs_Hub_Llms' ) ) {
			return NV_oOS_Docs_Hub_Llms::plain_response( 404, __( 'Asset not found.', 'nvoos-docs-hub' ) );
		}
		return array(
			'status'  => 404,
			'headers' => array( 'Content-Type' => 'text/plain; charset=utf-8' ),
			'body'    => 'Not found.',
		);
	}

	/**
	 * Serve a relative asset as a response array (pure — no headers/exit).
	 *
	 * @since 0.12.0
	 *
	 * @param string $relative     Relative asset path.
	 * @param string $if_none_match Optional If-None-Match header value.
	 * @return array{status:int,headers:array<string,string>,body:string}
	 */
	public static function serve_request( $relative, $if_none_match = '' ) {
		$path = self::resolve_asset_path( $relative );
		if ( is_wp_error( $path ) ) {
			return self::plain_404();
		}
		$mime = self::mime_for( $path );
		if ( '' === $mime ) {
			return self::plain_404();
		}

		$size  = (int) filesize( $path );
		$mtime = (int) filemtime( $path );
		$etag  = '"' . md5( $path . '|' . $mtime . '|' . $size ) . '"';

		$headers = array(
			'Content-Type'           => $mime,
			'Cache-Control'          => 'public, max-age=86400',
			'X-Content-Type-Options' => 'nosniff',
			'ETag'                   => $etag,
			'Last-Modified'          => gmdate( 'D, d M Y H:i:s', $mtime ) . ' GMT',
		);

		$if_none = trim( (string) $if_none_match );
		if ( '' !== $if_none && ( $if_none === $etag || '*' === $if_none ) ) {
			$headers['Content-Length'] = '0';
			return array(
				'status'  => 304,
				'headers' => $headers,
				'body'    => '',
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local asset inside the uploads content root.
		$body = file_get_contents( $path );
		if ( false === $body ) {
			return self::plain_404();
		}

		$headers['Content-Length'] = (string) strlen( $body );
		return array(
			'status'  => 200,
			'headers' => $headers,
			'body'    => $body,
		);
	}

	/**
	 * Validate an upload folder path relative to the content root.
	 *
	 * @since 0.12.0
	 *
	 * @param string $directory Raw folder path.
	 * @return string|WP_Error Normalized folder or error.
	 */
	public static function sanitize_directory( $directory ) {
		$directory = str_replace( '\\', '/', trim( (string) $directory ) );
		$directory = trim( $directory, '/' );
		if ( '' === $directory ) {
			$directory = self::DEFAULT_DIRECTORY;
		}
		$invalid = new WP_Error(
			'invalid_path',
			__( 'Use lowercase letters, digits, hyphens and slashes for the media folder — with no leading slash and no ".." segments.', 'nvoos-docs-hub' ),
			array( 'status' => 400 )
		);
		if ( strlen( $directory ) > 160 || false !== strpos( $directory, '..' ) || false !== strpos( $directory, '//' ) ) {
			return $invalid;
		}
		if ( ! preg_match( '#^[a-z0-9][a-z0-9_\-]*(?:/[a-z0-9][a-z0-9_\-]*)*$#', $directory ) ) {
			return $invalid;
		}
		if ( substr_count( $directory, '/' ) > self::MAX_DIRECTORY_DEPTH ) {
			return $invalid;
		}
		return $directory;
	}

	/**
	 * Resolve an upload folder inside the content root (symlink-safe, optional create).
	 *
	 * @since 0.12.0
	 *
	 * @param string $root      Real content root.
	 * @param string $directory Normalized relative folder.
	 * @param bool   $create    Create the folder when missing.
	 * @return string|WP_Error Real folder path or error.
	 */
	private static function resolve_directory( $root, $directory, $create ) {
		$probe = $root;
		foreach ( explode( '/', $directory ) as $segment ) {
			if ( '' === $segment ) {
				continue;
			}
			$probe .= DIRECTORY_SEPARATOR . $segment;
			if ( is_link( $probe ) ) {
				return new WP_Error(
					'invalid_path',
					__( 'The media folder is not valid.', 'nvoos-docs-hub' ),
					array( 'status' => 400 )
				);
			}
			if ( file_exists( $probe ) && ! is_dir( $probe ) ) {
				return new WP_Error(
					'invalid_path',
					__( 'The media folder is not valid.', 'nvoos-docs-hub' ),
					array( 'status' => 400 )
				);
			}
		}

		if ( ! is_dir( $probe ) ) {
			if ( ! $create ) {
				return new WP_Error(
					'invalid_root',
					__( 'The documentation content folder is not available.', 'nvoos-docs-hub' ),
					array( 'status' => 500 )
				);
			}
			if ( ! wp_mkdir_p( $probe ) ) {
				return new WP_Error(
					'write_failed',
					__( 'The media folder could not be created.', 'nvoos-docs-hub' ),
					array( 'status' => 500 )
				);
			}
		}

		$real        = realpath( $probe );
		$root_prefix = rtrim( $root, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
		if ( false === $real || ( $real !== $root && 0 !== strpos( $real, $root_prefix ) ) ) {
			return new WP_Error(
				'invalid_path',
				__( 'The media folder is not valid.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}
		return $real;
	}

	/**
	 * Normalize an uploaded file name against the extension allowlist.
	 *
	 * @since 0.12.0
	 *
	 * @param string $original_name Original client file name.
	 * @return string|WP_Error Safe file name or error.
	 */
	public static function prepare_filename( $original_name ) {
		$unsupported = new WP_Error(
			'unsupported_type',
			__( 'Only PNG, JPEG, WebP, GIF and AVIF images can be uploaded.', 'nvoos-docs-hub' ),
			array( 'status' => 415 )
		);

		$original = basename( str_replace( '\\', '/', (string) $original_name ) );
		if ( function_exists( 'wp_check_invalid_utf8' ) ) {
			$original = wp_check_invalid_utf8( $original, true );
		}
		$sanitized = sanitize_file_name( $original );
		$ext       = strtolower( (string) pathinfo( $sanitized, PATHINFO_EXTENSION ) );
		if ( '' === $ext || ! in_array( $ext, self::allowed_extensions(), true ) ) {
			return $unsupported;
		}

		$base = strtolower( (string) pathinfo( $sanitized, PATHINFO_FILENAME ) );
		$base = (string) preg_replace( '/[^a-z0-9_\-]+/', '-', $base );
		$base = trim( (string) preg_replace( '/-{2,}/', '-', $base ), '-' );
		if ( '' === $base ) {
			$base = 'image';
		}
		$base = substr( $base, 0, 80 );
		return $base . '.' . $ext;
	}

	/**
	 * Pick a unique target path inside a folder (never overwrites).
	 *
	 * @since 0.12.0
	 *
	 * @param string $dir_path Real folder path.
	 * @param string $filename Prepared file name.
	 * @return string|WP_Error
	 */
	private static function unique_target( $dir_path, $filename ) {
		$ext       = (string) pathinfo( $filename, PATHINFO_EXTENSION );
		$base      = (string) pathinfo( $filename, PATHINFO_FILENAME );
		$candidate = $dir_path . DIRECTORY_SEPARATOR . $filename;
		$index     = 2;
		while ( file_exists( $candidate ) || is_link( $candidate ) ) {
			if ( $index > 200 ) {
				return new WP_Error(
					'write_failed',
					__( 'Could not allocate a unique file name.', 'nvoos-docs-hub' ),
					array( 'status' => 500 )
				);
			}
			$candidate = $dir_path . DIRECTORY_SEPARATOR . $base . '-' . $index . '.' . $ext;
			++$index;
		}
		return $candidate;
	}

	/**
	 * Store an uploaded image inside the uploads content folder.
	 *
	 * Validates the size, extension allowlist and detected MIME type, then
	 * writes atomically (temp file + rename) into a unique file name.
	 *
	 * @since 0.12.0
	 *
	 * @param string $tmp_name      Path to the temporary file.
	 * @param string $original_name Original client file name.
	 * @param string $directory     Folder relative to the content root (default `assets`).
	 * @return array|WP_Error `{ relative_path, filename, mime, bytes, url }`.
	 */
	public static function store_upload( $tmp_name, $original_name, $directory = self::DEFAULT_DIRECTORY ) {
		$tmp_name = (string) $tmp_name;
		if ( '' === $tmp_name || ! is_file( $tmp_name ) || is_link( $tmp_name ) || ! is_readable( $tmp_name ) ) {
			return new WP_Error(
				'missing_file',
				__( 'No uploaded file was received.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		$size = (int) filesize( $tmp_name );
		if ( $size <= 0 ) {
			return new WP_Error(
				'invalid_file',
				__( 'The uploaded file is empty.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}
		if ( $size > self::max_bytes() ) {
			return new WP_Error(
				'too_large',
				__( 'The uploaded image is larger than the 5 MB limit.', 'nvoos-docs-hub' ),
				array( 'status' => 413 )
			);
		}

		$directory = self::sanitize_directory( $directory );
		if ( is_wp_error( $directory ) ) {
			return $directory;
		}

		$filename = self::prepare_filename( $original_name );
		if ( is_wp_error( $filename ) ) {
			return $filename;
		}

		// Verify the real MIME type matches the allowlist (blocks renamed PHP/SVG/etc.).
		if ( ! function_exists( 'wp_check_filetype_and_ext' ) ) {
			$file_php = ABSPATH . 'wp-admin/includes/file.php';
			if ( is_readable( $file_php ) ) {
				require_once $file_php;
			}
		}
		$unsupported = new WP_Error(
			'unsupported_type',
			__( 'Only PNG, JPEG, WebP, GIF and AVIF images can be uploaded.', 'nvoos-docs-hub' ),
			array( 'status' => 415 )
		);
		if ( function_exists( 'wp_check_filetype_and_ext' ) ) {
			$allowed      = self::allowed_extensions();
			$checked      = wp_check_filetype_and_ext( $tmp_name, $filename );
			$checked_ext  = isset( $checked['ext'] ) ? strtolower( (string) $checked['ext'] ) : '';
			$checked_type = isset( $checked['type'] ) ? (string) $checked['type'] : '';
			if ( '' === $checked_ext || ! in_array( $checked_ext, $allowed, true ) ) {
				// AVIF detection requires a newer libgd/libmagick than some hosts
				// ship; allow the extension-only fallback for AVIF (served with
				// nosniff and a fixed MIME type, so it cannot execute scripts).
				$name_ext = strtolower( (string) pathinfo( $filename, PATHINFO_EXTENSION ) );
				if ( ! ( 'avif' === $name_ext && in_array( 'avif', $allowed, true ) ) ) {
					return $unsupported;
				}
			}
			if ( '' !== $checked_type && ! in_array( $checked_type, array_values( self::ALLOWED ), true ) ) {
				return $unsupported;
			}
		}

		if ( ! class_exists( 'NV_oOS_Docs_Hub_Writer' ) ) {
			return new WP_Error(
				'invalid_root',
				__( 'The documentation content folder is not available.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}
		$root = NV_oOS_Docs_Hub_Writer::allowed_root();
		if ( '' === $root ) {
			return new WP_Error(
				'invalid_root',
				__( 'The documentation content folder is not available.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}

		$dir_path = self::resolve_directory( $root, $directory, true );
		if ( is_wp_error( $dir_path ) ) {
			return $dir_path;
		}

		$target = self::unique_target( $dir_path, $filename );
		if ( is_wp_error( $target ) ) {
			return $target;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local uploaded temp file.
		$bytes = file_get_contents( $tmp_name );
		if ( false === $bytes ) {
			return new WP_Error(
				'write_failed',
				__( 'The uploaded image could not be saved.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink,WordPress.PHP.NoSilencedErrors.Discouraged -- atomic temp file name.
		$temp = $dir_path . DIRECTORY_SEPARATOR . '.nvoos-docs-media-' . wp_generate_password( 12, false, false ) . '.tmp';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- atomic write via temp file + rename.
		$written = @file_put_contents( $temp, $bytes, LOCK_EX );
		if ( false === $written || strlen( $bytes ) !== (int) $written ) {
			if ( file_exists( $temp ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- cleanup temp file after failed write.
				@unlink( $temp );
			}
			return new WP_Error(
				'write_failed',
				__( 'The uploaded image could not be saved.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}
		if ( is_link( $target ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- cleanup temp file on symlink target.
			@unlink( $temp );
			return new WP_Error(
				'invalid_path',
				__( 'The media folder is not valid.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename,WordPress.PHP.NoSilencedErrors.Discouraged -- atomic replace on the same filesystem.
		if ( ! @rename( $temp, $target ) ) {
			if ( file_exists( $temp ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- cleanup temp file after failed rename.
				@unlink( $temp );
			}
			return new WP_Error(
				'write_failed',
				__( 'The uploaded image could not be saved.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}

		$relative = $directory . '/' . basename( $target );
		return array(
			'relative_path' => $relative,
			'filename'      => basename( $target ),
			'mime'          => self::mime_for( $target ),
			'bytes'         => $size,
			'url'           => self::asset_url( $relative ),
		);
	}

	/**
	 * Compute a Markdown-relative link from a page path to an asset path.
	 *
	 * @since 0.12.0
	 *
	 * @param string $page_relative  Page relative path (e.g. guides/setup.md).
	 * @param string $asset_relative Asset relative path (e.g. assets/diagram.png).
	 * @return string Relative link (e.g. ../assets/diagram.png).
	 */
	public static function relative_link( $page_relative, $asset_relative ) {
		$page_relative = str_replace( '\\', '/', (string) $page_relative );
		$page_dir      = dirname( $page_relative );
		$from          = ( '.' === $page_dir || '' === $page_dir || '/' === $page_dir )
			? array()
			: array_values( array_filter( explode( '/', $page_dir ), 'strlen' ) );
		$to            = array_values( array_filter( explode( '/', str_replace( '\\', '/', (string) $asset_relative ) ), 'strlen' ) );
		if ( empty( $to ) ) {
			return '';
		}

		$common = 0;
		$max    = min( count( $from ), count( $to ) - 1 );
		while ( $common < $max && $from[ $common ] === $to[ $common ] ) {
			++$common;
		}

		$up       = array_fill( 0, count( $from ) - $common, '..' );
		$down     = array_slice( $to, $common );
		$segments = array_merge( $up, $down );
		return implode( '/', $segments );
	}

	/**
	 * Handle POST /editor/media — validates the request and stores the image.
	 *
	 * @since 0.12.0
	 *
	 * @param WP_REST_Request $request REST request (multipart `file`, optional `directory`, `slug`).
	 * @return array|WP_Error `{ relative_path, filename, mime, bytes, url, relative_link?, markdown? }`.
	 */
	public static function handle_rest_upload( $request ) {
		$files = method_exists( $request, 'get_file_params' ) ? $request->get_file_params() : array();
		$file  = isset( $files['file'] ) && is_array( $files['file'] ) ? $files['file'] : null;
		if ( null === $file || empty( $file['tmp_name'] ) ) {
			return new WP_Error(
				'missing_file',
				__( 'No uploaded file was received.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		$error = isset( $file['error'] ) ? (int) $file['error'] : 0;
		if ( in_array( $error, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
			return new WP_Error(
				'too_large',
				__( 'The uploaded image is larger than the 5 MB limit.', 'nvoos-docs-hub' ),
				array( 'status' => 413 )
			);
		}
		if ( UPLOAD_ERR_OK !== $error ) {
			return new WP_Error(
				'upload_failed',
				__( 'The upload failed. Please try again.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		$directory = $request->get_param( 'directory' );
		$directory = ( null === $directory || '' === $directory ) ? self::DEFAULT_DIRECTORY : (string) $directory;

		$result = self::store_upload(
			(string) $file['tmp_name'],
			isset( $file['name'] ) ? (string) $file['name'] : '',
			$directory
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$slug = (string) $request->get_param( 'slug' );
		if ( '' !== $slug && class_exists( 'NV_oOS_Docs_Hub_Writer' ) ) {
			$page = NV_oOS_Docs_Hub_Writer::get_page( $slug );
			if ( ! is_wp_error( $page ) ) {
				$link                    = self::relative_link( $page['relative_path'], $result['relative_path'] );
				$result['relative_link'] = $link;
				$alt                     = trim( (string) preg_replace( '/[-_]+/', ' ', (string) pathinfo( $result['filename'], PATHINFO_FILENAME ) ) );
				$result['markdown']      = '![' . str_replace( array( '[', ']' ), '', $alt ) . '](' . $link . ')';
			}
		}

		return $result;
	}
}
