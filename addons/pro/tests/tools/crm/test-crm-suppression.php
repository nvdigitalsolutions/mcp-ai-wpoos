<?php
/**
 * Suppression status tests.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * Suppression status tests.
 */
class Test_CRM_Suppression extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon is not loaded.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-engine.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-consent.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-suppression.php';

		delete_option( WP_MCP_AI_CRM_Suppression::DNC_OPTION );
		delete_option( WP_MCP_AI_CRM_Suppression::INIT_OPTION );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_CRM_Suppression::DNC_OPTION );
		delete_option( WP_MCP_AI_CRM_Suppression::INIT_OPTION );
		parent::tearDown();
	}

	/**
	 * A fresh install initialises an empty store and is clear.
	 */
	public function test_fresh_install_is_clear() {
		$this->assertSame( 'clear', WP_MCP_AI_CRM_Suppression::status( 'someone@acme.test', 'email' ) );
		$this->assertSame( array(), get_option( WP_MCP_AI_CRM_Suppression::DNC_OPTION ) );
		$this->assertSame( 1, (int) get_option( WP_MCP_AI_CRM_Suppression::INIT_OPTION ) );
	}

	/**
	 * A missing store after initialisation is unknown.
	 */
	public function test_missing_store_after_init_is_unknown() {
		update_option( WP_MCP_AI_CRM_Suppression::INIT_OPTION, 1, false );

		$this->assertSame( 'unknown', WP_MCP_AI_CRM_Suppression::status( 'someone@acme.test', 'email' ) );
	}

	/**
	 * A corrupt store is unknown.
	 */
	public function test_corrupt_store_is_unknown() {
		update_option( WP_MCP_AI_CRM_Suppression::DNC_OPTION, 'not-an-array', false );
		update_option( WP_MCP_AI_CRM_Suppression::INIT_OPTION, 1, false );

		$this->assertSame( 'unknown', WP_MCP_AI_CRM_Suppression::status( 'someone@acme.test', 'email' ) );
	}

	/**
	 * A DNC entry is suppressed.
	 */
	public function test_dnc_match_is_suppressed() {
		update_option(
			WP_MCP_AI_CRM_Suppression::DNC_OPTION,
			array( 'blocked@acme.test' => array( 'email' ) ),
			false
		);
		update_option( WP_MCP_AI_CRM_Suppression::INIT_OPTION, 1, false );

		$this->assertSame( 'suppressed', WP_MCP_AI_CRM_Suppression::status( 'blocked@acme.test', 'email' ) );
		$this->assertSame( 'clear', WP_MCP_AI_CRM_Suppression::status( 'blocked@acme.test', 'sms' ) );
	}

	/**
	 * A filter can override the status.
	 */
	public function test_filter_override() {
		$filter = function () {
			return 'unknown';
		};
		add_filter( 'wp_mcp_ai_crm_suppression_status', $filter );

		$this->assertSame( 'unknown', WP_MCP_AI_CRM_Suppression::status( 'someone@acme.test', 'email' ) );

		remove_filter( 'wp_mcp_ai_crm_suppression_status', $filter );
	}

	/**
	 * A revoked consent record is suppressed.
	 */
	public function test_revoked_consent_is_suppressed() {
		$lead_id = $this->factory->post->create(
			array(
				'post_type'   => 'mcp_ai_lead',
				'post_status' => 'publish',
				'post_title'  => 'Jane',
			)
		);

		WP_MCP_AI_CRM_Consent::record( $lead_id, 'email', 'legitimate_interest', 'test' );
		WP_MCP_AI_CRM_Consent::revoke( $lead_id, 'email' );

		$this->assertSame( 'suppressed', WP_MCP_AI_CRM_Suppression::status( 'jane@acme.test', 'email', $lead_id ) );
	}
}
