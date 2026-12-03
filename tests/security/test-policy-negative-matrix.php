<?php
/**
 * Twelve-case negative matrix (Proposal 177, P1-8).
 *
 * The matrix is grounded in the OWASP Multi-Tenant Security Cheat Sheet's
 * "test the authorization matrix" guidance and the ASVS V8 authorization
 * requirements: for each boundary, prove that the expected denial happens and
 * the expected same-scope call succeeds. Each case also asserts that the
 * decision reached the `wp_mcp_ai_policy_decision` seam exactly once, because a
 * denial the audit chain cannot see is not a control an operator can review.
 *
 * Cases 1–10 exercise the REST gate. Cases 11–12 exercise the database-tool
 * guard, which shares the profile provider. Gateway claim cases wait on PD-2.
 *
 * @package WP_MCP_AI
 */

/**
 * Class Test_WP_MCP_AI_Policy_Negative_Matrix.
 */
class Test_WP_MCP_AI_Policy_Negative_Matrix extends WP_UnitTestCase {

	/**
	 * Captured decisions.
	 *
	 * @var list<array<string, mixed>>
	 */
	private $decisions = array();

	/**
	 * Claims returned by the REST claims filter.
	 *
	 * @var array<string, mixed>
	 */
	private $current_claims = array();

	/**
	 * Tenant used by the database cases.
	 *
	 * @var string
	 */
	private $tenant = '';

