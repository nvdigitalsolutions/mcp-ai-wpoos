<?php
/**
 * FlowHub Order Ahead Settings.
 *
 * Stores Order Ahead configuration in a dedicated non-autoloaded option so
 * secrets are encrypted at rest and never mixed with inventory-sync settings.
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

if ( ! class_exists( 'WP_MCP_AI_FlowHub_Order_Settings' ) ) {

	/**
	 * Order Ahead settings accessor and whitelist updater.
	 */
	class WP_MCP_AI_FlowHub_Order_Settings {

		/**
		 * Option name (non-autoloaded).
		 *
		 * @var string
		 */
		const OPTION_NAME = 'wp_mcp_ai_flowhub_order_settings';

		/**
		 * Secret setting keys (encrypted at rest).
		 *
		 * @var string[]
		 */
		const SECRET_KEYS = array( 'oauth_client_secret', 'postback_secret' );

		/**
		 * Mask placeholder used in display/UI output.
		 *
		 * @var string
		 */
		const MASK = '********';

		/**
		 * Default settings.
		 *
		 * @return array
		 */
		public static function defaults() {
			return array(
				'order_ahead_enabled'        => false,
				'oauth_enabled'              => false,
				'oauth_client_id'            => '',
				'oauth_client_secret'        => '',
				'oauth_token_url'            => 'https://flowhub.auth0.com/oauth/token',
				'oauth_audience'             => '',
				'oauth_token_auth'           => 'body',
				'store_id'                   => '',
				'location_import_id'         => '',
				'flowhub_product_id_field'   => 'product_id',
				'postback_secret'            => '',
				'postback_verification'      => 'hmac',
				'postback_tolerance_seconds' => 300,
				'order_sync_interval'        => 300,
				'order_poll_batch'           => 25,
				'order_max_attempts'         => 5,
				'reconcile_interval'         => 86400,
				'order_retention_months'     => 24,
			);
		}

		/**
		 * Ensure the option exists and is non-autoloaded.
		 *
		 * @return void
		 */
		public static function ensure_option() {
			if ( false === get_option( self::OPTION_NAME, false ) ) {
				add_option( self::OPTION_NAME, self::defaults(), '', 'no' );
			}
		}

		/**
		 * Read settings with secrets decrypted.
		 *
		 * @return array
		 */
		public static function get() {
			$stored = get_option( self::OPTION_NAME, array() );
			if ( ! is_array( $stored ) ) {
				$stored = array();
			}
			$settings = array_merge( self::defaults(), $stored );

			foreach ( self::SECRET_KEYS as $secret_key ) {
				$settings[ $secret_key ] = self::decrypt_secret(
					isset( $stored[ $secret_key ] ) ? (string) $stored[ $secret_key ] : ''
				);
			}

			$settings['order_ahead_enabled']        = ! empty( $settings['order_ahead_enabled'] );
			$settings['oauth_enabled']              = ! empty( $settings['oauth_enabled'] );
			$settings['postback_tolerance_seconds'] = absint( $settings['postback_tolerance_seconds'] );
			$settings['order_sync_interval']        = absint( $settings['order_sync_interval'] );
			$settings['order_poll_batch']           = absint( $settings['order_poll_batch'] );
			$settings['order_max_attempts']         = absint( $settings['order_max_attempts'] );
			$settings['reconcile_interval']         = absint( $settings['reconcile_interval'] );
			$settings['order_retention_months']     = absint( $settings['order_retention_months'] );

			return $settings;
		}

		/**
		 * Read settings suitable for display (secrets masked).
		 *
		 * @return array
		 */
		public static function get_display() {
			$settings = self::get();
			foreach ( self::SECRET_KEYS as $secret_key ) {
				$settings[ $secret_key ] = '' !== $settings[ $secret_key ] ? self::MASK : '';
			}
			return $settings;
		}

		/**
		 * Read one setting value.
		 *
		 * @param string $key     Setting key.
		 * @param mixed  $fallback Fallback value.
		 * @return mixed
		 */
		public static function value( $key, $fallback = null ) {
			$settings = self::get();
			if ( array_key_exists( $key, $settings ) ) {
				return $settings[ $key ];
			}
			return $fallback;
		}

		/**
		 * Read one decrypted secret.
		 *
		 * @param string $key Secret key.
		 * @return string
		 */
		public static function get_secret( $key ) {
			if ( ! in_array( $key, self::SECRET_KEYS, true ) ) {
				return '';
			}
			$settings = self::get();
			return isset( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
		}

		/**
		 * Whether Order Ahead submission is enabled.
		 *
		 * @return bool
		 */
		public static function is_order_ahead_enabled() {
			return (bool) self::value( 'order_ahead_enabled', false );
		}

		/**
		 * Whether OAuth credentials are present enough to request a token.
		 *
		 * @return bool
		 */
		public static function is_oauth_configured() {
			$settings = self::get();
			return ! empty( $settings['oauth_client_id'] ) && '' !== $settings['oauth_client_secret'];
		}

		/**
		 * Whitelist, sanitize and persist settings.
		 *
		 * Secrets submitted blank (or as the mask) keep their existing value.
		 *
		 * @param array $input Raw input keyed by setting name.
		 * @return array Updated masked settings.
		 */
		public static function update( array $input ) {
			$defaults = self::defaults();
			$stored   = get_option( self::OPTION_NAME, array() );
			if ( ! is_array( $stored ) ) {
				$stored = array();
			}
			$new = array_merge( $defaults, $stored );

			$booleans = array( 'order_ahead_enabled', 'oauth_enabled' );
			foreach ( $booleans as $key ) {
				if ( array_key_exists( $key, $input ) && is_scalar( $input[ $key ] ) ) {
					$value       = $input[ $key ];
					$new[ $key ] = ( true === $value || '1' === (string) $value || 'true' === strtolower( (string) $value ) || 'on' === $value );
				}
			}

			$strings = array( 'oauth_client_id', 'oauth_audience', 'store_id', 'location_import_id' );
			foreach ( $strings as $key ) {
				if ( array_key_exists( $key, $input ) && is_scalar( $input[ $key ] ) ) {
					$new[ $key ] = sanitize_text_field( (string) $input[ $key ] );
				}
			}

			if ( array_key_exists( 'oauth_token_url', $input ) && is_scalar( $input['oauth_token_url'] ) ) {
				$url = esc_url_raw( trim( (string) $input['oauth_token_url'] ) );
				if ( '' === $url ) {
					$new['oauth_token_url'] = $defaults['oauth_token_url'];
				} elseif ( 0 === strpos( $url, 'https://' ) ) {
					$new['oauth_token_url'] = $url;
				}
			}

			if ( array_key_exists( 'oauth_token_auth', $input ) && is_scalar( $input['oauth_token_auth'] ) ) {
				$auth = sanitize_key( (string) $input['oauth_token_auth'] );
				if ( in_array( $auth, array( 'body', 'basic' ), true ) ) {
					$new['oauth_token_auth'] = $auth;
				}
			}

			if ( array_key_exists( 'flowhub_product_id_field', $input ) && is_scalar( $input['flowhub_product_id_field'] ) ) {
				$field = sanitize_key( (string) $input['flowhub_product_id_field'] );
				if ( in_array( $field, array( 'product_id', 'variant_id', 'numeric_id' ), true ) ) {
					$new['flowhub_product_id_field'] = $field;
				}
			}

			if ( array_key_exists( 'postback_verification', $input ) && is_scalar( $input['postback_verification'] ) ) {
				$mode = sanitize_key( (string) $input['postback_verification'] );
				if ( in_array( $mode, array( 'hmac', 'token' ), true ) ) {
					$new['postback_verification'] = $mode;
				}
			}

			$ranges = array(
				'postback_tolerance_seconds' => array( 30, 3600, 300 ),
				'order_sync_interval'        => array( 60, 86400, 300 ),
				'order_poll_batch'           => array( 1, 100, 25 ),
				'order_max_attempts'         => array( 1, 20, 5 ),
				'reconcile_interval'         => array( 300, 604800, 86400 ),
				'order_retention_months'     => array( 1, 120, 24 ),
			);
			foreach ( $ranges as $key => $range ) {
				if ( array_key_exists( $key, $input ) && is_scalar( $input[ $key ] ) ) {
					$value = absint( $input[ $key ] );
					if ( $value < $range[0] || $value > $range[1] ) {
						$value = $range[2];
					}
					$new[ $key ] = $value;
				}
			}

			foreach ( self::SECRET_KEYS as $secret_key ) {
				$current_enc = isset( $stored[ $secret_key ] ) ? (string) $stored[ $secret_key ] : '';
				if ( array_key_exists( $secret_key, $input ) && is_scalar( $input[ $secret_key ] ) ) {
					$submitted = trim( (string) $input[ $secret_key ] );
					if ( '' !== $submitted && self::MASK !== $submitted ) {
						$current_enc = self::encrypt_secret( $submitted );
					}
				}
				$new[ $secret_key ] = $current_enc;
			}

			if ( false === get_option( self::OPTION_NAME, false ) ) {
				add_option( self::OPTION_NAME, $new, '', 'no' );
			} else {
				update_option( self::OPTION_NAME, $new, false );
			}

			return self::get_display();
		}

		/**
		 * Encrypt a secret for storage.
		 *
		 * @param string $plain Plaintext secret.
		 * @return string
		 */
		public static function encrypt_secret( $plain ) {
			$plain = (string) $plain;
			if ( '' === $plain ) {
				return '';
			}
			self::load_encryption_helper();
			if ( class_exists( 'WP_MCP_AI_Pro_Remote_Site_Manager' ) ) {
				return (string) WP_MCP_AI_Pro_Remote_Site_Manager::encrypt_value( $plain );
			}
			if ( class_exists( 'WP_MCP_AI_Encryption' ) ) {
				$encrypted = WP_MCP_AI_Encryption::encrypt( $plain );
				if ( false !== $encrypted ) {
					return (string) $encrypted;
				}
			}
			return '';
		}

		/**
		 * Decrypt a stored secret.
		 *
		 * @param string $stored Stored ciphertext.
		 * @return string
		 */
		public static function decrypt_secret( $stored ) {
			$stored = (string) $stored;
			if ( '' === $stored ) {
				return '';
			}
			self::load_encryption_helper();
			if ( class_exists( 'WP_MCP_AI_Pro_Remote_Site_Manager' ) ) {
				return (string) WP_MCP_AI_Pro_Remote_Site_Manager::decrypt_value( $stored );
			}
			if ( class_exists( 'WP_MCP_AI_Encryption' ) ) {
				$decrypted = WP_MCP_AI_Encryption::decrypt( $stored );
				if ( false !== $decrypted ) {
					return (string) $decrypted;
				}
			}
			return '';
		}

		/**
		 * Load the Remote Sites encryption helper on demand.
		 *
		 * @return void
		 */
		protected static function load_encryption_helper() {
			if ( class_exists( 'WP_MCP_AI_Pro_Remote_Site_Manager' ) ) {
				return;
			}
			if ( defined( 'WP_MCP_AI_PRO_PATH' ) ) {
				$file = WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-pro-remote-site-manager.php';
				if ( file_exists( $file ) ) {
					require_once $file;
				}
			}
		}
	}
}
