<?php
/**
 * Flowhub Order Ahead transport (collision-proof client).
 *
 * The legacy FlowHub client class exists in both the base and Pro plugins
 * under names that collide case-insensitively; this transport provides the
 * Order Ahead / Orders API v1 contract without depending on which client
 * class won. It is a drop-in for WP_MCP_AI_FlowHub_Client's Order Ahead
 * methods.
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

if ( ! class_exists( 'WP_MCP_AI_FlowHub_Order_Transport' ) ) {

	/**
	 * Order Ahead HTTP transport.
	 */
	class WP_MCP_AI_FlowHub_Order_Transport {

		/**
		 * Max response size in bytes.
		 *
		 * @var int
		 */
		const MAX_RESPONSE_SIZE = 5242880;

		/**
		 * Legacy client ID.
		 *
		 * @var string
		 */
		protected $client_id = '';

		/**
		 * Legacy API key.
		 *
		 * @var string
		 */
		protected $api_key = '';

		/**
		 * Location ID.
		 *
		 * @var string
		 */
		protected $location_id = '';

		/**
		 * Base URL.
		 *
		 * @var string
		 */
		protected $base_url = 'https://api.flowhub.co/v0/';

		/**
		 * Timeout.
		 *
		 * @var int
		 */
		protected $timeout = 20;

		/**
		 * Proxy URL.
		 *
		 * @var string
		 */
		protected $proxy_url = '';

		/**
		 * Proxy auth.
		 *
		 * @var string
		 */
		protected $proxy_auth = '';

		/**
		 * Last HTTP response code.
		 *
		 * @var int|null
		 */
		protected $last_response_code = null;

		/**
		 * Last error message.
		 *
		 * @var string
		 */
		protected $last_error = '';

		/**
		 * Last request timestamp.
		 *
		 * @var float
		 */
		protected $last_request_time = 0.0;

		/**
		 * Constructor.
		 *
		 * @param string $client_id   Legacy client ID.
		 * @param string $api_key     Legacy API key.
		 * @param string $base_url    API base URL.
		 * @param int    $timeout     Timeout.
		 * @param string $location_id Location ID.
		 * @param string $proxy_url   Proxy URL.
		 * @param string $proxy_auth  Proxy auth.
		 */
		public function __construct( $client_id = '', $api_key = '', $base_url = '', $timeout = null, $location_id = '', $proxy_url = '', $proxy_auth = '' ) {
			$this->client_id   = (string) $client_id;
			$this->api_key     = (string) $api_key;
			$this->location_id = (string) $location_id;
			$this->base_url    = ! empty( $base_url ) ? trailingslashit( (string) $base_url ) : 'https://api.flowhub.co/v0/';
			$this->timeout     = null !== $timeout ? absint( $timeout ) : 20;
			$this->proxy_url   = (string) $proxy_url;
			$this->proxy_auth  = (string) $proxy_auth;
		}

		/**
		 * Build a transport from toolkit settings (legacy creds optional).
		 *
		 * @return WP_MCP_AI_FlowHub_Order_Transport
		 */
		public static function from_settings() {
			$settings = get_option( 'wp_mcp_ai_flowhub_toolkit_settings', array() );
			if ( ! is_array( $settings ) ) {
				$settings = array();
			}
			$client_id   = isset( $settings['client_id'] ) ? wp_unslash( $settings['client_id'] ) : '';
			$api_key     = isset( $settings['api_key'] ) ? wp_unslash( $settings['api_key'] ) : '';
			$base_url    = isset( $settings['api_base_url'] ) ? wp_unslash( $settings['api_base_url'] ) : '';
			$location_id = isset( $settings['location_id'] ) ? wp_unslash( $settings['location_id'] ) : '';

			$proxy_url  = '';
			$proxy_auth = '';
			if ( ! empty( $settings['proxy_enabled'] ) && ! empty( $settings['proxy_url'] ) ) {
				$proxy_url  = wp_unslash( $settings['proxy_url'] );
				$proxy_auth = ! empty( $settings['proxy_username'] )
					? wp_unslash( $settings['proxy_username'] ) . ':' . wp_unslash( $settings['proxy_password'] )
					: '';
			}

			return new self( $client_id, $api_key, $base_url, null, $location_id, $proxy_url, $proxy_auth );
		}

		/**
		 * API root URL.
		 *
		 * @return string
		 */
		public function api_root_url() {
			$base = trailingslashit( (string) $this->base_url );
			$root = preg_replace( '#/(?:v0|v1)/$#', '/', $base );
			if ( ! is_string( $root ) || '' === $root ) {
				$root = $base;
			}
			if ( $root === $base ) {
				$parts = wp_parse_url( $base );
				if ( ! empty( $parts['scheme'] ) && ! empty( $parts['host'] ) ) {
					$root = $parts['scheme'] . '://' . $parts['host'];
					if ( ! empty( $parts['port'] ) ) {
						$root .= ':' . $parts['port'];
					}
					$root = trailingslashit( $root );
				}
			}
			return $root;
		}

		/**
		 * Orders API v1 base URL.
		 *
		 * @return string
		 */
		public function business_base_url() {
			return trailingslashit( $this->api_root_url() . 'v1' );
		}

		/**
		 * Last HTTP response code.
		 *
		 * @return int|null
		 */
		public function get_last_response_code() {
			return $this->last_response_code;
		}

		/**
		 * Last error message.
		 *
		 * @return string
		 */
		public function get_last_error() {
			return $this->last_error;
		}

		/**
		 * OAuth config including proxy.
		 *
		 * @return array
		 */
		protected function oauth_config() {
			$settings = WP_MCP_AI_FlowHub_Order_Settings::get();
			return array(
				'token_url'     => $settings['oauth_token_url'],
				'client_id'     => $settings['oauth_client_id'],
				'client_secret' => $settings['oauth_client_secret'],
				'audience'      => $settings['oauth_audience'],
				'auth_style'    => $settings['oauth_token_auth'],
				'proxy_url'     => $this->proxy_url,
				'proxy_auth'    => $this->proxy_auth,
			);
		}

		/**
		 * Throttle between requests.
		 *
		 * @return void
		 */
		protected function throttle() {
			$now     = microtime( true );
			$elapsed = $now - $this->last_request_time;
			if ( $elapsed < 0.2 ) {
				usleep( (int) ( ( 0.2 - $elapsed ) * 1000000 ) );
			}
			$this->last_request_time = microtime( true );
		}

		/**
		 * Perform one HTTP request with per-request proxy hook.
		 *
		 * @param string     $method  Method.
		 * @param string     $url     URL.
		 * @param array      $headers Headers.
		 * @param array|null $body    Body.
		 * @param int        $timeout Timeout.
		 * @return array|WP_Error
		 */
		protected function send( $method, $url, array $headers, $body = null, $timeout = 20 ) {
			$this->throttle();

			$args = array(
				'method'              => $method,
				'timeout'             => $timeout,
				'redirection'         => 0,
				'httpversion'         => '1.1',
				'sslverify'           => true,
				'reject_unsafe_urls'  => true,
				'headers'             => $headers,
				'limit_response_size' => self::MAX_RESPONSE_SIZE,
			);
			if ( null !== $body && ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
				$args['body'] = wp_json_encode( $body );
			}

			$curl_proxy = null;
			if ( ! empty( $this->proxy_url ) ) {
				$proxy_url  = $this->proxy_url;
				$proxy_auth = $this->proxy_auth;
				$curl_proxy = static function ( $handle ) use ( $proxy_url, $proxy_auth ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Proxy requires cURL-level configuration.
					curl_setopt( $handle, CURLOPT_PROXY, $proxy_url );
					// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
					curl_setopt( $handle, CURLOPT_PROXYTYPE, CURLPROXY_HTTP );
					if ( ! empty( $proxy_auth ) ) {
						// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
						curl_setopt( $handle, CURLOPT_PROXYUSERPWD, $proxy_auth );
					}
				};
				add_action( 'http_api_curl', $curl_proxy, 10, 1 );
			}

			try {
				return wp_remote_request( $url, $args );
			} finally {
				if ( null !== $curl_proxy ) {
					remove_action( 'http_api_curl', $curl_proxy, 10 );
				}
			}
		}

		/**
		 * JSON request helper.
		 *
		 * @param string     $method  HTTP method.
		 * @param string     $path    Path relative to API root.
		 * @param array|null $body    JSON body.
		 * @param string     $auth    oauth|key|auto.
		 * @param array      $options query, timeout, bearer.
		 * @return array|WP_Error
		 */
		public function request_json( $method, $path, $body = null, $auth = 'oauth', array $options = array() ) {
			$method = strtoupper( (string) $method );
			$auth   = strtolower( (string) $auth );
			$path   = ltrim( (string) $path, '/' );

			if ( ! in_array( $method, array( 'GET', 'POST', 'PATCH', 'PUT', 'DELETE' ), true ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_method', __( 'Unsupported FlowHub HTTP method.', 'mcp-ai-wpoos-pro' ) );
			}
			if ( '' === $path || preg_match( '#^https?://#i', $path ) || false !== strpos( $path, '..' ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_endpoint', __( 'Invalid FlowHub endpoint path.', 'mcp-ai-wpoos-pro' ) );
			}

			$url   = $this->api_root_url() . $path;
			$query = isset( $options['query'] ) && is_array( $options['query'] ) ? $options['query'] : array();
			if ( ! empty( $query ) ) {
				$url = add_query_arg( $query, $url );
			}

			$timeout = isset( $options['timeout'] ) ? absint( $options['timeout'] ) : $this->timeout;
			$timeout = $timeout > 0 ? min( $timeout, 60 ) : 20;

			$mode = $auth;
			if ( 'auto' === $mode ) {
				$mode = WP_MCP_AI_FlowHub_Order_Settings::is_oauth_configured() ? 'oauth' : 'key';
			}
			if ( ! in_array( $mode, array( 'oauth', 'key' ), true ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_auth', __( 'Invalid FlowHub authentication mode.', 'mcp-ai-wpoos-pro' ) );
			}
			if ( 'oauth' === $mode && ! WP_MCP_AI_FlowHub_Order_Settings::is_oauth_configured() && empty( $options['bearer'] ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_auth_not_configured', __( 'FlowHub OAuth client credentials are not configured.', 'mcp-ai-wpoos-pro' ), array( 'status' => 0 ) );
			}
			if ( 'key' === $mode && ( '' === $this->client_id || '' === $this->api_key ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_missing_credentials', __( 'FlowHub legacy client ID and API key are not configured.', 'mcp-ai-wpoos-pro' ), array( 'status' => 0 ) );
			}

			$refreshed = ! empty( $options['bearer'] );

			while ( true ) {
				$headers = array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				);
				if ( 'oauth' === $mode ) {
					$token = ! empty( $options['bearer'] ) ? (string) $options['bearer'] : WP_MCP_AI_FlowHub_OAuth::get_token( false, $this->oauth_config() );
					if ( is_wp_error( $token ) ) {
						$this->last_error         = $token->get_error_message();
						$this->last_response_code = null;
						$data                     = $token->get_error_data();
						return new WP_Error(
							$token->get_error_code(),
							$token->get_error_message(),
							array( 'status' => is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0 )
						);
					}
					$headers['Authorization'] = 'Bearer ' . $token;
				} else {
					$headers['clientId'] = $this->client_id;
					$headers['key']      = $this->api_key;
				}

				$response = $this->send( $method, $url, $headers, $body, $timeout );

				if ( is_wp_error( $response ) ) {
					$this->last_error         = $this->scrub_message( $response->get_error_message(), 200 );
					$this->last_response_code = null;
					return new WP_Error(
						'wp_mcp_ai_flowhub_unavailable',
						sprintf(
							/* translators: %s: transport error message */
							__( 'FlowHub request failed: %s', 'mcp-ai-wpoos-pro' ),
							$this->last_error
						),
						array(
							'status'    => 0,
							'ambiguous' => true,
						)
					);
				}

				$code                     = (int) wp_remote_retrieve_response_code( $response );
				$raw                      = (string) wp_remote_retrieve_body( $response );
				$this->last_response_code = $code;

				if ( strlen( $raw ) > self::MAX_RESPONSE_SIZE ) {
					$this->last_error = __( 'Response body exceeds maximum allowed size.', 'mcp-ai-wpoos-pro' );
					return new WP_Error( 'wp_mcp_ai_flowhub_response_too_large', $this->last_error, array( 'status' => $code ) );
				}

				if ( 401 === $code && 'oauth' === $mode && ! $refreshed ) {
					$refreshed = true;
					WP_MCP_AI_FlowHub_OAuth::invalidate( $this->oauth_config() );
					continue;
				}

				if ( $code >= 200 && $code < 300 ) {
					$this->last_error = '';
					if ( '' === trim( $raw ) ) {
						return array();
					}
					$data = json_decode( $raw, true );
					if ( null === $data && JSON_ERROR_NONE !== json_last_error() ) {
						$this->last_error = __( 'FlowHub returned a malformed response.', 'mcp-ai-wpoos-pro' );
						return new WP_Error(
							'wp_mcp_ai_flowhub_invalid_response',
							$this->last_error,
							array(
								'status'    => $code,
								'ambiguous' => true,
							)
						);
					}
					return is_array( $data ) ? $data : array( 'value' => $data );
				}

				$message          = $this->extract_error_message( $raw, $code );
				$this->last_error = $message;

				if ( 429 === $code ) {
					return new WP_Error(
						'wp_mcp_ai_flowhub_rate_limited',
						$message,
						array(
							'status'      => 429,
							'retry_after' => $this->parse_retry_after( $response ),
						)
					);
				}
				if ( 401 === $code || 403 === $code ) {
					return new WP_Error( 'wp_mcp_ai_flowhub_auth_failed', $message, array( 'status' => $code ) );
				}
				if ( 408 === $code || $code >= 500 ) {
					return new WP_Error(
						'wp_mcp_ai_flowhub_unavailable',
						$message,
						array(
							'status'    => $code,
							'ambiguous' => true,
						)
					);
				}
				return new WP_Error( 'wp_mcp_ai_flowhub_validation', $message, array( 'status' => $code ) );
			}
		}

		/**
		 * Create an Order Ahead order.
		 *
		 * @param array $payload Payload.
		 * @return array|WP_Error
		 */
		public function create_order_ahead( array $payload ) {
			return $this->request_json( 'POST', 'order-ahead/v0/create', $payload, 'oauth' );
		}

		/**
		 * Get order status.
		 *
		 * @param string $order_id Order ID.
		 * @return array|WP_Error
		 */
		public function get_order_status( $order_id ) {
			$order_id = trim( (string) $order_id );
			if ( '' === $order_id ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_order_id', __( 'Flowhub order ID is required.', 'mcp-ai-wpoos-pro' ) );
			}
			return $this->request_json( 'GET', 'order-ahead/v0/orderStatus/' . rawurlencode( $order_id ), null, 'oauth' );
		}

		/**
		 * Patch an order.
		 *
		 * @param string $order_id Order ID.
		 * @param array  $payload  Changes.
		 * @return array|WP_Error
		 */
		public function patch_order( $order_id, array $payload ) {
			$order_id = trim( (string) $order_id );
			if ( '' === $order_id ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_order_id', __( 'Flowhub order ID is required.', 'mcp-ai-wpoos-pro' ) );
			}
			return $this->request_json( 'PATCH', 'orders/' . rawurlencode( $order_id ), $payload, 'oauth' );
		}

		/**
		 * Trigger a postback.
		 *
		 * @param string $order_id Order ID.
		 * @return array|WP_Error
		 */
		public function trigger_order_postback( $order_id ) {
			$order_id = trim( (string) $order_id );
			if ( '' === $order_id ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_order_id', __( 'Flowhub order ID is required.', 'mcp-ai-wpoos-pro' ) );
			}
			return $this->request_json( 'POST', 'orderPostback/' . rawurlencode( $order_id ), null, 'oauth' );
		}

		/**
		 * Orders for a location.
		 *
		 * @param string $location_ref Location import ID.
		 * @param array  $query        Query args.
		 * @return array|WP_Error
		 */
		public function get_orders_by_location( $location_ref, array $query = array() ) {
			$location_ref = trim( (string) $location_ref );
			if ( '' === $location_ref ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_location', __( 'Flowhub location reference is required.', 'mcp-ai-wpoos-pro' ) );
			}
			return $this->request_json( 'GET', 'v1/orders/findByLocationId/' . rawurlencode( $location_ref ), null, 'auto', array( 'query' => $query ) );
		}

		/**
		 * Orders for a customer.
		 *
		 * @param string $customer_id Customer ID.
		 * @param array  $query       Query args.
		 * @return array|WP_Error
		 */
		public function get_orders_by_customer( $customer_id, array $query = array() ) {
			$customer_id = trim( (string) $customer_id );
			if ( '' === $customer_id ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_customer', __( 'Flowhub customer ID is required.', 'mcp-ai-wpoos-pro' ) );
			}
			return $this->request_json( 'GET', 'v1/orders/findByCustomerId/' . rawurlencode( $customer_id ), null, 'auto', array( 'query' => $query ) );
		}

		/**
		 * Find a customer by phone.
		 *
		 * @param string $phone E.164 phone.
		 * @return array|WP_Error
		 */
		public function find_customer_by_phone( $phone ) {
			$phone = trim( (string) $phone );
			if ( '' === $phone ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_phone', __( 'Phone number is required.', 'mcp-ai-wpoos-pro' ) );
			}
			$param = (string) apply_filters( 'wp_mcp_ai_flowhub_customer_phone_query_arg', 'phone_number' );
			return $this->request_json( 'GET', 'v1/customers/findByPhoneNumber', null, 'auto', array( 'query' => array( $param => $phone ) ) );
		}

		/**
		 * Find customers by email.
		 *
		 * @param string $email Email.
		 * @return array|WP_Error
		 */
		public function find_customers_by_email( $email ) {
			$email = trim( (string) $email );
			if ( '' === $email ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_email', __( 'Email address is required.', 'mcp-ai-wpoos-pro' ) );
			}
			// Orders v1 /v1/customers ignores an email query arg and returns the unfiltered list;
			// scan bounded pages and filter locally so unmatched customers are never returned.
			$needle    = strtolower( $email );
			$page_size = max( 1, min( 500, (int) apply_filters( 'wp_mcp_ai_flowhub_customer_email_page_size', 200 ) ) );
			$max_pages = max( 1, (int) apply_filters( 'wp_mcp_ai_flowhub_customer_email_max_pages', 10 ) );
			$last      = array();
			for ( $page = 1; $page <= $max_pages; $page++ ) {
				$response = $this->request_json(
					'GET',
					'v1/customers',
					null,
					'auto',
					array(
						'query' => array(
							'page'      => $page,
							'page_size' => $page_size,
						),
					)
				);
				if ( is_wp_error( $response ) ) {
					return $response;
				}
				$last = $response;
				$list = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : array();
				if ( empty( $list ) ) {
					break;
				}
				$matches = array();
				foreach ( $list as $customer ) {
					if ( is_array( $customer ) && isset( $customer['email'] ) && strtolower( trim( (string) $customer['email'] ) ) === $needle ) {
						$matches[] = $customer;
					}
				}
				if ( ! empty( $matches ) ) {
					if ( is_array( $response ) ) {
						$response['data'] = $matches;
					}
					return $response;
				}
			}
			if ( is_array( $last ) ) {
				$last['data'] = array();
			}
			return $last;
		}

		/**
		 * Get a customer by ID.
		 *
		 * @param string $customer_id Customer ID.
		 * @return array|WP_Error
		 */
		public function get_customer( $customer_id ) {
			$customer_id = trim( (string) $customer_id );
			if ( '' === $customer_id ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_customer', __( 'Flowhub customer ID is required.', 'mcp-ai-wpoos-pro' ) );
			}
			return $this->request_json( 'GET', 'v1/customers/' . rawurlencode( $customer_id ), null, 'auto' );
		}

		/**
		 * Create a customer.
		 *
		 * @param array  $data     Fields.
		 * @param string $store_id Store ID.
		 * @return array|WP_Error
		 */
		public function create_customer( array $data, $store_id = '' ) {
			$options = array();
			if ( '' !== (string) $store_id ) {
				$options['query'] = array( 'store_id' => (string) $store_id );
			}
			return $this->request_json( 'POST', 'v1/customer', $data, 'auto', $options );
		}

		/**
		 * Update a customer.
		 *
		 * @param string $customer_id Customer ID.
		 * @param array  $data        Fields.
		 * @param string $store_id    Store ID.
		 * @return array|WP_Error
		 */
		public function update_customer( $customer_id, array $data, $store_id = '' ) {
			$customer_id = trim( (string) $customer_id );
			if ( '' === $customer_id ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_customer', __( 'Flowhub customer ID is required.', 'mcp-ai-wpoos-pro' ) );
			}
			$options = array();
			if ( '' !== (string) $store_id ) {
				$options['query'] = array( 'store_id' => (string) $store_id );
			}
			return $this->request_json( 'PUT', 'v1/customer/' . rawurlencode( $customer_id ), $data, 'auto', $options );
		}

		/**
		 * Structured connection check (legacy inventory + Orders v1 + OAuth).
		 *
		 * @return array
		 */
		public function check_connection() {
			$result = array(
				'ok'        => false,
				'legacy'    => array(
					'checked' => false,
					'ok'      => false,
					'status'  => 0,
					'message' => '',
				),
				'orders_v1' => array(
					'checked' => false,
					'ok'      => false,
					'status'  => 0,
					'message' => '',
				),
				'oauth'     => array(
					'configured' => WP_MCP_AI_FlowHub_Order_Settings::is_oauth_configured(),
					'checked'    => false,
					'ok'         => false,
					'status'     => 0,
					'message'    => '',
				),
				'proxy'     => array(
					'configured' => ! empty( $this->proxy_url ),
					'used'       => ! empty( $this->proxy_url ),
				),
				'message'   => '',
			);

			if ( empty( $this->location_id ) ) {
				$result['legacy']['message'] = __( 'No FlowHub location ID configured; legacy check skipped.', 'mcp-ai-wpoos-pro' );
			} elseif ( '' === $this->client_id || '' === $this->api_key ) {
				$result['legacy']['message'] = __( 'Legacy client ID / API key not configured; legacy check skipped.', 'mcp-ai-wpoos-pro' );
			} else {
				$result['legacy']['checked'] = true;
				$legacy                      = $this->request_json( 'GET', 'v0/locations/' . rawurlencode( $this->location_id ) . '/inventoryNonZero', null, 'key', array( 'query' => array( 'limit' => 1 ) ) );
				if ( is_wp_error( $legacy ) ) {
					$result['legacy']['status']  = (int) ( $legacy->get_error_data()['status'] ?? 0 );
					$result['legacy']['message'] = $legacy->get_error_message();
				} else {
					$result['legacy']['ok']      = true;
					$result['legacy']['status']  = 200;
					$result['legacy']['message'] = __( 'OK', 'mcp-ai-wpoos-pro' );
				}
			}

			$oauth_configured = $result['oauth']['configured'];
			$has_key          = '' !== $this->client_id && '' !== $this->api_key;

			if ( $oauth_configured ) {
				$result['oauth']['checked'] = true;
				$token                      = WP_MCP_AI_FlowHub_OAuth::get_token( true, $this->oauth_config() );
				if ( is_wp_error( $token ) ) {
					$result['oauth']['status']      = (int) ( $token->get_error_data()['status'] ?? 0 );
					$result['oauth']['message']     = $token->get_error_message();
					$result['orders_v1']['message'] = __( 'OAuth token unavailable; Orders API v1 check skipped.', 'mcp-ai-wpoos-pro' );
				} else {
					$result['oauth']['ok']          = true;
					$result['oauth']['status']      = 200;
					$result['oauth']['message']     = __( 'OK', 'mcp-ai-wpoos-pro' );
					$result['orders_v1']['checked'] = true;
					$v1                             = $this->request_json(
						'GET',
						'v1/customers',
						null,
						'oauth',
						array(
							'query'  => array( 'limit' => 1 ),
							'bearer' => $token,
						)
					);
					if ( is_wp_error( $v1 ) ) {
						$result['orders_v1']['status']  = (int) ( $v1->get_error_data()['status'] ?? 0 );
						$result['orders_v1']['message'] = $v1->get_error_message();
					} else {
						$result['orders_v1']['ok']      = true;
						$result['orders_v1']['status']  = 200;
						$result['orders_v1']['message'] = __( 'OK', 'mcp-ai-wpoos-pro' );
					}
				}
			} else {
				$result['oauth']['message'] = __( 'OAuth client credentials are not configured.', 'mcp-ai-wpoos-pro' );
				if ( $has_key ) {
					$result['orders_v1']['checked'] = true;
					$v1                             = $this->request_json( 'GET', 'v1/customers', null, 'key', array( 'query' => array( 'limit' => 1 ) ) );
					if ( is_wp_error( $v1 ) ) {
						$result['orders_v1']['status']  = (int) ( $v1->get_error_data()['status'] ?? 0 );
						$result['orders_v1']['message'] = $v1->get_error_message();
					} else {
						$result['orders_v1']['ok']      = true;
						$result['orders_v1']['status']  = 200;
						$result['orders_v1']['message'] = __( 'OK', 'mcp-ai-wpoos-pro' );
					}
				} else {
					$result['orders_v1']['message'] = __( 'No FlowHub credentials configured for Orders API v1.', 'mcp-ai-wpoos-pro' );
				}
			}

			$result['ok'] = $result['legacy']['ok'] || $result['orders_v1']['ok'];

			$parts   = array();
			$parts[] = $result['legacy']['ok'] ? 'legacy: ok' : 'legacy: fail';
			$parts[] = $result['orders_v1']['ok'] ? 'orders_v1: ok' : 'orders_v1: fail';
			$parts[] = $result['oauth']['ok'] ? 'oauth: ok' : 'oauth: ' . ( $oauth_configured ? 'fail' : 'not configured' );
			$parts[] = $result['proxy']['configured'] ? 'proxy: on' : 'proxy: off';

			$result['message'] = implode( '; ', $parts );
			return $result;
		}

		/**
		 * Extract a sanitised error message.
		 *
		 * @param string $raw  Raw body.
		 * @param int    $code Status.
		 * @return string
		 */
		protected function extract_error_message( $raw, $code ) {
			$detail  = '';
			$decoded = json_decode( (string) $raw, true );
			if ( is_array( $decoded ) ) {
				foreach ( array( 'message', 'error_description', 'error', 'title' ) as $key ) {
					if ( ! empty( $decoded[ $key ] ) && is_string( $decoded[ $key ] ) ) {
						$detail = $this->scrub_message( $decoded[ $key ], 200 );
						break;
					}
				}
			}
			$message = sprintf(
				/* translators: %d: HTTP status code */
				__( 'FlowHub API returned an error (HTTP %d).', 'mcp-ai-wpoos-pro' ),
				(int) $code
			);
			if ( '' !== $detail ) {
				$message .= ' ' . $detail;
			}
			return $message;
		}

		/**
		 * Parse Retry-After.
		 *
		 * @param array $response Response.
		 * @return int
		 */
		protected function parse_retry_after( $response ) {
			$header = wp_remote_retrieve_header( $response, 'retry-after' );
			if ( is_array( $header ) ) {
				$header = reset( $header );
			}
			$header = trim( (string) $header );
			if ( '' === $header ) {
				return 60;
			}
			if ( ctype_digit( $header ) ) {
				return max( 1, min( (int) $header, 900 ) );
			}
			$ts = strtotime( $header );
			if ( false !== $ts ) {
				return max( 1, min( $ts - time(), 900 ) );
			}
			return 60;
		}

		/**
		 * Redact configured credentials plus token-like runs from a message.
		 *
		 * @param string $message Message.
		 * @param int    $max     Max length.
		 * @return string
		 */
		protected function scrub_message( $message, $max = 200 ) {
			$message = (string) $message;
			$secrets = array( $this->api_key );
			if ( '' !== $this->proxy_auth ) {
				$parts = explode( ':', $this->proxy_auth, 2 );
				if ( isset( $parts[1] ) && '' !== $parts[1] ) {
					$secrets[] = $parts[1];
				}
			}
			if ( class_exists( 'WP_MCP_AI_FlowHub_Order_Settings' ) ) {
				$settings = WP_MCP_AI_FlowHub_Order_Settings::get();
				foreach ( array( 'oauth_client_secret', 'oauth_client_id' ) as $key ) {
					if ( ! empty( $settings[ $key ] ) && is_string( $settings[ $key ] ) ) {
						$secrets[] = $settings[ $key ];
					}
				}
			}
			foreach ( $secrets as $secret ) {
				$secret = (string) $secret;
				if ( strlen( $secret ) >= 4 ) {
					$message = str_replace( $secret, '[redacted]', $message );
				}
			}
			return self::sanitize_message( $message, $max );
		}

		/**
		 * Strip tags, redact long token-like strings, truncate.
		 *
		 * @param string $message Message.
		 * @param int    $max     Max length.
		 * @return string
		 */
		protected static function sanitize_message( $message, $max = 200 ) {
			$message = wp_strip_all_tags( (string) $message );
			$message = preg_replace( '/[A-Za-z0-9_\-\.]{40,}/', '[redacted]', $message );
			return substr( trim( (string) $message ), 0, $max );
		}
	}
}
