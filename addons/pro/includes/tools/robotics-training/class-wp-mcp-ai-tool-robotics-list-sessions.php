<?php
/**
 * Robotics tool: list sessions.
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
 * Lists sessions rendered in the requester timezone.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_List_Sessions extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_list_sessions';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics List Sessions', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'List training sessions in a display timezone, with optional programme, date range and status filters.', 'mcp-ai-wpoos-pro' );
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
					'description' => __( 'Programme ID filter.', 'mcp-ai-wpoos-pro' ),
				),
				'from'       => array(
					'type'        => 'string',
					'description' => __( 'Start of range (ISO 8601).', 'mcp-ai-wpoos-pro' ),
				),
				'to'         => array(
					'type'        => 'string',
					'description' => __( 'End of range (ISO 8601).', 'mcp-ai-wpoos-pro' ),
				),
				'timezone'   => array(
					'type'        => 'string',
					'description' => __( 'Display IANA timezone.', 'mcp-ai-wpoos-pro' ),
				),
				'status'     => array(
					'type'        => 'string',
					'enum'        => array_merge( WP_MCP_AI_Robotics_Training_Standards::session_status(), array( 'any' ) ),
					'description' => __( 'Session status filter (default any).', 'mcp-ai-wpoos-pro' ),
				),
				'limit'      => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 200,
					'description' => __( 'Maximum sessions to return (default 50).', 'mcp-ai-wpoos-pro' ),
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

		$timezone = isset( $arguments['timezone'] ) ? trim( (string) $arguments['timezone'] ) : '';
		if ( '' !== $timezone && ! WP_MCP_AI_Robotics_Training_Settings::is_valid_timezone( $timezone ) ) {
			return new WP_Error(
				'robotics_invalid_timezone',
				/* translators: %s: timezone string */
				sprintf( __( 'The timezone "%s" is not a valid IANA identifier.', 'mcp-ai-wpoos-pro' ), $timezone ),
				array( 'timezone' => $timezone )
			);
		}
		if ( '' === $timezone ) {
			$timezone = WP_MCP_AI_Robotics_Training_Settings::resolve_timezone();
		}

		$status = isset( $arguments['status'] ) ? sanitize_key( (string) $arguments['status'] ) : 'any';
		$limit  = isset( $arguments['limit'] ) ? max( 1, min( 200, absint( $arguments['limit'] ) ) ) : 50;

		$result = WP_MCP_AI_Robotics_Training_Session_Service::list_sessions(
			array(
				'program_id' => $program_id,
				'from'       => isset( $arguments['from'] ) ? (string) $arguments['from'] : '',
				'to'         => isset( $arguments['to'] ) ? (string) $arguments['to'] : '',
				'timezone'   => $timezone,
				'status'     => $status,
				'limit'      => $limit,
			)
		);

		if ( isset( $result['error'] ) && is_wp_error( $result['error'] ) ) {
			return $result['error'];
		}

		$program_timezone = $program_id > 0 ? (string) get_post_meta( $program_id, '_rt_program_timezone', true ) : '';
		$mentor_timezone  = (string) WP_MCP_AI_Robotics_Training_Settings::get( 'mentor_timezone', '' );
		if ( '' !== $program_timezone && ! WP_MCP_AI_Robotics_Training_Settings::is_valid_timezone( $program_timezone ) ) {
			$program_timezone = '';
		}
		if ( '' !== $mentor_timezone && ! WP_MCP_AI_Robotics_Training_Settings::is_valid_timezone( $mentor_timezone ) ) {
			$mentor_timezone = '';
		}

		$sessions = array();
		foreach ( $result['sessions'] as $session ) {
			if ( '' !== $program_timezone ) {
				$session['program_timezone_local'] = array(
					'timezone' => $program_timezone,
					'start'    => WP_MCP_AI_Robotics_Training_Session_Service::utc_to_local( $session['start_utc'], $program_timezone ),
					'end'      => WP_MCP_AI_Robotics_Training_Session_Service::utc_to_local( $session['end_utc'], $program_timezone ),
				);
			}
			if ( '' !== $mentor_timezone ) {
				$session['mentor_timezone_local'] = array(
					'timezone' => $mentor_timezone,
					'start'    => WP_MCP_AI_Robotics_Training_Session_Service::utc_to_local( $session['start_utc'], $mentor_timezone ),
					'end'      => WP_MCP_AI_Robotics_Training_Session_Service::utc_to_local( $session['end_utc'], $mentor_timezone ),
				);
			}
			$sessions[] = $session;
		}

		return array(
			'success'          => true,
			'sessions'         => $sessions,
			'timezone'         => $timezone,
			'program_timezone' => $program_timezone,
		);
	}
}
