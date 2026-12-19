<?php
/**
 * NV oOS Docs Hub — Optional GitHub PR authoring mode.
 *
 * Lets editors propose changes to documentation pages imported from GitHub
 * repositories by opening a pull request: creates a branch, commits the
 * updated Markdown file through the GitHub Contents API and opens a pull
 * request against the configured branch (or the repository default branch).
 * Pull requests are never merged automatically.
 *
 * Security model:
 *  - Opt-in (`github_pr_mode_enabled`, default off) and requires a write-scoped
 *    GitHub token stored separately in a non-autoloaded option
 *    (`nvoos_docs_hub_github_write_token`) or the
 *    `NVOOS_DOCS_HUB_GITHUB_WRITE_TOKEN` constant (constant wins).
 *  - The token is never localized to JavaScript, never returned in settings
 *    arrays or error messages, and is sent only to `api.github.com` as an
 *    `Authorization: Bearer` header.
 *  - Every request targets a fixed `https://api.github.com` URL (no custom
 *    hosts), uses `wp_safe_remote_request()` (unsafe-URL rejection), no
 *    cookies, redirects disabled, a bounded timeout and a 1 MB response cap.
 *  - No requests are made unless an editor explicitly confirms the proposal.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.13.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GitHub pull-request authoring service.
 *
 * @since 0.13.0
 */
class NV_oOS_Docs_Hub_GitHub_PR {

	/**
	 * Option key for the write-scoped GitHub token (autoload disabled).
	 *
	 * @var string
	 */
	const TOKEN_OPTION = 'nvoos_docs_hub_github_write_token';

	/**
	 * WP-config.php constant overriding the stored token.
	 *
	 * @var string
	 */
	const TOKEN_CONSTANT = 'NVOOS_DOCS_HUB_GITHUB_WRITE_TOKEN';

	/**
	 * Only host that may be contacted for PR authoring.
	 *
	 * @var string
	 */
	const API_HOST = 'api.github.com';

	/**
	 * Base URL for GitHub API requests.
	 *
	 * @var string
	 */
	const API_BASE = 'https://api.github.com';

	/**
	 * Maximum token length accepted.
	 *
	 * @var int
	 */
	const MAX_TOKEN_LENGTH = 512;

	/**
	 * Maximum accepted GitHub response body size in bytes (1 MB).
	 *
	 * @var int
	 */
	const MAX_RESPONSE_BYTES = 1048576;

	/**
	 * HTTP timeout in seconds.
	 *
	 * @var int
	 */
	const HTTP_TIMEOUT = 20;

	/**
	 * Maximum generated branch name length.
	 *
	 * @var int
	 */
	const MAX_BRANCH_NAME = 80;

	/**
	 * Maximum slug fragment length inside a generated branch name.
	 *
	 * @var int
	 */
	const MAX_BRANCH_SLUG = 50;

	/**
	 * Maximum pull-request / commit title length.
	 *
	 * @var int
	 */
	const MAX_TITLE = 120;

	/**
	 * Maximum pull-request body length.
	 *
	 * @var int
	 */
	const MAX_BODY = 4000;

	/**
	 * Maximum change summary length.
	 *
	 * @var int
	 */
	const MAX_MESSAGE = 200;

	/**
	 * Maximum repository file path length.
	 *
	 * @var int
	 */
	const MAX_REPO_PATH = 400;

	// -------------------------------------------------------------------------
	// Settings and token storage
	// -------------------------------------------------------------------------

	/**
	 * Whether PR authoring is enabled in the settings.
	 *
	 * @since 0.13.0
	 *
	 * @param array|null $settings Optional settings array.
	 * @return bool
	 */
	public static function is_enabled( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : NV_oOS_Docs_Hub_Plugin::get_settings();
		return ! empty( $settings['github_pr_mode_enabled'] );
	}

	/**
	 * Whether PR authoring is enabled and a write token is configured.
	 *
	 * @since 0.13.0
	 *
	 * @param array|null $settings Optional settings array.
	 * @return bool
	 */
	public static function is_available( $settings = null ) {
		return self::is_enabled( $settings ) && self::has_token();
	}

	/**
	 * Read the configured write token (constant override wins).
	 *
	 * @since 0.13.0
	 *
	 * @return string Empty string when no token is configured.
	 */
	public static function get_token() {
		if ( defined( self::TOKEN_CONSTANT ) ) {
			$constant = constant( self::TOKEN_CONSTANT );
			if ( is_string( $constant ) && '' !== trim( $constant ) ) {
				return self::sanitize_token( $constant );
			}
		}
		$stored = get_option( self::TOKEN_OPTION, '' );
		return is_string( $stored ) ? $stored : '';
	}

	/**
	 * Whether a write token is configured (option or constant).
	 *
	 * @since 0.13.0
	 *
	 * @return bool
	 */
	public static function has_token() {
		return '' !== self::get_token();
	}

	/**
	 * Where the active token comes from.
	 *
	 * @since 0.13.0
	 *
	 * @return string constant|option|none
	 */
	public static function get_token_source() {
		if ( defined( self::TOKEN_CONSTANT ) ) {
			$constant = constant( self::TOKEN_CONSTANT );
			if ( is_string( $constant ) && '' !== trim( $constant ) ) {
				return 'constant';
			}
		}
		return '' !== self::get_token() ? 'option' : 'none';
	}

	/**
	 * Persist the write token in the autoload-off option.
	 *
	 * @since 0.13.0
	 *
	 * @param string $token Raw token (already sanitized).
	 * @return void
	 */
	public static function save_token( $token ) {
		$token = self::sanitize_token( $token );
		if ( '' === $token ) {
			self::clear_token();
			return;
		}
		// The third argument forces autoload off so the secret never lands in
		// the alloptions cache.
		update_option( self::TOKEN_OPTION, $token, false );
	}

	/**
	 * Remove the stored write token.
	 *
	 * @since 0.13.0
	 *
	 * @return void
	 */
	public static function clear_token() {
		delete_option( self::TOKEN_OPTION );
	}

