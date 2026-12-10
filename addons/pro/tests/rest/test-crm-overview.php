<?php
/**
 * Tests for the CRM overview aggregate and the filtered deal views.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * Overview cards reconcile with the lists they deep-link to.
 */
class Test_CRM_Overview extends WP_UnitTestCase {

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
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/campaigns/class-wp-mcp-ai-crm-campaign-store.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-message-log.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-inbox.php';

		update_option( 'wp_mcp_ai_settings', array( 'enable_crm_toolkit' => true ) );

		foreach ( array( 'mcp_ai_lead', 'mcp_ai_deal', 'mcp_ai_crm_activity' ) as $post_type ) {
			if ( ! post_type_exists( $post_type ) ) {
				register_post_type( $post_type, array( 'public' => false ) );
			}
		}

		WP_MCP_AI_CRM_Campaign_Store::register_post_type();
		WP_MCP_AI_CRM_Message_Log::register_post_type();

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
	 * @param string $content   Body.
	 * @return int
	 */
	private function make( $post_type, $title, array $meta = array(), $content = '' ) {
		$id = $this->factory->post->create(
			array(
				'post_type'    => $post_type,
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => $content,
			)
		);

		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}

		return $id;
	}

	/**
	 * The overview request.
	 *
	 * @param array $params Query params.
	 * @return WP_REST_Request
	 */
	private function overview_request( array $params = array() ) {
		$request = new WP_REST_Request( 'GET', '/mcp-ai-pro/v1/crm/overview' );

		foreach ( array_merge(
			array(
				'stale_days'  => 14,
				'window_days' => 7,
			),
			$params
		) as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return $request;
	}

	/**
	 * The deals request.
	 *
	 * @param array $params Query params.
	 * @return WP_REST_Request
	 */
	private function deals_request( array $params = array() ) {
		$request = new WP_REST_Request( 'GET', '/mcp-ai-pro/v1/crm/deals' );

		foreach ( array_merge(
			array(
				'page'     => 1,
				'per_page' => 25,
			),
			$params
		) as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return $request;
	}

	/**
	 * Seed a lead, deals, tasks, campaigns and one message.
	 *
	 * @return array<string, int>
	 */
	private function seed() {
		$lead = $this->make(
			'mcp_ai_lead',
			'Ada Lovelace',
			array(
				'email'      => 'ada@example.test',
				'lead_score' => 82,
			)
		);

		$stale_deal = $this->make(
			'mcp_ai_deal',
			'Renewal',
			array(
				'lead_id'          => $lead,
				'deal_stage'       => 'proposal',
				'deal_amount'      => 5000,
				'deal_probability' => 0.6,
				'stage_changed_at' => gmdate( 'c', time() - 20 * DAY_IN_SECONDS ),
			)
		);

		$fresh_deal = $this->make(
			'mcp_ai_deal',
			'Expansion',
			array(
				'lead_id'          => $lead,
				'pipeline_stage'   => 'negotiation',
				'amount'           => 1000,
				'win_probability'  => 0.8,
				'stage_changed_at' => gmdate( 'c', time() - DAY_IN_SECONDS ),
			)
		);

		$this->make(
			'mcp_ai_deal',
			'Closed',
			array(
				'deal_stage'       => 'closed_won',
				'deal_amount'      => 9000,
				'deal_probability' => 1,
			)
		);

		$overdue = $this->make(
			'mcp_ai_crm_activity',
			'Call Ada back',
			array(
				'activity_type'        => 'task',
				'_activity_contact_id' => $lead,
				'due_date'             => gmdate( 'Y-m-d', time() - 2 * DAY_IN_SECONDS ),
			)
		);

		$due_soon = $this->make(
			'mcp_ai_crm_activity',
			'Send the quote',
			array(
				'activity_type' => 'task',
				'related_id'    => $lead,
				'related_type'  => 'lead',
				'due_date'      => gmdate( 'Y-m-d', time() + 2 * DAY_IN_SECONDS ),
			)
		);

		// Outside the window.
		$this->make(
			'mcp_ai_crm_activity',
			'Quarterly review',
			array(
				'activity_type' => 'task',
				'due_date'      => gmdate( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ),
			)
		);

		// Completed tasks never count, even when overdue.
		$this->make(
			'mcp_ai_crm_activity',
			'Done already',
			array(
				'activity_type' => 'task',
				'due_date'      => gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ),
				'completed'     => '1',
			)
		);

		$this->make(
			'mcp_ai_crm_campaign',
			'Spring launch',
			array(
				'_crm_campaign_status'   => 'scheduled',
				'_crm_campaign_counters' => array( 'failed' => 3 ),
			)
		);

		$this->make(
			'mcp_ai_crm_campaign',
			'Summer draft',
			array( '_crm_campaign_status' => 'draft' )
		);

		$this->make(
			'mcp_crm_message',
			'Hello',
			array(
				'_contact_id' => $lead,
				'_channel'    => 'email',
				'_subject'    => 'Hello from Ada',
				'_logged_at'  => gmdate( 'c' ),
			),
			'Could you send the quote?'
		);

		return array(
			'lead'       => $lead,
			'stale_deal' => $stale_deal,
			'fresh_deal' => $fresh_deal,
			'overdue'    => $overdue,
			'due_soon'   => $due_soon,
		);
	}

	/**
	 * The aggregate covers every home card.
	 */
	public function test_the_overview_aggregates_every_card() {
		$this->seed();

		$data = $this->controller->get_overview( $this->overview_request() )->get_data();

		$this->assertSame( 1, $data['unread'] );

		$this->assertSame( 2, $data['tasks']['due'] );
		$this->assertSame( 1, $data['tasks']['overdue'] );
		$this->assertSame( 1, $data['tasks']['due_soon'] );
		$this->assertSame( 'Call Ada back', $data['tasks']['items'][0]['title'] );

		$this->assertSame( 2, $data['deals']['open'] );
		$this->assertEqualsWithDelta( 6000.0, $data['deals']['pipeline_value'], 0.01 );
		// 5000 * 0.6 + 1000 * 0.8.
		$this->assertEqualsWithDelta( 3800.0, $data['deals']['weighted_value'], 0.01 );
		$this->assertSame( 1, $data['deals']['stale'] );
		$this->assertSame( 'Renewal', $data['deals']['stale_items'][0]['title'] );
		$this->assertGreaterThanOrEqual( 19, $data['deals']['stale_items'][0]['unchanged_for_days'] );

		$this->assertSame( 1, $data['campaigns']['scheduled'] );
		$this->assertSame( 1, $data['campaigns']['draft'] );
		$this->assertSame( 3, $data['campaigns']['failed_sends'] );
		$this->assertSame( 1, $data['campaigns']['attention_count'] );
		$this->assertSame( 'spring-launch', $data['campaigns']['attention'][0]['id'] );

		$this->assertNotEmpty( $data['recent'] );
		$this->assertMatchesRegularExpression( '/^(activity|message):\d+$/', (string) $data['recent'][0]['id'] );
	}

	/**
	 * Pipeline rows count a deal once and carry value and weight.
	 */
	public function test_pipeline_rows_count_each_deal_once_with_value_and_weight() {
		$lead = $this->make( 'mcp_ai_lead', 'Grace Hopper', array( 'lead_score' => 60 ) );

		// Conflicting legacy families: hydrate order is deal_stage first, so
		// this deal is negotiation and must not also count under proposal.
		$this->make(
			'mcp_ai_deal',
			'Conflicted',
			array(
				'lead_id'        => $lead,
				'deal_stage'     => 'negotiation',
				'pipeline_stage' => 'proposal',
				'deal_amount'    => 2000,
			)
		);

		$rows = $this->controller->get_pipeline( $this->deals_request() )->get_data();

		$by_stage = array();
		foreach ( $rows as $row ) {
			$by_stage[ $row['stage'] ] = $row;
		}

		$this->assertSame( 1, $by_stage['negotiation']['count'] );
		$this->assertSame( 0, $by_stage['proposal']['count'] );
		$this->assertEqualsWithDelta( 2000.0, $by_stage['negotiation']['value'], 0.01 );
		$this->assertEqualsWithDelta( 2000.0 * 0.8, $by_stage['negotiation']['weighted'], 0.01 );

		$sum = array_sum( array_column( $rows, 'count' ) );
		$this->assertSame( 1, $sum );
	}

	/**
	 * The filtered deal views match the overview numbers.
	 */
	public function test_the_deal_views_reconcile_with_the_overview() {
		$this->seed();

		$overview = $this->controller->get_overview( $this->overview_request() )->get_data();

		$open = $this->controller->get_deals( $this->deals_request( array( 'view' => 'open' ) ) )->get_data();
		$this->assertSame( $overview['deals']['open'], $open['total'] );

		$stale = $this->controller->get_deals(
			$this->deals_request(
				array(
					'view'       => 'stale',
					'stale_days' => 14,
				)
			)
		)->get_data();

		$this->assertSame( $overview['deals']['stale'], $stale['total'] );
		$this->assertSame( 'Renewal', $stale['items'][0]['title'] );
		$this->assertArrayHasKey( 'unchanged_for_days', $stale['items'][0] );
	}
}
