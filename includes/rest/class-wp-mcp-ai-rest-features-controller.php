<?php
/**
 * REST controller for the feature-availability surface.
 *
 * Serves GET /mcp-ai/v1/features so headless surfaces (the Complete Console,
 * the standalone Pro SPA) can gate navigation on what the target WordPress
 * site actually has installed — e.g. hide the Docs item when docs-hub is
 * absent. The map is computed by WP_MCP_AI_Feature_Flags; each surface still
 * enforces its own capability server-side, so the read is available to any
 * logged-in user.
 *
 * @package WP_MCP_AI
 *
 * @license GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Features REST controller.
 */
class WP_MCP_AI_REST_Features_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	const REST_NAMESPACE = 'mcp-ai/v1';

	/**
	 * Route base.
	 *
	 * @var string
	 */
	const ROUTE_BASE = '/features';

	/**
	 * Register the features route.
	 *
	 * @since 2.4.0
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_BASE,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_features' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
	}

	/**
	 * Permission check — feature presence is not secret, but the console is
	 * an authenticated surface: any logged-in user may read the map.
	 *
	 * Headless clients (the Complete Console BFF, the standalone Pro SPA, the
	 * Frappe bridge) have no cookie session: they present an assistant
	 * credential or bearer token instead. The plugin's authenticator is not
	 * wired to `rest_authentication_errors`, so every route resolves its own
	 * caller; without the branch below a credential-authenticated boot fetch
	 * fails 401 while `/assistants` and `/chat` succeed on the same token.
	 *
	 * @since 2.4.0
	 * @since 1.2.30 Accepts assistant-credential and bearer authentication.
	 *
	 * @param WP_REST_Request|null $request Current REST request.
	 * @return bool|WP_Error
	 */
	public function permissions_check( $request = null ) {
		if ( is_user_logged_in() && current_user_can( 'read' ) ) {
			return true;
		}

		if ( $request instanceof WP_REST_Request && class_exists( 'WP_MCP_AI_REST_Authenticator' ) ) {
			$authenticator = new WP_MCP_AI_REST_Authenticator();
			$context       = $authenticator->authenticate( $request );

			if ( is_wp_error( $context ) ) {
				// Keep the historical `rest_forbidden` for callers that sent no
				// credentials at all; surface a credential-specific failure
				// (invalid/revoked token, wrong scheme) so headless clients can
				// report a redacted, actionable error.
				if ( 'rest_not_authenticated' !== $context->get_error_code() ) {
					return $context;
				}
			} else {
				$user_id = isset( $context['user_id'] ) ? absint( $context['user_id'] ) : 0;

				// Guest tokens authenticate but carry no WordPress identity; the
				// manifest stays behind a real user, matching the cookie path.
				if ( $user_id > 0 && user_can( $user_id, 'read' ) ) {
					return true;
				}
			}
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'You must be logged in to read feature availability.', 'mcp-ai-wpoos' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * GET /features — the server-side availability map.
	 *
	 * The map is site-level (identical for every logged-in user), so shared
	 * caches — the Complete Console's BFF micro-cache, the Velocity CDN —
	 * may hold it for 60 s and absorb the console's boot-time fetch.
	 * Browsers hold it for the same 60 s: a freshly activated addon's nav
	 * item can lag up to one minute, matching the status endpoints'
	 * staleness window.
	 *
	 * `endpoints` is runtime truth read from the REST router: it lets the
	 * console degrade a surface with a reason instead of firing a request
	 * that 404s. `endpoint_reasons` classifies every key (so a `false` reads
	 * as expected or as a regression) and `endpoint_gaps` lists the subset
	 * this runtime is meant to serve and does not — it must stay empty.
	 *
	 * `endpoint_urls` is the Class C discovery layer (090-i Phase 4): a
	 * configured, reachable NV oOS product publishes the base the console
	 * should mount, and its key flips true even though no route is registered
	 * locally. The matching feature flag flips too, so the two maps agree.
	 *
	 * @since 2.4.0
	 * @since 1.2.22 Serves the capability manifest (v2) alongside `features`.
	 * @since 1.2.22 Adds connected-app discovery (`endpoint_urls`).
	 * @return WP_REST_Response
	 */
	public function get_features() {
		$manifest = WP_MCP_AI_Endpoint_Capabilities::manifest();
		$features = WP_MCP_AI_Feature_Flags::all();

		// Discovery is one bounded probe set per TTL; with nothing configured it
		// returns immediately and the response is exactly what it was before.
		$urls = WP_MCP_AI_Connected_App_Registry::instance()->available();

		if ( array() !== $urls ) {
			$manifest = WP_MCP_AI_Endpoint_Capabilities::apply_connected_apps( $manifest, $urls );
			$features = WP_MCP_AI_Connected_App_Registry::apply_feature_flags( $features, $urls );
		}

		$data = array(
			'features'                  => $features,
			'endpoints'                 => (object) $manifest['endpoints'],
			'endpoint_contract_version' => $manifest['version'],
			'endpoint_reasons'          => (object) $manifest['reasons'],
			'endpoint_gaps'             => $manifest['gaps'],
			'backend'                   => 'wordpress',
			'contract'                  => 'mcp-ai/v1',
		);

		if ( isset( $manifest['endpoint_urls'] ) ) {
			$data['endpoint_urls'] = (object) $manifest['endpoint_urls'];
		}

		$response = rest_ensure_response(
			array(
				'success' => true,
				'data'    => $data,
			)
		);

		$response->header( 'Cache-Control', 'public, max-age=60, s-maxage=60' );

		return $response;
	}
}
