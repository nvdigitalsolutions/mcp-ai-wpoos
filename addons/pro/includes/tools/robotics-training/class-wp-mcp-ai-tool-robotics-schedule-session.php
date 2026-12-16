<?php
/**
 * Robotics tool: schedule a training session.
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
 * Creates or updates a session and returns a local ICS export.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Schedule_Session extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_schedule_session';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Schedule Session', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Create or update a training session with UTC storage, IANA timezone validation and a deterministic local ICS export. Makes no network calls.', 'mcp-ai-wpoos-pro' );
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
				'session_id'  => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Optional existing session ID to update.', 'mcp-ai-wpoos-pro' ),
				),
				'program_id'  => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Programme ID.', 'mcp-ai-wpoos-pro' ),
				),
				'lesson_id'   => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Optional lesson ID (0 = office hours).', 'mcp-ai-wpoos-pro' ),
				),
				'title'       => array(
					'type'        => 'string',
					'description' => __( 'Optional session title (derived from the lesson and date when omitted).', 'mcp-ai-wpoos-pro' ),
				),
				'start'       => array(
					'type'        => 'string',
					'description' => __( 'Start datetime with offset/Z, or without an offset when timezone is supplied.', 'mcp-ai-wpoos-pro' ),
				),
				'end'         => array(
					'type'        => 'string',
					'description' => __( 'End datetime (max 8 hours after start).', 'mcp-ai-wpoos-pro' ),
				),
				'timezone'    => array(
					'type'        => 'string',
					'description' => __( 'IANA timezone for naive datetimes and display.', 'mcp-ai-wpoos-pro' ),
				),
				'mode'        => array(
					'type'        => 'string',
					'enum'        => WP_MCP_AI_Robotics_Training_Standards::session_mode(),
					'description' => __( 'Session mode (default online).', 'mcp-ai-wpoos-pro' ),
				),
				'location'    => array(
					'type'        => 'string',
					'description' => __( 'Optional location.', 'mcp-ai-wpoos-pro' ),
				),
				'meeting_url' => array(
					'type'        => 'string',
					'description' => __( 'Optional meeting URL.', 'mcp-ai-wpoos-pro' ),
				),
				'mentor_ids'  => array(
					'type'        => 'array',
					'items'       => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => self::MAX_SAFE_INTEGER,
					),
					'description' => __( 'Optional mentor user IDs.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'start', 'end' ),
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

		$lesson_id = isset( $arguments['lesson_id'] ) ? absint( $arguments['lesson_id'] ) : 0;
		if ( $lesson_id > 0 ) {
			$lesson = WP_MCP_AI_Robotics_Training_Curriculum_Service::get_lesson( $lesson_id );
			if ( null === $lesson ) {
				return new WP_Error(
					'robotics_lesson_not_found',
					__( 'The requested lesson was not found.', 'mcp-ai-wpoos-pro' ),
					array( 'lesson_id' => $lesson_id )
				);
			}
			if ( 0 === $program_id ) {
				$program_id = (int) $lesson['program_id'];
			}
		}

		$mode = isset( $arguments['mode'] ) ? sanitize_key( (string) $arguments['mode'] ) : 'online';
		if ( ! in_array( $mode, WP_MCP_AI_Robotics_Training_Standards::session_mode(), true ) ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'Invalid session mode.', 'mcp-ai-wpoos-pro' )
			);
		}

		$result = WP_MCP_AI_Robotics_Training_Session_Service::create_or_update(
			array(
				'session_id'  => isset( $arguments['session_id'] ) ? absint( $arguments['session_id'] ) : 0,
				'program_id'  => $program_id,
				'lesson_id'   => $lesson_id,
				'title'       => isset( $arguments['title'] ) ? (string) $arguments['title'] : '',
				'start'       => isset( $arguments['start'] ) ? (string) $arguments['start'] : '',
				'end'         => isset( $arguments['end'] ) ? (string) $arguments['end'] : '',
				'timezone'    => isset( $arguments['timezone'] ) ? (string) $arguments['timezone'] : '',
				'mode'        => $mode,
				'location'    => isset( $arguments['location'] ) ? (string) $arguments['location'] : '',
				'meeting_url' => isset( $arguments['meeting_url'] ) ? (string) $arguments['meeting_url'] : '',
				'mentor_ids'  => isset( $arguments['mentor_ids'] ) && is_array( $arguments['mentor_ids'] ) ? $arguments['mentor_ids'] : array(),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'success' => true,
			'session' => $result['session'],
			'ics'     => $result['ics'],
		);
	}
}
