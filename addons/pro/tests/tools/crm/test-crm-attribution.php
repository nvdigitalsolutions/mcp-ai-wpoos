<?php
/**
 * Tests for CRM first/last-touch attribution (Proposal 194, P0-D).
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * Attribution capture and read tests.
 */
class Test_CRM_Attribution extends WP_UnitTestCase {

	/**
	 * Lead id.
	 *
	 * @var int
	 */
	private $lead_id;

	/**
	 * Admin user id.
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

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/attribution/class-wp-mcp-ai-crm-attribution.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/attribution/class-wp-mcp-ai-tool-get-crm-attribution.php';

		update_option( 'wp_mcp_ai_settings', array( 'enable_crm_toolkit' => true ) );

		$this->admin_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$this->lead_id  = $this->factory->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
				'post_title'  => 'Jane Smith',
			)
		);

		$_SERVER['HTTP_HOST']    = 'example.test';
		$_SERVER['REQUEST_URI']  = '/pricing?utm_source=linkedin';
		$_SERVER['HTTP_REFERER'] = 'https://www.linkedin.com/feed/';
		$_GET['utm_source']      = 'linkedin';
		$_GET['utm_campaign']    = 'q1';
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		unset( $_SERVER['HTTP_HOST'], $_SERVER['REQUEST_URI'], $_SERVER['HTTP_REFERER'] );
		unset( $_GET['utm_source'], $_GET['utm_campaign'], $_GET['gclid'] );
		parent::tearDown();
	}

	/**
	 * The first capture writes both touches.
	 */
	public function test_it_captures_first_and_last_touch() {
		$this->assertTrue( WP_MCP_AI_CRM_Attribution::capture_from_request( $this->lead_id ) );

		$attribution = WP_MCP_AI_CRM_Attribution::get( $this->lead_id );

		$this->assertSame( 'linkedin', $attribution['first']['utm_source'] );
		$this->assertSame( 'q1', $attribution['first']['utm_campaign'] );
		$this->assertSame( 'linkedin', $attribution['last']['utm_source'] );
		$this->assertSame( 'http://example.test/pricing?utm_source=linkedin', $attribution['first']['landing_url'] );
		$this->assertSame( 'https://www.linkedin.com/feed/', $attribution['first']['referrer'] );
	}

	/**
	 * A second visit replaces only the last touch.
	 */
	public function test_the_first_touch_is_immutable_and_the_last_is_replaced() {
		WP_MCP_AI_CRM_Attribution::capture_from_request( $this->lead_id );

		$_GET['utm_source'] = 'google';
		$_GET['gclid']      = 'abc123';

		$this->assertTrue( WP_MCP_AI_CRM_Attribution::capture_from_request( $this->lead_id ) );

		$attribution = WP_MCP_AI_CRM_Attribution::get( $this->lead_id );

		$this->assertSame( 'linkedin', $attribution['first']['utm_source'] );
		$this->assertSame( 'google', $attribution['last']['utm_source'] );
		$this->assertSame( 'abc123', $attribution['last']['gclid'] );
	}

	/**
	 * An empty request is not stored as attribution.
	 */
	public function test_it_does_not_store_an_empty_touch() {
		$_GET                    = array();
		$_POST                   = array();
		$_SERVER['HTTP_REFERER'] = '';

		$this->assertFalse( WP_MCP_AI_CRM_Attribution::capture_from_request( $this->lead_id ) );

		$attribution = WP_MCP_AI_CRM_Attribution::get( $this->lead_id );

		$this->assertNull( $attribution['first'] );
		$this->assertNull( $attribution['last'] );
	}

	/**
	 * The read tool returns the stored pair.
	 */
	public function test_the_read_tool_returns_the_pair() {
		WP_MCP_AI_CRM_Attribution::capture_from_request( $this->lead_id );

		$tool   = new WP_MCP_AI_Tool_Get_Crm_Attribution();
		$result = $tool->execute(
			array( 'contact_id' => $this->lead_id ),
			array( 'user_id' => $this->admin_id )
		);

		$this->assertTrue( $result['success'] );
		$this->assertSame( $this->lead_id, $result['data']['contact_id'] );
		$this->assertSame( 'linkedin', $result['data']['first']['utm_source'] );
		$this->assertSame( 'linkedin', $result['data']['last']['utm_source'] );
	}

	/**
	 * A contact id is required by the read tool.
	 */
	public function test_the_read_tool_requires_a_contact() {
		$tool   = new WP_MCP_AI_Tool_Get_Crm_Attribution();
		$result = $tool->execute( array( 'contact_id' => 0 ), array( 'user_id' => $this->admin_id ) );

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_contact', $result->get_error_code() );
	}
}
