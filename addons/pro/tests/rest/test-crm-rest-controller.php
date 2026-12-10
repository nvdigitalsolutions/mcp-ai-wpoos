<?php
/**
 * Tests for the CRM REST controller's console shapes.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * Contact/company/deal hydration and the pipeline stage write.
 */
class Test_CRM_REST_Controller extends WP_UnitTestCase {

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
		require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-toolkit-data-store-factory.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/deals/class-wp-mcp-ai-tool-move-deal-stage.php';

		foreach ( array( 'mcp_ai_lead', 'mcp_ai_deal', 'mcp_ai_company' ) as $post_type ) {
			if ( ! post_type_exists( $post_type ) ) {
				register_post_type( $post_type, array( 'public' => false ) );
			}
		}

		$this->admin_id   = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$this->controller = WP_MCP_AI_CRM_REST_Controller::get_instance();

		wp_set_current_user( $this->admin_id );
	}

	/**
	 * Create a post with meta.
	 *
	 * @param string $post_type Post type.
	 * @param string $title     Title.
	 * @param array  $meta      Meta.
	 * @param string $status    Status.
	 * @return int
	 */
	private function make( $post_type, $title, array $meta = array(), $status = 'publish' ) {
		$id = $this->factory->post->create(
			array(
				'post_type'   => $post_type,
				'post_status' => $status,
				'post_title'  => $title,
			)
		);

		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}

		return $id;
	}

	/**
	 * A collection request with the route defaults.
	 *
	 * @param array $params Extra params.
	 * @return WP_REST_Request
	 */
	private function request( array $params = array() ) {
		$request = new WP_REST_Request( 'GET', '/mcp-ai-pro/v1/crm' );

		foreach ( array_merge(
			array(
				'page'     => 1,
				'per_page' => 20,
				'orderby'  => 'date',
				'order'    => 'desc',
			),
			$params
		) as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return $request;
	}

	/**
	 * The contact list hydrates scores and includes drafts.
	 */
	public function test_contact_list_hydrates_scores_and_includes_drafts() {
		$this->make(
			'mcp_ai_lead',
			'Published lead',
			array(
				'email'           => 'a@example.test',
				'lead_status'     => 'working',
				'lifecycle_stage' => 'lead',
				'lead_score'      => 72,
				'tags'            => 'vip, newsletter',
			)
		);
		$this->make( 'mcp_ai_lead', 'Draft lead', array( 'email' => 'b@example.test' ), 'draft' );

		$response = $this->controller->get_contacts( $this->request() );
		$data     = $response->get_data();

		$this->assertSame( 2, $data['total'] );

		$by_name = array();
		foreach ( $data['items'] as $item ) {
			$by_name[ $item['full_name'] ] = $item;
		}

		$this->assertSame( 'working', $by_name['Published lead']['stage'] );
		$this->assertSame( 'lead', $by_name['Published lead']['lifecycle_stage'] );
		$this->assertSame( 72.0, $by_name['Published lead']['lead_score'] );
		$this->assertSame( array( 'vip', 'newsletter' ), $by_name['Published lead']['tags'] );
	}

	/**
	 * Deal hydration falls back to underscore meta.
	 */
	public function test_deal_hydration_falls_back_to_underscore_meta() {
		$lead_id = $this->make( 'mcp_ai_lead', 'Lead' );

		$this->make(
			'mcp_ai_deal',
			'Big deal',
			array(
				'_deal_amount'      => 1200,
				'_deal_currency'    => 'EUR',
				'_deal_stage'       => 'proposal',
				'_deal_probability' => 0.6,
				'_lead_id'          => $lead_id,
			)
		);

		$response = $this->controller->get_deals( $this->request() );
		$item     = $response->get_data()['items'][0];

		$this->assertSame( 1200.0, $item['amount'] );
		$this->assertSame( 'EUR', $item['currency'] );
		$this->assertSame( 'proposal', $item['stage'] );
		$this->assertSame( 0.6, $item['probability'] );
		$this->assertSame( $lead_id, $item['lead_id'] );
		$this->assertSame( $lead_id, $item['contact_id'] );
	}

	/**
	 * The company list and the single-company route.
	 */
	public function test_company_list_and_single() {
		$id = $this->make(
			'mcp_ai_company',
			'Acme',
			array(
				'_company_website'       => 'https://acme.test',
				'_company_industry'      => 'manufacturing',
				'_company_contacts'      => array( 1, 2, 3 ),
				'_company_target_status' => 'target',
			)
		);

		$list = $this->controller->get_companies( $this->request() )->get_data();
		$this->assertSame( 1, $list['total'] );
		$this->assertSame( 'Acme', $list['items'][0]['name'] );
		$this->assertSame( 'https://acme.test', $list['items'][0]['website'] );
		$this->assertSame( 'manufacturing', $list['items'][0]['industry'] );
		$this->assertSame( 3, $list['items'][0]['contact_count'] );

		$request = new WP_REST_Request( 'GET', '/mcp-ai-pro/v1/crm/companies/' . $id );
		$request->set_param( 'id', $id );

		$single = $this->controller->get_company( $request )->get_data();
		$this->assertSame( $id, $single['id'] );
		$this->assertSame( 'target', $single['target_status'] );
	}

	/**
	 * An unknown company returns not_found.
	 */
	public function test_a_missing_company_is_not_found() {
		$request = new WP_REST_Request( 'GET', '/mcp-ai-pro/v1/crm/companies/999' );
		$request->set_param( 'id', 999 );

		$result = $this->controller->get_company( $request );

		$this->assertWPError( $result );
		$this->assertSame( 'not_found', $result->get_error_code() );
	}

	/**
	 * A stage move updates the meta and the history.
	 */
	public function test_stage_move_updates_meta_and_history() {
		$deal_id = $this->make(
			'mcp_ai_deal',
			'Move me',
			array(
				'deal_stage'  => 'prospecting',
				'_deal_stage' => 'prospecting',
			)
		);

		$request = new WP_REST_Request( 'POST', '/mcp-ai-pro/v1/crm/deals/' . $deal_id . '/stage' );
		$request->set_param( 'id', $deal_id );
		$request->set_param( 'stage', 'proposal' );

		$response = $this->controller->update_deal_stage( $request );
		$data     = $response->get_data();

		$this->assertSame( 'proposal', $data['stage'] );
		$this->assertSame( 'proposal', get_post_meta( $deal_id, 'pipeline_stage', true ) );
		$this->assertSame( 'proposal', get_post_meta( $deal_id, 'deal_stage', true ) );
		$this->assertSame( 'proposal', get_post_meta( $deal_id, '_deal_stage', true ) );

		$history = WP_MCP_AI_CRM_Stage_History::get_history( $deal_id );
		$last    = end( $history );

		$this->assertSame( 'prospecting', $last['from'] );
		$this->assertSame( 'proposal', $last['to'] );
		$this->assertSame( 'manual', $last['source'] );
	}

	/**
	 * Moving to the current stage is an idempotent success.
	 */
	public function test_moving_to_the_current_stage_is_an_idempotent_success() {
		$deal_id = $this->make(
			'mcp_ai_deal',
			'Stay put',
			array(
				'pipeline_stage' => 'proposal',
				'deal_stage'     => 'proposal',
			)
		);

		$request = new WP_REST_Request( 'POST', '/mcp-ai-pro/v1/crm/deals/' . $deal_id . '/stage' );
		$request->set_param( 'id', $deal_id );
		$request->set_param( 'stage', 'proposal' );

		$response = $this->controller->update_deal_stage( $request );

		$this->assertSame( 'proposal', $response->get_data()['stage'] );
		$this->assertCount( 0, WP_MCP_AI_CRM_Stage_History::get_history( $deal_id ) );
	}

	/**
	 * An unknown stage is rejected.
	 */
	public function test_an_invalid_stage_is_rejected() {
		$deal_id = $this->make( 'mcp_ai_deal', 'Bad move', array( 'deal_stage' => 'prospecting' ) );

		$request = new WP_REST_Request( 'POST', '/mcp-ai-pro/v1/crm/deals/' . $deal_id . '/stage' );
		$request->set_param( 'id', $deal_id );
		$request->set_param( 'stage', 'teleported' );

		$result = $this->controller->update_deal_stage( $request );

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_stage', $result->get_error_code() );
		$this->assertSame( 'prospecting', get_post_meta( $deal_id, 'deal_stage', true ) );
	}

	/**
	 * An unknown deal returns not_found.
	 */
	public function test_a_missing_deal_is_not_found() {
		$request = new WP_REST_Request( 'POST', '/mcp-ai-pro/v1/crm/deals/999/stage' );
		$request->set_param( 'id', 999 );
		$request->set_param( 'stage', 'proposal' );

		$result = $this->controller->update_deal_stage( $request );

		$this->assertWPError( $result );
		$this->assertSame( 'not_found', $result->get_error_code() );
	}

	/**
	 * A subscriber is denied.
	 */
	public function test_a_subscriber_is_denied() {
		$subscriber = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );

		$result = $this->controller->check_permission();

		$this->assertWPError( $result );
		$this->assertSame( 'rest_forbidden', $result->get_error_code() );
	}
}
