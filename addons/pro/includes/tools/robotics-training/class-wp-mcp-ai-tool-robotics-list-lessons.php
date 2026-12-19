<?php
/**
 * Robotics tool: list lessons.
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
 * Lists programme lessons with optional status/track filters.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_List_Lessons extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_list_lessons';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics List Lessons', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'List robotics training lessons for a programme, optionally filtered by track or status.', 'mcp-ai-wpoos-pro' );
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
					'description' => __( 'Programme ID (defaults to the configured default programme).', 'mcp-ai-wpoos-pro' ),
				),
				'track_id'   => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Optional track ID filter.', 'mcp-ai-wpoos-pro' ),
				),
				'status'     => array(
					'type'        => 'string',
					'enum'        => array_merge( WP_MCP_AI_Robotics_Training_Standards::lesson_status(), array( 'any' ) ),
					'description' => __( 'Lesson status filter (default published).', 'mcp-ai-wpoos-pro' ),
				),
				'limit'      => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 200,
					'description' => __( 'Maximum lessons to return (default 50).', 'mcp-ai-wpoos-pro' ),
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

		$program_id = $this->resolve_program_id( $arguments );
		if ( is_wp_error( $program_id ) ) {
			return $program_id;
		}

		$status = isset( $arguments['status'] ) ? sanitize_key( (string) $arguments['status'] ) : 'published';
		$limit  = isset( $arguments['limit'] ) ? max( 1, min( 200, absint( $arguments['limit'] ) ) ) : 50;

		$lessons = WP_MCP_AI_Robotics_Training_Curriculum_Service::list_lessons(
			$program_id,
			array(
				'track_id' => isset( $arguments['track_id'] ) ? absint( $arguments['track_id'] ) : 0,
				'status'   => $status,
			)
		);

		$total = count( $lessons );
		if ( $total > $limit ) {
			$lessons = array_slice( $lessons, 0, $limit );
		}

		return array(
			'success' => true,
			'lessons' => $lessons,
			'total'   => $total,
		);
	}
}
