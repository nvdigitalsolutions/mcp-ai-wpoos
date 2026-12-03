<?php
/**
 * Database-tool claim-policy guard — the `db` resource plane.
 *
 * Proposal 177 P1-7. The database toolkit already enforces its own scope and
 * grant tiers; this adds the claim-policy decision on top, so a `db` resource is
 * allowed or denied by the same document that governs REST writes. The two
 * planes agree because they read the profile through
 * {@see WP_MCP_AI_Policy_Profile_Provider}.
 *
 * ## Inputs that are never caller-controlled
 *
 * The tier comes from the tool slug, not an argument. The tenant comes from the
 * execution context or the `wp_mcp_ai_database_tenant_id` filter — the same
 * resolver the executor binds into the row filter — never from a tool argument.
 * The scope descriptor comes from the registry; a call naming an unknown scope
 * is evaluated as tenant-scoped (fail closed) and the toolkit refuses it a
 * moment later.
 *
 * ## Auditing
 *
 * Every decision fires `wp_mcp_ai_policy_decision` with `resource.type = db`, so
 * the audit chain records the same envelope shape as a REST decision. The
 * request argument is null; the recorder generates a trace id and reads the
 * actor from the current user.
 *
 * @package WP_MCP_AI
 * @since   1.2.29
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core policy and database value objects expose PSR-4 camelCase properties.

use Nvoos\Core\Domain\Service\Policy\PolicyEvaluator;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyDecision;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyResource;
use Nvoos\Core\Domain\ValueObject\Policy\PolicySubject;

/**
 * Applies the claim policy to `db_*` tool calls.
 */
final class WP_MCP_AI_Db_Policy_Guard {

	/**
	 * Required grant tier per tool. The slug is authoritative; an argument can
	 * never raise or lower the tier.
	 *
	 * @var array<string, string>
	 */
	const TIER_BY_TOOL = array(
		'db_select'           => 'read',
		'db_search'           => 'read',
		'db_aggregate'        => 'read',
		'db_profile_table'    => 'read',
		'db_export'           => 'read',
		'db_explain'          => 'read',
		'db_describe'         => 'metadata',
		'db_list_connections' => 'metadata',
		'db_test_connection'  => 'metadata',
		'db_audit_tail'       => 'metadata',
		'db_query'            => 'raw_sql',
		'db_propose_write'    => 'propose_write',
		'db_apply_write'      => 'apply_write',
	);

	/**
	 * Enforce the policy when this call is a database tool and the plane is on.
	 *
	 * @param string               $slug      Tool slug.
	 * @param array<string, mixed> $arguments Tool arguments.
	 * @param array<string, mixed> $context   Execution context.
	 * @param object|null          $tool      Tool instance, for capability flags.
	 * @return WP_Error|null Error to return, or null to continue.
	 */
	public static function maybe_enforce( $slug, array $arguments, array $context, $tool = null ) {
		$slug = strtolower( (string) $slug );

		if ( 0 !== strpos( $slug, 'db_' ) ) {
			return null;
		}

		if ( ! class_exists( 'WP_MCP_AI_Policy_Profile_Provider' ) || ! WP_MCP_AI_Policy_Profile_Provider::enabled() ) {
			return null;
		}

		return self::enforce( $slug, $arguments, $context, $tool );
	}

