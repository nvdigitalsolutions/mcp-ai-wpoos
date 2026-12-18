<?php
/**
 * NV oOS Docs Hub — AI assistant settings, secret storage and readiness helpers.
 *
 * The assistant is opt-in and off by default. The API key is stored in its own
 * autoload-off option (`nvoos_docs_hub_assistant_key`) or supplied through the
 * `NVOOS_DOCS_HUB_ASSISTANT_KEY` constant; it is never localized to JavaScript
 * and never echoed back to the browser.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.11.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Assistant settings helper.
 *
 * @since 0.11.0
 */
class NV_oOS_Docs_Hub_Assistant_Settings {

	/**
	 * Option name for the API key (autoload off).
	 *
	 * @var string
	 */
	const KEY_OPTION = 'nvoos_docs_hub_assistant_key';

	/**
	 * Constant that can override the stored API key.
	 *
	 * @var string
	 */
	const KEY_CONSTANT = 'NVOOS_DOCS_HUB_ASSISTANT_KEY';

	/**
	 * Allowed assistant modes.
	 *
	 * @var string[]
	 */
	const MODES = array( 'off', 'nvoos', 'byok' );

	/**
	 * Allowed BYO providers.
	 *
	 * @var string[]
	 */
	const PROVIDERS = array( 'openai_compat', 'anthropic', 'gemini', 'ollama' );

	/**
	 * Maximum starter questions.
	 *
	 * @var int
	 */
	const MAX_STARTERS = 6;

	/**
	 * Maximum length of one starter question.
	 *
	 * @var int
	 */
	const MAX_STARTER_LENGTH = 160;

	/**
	 * Maximum API key length.
	 *
	 * @var int
	 */
	const MAX_KEY_LENGTH = 500;

	/**
	 * Read the merged plugin settings.
	 *
	 * @since 0.11.0
	 *
	 * @return array
	 */
	public static function get_settings() {
		return NV_oOS_Docs_Hub_Plugin::get_settings();
	}

	/**
	 * Whether the NV oOS base plugin exposes the language model router.
	 *
	 * @since 0.11.0
	 *
	 * @return bool
	 */
	public static function is_nvoos_available() {
		$base_active = defined( 'WP_MCP_AI_VERSION' ) || ( function_exists( 'nvoos_docs_hub_is_base_active' ) && nvoos_docs_hub_is_base_active() );
		$available   = $base_active
			&& class_exists( 'WP_MCP_AI_Language_Model_Router' )
			&& function_exists( 'wp_mcp_ai_get_language_model_router' );

		/**
		 * Filter whether the NV oOS provider mode is available.
		 *
		 * @since 0.11.0
		 *
		 * @param bool $available Whether the base plugin router can be used.
		 */
		return (bool) apply_filters( 'nvoos_docs_hub_assistant_nvoos_available', $available );
	}

	/**
	 * Effective assistant mode (invalid or unavailable `nvoos` falls back to off).
	 *
	 * @since 0.11.0
	 *
	 * @param array|null $settings Optional settings array.
	 * @return string off|nvoos|byok
	 */
	public static function get_mode( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : self::get_settings();
		$mode     = isset( $settings['assistant_mode'] ) ? sanitize_key( (string) $settings['assistant_mode'] ) : 'off';
		if ( ! in_array( $mode, self::MODES, true ) ) {
			return 'off';
		}
		if ( 'nvoos' === $mode && ! self::is_nvoos_available() ) {
			return 'off';
		}
		return $mode;
	}

	/**
	 * Effective BYO provider id.
	 *
	 * @since 0.11.0
	 *
	 * @param array|null $settings Optional settings array.
	 * @return string
	 */
	public static function get_provider_id( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : self::get_settings();
		$provider = isset( $settings['assistant_provider'] ) ? sanitize_key( (string) $settings['assistant_provider'] ) : 'openai_compat';
		return in_array( $provider, self::PROVIDERS, true ) ? $provider : 'openai_compat';
	}

	/**
	 * Whether a BYO provider requires an API key.
	 *
	 * @since 0.11.0
	 *
	 * @param string $provider Provider id.
	 * @return bool
	 */
	public static function provider_needs_key( $provider ) {
		return 'ollama' !== $provider;
	}

	/**
	 * Default model for a provider.
	 *
	 * @since 0.11.0
	 *
	 * @param string $provider Provider id.
	 * @return string
	 */
	public static function default_model( $provider ) {
		$defaults = array(
			'openai_compat' => 'gpt-4o-mini',
			'anthropic'     => 'claude-3-5-haiku-latest',
			'gemini'        => 'gemini-2.0-flash',
			'ollama'        => 'llama3.2:3b',
			'nvoos'         => '',
		);
		return isset( $defaults[ $provider ] ) ? $defaults[ $provider ] : '';
	}

