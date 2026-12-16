<?php
/**
 * Tests for Robotics Training sessions: UTC storage, Dec/Jul IANA timezone
 * rendering (Asia/Jerusalem → Asia/Colombo), deterministic ICS export and
 * the attendance consent gate.
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   Proprietary
 */

/**
 * Class Test_Robotics_Training_Sessions
 */
class Test_Robotics_Training_Sessions extends WP_UnitTestCase {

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

		$admin = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		update_option( 'wp_mcp_ai_settings', array( 'enable_robotics_training_toolkit' => true ) );

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/class-wp-mcp-ai-robotics-training-tool-base.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/class-wp-mcp-ai-tool-robotics-schedule-session.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/class-wp-mcp-ai-tool-robotics-mark-attendance.php';

		WP_MCP_AI_Robotics_Training_Session_CPT::register();
		WP_MCP_AI_Robotics_Training_Trainee_CPT::register();

		$this->expected = require WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/tests/fixtures/expected-values.php';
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
	 * December and July offsets render correctly in Asia/Colombo.
	 */
	public function test_timezone_conversion_december_and_july() {
		$dec = WP_MCP_AI_Robotics_Training_Session_Service::parse_datetime( '2026-12-16T14:00:00+02:00' );
		$this->assertInstanceOf( DateTimeImmutable::class, $dec );
		$dec_utc = $dec->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'c' );
		$this->assertSame(
			$this->expected['timezones']['dec_colombo'],
			WP_MCP_AI_Robotics_Training_Session_Service::utc_to_local( $dec_utc, 'Asia/Colombo' )
		);

