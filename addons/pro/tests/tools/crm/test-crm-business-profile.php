<?php
/**
 * Business profile store tests.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * Business profile store tests.
 */
class Test_CRM_Business_Profile extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon is not loaded.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-audit.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/profile/class-wp-mcp-ai-crm-business-profile.php';

		delete_option( WP_MCP_AI_CRM_Business_Profile::OPTION );
		delete_option( WP_MCP_AI_CRM_Audit::OPTION_KEY );
		WP_MCP_AI_CRM_Business_Profile::flush_cache();
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_CRM_Business_Profile::OPTION );
		delete_option( WP_MCP_AI_CRM_Audit::OPTION_KEY );
		WP_MCP_AI_CRM_Business_Profile::flush_cache();
		parent::tearDown();
	}

	/**
	 * Defaults contain the schema and meta.
	 */
	public function test_defaults_complete() {
		$defaults = WP_MCP_AI_CRM_Business_Profile::defaults();

		$this->assertSame( 'default', $defaults['slug'] );
		$this->assertSame( WP_MCP_AI_CRM_Business_Profile::SCHEMA_VERSION, $defaults['schema_version'] );
		$this->assertArrayHasKey( 'business_name', $defaults );
		$this->assertArrayHasKey( 'sender_email', $defaults );
		$this->assertArrayHasKey( 'require_demand_signal', $defaults );
		$this->assertTrue( $defaults['require_demand_signal'] );
		$this->assertSame( 14, $defaults['evidence_ttl_days'] );
	}

	/**
	 * Save round-trips and normalises lists.
	 */
	public function test_save_round_trip() {
		$saved = WP_MCP_AI_CRM_Business_Profile::save(
			'default',
			array(
				'business_name' => 'Acme Studio',
				'services'      => "Design\nSEO\nDesign",
				'sender_email'  => 'hello@acme.test',
				'booking_url'   => 'https://acme.test/book',
			)
		);

		$this->assertIsArray( $saved );
		$this->assertSame( 'Acme Studio', $saved['business_name'] );
		$this->assertSame( array( 'Design', 'SEO' ), $saved['services'] );
		$this->assertSame( 'hello@acme.test', $saved['sender_email'] );
		$this->assertNotEmpty( $saved['updated_at'] );
	}

	/**
	 * Unknown keys are rejected.
	 */
	public function test_unknown_key_rejected() {
		$result = WP_MCP_AI_CRM_Business_Profile::save( 'default', array( 'nope' => 'x' ) );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_invalid_profile_field', $result->get_error_code() );
	}

	/**
	 * Invalid email is rejected.
	 */
	public function test_invalid_email_rejected() {
		$result = WP_MCP_AI_CRM_Business_Profile::save( 'default', array( 'sender_email' => 'not-an-email' ) );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_invalid_profile_email', $result->get_error_code() );
	}

	/**
	 * Invalid URL is rejected.
	 */
	public function test_invalid_url_rejected() {
		$result = WP_MCP_AI_CRM_Business_Profile::save( 'default', array( 'booking_url' => 'javascript:alert(1)' ) );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_invalid_profile_url', $result->get_error_code() );
	}

	/**
	 * List caps are enforced.
	 */
	public function test_list_caps() {
		$items = array();
		for ( $i = 0; $i < 150; $i++ ) {
			$items[] = 'item-' . $i . '-' . str_repeat( 'x', 100 );
		}

		$saved = WP_MCP_AI_CRM_Business_Profile::save( 'default', array( 'services' => $items ) );

		$this->assertIsArray( $saved );
		$this->assertCount( WP_MCP_AI_CRM_Business_Profile::MAX_LIST_ITEMS, $saved['services'] );
		$this->assertLessThanOrEqual( WP_MCP_AI_CRM_Business_Profile::MAX_ITEM_LENGTH, mb_strlen( $saved['services'][0] ) );
	}

	/**
	 * Health flags a sender-domain mismatch and a missing address.
	 */
	public function test_profile_health_warns() {
		$saved = WP_MCP_AI_CRM_Business_Profile::save(
			'default',
			array(
				'sender_email' => 'hello@other.test',
			)
		);

		$health = WP_MCP_AI_CRM_Business_Profile::profile_health( $saved );

		$this->assertFalse( $health['sender_domain_matches_site'] );
		$this->assertFalse( $health['postal_address_present'] );
		$this->assertNotEmpty( $health['warnings'] );
	}

	/**
	 * Save stamps the actor and the changed keys.
	 */
	public function test_save_stamps_actor_and_changes() {
		$user_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$saved = WP_MCP_AI_CRM_Business_Profile::save( 'default', array( 'business_name' => 'Acme' ) );

		$this->assertSame( $user_id, $saved['updated_by'] );
		$this->assertContains( 'business_name', WP_MCP_AI_CRM_Business_Profile::get_last_changed() );
	}

	/**
	 * Missing slugs resolve to defaults; has() is false.
	 */
	public function test_missing_slug_defaults() {
		$this->assertFalse( WP_MCP_AI_CRM_Business_Profile::has( 'nope' ) );
		$this->assertSame( '', WP_MCP_AI_CRM_Business_Profile::get( 'nope' )['business_name'] );
	}
}
