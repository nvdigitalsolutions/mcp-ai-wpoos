<?php
/**
 * NV oOS Docs Hub — Content health audit and verification writer.
 *
 * Combines lint results, broken links, expired verification, stale pages and
 * missing owners into a stored audit snapshot for the Insights dashboard, and
 * provides a symlink-safe Markdown frontmatter writer for `wp nvoos-docs verify`.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Audit and verification class.
 *
 * @since 0.8.0
 */
class NV_oOS_Docs_Hub_Audit {

	/**
	 * Option storing the latest audit snapshot.
	 *
	 * @var string
	 */
	const SNAPSHOT_OPTION = 'nvoos_docs_hub_audit_summary';

	/**
	 * Empty audit summary shape.
	 *
	 * @since 0.8.0
	 *
	 * @return array
	 */
	public static function default_summary() {
		return array(
			'generated_at'  => 0,
			'total_pages'   => 0,
			'expired'       => 0,
			'expired_pages' => array(),
			'stale'         => 0,
			'stale_pages'   => array(),
			'unowned'       => 0,
			'unowned_pages' => array(),
			'broken_links'  => 0,
			'lint'          => array(
				'errors'   => 0,
				'warnings' => 0,
			),
		);
	}

	/**
	 * Compute the audit summary from a manifest.
	 *
	 * @since 0.8.0
	 *
	 * @param array|null $manifest Optional manifest (defaults to live cache).
	 * @return array
	 */
	public static function compute( $manifest = null ) {
		$summary = self::default_summary();
		if ( null === $manifest ) {
			$cache    = new NV_oOS_Docs_Hub_Cache();
			$manifest = $cache->get_manifest();
		}
		if ( ! is_array( $manifest ) ) {
			return $summary;
		}

		$settings         = NV_oOS_Docs_Hub_Plugin::get_settings();
		$default_interval = max( 1, (int) ( $settings['review_interval_days'] ?? 90 ) );
		$now              = time();
		$slug_map         = isset( $manifest['slug_map'] ) && is_array( $manifest['slug_map'] ) ? $manifest['slug_map'] : array();
		$tree             = isset( $manifest['tree'] ) && is_array( $manifest['tree'] ) ? $manifest['tree'] : array();
		$seen             = array();
		$limit            = 100;

		foreach ( $tree as $group ) {
			if ( ! is_array( $group ) || empty( $group['pages'] ) || ! is_array( $group['pages'] ) ) {
				continue;
			}
			foreach ( $group['pages'] as $page ) {
				if ( ! is_array( $page ) || empty( $page['slug'] ) ) {
					continue;
				}
				$slug = (string) $page['slug'];
				if ( isset( $seen[ $slug ] ) ) {
					continue;
				}
				$seen[ $slug ] = true;
				$entry         = array_merge( $page, isset( $slug_map[ $slug ] ) && is_array( $slug_map[ $slug ] ) ? $slug_map[ $slug ] : array() );
				$title         = isset( $entry['title'] ) ? (string) $entry['title'] : $slug;
				++$summary['total_pages'];

				$verification = isset( $entry['verification'] ) && is_array( $entry['verification'] ) ? $entry['verification'] : array();
				$status       = isset( $verification['status'] ) ? (string) $verification['status'] : 'not_verified';
				if ( 'expired' === $status || 'expired' === (string) ( $verification['stored_status'] ?? '' ) ) {
					++$summary['expired'];
					if ( count( $summary['expired_pages'] ) < $limit ) {
						$summary['expired_pages'][] = array(
							'slug'      => $slug,
							'title'     => $title,
							'expiresAt' => isset( $verification['expiresAt'] ) ? (string) $verification['expiresAt'] : '',
						);
					}
				}

				$interval = isset( $entry['review_interval_days'] ) && is_numeric( $entry['review_interval_days'] ) && (int) $entry['review_interval_days'] > 0
					? (int) $entry['review_interval_days']
					: $default_interval;
				$modified = isset( $entry['last_modified'] ) ? (int) $entry['last_modified'] : 0;
				if ( $modified > 0 && ( $now - $modified ) > ( $interval * DAY_IN_SECONDS ) ) {
					++$summary['stale'];
					if ( count( $summary['stale_pages'] ) < $limit ) {
						$summary['stale_pages'][] = array(
							'slug'          => $slug,
							'title'         => $title,
							'last_modified' => $modified,
							'age_days'      => (int) floor( ( $now - $modified ) / DAY_IN_SECONDS ),
						);
					}
				}

				$owner = isset( $entry['owner'] ) ? trim( (string) $entry['owner'] ) : '';
				if ( '' === $owner ) {
					++$summary['unowned'];
					if ( count( $summary['unowned_pages'] ) < $limit ) {
						$summary['unowned_pages'][] = array(
							'slug'  => $slug,
							'title' => $title,
						);
					}
				}
			}
		}

		$summary['broken_links'] = isset( $manifest['broken_links'] ) && is_array( $manifest['broken_links'] ) ? count( $manifest['broken_links'] ) : 0;
		$lint                    = isset( $manifest['lint_summary'] ) && is_array( $manifest['lint_summary'] ) ? $manifest['lint_summary'] : array();
		$summary['lint']         = array(
			'errors'   => (int) ( $lint['errors'] ?? 0 ),
			'warnings' => (int) ( $lint['warnings'] ?? 0 ),
		);
		$summary['generated_at'] = $now;

		return $summary;
	}

