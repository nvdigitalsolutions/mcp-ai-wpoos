<?php
/**
 * Privacy and boundary tests for the Robotics Training toolkit:
 * self-service ownership and disabled error, minimal trainee list fields,
 * no unsolicited PII meta keys on enrolment and read-only report generation.
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   Proprietary
 */

/**
 * Class Test_Robotics_Training_Privacy
 */
class Test_Robotics_Training_Privacy extends WP_UnitTestCase {

	/**
	 * Administrator user ID.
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
			$this->markTestSkipped( 'Pro addon not active.' );
		}

		$this->admin_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_id );

		update_option( 'wp_mcp_ai_settings', array( 'enable_robotics_training_toolkit' => true ) );

		$files = array(
			'class-wp-mcp-ai-robotics-training-tool-base.php',
			'class-wp-mcp-ai-tool-robotics-get-my-progress.php',
			'class-wp-mcp-ai-tool-robotics-list-trainees.php',
			'class-wp-mcp-ai-tool-robotics-enroll-trainee.php',
			'class-wp-mcp-ai-tool-robotics-generate-progress-report.php',
		);
		foreach ( $files as $file ) {
			require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/' . $file;
		}

		WP_MCP_AI_Robotics_Training_Program_CPT::register();
		WP_MCP_AI_Robotics_Training_Lesson_CPT::register();
		WP_MCP_AI_Robotics_Training_Trainee_CPT::register();
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( 'wp_mcp_ai_settings' );
		delete_option( 'wp_mcp_ai_robotics_training_settings' );
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * Create a program post.
	 *
	 * @return int
	 */
	private function create_program() {
		return (int) wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Robotics_Training_Program_CPT::POST_TYPE,
				'post_title'  => 'Test Program',
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * Self-service progress requires the explicit setting.
	 */
	public function test_self_service_progress_disabled_by_default() {
		$user_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$tool   = new WP_MCP_AI_Tool_Robotics_Get_My_Progress();
		$result = $tool->execute( array() );

		$this->assertWPError( $result );
		$this->assertSame( 'robotics_self_service_disabled', $result->get_error_code() );
	}

	/**
	 * Self-service progress returns only the linked trainee's record.
	 */
	public function test_self_service_progress_ownership() {
		update_option( 'wp_mcp_ai_robotics_training_settings', array( 'allow_self_service_progress' => true ) );

		$program_id = $this->create_program();

		$linked_user = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		$other_user  = $this->factory->user->create( array( 'role' => 'subscriber' ) );

		$own_trainee = (int) wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Robotics_Training_Trainee_CPT::POST_TYPE,
				'post_title'  => 'Own Trainee',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $own_trainee, '_rt_trainee_program_id', $program_id );
		update_post_meta( $own_trainee, '_rt_trainee_handle', 'own' );
		update_post_meta( $own_trainee, '_rt_trainee_user_id', $linked_user );
		update_post_meta( $own_trainee, '_rt_trainee_role', 'student' );
		update_post_meta( $own_trainee, '_rt_trainee_status', 'active' );
		update_post_meta( $own_trainee, '_rt_trainee_notes', 'Private mentor note.' );

		$other_trainee = (int) wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Robotics_Training_Trainee_CPT::POST_TYPE,
				'post_title'  => 'Other Trainee',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $other_trainee, '_rt_trainee_program_id', $program_id );
		update_post_meta( $other_trainee, '_rt_trainee_handle', 'other' );
		update_post_meta( $other_trainee, '_rt_trainee_user_id', $other_user );
		update_post_meta( $other_trainee, '_rt_trainee_role', 'student' );
		update_post_meta( $other_trainee, '_rt_trainee_status', 'active' );

		$tool = new WP_MCP_AI_Tool_Robotics_Get_My_Progress();

		wp_set_current_user( $linked_user );
		$result = $tool->execute( array( 'program_id' => $program_id ) );
		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertSame( $own_trainee, $result['trainee']['id'] );
		$this->assertArrayNotHasKey( 'notes', $result['trainee'], 'Self-service response must not expose mentor notes.' );
		$this->assertArrayNotHasKey( 'user_id', $result['trainee'] );

		wp_set_current_user( $other_user );
		$other_result = $tool->execute( array( 'program_id' => $program_id ) );
		$this->assertIsArray( $other_result );
		$this->assertSame( $other_trainee, $other_result['trainee']['id'] );

