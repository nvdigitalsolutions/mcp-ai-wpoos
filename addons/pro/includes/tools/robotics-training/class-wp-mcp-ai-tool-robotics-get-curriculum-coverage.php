<?php
/**
 * Robotics tool: curriculum coverage matrix.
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
 * Returns the lesson × competency × standard coverage matrix and gaps.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Get_Curriculum_Coverage extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_get_curriculum_coverage';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Get Curriculum Coverage', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Return the deterministic curriculum coverage matrix (lessons × competencies × standards) and curriculum gaps for a programme.', 'mcp-ai-wpoos-pro' );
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
					'description' => __( 'Programme ID.', 'mcp-ai-wpoos-pro' ),
				),
				'format'     => array(
					'type'        => 'string',
					'enum'        => array( 'json', 'markdown' ),
					'description' => __( 'Response format (default json).', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'program_id' ),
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

		$program_id = isset( $arguments['program_id'] ) ? absint( $arguments['program_id'] ) : 0;
		if ( $program_id <= 0 || ! WP_MCP_AI_Robotics_Training_Curriculum_Service::program_exists( $program_id ) ) {
			return new WP_Error(
				'robotics_program_not_found',
				__( 'The requested training programme was not found.', 'mcp-ai-wpoos-pro' ),
				array( 'program_id' => $program_id )
			);
		}

		$format   = isset( $arguments['format'] ) ? sanitize_key( (string) $arguments['format'] ) : 'json';
		$coverage = WP_MCP_AI_Robotics_Training_Curriculum_Service::coverage( $program_id );

		$response = array(
			'success'       => true,
			'lessons_count' => $coverage['lessons_count'],
			'competencies'  => $coverage['competencies'],
			'standards'     => $coverage['standards'],
			'matrix'        => $coverage['matrix'],
			'gaps'          => $coverage['gaps'],
		);

		if ( 'markdown' === $format ) {
			$lines   = array();
			$lines[] = '# Curriculum Coverage';
			$lines[] = '';
			$lines[] = '| Lesson | Status | Competencies | Standards |';
			$lines[] = '| --- | --- | --- | --- |';
			foreach ( $coverage['matrix'] as $row ) {
				$lines[] = sprintf(
					'| %1$s — %2$s | %3$s | %4$s | %5$s |',
					(string) $row['slug'],
					(string) $row['title'],
					(string) $row['status'],
					implode( ', ', $row['competencies'] ),
					implode( ', ', $row['standards'] )
				);
			}
			$lines[]    = '';
			$lines[]    = '## Gaps';
			$lines[]    = '';
			$gap_labels = array(
				'no_competencies'  => 'Lessons with no competencies',
				'no_standards'     => 'Lessons with no standards',
				'no_criteria'      => 'Lessons with no checkoff criteria',
				'no_objectives'    => 'Lessons with no objectives',
				'missing_criteria' => 'Lessons missing an explain criterion',
				'retired_lessons'  => 'Retired lessons',
			);
			foreach ( $gap_labels as $key => $label ) {
				$items   = isset( $coverage['gaps'][ $key ] ) && is_array( $coverage['gaps'][ $key ] ) ? $coverage['gaps'][ $key ] : array();
				$lines[] = sprintf( '- %1$s: %2$s', $label, empty( $items ) ? 'none' : implode( ', ', $items ) );
			}
			$response['markdown'] = implode( "\n", $lines ) . "\n";
		}

		return $response;
	}
}
