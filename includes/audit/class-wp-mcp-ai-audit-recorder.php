<?php
/**
 * Audit recorder — signs a decision into the tenant's chain under a lock.
 *
 * `AuditChainService::record()` is read-then-append, so two concurrent writers
 * can both read the same tail and claim the same sequence. The service's
 * contract says the host must serialise that call; this class does it with a
 * per-tenant MySQL/MariaDB advisory lock (`GET_LOCK`).
 *
 * ## Failure policy
 *
 * Recording a policy decision must not break the request that produced it: a
 * missing table or a busy lock is logged and surfaced through
 * `wp_mcp_ai_audit_record_failed`, and the caller keeps its response. A site
 * that must fail closed on audit loss can listen for that action or use the
 * `wp_mcp_ai_audit_require_write` filter, which the REST gate consults for
 * high-risk decisions.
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

use Nvoos\Core\Domain\Service\Audit\AuditChainService;
use Nvoos\Core\Domain\ValueObject\Audit\AuditEvent;
use Nvoos\Core\Support\CanonicalJson;

/**
 * Records signed audit envelopes.
 */
final class WP_MCP_AI_Audit_Recorder {

	/**
	 * Master switch for the local chain.
	 */
	const OPTION_ENABLED = 'wp_mcp_ai_enable_audit_chain';

	/**
	 * Chain HMAC secret.
	 */
	const OPTION_SECRET = 'wp_mcp_ai_audit_chain_secret';

	/**
	 * Last write failure, for the health screen.
	 */
	const OPTION_LAST_ERROR = 'wp_mcp_ai_audit_last_error';

	/**
	 * Seconds to wait for the tenant lock.
	 */
	const LOCK_TIMEOUT = 5;

	/**
	 * Reentrancy guard: a listener on `wp_mcp_ai_audit_recorded` must not be
	 * able to recurse into another write.
	 *
	 * @var bool
	 */
	private static $recording = false;

	/**
	 * Register the decision seam.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'wp_mcp_ai_policy_decision', array( __CLASS__, 'on_policy_decision' ), 10, 2 );
	}

	/**
	 * Whether the local chain is enabled.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return '0' !== (string) get_option( self::OPTION_ENABLED, '1' );
	}

	/**
	 * The chain HMAC secret, generated on first use.
	 *
	 * Kept in its own option rather than `audit_sink_secret`: the sink key is
	 * shipped to a remote endpoint's operator, and the chain key must never
	 * leave the site.
	 *
	 * @return string
	 */
	public static function secret() {
		$secret = (string) get_option( self::OPTION_SECRET, '' );

		if ( '' !== $secret ) {
			return $secret;
		}

		$secret = wp_generate_password( 64, true, true );
		update_option( self::OPTION_SECRET, $secret, false );

		return $secret;
	}

