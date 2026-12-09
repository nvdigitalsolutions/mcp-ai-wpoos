<?php
/**
 * Import gate tests.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * Import gate decision tests.
 */
class Test_CRM_Import_Gate extends WP_UnitTestCase {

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
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/profile/class-wp-mcp-ai-crm-business-profile.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/profile/class-wp-mcp-ai-crm-lineage.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/profile/class-wp-mcp-ai-crm-import-gate.php';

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

		delete_option( WP_MCP_AI_CRM_Business_Profile::OPTION );
		delete_option( WP_MCP_AI_CRM_Suppression::DNC_OPTION );
		delete_option( WP_MCP_AI_CRM_Suppression::INIT_OPTION );
		WP_MCP_AI_CRM_Business_Profile::flush_cache();

		WP_MCP_AI_CRM_Business_Profile::save(
			'default',
			array(
				'business_name'        => 'Acme Studio',
				'target_industries'    => array( 'dental' ),
				'target_locations'     => array( 'london' ),
				'target_roles'         => array( 'owner', 'marketing manager' ),
				'company_size_min'     => 5,
				'company_size_max'     => 200,
				'competitors'          => array( 'Bright Smile' ),
				'exclude_keywords'     => array( 'crypto' ),
				'exclude_agencies'     => true,
				'exclude_recruiters'   => true,
				'exclude_junior_roles' => true,
				'sender_email'         => 'hello@acme.test',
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
		WP_MCP_AI_CRM_Business_Profile::flush_cache();
		parent::tearDown();
	}

	/**
	 * A complete fit row is stored.
	 */
	public function test_fit_row_stores() {
		$decision = WP_MCP_AI_CRM_Import_Gate::decide(
			array(
				'email'        => 'owner@dentalclinic.test',
				'company'      => 'Dental Clinic',
				'industry'     => 'dental',
				'location'     => 'London',
				'role'         => 'owner',
				'website'      => 'https://dentalclinic.test',
				'company_size' => 20,
			)
		);

		$this->assertSame( 'store', $decision['disposition'] );
		$this->assertSame( 'fit', $decision['fit_status'] );
		$this->assertSame( 'verified', $decision['confidence'] );
		$this->assertGreaterThanOrEqual( 70, $decision['fit_score'] );
	}

	/**
	 * A competitor is excluded.
	 */
	public function test_competitor_excluded() {
		$decision = WP_MCP_AI_CRM_Import_Gate::decide(
			array(
				'email'   => 'hello@brightsmile.test',
				'company' => 'Bright Smile Dental',
			)
		);

		$this->assertSame( 'skip_excluded', $decision['disposition'] );
		$this->assertSame( 'unfit', $decision['fit_status'] );
		$this->assertContains( 'competitor', $decision['codes'] );
	}

	/**
	 * An excluded keyword is excluded.
	 */
	public function test_excluded_keyword() {
		$decision = WP_MCP_AI_CRM_Import_Gate::decide(
			array(
				'email'    => 'hello@cryptofirm.test',
				'company'  => 'Crypto Firm',
				'industry' => 'crypto',
			)
		);

		$this->assertSame( 'skip_excluded', $decision['disposition'] );
		$this->assertContains( 'excluded_keyword', $decision['codes'] );
	}

	/**
	 * An agency is excluded when the profile says so.
	 */
	public function test_agency_excluded() {
		$decision = WP_MCP_AI_CRM_Import_Gate::decide(
			array(
				'email'   => 'hello@agency.test',
				'company' => 'Acme Agency',
			)
		);

		$this->assertSame( 'skip_excluded', $decision['disposition'] );
		$this->assertContains( 'excluded_agency', $decision['codes'] );
	}

	/**
	 * A junior role is excluded when the profile says so.
	 */
	public function test_junior_role_excluded() {
		$decision = WP_MCP_AI_CRM_Import_Gate::decide(
			array(
				'email'     => 'junior@dentalclinic.test',
				'company'   => 'Dental Clinic',
				'job_title' => 'Junior Marketer',
			)
		);

		$this->assertSame( 'skip_excluded', $decision['disposition'] );
		$this->assertContains( 'excluded_junior_role', $decision['codes'] );
	}

	/**
	 * A duplicate is skipped.
	 */
	public function test_duplicate_skipped() {
		$lead_id = $this->factory->post->create(
			array(
				'post_type'   => 'mcp_ai_lead',
				'post_status' => 'publish',
				'post_title'  => 'Existing',
			)
		);
		update_post_meta( $lead_id, 'email', 'dup@acme.test' );

		$decision = WP_MCP_AI_CRM_Import_Gate::decide( array( 'email' => 'dup@acme.test' ) );

		$this->assertSame( 'skip_duplicate', $decision['disposition'] );
		$this->assertSame( $lead_id, $decision['existing_id'] );
	}

	/**
	 * A suppressed recipient is skipped.
	 */
	public function test_suppressed_skipped() {
		update_option(
			WP_MCP_AI_CRM_Suppression::DNC_OPTION,
			array( 'blocked@acme.test' => array( 'email' ) ),
			false
		);
		update_option( WP_MCP_AI_CRM_Suppression::INIT_OPTION, 1, false );

		$decision = WP_MCP_AI_CRM_Import_Gate::decide(
			array(
				'email'    => 'blocked@acme.test',
				'industry' => 'dental',
			)
		);

		$this->assertSame( 'skip_suppressed', $decision['disposition'] );
		$this->assertContains( 'suppressed', $decision['codes'] );
	}

	/**
	 * A low-confidence row is reviewed, not discarded.
	 */
	public function test_unknown_reviews() {
		$decision = WP_MCP_AI_CRM_Import_Gate::decide( array( 'email' => 'someone@acme.test' ) );

		$this->assertSame( 'review', $decision['disposition'] );
		$this->assertSame( 'unknown', $decision['fit_status'] );
		$this->assertSame( 'unknown', $decision['confidence'] );
	}

	/**
	 * Without a profile the row is stored and labelled unknown.
	 */
	public function test_missing_profile_stores() {
		WP_MCP_AI_CRM_Business_Profile::delete( 'default' );

		$decision = WP_MCP_AI_CRM_Import_Gate::decide( array( 'email' => 'someone@acme.test' ) );

		$this->assertSame( 'store', $decision['disposition'] );
		$this->assertContains( 'profile_missing', $decision['codes'] );
	}

	/**
	 * Applying the profile gate off skips exclusions but keeps dedupe.
	 */
	public function test_use_profile_false_stores() {
		$decision = WP_MCP_AI_CRM_Import_Gate::decide(
			array(
				'email'   => 'hello@brightsmile.test',
				'company' => 'Bright Smile Dental',
			),
			array( 'use_profile' => false )
		);

		$this->assertSame( 'store', $decision['disposition'] );
		$this->assertContains( 'profile_skipped', $decision['codes'] );
	}

	/**
	 * Two non-buyer signals skip; one reviews.
	 */
	public function test_non_buyer_two_signals() {
		$decision = WP_MCP_AI_CRM_Import_Gate::decide(
			array(
				'email' => 'careers@indeed.com',
			)
		);

		$this->assertSame( 'skip_non_buyer', $decision['disposition'] );
		$this->assertContains( 'job_board_domain', $decision['codes'] );
		$this->assertContains( 'role_inbox', $decision['codes'] );
	}

	/**
	 * A generic inbox caps confidence at inferred.
	 */
	public function test_generic_email_caps_confidence() {
		$decision = WP_MCP_AI_CRM_Import_Gate::decide(
			array(
				'email'    => 'info@dentalclinic.test',
				'industry' => 'dental',
				'location' => 'London',
				'role'     => 'owner',
			)
		);

		$this->assertSame( 'inferred', $decision['confidence'] );
		$this->assertNotSame( 'verified', $decision['confidence'] );
	}
}
