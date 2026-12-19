<?php
/**
 * FlowHub Customer Lookup Tool.
 *
 * Read-only lookup against Flowhub Orders API v1 customer endpoints.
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

if ( ! class_exists( 'WP_MCP_AI_FlowHub_Order_Service' ) ) {
	require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-settings.php';
	require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-payload.php';
	require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-orders-store.php';
	require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-scheduler.php';
	require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-service.php';
}

/**
 * FlowHub Customer Lookup Tool.
 */
class WP_MCP_AI_Pro_Tool_FlowHub_Customer_Lookup implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'flowhub_customer_lookup';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'FlowHub Customer Lookup', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Look up a Flowhub customer by phone (Jamaican numbers are normalised to E.164), customer ID, or email via the Orders API v1.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Finding an existing Flowhub customer before creating a verification record or checking order history.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Creating or updating customers; use flowhub_customer_sync.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'flowhub_customer_sync', 'flowhub_order_status' ),
			'notes'           => __( 'Uses OAuth when configured, otherwise the legacy clientId/key (Orders API v1 accepts both).', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'by'    => array(
					'type'        => 'string',
					'enum'        => array( 'phone', 'id', 'email' ),
					'default'     => 'phone',
					'description' => __( 'Lookup key.', 'mcp-ai-wpoos-pro' ),
				),
				'value' => array(
					'type'        => 'string',
					'description' => __( 'Phone number, Flowhub customer ID, or email address.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'   => array( 'by', 'value' ),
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
		$by    = isset( $arguments['by'] ) ? sanitize_key( (string) $arguments['by'] ) : 'phone';
		$value = isset( $arguments['value'] ) ? trim( sanitize_text_field( (string) $arguments['value'] ) ) : '';

		$user_id = ! empty( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();
		if ( ! $user_id || ! user_can( $user_id, $this->get_required_capability() ) ) {
			return new WP_Error( 'wp_mcp_ai_flowhub_forbidden', __( 'Permission denied.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( ! in_array( $by, array( 'phone', 'id', 'email' ), true ) ) {
			return new WP_Error( 'wp_mcp_ai_flowhub_invalid_lookup', __( 'Lookup type must be phone, id or email.', 'mcp-ai-wpoos-pro' ) );
		}
		if ( '' === $value ) {
			return new WP_Error( 'wp_mcp_ai_flowhub_missing_value', __( 'A lookup value is required.', 'mcp-ai-wpoos-pro' ) );
		}

		$client = WP_MCP_AI_FlowHub_Order_Service::make_client();
		if ( is_wp_error( $client ) ) {
			return $client;
		}

		if ( 'phone' === $by ) {
			$phone = WP_MCP_AI_FlowHub_Order_Payload::normalize_phone_jm( $value );
			if ( is_wp_error( $phone ) ) {
				return $phone;
			}
			$result = $client->find_customer_by_phone( $phone );
		} elseif ( 'id' === $by ) {
			$result = $client->get_customer( $value );
		} else {
			$email = sanitize_email( $value );
			if ( ! is_email( $email ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_email', __( 'Invalid email address.', 'mcp-ai-wpoos-pro' ) );
			}
			$result = $client->find_customers_by_email( $email );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'success' => true,
			'message' => __( 'Customer lookup completed.', 'mcp-ai-wpoos-pro' ),
			'data'    => $this->sanitize_output(
				array(
					'by'     => $by,
					'result' => $result,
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
