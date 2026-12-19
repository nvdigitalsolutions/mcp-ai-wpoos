<?php
/**
 * Flowhub Order Ahead order service (outbox worker, status sync, reconcile).
 *
 * Persists orders before any HTTP call, claims rows atomically, submits via
 * the Flowhub Order Ahead API, and never auto-retries a create that may have
 * reached Flowhub (timeout/5xx → needs_review + reconcile).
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

	/**
	 * Order Ahead application service.
	 */
	class WP_MCP_AI_FlowHub_Order_Service {

		/**
		 * Action Scheduler / WP-Cron hook: process one queued order row.
		 *
		 * @var string
		 */
		const HOOK_PROCESS = 'wp_mcp_ai_flowhub_process_order';

		/**
		 * Hook: pull status for one Flowhub order ID.
		 *
		 * @var string
		 */
		const HOOK_PULL = 'wp_mcp_ai_flowhub_pull_order_status';

		/**
		 * Hook: reconcile one needs_review row.
		 *
		 * @var string
		 */
		const HOOK_RECONCILE_SINGLE = 'wp_mcp_ai_flowhub_reconcile_single';

		/**
		 * Recurring hook: poll open orders.
		 *
		 * @var string
		 */
		const HOOK_POLL = 'wp_mcp_ai_flowhub_poll_orders';

		/**
		 * Recurring hook: nightly reconcile.
		 *
		 * @var string
		 */
		const HOOK_RECONCILE = 'wp_mcp_ai_flowhub_reconcile';

		/**
		 * Action Scheduler group.
		 *
		 * @var string
		 */
		const GROUP = 'wp-mcp-ai-flowhub';

		/**
		 * Rows older than this (seconds) are flagged by reconcile.
		 *
		 * @var int
		 */
		const AMBIGUITY_WINDOW = 1800;

		/**
		 * Resolve a Pro include path.
		 *
		 * @param string $file Relative file name under includes/.
		 * @return string
		 */
		protected static function include_path( $file ) {
			$base = defined( 'WP_MCP_AI_PRO_PATH' ) ? WP_MCP_AI_PRO_PATH : trailingslashit( dirname( __DIR__ ) );
			return $base . 'includes/' . $file;
		}

		/**
		 * Load dependent classes.
		 *
		 * @return void
		 */
		protected static function load_deps() {
			$files = array(
				'class-wp-mcp-ai-flowhub-order-settings.php',
				'class-wp-mcp-ai-flowhub-oauth.php',
				'class-wp-mcp-ai-flowhub-order-payload.php',
				'class-wp-mcp-ai-flowhub-orders-store.php',
				'class-wp-mcp-ai-flowhub-order-scheduler.php',
			);
			foreach ( $files as $file ) {
				$path = self::include_path( $file );
				if ( file_exists( $path ) ) {
					require_once $path;
				}
			}
		}

		/**
		 * Build an Order Ahead client.
		 *
		 * @return WP_MCP_AI_FlowHub_Client|WP_Error
		 */
		public static function make_client() {
			self::load_deps();
			$file = self::include_path( 'class-wp-mcp-ai-flowhub-client.php' );
			if ( ! class_exists( 'WP_MCP_AI_FlowHub_Client' ) && file_exists( $file ) ) {
				require_once $file;
			}
			if ( class_exists( 'WP_MCP_AI_FlowHub_Client' ) && method_exists( 'WP_MCP_AI_FlowHub_Client', 'from_order_ahead' ) ) {
				return WP_MCP_AI_FlowHub_Client::from_order_ahead();
			}

			// Collision-proof fallback: the legacy base client may have claimed
			// the case-insensitive class name first.
			$transport = self::include_path( 'class-wp-mcp-ai-flowhub-order-transport.php' );
			if ( file_exists( $transport ) ) {
				require_once $transport;
			}
			if ( class_exists( 'WP_MCP_AI_FlowHub_Order_Transport' ) ) {
				return WP_MCP_AI_FlowHub_Order_Transport::from_settings();
			}

			return new WP_Error(
				'wp_mcp_ai_flowhub_client_unavailable',
				__( 'The FlowHub Order Ahead client is unavailable.', 'mcp-ai-wpoos-pro' )
			);
		}

		/**
		 * Enqueue an order for submission.
		 *
		 * @param array $row  Order payload + metadata (external_ref required).
		 * @param array $meta Optional meta (connection_id, actor_id).
		 * @return int|WP_Error Row ID.
		 */
		public static function enqueue( array $row, array $meta = array() ) {
			self::load_deps();

			if ( ! WP_MCP_AI_FlowHub_Order_Settings::is_order_ahead_enabled() ) {
				return new WP_Error(
					'wp_mcp_ai_flowhub_order_ahead_disabled',
					__( 'Flowhub Order Ahead submission is disabled in the settings.', 'mcp-ai-wpoos-pro' )
				);
			}

			$external_ref = isset( $row['external_ref'] ) ? trim( (string) $row['external_ref'] ) : '';
			if ( '' === $external_ref ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_ref', __( 'external_ref is required.', 'mcp-ai-wpoos-pro' ) );
			}

			$payload = isset( $row['payload'] ) && is_array( $row['payload'] ) ? $row['payload'] : array();
			$valid   = WP_MCP_AI_FlowHub_Order_Payload::validate( $payload );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}

			$hash          = WP_MCP_AI_FlowHub_Order_Payload::canonical_hash( $payload );
			$settings      = WP_MCP_AI_FlowHub_Order_Settings::get();
			$connection_id = isset( $row['connection_id'] ) ? (string) $row['connection_id'] : ( isset( $meta['connection_id'] ) ? (string) $meta['connection_id'] : '' );
			$location_ref  = isset( $row['location_ref'] ) && '' !== $row['location_ref']
				? (string) $row['location_ref']
				: ( ! empty( $settings['location_import_id'] ) ? $settings['location_import_id'] : '' );
			$customer_ext  = isset( $row['customer_external_id'] ) && '' !== $row['customer_external_id']
				? (string) $row['customer_external_id']
				: ( isset( $payload['customer']['externalId'] ) ? (string) $payload['customer']['externalId'] : $external_ref );
			$order_type    = isset( $row['order_type'] ) ? (string) $row['order_type'] : ( isset( $payload['orderType'] ) ? (string) $payload['orderType'] : 'pickup' );

			$created = WP_MCP_AI_FlowHub_Orders_Store::create_or_get(
				$external_ref,
				array(
					'payload'              => $payload,
					'payload_hash'         => $hash,
					'order_type'           => $order_type,
					'location_ref'         => $location_ref,
					'customer_external_id' => $customer_ext,
					'total_minor_units'    => isset( $row['total_minor_units'] ) ? $row['total_minor_units'] : null,
					'currency'             => 'JMD',
				),
				$connection_id
			);
			if ( is_wp_error( $created ) ) {
				return $created;
			}

			$id = (int) $created['id'];

			if ( empty( $created['created'] ) ) {
				$existing = WP_MCP_AI_FlowHub_Orders_Store::get( $id );
				if ( $existing && 'queued' === $existing['sync_status'] ) {
					self::schedule_process( $id, 5 );
				}
				return $id;
			}

			$event = WP_MCP_AI_FlowHub_Orders_Store::append_event(
				$id,
				'queued',
				array(
					'status'   => 'queued',
					'source'   => 'api',
					'actor_id' => isset( $meta['actor_id'] ) ? absint( $meta['actor_id'] ) : 0,
					'data'     => array(
						'payload_hash' => $hash,
						'order_type'   => $order_type,
					),
				)
			);
			unset( $event );

			self::schedule_process( $id, 5 );
			return $id;
		}

		/**
		 * Schedule the process action shortly.
		 *
		 * @param int $order_row_id Row ID.
		 * @param int $delay        Delay in seconds.
		 * @return void
		 */
		protected static function schedule_process( $order_row_id, $delay = 5 ) {
			self::load_deps();
			if ( class_exists( 'WP_MCP_AI_FlowHub_Order_Scheduler' ) ) {
				WP_MCP_AI_FlowHub_Order_Scheduler::schedule_single( self::HOOK_PROCESS, array( (int) $order_row_id ), time() + max( 1, (int) $delay ) );
			}
		}

		/**
		 * Schedule a status pull for a Flowhub order ID.
		 *
		 * @param string $flowhub_order_id Flowhub order ID.
		 * @param int    $delay            Delay in seconds.
		 * @return void
		 */
		protected static function schedule_pull( $flowhub_order_id, $delay = 60 ) {
			self::load_deps();
			if ( class_exists( 'WP_MCP_AI_FlowHub_Order_Scheduler' ) ) {
				WP_MCP_AI_FlowHub_Order_Scheduler::schedule_single( self::HOOK_PULL, array( (string) $flowhub_order_id ), time() + max( 1, (int) $delay ) );
			}
		}

		/**
		 * Schedule a near-term single-row reconcile check.
		 *
		 * @param int $order_row_id Row ID.
		 * @param int $delay        Delay in seconds.
		 * @return void
		 */
		protected static function schedule_reconcile_single( $order_row_id, $delay = 600 ) {
			self::load_deps();
			if ( class_exists( 'WP_MCP_AI_FlowHub_Order_Scheduler' ) ) {
				WP_MCP_AI_FlowHub_Order_Scheduler::schedule_single( self::HOOK_RECONCILE_SINGLE, array( (int) $order_row_id ), time() + max( 1, (int) $delay ) );
			}
		}

		/**
		 * Process one queued/failed order row.
		 *
		 * @param int $order_row_id Row ID.
		 * @return void
		 */
		public static function process( $order_row_id ) {
			self::load_deps();
			$order_row_id = absint( $order_row_id );
			$row          = WP_MCP_AI_FlowHub_Orders_Store::get( $order_row_id );
			if ( ! $row ) {
				return;
			}
			if ( ! in_array( $row['sync_status'], array( 'queued', 'failed' ), true ) ) {
				return;
			}

			$max_attempts = max( 1, (int) WP_MCP_AI_FlowHub_Order_Settings::value( 'order_max_attempts', 5 ) );
			if ( (int) $row['attempts'] >= $max_attempts && 'failed' === $row['sync_status'] ) {
				return;
			}

			if ( ! empty( $row['next_attempt_at'] ) ) {
				$due = strtotime( $row['next_attempt_at'] . ' UTC' );
				if ( false !== $due && $due > time() ) {
					self::schedule_process( $order_row_id, max( 1, $due - time() ) );
					return;
				}
			}

			if ( ! WP_MCP_AI_FlowHub_Order_Settings::is_order_ahead_enabled() ) {
				return;
			}

			$token = wp_generate_uuid4();
			if ( ! WP_MCP_AI_FlowHub_Orders_Store::claim_for_submission( $order_row_id, $token ) ) {
				return;
			}

			$request_started = false;
			try {
				$attempt = (int) $row['attempts'] + 1;

				$payload = $row['payload'];
				if ( ! is_array( $payload ) || empty( $payload ) ) {
					WP_MCP_AI_FlowHub_Orders_Store::record_attempt_result(
						$order_row_id,
						array(
							'sync_status' => 'failed',
							'last_error'  => __( 'Stored payload is missing.', 'mcp-ai-wpoos-pro' ),
							'event_name'  => 'validation_failed',
							'event_data'  => array(
								'error_code' => 'payload_missing',
								'attempt'    => $attempt,
							),
							'source'      => 'worker',
						)
					);
					return;
				}

				$valid = WP_MCP_AI_FlowHub_Order_Payload::validate( $payload );
				if ( is_wp_error( $valid ) ) {
					WP_MCP_AI_FlowHub_Orders_Store::record_attempt_result(
						$order_row_id,
						array(
							'sync_status' => 'failed',
							'last_error'  => $valid->get_error_message(),
							'event_name'  => 'validation_failed',
							'event_data'  => array(
								'error_code' => $valid->get_error_code(),
								'attempt'    => $attempt,
							),
							'source'      => 'worker',
						)
					);
					return;
				}

				$client = self::make_client();
				if ( is_wp_error( $client ) ) {
					WP_MCP_AI_FlowHub_Orders_Store::record_attempt_result(
						$order_row_id,
						array(
							'sync_status' => 'failed',
							'last_error'  => $client->get_error_message(),
							'event_name'  => 'config_error',
							'event_data'  => array(
								'error_code' => $client->get_error_code(),
								'attempt'    => $attempt,
							),
							'source'      => 'worker',
						)
					);
					self::alert( $client->get_error_message(), array( 'order_row_id' => $order_row_id ) );
					return;
				}

				$request_started = true;
				$response        = $client->create_order_ahead( $payload );
				$request_started = false;

				if ( is_wp_error( $response ) ) {
					self::handle_create_error( $order_row_id, $response, $attempt, $max_attempts );
					return;
				}

				$order_id = '';
				foreach ( array( 'orderId', 'order_id', 'id' ) as $key ) {
					if ( ! empty( $response[ $key ] ) && ( is_string( $response[ $key ] ) || is_int( $response[ $key ] ) ) ) {
						$order_id = trim( (string) $response[ $key ] );
						break;
					}
				}

				if ( '' === $order_id ) {
					self::handle_ambiguous(
						$order_row_id,
						__( 'Flowhub accepted the request but returned no order ID.', 'mcp-ai-wpoos-pro' ),
						array(
							'payload_hash' => $row['payload_hash'],
							'attempt'      => $attempt,
						)
					);
					return;
				}

				$flowhub_status = isset( $response['status'] ) && is_string( $response['status'] ) && '' !== trim( $response['status'] )
					? substr( sanitize_text_field( $response['status'] ), 0, 24 )
					: 'new';

				$recorded = WP_MCP_AI_FlowHub_Orders_Store::record_attempt_result(
					$order_row_id,
					array(
						'sync_status'      => 'created',
						'status'           => $flowhub_status,
						'flowhub_order_id' => $order_id,
						'last_error'       => null,
						'next_attempt_at'  => null,
						'synced_at'        => WP_MCP_AI_FlowHub_Orders_Store::now(),
						'event_name'       => 'created',
						'event_status'     => $flowhub_status,
						'event_data'       => array(
							'order_id' => $order_id,
							'status'   => $flowhub_status,
							'attempt'  => $attempt,
						),
						'source'           => 'worker',
					)
				);
				if ( is_wp_error( $recorded ) ) {
					self::alert(
						__( 'Could not record a created Flowhub order.', 'mcp-ai-wpoos-pro' ),
						array(
							'order_row_id'     => $order_row_id,
							'flowhub_order_id' => $order_id,
						)
					);
					return;
				}

				$updated = WP_MCP_AI_FlowHub_Orders_Store::get( $order_row_id );
				if ( $updated ) {
					do_action( 'wp_mcp_ai_flowhub_order_sync_changed', $updated, 'submitting', 'created', array( 'source' => 'worker' ) );
					do_action( 'wp_mcp_ai_flowhub_order_status_changed', $updated, 'queued', $flowhub_status, 'create' );
				}
				self::schedule_pull( $order_id, 60 );
			} catch ( Throwable $e ) {
				self::handle_exception( $order_row_id, $e, $request_started );
			} finally {
				WP_MCP_AI_FlowHub_Orders_Store::release_claim( $order_row_id, $token );
			}
		}

		/**
		 * Classify and record a create-order WP_Error.
		 *
		 * @param int      $order_row_id Row ID.
		 * @param WP_Error $error       Error from the client.
		 * @param int      $attempt      Attempt number (after claim).
		 * @param int      $max_attempts Max attempts.
		 * @return void
		 */
		protected static function handle_create_error( $order_row_id, $error, $attempt, $max_attempts ) {
			$code   = $error->get_error_code();
			$data   = $error->get_error_data();
			$data   = is_array( $data ) ? $data : array();
			$status = isset( $data['status'] ) ? (int) $data['status'] : 0;
			$msg    = $error->get_error_message();

			if ( 'wp_mcp_ai_flowhub_rate_limited' === $code ) {
				$retry_after = isset( $data['retry_after'] ) ? (int) $data['retry_after'] : 60;
				$retry_after = max( 1, min( 900, $retry_after ) );
				if ( $attempt >= $max_attempts ) {
					WP_MCP_AI_FlowHub_Orders_Store::record_attempt_result(
						$order_row_id,
						array(
							'sync_status' => 'failed',
							'last_error'  => $msg,
							'event_name'  => 'retry_exhausted',
							'event_data'  => array(
								'error_code'  => $code,
								'http_status' => $status,
								'attempt'     => $attempt,
							),
							'source'      => 'worker',
						)
					);
					self::alert( __( 'Order Ahead retries exhausted after rate limiting.', 'mcp-ai-wpoos-pro' ), array( 'order_row_id' => $order_row_id ) );
					return;
				}
				$next = gmdate( 'Y-m-d H:i:s', time() + $retry_after );
				WP_MCP_AI_FlowHub_Orders_Store::record_attempt_result(
					$order_row_id,
					array(
						'sync_status'     => 'queued',
						'last_error'      => $msg,
						'next_attempt_at' => $next,
						'event_name'      => 'rate_limited',
						'event_data'      => array(
							'retry_after' => $retry_after,
							'attempt'     => $attempt,
						),
						'source'          => 'worker',
					)
				);
				self::schedule_process( $order_row_id, $retry_after );
				return;
			}

			if ( in_array( $code, array( 'wp_mcp_ai_flowhub_auth_failed', 'wp_mcp_ai_flowhub_auth_not_configured', 'wp_mcp_ai_flowhub_missing_credentials' ), true ) ) {
				WP_MCP_AI_FlowHub_Orders_Store::record_attempt_result(
					$order_row_id,
					array(
						'sync_status' => 'failed',
						'last_error'  => $msg,
						'event_name'  => 'auth_failed',
						'event_data'  => array(
							'error_code'  => $code,
							'http_status' => $status,
							'attempt'     => $attempt,
						),
						'source'      => 'worker',
					)
				);
				self::alert(
					__( 'Flowhub authentication failed while submitting an order.', 'mcp-ai-wpoos-pro' ),
					array(
						'order_row_id' => $order_row_id,
						'error_code'   => $code,
					)
				);
				return;
			}

			if ( in_array( $code, array( 'wp_mcp_ai_flowhub_unavailable', 'wp_mcp_ai_flowhub_invalid_response' ), true ) || ! empty( $data['ambiguous'] ) ) {
				self::handle_ambiguous(
					$order_row_id,
					$msg,
					array(
						'error_code'  => $code,
						'http_status' => $status,
						'attempt'     => $attempt,
					)
				);
				return;
			}

			WP_MCP_AI_FlowHub_Orders_Store::record_attempt_result(
				$order_row_id,
				array(
					'sync_status' => 'failed',
					'last_error'  => $msg,
					'event_name'  => 'validation_failed',
					'event_data'  => array(
						'error_code'  => $code,
						'http_status' => $status,
						'attempt'     => $attempt,
					),
					'source'      => 'worker',
				)
			);
		}

		/**
		 * Record an ambiguous create outcome (needs_review, no auto retry).
		 *
		 * @param int    $order_row_id Row ID.
		 * @param string $message      Message.
		 * @param array  $event_data   Event data.
		 * @return void
		 */
		protected static function handle_ambiguous( $order_row_id, $message, array $event_data = array() ) {
			WP_MCP_AI_FlowHub_Orders_Store::record_attempt_result(
				$order_row_id,
				array(
					'sync_status'     => 'needs_review',
					'last_error'      => $message,
					'next_attempt_at' => null,
					'event_name'      => 'ambiguous_failure',
					'event_data'      => $event_data,
					'source'          => 'worker',
				)
			);
			self::alert(
				__( 'Order submission outcome is ambiguous; check Flowhub before retrying.', 'mcp-ai-wpoos-pro' ),
				array( 'order_row_id' => $order_row_id )
			);
			self::schedule_reconcile_single( $order_row_id, 600 );
		}

		/**
		 * Record an unexpected worker exception.
		 *
		 * @param int       $order_row_id   Row ID.
		 * @param Throwable $e              Exception.
		 * @param bool      $request_started Whether the HTTP request may have been sent.
		 * @return void
		 */
		protected static function handle_exception( $order_row_id, $e, $request_started ) {
			$message = 'Unexpected worker error: ' . self::sanitize_exception_message( $e->getMessage() );
			if ( $request_started ) {
				WP_MCP_AI_FlowHub_Orders_Store::record_attempt_result(
					$order_row_id,
					array(
						'sync_status' => 'needs_review',
						'last_error'  => $message,
						'event_name'  => 'ambiguous_failure',
						'event_data'  => array( 'exception' => get_class( $e ) ),
						'source'      => 'worker',
					)
				);
				self::alert( $message, array( 'order_row_id' => $order_row_id ) );
				self::schedule_reconcile_single( $order_row_id, 600 );
			} else {
				WP_MCP_AI_FlowHub_Orders_Store::record_attempt_result(
					$order_row_id,
					array(
						'sync_status' => 'failed',
						'last_error'  => $message,
						'event_name'  => 'worker_exception',
						'event_data'  => array( 'exception' => get_class( $e ) ),
						'source'      => 'worker',
					)
				);
			}
			do_action( 'wp_mcp_ai_flowhub_order_worker_exception', $order_row_id, $e );
		}

		/**
		 * Sanitize an exception message for storage.
		 *
		 * @param string $message Raw message.
		 * @return string
		 */
		protected static function sanitize_exception_message( $message ) {
			$message = wp_strip_all_tags( (string) $message );
			$message = preg_replace( '/[A-Za-z0-9_\-\.]{40,}/', '[redacted]', $message );
			return substr( trim( (string) $message ), 0, 300 );
		}

		/**
		 * Fire the alert action and log the event.
		 *
		 * @param string $message Message.
		 * @param array  $context Context (ids/codes only).
		 * @return void
		 */
		protected static function alert( $message, array $context = array() ) {
			do_action( 'wp_mcp_ai_flowhub_order_alert', $message, $context );
			if ( class_exists( 'WP_MCP_AI_Logger' ) && method_exists( 'WP_MCP_AI_Logger', 'log_error' ) ) {
				WP_MCP_AI_Logger::log_error( 'FlowHub Order Ahead: ' . $message, $context );
			}
		}

		/**
		 * Fetch the live status for a stored order.
		 *
		 * @param int    $id     Row ID.
		 * @param string $source Event source.
		 * @return array|WP_Error
		 */
		public static function refresh_status( $id, $source = 'poll' ) {
			self::load_deps();
			$id  = absint( $id );
			$row = WP_MCP_AI_FlowHub_Orders_Store::get( $id );
			if ( ! $row ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_order_not_found', __( 'Order row not found.', 'mcp-ai-wpoos-pro' ) );
			}
			$flowhub_order_id = trim( (string) $row['flowhub_order_id'] );
			if ( '' === $flowhub_order_id ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_no_order_id', __( 'Order has no Flowhub order ID yet.', 'mcp-ai-wpoos-pro' ) );
			}
			if ( ! in_array( $source, WP_MCP_AI_FlowHub_Orders_Store::SOURCES, true ) ) {
				$source = 'poll';
			}

			$client = self::make_client();
			if ( is_wp_error( $client ) ) {
				return $client;
			}

			$response = $client->get_order_status( $flowhub_order_id );
			if ( is_wp_error( $response ) ) {
				$data = $response->get_error_data();
				WP_MCP_AI_FlowHub_Orders_Store::append_event(
					$id,
					'status_fetch_failed',
					array(
						'status' => $row['status'],
						'source' => $source,
						'data'   => array(
							'error_code'  => $response->get_error_code(),
							'http_status' => is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0,
						),
					)
				);
				return $response;
			}

			$status = '';
			foreach ( array( 'status', 'orderStatus' ) as $key ) {
				if ( isset( $response[ $key ] ) && is_string( $response[ $key ] ) && '' !== trim( $response[ $key ] ) ) {
					$status = trim( $response[ $key ] );
					break;
				}
			}
			if ( '' === $status ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_response', __( 'Flowhub status response did not include a status.', 'mcp-ai-wpoos-pro' ) );
			}

			$change = WP_MCP_AI_FlowHub_Orders_Store::update_status_from_flowhub( $id, $status, $source );
			if ( is_wp_error( $change ) ) {
				return $change;
			}

			$fresh = WP_MCP_AI_FlowHub_Orders_Store::get( $id );
			if ( $fresh && ! empty( $change['changed'] ) ) {
				do_action( 'wp_mcp_ai_flowhub_order_status_changed', $fresh, $change['old'], $change['new'], $source );
			}

			return array(
				'order_row_id'     => $id,
				'flowhub_order_id' => $flowhub_order_id,
				'flowhub_status'   => $status,
				'old_status'       => $change['old'],
				'status'           => $change['new'],
				'changed'          => ! empty( $change['changed'] ),
				'terminal_ignored' => ! empty( $change['terminal'] ),
			);
		}

		/**
		 * Poll open orders for status changes.
		 *
		 * @return array Summary.
		 */
		public static function poll_open_orders() {
			self::load_deps();
			$out = array(
				'checked' => 0,
				'changed' => 0,
				'errors'  => 0,
				'skipped' => false,
			);

			if ( ! WP_MCP_AI_FlowHub_Order_Settings::is_order_ahead_enabled() ) {
				$out['skipped'] = true;
				return $out;
			}

			$lock_name = 'mcp_ai_flowhub_poll_lock';
			$now       = time();
			$existing  = get_option( $lock_name, false );
			if ( false !== $existing ) {
				if ( is_numeric( $existing ) && ( $now - (int) $existing ) > 300 ) {
					delete_option( $lock_name );
				} else {
					$out['skipped'] = true;
					return $out;
				}
			}
			if ( ! add_option( $lock_name, $now, '', 'no' ) ) {
				$out['skipped'] = true;
				return $out;
			}

			try {
				$limit = max( 1, min( 100, (int) WP_MCP_AI_FlowHub_Order_Settings::value( 'order_poll_batch', 25 ) ) );
				$rows  = WP_MCP_AI_FlowHub_Orders_Store::list_rows(
					array(
						'status'      => WP_MCP_AI_FlowHub_Orders_Store::OPEN_STATUSES,
						'sync_status' => 'created',
						'limit'       => $limit,
						'orderby'     => 'updated_at',
						'order'       => 'ASC',
					)
				);
				foreach ( $rows as $row ) {
					if ( empty( $row['flowhub_order_id'] ) ) {
						continue;
					}
					++$out['checked'];
					$result = self::refresh_status( (int) $row['id'], 'poll' );
					if ( is_wp_error( $result ) ) {
						++$out['errors'];
						continue;
					}
					if ( ! empty( $result['changed'] ) ) {
						++$out['changed'];
					}
				}
			} finally {
				delete_option( $lock_name );
			}

			return $out;
		}

		/**
		 * Async pull triggered by a postback notification.
		 *
		 * @param string $flowhub_order_id Flowhub order ID.
		 * @return void
		 */
		public static function handle_postback_pull( $flowhub_order_id ) {
			self::load_deps();
			$flowhub_order_id = trim( (string) $flowhub_order_id );
			if ( '' === $flowhub_order_id ) {
				return;
			}
			$row = WP_MCP_AI_FlowHub_Orders_Store::get_by_flowhub_id( $flowhub_order_id );
			if ( ! $row ) {
				do_action( 'wp_mcp_ai_flowhub_postback_unknown_order', $flowhub_order_id );
				return;
			}
			self::refresh_status( (int) $row['id'], 'postback' );
		}

		/**
		 * Reconcile one needs_review row (scheduled after ambiguity).
		 *
		 * @param int $order_row_id Row ID.
		 * @return void
		 */
		public static function reconcile_single( $order_row_id ) {
			self::load_deps();
			$row = WP_MCP_AI_FlowHub_Orders_Store::get( absint( $order_row_id ) );
			if ( ! $row || 'needs_review' !== $row['sync_status'] || ! empty( $row['flowhub_order_id'] ) ) {
				return;
			}
			$settings = WP_MCP_AI_FlowHub_Order_Settings::get();
			$location = ! empty( $row['location_ref'] ) ? $row['location_ref'] : $settings['location_import_id'];
			if ( '' === trim( (string) $location ) ) {
				return;
			}
			$created = strtotime( $row['created_at'] . ' UTC' );
			$since   = gmdate( 'Y-m-d H:i:s', ( false !== $created ? $created : time() ) - 3600 );
			self::reconcile( $location, $since, false );
		}

		/**
		 * Reconcile local rows against Flowhub orders for a location.
		 *
		 * @param string $location_ref Location/import ID (defaults to settings).
		 * @param string $since        Optional lower bound (UTC datetime).
		 * @param bool   $dry_run      When true, perform no writes.
		 * @return array|WP_Error Summary.
		 */
		public static function reconcile( $location_ref = '', $since = '', $dry_run = true ) {
			self::load_deps();
			$dry_run = (bool) $dry_run;
			$summary = array(
				'fetched'           => 0,
				'matched'           => 0,
				'imported_external' => 0,
				'flagged_missing'   => 0,
				'status_changes'    => 0,
				'errors'            => 0,
				'pages'             => 0,
				'dry_run'           => $dry_run,
				'location_ref'      => '',
			);

			$settings = WP_MCP_AI_FlowHub_Order_Settings::get();
			$location = trim( (string) $location_ref );
			if ( '' === $location && ! empty( $settings['location_import_id'] ) ) {
				$location = (string) $settings['location_import_id'];
			}
			if ( '' === $location ) {
				$toolkit = get_option( 'wp_mcp_ai_flowhub_toolkit_settings', array() );
				if ( is_array( $toolkit ) && ! empty( $toolkit['location_id'] ) ) {
					$location = (string) $toolkit['location_id'];
				}
			}
			$location = sanitize_text_field( $location );
			if ( '' === $location ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_location', __( 'A Flowhub location/import ID is required for reconciliation.', 'mcp-ai-wpoos-pro' ) );
			}
			$summary['location_ref'] = $location;

			$client = self::make_client();
			if ( is_wp_error( $client ) ) {
				return $client;
			}

			$default_query = array(
				'page'      => 1,
				'page_size' => 200,
			);
			if ( '' !== trim( (string) $since ) ) {
				$since_ts = strtotime( (string) $since );
				if ( false !== $since_ts ) {
					// Orders v1 date filters accept Y-m-d; a full ISO datetime returns 404.
					$default_query['created_after'] = gmdate( 'Y-m-d', $since_ts );
				}
			}
			$query = apply_filters( 'wp_mcp_ai_flowhub_reconcile_query', $default_query, $location, $since );
			if ( ! is_array( $query ) ) {
				$query = $default_query;
			}

			$response = $client->get_orders_by_location( $location, $query );
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$summary['pages'] = 1;
			$orders           = self::extract_remote_orders( $response );

			$total = 0;
			if ( isset( $response['total'] ) && is_numeric( $response['total'] ) ) {
				$total = (int) $response['total'];
			} elseif ( isset( $response['meta']['total'] ) ) {
				$total = (int) $response['meta']['total'];
			}
			$page_size = isset( $query['page_size'] ) && is_numeric( $query['page_size'] ) ? (int) $query['page_size'] : 0;
			if ( $page_size <= 0 && isset( $response['meta'] ) && is_array( $response['meta'] ) ) {
				foreach ( array( 'page_size', 'per_page', 'limit', 'pageSize' ) as $key ) {
					if ( ! empty( $response['meta'][ $key ] ) ) {
						$page_size = (int) $response['meta'][ $key ];
						break;
					}
				}
			}
			$max_pages = max( 1, (int) apply_filters( 'wp_mcp_ai_flowhub_reconcile_max_pages', 100, $location, $since ) );
			if ( apply_filters( 'wp_mcp_ai_flowhub_reconcile_paginate', true, $response ) && $total > count( $orders ) && $page_size > 0 ) {
				$page    = isset( $query['page'] ) && is_numeric( $query['page'] ) ? max( 1, (int) $query['page'] ) : 1;
				$pages   = 1;
				$fetched = count( $orders );
				while ( $fetched < $total && $pages < $max_pages ) {
					++$page;
					$page_query = array_merge(
						$query,
						array(
							'page'      => $page,
							'page_size' => $page_size,
						)
					);
					$page_resp  = $client->get_orders_by_location( $location, $page_query );
					if ( is_wp_error( $page_resp ) ) {
						++$summary['errors'];
						break;
					}
					$page_orders = self::extract_remote_orders( $page_resp );
					$page_count  = count( $page_orders );
					if ( 0 === $page_count ) {
						break;
					}
					$orders   = array_merge( $orders, $page_orders );
					$fetched += $page_count;
					++$pages;
					++$summary['pages'];
					if ( $page_count < $page_size ) {
						break;
					}
				}
			}

			$summary['fetched'] = count( $orders );
			$match_by_ref       = (bool) apply_filters( 'wp_mcp_ai_flowhub_reconcile_match_by_ref', false );
			$seen_ids           = array();
			$now                = WP_MCP_AI_FlowHub_Orders_Store::now();

			foreach ( $orders as $remote ) {
				if ( ! is_array( $remote ) ) {
					continue;
				}
				$fid = '';
				foreach ( array( 'id', 'orderId', 'order_id' ) as $key ) {
					if ( isset( $remote[ $key ] ) && ( is_string( $remote[ $key ] ) || is_int( $remote[ $key ] ) ) && '' !== trim( (string) $remote[ $key ] ) ) {
						$fid = trim( (string) $remote[ $key ] );
						break;
					}
				}
				if ( '' === $fid || isset( $seen_ids[ $fid ] ) ) {
					continue;
				}
				$seen_ids[ $fid ] = true;

				$status = '';
				foreach ( array( 'status', 'orderStatus', 'state' ) as $key ) {
					if ( isset( $remote[ $key ] ) && is_string( $remote[ $key ] ) && '' !== trim( $remote[ $key ] ) ) {
						$status = trim( $remote[ $key ] );
						break;
					}
				}

				$ref = '';
				if ( $match_by_ref ) {
					foreach ( array( 'externalId', 'externalRef', 'external_id', 'external_ref', 'clientOrderId' ) as $key ) {
						if ( ! empty( $remote[ $key ] ) && is_string( $remote[ $key ] ) ) {
							$ref = trim( $remote[ $key ] );
							break;
						}
					}
					if ( '' === $ref && isset( $remote['customer']['externalId'] ) && is_string( $remote['customer']['externalId'] ) ) {
						$ref = trim( $remote['customer']['externalId'] );
					}
				}

				$local = WP_MCP_AI_FlowHub_Orders_Store::get_by_flowhub_id( $fid );
				if ( ! $local && '' !== $ref ) {
					$local = WP_MCP_AI_FlowHub_Orders_Store::get_by_ref( $ref );
				}

				if ( $local ) {
					++$summary['matched'];
					if ( $dry_run ) {
						continue;
					}

					$sync_old = (string) $local['sync_status'];
					$update   = array(
						'flowhub_order_id'   => '' !== (string) $local['flowhub_order_id'] ? (string) $local['flowhub_order_id'] : $fid,
						'reconcile_state'    => 'matched',
						'last_reconciled_at' => $now,
					);
					if ( in_array( $sync_old, array( 'needs_review', 'failed', 'queued' ), true ) ) {
						$update['sync_status']     = 'reconciled';
						$update['next_attempt_at'] = null;
						$update['last_error']      = null;
					}
					WP_MCP_AI_FlowHub_Orders_Store::update_row( (int) $local['id'], $update );

					if ( '' !== $status ) {
						$change = WP_MCP_AI_FlowHub_Orders_Store::update_status_from_flowhub( (int) $local['id'], $status, 'reconcile' );
						if ( ! is_wp_error( $change ) && ! empty( $change['changed'] ) ) {
							++$summary['status_changes'];
							$fresh = WP_MCP_AI_FlowHub_Orders_Store::get( (int) $local['id'] );
							if ( $fresh ) {
								do_action( 'wp_mcp_ai_flowhub_order_status_changed', $fresh, $change['old'], $change['new'], 'reconcile' );
							}
						}
					}

					WP_MCP_AI_FlowHub_Orders_Store::append_event(
						(int) $local['id'],
						'reconcile_match',
						array(
							'status' => '' !== $status ? substr( sanitize_text_field( $status ), 0, 24 ) : null,
							'source' => 'reconcile',
							'data'   => array(
								'flowhub_order_id_hash' => hash( 'sha256', $fid ),
								'matched_by'            => (string) $local['flowhub_order_id'] === $fid ? 'flowhub_order_id' : 'external_ref',
							),
						)
					);

					if ( isset( $update['sync_status'] ) && $update['sync_status'] !== $sync_old ) {
						$fresh2 = WP_MCP_AI_FlowHub_Orders_Store::get( (int) $local['id'] );
						if ( $fresh2 ) {
							do_action( 'wp_mcp_ai_flowhub_order_sync_changed', $fresh2, $sync_old, 'reconciled', array( 'source' => 'reconcile' ) );
						}
					}
					continue;
				}

				++$summary['imported_external'];
				if ( $dry_run ) {
					continue;
				}
				$ext_ref = '' !== $ref ? substr( $ref, 0, 64 ) : substr( 'flowhub-' . $fid, 0, 64 );
				$created = WP_MCP_AI_FlowHub_Orders_Store::create_or_get(
					$ext_ref,
					array(
						'payload_hash'     => WP_MCP_AI_FlowHub_Order_Payload::canonical_hash( array( 'flowhub_order_id' => $fid ) ),
						'order_type'       => 'pickup',
						'location_ref'     => $location,
						'status'           => '' !== $status ? $status : 'new',
						'flowhub_order_id' => $fid,
						'sync_status'      => 'created',
					)
				);
				if ( is_wp_error( $created ) ) {
					++$summary['errors'];
					continue;
				}
				WP_MCP_AI_FlowHub_Orders_Store::update_row(
					(int) $created['id'],
					array(
						'flowhub_order_id'   => $fid,
						'reconcile_state'    => 'external',
						'last_reconciled_at' => $now,
						'synced_at'          => $now,
					)
				);
				WP_MCP_AI_FlowHub_Orders_Store::append_event(
					(int) $created['id'],
					'reconcile_external',
					array(
						'status' => '' !== $status ? substr( sanitize_text_field( $status ), 0, 24 ) : null,
						'source' => 'reconcile',
						'data'   => array( 'flowhub_order_id_hash' => hash( 'sha256', $fid ) ),
					)
				);
			}

			$since_ts   = '' !== $since ? strtotime( (string) $since ) : false;
			$local_rows = array_merge(
				WP_MCP_AI_FlowHub_Orders_Store::list_rows(
					array(
						'status'      => WP_MCP_AI_FlowHub_Orders_Store::OPEN_STATUSES,
						'sync_status' => 'created',
						'limit'       => 200,
					)
				),
				WP_MCP_AI_FlowHub_Orders_Store::list_rows(
					array(
						'sync_status' => 'needs_review',
						'limit'       => 200,
					)
				)
			);
			$handled    = array();
			foreach ( $local_rows as $local ) {
				if ( isset( $handled[ (int) $local['id'] ] ) ) {
					continue;
				}
				$handled[ (int) $local['id'] ] = true;

				$created_ts = strtotime( $local['created_at'] . ' UTC' );
				if ( false === $created_ts || ( time() - $created_ts ) < self::AMBIGUITY_WINDOW ) {
					continue;
				}
				if ( false !== $since_ts && $created_ts < $since_ts ) {
					continue;
				}
				$fid = trim( (string) $local['flowhub_order_id'] );
				if ( '' !== $fid && isset( $seen_ids[ $fid ] ) ) {
					continue;
				}

				$state = '' !== $fid ? 'missing_in_pos' : 'not_found_in_pos';
				++$summary['flagged_missing'];
				if ( $dry_run ) {
					continue;
				}
				WP_MCP_AI_FlowHub_Orders_Store::update_row(
					(int) $local['id'],
					array(
						'reconcile_state'    => $state,
						'last_reconciled_at' => $now,
					)
				);
				WP_MCP_AI_FlowHub_Orders_Store::append_event(
					(int) $local['id'],
					'reconcile_missing',
					array(
						'status' => $local['status'],
						'source' => 'reconcile',
						'data'   => array(
							'reconcile_state'       => $state,
							'flowhub_order_id_hash' => '' !== $fid ? hash( 'sha256', $fid ) : '',
						),
					)
				);
			}

			if ( ! $dry_run ) {
				update_option( 'wp_mcp_ai_flowhub_last_reconcile_at', $now, false );
			}

			return $summary;
		}

		/**
		 * Extract an orders list from various Orders API v1 envelope shapes.
		 *
		 * @param mixed $response Decoded response.
		 * @return array
		 */
		protected static function extract_remote_orders( $response ) {
			if ( ! is_array( $response ) ) {
				return array();
			}
			$list = array();
			if ( isset( $response['orders'] ) && is_array( $response['orders'] ) ) {
				$list = $response['orders'];
			} elseif ( isset( $response['data'] ) && is_array( $response['data'] ) ) {
				if ( isset( $response['data']['orders'] ) && is_array( $response['data']['orders'] ) ) {
					$list = $response['data']['orders'];
				} elseif ( isset( $response['data']['items'] ) && is_array( $response['data']['items'] ) ) {
					$list = $response['data']['items'];
				} else {
					$list = $response['data'];
				}
			} elseif ( isset( $response['items'] ) && is_array( $response['items'] ) ) {
				$list = $response['items'];
			} elseif ( array_is_list( $response ) ) {
				$list = $response;
			}
			return array_values( array_filter( $list, 'is_array' ) );
		}

		/**
		 * Operator-confirmed retry of a failed/needs_review order.
		 *
		 * @param int    $id           Row ID.
		 * @param string $actor_source Source label (cli|tool|operator).
		 * @return true|WP_Error
		 */
		public static function retry_now( $id, $actor_source = 'cli' ) {
			self::load_deps();
			$id  = absint( $id );
			$row = WP_MCP_AI_FlowHub_Orders_Store::get( $id );
			if ( ! $row ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_order_not_found', __( 'Order row not found.', 'mcp-ai-wpoos-pro' ) );
			}
			$sync = (string) $row['sync_status'];
			if ( ! in_array( $sync, array( 'needs_review', 'failed' ), true ) ) {
				return new WP_Error(
					'wp_mcp_ai_flowhub_retry_not_allowed',
					__( 'Only failed or needs_review orders can be retried.', 'mcp-ai-wpoos-pro' )
				);
			}

			$source = in_array( $actor_source, WP_MCP_AI_FlowHub_Orders_Store::SOURCES, true ) ? $actor_source : 'operator';

			$updated = WP_MCP_AI_FlowHub_Orders_Store::update_row(
				$id,
				array(
					'sync_status'     => 'queued',
					'next_attempt_at' => null,
					'reconcile_state' => null,
				)
			);
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}

			WP_MCP_AI_FlowHub_Orders_Store::append_event(
				$id,
				'operator_resubmit_confirmed',
				array(
					'status'   => $row['status'],
					'source'   => $source,
					'actor_id' => get_current_user_id(),
					'data'     => array( 'previous_sync_status' => $sync ),
				)
			);

			self::schedule_process( $id, 1 );
			return true;
		}
	}
}
