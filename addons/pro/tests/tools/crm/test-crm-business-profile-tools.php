<?php
/**
 * Business profile tool contract tests.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * Business profile tools.
 */
class Test_CRM_Business_Profile_Tools extends WP_UnitTestCase {

	/**
	 * Admin user ID.
	 *
	 * @var int
	 */
	private $admin_id;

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
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/profile/class-wp-mcp-ai-tool-get-business-profile.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/profile/class-wp-mcp-ai-tool-update-business-profile.php';

		$this->admin_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_id );

		update_option( 'wp_mcp_ai_settings', array( 'enable_crm_toolkit' => 1 ) );
		delete_option( WP_MCP_AI_CRM_Business_Profile::OPTION );
		WP_MCP_AI_CRM_Business_Profile::flush_cache();
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_CRM_Business_Profile::OPTION );
		delete_option( 'wp_mcp_ai_settings' );
		WP_MCP_AI_CRM_Business_Profile::flush_cache();
		parent::tearDown();
	}

	/**
	 * Unknown slug returns a 404 error.
	 */
	public function test_get_unknown_slug() {
		$tool   = new WP_MCP_AI_Tool_Get_Business_Profile();
		$result = $tool->execute( array( 'profile_slug' => 'nope' ), array( 'user_id' => $this->admin_id ) );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_profile_not_found', $result->get_error_code() );
	}

	/**
	 * Get returns the saved profile, hints and health.
	 */
	public function test_get_returns_profile() {
		WP_MCP_AI_CRM_Business_Profile::save(
			'default',
			array(
				'business_name'    => 'Acme',
				'services'         => array( 'SEO' ),
				'target_locations' => array( 'London' ),
			)
		);

		$tool   = new WP_MCP_AI_Tool_Get_Business_Profile();
		$result = $tool->execute( array(), array( 'user_id' => $this->admin_id ) );

		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertSame( 'Acme', $result['profile']['business_name'] );
		$this->assertArrayHasKey( 'queries', $result['discovery_hints'] );
		$this->assertArrayHasKey( 'warnings', $result['profile_health'] );
	}

	/**
	 * Partial update preserves untouched fields.
	 */
	public function test_update_partial_preserves_fields() {
		WP_MCP_AI_CRM_Business_Profile::save( 'default', array( 'business_name' => 'Acme' ) );

		$tool   = new WP_MCP_AI_Tool_Update_Business_Profile();
		$result = $tool->execute(
			array( 'fields' => array( 'sender_email' => 'hello@acme.test' ) ),
			array( 'user_id' => $this->admin_id )
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'Acme', $result['profile']['business_name'] );
		$this->assertSame( 'hello@acme.test', $result['profile']['sender_email'] );
		$this->assertContains( 'sender_email', $result['changed'] );
	}

	/**
	 * Update requires manage_options.
	 */
	public function test_update_requires_manage_options() {
		$subscriber = $this->factory->user->create( array( 'role' => 'subscriber' ) );

		$tool   = new WP_MCP_AI_Tool_Update_Business_Profile();
		$result = $tool->execute( array( 'fields' => array( 'business_name' => 'X' ) ), array( 'user_id' => $subscriber ) );

		$this->assertWPError( $result );
		$this->assertSame( 'forbidden', $result->get_error_code() );
	}

	/**
	 * Tools are unavailable when the CRM toggle is off.
	 */
	public function test_tools_unavailable_when_toggle_off() {
		update_option( 'wp_mcp_ai_settings', array() );

		$this->assertFalse( WP_MCP_AI_Tool_Get_Business_Profile::is_available() );
		$this->assertFalse( WP_MCP_AI_Tool_Update_Business_Profile::is_available() );
	}
}