	/**
	 * Evaluate one database call.
	 *
	 * @param string               $slug      Tool slug.
	 * @param array<string, mixed> $arguments Tool arguments.
	 * @param array<string, mixed> $context   Execution context.
	 * @param object|null          $tool      Tool instance.
	 * @return WP_Error|null
	 */
	public static function enforce( $slug, array $arguments, array $context, $tool = null ) {
		if ( ! class_exists( PolicyEvaluator::class ) || ! class_exists( PolicySubject::class ) ) {
			return self::error(
				'wp_mcp_ai_policy_core_missing',
				__( 'The policy core is not available in this build.', 'mcp-ai-wpoos' ),
				403
			);
		}

		$profile = WP_MCP_AI_Policy_Profile_Provider::load();

		if ( is_wp_error( $profile ) ) {
			if ( 'open' === WP_MCP_AI_Policy_Profile_Provider::fail_mode() ) {
				return null;
			}

			return self::error( $profile->get_error_code(), $profile->get_error_message(), 403 );
		}

		$tenant     = self::tenant( $context );
		$scope_id   = self::scope_id( $arguments );
		$descriptor = self::scope_descriptor( $scope_id );
		$tier       = self::tier( $slug );
		$connection = self::connection( $arguments, $descriptor );
		$scoped     = null === $descriptor ? true : self::scope_is_tenant_scoped( $descriptor );

		$subject = new PolicySubject(
			self::is_authenticated( $context ),
			self::string_list( $context['roles'] ?? null, self::current_user_roles() ),
			self::string_list( $context['scopes'] ?? null ),
			self::string_list( $context['capabilities'] ?? null, self::current_user_capabilities() ),
			$tenant,
			is_array( $context['attributes'] ?? null ) ? $context['attributes'] : array()
		);

		if ( ! $subject->authenticated ) {
			self::audit_raw( PolicyDecision::DENY, null, 'The call has no authenticated subject.', $slug, $tenant );

			return self::error(
				'wp_mcp_ai_db_policy_denied',
				sprintf(
					/* translators: %s: tool slug */
					__( 'Tool "%s" was denied: the call has no authenticated subject.', 'mcp-ai-wpoos' ),
					$slug
				),
				403,
				array( 'refusal_code' => 'policy_denied' )
			);
		}

		if ( $scoped && null === $tenant ) {
			self::audit_raw( PolicyDecision::DENY, null, 'The call is tenant-scoped but carries no verified tenant claim.', $slug, null );

			return self::error(
				'wp_mcp_ai_db_policy_denied',
				sprintf(
					/* translators: %s: tool slug */
					__( 'Tool "%s" was denied: the call is tenant-scoped but carries no verified tenant claim.', 'mcp-ai-wpoos' ),
					$slug
				),
				403,
				array( 'refusal_code' => 'policy_denied' )
			);
		}

		$resource = new PolicyResource(
			'db',
			$slug,
			$tier,
			self::capability_flags( $slug, $tool, $context ),
			$connection,
			$scoped,
			array_merge(
				is_array( $context['resource_attributes'] ?? null ) ? $context['resource_attributes'] : array(),
				array(
					'scope'         => $scope_id,
					'scope_version' => null === $descriptor ? null : $descriptor->version,
					'tenant_column' => null === $descriptor ? null : $descriptor->tenantColumn,
					'relation'      => self::relation( $arguments ),
				)
			)
		);

		$decision = ( new PolicyEvaluator() )->evaluate( $profile, $subject, $resource, 'execute' );

		self::audit( $decision, $slug, $tenant );

		if ( $decision->isAllowed() ) {
			return null;
		}

		if ( $decision->requiresApproval() ) {
			return self::approval( $slug, $arguments, $context, $decision );
		}

		return self::error(
			'wp_mcp_ai_db_policy_denied',
			sprintf(
				/* translators: 1: tool slug, 2: policy profile, 3: rule id or "default", 4: reason */
				__( 'Tool "%1$s" was denied by policy "%2$s" (rule %3$s): %4$s', 'mcp-ai-wpoos' ),
				$slug,
				$decision->profile,
				$decision->ruleId ?? 'default',
				$decision->reason
			),
			403,
			array(
				'refusal_code' => 'policy_denied',
				'decision_id'  => $decision->decisionId,
				'rule_id'      => $decision->ruleId,
			)
		);
	}

