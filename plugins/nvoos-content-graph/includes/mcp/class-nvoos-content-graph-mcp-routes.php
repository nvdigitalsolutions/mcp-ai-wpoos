<?php
/**
 * NV oOS NV oOS Content Graph — MCP route registration and dispatch.
 *
 * Registers the `/mcp` endpoint and the `/.well-known/mcp*` discovery
 * documents as rewrite rules (falling back to a REST route when
 * permalinks are disabled), and dispatches them on `template_redirect`.
 *
 * @package NV_oOS_Content_Graph
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MCP route + dispatcher.
 *
 * @since 1.0.0
 */
class NV_oOS_Content_Graph_MCP_Routes {

	/**
	 * Option that records the rewrite version in use.
	 *
	 * @var string
	 */
	const REWRITE_VERSION_OPTION = 'nvoos_content_graph_mcp_rewrite_version';

	/**
	 * Register WordPress hooks.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'init', array( __CLASS__, 'register_rules' ), 20 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_dispatch' ), 0 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_fallback' ) );
	}

	/**
	 * Add the public query vars.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $vars Query vars.
	 * @return string[]
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'nvoos_content_graph_mcp_route';
		$vars[] = 'nvoos_content_graph_mcp_doc';
		return $vars;
	}

	/**
	 * Register the rewrite rules (only when the version changes).
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function register_rules() {
		add_rewrite_rule( '^mcp/?$', 'index.php?nvoos_content_graph_mcp_route=mcp', 'top' );
		add_rewrite_rule( '^\.well-known/mcp/?$', 'index.php?nvoos_content_graph_mcp_route=discovery&nvoos_content_graph_mcp_doc=mcp', 'top' );
		add_rewrite_rule( '^\.well-known/mcp\.json$', 'index.php?nvoos_content_graph_mcp_route=discovery&nvoos_content_graph_mcp_doc=mcp.json', 'top' );
		add_rewrite_rule( '^\.well-known/mcp/server-card\.json$', 'index.php?nvoos_content_graph_mcp_route=discovery&nvoos_content_graph_mcp_doc=server-card.json', 'top' );
		add_rewrite_rule( '^\.well-known/mcp/server-cards\.json$', 'index.php?nvoos_content_graph_mcp_route=discovery&nvoos_content_graph_mcp_doc=server-cards.json', 'top' );
	}

	/**
	 * Whether the pretty `/mcp` route should be used.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function pretty_permalinks() {
		return '' !== (string) get_option( 'permalink_structure' );
	}

	/**
	 * Absolute URL of the MCP endpoint.
	 *
	 * Uses the pretty `/mcp` route when permalinks are enabled, otherwise
	 * the REST fallback route.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function mcp_url() {
		$url = self::pretty_permalinks()
			? home_url( '/mcp' )
			: rest_url( 'nvoos-content-graph/v1/mcp' );

		/**
		 * Filter the advertised MCP endpoint URL.
		 *
		 * @param string $url MCP endpoint URL.
		 */
		return (string) apply_filters( 'nvoos_content_graph_mcp_url', $url );
	}

	/**
	 * Register the REST fallback route (used when permalinks are off).
	 *
	 * The route answers POST only; a GET returns 405 with an `Allow: POST`
	 * header (legacy SSE clients must not hang waiting for a stream).
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function register_rest_fallback() {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}

		register_rest_route(
			'nvoos-content-graph/v1',
			'/mcp',
			array(
				'methods'             => array( 'POST', 'GET', 'DELETE' ),
				'callback'            => array( __CLASS__, 'handle_rest_request' ),
				'permission_callback' => '__return_true', // Public, read-only by default; runtime checks below.
			)
		);
	}

	/**
	 * REST fallback handler.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_rest_request( $request ) {
		$method = strtoupper( (string) $request->get_method() );
		if ( 'POST' !== $method ) {
			$response = NV_oOS_Content_Graph_MCP::method_not_allowed();
			return new WP_REST_Response( (object) array(), $response['status'] );
		}

		$origin = NV_oOS_Content_Graph_MCP::check_origin();
		if ( null !== $origin ) {
			return new WP_REST_Response( array( 'error' => 'invalid_origin' ), 403 );
		}

		$raw = (string) $request->get_body();
		$r   = NV_oOS_Content_Graph_MCP::handle_request( $raw );

		$decoded = json_decode( $r['body'] );
		$status  = isset( $r['status'] ) ? (int) $r['status'] : 200;

		if ( null === $decoded && '' !== (string) $r['body'] ) {
			return new WP_REST_Response( (object) array(), $status );
		}

		return new WP_REST_Response( $decoded, $status );
	}

	/**
	 * Dispatch the matched `/mcp` or `/.well-known/mcp*` request.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function maybe_dispatch() {
		$route = (string) get_query_var( 'nvoos_content_graph_mcp_route' );
		if ( '' === $route ) {
			return;
		}

		$doc = (string) get_query_var( 'nvoos_content_graph_mcp_doc' );

		if ( 'discovery' === $route ) {
			$if_none = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_IF_NONE_MATCH'] ) ) : '';
			$name    = in_array( $doc, NV_oOS_Content_Graph_MCP_Discovery::DOCUMENTS, true ) ? $doc : 'mcp';
			$resp    = NV_oOS_Content_Graph_MCP_Discovery::build_response( $name, $if_none );
			self::send( $resp );
			exit;
		}

		if ( 'mcp' === $route ) {
			$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) ) : 'POST';
			if ( 'POST' !== $method ) {
				self::send( NV_oOS_Content_Graph_MCP::method_not_allowed() );
				exit;
			}

			$origin = NV_oOS_Content_Graph_MCP::check_origin();
			if ( null !== $origin ) {
				self::send( $origin );
				exit;
			}

			self::send( NV_oOS_Content_Graph_MCP::handle_request( (string) file_get_contents( 'php://input' ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- JSON-RPC body.
			exit;
		}
	}

	/**
	 * Send a response array to the client.
	 *
	 * @since 1.0.0
	 *
	 * @param array $response Response array (status, headers, body).
	 * @return void
	 */
	public static function send( $response ) {
		status_header( (int) ( isset( $response['status'] ) ? $response['status'] : 200 ) );
		foreach ( ( isset( $response['headers'] ) && is_array( $response['headers'] ) ? $response['headers'] : array() ) as $name => $value ) {
			header( $name . ': ' . $value, true );
		}
		if ( '' !== (string) ( isset( $response['body'] ) ? $response['body'] : '' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON/Markdown built server-side.
			echo $response['body'];
		}
	}
}