	/**
	 * Resolved model for a provider (configured value or provider default).
	 *
	 * @since 0.11.0
	 *
	 * @param string     $provider Provider id.
	 * @param array|null $settings Optional settings array.
	 * @return string
	 */
	public static function get_model( $provider = '', $settings = null ) {
		$settings = is_array( $settings ) ? $settings : self::get_settings();
		$provider = '' !== (string) $provider ? (string) $provider : self::get_provider_id( $settings );
		$model    = isset( $settings['assistant_model'] ) ? trim( sanitize_text_field( (string) $settings['assistant_model'] ) ) : '';
		if ( '' !== $model ) {
			return $model;
		}
		return self::default_model( $provider );
	}

	/**
	 * Default base URL for a provider.
	 *
	 * @since 0.11.0
	 *
	 * @param string $provider Provider id.
	 * @return string
	 */
	public static function default_base_url( $provider ) {
		$defaults = array(
			'openai_compat' => 'https://api.openai.com/v1',
			'anthropic'     => 'https://api.anthropic.com/v1',
			'gemini'        => 'https://generativelanguage.googleapis.com/v1beta',
			'ollama'        => 'http://127.0.0.1:11434',
		);
		return isset( $defaults[ $provider ] ) ? $defaults[ $provider ] : '';
	}

	/**
	 * Resolved base URL for a provider.
	 *
	 * @since 0.11.0
	 *
	 * @param string     $provider Provider id.
	 * @param array|null $settings Optional settings array.
	 * @return string
	 */
	public static function get_base_url( $provider = '', $settings = null ) {
		$settings = is_array( $settings ) ? $settings : self::get_settings();
		$provider = '' !== (string) $provider ? (string) $provider : self::get_provider_id( $settings );
		$base     = isset( $settings['assistant_base_url'] ) ? trim( (string) $settings['assistant_base_url'] ) : '';
		if ( '' !== $base ) {
			return untrailingslashit( $base );
		}
		return self::default_base_url( $provider );
	}

	/**
	 * Read the configured API key (constant override wins).
	 *
	 * @since 0.11.0
	 *
	 * @return string Empty string when no key is configured.
	 */
	public static function get_api_key() {
		if ( defined( self::KEY_CONSTANT ) ) {
			$constant = constant( self::KEY_CONSTANT );
			if ( is_string( $constant ) && '' !== trim( $constant ) ) {
				return trim( $constant );
			}
		}
		$stored = get_option( self::KEY_OPTION, '' );
		return is_string( $stored ) ? $stored : '';
	}

	/**
	 * Whether an API key is configured (option or constant).
	 *
	 * @since 0.11.0
	 *
	 * @return bool
	 */
	public static function has_api_key() {
		return '' !== self::get_api_key();
	}

	/**
	 * Where the active key comes from.
	 *
	 * @since 0.11.0
	 *
	 * @return string constant|option|none
	 */
	public static function get_api_key_source() {
		if ( defined( self::KEY_CONSTANT ) ) {
			$constant = constant( self::KEY_CONSTANT );
			if ( is_string( $constant ) && '' !== trim( $constant ) ) {
				return 'constant';
			}
		}
		return '' !== self::get_api_key() ? 'option' : 'none';
	}

	/**
	 * Persist the API key in the autoload-off option.
	 *
	 * @since 0.11.0
	 *
	 * @param string $key Raw key (already sanitized).
	 * @return void
	 */
	public static function save_api_key( $key ) {
		$key = self::sanitize_api_key( $key );
		if ( '' === $key ) {
			self::clear_api_key();
			return;
		}
		// The third argument forces autoload off, so the secret is never
		// bundled into the alloptions cache.
		update_option( self::KEY_OPTION, $key, false );
	}

	/**
	 * Remove the stored API key.
	 *
	 * @since 0.11.0
	 *
	 * @return void
	 */
	public static function clear_api_key() {
		delete_option( self::KEY_OPTION );
	}

