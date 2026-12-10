<?php
/**
 * Tests for the CRM Contact 360 endpoints (timeline, attribution, deals).
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * Contact 360 REST surface.
 */
class Test_CRM_Contact_360 extends WP_UnitTestCase {

	/**
	 * Controller.
	 *
	 * @var WP_MCP_AI_CRM_REST_Controller
	 */
	private $controller;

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

		require_once WP_MCP_AI_PRO_PATH . 'includes/rest/class-wp-mcp-ai-crm-rest-controller.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-pipeline-stages.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-stage-history.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/timeline/class-wp-mcp-ai-crm-timeline-sources.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/timeline/class-wp-mcp-ai-tool-get-contact-timeline.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/attribution/class-wp-mcp-ai-crm-attribution.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/attribution/class-wp-mcp-ai-tool-get-crm-attribution.php';

		foreach ( array( 'mcp_ai_lead', 'mcp_ai_deal', 'mcp_ai_crm_activity' ) as $post_type ) {
			if ( ! post_type_exists( $post_type ) ) {
				register_post_type( $post_type, array( 'public' => false ) );
			}
		}

		update_option(
			'wp_mcp_ai_settings',
			array_merge(
				(array) get_option( 'wp_mcp_ai_settings', array() ),
				array( 'enable_crm_toolkit' => 1 )
			)
		);

		$this->admin_id   = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$this->controller = WP_MCP_AI_CRM_REST_Controller::get_instance();

		wp_set_current_user( $this->admin_id );
	}

	/**
	 * Create a lead.
	 *
	 * @return int
	 */
	private function make_lead() {
		return $this->factory->post->create(
			array(
				'post_type'   => 'mcp_ai_lead',
				'post_status' => 'publish',
				'post_title'  => 'Amina Yusuf',
			)
		);
	}

	/**
	 * Create an activity.
	 *
	 * @param int    $lead_id Lead id.
	 * @param string $title   Title.
	 * @param string $type    Activity type.
	 * @param string $date    Local post date.
	 * @return int
	 */
	private function make_activity( $lead_id, $title, $type, $date ) {
		$id = $this->factory->post->create(
			array(
				'post_type'    => 'mcp_ai_crm_activity',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => 'Notes about the interaction.',
				'post_date'    => $date,
			)
		);

		update_post_meta( $id, '_activity_contact_id', $lead_id );
		update_post_meta( $id, 'activity_type', $type );

		return $id;
	}

	/**
	 * Create a deal with meta.
	 *
	 * @param int   $lead_id Lead id.
	 * @param array $meta    Meta.
	 * @return int
	 */
	private function make_deal( $lead_id, array $meta = array() ) {
		$id = $this->factory->post->create(
			array(
				'post_type'   => 'mcp_ai_deal',
				'post_status' => 'publish',
				'post_title'  => 'Big deal',
			)
		);

		update_post_meta( $id, 'lead_id', $lead_id );

		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}

		return $id;
	}

	/**
	 * Build a contact sub-resource request.
	 *
	 * @param int   $id     Contact id.
	 * @param array $params Extra params.
	 * @return WP_REST_Request
	 */
	private function contact_request( $id, array $params = array() ) {
		$request = new WP_REST_Request( 'GET', '/mcp-ai-pro/v1/crm/contacts/' . $id );

		$request->set_param( 'id', $id );

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return $request;
	}

	/**
	 * The timeline merges activity and stage entries newest first.
	 */
	public function test_timeline_merges_activity_and_stage_entries_newest_first() {
		$lead = $this->make_lead();

		$this->make_activity( $lead, 'Discovery call', 'call', '2026-01-01 10:00:00' );

		$this->make_deal(
			$lead,
			array(
				'stage_history' => array(
					array(
						'from'   => 'prospecting',
						'to'     => 'proposal',
						'at'     => '2026-01-02T00:00:00Z',
						'source' => 'manual',
					),
				),
			)
		);

		$data = $this->controller->get_contact_timeline( $this->contact_request( $lead, array( 'limit' => 10 ) ) )->get_data();

		$this->assertCount( 2, $data['entries'] );
		$this->assertSame( 'stage', $data['entries'][0]['type'] );
		$this->assertSame( 'call', $data['entries'][1]['type'] );
		$this->assertSame( $lead, $data['contact_id'] );
		$this->assertArrayHasKey( 'next_cursor', $data );
	}

	/**
	 * The timeline filters entries by type.
	 */
	public function test_timeline_filters_by_type() {
		$lead = $this->make_lead();

		$this->make_activity( $lead, 'Discovery call', 'call', '2026-01-01 10:00:00' );

		$this->make_deal(
			$lead,
			array(
				'stage_history' => array(
					array(
						'from'   => 'prospecting',
						'to'     => 'proposal',
						'at'     => '2026-01-02T00:00:00Z',
						'source' => 'manual',
					),
				),
			)
		);

		$data = $this->controller->get_contact_timeline(
			$this->contact_request( $lead, array( 'types' => 'stage' ) )
		)->get_data();

		$this->assertCount( 1, $data['entries'] );
		$this->assertSame( 'stage', $data['entries'][0]['type'] );
	}

	/**
	 * Attribution returns the first and last touch.
	 */
	public function test_attribution_returns_first_and_last_touch() {
		$lead = $this->make_lead();

		$captured = WP_MCP_AI_CRM_Attribution::capture(
			$lead,
			array(
				'landing_url'  => 'https://site.test/landing',
				'utm_source'   => 'newsletter',
				'utm_medium'   => 'email',
				'utm_campaign' => 'spring',
			),
			'2026-01-01T00:00:00Z'
		);

		$this->assertTrue( $captured );

		$data = $this->controller->get_contact_attribution( $this->contact_request( $lead ) )->get_data();

		$this->assertSame( $lead, $data['contact_id'] );
		$this->assertSame( 'newsletter', $data['first']['utm_source'] );
		$this->assertSame( 'spring', $data['last']['utm_campaign'] );
	}

	/**
	 * Deals lists only the deals linked to the contact.
	 */
	public function test_contact_deals_lists_only_linked_deals() {
		$lead       = $this->make_lead();
		$other      = $this->make_lead();
		$direct     = $this->make_deal( $lead );
		$underscore = $this->factory->post->create(
			array(
				'post_type'   => 'mcp_ai_deal',
				'post_status' => 'publish',
				'post_title'  => 'Underscore deal',
			)
		);
		update_post_meta( $underscore, '_lead_id', $lead );
		$unrelated = $this->make_deal( $other );

		$data = $this->controller->get_contact_deals( $this->contact_request( $lead ) )->get_data();

		$ids = wp_list_pluck( $data['items'], 'id' );
		sort( $ids );

		$expected = array( $direct, $underscore );
		sort( $expected );

		$this->assertSame( $expected, $ids );
		$this->assertSame( 2, $data['total'] );
		$this->assertNotContains( $unrelated, $ids );
	}

	/**
	 * An unknown contact returns not_found.
	 */
	public function test_missing_contact_is_not_found() {
		$result = $this->controller->get_contact_timeline( $this->contact_request( 999 ) );

		$this->assertWPError( $result );
		$this->assertSame( 'not_found', $result->get_error_code() );
	}
}