	/**
	 * Whether a scope is tenant-filtered.
	 *
	 * @param object $scope `ScopeDescriptor`.
	 * @return bool
	 */
	private static function scope_is_tenant_scoped( $scope ) {
		if ( isset( $scope->tenantColumn ) && is_string( $scope->tenantColumn ) && '' !== trim( $scope->tenantColumn ) ) {
			return true;
		}

		foreach ( (array) ( $scope->rowFilter ?? array() ) as $rule ) {
			if ( is_object( $rule ) && 'scope_tenant' === ( $rule->valueFrom ?? '' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Resolve the scope descriptor, loading the toolkit if needed.
	 *
	 * @param string $scope_id Scope id.
	 * @return object|null
	 */
	private static function scope_descriptor( $scope_id ) {
		if ( '' === $scope_id ) {
			return null;
		}

		if ( ! class_exists( 'WP_MCP_AI_Db_Scope_Registry', false ) && class_exists( 'WP_MCP_AI_Db_Runtime' ) ) {
			WP_MCP_AI_Db_Runtime::load();
		}

		if ( ! class_exists( 'WP_MCP_AI_Db_Scope_Registry', false ) ) {
			return null;
		}

		try {
			return ( new WP_MCP_AI_Db_Scope_Registry() )->get( $scope_id );
		} catch ( Throwable $error ) {
			unset( $error );

			return null;
		}
	}

	/**
	 * The verified tenant for this call.
	 *
	 * @param array<string, mixed> $context Execution context.
	 * @return string|null
	 */
	private static function tenant( array $context ) {
		$tenant = isset( $context['tenant_id'] ) && is_string( $context['tenant_id'] )
			? trim( $context['tenant_id'] )
			: '';

		if ( '' === $tenant && function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wp_mcp_ai_database_tenant_id', null );

			if ( is_string( $filtered ) && '' !== trim( $filtered ) ) {
				$tenant = trim( $filtered );
			}
		}

		return '' !== $tenant ? $tenant : null;
	}

	/**
	 * Required tier for a tool.
	 *
	 * @param string $slug Tool slug.
	 * @return string|null
	 */
	private static function tier( $slug ) {
		$tier = self::TIER_BY_TOOL[ $slug ] ?? null;

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wp_mcp_ai_db_policy_tier', $tier, $slug );

			if ( is_string( $filtered ) && '' !== trim( $filtered ) ) {
				$tier = $filtered;
			}
		}

		return $tier;
	}

	/**
	 * Connection id named by the call, or the scope's connection.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @param object|null          $descriptor Scope descriptor.
	 * @return string|null
	 */
	private static function connection( array $arguments, $descriptor ) {
		if ( isset( $arguments['connection'] ) && is_string( $arguments['connection'] ) && '' !== trim( $arguments['connection'] ) ) {
			return function_exists( 'sanitize_text_field' )
				? strtolower( sanitize_text_field( $arguments['connection'] ) )
				: strtolower( trim( $arguments['connection'] ) );
		}

		return null !== $descriptor && isset( $descriptor->connection ) && is_string( $descriptor->connection )
			? $descriptor->connection
			: null;
	}

	/**
	 * Scope id named by the call.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @return string
	 */
	private static function scope_id( array $arguments ) {
		if ( ! isset( $arguments['scope'] ) || ! is_string( $arguments['scope'] ) ) {
			return '';
		}

		$scope = function_exists( 'sanitize_text_field' )
			? sanitize_text_field( $arguments['scope'] )
			: trim( $arguments['scope'] );

		return strtolower( $scope );
	}

	/**
	 * Relation named by the call.
	 *
	 * @param array<string, mixed> $arguments Arguments.
	 * @return string
	 */
	private static function relation( array $arguments ) {
		$relation = $arguments['relation'] ?? $arguments['table'] ?? '';

		return is_string( $relation ) ? strtolower( trim( $relation ) ) : '';
	}

	/**
	 * Capability flags for the tool.
	 *
	 * @param string               $slug    Slug.
	 * @param object|null          $tool    Tool instance.
	 * @param array<string, mixed> $context Context.
	 * @return list<string>
	 */
	private static function capability_flags( $slug, $tool, array $context ) {
		unset( $slug );

		if ( is_object( $tool ) && method_exists( $tool, 'get_capability_flags' ) ) {
			return self::string_list( $tool->get_capability_flags() );
		}

		return self::string_list( $context['capability_flags'] ?? null );
	}

	/**
	 * Whether the call has an authenticated subject.
	 *
	 * @param array<string, mixed> $context Context.
	 * @return bool
	 */
	private static function is_authenticated( array $context ) {
		if ( isset( $context['authenticated'] ) && is_bool( $context['authenticated'] ) ) {
			return $context['authenticated'];
		}

		if ( isset( $context['user_id'] ) && (int) $context['user_id'] > 0 ) {
			return true;
		}

		if ( function_exists( 'get_current_user_id' ) && (int) get_current_user_id() > 0 ) {
			return true;
		}

		return isset( $context['sub'] ) && is_string( $context['sub'] ) && '' !== trim( $context['sub'] );
	}

	/**
	 * Current user's roles, when the context does not supply them.
	 *
	 * @return list<string>
	 */
	private static function current_user_roles() {
		if ( ! function_exists( 'wp_get_current_user' ) ) {
			return array();
		}

		$user = wp_get_current_user();

		return $user && isset( $user->roles ) ? self::string_list( $user->roles ) : array();
	}

	/**
	 * Current user's capabilities, when the context does not supply them.
	 *
	 * @return list<string>
	 */
	private static function current_user_capabilities() {
		if ( ! function_exists( 'wp_get_current_user' ) ) {
			return array();
		}

		$user = wp_get_current_user();

		return $user && isset( $user->allcaps )
			? array_values( array_keys( array_filter( (array) $user->allcaps ) ) )
			: array();
	}

	/**
	 * Normalise a list of strings.
	 *
	 * @param mixed $value    Raw value.
	 * @param array $fallback Fallback when the value is not a list.
	 * @return list<string>
	 */
	private static function string_list( $value, array $fallback = array() ) {
		if ( ! is_array( $value ) ) {
			return array_values( $fallback );
		}

		$list = array();

		foreach ( $value as $item ) {
			if ( is_string( $item ) && '' !== trim( $item ) ) {
				$list[] = $item;
			}
		}

		return array_values( $list );
	}

	/**
	 * Approval handling.
	 *
	 * A ticket store is optional; without one the call fails closed with 428,
	 * matching the core guard's contract.
	 *
	 * @param string               $slug      Slug.
	 * @param array<string, mixed> $arguments Arguments.
	 * @param array<string, mixed> $context   Context.
	 * @param PolicyDecision       $decision  Decision.
	 * @return WP_Error|null Null when a ticket was consumed and the call may proceed.
	 */
	private static function approval( $slug, array $arguments, array $context, PolicyDecision $decision ) {
		$store = function_exists( 'apply_filters' ) ? apply_filters( 'wp_mcp_ai_policy_ticket_store', null ) : null;

		if ( is_object( $store ) && method_exists( $store, 'consume' ) && method_exists( $store, 'request' ) ) {
			$request = class_exists( 'Nvoos\\Core\\Domain\\ValueObject\\ApprovalRequest' )
				? new \Nvoos\Core\Domain\ValueObject\ApprovalRequest(
					$slug,
					$arguments,
					isset( $context['user_id'] ) ? (int) $context['user_id'] : null,
					isset( $context['session_id'] ) && is_string( $context['session_id'] ) ? $context['session_id'] : null,
					$decision->reason
				)
				: null;

			if ( null !== $request ) {
				if ( $store->consume( $request ) ) {
					return null;
				}

				$ticket = (string) $store->request( $request );

				return self::error(
					'wp_mcp_ai_db_policy_approval_required',
					sprintf(
						/* translators: 1: tool slug, 2: ticket id, 3: reason */
						__( 'Tool "%1$s" needs approval (ticket %2$s): %3$s', 'mcp-ai-wpoos' ),
						$slug,
						$ticket,
						$decision->reason
					),
					428,
					array(
						'refusal_code' => 'approval_required',
						'ticket_id'    => $ticket,
						'decision_id'  => $decision->decisionId,
					)
				);
			}
		}

		return self::error(
			'wp_mcp_ai_db_policy_approval_required',
			sprintf(
				/* translators: 1: tool slug, 2: reason */
				__( 'Tool "%1$s" needs approval before it can run: %2$s', 'mcp-ai-wpoos' ),
				$slug,
				$decision->reason
			),
			428,
			array(
				'refusal_code' => 'approval_required',
				'decision_id'  => $decision->decisionId,
			)
		);
	}

	/**
	 * Fire the decision seam for a decision that has no evaluator result.
	 *
	 * @param string      $effect Effect.
	 * @param string|null $rule   Rule id.
	 * @param string      $reason Reason.
	 * @param string      $slug   Tool slug.
	 * @param string|null $tenant Tenant.
	 * @return void
	 */
	private static function audit_raw( $effect, $rule, $reason, $slug, $tenant ) {
		if ( ! function_exists( 'do_action' ) ) {
			return;
		}

		do_action(
			'wp_mcp_ai_policy_decision',
			array(
				'effect'         => $effect,
				'rule_id'        => $rule,
				'reason'         => $reason,
				'decision_id'    => '',
				'policy_version' => 0,
				'profile'        => '',
				'resource_type'  => 'db',
				'resource_id'    => $slug,
				'action'         => 'execute',
				'tenant_id'      => $tenant,
			),
			null
		);
	}

	/**
	 * Fire the decision seam.
	 *
	 * @param PolicyDecision $decision Decision.
	 * @param string         $slug     Tool slug.
	 * @param string|null    $tenant   Tenant.
	 * @return void
	 */
	private static function audit( PolicyDecision $decision, $slug, $tenant ) {
		if ( ! function_exists( 'do_action' ) ) {
			return;
		}

		do_action(
			'wp_mcp_ai_policy_decision',
			array(
				'effect'         => $decision->effect,
				'rule_id'        => $decision->ruleId,
				'reason'         => $decision->reason,
				'decision_id'    => $decision->decisionId,
				'policy_version' => $decision->policyVersion,
				'profile'        => $decision->profile,
				'resource_type'  => 'db',
				'resource_id'    => $slug,
				'action'         => 'execute',
				'tenant_id'      => $tenant,
			),
			null
		);
	}

	/**
	 * Build a canonical error.
	 *
	 * @param string               $code    Error code.
	 * @param string               $message Message.
	 * @param int                  $status  HTTP status.
	 * @param array<string, mixed> $data    Extra data.
	 * @return WP_Error
	 */
	private static function error( $code, $message, $status, array $data = array() ) {
		return new WP_Error(
			$code,
			$message,
			array_merge( array( 'status' => $status ), $data )
		);
	}
}
