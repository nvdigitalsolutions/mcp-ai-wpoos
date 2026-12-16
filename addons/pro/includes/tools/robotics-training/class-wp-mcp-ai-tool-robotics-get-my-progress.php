<?php
/**
 * Robotics tool: self-service progress for the current user.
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
 * Returns the current user's own progress (no trainee_id argument exists).
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Get_My_Progress extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_get_my_progress';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Get My Progress', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Return the signed-in user\'s own trainee progress when self-service progress is enabled and their account is linked to a trainee record.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_required_capability() {
		return 'read';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_capability_flags() {
		return array( 'pro', 'read-only', 'local-only', 'database-read', 'requires-capability' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'program_id' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Optional programme filter when the user is linked in several programmes.', 'mcp-ai-wpoos-pro' ),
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

		if ( ! WP_MCP_AI_Robotics_Training_Settings::get( 'allow_self_service_progress', false ) ) {
			return new WP_Error(
				'robotics_self_service_disabled',
				__( 'Self-service progress is disabled in the Robotics Training settings.', 'mcp-ai-wpoos-pro' )
			);
		}

		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return new WP_Error(
				'robotics_forbidden',
				__( 'A signed-in user is required.', 'mcp-ai-wpoos-pro' )
			);
		}

		$meta_query = array(
			array(
				'key'     => '_rt_trainee_user_id',
				'value'   => $user_id,
				'compare' => '=',
				'type'    => 'NUMERIC',
			),
		);
		if ( ! empty( $arguments['program_id'] ) ) {
			$meta_query[] = array(
				'key'     => '_rt_trainee_program_id',
				'value'   => absint( $arguments['program_id'] ),
				'compare' => '=',
				'type'    => 'NUMERIC',
			);
		}

		$ids = get_posts(
			array(
				'post_type'      => WP_MCP_AI_Robotics_Training_Trainee_CPT::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Current user only.
			)
		);

		if ( empty( $ids ) ) {
			return new WP_Error(
				'robotics_trainee_not_linked',
				__( 'Your account is not linked to a trainee record.', 'mcp-ai-wpoos-pro' )
			);
		}

		$trainee = WP_MCP_AI_Robotics_Training_Progress_Service::format_trainee( (int) $ids[0] );
		if ( null === $trainee ) {
			return new WP_Error(
				'robotics_trainee_not_linked',
				__( 'Your account is not linked to a trainee record.', 'mcp-ai-wpoos-pro' )
			);
		}

		$summary = WP_MCP_AI_Robotics_Training_Progress_Service::summary( (int) $trainee['id'], (int) $trainee['program_id'] );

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
			'program_id'              => (int) $trainee['program_id'],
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
