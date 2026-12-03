<?php
/**
 * REST policy gate — the route-level half of the claim-aware policy plane.
 *
 * WordPress capability checks answer "may this user call this route at all".
 * They do not answer "may this subject, in this tenant, with these scopes, make
 * this call now". This gate evaluates the configured policy profile before the
 * route handler runs and returns one of three explicit outcomes:
 *
 *   - 401 when the route is protected and the request has no authenticated
 *     subject (with a `WWW-Authenticate: Bearer` challenge);
 *   - 403 when the policy denies the call;
 *   - 428 when the policy requires approval before the call may proceed.
 *
 * It runs on `rest_pre_dispatch`, before the handler, so a denied caller never
 * learns whether the target object exists. First-party requests with a valid
 * `X-WP-Nonce` keep the existing capability path: the policy plane is for
 * external tokens and service callers, not for the admin UI.
 *
 * The gate is off by default. When it is on and no valid profile can be
 * loaded, it fails closed unless `claim_policy_fail_mode` is explicitly `open`.
 *
 * @package WP_MCP_AI
 * @since   1.2.30
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core policy value objects expose PSR-4 camelCase properties.

use Nvoos\Core\Domain\Error\ValidationException;
use Nvoos\Core\Domain\Service\Policy\PolicyEvaluator;
use Nvoos\Core\Domain\Service\Policy\PolicyProfileLoader;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyDecision;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyProfile;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyResource;
use Nvoos\Core\Domain\ValueObject\Policy\PolicySubject;

/**
 * Route-level policy enforcement.
 */
class WP_MCP_AI_REST_Policy_Gate {

	/**
	 * Master switch.
	 */
	const OPTION_ENABLED = 'wp_mcp_ai_enable_claim_policy';

	/**
	 * Profile slug (informational; the document is authoritative).
	 */
	const OPTION_PROFILE = 'wp_mcp_ai_claim_policy_profile';

	/**
	 * Policy document JSON.
	 */
	const OPTION_DOCUMENT = 'wp_mcp_ai_claim_policy_document';

	/**
	 * `closed` (default) or `open`.
	 */
	const OPTION_FAIL_MODE = 'wp_mcp_ai_claim_policy_fail_mode';

	/**
	 * Parsed profile cache, keyed by document hash.
	 *
	 * @var array<string,PolicyProfile>
	 */
	private static $profiles = array();

