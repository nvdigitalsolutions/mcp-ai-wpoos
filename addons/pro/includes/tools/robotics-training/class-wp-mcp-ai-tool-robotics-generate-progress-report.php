<?php
/**
 * Robotics tool: generate a deterministic progress report.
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
 * Builds structured + Markdown progress reports without persistence.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Generate_Progress_Report extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_generate_progress_report';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Generate Progress Report', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Generate deterministic progress reports (structured + Markdown) for trainees by ID or cohort. Nothing is persisted; an optional Document Generation hint is returned.', 'mcp-ai-wpoos-pro' );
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
		return array( 'pro', 'read-only', 'local-only', 'database-read', 'requires-capability', 'idempotent' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'program_id'         => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Optional programme ID.', 'mcp-ai-wpoos-pro' ),
				),
				'trainee_ids'        => array(
					'type'        => 'array',
					'items'       => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => self::MAX_SAFE_INTEGER,
					),
					'description' => __( 'Trainee IDs to report on.', 'mcp-ai-wpoos-pro' ),
				),
				'cohort'             => array(
					'type'        => 'string',
					'description' => __( 'Report on every trainee in this cohort.', 'mcp-ai-wpoos-pro' ),
				),
				'format'             => array(
					'type'        => 'string',
					'enum'        => array( 'json', 'markdown', 'both' ),
					'description' => __( 'Response format (default both).', 'mcp-ai-wpoos-pro' ),
				),
				'include_attendance' => array(
					'type'        => 'boolean',
					'description' => __( 'Include attendance counts (default true).', 'mcp-ai-wpoos-pro' ),
				),
				'include_evidence'   => array(
					'type'        => 'boolean',
					'description' => __( 'Include the evidence count (default true).', 'mcp-ai-wpoos-pro' ),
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

		$trainee_ids = array();
		if ( ! empty( $arguments['trainee_ids'] ) && is_array( $arguments['trainee_ids'] ) ) {
			foreach ( $arguments['trainee_ids'] as $candidate ) {
				$trainee = WP_MCP_AI_Robotics_Training_Progress_Service::format_trainee( absint( $candidate ) );
				if ( null === $trainee ) {
					return new WP_Error(
						'robotics_trainee_not_found',
						__( 'One or more trainees were not found.', 'mcp-ai-wpoos-pro' ),
						array( 'trainee_id' => absint( $candidate ) )
					);
				}
				$trainee_ids[] = (int) $trainee['id'];
				if ( 0 === $program_id ) {
					$program_id = (int) $trainee['program_id'];
				}
			}
			$trainee_ids = array_values( array_unique( $trainee_ids ) );
		} elseif ( isset( $arguments['cohort'] ) && '' !== trim( (string) $arguments['cohort'] ) ) {
			$cohort = sanitize_text_field( (string) $arguments['cohort'] );
			$meta   = array(
				array(
					'key'   => '_rt_trainee_cohort',
					'value' => $cohort,
				),
			);
			if ( $program_id > 0 ) {
				$meta[] = array(
					'key'     => '_rt_trainee_program_id',
					'value'   => $program_id,
					'compare' => '=',
					'type'    => 'NUMERIC',
				);
			}
			$ids = get_posts(
				array(
					'post_type'      => WP_MCP_AI_Robotics_Training_Trainee_CPT::POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_query'     => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded cohort.
				)
			);
			foreach ( $ids as $id ) {
				$trainee_ids[] = (int) $id;
			}
			if ( empty( $trainee_ids ) ) {
				return new WP_Error(
					'robotics_trainee_not_found',
					__( 'No trainees were found in that cohort.', 'mcp-ai-wpoos-pro' )
				);
			}
		} else {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'Provide trainee_ids or cohort.', 'mcp-ai-wpoos-pro' )
			);
		}

		$format = isset( $arguments['format'] ) ? sanitize_key( (string) $arguments['format'] ) : 'both';
		if ( ! in_array( $format, array( 'json', 'markdown', 'both' ), true ) ) {
			$format = 'both';
		}
		$include_attendance = ! isset( $arguments['include_attendance'] ) || (bool) $arguments['include_attendance'];
		$include_evidence   = ! isset( $arguments['include_evidence'] ) || (bool) $arguments['include_evidence'];
		$generated_at       = gmdate( 'c' );

		$reports      = array();
		$denominators = array(
			'reports'                            => 0,
			'published_lessons'                  => 0,
			'assigned_lessons'                   => 0,
			'passed_lessons'                     => 0,
			'completed_sessions_with_attendance' => 0,
			'attendance_rows'                    => 0,
		);

		foreach ( $trainee_ids as $trainee_id ) {
			$report = WP_MCP_AI_Robotics_Training_Report_Builder::trainee_report(
				$trainee_id,
				$program_id,
				array(
					'generated_at'       => $generated_at,
					'include_attendance' => $include_attendance,
					'include_evidence'   => $include_evidence,
				)
			);
			if ( is_wp_error( $report ) ) {
				return $report;
			}

			++$denominators['reports'];
			foreach ( array( 'published_lessons', 'assigned_lessons', 'passed_lessons', 'completed_sessions_with_attendance', 'attendance_rows' ) as $key ) {
				if ( isset( $report['denominators'][ $key ] ) ) {
					$denominators[ $key ] += (int) $report['denominators'][ $key ];
				}
			}

			if ( 'json' === $format ) {
				unset( $report['markdown'] );
			}
			$reports[] = $report;
		}

		$document_hint = array(
			'tool'      => 'pro_pdf_document',
			'note'      => __( 'Optional: pass the Markdown reports to Document Generation to produce a PDF. The tool is not called automatically.', 'mcp-ai-wpoos-pro' ),
			'arguments' => array(
				'operation' => 'structure',
				'title'     => __( 'Robotics Training Progress Report', 'mcp-ai-wpoos-pro' ),
				'content'   => __( 'Structured trainee progress data returned by robotics_generate_progress_report.', 'mcp-ai-wpoos-pro' ),
			),
		);

		$this->audit(
			'report_generated',
			array(
				'program_id' => $program_id,
				'trainees'   => count( $reports ),
			)
		);

		return array(
			'success'       => true,
			'reports'       => $reports,
			'generated_at'  => $generated_at,
			'denominators'  => $denominators,
			'document_hint' => $document_hint,
		);
	}
}
