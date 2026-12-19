<?php
/**
 * NV oOS Docs Hub — llms.txt / llms-full.txt generator.
 *
 * Renders the llms.txt v2.1 directory (H1 → blockquote summary → Base URL →
 * H2 sections with Markdown link lists) and the concatenated llms-full.txt
 * from the cached manifest and page payloads, filtered for the requesting
 * visitor's visibility signature. Generated lazily and cached in a transient
 * keyed by the manifest `cache_version`, so a rebuild invalidates it
 * automatically.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LLMs.txt generator and URL helpers shared by the agent-ready surfaces.
 *
 * @since 0.7.0
 */
class NV_oOS_Docs_Hub_Llms {

	/**
	 * Default maximum size of llms-full.txt in bytes (2 MB).
	 *
	 * @var int
	 */
	const DEFAULT_FULL_MAX_BYTES = 2097152;

	/**
	 * Site / documentation title for llms.txt and skill.md.
	 *
	 * @since 0.7.0
	 *
	 * @return string
	 */
	public static function site_title() {
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		$title    = isset( $settings['site_title'] ) ? trim( (string) $settings['site_title'] ) : '';
		if ( '' === $title ) {
			$name  = trim( (string) get_bloginfo( 'name' ) );
			$title = '' !== $name ? $name . ' Docs' : 'Docs';
		}

		/**
		 * Filter the documentation site title used by llms.txt/skill.md.
		 *
		 * @since 0.7.0
		 *
		 * @param string $title Site title.
		 */
		return (string) apply_filters( 'nvoos_docs_hub_site_title', $title );
	}

	/**
	 * One-line documentation summary.
	 *
	 * @since 0.7.0
	 *
	 * @return string
	 */
	public static function site_summary() {
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		$summary  = isset( $settings['site_description'] ) ? trim( (string) $settings['site_description'] ) : '';
		if ( '' === $summary ) {
			$summary = trim( (string) get_bloginfo( 'description' ) );
		}

		/**
		 * Filter the documentation site summary.
		 *
		 * @since 0.7.0
		 *
		 * @param string $summary Summary text.
		 */
		return self::one_line( (string) apply_filters( 'nvoos_docs_hub_site_description', $summary ) );
	}

	/**
	 * Docs route base slug (e.g. `docs`).
	 *
	 * @since 0.7.0
	 *
	 * @return string
	 */
	public static function route_base() {
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		$base     = isset( $settings['route_base'] ) ? sanitize_text_field( (string) $settings['route_base'] ) : 'docs';
		$base     = trim( $base, '/' );

		/**
		 * Filter the route base slug for Markdown/llms routes.
		 *
		 * @since 0.7.0
		 *
		 * @param string $base Route base.
		 */
		$base = (string) apply_filters( 'nvoos_docs_hub_route_base', $base );
		return preg_match( '/^[a-z0-9\-]{1,40}$/', $base ) ? $base : 'docs';
	}

	/**
	 * Absolute URL of the llms.txt file.
	 *
	 * @since 0.7.0
	 *
	 * @return string
	 */
	public static function llms_url() {
		return home_url( '/llms.txt' );
	}

	/**
	 * Absolute URL of the llms-full.txt file.
	 *
	 * @since 0.7.0
	 *
	 * @return string
	 */
	public static function llms_full_url() {
		return home_url( '/llms-full.txt' );
	}

	/**
	 * Absolute URL of the skill.md file.
	 *
	 * @since 0.7.0
	 *
	 * @return string
	 */
	public static function skill_url() {
		return home_url( '/skill.md' );
	}

	/**
	 * Absolute Markdown URL for a page slug.
	 *
	 * @since 0.7.0
	 *
	 * @param string $slug Page slug.
	 * @return string
	 */
	public static function page_md_url( $slug ) {
		$slug = ltrim( (string) $slug, '/' );
		return home_url( '/' . self::route_base() . '/' . $slug . '.md' );
	}

	/**
	 * Absolute URL of the MCP endpoint.
	 *
	 * Uses the pretty `/mcp` route when permalinks are enabled, otherwise the
	 * REST fallback so discovery docs always advertise a working endpoint.
	 *
	 * @since 0.7.0
	 *
	 * @return string
	 */
	public static function mcp_url() {
		$pretty = '' !== (string) get_option( 'permalink_structure' );
		$url    = $pretty ? home_url( '/mcp' ) : rest_url( 'nvoos-docs/v1/mcp' );

		/**
		 * Filter the advertised MCP endpoint URL.
		 *
		 * @since 0.7.0
		 *
		 * @param string $url MCP endpoint URL.
		 */
		return (string) apply_filters( 'nvoos_docs_hub_mcp_url', $url );
	}