	/**
	 * Register the filter. Safe to call more than once.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'pre_dispatch' ), 5, 3 );
	}

	/**
	 * Evaluate the policy before the route handler runs.
	 *
	 * @param mixed           $result  Short-circuit result from an earlier filter.
	 * @param WP_REST_Server  $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function pre_dispatch( $result, $server, $request ) {
		unset( $server );

		if ( null !== $result ) {
			return $result;
		}

		if ( ! self::is_enabled() || ! self::is_protected( $request ) || self::is_first_party( $request ) ) {
			return $result;
		}

		if ( ! class_exists( PolicySubject::class ) || ! class_exists( PolicyEvaluator::class ) ) {
			return self::error(
				403,
				'wp_mcp_ai_policy_core_missing',
				__( 'The policy plane is enabled but the policy core is not available in this build.', 'mcp-ai-wpoos' )
			);
		}

		$route   = (string) $request->get_route();
		$method  = strtoupper( (string) $request->get_method() );
		$subject = self::subject( $request );

		if ( ! $subject->authenticated ) {
			self::audit(
				array(
					'effect'         => PolicyDecision::DENY,
					'rule_id'        => null,
					'reason'         => 'No authenticated subject.',
					'policy_version' => 0,
					'profile'        => '',
					'resource_type'  => 'route',
					'resource_id'    => $route,
					'action'         => $method,
					'tenant_id'      => null,
				),
				$request
			);

			return self::error(
				401,
				'wp_mcp_ai_policy_unauthenticated',
				__( 'Authentication is required for this route.', 'mcp-ai-wpoos' ),
				true
			);
		}

		$profile = self::profile();

		if ( is_wp_error( $profile ) ) {
			self::audit(
				array(
					'effect'         => PolicyDecision::DENY,
					'rule_id'        => null,
					'reason'         => $profile->get_error_code(),
					'policy_version' => 0,
					'profile'        => '',
					'resource_type'  => 'route',
					'resource_id'    => $route,
					'action'         => $method,
					'tenant_id'      => $subject->tenantId,
				),
				$request
			);

			if ( 'open' === self::fail_mode() ) {
				return $result;
			}

			return self::error(
				403,
				'wp_mcp_ai_policy_not_configured',
				__( 'The policy plane is enabled but no valid profile is configured.', 'mcp-ai-wpoos' )
			);
		}

		$resource = new PolicyResource(
			'route',
			$route,
			null,
			array(),
			null,
			null !== $subject->tenantId,
			array()
		);

		$decision = ( new PolicyEvaluator() )->evaluate( $profile, $subject, $resource, $method );

		self::audit(
			array(
				'effect'         => $decision->effect,
				'rule_id'        => $decision->ruleId,
				'reason'         => $decision->reason,
				'decision_id'    => $decision->decisionId,
				'policy_version' => $decision->policyVersion,
				'profile'        => $decision->profile,
				'resource_type'  => 'route',
				'resource_id'    => $route,
				'action'         => $method,
				'tenant_id'      => $subject->tenantId,
			),
			$request
		);

		if ( $decision->isAllowed() ) {
			return $result;
		}

		if ( $decision->requiresApproval() ) {
			return self::error(
				428,
				'wp_mcp_ai_policy_approval_required',
				__( 'This call requires approval before it can proceed.', 'mcp-ai-wpoos' )
			);
		}

		return self::error(
			403,
			'wp_mcp_ai_policy_denied',
			__( 'The policy denied this call.', 'mcp-ai-wpoos' )
		);
	}

	/**
	 * Whether the gate is enabled.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) apply_filters(
			'wp_mcp_ai_rest_policy_enabled',
			(bool) get_option( self::OPTION_ENABLED, false )
		);
	}

	/**
	 * Fail mode: `closed` (default) or `open`.
	 *
	 * @return string
	 */
	public static function fail_mode() {
		$mode = (string) get_option( self::OPTION_FAIL_MODE, 'closed' );

		return 'open' === $mode ? 'open' : 'closed';
	}

	/**
	 * Whether a request is in scope.
	 *
	 * Writes and the MCP endpoint are protected by default. Reads keep the
	 * existing capability path unless a filter extends the set.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function is_protected( $request ) {
		$route  = (string) $request->get_route();
		$method = strtoupper( (string) $request->get_method() );

		if ( 0 !== strpos( $route, '/mcp-ai/v1/' ) ) {
			return false;
		}

		$protected = in_array( $method, array( 'POST', 'PUT', 'PATCH', 'DELETE' ), true )
			|| 0 === strpos( $route, '/mcp-ai/v1/mcp' );

		if ( in_array( $route, array( '/mcp-ai/v1/health' ), true ) ) {
			$protected = false;
		}

		return (bool) apply_filters( 'wp_mcp_ai_rest_policy_requires_auth', $protected, $request );
	}

	/**
	 * A first-party nonce keeps the existing capability path.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function is_first_party( $request ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		$nonce = $request->get_header( 'X-WP-Nonce' );

		if ( ! is_string( $nonce ) || '' === $nonce ) {
			return false;
		}

		return (bool) wp_verify_nonce( $nonce, 'wp_rest' );
	}

	/**
	 * Build the policy subject from the current user and verified claims.
	 *
	 * Claims are supplied by a trusted authenticator through the
	 * `wp_mcp_ai_rest_policy_claims` filter (or the request attribute of the
	 * same name). A tool argument or a plain request parameter is never read:
	 * a caller-controlled tenant is not a tenant boundary.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return PolicySubject
	 */
	public static function subject( $request ) {
		$user    = wp_get_current_user();
		$user_id = (int) $user->ID;

		$claims = array();

		$attributes = $request->get_attributes();
		if ( isset( $attributes['wp_mcp_ai_auth_claims'] ) && is_array( $attributes['wp_mcp_ai_auth_claims'] ) ) {
			$claims = $attributes['wp_mcp_ai_auth_claims'];
		}

		/**
		 * Filter the verified claims for the REST policy subject.
		 *
		 * @since 1.2.30
		 *
		 * @param array           $claims  Verified claims; empty when none.
		 * @param WP_REST_Request $request Request.
		 */
		$filtered = apply_filters( 'wp_mcp_ai_rest_policy_claims', $claims, $request );
		if ( is_array( $filtered ) ) {
			$claims = $filtered;
		}

		$roles        = $user_id > 0 ? array_values( (array) $user->roles ) : array();
		$capabilities = $user_id > 0 ? array_keys( array_filter( (array) $user->allcaps ) ) : array();
		$scopes       = self::scopes( $claims );

		if ( array() === $capabilities && isset( $claims['capabilities'] ) && is_array( $claims['capabilities'] ) ) {
			$capabilities = array_values( array_filter( $claims['capabilities'], 'is_string' ) );
		}

		$tenant = isset( $claims['tenant_id'] ) && is_string( $claims['tenant_id'] )
			? trim( $claims['tenant_id'] )
			: null;

		$authenticated = $user_id > 0
			|| ( isset( $claims['sub'] ) && is_string( $claims['sub'] ) && '' !== trim( $claims['sub'] ) );

		return new PolicySubject(
			$authenticated,
			$roles,
			$scopes,
			$capabilities,
			( null !== $tenant && '' !== $tenant ) ? $tenant : null,
			$claims
		);
	}

