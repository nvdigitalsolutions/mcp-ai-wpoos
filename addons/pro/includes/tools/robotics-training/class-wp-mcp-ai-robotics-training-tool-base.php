<?php
/**
 * Robotics Training Pro Toolkit — Abstract Tool Base.
 *
 * Shared boilerplate for the 24 `robotics_*` tools: capability gate,
 * Robot Companion gate, programme resolution, consent gate, evidence
 * validation and audit logging.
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

require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-settings.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-standards.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-program-cpt.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-track-cpt.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-lesson-cpt.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-trainee-cpt.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-checkoff-cpt.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-session-cpt.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-review-cpt.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-run-cpt.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-curriculum-service.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-progress-service.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-session-service.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-review-service.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-report-builder.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-run-parser.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-run-parser-csv.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-run-parser-json.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-run-metrics.php';

/**
 * Base class for Robotics Training toolkit tools.
 *
 * @since 1.0.0
 */
abstract class WP_MCP_AI_Robotics_Training_Tool_Base implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * JSON-client safe integer ceiling.
	 *
	 * @var int
	 */
	const MAX_SAFE_INTEGER = 9007199254740991;

	/**
	 * {@inheritdoc}
	 */
	abstract public function get_slug();

	/**
	 * {@inheritdoc}
	 */
	abstract public function get_name();

	/**
	 * {@inheritdoc}
	 */
	abstract public function get_description();

	/**
	 * {@inheritdoc}
	 */
	abstract public function get_parameters_schema();

	/**
	 * {@inheritdoc}
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 */
	abstract public function execute( array $arguments = array(), array $context = array() );

	/**
	 * {@inheritdoc}
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Managing robotics training programmes, lessons, trainees, checkoffs, sessions and reports, or analysing imported robot run exports.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Controlling a robot, writing to NetworkTables, or reading raw log payloads. Robot Companion is advisory and ingest-only.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'robotics_list_lessons', 'robotics_get_trainee_progress', 'robotics_suggest_next_task' ),
			'notes'           => __( 'All percentages, progress and run metrics are computed deterministically; cite the returned numbers.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Required WordPress capability.
	 *
	 * @return string
	 */
	public function get_required_capability() {
		return 'read';
	}

	/**
	 * Whether this tool requires the Pro addon.
	 *
	 * @return bool
	 */
	public function requires_base_pro() {
		return true;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_capability_flags() {
		return array( 'pro', 'read-only', 'local-only', 'database-read', 'requires-capability' );
	}

	/**
	 * Standard permission gate.
	 *
	 * @return WP_Error|null
	 */
	protected function guard() {
		if ( ! current_user_can( $this->get_required_capability() ) ) {
			return new WP_Error(
				'robotics_forbidden',
				__( 'You do not have permission to use this robotics training tool.', 'mcp-ai-wpoos-pro' )
			);
		}

		return null;
	}

	/**
	 * Gate for Feature B tools.
	 *
	 * @return WP_Error|null
	 */
	protected function guard_robot_companion() {
		if ( ! WP_MCP_AI_Robotics_Training_Settings::is_robot_companion_enabled() ) {
			return new WP_Error(
				'robotics_robot_companion_disabled',
				__( 'Robot Companion is disabled. Enable the Robotics Training toolkit and the Robot Companion sub-toggle.', 'mcp-ai-wpoos-pro' )
			);
		}

		return null;
	}

	/**
	 * Resolve the target programme ID (explicit argument, else the configured
	 * default) and verify it exists.
	 *
	 * @param array $arguments Tool arguments.
	 * @param bool  $required  When true, a missing programme returns an error.
	 * @return int|WP_Error
	 */
	protected function resolve_program_id( array $arguments, $required = true ) {
		$program_id = isset( $arguments['program_id'] ) ? absint( $arguments['program_id'] ) : 0;
		if ( 0 === $program_id ) {
			$program_id = absint( WP_MCP_AI_Robotics_Training_Settings::get( 'default_program_id', 0 ) );
		}

		if ( 0 === $program_id ) {
			if ( ! $required ) {
				return 0;
			}
			return new WP_Error(
				'robotics_program_not_found',
				__( 'No training programme was specified and no default programme is configured.', 'mcp-ai-wpoos-pro' )
			);
		}

		if ( ! WP_MCP_AI_Robotics_Training_Curriculum_Service::program_exists( $program_id ) ) {
			return new WP_Error(
				'robotics_program_not_found',
				__( 'The requested training programme was not found.', 'mcp-ai-wpoos-pro' ),
				array( 'program_id' => $program_id )
			);
		}

		return $program_id;
	}

	/**
	 * Format a programme post.
	 *
	 * @param int $program_id Programme post ID.
	 * @return array<string,mixed>|null
	 */
	protected function format_program( $program_id ) {
		$program_id = absint( $program_id );
		$post       = get_post( $program_id );
		if ( ! ( $post instanceof WP_Post ) || WP_MCP_AI_Robotics_Training_Program_CPT::POST_TYPE !== $post->post_type ) {
			return null;
		}

		return array(
			'id'              => $program_id,
			'name'            => (string) $post->post_title,
			'slug'            => (string) get_post_meta( $program_id, '_rt_program_slug', true ),
			'season'          => (string) get_post_meta( $program_id, '_rt_program_season', true ),
			'team_number'     => (string) get_post_meta( $program_id, '_rt_team_number', true ),
			'team_name'       => (string) get_post_meta( $program_id, '_rt_team_name', true ),
			'timezone'        => (string) get_post_meta( $program_id, '_rt_program_timezone', true ),
			'mentor_timezone' => (string) get_post_meta( $program_id, '_rt_mentor_timezone', true ),
			'status'          => (string) get_post_meta( $program_id, '_rt_program_status', true ),
			'source_url'      => (string) get_post_meta( $program_id, '_rt_program_source_url', true ),
		);
	}

	/**
	 * Consent gate helper.
	 *
	 * Passes when consent is not required, when the trainee is a mentor, or
	 * when guardian consent is recorded. Otherwise returns
	 * `robotics_consent_required`.
	 *
	 * @param int $trainee_id Trainee post ID.
	 * @return true|WP_Error
	 */
	protected function require_trainee_consent( $trainee_id ) {
		$trainee_id = absint( $trainee_id );
		if ( $trainee_id <= 0 ) {
			return new WP_Error(
				'robotics_trainee_not_found',
				__( 'The requested trainee was not found.', 'mcp-ai-wpoos-pro' )
			);
		}

		if ( ! WP_MCP_AI_Robotics_Training_Settings::get( 'consent_required', true ) ) {
			return true;
		}

		$role = (string) get_post_meta( $trainee_id, '_rt_trainee_role', true );
		if ( 'mentor' === $role ) {
			return true;
		}

		if ( get_post_meta( $trainee_id, '_rt_trainee_guardian_consent', true ) ) {
			return true;
		}

		return new WP_Error(
			'robotics_consent_required',
			__( 'Guardian consent must be recorded for this trainee before this action.', 'mcp-ai-wpoos-pro' ),
			array( 'trainee_id' => $trainee_id )
		);
	}

	/**
	 * Validate and normalise an evidence list.
	 *
	 * @param array $evidence Raw evidence items.
	 * @return array|WP_Error
	 */
	protected function sanitize_evidence( $evidence ) {
		$evidence  = is_array( $evidence ) ? $evidence : array();
		$types     = WP_MCP_AI_Robotics_Training_Standards::evidence_types();
		$url_types = array( 'pr', 'commit', 'video', 'doc', 'url' );
		$ref_only  = array( 'run', 'sim_log' );
		$max_urls  = max( 1, absint( WP_MCP_AI_Robotics_Training_Settings::get( 'max_evidence_urls', 10 ) ) );

		$clean     = array();
		$url_count = 0;

		foreach ( $evidence as $item ) {
			if ( ! is_array( $item ) || empty( $item['type'] ) ) {
				continue;
			}
			$type = sanitize_key( (string) $item['type'] );
			if ( ! in_array( $type, $types, true ) ) {
				return new WP_Error(
					'robotics_invalid_argument',
					/* translators: %s: evidence type */
					sprintf( __( 'Unknown evidence type "%s".', 'mcp-ai-wpoos-pro' ), $type )
				);
			}

			$url = isset( $item['url'] ) ? trim( (string) $item['url'] ) : '';
			$ref = isset( $item['ref'] ) ? sanitize_text_field( (string) $item['ref'] ) : '';

			if ( '' !== $url ) {
				++$url_count;
				if ( $url_count > $max_urls ) {
					return new WP_Error(
						'robotics_evidence_limit_exceeded',
						/* translators: %d: maximum URL count */
						sprintf( __( 'At most %d evidence URLs are allowed.', 'mcp-ai-wpoos-pro' ), $max_urls ),
						array( 'max_evidence_urls' => $max_urls )
					);
				}
				$valid = WP_MCP_AI_Robotics_Training_Review_Service::validate_url( $url );
				if ( is_wp_error( $valid ) ) {
					return $valid;
				}
				$url = esc_url_raw( $url );
			}

			if ( in_array( $type, $url_types, true ) && '' === $url ) {
				return new WP_Error(
					'robotics_invalid_evidence_url',
					/* translators: %s: evidence type */
					sprintf( __( 'Evidence of type "%s" requires a URL.', 'mcp-ai-wpoos-pro' ), $type )
				);
			}

			if ( in_array( $type, $ref_only, true ) && '' === $url && '' === $ref ) {
				return new WP_Error(
					'robotics_invalid_argument',
					/* translators: %s: evidence type */
					sprintf( __( 'Evidence of type "%s" requires a ref when no URL is supplied.', 'mcp-ai-wpoos-pro' ), $type )
				);
			}

			$entry   = array(
				'type'  => $type,
				'url'   => $url,
				'label' => isset( $item['label'] ) ? sanitize_text_field( (string) $item['label'] ) : '',
				'ref'   => $ref,
			);
			$clean[] = $entry;
		}

		return $clean;
	}

	/**
	 * Write an audit entry through the shared logger when available.
	 *
	 * @param string $event   Event name (no PII in the context).
	 * @param array  $context Context payload.
	 * @return void
	 */
	protected function audit( $event, array $context = array() ) {
		if ( ! class_exists( 'WP_MCP_AI_Logger' ) ) {
			return;
		}
		$context['actor_id'] = get_current_user_id();
		$context['time_utc'] = gmdate( 'c' );
		WP_MCP_AI_Logger::log_event( 'robotics_training', $event, $context );
	}
}
