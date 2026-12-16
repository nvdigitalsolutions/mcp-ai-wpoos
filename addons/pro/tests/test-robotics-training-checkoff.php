<?php
/**
 * Tests for the Robotics Training checkoff workflow: consent gate, rubric
 * validation, required criteria, waivers, attempt increment and evidence
 * allowlist/scheme/count limits.
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   Proprietary
 */

/**
 * Class Test_Robotics_Training_Checkoff
 */
class Test_Robotics_Training_Checkoff extends WP_UnitTestCase {

	/**
	 * Tool under test.
	 *
	 * @var WP_MCP_AI_Tool_Robotics_Record_Checkoff
	 */
	private $tool;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon not active.' );
		}

		$admin = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		update_option( 'wp_mcp_ai_settings', array( 'enable_robotics_training_toolkit' => true ) );

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/class-wp-mcp-ai-robotics-training-tool-base.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/class-wp-mcp-ai-tool-robotics-record-checkoff.php';

		WP_MCP_AI_Robotics_Training_Program_CPT::register();
		WP_MCP_AI_Robotics_Training_Lesson_CPT::register();
		WP_MCP_AI_Robotics_Training_Trainee_CPT::register();
		WP_MCP_AI_Robotics_Training_Checkoff_CPT::register();

		$this->tool = new WP_MCP_AI_Tool_Robotics_Record_Checkoff();
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( 'wp_mcp_ai_settings' );
		delete_option( 'wp_mcp_ai_robotics_training_settings' );
		parent::tearDown();
	}

	/**
	 * Create a program, lesson, trainee and assigned checkoff.
	 *
	 * @param bool $consent Whether guardian consent is recorded.
	 * @return array{program_id:int,lesson_id:int,trainee_id:int,checkoff_id:int}
	 */
	private function seed_records( $consent = false ) {
		$program_id = (int) wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Robotics_Training_Program_CPT::POST_TYPE,
				'post_title'  => 'Test Program',
				'post_status' => 'publish',
			)
		);

		$lesson_id = (int) wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Robotics_Training_Lesson_CPT::POST_TYPE,
				'post_title'  => 'Lesson A',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $lesson_id, '_rt_lesson_program_id', $program_id );
		update_post_meta( $lesson_id, '_rt_lesson_slug', 'lesson-a' );
		update_post_meta( $lesson_id, '_rt_lesson_status', 'published' );
		update_post_meta(
			$lesson_id,
			'_rt_lesson_checkoff_criteria',
			array(
				array(
					'id'       => 'explain',
					'label'    => 'Explains the control loop',
					'type'     => 'explain',
					'required' => true,
					'weight'   => 1.0,
				),
			)
		);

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
		if ( $consent ) {
			update_post_meta( $trainee_id, '_rt_trainee_guardian_consent', true );
			update_post_meta( $trainee_id, '_rt_trainee_consent_method', 'electronic' );
		}

		$checkoff_id = (int) wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Robotics_Training_Checkoff_CPT::POST_TYPE,
				'post_title'  => 'Lesson A — Trainee One',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $checkoff_id, '_rt_checkoff_program_id', $program_id );
		update_post_meta( $checkoff_id, '_rt_checkoff_trainee_id', $trainee_id );
		update_post_meta( $checkoff_id, '_rt_checkoff_lesson_id', $lesson_id );
		update_post_meta( $checkoff_id, '_rt_checkoff_status', 'assigned' );
		update_post_meta( $checkoff_id, '_rt_checkoff_attempt', 1 );
		update_post_meta( $checkoff_id, '_rt_checkoff_rubric', array() );
		update_post_meta( $checkoff_id, '_rt_checkoff_evidence', array() );

		return array(
			'program_id'  => $program_id,
			'lesson_id'   => $lesson_id,
			'trainee_id'  => $trainee_id,
			'checkoff_id' => $checkoff_id,
		);
	}

	/**
	 * Actions on a trainee without consent are blocked.
	 */
	public function test_consent_gate_blocks_without_consent() {
		$records = $this->seed_records( false );

		$result = $this->tool->execute(
			array(
				'checkoff_id' => $records['checkoff_id'],
				'status'      => 'submitted',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'robotics_consent_required', $result->get_error_code() );
	}

	/**
	 * Rubric keys must match the lesson criteria and required criteria must
	 * all be met before passing.
	 */
	public function test_rubric_mismatch_and_required_criteria() {
		$records = $this->seed_records( true );

		$mismatch = $this->tool->execute(
			array(
				'checkoff_id' => $records['checkoff_id'],
				'status'      => 'passed',
				'rubric'      => array(
					array(
						'criterion_id' => 'not-a-criterion',
						'met'          => true,
					),
				),
			)
		);
		$this->assertWPError( $mismatch );
		$this->assertSame( 'robotics_rubric_mismatch', $mismatch->get_error_code() );

		$unmet = $this->tool->execute(
			array(
				'checkoff_id' => $records['checkoff_id'],
				'status'      => 'passed',
				'rubric'      => array(
					array(
						'criterion_id' => 'explain',
						'met'          => false,
					),
				),
			)
		);
		$this->assertWPError( $unmet );
		$this->assertSame( 'robotics_required_criteria_unmet', $unmet->get_error_code() );
	}

	/**
	 * A valid transition stores rubric, notes, signed timestamp and audit.
	 */
	public function test_pass_transition_stores_rubric_and_signed_at() {
		$records = $this->seed_records( true );

		$submitted = $this->tool->execute(
			array(
				'checkoff_id' => $records['checkoff_id'],
				'status'      => 'submitted',
			)
		);
		$this->assertIsArray( $submitted );
		$this->assertTrue( $submitted['success'] );
		$this->assertSame( 'submitted', $submitted['checkoff']['status'] );

		$passed = $this->tool->execute(
			array(
				'checkoff_id' => $records['checkoff_id'],
				'status'      => 'passed',
				'rubric'      => array(
					array(
						'criterion_id' => 'explain',
						'met'          => true,
						'comment'      => 'Clear explanation.',
					),
				),
				'notes'       => 'Signed off in session.',
				'evidence'    => array(
					array(
						'type' => 'pr',
						'url'  => 'https://github.com/team/robot/pull/7',
					),
				),
			)
		);
		$this->assertIsArray( $passed );
		$this->assertTrue( $passed['success'] );
		$this->assertSame( 'passed', $passed['checkoff']['status'] );
		$this->assertNotEmpty( $passed['checkoff']['signed_at'] );
		$this->assertCount( 1, $passed['checkoff']['evidence'] );
		$this->assertSame( 'github.com', wp_parse_url( $passed['checkoff']['evidence'][0]['url'], PHP_URL_HOST ) );
		$this->assertSame( 1, (int) $passed['progress']['lessons']['passed'] );
	}

	/**
	 * Returning a checkoff and resubmitting increments the attempt counter.
	 */
	public function test_returned_resubmission_increments_attempt() {
		$records = $this->seed_records( true );

		$this->tool->execute(
			array(
				'checkoff_id' => $records['checkoff_id'],
				'status'      => 'submitted',
			)
		);
		$returned = $this->tool->execute(
			array(
				'checkoff_id' => $records['checkoff_id'],
				'status'      => 'returned',
				'notes'       => 'Please add tests.',
			)
		);
		$this->assertIsArray( $returned );
		$this->assertSame( 'returned', $returned['checkoff']['status'] );
		$this->assertSame( 1, (int) $returned['checkoff']['attempt'] );

		$resubmitted = $this->tool->execute(
			array(
				'checkoff_id' => $records['checkoff_id'],
				'status'      => 'submitted',
			)
		);
		$this->assertIsArray( $resubmitted );
		$this->assertSame( 2, (int) $resubmitted['checkoff']['attempt'] );
	}

	/**
	 * Waiving requires a note; passing after return is allowed.
	 */
	public function test_waive_requires_notes() {
		$records = $this->seed_records( true );

		$missing_note = $this->tool->execute(
			array(
				'checkoff_id' => $records['checkoff_id'],
				'status'      => 'waived',
			)
		);
		$this->assertWPError( $missing_note );
		$this->assertSame( 'robotics_invalid_argument', $missing_note->get_error_code() );

		$waived = $this->tool->execute(
			array(
				'checkoff_id' => $records['checkoff_id'],
				'status'      => 'waived',
				'notes'       => 'Prior FRC experience — waived by mentor.',
			)
		);
		$this->assertIsArray( $waived );
		$this->assertSame( 'waived', $waived['checkoff']['status'] );
	}

	/**
	 * Evidence enforces scheme, host allowlist and the URL count limit.
	 */
	public function test_evidence_validation_allowlist_scheme_and_limit() {
		$records = $this->seed_records( true );

		$bad_scheme = $this->tool->execute(
			array(
				'checkoff_id' => $records['checkoff_id'],
				'status'      => 'submitted',
				'evidence'    => array(
					array(
						'type' => 'pr',
						'url'  => 'ftp://github.com/team/robot/pull/1',
					),
				),
			)
		);
		$this->assertWPError( $bad_scheme );
		$this->assertSame( 'robotics_invalid_evidence_url', $bad_scheme->get_error_code() );

		$bad_host = $this->tool->execute(
			array(
				'checkoff_id' => $records['checkoff_id'],
				'status'      => 'submitted',
				'evidence'    => array(
					array(
						'type' => 'pr',
						'url'  => 'https://evil.example/team/robot/pull/1',
					),
				),
			)
		);
		$this->assertWPError( $bad_host );
		$this->assertSame( 'robotics_invalid_evidence_url', $bad_host->get_error_code() );

		update_option( 'wp_mcp_ai_robotics_training_settings', array( 'max_evidence_urls' => 1 ) );
		$too_many = $this->tool->execute(
			array(
				'checkoff_id' => $records['checkoff_id'],
				'status'      => 'submitted',
				'evidence'    => array(
					array(
						'type' => 'pr',
						'url'  => 'https://github.com/team/robot/pull/1',
					),
					array(
						'type' => 'pr',
						'url'  => 'https://github.com/team/robot/pull/2',
					),
				),
			)
		);
		$this->assertWPError( $too_many );
		$this->assertSame( 'robotics_evidence_limit_exceeded', $too_many->get_error_code() );
	}
}