	/**
	 * Record one unsigned envelope.
	 *
	 * @param array<string, mixed> $envelope Canonical envelope without chain fields.
	 * @param string               $tenant_id Verified tenant id.
	 * @return array<string, mixed>|WP_Error Signed event, or an error.
	 */
	public static function record( array $envelope, $tenant_id ) {
		if ( ! self::enabled() ) {
			return new WP_Error(
				'wp_mcp_ai_audit_disabled',
				__( 'The local audit chain is disabled.', 'mcp-ai-wpoos' )
			);
		}

		if ( self::$recording ) {
			return new WP_Error(
				'wp_mcp_ai_audit_reentrant',
				__( 'An audit write is already in progress.', 'mcp-ai-wpoos' )
			);
		}

		if ( ! class_exists( AuditChainService::class ) || ! class_exists( AuditEvent::class ) ) {
			return new WP_Error(
				'wp_mcp_ai_audit_core_missing',
				__( 'The audit core is not available in this build.', 'mcp-ai-wpoos' )
			);
		}

		$tenant_id = trim( (string) $tenant_id );
		if ( '' === $tenant_id ) {
			return new WP_Error(
				'wp_mcp_ai_audit_tenant_missing',
				__( 'An audit write needs a tenant id.', 'mcp-ai-wpoos' )
			);
		}

		$lock = self::acquire_lock( $tenant_id );

		if ( null === $lock ) {
			self::remember_error( 'lock', __( 'The audit chain lock could not be acquired.', 'mcp-ai-wpoos' ) );

			return new WP_Error(
				'wp_mcp_ai_audit_lock_failed',
				__( 'The audit chain lock could not be acquired.', 'mcp-ai-wpoos' )
			);
		}

		self::$recording = true;

		try {
			$store   = new WP_MCP_AI_Audit_Chain_Store( $tenant_id );
			$service = new AuditChainService( $store );
			$signed  = $service->record( $envelope, self::secret() );

			// Re-validate the signed payload against the canonical envelope so a
			// malformed event never becomes part of the chain.
			AuditEvent::fromArray( $signed );

			/**
			 * Fires after a signed audit event is stored.
			 *
			 * @since 1.2.30
			 *
			 * @param array<string, mixed> $signed    Signed envelope.
			 * @param string               $tenant_id Tenant id.
			 */
			do_action( 'wp_mcp_ai_audit_recorded', $signed, $tenant_id );

			return $signed;
		} catch ( Throwable $error ) {
			self::remember_error( 'write', $error->getMessage() );

			/**
			 * Fires when an audit event could not be stored.
			 *
			 * @since 1.2.30
			 *
			 * @param array<string, mixed> $envelope Unsigned envelope.
			 * @param string               $tenant_id Tenant id.
			 * @param Throwable            $error    Failure.
			 */
			do_action( 'wp_mcp_ai_audit_record_failed', $envelope, $tenant_id, $error );

			return new WP_Error(
				'wp_mcp_ai_audit_write_failed',
				__( 'The audit event could not be stored.', 'mcp-ai-wpoos' ),
				array( 'reason' => $error->getMessage() )
			);
		} finally {
			self::$recording = false;
			self::release_lock( $lock );
		}
	}

	/**
	 * Map a REST policy-gate decision to the canonical envelope and store it.
	 *
	 * @param array           $event   Decision fields from the gate.
	 * @param WP_REST_Request $request Request.
	 * @return void
	 */
	public static function on_policy_decision( $event, $request ) {
		if ( ! self::enabled() || ! is_array( $event ) ) {
			return;
		}

		$envelope = self::from_policy_decision( $event, $request );

		if ( is_wp_error( $envelope ) ) {
			self::remember_error( 'envelope', $envelope->get_error_message() );
			return;
		}

		$tenant_id = (string) $envelope['tenant_id'];
		$recorded  = self::record( $envelope, $tenant_id );

		if ( is_wp_error( $recorded ) ) {
			return;
		}

		if ( class_exists( 'WP_MCP_AI_Audit_External_Writer' ) ) {
			WP_MCP_AI_Audit_External_Writer::ship( $recorded, $tenant_id );
		}
	}