	/**
	 * Sanitize a write token value.
	 *
	 * @since 0.13.0
	 *
	 * @param mixed $token Raw token.
	 * @return string
	 */
	public static function sanitize_token( $token ) {
		$token = is_scalar( $token ) ? (string) $token : '';
		$token = preg_replace( '/[\x00-\x20\x7F]+/', '', $token );
		$token = trim( (string) $token );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $token, 0, self::MAX_TOKEN_LENGTH );
		}
		return substr( $token, 0, self::MAX_TOKEN_LENGTH );
	}

	/**
	 * Mask a token for display (last four characters only).
	 *
	 * @since 0.13.0
	 *
	 * @param string $token Token value.
	 * @return string
	 */
	public static function mask_token( $token ) {
		$token = (string) $token;
		if ( '' === $token ) {
			return '';
		}
		$tail = strlen( $token ) > 4 ? substr( $token, -4 ) : '';
		return '••••' . $tail;
	}

	/**
	 * Sanitize the settings fields owned by PR authoring.
	 *
	 * Handles the `github_pr_mode_enabled` toggle and the separate write-token
	 * option as a side effect. The token never enters the returned settings
	 * array — an empty token input preserves the existing value unless the
	 * clear checkbox is ticked.
	 *
	 * @since 0.13.0
	 *
	 * @param array $input Raw settings input.
	 * @return array Settings keys to merge.
	 */
	public static function sanitize_fields( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = array(
			'github_pr_mode_enabled' => ! empty( $input['github_pr_mode_enabled'] ),
		);

		$clear   = ! empty( $input['github_write_token_clear'] );
		$new_key = isset( $input['github_write_token'] ) ? self::sanitize_token( $input['github_write_token'] ) : '';
		if ( $clear ) {
			self::clear_token();
		} elseif ( '' !== $new_key ) {
			self::save_token( $new_key );
		}

		return $out;
	}

	/**
	 * Find the configured remote repository row matching owner/repo.
	 *
	 * @since 0.13.0
	 *
	 * @param string     $owner    GitHub owner.
	 * @param string     $repo     GitHub repository.
	 * @param array|null $settings Optional settings array.
	 * @return array Matching repo config row or empty array.
	 */
	public static function find_repo_config( $owner, $repo, $settings = null ) {
		$settings = is_array( $settings ) ? $settings : NV_oOS_Docs_Hub_Plugin::get_settings();
		$repos    = isset( $settings['remote_repos'] ) && is_array( $settings['remote_repos'] ) ? $settings['remote_repos'] : array();
		$needle   = strtolower( trim( (string) $owner ) ) . '|' . strtolower( trim( (string) $repo ) );
		foreach ( $repos as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$key = strtolower( trim( (string) ( $row['owner'] ?? '' ) ) ) . '|' . strtolower( trim( (string) ( $row['repo'] ?? '' ) ) );
			if ( $key === $needle ) {
				return $row;
			}
		}
		return array();
	}

	// -------------------------------------------------------------------------
	// Manifest helpers (remote page discovery + reading)
	// -------------------------------------------------------------------------

	/**
	 * Cached manifest slug map (empty when no manifest is available).
	 *
	 * @since 0.13.0
	 *
	 * @return array
	 */
	public static function manifest_slug_map() {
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

	/**
	 * Extract GitHub repository metadata from a manifest slug-map entry.
	 *
	 * Falls back to parsing `remote_url` for manifests cached before 0.13.0.
	 *
	 * @since 0.13.0
	 *
	 * @param array $entry Manifest slug-map entry.
	 * @return array Empty array when the entry lacks a valid repo mapping.
	 */
	public static function remote_meta( $entry ) {
		if ( ! is_array( $entry ) ) {
			return array();
		}
		$owner = isset( $entry['repo_owner'] ) ? (string) $entry['repo_owner'] : '';
		$repo  = isset( $entry['repo_name'] ) ? (string) $entry['repo_name'] : '';
		$path  = isset( $entry['repo_path'] ) ? (string) $entry['repo_path'] : '';
		$url   = isset( $entry['remote_url'] ) ? (string) $entry['remote_url'] : '';
		if ( ( '' === $owner || '' === $repo || '' === $path ) && '' !== $url ) {
			if ( preg_match( '#^https://github\.com/([^/]+)/([^/]+)/blob/[^/]+/(.+)$#', $url, $m ) ) {
				if ( '' === $owner ) {
					$owner = rawurldecode( $m[1] );
				}
				if ( '' === $repo ) {
					$repo = rawurldecode( $m[2] );
				}
				if ( '' === $path ) {
					$path = rawurldecode( $m[3] );
				}
			}
		}
		if ( '' === $owner || '' === $repo ) {
			return array();
		}
		if ( ! preg_match( '/^[a-zA-Z0-9_.\-]+$/', $owner ) || ! preg_match( '/^[a-zA-Z0-9_.\-]+$/', $repo ) ) {
			return array();
		}
		$path = self::sanitize_repo_path( $path );
		if ( is_wp_error( $path ) || '' === $path ) {
			return array();
		}
		return array(
			'owner'      => $owner,
			'repo'       => $repo,
			'path'       => $path,
			'ref'        => isset( $entry['repo_ref'] ) ? (string) $entry['repo_ref'] : '',
			'remote_url' => $url,
		);
	}

	/**
	 * Find the manifest slug-map entry for a remote page.
	 *
	 * @since 0.13.0
	 *
	 * @param string $slug Page slug.
	 * @return array Entry or empty array.
	 */
	public static function get_remote_entry( $slug ) {
		$slug = strtolower( trim( (string) $slug ) );
		if ( '' === $slug ) {
			return array();
		}
		$map = self::manifest_slug_map();
		if ( ! isset( $map[ $slug ] ) || ! is_array( $map[ $slug ] ) ) {
			return array();
		}
		$entry = $map[ $slug ];
		if ( 'remote' !== ( isset( $entry['source'] ) ? (string) $entry['source'] : '' ) ) {
			return array();
		}
		return $entry;
	}

	/**
	 * List remote pages that can be proposed as pull requests.
	 *
	 * @since 0.13.0
	 *
	 * @return array<int,array>
	 */
	public static function list_pages() {
		$map  = self::manifest_slug_map();
		$rows = array();
		foreach ( $map as $slug => $entry ) {
			if ( ! is_array( $entry ) || 'remote' !== ( isset( $entry['source'] ) ? (string) $entry['source'] : '' ) ) {
				continue;
			}
			$meta = self::remote_meta( $entry );
			if ( empty( $meta ) ) {
				continue;
			}
			$path                   = isset( $entry['path'] ) ? (string) $entry['path'] : '';
			$rows[ (string) $slug ] = array(
				'slug'          => (string) $slug,
				'title'         => isset( $entry['title'] ) ? (string) $entry['title'] : '',
				'relative_path' => isset( $entry['relative_path'] ) ? (string) $entry['relative_path'] : '',
				'status'        => isset( $entry['status'] ) ? (string) $entry['status'] : 'published',
				'type'          => isset( $entry['type'] ) ? (string) $entry['type'] : '',
				'last_modified' => ( '' !== $path && is_file( $path ) ) ? (int) filemtime( $path ) : 0,
				'bytes'         => ( '' !== $path && is_file( $path ) ) ? (int) filesize( $path ) : 0,
				'in_manifest'   => true,
				'editable'      => false,
				'propose'       => true,
				'remote'        => array(
					'owner'      => $meta['owner'],
					'repo'       => $meta['repo'],
					'path'       => $meta['path'],
					'remote_url' => $meta['remote_url'],
				),
			);
		}
		ksort( $rows, SORT_STRING );
		return array_values( $rows );
	}

	/**
	 * Read a remote page for the editor (body, frontmatter, repo metadata).
	 *
	 * Reads the local cached copy created by the remote importer; no GitHub
	 * request is made.
	 *
	 * @since 0.13.0
	 *
	 * @param string $slug Page slug.
	 * @return array|WP_Error
	 */
	public static function read_for_edit( $slug ) {
		$slug = NV_oOS_Docs_Hub_Writer::sanitize_slug( $slug );
		if ( is_wp_error( $slug ) ) {
			return $slug;
		}

		$entry = self::get_remote_entry( $slug );
		if ( empty( $entry ) ) {
			return new WP_Error(
				'not_remote',
				__( 'This page is not from a remote GitHub repository.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}

		$meta = self::remote_meta( $entry );
		if ( empty( $meta ) ) {
			return new WP_Error(
				'not_remote',
				__( 'GitHub repository details for this page are incomplete. Rebuild the documentation index and try again.', 'nvoos-docs-hub' ),
				array( 'status' => 409 )
			);
		}

		$path = isset( $entry['path'] ) ? (string) $entry['path'] : '';
		if ( '' === $path || ! is_file( $path ) || is_link( $path ) ) {
			return new WP_Error(
				'not_found',
				__( 'The cached copy of this page is not available. Rebuild the documentation index and try again.', 'nvoos-docs-hub' ),
				array( 'status' => 404 )
			);
		}

		// The cached copy must live inside the uploads directory.
		$uploads = wp_upload_dir();
		$base    = isset( $uploads['basedir'] ) ? realpath( (string) $uploads['basedir'] ) : false;
		$real    = realpath( $path );
		$base_n  = false !== $base ? rtrim( str_replace( '\\', '/', $base ), '/' ) . '/' : '';
		$real_n  = false !== $real ? str_replace( '\\', '/', $real ) : '';
		if ( false === $base || false === $real || 0 !== strpos( $real_n, $base_n ) ) {
			return new WP_Error(
				'not_found',
				__( 'The cached copy of this page is not available.', 'nvoos-docs-hub' ),
				array( 'status' => 404 )
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local cached copy inside the uploads directory.
		$raw = file_get_contents( $real );
		if ( false === $raw ) {
			return new WP_Error(
				'read_failed',
				__( 'The cached copy of this page could not be read.', 'nvoos-docs-hub' ),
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
		$body   = NV_oOS_Docs_Hub_Writer::normalize_body( self::strip_frontmatter_block( $raw ) );

		$title = isset( $entry['title'] ) ? trim( (string) $entry['title'] ) : '';
		if ( '' === $title && isset( $parsed['data']['title'] ) && is_scalar( $parsed['data']['title'] ) ) {
			$title = trim( (string) $parsed['data']['title'] );
		}
		if ( '' === $title && preg_match( '/^#\s+(.+)$/m', $body, $m ) ) {
			$title = trim( wp_strip_all_tags( $m[1] ) );
		}
		if ( '' === $title ) {
			$title = basename( isset( $entry['relative_path'] ) ? (string) $entry['relative_path'] : $slug, '.md' );
		}

		return array(
			'slug'               => (string) $slug,
			'relative_path'      => isset( $entry['relative_path'] ) ? (string) $entry['relative_path'] : '',
			'source'             => 'remote',
			'title'              => $title,
			'last_modified'      => (int) filemtime( $real ),
			'bytes'              => strlen( $raw ),
			'content'            => $body,
			'frontmatter'        => $parsed['data'],
			'frontmatter_errors' => $parsed['errors'],
			'editable'           => false,
			'propose'            => true,
			'remote'             => array(
				'owner'      => $meta['owner'],
				'repo'       => $meta['repo'],
				'path'       => $meta['path'],
				'remote_url' => $meta['remote_url'],
			),
		);
	}

	// -------------------------------------------------------------------------
	// Validation helpers
	// -------------------------------------------------------------------------

	/**
	 * Validate a repository file path.
	 *
	 * @since 0.13.0
	 *
	 * @param string $path Raw repo-relative path.
	 * @return string|WP_Error Normalized path or error.
	 */
	public static function sanitize_repo_path( $path ) {
		$path = str_replace( '\\', '/', trim( (string) $path ) );
		$path = ltrim( $path, '/' );
		$err  = new WP_Error(
			'invalid_path',
			__( 'The repository file path is not valid.', 'nvoos-docs-hub' ),
			array( 'status' => 400 )
		);
		if ( '' === $path || strlen( $path ) > self::MAX_REPO_PATH ) {
			return $err;
		}
		if ( false !== strpos( $path, '..' ) || false !== strpos( $path, '//' ) ) {
			return $err;
		}
		if ( ! preg_match( '#^[A-Za-z0-9_.\-]+(?:/[A-Za-z0-9_.\-]+)*$#', $path ) ) {
			return $err;
		}
		return $path;
	}

	/**
	 * Validate that a URL targets the fixed GitHub API host over HTTPS.
	 *
	 * @since 0.13.0
	 *
	 * @param string $url Full URL.
	 * @return true|WP_Error
	 */
	public static function validate_api_url( $url ) {
		$parts = wp_parse_url( (string) $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return new WP_Error(
				'github_invalid_url',
				__( 'The GitHub API URL is invalid.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}
		if ( 'https' !== strtolower( (string) $parts['scheme'] ) ) {
			return new WP_Error(
				'github_https_required',
				__( 'GitHub API requests must use HTTPS.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}
		if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) {
			return new WP_Error(
				'github_invalid_url',
				__( 'The GitHub API URL must not include credentials.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}
		if ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) {
			return new WP_Error(
				'github_invalid_url',
				__( 'The GitHub API URL uses an unsupported port.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}
		if ( strtolower( (string) $parts['host'] ) !== self::API_HOST ) {
			return new WP_Error(
				'github_bad_host',
				__( 'GitHub PR requests are only allowed to api.github.com.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}
		return true;
	}

	/**
	 * Build a safe feature-branch name for a page slug.
	 *
	 * @since 0.13.0
	 *
	 * @param string $slug Page slug.
	 * @return string Branch name (e.g. `nvoos-docs-guides-welcome-20261218-153000`).
	 */
	public static function branch_name_for( $slug ) {
		$safe = strtolower( (string) $slug );
		$safe = (string) preg_replace( '/[^a-z0-9]+/', '-', $safe );
		$safe = trim( (string) preg_replace( '/-+/', '-', $safe ), '-' );
		$safe = substr( $safe, 0, self::MAX_BRANCH_SLUG );
		$safe = trim( $safe, '-' );
		if ( '' === $safe ) {
			$safe = 'page';
		}
		return 'nvoos-docs-' . $safe . '-' . gmdate( 'Ymd-His' );
	}

	/**
	 * Sanitize a caller-supplied branch name.
	 *
	 * @since 0.13.0
	 *
	 * @param string $branch Raw branch name.
	 * @return string Valid branch name or ''.
	 */
	public static function sanitize_branch_name( $branch ) {
		$branch = strtolower( trim( (string) $branch ) );
		if ( '' === $branch || strlen( $branch ) > self::MAX_BRANCH_NAME ) {
			return '';
		}
		if ( 0 === strpos( $branch, 'refs/' ) || false !== strpos( $branch, '..' ) || false !== strpos( $branch, '//' ) ) {
			return '';
		}
		if ( '/' === substr( $branch, -1 ) || '.' === substr( $branch, -1 ) ) {
			return '';
		}
		if ( ! preg_match( '#^[a-z0-9][a-z0-9\-\/]*$#', $branch ) ) {
			return '';
		}
		return $branch;
	}

	/**
	 * Encode a repository file path for use in a GitHub API URL.
	 *
	 * @since 0.13.0
	 *
	 * @param string $path Normalized repo path.
	 * @return string
	 */
	public static function encode_repo_path( $path ) {
		return implode( '/', array_map( 'rawurlencode', explode( '/', (string) $path ) ) );
	}

	// -------------------------------------------------------------------------
	// Pull-request flow
	// -------------------------------------------------------------------------

	/**
	 * Propose a page change by opening a GitHub pull request.
	 *
	 * Creates a branch from the configured ref (or the repository default
	 * branch), commits the composed Markdown document through the Contents
	 * API and opens a pull request. The pull request is never merged.
	 *
	 * @since 0.13.0
	 *
	 * @param string $slug        Page slug (must be a remote page).
	 * @param string $content     Markdown body (without frontmatter).
	 * @param array  $frontmatter Frontmatter data.
	 * @param array  $args        Optional: user_id, message, branch.
	 * @return array|WP_Error
	 */
	public static function propose( $slug, $content, $frontmatter = array(), $args = array() ) {
		$args     = is_array( $args ) ? $args : array();
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		if ( ! self::is_enabled( $settings ) ) {
			return new WP_Error(
				'pr_disabled',
				__( 'GitHub PR authoring is disabled. Enable it in Settings → NV oOS Docs Hub.', 'nvoos-docs-hub' ),
				array( 'status' => 403 )
			);
		}
		if ( ! self::has_token() ) {
			return new WP_Error(
				'pr_token_missing',
				__( 'No GitHub write token is configured. Add one under Settings → NV oOS Docs Hub → GitHub PR Authoring.', 'nvoos-docs-hub' ),
				array( 'status' => 403 )
			);
		}

		$slug = NV_oOS_Docs_Hub_Writer::sanitize_slug( $slug );
		if ( is_wp_error( $slug ) ) {
			return $slug;
		}

		$entry = self::get_remote_entry( $slug );
		if ( empty( $entry ) ) {
			return new WP_Error(
				'not_remote',
				__( 'Only pages imported from a GitHub repository can be proposed as pull requests.', 'nvoos-docs-hub' ),
				array( 'status' => 400 )
			);
		}
		$meta = self::remote_meta( $entry );
		if ( empty( $meta ) ) {
			return new WP_Error(
				'not_remote',
				__( 'GitHub repository details for this page are incomplete. Rebuild the documentation index and try again.', 'nvoos-docs-hub' ),
				array( 'status' => 409 )
			);
		}

		$content     = is_string( $content ) ? $content : '';
		$frontmatter = is_array( $frontmatter ) ? $frontmatter : array();
		$document    = NV_oOS_Docs_Hub_Writer::compose( $content, $frontmatter );
		if ( strlen( $document ) > NV_oOS_Docs_Hub_Writer::MAX_FILE_BYTES ) {
			return new WP_Error(
				'too_large',
				__( 'The page is too large to submit as a pull request.', 'nvoos-docs-hub' ),
				array( 'status' => 413 )
			);
		}

		$message = isset( $args['message'] ) ? sanitize_text_field( (string) $args['message'] ) : '';
		if ( function_exists( 'mb_substr' ) ) {
			$message = trim( mb_substr( $message, 0, self::MAX_MESSAGE ) );
		} else {
			$message = trim( substr( $message, 0, self::MAX_MESSAGE ) );
		}

		$branch = isset( $args['branch'] ) ? self::sanitize_branch_name( (string) $args['branch'] ) : '';
		if ( '' === $branch ) {
			$branch = self::branch_name_for( $slug );
		}

		$pr             = new self();
		$repo_config    = self::find_repo_config( $meta['owner'], $meta['repo'] );
		$configured_ref = isset( $repo_config['ref'] ) ? (string) $repo_config['ref'] : 'HEAD';

		// 1. Resolve the base branch and its head commit.
		$base = $pr->resolve_base_branch( $meta['owner'], $meta['repo'], $configured_ref );
		if ( is_wp_error( $base ) ) {
			return $base;
		}

		// 2. Create the feature branch.
		$create = $pr->create_branch( $meta['owner'], $meta['repo'], $branch, $base['sha'] );
		if ( is_wp_error( $create ) ) {
			return $create;
		}

		// 3. Read the current file SHA on the new branch.
		$file_sha = $pr->get_file_sha( $meta['owner'], $meta['repo'], $meta['path'], $branch );
		if ( is_wp_error( $file_sha ) ) {
			if ( 'github_not_found' === $file_sha->get_error_code() ) {
				return new WP_Error(
					'file_not_found',
					__( 'The file no longer exists in the repository. Rebuild the index and try again.', 'nvoos-docs-hub' ),
					array(
						'status' => 404,
						'branch' => $branch,
						'base'   => $base['branch'],
					)
				);
			}
			return $file_sha;
		}

		// 4. Commit the updated document on the feature branch.
		$title  = self::build_title( $slug, $message );
		$commit = $pr->commit_file( $meta['owner'], $meta['repo'], $meta['path'], $branch, $document, $file_sha, $title );
		if ( is_wp_error( $commit ) ) {
			$data = $commit->get_error_data();
			$data = is_array( $data ) ? $data : array();
			if ( ! isset( $data['branch'] ) ) {
				$data['branch'] = $branch;
			}
			if ( ! isset( $data['base'] ) ) {
				$data['base'] = $base['branch'];
			}
			return new WP_Error( $commit->get_error_code(), $commit->get_error_message(), $data );
		}

		// 5. Open the pull request (never merged automatically).
		$body = self::build_body( $slug, $meta['path'], $message );
		$pull = $pr->create_pull_request( $meta['owner'], $meta['repo'], $branch, $base['branch'], $title, $body );
		if ( is_wp_error( $pull ) ) {
			$data           = $pull->get_error_data();
			$data           = is_array( $data ) ? $data : array();
			$data['branch'] = $branch;
			$data['base']   = $base['branch'];
			return new WP_Error( $pull->get_error_code(), $pull->get_error_message(), $data );
		}

		$pr_url = isset( $pull['html_url'] ) ? esc_url_raw( (string) $pull['html_url'], array( 'https', 'http' ) ) : '';

		return array(
			'slug'      => (string) $slug,
			'owner'     => $meta['owner'],
			'repo'      => $meta['repo'],
			'path'      => $meta['path'],
			'base'      => $base['branch'],
			'branch'    => $branch,
			'title'     => $title,
			'pr_number' => isset( $pull['number'] ) ? (int) $pull['number'] : 0,
			'pr_url'    => $pr_url,
			'commit'    => isset( $commit['commit']['sha'] ) ? (string) $commit['commit']['sha'] : '',
			'message'   => $message,
		);
	}

	/**
	 * Resolve the base branch name and head commit SHA for a pull request.
	 *
	 * Uses the repo's configured ref when it names an existing branch,
	 * otherwise the repository default branch.
	 *
	 * @since 0.13.0
	 *
	 * @param string $owner          GitHub owner.
	 * @param string $repo           GitHub repository.
	 * @param string $configured_ref Configured ref from the remote repo settings.
	 * @return array|WP_Error `{ branch, sha }`.
	 */
	protected function resolve_base_branch( $owner, $repo, $configured_ref = 'HEAD' ) {
		$default = $this->get_default_branch( $owner, $repo );
		if ( is_wp_error( $default ) ) {
			return $default;
		}

		$candidate = self::branch_candidate( $configured_ref );
		if ( '' !== $candidate && $candidate !== $default ) {
			$sha = $this->get_branch_head( $owner, $repo, $candidate );
			if ( ! is_wp_error( $sha ) ) {
				return array(
					'branch' => $candidate,
					'sha'    => $sha,
				);
			}
			if ( 'github_not_found' !== $sha->get_error_code() ) {
				return $sha;
			}
		}

		$sha = $this->get_branch_head( $owner, $repo, $default );
		if ( is_wp_error( $sha ) ) {
			return $sha;
		}
		return array(
			'branch' => $default,
			'sha'    => $sha,
		);
	}

	/**
	 * Turn a configured ref into a candidate branch name ('' when not a branch).
	 *
	 * @since 0.13.0
	 *
	 * @param string $ref Configured ref (branch, tag, SHA, HEAD, refs/...).
	 * @return string
	 */
	protected static function branch_candidate( $ref ) {
		$ref = trim( (string) $ref );
		if ( '' === $ref || 'HEAD' === strtoupper( $ref ) ) {
			return '';
		}
		if ( preg_match( '/^[0-9a-f]{7,40}$/i', $ref ) ) {
			return ''; // Commit SHA — fall back to the default branch.
		}
		if ( 0 === strpos( $ref, 'refs/heads/' ) ) {
			$ref = substr( $ref, strlen( 'refs/heads/' ) );
		} elseif ( 0 === strpos( $ref, 'refs/' ) ) {
			return ''; // Tag or other non-branch ref.
		}
		if ( strlen( $ref ) > 200 || false !== strpos( $ref, '..' ) ) {
			return '';
		}
		if ( ! preg_match( '#^[A-Za-z0-9_.\-/]+$#', $ref ) ) {
			return '';
		}
		return $ref;
	}

	/**
	 * Fetch the repository's default branch name.
	 *
	 * @since 0.13.0
	 *
	 * @param string $owner GitHub owner.
	 * @param string $repo  GitHub repository.
	 * @return string|WP_Error
	 */
	protected function get_default_branch( $owner, $repo ) {
		$result = $this->api_request( 'GET', '/repos/' . rawurlencode( $owner ) . '/' . rawurlencode( $repo ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$branch = isset( $result['default_branch'] ) ? (string) $result['default_branch'] : '';
		if ( '' === $branch || ! preg_match( '#^[A-Za-z0-9_.\-/]+$#', $branch ) ) {
			return $this->malformed_error();
		}
		return $branch;
	}

	/**
	 * Fetch the head commit SHA of a branch.
	 *
	 * @since 0.13.0
	 *
	 * @param string $owner  GitHub owner.
	 * @param string $repo   GitHub repository.
	 * @param string $branch Branch name.
	 * @return string|WP_Error 40-character commit SHA.
	 */
	protected function get_branch_head( $owner, $repo, $branch ) {
		$encoded = implode( '/', array_map( 'rawurlencode', explode( '/', (string) $branch ) ) );
		$result  = $this->api_request( 'GET', '/repos/' . rawurlencode( $owner ) . '/' . rawurlencode( $repo ) . '/git/ref/heads/' . $encoded );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$sha = isset( $result['object']['sha'] ) ? (string) $result['object']['sha'] : '';
		if ( ! preg_match( '/^[0-9a-f]{40}$/i', $sha ) ) {
			return $this->malformed_error();
		}
		return $sha;
	}

	/**
	 * Create a branch pointing at the given commit.
	 *
	 * @since 0.13.0
	 *
	 * @param string $owner  GitHub owner.
	 * @param string $repo   GitHub repository.
	 * @param string $branch New branch name.
	 * @param string $sha    Base commit SHA.
	 * @return array|WP_Error
	 */
	protected function create_branch( $owner, $repo, $branch, $sha ) {
		$result = $this->api_request(
			'POST',
			'/repos/' . rawurlencode( $owner ) . '/' . rawurlencode( $repo ) . '/git/refs',
			array(
				'ref' => 'refs/heads/' . $branch,
				'sha' => $sha,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! isset( $result['ref'] ) || ! is_string( $result['ref'] ) ) {
			return $this->malformed_error();
		}
		return $result;
	}

	/**
	 * Read the current blob SHA for a file on a branch.
	 *
	 * @since 0.13.0
	 *
	 * @param string $owner  GitHub owner.
	 * @param string $repo   GitHub repository.
	 * @param string $path   Repository file path.
	 * @param string $branch Branch name.
	 * @return string|WP_Error
	 */
	protected function get_file_sha( $owner, $repo, $path, $branch ) {
		$result = $this->api_request(
			'GET',
			'/repos/' . rawurlencode( $owner ) . '/' . rawurlencode( $repo ) . '/contents/' . self::encode_repo_path( $path ) . '?ref=' . rawurlencode( $branch )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( isset( $result['type'] ) && 'file' !== $result['type'] ) {
			return new WP_Error(
				'github_not_found',
				__( 'The file was not found in the repository.', 'nvoos-docs-hub' ),
				array( 'status' => 404 )
			);
		}
		$sha = isset( $result['sha'] ) && is_string( $result['sha'] ) ? $result['sha'] : '';
		if ( '' === $sha ) {
			return new WP_Error(
				'github_not_found',
				__( 'The file was not found in the repository.', 'nvoos-docs-hub' ),
				array( 'status' => 404 )
			);
		}
		return $sha;
	}

	/**
	 * Commit an updated Markdown document to a branch via the Contents API.
	 *
	 * @since 0.13.0
	 *
	 * @param string $owner    GitHub owner.
	 * @param string $repo     GitHub repository.
	 * @param string $path     Repository file path.
	 * @param string $branch   Branch name.
	 * @param string $document Full composed Markdown document.
	 * @param string $file_sha Current blob SHA.
	 * @param string $message  Commit message.
	 * @return array|WP_Error
	 */
	protected function commit_file( $owner, $repo, $path, $branch, $document, $file_sha, $message ) {
		$result = $this->api_request(
			'PUT',
			'/repos/' . rawurlencode( $owner ) . '/' . rawurlencode( $repo ) . '/contents/' . self::encode_repo_path( $path ),
			array(
				'message' => $message,
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- GitHub Contents API requires base64-encoded content.
				'content' => base64_encode( $document ),
				'sha'     => $file_sha,
				'branch'  => $branch,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $result;
	}

	/**
	 * Open a pull request.
	 *
	 * @since 0.13.0
	 *
	 * @param string $owner GitHub owner.
	 * @param string $repo  GitHub repository.
	 * @param string $head  Feature branch name.
	 * @param string $base  Base branch name.
	 * @param string $title Pull-request title.
	 * @param string $body  Pull-request body.
	 * @return array|WP_Error
	 */
	protected function create_pull_request( $owner, $repo, $head, $base, $title, $body ) {
		$result = $this->api_request(
			'POST',
			'/repos/' . rawurlencode( $owner ) . '/' . rawurlencode( $repo ) . '/pulls',
			array(
				'title' => $title,
				'head'  => $head,
				'base'  => $base,
				'body'  => $body,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$url = isset( $result['html_url'] ) ? (string) $result['html_url'] : '';
		if ( '' === $url || '' === esc_url_raw( $url, array( 'https', 'http' ) ) ) {
			return $this->malformed_error();
		}
		return $result;
	}

	// -------------------------------------------------------------------------
	// GitHub API transport
	// -------------------------------------------------------------------------

	/**
	 * Build the arguments array for wp_safe_remote_request().
	 *
	 * The write token is only ever placed in the Authorization header, never
	 * in the URL or body. No cookies are forwarded and redirects are disabled.
	 *
	 * @since 0.13.0
	 *
	 * @param string     $method HTTP method.
	 * @param array|null $body   Optional JSON request body.
	 * @return array
	 */
	protected function build_http_args( $method, $body = null ) {
		$args = array(
			'method'              => strtoupper( (string) $method ),
			'timeout'             => self::HTTP_TIMEOUT,
			'redirection'         => 0,
			'limit_response_size' => self::MAX_RESPONSE_BYTES,
			'sslverify'           => true,
			'cookies'             => array(),
			'headers'             => array(
				'Authorization'        => 'Bearer ' . self::get_token(),
				'Accept'               => 'application/vnd.github+json',
				'Content-Type'         => 'application/json',
				'X-GitHub-Api-Version' => '2022-11-28',
				'User-Agent'           => self::user_agent(),
			),
		);
		if ( null !== $body ) {
			$encoded      = wp_json_encode( $body );
			$args['body'] = false === $encoded ? '{}' : $encoded;
		}
		return $args;
	}

	/**
	 * Perform a GitHub API request and return the decoded JSON body.
	 *
	 * Only accepts `https://api.github.com` URLs (validated before the call),
	 * uses `wp_safe_remote_request()` (unsafe-URL rejection), caps the response
	 * size and maps every failure to a sanitized WP_Error.
	 *
	 * @since 0.13.0
	 *
	 * @param string     $method HTTP method (GET, POST or PUT).
	 * @param string     $path   API path beginning with `/`.
	 * @param array|null $body   Optional JSON request body.
	 * @return array|WP_Error Decoded response body on success.
	 */
	protected function api_request( $method, $path, $body = null ) {
		$method = strtoupper( (string) $method );
		if ( ! in_array( $method, array( 'GET', 'POST', 'PUT' ), true ) ) {
			return new WP_Error(
				'github_bad_method',
				__( 'Unsupported GitHub API method.', 'nvoos-docs-hub' ),
				array( 'status' => 500 )
			);
		}

		if ( '' === self::get_token() ) {
			return new WP_Error(
				'pr_token_missing',
				__( 'No GitHub write token is configured. Add one under Settings → NV oOS Docs Hub → GitHub PR Authoring.', 'nvoos-docs-hub' ),
				array( 'status' => 403 )
			);
		}

		$path  = '/' . ltrim( (string) $path, '/' );
		$url   = self::API_BASE . $path;
		$valid = self::validate_api_url( $url );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$response = wp_safe_remote_request( $url, $this->build_http_args( $method, $body ) );
		if ( is_wp_error( $response ) ) {
			$message = strtolower( (string) $response->get_error_message() );
			if ( false !== strpos( $message, 'timed out' ) || false !== strpos( $message, 'timeout' ) || false !== strpos( $message, 'curl error 28' ) ) {
				return new WP_Error(
					'github_timeout',
					__( 'GitHub did not respond in time. Please try again.', 'nvoos-docs-hub' ),
					array( 'status' => 503 )
				);
			}
			return new WP_Error(
				'github_unreachable',
				__( 'GitHub could not be reached. Please try again later.', 'nvoos-docs-hub' ),
				array( 'status' => 503 )
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		if ( strlen( $raw ) > self::MAX_RESPONSE_BYTES ) {
			return new WP_Error(
				'github_response_too_large',
				__( 'GitHub returned a response that was too large.', 'nvoos-docs-hub' ),
				array( 'status' => 502 )
			);
		}

		$decoded = null;
		if ( '' !== $raw ) {
			$decoded = json_decode( $raw, true );
		}

		if ( $code >= 200 && $code < 300 ) {
			if ( '' !== $raw && ! is_array( $decoded ) ) {
				return $this->malformed_error();
			}
			return is_array( $decoded ) ? $decoded : array();
		}

		return $this->map_http_error( $code, $response, $decoded );
	}

	/**
	 * Map a non-2xx GitHub API response to a sanitized WP_Error.
	 *
	 * Handles auth failures (401), rate limits (403 with a zero remaining
	 * quota, or 429), missing permission scopes (403), not found (404),
	 * conflicts (409), validation errors including branch-exists (422),
	 * server errors (5xx) and everything else. The stored token is redacted
	 * from any provider message.
	 *
	 * @since 0.13.0
	 *
	 * @param int   $code     HTTP status code.
	 * @param array $response Raw HTTP response array.
	 * @param mixed $decoded  Decoded JSON body (or null).
	 * @return WP_Error
	 */
	protected function map_http_error( $code, $response, $decoded ) {
		$code    = (int) $code;
		$details = '';
		if ( is_array( $decoded ) && isset( $decoded['message'] ) && is_string( $decoded['message'] ) ) {
			$details = wp_strip_all_tags( $decoded['message'] );
			$details = sanitize_text_field( $details );
			$token   = self::get_token();
			if ( '' !== $token ) {
				$details = str_replace( $token, '[redacted]', $details );
			}
			if ( function_exists( 'mb_substr' ) ) {
				$details = trim( mb_substr( $details, 0, 200 ) );
			} else {
				$details = trim( substr( $details, 0, 200 ) );
			}
		}

		$data = array( 'status' => 502 );
		if ( '' !== $details ) {
			$data['provider_message'] = $details;
		}

		$remaining = wp_remote_retrieve_header( $response, 'x-ratelimit-remaining' );
		if ( is_array( $remaining ) ) {
			$remaining = end( $remaining );
		}
		$reset = wp_remote_retrieve_header( $response, 'x-ratelimit-reset' );
		if ( is_array( $reset ) ) {
			$reset = end( $reset );
		}
		$retry_after = wp_remote_retrieve_header( $response, 'retry-after' );
		if ( is_array( $retry_after ) ) {
			$retry_after = end( $retry_after );
		}

		if ( 401 === $code ) {
			$data['status'] = 403;
			return new WP_Error(
				'github_auth',
				__( 'GitHub rejected the write token. Check the token in Settings → NV oOS Docs Hub → GitHub PR Authoring.', 'nvoos-docs-hub' ),
				$data
			);
		}

		if ( 403 === $code || 429 === $code ) {
			$is_rate = ( 429 === $code ) || ( '0' === trim( (string) $remaining ) );
			if ( $is_rate ) {
				$seconds = 0;
				if ( '' !== trim( (string) $retry_after ) && is_numeric( $retry_after ) ) {
					$seconds = max( 0, (int) $retry_after );
				} elseif ( '' !== trim( (string) $reset ) && is_numeric( $reset ) ) {
					$seconds = max( 0, (int) $reset - time() );
				}
				if ( $seconds <= 0 ) {
					$seconds = 60;
				}
				$data['status']      = 429;
				$data['retry_after'] = $seconds;
				return new WP_Error(
					'github_rate_limited',
					/* translators: %d: number of seconds to wait before retrying. */
					sprintf( __( 'GitHub rate limit reached. Try again in %d seconds.', 'nvoos-docs-hub' ), $seconds ),
					$data
				);
			}
			$data['status'] = 403;
			return new WP_Error(
				'github_forbidden',
				__( 'The GitHub token does not have permission for this repository. It needs write access to Contents and Pull requests.', 'nvoos-docs-hub' ),
				$data
			);
		}

		if ( 404 === $code ) {
			$data['status'] = 404;
			return new WP_Error(
				'github_not_found',
				__( 'The repository, branch or file was not found on GitHub.', 'nvoos-docs-hub' ),
				$data
			);
		}

		if ( 409 === $code ) {
			$data['status'] = 409;
			return new WP_Error(
				'github_conflict',
				__( 'GitHub reported a conflict while creating the branch or pull request.', 'nvoos-docs-hub' ),
				$data
			);
		}

		if ( 422 === $code ) {
			if ( false !== stripos( $details, 'already exists' ) ) {
				$data['status'] = 409;
				return new WP_Error(
					'branch_exists',
					__( 'A branch with this name already exists. Wait a minute and try again.', 'nvoos-docs-hub' ),
					$data
				);
			}
			$data['status'] = 422;
			return new WP_Error(
				'github_unprocessable',
				__( 'GitHub rejected the change. Check the repository permissions and try again.', 'nvoos-docs-hub' ),
				$data
			);
		}

		if ( $code >= 500 ) {
			$data['status'] = 503;
			return new WP_Error(
				'github_unavailable',
				__( 'GitHub is temporarily unavailable. Please try again later.', 'nvoos-docs-hub' ),
				$data
			);
		}

		return new WP_Error(
			'github_http_error',
			__( 'GitHub returned an unexpected error.', 'nvoos-docs-hub' ),
			$data
		);
	}

	/**
	 * Malformed-response error helper.
	 *
	 * @since 0.13.0
	 *
	 * @return WP_Error
	 */
	protected function malformed_error() {
		return new WP_Error(
			'github_malformed',
			__( 'GitHub returned an unexpected response.', 'nvoos-docs-hub' ),
			array( 'status' => 502 )
		);
	}

	// -------------------------------------------------------------------------
	// Content helpers
	// -------------------------------------------------------------------------

	/**
	 * Build the pull-request / commit title.
	 *
	 * @since 0.13.0
	 *
	 * @param string $slug    Page slug.
	 * @param string $message Optional change summary.
	 * @return string
	 */
	protected static function build_title( $slug, $message = '' ) {
		$title   = 'Docs: update ' . (string) $slug;
		$message = trim( (string) $message );
		if ( '' !== $message ) {
			$title .= ' - ' . $message;
		}
		$title = sanitize_text_field( $title );
		if ( function_exists( 'mb_substr' ) ) {
			$title = trim( mb_substr( $title, 0, self::MAX_TITLE ) );
		} else {
			$title = trim( substr( $title, 0, self::MAX_TITLE ) );
		}
		return $title;
	}

	/**
	 * Build the pull-request body.
	 *
	 * @since 0.13.0
	 *
	 * @param string $slug      Page slug.
	 * @param string $repo_path Repository file path.
	 * @param string $message   Optional change summary.
	 * @return string
	 */
	protected static function build_body( $slug, $repo_path, $message = '' ) {
		$site = '';
		if ( function_exists( 'get_bloginfo' ) ) {
			$site = trim( (string) preg_replace( '/[\r\n]+/', ' ', wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ) );
		}
		$site    = sanitize_text_field( $site );
		$home    = esc_url_raw( home_url( '/' ), array( 'https', 'http' ) );
		$lines   = array(
			__( 'This pull request was proposed through the Docs Editor.', 'nvoos-docs-hub' ),
			'',
			'Page: ' . sanitize_text_field( (string) $slug ),
			'File: ' . sanitize_text_field( (string) $repo_path ),
		);
		$message = trim( (string) $message );
		if ( '' !== $message ) {
			$lines[] = '';
			/* translators: %s: editor change summary. */
			$lines[] = sprintf( __( 'Summary: %s', 'nvoos-docs-hub' ), $message );
		}
		if ( '' !== $site || '' !== $home ) {
			$lines[] = '';
			/* translators: 1: site title, 2: site URL. */
			$lines[] = sprintf( __( 'Site: %1$s (%2$s)', 'nvoos-docs-hub' ), '' !== $site ? $site : $home, $home );
		}
		$lines[] = '';
		$lines[] = __( 'Opened automatically by an editor and not merged automatically.', 'nvoos-docs-hub' );
		$body    = implode( "\n", $lines );
		if ( strlen( $body ) > self::MAX_BODY ) {
			$body = substr( $body, 0, self::MAX_BODY );
		}
		return $body;
	}

	/**
	 * Strip a leading YAML frontmatter block from a raw document.
	 *
	 * @since 0.13.0
	 *
	 * @param string $raw Raw document.
	 * @return string Body without frontmatter.
	 */
	private static function strip_frontmatter_block( $raw ) {
		$raw = (string) $raw;
		if ( preg_match( '/^---\r?\n(?:.*?\r?\n)?---(?:\r?\n|$)/s', $raw, $m ) ) {
			return (string) substr( $raw, strlen( $m[0] ) );
		}
		return $raw;
	}

	/**
	 * Build the request User-Agent.
	 *
	 * @since 0.13.0
	 *
	 * @return string
	 */
	protected static function user_agent() {
		$site = '';
		if ( function_exists( 'get_bloginfo' ) ) {
			$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		}
		$site = trim( (string) preg_replace( '/[\r\n]+/', ' ', $site ) );
		if ( '' === $site ) {
			$site = 'WordPress';
		}
		$version = defined( 'NVOOS_DOCS_HUB_VERSION' ) ? NVOOS_DOCS_HUB_VERSION : '0';
		return substr( $site . ' NV-oOS-Docs-Hub/' . $version, 0, 120 );
	}
}
