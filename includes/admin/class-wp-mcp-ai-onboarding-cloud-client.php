<?php
/**
 * Onboarding NV oOS Cloud Client.
 *
 * Implements the OAuth 2.0 device authorization flow, scoped token storage,
 * entitlement and capability discovery, usage estimates, and disconnect.
 *
 * @package WP_MCP_AI
 * @since   1.2.34
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_Onboarding_Cloud_Client' ) ) {

	/**
	 * Client for the NV oOS Cloud onboarding API.
	 */
	class WP_MCP_AI_Onboarding_Cloud_Client {

		/**
		 * Connection metadata option.
		 */
		const OPTION = 'wp_mcp_ai_onboarding_cloud';

		/**
		 * Encrypted access token suffix.
		 */
		const ACCESS_SUFFIX = 'onboarding_cloud_access_token';

		/**
		 * Encrypted refresh token suffix.
		 */
		const REFRESH_SUFFIX = 'onboarding_cloud_refresh_token';

		/**
		 * Device flow transient prefix.
		 */
		const DEVICE_PREFIX = 'wp_mcp_ai_onboarding_device_';

		/**
		 * Return the cloud API base URL.
		 *
		 * @return string
		 */
		public static function get_api_base() {
			$base = defined( 'WP_MCP_AI_CLOUD_API_BASE' ) ? WP_MCP_AI_CLOUD_API_BASE : 'https://api.nvoos.pro';

			/**
			 * Filter the NV oOS Cloud API base URL.
			 *
			 * @param string $base API base URL.
			 */
			$base = apply_filters( 'wp_mcp_ai_onboarding_cloud_api_base', $base );

			return untrailingslashit( (string) $base );
		}

		/**
		 * Return the OAuth client id.
		 *
		 * @return string
		 */
		public static function get_client_id() {
			/**
			 * Filter the cloud OAuth client id.
			 *
			 * @param string $client_id Client id.
			 */
			return (string) apply_filters( 'wp_mcp_ai_onboarding_cloud_client_id', 'nvoos-wp-onboarding' );
		}

		/**
		 * Whether the cloud API is configured.
		 *
		 * @return bool
		 */
		public static function is_available() {
			return '' !== self::get_api_base();
		}

		/**
		 * Start a device authorization flow.
		 *
		 * @param array $args Optional arguments (tier).
		 * @return array|WP_Error
		 */
		public static function start_device_authorization( $args = array() ) {
			if ( ! self::is_available() ) {
				return new WP_Error( 'cloud_unavailable', __( 'NV oOS Cloud is not configured on this site.', 'mcp-ai-wpoos' ) );
			}

			$tier = isset( $args['tier'] ) && 'complete' === $args['tier'] ? 'complete' : 'pro';

			$response = self::request(
				'POST',
				'/oauth/device_authorization',
				array(
					'client_id'      => self::get_client_id(),
					'scope'          => 'inference:invoke models:read usage:read license:read',
					'site_url'       => home_url( '/' ),
					'site_name'      => get_bloginfo( 'name' ),
					'plugin_version' => defined( 'WP_MCP_AI_VERSION' ) ? WP_MCP_AI_VERSION : '',
					'tier'           => $tier,
				),
				false
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			if ( empty( $response['device_code'] ) || empty( $response['user_code'] ) || empty( $response['verification_uri'] ) ) {
				return new WP_Error( 'cloud_bad_response', __( 'The cloud service returned an incomplete authorization response.', 'mcp-ai-wpoos' ) );
			}

			$poll_id  = wp_generate_password( 32, false, false );
			$expires  = isset( $response['expires_in'] ) ? absint( $response['expires_in'] ) : 600;
			$interval = isset( $response['interval'] ) ? max( 3, absint( $response['interval'] ) ) : 5;

			set_transient(
				self::DEVICE_PREFIX . $poll_id,
				array(
					'device_code' => (string) $response['device_code'],
					'tier'        => $tier,
					'user_id'     => get_current_user_id(),
					'interval'    => $interval,
				),
				max( 60, $expires )
			);

			return array(
				'poll_id'          => $poll_id,
				'user_code'        => sanitize_text_field( $response['user_code'] ),
				'verification_uri' => esc_url_raw( $response['verification_uri'] ),
				'expires_in'       => $expires,
				'interval'         => $interval,
			);
		}

		/**
		 * Poll a device authorization flow.
		 *
		 * @param string $poll_id Poll id returned by start_device_authorization().
		 * @return array|WP_Error
		 */
		public static function poll_device_token( $poll_id ) {
			$poll_id = sanitize_text_field( (string) $poll_id );
			$pending = get_transient( self::DEVICE_PREFIX . $poll_id );

			if ( ! is_array( $pending ) || empty( $pending['device_code'] ) ) {
				return new WP_Error( 'cloud_device_expired', __( 'The authorization code expired. Start again.', 'mcp-ai-wpoos' ) );
			}

			if ( get_current_user_id() !== (int) $pending['user_id'] ) {
				return new WP_Error( 'cloud_device_user', __( 'This authorization belongs to another user.', 'mcp-ai-wpoos' ) );
			}

			$response = self::request(
				'POST',
				'/oauth/token',
				array(
					'grant_type'  => 'urn:ietf:params:oauth:grant-type:device_code',
					'device_code' => $pending['device_code'],
					'client_id'   => self::get_client_id(),
				),
				false,
				true,
				true
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			if ( ! empty( $response['error'] ) ) {
				$error = sanitize_key( $response['error'] );

				if ( 'authorization_pending' === $error || 'slow_down' === $error ) {
					return array(
						'status'  => 'pending',
						'message' => __( 'Waiting for approval in your browser.', 'mcp-ai-wpoos' ),
					);
				}

				delete_transient( self::DEVICE_PREFIX . $poll_id );

				return new WP_Error( 'cloud_' . $error, self::safe_message( $response, __( 'The cloud authorization was not completed.', 'mcp-ai-wpoos' ) ) );
			}

			if ( empty( $response['access_token'] ) ) {
				return new WP_Error( 'cloud_no_token', __( 'The cloud service did not return an access token.', 'mcp-ai-wpoos' ) );
			}

			self::store_tokens( $response, isset( $pending['tier'] ) ? $pending['tier'] : 'pro' );
			delete_transient( self::DEVICE_PREFIX . $poll_id );

			return array(
				'status'     => 'connected',
				'connection' => self::get_connection(),
			);
		}

		/**
		 * Connect by pasting a cloud key.
		 *
		 * @param string $key Cloud key.
		 * @return array|WP_Error
		 */
		public static function connect_with_key( $key ) {
			$key = sanitize_text_field( (string) $key );
			if ( '' === $key ) {
				return new WP_Error( 'cloud_missing_key', __( 'Paste a cloud key to connect.', 'mcp-ai-wpoos' ) );
			}

			if ( ! WP_MCP_AI_Api_Key_Store::set( self::ACCESS_SUFFIX, $key ) ) {
				return new WP_Error( 'cloud_store_failed', __( 'The cloud key could not be stored securely.', 'mcp-ai-wpoos' ) );
			}

			update_option(
				self::OPTION,
				array(
					'connected'    => true,
					'tier'         => 'pro',
					'connected_at' => gmdate( 'c' ),
					'expires_at'   => 0,
					'method'       => 'key',
				),
				false
			);

			$entitlements = self::get_entitlements();
			if ( is_wp_error( $entitlements ) ) {
				WP_MCP_AI_Api_Key_Store::delete( self::ACCESS_SUFFIX );
				delete_option( self::OPTION );
				return $entitlements;
			}

			return array(
				'status'     => 'connected',
				'connection' => self::get_connection(),
			);
		}

		/**
		 * Store tokens and connection metadata.
		 *
		 * @param array  $response Token response.
		 * @param string $tier     Cloud tier.
		 * @return void
		 */
		private static function store_tokens( $response, $tier ) {
			WP_MCP_AI_Api_Key_Store::set( self::ACCESS_SUFFIX, (string) $response['access_token'] );

			if ( ! empty( $response['refresh_token'] ) ) {
				WP_MCP_AI_Api_Key_Store::set( self::REFRESH_SUFFIX, (string) $response['refresh_token'] );
			}

			$expires_in = isset( $response['expires_in'] ) ? absint( $response['expires_in'] ) : 3600;

			update_option(
				self::OPTION,
				array(
					'connected'    => true,
					'tier'         => 'complete' === $tier ? 'complete' : 'pro',
					'connected_at' => gmdate( 'c' ),
					'expires_at'   => time() + $expires_in,
					'method'       => 'device',
				),
				false
			);
		}

		/**
		 * Return the encrypted access token.
		 *
		 * @return string
		 */
		public static function get_access_token() {
			return class_exists( 'WP_MCP_AI_Api_Key_Store' ) ? WP_MCP_AI_Api_Key_Store::get( self::ACCESS_SUFFIX ) : '';
		}

		/**
		 * Return the encrypted refresh token.
		 *
		 * @return string
		 */
		private static function get_refresh_token() {
			return class_exists( 'WP_MCP_AI_Api_Key_Store' ) ? WP_MCP_AI_Api_Key_Store::get( self::REFRESH_SUFFIX ) : '';
		}

		/**
		 * Return connection metadata.
		 *
		 * @return array
		 */
		public static function get_connection() {
			$connection = get_option( self::OPTION, array() );
			$connection = is_array( $connection ) ? $connection : array();

			$connection['has_token'] = '' !== self::get_access_token();
			$connection['connected'] = ! empty( $connection['connected'] ) && $connection['has_token'];

			return $connection;
		}

		/**
		 * Fetch entitlements.
		 *
		 * @return array|WP_Error
		 */
		public static function get_entitlements() {
			return self::request( 'GET', '/v1/entitlements' );
		}

		/**
		 * Fetch capabilities.
		 *
		 * @return array|WP_Error
		 */
		public static function get_capabilities() {
			return self::request( 'GET', '/v1/capabilities' );
		}

		/**
		 * Request a usage estimate.
		 *
		 * @param array $payload Estimate payload.
		 * @return array|WP_Error
		 */
		public static function get_usage_estimate( $payload ) {
			return self::request( 'POST', '/v1/usage/estimate', $payload );
		}

		/**
		 * Fetch current usage.
		 *
		 * @return array|WP_Error
		 */
		public static function get_usage() {
			return self::request( 'GET', '/v1/usage' );
		}

		/**
		 * Refresh the access token.
		 *
		 * @return true|WP_Error
		 */
		private static function refresh_access_token() {
			$refresh = self::get_refresh_token();
			if ( '' === $refresh ) {
				return new WP_Error( 'cloud_no_refresh', __( 'The cloud session expired. Reconnect to continue.', 'mcp-ai-wpoos' ) );
			}

			$response = self::request(
				'POST',
				'/oauth/token',
				array(
					'grant_type'    => 'refresh_token',
					'refresh_token' => $refresh,
					'client_id'     => self::get_client_id(),
				),
				false
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			if ( empty( $response['access_token'] ) ) {
				return new WP_Error( 'cloud_refresh_failed', __( 'The cloud session could not be refreshed. Reconnect to continue.', 'mcp-ai-wpoos' ) );
			}

			$connection = self::get_connection();
			self::store_tokens( $response, isset( $connection['tier'] ) ? $connection['tier'] : 'pro' );

			return true;
		}

		/**
		 * Revoke the cloud session and clear local tokens.
		 *
		 * @return void
		 */
		public static function disconnect() {
			if ( '' !== self::get_access_token() ) {
				self::request( 'POST', '/v1/revoke', array(), true );
			}

			if ( class_exists( 'WP_MCP_AI_Api_Key_Store' ) ) {
				WP_MCP_AI_Api_Key_Store::delete( self::ACCESS_SUFFIX );
				WP_MCP_AI_Api_Key_Store::delete( self::REFRESH_SUFFIX );
			}

			delete_option( self::OPTION );
		}

		/**
		 * Make a cloud API request.
		 *
		 * @param string     $method HTTP method.
		 * @param string     $path   API path.
		 * @param array|null $body   JSON body.
		 * @param bool       $auth   Whether to attach the access token.
		 * @param bool       $retry  Whether to refresh and retry once on 401.
		 * @param bool       $return_error_body Return the parsed body for OAuth error codes.
		 * @return array|WP_Error
		 */
		private static function request( $method, $path, $body = null, $auth = true, $retry = true, $return_error_body = false ) {
			if ( ! self::is_available() ) {
				return new WP_Error( 'cloud_unavailable', __( 'NV oOS Cloud is not configured on this site.', 'mcp-ai-wpoos' ) );
			}

			$args = array(
				'method'  => $method,
				'timeout' => 20,
				'headers' => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				),
			);

			if ( $auth ) {
				$token = self::get_access_token();
				if ( '' === $token ) {
					return new WP_Error( 'cloud_not_connected', __( 'Connect NV oOS Cloud first.', 'mcp-ai-wpoos' ) );
				}
				$args['headers']['Authorization'] = 'Bearer ' . $token;
			}

			if ( null !== $body ) {
				$args['body'] = wp_json_encode( $body );
			}

			$response = wp_remote_request( self::get_api_base() . $path, $args );

			if ( is_wp_error( $response ) ) {
				return new WP_Error( 'cloud_network', __( 'NV oOS Cloud could not be reached. Check your connection and try again.', 'mcp-ai-wpoos' ) );
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			$data = is_array( $data ) ? $data : array();

			if ( 401 === $code && $auth && $retry ) {
				$refreshed = self::refresh_access_token();
				if ( is_wp_error( $refreshed ) ) {
					return $refreshed;
				}
				return self::request( $method, $path, $body, $auth, false );
			}

			if ( $code >= 400 ) {
				if ( $return_error_body && ! empty( $data['error'] ) ) {
					return $data;
				}

				return new WP_Error(
					'cloud_http_' . $code,
					self::safe_message( $data, sprintf( /* translators: %d: HTTP status code */ __( 'The cloud service returned HTTP %d.', 'mcp-ai-wpoos' ), $code ) )
				);
			}

			return $data;
		}

		/**
		 * Extract a safe error message from a response.
		 *
		 * @param array  $data     Response body.
		 * @param string $fallback Fallback message.
		 * @return string
		 */
		private static function safe_message( $data, $fallback ) {
			$message = '';

			if ( isset( $data['error_description'] ) ) {
				$message = (string) $data['error_description'];
			} elseif ( isset( $data['message'] ) ) {
				$message = (string) $data['message'];
			} elseif ( isset( $data['error'] ) && is_string( $data['error'] ) ) {
				$message = (string) $data['error'];
			}

			$message = sanitize_text_field( $message );

			return '' !== $message ? $message : $fallback;
		}
	}
}
