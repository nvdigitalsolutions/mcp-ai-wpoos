<?php
/**
 * Robotics tool: record a checkoff transition.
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
 * Records a checkoff status transition with rubric and evidence.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Record_Checkoff extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_record_checkoff';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Record Checkoff', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Transition a trainee checkoff (assigned → in_progress → submitted → passed / returned / waived) with rubric results, evidence and mentor notes.', 'mcp-ai-wpoos-pro' );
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
		return array( 'pro', 'write', 'local-only', 'database-write', 'requires-capability', 'state-changing' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'checkoff_id' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Checkoff ID. Alternatively supply trainee_id + lesson_id.', 'mcp-ai-wpoos-pro' ),
				),
				'trainee_id'  => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Trainee ID (with lesson_id).', 'mcp-ai-wpoos-pro' ),
				),
				'lesson_id'   => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Lesson ID (with trainee_id).', 'mcp-ai-wpoos-pro' ),
				),
				'status'      => array(
					'type'        => 'string',
					'enum'        => WP_MCP_AI_Robotics_Training_Standards::checkoff_status(),
					'description' => __( 'Target status.', 'mcp-ai-wpoos-pro' ),
				),
				'rubric'      => array(
					'type'        => 'array',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'criterion_id' => array(
								'type' => 'string',
							),
							'met'          => array(
								'type' => 'boolean',
							),
							'comment'      => array(
								'type' => 'string',
							),
						),
						'required'   => array( 'criterion_id', 'met' ),
					),
					'description' => __( 'Rubric results keyed by lesson criterion id.', 'mcp-ai-wpoos-pro' ),
				),
				'evidence'    => array(
					'type'        => 'array',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'type'  => array(
								'type' => 'string',
								'enum' => WP_MCP_AI_Robotics_Training_Standards::evidence_types(),
							),
							'url'   => array( 'type' => 'string' ),
							'label' => array( 'type' => 'string' ),
							'ref'   => array( 'type' => 'string' ),
						),
						'required'   => array( 'type' ),
					),
					'description' => __( 'Evidence items.', 'mcp-ai-wpoos-pro' ),
				),
				'notes'       => array(
					'type'        => 'string',
					'description' => __( 'Mentor notes (required when waiving).', 'mcp-ai-wpoos-pro' ),
				),
				'mentor_id'   => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Optional mentor user ID (honoured only for users with edit_others_posts).', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'status' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Allowed state-machine transitions.
	 *
	 * @return array<string,string[]>
	 */
	private static function transitions() {
		return array(
			'assigned'    => array( 'in_progress', 'submitted', 'waived' ),
			'in_progress' => array( 'submitted', 'waived' ),
			'submitted'   => array( 'passed', 'returned', 'waived' ),
			'returned'    => array( 'submitted', 'passed', 'waived' ),
			'passed'      => array(),
			'waived'      => array(),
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

		if ( ! empty( $arguments['checkoff_id'] ) ) {
			$checkoff = WP_MCP_AI_Robotics_Training_Progress_Service::format_checkoff( absint( $arguments['checkoff_id'] ) );
		} elseif ( ! empty( $arguments['trainee_id'] ) && ! empty( $arguments['lesson_id'] ) ) {
			$checkoff = WP_MCP_AI_Robotics_Training_Progress_Service::find_checkoff( absint( $arguments['trainee_id'] ), absint( $arguments['lesson_id'] ) );
		} else {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'Provide checkoff_id or both trainee_id and lesson_id.', 'mcp-ai-wpoos-pro' )
			);
		}

		if ( null === $checkoff ) {
			return new WP_Error(
				'robotics_checkoff_not_found',
				__( 'The requested checkoff was not found.', 'mcp-ai-wpoos-pro' )
			);
		}

		$status = isset( $arguments['status'] ) ? sanitize_key( (string) $arguments['status'] ) : '';
		if ( ! in_array( $status, WP_MCP_AI_Robotics_Training_Standards::checkoff_status(), true ) ) {
			return new WP_Error(
				'robotics_invalid_status',
				__( 'The requested checkoff status is not valid.', 'mcp-ai-wpoos-pro' ),
				array( 'status' => $status )
			);
		}

		$consent = $this->require_trainee_consent( (int) $checkoff['trainee_id'] );
		if ( is_wp_error( $consent ) ) {
			return $consent;
		}

		$lesson = WP_MCP_AI_Robotics_Training_Curriculum_Service::get_lesson( (int) $checkoff['lesson_id'] );
		if ( null === $lesson ) {
			return new WP_Error(
				'robotics_lesson_not_found',
				__( 'The lesson attached to this checkoff was not found.', 'mcp-ai-wpoos-pro' )
			);
		}

		$criteria_ids = array_map(
			static function ( $criterion ) {
				return (string) $criterion['id'];
			},
			$lesson['checkoff_criteria']
		);

		// Build the rubric list (validated against the lesson's criteria).
		$rubric_list = array();
		$rubric_src  = isset( $arguments['rubric'] ) && is_array( $arguments['rubric'] ) ? $arguments['rubric'] : null;
		if ( null !== $rubric_src ) {
			foreach ( $rubric_src as $entry ) {
				if ( ! is_array( $entry ) || empty( $entry['criterion_id'] ) ) {
					continue;
				}
				$criterion_id = sanitize_key( (string) $entry['criterion_id'] );
				if ( ! in_array( $criterion_id, $criteria_ids, true ) ) {
					return new WP_Error(
						'robotics_rubric_mismatch',
						/* translators: %s: criterion id */
						sprintf( __( 'Criterion "%s" does not belong to this lesson.', 'mcp-ai-wpoos-pro' ), $criterion_id ),
						array( 'criterion_id' => $criterion_id )
					);
				}
				$rubric_list[] = array(
					'criterion_id' => $criterion_id,
					'met'          => ! empty( $entry['met'] ),
					'comment'      => isset( $entry['comment'] ) ? sanitize_textarea_field( (string) $entry['comment'] ) : '',
				);
			}
		} else {
			foreach ( $checkoff['rubric'] as $entry ) {
				if ( ! is_array( $entry ) || empty( $entry['criterion_id'] ) ) {
					continue;
				}
				$rubric_list[] = array(
					'criterion_id' => sanitize_key( (string) $entry['criterion_id'] ),
					'met'          => ! empty( $entry['met'] ),
					'comment'      => isset( $entry['comment'] ) ? (string) $entry['comment'] : '',
				);
			}
		}

		if ( 'passed' === $status ) {
			$met_map = array();
			foreach ( $rubric_list as $entry ) {
				$met_map[ $entry['criterion_id'] ] = (bool) $entry['met'];
			}
			$missing = array();
			foreach ( $lesson['checkoff_criteria'] as $criterion ) {
				if ( ! empty( $criterion['required'] ) && empty( $met_map[ $criterion['id'] ] ) ) {
					$missing[] = $criterion['id'];
				}
			}
			if ( ! empty( $missing ) ) {
				return new WP_Error(
					'robotics_required_criteria_unmet',
					__( 'Every required rubric criterion must be met before passing this checkoff.', 'mcp-ai-wpoos-pro' ),
					array( 'missing_criteria' => $missing )
				);
			}
		}

		$notes = isset( $arguments['notes'] ) ? sanitize_textarea_field( (string) $arguments['notes'] ) : $checkoff['notes'];
		if ( 'waived' === $status && '' === trim( $notes ) ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'A note is required when waiving a checkoff.', 'mcp-ai-wpoos-pro' )
			);
		}

		// Evidence: validate and limit when supplied; otherwise keep existing.
		if ( isset( $arguments['evidence'] ) ) {
			$evidence = $this->sanitize_evidence( $arguments['evidence'] );
			if ( is_wp_error( $evidence ) ) {
				return $evidence;
			}
		} else {
			$evidence = $checkoff['evidence'];
		}

		// State machine.
		$current     = $checkoff['status'];
		$attempt     = (int) $checkoff['attempt'];
		$signed_at   = $checkoff['signed_at'];
		$transitions = self::transitions();

		if ( $status !== $current ) {
			$allowed = isset( $transitions[ $current ] ) ? $transitions[ $current ] : array();
			if ( ! in_array( $status, $allowed, true ) ) {
				return new WP_Error(
					'robotics_invalid_status',
					/* translators: 1: current status, 2: target status */
					sprintf( __( 'Cannot transition a checkoff from %1$s to %2$s.', 'mcp-ai-wpoos-pro' ), $current, $status ),
					array(
						'from' => $current,
						'to'   => $status,
					)
				);
			}
			if ( 'returned' === $current && in_array( $status, array( 'submitted', 'passed' ), true ) ) {
				++$attempt;
			}
			if ( in_array( $status, array( 'passed', 'waived', 'returned' ), true ) ) {
				$signed_at = gmdate( 'c' );
			}
		}

		$mentor_id = get_current_user_id();
		if ( ! empty( $arguments['mentor_id'] ) && current_user_can( 'edit_others_posts' ) ) {
			$mentor_id = absint( $arguments['mentor_id'] );
		}

		update_post_meta( $checkoff['id'], '_rt_checkoff_status', $status );
		update_post_meta( $checkoff['id'], '_rt_checkoff_rubric', $rubric_list );
		update_post_meta( $checkoff['id'], '_rt_checkoff_evidence', $evidence );
		update_post_meta( $checkoff['id'], '_rt_checkoff_notes', $notes );
		update_post_meta( $checkoff['id'], '_rt_checkoff_mentor_id', $mentor_id );
		update_post_meta( $checkoff['id'], '_rt_checkoff_signed_at', $signed_at );
		update_post_meta( $checkoff['id'], '_rt_checkoff_attempt', $attempt );

		if ( 'passed' === $status || 'waived' === $status ) {
			$this->audit(
				'checkoff_signed',
				array(
					'checkoff_id' => (int) $checkoff['id'],
					'trainee_id'  => (int) $checkoff['trainee_id'],
					'lesson_id'   => (int) $checkoff['lesson_id'],
					'status'      => $status,
					'attempt'     => $attempt,
				)
			);
		} elseif ( 'returned' === $status ) {
			$this->audit(
				'checkoff_returned',
				array(
					'checkoff_id' => (int) $checkoff['id'],
					'trainee_id'  => (int) $checkoff['trainee_id'],
					'lesson_id'   => (int) $checkoff['lesson_id'],
					'attempt'     => $attempt,
				)
			);
		}

		$formatted = WP_MCP_AI_Robotics_Training_Progress_Service::format_checkoff( $checkoff['id'] );
		$progress  = WP_MCP_AI_Robotics_Training_Progress_Service::summary( (int) $checkoff['trainee_id'], (int) $checkoff['program_id'] );

		return array(
			'success'  => true,
			'checkoff' => $formatted,
			'progress' => $progress,
		);
	}
}
