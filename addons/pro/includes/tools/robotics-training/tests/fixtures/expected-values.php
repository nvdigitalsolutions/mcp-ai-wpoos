<?php
/**
 * Oracle expected values for the Robotics Training deterministic engines.
 *
 * Shared by the standalone smoke harness and the PHPUnit suites.
 *
 * @package WP_MCP_AI_Pro
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

return array(
	'curriculum' => array(
		'seed_tracks'  => 1,
		'seed_lessons' => 11,
		'mini_lessons' => 3,
	),
	'progress'   => array(
		'trainee_10' => array(
			'completion_pct'          => 50.0,
			'assigned_completion_pct' => 100.0,
			'attendance_pct'          => 100.0,
			'next_lesson_id'          => 3,
			'competencies'            => array( 'CTRL-01', 'CTRL-02' ),
			'evidence_count'          => 2,
			'open_returns_count'      => 0,
			'published_lessons'       => 4,
			'assigned_lessons'        => 2,
			'passed_lessons'          => 2,
			'completed_sessions'      => 2,
			'attendance_rows'         => 2,
		),
		'trainee_20' => array(
			'completion_pct'     => 0.0,
			'open_returns_count' => 1,
			'suggested_action'   => 'resubmit_checkoff',
		),
		'trainee_30' => array(
			'completion_pct' => 100.0,
			'next_lesson'    => null,
			'competencies'   => array( 'CTRL-01', 'CTRL-02', 'CTRL-03', 'CTRL-04' ),
		),
		'empty'      => array(
			'completion_pct' => 0.0,
			'attendance_pct' => 0.0,
			'next_lesson'    => null,
		),
	),
	'run'        => array(
		'base'       => array(
			'duration_s'           => 1.98,
			'sample_count'         => 100,
			'voltage_min_v'        => 11.2,
			'voltage_mean_v'       => 12.53,
			'voltage_dip_count'    => 1,
			'voltage_time_below'   => 0.1,
			'loop_time_p95_ms'     => 12.0,
			'loop_time_p99_ms'     => 25.0,
			'loop_time_max_ms'     => 25.0,
			'loop_overrun_count'   => 2,
			'can_utilization_max'  => 84.0,
			'can_utilization_mean' => 40.44,
			'motor_left_max_a'     => 30.0,
			'motor_right_max_a'    => 15.0,
			'anomalies'            => array( 'voltage_below_threshold', 'loop_overrun', 'can_utilization_high' ),
			'coverage_motor_count' => 2,
		),
		'compare'    => array(
			'voltage_min_v'   => 11.8,
			'voltage_delta'   => 0.6,
			'missing_in_base' => 'motor_current_max_a.motor_current_shooter',
		),
		'percentile' => array(
			'p95' => 95.0,
			'p99' => 99.0,
		),
	),
	'timezones'  => array(
		'dec_colombo' => '2026-12-16T17:30:00+05:30',
		'jul_colombo' => '2026-07-16T16:30:00+05:30',
		'ics_dtstart' => '20261216T120000Z',
		'ics_dtend'   => '20261216T130000Z',
		'ics_summary' => 'SUMMARY:Lesson\, 1\; test',
	),
);