	/**
	 * Build the canonical envelope for a gate decision.
	 *
	 * @param array           $event   Gate decision fields.
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function from_policy_decision( $event, $request ) {
		if ( ! class_exists( AuditEvent::class ) ) {
			return new WP_Error(
				'wp_mcp_ai_audit_core_missing',
				__( 'The audit core is not available in this build.', 'mcp-ai-wpoos' )
			);
		}

		$decision = (string) ( $event['effect'] ?? '' );

		if ( ! in_array( $decision, array( 'allow', 'deny', 'require_approval' ), true ) ) {
			return new WP_Error( 'wp_mcp_ai_audit_bad_decision', __( 'Unknown audit decision.', 'mcp-ai-wpoos' ) );
		}

		$resource_type = (string) ( $event['resource_type'] ?? 'route' );
		$resource_id   = (string) ( $event['resource_id'] ?? '' );
		$action        = (string) ( $event['action'] ?? '' );
		$reason        = trim( (string) ( $event['reason'] ?? '' ) );

		if ( '' === $reason ) {
			$reason = '' !== (string) ( $event['rule_id'] ?? '' )
				? (string) $event['rule_id']
				: $decision;
		}

		$tenant_id = isset( $event['tenant_id'] ) ? trim( (string) $event['tenant_id'] ) : '';
		if ( '' === $tenant_id ) {
			$tenant_id = 'default';
		}

		$risk  = self::risk_for( $decision, $action );
		$trace = self::trace_id( $request );
		$actor = self::actor( $request );

		$payload = array(
			'resource_type'  => $resource_type,
			'resource_id'    => $resource_id,
			'action'         => $action,
			'decision'       => $decision,
			'rule_id'        => $event['rule_id'] ?? null,
			'policy_version' => (int) ( $event['policy_version'] ?? 0 ),
			'profile'        => (string) ( $event['profile'] ?? '' ),
		);

		return array(
			'schema'              => AuditEvent::SCHEMA,
			'hmac_schema_version' => 1,
			'event_id'            => function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'audit_', true ),
			'occurred_at'         => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'tenant_id'           => $tenant_id,
			'actor'               => $actor,
			'resource'            => array(
				'type' => $resource_type,
				'id'   => $resource_id,
			),
			'action'              => '' !== $action ? $action : 'execute',
			'decision'            => $decision,
			'reason'              => $reason,
			'risk'                => $risk,
			'trace_id'            => $trace,
			'policy'              => array(
				'decision_id'    => (string) ( $event['decision_id'] ?? '' ),
				'policy_version' => (int) ( $event['policy_version'] ?? 0 ),
				'rule_id'        => $event['rule_id'] ?? null,
			),
			'payload_hash'        => 'sha256:' . hash( 'sha256', self::canonical( $payload ) ),
			'category'            => self::category_for( $decision, $risk, $action ),
		);
	}

	/**
	 * Acquire the per-tenant advisory lock.
	 *
	 * @param string $tenant_id Tenant id.
	 * @return string|null Lock name, or null when the lock was not acquired.
	 */
	private static function acquire_lock( $tenant_id ) {
		global $wpdb;

		$name = 'mcp_ai_audit_' . get_current_blog_id() . '_' . substr( md5( $tenant_id ), 0, 16 );

		/**
		 * Filter the audit lock result.
		 *
		 * Returning a non-null string from this filter skips `GET_LOCK`, which
		 * lets a non-MySQL host supply its own serialisation.
		 *
		 * @since 1.2.30
		 *
		 * @param string|null $lock_name Null to use `GET_LOCK`.
		 * @param string      $tenant_id Tenant id.
		 */
		$supplied = apply_filters( 'wp_mcp_ai_audit_chain_lock', null, $tenant_id );

		if ( is_string( $supplied ) && '' !== $supplied ) {
			return $supplied;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Advisory lock, not a table read.
		$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, self::LOCK_TIMEOUT ) );

