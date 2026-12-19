<?php
/**
 * Robotics tool: list trainees.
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
 * Lists trainees with minimal fields only.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_List_Trainees extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_list_trainees';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics List Trainees', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'List trainees (minimal fields only: id, handle, display name, role, cohort, status, consent flag) with optional filters.', 'mcp-ai-wpoos-pro' );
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
		return array( 'pro', 'read-only', 'local-only', 'database-read', 'requires-capability', 'pii-data' );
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
				'cohort'     => array(
					'type'        => 'string',
					'description' => __( 'Cohort filter.', 'mcp-ai-wpoos-pro' ),
				),
				'role'       => array(
					'type'        => 'string',
					'enum'        => WP_MCP_AI_Robotics_Training_Standards::trainee_role(),
					'description' => __( 'Role filter.', 'mcp-ai-wpoos-pro' ),
				),
				'status'     => array(
					'type'        => 'string',
					'enum'        => WP_MCP_AI_Robotics_Training_Standards::trainee_status(),
					'description' => __( 'Status filter.', 'mcp-ai-wpoos-pro' ),
				),
				'consent'    => array(
					'type'        => 'string',
					'enum'        => array( 'any', 'recorded', 'pending' ),
					'description' => __( 'Consent filter (default any).', 'mcp-ai-wpoos-pro' ),
				),
				'limit'      => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 200,
					'description' => __( 'Maximum trainees to return (default 50).', 'mcp-ai-wpoos-pro' ),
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

		$explicit_program = isset( $arguments['program_id'] ) ? absint( $arguments['program_id'] ) : 0;
		$program_id       = $explicit_program;
		if ( $program_id > 0 && ! WP_MCP_AI_Robotics_Training_Curriculum_Service::program_exists( $program_id ) ) {
			return new WP_Error(
				'robotics_program_not_found',
				__( 'The requested training programme was not found.', 'mcp-ai-wpoos-pro' ),
				array( 'program_id' => $program_id )
			);
		}
		if ( 0 === $program_id ) {
			$program_id = absint( WP_MCP_AI_Robotics_Training_Settings::get( 'default_program_id', 0 ) );
		}

		$query = array(
			'post_type'      => WP_MCP_AI_Robotics_Training_Trainee_CPT::POST_TYPE,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		);
		if ( $program_id > 0 ) {
			$query['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded by programme.
				array(
					'key'     => '_rt_trainee_program_id',
					'value'   => $program_id,
					'compare' => '=',
					'type'    => 'NUMERIC',
				),
			);
		}

		$ids = get_posts( $query );

		$cohort   = isset( $arguments['cohort'] ) ? sanitize_text_field( (string) $arguments['cohort'] ) : '';
		$role     = isset( $arguments['role'] ) ? sanitize_key( (string) $arguments['role'] ) : '';
		$status   = isset( $arguments['status'] ) ? sanitize_key( (string) $arguments['status'] ) : '';
		$consent  = isset( $arguments['consent'] ) ? sanitize_key( (string) $arguments['consent'] ) : 'any';
		$limit    = isset( $arguments['limit'] ) ? max( 1, min( 200, absint( $arguments['limit'] ) ) ) : 50;
		$filtered = array();

		foreach ( $ids as $id ) {
			$trainee = WP_MCP_AI_Robotics_Training_Progress_Service::format_trainee( (int) $id );
			if ( null === $trainee ) {
				continue;
			}
			if ( '' !== $cohort && $trainee['cohort'] !== $cohort ) {
				continue;
			}
			if ( '' !== $role && $trainee['role'] !== $role ) {
				continue;
			}
			if ( '' !== $status && $trainee['status'] !== $status ) {
				continue;
			}
			if ( 'recorded' === $consent && ! $trainee['consent_recorded'] ) {
				continue;
			}
			if ( 'pending' === $consent && $trainee['consent_recorded'] ) {
				continue;
			}

			// Minimal fields only (no user_id, consent method, notes or timestamps).
			$filtered[] = array(
				'id'               => (int) $trainee['id'],
				'handle'           => $trainee['handle'],
				'display_name'     => $trainee['display_name'],
				'role'             => $trainee['role'],
				'cohort'           => $trainee['cohort'],
				'status'           => $trainee['status'],
				'consent_recorded' => (bool) $trainee['consent_recorded'],
			);
		}

		$total = count( $filtered );
		if ( $total > $limit ) {
			$filtered = array_slice( $filtered, 0, $limit );
		}

		return array(
			'success'  => true,
			'trainees' => $filtered,
			'total'    => $total,
		);
	}
}
