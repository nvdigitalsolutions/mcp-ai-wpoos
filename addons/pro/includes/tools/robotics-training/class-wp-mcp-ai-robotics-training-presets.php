<?php
/**
 * Robotics Training — Schedule and Workflow Presets.
 *
 * Four weekly schedule presets and four workflow presets. Robot Companion
 * presets are filtered out when the `enable_robot_companion` sub-toggle is
 * off. Every message instructs the assistant to end without sending anything.
 *
 * @package WP_MCP_AI_Pro
 * @since   1.0.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-settings.php';

/**
 * Preset definitions for the Robotics Training toolkit.
 *
 * @since 1.0.0
 */
final class WP_MCP_AI_Robotics_Training_Presets {

	/**
	 * Schedule presets.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function schedules() {
		$presets = array(
			'robotics_weekly_session_reminder' => array(
				'name'          => __( 'Weekly Robotics Session Reminder', 'mcp-ai-wpoos-pro' ),
				'description'   => __( 'Lists the next seven days of training sessions and drafts a reminder in the trainee and mentor timezones. Never sends anything.', 'mcp-ai-wpoos-pro' ),
				'toolkit'       => 'robotics_training',
				'category'      => 'education',
				'icon'          => 'dashicons-calendar-alt',
				'schedule_type' => 'assistant_run',
				'schedule'      => 'weekly',
				'tags'          => array( 'robotics', 'weekly', 'sessions', 'reminder' ),
				'schedule_data' => array(
					'assistant_config' => array(
						'message' => 'Call robotics_list_sessions for the next 7 days and render each session in the trainee timezone and the mentor timezone when available. Draft a short reminder and end without sending anything.',
					),
				),
			),
			'robotics_weekly_checkoff_digest'  => array(
				'name'          => __( 'Weekly Robotics Checkoff Digest', 'mcp-ai-wpoos-pro' ),
				'description'   => __( 'Summarises open returns and next lessons per trainee using deterministic progress tools. Never sends anything.', 'mcp-ai-wpoos-pro' ),
				'toolkit'       => 'robotics_training',
				'category'      => 'education',
				'icon'          => 'dashicons-yes-alt',
				'schedule_type' => 'assistant_run',
				'schedule'      => 'weekly',
				'tags'          => array( 'robotics', 'weekly', 'checkoffs', 'digest' ),
				'schedule_data' => array(
					'assistant_config' => array(
						'message' => 'Call robotics_list_trainees for the active cohort, then robotics_get_trainee_progress and robotics_suggest_next_task for each trainee. Summarise open returns and next lessons using only the returned numbers. Do not send anything.',
					),
				),
			),
			'robotics_weekly_readiness_digest' => array(
				'name'          => __( 'Weekly Robotics Readiness Digest', 'mcp-ai-wpoos-pro' ),
				'description'   => __( 'Reports curriculum coverage, missing checkoffs and upcoming sessions. Never sends anything.', 'mcp-ai-wpoos-pro' ),
				'toolkit'       => 'robotics_training',
				'category'      => 'education',
				'icon'          => 'dashicons-chart-bar',
				'schedule_type' => 'assistant_run',
				'schedule'      => 'weekly',
				'tags'          => array( 'robotics', 'weekly', 'readiness', 'coverage' ),
				'schedule_data' => array(
					'assistant_config' => array(
						'message' => 'Call robotics_get_curriculum_coverage and robotics_list_sessions for the coming week. List missing checkoffs and upcoming sessions with deterministic figures only. Do not send anything.',
					),
				),
			),
			'robotics_monthly_progress_report' => array(
				'name'          => __( 'Monthly Robotics Progress Report', 'mcp-ai-wpoos-pro' ),
				'description'   => __( 'Generates a monthly progress report for the active cohort with curriculum coverage gaps. Never sends anything.', 'mcp-ai-wpoos-pro' ),
				'toolkit'       => 'robotics_training',
				'category'      => 'education',
				'icon'          => 'dashicons-media-document',
				'schedule_type' => 'assistant_run',
				'schedule'      => 'monthly',
				'tags'          => array( 'robotics', 'monthly', 'progress', 'report' ),
				'schedule_data' => array(
					'assistant_config' => array(
						'message' => 'Call robotics_list_trainees for the active cohort, then robotics_generate_progress_report in markdown format and robotics_get_curriculum_coverage. Present the returned figures and coverage gaps as a draft. Do not send anything.',
					),
				),
			),
		);

		if ( WP_MCP_AI_Robotics_Training_Settings::is_robot_companion_toggle_on() ) {
			$presets['robotics_weekly_pit_run_review'] = array(
				'name'          => __( 'Weekly Robotics Pit Run Review', 'mcp-ai-wpoos-pro' ),
				'description'   => __( 'Reviews the last seven days of imported robot runs, compares metrics and drafts a pit report. Never sends anything.', 'mcp-ai-wpoos-pro' ),
				'toolkit'       => 'robotics_training',
				'category'      => 'education',
				'icon'          => 'dashicons-robot',
				'schedule_type' => 'assistant_run',
				'schedule'      => 'weekly',
				'tags'          => array( 'robotics', 'weekly', 'runs', 'pit-report' ),
				'schedule_data' => array(
					'assistant_config' => array(
						'message' => 'Call robotics_list_runs for the last 7 days, then robotics_summarize_run and robotics_compare_runs on the returned run IDs, and finally robotics_pit_report as a draft. Quote only tool-returned numbers and end without sending anything.',
					),
				),
			);
		}

		return $presets;
	}

	/**
	 * Workflow presets.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function workflows() {
		$presets = array(
			'robotics_lesson_cycle'        => array(
				'name'        => __( 'Robotics Lesson Cycle', 'mcp-ai-wpoos-pro' ),
				'description' => __( 'Loads a lesson, suggests the next task for each trainee and generates a progress report.', 'mcp-ai-wpoos-pro' ),
				'category'    => 'robotics_training',
				'icon'        => 'dashicons-welcome-learn-more',
				'tags'        => array( 'robotics', 'lesson', 'progress' ),
				'nodes'       => array(
					array(
						'id'       => 'input',
						'type'     => 'input',
						'position' => array(
							'x' => 250,
							'y' => 0,
						),
						'data'     => array(
							'label'       => __( 'Lesson & Trainees', 'mcp-ai-wpoos-pro' ),
							'description' => __( 'lesson_id and trainee_ids to run through the lesson cycle.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'get_lesson',
						'type'     => 'tool',
						'position' => array(
							'x' => 250,
							'y' => 100,
						),
						'data'     => array(
							'label'       => __( 'Get Lesson', 'mcp-ai-wpoos-pro' ),
							'toolSlug'    => 'robotics_get_lesson',
							'arguments'   => array( 'lesson_id' => '{{input.lesson_id}}' ),
							'description' => __( 'Load lesson objectives, tasks and checkoff criteria.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'suggest',
						'type'     => 'tool',
						'position' => array(
							'x' => 250,
							'y' => 200,
						),
						'data'     => array(
							'label'       => __( 'Suggest Next Task', 'mcp-ai-wpoos-pro' ),
							'toolSlug'    => 'robotics_suggest_next_task',
							'arguments'   => array( 'trainee_id' => '{{input.trainee_id}}' ),
							'description' => __( 'Deterministic next action for one trainee.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'report',
						'type'     => 'tool',
						'position' => array(
							'x' => 250,
							'y' => 300,
						),
						'data'     => array(
							'label'       => __( 'Progress Report', 'mcp-ai-wpoos-pro' ),
							'toolSlug'    => 'robotics_generate_progress_report',
							'arguments'   => array(
								'trainee_ids' => '{{input.trainee_ids}}',
								'format'      => 'markdown',
							),
							'description' => __( 'Structured + Markdown progress report. No persistence.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'output',
						'type'     => 'output',
						'position' => array(
							'x' => 250,
							'y' => 400,
						),
						'data'     => array(
							'label'       => __( 'Lesson Report', 'mcp-ai-wpoos-pro' ),
							'description' => __( 'Collected lesson, suggestion and report payloads.', 'mcp-ai-wpoos-pro' ),
						),
					),
				),
				'edges'       => array(
					array(
						'id'           => 'e1',
						'source'       => 'input',
						'target'       => 'get_lesson',
						'sourceHandle' => 'output',
					),
					array(
						'id'           => 'e2',
						'source'       => 'get_lesson',
						'target'       => 'suggest',
						'sourceHandle' => 'output',
					),
					array(
						'id'           => 'e3',
						'source'       => 'suggest',
						'target'       => 'report',
						'sourceHandle' => 'output',
					),
					array(
						'id'           => 'e4',
						'source'       => 'report',
						'target'       => 'output',
						'sourceHandle' => 'output',
					),
				),
			),
			'robotics_weekly_mentor_brief' => array(
				'name'        => __( 'Robotics Weekly Mentor Brief', 'mcp-ai-wpoos-pro' ),
				'description' => __( 'Builds curriculum coverage and per-trainee progress reports for a cohort.', 'mcp-ai-wpoos-pro' ),
				'category'    => 'robotics_training',
				'icon'        => 'dashicons-clipboard',
				'tags'        => array( 'robotics', 'weekly', 'mentor', 'brief' ),
				'nodes'       => array(
					array(
						'id'       => 'input',
						'type'     => 'input',
						'position' => array(
							'x' => 250,
							'y' => 0,
						),
						'data'     => array(
							'label'       => __( 'Program & Cohort', 'mcp-ai-wpoos-pro' ),
							'description' => __( 'program_id and cohort to brief on.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'coverage',
						'type'     => 'tool',
						'position' => array(
							'x' => 250,
							'y' => 100,
						),
						'data'     => array(
							'label'       => __( 'Curriculum Coverage', 'mcp-ai-wpoos-pro' ),
							'toolSlug'    => 'robotics_get_curriculum_coverage',
							'arguments'   => array(
								'program_id' => '{{input.program_id}}',
								'format'     => 'markdown',
							),
							'description' => __( 'Lesson × competency × standard coverage matrix and gaps.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'report',
						'type'     => 'tool',
						'position' => array(
							'x' => 250,
							'y' => 200,
						),
						'data'     => array(
							'label'       => __( 'Cohort Progress Report', 'mcp-ai-wpoos-pro' ),
							'toolSlug'    => 'robotics_generate_progress_report',
							'arguments'   => array(
								'program_id' => '{{input.program_id}}',
								'cohort'     => '{{input.cohort}}',
								'format'     => 'both',
							),
							'description' => __( 'Deterministic per-trainee progress summaries.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'output',
						'type'     => 'output',
						'position' => array(
							'x' => 250,
							'y' => 300,
						),
						'data'     => array(
							'label'       => __( 'Mentor Brief', 'mcp-ai-wpoos-pro' ),
							'description' => __( 'Coverage matrix and cohort progress report.', 'mcp-ai-wpoos-pro' ),
						),
					),
				),
				'edges'       => array(
					array(
						'id'           => 'e1',
						'source'       => 'input',
						'target'       => 'coverage',
						'sourceHandle' => 'output',
					),
					array(
						'id'           => 'e2',
						'source'       => 'coverage',
						'target'       => 'report',
						'sourceHandle' => 'output',
					),
					array(
						'id'           => 'e3',
						'source'       => 'report',
						'target'       => 'output',
						'sourceHandle' => 'output',
					),
				),
			),
			'robotics_readiness_check'     => array(
				'name'        => __( 'Robotics Readiness Check', 'mcp-ai-wpoos-pro' ),
				'description' => __( 'Checks curriculum coverage and lists published lessons for a cohort readiness review.', 'mcp-ai-wpoos-pro' ),
				'category'    => 'robotics_training',
				'icon'        => 'dashicons-saved',
				'tags'        => array( 'robotics', 'readiness', 'coverage' ),
				'nodes'       => array(
					array(
						'id'       => 'input',
						'type'     => 'input',
						'position' => array(
							'x' => 250,
							'y' => 0,
						),
						'data'     => array(
							'label'       => __( 'Program & Cohort', 'mcp-ai-wpoos-pro' ),
							'description' => __( 'program_id and cohort to check.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'coverage',
						'type'     => 'tool',
						'position' => array(
							'x' => 250,
							'y' => 100,
						),
						'data'     => array(
							'label'       => __( 'Curriculum Coverage', 'mcp-ai-wpoos-pro' ),
							'toolSlug'    => 'robotics_get_curriculum_coverage',
							'arguments'   => array( 'program_id' => '{{input.program_id}}' ),
							'description' => __( 'Coverage matrix and gaps.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'lessons',
						'type'     => 'tool',
						'position' => array(
							'x' => 250,
							'y' => 200,
						),
						'data'     => array(
							'label'       => __( 'List Lessons', 'mcp-ai-wpoos-pro' ),
							'toolSlug'    => 'robotics_list_lessons',
							'arguments'   => array(
								'program_id' => '{{input.program_id}}',
								'status'     => 'published',
							),
							'description' => __( 'Published lessons with objectives and criteria.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'output',
						'type'     => 'output',
						'position' => array(
							'x' => 250,
							'y' => 300,
						),
						'data'     => array(
							'label'       => __( 'Readiness Snapshot', 'mcp-ai-wpoos-pro' ),
							'description' => __( 'Coverage and lesson list for the readiness review.', 'mcp-ai-wpoos-pro' ),
						),
					),
				),
				'edges'       => array(
					array(
						'id'           => 'e1',
						'source'       => 'input',
						'target'       => 'coverage',
						'sourceHandle' => 'output',
					),
					array(
						'id'           => 'e2',
						'source'       => 'coverage',
						'target'       => 'lessons',
						'sourceHandle' => 'output',
					),
					array(
						'id'           => 'e3',
						'source'       => 'lessons',
						'target'       => 'output',
						'sourceHandle' => 'output',
					),
				),
			),
		);

		if ( WP_MCP_AI_Robotics_Training_Settings::is_robot_companion_toggle_on() ) {
			$presets['robot_run_triage'] = array(
				'name'        => __( 'Robot Run Triage', 'mcp-ai-wpoos-pro' ),
				'description' => __( 'Summarises imported runs, compares them and drafts a pit report. Advisory only.', 'mcp-ai-wpoos-pro' ),
				'category'    => 'robotics_training',
				'icon'        => 'dashicons-robot',
				'tags'        => array( 'robotics', 'runs', 'pit-report', 'triage' ),
				'nodes'       => array(
					array(
						'id'       => 'input',
						'type'     => 'input',
						'position' => array(
							'x' => 250,
							'y' => 0,
						),
						'data'     => array(
							'label'       => __( 'Program & Runs', 'mcp-ai-wpoos-pro' ),
							'description' => __( 'program_id, run_ids and base_run_id/compare_run_id.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'summarize',
						'type'     => 'tool',
						'position' => array(
							'x' => 250,
							'y' => 100,
						),
						'data'     => array(
							'label'       => __( 'Summarize Run', 'mcp-ai-wpoos-pro' ),
							'toolSlug'    => 'robotics_summarize_run',
							'arguments'   => array( 'run_id' => '{{input.run_id}}' ),
							'description' => __( 'Deterministic metrics, anomalies and coverage for one run.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'compare',
						'type'     => 'tool',
						'position' => array(
							'x' => 250,
							'y' => 200,
						),
						'data'     => array(
							'label'       => __( 'Compare Runs', 'mcp-ai-wpoos-pro' ),
							'toolSlug'    => 'robotics_compare_runs',
							'arguments'   => array(
								'base_run_id'    => '{{input.base_run_id}}',
								'compare_run_id' => '{{input.compare_run_id}}',
							),
							'description' => __( 'Metric deltas, shared metrics and missing-in-base/compare lists.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'report',
						'type'     => 'tool',
						'position' => array(
							'x' => 250,
							'y' => 300,
						),
						'data'     => array(
							'label'       => __( 'Pit Report', 'mcp-ai-wpoos-pro' ),
							'toolSlug'    => 'robotics_pit_report',
							'arguments'   => array(
								'program_id' => '{{input.program_id}}',
								'run_ids'    => '{{input.run_ids}}',
								'save'       => true,
							),
							'description' => __( 'Deterministic Markdown pit report saved on the first run.', 'mcp-ai-wpoos-pro' ),
						),
					),
					array(
						'id'       => 'output',
						'type'     => 'output',
						'position' => array(
							'x' => 250,
							'y' => 400,
						),
						'data'     => array(
							'label'       => __( 'Pit Report Draft', 'mcp-ai-wpoos-pro' ),
							'description' => __( 'Summary, comparison and report output.', 'mcp-ai-wpoos-pro' ),
						),
					),
				),
				'edges'       => array(
					array(
						'id'           => 'e1',
						'source'       => 'input',
						'target'       => 'summarize',
						'sourceHandle' => 'output',
					),
					array(
						'id'           => 'e2',
						'source'       => 'summarize',
						'target'       => 'compare',
						'sourceHandle' => 'output',
					),
					array(
						'id'           => 'e3',
						'source'       => 'compare',
						'target'       => 'report',
						'sourceHandle' => 'output',
					),
					array(
						'id'           => 'e4',
						'source'       => 'report',
						'target'       => 'output',
						'sourceHandle' => 'output',
					),
				),
			);
		}

		return $presets;
	}
}