	/**
	 * Sanitize an API key value.
	 *
	 * @since 0.11.0
	 *
	 * @param string $key Raw key.
	 * @return string
	 */
	public static function sanitize_api_key( $key ) {
		$key = is_scalar( $key ) ? (string) $key : '';
		$key = preg_replace( '/[\x00-\x20\x7F]+/', '', $key );
		$key = trim( (string) $key );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $key, 0, self::MAX_KEY_LENGTH );
		}
		return substr( $key, 0, self::MAX_KEY_LENGTH );
	}

	/**
	 * Mask a key for display (last four characters only).
	 *
	 * @since 0.11.0
	 *
	 * @param string $key Key value.
	 * @return string
	 */
	public static function mask_key( $key ) {
		$key = (string) $key;
		if ( '' === $key ) {
			return '';
		}
		$tail = strlen( $key ) > 4 ? substr( $key, -4 ) : '';
		return '••••' . $tail;
	}

	/**
	 * Sanitize a provider base URL.
	 *
	 * HTTPS is required except for loopback hosts (localhost, 127.0.0.1, ::1)
	 * which may use plain HTTP for locally hosted models.
	 *
	 * @since 0.11.0
	 *
	 * @param string $value    Raw URL.
	 * @param string $provider Provider id (unused beyond documentation; loopback allowed for all).
	 * @return string Valid URL or ''.
	 */
	public static function sanitize_base_url( $value, $provider = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Reserved for provider-aware URL rules.
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		$clean = esc_url_raw( $value, array( 'http', 'https' ) );
		if ( '' === $clean ) {
			return '';
		}
		$parts = wp_parse_url( $clean );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) {
			return '';
		}
		$scheme = strtolower( (string) $parts['scheme'] );
		$host   = strtolower( (string) $parts['host'] );
		if ( ! in_array( $host, array( 'localhost', '127.0.0.1', '::1', '[::1]' ), true ) && 'https' !== $scheme ) {
			return '';
		}
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}
		return untrailingslashit( $clean );
	}

	/**
	 * Sanitize a public http(s) URL (support URL etc.).
	 *
	 * @since 0.11.0
	 *
	 * @param string $value Raw URL.
	 * @return string
	 */
	public static function sanitize_url( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		$clean = esc_url_raw( $value, array( 'http', 'https' ) );
		if ( '' === $clean ) {
			return '';
		}
		$scheme = wp_parse_url( $clean, PHP_URL_SCHEME );
		return in_array( strtolower( (string) $scheme ), array( 'http', 'https' ), true ) ? $clean : '';
	}

	/**
	 * Sanitize the newline-separated starter questions list.
	 *
	 * @since 0.11.0
	 *
	 * @param string $text Raw textarea value.
	 * @return string Canonical newline list (max 6 lines, 160 chars each).
	 */
	public static function sanitize_starters( $text ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $text );
		$out   = array();
		foreach ( is_array( $lines ) ? $lines : array() as $line ) {
			$line = trim( sanitize_text_field( (string) $line ) );
			if ( '' === $line ) {
				continue;
			}
			if ( function_exists( 'mb_substr' ) ) {
				$line = mb_substr( $line, 0, self::MAX_STARTER_LENGTH );
			} else {
				$line = substr( $line, 0, self::MAX_STARTER_LENGTH );
			}
			$out[] = $line;
			if ( count( $out ) >= self::MAX_STARTERS ) {
				break;
			}
		}
		return implode( "\n", $out );
	}

	/**
	 * Starter questions as an array.
	 *
	 * @since 0.11.0
	 *
	 * @param array|null $settings Optional settings array.
	 * @return string[]
	 */
	public static function get_starters( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : self::get_settings();
		$raw      = isset( $settings['assistant_starter_questions'] ) ? (string) $settings['assistant_starter_questions'] : '';
		if ( '' === trim( $raw ) ) {
			return array();
		}
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		$out   = array();
		foreach ( is_array( $lines ) ? $lines : array() as $line ) {
			$line = trim( (string) $line );
			if ( '' !== $line ) {
				$out[] = $line;
			}
			if ( count( $out ) >= self::MAX_STARTERS ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Support routing shown for refusals.
	 *
	 * @since 0.11.0
	 *
	 * @param array|null $settings Optional settings array.
	 * @return array{email:string,url:string}
	 */
	public static function get_support( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : self::get_settings();
		$email    = isset( $settings['assistant_support_email'] ) ? sanitize_email( (string) $settings['assistant_support_email'] ) : '';
		$url      = isset( $settings['assistant_support_url'] ) ? self::sanitize_url( (string) $settings['assistant_support_url'] ) : '';
		return array(
			'email' => is_email( $email ) ? $email : '',
			'url'   => $url,
		);
	}

	/**
	 * Whether the assistant is configured and ready to answer.
	 *
	 * @since 0.11.0
	 *
	 * @param array|null $settings Optional settings array.
	 * @return bool
	 */
	public static function is_ready( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : self::get_settings();
		$mode     = self::get_mode( $settings );
		if ( 'off' === $mode ) {
			return false;
		}
		if ( 'nvoos' === $mode ) {
			return self::is_nvoos_available();
		}
		$provider = self::get_provider_id( $settings );
		if ( self::provider_needs_key( $provider ) && ! self::has_api_key() ) {
			return false;
		}
		return true;
	}

	/**
	 * Whether the assistant is enabled and ready.
	 *
	 * @since 0.11.0
	 *
	 * @param array|null $settings Optional settings array.
	 * @return bool
	 */
	public static function is_enabled( $settings = null ) {
		return self::is_ready( $settings );
	}

	/**
	 * Sanitize all assistant fields submitted from the settings form.
	 *
	 * Handles the side effect of saving/clearing the API key in its separate
	 * option; the key is never returned in the settings array.
	 *
	 * @since 0.11.0
	 *
	 * @param array $input Raw settings input.
	 * @return array Sanitized assistant settings subset.
	 */
	public static function sanitize_fields( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = array();

		$raw_mode = isset( $input['assistant_mode'] ) ? sanitize_key( (string) $input['assistant_mode'] ) : 'off';
		$mode     = in_array( $raw_mode, self::MODES, true ) ? $raw_mode : 'off';
		if ( 'nvoos' === $mode && ! self::is_nvoos_available() ) {
			$mode = 'off';
			add_settings_error(
				'nvoos_docs_hub_settings_group',
				'nvoos_docs_hub_assistant_nvoos_unavailable',
				__( 'The "NV oOS" assistant mode requires the NV oOS base plugin to be active and expose its language model router. The assistant was left off.', 'nvoos-docs-hub' ),
				'warning'
			);
		}
		$out['assistant_mode'] = $mode;

		$raw_provider              = isset( $input['assistant_provider'] ) ? sanitize_key( (string) $input['assistant_provider'] ) : 'openai_compat';
		$out['assistant_provider'] = in_array( $raw_provider, self::PROVIDERS, true ) ? $raw_provider : 'openai_compat';

		$model                  = isset( $input['assistant_model'] ) ? sanitize_text_field( (string) $input['assistant_model'] ) : '';
		$model                  = function_exists( 'mb_substr' ) ? mb_substr( trim( $model ), 0, 200 ) : substr( trim( $model ), 0, 200 );
		$out['assistant_model'] = $model;

		$raw_base = isset( $input['assistant_base_url'] ) ? trim( (string) $input['assistant_base_url'] ) : '';
		$base     = self::sanitize_base_url( $raw_base, $out['assistant_provider'] );
		if ( '' !== $raw_base && '' === $base ) {
			add_settings_error(
				'nvoos_docs_hub_settings_group',
				'nvoos_docs_hub_assistant_invalid_base_url',
				__( 'The assistant base URL was rejected. Use an https:// URL (plain http:// is only allowed for localhost / 127.0.0.1 / ::1).', 'nvoos-docs-hub' ),
				'warning'
			);
		}
		$out['assistant_base_url'] = $base;

		$out['assistant_starter_questions'] = self::sanitize_starters( isset( $input['assistant_starter_questions'] ) ? (string) $input['assistant_starter_questions'] : '' );

		$email = isset( $input['assistant_support_email'] ) ? sanitize_email( (string) $input['assistant_support_email'] ) : '';
		if ( '' !== trim( (string) ( $input['assistant_support_email'] ?? '' ) ) && ! is_email( $email ) ) {
			add_settings_error(
				'nvoos_docs_hub_settings_group',
				'nvoos_docs_hub_assistant_invalid_support_email',
				__( 'The assistant support email address is not valid and was discarded.', 'nvoos-docs-hub' ),
				'warning'
			);
		}
		$out['assistant_support_email'] = is_email( $email ) ? $email : '';

		$out['assistant_support_url'] = self::sanitize_url( isset( $input['assistant_support_url'] ) ? (string) $input['assistant_support_url'] : '' );

		$max_tokens = isset( $input['assistant_max_tokens'] ) ? absint( $input['assistant_max_tokens'] ) : 700;
		if ( $max_tokens < 100 ) {
			$max_tokens = 700;
		}
		$out['assistant_max_tokens'] = max( 100, min( 2000, $max_tokens ) );

		$daily                              = isset( $input['assistant_daily_request_cap'] ) ? absint( $input['assistant_daily_request_cap'] ) : 0;
		$out['assistant_daily_request_cap'] = max( 0, min( 100000, $daily ) );

		$timeout = isset( $input['assistant_timeout'] ) ? absint( $input['assistant_timeout'] ) : 30;
		if ( $timeout < 5 ) {
			$timeout = 30;
		}
		$out['assistant_timeout'] = max( 5, min( 120, $timeout ) );

		$out['analytics_store_questions'] = ! empty( $input['analytics_store_questions'] );

		// Secret handling: empty input preserves the existing key unless the
		// clear checkbox is ticked. The key never enters the main settings map.
		$clear   = ! empty( $input['assistant_api_key_clear'] );
		$new_key = isset( $input['assistant_api_key'] ) ? self::sanitize_api_key( $input['assistant_api_key'] ) : '';
		if ( $clear ) {
			self::clear_api_key();
		} elseif ( '' !== $new_key ) {
			self::save_api_key( $new_key );
		}

		return $out;
	}
}
