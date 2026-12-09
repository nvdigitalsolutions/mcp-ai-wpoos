<?php
/**
 * Import CSV profile-gate integration tests.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * Import CSV profile-gate tests.
 */
class Test_CRM_Import_Csv_Profile extends WP_UnitTestCase {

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

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-engine.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-audit.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-consent.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-suppression.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/profile/class-wp-mcp-ai-crm-business-profile.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/profile/class-wp-mcp-ai-crm-lineage.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/profile/class-wp-mcp-ai-crm-import-gate.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/compliance/class-wp-mcp-ai-tool-import-crm-csv.php';

		if ( ! post_type_exists( 'mcp_ai_lead' ) ) {
			register_post_type(
				'mcp_ai_lead',
				array(
					'public'  => false,
					'show_ui' => false,
				)
			);
		}
		if ( ! post_type_exists( 'mcp_crm_contacts' ) ) {
			register_post_type(
				'mcp_crm_contacts',
				array(
					'public'  => false,
					'show_ui' => false,
				)
			);
		}

		$this->admin_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_id );
		update_option( 'wp_mcp_ai_settings', array( 'enable_crm_toolkit' => 1 ) );

		delete_option( WP_MCP_AI_CRM_Business_Profile::OPTION );
		delete_option( WP_MCP_AI_CRM_Suppression::DNC_OPTION );
		delete_option( WP_MCP_AI_CRM_Suppression::INIT_OPTION );
		delete_option( WP_MCP_AI_CRM_Import_Gate::OPTION_LAST_RUN );
		delete_option( WP_MCP_AI_CRM_Import_Gate::OPTION_HISTORY );
		WP_MCP_AI_CRM_Business_Profile::flush_cache();

		WP_MCP_AI_CRM_Business_Profile::save(
			'default',
			array(
				'target_industries' => array( 'dental' ),
				'target_locations'  => array( 'london' ),
				'target_roles'      => array( 'owner' ),
				'competitors'       => array( 'Bright Smile' ),
			)
		);
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_CRM_Business_Profile::OPTION );
		delete_option( WP_MCP_AI_CRM_Suppression::DNC_OPTION );
		delete_option( WP_MCP_AI_CRM_Suppression::INIT_OPTION );
		delete_option( WP_MCP_AI_CRM_Import_Gate::OPTION_LAST_RUN );
		delete_option( WP_MCP_AI_CRM_Import_Gate::OPTION_HISTORY );
		delete_option( 'wp_mcp_ai_settings' );
		WP_MCP_AI_CRM_Business_Profile::flush_cache();
		parent::tearDown();
	}

	/**
	 * Build the fixture CSV.
	 *
	 * @return string
	 */
	private function csv() {
		return "email,company,industry,location,role,website\n"
			. "owner@dentalclinic.test,Dental Clinic,dental,London,owner,https://dentalclinic.test\n"
			. "hello@brightsmile.test,Bright Smile Dental,dental,London,owner,https://brightsmile.test\n"
			. "dup@acme.test,Dental Two,dental,London,owner,https://dentaltwo.test\n";
	}

	/**
	 * Dry run counts match the real run.
	 */
	public function test_dry_run_parity_and_creation() {
		$duplicate_id = $this->factory->post->create(
			array(
				'post_type'   => 'mcp_ai_lead',
				'post_status' => 'publish',
				'post_title'  => 'Duplicate',
			)
		);
		update_post_meta( $duplicate_id, 'email', 'dup@acme.test' );

		$tool = new WP_MCP_AI_Tool_Import_CRM_Csv();

		$dry = $tool->execute(
			array(
				'csv_data' => $this->csv(),
				'dry_run'  => true,
			),
			array( 'user_id' => $this->admin_id )
		);
		$this->assertIsArray( $dry );
		$this->assertSame( 1, $dry['would_create'] );
		$this->assertSame( 2, $dry['skipped'] );
		$this->assertSame( 1, $dry['report']['counts']['store'] );
		$this->assertSame( 1, $dry['report']['counts']['skip_excluded'] );
		$this->assertSame( 1, $dry['report']['counts']['skip_duplicate'] );

		$real = $tool->execute(
			array(
				'csv_data' => $this->csv(),
				'dry_run'  => false,
			),
			array( 'user_id' => $this->admin_id )
		);
		$this->assertIsArray( $real );
		$this->assertSame( 1, $real['created'] );
		$this->assertSame( 2, $real['skipped'] );

		$query = new WP_Query(
			array(
				'post_type'      => 'mcp_ai_lead',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Test fixture lookup by email.
				'meta_query'     => array(
					array(
						'key'   => 'email',
						'value' => 'owner@dentalclinic.test',
					),
				),
			)
		);
		$this->assertTrue( $query->have_posts() );
		$lead_id = absint( $query->posts[0] );

		$this->assertSame( 'fit', get_post_meta( $lead_id, '_crm_profile_fit_status', true ) );
		$this->assertSame( 'import_csv', get_post_meta( $lead_id, '_crm_source', true ) );
		$this->assertNotEmpty( get_post_meta( $lead_id, '_crm_source_run_id', true ) );
		$this->assertNotEmpty( get_post_meta( $lead_id, '_crm_profile_fit_at', true ) );
	}

	/**
	 * The gate can be disabled; dedupe still runs.
	 */
	public function test_gate_off_stores_excluded_row() {
		$csv  = "email,company,industry,location,role,website\n"
			. "hello@brightsmile.test,Bright Smile Dental,dental,London,owner,https://brightsmile.test\n";
		$tool = new WP_MCP_AI_Tool_Import_CRM_Csv();

		$result = $tool->execute(
			array(
				'csv_data'           => $csv,
				'dry_run'            => false,
				'apply_profile_gate' => false,
			),
			array( 'user_id' => $this->admin_id )
		);

		$this->assertIsArray( $result );
		$this->assertSame( 1, $result['created'] );
	}
}