	/**
	 * Build the response array for llms.txt or llms-full.txt.
	 *
	 * @since 0.7.0
	 *
	 * @param string $variant       `llms` or `full`.
	 * @param string $if_none_match If-None-Match request header value.
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	public static function build_response( $variant = 'llms', $if_none_match = '' ) {
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		$enabled  = 'full' === $variant
			? ! empty( $settings['llms_full_enabled'] )
			: ! empty( $settings['llms_txt_enabled'] );

		if ( ! $enabled ) {
			return self::plain_response( 404, __( 'Not found.', 'nvoos-docs-hub' ) );
		}

		$cache    = new NV_oOS_Docs_Hub_Cache();
		$manifest = $cache->get_manifest();
		if ( ! is_array( $manifest ) ) {
			return self::plain_response( 404, __( 'Documentation index has not been built yet.', 'nvoos-docs-hub' ) );
		}

		$signature     = class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ? NV_oOS_Docs_Hub_Visibility::signature() : 'public';
		$cache_version = isset( $manifest['cache_version'] ) ? (string) $manifest['cache_version'] : '0';
		$etag          = self::etag( $cache_version, $variant, $signature );

		$headers = array(
			'Content-Type'           => 'text/markdown; charset=utf-8',
			'X-Content-Type-Options' => 'nosniff',
			'ETag'                   => $etag,
		);

		$visibility_headers = class_exists( 'NV_oOS_Docs_Hub_Visibility' )
			? NV_oOS_Docs_Hub_Visibility::cache_headers( $signature, $cache_version . '-llms-' . $variant )
			: array( 'Cache-Control' => 'public, max-age=300' );
		$headers            = array_merge( $headers, $visibility_headers );
		$headers['ETag']    = $etag;

		if ( '' !== $if_none_match && self::etag_matches( $if_none_match, $etag ) ) {
			return array(
				'status'  => 304,
				'headers' => $headers,
				'body'    => '',
			);
		}

		$filtered = class_exists( 'NV_oOS_Docs_Hub_Visibility' )
			? NV_oOS_Docs_Hub_Visibility::filter_manifest( $manifest )
			: $manifest;

		if ( 'full' === $variant ) {
			$max  = (int) apply_filters( 'nvoos_docs_hub_llms_full_max_bytes', (int) ( $settings['llms_full_max_bytes'] ?? self::DEFAULT_FULL_MAX_BYTES ) );
			$body = self::get_full( $filtered, $signature, $cache_version, $max );
			if ( false === $body ) {
				set_transient( 'nvoos_dh_llms_full_available', '0', HOUR_IN_SECONDS );
				$headers['Content-Type'] = 'text/plain; charset=utf-8';
				return array(
					'status'  => 413,
					'headers' => $headers,
					'body'    => __( 'llms-full.txt exceeds the configured size limit.', 'nvoos-docs-hub' ),
				);
			}
			set_transient( 'nvoos_dh_llms_full_available', '1', HOUR_IN_SECONDS );
		} else {
			$body = self::get_directory( $filtered, $signature, $cache_version );
		}

		if ( class_exists( 'NV_oOS_Docs_Hub_Events' ) ) {
			NV_oOS_Docs_Hub_Events::record(
				'page_read',
				array(
					'source_class' => 'agent',
					'meta'         => array( 'surface' => 'llms' === $variant ? 'llms' : 'llms_full' ),
				)
			);
		}

		return array(
			'status'  => 200,
			'headers' => $headers,
			'body'    => $body,
		);
	}

	/**
	 * Cached llms.txt directory for a visibility signature.
	 *
	 * @since 0.7.0
	 *
	 * @param array  $manifest      Filtered manifest.
	 * @param string $signature     Visibility signature.
	 * @param string $cache_version Manifest cache version.
	 * @return string
	 */
	private static function get_directory( $manifest, $signature, $cache_version ) {
		$key    = 'nvoos_dh_llms_txt_' . substr( md5( $signature . '|' . $cache_version ), 0, 16 );
		$cached = get_transient( $key );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}
		$text = self::render_directory( $manifest );
		set_transient( $key, $text, HOUR_IN_SECONDS );
		return $text;
	}

	/**
	 * Cached llms-full.txt content for a visibility signature.
	 *
	 * @since 0.7.0
	 *
	 * @param array  $manifest      Filtered manifest.
	 * @param string $signature     Visibility signature.
	 * @param string $cache_version Manifest cache version.
	 * @param int    $max_bytes     Size cap.
	 * @return string|false False when the cap is exceeded.
	 */
	private static function get_full( $manifest, $signature, $cache_version, $max_bytes ) {
		$key    = 'nvoos_dh_llms_full_' . substr( md5( $signature . '|' . $cache_version . '|' . $max_bytes ), 0, 16 );
		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['content'] ) ) {
			return ! empty( $cached['over'] ) ? false : (string) $cached['content'];
		}
		$text = self::render_full( $manifest, $max_bytes );
		set_transient(
			$key,
			array(
				'content' => false === $text ? '' : $text,
				'over'    => false === $text,
			),
			HOUR_IN_SECONDS
		);
		return $text;
	}

	/**
	 * Render the llms.txt directory.
	 *
	 * @since 0.7.0
	 *
	 * @param array $manifest Visibility-filtered manifest.
	 * @return string Markdown text.
	 */
	public static function render_directory( $manifest ) {
		$lines   = array();
		$lines[] = '# ' . self::one_line( self::site_title() );
		$lines[] = '';

		$summary = self::site_summary();
		if ( '' !== $summary ) {
			$lines[] = '> ' . $summary;
			$lines[] = '';
		}

		$lines[] = 'Base URL: ' . untrailingslashit( home_url() ) . '/';
		$lines[] = '';

		$slug_map = isset( $manifest['slug_map'] ) && is_array( $manifest['slug_map'] ) ? $manifest['slug_map'] : array();
		$tree     = isset( $manifest['tree'] ) && is_array( $manifest['tree'] ) ? $manifest['tree'] : array();

		foreach ( $tree as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			$label = isset( $group['plugin_name'] ) && '' !== trim( (string) $group['plugin_name'] )
				? (string) $group['plugin_name']
				: ( isset( $group['source'] ) ? (string) $group['source'] : '' );
			$label = trim( $label );
			if ( '' === $label ) {
				continue;
			}

			$entries = array();
			foreach ( ( isset( $group['pages'] ) && is_array( $group['pages'] ) ? $group['pages'] : array() ) as $page ) {
				if ( ! is_array( $page ) || empty( $page['slug'] ) ) {
					continue;
				}
				$slug  = (string) $page['slug'];
				$entry = array_merge( $page, isset( $slug_map[ $slug ] ) && is_array( $slug_map[ $slug ] ) ? $slug_map[ $slug ] : array() );

				// Hidden/noindex pages stay out of the agent directory. Draft,
				// context and audience-restricted pages were removed by the
				// manifest visibility filter already.
				if ( ! empty( $entry['hidden'] ) || ! empty( $entry['noindex'] ) ) {
					continue;
				}

				$title = isset( $entry['title'] ) && '' !== trim( (string) $entry['title'] ) ? (string) $entry['title'] : $slug;
				$desc  = isset( $entry['description'] ) ? self::one_line( (string) $entry['description'] ) : '';
				$line  = '- [' . self::escape_link_text( $title ) . '](' . self::page_md_url( $slug ) . ')';
				if ( '' !== $desc ) {
					$line .= ': ' . $desc;
				}
				$entries[] = $line;
			}

			if ( empty( $entries ) ) {
				continue;
			}

			$lines[] = '## ' . self::one_line( $label );
			$lines[] = '';
			foreach ( $entries as $entry_line ) {
				$lines[] = $entry_line;
			}
			$lines[] = '';
		}

		return rtrim( implode( "\n", $lines ) ) . "\n";
	}

	/**
	 * Render the concatenated llms-full.txt.
	 *
	 * @since 0.7.0
	 *
	 * @param array $manifest  Visibility-filtered manifest.
	 * @param int   $max_bytes Size cap in bytes.
	 * @return string|false False when the result exceeds `$max_bytes`.
	 */
	public static function render_full( $manifest, $max_bytes = self::DEFAULT_FULL_MAX_BYTES ) {
		$cache    = new NV_oOS_Docs_Hub_Cache();
		$slug_map = isset( $manifest['slug_map'] ) && is_array( $manifest['slug_map'] ) ? $manifest['slug_map'] : array();
		$tree     = isset( $manifest['tree'] ) && is_array( $manifest['tree'] ) ? $manifest['tree'] : array();
		$parts    = array();
		$size     = 0;

		foreach ( $tree as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			foreach ( ( isset( $group['pages'] ) && is_array( $group['pages'] ) ? $group['pages'] : array() ) as $page ) {
				if ( ! is_array( $page ) || empty( $page['slug'] ) ) {
					continue;
				}
				$slug  = (string) $page['slug'];
				$entry = array_merge( $page, isset( $slug_map[ $slug ] ) && is_array( $slug_map[ $slug ] ) ? $slug_map[ $slug ] : array() );
				if ( ! empty( $entry['hidden'] ) || ! empty( $entry['noindex'] ) ) {
					continue;
				}

				$payload = $cache->get_page( $slug );
				if ( ! is_array( $payload ) ) {
					continue;
				}
				if ( class_exists( 'NV_oOS_Docs_Hub_Visibility' ) && ! NV_oOS_Docs_Hub_Visibility::can_read( $slug, array_merge( $payload, $entry ) ) ) {
					continue;
				}

				$title   = isset( $payload['title'] ) && '' !== (string) $payload['title'] ? (string) $payload['title'] : $slug;
				$content = trim( self::strip_frontmatter( (string) ( $payload['content'] ?? '' ) ) );
				if ( ! preg_match( '/^#\s+/', $content ) ) {
					$content = '# ' . $title . ( '' !== $content ? "\n\n" . $content : '' );
				}

				$part  = $content;
				$size += strlen( $part ) + 7; // Separator allowance.
				if ( $size > (int) $max_bytes ) {
					return false;
				}
				$parts[] = $part;
			}
		}

		return rtrim( implode( "\n\n---\n\n", $parts ) ) . "\n";
	}

	/**
	 * Strip a leading YAML frontmatter block from Markdown.
	 *
	 * @since 0.7.0
	 *
	 * @param string $content Raw Markdown.
	 * @return string Content without frontmatter.
	 */
	public static function strip_frontmatter( $content ) {
		$content = (string) $content;
		if ( 0 === strpos( $content, "\xEF\xBB\xBF" ) ) {
			$content = substr( $content, 3 );
		}
		return (string) preg_replace( '/^-{3}[ \t]*\r?\n.*?\r?\n-{3}[ \t]*(?:\r?\n|$)/s', '', $content );
	}

	/**
	 * Build the weak ETag for an llms.txt variant.
	 *
	 * @since 0.7.0
	 *
	 * @param string $cache_version Manifest cache version.
	 * @param string $variant       llms|full.
	 * @param string $signature     Visibility signature.
	 * @return string
	 */
	public static function etag( $cache_version, $variant, $signature ) {
		$seed = (string) $cache_version . '-llms-' . ( 'full' === $variant ? 'full' : 'txt' ) . '-'
			. ( 'public' === $signature ? 'public' : substr( md5( $signature ), 0, 12 ) );
		return 'W/"' . preg_replace( '/[^A-Za-z0-9._-]/', '-', $seed ) . '"';
	}

	/**
	 * Whether an If-None-Match header matches an ETag.
	 *
	 * @since 0.7.0
	 *
	 * @param string $if_none_match Header value (may be a comma-separated list).
	 * @param string $etag          Current ETag.
	 * @return bool
	 */
	public static function etag_matches( $if_none_match, $etag ) {
		$normalize = static function ( $value ) {
			$value = trim( (string) $value );
			if ( 0 === strpos( $value, 'W/' ) ) {
				$value = substr( $value, 2 );
			}
			return $value;
		};
		$target    = $normalize( $etag );
		foreach ( explode( ',', (string) $if_none_match ) as $candidate ) {
			$candidate = trim( $candidate );
			if ( '*' === $candidate || $normalize( $candidate ) === $target ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Simple 404/413 plain-text response array.
	 *
	 * @since 0.7.0
	 *
	 * @param int    $status HTTP status.
	 * @param string $body   Message body.
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	public static function plain_response( $status, $body ) {
		return array(
			'status'  => (int) $status,
			'headers' => array(
				'Content-Type'           => 'text/plain; charset=utf-8',
				'X-Content-Type-Options' => 'nosniff',
				'Cache-Control'          => 'no-cache',
			),
			'body'    => (string) $body,
		);
	}

	/**
	 * Collapse text to a single line.
	 *
	 * @since 0.7.0
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	public static function one_line( $text ) {
		return trim( (string) preg_replace( '/\s+/', ' ', (string) $text ) );
	}

	/**
	 * Escape Markdown link text.
	 *
	 * @since 0.7.0
	 *
	 * @param string $text Link label.
	 * @return string
	 */
	private static function escape_link_text( $text ) {
		return str_replace( array( '\\', '[', ']' ), array( '\\\\', '\[', '\]' ), self::one_line( $text ) );
	}
}
