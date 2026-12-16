<?php
/**
 * Robotics Training — Progress Service (deterministic oracle).
 *
 * All percentages, denominators and next-lesson selection are pure PHP
 * functions over stored records. No model computes or overrides a number.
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

require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-standards.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-trainee-cpt.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-checkoff-cpt.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-session-cpt.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-curriculum-service.php';

/**
 * Deterministic progress, checkoff and next-task calculations.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Training_Progress_Service {

	/**
	 * Compute a trainee's progress summary from stored data.
	 *
	 * @param int $trainee_id Trainee post ID.
	 * @param int $program_id Optional program ID (defaults to the trainee's program).
	 * @return array<string,mixed>
	 */
	public static function summary( $trainee_id, $program_id = 0 ) {
		$trainee_id = absint( $trainee_id );
		$program_id = absint( $program_id );

		if ( 0 === $program_id ) {
			$program_id = absint( get_post_meta( $trainee_id, '_rt_trainee_program_id', true ) );
		}

		$lessons   = $program_id > 0 ? WP_MCP_AI_Robotics_Training_Curriculum_Service::list_lessons( $program_id, array( 'status' => 'any' ) ) : array();
		$checkoffs = self::list_checkoffs( $trainee_id, $program_id );
		$sessions  = self::completed_sessions( $program_id );

		$summary               = self::summarize_data( $lessons, $checkoffs, $sessions, $trainee_id );
		$summary['program_id'] = $program_id;

		return $summary;
	}

	/**
	 * Pure progress oracle.
	 *
	 * @param array $lessons   Lesson arrays (id, order, status, prerequisites, competencies, objectives, ...).
	 * @param array $checkoffs Checkoff arrays (lesson_id, trainee_id, status, attempt, notes, evidence, rubric).
	 * @param array $sessions  Completed session arrays with an `attendance` list of `{trainee_id,status}`.
	 * @param int   $trainee_id Trainee ID to score.
	 * @return array<string,mixed>
	 */
	public static function summarize_data( array $lessons, array $checkoffs, array $sessions, $trainee_id ) {
		$trainee_id = (int) $trainee_id;

		// Sort lessons by (order, id) before any calculation.
		usort(
			$lessons,
			function ( $a, $b ) {
				$order_a = isset( $a['order'] ) ? (int) $a['order'] : 0;
				$order_b = isset( $b['order'] ) ? (int) $b['order'] : 0;
				if ( $order_a === $order_b ) {
					return (int) $a['id'] <=> (int) $b['id'];
				}
				return $order_a <=> $order_b;
			}
		);

		$published = array_values(
			array_filter(
				$lessons,
				function ( $lesson ) {
					return isset( $lesson['status'] ) && 'published' === $lesson['status'];
				}
			)
		);

		$trainee_checkoffs = array_values(
			array_filter(
				$checkoffs,
				function ( $checkoff ) use ( $trainee_id ) {
					return ! isset( $checkoff['trainee_id'] ) || (int) $checkoff['trainee_id'] === $trainee_id;
				}
			)
		);

		$passed_ids       = array();
		$assigned_ids     = array();
		$open_returns     = array();
		$evidence_count   = 0;
		$status_by_lesson = array();

		foreach ( $trainee_checkoffs as $checkoff ) {
			$lesson_id = isset( $checkoff['lesson_id'] ) ? (int) $checkoff['lesson_id'] : 0;
			if ( $lesson_id <= 0 ) {
				continue;
			}
			$status                         = isset( $checkoff['status'] ) ? (string) $checkoff['status'] : '';
			$assigned_ids[ $lesson_id ]     = true;
			$status_by_lesson[ $lesson_id ] = $status;

			if ( in_array( $status, array( 'passed', 'waived' ), true ) ) {
				$passed_ids[ $lesson_id ] = true;
				if ( 'passed' === $status && ! empty( $checkoff['evidence'] ) && is_array( $checkoff['evidence'] ) ) {
					++$evidence_count;
				}
			}

			if ( 'returned' === $status ) {
				$open_returns[] = array(
					'lesson_id' => $lesson_id,
					'attempt'   => isset( $checkoff['attempt'] ) ? (int) $checkoff['attempt'] : 1,
					'notes'     => isset( $checkoff['notes'] ) ? (string) $checkoff['notes'] : '',
				);
			}
		}

		$published_ids    = array_map( 'intval', array_column( $published, 'id' ) );
		$passed_published = array_values( array_intersect( $published_ids, array_keys( $passed_ids ) ) );
		$assigned_list    = array_keys( $assigned_ids );

		$published_count = count( $published_ids );
		$assigned_count  = count( $assigned_list );

		$completion_pct          = $published_count > 0 ? round( count( $passed_published ) / $published_count * 100, 1 ) : 0.0;
		$assigned_completion_pct = $assigned_count > 0 ? round( count( array_intersect( array_keys( $passed_ids ), $assigned_list ) ) / $assigned_count * 100, 1 ) : 0.0;

		// Next lesson: first published lesson in order whose prerequisites are
		// all passed and which is not already passed. Each lesson is visited
		// once, so legacy cycles cannot loop forever.
		$next_lesson = null;
		foreach ( $published as $lesson ) {
			$lesson_id = (int) $lesson['id'];
			if ( isset( $passed_ids[ $lesson_id ] ) ) {
				continue;
			}
			$prereqs   = isset( $lesson['prerequisites'] ) && is_array( $lesson['prerequisites'] ) ? array_map( 'intval', $lesson['prerequisites'] ) : array();
			$satisfied = true;
			foreach ( $prereqs as $prereq_id ) {
				if ( ! isset( $passed_ids[ $prereq_id ] ) ) {
					$satisfied = false;
					break;
				}
			}
			if ( $satisfied ) {
				$next_lesson = $lesson;
				break;
			}
		}

		// Competency union over passed/waived lessons.
		$competencies = array();
		foreach ( $lessons as $lesson ) {
			$lesson_id = (int) $lesson['id'];
			if ( ! isset( $passed_ids[ $lesson_id ] ) ) {
				continue;
			}
			if ( isset( $lesson['competencies'] ) && is_array( $lesson['competencies'] ) ) {
				foreach ( $lesson['competencies'] as $code ) {
					$competencies[ (string) $code ] = true;
				}
			}
		}
		$competencies = array_keys( $competencies );
		sort( $competencies );

		// Attendance: only completed sessions count in the denominator.
		$attendance_counts         = array(
			'present' => 0,
			'late'    => 0,
			'absent'  => 0,
			'excused' => 0,
		);
		$attendance_rows           = 0;
		$completed_with_attendance = 0;

		foreach ( $sessions as $session ) {
			if ( isset( $session['status'] ) && 'completed' !== $session['status'] ) {
				continue;
			}
			$rows          = isset( $session['attendance'] ) && is_array( $session['attendance'] ) ? $session['attendance'] : array();
			$session_found = false;
			foreach ( $rows as $row ) {
				if ( ! isset( $row['trainee_id'] ) || (int) $row['trainee_id'] !== $trainee_id ) {
					continue;
				}
				$status = isset( $row['status'] ) ? (string) $row['status'] : '';
				if ( isset( $attendance_counts[ $status ] ) ) {
					++$attendance_counts[ $status ];
					++$attendance_rows;
					$session_found = true;
				}
			}
			if ( $session_found ) {
				++$completed_with_attendance;
			}
		}

		$attendance_pct = $attendance_rows > 0 ? round( ( $attendance_counts['present'] + $attendance_counts['late'] ) / $attendance_rows * 100, 1 ) : 0.0;

		return array(
			'trainee_id'              => $trainee_id,
			'completion_pct'          => (float) $completion_pct,
			'assigned_completion_pct' => (float) $assigned_completion_pct,
			'attendance_pct'          => (float) $attendance_pct,
			'lessons'                 => array(
				'published' => $published_count,
				'passed'    => count( $passed_published ),
				'assigned'  => $assigned_count,
				'remaining' => max( 0, $published_count - count( $passed_published ) ),
				'items'     => self::lesson_items( $published, $passed_ids, $status_by_lesson ),
			),
			'competencies_earned'     => $competencies,
			'next_lesson'             => $next_lesson,
			'evidence_count'          => $evidence_count,
			'open_returns'            => $open_returns,
			'attendance'              => $attendance_counts,
			'passed_lesson_ids'       => array_values( array_map( 'intval', array_keys( $passed_ids ) ) ),
			'denominators'            => array(
				'published_lessons'                  => $published_count,
				'assigned_lessons'                   => $assigned_count,
				'passed_lessons'                     => count( $passed_published ),
				'completed_sessions_with_attendance' => $completed_with_attendance,
				'attendance_rows'                    => $attendance_rows,
			),
		);
	}

	/**
	 * Build per-lesson status items for reports.
	 *
	 * @param array $published     Published lessons.
	 * @param array $passed_ids    Passed lesson IDs set.
	 * @param array $status_by_lesson Checkoff status by lesson ID.
	 * @return array<int,array<string,mixed>>
	 */
	private static function lesson_items( array $published, array $passed_ids, array $status_by_lesson ) {
		$items = array();
		foreach ( $published as $lesson ) {
			$lesson_id = (int) $lesson['id'];
			if ( isset( $passed_ids[ $lesson_id ] ) ) {
				$state = isset( $status_by_lesson[ $lesson_id ] ) ? (string) $status_by_lesson[ $lesson_id ] : 'passed';
			} elseif ( isset( $status_by_lesson[ $lesson_id ] ) ) {
				$state = (string) $status_by_lesson[ $lesson_id ];
			} else {
				$state = 'not_assigned';
			}
			$items[] = array(
				'lesson_id' => $lesson_id,
				'slug'      => isset( $lesson['slug'] ) ? (string) $lesson['slug'] : '',
				'title'     => isset( $lesson['title'] ) ? (string) $lesson['title'] : '',
				'status'    => $state,
			);
		}

		return $items;
	}

	/**
	 * Suggest the next action for a trainee.
	 *
	 * @param int $trainee_id Trainee post ID.
	 * @param int $program_id Optional program ID.
	 * @return array<string,mixed>
	 */
	public static function suggest_next_task( $trainee_id, $program_id = 0 ) {
		$summary = self::summary( $trainee_id, $program_id );

		$open_returns = $summary['open_returns'];
		$next_lesson  = $summary['next_lesson'];

		if ( ! empty( $open_returns ) ) {
			$suggested_action = 'resubmit_checkoff';
		} elseif ( null !== $next_lesson ) {
			$suggested_action = 'start_lesson';
		} else {
			$suggested_action = 'all_done';
		}

		$prerequisites_met     = array();
		$missing_prerequisites = array();
		if ( is_array( $next_lesson ) && ! empty( $next_lesson['prerequisites'] ) ) {
			$passed_ids = isset( $summary['passed_lesson_ids'] ) ? array_map( 'intval', $summary['passed_lesson_ids'] ) : array();
			$lesson_map = self::lesson_slug_map( absint( $summary['program_id'] ) );
			foreach ( $next_lesson['prerequisites'] as $prereq_id ) {
				$slug = isset( $lesson_map[ (int) $prereq_id ] ) ? $lesson_map[ (int) $prereq_id ] : (string) $prereq_id;
				if ( in_array( (int) $prereq_id, $passed_ids, true ) ) {
					$prerequisites_met[] = $slug;
				} else {
					$missing_prerequisites[] = $slug;
				}
			}
		}

		$expanded = null;
		if ( is_array( $next_lesson ) ) {
			$expanded = array(
				'id'                => (int) $next_lesson['id'],
				'slug'              => isset( $next_lesson['slug'] ) ? (string) $next_lesson['slug'] : '',
				'title'             => isset( $next_lesson['title'] ) ? (string) $next_lesson['title'] : '',
				'order'             => isset( $next_lesson['order'] ) ? (int) $next_lesson['order'] : 0,
				'objectives'        => isset( $next_lesson['objectives'] ) ? $next_lesson['objectives'] : array(),
				'sim_task'          => isset( $next_lesson['sim_task'] ) ? (string) $next_lesson['sim_task'] : '',
				'repo_task'         => isset( $next_lesson['repo_task'] ) ? (string) $next_lesson['repo_task'] : '',
				'checkoff_criteria' => isset( $next_lesson['checkoff_criteria'] ) ? $next_lesson['checkoff_criteria'] : array(),
				'competencies'      => isset( $next_lesson['competencies'] ) ? $next_lesson['competencies'] : array(),
				'prerequisites'     => isset( $next_lesson['prerequisites'] ) ? $next_lesson['prerequisites'] : array(),
			);
		}

		return array(
			'suggested_action' => $suggested_action,
			'next_lesson'      => $expanded,
			'open_returns'     => $open_returns,
			'rationale'        => array(
				'prerequisites_met'     => $prerequisites_met,
				'missing_prerequisites' => $missing_prerequisites,
				'open_returns'          => $open_returns,
			),
		);
	}

	/**
	 * Map lesson ID => slug for a program.
	 *
	 * @param int $program_id Program ID.
	 * @return array<int,string>
	 */
	private static function lesson_slug_map( $program_id ) {
		$map = array();
		if ( $program_id <= 0 ) {
			return $map;
		}
		foreach ( WP_MCP_AI_Robotics_Training_Curriculum_Service::list_lessons( $program_id, array( 'status' => 'any' ) ) as $lesson ) {
			$map[ (int) $lesson['id'] ] = (string) $lesson['slug'];
		}

		return $map;
	}

	/**
	 * Load completed session records for progress/attendance calculations.
	 *
	 * @param int $program_id Optional program filter.
	 * @return array<int,array<string,mixed>>
	 */
	public static function completed_sessions( $program_id = 0 ) {
		$query = array(
			'post_type'      => WP_MCP_AI_Robotics_Training_Session_CPT::POST_TYPE,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded session lookup.
				array(
					'key'   => '_rt_session_status',
					'value' => 'completed',
				),
			),
		);

		if ( $program_id > 0 ) {
			$query['meta_query'][] = array(
				'key'     => '_rt_session_program_id',
				'value'   => absint( $program_id ),
				'compare' => '=',
				'type'    => 'NUMERIC',
			);
		}

		$ids      = get_posts( $query );
		$sessions = array();
		foreach ( $ids as $id ) {
			$sessions[] = array(
				'id'         => (int) $id,
				'status'     => (string) get_post_meta( $id, '_rt_session_status', true ),
				'attendance' => self::normalize_attendance( get_post_meta( $id, '_rt_session_attendance', true ) ),
			);
		}

		return $sessions;
	}

	/**
	 * Normalise stored attendance rows.
	 *
	 * @param mixed $raw Stored meta.
	 * @return array<int,array<string,mixed>>
	 */
	public static function normalize_attendance( $raw ) {
		$out = array();
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) || empty( $row['trainee_id'] ) ) {
				continue;
			}
			$out[] = array(
				'trainee_id' => absint( $row['trainee_id'] ),
				'status'     => isset( $row['status'] ) ? (string) $row['status'] : 'absent',
				'minutes'    => isset( $row['minutes'] ) ? absint( $row['minutes'] ) : 0,
				'note'       => isset( $row['note'] ) ? (string) $row['note'] : '',
			);
		}

		return $out;
	}

	/**
	 * Format a trainee post into the minimal public shape.
	 *
	 * @param int $trainee_id Trainee post ID.
	 * @return array<string,mixed>|null
	 */
	public static function format_trainee( $trainee_id ) {
		$trainee_id = absint( $trainee_id );
		$post       = get_post( $trainee_id );
		if ( ! ( $post instanceof WP_Post ) || WP_MCP_AI_Robotics_Training_Trainee_CPT::POST_TYPE !== $post->post_type ) {
			return null;
		}

		return array(
			'id'               => $trainee_id,
			'program_id'       => absint( get_post_meta( $trainee_id, '_rt_trainee_program_id', true ) ),
			'handle'           => (string) get_post_meta( $trainee_id, '_rt_trainee_handle', true ),
			'display_name'     => (string) $post->post_title,
			'role'             => (string) get_post_meta( $trainee_id, '_rt_trainee_role', true ),
			'cohort'           => (string) get_post_meta( $trainee_id, '_rt_trainee_cohort', true ),
			'status'           => (string) get_post_meta( $trainee_id, '_rt_trainee_status', true ),
			'user_id'          => absint( get_post_meta( $trainee_id, '_rt_trainee_user_id', true ) ),
			'consent_recorded' => (bool) get_post_meta( $trainee_id, '_rt_trainee_guardian_consent', true ),
			'consent_method'   => (string) get_post_meta( $trainee_id, '_rt_trainee_consent_method', true ),
			'consent_at'       => (string) get_post_meta( $trainee_id, '_rt_trainee_consent_at', true ),
			'joined_at'        => (string) get_post_meta( $trainee_id, '_rt_trainee_joined_at', true ),
		);
	}

	/**
	 * Format a checkoff post into the canonical array shape.
	 *
	 * @param int $checkoff_id Checkoff post ID.
	 * @return array<string,mixed>|null
	 */
	public static function format_checkoff( $checkoff_id ) {
		$checkoff_id = absint( $checkoff_id );
		$post        = get_post( $checkoff_id );
		if ( ! ( $post instanceof WP_Post ) || WP_MCP_AI_Robotics_Training_Checkoff_CPT::POST_TYPE !== $post->post_type ) {
			return null;
		}

		$rubric   = get_post_meta( $checkoff_id, '_rt_checkoff_rubric', true );
		$evidence = get_post_meta( $checkoff_id, '_rt_checkoff_evidence', true );

		return array(
			'id'          => $checkoff_id,
			'title'       => (string) $post->post_title,
			'program_id'  => absint( get_post_meta( $checkoff_id, '_rt_checkoff_program_id', true ) ),
			'trainee_id'  => absint( get_post_meta( $checkoff_id, '_rt_checkoff_trainee_id', true ) ),
			'lesson_id'   => absint( get_post_meta( $checkoff_id, '_rt_checkoff_lesson_id', true ) ),
			'status'      => (string) get_post_meta( $checkoff_id, '_rt_checkoff_status', true ),
			'rubric'      => is_array( $rubric ) ? $rubric : array(),
			'evidence'    => is_array( $evidence ) ? $evidence : array(),
			'mentor_id'   => absint( get_post_meta( $checkoff_id, '_rt_checkoff_mentor_id', true ) ),
			'assigned_at' => (string) get_post_meta( $checkoff_id, '_rt_checkoff_assigned_at', true ),
			'signed_at'   => (string) get_post_meta( $checkoff_id, '_rt_checkoff_signed_at', true ),
			'attempt'     => max( 1, absint( get_post_meta( $checkoff_id, '_rt_checkoff_attempt', true ) ) ),
			'notes'       => (string) get_post_meta( $checkoff_id, '_rt_checkoff_notes', true ),
			'due_at'      => (string) get_post_meta( $checkoff_id, '_rt_checkoff_due_at', true ),
		);
	}

	/**
	 * List a trainee's checkoffs.
	 *
	 * @param int $trainee_id Trainee ID.
	 * @param int $program_id Optional program filter.
	 * @return array<int,array<string,mixed>>
	 */
	public static function list_checkoffs( $trainee_id, $program_id = 0 ) {
		$trainee_id = absint( $trainee_id );
		if ( $trainee_id <= 0 ) {
			return array();
		}

		$meta_query = array(
			array(
				'key'     => '_rt_checkoff_trainee_id',
				'value'   => $trainee_id,
				'compare' => '=',
				'type'    => 'NUMERIC',
			),
		);
		if ( $program_id > 0 ) {
			$meta_query[] = array(
				'key'     => '_rt_checkoff_program_id',
				'value'   => absint( $program_id ),
				'compare' => '=',
				'type'    => 'NUMERIC',
			);
		}

		$ids = get_posts(
			array(
				'post_type'      => WP_MCP_AI_Robotics_Training_Checkoff_CPT::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded by trainee.
			)
		);

		$out = array();
		foreach ( $ids as $id ) {
			$formatted = self::format_checkoff( (int) $id );
			if ( null !== $formatted ) {
				$out[] = $formatted;
			}
		}

		return $out;
	}

	/**
	 * Find an existing checkoff for a trainee and lesson.
	 *
	 * @param int $trainee_id Trainee ID.
	 * @param int $lesson_id  Lesson ID.
	 * @return array<string,mixed>|null
	 */
	public static function find_checkoff( $trainee_id, $lesson_id ) {
		$ids = get_posts(
			array(
				'post_type'      => WP_MCP_AI_Robotics_Training_Checkoff_CPT::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'DESC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded lookup.
					array(
						'key'     => '_rt_checkoff_trainee_id',
						'value'   => absint( $trainee_id ),
						'compare' => '=',
						'type'    => 'NUMERIC',
					),
					array(
						'key'     => '_rt_checkoff_lesson_id',
						'value'   => absint( $lesson_id ),
						'compare' => '=',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		return empty( $ids ) ? null : self::format_checkoff( (int) $ids[0] );
	}
}
