<?php
/**
 * Oracle tests for the Robotics Training progress service.
 *
 * Uses the shared progress fixture (4-lesson diamond graph) and
 * expected-values.php so the deterministic percentages, next-lesson
 * selection, competency union and attendance denominator stay pinned.
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   Proprietary
 */

/**
 * Class Test_Robotics_Training_Progress
 */
class Test_Robotics_Training_Progress extends WP_UnitTestCase {

	/**
	 * Fixture data.
	 *
	 * @var array
	 */
	private $fixture;

	/**
	 * Expected values.
	 *
	 * @var array
	 */
	private $expected;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon not active.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/class-wp-mcp-ai-robotics-training-progress-service.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/class-wp-mcp-ai-robotics-training-review-service.php';

		$this->fixture  = require WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/tests/fixtures/progress-fixture.php';
		$this->expected = require WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/tests/fixtures/expected-values.php';
	}

	/**
	 * Trainee with a,b passed (diamond graph): 50% completion, next lesson c.
	 */
	public function test_summary_trainee_with_two_of_four_passed() {
		$summary = WP_MCP_AI_Robotics_Training_Progress_Service::summarize_data(
			$this->fixture['lessons'],
			$this->fixture['checkoffs'],
			$this->fixture['sessions'],
			10
		);
		$exp     = $this->expected['progress']['trainee_10'];

		$this->assertSame( $exp['completion_pct'], $summary['completion_pct'] );
		$this->assertSame( $exp['assigned_completion_pct'], $summary['assigned_completion_pct'] );
		$this->assertSame( $exp['attendance_pct'], $summary['attendance_pct'] );
		$this->assertSame( $exp['next_lesson_id'], (int) $summary['next_lesson']['id'] );
		$this->assertSame( $exp['competencies'], $summary['competencies_earned'] );
		$this->assertSame( $exp['evidence_count'], $summary['evidence_count'] );
		$this->assertCount( $exp['open_returns_count'], $summary['open_returns'] );
		$this->assertSame( $exp['published_lessons'], $summary['denominators']['published_lessons'] );
		$this->assertSame( $exp['assigned_lessons'], $summary['denominators']['assigned_lessons'] );
		$this->assertSame( $exp['passed_lessons'], $summary['denominators']['passed_lessons'] );
		$this->assertSame( $exp['completed_sessions'], $summary['denominators']['completed_sessions_with_attendance'] );
		$this->assertSame( $exp['attendance_rows'], $summary['denominators']['attendance_rows'] );

		// Scheduled session attendance must not affect the denominator.
		$this->assertSame( 1, $summary['attendance']['present'] );
		$this->assertSame( 1, $summary['attendance']['late'] );
		$this->assertSame( 0, $summary['attendance']['absent'] );
	}

	/**
	 * Returned checkoff surfaces an open return.
	 */
	public function test_returned_checkoff_surfaces_open_return() {
		$summary = WP_MCP_AI_Robotics_Training_Progress_Service::summarize_data(
			$this->fixture['lessons'],
			$this->fixture['checkoffs'],
			$this->fixture['sessions'],
			20
		);
		$exp     = $this->expected['progress']['trainee_20'];

		$this->assertSame( $exp['completion_pct'], $summary['completion_pct'] );
		$this->assertCount( $exp['open_returns_count'], $summary['open_returns'] );
		$this->assertSame( 'Add a test for the command binding.', $summary['open_returns'][0]['notes'] );
		$this->assertSame( 2, $summary['open_returns'][0]['attempt'] );
	}

	/**
	 * A trainee who passed/waived everything is 100% with no next lesson.
	 */
	public function test_fully_completed_trainee() {
		$summary = WP_MCP_AI_Robotics_Training_Progress_Service::summarize_data(
			$this->fixture['lessons'],
			$this->fixture['checkoffs'],
			$this->fixture['sessions'],
			30
		);
		$exp     = $this->expected['progress']['trainee_30'];

		$this->assertSame( $exp['completion_pct'], $summary['completion_pct'] );
		$this->assertNull( $summary['next_lesson'] );
		$this->assertSame( $exp['competencies'], $summary['competencies_earned'] );
		$this->assertSame( array( 1, 2, 3, 4 ), $summary['passed_lesson_ids'] );
	}

	/**
	 * Empty program yields zero percentages and no next lesson.
	 */
	public function test_empty_program() {
		$summary = WP_MCP_AI_Robotics_Training_Progress_Service::summarize_data( array(), array(), array(), 1 );
		$exp     = $this->expected['progress']['empty'];

		$this->assertSame( $exp['completion_pct'], $summary['completion_pct'] );
		$this->assertSame( $exp['attendance_pct'], $summary['attendance_pct'] );
		$this->assertNull( $summary['next_lesson'] );
		$this->assertSame( array(), $summary['competencies_earned'] );
	}

	/**
	 * The diamond prerequisite tree unlocks d only after both b and c pass.
	 */
	public function test_diamond_prerequisites_unlock_final_lesson() {
		$checkoffs = array(
			array(
				'trainee_id' => 40,
				'lesson_id'  => 1,
				'status'     => 'passed',
				'attempt'    => 1,
				'evidence'   => array(),
			),
			array(
				'trainee_id' => 40,
				'lesson_id'  => 2,
				'status'     => 'passed',
				'attempt'    => 1,
				'evidence'   => array(),
			),
			array(
				'trainee_id' => 40,
				'lesson_id'  => 3,
				'status'     => 'passed',
				'attempt'    => 1,
				'evidence'   => array(),
			),
		);

		$summary = WP_MCP_AI_Robotics_Training_Progress_Service::summarize_data(
			$this->fixture['lessons'],
			$checkoffs,
			array(),
			40
		);

		$this->assertSame( 75.0, $summary['completion_pct'] );
		$this->assertSame( 4, (int) $summary['next_lesson']['id'] );
	}

	/**
	 * Evidence URL validation enforces scheme and host allowlist.
	 */
	public function test_evidence_url_validation() {
		$this->assertTrue( WP_MCP_AI_Robotics_Training_Review_Service::validate_url( 'https://github.com/team/robot/pull/1' ) );

		$bad_scheme = WP_MCP_AI_Robotics_Training_Review_Service::validate_url( 'ftp://github.com/team/robot' );
		$this->assertWPError( $bad_scheme );
		$this->assertSame( 'robotics_invalid_evidence_url', $bad_scheme->get_error_code() );

		$bad_host = WP_MCP_AI_Robotics_Training_Review_Service::validate_url( 'https://evil.example/pull/1' );
		$this->assertWPError( $bad_host );
		$this->assertSame( 'robotics_invalid_evidence_url', $bad_host->get_error_code() );
	}

	/**
	 * Attendance percentage rounds to one decimal place.
	 */
	public function test_attendance_rounding_one_decimal() {
		$sessions = array(
			array(
				'status'     => 'completed',
				'attendance' => array(
					array(
						'trainee_id' => 50,
						'status'     => 'present',
					),
					array(
						'trainee_id' => 50,
						'status'     => 'absent',
					),
					array(
						'trainee_id' => 50,
						'status'     => 'absent',
					),
				),
			),
		);

		$summary = WP_MCP_AI_Robotics_Training_Progress_Service::summarize_data(
			$this->fixture['lessons'],
			array(),
			$sessions,
			50
		);
		$this->assertSame( 33.3, $summary['attendance_pct'] );
	}
}
