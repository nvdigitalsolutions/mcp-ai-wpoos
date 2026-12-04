<?php
/**
 * Tests for the JetFormBuilder sync engine and the CRM web-form seam.
 *
 * @package WP_MCP_AI_Pro
 */

/**
 * Tests for the JetFormBuilder sync engine and the CRM web-form seam.
 *
 * @package WP_MCP_AI_Pro
 */
class Test_JFB_Sync_Engine extends WP_UnitTestCase {

	/**
	 * Captured wp_mcp_ai_jfb_submission calls.
	 *
	 * @var array
	 */
	private $hook_calls = array();

	/**
	 * Load the classes under test and enable the CRM toolkit.
	 */
	public function setUp(): void {
		parent::setUp();

		update_option( 'wp_mcp_ai_settings', array( 'enable_crm_toolkit' => true ) );

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/inbound/class-wp-mcp-ai-crm-web-form-listener.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/integrations/jetformbuilder/class-wp-mcp-ai-jfb-sync-engine.php';

		$this->hook_calls = array();
		add_action( 'wp_mcp_ai_jfb_submission', array( $this, 'capture_hook' ), 10, 3 );
	}

	/**
	 * Remove the hook listener.
	 */
	public function tearDown(): void {
		remove_action( 'wp_mcp_ai_jfb_submission', array( $this, 'capture_hook' ), 10 );
		delete_option( 'wp_mcp_ai_settings' );
		parent::tearDown();
	}

	/**
	 * Record hook invocations.
	 *
	 * @param array $payload  Payload.
	 * @param array $result   Result.
	 * @param array $settings Settings.
	 */
	public function capture_hook( $payload, $result, $settings ) {
		$this->hook_calls[] = array(
			'payload'  => $payload,
			'result'   => $result,
			'settings' => $settings,
		);
	}

	/**
	 * Normalise() strips markup and fills a timestamp.
	 */
	public function test_normalise_sanitises_and_defaults() {
		$payload = WP_MCP_AI_JFB_Sync_Engine::normalise(
			array(
				'email'      => '  Ada@Example.COM ',
				'first_name' => '<b>Ada</b>',
				'message'    => '<script>alert(1)</script>Hello',
				'form_id'    => '42',
			)
		);

		$this->assertNotFalse( is_email( $payload['email'] ) );
		$this->assertSame( 'Ada', $payload['first_name'] );
		$this->assertStringNotContainsString( '<script', $payload['message'] );
		$this->assertSame( 42, $payload['form_id'] );
		$this->assertNotSame( '', $payload['created_at'] );
	}

	/**
	 * A submission with an email creates a CRM lead.
	 */
	public function test_creates_lead_and_fires_hook() {
		$result = WP_MCP_AI_JFB_Sync_Engine::sync(
			array(
				'email'      => 'ada@example.com',
				'first_name' => 'Ada',
				'last_name'  => 'Lovelace',
				'phone'      => '+94770000001',
				'subject'    => 'Consultation',
				'message'    => 'I would like to book.',
			)
		);

		$this->assertTrue( $result['success'] );
		$this->assertGreaterThan( 0, $result['lead_id'] );
		$this->assertTrue( $result['is_new'] );
		$this->assertSame( array(), $result['skipped'] );

		$lead = get_post( $result['lead_id'] );
		$this->assertSame( 'mcp_ai_lead', $lead->post_type );
		$this->assertSame( 'ada@example.com', get_post_meta( $result['lead_id'], 'email', true ) );
		$this->assertSame( 'Ada', get_post_meta( $result['lead_id'], 'first_name', true ) );
		$this->assertSame( 'Lovelace', get_post_meta( $result['lead_id'], 'last_name', true ) );
		$this->assertSame( 'web_form', get_post_meta( $result['lead_id'], 'source', true ) );

		$this->assertCount( 1, $this->hook_calls );
		$this->assertSame( 'ada@example.com', $this->hook_calls[0]['payload']['email'] );
		$this->assertSame( 'Consultation', $this->hook_calls[0]['payload']['subject'] );
		$this->assertSame( $result['lead_id'], $this->hook_calls[0]['result']['lead_id'] );
	}

	/**
	 * A repeat submission matches the existing lead instead of duplicating.
	 */
	public function test_is_idempotent_by_email() {
		$first  = WP_MCP_AI_JFB_Sync_Engine::sync( array( 'email' => 'ada@example.com' ) );
		$second = WP_MCP_AI_JFB_Sync_Engine::sync(
			array(
				'email'      => 'ada@example.com',
				'first_name' => 'Ada',
			)
		);

		$this->assertSame( $first['lead_id'], $second['lead_id'] );
		$this->assertTrue( $first['is_new'] );
		$this->assertFalse( $second['is_new'] );

		$query = new WP_Query(
			array(
				'post_type'      => 'mcp_ai_lead',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Test-only lookup of the created lead.
				'meta_query'     => array(
					array(
						'key'   => 'email',
						'value' => 'ada@example.com',
					),
				),
			)
		);
		$this->assertCount( 1, $query->posts );
	}

	/**
	 * A phone-only submission still reaches the CRM.
	 */
	public function test_phone_only_submission_creates_lead() {
		$result = WP_MCP_AI_JFB_Sync_Engine::sync(
			array(
				'phone'      => '+94770000002',
				'first_name' => 'Phone',
			)
		);

		$this->assertGreaterThan( 0, $result['lead_id'] );
		$this->assertTrue( $result['is_new'] );
	}