		return '1' === (string) $acquired ? $name : null;
	}

	/**
	 * Release an advisory lock.
	 *
	 * @param string $name Lock name.
	 * @return void
	 */
	private static function release_lock( $name ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Advisory lock, not a table read.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}

	/**
	 * Derive the risk band for a decision.
	 *
	 * @param string $decision Decision.
	 * @param string $action   Action.
	 * @return string One of low, medium, high, critical.
	 */
	private static function risk_for( $decision, $action ) {
		if ( 'require_approval' === $decision ) {
			$risk = 'high';
		} elseif ( 'deny' === $decision ) {
			$risk = 'medium';
		} elseif ( in_array( $action, array( 'write', 'export', 'approve' ), true ) ) {
			$risk = 'high';
		} else {
			$risk = 'low';
		}

		/**
		 * Filter the audit risk band.
		 *
		 * @since 1.2.30
		 *
		 * @param string $risk     Risk band.
		 * @param string $decision Decision.
		 * @param string $action   Action.
		 */
		$filtered = apply_filters( 'wp_mcp_ai_audit_risk', $risk, $decision, $action );

		return in_array( $filtered, array( 'low', 'medium', 'high', 'critical' ), true ) ? $filtered : $risk;
	}

	/**
	 * Derive the retention category.
	 *
	 * Denials, approvals, high-risk actions, and exports are compliance records;
	 * routine allows are operational records with a shorter band.
	 *
	 * @param string $decision Decision.
	 * @param string $risk     Risk band.
	 * @param string $action   Action.
	 * @return string `compliance` or `operational`.
	 */
	private static function category_for( $decision, $risk, $action ) {
		$category = ( 'allow' === $decision && ! in_array( $risk, array( 'high', 'critical' ), true ) && ! in_array( $action, array( 'export', 'approve' ), true ) )
			? 'operational'
			: 'compliance';

		/**
		 * Filter the retention category for an audit event.
		 *
		 * @since 1.2.30
		 *
		 * @param string $category Category.
		 * @param string $decision Decision.
		 * @param string $risk     Risk band.
		 * @param string $action   Action.
		 */
		return (string) apply_filters( 'wp_mcp_ai_audit_category', $category, $decision, $risk, $action );
	}

	/**
	 * Resolve the trace id from the request headers.
	 *
	 * W3C `traceparent` wins, then common proxy headers. A generated id keeps
	 * the envelope valid when the caller sent none.
	 *
	 * A `traceparent` is parsed to its 32-hex trace-id component rather than
	 * stored whole. The composite header cannot be joined to an OTel trace,
	 * because every backend keys on the id, not the string; a malformed header
	 * is skipped so a bad value cannot shadow a usable `X-Trace-Id`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	private static function trace_id( $request ) {
		$candidates = array( 'traceparent', 'X-Trace-Id', 'X-Request-Id' );

		if ( is_object( $request ) && method_exists( $request, 'get_header' ) ) {
			foreach ( $candidates as $header ) {
				$value = $request->get_header( $header );

				if ( ! is_string( $value ) || '' === trim( $value ) ) {
					continue;
				}

				if ( 'traceparent' === $header ) {
					$parsed = self::parse_traceparent( trim( $value ) );

					if ( null !== $parsed ) {
						return $parsed;
					}

					continue;
				}

				return substr( trim( $value ), 0, 191 );
			}
		}

		return function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'trace_', true );
	}

	/**
	 * Extract the trace-id from a W3C `traceparent`.
	 *
	 * The version-00 format is `version-traceid-parentid-flags`: 32 lowercase hex
	 * for the trace id and 16 for the parent id, all-zero values forbidden.
	 *
	 * @param string $value Raw header value.
	 * @return string|null The 32-hex trace id, or null when the value is unusable.
	 */
	private static function parse_traceparent( $value ) {
		if ( ! preg_match( '/^00-([0-9a-f]{32})-([0-9a-f]{16})-[0-9a-f]{2}$/', $value, $matches ) ) {
			return null;
		}

		if ( '00000000000000000000000000000000' === $matches[1] || '0000000000000000' === $matches[2] ) {
			return null;
		}

		return $matches[1];
	}

	/**
	 * Resolve the actor shape.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array{type: string, id: string}
	 */
	private static function actor( $request ) {
		$user = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;

		if ( $user && isset( $user->ID ) && (int) $user->ID > 0 ) {
			return array(
				'type' => 'user',
				'id'   => (string) $user->ID,
			);
		}

		if ( is_object( $request ) && method_exists( $request, 'get_attributes' ) ) {
			$attributes = $request->get_attributes();

			if ( isset( $attributes['wp_mcp_ai_auth_claims']['sub'] ) && is_string( $attributes['wp_mcp_ai_auth_claims']['sub'] ) ) {
				return array(
					'type' => 'service',
					'id'   => substr( $attributes['wp_mcp_ai_auth_claims']['sub'], 0, 191 ),
				);
			}
		}

		return array(
			'type' => 'anonymous',
			'id'   => 'anonymous',
		);
	}

	/**
	 * Canonical JSON for the payload hash.
	 *
	 * @param array<string, mixed> $payload Payload.
	 * @return string
	 */
	private static function canonical( array $payload ) {
		if ( class_exists( CanonicalJson::class ) ) {
			try {
				return CanonicalJson::encode( $payload );
			} catch ( Throwable $error ) {
				unset( $error );
			}
		}

		return (string) wp_json_encode( $payload );
	}

	/**
	 * Persist the last error for the health screen.
	 *
	 * @param string $stage   Failure stage.
	 * @param string $message Message.
	 * @return void
	 */
	private static function remember_error( $stage, $message ) {
		update_option(
			self::OPTION_LAST_ERROR,
			array(
				'stage'   => $stage,
				'message' => (string) $message,
				'at'      => gmdate( 'Y-m-d\TH:i:s\Z' ),
			),
			false
		);
	}
}