	/**
	 * Normalise a `scope` string or `scopes` array into a list.
	 *
	 * @param array $claims Claims.
	 * @return list<string>
	 */
	private static function scopes( array $claims ) {
		if ( isset( $claims['scopes'] ) && is_array( $claims['scopes'] ) ) {
			return array_values( array_filter( $claims['scopes'], 'is_string' ) );
		}

		if ( isset( $claims['scope'] ) && is_string( $claims['scope'] ) ) {
			return array_values( array_filter( preg_split( '/\s+/', trim( $claims['scope'] ) ) ) );
		}

		return array();
	}

	/**
	 * Load the active profile.
	 *
	 * @return PolicyProfile|WP_Error
	 */
	public static function profile() {
		$document = get_option( self::OPTION_DOCUMENT, '' );

		/**
		 * Filter the policy document before parsing.
		 *
		 * @since 1.2.30
		 *
		 * @param string $document JSON document.
		 */
		$document = apply_filters( 'wp_mcp_ai_rest_policy_document', $document );

		if ( ! is_string( $document ) || '' === trim( $document ) ) {
			return new WP_Error(
				'wp_mcp_ai_policy_not_configured',
				__( 'No policy document is configured.', 'mcp-ai-wpoos' )
			);
		}

		$key = md5( $document );

		if ( isset( self::$profiles[ $key ] ) ) {
			return self::$profiles[ $key ];
		}

		if ( ! class_exists( PolicyProfileLoader::class ) ) {
			return new WP_Error(
				'wp_mcp_ai_policy_core_missing',
				__( 'The policy core is not available in this build.', 'mcp-ai-wpoos' )
			);
		}

		try {
			$profile = PolicyProfileLoader::fromJson( $document );
		} catch ( ValidationException $exception ) {
			return new WP_Error(
				'wp_mcp_ai_policy_invalid',
				$exception->getMessage(),
				array( 'errors' => $exception->getErrors() )
			);
		}

		self::$profiles[ $key ] = $profile;

		return $profile;
	}

	/**
	 * Build the standard error response.
	 *
	 * @param int    $status  HTTP status.
	 * @param string $code    Error code.
	 * @param string $message Message.
	 * @param bool   $challenge Whether to send a Bearer challenge.
	 * @return WP_REST_Response
	 */
	private static function error( $status, $code, $message, $challenge = false ) {
		$response = new WP_REST_Response(
			array(
				'code'    => $code,
				'message' => $message,
				'data'    => array( 'status' => $status ),
			),
			$status
		);

		if ( $challenge ) {
			$response->header( 'WWW-Authenticate', 'Bearer realm="mcp-ai"' );
		}

		return $response;
	}

	/**
	 * Fire the audit seam.
	 *
	 * @param array           $event   Decision event.
	 * @param WP_REST_Request $request Request.
	 * @return void
	 */
	private static function audit( array $event, $request ) {
		/**
		 * Fires when the REST policy gate makes a decision.
		 *
		 * @since 1.2.30
		 *
		 * @param array           $event   Decision fields.
		 * @param WP_REST_Request $request Request.
		 */
		do_action( 'wp_mcp_ai_policy_decision', $event, $request );
	}
}
