<?php
/**
 * FlowHub Customer Sync Tool.
 *
 * Creates or updates a Flowhub customer via Orders API v1. Dry-run by
 * default; requires confirm=true to write.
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
 * FlowHub Customer Sync Tool.
 */
class WP_MCP_AI_Pro_Tool_FlowHub_Customer_Sync implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'flowhub_customer_sync';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'FlowHub Customer Sync', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Create or update a Flowhub customer (verification details such as phone, address, and medical ID) via the Orders API v1. Dry-run by default; requires confirm=true to write.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Storing verified customer details in Flowhub after verification.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Read-only lookup; use flowhub_customer_lookup.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'flowhub_customer_lookup' ),
			'notes'           => __( 'Field names follow the Orders API v1 customer contract; confirm exact fields in Phase 0. Run dry_run first.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'action'      => array(
					'type'    => 'string',
					'enum'    => array( 'create', 'update' ),
					'default' => 'create',
				),
				'customer_id' => array(
					'type'        => 'string',
					'description' => __( 'Flowhub customer ID (required for update).', 'mcp-ai-wpoos-pro' ),
				),
				'first_name'  => array( 'type' => 'string' ),
				'last_name'   => array( 'type' => 'string' ),
				'phone'       => array(
					'type'        => 'string',
					'description' => __( 'Jamaican phone number; normalised to E.164.', 'mcp-ai-wpoos-pro' ),
				),
				'email'       => array( 'type' => 'string' ),
				'birth_date'  => array(
					'type'        => 'string',
					'description' => __( 'YYYY-MM-DD.', 'mcp-ai-wpoos-pro' ),
				),
				'street1'     => array( 'type' => 'string' ),
				'city'        => array( 'type' => 'string' ),
				'state'       => array( 'type' => 'string' ),
				'zip'         => array( 'type' => 'string' ),
				'med_id'      => array( 'type' => 'string' ),
				'med_exp'     => array(
					'type'        => 'string',
					'description' => __( 'YYYY-MM-DD medical ID expiry.', 'mcp-ai-wpoos-pro' ),
				),
				'store_id'    => array( 'type' => 'string' ),
				'dry_run'     => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'confirm'     => array(
					'type'    => 'boolean',
					'default' => false,
				),
			),
			'required'   => array( 'action' ),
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
		$action      = isset( $arguments['action'] ) ? sanitize_key( (string) $arguments['action'] ) : 'create';
		$customer_id = isset( $arguments['customer_id'] ) ? sanitize_text_field( (string) $arguments['customer_id'] ) : '';
		$store_id    = isset( $arguments['store_id'] ) ? sanitize_text_field( (string) $arguments['store_id'] ) : '';
		$dry_run     = array_key_exists( 'dry_run', $arguments ) ? (bool) $arguments['dry_run'] : true;
		$confirm     = ! empty( $arguments['confirm'] );

		$user_id = ! empty( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();
		if ( ! $user_id || ! user_can( $user_id, $this->get_required_capability() ) ) {
			return new WP_Error( 'wp_mcp_ai_flowhub_forbidden', __( 'Permission denied.', 'mcp-ai-wpoos-pro' ) );
		}
		if ( ! in_array( $action, array( 'create', 'update' ), true ) ) {
			return new WP_Error( 'wp_mcp_ai_flowhub_invalid_action', __( 'Invalid action.', 'mcp-ai-wpoos-pro' ) );
		}
		if ( 'update' === $action && '' === $customer_id ) {
			return new WP_Error( 'wp_mcp_ai_flowhub_invalid_customer', __( 'customer_id is required for update.', 'mcp-ai-wpoos-pro' ) );
		}

		$data    = array();
		$mapping = array(
			'first_name' => 'firstName',
			'last_name'  => 'lastName',
			'email'      => 'email',
			'birth_date' => 'birthDate',
			'med_id'     => 'medId',
			'med_exp'    => 'medIdExpiration',
		);
		foreach ( $mapping as $input_key => $api_key ) {
			if ( isset( $arguments[ $input_key ] ) && '' !== $arguments[ $input_key ] ) {
				if ( 'email' === $input_key ) {
					$value = sanitize_email( (string) $arguments[ $input_key ] );
					if ( '' === $value || ! is_email( $value ) ) {
						return new WP_Error( 'wp_mcp_ai_flowhub_invalid_email', __( 'Invalid email address.', 'mcp-ai-wpoos-pro' ) );
					}
					$data[ $api_key ] = $value;
					continue;
				}
				$data[ $api_key ] = sanitize_text_field( (string) $arguments[ $input_key ] );
			}
		}
		if ( isset( $arguments['phone'] ) && '' !== $arguments['phone'] ) {
			$phone = WP_MCP_AI_FlowHub_Order_Payload::normalize_phone_jm( (string) $arguments['phone'] );
			if ( is_wp_error( $phone ) ) {
				return $phone;
			}
			$data['phone'] = $phone;
		}

		$address = array();
		foreach ( array( 'street1', 'city', 'state', 'zip' ) as $key ) {
			if ( isset( $arguments[ $key ] ) && '' !== $arguments[ $key ] ) {
				$address[ $key ] = sanitize_text_field( (string) $arguments[ $key ] );
			}
		}
		if ( ! empty( $address ) ) {
			$data['address'] = $address;
		}

		if ( empty( $data ) ) {
			return new WP_Error( 'wp_mcp_ai_flowhub_missing_fields', __( 'Provide at least one customer field to sync.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( $dry_run ) {
			return array(
				'success' => true,
				'message' => __( 'Dry run: customer fields validated. Nothing was written.', 'mcp-ai-wpoos-pro' ),
				'data'    => $this->sanitize_output(
					array(
						'dry_run'               => true,
						'action'                => $action,
						'customer_id'           => $customer_id,
						'fields'                => $data,
						'confirmation_required' => true,
					)
				),
			);
		}

		if ( ! $confirm ) {
			return new WP_Error(
				'wp_mcp_ai_flowhub_confirmation_required',
				__( 'Set confirm=true to write the customer to Flowhub (run a dry_run preview first).', 'mcp-ai-wpoos-pro' )
			);
		}

		$client = WP_MCP_AI_FlowHub_Order_Service::make_client();
		if ( is_wp_error( $client ) ) {
			return $client;
		}

		$result = 'update' === $action
			? $client->update_customer( $customer_id, $data, $store_id )
			: $client->create_customer( $data, $store_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'success' => true,
			'message' => 'update' === $action
				? __( 'Customer updated in Flowhub.', 'mcp-ai-wpoos-pro' )
				: __( 'Customer created in Flowhub.', 'mcp-ai-wpoos-pro' ),
			'data'    => $this->sanitize_output(
				array(
					'action'      => $action,
					'customer_id' => $customer_id,
					'result'      => $result,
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