	/**
	 * Recompute and store the audit snapshot option.
	 *
	 * @since 0.8.0
	 *
	 * @param array|null $manifest Optional manifest.
	 * @return array Stored summary.
	 */
	public static function refresh( $manifest = null ) {
		$summary = self::compute( $manifest );
		update_option( self::SNAPSHOT_OPTION, $summary, false );
		return $summary;
	}

	/**
	 * Return the stored audit snapshot, or compute one when absent.
	 *
	 * @since 0.8.0
	 *
	 * @return array
	 */
	public static function get_summary() {
		$stored = get_option( self::SNAPSHOT_OPTION, null );
		if ( is_array( $stored ) && isset( $stored['generated_at'] ) ) {
			return array_merge( self::default_summary(), $stored );
		}
		return self::compute();
	}

	/**
	 * Cron callback: refresh the audit snapshot.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	public static function run_cron() {
		self::refresh();
	}

	/**
	 * Update a page's frontmatter verification block.
	 *
	 * Only pages from the uploads local source are editable by default; the
	 * allowed sources and base directory are filterable. Symlinks and paths
	 * escaping the source root are rejected.
	 *
	 * @since 0.8.0
	 *
	 * @param string $slug Page slug.
	 * @param array  $args Optional: days (int, default 90), status (verified|outdated|not_verified),
	 *                     no_verify (bool), verified_by (int).
	 * @return array|WP_Error Updated verification fields or error.
	 */
	public static function verify( $slug, $args = array() ) {
		$args = is_array( $args ) ? $args : array();

		if ( class_exists( 'NV_oOS_Docs_Hub_Feedback' ) ) {
			$slug = NV_oOS_Docs_Hub_Feedback::normalize_target( (string) $slug );
		} else {
			$slug = trim( (string) $slug, '/' );
			$slug = preg_match( '/^[a-z0-9_\-\/]{1,200}$/', $slug ) ? $slug : '';
		}
		if ( '' === $slug ) {
			return new WP_Error( 'invalid_params', __( 'Provide a valid page slug.', 'nvoos-docs-hub' ) );
		}

		$cache   = new NV_oOS_Docs_Hub_Cache();
		$payload = $cache->get_page( $slug );
		if ( ! is_array( $payload ) ) {
			return new WP_Error( 'not_found', __( 'Page not found.', 'nvoos-docs-hub' ) );
		}

		$source   = isset( $payload['source'] ) ? (string) $payload['source'] : 'uploads';
		$relative = isset( $payload['relative_path'] ) ? str_replace( '\\', '/', (string) $payload['relative_path'] ) : '';
		if ( '' === $relative ) {
			return new WP_Error( 'not_editable', __( 'This page has no local file path.', 'nvoos-docs-hub' ) );
		}

		$allowed_sources = (array) apply_filters( 'nvoos_docs_hub_verify_sources', array( 'uploads' ), $slug, $payload );
		if ( ! in_array( $source, $allowed_sources, true ) ) {
			return new WP_Error( 'not_editable', __( 'This page source is read-only; frontmatter cannot be modified.', 'nvoos-docs-hub' ) );
		}

		$base      = (string) apply_filters( 'nvoos_docs_hub_verify_base_dir', NV_oOS_Docs_Hub_Plugin::uploads_docs_dir(), $slug, $payload );
		$base_real = realpath( $base );
		if ( false === $base_real || ! is_dir( $base_real ) ) {
			return new WP_Error( 'invalid_path', __( 'The uploads documentation directory does not exist.', 'nvoos-docs-hub' ) );
		}
		if ( false !== strpos( $relative, '..' ) || 0 === strpos( $relative, '/' ) ) {
			return new WP_Error( 'invalid_path', __( 'Invalid page path.', 'nvoos-docs-hub' ) );
		}

		$path = $base_real . DIRECTORY_SEPARATOR . ltrim( $relative, '/' );
		if ( is_link( $path ) ) {
			return new WP_Error( 'invalid_path', __( 'Symlinked files cannot be verified.', 'nvoos-docs-hub' ) );
		}
		$real = realpath( $path );
		if ( false === $real || ! is_file( $real ) ) {
			return new WP_Error( 'not_found', __( 'The page file was not found on disk.', 'nvoos-docs-hub' ) );
		}
		$prefix = rtrim( $base_real, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
		if ( 0 !== strpos( $real, $prefix ) ) {
			return new WP_Error( 'invalid_path', __( 'The page file escapes the documentation directory.', 'nvoos-docs-hub' ) );
		}
		$writable = function_exists( 'wp_is_writable' ) ? wp_is_writable( $real ) : is_writable( $real ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Fallback for older WordPress versions.
		if ( ! is_readable( $real ) || ! $writable ) {
			return new WP_Error( 'not_writable', __( 'The page file is not writable.', 'nvoos-docs-hub' ) );
		}
		$size = filesize( $real );
		if ( false !== $size && $size > 5 * MB_IN_BYTES ) {
			return new WP_Error( 'too_large', __( 'The page file is too large to update.', 'nvoos-docs-hub' ) );
		}

		$content = file_get_contents( $real ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local uploads Markdown file.
		if ( false === $content ) {
			return new WP_Error( 'read_failed', __( 'Could not read the page file.', 'nvoos-docs-hub' ) );
		}

		$existing = array();
		if ( class_exists( 'NV_oOS_Docs_Hub_Frontmatter' ) ) {
			$parser   = new NV_oOS_Docs_Hub_Frontmatter();
			$parsed   = $parser->parse( $content );
			$existing = isset( $parsed['data']['verification'] ) && is_array( $parsed['data']['verification'] ) ? $parsed['data']['verification'] : array();
		}

		$no_verify = ! empty( $args['no_verify'] );
		$status    = $no_verify ? 'not_verified' : strtolower( trim( (string) ( $args['status'] ?? 'verified' ) ) );
		if ( ! in_array( $status, array( 'verified', 'outdated', 'not_verified' ), true ) ) {
			return new WP_Error( 'invalid_status', __( 'Status must be verified, outdated or not_verified.', 'nvoos-docs-hub' ) );
		}

		$days        = isset( $args['days'] ) ? (int) $args['days'] : 90;
		$days        = max( 1, min( 3650, $days ) );
		$owner       = isset( $existing['owner'] ) ? trim( (string) $existing['owner'] ) : '';
		$expires     = isset( $existing['expiresAt'] ) ? (string) $existing['expiresAt'] : '';
		$verified_at = isset( $existing['verifiedAt'] ) ? (string) $existing['verifiedAt'] : '';
		$verified_by = isset( $existing['verifiedBy'] ) ? (int) $existing['verifiedBy'] : 0;

		if ( 'verified' === $status ) {
			$expires     = gmdate( 'Y-m-d', time() + ( $days * DAY_IN_SECONDS ) );
			$verified_at = gmdate( 'c' );
			$verified_by = isset( $args['verified_by'] ) ? (int) $args['verified_by'] : (int) get_current_user_id();
		} elseif ( 'not_verified' === $status ) {
			$expires     = '';
			$verified_at = '';
			$verified_by = 0;
		}

		$block   = array( 'verification:' );
		$block[] = '  status: ' . $status;
		if ( '' !== $expires ) {
			$block[] = '  expiresAt: "' . str_replace( '"', '', $expires ) . '"';
		}
		if ( '' !== $verified_at ) {
			$block[] = '  verifiedAt: "' . str_replace( '"', '', $verified_at ) . '"';
		}
		if ( $verified_by > 0 ) {
			$block[] = '  verifiedBy: ' . $verified_by;
		}
		if ( '' !== $owner ) {
			$owner   = preg_replace( '/[\r\n]+/', ' ', $owner );
			$block[] = '  owner: ' . $owner;
		}

		$updated = self::replace_verification_block( $content, $block );
		if ( null === $updated ) {
			return new WP_Error( 'write_failed', __( 'Could not update the frontmatter block.', 'nvoos-docs-hub' ) );
		}

		$tmp = tempnam( dirname( $real ), 'nvoos-docs-' );
		if ( false === $tmp ) {
			return new WP_Error( 'write_failed', __( 'Could not create a temporary file.', 'nvoos-docs-hub' ) );
		}
		$written = file_put_contents( $tmp, $updated ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Atomic local write.
		if ( false === $written ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			return new WP_Error( 'write_failed', __( 'Could not write the updated page file.', 'nvoos-docs-hub' ) );
		}
		$perms = fileperms( $real );
		if ( false !== $perms ) {
			@chmod( $tmp, $perms & 0777 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		}
		if ( ! @rename( $tmp, $real ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			return new WP_Error( 'write_failed', __( 'Could not replace the page file.', 'nvoos-docs-hub' ) );
		}

		$result = array(
			'slug'       => $slug,
			'path'       => $relative,
			'status'     => $status,
			'expiresAt'  => $expires,
			'verifiedAt' => $verified_at,
			'verifiedBy' => $verified_by,
		);

		/**
		 * Fires after a page's verification frontmatter is updated.
		 *
		 * @since 0.8.0
		 *
		 * @param string $slug   Page slug.
		 * @param array  $result Updated verification fields.
		 */
		do_action( 'nvoos_docs_hub_page_verified', $slug, $result );

		return $result;
	}

	/**
	 * Replace or prepend the verification block in Markdown frontmatter.
	 *
	 * @since 0.8.0
	 *
	 * @param string   $content Raw Markdown content.
	 * @param string[] $block   Verification YAML lines (first line is `verification:`).
	 * @return string|null Updated content or null on failure.
	 */
	private static function replace_verification_block( $content, $block ) {
		$content = (string) $content;
		$bom     = '';
		if ( 0 === strpos( $content, "\xEF\xBB\xBF" ) ) {
			$bom     = "\xEF\xBB\xBF";
			$content = substr( $content, 3 );
		}

		$verification_text = implode( "\n", $block );

		if ( preg_match( '/^---[ \t]*\r?\n(.*?)\r?\n---[ \t]*(?:\r?\n|$)/s', $content, $matches ) ) {
			$frontmatter = $matches[1];
			$remainder   = substr( $content, strlen( $matches[0] ) );
			$lines       = preg_split( '/\r?\n/', $frontmatter );
			$kept        = array();
			$skipping    = false;
			foreach ( (array) $lines as $line ) {
				if ( ! $skipping && preg_match( '/^verification\s*:/', $line ) ) {
					$skipping = true;
					continue;
				}
				if ( $skipping ) {
					if ( '' === trim( $line ) || preg_match( '/^[ \t]/', $line ) ) {
						continue;
					}
					$skipping = false;
				}
				$kept[] = $line;
			}
			$new_frontmatter = implode( "\n", array_merge( $kept, array( $verification_text ) ) );
			return $bom . "---\n" . $new_frontmatter . "\n---\n" . $remainder;
		}

		$body_start = 0 === strpos( $content, '---' ) ? $content : $content;
		return $bom . "---\n" . $verification_text . "\n---\n" . $body_start;
	}
}
