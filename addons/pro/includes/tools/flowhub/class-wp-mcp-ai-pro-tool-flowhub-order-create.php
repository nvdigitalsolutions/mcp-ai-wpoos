<?php
/**
 * FlowHub Order Create Tool.
 *
 * Validates an Order Ahead payload and queues it for submission to Flowhub.
 * Dry-run by default; requires confirm=true to write.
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
 * FlowHub Order Create Tool.
 */
class WP_MCP_AI_Pro_Tool_FlowHub_Order_Create implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'flowhub_order_create';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'FlowHub Order Create', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Validate and queue a Flowhub Order Ahead order (pickup, delivery or kiosk). Runs as a dry-run preview by default; requires confirm=true to enqueue.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Submitting a pickup or delivery order to the Flowhub POS via Order Ahead.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Order status or listing; use flowhub_order_status or flowhub_orders.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'flowhub_order_status', 'flowhub_orders' ),
			'notes'           => __( 'Run once with dry_run=true (default) to preview the exact payload, then again with dry_run=false and confirm=true. Duplicate external_ref values are refused.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'external_ref'                => array(
					'type'        => 'string',
					'description' => __( 'Unique external reference (e.g. KP-261216-AB12).', 'mcp-ai-wpoos-pro' ),
				),
				'order_type'                  => array(
					'type'    => 'string',
					'enum'    => array( 'pickup', 'delivery', 'kiosk' ),
					'default' => 'pickup',
				),
				'customer'                    => array(
					'type'        => 'object',
					'description' => __( 'Customer fields: name or first_name/last_name, phone, email, birth_date, external_id, med_rec_or_both, med_id, med_exp.', 'mcp-ai-wpoos-pro' ),
				),
				'items'                       => array(
					'type'        => 'array',
					'description' => __( 'Order items: product_id (or variant_id / numeric_id), quantity, optional discount_note.', 'mcp-ai-wpoos-pro' ),
					'items'       => array( 'type' => 'object' ),
				),
				'address'                     => array(
					'type'        => 'object',
					'description' => __( 'Delivery address: street1, street2, city, state, zip (required for delivery).', 'mcp-ai-wpoos-pro' ),
				),
				'requested_fulfillment_start' => array(
					'type'        => 'string',
					'description' => __( 'Requested fulfilment start (ISO-8601 or Y-m-d H:i:s interpreted in America/Jamaica).', 'mcp-ai-wpoos-pro' ),
				),
				'requested_fulfillment_end'   => array(
					'type'        => 'string',
					'description' => __( 'Requested fulfilment end.', 'mcp-ai-wpoos-pro' ),
				),
				'postback_url'                => array(
					'type'        => 'string',
					'description' => __( 'Optional postback URL for status updates.', 'mcp-ai-wpoos-pro' ),
				),
				'customer_note'               => array(
					'type' => 'string',
				),
				'cart_discount_note'          => array(
					'type' => 'string',
				),
				'location_ref'                => array(
					'type'        => 'string',
					'description' => __( 'Optional Flowhub location/import ID override.', 'mcp-ai-wpoos-pro' ),
				),
				'connection_id'               => array(
					'type'        => 'string',
					'description' => __( 'Optional connection scope (conn_...).', 'mcp-ai-wpoos-pro' ),
				),
				'total_minor_units'           => array(
					'type'        => 'integer',
					'description' => __( 'Optional order total in whole JMD.', 'mcp-ai-wpoos-pro' ),
				),
				'dry_run'                     => array(
					'type'        => 'boolean',
					'default'     => true,
					'description' => __( 'Validate and preview without queueing.', 'mcp-ai-wpoos-pro' ),
				),
				'confirm'                     => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => __( 'Required with dry_run=false to enqueue the order.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'   => array( 'external_ref', 'customer', 'items' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_capability_flags() {
		return array( 'pro', 'external-api', 'requires-credentials', 'requires-capability', 'write', 'state-changing' );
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
		$external_ref  = isset( $arguments['external_ref'] ) ? sanitize_text_field( (string) $arguments['external_ref'] ) : '';
		$order_type    = isset( $arguments['order_type'] ) ? sanitize_key( (string) $arguments['order_type'] ) : 'pickup';
		$location_ref  = isset( $arguments['location_ref'] ) ? sanitize_text_field( (string) $arguments['location_ref'] ) : '';
		$connection_id = isset( $arguments['connection_id'] ) ? sanitize_text_field( (string) $arguments['connection_id'] ) : '';
		$dry_run       = array_key_exists( 'dry_run', $arguments ) ? (bool) $arguments['dry_run'] : true;
		$confirm       = ! empty( $arguments['confirm'] );
		$total         = isset( $arguments['total_minor_units'] ) ? absint( $arguments['total_minor_units'] ) : null;

		$user_id = ! empty( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();
		if ( ! $user_id || ! user_can( $user_id, $this->get_required_capability() ) ) {
			return new WP_Error( 'wp_mcp_ai_flowhub_forbidden', __( 'Permission denied.', 'mcp-ai-wpoos-pro' ) );
		}

		$customer_raw = isset( $arguments['customer'] ) && is_array( $arguments['customer'] ) ? $arguments['customer'] : array();
		$customer     = array();
		foreach ( array( 'name', 'first_name', 'last_name', 'phone', 'email', 'birth_date', 'external_id', 'med_rec_or_both', 'med_id', 'med_exp' ) as $key ) {
			if ( isset( $customer_raw[ $key ] ) && is_scalar( $customer_raw[ $key ] ) ) {
				$customer[ $key ] = 'email' === $key
					? sanitize_email( (string) $customer_raw[ $key ] )
					: sanitize_text_field( (string) $customer_raw[ $key ] );
			}
		}

		$items_raw = isset( $arguments['items'] ) && is_array( $arguments['items'] ) ? $arguments['items'] : array();
		$items     = array();
		foreach ( $items_raw as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$clean = array();
			foreach ( array( 'product_id', 'variant_id', 'numeric_id', 'productId', 'variantId', 'numericId', 'discount_note', 'discountNote' ) as $key ) {
				if ( isset( $item[ $key ] ) && is_scalar( $item[ $key ] ) ) {
					$clean[ $key ] = sanitize_text_field( (string) $item[ $key ] );
				}
			}
			foreach ( array( 'quantity', 'quantity_purchased', 'quantityPurchased' ) as $key ) {
				if ( isset( $item[ $key ] ) ) {
					$clean[ $key ] = absint( $item[ $key ] );
				}
			}
			$items[] = $clean;
		}

		$address = array();
		if ( isset( $arguments['address'] ) && is_array( $arguments['address'] ) ) {
			foreach ( array( 'street1', 'street2', 'city', 'state', 'zip' ) as $key ) {
				if ( isset( $arguments['address'][ $key ] ) && is_scalar( $arguments['address'][ $key ] ) ) {
					$address[ $key ] = sanitize_text_field( (string) $arguments['address'][ $key ] );
				}
			}
		}

		$input = array(
			'external_ref'       => $external_ref,
			'order_type'         => $order_type,
			'customer'           => $customer,
			'items'              => $items,
			'customer_id'        => isset( $arguments['customer_id'] ) ? sanitize_text_field( (string) $arguments['customer_id'] ) : '',
			'postback_url'       => isset( $arguments['postback_url'] ) ? esc_url_raw( (string) $arguments['postback_url'] ) : '',
			'customer_note'      => isset( $arguments['customer_note'] ) ? sanitize_textarea_field( (string) $arguments['customer_note'] ) : '',
			'cart_discount_note' => isset( $arguments['cart_discount_note'] ) ? sanitize_text_field( (string) $arguments['cart_discount_note'] ) : '',
		);
		if ( ! empty( $address ) ) {
			$input['address'] = $address;
		}
		if ( isset( $arguments['requested_fulfillment_start'] ) && '' !== $arguments['requested_fulfillment_start'] ) {
			$input['requested_fulfillment_start'] = sanitize_text_field( (string) $arguments['requested_fulfillment_start'] );
		}
		if ( isset( $arguments['requested_fulfillment_end'] ) && '' !== $arguments['requested_fulfillment_end'] ) {
			$input['requested_fulfillment_end'] = sanitize_text_field( (string) $arguments['requested_fulfillment_end'] );
		}
		if ( isset( $arguments['external_created_at'] ) && '' !== $arguments['external_created_at'] ) {
			$input['external_created_at'] = is_numeric( $arguments['external_created_at'] )
				? (int) $arguments['external_created_at']
				: sanitize_text_field( (string) $arguments['external_created_at'] );
		}

		$payload = WP_MCP_AI_FlowHub_Order_Payload::from_input( $input );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}
		$hash = WP_MCP_AI_FlowHub_Order_Payload::canonical_hash( $payload );

		$existing = WP_MCP_AI_FlowHub_Orders_Store::get_by_ref( $external_ref, $connection_id );
		if ( $existing ) {
			return new WP_Error(
				'wp_mcp_ai_flowhub_duplicate_ref',
				__( 'An order with this external_ref already exists. Use a new reference or check flowhub_order_status.', 'mcp-ai-wpoos-pro' )
			);
		}

		if ( $dry_run ) {
			return array(
				'success' => true,
				'message' => __( 'Dry run: payload validated. No order was queued.', 'mcp-ai-wpoos-pro' ),
				'data'    => $this->sanitize_output(
					array(
						'dry_run'               => true,
						'payload'               => $payload,
						'payload_hash'          => $hash,
						'confirmation_required' => true,
					)
				),
			);
		}

		if ( ! $confirm ) {
			return new WP_Error(
				'wp_mcp_ai_flowhub_confirmation_required',
				__( 'Set confirm=true to queue the order (run a dry_run preview first).', 'mcp-ai-wpoos-pro' )
			);
		}

		$id = WP_MCP_AI_FlowHub_Order_Service::enqueue(
			array(
				'external_ref'      => $external_ref,
				'payload'           => $payload,
				'order_type'        => '' !== $order_type ? $order_type : ( isset( $payload['orderType'] ) ? $payload['orderType'] : 'pickup' ),
				'location_ref'      => $location_ref,
				'total_minor_units' => $total,
				'connection_id'     => $connection_id,
			),
			array(
				'connection_id' => $connection_id,
				'actor_id'      => $user_id,
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		return array(
			'success' => true,
			'message' => __( 'Order queued for Flowhub submission.', 'mcp-ai-wpoos-pro' ),
			'data'    => $this->sanitize_output(
				array(
					'order_row_id' => (int) $id,
					'external_ref' => $external_ref,
					'sync_status'  => 'queued',
					'payload_hash' => $hash,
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
