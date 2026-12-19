<?php
/**
 * FlowHub API Client.
 *
 * Provides a wrapper around the FlowHub REST API (https://api.flowhub.co/v0/).
 * Authentication uses clientId and key headers populated from
 * the FlowHub toolkit settings (encrypted at rest).
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_FlowHub_Client' ) ) {

	/**
	 * FlowHub REST API client.
	 *
	 * Handles API communication with FlowHub POS/inventory systems.
	 * WordPress integration and capability checks are handled by tool classes.
	 *
	 * @since 1.2.0
	 */
	class WP_MCP_AI_FlowHub_Client {

		/**
		 * FlowHub API base URL.
		 *
		 * @var string
		 */
		const DEFAULT_API_BASE_URL = 'https://api.flowhub.co/v0/';

		/**
		 * Maximum response body size in bytes (5 MB).
		 *
		 * @var int
		 */
		const MAX_RESPONSE_SIZE = 5242880;

		/**
		 * Default request timeout in seconds.
		 *
		 * @var int
		 */
		const DEFAULT_TIMEOUT = 30;

		/**
		 * Maximum number of retry attempts for transient errors.
		 *
		 * @var int
		 */
		const MAX_RETRIES = 3;

		/**
		 * Minimum delay between API requests in microseconds (200ms = 5 req/s).
		 *
		 * @var int
		 */
		const RATE_LIMIT_DELAY_US = 200000;

		/**
		 * FlowHub API client ID.
		 *
		 * @var string
		 */
		protected $client_id = '';

		/**
		 * FlowHub API key.
		 *
		 * @var string
		 */
		protected $api_key = '';

		/**
		 * FlowHub location ID for location-scoped endpoints.
		 *
		 * @var string
		 */
		protected $location_id = '';

		/**
		 * FlowHub API base URL.
		 *
		 * @var string
		 */
		protected $base_url = '';

		/**
		 * Request timeout in seconds.
		 *
		 * @var int
		 */
		protected $timeout = 30;

		/**
		 * HTTP/SOCKS proxy URL (host:port).
		 *
		 * Empty means no proxy.
		 *
		 * @var string
		 */
		protected $proxy_url = '';

		/**
		 * Proxy username:password string.
		 *
		 * Empty means no auth.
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
		 * Last request timestamp for rate limiting.
		 *
		 * @var float
		 */
		protected $last_request_time = 0.0;

		/**
		 * Constructor.
		 *
		 * @since 1.2.0
		 *
		 * @param string $client_id   FlowHub API client ID.
		 * @param string $api_key     FlowHub API key.
		 * @param string $base_url    Optional. API base URL override.
		 * @param int    $timeout     Optional. Request timeout in seconds.
		 * @param string $location_id Optional. FlowHub location ID for location-scoped endpoints.
		 * @param string $proxy_url   Optional. HTTP/SOCKS proxy URL (host:port).
		 * @param string $proxy_auth  Optional. Proxy credentials (user:pass).
		 */
		public function __construct( $client_id = '', $api_key = '', $base_url = '', $timeout = null, $location_id = '', $proxy_url = '', $proxy_auth = '' ) {
			$this->client_id   = $client_id;
			$this->api_key     = $api_key;
			$this->location_id = $location_id;
			$this->base_url    = ! empty( $base_url ) ? trailingslashit( $base_url ) : self::DEFAULT_API_BASE_URL;
			$this->timeout     = null !== $timeout ? absint( $timeout ) : self::DEFAULT_TIMEOUT;
			$this->proxy_url   = $proxy_url;
			$this->proxy_auth  = $proxy_auth;
		}

		/**
		 * Create a client instance from toolkit settings.
		 *
		 * @since 1.2.0
		 *
		 * @return WP_MCP_AI_FlowHub_Client|WP_Error Client instance or WP_Error if credentials missing.
		 */
		public static function from_settings() {
			$settings = get_option( 'wp_mcp_ai_flowhub_toolkit_settings', array() );

			$client_id   = isset( $settings['client_id'] ) ? wp_unslash( $settings['client_id'] ) : '';
			$api_key     = isset( $settings['api_key'] ) ? wp_unslash( $settings['api_key'] ) : '';
			$base_url    = isset( $settings['api_base_url'] ) ? wp_unslash( $settings['api_base_url'] ) : '';
			$location_id = isset( $settings['location_id'] ) ? wp_unslash( $settings['location_id'] ) : '';

			// Proxy configuration.
			$proxy_url  = '';
			$proxy_auth = '';
			if ( ! empty( $settings['proxy_enabled'] ) && ! empty( $settings['proxy_url'] ) ) {
				$proxy_url  = wp_unslash( $settings['proxy_url'] );
				$proxy_auth = ! empty( $settings['proxy_username'] )
					? wp_unslash( $settings['proxy_username'] ) . ':' . wp_unslash( $settings['proxy_password'] )
					: '';
			}

			if ( empty( $client_id ) || empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_flowhub_missing_credentials',
					__( 'FlowHub API credentials are not configured. Please set up your client ID and API key in the FlowHub Toolkit settings.', 'mcp-ai-wpoos-pro' )
				);
			}

			return new self( $client_id, $api_key, $base_url, null, $location_id, $proxy_url, $proxy_auth );
		}

		/**
		 * Create a client instance from a Remote Sites connection.
		 *
		 * Credentials are decrypted from the connection record; base URL and
		 * proxy fall back to the FlowHub toolkit settings. Mirrors the
		 * credential resolution used by the sync engine.
		 *
		 * @since 1.7.0
		 *
		 * @param string $connection_id Remote Sites connection ID (conn_...).
		 * @return WP_MCP_AI_FlowHub_Client|WP_Error Client instance or WP_Error.
		 */
		public static function from_connection( $connection_id ) {
			$connection_id = sanitize_key( $connection_id );

			if ( ! class_exists( 'WP_MCP_AI_Pro_Remote_Site_Manager' ) ) {
				return new WP_Error(
					'wp_mcp_ai_pro_connection_not_found',
					__( 'Connection not found. Please check the connection ID.', 'mcp-ai-wpoos-pro' )
				);
			}

			$connection = WP_MCP_AI_Pro_Remote_Site_Manager::get_connection( $connection_id );

			if ( null === $connection ) {
				return new WP_Error(
					'wp_mcp_ai_pro_connection_not_found',
					__( 'Connection not found. Please check the connection ID.', 'mcp-ai-wpoos-pro' )
				);
			}

			if ( empty( $connection['connection_type'] ) || 'flowhub' !== $connection['connection_type'] ) {
				return new WP_Error(
					'wp_mcp_ai_pro_wrong_connection_type',
					__( 'This connection is not a Flowhub connection.', 'mcp-ai-wpoos-pro' )
				);
			}

			if ( empty( $connection['enabled'] ) ) {
				return new WP_Error(
					'wp_mcp_ai_pro_connection_disabled',
					__( 'This connection is disabled. Please enable it in Remote Sites settings.', 'mcp-ai-wpoos-pro' )
				);
			}

			$client_id   = isset( $connection['client_id'] ) ? $connection['client_id'] : '';
			$api_key     = isset( $connection['api_key'] ) ? WP_MCP_AI_Pro_Remote_Site_Manager::decrypt_value( $connection['api_key'] ) : '';
			$location_id = isset( $connection['location_id'] ) ? $connection['location_id'] : '';

			if ( empty( $client_id ) || empty( $api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_flowhub_missing_credentials',
					__( 'This FlowHub connection is missing its client ID or API key. Edit the connection in Remote Sites and add both values.', 'mcp-ai-wpoos-pro' )
				);
			}

			$settings = get_option( 'wp_mcp_ai_flowhub_toolkit_settings', array() );
			$base_url = isset( $settings['api_base_url'] ) ? wp_unslash( $settings['api_base_url'] ) : '';

			// Resolve proxy from the connection first (matching the sync engine),
			// then fall back to toolkit settings.
			$proxy_enabled  = ! empty( $connection['proxy_enabled'] );
			$proxy_url      = isset( $connection['proxy_url'] ) ? $connection['proxy_url'] : '';
			$proxy_username = isset( $connection['proxy_username'] ) ? $connection['proxy_username'] : '';
			$proxy_password = isset( $connection['proxy_password'] )
				? WP_MCP_AI_Pro_Remote_Site_Manager::decrypt_value( $connection['proxy_password'] )
				: '';

			if ( ! $proxy_enabled || empty( $proxy_url ) ) {
				$proxy_enabled  = ! empty( $settings['proxy_enabled'] );
				$proxy_url      = isset( $settings['proxy_url'] ) ? wp_unslash( $settings['proxy_url'] ) : '';
				$proxy_username = isset( $settings['proxy_username'] ) ? wp_unslash( $settings['proxy_username'] ) : '';
				$proxy_password = isset( $settings['proxy_password'] ) ? wp_unslash( $settings['proxy_password'] ) : '';
			}

			$proxy_auth = '';
			if ( $proxy_enabled && ! empty( $proxy_url ) ) {
				$proxy_auth = ( ! empty( $proxy_username ) || ! empty( $proxy_password ) )
					? $proxy_username . ':' . $proxy_password
					: '';
			} else {
				$proxy_url = '';
			}

			return new self( $client_id, $api_key, $base_url, null, $location_id, $proxy_url, $proxy_auth );
		}

		// ------------------------------------------------------------------ //
		// Public API methods                                                   //
		// ------------------------------------------------------------------ //

		/**
		 * Check connection health using only verified endpoints.
		 *
		 * Performs a legacy inventory read (clientId + key), an Orders API v1
		 * read (auto auth), and — when OAuth is configured — a token
		 * acquisition plus a v1 read. Root /health, /version and /authTest are
		 * not used (they return 404).
		 *
		 * @since 2.5.0
		 *
		 * @return array Structured status.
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
				$legacy                      = $this->request_json(
					'GET',
					'v0/locations/' . rawurlencode( $this->location_id ) . '/inventoryNonZero',
					null,
					'key',
					array( 'query' => array( 'limit' => 1 ) )
				);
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
					$result['oauth']['ok']      = true;
					$result['oauth']['status']  = 200;
					$result['oauth']['message'] = __( 'OK', 'mcp-ai-wpoos-pro' );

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
					$v1                             = $this->request_json(
						'GET',
						'v1/customers',
						null,
						'key',
						array( 'query' => array( 'limit' => 1 ) )
					);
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

			$parts             = array();
			$parts[]           = $result['legacy']['ok'] ? 'legacy: ok' : 'legacy: fail';
			$parts[]           = $result['orders_v1']['ok'] ? 'orders_v1: ok' : 'orders_v1: fail';
			$parts[]           = $result['oauth']['ok'] ? 'oauth: ok' : 'oauth: ' . ( $oauth_configured ? 'fail' : 'not configured' );
			$parts[]           = $result['proxy']['configured'] ? 'proxy: on' : 'proxy: off';
			$result['message'] = implode( '; ', $parts );

			return $result;
		}

		/**
		 * Get inventory items (single page).
		 *
		 * @since 1.2.0
		 *
		 * @param array $params Query parameters (limit, offset, etc.).
		 * @return array|WP_Error Response data array or WP_Error.
		 */
		public function get_inventory( $params = array() ) {
			$defaults         = array(
				'limit'  => 100,
				'offset' => 0,
			);
			$params           = wp_parse_args( $params, $defaults );
			$params['limit']  = min( absint( $params['limit'] ), 100 );
			$params['offset'] = absint( $params['offset'] );

			$endpoint = ! empty( $this->location_id )
				? 'locations/' . rawurlencode( $this->location_id ) . '/inventoryNonZero'
				: 'inventoryNonZero';
			$response = $this->request( $endpoint, $params );

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			// The FlowHub API response contains a "data" key with an array of items
			// and a "meta" key with pagination info (total count, etc.).
			if ( ! isset( $response['data'] ) || ! is_array( $response['data'] ) ) {
				return array(
					'data' => array(),
					'meta' => isset( $response['meta'] ) ? $response['meta'] : array(),
					'page' => 1,
				);
			}

			return array(
				'data' => $response['data'],
				'meta' => isset( $response['meta'] ) ? $response['meta'] : array(),
				'page' => isset( $params['offset'] ) ? intval( $params['offset'] / $params['limit'] ) + 1 : 1,
			);
		}

		/**
		 * Get all inventory items across all pages.
		 *
		 * Paginates through the FlowHub API until all non-zero inventory items
		 * are retrieved. Accepts an optional progress callback.
		 *
		 * @since 1.2.0
		 *
		 * @param callable|null $progress Optional. Callback invoked with (page, total_pages, item_count).
		 * @param int           $per_page Optional. Items per page (max 100).
		 * @return array|WP_Error All inventory items or WP_Error.
		 */
		public function get_all_inventory( $progress = null, $per_page = 100 ) {
			$per_page    = min( absint( $per_page ), 100 );
			$all_items   = array();
			$offset      = 0;
			$page        = 1;
			$total_pages = 1;

			do {
				$result = $this->get_inventory(
					array(
						'limit'  => $per_page,
						'offset' => $offset,
					)
				);

				if ( is_wp_error( $result ) ) {
					return $result;
				}

				if ( ! empty( $result['data'] ) ) {
					$all_items = array_merge( $all_items, $result['data'] );
				}

				// Determine total pages from meta if available.
				if ( isset( $result['meta']['total'] ) ) {
					$total_pages = max( 1, ceil( absint( $result['meta']['total'] ) / $per_page ) );
				}

				if ( is_callable( $progress ) ) {
					call_user_func( $progress, $page, $total_pages, count( $all_items ) );
				}

				$offset += $per_page;
				++$page;

				// Safety: stop if we got fewer items than requested (last page).
				if ( count( $result['data'] ) < $per_page ) {
					break;
				}

				// Safety: hard cap at 500 pages (50,000 items).
				if ( $page > 500 ) {
					break;
				}
			} while ( $page <= $total_pages );

			return $all_items;
		}

		/**
		 * Get a single product from FlowHub by product ID.
		 *
		 * @since 1.2.0
		 *
		 * @param string $product_id FlowHub product ID.
		 * @return array|WP_Error Product data or WP_Error.
		 */
		public function get_product( $product_id ) {
			$product_id = sanitize_text_field( $product_id );

			// FlowHub v0 API doesn't have a dedicated single-product endpoint.
			// We filter inventoryNonZero by productId query param if supported,
			// otherwise fall back to searching the full inventory.
			$all_items = $this->get_all_inventory();

			if ( is_wp_error( $all_items ) ) {
				return $all_items;
			}

			foreach ( $all_items as $item ) {
				if ( isset( $item['productId'] ) && $item['productId'] === $product_id ) {
					return $item;
				}
			}

			return new WP_Error(
				'wp_mcp_ai_flowhub_product_not_found',
				sprintf(
					/* translators: %s: product ID */
					__( 'Product with ID "%s" was not found in FlowHub inventory.', 'mcp-ai-wpoos-pro' ),
					$product_id
				)
			);
		}

		/**
		 * Get distinct locations from inventory data.
		 *
		 * FlowHub v0 API does not have a dedicated locations endpoint.
		 * We extract unique locations from inventory items.
		 *
		 * @since 1.2.0
		 *
		 * @return array|WP_Error Array of locations or WP_Error.
		 */
		public function get_locations() {
			$all_items = $this->get_all_inventory();

			if ( is_wp_error( $all_items ) ) {
				return $all_items;
			}

			$locations = array();
			$seen      = array();

			foreach ( $all_items as $item ) {
				$location_id = isset( $item['locationId'] ) ? $item['locationId'] : '';
				if ( empty( $location_id ) || isset( $seen[ $location_id ] ) ) {
					continue;
				}

				$seen[ $location_id ] = true;
				$locations[]          = array(
					'location_id'   => $location_id,
					'location_name' => isset( $item['locationName'] ) ? $item['locationName'] : '',
				);
			}

			return $locations;
		}

		/**
		 * Get the last error message.
		 *
		 * @since 1.2.0
		 *
		 * @return string
		 */
		public function get_last_error() {
			return $this->last_error;
		}

		/**
		 * Get the last HTTP response code.
		 *
		 * @since 1.2.0
		 *
		 * @return int|null
		 */
		public function get_last_response_code() {
			return $this->last_response_code;
		}

		// ------------------------------------------------------------------ //
		// Internal HTTP helpers                                                //
		// ------------------------------------------------------------------ //

		/**
		 * Make a GET request to the FlowHub API.
		 *
		 * @since 1.2.0
		 *
		 * @param string $endpoint API endpoint path (e.g. 'inventoryNonZero').
		 * @param array  $params   Query parameters.
		 * @return array|WP_Error Parsed JSON response or WP_Error.
		 */
		protected function request( $endpoint, $params = array() ) {
			// Rate limiting.
			$this->throttle();

			// Track API request count for telemetry.
			$this->track_api_request();

			$url = $this->base_url . ltrim( $endpoint, '/' );

			if ( ! empty( $params ) ) {
				$url = add_query_arg( $params, $url );
			}

			$args = array(
				'timeout'     => $this->timeout,
				'redirection' => 3,
				'httpversion' => '1.1',
				'headers'     => array(
					'clientId' => $this->client_id,
					'key'      => $this->api_key,
					'Accept'   => 'application/json',
				),
			);

			// Attach proxy via http_api_curl when configured.
			$curl_proxy = null;
			if ( ! empty( $this->proxy_url ) ) {
				$proxy_url  = $this->proxy_url;
				$proxy_auth = $this->proxy_auth;
				$curl_proxy = function ( $handle ) use ( $proxy_url, $proxy_auth ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Proxy support requires cURL-level configuration; wp_remote_get provides no proxy API.
					curl_setopt( $handle, CURLOPT_PROXY, $proxy_url );
					// HTTP proxy is the most widely compatible.
					// Use CURLPROXY_SOCKS5 if your proxy is SOCKS.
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
				$attempt  = 0;
				$response = null;

				while ( $attempt < self::MAX_RETRIES ) {
					$response = wp_remote_get( $url, $args );
					++$attempt;

					if ( is_wp_error( $response ) ) {
						$this->last_error         = $response->get_error_message();
						$this->last_response_code = null;
						continue; // Retry on network errors.
					}

					$this->last_response_code = wp_remote_retrieve_response_code( $response );
					$body                     = wp_remote_retrieve_body( $response );

					// Check response size.
					if ( strlen( $body ) > self::MAX_RESPONSE_SIZE ) {
						$this->last_error = __( 'Response body exceeds maximum allowed size.', 'mcp-ai-wpoos-pro' );
						return new WP_Error(
							'wp_mcp_ai_flowhub_response_too_large',
							$this->last_error
						);
					}

					// Handle HTTP errors.
					$code = $this->last_response_code;
					if ( $code >= 500 ) {
						// Server error — retry.
						$this->last_error = sprintf(
						/* translators: %d: HTTP status code */
							__( 'FlowHub API server error (HTTP %d).', 'mcp-ai-wpoos-pro' ),
							$code
						);
						continue;
					}

					if ( 429 === $code ) {
						// Rate limited — wait and retry.
						$this->last_error = __( 'FlowHub API rate limit exceeded.', 'mcp-ai-wpoos-pro' );
						sleep( 2 );
						continue;
					}

					if ( 401 === $code || 403 === $code ) {
						$this->last_error = __( 'FlowHub API authentication failed. Check your client ID and API key.', 'mcp-ai-wpoos-pro' );
						return new WP_Error(
							'wp_mcp_ai_flowhub_auth_failed',
							$this->last_error
						);
					}

					if ( $code < 200 || $code >= 300 ) {
						$this->last_error = sprintf(
						/* translators: %d: HTTP status code */
							__( 'FlowHub API returned unexpected status (HTTP %d).', 'mcp-ai-wpoos-pro' ),
							$code
						);
						return new WP_Error(
							'wp_mcp_ai_flowhub_http_error',
							$this->last_error
						);
					}

					// Parse JSON.
					$data = json_decode( $body, true );

					if ( null === $data && json_last_error() !== JSON_ERROR_NONE ) {
						$this->last_error = sprintf(
						/* translators: %s: JSON parse error */
							__( 'Failed to parse FlowHub API response: %s', 'mcp-ai-wpoos-pro' ),
							json_last_error_msg()
						);
						return new WP_Error(
							'wp_mcp_ai_flowhub_json_error',
							$this->last_error
						);
					}

					$this->last_error = '';
					return $data;
				}

				// Exhausted retries.
				if ( is_null( $response ) ) {
					$this->last_error = __( 'Failed to connect to FlowHub API after multiple attempts.', 'mcp-ai-wpoos-pro' );
				}

				return new WP_Error(
					'wp_mcp_ai_flowhub_request_failed',
					$this->last_error
				);
			} finally {
				if ( null !== $curl_proxy ) {
					remove_action( 'http_api_curl', $curl_proxy, 10 );
				}
			}
		}

		/**
		 * Enforce rate limiting between API requests.
		 *
		 * Sleeps if the last request was less than RATE_LIMIT_DELAY_US ago.
		 *
		 * @since 1.2.0
		 */
		protected function throttle() {
			$now     = microtime( true );
			$elapsed = $now - $this->last_request_time;

			if ( $elapsed < ( self::RATE_LIMIT_DELAY_US / 1000000 ) ) {
				$sleep = ( self::RATE_LIMIT_DELAY_US / 1000000 ) - $elapsed;
				usleep( intval( $sleep * 1000000 ) );
			}

			$this->last_request_time = microtime( true );
		}

		/**
		 * Track API request count for telemetry.
		 *
		 * @since 1.4.0
		 */
		protected function track_api_request() {
			$today  = gmdate( 'Y-m-d' );
			$stored = get_option( 'wp_mcp_ai_flowhub_api_requests', array() );

			if ( ! isset( $stored['date'] ) || $stored['date'] !== $today ) {
				$stored = array(
					'date'      => $today,
					'count'     => 0,
					'last_hour' => array(),
				);
			}

			++$stored['count'];

			// Sliding window for last hour.
			$now                   = time();
			$stored['last_hour'][] = $now;
			$stored['last_hour']   = array_filter(
				$stored['last_hour'],
				function ( $t ) use ( $now ) {
					return ( $now - $t ) < HOUR_IN_SECONDS;
				}
			);

			update_option( 'wp_mcp_ai_flowhub_api_requests', $stored );
		}

		/**
		 * Get API request statistics.
		 *
		 * @since 1.4.0
		 *
		 * @return array Request stats.
		 */
		public static function get_api_stats() {
			$stored   = get_option( 'wp_mcp_ai_flowhub_api_requests', array() );
			$today    = gmdate( 'Y-m-d' );
			$is_today = isset( $stored['date'] ) && $stored['date'] === $today;

			$last_sync_duration = get_option( 'wp_mcp_ai_flowhub_last_sync_duration', '' );
			$rate_limit_hits    = absint( get_option( 'wp_mcp_ai_flowhub_api_rate_limit_hits', 0 ) );

			return array(
				'today'              => $is_today ? absint( isset( $stored['count'] ) ? $stored['count'] : 0 ) : 0,
				'last_hour'          => $is_today ? count( isset( $stored['last_hour'] ) ? $stored['last_hour'] : array() ) : 0,
				'last_sync_duration' => $last_sync_duration,
				'rate_limit_hits'    => $rate_limit_hits,
			);
		}

		// ------------------------------------------------------------------ //
		// Order Ahead / Orders API v1 transport                              //
		// ------------------------------------------------------------------ //

		/**
		 * Create a client for Order Ahead work without requiring legacy keys.
		 *
		 * Loads base URL, location and proxy from the FlowHub toolkit settings;
		 * legacy credentials are included when present. OAuth credentials are
		 * read from the Order Ahead settings by the OAuth helper.
		 *
		 * @since 2.5.0
		 *
		 * @return WP_MCP_AI_FlowHub_Client
		 */
		public static function from_order_ahead() {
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
		 * API root URL (https://api.flowhub.co/) derived from the base URL.
		 *
		 * @since 2.5.0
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
		 * @since 2.5.0
		 *
		 * @return string
		 */
		public function business_base_url() {
			return trailingslashit( $this->api_root_url() . 'v1' );
		}

		/**
		 * OAuth config passed to the token helper (includes proxy).
		 *
		 * @since 2.5.0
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
		 * Perform one HTTP request with the proxy hook applied per request.
		 *
		 * @since 2.5.0
		 *
		 * @param string     $method  HTTP method.
		 * @param string     $url     Request URL.
		 * @param array      $headers Request headers.
		 * @param array|null $body    JSON body or null.
		 * @param int        $timeout Request timeout.
		 * @return array|WP_Error
		 */
		protected function perform_http_request( $method, $url, array $headers, $body = null, $timeout = 20 ) {
			$this->throttle();
			$this->track_api_request();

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
					// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Proxy support requires cURL-level configuration.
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
		 * JSON request helper for Order Ahead and Orders API v1 endpoints.
		 *
		 * Unlike request(), this never retries on 5xx/network errors (the order
		 * service owns create-retry decisions) and refreshes an OAuth token once
		 * on 401. Tokens and secrets never appear in errors.
		 *
		 * @since 2.5.0
		 *
		 * @param string     $method  HTTP method.
		 * @param string     $path    Path relative to the API root.
		 * @param array|null $body    JSON body or null.
		 * @param string     $auth    'oauth', 'key' or 'auto'.
		 * @param array      $options Optional: query, timeout, bearer.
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

			$timeout = isset( $options['timeout'] ) ? absint( $options['timeout'] ) : 20;
			$timeout = $timeout > 0 ? min( $timeout, 60 ) : 20;

			$mode = $auth;
			if ( 'auto' === $mode ) {
				$mode = WP_MCP_AI_FlowHub_Order_Settings::is_oauth_configured() ? 'oauth' : 'key';
			}
			if ( ! in_array( $mode, array( 'oauth', 'key' ), true ) ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_auth', __( 'Invalid FlowHub authentication mode.', 'mcp-ai-wpoos-pro' ) );
			}
			if ( 'oauth' === $mode && ! WP_MCP_AI_FlowHub_Order_Settings::is_oauth_configured() && empty( $options['bearer'] ) ) {
				return new WP_Error(
					'wp_mcp_ai_flowhub_auth_not_configured',
					__( 'FlowHub OAuth client credentials are not configured.', 'mcp-ai-wpoos-pro' ),
					array( 'status' => 0 )
				);
			}
			if ( 'key' === $mode && ( '' === $this->client_id || '' === $this->api_key ) ) {
				return new WP_Error(
					'wp_mcp_ai_flowhub_missing_credentials',
					__( 'FlowHub legacy client ID and API key are not configured.', 'mcp-ai-wpoos-pro' ),
					array( 'status' => 0 )
				);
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

				$response = $this->perform_http_request( $method, $url, $headers, $body, $timeout );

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
		 * Build a sanitised error message from a Flowhub error body.
		 *
		 * @since 2.5.0
		 *
		 * @param string $raw  Raw response body.
		 * @param int    $code HTTP status code.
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
		 * Parse a Retry-After header into seconds.
		 *
		 * @since 2.5.0
		 *
		 * @param array $response WP HTTP response.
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
		 * @since 2.5.0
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
		 * Strip tags and truncate an error detail string.
		 *
		 * @since 2.5.0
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

		// ------------------------------------------------------------------ //
		// Order Ahead Ingest API                                             //
		// ------------------------------------------------------------------ //

		/**
		 * Submit a new Order Ahead order (OAuth2 only).
		 *
		 * Never auto-retried here — the order service decides retries and
		 * reconciles ambiguous outcomes.
		 *
		 * @since 2.5.0
		 *
		 * @param array $payload Validated Order Ahead payload.
		 * @return array|WP_Error
		 */
		public function create_order_ahead( array $payload ) {
			return $this->request_json( 'POST', 'order-ahead/v0/create', $payload, 'oauth' );
		}

		/**
		 * Get the current Flowhub status of an order.
		 *
		 * @since 2.5.0
		 *
		 * @param string $order_id Flowhub order ID.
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
		 * Patch an existing Order Ahead order.
		 *
		 * @since 2.5.0
		 *
		 * @param string $order_id Flowhub order ID.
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
		 * Ask Flowhub to send an outgoing status postback for an order.
		 *
		 * @since 2.5.0
		 *
		 * @param string $order_id Flowhub order ID.
		 * @return array|WP_Error
		 */
		public function trigger_order_postback( $order_id ) {
			$order_id = trim( (string) $order_id );
			if ( '' === $order_id ) {
				return new WP_Error( 'wp_mcp_ai_flowhub_invalid_order_id', __( 'Flowhub order ID is required.', 'mcp-ai-wpoos-pro' ) );
			}
			return $this->request_json( 'POST', 'orderPostback/' . rawurlencode( $order_id ), null, 'oauth' );
		}

		// ------------------------------------------------------------------ //
		// Orders API v1 (read / customer writes)                             //
		// ------------------------------------------------------------------ //

		/**
		 * Orders for a location (import ID).
		 *
		 * @since 2.5.0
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
		 * @since 2.5.0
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
		 * Find a customer by phone number.
		 *
		 * @since 2.5.0
		 *
		 * @param string $phone E.164 phone number.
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
		 * Find customers by email (v1 customer list endpoint).
		 *
		 * @since 2.5.0
		 *
		 * @param string $email Email address.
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
		 * @since 2.5.0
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
		 * Create a customer (v1).
		 *
		 * @since 2.5.0
		 *
		 * @param array  $data     Customer fields.
		 * @param string $store_id Store ID (query arg).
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
		 * Update a customer (v1).
		 *
		 * @since 2.5.0
		 *
		 * @param string $customer_id Customer ID.
		 * @param array  $data        Customer fields.
		 * @param string $store_id    Store ID (query arg).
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
	}
}
