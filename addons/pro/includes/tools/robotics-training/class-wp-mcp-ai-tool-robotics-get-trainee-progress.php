<?php
/**
 * Robotics tool: get trainee progress.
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
 * Returns the deterministic progress summary for one trainee.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Get_Trainee_Progress extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_get_trainee_progress';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Get Trainee Progress', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Return a trainee progress summary (completion, assigned completion, attendance, competencies, next lesson, open returns, denominators).', 'mcp-ai-wpoos-pro' );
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
		return array( 'pro', 'read-only', 'local-only', 'database-read', 'requires-capability', 'pii-data' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'trainee_id' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Trainee ID.', 'mcp-ai-wpoos-pro' ),
				),
				'program_id' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Optional programme ID override (defaults to the trainee programme).', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'trainee_id' ),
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

		$trainee = WP_MCP_AI_Robotics_Training_Progress_Service::format_trainee( isset( $arguments['trainee_id'] ) ? absint( $arguments['trainee_id'] ) : 0 );
		if ( null === $trainee ) {
			return new WP_Error(
				'robotics_trainee_not_found',
				__( 'The requested trainee was not found.', 'mcp-ai-wpoos-pro' )
			);
		}

		$program_id = isset( $arguments['program_id'] ) ? absint( $arguments['program_id'] ) : 0;
		if ( 0 === $program_id ) {
			$program_id = (int) $trainee['program_id'];
		}

		$summary = WP_MCP_AI_Robotics_Training_Progress_Service::summary( (int) $trainee['id'], $program_id );

		return array(
			'success'                 => true,
			'trainee'                 => array(
				'id'           => (int) $trainee['id'],
				'handle'       => $trainee['handle'],
				'display_name' => $trainee['display_name'],
				'role'         => $trainee['role'],
				'cohort'       => $trainee['cohort'],
				'status'       => $trainee['status'],
			),
			'program_id'              => $program_id,
			'completion_pct'          => $summary['completion_pct'],
			'assigned_completion_pct' => $summary['assigned_completion_pct'],
			'attendance_pct'          => $summary['attendance_pct'],
			'lessons'                 => $summary['lessons'],
			'competencies_earned'     => $summary['competencies_earned'],
			'next_lesson'             => $summary['next_lesson'],
			'evidence_count'          => $summary['evidence_count'],
			'open_returns'            => $summary['open_returns'],
			'attendance'              => $summary['attendance'],
			'denominators'            => $summary['denominators'],
		);
	}
}
