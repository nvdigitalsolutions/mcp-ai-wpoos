<?php
/**
 * FlowHub Order Ahead payload builder, validator and status mapper.
 *
 * Pure, unit-testable helpers used by the order service, the tools and the
 * WP-CLI commands. Deterministic field ordering keeps request hashes stable.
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

if ( ! class_exists( 'WP_MCP_AI_FlowHub_Order_Payload' ) ) {

	/**
	 * Order Ahead payload helpers.
	 */
	class WP_MCP_AI_FlowHub_Order_Payload {

		/**
		 * Allowed top-level payload keys.
		 *
		 * @var string[]
		 */
		const TOP_LEVEL_KEYS = array(
			'externalCreatedAt',
			'orderType',
			'customerId',
			'customer',
			'orderItems',
			'address',
			'requestedFulfillmentTimeStart',
			'requestedFulfillmentTimeEnd',
			'postbackUrl',
			'customerNote',
			'cartDiscountNote',
		);

		/**
		 * Explicitly forbidden keys until Phase 0 confirms their units.
		 *
		 * @var string[]
		 */
		const FORBIDDEN_KEYS = array( 'fees', 'loyaltyPointsInPennies' );

		/**
		 * Allowed customer keys.
		 *
		 * @var string[]
		 */
		const CUSTOMER_KEYS = array(
			'firstName',
			'lastName',
			'birthDate',
			'externalId',
			'email',
			'phone',
			'medRecOrBoth',
			'medId',
			'medExp',
		);

		/**
		 * Allowed order item keys.
		 *
		 * @var string[]
		 */
		const ITEM_KEYS = array( 'productId', 'quantityPurchased', 'discountNote' );

		/**
		 * Allowed address keys.
		 *
		 * @var string[]
		 */
		const ADDRESS_KEYS = array( 'street1', 'street2', 'city', 'state', 'zip' );

		/**
		 * Flowhub status → expected Kaya status (interpretation only).
		 *
		 * @var array<string,string>
		 */
		const STATUS_MAP = array(
			'new'              => 'received',
			'started'          => 'verified',
			'ready'            => 'ready',
			'inQueue'          => 'dispatched',
			'inTransit'        => 'dispatched',
			'delivered'        => 'delivered',
			'sold'             => 'closed',
			'unableToVerify'   => 'unable_to_verify',
			'unableToComplete' => 'unable_to_complete',
			'deleted'          => 'cancelled',
		);

		/**
		 * Build a canonical Order Ahead payload.
		 *
		 * Accepts canonical camelCase keys or the snake_case aliases used by
		 * tools/CLI input. Returns the payload with a deterministic key order.
		 *
		 * @param array $order   Order data.
		 * @param array $options Optional: product_id_field.
		 * @return array
		 */
		public static function build( array $order, array $options = array() ) {
			$product_field = isset( $options['product_id_field'] )
				? (string) $options['product_id_field']
				: (string) WP_MCP_AI_FlowHub_Order_Settings::value( 'flowhub_product_id_field', 'product_id' );

			$payload = array();

			$created = $order['externalCreatedAt'] ?? ( $order['external_created_at'] ?? time() );
			$created = self::to_iso8601( $created, 'UTC' );
			if ( ! is_wp_error( $created ) ) {
				$payload['externalCreatedAt'] = $created;
			}

			$order_type = $order['orderType'] ?? ( $order['order_type'] ?? '' );
			if ( '' !== $order_type ) {
				$payload['orderType'] = sanitize_key( (string) $order_type );
			}

			$customer_id = $order['customerId'] ?? ( $order['customer_id'] ?? '' );
			if ( '' !== $customer_id ) {
				$payload['customerId'] = sanitize_text_field( (string) $customer_id );
			}

			$customer = $order['customer'] ?? null;
			if ( is_array( $customer ) ) {
				$payload['customer'] = self::build_customer( $customer );
			}

			$items = $order['orderItems'] ?? ( $order['items'] ?? null );
			if ( is_array( $items ) ) {
				$built_items = array();
				foreach ( $items as $item ) {
					if ( ! is_array( $item ) ) {
						$built_items[] = $item;
						continue;
					}
					$built_items[] = self::build_item( $item, $product_field );
				}
				$payload['orderItems'] = $built_items;
			}

			$address = $order['address'] ?? null;
			if ( is_array( $address ) ) {
				$payload['address'] = self::build_address( $address );
			}

			$start = $order['requestedFulfillmentTimeStart'] ?? ( $order['requested_fulfillment_start'] ?? null );
			if ( null !== $start && '' !== $start ) {
				$iso = self::to_iso8601( $start, 'America/Jamaica' );
				if ( ! is_wp_error( $iso ) ) {
					$payload['requestedFulfillmentTimeStart'] = $iso;
				}
			}

			$end = $order['requestedFulfillmentTimeEnd'] ?? ( $order['requested_fulfillment_end'] ?? null );
			if ( null !== $end && '' !== $end ) {
				$iso = self::to_iso8601( $end, 'America/Jamaica' );
				if ( ! is_wp_error( $iso ) ) {
					$payload['requestedFulfillmentTimeEnd'] = $iso;
				}
			}

			$postback = $order['postbackUrl'] ?? ( $order['postback_url'] ?? '' );
			if ( '' !== $postback ) {
				$payload['postbackUrl'] = esc_url_raw( (string) $postback );
			}

			$note = $order['customerNote'] ?? ( $order['customer_note'] ?? '' );
			if ( '' !== $note ) {
				$payload['customerNote'] = sanitize_textarea_field( (string) $note );
			}

			$discount_note = $order['cartDiscountNote'] ?? ( $order['cart_discount_note'] ?? '' );
			if ( '' !== $discount_note ) {
				$payload['cartDiscountNote'] = sanitize_text_field( (string) $discount_note );
			}

			return $payload;
		}

		/**
		 * Build the canonical payload from tool/CLI/theme friendly input.
		 *
		 * @param array $input Raw snake_case input.
		 * @return array|WP_Error
		 */
		public static function from_input( array $input ) {
			$allowed_input = array(
				'external_ref',
				'order_type',
				'external_created_at',
				'customer',
				'items',
				'address',
				'requested_fulfillment_start',
				'requested_fulfillment_end',
				'postback_url',
				'customer_note',
				'cart_discount_note',
				'customer_id',
			);
			foreach ( array_keys( $input ) as $key ) {
				if ( ! in_array( $key, $allowed_input, true ) ) {
					return new WP_Error(
						'wp_mcp_ai_flowhub_unexpected_field',
						sprintf(
							/* translators: %s: field name */
							__( 'Unexpected field: %s', 'mcp-ai-wpoos-pro' ),
							sanitize_key( (string) $key )
						)
					);
				}
			}

			$external_ref = isset( $input['external_ref'] ) ? trim( (string) $input['external_ref'] ) : '';

			$customer_in      = isset( $input['customer'] ) && is_array( $input['customer'] ) ? $input['customer'] : array();
			$customer_allowed = array( 'name', 'first_name', 'last_name', 'phone', 'email', 'birth_date', 'external_id', 'med_rec_or_both', 'med_id', 'med_exp' );
			foreach ( array_keys( $customer_in ) as $customer_key ) {
				if ( ! in_array( $customer_key, $customer_allowed, true ) ) {
					return new WP_Error( 'wp_mcp_ai_flowhub_unexpected_field', sprintf( /* translators: %s: field name */ __( 'Unexpected customer field: %s', 'mcp-ai-wpoos-pro' ), sanitize_key( (string) $customer_key ) ) );
				}
			}
			$customer = array();
			if ( isset( $customer_in['external_id'] ) && '' !== $customer_in['external_id'] ) {
				$customer['externalId'] = sanitize_text_field( (string) $customer_in['external_id'] );
			} elseif ( '' !== $external_ref ) {
				$customer['externalId'] = $external_ref;
			}

			if ( isset( $customer_in['first_name'] ) ) {
				$customer['firstName'] = sanitize_text_field( (string) $customer_in['first_name'] );
				$customer['lastName']  = sanitize_text_field( isset( $customer_in['last_name'] ) ? (string) $customer_in['last_name'] : '' );
			} elseif ( isset( $customer_in['name'] ) ) {
				$split                 = self::split_name( (string) $customer_in['name'] );
				$customer['firstName'] = sanitize_text_field( $split['first'] );
				$customer['lastName']  = sanitize_text_field( $split['last'] );
			}

			if ( isset( $customer_in['phone'] ) && '' !== $customer_in['phone'] ) {
				$phone = self::normalize_phone_jm( (string) $customer_in['phone'] );
				if ( is_wp_error( $phone ) ) {
					return $phone;
				}
				$customer['phone'] = $phone;
			}
			if ( isset( $customer_in['email'] ) && '' !== $customer_in['email'] ) {
				$customer['email'] = sanitize_email( (string) $customer_in['email'] );
			}
			if ( isset( $customer_in['birth_date'] ) && '' !== $customer_in['birth_date'] ) {
				$customer['birthDate'] = sanitize_text_field( (string) $customer_in['birth_date'] );
			}
			if ( isset( $customer_in['med_rec_or_both'] ) && '' !== $customer_in['med_rec_or_both'] ) {
				$customer['medRecOrBoth'] = sanitize_key( (string) $customer_in['med_rec_or_both'] );
			}
			if ( isset( $customer_in['med_id'] ) && '' !== $customer_in['med_id'] ) {
				$customer['medId'] = sanitize_text_field( (string) $customer_in['med_id'] );
			}
			if ( isset( $customer_in['med_exp'] ) && '' !== $customer_in['med_exp'] ) {
				$customer['medExp'] = sanitize_text_field( (string) $customer_in['med_exp'] );
			}

			$items_in     = isset( $input['items'] ) && is_array( $input['items'] ) ? $input['items'] : array();
			$items        = array();
			$item_allowed = array( 'product_id', 'variant_id', 'numeric_id', 'productId', 'variantId', 'numericId', 'quantity', 'quantity_purchased', 'quantityPurchased', 'discount_note', 'discountNote' );
			foreach ( $items_in as $item ) {
				if ( ! is_array( $item ) ) {
					return new WP_Error( 'wp_mcp_ai_flowhub_invalid_item', __( 'Each order item must be an object.', 'mcp-ai-wpoos-pro' ) );
				}
				foreach ( array_keys( $item ) as $item_key ) {
					if ( ! in_array( $item_key, $item_allowed, true ) ) {
						return new WP_Error( 'wp_mcp_ai_flowhub_unexpected_field', sprintf( /* translators: %s: field name */ __( 'Unexpected order item field: %s', 'mcp-ai-wpoos-pro' ), sanitize_key( (string) $item_key ) ) );
					}
				}
				$row     = array(
					'product_id'    => isset( $item['product_id'] ) ? $item['product_id'] : ( $item['productId'] ?? '' ),
					'variant_id'    => isset( $item['variant_id'] ) ? $item['variant_id'] : ( $item['variantId'] ?? '' ),
					'numeric_id'    => isset( $item['numeric_id'] ) ? $item['numeric_id'] : ( $item['numericId'] ?? '' ),
					'quantity'      => isset( $item['quantity'] ) ? $item['quantity'] : ( $item['quantityPurchased'] ?? ( $item['quantity_purchased'] ?? 0 ) ),
					'discount_note' => isset( $item['discount_note'] ) ? $item['discount_note'] : ( $item['discountNote'] ?? '' ),
				);
				$items[] = $row;
			}

			$raw_order = array(
				'external_created_at'         => $input['external_created_at'] ?? time(),
				'order_type'                  => $input['order_type'] ?? '',
				'customer_id'                 => $input['customer_id'] ?? '',
				'customer'                    => $customer,
				'items'                       => $items,
				'requested_fulfillment_start' => $input['requested_fulfillment_start'] ?? null,
				'requested_fulfillment_end'   => $input['requested_fulfillment_end'] ?? null,
				'postback_url'                => $input['postback_url'] ?? '',
				'customer_note'               => $input['customer_note'] ?? '',
				'cart_discount_note'          => $input['cart_discount_note'] ?? '',
			);

			if ( isset( $input['address'] ) && is_array( $input['address'] ) ) {
				foreach ( array_keys( $input['address'] ) as $address_key ) {
					if ( ! in_array( $address_key, self::ADDRESS_KEYS, true ) ) {
						return new WP_Error( 'wp_mcp_ai_flowhub_unexpected_field', sprintf( /* translators: %s: field name */ __( 'Unexpected address field: %s', 'mcp-ai-wpoos-pro' ), sanitize_key( (string) $address_key ) ) );
					}
				}
				$raw_order['address'] = $input['address'];
			}

			$payload = self::build( $raw_order );
			$valid   = self::validate( $payload );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}

			return $payload;
		}

		/**
		 * Normalize a customer object.
		 *
		 * @param array $customer Raw customer.
		 * @return array
		 */
		protected static function build_customer( array $customer ) {
			$out = array();

			if ( isset( $customer['firstName'] ) || isset( $customer['first_name'] ) || isset( $customer['name'] ) ) {
				if ( isset( $customer['firstName'] ) || isset( $customer['first_name'] ) ) {
					$out['firstName'] = sanitize_text_field( (string) ( $customer['firstName'] ?? $customer['first_name'] ) );
					$out['lastName']  = sanitize_text_field( (string) ( $customer['lastName'] ?? ( $customer['last_name'] ?? '' ) ) );
				} else {
					$split            = self::split_name( (string) $customer['name'] );
					$out['firstName'] = sanitize_text_field( $split['first'] );
					$out['lastName']  = sanitize_text_field( $split['last'] );
				}
			}

			if ( isset( $customer['birthDate'] ) && '' !== $customer['birthDate'] ) {
				$out['birthDate'] = sanitize_text_field( (string) $customer['birthDate'] );
			}
			if ( isset( $customer['externalId'] ) && '' !== $customer['externalId'] ) {
				$out['externalId'] = sanitize_text_field( (string) $customer['externalId'] );
			}
			if ( isset( $customer['email'] ) && '' !== $customer['email'] ) {
				$out['email'] = sanitize_email( (string) $customer['email'] );
			}
			if ( isset( $customer['phone'] ) && '' !== $customer['phone'] ) {
				$phone        = self::normalize_phone_jm( (string) $customer['phone'] );
				$out['phone'] = is_wp_error( $phone ) ? (string) $customer['phone'] : $phone;
			}
			if ( isset( $customer['medRecOrBoth'] ) && '' !== $customer['medRecOrBoth'] ) {
				$out['medRecOrBoth'] = sanitize_key( (string) $customer['medRecOrBoth'] );
			}
			if ( isset( $customer['medId'] ) && '' !== $customer['medId'] ) {
				$out['medId'] = sanitize_text_field( (string) $customer['medId'] );
			}
			if ( isset( $customer['medExp'] ) && '' !== $customer['medExp'] ) {
				$out['medExp'] = sanitize_text_field( (string) $customer['medExp'] );
			}

			return $out;
		}

		/**
		 * Normalize one order item using the configured product ID field.
		 *
		 * @param array  $item          Raw item.
		 * @param string $product_field Configured product ID field.
		 * @return array
		 */
		protected static function build_item( array $item, $product_field ) {
			$out           = array();
			$has_canonical = array_key_exists( 'productId', $item ) || array_key_exists( 'quantityPurchased', $item );
			$product_id    = null;
			$quantity      = null;
			$discount_note = null;

			if ( $has_canonical ) {
				$product_id    = isset( $item['productId'] ) ? $item['productId'] : null;
				$quantity      = isset( $item['quantityPurchased'] ) ? $item['quantityPurchased'] : null;
				$discount_note = isset( $item['discountNote'] ) ? $item['discountNote'] : null;
			} else {
				foreach ( array( $product_field, 'product_id', 'variant_id', 'numeric_id' ) as $candidate ) {
					if ( isset( $item[ $candidate ] ) && '' !== $item[ $candidate ] && null !== $item[ $candidate ] ) {
						$product_id = $item[ $candidate ];
						break;
					}
				}
				$quantity      = isset( $item['quantity'] ) ? $item['quantity'] : ( isset( $item['quantity_purchased'] ) ? $item['quantity_purchased'] : null );
				$discount_note = isset( $item['discount_note'] ) ? $item['discount_note'] : ( isset( $item['discountNote'] ) ? $item['discountNote'] : null );
			}

			if ( null !== $product_id ) {
				if ( 'numeric_id' === $product_field && is_numeric( $product_id ) ) {
					$out['productId'] = (int) $product_id;
				} elseif ( is_int( $product_id ) ) {
					$out['productId'] = $product_id;
				} else {
					$out['productId'] = sanitize_text_field( (string) $product_id );
				}
			}

			if ( null !== $quantity ) {
				$out['quantityPurchased'] = is_numeric( $quantity ) ? (int) $quantity : $quantity;
			}

			if ( null !== $discount_note && '' !== $discount_note ) {
				$out['discountNote'] = sanitize_text_field( (string) $discount_note );
			}

			return $out;
		}

		/**
		 * Normalize an address object.
		 *
		 * @param array $address Raw address.
		 * @return array
		 */
		protected static function build_address( array $address ) {
			$out = array();
			foreach ( array( 'street1', 'street2', 'city', 'state', 'zip' ) as $key ) {
				if ( isset( $address[ $key ] ) ) {
					$value = sanitize_text_field( (string) $address[ $key ] );
					if ( '' !== $value || 'street2' !== $key ) {
						$out[ $key ] = $value;
					}
				}
			}
			return $out;
		}

		/**
		 * Validate a canonical payload. Fails closed on unknown keys.
		 *
		 * @param array $payload Payload to validate.
		 * @return true|WP_Error
		 */
		public static function validate( array $payload ) {
			foreach ( array_keys( $payload ) as $key ) {
				if ( in_array( $key, self::FORBIDDEN_KEYS, true ) ) {
					return new WP_Error(
						'wp_mcp_ai_flowhub_forbidden_field',
						sprintf(
							/* translators: %s: field name */
							__( 'Field "%s" is not permitted in Order Ahead payloads.', 'mcp-ai-wpoos-pro' ),
							$key
						)
					);
				}
				if ( ! in_array( $key, self::TOP_LEVEL_KEYS, true ) ) {
					return new WP_Error(
						'wp_mcp_ai_flowhub_unexpected_field',
						sprintf(
							/* translators: %s: field name */
							__( 'Unexpected payload field: %s', 'mcp-ai-wpoos-pro' ),
							$key
						)
					);
				}
			}

			if ( empty( $payload['externalCreatedAt'] ) || ! is_string( $payload['externalCreatedAt'] ) || ! self::is_iso8601( $payload['externalCreatedAt'] ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_created_at', __( 'externalCreatedAt must be an ISO-8601 date-time with a timezone offset.', 'mcp-ai-wpoos-pro' ) );
			}

			if ( ! empty( $payload['orderType'] ) ) {
				if ( ! is_string( $payload['orderType'] ) || ! in_array( $payload['orderType'], array( 'delivery', 'pickup', 'kiosk' ), true ) ) {
					return new WP_Error( 'wp_mcp_ai_flowhub_invalid_order_type', __( 'orderType must be delivery, pickup or kiosk.', 'mcp-ai-wpoos-pro' ) );
				}
			}

			if ( empty( $payload['customer'] ) || ! is_array( $payload['customer'] ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_missing_customer', __( 'customer is required.', 'mcp-ai-wpoos-pro' ) );
			}
			$customer_result = self::validate_customer( $payload['customer'] );
			if ( is_wp_error( $customer_result ) ) {
				return $customer_result;
			}

			if ( empty( $payload['orderItems'] ) || ! is_array( $payload['orderItems'] ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_missing_items', __( 'orderItems must contain at least one item.', 'mcp-ai-wpoos-pro' ) );
			}
			foreach ( $payload['orderItems'] as $item ) {
				$item_result = self::validate_item( $item );
				if ( is_wp_error( $item_result ) ) {
					return $item_result;
				}
			}

			$is_delivery = isset( $payload['orderType'] ) && 'delivery' === $payload['orderType'];

			if ( $is_delivery ) {
				if ( empty( $payload['address'] ) || ! is_array( $payload['address'] ) ) {
					return new WP_Error( 'wp_mcp_ai_flowhub_missing_address', __( 'address is required for delivery orders.', 'mcp-ai-wpoos-pro' ) );
				}
				$address_result = self::validate_address( $payload['address'] );
				if ( is_wp_error( $address_result ) ) {
					return $address_result;
				}
			} elseif ( isset( $payload['address'] ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_unexpected_address', __( 'address is only valid for delivery orders.', 'mcp-ai-wpoos-pro' ) );
			}

			$start_ts = null;
			$end_ts   = null;
			foreach ( array( 'requestedFulfillmentTimeStart', 'requestedFulfillmentTimeEnd' ) as $field ) {
				if ( isset( $payload[ $field ] ) ) {
					if ( ! is_string( $payload[ $field ] ) || ! self::is_iso8601( $payload[ $field ] ) ) {
						return new WP_Error(
							'wp_mcp_ai_flowhub_invalid_time',
							sprintf(
								/* translators: %s: field name */
								__( '%s must be an ISO-8601 date-time with a timezone offset.', 'mcp-ai-wpoos-pro' ),
								$field
							)
						);
					}
					$ts = strtotime( $payload[ $field ] );
					if ( 'requestedFulfillmentTimeStart' === $field ) {
						$start_ts = $ts;
					} else {
						$end_ts = $ts;
					}
				}
			}
			if ( null !== $start_ts && null !== $end_ts && $end_ts < $start_ts ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_window', __( 'requestedFulfillmentTimeEnd must be after requestedFulfillmentTimeStart.', 'mcp-ai-wpoos-pro' ) );
			}

			if ( isset( $payload['postbackUrl'] ) && '' !== $payload['postbackUrl'] ) {
				$url    = (string) $payload['postbackUrl'];
				$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
				if ( ! filter_var( $url, FILTER_VALIDATE_URL ) || ! in_array( strtolower( (string) $scheme ), array( 'http', 'https' ), true ) ) {
					return new WP_Error( 'wp_mcp_ai_flowhub_invalid_postback_url', __( 'postbackUrl must be a valid http(s) URL.', 'mcp-ai-wpoos-pro' ) );
				}
			}

			foreach ( array( 'customerNote', 'cartDiscountNote' ) as $note_field ) {
				if ( isset( $payload[ $note_field ] ) && ( ! is_string( $payload[ $note_field ] ) || strlen( $payload[ $note_field ] ) > 1000 ) ) {
					return new WP_Error(
						'wp_mcp_ai_flowhub_invalid_note',
						sprintf(
							/* translators: %s: field name */
							__( '%s must be a string of at most 1000 characters.', 'mcp-ai-wpoos-pro' ),
							$note_field
						)
					);
				}
			}

			if ( isset( $payload['customerId'] ) && ( ! is_string( $payload['customerId'] ) || '' === trim( $payload['customerId'] ) ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_customer_id', __( 'customerId must be a non-empty string.', 'mcp-ai-wpoos-pro' ) );
			}

			return true;
		}

		/**
		 * Validate a customer object.
		 *
		 * @param array $customer Customer data.
		 * @return true|WP_Error
		 */
		protected static function validate_customer( array $customer ) {
			foreach ( array_keys( $customer ) as $key ) {
				if ( ! in_array( $key, self::CUSTOMER_KEYS, true ) ) {
					return new WP_Error(
						'wp_mcp_ai_flowhub_unexpected_field',
						sprintf(
							/* translators: %s: field name */
							__( 'Unexpected customer field: %s', 'mcp-ai-wpoos-pro' ),
							$key
						)
					);
				}
			}

			$identifying = false;
			foreach ( array( 'firstName', 'lastName', 'externalId', 'email', 'phone' ) as $field ) {
				if ( isset( $customer[ $field ] ) && '' !== trim( (string) $customer[ $field ] ) ) {
					$identifying = true;
					break;
				}
			}
			if ( ! $identifying ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_missing_customer_identity', __( 'customer must include at least one identifying field.', 'mcp-ai-wpoos-pro' ) );
			}

			if ( isset( $customer['phone'] ) && ! preg_match( '/^\+1(?:876|658)\d{7}$/', (string) $customer['phone'] ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_phone', __( 'customer.phone must be a Jamaican E.164 number (+1876… or +1658…).', 'mcp-ai-wpoos-pro' ) );
			}

			if ( isset( $customer['email'] ) && '' !== $customer['email'] && ! is_email( $customer['email'] ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_email', __( 'customer.email is not a valid email address.', 'mcp-ai-wpoos-pro' ) );
			}

			if ( isset( $customer['birthDate'] ) && '' !== $customer['birthDate'] && ! self::is_valid_date( (string) $customer['birthDate'] ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_birth_date', __( 'customer.birthDate must be YYYY-MM-DD.', 'mcp-ai-wpoos-pro' ) );
			}

			$mode = isset( $customer['medRecOrBoth'] ) ? (string) $customer['medRecOrBoth'] : '';
			if ( '' !== $mode && ! in_array( $mode, array( 'med', 'rec', 'both' ), true ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_med_mode', __( 'customer.medRecOrBoth must be med, rec or both.', 'mcp-ai-wpoos-pro' ) );
			}

			$med_id  = isset( $customer['medId'] ) ? trim( (string) $customer['medId'] ) : '';
			$med_exp = isset( $customer['medExp'] ) ? trim( (string) $customer['medExp'] ) : '';

			if ( in_array( $mode, array( 'med', 'both' ), true ) && '' === $med_id ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_missing_med_id', __( 'customer.medId is required for medical customers.', 'mcp-ai-wpoos-pro' ) );
			}
			if ( '' !== $med_id && '' === $med_exp ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_missing_med_exp', __( 'customer.medExp is required when medId is present.', 'mcp-ai-wpoos-pro' ) );
			}
			if ( '' !== $med_exp && '' === $med_id ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_missing_med_id', __( 'customer.medId is required when medExp is present.', 'mcp-ai-wpoos-pro' ) );
			}
			if ( '' !== $med_exp && ! self::is_valid_date( $med_exp ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_med_exp', __( 'customer.medExp must be YYYY-MM-DD.', 'mcp-ai-wpoos-pro' ) );
			}

			return true;
		}

		/**
		 * Validate one order item.
		 *
		 * @param mixed $item Item array.
		 * @return true|WP_Error
		 */
		protected static function validate_item( $item ) {
			if ( ! is_array( $item ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_item', __( 'Each order item must be an object.', 'mcp-ai-wpoos-pro' ) );
			}
			foreach ( array_keys( $item ) as $key ) {
				if ( ! in_array( $key, self::ITEM_KEYS, true ) ) {
					return new WP_Error(
						'wp_mcp_ai_flowhub_unexpected_field',
						sprintf(
							/* translators: %s: field name */
							__( 'Unexpected order item field: %s', 'mcp-ai-wpoos-pro' ),
							$key
						)
					);
				}
			}
			if ( ! isset( $item['productId'] ) || ( ! is_string( $item['productId'] ) && ! is_int( $item['productId'] ) ) || '' === trim( (string) $item['productId'] ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_missing_product_id', __( 'Each order item requires a productId.', 'mcp-ai-wpoos-pro' ) );
			}
			if ( ! isset( $item['quantityPurchased'] ) || ! is_int( $item['quantityPurchased'] ) || $item['quantityPurchased'] < 1 ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_quantity', __( 'Each order item requires quantityPurchased as an integer of at least 1.', 'mcp-ai-wpoos-pro' ) );
			}
			if ( isset( $item['discountNote'] ) && ! is_string( $item['discountNote'] ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_item', __( 'discountNote must be a string.', 'mcp-ai-wpoos-pro' ) );
			}
			return true;
		}

		/**
		 * Validate a delivery address.
		 *
		 * @param array $address Address data.
		 * @return true|WP_Error
		 */
		protected static function validate_address( array $address ) {
			foreach ( array_keys( $address ) as $key ) {
				if ( ! in_array( $key, self::ADDRESS_KEYS, true ) ) {
					return new WP_Error(
						'wp_mcp_ai_flowhub_unexpected_field',
						sprintf(
							/* translators: %s: field name */
							__( 'Unexpected address field: %s', 'mcp-ai-wpoos-pro' ),
							$key
						)
					);
				}
			}
			foreach ( array( 'street1', 'city', 'state', 'zip' ) as $required ) {
				if ( ! isset( $address[ $required ] ) || '' === trim( (string) $address[ $required ] ) ) {
					return new WP_Error(
						'wp_mcp_ai_flowhub_invalid_address',
						sprintf(
							/* translators: %s: field name */
							__( 'address.%s is required for delivery orders.', 'mcp-ai-wpoos-pro' ),
							$required
						)
					);
				}
			}
			return true;
		}

		/**
		 * Normalize a Jamaican phone number to E.164.
		 *
		 * @param string $raw Raw phone number.
		 * @return string|WP_Error
		 */
		public static function normalize_phone_jm( $raw ) {
			$raw = trim( (string) $raw );
			if ( '' === $raw || preg_match( '/[A-Za-z]/', $raw ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_phone', __( 'Invalid Jamaican phone number.', 'mcp-ai-wpoos-pro' ) );
			}
			if ( ! preg_match( '/^\+?[0-9\s\-().]+$/', $raw ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_phone', __( 'Invalid Jamaican phone number.', 'mcp-ai-wpoos-pro' ) );
			}
			$digits = (string) preg_replace( '/\D+/', '', $raw );
			$length = strlen( $digits );

			if ( 7 === $length ) {
				return '+1876' . $digits;
			}
			if ( 10 === $length && preg_match( '/^(?:876|658)\d{7}$/', $digits ) ) {
				return '+1' . $digits;
			}
			if ( 11 === $length && preg_match( '/^1(?:876|658)\d{7}$/', $digits ) ) {
				return '+' . $digits;
			}

			return new WP_Error( 'wp_mcp_ai_flowhub_invalid_phone', __( 'Invalid Jamaican phone number.', 'mcp-ai-wpoos-pro' ) );
		}

		/**
		 * Split a display name into first/last name.
		 *
		 * @param string $name Full name.
		 * @return array{first:string,last:string}
		 */
		public static function split_name( $name ) {
			$name = trim( (string) preg_replace( '/\s+/', ' ', (string) $name ) );
			if ( '' === $name ) {
				return array(
					'first' => '',
					'last'  => '',
				);
			}
			$parts = explode( ' ', $name, 2 );
			return array(
				'first' => $parts[0],
				'last'  => isset( $parts[1] ) ? $parts[1] : '',
			);
		}

		/**
		 * Map a Flowhub status to the expected Kaya status.
		 *
		 * @param string $flowhub_status Flowhub status.
		 * @return string Kaya status or 'unknown'.
		 */
		public static function map_status( $flowhub_status ) {
			$status = (string) $flowhub_status;
			return isset( self::STATUS_MAP[ $status ] ) ? self::STATUS_MAP[ $status ] : 'unknown';
		}

		/**
		 * Convert a timestamp or date-time string to ISO-8601 with offset.
		 *
		 * @param int|string $value        Timestamp or date-time string.
		 * @param string     $default_tz   Timezone for naive strings.
		 * @return string|WP_Error
		 */
		public static function to_iso8601( $value, $default_tz = 'UTC' ) {
			if ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) {
				try {
					$dt = new DateTimeImmutable( '@' . (int) $value );
					$dt = $dt->setTimezone( new DateTimeZone( $default_tz ) );
					return $dt->format( 'c' );
				} catch ( Exception $e ) {
					return new WP_Error( 'wp_mcp_ai_flowhub_invalid_time', __( 'Invalid timestamp.', 'mcp-ai-wpoos-pro' ) );
				}
			}

			$string = trim( (string) $value );
			if ( '' === $string ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_time', __( 'Invalid date-time.', 'mcp-ai-wpoos-pro' ) );
			}

			try {
				if ( self::is_iso8601( $string ) ) {
					$dt = new DateTimeImmutable( $string );
				} else {
					$dt = new DateTimeImmutable( $string, new DateTimeZone( $default_tz ) );
				}
				return $dt->format( 'c' );
			} catch ( Exception $e ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_time', __( 'Invalid date-time.', 'mcp-ai-wpoos-pro' ) );
			}
		}

		/**
		 * Whether a string is ISO-8601 with a timezone designator.
		 *
		 * @param string $value Value to check.
		 * @return bool
		 */
		public static function is_iso8601( $value ) {
			return (bool) preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})$/', (string) $value );
		}

		/**
		 * Whether a string is a valid YYYY-MM-DD date.
		 *
		 * @param string $value Date string.
		 * @return bool
		 */
		protected static function is_valid_date( $value ) {
			if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
				return false;
			}
			return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
		}

		/**
		 * Deterministically encode an array as canonical JSON.
		 *
		 * Associative keys are sorted recursively; list order is preserved.
		 *
		 * @param mixed $data Data to encode.
		 * @return string
		 */
		public static function canonical_json( $data ) {
			$encoded = wp_json_encode( self::canonicalize( $data ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			return false === $encoded ? 'null' : $encoded;
		}

		/**
		 * SHA-256 of the canonical JSON representation.
		 *
		 * @param array $data Data to hash.
		 * @return string
		 */
		public static function canonical_hash( array $data ) {
			return hash( 'sha256', self::canonical_json( $data ) );
		}

		/**
		 * Recursively sort associative array keys.
		 *
		 * @param mixed $value Value.
		 * @return mixed
		 */
		protected static function canonicalize( $value ) {
			if ( ! is_array( $value ) ) {
				return $value;
			}
			if ( array_is_list( $value ) ) {
				return array_map( array( __CLASS__, 'canonicalize' ), $value );
			}
			ksort( $value, SORT_STRING );
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::canonicalize( $item );
			}
			return $value;
		}
	}
}
