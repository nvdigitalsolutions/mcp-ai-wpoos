<?php
/**
 * Tests for the CRM segment and campaign REST wrappers.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * Segment/campaign save, preview, transition and capabilities.
 */
class Test_CRM_Campaigns_REST extends WP_UnitTestCase {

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
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/campaigns/class-wp-mcp-ai-crm-segment-store.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/campaigns/class-wp-mcp-ai-crm-campaign-store.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/campaigns/class-wp-mcp-ai-crm-campaign-runner.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/campaigns/class-wp-mcp-ai-tool-manage-crm-segment.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/campaigns/class-wp-mcp-ai-tool-manage-crm-campaign.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/campaigns/class-wp-mcp-ai-tool-get-crm-campaign-performance.php';

		foreach ( array( 'mcp_ai_lead', 'mcp_ai_deal', 'mcp_ai_crm_campaign' ) as $post_type ) {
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
	 * Build a request.
	 *
	 * @param string $method HTTP method.
	 * @param string $path   Route path suffix.
	 * @param array  $params Params.
	 * @return WP_REST_Request
	 */
	private function request( $method, $path, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/mcp-ai-pro/v1' . $path );

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return $request;
	}

	/**
	 * Save a segment and return its id.
	 *
	 * @return string
	 */
	private function save_segment() {
		$response = $this->controller->save_segment(
			$this->request(
				'POST',
				'/crm/segments',
				array(
					'name'        => 'VIP customers',
					'description' => 'Everyone with customer lifecycle.',
					'match'       => 'all',
					'conditions'  => array(
						array(
							'field'    => 'lifecycle_stage',
							'operator' => 'equals',
							'value'    => 'customer',
						),
					),
				)
			)
		);

		$this->assertNotWPError( $response );
		$data = $response->get_data();

		$this->assertTrue( $data['success'] );
		$this->assertNotEmpty( $data['data']['segment']['id'] );

		return $data['data']['segment']['id'];
	}

	/**
	 * A saved segment round-trips through get and list.
	 */
	public function test_saving_a_segment_round_trips_through_get_and_list() {
		$id = $this->save_segment();

		$get = $this->controller->get_segment(
			$this->request( 'GET', '/crm/segments/' . $id, array( 'id' => $id ) )
		)->get_data();

		$this->assertSame( $id, $get['data']['segment']['id'] );
		$this->assertSame( 'VIP customers', $get['data']['segment']['name'] );

		$list = $this->controller->get_segments(
			$this->request(
				'GET',
				'/crm/segments',
				array(
					'limit'  => 50,
					'offset' => 0,
				)
			)
		)->get_data();

		$this->assertTrue( $list['success'] );
		$this->assertNotEmpty( $list['data']['items'] );
	}

	/**
	 * A segment without conditions is refused.
	 */
	public function test_a_segment_without_conditions_is_refused() {
		$result = $this->controller->save_segment(
			$this->request(
				'POST',
				'/crm/segments',
				array(
					'name'       => 'Everyone',
					'conditions' => array(),
				)
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'validation_failed', $result->get_error_code() );
	}

	/**
	 * A preview always reports scanned, truncated and count.
	 */
	public function test_preview_always_reports_scanned_and_truncated() {
		$id = $this->save_segment();

		$data = $this->controller->preview_segment(
			$this->request(
				'GET',
				'/crm/segments/' . $id . '/preview',
				array(
					'id'       => $id,
					'limit'    => 10,
					'max_scan' => 2000,
				)
			)
		)->get_data();

		$this->assertArrayHasKey( 'scanned', $data['data'] );
		$this->assertArrayHasKey( 'truncated', $data['data'] );
		$this->assertArrayHasKey( 'count', $data['data'] );
	}

	/**
	 * A saved campaign can be scheduled.
	 */
	public function test_saving_a_campaign_and_scheduling_it() {
		$segment_id = $this->save_segment();

		$save = $this->controller->save_campaign(
			$this->request(
				'POST',
				'/crm/campaigns',
				array(
					'name'       => 'Spring reactivation',
					'segment_id' => $segment_id,
					'channels'   => array( 'email' ),
					'subject'    => 'We miss you',
					'body'       => 'Here is 10% off.',
				)
			)
		);

		$this->assertNotWPError( $save );
		$saved = $save->get_data();

		$this->assertTrue( $saved['success'] );
		$id = $saved['data']['campaign']['id'];
		$this->assertNotEmpty( $id );

		$transition = $this->controller->transition_campaign(
			$this->request(
				'POST',
				'/crm/campaigns/' . $id . '/transition',
				array(
					'id' => $id,
					'to' => 'scheduled',
				)
			)
		)->get_data();

		$this->assertTrue( $transition['success'] );
		$this->assertSame( 'scheduled', $transition['data']['campaign']['status'] );
	}

	/**
	 * A transition to a non-adjacent state is refused.
	 */
	public function test_an_illegal_transition_is_refused() {
		$segment_id = $this->save_segment();

		$save = $this->controller->save_campaign(
			$this->request(
				'POST',
				'/crm/campaigns',
				array(
					'name'       => 'Draft campaign',
					'segment_id' => $segment_id,
					'channels'   => array( 'email' ),
				)
			)
		)->get_data();

		$id = $save['data']['campaign']['id'];

		$result = $this->controller->transition_campaign(
			$this->request(
				'POST',
				'/crm/campaigns/' . $id . '/transition',
				array(
					'id' => $id,
					'to' => 'completed',
				)
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'validation_failed', $result->get_error_code() );
		$this->assertSame( 422, $result->get_error_data()['status'] );
	}

	/**
	 * Capabilities report the runner and scheduling.
	 */
	public function test_capabilities_report_the_runner() {
		$data = $this->controller->get_campaign_capabilities()->get_data();

		$this->assertTrue( $data['runner'] );
		$this->assertTrue( $data['scheduling'] );
		$this->assertSame( '', $data['reason'] );
	}

	/**
	 * Performance returns the campaign and a success envelope.
	 */
	public function test_performance_returns_a_success_envelope() {
		$segment_id = $this->save_segment();

		$save = $this->controller->save_campaign(
			$this->request(
				'POST',
				'/crm/campaigns',
				array(
					'name'       => 'Performance campaign',
					'segment_id' => $segment_id,
					'channels'   => array( 'email' ),
				)
			)
		)->get_data();

		$id = $save['data']['campaign']['id'];

		$data = $this->controller->get_campaign_performance(
			$this->request(
				'GET',
				'/crm/campaigns/' . $id . '/performance',
				array(
					'id'               => $id,
					'include_snapshot' => true,
				)
			)
		)->get_data();

		$this->assertTrue( $data['success'] );
		$this->assertArrayHasKey( 'campaign', $data['data'] );
	}
}
