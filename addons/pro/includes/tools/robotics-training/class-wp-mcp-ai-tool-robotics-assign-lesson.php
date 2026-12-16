<?php
/**
 * Robotics tool: assign lessons to trainees.
 *
 * @package WP_MCP_AI_Pro
 * @since   1.0.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-tool-base.php';

/**
 * Assigns one or more lessons to one or more trainees (idempotent).
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Assign_Lesson extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_assign_lesson';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Assign Lesson', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Assign a lesson (or every lesson in a track) to trainees by ID or cohort. Reuses existing non-terminal checkoffs and respects the consent gate.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_required_capability() {
		return 'edit_posts';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_capability_flags() {
		return array( 'pro', 'write', 'local-only', 'database-write', 'idempotent', 'requires-capability', 'state-changing' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'program_id'  => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Optional programme ID (derived when omitted).', 'mcp-ai-wpoos-pro' ),
				),
				'lesson_id'   => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Lesson ID to assign.', 'mcp-ai-wpoos-pro' ),
				),
				'track_id'    => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Track ID: assign every published lesson in the track.', 'mcp-ai-wpoos-pro' ),
				),
				'trainee_ids' => array(
					'type'        => 'array',
					'items'       => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => self::MAX_SAFE_INTEGER,
					),
					'description' => __( 'Trainee IDs to assign.', 'mcp-ai-wpoos-pro' ),
				),
				'cohort'      => array(
					'type'        => 'string',
					'description' => __( 'Assign to every trainee in this cohort.', 'mcp-ai-wpoos-pro' ),
				),
				'due_at'      => array(
					'type'        => 'string',
					'description' => __( 'Optional due date/time (ISO 8601).', 'mcp-ai-wpoos-pro' ),
				),
			),
			'additionalProperties' => false,
		);
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		$error = $this->guard();
		if ( $error ) {
			return $error;
		}

		$program_id = $this->resolve_program_id( $arguments, false );
		if ( is_wp_error( $program_id ) ) {
			return $program_id;
		}

		// Resolve lessons.
		$lessons = array();
		if ( ! empty( $arguments['lesson_id'] ) ) {
			$lesson = WP_MCP_AI_Robotics_Training_Curriculum_Service::get_lesson( absint( $arguments['lesson_id'] ) );
			if ( null === $lesson ) {
				return new WP_Error(
					'robotics_lesson_not_found',
					__( 'The requested lesson was not found.', 'mcp-ai-wpoos-pro' )
				);
			}
			$lessons[] = $lesson;
			if ( 0 === $program_id ) {
				$program_id = (int) $lesson['program_id'];
			}
		} elseif ( ! empty( $arguments['track_id'] ) ) {
			if ( 0 === $program_id ) {
				return new WP_Error(
					'robotics_program_not_found',
					__( 'A programme is required when assigning by track.', 'mcp-ai-wpoos-pro' )
				);
			}
			$track_id = absint( $arguments['track_id'] );
			$lessons  = array_values(
				array_filter(
					WP_MCP_AI_Robotics_Training_Curriculum_Service::list_lessons(
						$program_id,
						array(
							'track_id' => $track_id,
							'status'   => 'published',
						)
					),
					static function ( $lesson ) use ( $track_id ) {
						return (int) $lesson['track_id'] === $track_id;
					}
				)
			);
			if ( empty( $lessons ) ) {
				return new WP_Error(
					'robotics_lesson_not_found',
					__( 'No published lessons were found in that track.', 'mcp-ai-wpoos-pro' )
				);
			}
		} else {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'Either lesson_id or track_id is required.', 'mcp-ai-wpoos-pro' )
			);
		}

		// Resolve trainees.
		$trainee_ids = array();
		if ( ! empty( $arguments['trainee_ids'] ) && is_array( $arguments['trainee_ids'] ) ) {
			foreach ( $arguments['trainee_ids'] as $candidate ) {
				$candidate_id = absint( $candidate );
				$trainee      = WP_MCP_AI_Robotics_Training_Progress_Service::format_trainee( $candidate_id );
				if ( null === $trainee ) {
					return new WP_Error(
						'robotics_trainee_not_found',
						__( 'One or more trainees were not found.', 'mcp-ai-wpoos-pro' ),
						array( 'trainee_id' => $candidate_id )
					);
				}
				$trainee_ids[] = $candidate_id;
			}
			$trainee_ids = array_values( array_unique( $trainee_ids ) );
		} elseif ( isset( $arguments['cohort'] ) && '' !== trim( (string) $arguments['cohort'] ) ) {
			$cohort = sanitize_text_field( (string) $arguments['cohort'] );
			$meta   = array(
				array(
					'key'   => '_rt_trainee_cohort',
					'value' => $cohort,
				),
			);
			$prog   = $program_id > 0 ? $program_id : absint( WP_MCP_AI_Robotics_Training_Settings::get( 'default_program_id', 0 ) );
			if ( $prog > 0 ) {
				$meta[] = array(
					'key'     => '_rt_trainee_program_id',
					'value'   => $prog,
					'compare' => '=',
					'type'    => 'NUMERIC',
				);
			}
			$ids = get_posts(
				array(
					'post_type'      => WP_MCP_AI_Robotics_Training_Trainee_CPT::POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_query'     => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded cohort.
				)
			);
			foreach ( $ids as $id ) {
				$trainee_ids[] = (int) $id;
			}
			if ( empty( $trainee_ids ) ) {
				return new WP_Error(
					'robotics_trainee_not_found',
					__( 'No trainees were found in that cohort.', 'mcp-ai-wpoos-pro' )
				);
			}
		} else {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'Provide trainee_ids or cohort.', 'mcp-ai-wpoos-pro' )
			);
		}

		// Consent gate for every trainee before any write (no partial writes).
		foreach ( $trainee_ids as $trainee_id ) {
			$consent = $this->require_trainee_consent( $trainee_id );
			if ( is_wp_error( $consent ) ) {
				return $consent;
			}
		}

		$due_at = '';
		if ( isset( $arguments['due_at'] ) && '' !== trim( (string) $arguments['due_at'] ) ) {
			try {
				$due_at = ( new DateTimeImmutable( trim( (string) $arguments['due_at'] ) ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'c' );
			} catch ( Exception $e ) {
				return new WP_Error(
					'robotics_invalid_argument',
					__( 'The due date could not be parsed.', 'mcp-ai-wpoos-pro' )
				);
			}
		}

		$assigned  = 0;
		$skipped   = 0;
		$checkoffs = array();

		foreach ( $trainee_ids as $trainee_id ) {
			foreach ( $lessons as $lesson ) {
				$existing = WP_MCP_AI_Robotics_Training_Progress_Service::find_checkoff( $trainee_id, (int) $lesson['id'] );
				if ( null !== $existing ) {
					++$skipped;
					$checkoffs[] = array(
						'id'         => (int) $existing['id'],
						'trainee_id' => $trainee_id,
						'lesson_id'  => (int) $lesson['id'],
						'status'     => $existing['status'],
						'reused'     => true,
					);
					continue;
				}

				$checkoff_id = wp_insert_post(
					array(
						'post_type'   => WP_MCP_AI_Robotics_Training_Checkoff_CPT::POST_TYPE,
						'post_title'  => sprintf( 'Checkoff: %1$s — %2$s', $lesson['title'], $this->trainee_label( $trainee_id ) ),
						'post_status' => 'publish',
					),
					true
				);
				if ( is_wp_error( $checkoff_id ) || 0 === (int) $checkoff_id ) {
					return new WP_Error(
						'robotics_invalid_argument',
						__( 'Could not create a checkoff record.', 'mcp-ai-wpoos-pro' )
					);
				}
				$checkoff_id = (int) $checkoff_id;

				update_post_meta( $checkoff_id, '_rt_checkoff_program_id', 0 === $program_id ? (int) $lesson['program_id'] : $program_id );
				update_post_meta( $checkoff_id, '_rt_checkoff_trainee_id', $trainee_id );
				update_post_meta( $checkoff_id, '_rt_checkoff_lesson_id', (int) $lesson['id'] );
				update_post_meta( $checkoff_id, '_rt_checkoff_status', 'assigned' );
				update_post_meta( $checkoff_id, '_rt_checkoff_rubric', array() );
				update_post_meta( $checkoff_id, '_rt_checkoff_evidence', array() );
				update_post_meta( $checkoff_id, '_rt_checkoff_mentor_id', 0 );
				update_post_meta( $checkoff_id, '_rt_checkoff_assigned_at', gmdate( 'c' ) );
				update_post_meta( $checkoff_id, '_rt_checkoff_signed_at', '' );
				update_post_meta( $checkoff_id, '_rt_checkoff_attempt', 1 );
				update_post_meta( $checkoff_id, '_rt_checkoff_notes', '' );
				update_post_meta( $checkoff_id, '_rt_checkoff_due_at', $due_at );

				++$assigned;
				$checkoffs[] = array(
					'id'         => $checkoff_id,
					'trainee_id' => $trainee_id,
					'lesson_id'  => (int) $lesson['id'],
					'status'     => 'assigned',
					'reused'     => false,
				);
			}
		}

		return array(
			'success'   => true,
			'assigned'  => $assigned,
			'skipped'   => $skipped,
			'checkoffs' => $checkoffs,
		);
	}

	/**
	 * Resolve a short trainee label for checkoff titles.
	 *
	 * @param int $trainee_id Trainee ID.
	 * @return string
	 */
	private function trainee_label( $trainee_id ) {
		$trainee = WP_MCP_AI_Robotics_Training_Progress_Service::format_trainee( $trainee_id );

		return null !== $trainee && '' !== $trainee['handle'] ? $trainee['handle'] : '#' . (int) $trainee_id;
	}
}
