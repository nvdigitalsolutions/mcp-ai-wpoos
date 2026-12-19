<?php
/**
 * Robotics tool: list run records.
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
 * Lists imported run records with optional filters.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_List_Runs extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_list_runs';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics List Runs', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'List imported robot runs (labels, revisions, dates, coverage, anomaly codes) filtered by programme, lesson or date range.', 'mcp-ai-wpoos-pro' );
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
				'lesson_id'  => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Lesson ID filter.', 'mcp-ai-wpoos-pro' ),
				),
				'from'       => array(
					'type'        => 'string',
					'description' => __( 'Start of recorded_at range (ISO 8601).', 'mcp-ai-wpoos-pro' ),
				),
				'to'         => array(
					'type'        => 'string',
					'description' => __( 'End of recorded_at range (ISO 8601).', 'mcp-ai-wpoos-pro' ),
				),
				'limit'      => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 200,
					'description' => __( 'Maximum runs to return (default 50).', 'mcp-ai-wpoos-pro' ),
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

		$companion = $this->guard_robot_companion();
		if ( $companion ) {
			return $companion;
		}

		$program_id = $this->resolve_program_id( $arguments, false );
		if ( is_wp_error( $program_id ) ) {
			return $program_id;
		}

		$lesson_id = isset( $arguments['lesson_id'] ) ? absint( $arguments['lesson_id'] ) : 0;
		$from_utc  = '';
		$to_utc    = '';
		foreach ( array(
			'from' => 'from_utc',
			'to'   => 'to_utc',
		) as $arg => $target ) {
			if ( empty( $arguments[ $arg ] ) ) {
				continue;
			}
			try {
				$parsed    = new DateTimeImmutable( trim( (string) $arguments[ $arg ] ) );
				${$target} = $parsed->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'c' );
			} catch ( Exception $e ) {
				return new WP_Error(
					'robotics_invalid_argument',
					/* translators: %s: argument name */
					sprintf( __( 'The %s date could not be parsed.', 'mcp-ai-wpoos-pro' ), $arg )
				);
			}
		}

		$limit = isset( $arguments['limit'] ) ? max( 1, min( 200, absint( $arguments['limit'] ) ) ) : 50;

		$query = array(
			'post_type'      => WP_MCP_AI_Robotics_Training_Run_CPT::POST_TYPE,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		);
		if ( $program_id > 0 ) {
			$query['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded by programme.
				array(
					'key'     => '_rt_run_program_id',
					'value'   => $program_id,
					'compare' => '=',
					'type'    => 'NUMERIC',
				),
			);
		}

		$ids  = get_posts( $query );
		$runs = array();

		foreach ( $ids as $id ) {
			$run = WP_MCP_AI_Robotics_Training_Run_CPT::format_run( (int) $id );
			if ( null === $run ) {
				continue;
			}
			if ( $lesson_id > 0 && (int) $run['lesson_id'] !== $lesson_id ) {
				continue;
			}
			if ( '' !== $from_utc && $run['recorded_at'] < $from_utc ) {
				continue;
			}
			if ( '' !== $to_utc && $run['recorded_at'] > $to_utc ) {
				continue;
			}
			$codes = array();
			foreach ( $run['anomalies'] as $anomaly ) {
				if ( is_array( $anomaly ) && empty( $anomaly['code'] ) ) {
					continue;
				}
				$codes[] = is_array( $anomaly ) ? (string) $anomaly['code'] : '';
			}
			$runs[] = array(
				'id'             => (int) $run['id'],
				'label'          => $run['label'],
				'recorded_at'    => $run['recorded_at'],
				'robot_revision' => $run['robot_revision'],
				'battery'        => $run['battery'],
				'format'         => $run['format'],
				'lesson_id'      => (int) $run['lesson_id'],
				'coverage'       => $run['coverage'],
				'anomaly_codes'  => $codes,
			);
		}

		usort(
			$runs,
			function ( $a, $b ) {
				if ( $a['recorded_at'] === $b['recorded_at'] ) {
					return $b['id'] <=> $a['id'];
				}
				return $b['recorded_at'] <=> $a['recorded_at'];
			}
		);

		$total = count( $runs );
		if ( $total > $limit ) {
			$runs = array_slice( $runs, 0, $limit );
		}

		return array(
			'success' => true,
			'runs'    => $runs,
			'total'   => $total,
		);
	}
}
