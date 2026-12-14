<?php
/**
 * Builds a lib/core AcpPrincipal from a WordPress REST auth context.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Principal factory for the WordPress host.
 */
class WP_MCP_AI_ACP_Principal {

	/**
	 * Build a principal from the REST authenticator's auth context.
	 *
	 * @param array $auth_context Auth context returned by WP_MCP_AI_REST_Authenticator.
	 * @return Nvoos\Core\Domain\Entity\AcpPrincipal|null Null when lib/core is unavailable.
	 */
	public static function from_auth_context( array $auth_context ) {
		if ( ! class_exists( 'Nvoos\\Core\\Domain\\Entity\\AcpPrincipal' ) ) {
			return null;
		}

		$user_id             = isset( $auth_context['user_id'] ) ? absint( $auth_context['user_id'] ) : 0;
		$token_authenticated = ! empty( $auth_context['token_authenticated'] );
		$token_type          = isset( $auth_context['token_type'] ) && is_string( $auth_context['token_type'] )
			? $auth_context['token_type']
			: ( $token_authenticated ? 'bearer' : 'cookie' );

		$assistant_id = isset( $auth_context['assistant_id'] ) ? absint( $auth_context['assistant_id'] ) : 0;

		if ( $assistant_id <= 0 && isset( $auth_context['token_context']['credential']['assistant_id'] ) ) {
			$assistant_id = absint( $auth_context['token_context']['credential']['assistant_id'] );
		}

		if ( $user_id > 0 ) {
			$principal_id = 'wp:user:' . $user_id;
		} elseif ( $token_authenticated ) {
			$credential_id = 0;

			if ( isset( $auth_context['token_context']['credential']['credential_id'] ) ) {
				$credential_id = absint( $auth_context['token_context']['credential']['credential_id'] );
			} elseif ( isset( $auth_context['token_context']['credential']['id'] ) ) {
				$credential_id = absint( $auth_context['token_context']['credential']['id'] );
			}

			if ( $credential_id > 0 ) {
				$principal_id = 'wp:cred:' . $credential_id;
			} else {
				$context_hash = hash( 'sha256', (string) wp_json_encode( $auth_context['token_context'] ?? array() ) );
				$principal_id = 'wp:token:' . $token_type . ':' . substr( $context_hash, 0, 16 );
			}
		} else {
			$principal_id = 'wp:anon';
		}

		$settings          = get_option( 'wp_mcp_ai_settings', array() );
		$default_assistant = isset( $settings['default_assistant'] ) ? absint( $settings['default_assistant'] ) : 0;

		$metadata = array(
			'default_assistant_id' => $default_assistant,
		);

		$tenant_id = (string) get_current_blog_id();

		return new Nvoos\Core\Domain\Entity\AcpPrincipal(
			id: $principal_id,
			tenantId: $tenant_id,
			userId: $user_id,
			assistantId: $assistant_id,
			authenticated: $user_id > 0 || $token_authenticated,
			tokenType: $token_type,
			capabilities: array(),
			metadata: $metadata
		);
	}
}
