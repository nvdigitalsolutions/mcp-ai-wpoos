<?php
/**
 * FlowHub Order Status Tool.
 *
 * Reads a stored Order Ahead row and optionally refreshes its status from
 * the Flowhub Order Ahead API.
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
 * FlowHub Order Status Tool.
 */
class WP_MCP_AI_Pro_Tool_FlowHub_Order_Status implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'flowhub_order_status';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'FlowHub Order Status', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Get the stored status, recent events and optionally the live Flowhub status for an Order Ahead order (by local ID, Flowhub order ID, or external reference).', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Checking the status of a single Flowhub order row, with optional live refresh.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Listing many orders; use flowhub_orders with action=list.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'flowhub_orders', 'flowhub_order_create' ),
			'notes'           => __( 'live=true calls the Flowhub API (OAuth required) and records a status event when the status changed.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'order_id'     => array(
					'type'        => array( 'integer', 'string' ),
					'description' => __( 'Local row ID or Flowhub order ID.', 'mcp-ai-wpoos-pro' ),
				),
				'external_ref' => array(
					'type'        => 'string',
					'description' => __( 'External reference (e.g. KP-261216-AB12).', 'mcp-ai-wpoos-pro' ),
				),
				'live'         => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => __( 'Refresh the status from Flowhub before returning.', 'mcp-ai-wpoos-pro' ),
				),
			),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_capability_flags() {
		return array( 'pro', 'external-api', 'requires-credentials', 'requires-capability', 'read-only' );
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
		$order_id     = isset( $arguments['order_id'] ) ? sanitize_text_field( (string) $arguments['order_id'] ) : '';
		$external_ref = isset( $arguments['external_ref'] ) ? sanitize_text_field( (string) $arguments['external_ref'] ) : '';
		$live         = ! empty( $arguments['live'] );

		$user_id = ! empty( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();
		if ( ! $user_id || ! user_can( $user_id, $this->get_required_capability() ) ) {
			return new WP_Error( 'wp_mcp_ai_flowhub_forbidden', __( 'Permission denied.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( '' === $order_id && '' === $external_ref ) {
			return new WP_Error( 'wp_mcp_ai_flowhub_missing_identifier', __( 'Provide order_id or external_ref.', 'mcp-ai-wpoos-pro' ) );
		}

		$row = null;
		if ( '' !== $order_id ) {
			if ( ctype_digit( $order_id ) ) {
				$row = WP_MCP_AI_FlowHub_Orders_Store::get( absint( $order_id ) );
			}
			if ( ! $row ) {
				$row = WP_MCP_AI_FlowHub_Orders_Store::get_by_flowhub_id( $order_id );
			}
		}
		if ( ! $row && '' !== $external_ref ) {
			$row = WP_MCP_AI_FlowHub_Orders_Store::get_by_ref( $external_ref );
		}
		if ( ! $row ) {
			return new WP_Error( 'wp_mcp_ai_flowhub_order_not_found', __( 'Order not found.', 'mcp-ai-wpoos-pro' ) );
		}

		$live_result = null;
		if ( $live ) {
			if ( empty( $row['flowhub_order_id'] ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_no_order_id', __( 'Order has no Flowhub order ID yet.', 'mcp-ai-wpoos-pro' ) );
			}
			$live_result = WP_MCP_AI_FlowHub_Order_Service::refresh_status( (int) $row['id'], 'tool' );
			if ( is_wp_error( $live_result ) ) {
				return $live_result;
			}
			$fresh = WP_MCP_AI_FlowHub_Orders_Store::get( (int) $row['id'] );
			if ( $fresh ) {
				$row = $fresh;
			}
		}

		$events = WP_MCP_AI_FlowHub_Orders_Store::get_events( (int) $row['id'], 20 );
		$chain  = WP_MCP_AI_FlowHub_Orders_Store::verify_chain( (int) $row['id'] );

		return array(
			'success' => true,
			'message' => __( 'Order status retrieved.', 'mcp-ai-wpoos-pro' ),
			'data'    => $this->sanitize_output(
				array(
					'order'                => $row,
					'events'               => $events,
					'chain_valid'          => true === $chain,
					'live'                 => $live_result,
					'expected_kaya_status' => empty( $row['flowhub_order_id'] ) ? null : WP_MCP_AI_FlowHub_Order_Payload::map_status( (string) $row['status'] ),
				)
			),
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
