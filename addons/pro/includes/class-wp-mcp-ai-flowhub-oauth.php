<?php
/**
 * FlowHub OAuth2 (Auth0) client-credentials token manager.
 *
 * Acquires and caches Order Ahead bearer tokens. Tokens are encrypted at rest
 * inside transients, token acquisition uses a single-flight lock so concurrent
 * workers do not stampede the identity provider, and proxy settings are applied
 * per request and always removed afterwards.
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

if ( ! class_exists( 'WP_MCP_AI_FlowHub_OAuth' ) ) {

	/**
	 * OAuth2 token lifecycle helper.
	 */
	class WP_MCP_AI_FlowHub_OAuth {

		/**
		 * Lock lease in seconds.
		 *
		 * @var int
		 */
		const LOCK_TTL = 30;

		/**
		 * Negative-cache TTL in seconds.
		 *
		 * @var int
		 */
		const NEGATIVE_TTL = 30;

		/**
		 * Get a valid access token.
		 *
		 * @param bool  $force  Force a fresh token request.
		 * @param array $config Optional config override (token_url, client_id,
		 *                      client_secret, audience, auth_style, proxy_url,
		 *                      proxy_auth).
		 * @return string|WP_Error
		 */
		public static function get_token( $force = false, array $config = array() ) {
			$config = self::resolve_config( $config );

			if ( empty( $config['client_id'] ) || empty( $config['client_secret'] ) || empty( $config['token_url'] ) ) {
				return new WP_Error(
					'wp_mcp_ai_flowhub_auth_not_configured',
					__( 'FlowHub OAuth credentials are not configured.', 'mcp-ai-wpoos-pro' ),
					array( 'status' => 0 )
				);
			}

			$slot = self::slot_hash( $config );

			if ( ! $force ) {
				$cached = self::read_cached_token( $slot );
				if ( '' !== $cached ) {
					return $cached;
				}
				$negative = get_transient( 'mcp_ai_flowhub_token_fail_' . $slot );
				if ( false !== $negative && is_string( $negative ) && '' !== $negative ) {
					return new WP_Error(
						'wp_mcp_ai_flowhub_auth_failed',
						$negative,
						array(
							'status'         => 0,
							'negative_cache' => true,
						)
					);
				}
			}

			$lock_name = 'mcp_ai_flowhub_oauth_lock_' . $slot;
			$acquired  = false;

			try {
				if ( self::acquire_lock( $lock_name ) ) {
					$acquired = true;
				} else {
					// Another worker is fetching a token; wait for it to populate the cache.
					$wait_ms = (int) apply_filters( 'wp_mcp_ai_flowhub_oauth_lock_wait_ms', 5000 );
					$waited  = 0;
					while ( $waited < $wait_ms && self::lock_exists( $lock_name ) ) {
						usleep( 100000 );
						$waited += 100;
						$cached  = self::read_cached_token( $slot );
						if ( '' !== $cached ) {
							return $cached;
						}
					}

					// Stale lock takeover or failed waiter.
					if ( self::lock_exists( $lock_name ) && ! self::lock_is_fresh( $lock_name ) ) {
						delete_option( $lock_name );
					}
					if ( self::acquire_lock( $lock_name ) ) {
						$acquired = true;
					}
				}

				if ( ! $acquired ) {
					// Last chance: another worker may have completed while we tried.
					$cached = self::read_cached_token( $slot );
					if ( '' !== $cached ) {
						return $cached;
					}
					return new WP_Error(
						'wp_mcp_ai_flowhub_auth_failed',
						__( 'Timed out waiting for FlowHub OAuth token.', 'mcp-ai-wpoos-pro' ),
						array( 'status' => 0 )
					);
				}

				// Double-check after acquiring the lock.
				if ( ! $force ) {
					$cached = self::read_cached_token( $slot );
					if ( '' !== $cached ) {
						return $cached;
					}
				}

				$result = self::request_token( $config );

				if ( is_wp_error( $result ) ) {
					$message = self::scrub_secrets( $result->get_error_message(), $config );
					set_transient( 'mcp_ai_flowhub_token_fail_' . $slot, $message, self::NEGATIVE_TTL );
					return new WP_Error(
						'wp_mcp_ai_flowhub_auth_failed',
						$message,
						array( 'status' => (int) ( $result->get_error_data()['status'] ?? 0 ) )
					);
				}

				delete_transient( 'mcp_ai_flowhub_token_fail_' . $slot );
				self::store_cached_token( $slot, $result['access_token'], $result['expires_in'] );

				return $result['access_token'];
			} finally {
				if ( $acquired ) {
					delete_option( $lock_name );
				}
			}
		}

		/**
		 * Invalidate the cached token.
		 *
		 * @param array $config Optional config override.
		 * @return void
		 */
		public static function invalidate( array $config = array() ) {
			$config = self::resolve_config( $config );
			$slot   = self::slot_hash( $config );
			delete_transient( 'mcp_ai_flowhub_token_' . $slot );
			delete_transient( 'mcp_ai_flowhub_token_fail_' . $slot );
		}

		/**
		 * Token transient key for a config (public for tests/diagnostics).
		 *
		 * @param array $config Config array.
		 * @return string
		 */
		public static function token_transient_key( array $config = array() ) {
			return 'mcp_ai_flowhub_token_' . self::slot_hash( self::resolve_config( $config ) );
		}

		/**
		 * Resolve config from order settings when not passed explicitly.
		 *
		 * @param array $config Config override.
		 * @return array
		 */
		protected static function resolve_config( array $config ) {
			$settings = WP_MCP_AI_FlowHub_Order_Settings::get();

			$resolved = array(
				'token_url'     => isset( $config['token_url'] ) ? (string) $config['token_url'] : $settings['oauth_token_url'],
				'client_id'     => isset( $config['client_id'] ) ? (string) $config['client_id'] : $settings['oauth_client_id'],
				'client_secret' => isset( $config['client_secret'] ) ? (string) $config['client_secret'] : $settings['oauth_client_secret'],
				'audience'      => isset( $config['audience'] ) ? (string) $config['audience'] : $settings['oauth_audience'],
				'auth_style'    => isset( $config['auth_style'] ) ? (string) $config['auth_style'] : $settings['oauth_token_auth'],
				'proxy_url'     => isset( $config['proxy_url'] ) ? (string) $config['proxy_url'] : '',
				'proxy_auth'    => isset( $config['proxy_auth'] ) ? (string) $config['proxy_auth'] : '',
			);

			if ( '' === $resolved['token_url'] ) {
				$resolved['token_url'] = 'https://flowhub.auth0.com/oauth/token';
			}

			return $resolved;
		}

		/**
		 * Slot hash binding cache/lock keys to the credential tuple.
		 *
		 * @param array $config Resolved config.
		 * @return string
		 */
		protected static function slot_hash( array $config ) {
			return substr( hash( 'sha256', $config['token_url'] . '|' . $config['client_id'] . '|' . $config['audience'] ), 0, 32 );
		}

		/**
		 * Read the cached token if still valid.
		 *
		 * @param string $slot Slot hash.
		 * @return string
		 */
		protected static function read_cached_token( $slot ) {
			$cached = get_transient( 'mcp_ai_flowhub_token_' . $slot );
			if ( ! is_array( $cached ) || empty( $cached['token'] ) || empty( $cached['expires_at'] ) ) {
				return '';
			}
			if ( (int) $cached['expires_at'] <= time() ) {
				delete_transient( 'mcp_ai_flowhub_token_' . $slot );
				return '';
			}
			$token = WP_MCP_AI_FlowHub_Order_Settings::decrypt_secret( (string) $cached['token'] );
			return is_string( $token ) ? $token : '';
		}

		/**
		 * Store an encrypted token transient.
		 *
		 * @param string $slot       Slot hash.
		 * @param string $token      Access token.
		 * @param int    $expires_in Lifetime in seconds.
		 * @return void
		 */
		protected static function store_cached_token( $slot, $token, $expires_in ) {
			$ttl = max( 60, absint( $expires_in ) - 60 );
			$enc = WP_MCP_AI_FlowHub_Order_Settings::encrypt_secret( (string) $token );
			if ( '' === $enc ) {
				return;
			}
			set_transient(
				'mcp_ai_flowhub_token_' . $slot,
				array(
					'token'      => $enc,
					'expires_at' => time() + $ttl,
				),
				$ttl
			);
		}

		/**
		 * Acquire the single-flight lock.
		 *
		 * @param string $lock_name Lock option name.
		 * @return bool
		 */
		protected static function acquire_lock( $lock_name ) {
			if ( add_option( $lock_name, time(), '', 'no' ) ) {
				return true;
			}
			if ( ! self::lock_is_fresh( $lock_name ) ) {
				delete_option( $lock_name );
				return (bool) add_option( $lock_name, time(), '', 'no' );
			}
			return false;
		}

		/**
		 * Whether the lock option exists.
		 *
		 * @param string $lock_name Lock option name.
		 * @return bool
		 */
		protected static function lock_exists( $lock_name ) {
			return false !== get_option( $lock_name, false );
		}

		/**
		 * Whether the lock is still within its lease.
		 *
		 * @param string $lock_name Lock option name.
		 * @return bool
		 */
		protected static function lock_is_fresh( $lock_name ) {
			$value = get_option( $lock_name, false );
			if ( false === $value ) {
				return false;
			}
			return ( time() - (int) $value ) < self::LOCK_TTL;
		}

		/**
		 * Perform the token request (with per-request proxy hook).
		 *
		 * @param array $config Resolved config.
		 * @return array{access_token:string,expires_in:int}|WP_Error
		 */
		protected static function request_token( array $config ) {
			$body = array(
				'grant_type' => 'client_credentials',
			);
			if ( ! empty( $config['audience'] ) ) {
				$body['audience'] = $config['audience'];
			}

			$headers = array(
				'Content-Type' => 'application/x-www-form-urlencoded',
				'Accept'       => 'application/json',
			);

			if ( 'basic' === $config['auth_style'] ) {
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth header encoding.
				$headers['Authorization'] = 'Basic ' . base64_encode( $config['client_id'] . ':' . $config['client_secret'] );
			} else {
				$body['client_id']     = $config['client_id'];
				$body['client_secret'] = $config['client_secret'];
			}

			$proxy_cb = null;
			if ( ! empty( $config['proxy_url'] ) ) {
				$proxy_url  = $config['proxy_url'];
				$proxy_auth = $config['proxy_auth'];
				$proxy_cb   = static function ( $handle ) use ( $proxy_url, $proxy_auth ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Proxy support requires cURL-level configuration.
					curl_setopt( $handle, CURLOPT_PROXY, $proxy_url );
					// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
					curl_setopt( $handle, CURLOPT_PROXYTYPE, CURLPROXY_HTTP );
					if ( ! empty( $proxy_auth ) ) {
						// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
						curl_setopt( $handle, CURLOPT_PROXYUSERPWD, $proxy_auth );
					}
				};
				add_action( 'http_api_curl', $proxy_cb, 10, 1 );
			}

			try {
				$response = wp_remote_post(
					$config['token_url'],
					array(
						'timeout'             => 10,
						'sslverify'           => true,
						'reject_unsafe_urls'  => true,
						'redirection'         => 0,
						'httpversion'         => '1.1',
						'headers'             => $headers,
						'body'                => $body,
						'limit_response_size' => 1048576,
					)
				);
			} finally {
				if ( null !== $proxy_cb ) {
					remove_action( 'http_api_curl', $proxy_cb, 10 );
				}
			}

			if ( is_wp_error( $response ) ) {
				return new WP_Error(
					'wp_mcp_ai_flowhub_auth_failed',
					self::scrub_secrets( 'FlowHub token request failed: ' . $response->get_error_message(), $config ),
					array( 'status' => 0 )
				);
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			$raw  = (string) wp_remote_retrieve_body( $response );

			if ( 200 !== $code ) {
				$detail  = '';
				$decoded = json_decode( $raw, true );
				if ( is_array( $decoded ) ) {
					foreach ( array( 'error_description', 'error', 'message' ) as $key ) {
						if ( ! empty( $decoded[ $key ] ) && is_string( $decoded[ $key ] ) ) {
							$detail = sanitize_text_field( $decoded[ $key ] );
							break;
						}
					}
				}
				$message = sprintf(
					/* translators: %d: HTTP status code */
					__( 'FlowHub OAuth token request failed (HTTP %d).', 'mcp-ai-wpoos-pro' ),
					$code
				);
				if ( '' !== $detail ) {
					$message .= ' ' . substr( $detail, 0, 200 );
				}
				return new WP_Error(
					'wp_mcp_ai_flowhub_auth_failed',
					self::scrub_secrets( $message, $config ),
					array( 'status' => $code )
				);
			}

			$decoded = json_decode( $raw, true );
			if ( ! is_array( $decoded ) || empty( $decoded['access_token'] ) || ! is_string( $decoded['access_token'] ) ) {
				return new WP_Error(
					'wp_mcp_ai_flowhub_auth_failed',
					__( 'FlowHub OAuth token response was malformed.', 'mcp-ai-wpoos-pro' ),
					array( 'status' => $code )
				);
			}

			return array(
				'access_token' => $decoded['access_token'],
				'expires_in'   => isset( $decoded['expires_in'] ) ? absint( $decoded['expires_in'] ) : 3600,
			);
		}

		/**
		 * Remove secret values from a message.
		 *
		 * @param string $message Message text.
		 * @param array  $config  Resolved config.
		 * @return string
		 */
		protected static function scrub_secrets( $message, array $config ) {
			$message = wp_strip_all_tags( (string) $message );
			foreach ( array( 'client_secret', 'client_id' ) as $key ) {
				if ( ! empty( $config[ $key ] ) ) {
					$message = str_replace( (string) $config[ $key ], '[redacted]', $message );
				}
			}
			if ( ! empty( $config['proxy_auth'] ) ) {
				$parts = explode( ':', (string) $config['proxy_auth'], 2 );
				if ( isset( $parts[1] ) && strlen( $parts[1] ) >= 4 ) {
					$message = str_replace( $parts[1], '[redacted]', $message );
				}
			}
			if ( preg_match_all( '/[A-Za-z0-9_\-\.]{40,}/', $message, $matches ) ) {
				foreach ( $matches[0] as $token_like ) {
					$message = str_replace( $token_like, '[redacted]', $message );
				}
			}
			return substr( $message, 0, 300 );
		}
	}
}
