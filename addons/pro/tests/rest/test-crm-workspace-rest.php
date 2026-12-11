<?php
/**
 * Tests for the CRM workspace snapshot REST surface (Proposal 194, P2-A).
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * Section catalogue, export, preview, apply and the permission gate.
 */
class Test_CRM_Workspace_REST extends WP_UnitTestCase {

	/**
	 * Controller.
	 *
	 * @var WP_MCP_AI_CRM_Workspace_REST_Controller
	 */
	private $controller;

	/**
	 * Admin user id.
	 *
	 * @var int
	 */
	private $admin_id;

	/**
	 * Subscriber user id.
	 *
	 * @var int
	 */
	private $subscriber_id;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon is not loaded.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/rest/class-wp-mcp-ai-crm-workspace-rest-controller.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/snapshot/class-wp-mcp-ai-crm-workspace-snapshot-store.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/campaigns/class-wp-mcp-ai-crm-segment-store.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/campaigns/class-wp-mcp-ai-crm-campaign-store.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/profile/class-wp-mcp-ai-crm-business-profile.php';

		if ( ! class_exists( '\Nvoos\Core\Domain\Crm\WorkspaceSnapshot' ) ) {
			$this->markTestSkipped( 'lib/core is not autoloaded in this environment.' );
		}

		if ( ! post_type_exists( 'mcp_ai_crm_campaign' ) ) {
			register_post_type( 'mcp_ai_crm_campaign', array( 'public' => false ) );
		}

		delete_option( WP_MCP_AI_CRM_Workspace_Snapshot_Store::OPTION );
		delete_option( WP_MCP_AI_CRM_Segment_Store::OPTION );
		delete_option( 'wp_mcp_ai_crm_campaigns' );
		delete_option( 'wp_mcp_ai_crm_business_profiles' );
		WP_MCP_AI_CRM_Business_Profile::flush_cache();

		update_option(
			'wp_mcp_ai_settings',
			array(
				'enable_crm_toolkit'   => 1,
				'crm_default_currency' => 'USD',
				'crm_api_key'          => 'hunter2',
			),
			false
		);

