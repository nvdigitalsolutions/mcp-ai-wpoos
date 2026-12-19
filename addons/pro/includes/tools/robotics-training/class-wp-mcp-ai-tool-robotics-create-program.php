<?php
/**
 * Robotics tool: create or update a training programme.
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
 * Creates or updates an `mcp_ai_rt_program` record.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Tool_Robotics_Create_Program extends WP_MCP_AI_Robotics_Training_Tool_Base {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'robotics_create_program';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Robotics Create Program', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Create or update a robotics training programme (season, team, programme and mentor timezones, status).', 'mcp-ai-wpoos-pro' );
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
				'program_id'      => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => self::MAX_SAFE_INTEGER,
					'description' => __( 'Existing programme ID to update. Omit to create a new programme.', 'mcp-ai-wpoos-pro' ),
				),
				'name'            => array(
					'type'        => 'string',
					'description' => __( 'Programme display name.', 'mcp-ai-wpoos-pro' ),
				),
				'slug'            => array(
					'type'        => 'string',
					'description' => __( 'Optional programme slug (derived from the name when omitted).', 'mcp-ai-wpoos-pro' ),
				),
				'season'          => array(
					'type'        => 'string',
					'description' => __( 'Season label, e.g. 2027.', 'mcp-ai-wpoos-pro' ),
				),
				'team_number'     => array(
					'type'        => 'string',
					'description' => __( 'FRC team number.', 'mcp-ai-wpoos-pro' ),
				),
				'team_name'       => array(
					'type'        => 'string',
					'description' => __( 'FRC team name.', 'mcp-ai-wpoos-pro' ),
				),
				'timezone'        => array(
					'type'        => 'string',
					'description' => __( 'Programme IANA timezone (defaults to the configured toolkit timezone).', 'mcp-ai-wpoos-pro' ),
				),
				'mentor_timezone' => array(
					'type'        => 'string',
					'description' => __( 'Optional mentor IANA timezone for dual-time display.', 'mcp-ai-wpoos-pro' ),
				),
				'source_url'      => array(
					'type'        => 'string',
					'description' => __( 'Optional source or reference URL.', 'mcp-ai-wpoos-pro' ),
				),
				'status'          => array(
					'type'        => 'string',
					'enum'        => WP_MCP_AI_Robotics_Training_Standards::program_status(),
					'description' => __( 'Programme status.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'name' ),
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
		$name       = isset( $arguments['name'] ) ? sanitize_text_field( (string) $arguments['name'] ) : '';

		if ( '' === $name ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'A programme name is required.', 'mcp-ai-wpoos-pro' )
			);
		}

		$timezone = isset( $arguments['timezone'] ) && '' !== trim( (string) $arguments['timezone'] )
			? trim( (string) $arguments['timezone'] )
			: WP_MCP_AI_Robotics_Training_Settings::resolve_timezone();

		if ( ! WP_MCP_AI_Robotics_Training_Settings::is_valid_timezone( $timezone ) ) {
			return new WP_Error(
				'robotics_invalid_timezone',
				/* translators: %s: timezone string */
				sprintf( __( 'The timezone "%s" is not a valid IANA identifier.', 'mcp-ai-wpoos-pro' ), $timezone ),
				array( 'timezone' => $timezone )
			);
		}

		$mentor_timezone = isset( $arguments['mentor_timezone'] ) ? trim( (string) $arguments['mentor_timezone'] ) : '';
		if ( '' !== $mentor_timezone && ! WP_MCP_AI_Robotics_Training_Settings::is_valid_timezone( $mentor_timezone ) ) {
			return new WP_Error(
				'robotics_invalid_timezone',
				/* translators: %s: timezone string */
				sprintf( __( 'The mentor timezone "%s" is not a valid IANA identifier.', 'mcp-ai-wpoos-pro' ), $mentor_timezone ),
				array( 'timezone' => $mentor_timezone )
			);
		}

		$status = isset( $arguments['status'] ) ? sanitize_key( (string) $arguments['status'] ) : 'active';
		if ( ! in_array( $status, WP_MCP_AI_Robotics_Training_Standards::program_status(), true ) ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'Invalid programme status.', 'mcp-ai-wpoos-pro' )
			);
		}

		$existing  = $program_id > 0 ? get_post( $program_id ) : null;
		$is_update = $existing instanceof WP_Post && WP_MCP_AI_Robotics_Training_Program_CPT::POST_TYPE === $existing->post_type;
		if ( $program_id > 0 && ! $is_update ) {
			return new WP_Error(
				'robotics_program_not_found',
				__( 'The requested training programme was not found.', 'mcp-ai-wpoos-pro' ),
				array( 'program_id' => $program_id )
			);
		}

		if ( isset( $arguments['slug'] ) && '' !== trim( (string) $arguments['slug'] ) ) {
			$slug = sanitize_title( (string) $arguments['slug'] );
		} elseif ( $is_update ) {
			$slug = (string) get_post_meta( $program_id, '_rt_program_slug', true );
			if ( '' === $slug ) {
				$slug = sanitize_title( $name );
			}
		} else {
			$slug = sanitize_title( $name );
		}

		if ( '' === $slug ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'A valid programme slug is required.', 'mcp-ai-wpoos-pro' )
			);
		}

		// Slugs are unique per site.
		$duplicates = get_posts(
			array(
				'post_type'      => WP_MCP_AI_Robotics_Training_Program_CPT::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Uniqueness check.
					array(
						'key'   => '_rt_program_slug',
						'value' => $slug,
					),
				),
			)
		);
		foreach ( $duplicates as $duplicate_id ) {
			if ( (int) $duplicate_id !== $program_id ) {
				return new WP_Error(
					'robotics_program_exists',
					/* translators: %s: programme slug */
					sprintf( __( 'A programme with the slug "%s" already exists.', 'mcp-ai-wpoos-pro' ), $slug ),
					array( 'slug' => $slug )
				);
			}
		}

		$meta = array(
			'_rt_program_slug'       => $slug,
			'_rt_program_season'     => isset( $arguments['season'] ) ? sanitize_text_field( (string) $arguments['season'] ) : '',
			'_rt_team_number'        => isset( $arguments['team_number'] ) ? sanitize_text_field( (string) $arguments['team_number'] ) : '',
			'_rt_team_name'          => isset( $arguments['team_name'] ) ? sanitize_text_field( (string) $arguments['team_name'] ) : '',
			'_rt_program_timezone'   => $timezone,
			'_rt_mentor_timezone'    => $mentor_timezone,
			'_rt_program_status'     => $status,
			'_rt_program_source_url' => isset( $arguments['source_url'] ) ? esc_url_raw( (string) $arguments['source_url'] ) : '',
		);

		if ( $is_update ) {
			wp_update_post(
				array(
					'ID'         => $program_id,
					'post_title' => $name,
				)
			);
		} else {
			$inserted = wp_insert_post(
				array(
					'post_type'   => WP_MCP_AI_Robotics_Training_Program_CPT::POST_TYPE,
					'post_title'  => $name,
					'post_status' => 'publish',
				),
				true
			);
			if ( is_wp_error( $inserted ) || 0 === (int) $inserted ) {
				return new WP_Error(
					'robotics_invalid_argument',
					__( 'Could not create the training programme.', 'mcp-ai-wpoos-pro' )
				);
			}
			$program_id = (int) $inserted;
		}

		foreach ( $meta as $key => $value ) {
			update_post_meta( $program_id, $key, $value );
		}

		return array(
			'success' => true,
			'program' => $this->format_program( $program_id ),
		);
	}
}
