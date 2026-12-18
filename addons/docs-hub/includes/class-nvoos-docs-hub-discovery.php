<?php
/**
 * NV oOS Docs Hub — MCP discovery documents and server cards.
 *
 * Serves `/.well-known/mcp`, `mcp.json`, `server-card.json` and
 * `server-cards.json` (rewrite routes + REST fallback) for the public,
 * unauthenticated Docs MCP server. 404 when the MCP server is disabled.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MCP discovery document builder.
 *
 * @since 0.7.0
 */
class NV_oOS_Docs_Hub_Discovery {

	/**
	 * Valid discovery document names.
	 *
	 * @var string[]
	 */
	const DOCUMENTS = array( 'mcp', 'mcp.json', 'server-card.json', 'server-cards.json' );

	/**
	 * Build the JSON payload for a discovery document.
	 *
	 * @since 0.7.0
	 *
	 * @param string $name Document name (mcp, mcp.json, server-card.json, server-cards.json).
	 * @return array|null Payload array or null when unknown.
	 */
	public static function build( $name ) {
		$name = (string) $name;
		if ( ! in_array( $name, self::DOCUMENTS, true ) ) {
			return null;
		}

		$mcp_url = NV_oOS_Docs_Hub_Llms::mcp_url();

		$card = array(
			'name'           => 'nvoos-docs-hub',
			'version'        => defined( 'NVOOS_DOCS_HUB_VERSION' ) ? NVOOS_DOCS_HUB_VERSION : '0.0.0',
			'url'            => $mcp_url,
			'transport'      => 'http',
			'description'    => NV_oOS_Docs_Hub_Llms::site_summary(),
			'capabilities'   => array(
				'tools'     => true,
				'resources' => true,
			),
			'authentication' => 'none',
			'tools'          => NV_oOS_Docs_Hub_MCP_Tools::definitions(),
		);

		if ( 'server-card.json' === $name ) {
			return $card;
		}
		if ( 'server-cards.json' === $name ) {
			return array( 'servers' => array( $card ) );
		}

		return array(
			'version'   => '1.0.0',
			'transport' => 'http',
			'url'       => $mcp_url,
			'servers'   => array(
				array(
					'name'           => 'public',
					'url'            => $mcp_url,
					'transport'      => 'http',
					'authentication' => 'none',
				),
			),
		);
	}

	/**
	 * Build the HTTP response array for a discovery document.
	 *
	 * @since 0.7.0
	 *
	 * @param string $name          Document name.
	 * @param string $if_none_match If-None-Match header value.
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	public static function build_response( $name, $if_none_match = '' ) {
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		if ( empty( $settings['mcp_enabled'] ) ) {
			return NV_oOS_Docs_Hub_Llms::plain_response( 404, __( 'Not found.', 'nvoos-docs-hub' ) );
		}

		$payload = self::build( $name );
		if ( null === $payload ) {
			return NV_oOS_Docs_Hub_Llms::plain_response( 404, __( 'Not found.', 'nvoos-docs-hub' ) );
		}

		$signature = class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ? NV_oOS_Docs_Hub_Visibility::signature() : 'public';
		$etag      = 'W/"' . preg_replace( '/[^A-Za-z0-9._-]/', '-', ( defined( 'NVOOS_DOCS_HUB_VERSION' ) ? NVOOS_DOCS_HUB_VERSION : '0' ) . '-discovery-' . $name . '-' . ( 'public' === $signature ? 'public' : substr( md5( $signature ), 0, 12 ) ) ) . '"';

		$headers            = array(
			'Content-Type'           => 'application/json; charset=utf-8',
			'X-Content-Type-Options' => 'nosniff',
			'ETag'                   => $etag,
		);
		$visibility_headers = class_exists( 'NV_oOS_Docs_Hub_Visibility' )
			? NV_oOS_Docs_Hub_Visibility::cache_headers( $signature, 'discovery-' . $name )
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

		$body = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
		return array(
			'status'  => 200,
			'headers' => $headers,
			'body'    => false === $body ? '{}' : $body,
		);
	}
}