		$this->admin_id      = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$this->subscriber_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );

		wp_set_current_user( $this->admin_id );

		$this->controller = WP_MCP_AI_CRM_Workspace_REST_Controller::get_instance();
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_CRM_Workspace_Snapshot_Store::OPTION );
		delete_option( WP_MCP_AI_CRM_Segment_Store::OPTION );
		delete_option( 'wp_mcp_ai_crm_business_profiles' );
		WP_MCP_AI_CRM_Business_Profile::flush_cache();

		parent::tearDown();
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
	 * Seed one segment and one campaign.
	 */
	private function seed_configuration() {
		$segments = new WP_MCP_AI_CRM_Segment_Store();
		$segments->saveSegment(
			array(
				'id'   => 'vip',
				'name' => 'VIP customers',
				'rule' => array(
					'match'  => 'all',
					'groups' => array(
						array(
							'match'      => 'all',
							'conditions' => array(
								array(
									'field'    => 'lifecycle_stage',
									'operator' => 'equals',
									'value'    => 'customer',
								),
							),
						),
					),
				),
			)
		);

		$campaigns = new WP_MCP_AI_CRM_Campaign_Store();
		$campaigns->saveCampaign(
			array(
				'id'         => 'welcome',
				'name'       => 'Welcome series',
				'segment_id' => 'vip',
				'channels'   => array( 'email' ),
				'body'       => 'This body must never be exported.',
			)
		);
	}

	/**
	 * A bundle with one segment record.
	 *
	 * @return array
	 */
	private function bundle() {
		return \Nvoos\Core\Domain\Crm\WorkspaceSnapshot::export(
			array(
				'segments' => array(
					array(
						'id'         => 'vip',
						'slug'       => 'vip',
						'name'       => 'VIP',
						'updated_at' => '2020-01-01 00:00:00',
					),
				),
			)
		)->toArray();
	}

	/**
	 * The catalogue lists supported sections with counts and named gaps.
	 */
	public function test_sections_lists_supported_sections_with_counts() {
		$this->seed_configuration();

		$response = $this->controller->get_sections();
		$data     = $response->get_data();

		$this->assertSame( 'default', $data['workspace_id'] );

		$by_key = array();
		foreach ( $data['sections'] as $section ) {
			$by_key[ $section['key'] ] = $section;
		}

		$this->assertTrue( $by_key['segments']['supported'] );
		$this->assertSame( 1, $by_key['segments']['count'] );
		$this->assertTrue( $by_key['campaigns']['supported'] );
		$this->assertSame( 1, $by_key['campaigns']['count'] );
		$this->assertTrue( $by_key['business_profile']['supported'] );

		$this->assertFalse( $by_key['tags']['supported'] );
		$this->assertNotSame( '', $by_key['tags']['reason'] );
	}

	/**
	 * Export keeps the allowlist and redacts a secret-looking setting.
	 */
	public function test_export_filters_sections_and_redacts_secrets() {
		$this->seed_configuration();

		$response = $this->controller->get_export(
			$this->request( 'GET', '/crm/workspace/export', array( 'sections' => array( 'segments', 'credentials' ) ) )
		);

		$this->assertNotWPError( $response );
		$bundle = $response->get_data();

		$this->assertSame( 'nvoos-crm-workspace', $bundle['kind'] );
		$this->assertSame( array( 'segments' ), array_keys( $bundle['sections'] ) );
		$this->assertArrayHasKey( 'vip', $bundle['sections']['segments'] );

		$settings = $this->controller->get_export(
			$this->request( 'GET', '/crm/workspace/export', array( 'sections' => array( 'settings' ) ) )
		)->get_data();

		$this->assertSame( '[redacted]', $settings['sections']['settings']['crm_api_key'] );
		$this->assertSame( 'USD', $settings['sections']['settings']['crm_default_currency'] );
	}

	/**
	 * The campaign section never carries the message body or audience.
	 */
	public function test_campaign_export_omits_the_body() {
		$this->seed_configuration();

		$bundle = $this->controller->get_export(
			$this->request( 'GET', '/crm/workspace/export', array( 'sections' => array( 'campaigns' ) ) )
		)->get_data();

		$campaign = $bundle['sections']['campaigns']['welcome'];

		$this->assertSame( 'Welcome series', $campaign['name'] );
		$this->assertArrayNotHasKey( 'body', $campaign );
		$this->assertArrayNotHasKey( 'audience', $campaign );
	}

	/**
	 * Preview reports counts and writes nothing.
	 */
	public function test_preview_writes_nothing() {
		$response = $this->controller->post_preview(
			$this->request(
				'POST',
				'/crm/workspace/preview',
				array(
					'workspace_id' => 'default',
					'bundle'       => $this->bundle(),
					'policy'       => 'skip',
				)
			)
		);

		$this->assertNotWPError( $response );
		$data = $response->get_data();

		$this->assertFalse( $data['writes'] );
		$this->assertSame( 1, $data['counts']['create'] );
		$this->assertSame( array(), WP_MCP_AI_CRM_Workspace_Snapshot_Store::all()['workspaces'] );
	}

	/**
	 * Apply requires an explicit confirmation.
	 */
	public function test_import_requires_confirmation() {
		$response = $this->controller->post_import(
			$this->request(
				'POST',
				'/crm/workspace/import',
				array(
					'workspace_id' => 'default',
					'bundle'       => $this->bundle(),
					'policy'       => 'skip',
				)
			)
		);

		$this->assertWPError( $response );
		$this->assertSame( 'rest_confirm_required', $response->get_error_code() );
	}

	/**
	 * A confirmed apply persists and the summary reads it back.
	 */
	public function test_import_applies_and_the_summary_reads_it_back() {
		$response = $this->controller->post_import(
			$this->request(
				'POST',
				'/crm/workspace/import',
				array(
					'workspace_id' => 'estate-a',
					'bundle'       => $this->bundle(),
					'policy'       => 'skip',
					'confirm'      => true,
				)
			)
		);

		$this->assertNotWPError( $response );
		$data = $response->get_data();

		$this->assertTrue( $data['writes'] );
		$this->assertSame( 1, $data['counts']['create'] );

		$summary = $this->controller->get_snapshot(
			$this->request( 'GET', '/crm/workspace/snapshot', array( 'workspace_id' => 'estate-a' ) )
		)->get_data();

		$this->assertTrue( $summary['stored'] );
		$this->assertSame( 1, $summary['sections']['segments'] );
	}

	/**
	 * The five routes the console client calls are registered.
	 */
	public function test_routes_are_registered() {
		// `register_rest_route()` requires the action to have fired at least once.
		do_action( 'rest_api_init' );
		$this->controller->register_routes();

		$routes = rest_get_server()->get_routes( WP_MCP_AI_CRM_Workspace_REST_Controller::REST_NAMESPACE );

		foreach ( array( 'sections', 'export', 'snapshot', 'preview', 'import' ) as $path ) {
			$this->assertArrayHasKey( '/mcp-ai-pro/v1/crm/workspace/' . $path, $routes );
		}
	}

	/**
	 * The gate needs both the capability and the toolkit toggle.
	 */
	public function test_permission_needs_capability_and_toolkit() {
		wp_set_current_user( $this->subscriber_id );

		$denied = $this->controller->check_permission();

		$this->assertWPError( $denied );
		$this->assertSame( 'rest_forbidden', $denied->get_error_code() );

		wp_set_current_user( $this->admin_id );
		update_option( 'wp_mcp_ai_settings', array( 'enable_crm_toolkit' => 0 ), false );

		$disabled = $this->controller->check_permission();

		$this->assertWPError( $disabled );
		$this->assertSame( 'rest_crm_disabled', $disabled->get_error_code() );
	}
}
