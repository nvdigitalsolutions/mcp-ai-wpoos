<?php
/**
 * Get Contact Timeline — the WordPress surface for the unified CRM timeline.
 *
 * The merge, dedupe, ordering and cursor live in `lib/core`
 * (`ContactTimeline`). This tool supplies the WordPress sources: activities,
 * inbound messages and deal stage history. It is read-only.
 *
 * @package WP_MCP_AI_Pro
 * @since   3.5.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Unified contact timeline tool.
 *
 * @since 3.5.0
 */
class WP_MCP_AI_Tool_Get_Contact_Timeline implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * Timeline types accepted by the tool.
	 *
	 * @var string[]
	 */
	const TYPES = array(
		'email',
		'sms',
		'whatsapp',
		'dm',
		'call',
		'meeting',
		'note',
		'task',
		'sequence',
		'campaign',
		'stage',
		'consent',
		'deal',
	);

	/**
	 * Whether the tool is available.
	 *
	 * @return bool
	 */
	public static function is_available() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );

		return ! empty( $settings['enable_crm_toolkit'] )
			&& class_exists( '\Nvoos\Core\Application\Crm\ContactTimeline' );
	}

	/**
	 * Why the tool is unavailable.
	 *
	 * @return string
	 */
	public static function get_unavailable_reason() {
		return __( 'The shared lib/core timeline engine is required, and the CRM toolkit must be enabled.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'get_contact_timeline';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Get Contact Timeline', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Returns one merged, chronological timeline for a CRM contact across activities, inbound messages and deal stage history. Newest first, with a cursor for the next page.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Usage guidance.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Reading one contact\'s full history before a call, a reply or a handover.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Reading only logged activities; use get_contact_interactions. Listing deals; use list_deals.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'get_contact_interactions', 'get_crm_handover', 'get_workflow_inbox' ),
			'notes'           => __( 'Read-only. The shared core engine merges the sources; a failing source is reported in source_errors, not thrown.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Parameters schema.
	 *
	 * @return array
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'contact_id' => array(
					'type'        => 'integer',
					'description' => __( 'CRM contact ID. Required.', 'mcp-ai-wpoos-pro' ),
					'minimum'     => 1,
					'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
				),
				'types'      => array(
					'type'        => 'array',
					'description' => __( 'Filter by timeline type. Omit for all.', 'mcp-ai-wpoos-pro' ),
					'items'       => array(
						'type' => 'string',
						'enum' => self::TYPES,
					),
					'maxItems'    => count( self::TYPES ),
				),
				'channels'   => array(
					'type'        => 'array',
					'description' => __( 'Filter by channel (email, sms, whatsapp, …). Omit for all.', 'mcp-ai-wpoos-pro' ),
					'items'       => array( 'type' => 'string' ),
					'maxItems'    => 20,
				),
				'direction'  => array(
					'type'        => 'string',
					'description' => __( 'Filter by direction. Default: all.', 'mcp-ai-wpoos-pro' ),
					'enum'        => array( 'inbound', 'outbound', 'internal', 'all' ),
					'default'     => 'all',
				),
				'date_from'  => array(
					'type'        => 'string',
					'description' => __( 'Inclusive start date (YYYY-MM-DD).', 'mcp-ai-wpoos-pro' ),
				),
				'date_to'    => array(
					'type'        => 'string',
					'description' => __( 'Inclusive end date (YYYY-MM-DD).', 'mcp-ai-wpoos-pro' ),
				),
				'cursor'     => array(
					'type'        => 'string',
					'description' => __( 'Opaque cursor from a previous page.', 'mcp-ai-wpoos-pro' ),
				),
				'limit'      => array(
					'type'        => 'integer',
					'description' => __( 'Maximum entries to return. Default: 50, max: 100.', 'mcp-ai-wpoos-pro' ),
					'default'     => 50,
					'minimum'     => 1,
					'maximum'     => 100,
				),
			),
			'required'             => array( 'contact_id' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Required capability.
	 *
	 * @return string
	 */
	public function get_required_capability() {
		return 'read';
	}

	/**
	 * Whether this tool requires base pro.
	 *
	 * @return bool
	 */
	public function requires_base_pro() {
		return true;
	}

	/**
	 * Capability flags.
	 *
	 * @return array
	 */
	public function get_capability_flags() {
		return array( 'pro', 'read-only', 'requires-capability', 'pii-access' );
	}

	/**
	 * Execute.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 * @return array|WP_Error
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		if ( ! self::is_available() ) {
			return new WP_Error( 'unavailable', self::get_unavailable_reason() );
		}

		$uid = ! empty( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();

		if ( ! $uid || ! user_can( $uid, 'read' ) ) {
			return new WP_Error( 'forbidden', __( 'Permission denied.', 'mcp-ai-wpoos-pro' ) );
		}

		$contact_id = absint( $arguments['contact_id'] ?? 0 );

		if ( $contact_id <= 0 ) {
			return new WP_Error( 'invalid_contact', __( 'A valid contact_id is required.', 'mcp-ai-wpoos-pro' ) );
		}

		$date_from = trim( (string) ( $arguments['date_from'] ?? '' ) );
		$date_to   = trim( (string) ( $arguments['date_to'] ?? '' ) );

		foreach ( array(
			'date_from' => $date_from,
			'date_to'   => $date_to,
		) as $field => $value ) {
			if ( '' !== $value && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
				return new WP_Error(
					'invalid_date',
					sprintf(
						/* translators: %s: field name */
						__( '%s must be a date in YYYY-MM-DD format.', 'mcp-ai-wpoos-pro' ),
						$field
					)
				);
			}
		}

		$limit = min( max( absint( $arguments['limit'] ?? 50 ), 1 ), 100 );

		$sources = array();

		if ( class_exists( 'WP_MCP_AI_CRM_Timeline_Activity_Source' ) ) {
			$sources[] = new WP_MCP_AI_CRM_Timeline_Activity_Source();
		}

		if ( class_exists( 'WP_MCP_AI_CRM_Timeline_Message_Source' ) ) {
			$sources[] = new WP_MCP_AI_CRM_Timeline_Message_Source();
		}

		if ( class_exists( 'WP_MCP_AI_CRM_Timeline_Stage_Source' ) ) {
			$sources[] = new WP_MCP_AI_CRM_Timeline_Stage_Source();
		}

		if ( empty( $sources ) ) {
			return new WP_Error( 'timeline_unavailable', __( 'No timeline sources are available.', 'mcp-ai-wpoos-pro' ) );
		}

		try {
			$timeline = new \Nvoos\Core\Application\Crm\ContactTimeline( $sources );
			$page     = $timeline->get(
				$contact_id,
				array(
					'types'     => $this->list_arg( $arguments['types'] ?? array() ),
					'channels'  => $this->list_arg( $arguments['channels'] ?? array() ),
					'direction' => sanitize_key( (string) ( $arguments['direction'] ?? 'all' ) ),
					'date_from' => $date_from,
					'date_to'   => $date_to,
					'cursor'    => (string) ( $arguments['cursor'] ?? '' ),
					'limit'     => $limit,
				)
			);
		} catch ( \Throwable $e ) {
			return new WP_Error( 'timeline_failed', $e->getMessage() );
		}

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: 1: entry count, 2: contact id */
				__( 'Found %1$d timeline entries for contact #%2$d.', 'mcp-ai-wpoos-pro' ),
				count( $page->entries ),
				$contact_id
			),
			'data'    => array_merge(
				array( 'contact_id' => $contact_id ),
				$page->toArray()
			),
		);
	}

	/**
	 * Normalise an array-or-comma-string argument.
	 *
	 * @param mixed $value Raw value.
	 * @return string[]
	 */
	private function list_arg( $value ) {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$list = array();

		foreach ( $value as $item ) {
			if ( is_scalar( $item ) ) {
				$clean = strtolower( trim( (string) $item ) );

				if ( '' !== $clean ) {
					$list[] = $clean;
				}
			}
		}

		return array_values( array_unique( $list ) );
	}
}
