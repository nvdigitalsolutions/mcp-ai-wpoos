<?php
/**
 * Robotics tool: enroll or update a trainee.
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
 * Creates or updates a minimal trainee record (no email/phone/address).
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Enroll_Trainee extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_enroll_trainee';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Enroll Trainee', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Enroll or update a trainee (handle, role, cohort, status, linked WordPress user, guardian consent). Stores no contact PII.', 'mcp-ai-wpoos-pro' );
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
		return array( 'pro', 'write', 'local-only', 'database-write', 'requires-capability', 'state-changing', 'pii-data' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'program_id'       => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Programme ID (defaults to the configured default programme).', 'mcp-ai-wpoos-pro' ),
				),
				'trainee_id'       => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Existing trainee ID to update.', 'mcp-ai-wpoos-pro' ),
				),
				'handle'           => array(
					'type'        => 'string',
					'description' => __( 'Unique trainee handle within the programme.', 'mcp-ai-wpoos-pro' ),
				),
				'display_name'     => array(
					'type'        => 'string',
					'description' => __( 'Display name (defaults to the handle).', 'mcp-ai-wpoos-pro' ),
				),
				'role'             => array(
					'type'        => 'string',
					'enum'        => WP_MCP_AI_Robotics_Training_Standards::trainee_role(),
					'description' => __( 'Trainee role (default student). Mentors bypass the consent gate.', 'mcp-ai-wpoos-pro' ),
				),
				'cohort'           => array(
					'type'        => 'string',
					'description' => __( 'Optional cohort label.', 'mcp-ai-wpoos-pro' ),
				),
				'status'           => array(
					'type'        => 'string',
					'enum'        => WP_MCP_AI_Robotics_Training_Standards::trainee_status(),
					'description' => __( 'Trainee status (default active).', 'mcp-ai-wpoos-pro' ),
				),
				'user_id'          => array(
					'type'        => 'integer',
					'minimum'     => 0,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Optional linked WordPress user ID (0 = none).', 'mcp-ai-wpoos-pro' ),
				),
				'guardian_consent' => array(
					'type'        => 'boolean',
					'description' => __( 'Whether guardian consent has been recorded.', 'mcp-ai-wpoos-pro' ),
				),
				'consent_method'   => array(
					'type'        => 'string',
					'enum'        => WP_MCP_AI_Robotics_Training_Standards::consent_methods(),
					'description' => __( 'Consent method (required when guardian_consent is true).', 'mcp-ai-wpoos-pro' ),
				),
				'consent_date'     => array(
					'type'        => 'string',
					'description' => __( 'Optional consent date/time (ISO 8601 or Y-m-d).', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'handle' ),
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

		$program_id = $this->resolve_program_id( $arguments );
		if ( is_wp_error( $program_id ) ) {
			return $program_id;
		}

		$trainee_id = isset( $arguments['trainee_id'] ) ? absint( $arguments['trainee_id'] ) : 0;
		if ( $trainee_id > 0 ) {
			$existing = get_post( $trainee_id );
			if ( ! ( $existing instanceof WP_Post ) || WP_MCP_AI_Robotics_Training_Trainee_CPT::POST_TYPE !== $existing->post_type ) {
				return new WP_Error(
					'robotics_trainee_not_found',
					__( 'The requested trainee was not found.', 'mcp-ai-wpoos-pro' ),
					array( 'trainee_id' => $trainee_id )
				);
			}
		}

		$handle = isset( $arguments['handle'] ) ? sanitize_text_field( (string) $arguments['handle'] ) : '';
		$handle = trim( $handle );
		if ( '' === $handle ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'A trainee handle is required.', 'mcp-ai-wpoos-pro' )
			);
		}

		$role = isset( $arguments['role'] ) ? sanitize_key( (string) $arguments['role'] ) : 'student';
		if ( ! in_array( $role, WP_MCP_AI_Robotics_Training_Standards::trainee_role(), true ) ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'Invalid trainee role.', 'mcp-ai-wpoos-pro' )
			);
		}

		$status = isset( $arguments['status'] ) ? sanitize_key( (string) $arguments['status'] ) : 'active';
		if ( ! in_array( $status, WP_MCP_AI_Robotics_Training_Standards::trainee_status(), true ) ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'Invalid trainee status.', 'mcp-ai-wpoos-pro' )
			);
		}

		$user_id = isset( $arguments['user_id'] ) ? absint( $arguments['user_id'] ) : 0;
		if ( $user_id > 0 && function_exists( 'get_user_by' ) ) {
			$user = get_user_by( 'id', $user_id );
			if ( ! $user ) {
				return new WP_Error(
					'robotics_user_not_found',
					__( 'The linked WordPress user was not found.', 'mcp-ai-wpoos-pro' ),
					array( 'user_id' => $user_id )
				);
			}
		}

		$guardian_consent = ! empty( $arguments['guardian_consent'] );
		$consent_method   = isset( $arguments['consent_method'] ) ? sanitize_key( (string) $arguments['consent_method'] ) : '';
		$consent_at       = '';

		if ( $guardian_consent ) {
			if ( '' === $consent_method || ! in_array( $consent_method, WP_MCP_AI_Robotics_Training_Standards::consent_methods(), true ) ) {
				return new WP_Error(
					'robotics_consent_method_required',
					__( 'A valid consent method (written, electronic or in_person) is required when recording guardian consent.', 'mcp-ai-wpoos-pro' )
				);
			}

			$consent_date = isset( $arguments['consent_date'] ) ? trim( (string) $arguments['consent_date'] ) : '';
			if ( '' === $consent_date ) {
				$consent_at = gmdate( 'c' );
			} else {
				try {
					$consent_at = ( new DateTimeImmutable( $consent_date ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'c' );
				} catch ( Exception $e ) {
					return new WP_Error(
						'robotics_invalid_argument',
						__( 'The consent date could not be parsed.', 'mcp-ai-wpoos-pro' )
					);
				}
			}
		}

		// Handle unique per programme.
		$duplicates = get_posts(
			array(
				'post_type'      => WP_MCP_AI_Robotics_Training_Trainee_CPT::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Uniqueness check.
					array(
						'key'     => '_rt_trainee_program_id',
						'value'   => $program_id,
						'compare' => '=',
						'type'    => 'NUMERIC',
					),
					array(
						'key'   => '_rt_trainee_handle',
						'value' => $handle,
					),
				),
			)
		);
		foreach ( $duplicates as $duplicate_id ) {
			if ( (int) $duplicate_id !== $trainee_id ) {
				return new WP_Error(
					'robotics_trainee_exists',
					/* translators: %s: trainee handle */
					sprintf( __( 'A trainee with the handle "%s" already exists in this programme.', 'mcp-ai-wpoos-pro' ), $handle ),
					array( 'handle' => $handle )
				);
			}
		}

		$display_name = isset( $arguments['display_name'] ) && '' !== trim( (string) $arguments['display_name'] )
			? sanitize_text_field( (string) $arguments['display_name'] )
			: $handle;

		$joined_at = gmdate( 'c' );
		if ( $trainee_id > 0 ) {
			$existing_joined = (string) get_post_meta( $trainee_id, '_rt_trainee_joined_at', true );
			if ( '' !== $existing_joined ) {
				$joined_at = $existing_joined;
			}
		}

		$meta = array(
			'_rt_trainee_program_id'       => $program_id,
			'_rt_trainee_handle'           => $handle,
			'_rt_trainee_user_id'          => $user_id,
			'_rt_trainee_role'             => $role,
			'_rt_trainee_cohort'           => isset( $arguments['cohort'] ) ? sanitize_text_field( (string) $arguments['cohort'] ) : '',
			'_rt_trainee_status'           => $status,
			'_rt_trainee_guardian_consent' => $guardian_consent,
			'_rt_trainee_consent_at'       => $guardian_consent ? $consent_at : '',
			'_rt_trainee_consent_by'       => $guardian_consent ? get_current_user_id() : 0,
			'_rt_trainee_consent_method'   => $guardian_consent ? $consent_method : '',
			'_rt_trainee_joined_at'        => $joined_at,
		);

		if ( $trainee_id > 0 ) {
			wp_update_post(
				array(
					'ID'         => $trainee_id,
					'post_title' => $display_name,
				)
			);
		} else {
			$inserted = wp_insert_post(
				array(
					'post_type'   => WP_MCP_AI_Robotics_Training_Trainee_CPT::POST_TYPE,
					'post_title'  => $display_name,
					'post_status' => 'publish',
				),
				true
			);
			if ( is_wp_error( $inserted ) || 0 === (int) $inserted ) {
				return new WP_Error(
					'robotics_invalid_argument',
					__( 'Could not create the trainee record.', 'mcp-ai-wpoos-pro' )
				);
			}
			$trainee_id = (int) $inserted;
			update_post_meta( $trainee_id, '_rt_trainee_notes', '' );
			update_post_meta( $trainee_id, '_rt_trainee_certificates', array() );
		}

		foreach ( $meta as $key => $value ) {
			update_post_meta( $trainee_id, $key, $value );
		}

		if ( $guardian_consent ) {
			$this->audit(
				'consent_recorded',
				array(
					'trainee_id' => $trainee_id,
					'method'     => $consent_method,
				)
			);
		}

		return array(
			'success' => true,
			'trainee' => WP_MCP_AI_Robotics_Training_Progress_Service::format_trainee( $trainee_id ),
		);
	}
}
