<?php
/**
 * Robotics tool: record a code review.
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
 * Records a code review with checklist items and outcome.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Record_Code_Review extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_record_code_review';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Record Code Review', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Record a trainee code review for a repository reference with checklist items (naming, formatting, docs, units, constants, tests, safety, attribution, custom) and an outcome.', 'mcp-ai-wpoos-pro' );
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
					'description' => __( 'Optional programme ID.', 'mcp-ai-wpoos-pro' ),
				),
				'trainee_id'  => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Trainee ID.', 'mcp-ai-wpoos-pro' ),
				),
				'checkoff_id' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Optional checkoff ID belonging to the same trainee.', 'mcp-ai-wpoos-pro' ),
				),
				'repo'        => array(
					'type'        => 'string',
					'description' => __( 'Repository name.', 'mcp-ai-wpoos-pro' ),
				),
				'ref'         => array(
					'type'        => 'string',
					'description' => __( 'Review reference (PR URL, #number or SHA).', 'mcp-ai-wpoos-pro' ),
				),
				'items'       => array(
					'type'        => 'array',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'item'    => array(
								'type' => 'string',
								'enum' => WP_MCP_AI_Robotics_Training_Standards::review_checklist_items(),
							),
							'met'     => array( 'type' => 'boolean' ),
							'comment' => array( 'type' => 'string' ),
						),
						'required'   => array( 'item', 'met' ),
					),
					'description' => __( 'Checklist items.', 'mcp-ai-wpoos-pro' ),
				),
				'outcome'     => array(
					'type'        => 'string',
					'enum'        => WP_MCP_AI_Robotics_Training_Standards::review_outcome(),
					'description' => __( 'Review outcome.', 'mcp-ai-wpoos-pro' ),
				),
				'comment'     => array(
					'type'        => 'string',
					'description' => __( 'Optional overall comment.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'trainee_id', 'repo', 'ref', 'items', 'outcome' ),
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

		$trainee = WP_MCP_AI_Robotics_Training_Progress_Service::format_trainee( isset( $arguments['trainee_id'] ) ? absint( $arguments['trainee_id'] ) : 0 );
		if ( null === $trainee ) {
			return new WP_Error(
				'robotics_trainee_not_found',
				__( 'The requested trainee was not found.', 'mcp-ai-wpoos-pro' )
			);
		}

		$program_id = isset( $arguments['program_id'] ) ? absint( $arguments['program_id'] ) : 0;
		if ( 0 === $program_id ) {
			$program_id = (int) $trainee['program_id'];
		} elseif ( ! WP_MCP_AI_Robotics_Training_Curriculum_Service::program_exists( $program_id ) ) {
			return new WP_Error(
				'robotics_program_not_found',
				__( 'The requested training programme was not found.', 'mcp-ai-wpoos-pro' ),
				array( 'program_id' => $program_id )
			);
		}

		$checkoff_id = isset( $arguments['checkoff_id'] ) ? absint( $arguments['checkoff_id'] ) : 0;
		if ( $checkoff_id > 0 ) {
			$checkoff = WP_MCP_AI_Robotics_Training_Progress_Service::format_checkoff( $checkoff_id );
			if ( null === $checkoff || (int) $checkoff['trainee_id'] !== (int) $trainee['id'] ) {
				return new WP_Error(
					'robotics_invalid_argument',
					__( 'The checkoff must belong to the same trainee.', 'mcp-ai-wpoos-pro' )
				);
			}
			if ( (int) $checkoff['program_id'] > 0 && (int) $checkoff['program_id'] !== $program_id ) {
				return new WP_Error(
					'robotics_invalid_argument',
					__( 'The checkoff must belong to the same programme.', 'mcp-ai-wpoos-pro' )
				);
			}
		}

		$review = WP_MCP_AI_Robotics_Training_Review_Service::create(
			array(
				'program_id'  => $program_id,
				'trainee_id'  => (int) $trainee['id'],
				'checkoff_id' => $checkoff_id,
				'repo'        => isset( $arguments['repo'] ) ? (string) $arguments['repo'] : '',
				'ref'         => isset( $arguments['ref'] ) ? (string) $arguments['ref'] : '',
				'items'       => isset( $arguments['items'] ) ? $arguments['items'] : array(),
				'outcome'     => isset( $arguments['outcome'] ) ? (string) $arguments['outcome'] : '',
				'comment'     => isset( $arguments['comment'] ) ? (string) $arguments['comment'] : '',
				'reviewer_id' => get_current_user_id(),
			)
		);

		if ( is_wp_error( $review ) ) {
			return $review;
		}

		return array(
			'success' => true,
			'review'  => $review,
		);
	}
}
