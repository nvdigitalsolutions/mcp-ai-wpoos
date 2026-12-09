<?php
/**
 * Printful webhook receiver.
 *
 * Printful does not sign webhook deliveries, and a store may register only one
 * webhook URL. The URL therefore carries a long random secret, compared in
 * constant time; the handler acknowledges immediately and does the order work
 * on a queued action.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_Printful_Webhook' ) ) {

	/**
	 * Receives and applies Printful webhook events.
	 *
	 * Event envelope (Printful docs):
	 *   { type, created, retries, store, data }
	 *
	 * Printful retries at 1, 4, 16, 64, 256 and 1024 minutes, so delivery is
	 * at-least-once: every event is keyed on type + created + store + object id
	 * and a duplicate is acknowledged without re-applying it.
	 */
	class WP_MCP_AI_Printful_Webhook {

		/**
		 * REST namespace used by the plugin.
		 *
		 * @var string
		 */
		const REST_NAMESPACE = 'mcp-ai/v1';

		/**
		 * Route path.
		 *
		 * @var string
		 */
		const ROUTE = '/printful/webhook';

		/**
		 * Option holding the URL secret.
		 *
		 * @var string
		 */
		const SECRET_OPTION = 'wp_mcp_ai_printful_webhook_secret';

		/**
		 * Queued-action hook.
		 *
		 * @var string
		 */
		const EVENT_HOOK = 'wp_mcp_ai_printful_webhook_event';

		/**
		 * Transient prefix for the idempotency ring.
		 *
		 * @var string
		 */
		const SEEN_PREFIX = 'wp_mcp_ai_pf_wh_';

		/**
		 * Maximum accepted body size (bytes). Real events are a few KB.
		 *
		 * @var int
		 */
		const MAX_BODY = 262144;

		/**
		 * Application-level deliveries allowed per IP per minute.
		 *
		 * @var int
		 */
		const MAX_PER_MINUTE = 120;

		/**
		 * Register hooks.
		 */
		public static function init() {
			add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
			add_action( self::EVENT_HOOK, array( __CLASS__, 'dispatch_event' ), 10, 2 );
		}

		/**
		 * Register the receiver route.
		 */
		public static function register_routes() {
			register_rest_route(
				self::REST_NAMESPACE,
				self::ROUTE,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					// Printful cannot send a nonce or a WP user. The handler is
					// the gate: it verifies the URL secret before doing anything.
					'permission_callback' => '__return_true',
					'callback'            => array( __CLASS__, 'handle' ),
				)
			);
		}

		/**
		 * Return (and lazily create) the URL secret.
		 *
		 * @return string
		 */
		public static function get_secret() {
			$secret = get_option( self::SECRET_OPTION, '' );

			if ( ! is_string( $secret ) || strlen( $secret ) < 32 ) {
				$secret = wp_generate_password( 48, false, false );
				update_option( self::SECRET_OPTION, $secret, false );
			}

			return $secret;
		}

		/**
		 * The full receiver URL, secret included. Register this with Printful.
		 *
		 * @return string
		 */
		public static function get_endpoint_url() {
			return add_query_arg(
				'token',
				rawurlencode( self::get_secret() ),
				rest_url( self::REST_NAMESPACE . self::ROUTE )
			);
		}

		/**
		 * Handle a delivery.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response|WP_Error
		 */
		public static function handle( WP_REST_Request $request ) {
			$token = $request->get_param( 'token' );
			if ( ! is_string( $token ) || ! hash_equals( self::get_secret(), $token ) ) {
				return new WP_Error(
					'wp_mcp_ai_printful_webhook_forbidden',
					__( 'Invalid webhook token.', 'mcp-ai-wpoos' ),
					array( 'status' => 403 )
				);
			}

			if ( ! self::check_rate_limit() ) {
				return new WP_Error(
					'wp_mcp_ai_printful_webhook_rate_limited',
					__( 'Too many webhook deliveries.', 'mcp-ai-wpoos' ),
					array( 'status' => 429 )
				);
			}

			$body = $request->get_body();
			if ( strlen( $body ) > self::MAX_BODY ) {
				return new WP_Error(
					'wp_mcp_ai_printful_webhook_too_large',
					__( 'Webhook payload is too large.', 'mcp-ai-wpoos' ),
					array( 'status' => 413 )
				);
			}

			$payload = $request->get_json_params();
			if ( ! is_array( $payload ) || ! isset( $payload['type'] ) || ! is_string( $payload['type'] ) ) {
				return new WP_Error(
					'wp_mcp_ai_printful_webhook_invalid',
					__( 'Malformed webhook payload.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$type = sanitize_key( $payload['type'] );
			if ( '' === $type ) {
				return new WP_Error(
					'wp_mcp_ai_printful_webhook_invalid_type',
					__( 'Missing webhook event type.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$event = array(
				'type'    => $type,
				'created' => isset( $payload['created'] ) && is_numeric( $payload['created'] ) ? absint( $payload['created'] ) : 0,
				'retries' => isset( $payload['retries'] ) && is_numeric( $payload['retries'] ) ? absint( $payload['retries'] ) : 0,
				'store'   => isset( $payload['store'] ) && is_numeric( $payload['store'] ) ? absint( $payload['store'] ) : 0,
				'data'    => isset( $payload['data'] ) && is_array( $payload['data'] ) ? $payload['data'] : array(),
			);

			$key = self::event_key( $event );
			if ( get_transient( $key ) ) {
				return rest_ensure_response(
					array(
						'ok'        => true,
						'duplicate' => true,
					)
				);
			}
			set_transient( $key, 1, DAY_IN_SECONDS );

			self::enqueue( $event );

			return rest_ensure_response( array( 'ok' => true ) );
		}

		/**
		 * Per-IP delivery limiter. The secret is the real gate; this only keeps
		 * a leaked URL from flooding the queue.
		 *
		 * @return bool
		 */
		protected static function check_rate_limit() {
			$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
			if ( '' === $ip ) {
				return true;
			}

			$key     = 'wp_mcp_ai_pf_wh_rl_' . md5( $ip );
			$current = get_transient( $key );

			if ( false === $current ) {
				set_transient( $key, 1, MINUTE_IN_SECONDS );
				return true;
			}
			if ( (int) $current >= (int) apply_filters( 'wp_mcp_ai_printful_webhook_rate_limit', self::MAX_PER_MINUTE ) ) {
				return false;
			}

			set_transient( $key, (int) $current + 1, MINUTE_IN_SECONDS );
			return true;
		}

		/**
		 * Stable idempotency key.
		 *
		 * `retries` is deliberately excluded: it increments on every retry, so
		 * including it would defeat deduplication.
		 *
		 * @param array $event Event envelope.
		 * @return string
		 */
		protected static function event_key( $event ) {
			$data  = $event['data'];
			$parts = array( $event['type'], (string) $event['created'], (string) $event['store'] );

			if ( isset( $data['order']['id'] ) ) {
				$parts[] = 'order:' . absint( $data['order']['id'] );
			}
			if ( isset( $data['shipment']['id'] ) ) {
				$parts[] = 'shipment:' . absint( $data['shipment']['id'] );
			}
			if ( isset( $data['sync_product']['id'] ) ) {
				$parts[] = 'product:' . absint( $data['sync_product']['id'] );
			}
			if ( isset( $data['product_id'] ) ) {
				$parts[] = 'stock:' . absint( $data['product_id'] );
			}

			return self::SEEN_PREFIX . md5( implode( '|', $parts ) );
		}

		/**
		 * Queue the event. Action Scheduler when present, WP-Cron otherwise.
		 *
		 * @param array $event Event envelope.
		 */
		protected static function enqueue( $event ) {
			$args = array( $event['type'], $event['data'] );

			if ( function_exists( 'as_enqueue_async_action' ) ) {
				as_enqueue_async_action( self::EVENT_HOOK, $args, 'wp_mcp_ai_printful' );
				return;
			}

			wp_schedule_single_event( time(), self::EVENT_HOOK, $args );
		}

		/**
		 * Apply one event.
		 *
		 * @param string $type Event type.
		 * @param array  $data Event data.
		 */
		public static function dispatch_event( $type, $data ) {
			if ( ! is_array( $data ) ) {
				return;
			}

			switch ( $type ) {
				case 'package_shipped':
					self::apply_shipment( $data );
					break;

				case 'package_returned':
					self::apply_return( $data );
					break;

				case 'order_failed':
				case 'order_canceled':
				case 'order_refunded':
				case 'order_put_hold':
				case 'order_put_hold_approval':
				case 'order_remove_hold':
					self::apply_order_status( $type, $data );
					break;

				case 'stock_updated':
					self::apply_stock_update( $data );
					break;

				default:
					// product_synced / product_updated / product_deleted and
					// any future type: notify, do not guess.
					break;
			}

			/**
			 * Fires for every verified Printful webhook event.
			 *
			 * @since 1.0.0
			 *
			 * @param string $type Event type.
			 * @param array  $data Event data.
			 */
			do_action( 'wp_mcp_ai_printful_webhook', $type, $data );
		}

		/**
		 * Resolve the WooCommerce order for a Printful order payload.
		 *
		 * The recommended link is `external_id` = the Woo order id. The fallback
		 * is the `_printful_order_id` meta written when the plugin imports the
		 * order.
		 *
		 * @param array $order_data Printful order payload.
		 * @return WC_Order|false
		 */
		protected static function resolve_order( $order_data ) {
			if ( ! function_exists( 'wc_get_order' ) || ! is_array( $order_data ) ) {
				return false;
			}

			$external = isset( $order_data['external_id'] ) ? $order_data['external_id'] : '';
			if ( is_numeric( $external ) ) {
				$order = wc_get_order( absint( $external ) );
				if ( $order instanceof WC_Order ) {
					return $order;
				}
			}

			$printful_id = isset( $order_data['id'] ) ? absint( $order_data['id'] ) : 0;
			if ( $printful_id && function_exists( 'wc_get_orders' ) ) {
				$ids = wc_get_orders(
					array(
						'limit'      => 1,
						'return'     => 'ids',
						'meta_key'   => '_printful_order_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
						'meta_value' => $printful_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					)
				);
				if ( ! empty( $ids ) ) {
					$order = wc_get_order( $ids[0] );
					if ( $order instanceof WC_Order ) {
						return $order;
					}
				}
			}

			return false;
		}

		/**
		 * Record a shipment on the order: note, tracking meta, optional complete.
		 *
		 * @param array $data Event data.
		 */
		protected static function apply_shipment( $data ) {
			$order = self::resolve_order( isset( $data['order'] ) ? $data['order'] : array() );
			if ( ! $order ) {
				return;
			}

			$shipment = isset( $data['shipment'] ) && is_array( $data['shipment'] ) ? $data['shipment'] : array();
			$carrier  = isset( $shipment['carrier'] ) ? sanitize_text_field( $shipment['carrier'] ) : '';
			$service  = isset( $shipment['service'] ) ? sanitize_text_field( $shipment['service'] ) : '';
			$number   = isset( $shipment['tracking_number'] ) ? sanitize_text_field( (string) $shipment['tracking_number'] ) : '';
			$url      = isset( $shipment['tracking_url'] ) ? esc_url_raw( $shipment['tracking_url'] ) : '';
			$ship_id  = isset( $shipment['id'] ) ? absint( $shipment['id'] ) : 0;

			$shipments             = $order->get_meta( '_printful_shipments' );
			$shipments             = is_array( $shipments ) ? $shipments : array();
			$shipments[ $ship_id ] = array(
				'carrier'         => $carrier,
				'service'         => $service,
				'tracking_number' => $number,
				'tracking_url'    => $url,
				'shipped_at'      => isset( $shipment['shipped_at'] ) ? absint( $shipment['shipped_at'] ) : 0,
			);
			$order->update_meta_data( '_printful_shipments', $shipments );

			if ( $number ) {
				$order->update_meta_data( '_printful_tracking_number', $number );
			}
			if ( $url ) {
				$order->update_meta_data( '_printful_tracking_url', $url );
			}
			if ( $carrier ) {
				$order->update_meta_data( '_printful_carrier', $carrier );
			}

			$order->add_order_note(
				sprintf(
					/* translators: 1: carrier, 2: service, 3: tracking number, 4: tracking URL */
					__( 'Printful shipment: %1$s %2$s. Tracking: %3$s %4$s', 'mcp-ai-wpoos' ),
					$carrier,
					$service,
					$number,
					$url
				)
			);

			$order->save();

			/**
			 * Filter whether a fully shipped order is marked completed.
			 *
			 * Printful can ship one order in several packages, so completing on
			 * the first shipment is wrong by default.
			 *
			 * @since 1.0.0
			 *
			 * @param bool     $complete Whether to complete the order.
			 * @param WC_Order $order    Order.
			 * @param array    $shipment Shipment payload.
			 */
			if ( apply_filters( 'wp_mcp_ai_printful_auto_complete', false, $order, $shipment ) ) {
				$order->update_status( 'completed', __( 'Printful reported the order as shipped.', 'mcp-ai-wpoos' ) );
			}
		}

		/**
		 * Record a returned package.
		 *
		 * @param array $data Event data.
		 */
		protected static function apply_return( $data ) {
			$order = self::resolve_order( isset( $data['order'] ) ? $data['order'] : array() );
			if ( ! $order ) {
				return;
			}

			$reason = isset( $data['reason'] ) ? sanitize_text_field( $data['reason'] ) : '';
			$order->add_order_note(
				sprintf(
					/* translators: %s: return reason */
					__( 'Printful package returned. Reason: %s', 'mcp-ai-wpoos' ),
					$reason ? $reason : __( 'not provided', 'mcp-ai-wpoos' )
				)
			);
			$order->save();
		}

		/**
		 * Record a status-changing order event.
		 *
		 * @param string $type Event type.
		 * @param array  $data Event data.
		 */
		protected static function apply_order_status( $type, $data ) {
			$order = self::resolve_order( isset( $data['order'] ) ? $data['order'] : array() );
			if ( ! $order ) {
				return;
			}

			$reason = isset( $data['reason'] ) ? sanitize_text_field( $data['reason'] ) : '';
			$amount = isset( $data['amount'] ) ? sanitize_text_field( (string) $data['amount'] ) : '';

			switch ( $type ) {
				case 'order_failed':
					/* translators: %s: failure reason */
					$note = sprintf( __( 'Printful could not fulfil the order. Reason: %s', 'mcp-ai-wpoos' ), $reason );
					break;
				case 'order_canceled':
					/* translators: %s: cancellation reason */
					$note = sprintf( __( 'Printful canceled the order. Reason: %s', 'mcp-ai-wpoos' ), $reason );
					break;
				case 'order_refunded':
					/* translators: %s: refunded amount */
					$note = sprintf( __( 'Printful refunded %s.', 'mcp-ai-wpoos' ), $amount );
					break;
				case 'order_put_hold':
				case 'order_put_hold_approval':
					/* translators: %s: hold reason */
					$note = sprintf( __( 'Printful put the order on hold. Reason: %s', 'mcp-ai-wpoos' ), $reason );
					break;
				default:
					$note = __( 'Printful removed the hold on the order.', 'mcp-ai-wpoos' );
					break;
			}

			$order->add_order_note( $note );
			$order->save();
		}

		/**
		 * Invalidate cached product data for a stock change.
		 *
		 * @param array $data Event data.
		 */
		protected static function apply_stock_update( $data ) {
			$printful_product_id = isset( $data['product_id'] ) ? absint( $data['product_id'] ) : 0;
			if ( ! $printful_product_id || ! function_exists( 'wc_get_products' ) ) {
				return;
			}

			$ids = wc_get_products(
				array(
					'limit'      => 5,
					'return'     => 'ids',
					'meta_key'   => '_printful_product_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value' => $printful_product_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			);

			foreach ( $ids as $product_id ) {
				if ( function_exists( 'wc_delete_product_transients' ) ) {
					wc_delete_product_transients( $product_id );
				}
				clean_post_cache( $product_id );
			}
		}
	}
}
