<?php
/**
 * Tests for the database-tool claim-policy guard (Proposal 177, P1-7).
 *
 * The guard adds the claim-policy decision to the toolkit's own scope and tier
 * checks. These pin the fail-closed edges: no authenticated subject, no verified
 * tenant on a tenant-scoped call, a denied tier, an approval that has no ticket
 * store, and a profile that cannot be parsed. Every decision must reach the
 * audit seam with `resource.type = db`.
 *
 * @package WP_MCP_AI
 */

/**
 * Class Test_WP_MCP_AI_Db_Policy_Guard.
 */
class Test_WP_MCP_AI_Db_Policy_Guard extends WP_UnitTestCase {

	/**
	 * Captured policy decisions.
	 *
	 * @var list<array<string, mixed>>
	 */
	private $decisions = array();

	/**
	 * Reset options and attach the decision listener.
	 */
	public function setUp(): void {
		parent::setUp();

		WP_MCP_AI_Policy_Profile_Provider::flush_cache();

		delete_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_ENABLED );
		delete_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_DOCUMENT );
		delete_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_FAIL_MODE );
		delete_option( 'wp_mcp_ai_database_scopes' );

		$this->decisions = array();

		add_action( 'wp_mcp_ai_policy_decision', array( $this, 'capture_decision' ), 10, 2 );
	}

	/**
	 * Detach the listener.
	 */
	public function tearDown(): void {
		remove_action( 'wp_mcp_ai_policy_decision', array( $this, 'capture_decision' ), 10 );

		WP_MCP_AI_Policy_Profile_Provider::flush_cache();

		parent::tearDown();
	}

	/**
	 * Capture a decision.
	 *
	 * @param array $event   Decision fields.
	 * @param mixed $request Request or null.
	 */
	public function capture_decision( $event, $request ) {
		unset( $request );

		$this->decisions[] = $event;
	}

	/**
	 * Enable the plane with a profile that allows read/metadata, denies raw SQL,
	 * and asks for approval on writes.
	 */
	private function enable_plane() {
		update_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_ENABLED, '1' );
		update_option(
			WP_MCP_AI_Policy_Profile_Provider::OPTION_DOCUMENT,
			wp_json_encode(
				array(
					'version' => 1,
					'profile' => 'db-plane',
					'default' => 'deny',
					'rules'   => array(
						array(
							'id'       => 'allow-read',
							'priority' => 10,
							'effect'   => 'allow',
							'when'     => array(
								'resource.type'     => array( 'in' => array( 'db' ) ),
								'resource.tier'     => array( 'in' => array( 'read', 'metadata' ) ),
								'subject.tenant_id' => array( 'exists' => true ),
							),
						),
						array(
							'id'       => 'deny-raw',
							'priority' => 20,
							'effect'   => 'deny',
							'when'     => array(
								'resource.type' => array( 'in' => array( 'db' ) ),
								'resource.tier' => array( 'in' => array( 'raw_sql' ) ),
							),
							'reason'   => 'Raw SQL is not permitted for this pilot.',
						),
						array(
							'id'       => 'approve-write',
							'priority' => 30,
							'effect'   => 'require_approval',
							'when'     => array(
								'resource.type' => array( 'in' => array( 'db' ) ),
								'resource.tier' => array( 'in' => array( 'propose_write', 'apply_write' ) ),
							),
							'reason'   => 'Writes need approval.',
						),
					),
				)
			)
		);
	}

	/**
	 * A context for an authenticated tenant call.
	 *
	 * @param array<string, mixed> $overrides Overrides.
	 * @return array<string, mixed>
	 */
	private function context( array $overrides = array() ) {
		return array_merge(
			array(
				'authenticated' => true,
				'tenant_id'     => 'acme',
				'roles'         => array( 'editor' ),
				'capabilities'  => array( 'edit_posts' ),
			),
			$overrides
		);
	}

	/**
	 * A disabled plane is invisible.
	 */
	public function test_disabled_plane_allows_the_call() {
		$this->assertNull( WP_MCP_AI_Db_Policy_Guard::maybe_enforce( 'db_select', array(), $this->context() ) );
		$this->assertSame( array(), $this->decisions );
	}

	/**
	 * Non-database tools are untouched.
	 */
	public function test_non_database_tools_are_untouched() {
		$this->enable_plane();

		$this->assertNull( WP_MCP_AI_Db_Policy_Guard::maybe_enforce( 'get_posts', array(), $this->context() ) );
		$this->assertSame( array(), $this->decisions );
	}

	/**
	 * A tenant-scoped read is allowed and audited.
	 */
	public function test_read_is_allowed_for_a_tenant() {
		$this->enable_plane();

		$this->assertNull(
			WP_MCP_AI_Db_Policy_Guard::maybe_enforce( 'db_select', array( 'relation' => 'reporting.orders' ), $this->context() )
		);

		$this->assertCount( 1, $this->decisions );
		$this->assertSame( 'allow', $this->decisions[0]['effect'] );
		$this->assertSame( 'db', $this->decisions[0]['resource_type'] );
		$this->assertSame( 'acme', $this->decisions[0]['tenant_id'] );
	}

	/**
	 * A tenant-scoped call without a verified tenant is denied before evaluation.
	 */
	public function test_missing_tenant_is_denied() {
		$this->enable_plane();

		$result = WP_MCP_AI_Db_Policy_Guard::maybe_enforce(
			'db_select',
			array( 'relation' => 'reporting.orders' ),
			$this->context( array( 'tenant_id' => null ) )
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_db_policy_denied', $result->get_error_code() );
		$this->assertStringContainsString( 'tenant-scoped', $result->get_error_message() );
		$this->assertCount( 1, $this->decisions );
		$this->assertSame( 'deny', $this->decisions[0]['effect'] );
	}

	/**
	 * An unauthenticated call is denied before evaluation.
	 */
	public function test_unauthenticated_call_is_denied() {
		$this->enable_plane();

		$result = WP_MCP_AI_Db_Policy_Guard::maybe_enforce(
			'db_select',
			array(),
			$this->context( array( 'authenticated' => false ) )
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_db_policy_denied', $result->get_error_code() );
		$this->assertStringContainsString( 'authenticated subject', $result->get_error_message() );
	}

	/**
	 * Raw SQL is denied by the tier rule.
	 */
	public function test_raw_sql_is_denied_by_the_tier_rule() {
		$this->enable_plane();

		$result = WP_MCP_AI_Db_Policy_Guard::maybe_enforce( 'db_query', array(), $this->context() );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_db_policy_denied', $result->get_error_code() );
		$this->assertSame( 'policy_denied', $result->get_error_data()['refusal_code'] );
		$this->assertSame( 'deny-raw', $result->get_error_data()['rule_id'] );
		$this->assertSame( 'deny', $this->decisions[0]['effect'] );
	}

	/**
	 * A write fails closed with 428 when no ticket store is bound.
	 */
	public function test_write_requires_approval() {
		$this->enable_plane();

		$result = WP_MCP_AI_Db_Policy_Guard::maybe_enforce( 'db_propose_write', array(), $this->context() );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_db_policy_approval_required', $result->get_error_code() );
		$this->assertSame( 428, $result->get_error_data()['status'] );
		$this->assertSame( 'approval_required', $result->get_error_data()['refusal_code'] );
	}

	/**
	 * An unparseable profile fails closed.
	 */
	public function test_invalid_profile_fails_closed() {
		update_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_ENABLED, '1' );
		update_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_DOCUMENT, '{"version":1,"profile":"x","default":"deny","rules":[],"bogus":true}' );

		$result = WP_MCP_AI_Db_Policy_Guard::maybe_enforce( 'db_select', array(), $this->context() );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_policy_invalid', $result->get_error_code() );
	}

	/**
	 * The open fail mode only applies to a configuration failure.
	 */
	public function test_open_fail_mode_allows_on_a_configuration_failure() {
		update_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_ENABLED, '1' );
		update_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_DOCUMENT, '' );
		update_option( WP_MCP_AI_Policy_Profile_Provider::OPTION_FAIL_MODE, 'open' );

		$this->assertNull( WP_MCP_AI_Db_Policy_Guard::maybe_enforce( 'db_select', array(), $this->context() ) );
	}

	/**
	 * The scope registry preserves the tenant column and the guard reads it.
	 */
	public function test_scope_tenant_column_is_preserved_and_enforced() {
		if ( ! class_exists( 'WP_MCP_AI_Db_Runtime' ) || ! WP_MCP_AI_Db_Runtime::load() ) {
			$this->markTestSkipped( 'The database toolkit is not available.' );
		}

		$scopes = new WP_MCP_AI_Db_Scope_Registry();
		$scopes->save(
			array(
				'id'            => 'tenant-scope',
				'label'         => 'Tenant scope',
				'connection'    => 'warehouse',
				'schemas'       => array( 'reporting' ),
				'tables'        => array( 'reporting.orders' ),
				'tenant_column' => 'tenant_id',
				'tiers'         => array( 'metadata', 'read' ),
				'principals'    => array( 'user:1' ),
			)
		);

		$this->assertSame( 'tenant_id', $scopes->get( 'tenant-scope' )->tenantColumn );

		$this->enable_plane();

		$this->assertNull(
			WP_MCP_AI_Db_Policy_Guard::maybe_enforce(
				'db_select',
				array(
					'scope'    => 'tenant-scope',
					'relation' => 'reporting.orders',
				),
				$this->context()
			)
		);

		$result = WP_MCP_AI_Db_Policy_Guard::maybe_enforce(
			'db_select',
			array(
				'scope'    => 'tenant-scope',
				'relation' => 'reporting.orders',
			),
			$this->context( array( 'tenant_id' => null ) )
		);

		$this->assertWPError( $result );
	}
}
