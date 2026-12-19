<?php
/**
 * Robotics tool: generate and save a pit report.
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
 * Builds a deterministic Markdown pit report from 1–5 runs.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Pit_Report extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_pit_report';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Pit Report', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Build a deterministic pit report from 1–5 imported runs (metrics, coverage, anomalies, comparisons, next checks). Optionally saves the report on the primary run and appends it as checkoff evidence.', 'mcp-ai-wpoos-pro' );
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
				'program_id'  => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Optional programme ID override.', 'mcp-ai-wpoos-pro' ),
				),
				'run_ids'     => array(
					'type'        => 'array',
					'minItems'    => 1,
					'maxItems'    => 5,
					'items'       => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => self::MAX_SAFE_INTEGER,
					),
					'description' => __( 'One to five run IDs (first is the primary run).', 'mcp-ai-wpoos-pro' ),
				),
				'title'       => array(
					'type'        => 'string',
					'description' => __( 'Optional report title.', 'mcp-ai-wpoos-pro' ),
				),
				'save'        => array(
					'type'        => 'boolean',
					'description' => __( 'Save the report on the primary run (default true).', 'mcp-ai-wpoos-pro' ),
				),
				'checkoff_id' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Optional checkoff ID to receive a run evidence item.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'run_ids' ),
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

		$run_ids = isset( $arguments['run_ids'] ) && is_array( $arguments['run_ids'] ) ? array_values( array_filter( array_map( 'absint', $arguments['run_ids'] ) ) ) : array();
		if ( empty( $run_ids ) || count( $run_ids ) > 5 ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'Provide between 1 and 5 run_ids.', 'mcp-ai-wpoos-pro' )
			);
		}

		$runs = array();
		foreach ( $run_ids as $run_id ) {
			$run = WP_MCP_AI_Robotics_Training_Run_CPT::format_run( $run_id );
			if ( null === $run ) {
				return new WP_Error(
					'robotics_run_not_found',
					__( 'One or more runs were not found.', 'mcp-ai-wpoos-pro' ),
					array( 'run_id' => $run_id )
				);
			}
			$runs[] = $run;
		}

		$program_id = isset( $arguments['program_id'] ) ? absint( $arguments['program_id'] ) : 0;
		if ( 0 === $program_id ) {
			$program_id = (int) $runs[0]['program_id'];
		}
		if ( 0 === $program_id ) {
			$default_program = absint( WP_MCP_AI_Robotics_Training_Settings::get( 'default_program_id', 0 ) );
			if ( $default_program > 0 && WP_MCP_AI_Robotics_Training_Curriculum_Service::program_exists( $default_program ) ) {
				$program_id = $default_program;
			}
		}

		$program_name = '';
		if ( $program_id > 0 ) {
			$program_post = get_post( $program_id );
			if ( $program_post instanceof WP_Post ) {
				$program_name = (string) $program_post->post_title;
			}
		}

		$generated_at = gmdate( 'c' );
		$built        = WP_MCP_AI_Robotics_Training_Report_Builder::pit_report(
			$runs,
			array(
				'title'        => isset( $arguments['title'] ) ? (string) $arguments['title'] : '',
				'program_name' => $program_name,
				'generated_at' => $generated_at,
			)
		);

		$save     = ! isset( $arguments['save'] ) || (bool) $arguments['save'];
		$saved_to = array();
		if ( $save ) {
			$primary = (int) $runs[0]['id'];
			update_post_meta(
				$primary,
				'_rt_run_pit_report',
				array(
					'markdown'     => $built['markdown'],
					'generated_at' => $generated_at,
					'generated_by' => get_current_user_id(),
				)
			);
			$saved_to[] = $primary;
			$this->audit(
				'pit_report_saved',
				array(
					'run_id'     => $primary,
					'program_id' => $program_id,
				)
			);
		}

		$response = array(
			'success'          => true,
			'report_markdown'  => $built['markdown'],
			'report_data'      => $built['data'],
			'saved_to_run_ids' => $saved_to,
		);

		if ( ! empty( $arguments['checkoff_id'] ) ) {
			$checkoff = WP_MCP_AI_Robotics_Training_Progress_Service::format_checkoff( absint( $arguments['checkoff_id'] ) );
			if ( null === $checkoff ) {
				return new WP_Error(
					'robotics_checkoff_not_found',
					__( 'The requested checkoff was not found.', 'mcp-ai-wpoos-pro' )
				);
			}
			$consent = $this->require_trainee_consent( (int) $checkoff['trainee_id'] );
			if ( is_wp_error( $consent ) ) {
				return $consent;
			}
			$evidence   = is_array( $checkoff['evidence'] ) ? $checkoff['evidence'] : array();
			$evidence[] = array(
				'type'  => 'run',
				'url'   => '',
				'label' => 'Pit report: ' . ( isset( $built['data']['title'] ) ? (string) $built['data']['title'] : $runs[0]['label'] ),
				'ref'   => 'run:' . (int) $runs[0]['id'],
			);
			update_post_meta( (int) $checkoff['id'], '_rt_checkoff_evidence', $evidence );
			$response['checkoff_id'] = (int) $checkoff['id'];
		}

		return $response;
	}
}
