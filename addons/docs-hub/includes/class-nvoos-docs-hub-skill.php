<?php
/**
 * NV oOS Docs Hub — skill.md.
 *
 * Serves an explicit `skill.md` override from the uploads docs folder when
 * present (≤ 64 KB, symlink-safe), otherwise generates a capability summary
 * (agentskills.io shape) from the site settings and manifest.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Skill.md controller.
 *
 * @since 0.7.0
 */
class NV_oOS_Docs_Hub_Skill {

	/**
	 * Maximum accepted size of an explicit skill.md override (64 KB).
	 *
	 * @var int
	 */
	const MAX_BYTES = 65536;

	/**
	 * Build the response array for skill.md.
	 *
	 * @since 0.7.0
	 *
	 * @param string $if_none_match If-None-Match header value.
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	public static function build_response( $if_none_match = '' ) {
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		if ( empty( $settings['skill_md_enabled'] ) ) {
			return NV_oOS_Docs_Hub_Llms::plain_response( 404, __( 'Not found.', 'nvoos-docs-hub' ) );
		}

		$cache         = new NV_oOS_Docs_Hub_Cache();
		$manifest      = $cache->get_manifest();
		$cache_version = is_array( $manifest ) && isset( $manifest['cache_version'] ) ? (string) $manifest['cache_version'] : '0';
		$signature     = class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ? NV_oOS_Docs_Hub_Visibility::signature() : 'public';
		$etag          = 'W/"' . preg_replace( '/[^A-Za-z0-9._-]/', '-', $cache_version . '-skill-' . ( 'public' === $signature ? 'public' : substr( md5( $signature ), 0, 12 ) ) ) . '"';

		$headers            = array(
			'Content-Type'           => 'text/markdown; charset=utf-8',
			'X-Content-Type-Options' => 'nosniff',
			'ETag'                   => $etag,
		);
		$visibility_headers = class_exists( 'NV_oOS_Docs_Hub_Visibility' )
			? NV_oOS_Docs_Hub_Visibility::cache_headers( $signature, $cache_version . '-skill' )
			: array( 'Cache-Control' => 'public, max-age=300' );
		$headers            = array_merge( $headers, $visibility_headers );
		$headers['ETag']    = $etag;

		if ( '' !== $if_none_match && NV_oOS_Docs_Hub_Llms::etag_matches( $if_none_match, $etag ) ) {
			return array(
				'status'  => 304,
				'headers' => $headers,
				'body'    => '',
			);
		}

		$explicit = self::read_explicit_skill();
		if ( null !== $explicit ) {
			return array(
				'status'  => 200,
				'headers' => $headers,
				'body'    => $explicit,
			);
		}

		$filtered = is_array( $manifest ) && class_exists( 'NV_oOS_Docs_Hub_Visibility' )
			? NV_oOS_Docs_Hub_Visibility::filter_manifest( $manifest )
			: ( is_array( $manifest ) ? $manifest : array(
				'tree'     => array(),
				'slug_map' => array(),
			) );

		return array(
			'status'  => 200,
			'headers' => $headers,
			'body'    => self::render_generated( $filtered ),
		);
	}

	/**
	 * Read an explicit skill.md override from the uploads docs folder.
	 *
	 * @since 0.7.0
	 *
	 * @return string|null File contents or null when unavailable/invalid.
	 */
	private static function read_explicit_skill() {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Plugin' ) ) {
			return null;
		}
		$default = NV_oOS_Docs_Hub_Plugin::uploads_docs_dir() . DIRECTORY_SEPARATOR . 'skill.md';

