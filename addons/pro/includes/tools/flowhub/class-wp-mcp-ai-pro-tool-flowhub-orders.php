<?php
/**
 * FlowHub Orders Tool.
 *
 * Lists, gets and reconciles Flowhub Order Ahead rows from the local store.
 *
 * @package WP_MCP_AI_Pro
 * @since   2.5.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_FlowHub_Orders_Store' ) ) {
	require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-settings.php';
	require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-payload.php';
	require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-orders-store.php';
	require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-scheduler.php';
	require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-service.php';
}

/**
 * FlowHub Orders Tool.
 */
class WP_MCP_AI_Pro_Tool_FlowHub_Orders implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'flowhub_orders';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'FlowHub Orders', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'List, inspect or reconcile Flowhub Order Ahead orders stored locally by the FlowHub toolkit (outbox rows and audit events).', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Checking local Flowhub order rows, sync status, errors, or running a reconcile against Flowhub.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Submitting a new order; use flowhub_order_create. Checking live status of one order; use flowhub_order_status.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'flowhub_order_status', 'flowhub_order_create' ),
			'notes'           => __( 'Reconcile defaults to dry_run=true; pass dry_run=false with confirm=true to write.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'action'       => array(
					'type'        => 'string',
					'enum'        => array( 'list', 'get', 'reconcile' ),
					'default'     => 'list',
					'description' => __( 'Action to perform.', 'mcp-ai-wpoos-pro' ),
				),
				'id'           => array(
					'type'        => 'integer',
					'description' => __( 'Local order row ID (for get).', 'mcp-ai-wpoos-pro' ),
				),
				'external_ref' => array(
					'type'        => 'string',
					'description' => __( 'External reference filter (or row lookup for get).', 'mcp-ai-wpoos-pro' ),
				),
				'status'       => array(
					'type'        => 'string',
					'description' => __( 'Filter by Flowhub status.', 'mcp-ai-wpoos-pro' ),
				),
				'sync_status'  => array(
					'type'        => 'string',
					'enum'        => array( 'queued', 'submitting', 'created', 'failed', 'needs_review', 'reconciled' ),
					'description' => __( 'Filter by sync status.', 'mcp-ai-wpoos-pro' ),
				),
				'location'     => array(
					'type'        => 'string',
					'description' => __( 'Flowhub location/import ID filter or reconcile target.', 'mcp-ai-wpoos-pro' ),
				),
				'since'        => array(
					'type'        => 'string',
					'description' => __( 'UTC datetime lower bound (YYYY-MM-DD HH:MM:SS).', 'mcp-ai-wpoos-pro' ),
				),
				'limit'        => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 200,
					'default' => 50,
				),
				'offset'       => array(
					'type'    => 'integer',
					'minimum' => 0,
					'default' => 0,
				),
				'dry_run'      => array(
					'type'        => 'boolean',
					'default'     => true,
					'description' => __( 'For reconcile: preview without writing (default true).', 'mcp-ai-wpoos-pro' ),
				),
				'confirm'      => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => __( 'Required with dry_run=false to run a live reconcile.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'   => array( 'action' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_capability_flags() {
		return array( 'pro', 'external-api', 'requires-credentials', 'requires-capability', 'write' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_required_capability() {
		return 'manage_options';
	}

	/**
	 * {@inheritdoc}
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		// Gate 1: sanitize entry.
		$action       = isset( $arguments['action'] ) ? sanitize_key( (string) $arguments['action'] ) : 'list';
		$id           = isset( $arguments['id'] ) ? absint( $arguments['id'] ) : 0;
		$external_ref = isset( $arguments['external_ref'] ) ? sanitize_text_field( (string) $arguments['external_ref'] ) : '';
		$status       = isset( $arguments['status'] ) ? sanitize_text_field( (string) $arguments['status'] ) : '';
		$sync_status  = isset( $arguments['sync_status'] ) ? sanitize_key( (string) $arguments['sync_status'] ) : '';
		$location     = isset( $arguments['location'] ) ? sanitize_text_field( (string) $arguments['location'] ) : '';
		$since        = isset( $arguments['since'] ) ? sanitize_text_field( (string) $arguments['since'] ) : '';
		$limit        = isset( $arguments['limit'] ) ? min( 200, max( 1, absint( $arguments['limit'] ) ) ) : 50;
		$offset       = isset( $arguments['offset'] ) ? absint( $arguments['offset'] ) : 0;
		$dry_run      = array_key_exists( 'dry_run', $arguments ) ? (bool) $arguments['dry_run'] : true;
		$confirm      = ! empty( $arguments['confirm'] );

		$user_id = ! empty( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();
		if ( ! $user_id || ! user_can( $user_id, $this->get_required_capability() ) ) {
			return new WP_Error( 'wp_mcp_ai_flowhub_forbidden', __( 'Permission denied.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( ! in_array( $action, array( 'list', 'get', 'reconcile' ), true ) ) {
			return new WP_Error( 'wp_mcp_ai_flowhub_invalid_action', __( 'Invalid action.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( 'list' === $action ) {
			$filters = array(
				'limit'  => $limit,
				'offset' => $offset,
			);
			if ( '' !== $status ) {
				$filters['status'] = $status;
			}
			if ( '' !== $sync_status ) {
				$filters['sync_status'] = $sync_status;
			}
			if ( '' !== $location ) {
				$filters['location_ref'] = $location;
			}
			if ( '' !== $external_ref ) {
				$filters['external_ref'] = $external_ref;
			}
			if ( '' !== $since ) {
				$filters['since'] = $since;
			}
			$rows = WP_MCP_AI_FlowHub_Orders_Store::list_rows( $filters );
			return array(
				'success' => true,
				'message' => sprintf(
					/* translators: %d: row count */
					__( 'Found %d Flowhub order rows.', 'mcp-ai-wpoos-pro' ),
					count( $rows )
				),
				'data'    => $this->sanitize_output(
					array(
						'items'  => $rows,
						'count'  => count( $rows ),
						'limit'  => $limit,
						'offset' => $offset,
					)
				),
			);
		}

		if ( 'get' === $action ) {
			$row = null;
			if ( $id ) {
				$row = WP_MCP_AI_FlowHub_Orders_Store::get( $id );
			} elseif ( '' !== $external_ref ) {
				$row = WP_MCP_AI_FlowHub_Orders_Store::get_by_ref( $external_ref );
			}
			if ( ! $row ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_order_not_found', __( 'Order not found.', 'mcp-ai-wpoos-pro' ) );
			}
			$events = WP_MCP_AI_FlowHub_Orders_Store::get_events( (int) $row['id'], 20 );
			$chain  = WP_MCP_AI_FlowHub_Orders_Store::verify_chain( (int) $row['id'] );
			return array(
				'success' => true,
				'message' => __( 'Order found.', 'mcp-ai-wpoos-pro' ),
				'data'    => $this->sanitize_output(
					array(
						'order'       => $row,
						'events'      => $events,
						'chain_valid' => true === $chain,
					)
				),
			);
		}

		// Reconcile.
		if ( ! $dry_run && ! $confirm ) {
			return new WP_Error(
				'wp_mcp_ai_flowhub_confirmation_required',
				__( 'Live reconcile requires confirm=true (dry_run defaults to true).', 'mcp-ai-wpoos-pro' )
			);
		}
		$result = WP_MCP_AI_FlowHub_Order_Service::reconcile( $location, $since, $dry_run );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array(
			'success' => true,
			'message' => $dry_run
				? __( 'Reconcile dry-run completed.', 'mcp-ai-wpoos-pro' )
				: __( 'Reconcile completed.', 'mcp-ai-wpoos-pro' ),
			'data'    => $this->sanitize_output( $result ),
		);
	}

	/**
	 * Gate 2: escape strings in the response payload.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	protected function sanitize_output( $value ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = $this->sanitize_output( $item );
			}
			return $value;
		}
		if ( is_string( $value ) ) {
			return esc_html( $value );
		}
		return $value;
	}
}
