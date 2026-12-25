<?php
/**
 * NV oOS NV oOS Content Graph — MCP server-card discovery documents.
 *
 * Serves `/.well-known/mcp`, `/.well-known/mcp.json`,
 * `/.well-known/mcp/server-card.json` and `/.well-known/mcp/server-cards.json`
 * for the public, read-only MCP endpoint. ETag-cached so clients can
 * `If-None-Match`.
 *
 * @package NV_oOS_Content_Graph
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MCP discovery document builder.
 *
 * @since 1.0.0
 */
class NV_oOS_Content_Graph_MCP_Discovery {

	/**
	 * Known discovery document names.
	 *
	 * @var string[]
	 */
	const DOCUMENTS = array( 'mcp', 'mcp.json', 'server-card.json', 'server-cards.json' );

	/**
	 * Build the JSON payload for a discovery document.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Document name.
	 * @return array|null Payload array or null when unknown.
	 */
	public static function build( $name ) {
		$name = (string) $name;
		if ( ! in_array( $name, self::DOCUMENTS, true ) ) {
			return null;
		}

		$mcp_url = NV_oOS_Content_Graph_MCP::mcp_url();
		$server  = array(
			'name'           => 'nvoos-content-graph',
			'version'        => defined( 'NVOOS_CONTENT_GRAPH_VERSION' ) ? NVOOS_CONTENT_GRAPH_VERSION : '0.0.0',
			'url'            => $mcp_url,
			'transport'      => 'http',
			'description'    => 'NV oOS Content Graph MCP endpoint — read-only by default.',
			'capabilities'   => array(
				'tools'     => true,
				'resources' => true,
			),
			'authentication' => 'none',
			'tools'          => NV_oOS_Content_Graph_MCP_Tools::definitions(),
		);

		if ( 'server-card.json' === $name ) {
			return $server;
		}
		if ( 'server-cards.json' === $name ) {
			return array( 'servers' => array( $server ) );
		}

		// `mcp` / `mcp.json` — the discoverable card.
		return array(
			'servers' => array(
				array(
					'name'           => 'nvoos-content-graph',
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
	 * @since 1.0.0
	 *
	 * @param string $name         Document name.
	 * @param string $if_none_match If-None-Match header value.
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	public static function build_response( $name, $if_none_match = '' ) {
		if ( ! NV_oOS_Content_Graph_MCP::is_enabled() ) {
			return self::plain_response( 404, __( 'Not found.', 'nvoos-content-graph' ) );
		}

		$payload = self::build( $name );
		if ( null === $payload ) {
			return self::plain_response( 404, __( 'Not found.', 'nvoos-content-graph' ) );
		}

		$version = defined( 'NVOOS_CONTENT_GRAPH_VERSION' ) ? NVOOS_CONTENT_GRAPH_VERSION : '0';
		$etag    = 'W/"' . preg_replace( '/[^A-Za-z0-9._-]/', '-', $version . '-discovery-' . $name ) . '"';

		$headers = array(
			'Content-Type'           => 'application/json; charset=utf-8',
			'X-Content-Type-Options' => 'nosniff',
			'ETag'                   => $etag,
		);

		if ( '' !== $if_none_match && $if_none_match === $etag ) {
			return array(
				'status'  => 304,
				'headers' => $headers,
				'body'    => '',
			);
		}

		return array(
			'status'  => 200,
			'headers' => $headers,
			'body'    => (string) wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
		);
	}

	/**
	 * A plain-text response array (for 404s).
	 *
	 * @since 1.0.0
	 *
	 * @param int    $status HTTP status.
	 * @param string $body   Body text.
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	private static function plain_response( $status, $body ) {
		return array(
			'status'  => (int) $status,
			'headers' => array(
				'Content-Type'           => 'text/plain; charset=utf-8',
				'X-Content-Type-Options' => 'nosniff',
			),
			'body'    => (string) $body,
		);
	}
}