		/**
		 * Filter the path of an explicit skill.md override file.
		 *
		 * @since 0.7.0
		 *
		 * @param string $default Absolute path.
		 */
		$path = (string) apply_filters( 'nvoos_docs_hub_skill_file', $default );
		if ( '' === $path || ! is_file( $path ) || is_link( $path ) || ! is_readable( $path ) ) {
			return null;
		}
		$size = filesize( $path );
		if ( false === $size || $size > self::MAX_BYTES ) {
			return null;
		}
		$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return false === $contents ? null : $contents;
	}

	/**
	 * Generate the capability-summary skill.md from settings + manifest.
	 *
	 * @since 0.7.0
	 *
	 * @param array $manifest Visibility-filtered manifest.
	 * @return string
	 */
	public static function render_generated( $manifest ) {
		$title   = NV_oOS_Docs_Hub_Llms::site_title();
		$summary = NV_oOS_Docs_Hub_Llms::site_summary();
		if ( '' === $summary ) {
			$summary = sprintf( /* translators: %s: site title */ __( 'Documentation for %s.', 'nvoos-docs-hub' ), $title );
		}
		$slug    = sanitize_title( $title );
		$slug    = '' !== $slug ? $slug : 'documentation';
		$version = defined( 'NVOOS_DOCS_HUB_VERSION' ) ? NVOOS_DOCS_HUB_VERSION : '0.0.0';

		$lines   = array();
		$lines[] = '---';
		$lines[] = 'name: ' . $slug . '-docs';
		$lines[] = 'description: ' . str_replace( "\n", ' ', $summary );
		$lines[] = 'license: GPL-3.0-or-later';
		$lines[] = 'compatibility: WordPress 6.0+, PHP 7.4+';
		$lines[] = 'metadata:';
		$lines[] = '  version: ' . $version;
		$lines[] = '  generator: nvoos-docs-hub';
		$lines[] = '---';
		$lines[] = '';
		$lines[] = '# ' . $title;
		$lines[] = '';
		$lines[] = '## Overview';
		$lines[] = '';
		$lines[] = $summary;
		$lines[] = '';
		$lines[] = '## Capabilities';
		$lines[] = '';
		$lines[] = '- Search the documentation with the Docs MCP `search` tool or the REST `/search` endpoint.';
		$lines[] = '- Read any visible page as Markdown with the Docs MCP `read_page` tool or its `.md` URL.';
		$lines[] = '- List indexed pages with the Docs MCP `list_pages` tool.';
		$lines[] = '- Submit documentation feedback with the Docs MCP `submit_feedback` tool.';
		$lines[] = '';
		$lines[] = '## Entry points';
		$lines[] = '';
		$lines[] = '- llms.txt directory: ' . NV_oOS_Docs_Hub_Llms::llms_url();
		$lines[] = '- MCP server (HTTP, JSON-RPC): ' . NV_oOS_Docs_Hub_Llms::mcp_url();
		$lines[] = '- Markdown pages: ' . untrailingslashit( home_url() ) . '/' . NV_oOS_Docs_Hub_Llms::route_base() . '/<slug>.md';

		$tree = isset( $manifest['tree'] ) && is_array( $manifest['tree'] ) ? $manifest['tree'] : array();
		if ( ! empty( $tree ) ) {
			$lines[] = '';
			$lines[] = '### Documentation sections';
			$lines[] = '';
			foreach ( $tree as $group ) {
				if ( ! is_array( $group ) ) {
					continue;
				}
				$label = isset( $group['plugin_name'] ) && '' !== trim( (string) $group['plugin_name'] )
					? (string) $group['plugin_name']
					: ( isset( $group['source'] ) ? (string) $group['source'] : '' );
				$count = isset( $group['pages'] ) && is_array( $group['pages'] ) ? count( $group['pages'] ) : 0;
				if ( '' === trim( $label ) || 0 === $count ) {
					continue;
				}
				$lines[] = '- ' . NV_oOS_Docs_Hub_Llms::one_line( $label ) . ' (' . (int) $count . ' pages)';
			}
		}

		$lines[] = '';
		$lines[] = '## Constraints';
		$lines[] = '';
		$lines[] = '- Reading and searching are read-only; `submit_feedback` is the only write action.';
		$lines[] = '- Only pages visible to the requesting visitor are returned (drafts, hidden pages, restricted audiences and internal context files are excluded).';
		$lines[] = '- Requests are rate-limited; large pages may be truncated with a `truncated` flag.';
		$lines[] = '';
		$lines[] = '## Links';
		$lines[] = '';
		$lines[] = '- Documentation index (llms.txt): ' . NV_oOS_Docs_Hub_Llms::llms_url();
		$lines[] = '- Full documentation (llms-full.txt): ' . NV_oOS_Docs_Hub_Llms::llms_full_url();
		$lines[] = '- MCP endpoint: ' . NV_oOS_Docs_Hub_Llms::mcp_url();
		$lines[] = '';

		return implode( "\n", $lines );
	}
}
