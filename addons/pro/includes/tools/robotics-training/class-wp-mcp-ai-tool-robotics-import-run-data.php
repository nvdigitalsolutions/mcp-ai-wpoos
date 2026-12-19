<?php
/**
 * Robotics tool: import exported robot run data.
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
 * Parses exported telemetry, computes deterministic metrics and stores a run.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Import_Run_Data extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_import_run_data';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Import Run Data', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Import an exported robot run (AdvantageScope CSV/JSON, SysId report or generic JSON), compute deterministic metrics/anomalies/coverage and store only the derived values plus a content hash. Never writes to a robot.', 'mcp-ai-wpoos-pro' );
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
				'program_id'     => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Optional programme ID.', 'mcp-ai-wpoos-pro' ),
				),
				'run_id'         => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Existing run ID to update (skips hash deduplication).', 'mcp-ai-wpoos-pro' ),
				),
				'label'          => array(
					'type'        => 'string',
					'description' => __( 'Run label.', 'mcp-ai-wpoos-pro' ),
				),
				'robot_revision' => array(
					'type'        => 'string',
					'description' => __( 'Robot code revision/commit.', 'mcp-ai-wpoos-pro' ),
				),
				'recorded_at'    => array(
					'type'        => 'string',
					'description' => __( 'When the run was recorded (ISO 8601, default now UTC).', 'mcp-ai-wpoos-pro' ),
				),
				'battery'        => array(
					'type'        => 'string',
					'description' => __( 'Battery identifier or notes.', 'mcp-ai-wpoos-pro' ),
				),
				'notes'          => array(
					'type'        => 'string',
					'description' => __( 'Optional run notes (e.g. a dictated debrief or OCR text).', 'mcp-ai-wpoos-pro' ),
				),
				'lesson_id'      => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Optional related lesson ID.', 'mcp-ai-wpoos-pro' ),
				),
				'format'         => array(
					'type'        => 'string',
					'enum'        => WP_MCP_AI_Robotics_Training_Standards::run_formats(),
					'description' => __( 'Export format.', 'mcp-ai-wpoos-pro' ),
				),
				'data'           => array(
					'type'        => array( 'string', 'object' ),
					'description' => __( 'CSV text or JSON payload (string or object).', 'mcp-ai-wpoos-pro' ),
				),
				'channel_map'    => array(
					'type'                 => 'object',
					'description'          => __( 'Optional explicit channel role map (voltage, loop_time, can_utilization, motor_currents).', 'mcp-ai-wpoos-pro' ),
					'additionalProperties' => true,
				),
				'dry_run'        => array(
					'type'        => 'boolean',
					'description' => __( 'Parse and compute metrics without storing a run.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'label', 'format', 'data' ),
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

		$companion = $this->guard_robot_companion();
		if ( $companion ) {
			return $companion;
		}

		$format = isset( $arguments['format'] ) ? sanitize_key( (string) $arguments['format'] ) : '';
		if ( ! in_array( $format, WP_MCP_AI_Robotics_Training_Standards::run_formats(), true ) ) {
			return new WP_Error(
				'robotics_unsupported_format',
				__( 'Unsupported run format.', 'mcp-ai-wpoos-pro' ),
				array( 'format' => $format )
			);
		}

		$label = isset( $arguments['label'] ) ? sanitize_text_field( (string) $arguments['label'] ) : '';
		if ( '' === $label ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'A run label is required.', 'mcp-ai-wpoos-pro' )
			);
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
					__( 'The requested lesson was not found.', 'mcp-ai-wpoos-pro' )
				);
			}
			if ( 0 === $program_id ) {
				$program_id = (int) $lesson['program_id'];
			}
		}

		$data = isset( $arguments['data'] ) ? $arguments['data'] : null;
		if ( is_string( $data ) && strlen( $data ) > 1048576 ) {
			return new WP_Error(
				'robotics_run_too_large',
				__( 'The run payload exceeds the 1 MB limit.', 'mcp-ai-wpoos-pro' )
			);
		}

		$max_rows = absint( WP_MCP_AI_Robotics_Training_Settings::get( 'telemetry_max_rows', 50000 ) );
		if ( 'advantagescope_csv' === $format ) {
			$parser = new WP_MCP_AI_Robotics_Training_Run_Parser_CSV( $max_rows );
		} else {
			$parser = new WP_MCP_AI_Robotics_Training_Run_Parser_JSON( $format, $max_rows );
		}

		$normalised = $parser->parse( $data );
		if ( is_wp_error( $normalised ) ) {
			return $normalised;
		}

		$channel_map = isset( $arguments['channel_map'] ) && is_array( $arguments['channel_map'] ) ? $arguments['channel_map'] : array();

		$computed = WP_MCP_AI_Robotics_Training_Run_Metrics::compute(
			$normalised,
			$channel_map,
			array(
				'voltage_dip_threshold_v'   => (float) WP_MCP_AI_Robotics_Training_Settings::get( 'voltage_dip_threshold_v', 11.5 ),
				'loop_overrun_threshold_ms' => (float) WP_MCP_AI_Robotics_Training_Settings::get( 'loop_overrun_threshold_ms', 20.0 ),
				'can_util_threshold_pct'    => (float) WP_MCP_AI_Robotics_Training_Settings::get( 'can_util_threshold_pct', 80.0 ),
				'stator_limits_a'           => WP_MCP_AI_Robotics_Training_Settings::get( 'stator_limits_a', array() ),
			)
		);

		$canonical = WP_MCP_AI_Robotics_Training_Run_Metrics::canonical_json( $normalised['channels'] );
		$hash      = hash( 'sha256', $program_id . '|' . $format . '|' . $canonical );

		$run_id = isset( $arguments['run_id'] ) ? absint( $arguments['run_id'] ) : 0;

		if ( 0 === $run_id ) {
			$existing = WP_MCP_AI_Robotics_Training_Run_CPT::find_by_hash( $hash );
			if ( null !== $existing ) {
				return array(
					'success'   => true,
					'run_id'    => (int) $existing['id'],
					'created'   => false,
					'summary'   => $existing['metrics'],
					'coverage'  => $existing['coverage'],
					'anomalies' => $existing['anomalies'],
					'warnings'  => $computed['warnings'],
					'existing'  => true,
				);
			}
		}

		$recorded_at = gmdate( 'c' );
		if ( isset( $arguments['recorded_at'] ) && '' !== trim( (string) $arguments['recorded_at'] ) ) {
			try {
				$recorded_at = ( new DateTimeImmutable( trim( (string) $arguments['recorded_at'] ) ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'c' );
			} catch ( Exception $e ) {
				return new WP_Error(
					'robotics_invalid_run_data',
					__( 'The recorded_at value could not be parsed.', 'mcp-ai-wpoos-pro' )
				);
			}
		}

		if ( ! empty( $arguments['dry_run'] ) ) {
			return array(
				'success'              => true,
				'run_id'               => 0,
				'created'              => false,
				'dry_run'              => true,
				'summary'              => $computed['metrics'],
				'coverage'             => $computed['coverage'],
				'anomalies'            => $computed['anomalies'],
				'warnings'             => $computed['warnings'],
				'channel_map_resolved' => $computed['channel_map'],
			);
		}

		$notes = isset( $arguments['notes'] ) ? sanitize_textarea_field( (string) $arguments['notes'] ) : '';

		if ( $run_id > 0 ) {
			$existing_run = WP_MCP_AI_Robotics_Training_Run_CPT::format_run( $run_id );
			if ( null === $existing_run ) {
				return new WP_Error(
					'robotics_run_not_found',
					__( 'The requested run was not found.', 'mcp-ai-wpoos-pro' ),
					array( 'run_id' => $run_id )
				);
			}
			wp_update_post(
				array(
					'ID'         => $run_id,
					'post_title' => $label,
				)
			);
			$created = false;
		} else {
			$inserted = wp_insert_post(
				array(
					'post_type'   => WP_MCP_AI_Robotics_Training_Run_CPT::POST_TYPE,
					'post_title'  => $label,
					'post_status' => 'publish',
				),
				true
			);
			if ( is_wp_error( $inserted ) || 0 === (int) $inserted ) {
				return new WP_Error(
					'robotics_invalid_run_data',
					__( 'Could not create the run record.', 'mcp-ai-wpoos-pro' )
				);
			}
			$run_id  = (int) $inserted;
			$created = true;
			update_post_meta( $run_id, '_rt_run_pit_report', array() );
		}

		update_post_meta( $run_id, '_rt_run_program_id', $program_id );
		update_post_meta( $run_id, '_rt_run_label', $label );
		update_post_meta( $run_id, '_rt_run_recorded_at', $recorded_at );
		update_post_meta( $run_id, '_rt_run_robot_revision', isset( $arguments['robot_revision'] ) ? sanitize_text_field( (string) $arguments['robot_revision'] ) : '' );
		update_post_meta( $run_id, '_rt_run_battery', isset( $arguments['battery'] ) ? sanitize_text_field( (string) $arguments['battery'] ) : '' );
		update_post_meta( $run_id, '_rt_run_notes', $notes );
		update_post_meta( $run_id, '_rt_run_lesson_id', $lesson_id );
		update_post_meta( $run_id, '_rt_run_format', $format );
		update_post_meta( $run_id, '_rt_run_source_label', $format );
		update_post_meta( $run_id, '_rt_run_hash', $hash );
		update_post_meta( $run_id, '_rt_run_channel_map', $computed['channel_map'] );
		update_post_meta( $run_id, '_rt_run_coverage', $computed['coverage'] );
		update_post_meta( $run_id, '_rt_run_metrics', $computed['metrics'] );
		update_post_meta( $run_id, '_rt_run_anomalies', $computed['anomalies'] );

		$this->audit(
			'run_imported',
			array(
				'run_id'     => $run_id,
				'program_id' => $program_id,
				'format'     => $format,
			)
		);

		return array(
			'success'              => true,
			'run_id'               => $run_id,
			'created'              => $created,
			'summary'              => $computed['metrics'],
			'coverage'             => $computed['coverage'],
			'anomalies'            => $computed['anomalies'],
			'warnings'             => $computed['warnings'],
			'channel_map_resolved' => $computed['channel_map'],
		);
	}
}
