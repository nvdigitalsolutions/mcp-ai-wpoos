<?php
/**
 * Robotics tool: import a curriculum catalog into a programme.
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
 * Imports the seed curriculum or a supplied catalog payload.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Import_Curriculum extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_import_curriculum';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Import Curriculum', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Validate and import a robotics training curriculum catalog (bundled seed or supplied JSON payload) into a programme. Idempotent and supports dry-run.', 'mcp-ai-wpoos-pro' );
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
				'program_id' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Target programme ID.', 'mcp-ai-wpoos-pro' ),
				),
				'source'     => array(
					'type'        => 'string',
					'enum'        => array( 'seed', 'payload' ),
					'description' => __( 'Use the bundled seed catalog or a supplied catalog payload.', 'mcp-ai-wpoos-pro' ),
				),
				'catalog'    => array(
					'type'                 => 'object',
					'description'          => __( 'Curriculum catalog payload (required when source is payload).', 'mcp-ai-wpoos-pro' ),
					'additionalProperties' => true,
				),
				'dry_run'    => array(
					'type'        => 'boolean',
					'description' => __( 'Validate and report counts without writing.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'program_id', 'source' ),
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

		$source = isset( $arguments['source'] ) ? sanitize_key( (string) $arguments['source'] ) : '';
		if ( ! in_array( $source, array( 'seed', 'payload' ), true ) ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'Source must be "seed" or "payload".', 'mcp-ai-wpoos-pro' )
			);
		}

		if ( 'seed' === $source ) {
			$catalog = WP_MCP_AI_Robotics_Training_Curriculum_Service::seed_catalog();
			if ( is_wp_error( $catalog ) ) {
				return $catalog;
			}
		} else {
			$catalog = isset( $arguments['catalog'] ) ? $arguments['catalog'] : null;
			if ( is_string( $catalog ) ) {
				$decoded = json_decode( $catalog, true );
				if ( ! is_array( $decoded ) ) {
					return new WP_Error(
						'robotics_invalid_catalog',
						__( 'The catalog payload is not valid JSON.', 'mcp-ai-wpoos-pro' )
					);
				}
				$catalog = $decoded;
			}
			if ( ! is_array( $catalog ) ) {
				return new WP_Error(
					'robotics_invalid_catalog',
					__( 'A catalog object is required when source is payload.', 'mcp-ai-wpoos-pro' )
				);
			}
		}

		$dry_run = ! empty( $arguments['dry_run'] );
		$result  = WP_MCP_AI_Robotics_Training_Curriculum_Service::import( $program_id, $catalog, $dry_run );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'success'  => true,
			'created'  => $result['created'],
			'updated'  => $result['updated'],
			'skipped'  => $result['skipped'],
			'warnings' => $result['warnings'],
			'dry_run'  => (bool) $result['dry_run'],
		);
	}
}