	/**
	 * With no identifier the CRM sink is skipped, not failed.
	 */
	public function test_missing_identifier_skips_crm() {
		$result = WP_MCP_AI_JFB_Sync_Engine::sync(
			array(
				'first_name' => 'Anonymous',
				'subject'    => 'Enquiry',
			)
		);

		$this->assertTrue( $result['success'] );
		$this->assertSame( 0, $result['lead_id'] );
		$this->assertContains( 'crm_no_identifier', $result['skipped'] );
		$this->assertCount( 1, $this->hook_calls );
	}

	/**
	 * Setting create_lead=false leaves the CRM untouched but still fires the hook.
	 */
	public function test_create_lead_can_be_disabled() {
		$result = WP_MCP_AI_JFB_Sync_Engine::sync(
			array( 'email' => 'ada@example.com' ),
			array( 'create_lead' => false )
		);

		$this->assertSame( 0, $result['lead_id'] );
		$this->assertContains( 'crm', $result['skipped'] );
		$this->assertCount( 1, $this->hook_calls );
	}

	/**
	 * Setting fire_hook=false suppresses the action but keeps the CRM write.
	 */
	public function test_fire_hook_can_be_disabled() {
		$result = WP_MCP_AI_JFB_Sync_Engine::sync(
			array( 'email' => 'ada@example.com' ),
			array( 'fire_hook' => false )
		);

		$this->assertGreaterThan( 0, $result['lead_id'] );
		$this->assertContains( 'hook', $result['skipped'] );
		$this->assertCount( 0, $this->hook_calls );
	}

	/**
	 * The payload filter runs before any sink sees the data.
	 */
	public function test_payload_filter_can_extend_the_payload() {
		$filter = function ( $payload ) {
			$payload['party_size'] = 4;
			return $payload;
		};
		add_filter( 'wp_mcp_ai_jfb_sync_payload', $filter );

		WP_MCP_AI_JFB_Sync_Engine::sync( array( 'email' => 'ada@example.com' ) );

		remove_filter( 'wp_mcp_ai_jfb_sync_payload', $filter );

		$this->assertSame( 4, $this->hook_calls[0]['payload']['party_size'] );
	}

	/**
	 * A CRM outage is reported on the result and never breaks the form.
	 */
	public function test_crm_failure_does_not_throw() {
		update_option( 'wp_mcp_ai_settings', array() );

		$result = WP_MCP_AI_JFB_Sync_Engine::sync( array( 'email' => 'ada@example.com' ) );

		$this->assertTrue( $result['success'] );
		$this->assertSame( 0, $result['lead_id'] );
		$this->assertArrayHasKey( 'crm_error', $result );
		$this->assertSame( 'unavailable', $result['crm_error'] );
		$this->assertCount( 1, $this->hook_calls );
	}

	/**
	 * The listener exposes the JFB entry point and rejects identifier-less data.
	 */
	public function test_handle_jetformbuilder_requires_identifier() {
		$result = WP_MCP_AI_CRM_Web_Form_Listener::handle_jetformbuilder(
			array(
				'first_name' => 'No Contact',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'missing_identifier', $result->get_error_code() );
	}

	/**
	 * The action declares a stable id and both sinks default to on.
	 */
	public function test_action_shape_is_stable() {
		if ( ! class_exists( 'Jet_Form_Builder\Actions\Types\Base' ) ) {
			$this->markTestSkipped( 'JetFormBuilder is not loaded in this environment.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/integrations/jetformbuilder/class-wp-mcp-ai-jfb-action-nvoos-sync.php';

		$action = new WP_MCP_AI_JFB_Action_Nvoos_Sync();

		$this->assertSame( 'nvoos_sync', $action->get_id() );
		$this->assertSame( 'NVOOS_Sync_Data', $action->self_script_name() );

		$attributes = $action->action_attributes();

		$this->assertArrayHasKey( 'fields_map', $attributes );
		$this->assertTrue( $attributes['create_lead']['default'] );
		$this->assertTrue( $attributes['fire_hook']['default'] );
		$this->assertSame( '', $attributes['fields_map']['default']['email'] );

		$data = $action->action_data();
		$this->assertSame( 'email', $data['field_map'][0]['key'] );
	}

	/**
	 * The integration registers exactly one action with the JFB manager.
	 */
	public function test_integration_registers_the_action() {
		if ( ! class_exists( 'Jet_Form_Builder\Actions\Types\Base' ) ) {
			$this->markTestSkipped( 'JetFormBuilder is not loaded in this environment.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/integrations/jetformbuilder/class-wp-mcp-ai-jfb-integration.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/integrations/jetformbuilder/class-wp-mcp-ai-jfb-action-nvoos-sync.php';

		$manager = new class() {
			/**
			 * Registered actions.
			 *
			 * @var array
			 */
			public $actions = array();

			/**
			 * Collect a registered action.
			 *
			 * @param object $action Action instance.
			 * @return void
			 */
			public function register_action_type( $action ) {
				$this->actions[] = $action;
			}
		};

		WP_MCP_AI_JFB_Integration::register_actions( $manager );

		$ids = array();
		foreach ( $manager->actions as $action ) {
			$ids[] = $action->get_id();
		}

		$this->assertContains( 'nvoos_sync', $ids );
		$this->assertContains( 'nvoos_reservation', $ids );
	}
}