		$jul = WP_MCP_AI_Robotics_Training_Session_Service::parse_datetime( '2026-07-16T14:00:00+03:00' );
		$this->assertInstanceOf( DateTimeImmutable::class, $jul );
		$jul_utc = $jul->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'c' );
		$this->assertSame(
			$this->expected['timezones']['jul_colombo'],
			WP_MCP_AI_Robotics_Training_Session_Service::utc_to_local( $jul_utc, 'Asia/Colombo' )
		);
	}

	/**
	 * Naive datetimes require a timezone and an invalid timezone fails.
	 */
	public function test_datetime_parsing_requires_timezone_for_naive_values() {
		$missing = WP_MCP_AI_Robotics_Training_Session_Service::parse_datetime( '2026-12-16 14:00:00' );
		$this->assertWPError( $missing );
		$this->assertSame( 'robotics_invalid_timezone', $missing->get_error_code() );

		$invalid = WP_MCP_AI_Robotics_Training_Session_Service::parse_datetime( '2026-12-16 14:00:00', 'Not/AZone' );
		$this->assertWPError( $invalid );
		$this->assertSame( 'robotics_invalid_timezone', $invalid->get_error_code() );

		$valid = WP_MCP_AI_Robotics_Training_Session_Service::parse_datetime( '2026-12-16 14:00:00', 'Asia/Colombo' );
		$this->assertInstanceOf( DateTimeImmutable::class, $valid );
		$this->assertSame( '2026-12-16T14:00:00+05:30', $valid->format( 'c' ) );
	}

	/**
	 * Reversed ranges and ranges over 8 hours are rejected.
	 */
	public function test_range_validation() {
		$ok = WP_MCP_AI_Robotics_Training_Session_Service::validate_range(
			new DateTimeImmutable( '2026-12-16T12:00:00+00:00' ),
			new DateTimeImmutable( '2026-12-16T13:00:00+00:00' )
		);
		$this->assertTrue( $ok );

		$reversed = WP_MCP_AI_Robotics_Training_Session_Service::validate_range(
			new DateTimeImmutable( '2026-12-16T14:00:00+00:00' ),
			new DateTimeImmutable( '2026-12-16T13:00:00+00:00' )
		);
		$this->assertWPError( $reversed );
		$this->assertSame( 'robotics_invalid_time_range', $reversed->get_error_code() );

		$too_long = WP_MCP_AI_Robotics_Training_Session_Service::validate_range(
			new DateTimeImmutable( '2026-12-16T08:00:00+00:00' ),
			new DateTimeImmutable( '2026-12-16T16:30:00+00:00' )
		);
		$this->assertWPError( $too_long );
		$this->assertSame( 'robotics_invalid_time_range', $too_long->get_error_code() );
	}

	/**
	 * The ICS export is deterministic, CRLF-terminated and escapes text.
	 */
	public function test_ics_export_fixture() {
		$ics = WP_MCP_AI_Robotics_Training_Session_Service::build_ics(
			array(
				'id'          => 7,
				'title'       => 'Lesson, 1; test',
				'start_utc'   => '2026-12-16T12:00:00+00:00',
				'end_utc'     => '2026-12-16T13:00:00+00:00',
				'meeting_url' => 'https://example.test/meet',
				'location'    => 'Room 1',
			),
			'20261216T090000Z'
		);

		$this->assertStringStartsWith( "BEGIN:VCALENDAR\r\n", $ics );
		$this->assertStringContainsString( 'UID:rt-session-7@robotics-training', $ics );
		$this->assertStringContainsString( 'DTSTAMP:20261216T090000Z', $ics );
		$this->assertStringContainsString( 'DTSTART:' . $this->expected['timezones']['ics_dtstart'], $ics );
		$this->assertStringContainsString( 'DTEND:' . $this->expected['timezones']['ics_dtend'], $ics );
		$this->assertStringContainsString( $this->expected['timezones']['ics_summary'], $ics );
		$this->assertStringEndsWith( "\r\n", $ics );
	}

	/**
	 * The schedule tool rejects invalid timezones before writing anything.
	 */
	public function test_schedule_tool_rejects_invalid_timezone() {
		$tool   = new WP_MCP_AI_Tool_Robotics_Schedule_Session();
		$result = $tool->execute(
			array(
				'start'    => '2026-12-16 14:00:00',
				'end'      => '2026-12-16 15:00:00',
				'timezone' => 'Not/AZone',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'robotics_invalid_timezone', $result->get_error_code() );
	}

	/**
	 * The attendance tool blocks trainees without recorded consent.
	 */
	public function test_attendance_consent_gate() {
		$session_id = (int) wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Robotics_Training_Session_CPT::POST_TYPE,
				'post_title'  => 'Session 1',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $session_id, '_rt_session_start_utc', '2026-12-16T12:00:00+00:00' );
		update_post_meta( $session_id, '_rt_session_end_utc', '2026-12-16T13:00:00+00:00' );
		update_post_meta( $session_id, '_rt_session_timezone', 'Asia/Colombo' );
		update_post_meta( $session_id, '_rt_session_status', 'scheduled' );

		$trainee_id = (int) wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Robotics_Training_Trainee_CPT::POST_TYPE,
				'post_title'  => 'Trainee One',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $trainee_id, '_rt_trainee_role', 'student' );

		$tool = new WP_MCP_AI_Tool_Robotics_Mark_Attendance();
		$args = array(
			'session_id'     => $session_id,
			'session_status' => 'completed',
			'records'        => array(
				array(
					'trainee_id' => $trainee_id,
					'status'     => 'present',
				),
			),
		);

		$blocked = $tool->execute( $args );
		$this->assertWPError( $blocked );
		$this->assertSame( 'robotics_consent_required', $blocked->get_error_code() );

		update_post_meta( $trainee_id, '_rt_trainee_guardian_consent', true );
		update_post_meta( $trainee_id, '_rt_trainee_consent_method', 'written' );

		$allowed = $tool->execute( $args );
		$this->assertIsArray( $allowed );
		$this->assertTrue( $allowed['success'] );
		$this->assertSame( 'completed', get_post_meta( $session_id, '_rt_session_status', true ) );
		$attendance = get_post_meta( $session_id, '_rt_session_attendance', true );
		$this->assertCount( 1, $attendance );
		$this->assertSame( 'present', $attendance[0]['status'] );
	}
}