		$unlinked = $this->factory->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $unlinked );
		$missing = $tool->execute( array( 'program_id' => $program_id ) );
		$this->assertWPError( $missing );
		$this->assertSame( 'robotics_trainee_not_linked', $missing->get_error_code() );
	}

	/**
	 * List trainees returns only the minimal field set.
	 */
	public function test_list_trainees_minimal_fields() {
		$program_id = $this->create_program();
		$trainee_id = (int) wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Robotics_Training_Trainee_CPT::POST_TYPE,
				'post_title'  => 'Trainee One',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $trainee_id, '_rt_trainee_program_id', $program_id );
		update_post_meta( $trainee_id, '_rt_trainee_handle', 'trainee-one' );
		update_post_meta( $trainee_id, '_rt_trainee_role', 'student' );
		update_post_meta( $trainee_id, '_rt_trainee_status', 'active' );
		update_post_meta( $trainee_id, '_rt_trainee_user_id', 123 );
		update_post_meta( $trainee_id, '_rt_trainee_notes', 'Private note.' );

		$tool     = new WP_MCP_AI_Tool_Robotics_List_Trainees();
		$result   = $tool->execute( array( 'program_id' => $program_id ) );
		$expected = array( 'id', 'handle', 'display_name', 'role', 'cohort', 'status', 'consent_recorded' );

		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertSame( 1, $result['total'] );
		$this->assertSame( $expected, array_keys( $result['trainees'][0] ) );
	}

	/**
	 * Enrolling a trainee stores only the documented meta keys (no email/phone/address).
	 */
	public function test_enroll_trainee_stores_no_extra_pii_meta() {
		$program_id = $this->create_program();
		$user_id    = $this->factory->user->create( array( 'role' => 'subscriber' ) );

		$tool   = new WP_MCP_AI_Tool_Robotics_Enroll_Trainee();
		$result = $tool->execute(
			array(
				'program_id'       => $program_id,
				'handle'           => 'jdoe',
				'display_name'     => 'J. Doe',
				'user_id'          => $user_id,
				'role'             => 'student',
				'guardian_consent' => true,
				'consent_method'   => 'written',
			)
		);

		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$trainee_id = (int) $result['trainee']['id'];

		$all_meta = get_post_meta( $trainee_id );
		foreach ( array_keys( $all_meta ) as $key ) {
			$this->assertStringNotContainsString( 'email', $key, 'Enrolment must not store email meta.' );
			$this->assertStringNotContainsString( 'phone', $key, 'Enrolment must not store phone meta.' );
			$this->assertStringNotContainsString( 'address', $key, 'Enrolment must not store address meta.' );
		}
		$this->assertTrue( (bool) get_post_meta( $trainee_id, '_rt_trainee_guardian_consent', true ) );
		$this->assertSame( 'written', get_post_meta( $trainee_id, '_rt_trainee_consent_method', true ) );
	}

	/**
	 * Progress report generation is read-only (no new posts, no document tool call).
	 */
	public function test_generate_progress_report_is_read_only() {
		$program_id = $this->create_program();
		$lesson_id  = (int) wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Robotics_Training_Lesson_CPT::POST_TYPE,
				'post_title'  => 'Lesson A',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $lesson_id, '_rt_lesson_program_id', $program_id );
		update_post_meta( $lesson_id, '_rt_lesson_status', 'published' );
		update_post_meta( $lesson_id, '_rt_lesson_order', 0 );

		$trainee_id = (int) wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Robotics_Training_Trainee_CPT::POST_TYPE,
				'post_title'  => 'Trainee One',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $trainee_id, '_rt_trainee_program_id', $program_id );
		update_post_meta( $trainee_id, '_rt_trainee_handle', 'trainee-one' );
		update_post_meta( $trainee_id, '_rt_trainee_role', 'student' );
		update_post_meta( $trainee_id, '_rt_trainee_status', 'active' );

		$before = wp_count_posts( 'post' )->publish;

		$tool   = new WP_MCP_AI_Tool_Robotics_Generate_Progress_Report();
		$result = $tool->execute(
			array(
				'program_id'  => $program_id,
				'trainee_ids' => array( $trainee_id ),
				'format'      => 'both',
			)
		);

		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertCount( 1, $result['reports'] );
		$this->assertArrayHasKey( 'markdown', $result['reports'][0] );
		$this->assertSame( 'pro_pdf_document', $result['document_hint']['tool'] );
		$this->assertSame( $before, wp_count_posts( 'post' )->publish, 'Report generation must not create posts.' );
	}
}
