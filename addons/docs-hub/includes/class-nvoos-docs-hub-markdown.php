<?php
/**
 * NV oOS Docs Hub — Markdown export.
 *
 * Serves clean Markdown for a page (`/{route_base}/{slug}.md` and the REST
 * fallback), with alternate/describedby Link relations and conditional GET
 * support. Visibility follows the same rules as the SPA REST API; unauthorized
 * and unknown slugs both return 404 so page existence is never leaked.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Markdown export controller.
 *
 * @since 0.7.0
 */
class NV_oOS_Docs_Hub_Markdown {

	/**
	 * Build the response array for a page's Markdown export.
	 *
	 * @since 0.7.0
	 *
	 * @param string $slug               Page slug.
	 * @param string $if_none_match      If-None-Match header value.
	 * @param bool   $include_frontmatter Include raw YAML frontmatter when true.
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	public static function build_response( $slug, $if_none_match = '', $include_frontmatter = false ) {
		$slug = trim( (string) $slug, '/' );
		if ( '' === $slug || ! preg_match( '/^[a-z0-9_\-\/]{1,200}$/', $slug ) ) {
			return self::not_found();
		}

		$cache    = new NV_oOS_Docs_Hub_Cache();
		$manifest = $cache->get_manifest();
		$payload  = $cache->get_page( $slug );

		if ( ! is_array( $manifest ) || ! is_array( $payload ) ) {
			return self::not_found();
		}

		if ( class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ) {
			$entry = isset( $manifest['slug_map'][ $slug ] ) && is_array( $manifest['slug_map'][ $slug ] )
				? $manifest['slug_map'][ $slug ]
				: array();
			$full  = array_merge( $payload, $entry );
			// Unauthorized and unknown slugs both 404 — no existence leak.
			if ( ! NV_oOS_Docs_Hub_Visibility::can_read( $slug, $full ) ) {
				return self::not_found();
			}
			$payload = NV_oOS_Docs_Hub_Visibility::filter_page_payload( $payload );
		}

		$cache_version = isset( $manifest['cache_version'] ) ? (string) $manifest['cache_version'] : '0';
		$signature     = class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ? NV_oOS_Docs_Hub_Visibility::signature() : 'public';
		$etag          = 'W/"' . preg_replace( '/[^A-Za-z0-9._-]/', '-', $cache_version . '-' . str_replace( '/', '-', $slug ) ) . '"';

		$headers = array(
			'Content-Type'           => 'text/markdown; charset=utf-8',
			'X-Content-Type-Options' => 'nosniff',
			'ETag'                   => $etag,
			'Link'                   => '<' . NV_oOS_Docs_Hub_Llms::page_md_url( $slug ) . '>; rel="alternate"; type="text/markdown", <'
				. NV_oOS_Docs_Hub_Llms::llms_url() . '>; rel="describedby"',
		);

		$visibility_headers = class_exists( 'NV_oOS_Docs_Hub_Visibility' )
			? NV_oOS_Docs_Hub_Visibility::cache_headers( $signature, $cache_version . '-md-' . $slug )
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

		$raw     = isset( $payload['content'] ) ? (string) $payload['content'] : '';
		$content = $include_frontmatter ? $raw : NV_oOS_Docs_Hub_Llms::strip_frontmatter( $raw );

		if ( class_exists( 'NV_oOS_Docs_Hub_Events' ) ) {
			NV_oOS_Docs_Hub_Events::record(
				'page_read',
				array(
					'slug'         => $slug,
					'source_class' => 'agent',
					'meta'         => array( 'surface' => 'markdown' ),
				)
			);
		}

		return array(
			'status'  => 200,
			'headers' => $headers,
			'body'    => $content,
		);
	}

	/**
	 * 404 response array.
	 *
	 * @since 0.7.0
	 *
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	private static function not_found() {
		return NV_oOS_Docs_Hub_Llms::plain_response( 404, __( 'Page not found.', 'nvoos-docs-hub' ) );
	}
}
