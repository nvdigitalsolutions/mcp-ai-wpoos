<?php
/**
 * Robotics tool: mark session attendance.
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
 * Records attendance rows for a session (idempotent per trainee).
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Mark_Attendance extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_mark_attendance';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Mark Attendance', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Record attendance for a training session (present/late/absent/excused) and optionally finalise the session status.', 'mcp-ai-wpoos-pro' );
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
				'session_id'     => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Session ID.', 'mcp-ai-wpoos-pro' ),
				),
				'records'        => array(
					'type'        => 'array',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'trainee_id' => array(
								'type'    => 'integer',
								'minimum' => 1,
								'maximum' => self::MAX_SAFE_INTEGER,
							),
							'status'     => array(
								'type' => 'string',
								'enum' => WP_MCP_AI_Robotics_Training_Standards::attendance_status(),
							),
							'minutes'    => array(
								'type'    => 'integer',
								'minimum' => 0,
							),
							'note'       => array( 'type' => 'string' ),
						),
						'required'   => array( 'trainee_id', 'status' ),
					),
					'description' => __( 'Attendance records.', 'mcp-ai-wpoos-pro' ),
				),
				'session_status' => array(
					'type'        => 'string',
					'enum'        => WP_MCP_AI_Robotics_Training_Standards::session_status(),
					'description' => __( 'Optional session status flip (e.g. completed).', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'session_id', 'records' ),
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

		$session_id = isset( $arguments['session_id'] ) ? absint( $arguments['session_id'] ) : 0;
		$session    = WP_MCP_AI_Robotics_Training_Session_Service::format_session( $session_id );
		if ( null === $session ) {
			return new WP_Error(
				'robotics_session_not_found',
				__( 'The requested training session was not found.', 'mcp-ai-wpoos-pro' ),
				array( 'session_id' => $session_id )
			);
		}

		$session_status = isset( $arguments['session_status'] ) ? sanitize_key( (string) $arguments['session_status'] ) : '';
		if ( '' !== $session_status && ! in_array( $session_status, WP_MCP_AI_Robotics_Training_Standards::session_status(), true ) ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'Invalid session status.', 'mcp-ai-wpoos-pro' )
			);
		}

		$records = isset( $arguments['records'] ) && is_array( $arguments['records'] ) ? $arguments['records'] : array();
		if ( empty( $records ) ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'At least one attendance record is required.', 'mcp-ai-wpoos-pro' )
			);
		}

		$clean = array();
		foreach ( $records as $record ) {
			if ( ! is_array( $record ) || empty( $record['trainee_id'] ) ) {
				continue;
			}
			$trainee_id = absint( $record['trainee_id'] );
			$trainee    = WP_MCP_AI_Robotics_Training_Progress_Service::format_trainee( $trainee_id );
			if ( null === $trainee ) {
				return new WP_Error(
					'robotics_trainee_not_found',
					__( 'One or more trainees were not found.', 'mcp-ai-wpoos-pro' ),
					array( 'trainee_id' => $trainee_id )
				);
			}
			$status = isset( $record['status'] ) ? sanitize_key( (string) $record['status'] ) : '';
			if ( ! in_array( $status, WP_MCP_AI_Robotics_Training_Standards::attendance_status(), true ) ) {
				return new WP_Error(
					'robotics_invalid_argument',
					__( 'Invalid attendance status.', 'mcp-ai-wpoos-pro' ),
					array( 'trainee_id' => $trainee_id )
				);
			}
			$clean[] = array(
				'trainee_id' => $trainee_id,
				'status'     => $status,
				'minutes'    => isset( $record['minutes'] ) ? absint( $record['minutes'] ) : 0,
				'note'       => isset( $record['note'] ) ? sanitize_text_field( (string) $record['note'] ) : '',
			);
		}

		if ( empty( $clean ) ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'No valid attendance records were supplied.', 'mcp-ai-wpoos-pro' )
			);
		}

		// Consent gate for every student before any write.
		foreach ( $clean as $row ) {
			$consent = $this->require_trainee_consent( $row['trainee_id'] );
			if ( is_wp_error( $consent ) ) {
				return $consent;
			}
		}

		// Merge into existing attendance (last record wins per trainee).
		$merged = array();
		foreach ( $session['attendance'] as $row ) {
			$merged[ (int) $row['trainee_id'] ] = array(
				'trainee_id' => (int) $row['trainee_id'],
				'status'     => $row['status'],
				'minutes'    => isset( $row['minutes'] ) ? absint( $row['minutes'] ) : 0,
				'note'       => isset( $row['note'] ) ? (string) $row['note'] : '',
			);
		}
		foreach ( $clean as $row ) {
			$merged[ (int) $row['trainee_id'] ] = $row;
		}
		ksort( $merged );
		$attendance = array_values( $merged );

		update_post_meta( $session_id, '_rt_session_attendance', $attendance );
		if ( '' !== $session_status ) {
			update_post_meta( $session_id, '_rt_session_status', $session_status );
		}

		$counts = array(
			'present' => 0,
			'late'    => 0,
			'absent'  => 0,
			'excused' => 0,
		);
		foreach ( $attendance as $row ) {
			if ( isset( $counts[ $row['status'] ] ) ) {
				++$counts[ $row['status'] ];
			}
		}

		return array(
			'success'    => true,
			'session_id' => $session_id,
			'counts'     => $counts,
			'attendance' => $attendance,
		);
	}
}
