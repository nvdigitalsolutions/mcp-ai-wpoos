<?php
/**
 * Robotics Training — Deterministic Report Builder.
 *
 * Builds structured + Markdown progress reports and pit reports. No model
 * call happens anywhere in this code path and nothing is persisted except by
 * the calling tool.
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

require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-progress-service.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-curriculum-service.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-run-metrics.php';

/**
 * Report construction for Team Academy and Robot Companion.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Training_Report_Builder {

	/**
	 * Build a single trainee progress report (structured + Markdown).
	 *
	 * @param int   $trainee_id Trainee post ID.
	 * @param int   $program_id Optional program ID.
	 * @param array $options    `generated_at`, `include_attendance`, `include_evidence`.
	 * @return array|WP_Error
	 */
	public static function trainee_report( $trainee_id, $program_id = 0, array $options = array() ) {
		$trainee = WP_MCP_AI_Robotics_Training_Progress_Service::format_trainee( $trainee_id );
		if ( null === $trainee ) {
			return new WP_Error(
				'robotics_trainee_not_found',
				__( 'The requested trainee was not found.', 'mcp-ai-wpoos-pro' ),
				array( 'trainee_id' => absint( $trainee_id ) )
			);
		}

		$program_id = absint( $program_id );
		if ( 0 === $program_id ) {
			$program_id = (int) $trainee['program_id'];
		}

		$include_attendance = ! isset( $options['include_attendance'] ) || (bool) $options['include_attendance'];
		$include_evidence   = ! isset( $options['include_evidence'] ) || (bool) $options['include_evidence'];
		$generated_at       = isset( $options['generated_at'] ) ? (string) $options['generated_at'] : gmdate( 'c' );

		$summary      = WP_MCP_AI_Robotics_Training_Progress_Service::summary( $trainee['id'], $program_id );
		$program_post = $program_id > 0 ? get_post( $program_id ) : null;
		$program_name = ( $program_post instanceof WP_Post ) ? (string) $program_post->post_title : '';

		$report = array(
			'trainee'                 => array(
				'id'           => (int) $trainee['id'],
				'handle'       => $trainee['handle'],
				'display_name' => $trainee['display_name'],
				'role'         => $trainee['role'],
				'cohort'       => $trainee['cohort'],
			),
			'program_id'              => $program_id,
			'program_name'            => $program_name,
			'generated_at'            => $generated_at,
			'completion_pct'          => (float) $summary['completion_pct'],
			'assigned_completion_pct' => (float) $summary['assigned_completion_pct'],
			'attendance_pct'          => (float) $summary['attendance_pct'],
			'lessons'                 => $summary['lessons'],
			'competencies_earned'     => $summary['competencies_earned'],
			'next_lesson'             => $summary['next_lesson'],
			'open_returns'            => $summary['open_returns'],
			'denominators'            => $summary['denominators'],
		);

		if ( $include_attendance ) {
			$report['attendance'] = $summary['attendance'];
		}
		if ( $include_evidence ) {
			$report['evidence_count'] = (int) $summary['evidence_count'];
		}

		$report['markdown'] = self::progress_markdown( $report );

		return $report;
	}

	/**
	 * Render a progress report as deterministic Markdown.
	 *
	 * @param array $report Report array from trainee_report().
	 * @return string
	 */
	public static function progress_markdown( array $report ) {
		$trainee = isset( $report['trainee'] ) ? $report['trainee'] : array();
		$lines   = array();

		$name    = isset( $trainee['display_name'] ) ? (string) $trainee['display_name'] : '';
		$handle  = isset( $trainee['handle'] ) ? (string) $trainee['handle'] : '';
		$lines[] = sprintf( '# Progress Report — %1$s (%2$s)', $name, $handle );
		$lines[] = '';
		if ( ! empty( $report['program_name'] ) ) {
			$lines[] = sprintf( 'Program: %s', (string) $report['program_name'] );
		}
		if ( ! empty( $report['generated_at'] ) ) {
			$lines[] = sprintf( 'Generated: %s', (string) $report['generated_at'] );
		}
		$lines[] = '';

		$denom   = isset( $report['denominators'] ) ? $report['denominators'] : array();
		$lines[] = '## Summary';
		$lines[] = sprintf(
			'- Completion: %1$s%% (%2$d/%3$d published lessons)',
			self::format_pct( (float) $report['completion_pct'] ),
			isset( $denom['passed_lessons'] ) ? (int) $denom['passed_lessons'] : 0,
			isset( $denom['published_lessons'] ) ? (int) $denom['published_lessons'] : 0
		);
		$lines[] = sprintf(
			'- Assigned completion: %1$s%% (%2$d assigned lessons)',
			self::format_pct( (float) $report['assigned_completion_pct'] ),
			isset( $denom['assigned_lessons'] ) ? (int) $denom['assigned_lessons'] : 0
		);
		$lines[] = sprintf(
			'- Attendance: %1$s%% (%2$d completed session(s) with attendance)',
			self::format_pct( (float) $report['attendance_pct'] ),
			isset( $denom['completed_sessions_with_attendance'] ) ? (int) $denom['completed_sessions_with_attendance'] : 0
		);
		if ( isset( $report['evidence_count'] ) ) {
			$lines[] = sprintf( '- Passed checkoffs with evidence: %d', (int) $report['evidence_count'] );
		}
		$lines[] = '';

		$lines[] = '## Competencies Earned';
		if ( empty( $report['competencies_earned'] ) ) {
			$lines[] = '- None yet';
		} else {
			foreach ( $report['competencies_earned'] as $code ) {
				$lines[] = '- ' . (string) $code;
			}
		}
		$lines[] = '';

		$lines[] = '## Next Lesson';
		if ( ! empty( $report['next_lesson'] ) && is_array( $report['next_lesson'] ) ) {
			$next    = $report['next_lesson'];
			$lines[] = sprintf( '- %1$s (%2$s)', isset( $next['title'] ) ? (string) $next['title'] : '', isset( $next['slug'] ) ? (string) $next['slug'] : '' );
			if ( ! empty( $next['objectives'] ) && is_array( $next['objectives'] ) ) {
				foreach ( $next['objectives'] as $objective ) {
					$lines[] = '  - ' . (string) $objective;
				}
			}
		} else {
			$lines[] = '- All published lessons are complete';
		}
		$lines[] = '';

		$lines[] = '## Open Returns';
		if ( empty( $report['open_returns'] ) ) {
			$lines[] = '- None';
		} else {
			foreach ( $report['open_returns'] as $return ) {
				$lines[] = sprintf(
					'- Lesson #%1$d (attempt %2$d): %3$s',
					isset( $return['lesson_id'] ) ? (int) $return['lesson_id'] : 0,
					isset( $return['attempt'] ) ? (int) $return['attempt'] : 1,
					isset( $return['notes'] ) ? (string) $return['notes'] : ''
				);
			}
		}
		$lines[] = '';

		$lines[] = '## Lessons';
		$items   = isset( $report['lessons']['items'] ) && is_array( $report['lessons']['items'] ) ? $report['lessons']['items'] : array();
		if ( empty( $items ) ) {
			$lines[] = '- No published lessons';
		} else {
			foreach ( $items as $item ) {
				$lines[] = sprintf(
					'- [%1$s] %2$s — %3$s',
					isset( $item['status'] ) ? (string) $item['status'] : '',
					isset( $item['slug'] ) ? (string) $item['slug'] : '',
					isset( $item['title'] ) ? (string) $item['title'] : ''
				);
			}
		}

		if ( isset( $report['attendance'] ) && is_array( $report['attendance'] ) ) {
			$lines[] = '';
			$lines[] = '## Attendance';
			foreach ( array( 'present', 'late', 'absent', 'excused' ) as $state ) {
				$lines[] = sprintf( '- %1$s: %2$d', ucfirst( $state ), isset( $report['attendance'][ $state ] ) ? (int) $report['attendance'][ $state ] : 0 );
			}
		}

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Build a deterministic pit report from one or more run records.
	 *
	 * @param array $runs    Formatted run arrays.
	 * @param array $options Title, program name, generated_at.
	 * @return array{markdown:string,data:array<string,mixed>}
	 */
	public static function pit_report( array $runs, array $options = array() ) {
		$title        = isset( $options['title'] ) && '' !== trim( (string) $options['title'] ) ? sanitize_text_field( (string) $options['title'] ) : __( 'Pit Run Review', 'mcp-ai-wpoos-pro' );
		$generated_at = isset( $options['generated_at'] ) ? (string) $options['generated_at'] : gmdate( 'c' );
		$program_name = isset( $options['program_name'] ) ? (string) $options['program_name'] : '';

		$lines   = array();
		$lines[] = '# ' . $title;
		$lines[] = '';
		if ( '' !== $program_name ) {
			$lines[] = 'Program: ' . $program_name;
		}
		$lines[] = 'Generated: ' . $generated_at;
		$lines[] = '';

		$runs_data   = array();
		$anomalies   = array();
		$checks      = array();
		$comparisons = array();
		$check_text  = self::next_checks_map();

		$base_run = null;

		foreach ( $runs as $run ) {
			$run_id        = isset( $run['id'] ) ? (int) $run['id'] : 0;
			$label         = isset( $run['label'] ) ? (string) $run['label'] : '';
			$metrics       = isset( $run['metrics'] ) && is_array( $run['metrics'] ) ? $run['metrics'] : array();
			$coverage      = isset( $run['coverage'] ) && is_array( $run['coverage'] ) ? $run['coverage'] : array();
			$run_anomalies = isset( $run['anomalies'] ) && is_array( $run['anomalies'] ) ? $run['anomalies'] : array();

			$lines[] = sprintf( '## Run #%1$d — %2$s', $run_id, $label );
			$lines[] = '';
			$lines[] = sprintf(
				'- Recorded: %1$s',
				isset( $run['recorded_at'] ) ? (string) $run['recorded_at'] : ''
			);
			$lines[] = sprintf(
				'- Revision: %1$s | Battery: %2$s | Format: %3$s',
				isset( $run['robot_revision'] ) ? (string) $run['robot_revision'] : '',
				isset( $run['battery'] ) ? (string) $run['battery'] : '',
				isset( $run['format'] ) ? (string) $run['format'] : ''
			);
			$lines[] = '';

			$lines[] = '| Metric | Value | Unit |';
			$lines[] = '| --- | --- | --- |';
			foreach ( $metrics as $metric_key => $metric ) {
				if ( ! is_array( $metric ) || empty( $metric['available'] ) || ! array_key_exists( 'value', $metric ) ) {
					continue;
				}
				$value = $metric['value'];
				if ( is_bool( $value ) ) {
					$value = $value ? 'true' : 'false';
				} elseif ( is_float( $value ) ) {
					$value = self::format_number( $value );
				} elseif ( is_array( $value ) ) {
					$value = implode( ', ', array_map( 'strval', $value ) );
				}
				$lines[] = sprintf( '| %1$s | %2$s | %3$s |', (string) $metric_key, (string) $value, isset( $metric['unit'] ) ? (string) $metric['unit'] : '' );
			}
			$lines[] = '';

			$lines[] = sprintf(
				'Coverage: timestamps=%1$s, voltage=%2$s, loop_time=%3$s, can_utilization=%4$s, motor_currents=%5$d, missing=%6$s',
				! empty( $coverage['timestamps'] ) ? 'yes' : 'no',
				! empty( $coverage['voltage'] ) ? 'yes' : 'no',
				! empty( $coverage['loop_time'] ) ? 'yes' : 'no',
				! empty( $coverage['can_utilization'] ) ? 'yes' : 'no',
				isset( $coverage['motor_currents'] ) ? (int) $coverage['motor_currents'] : 0,
				isset( $coverage['missing_roles'] ) && is_array( $coverage['missing_roles'] ) ? implode( ', ', $coverage['missing_roles'] ) : ''
			);
			$lines[] = '';

			foreach ( $run_anomalies as $anomaly ) {
				if ( ! is_array( $anomaly ) || empty( $anomaly['code'] ) ) {
					continue;
				}
				$code        = (string) $anomaly['code'];
				$lines[]     = sprintf(
					'- **%1$s** — %2$s',
					$code,
					isset( $anomaly['message'] ) ? (string) $anomaly['message'] : ''
				);
				$anomalies[] = array(
					'run_id'  => $run_id,
					'code'    => $code,
					'message' => isset( $anomaly['message'] ) ? (string) $anomaly['message'] : '',
				);
				if ( isset( $check_text[ $code ] ) && ! in_array( $code, $checks, true ) ) {
					$checks[] = $code;
				}
			}

			$runs_data[] = array(
				'run_id'         => $run_id,
				'label'          => $label,
				'recorded_at'    => isset( $run['recorded_at'] ) ? (string) $run['recorded_at'] : '',
				'robot_revision' => isset( $run['robot_revision'] ) ? (string) $run['robot_revision'] : '',
				'battery'        => isset( $run['battery'] ) ? (string) $run['battery'] : '',
				'format'         => isset( $run['format'] ) ? (string) $run['format'] : '',
				'metrics'        => $metrics,
				'coverage'       => $coverage,
			);

			if ( null === $base_run ) {
				$base_run = array(
					'run_id'  => $run_id,
					'label'   => $label,
					'metrics' => $metrics,
				);
			} else {
				$compared      = WP_MCP_AI_Robotics_Training_Run_Metrics::compare( $base_run['metrics'], $metrics );
				$comparisons[] = array(
					'base_run_id'        => $base_run['run_id'],
					'compare_run_id'     => $run_id,
					'deltas'             => $compared['deltas'],
					'missing_in_base'    => $compared['missing_in_base'],
					'missing_in_compare' => $compared['missing_in_compare'],
				);
			}
		}

		if ( ! empty( $comparisons ) ) {
			$lines[] = '## Comparison (vs first run)';
			$lines[] = '';
			foreach ( $comparisons as $comparison ) {
				$lines[] = sprintf( '### Run #%1$d vs run #%2$d', $comparison['base_run_id'], $comparison['compare_run_id'] );
				foreach ( $comparison['deltas'] as $delta ) {
					$lines[] = sprintf(
						'- %1$s: %2$s → %3$s (%4$s %5$s)',
						$delta['metric'],
						self::format_number( (float) $delta['base'] ),
						self::format_number( (float) $delta['compare'] ),
						( $delta['delta'] >= 0 ? '+' : '' ) . self::format_number( (float) $delta['delta'] ),
						$delta['unit']
					);
				}
				if ( ! empty( $comparison['missing_in_base'] ) ) {
					$lines[] = '- Missing in base: ' . implode( ', ', $comparison['missing_in_base'] );
				}
				if ( ! empty( $comparison['missing_in_compare'] ) ) {
					$lines[] = '- Missing in compare: ' . implode( ', ', $comparison['missing_in_compare'] );
				}
				$lines[] = '';
			}
		}

		$lines[] = '## Next checks';
		$lines[] = '';
		if ( empty( $checks ) ) {
			$lines[] = '- No anomalies detected in the imported runs.';
		} else {
			foreach ( $checks as $code ) {
				$lines[] = '- ' . $check_text[ $code ];
			}
		}

		return array(
			'markdown' => implode( "\n", $lines ) . "\n",
			'data'     => array(
				'title'        => $title,
				'generated_at' => $generated_at,
				'program_name' => $program_name,
				'runs'         => $runs_data,
				'anomalies'    => $anomalies,
				'comparisons'  => $comparisons,
				'next_checks'  => $checks,
			),
		);
	}

	/**
	 * Map anomaly codes to deterministic "next check" advice.
	 *
	 * @return array<string,string>
	 */
	public static function next_checks_map() {
		return array(
			'voltage_below_threshold'  => __( 'Check the battery charge, main breaker, and power connectors.', 'mcp-ai-wpoos-pro' ),
			'loop_overrun'             => __( 'Look for blocking calls or long operations inside the robot periodic loop.', 'mcp-ai-wpoos-pro' ),
			'can_utilization_high'     => __( 'Review CAN bus utilisation and device status frames.', 'mcp-ai-wpoos-pro' ),
			'motor_current_over_limit' => __( 'Check the mechanism for binding and verify stator current limits.', 'mcp-ai-wpoos-pro' ),
			'missing_channels'         => __( 'Confirm the export includes the missing channels, or supply an explicit channel_map.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Format a percentage with one decimal place.
	 *
	 * @param float $value Percentage value.
	 * @return string
	 */
	private static function format_pct( $value ) {
		return number_format( (float) $value, 1, '.', '' );
	}

	/**
	 * Format a number deterministically (up to 6 decimals, trimmed).
	 *
	 * @param float $value Value.
	 * @return string
	 */
	private static function format_number( $value ) {
		$formatted = sprintf( '%.6F', (float) $value );
		$formatted = rtrim( rtrim( $formatted, '0' ), '.' );
		return '' === $formatted ? '0' : $formatted;
	}
}
