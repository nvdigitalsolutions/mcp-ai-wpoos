<?php
/**
 * Robotics tool: get lesson.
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
 * Returns one lesson with prerequisites and the next lesson.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Get_Lesson extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_get_lesson';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Get Lesson', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Get a robotics training lesson by ID or slug, including objectives, tasks, checkoff criteria, prerequisites and the next lesson.', 'mcp-ai-wpoos-pro' );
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
				'lesson_id'  => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Lesson ID.', 'mcp-ai-wpoos-pro' ),
				),
				'slug'       => array(
					'type'        => 'string',
					'description' => __( 'Lesson slug (requires program_id or the default programme).', 'mcp-ai-wpoos-pro' ),
				),
				'program_id' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Programme ID used when resolving by slug.', 'mcp-ai-wpoos-pro' ),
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

		$lesson = null;
		if ( ! empty( $arguments['lesson_id'] ) ) {
			$lesson = WP_MCP_AI_Robotics_Training_Curriculum_Service::get_lesson( absint( $arguments['lesson_id'] ) );
		} elseif ( ! empty( $arguments['slug'] ) ) {
			$program_id = $this->resolve_program_id( $arguments );
			if ( is_wp_error( $program_id ) ) {
				return $program_id;
			}
			$lesson = WP_MCP_AI_Robotics_Training_Curriculum_Service::get_lesson_by_slug( $program_id, (string) $arguments['slug'] );
		}

		if ( null === $lesson ) {
			return new WP_Error(
				'robotics_lesson_not_found',
				__( 'The requested lesson was not found.', 'mcp-ai-wpoos-pro' )
			);
		}

		$prerequisites = array();
		foreach ( $lesson['prerequisites'] as $prereq_id ) {
			$prereq = WP_MCP_AI_Robotics_Training_Curriculum_Service::get_lesson( $prereq_id );
			if ( null === $prereq ) {
				$prerequisites[] = array(
					'id'      => (int) $prereq_id,
					'missing' => true,
				);
				continue;
			}
			$prerequisites[] = array(
				'id'     => $prereq['id'],
				'slug'   => $prereq['slug'],
				'title'  => $prereq['title'],
				'status' => $prereq['status'],
			);
		}

		// Next lesson in the same programme (ordered by order, ID).
		$next_lesson = null;
		if ( $lesson['program_id'] > 0 ) {
			$published   = WP_MCP_AI_Robotics_Training_Curriculum_Service::list_lessons(
				$lesson['program_id'],
				array( 'status' => 'published' )
			);
			$found_index = null;
			foreach ( $published as $index => $candidate ) {
				if ( (int) $candidate['id'] === (int) $lesson['id'] ) {
					$found_index = $index;
					break;
				}
			}
			if ( null !== $found_index && isset( $published[ $found_index + 1 ] ) ) {
				$next        = $published[ $found_index + 1 ];
				$next_lesson = array(
					'id'    => $next['id'],
					'slug'  => $next['slug'],
					'title' => $next['title'],
					'order' => $next['order'],
				);
			}
		}

		return array(
			'success'       => true,
			'lesson'        => $lesson,
			'prerequisites' => $prerequisites,
			'next_lesson'   => $next_lesson,
			'okf_available' => class_exists( 'WP_MCP_AI_OKF_Reader' ),
		);
	}
}