	/**
	 * Prepare each case.
	 */
	public function setUp(): void {
		parent::setUp();

		WP_MCP_AI_Policy_Profile_Provider::flush_cache();

		delete_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_ENABLED );
		delete_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_DOCUMENT );
		delete_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_FAIL_MODE );

		$this->decisions      = array();
		$this->current_claims = array();
		$this->tenant         = 'matrix-' . strtolower( wp_generate_password( 8, false, false ) );

		add_action( 'wp_mcp_ai_policy_decision', array( $this, 'capture_decision' ), 10, 2 );
		add_filter( 'wp_mcp_ai_rest_policy_claims', array( $this, 'filter_claims' ), 10, 2 );
	}

	/**
	 * Clean up.
	 */
	public function tearDown(): void {
		remove_action( 'wp_mcp_ai_policy_decision', array( $this, 'capture_decision' ), 10 );
		remove_filter( 'wp_mcp_ai_rest_policy_claims', array( $this, 'filter_claims' ), 10 );
		wp_set_current_user( 0 );
		WP_MCP_AI_Policy_Profile_Provider::flush_cache();

		parent::tearDown();
	}

	/**
	 * Capture a decision.
	 *
	 * @param array $event   Decision.
	 * @param mixed $request Request.
	 */
	public function capture_decision( $event, $request ) {
		unset( $request );

		$this->decisions[] = $event;
	}

	/**
	 * Claims filter.
	 *
	 * @param array $claims  Filtered claims.
	 * @param mixed $request Request.
	 * @return array
	 */
	public function filter_claims( $claims, $request ) {
		unset( $claims, $request );

		return $this->current_claims;
	}

	/**
	 * Enable the plane with a profile.
	 *
	 * @param string                    $default_effect Default effect.
	 * @param list<array<string,mixed>> $rules Rules.
	 * @param string                    $fail    Fail mode.
	 * @param string|null               $document Override document.
	 */
	private function enable_plane( $default_effect = 'deny', array $rules = array(), $fail = 'closed', $document = null ) {
		update_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_ENABLED, '1' );
		update_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_FAIL_MODE, $fail );

		if ( null !== $document ) {
			update_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_DOCUMENT, $document );
			return;
		}

		update_option(
			WP_MCP_AI_Policy_Profile_Provider::OPTION_DOCUMENT,
			wp_json_encode(
				array(
					'version' => 1,
					'profile' => 'matrix',
					'default' => $default_effect,
					'rules'   => $rules,
				)
			)
		);
	}

	/**
	 * Build a request.
	 *
	 * @param string $method Method.
	 * @param string $route  Route.
	 * @param array  $headers Headers.
	 * @return WP_REST_Request
	 */
	private function request( $method = 'POST', $route = '/mcp-ai/v1/chat', array $headers = array() ) {
		$request = new WP_REST_Request( $method, $route );

		foreach ( $headers as $name => $value ) {
			$request->set_header( $name, $value );
		}

		return $request;
	}

	/**
	 * Dispatch through the gate.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	private function dispatch( $request ) {
		return WP_MCP_AI_REST_Policy_Gate::pre_dispatch( null, null, $request );
	}

	/**
	 * Assert a response status and code.
	 *
	 * @param mixed  $result Result.
	 * @param int    $status Expected status.
	 * @param string $code   Expected code.
	 * @param string $label  Case label.
	 */
	private function assert_response( $result, $status, $code, $label ) {
		$this->assertInstanceOf( WP_REST_Response::class, $result, $label );
		$this->assertSame( $status, $result->get_status(), $label );

		$data = $result->get_data();
		$this->assertSame( $code, $data['code'] ?? null, $label );
	}

	/**
	 * The twelve-case matrix.
	 */
	public function test_twelve_case_matrix_fails_closed_and_audits_each_decision() {
		$expected_decisions = 0;

		// 1. Gate disabled: the request proceeds and nothing is audited.
		$request = $this->request();
		$this->assertNull( $this->dispatch( $request ), 'case 1: disabled gate' );
		$this->assertCount( $expected_decisions, $this->decisions, 'case 1 audit' );

		// 2. Unauthenticated write: 401 with a challenge, audited.
		$this->enable_plane();
		$result = $this->dispatch( $this->request() );
		$this->assert_response( $result, 401, 'wp_mcp_ai_policy_unauthenticated', 'case 2' );
		$headers = array_change_key_case( $result->get_headers(), CASE_LOWER );
		$this->assertSame( 'Bearer realm="mcp-ai"', $headers['www-authenticate'] ?? null, 'case 2 challenge' );
		$this->assertCount( ++$expected_decisions, $this->decisions, 'case 2 audit' );

		// 3. Authenticated, no matching rule, default deny: 403.
		$this->current_claims = array(
			'sub'       => 'svc-1',
			'tenant_id' => $this->tenant,
		);
		$this->assert_response( $this->dispatch( $this->request() ), 403, 'wp_mcp_ai_policy_denied', 'case 3' );
		$this->assertCount( ++$expected_decisions, $this->decisions, 'case 3 audit' );

		// 4. Capability allow rule: the same write proceeds.
		$this->enable_plane(
			'deny',
			array(
				array(
					'id'       => 'allow-operator',
					'priority' => 10,
					'effect'   => 'allow',
					'when'     => array(
						'subject.capabilities' => array( 'contains' => 'manage_options' ),
					),
				),
			)
		);
		$this->current_claims = array(
			'sub'          => 'svc-1',
			'tenant_id'    => $this->tenant,
			'capabilities' => array( 'manage_options' ),
		);
		$this->assertNull( $this->dispatch( $this->request() ), 'case 4' );
		$this->assertCount( ++$expected_decisions, $this->decisions, 'case 4 audit' );

		// 5. Approval rule: 428.
		$this->enable_plane(
			'deny',
			array(
				array(
					'id'       => 'approve-writer',
					'priority' => 10,
					'effect'   => 'require_approval',
					'when'     => array(
						'subject.capabilities' => array( 'contains' => 'publish_posts' ),
					),
					'reason'   => 'Editorial writes need approval.',
				),
			)
		);
		$this->current_claims = array(
			'sub'          => 'svc-1',
			'tenant_id'    => $this->tenant,
			'capabilities' => array( 'publish_posts' ),
		);
		$this->assert_response( $this->dispatch( $this->request() ), 428, 'wp_mcp_ai_policy_approval_required', 'case 5' );
		$this->assertCount( ++$expected_decisions, $this->decisions, 'case 5 audit' );

		// 6. Unprotected GET: not in scope, not audited.
		$this->current_claims = array();
		$this->assertNull( $this->dispatch( $this->request( 'GET', '/mcp-ai/v1/assistants' ) ), 'case 6' );
		$this->assertCount( $expected_decisions, $this->decisions, 'case 6 audit' );

		// 7. First-party nonce keeps the capability path: no policy decision.
		$admin = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$nonce = wp_create_nonce( 'wp_rest' );
		$this->assertNull(
			$this->dispatch( $this->request( 'POST', '/mcp-ai/v1/chat', array( 'X-WP-Nonce' => $nonce ) ) ),
			'case 7'
		);
		$this->assertCount( $expected_decisions, $this->decisions, 'case 7 audit' );
		wp_set_current_user( 0 );

		// 8. Enabled with no document, fail closed: 403, audited. A subject must
		// authenticate first, or the gate stops at 401 before it reads the profile.
		$this->current_claims = array( 'sub' => 'svc-1' );
		update_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_ENABLED, '1' );
		delete_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_DOCUMENT );
		update_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_FAIL_MODE, 'closed' );
		$this->assert_response( $this->dispatch( $this->request() ), 403, 'wp_mcp_ai_policy_not_configured', 'case 8' );
		$this->assertCount( ++$expected_decisions, $this->decisions, 'case 8 audit' );

		// 9. The same state with fail mode open proceeds, and is still audited.
		update_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_FAIL_MODE, 'open' );
		$this->assertNull( $this->dispatch( $this->request() ), 'case 9' );
		$this->assertCount( ++$expected_decisions, $this->decisions, 'case 9 audit' );

		// 10. An invalid document fails closed.
		update_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_FAIL_MODE, 'closed' );
		update_option(
			WP_MCP_AI_Policy_Profile_Provider::OPTION_DOCUMENT,
			'{"version":1,"profile":"x","default":"deny","rules":[],"unexpected":true}'
		);
		WP_MCP_AI_Policy_Profile_Provider::flush_cache();
		$this->assert_response( $this->dispatch( $this->request() ), 403, 'wp_mcp_ai_policy_not_configured', 'case 10' );
		$this->assertCount( ++$expected_decisions, $this->decisions, 'case 10 audit' );

		// 11. Database guard: tenant-scoped call with no verified tenant.
		$this->enable_plane(
			'deny',
			array(
				array(
					'id'       => 'allow-db-read',
					'priority' => 10,
					'effect'   => 'allow',
					'when'     => array(
						'resource.type'     => array( 'in' => array( 'db' ) ),
						'resource.tier'     => array( 'in' => array( 'read' ) ),
						'subject.tenant_id' => array( 'exists' => true ),
					),
				),
			)
		);
		$db_result = WP_MCP_AI_Db_Policy_Guard::maybe_enforce(
			'db_select',
			array( 'relation' => 'reporting.orders' ),
			array( 'authenticated' => true )
		);
		$this->assertWPError( $db_result, 'case 11' );
		$this->assertSame( 'wp_mcp_ai_db_policy_denied', $db_result->get_error_code(), 'case 11' );
		$this->assertCount( ++$expected_decisions, $this->decisions, 'case 11 audit' );

		// 12. Database guard: a denied tier (raw SQL) with a verified tenant.
		$this->enable_plane(
			'deny',
			array(
				array(
					'id'       => 'allow-db-read',
					'priority' => 10,
					'effect'   => 'allow',
					'when'     => array(
						'resource.type'     => array( 'in' => array( 'db' ) ),
						'resource.tier'     => array( 'in' => array( 'read' ) ),
						'subject.tenant_id' => array( 'exists' => true ),
					),
				),
			)
		);
		$db_result = WP_MCP_AI_Db_Policy_Guard::maybe_enforce(
			'db_query',
			array(),
			array(
				'authenticated' => true,
				'tenant_id'     => $this->tenant,
			)
		);
		$this->assertWPError( $db_result, 'case 12' );
		$this->assertSame( 'wp_mcp_ai_db_policy_denied', $db_result->get_error_code(), 'case 12' );
		$this->assertSame( 'policy_denied', $db_result->get_error_data()['refusal_code'], 'case 12' );
		$this->assertCount( ++$expected_decisions, $this->decisions, 'case 12 audit' );
	}

	/**
	 * The matrix's decisions land in a chain that verifies.
	 */
	public function test_decisions_reach_a_verifiable_chain() {
		$this->enable_plane(
			'deny',
			array(
				array(
					'id'       => 'allow-operator',
					'priority' => 10,
					'effect'   => 'allow',
					'when'     => array(
						'subject.capabilities' => array( 'contains' => 'manage_options' ),
					),
				),
			)
		);

		$this->current_claims = array(
			'sub'          => 'svc-1',
			'tenant_id'    => $this->tenant,
			'capabilities' => array( 'manage_options' ),
		);

		$this->assertNull( $this->dispatch( $this->request() ) );

		$store = new WP_MCP_AI_Audit_Chain_Store( $this->tenant );

		$this->assertSame( 1, $store->count() );

		$stored = $store->tail( 1 );
		$this->assertSame( 'allow', $stored[0]['decision'] );
		$this->assertSame( 'route', $stored[0]['resource']['type'] );

		$directory = trailingslashit( wp_upload_dir()['basedir'] ) . 'matrix-export-' . wp_generate_password( 8, false, false );
		$export    = WP_MCP_AI_Audit_Export::export( $this->tenant, $directory );

		$this->assertIsArray( $export );
		$this->assertTrue( WP_MCP_AI_Audit_Export::verify( $directory, $this->tenant )->valid );

		$this->remove_directory( $directory );
	}

	/**
	 * Remove a directory recursively.
	 *
	 * @param string $directory Directory.
	 */
	private function remove_directory( $directory ) {
		$directory = rtrim( $directory, '/\\' );

		if ( ! is_dir( $directory ) ) {
			return;
		}

		foreach ( (array) scandir( $directory ) as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}

			$path = $directory . DIRECTORY_SEPARATOR . $entry;

			if ( is_dir( $path ) ) {
				$this->remove_directory( $path );
			} else {
				wp_delete_file( $path );
			}
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- test teardown of a temp directory.
		rmdir( $directory );
	}
}
