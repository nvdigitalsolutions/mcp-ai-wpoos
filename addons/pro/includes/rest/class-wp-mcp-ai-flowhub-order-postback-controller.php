<?php
/**
 * Flowhub Order Ahead postback receiver.
 *
 * Unauthenticated provider callback secured by HMAC or a shared token. The
 * body is never trusted: after verification the receiver records a minimal
 * event (ids/hashes only) and schedules an async status pull so the API
 * remains the source of truth.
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

if ( ! class_exists( 'WP_MCP_AI_FlowHub_Order_Postback_Controller' ) ) {

	/**
	 * REST controller for Flowhub order postbacks.
	 */
	class WP_MCP_AI_FlowHub_Order_Postback_Controller extends WP_REST_Controller {

		/**
		 * REST namespace.
		 *
		 * @var string
		 */
		protected $namespace = 'mcp-ai-pro/v1';

		/**
		 * REST base.
		 *
		 * @var string
		 */
		protected $rest_base = 'flowhub/order-postback';

		/**
		 * Max body size (bytes).
		 *
		 * @var int
		 */
		const MAX_BODY_BYTES = 65536;

		/**
		 * Constructor.
		 */
		public function __construct() {
			add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		}

		/**
		 * Register the postback route.
		 *
		 * @return void
		 */
		public function register_routes() {
			register_rest_route(
				$this->namespace,
				'/' . $this->rest_base,
				array(
					array(
						'methods'             => WP_REST_Server::CREATABLE,
						'callback'            => array( $this, 'handle' ),
						'permission_callback' => array( $this, 'verify_request' ),
					),
				)
			);
		}


		/**
		 * Load dependent classes.
		 *
		 * @return void
		 */
		protected function load_deps() {
			$base = defined( 'WP_MCP_AI_PRO_PATH' ) ? WP_MCP_AI_PRO_PATH : trailingslashit( dirname( __DIR__, 2 ) );
			$dir  = $base . 'includes/';
			foreach ( array(
				'class-wp-mcp-ai-flowhub-order-settings.php',
				'class-wp-mcp-ai-flowhub-order-payload.php',
				'class-wp-mcp-ai-flowhub-orders-store.php',
				'class-wp-mcp-ai-flowhub-order-scheduler.php',
				'class-wp-mcp-ai-flowhub-order-service.php',
			) as $file ) {
				if ( file_exists( $dir . $file ) ) {
					require_once $dir . $file;
				}
			}
		}

		/**
		 * Verify the incoming postback (permission callback).
		 *
		 * @param WP_REST_Request $request Request.
		 * @return true|WP_Error
		 */
		public function verify_request( WP_REST_Request $request ) {
			$this->load_deps();

			$body = (string) $request->get_body();
			if ( strlen( $body ) > self::MAX_BODY_BYTES ) {
				return new WP_Error(
					'wp_mcp_ai_flowhub_payload_too_large',
					__( 'Postback payload is too large.', 'mcp-ai-wpoos-pro' ),
					array( 'status' => 413 )
				);
			}

			$mode   = (string) WP_MCP_AI_FlowHub_Order_Settings::value( 'postback_verification', 'hmac' );
			$secret = WP_MCP_AI_FlowHub_Order_Settings::get_secret( 'postback_secret' );
			if ( '' === $secret ) {
				return new WP_Error(
					'wp_mcp_ai_flowhub_postback_not_configured',
					__( 'Postback verification is not configured.', 'mcp-ai-wpoos-pro' ),
					array( 'status' => 403 )
				);
			}

			if ( 'token' === $mode ) {
				$token = $request->get_header( 'x-flowhub-token' );
				if ( ! is_string( $token ) || '' === $token ) {
					$token = $request->get_param( 'token' );
				}
				if ( ! is_string( $token ) || '' === $token || ! hash_equals( hash( 'sha256', $secret ), hash( 'sha256', $token ) ) ) {
					return $this->rate_limit_failure(
						new WP_Error( 'wp_mcp_ai_flowhub_postback_unauthorized', __( 'Unauthorized.', 'mcp-ai-wpoos-pro' ), array( 'status' => 403 ) )
					);
				}
				return true;
			}

			$result = $this->verify_hmac( $request, $body, $secret );
			if ( is_wp_error( $result ) ) {
				return $this->rate_limit_failure( $result );
			}
			return true;
		}

		/**
		 * Count failed verifications per IP (never trust X-Forwarded-For here).
		 * Valid provider callbacks are exempt so an unauthenticated flood behind a
		 * shared proxy or CDN cannot throttle legitimate postbacks.
		 *
		 * @param WP_Error $error Verification error.
		 * @return WP_Error
		 */
		protected function rate_limit_failure( WP_Error $error ) {
			$ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
			$rl_key = 'mcp_ai_flowhub_pb_rl_' . substr( hash( 'sha256', $ip . '|' . wp_salt( 'auth' ) ), 0, 32 );
			$limit  = max( 0, (int) apply_filters( 'wp_mcp_ai_flowhub_postback_rate_limit', 60 ) );
			$count  = (int) get_transient( $rl_key );
			++$count;
			set_transient( $rl_key, $count, MINUTE_IN_SECONDS );
			if ( $count > $limit ) {
				return new WP_Error(
					'wp_mcp_ai_flowhub_rate_limited',
					__( 'Too many requests.', 'mcp-ai-wpoos-pro' ),
					array( 'status' => 429 )
				);
			}
			return $error;
		}

		/**
		 * Verify an HMAC-signed postback.
		 *
		 * Supports Standard Webhooks headers (webhook-id / webhook-timestamp /
		 * webhook-signature) and a custom X-Flowhub-Signature header
		 * (sha256=<hex> over the raw body, or over timestamp.body when
		 * X-Flowhub-Timestamp is present).
		 *
		 * @param WP_REST_Request $request Request.
		 * @param string          $body    Raw body.
		 * @param string          $secret  Decrypted signing secret.
		 * @return true|WP_Error
		 */
		protected function verify_hmac( WP_REST_Request $request, $body, $secret ) {
			$tolerance = (int) apply_filters(
				'wp_mcp_ai_flowhub_postback_tolerance',
				(int) WP_MCP_AI_FlowHub_Order_Settings::value( 'postback_tolerance_seconds', 300 )
			);

			$webhook_signature = $request->get_header( 'webhook-signature' );
			if ( is_string( $webhook_signature ) && '' !== $webhook_signature ) {
				$webhook_id        = (string) $request->get_header( 'webhook-id' );
				$webhook_timestamp = (string) $request->get_header( 'webhook-timestamp' );
				if ( '' === $webhook_id || ! ctype_digit( $webhook_timestamp ) ) {
					return new WP_Error( 'wp_mcp_ai_flowhub_postback_unauthorized', __( 'Unauthorized.', 'mcp-ai-wpoos-pro' ), array( 'status' => 401 ) );
				}
				if ( abs( time() - (int) $webhook_timestamp ) > $tolerance ) {
					return new WP_Error( 'wp_mcp_ai_flowhub_postback_stale', __( 'Unauthorized.', 'mcp-ai-wpoos-pro' ), array( 'status' => 401 ) );
				}

				$key = $secret;
				if ( 0 === strpos( $secret, 'whsec_' ) ) {
					$decoded = base64_decode( substr( $secret, 6 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Standard Webhooks secret format.
					if ( false !== $decoded ) {
						$key = $decoded;
					}
				}
				$expected = base64_encode( hash_hmac( 'sha256', $webhook_id . '.' . $webhook_timestamp . '.' . $body, $key, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Signature encoding.

				foreach ( preg_split( '/\s+/', trim( $webhook_signature ) ) as $candidate ) {
					$parts = explode( ',', (string) $candidate, 2 );
					if ( 2 !== count( $parts ) || 'v1' !== $parts[0] ) {
						continue;
					}
					$sig = $parts[1];
					if ( '' !== $sig && hash_equals( $expected, $sig ) ) {
						return true;
					}
				}
				return new WP_Error( 'wp_mcp_ai_flowhub_postback_unauthorized', __( 'Unauthorized.', 'mcp-ai-wpoos-pro' ), array( 'status' => 401 ) );
			}

			$signature = $request->get_header( 'x-flowhub-signature' );
			if ( ! is_string( $signature ) || '' === trim( $signature ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_postback_unauthorized', __( 'Unauthorized.', 'mcp-ai-wpoos-pro' ), array( 'status' => 401 ) );
			}
			$signature = trim( $signature );
			if ( 0 === stripos( $signature, 'sha256=' ) ) {
				$signature = substr( $signature, 7 );
			}

			$timestamp = $request->get_header( 'x-flowhub-timestamp' );
			$signed    = $body;
			if ( is_string( $timestamp ) && '' !== $timestamp ) {
				if ( ! ctype_digit( $timestamp ) || abs( time() - (int) $timestamp ) > $tolerance ) {
					return new WP_Error( 'wp_mcp_ai_flowhub_postback_stale', __( 'Unauthorized.', 'mcp-ai-wpoos-pro' ), array( 'status' => 401 ) );
				}
				$signed = $timestamp . '.' . $body;
			}

			$expected_hex = hash_hmac( 'sha256', $signed, $secret );
			if ( hash_equals( $expected_hex, strtolower( $signature ) ) ) {
				return true;
			}
			$expected_b64 = base64_encode( hash_hmac( 'sha256', $signed, $secret, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Signature encoding.
			if ( hash_equals( $expected_b64, $signature ) ) {
				return true;
			}

			return new WP_Error( 'wp_mcp_ai_flowhub_postback_unauthorized', __( 'Unauthorized.', 'mcp-ai-wpoos-pro' ), array( 'status' => 401 ) );
		}

		/**
		 * Handle a verified postback.
		 *
		 * @param WP_REST_Request $request Request.
		 * @return WP_REST_Response|WP_Error
		 */
		public function handle( WP_REST_Request $request ) {
			$this->load_deps();

			$body = (string) $request->get_body();
			$data = json_decode( $body, true );
			if ( ! is_array( $data ) ) {
				return new WP_Error(
					'wp_mcp_ai_flowhub_invalid_json',
					__( 'Malformed JSON body.', 'mcp-ai-wpoos-pro' ),
					array( 'status' => 400 )
				);
			}

			$order_id = '';
			foreach ( array( 'orderId', 'order_id', 'id' ) as $key ) {
				if ( isset( $data[ $key ] ) && ( is_string( $data[ $key ] ) || is_int( $data[ $key ] ) ) && '' !== trim( (string) $data[ $key ] ) ) {
					$order_id = trim( (string) $data[ $key ] );
					break;
				}
			}
			if ( '' === $order_id && isset( $data['data'] ) && is_array( $data['data'] ) ) {
				foreach ( array( 'orderId', 'order_id', 'id' ) as $key ) {
					if ( isset( $data['data'][ $key ] ) && ( is_string( $data['data'][ $key ] ) || is_int( $data['data'][ $key ] ) ) && '' !== trim( (string) $data['data'][ $key ] ) ) {
						$order_id = trim( (string) $data['data'][ $key ] );
						break;
					}
				}
			}
			$order_id = substr( sanitize_text_field( $order_id ), 0, 64 );

			if ( '' === $order_id ) {
				return new WP_Error(
					'wp_mcp_ai_flowhub_missing_order_id',
					__( 'Missing orderId.', 'mcp-ai-wpoos-pro' ),
					array( 'status' => 400 )
				);
			}

			$webhook_id = $request->get_header( 'webhook-id' );
			$dedupe_raw = is_string( $webhook_id ) && '' !== $webhook_id ? $webhook_id : $body;
			$dedupe_key = 'mcp_ai_flowhub_pb_seen_' . substr( hash( 'sha256', $dedupe_raw ), 0, 40 );
			if ( false !== get_transient( $dedupe_key ) ) {
				return new WP_REST_Response( array( 'received' => true ), 200 );
			}
			$tolerance  = absint(
				apply_filters(
					'wp_mcp_ai_flowhub_postback_tolerance',
					(int) WP_MCP_AI_FlowHub_Order_Settings::value( 'postback_tolerance_seconds', 300 )
				)
			);
			$dedupe_ttl = max( HOUR_IN_SECONDS, ( $tolerance * 2 ) + 60 );
			set_transient( $dedupe_key, 1, $dedupe_ttl );

			$payload_hash = hash( 'sha256', $body );
			$mode         = (string) WP_MCP_AI_FlowHub_Order_Settings::value( 'postback_verification', 'hmac' );

			$row = class_exists( 'WP_MCP_AI_FlowHub_Orders_Store' )
				? WP_MCP_AI_FlowHub_Orders_Store::get_by_flowhub_id( $order_id )
				: null;

			if ( $row && class_exists( 'WP_MCP_AI_FlowHub_Orders_Store' ) ) {
				WP_MCP_AI_FlowHub_Orders_Store::append_event(
					(int) $row['id'],
					'postback_received',
					array(
						'source'           => 'postback',
						'flowhub_order_id' => $order_id,
						'data'             => array(
							'verified'              => true,
							'verification'          => 'token' === $mode ? 'token' : 'hmac',
							'payload_hash'          => $payload_hash,
							'flowhub_order_id_hash' => hash( 'sha256', $order_id ),
						),
					)
				);
			} elseif ( class_exists( 'WP_MCP_AI_FlowHub_Order_Service' ) ) {
				do_action( 'wp_mcp_ai_flowhub_postback_unknown_order', $order_id );
			}

			// Verify-then-pull: schedule an async status pull; never trust body status.
			if ( class_exists( 'WP_MCP_AI_FlowHub_Order_Scheduler' ) && class_exists( 'WP_MCP_AI_FlowHub_Order_Service' ) ) {
				WP_MCP_AI_FlowHub_Order_Scheduler::schedule_single(
					WP_MCP_AI_FlowHub_Order_Service::HOOK_PULL,
					array( $order_id ),
					time() + 1
				);
			}

			return new WP_REST_Response( array( 'received' => true ), 200 );
		}
	}
}
