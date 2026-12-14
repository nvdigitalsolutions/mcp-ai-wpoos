<?php

/**
 * Laravel adapter: build an ACP principal from host auth context.
 *
 * Mirrors the WordPress principal rules: a credential bound to one assistant
 * (`oos-assistant-<id>` token name or `assistant:<id>` ability) cannot select
 * another, sessions are keyed by principal and estate, and the estate default
 * assistant is carried as metadata for `session/new` when no assistant is
 * chosen.
 *
 * @package Nvoos\Laravel
 * @since   1.2.36
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Support;

use Nvoos\Core\Domain\Entity\AcpPrincipal;

class AcpPrincipalFactory {

	/**
	 * Build a principal from resolved host parts.
	 *
	 * A personal access token with a numeric id gets its own principal id so
	 * revoking one credential does not expose another token's sessions. A
	 * session/Auth0 caller is keyed by user id.
	 *
	 * @param int          $userId             Host user id.
	 * @param string       $tenantId          Estate identifier.
	 * @param int|null     $tokenId           Personal access token id, when present.
	 * @param string|null  $tokenName         Token name (for `oos-assistant-<id>`).
	 * @param list<string>|null $abilities    Token abilities.
	 * @param int|null     $defaultAssistantId Estate default assistant id.
	 * @param list<string> $capabilities      Host capabilities for the principal.
	 * @param string       $tokenType         Token type label.
	 * @return AcpPrincipal
	 */
	public function resolve(
		int $userId,
		string $tenantId,
		?int $tokenId = null,
		?string $tokenName = null,
		?array $abilities = null,
		?int $defaultAssistantId = null,
		array $capabilities = array(),
		string $tokenType = ''
	): AcpPrincipal {
		$hasToken = null !== $tokenId && $tokenId > 0;
		$principalId = $hasToken
			? 'laravel:token:' . $tokenId
			: 'laravel:user:' . max( 0, $userId );

		$assistantId = $this->assistantIdFromTokenName( $tokenName );

		if ( 0 === $assistantId && is_array( $abilities ) ) {
			$assistantId = $this->assistantIdFromAbilities( $abilities );
		}

		$metadata = array();

		if ( null !== $defaultAssistantId && $defaultAssistantId > 0 ) {
			$metadata['default_assistant_id'] = $defaultAssistantId;
		}

		if ( '' === $tokenType ) {
			$tokenType = $hasToken ? 'sanctum' : 'session';
		}

		$cleanCapabilities = array_values(
			array_filter(
				array_map(
					static fn ( $capability ): string => is_scalar( $capability ) ? trim( (string) $capability ) : '',
					$capabilities
				),
				static fn ( string $capability ): bool => '' !== $capability
			)
		);

		return new AcpPrincipal(
			id: $principalId,
			tenantId: $tenantId,
			userId: max( 0, $userId ),
			assistantId: $assistantId,
			authenticated: $userId > 0 || $hasToken,
			tokenType: $tokenType,
			capabilities: $cleanCapabilities,
			metadata: $metadata,
		);
	}

	/**
	 * Build a principal from a user model and optional access token object.
	 *
	 * Accepts generic objects so the adapter does not depend on the host's
	 * User or Sanctum classes. A Sanctum session's TransientToken has no id,
	 * so it resolves to the user principal.
	 *
	 * @param object|null  $user             Host user model.
	 * @param string       $tenantId         Estate identifier.
	 * @param object|null  $token            Current access token object.
	 * @param int|null     $defaultAssistantId Estate default assistant id.
	 * @param list<string> $capabilities     Host capabilities for the principal.
	 * @return AcpPrincipal
	 */
	public function fromRequestParts(
		?object $user,
		string $tenantId,
		?object $token = null,
		?int $defaultAssistantId = null,
		array $capabilities = array()
	): AcpPrincipal {
		$userId = 0;

		if ( null !== $user ) {
			if ( isset( $user->id ) && is_numeric( $user->id ) ) {
				$userId = (int) $user->id;
			} elseif ( method_exists( $user, 'getAuthIdentifier' ) ) {
				$identifier = $user->getAuthIdentifier();
				$userId     = is_numeric( $identifier ) ? (int) $identifier : 0;
			}
		}

		$tokenId    = null;
		$tokenName  = null;
		$abilities  = null;

		if ( null !== $token ) {
			if ( isset( $token->id ) && is_numeric( $token->id ) && (int) $token->id > 0 ) {
				$tokenId = (int) $token->id;
			}

			if ( isset( $token->name ) && is_string( $token->name ) && '' !== $token->name ) {
				$tokenName = $token->name;
			}

			if ( isset( $token->abilities ) && is_array( $token->abilities ) ) {
				$abilities = array_values( array_filter( $token->abilities, 'is_string' ) );
			}
		}

		return $this->resolve(
			$userId,
			$tenantId,
			$tokenId,
			$tokenName,
			$abilities,
			$defaultAssistantId,
			$capabilities,
		);
	}

	/**
	 * Assistant id encoded in an `oos-assistant-<id>` token name.
	 */
	private function assistantIdFromTokenName( ?string $tokenName ): int {
		if ( null === $tokenName || '' === $tokenName ) {
			return 0;
		}

		return 1 === preg_match( '/^oos-assistant-(\d+)$/', $tokenName, $matches )
			? (int) $matches[1]
			: 0;
	}

	/**
	 * First positive `assistant:<id>` ability.
	 *
	 * @param array<int, mixed> $abilities
	 */
	private function assistantIdFromAbilities( array $abilities ): int {
		foreach ( $abilities as $ability ) {
			if ( ! is_string( $ability ) ) {
				continue;
			}

			if ( 1 === preg_match( '/^assistant:(\d+)$/', trim( $ability ), $matches ) ) {
				$id = (int) $matches[1];

				if ( $id > 0 ) {
					return $id;
				}
			}
		}

		return 0;
	}
}
