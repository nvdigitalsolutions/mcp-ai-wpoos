<?php
/**
 * Class Test_ACP_Principal
 *
 * @package WP_MCP_AI
 */

class Test_ACP_Principal extends WP_UnitTestCase {

	/**
	 * Set up test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once WP_MCP_AI_PATH . 'includes/acp/class-wp-mcp-ai-acp-principal.php';
	}

	/**
	 * Build an unmapped Auth0 bearer auth context.
	 *
	 * @param array $payload JWT payload claims.
	 * @return array
	 */
	protected function bearer_context( array $payload ) {
		return array(
			'user_id'             => 0,
			'token_authenticated' => true,
			'token_type'          => 'bearer',
			'token_context'       => array( 'payload' => $payload ),
		);
	}

	/**
	 * A refreshed bearer token keeps the same principal id.
	 *
	 * The fallback principal used to hash the whole token context, so rotating
	 * iat/exp/jti claims produced a new principal and orphaned ACP sessions.
	 */
	public function test_bearer_principal_is_stable_across_token_refresh() {
		$first = WP_MCP_AI_ACP_Principal::from_auth_context(
			$this->bearer_context(
				array(
					'iss' => 'https://tenant.auth0.com/',
					'sub' => 'auth0|abc123',
					'iat' => 1000,
					'exp' => 4600,
					'jti' => 'token-one',
				)
			)
		);

		$second = WP_MCP_AI_ACP_Principal::from_auth_context(
			$this->bearer_context(
				array(
					'iss' => 'https://tenant.auth0.com/',
					'sub' => 'auth0|abc123',
					'iat' => 2000,
					'exp' => 5600,
					'jti' => 'token-two',
				)
			)
		);

		$other = WP_MCP_AI_ACP_Principal::from_auth_context(
			$this->bearer_context(
				array(
					'iss' => 'https://tenant.auth0.com/',
					'sub' => 'auth0|someone-else',
					'iat' => 1000,
					'exp' => 4600,
				)
			)
		);

		$this->assertSame( $first->id, $second->id );
		$this->assertNotSame( $first->id, $other->id );
		$this->assertStringStartsWith( 'wp:token:bearer:', $first->id );
	}

	/**
	 * Mapped users and credentials keep their existing principal ids.
	 */
	public function test_known_principals_are_unchanged() {
		$user = $this->factory->user->create();

		$cookie = WP_MCP_AI_ACP_Principal::from_auth_context(
			array(
				'user_id'             => $user,
				'token_authenticated' => false,
			)
		);

		$this->assertSame( 'wp:user:' . $user, $cookie->id );

		$credential = WP_MCP_AI_ACP_Principal::from_auth_context(
			array(
				'user_id'             => 0,
				'token_authenticated' => true,
				'token_type'          => 'local_token',
				'token_context'       => array(
					'credential' => array( 'credential_id' => 77 ),
				),
			)
		);

		$this->assertSame( 'wp:cred:77', $credential->id );
	}
}
