<?php
/**
 * AI Safety Guard — enforces the Security → AI Safety settings on the chat path.
 *
 * Before this class existed, `enable_prompt_injection_detector`,
 * `prompt_injection_sensitivity`, `prompt_injection_mode`, `enable_pii_filter`,
 * `pii_filter_patterns`, `pii_filter_side` and `pii_filter_mode` were declared in
 * the settings UI, validated, scored by `WP_MCP_AI_Security_Posture`, and cited
 * as OWASP A03 / SOC 2 CC6.6 evidence — but nothing in `includes/` read them on
 * the chat path. The keys were only consumed by the Laravel runtime's
 * `InputGuard`, so on WordPress they raised the security score without screening
 * anything. This class closes that gap.
 *
 * Enforcement points (each settings group maps to one seam):
 *
 *   - `wp_mcp_ai_pre_chat_message`    — veto seam. Prompt-injection screening,
 *                                       and PII *block* mode on the request.
 *   - `wp_mcp_ai_chat_messages`       — transform seam. Request-side PII
 *                                       redaction (the veto seam cannot rewrite).
 *   - `wp_mcp_ai_pre_response_render` — transform/veto seam. Response-side PII
 *                                       redaction or block.
 *
 * Industry references:
 *   - OWASP LLM01:2025 Prompt Injection — screening is one layer, not a boundary.
 *   - OWASP LLM02:2025 Sensitive Information Disclosure — scrub PII at ingest.
 *   - OWASP API4:2023 Unrestricted Resource Consumption.
 *   - NIST SP 800-122 — Guide to Protecting the Confidentiality of PII.
 *
 * @package WP_MCP_AI
 * @since   1.2.35
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enforces the AI-safety settings on the WordPress chat path.
 */
class WP_MCP_AI_AI_Safety_Guard {

	/**
	 * Option name holding the plugin settings.
	 */
	const OPTION_NAME = 'wp_mcp_ai_settings';

	/**
	 * Default detector sensitivity when the setting is absent or invalid.
	 */
	const DEFAULT_SENSITIVITY = 'medium';

	/**
	 * Default PII redaction scope when the setting is absent or invalid.
	 *
	 * Request-side is the OWASP LLM02 "scrub at ingest" control and the safe
	 * default. Response-side redaction is data-loss prevention: it cannot
	 * distinguish a visitor's card number from the business's own support
	 * address, so it is opt-in rather than assumed.
	 */
	const DEFAULT_PII_SIDE = 'request';

	/**
	 * Default PII handling when the setting is absent or invalid.
	 */
	const DEFAULT_PII_MODE = 'redact';

	/**
	 * PII categories the filter knows how to redact.
	 */
	const PII_CATEGORIES = array( 'email', 'phone', 'ssn', 'credit_card', 'api_keys' );

	/**
	 * Map of redaction token substring to PII category.
	 *
	 * Kept in step with `WP_MCP_AI_Pii_Filter::default_patterns()`.
	 */
	const TOKEN_CATEGORIES = array(
		'[REDACTED_EMAIL]' => 'email',
		'[REDACTED_PHONE]' => 'phone',
		'[REDACTED_SSN]'   => 'ssn',
		'[REDACTED_CC]'    => 'credit_card',
		'[REDACTED_KEY]'   => 'api_keys',
	);

	/**
	 * Roles whose content is operator-authored config, never scrubbed.
	 */
	const TRUSTED_ROLES = array( 'system', 'developer' );

	/**
	 * Whether the subscribers have been registered.
	 *
	 * @var bool
	 */
	private static $registered = false;

	/**
	 * Hook the guard into the chat pipeline.
	 */
	public static function register() {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;

		// Priority 5 runs before the harness Layer I guardrails (10) and the Pro
		// Jev guardrail (20), so the deterministic check answers first and a
		// configured block never spends a classifier call.
		add_filter( 'wp_mcp_ai_pre_chat_message', array( __CLASS__, 'screen_message' ), 5, 4 );

		// The veto seam above can only allow or refuse; it cannot rewrite the
		// message. Redaction therefore rides the message-transform seam.
		add_filter( 'wp_mcp_ai_chat_messages', array( __CLASS__, 'scrub_request_messages' ), 10, 5 );

		// Response-side handling. Priority 15 runs after the output guardrail (10)
		// so PII is removed last, immediately before render.
		add_filter( 'wp_mcp_ai_pre_response_render', array( __CLASS__, 'scrub_response' ), 15, 3 );
	}

	/**
	 * Reset the registration guard (test helper).
	 */
	public static function reset_for_tests() {
		self::$registered = false;
		remove_filter( 'wp_mcp_ai_pre_chat_message', array( __CLASS__, 'screen_message' ), 5 );
		remove_filter( 'wp_mcp_ai_chat_messages', array( __CLASS__, 'scrub_request_messages' ), 10 );
		remove_filter( 'wp_mcp_ai_pre_response_render', array( __CLASS__, 'scrub_response' ), 15 );
	}

	/**
	 * Screen an incoming chat message for prompt injection, and block when the
	 * PII filter is configured to refuse rather than redact.
	 *
	 * @param array|WP_Error|null $result       Existing filter value (null = proceed).
	 * @param string              $message      Last user message.
	 * @param int                 $assistant_id Assistant post ID.
	 * @param array               $context      Surface context.
	 * @return array|WP_Error|null WP_Error to block, otherwise the incoming value.
	 */
	public static function screen_message( $result, $message, $assistant_id = 0, $context = array() ) {
		// $context is reserved for surface-specific behaviour.
		unset( $context );

		// An earlier layer already vetoed — never override a block.
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$settings = self::get_settings();
		if ( ! self::guard_enabled() ) {
			return $result;
		}

		$message = (string) $message;

		$injection = self::screen_injection( $message, (int) $assistant_id, $settings );
		if ( is_wp_error( $injection ) ) {
			return $injection;
		}

		$pii = self::screen_pii_block( $message, $settings );
		if ( is_wp_error( $pii ) ) {
			return $pii;
		}

		return $result;
	}

	/**
	 * Run the prompt-injection detector and honour the configured action.
	 *
	 * @param string $message      Message text.
	 * @param int    $assistant_id Assistant post ID.
	 * @param array  $settings     Plugin settings.
	 * @return WP_Error|null WP_Error when the configured action is `block`.
	 */
	protected static function screen_injection( $message, $assistant_id, array $settings ) {
		if ( empty( $settings['enable_prompt_injection_detector'] ) ) {
			return null;
		}

		if ( '' === trim( $message ) ) {
			return null;
		}

		if ( ! class_exists( 'WP_MCP_AI_Guardrails' ) ) {
			return null;
		}

		$sensitivity = self::resolve_injection_sensitivity( $settings );
		$analysis    = WP_MCP_AI_Guardrails::analyze_message( $message, $sensitivity );

		if ( ! is_array( $analysis ) || ! isset( $analysis['result'] ) ) {
			return null;
		}

		if ( WP_MCP_AI_Guardrails::RESULT_SAFE === $analysis['result'] ) {
			return null;
		}

		$mode = self::resolve_injection_mode( $settings );

		/**
		 * The detection payload is the first argument so the OTel span exporter
		 * (`on_injection_detected( $detection_result, $text, $assistant_id )`)
		 * receives the shape it reads: severity, family, tier and block.
		 *
		 * @param array  $detection_result Finding plus the action taken.
		 * @param string $text             Scanned text. Listeners must not persist it.
		 * @param int    $assistant_id     Assistant post ID.
		 */
		do_action(
			'wp_mcp_ai_prompt_injection_detected',
			array_merge(
				$analysis,
				array(
					'mode'        => $mode,
					'sensitivity' => $sensitivity,
					'block'       => 'block' === $mode,
				)
			),
			$message,
			$assistant_id
		);

		// Metadata only — never persist the offending prompt.
		if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
			WP_MCP_AI_Logger::log_event(
				'prompt_injection_detected',
				sprintf(
					'Prompt-injection pattern detected (%1$s, %2$s) and %3$s.',
					isset( $analysis['family'] ) ? (string) $analysis['family'] : 'unknown',
					isset( $analysis['severity'] ) ? (string) $analysis['severity'] : 'unknown',
					'block' === $mode ? 'blocked' : 'flagged'
				),
				array(
					'assistant_id' => $assistant_id,
					'family'       => isset( $analysis['family'] ) ? (string) $analysis['family'] : 'unknown',
					'severity'     => isset( $analysis['severity'] ) ? (string) $analysis['severity'] : 'unknown',
					'sensitivity'  => $sensitivity,
					'blocked'      => 'block' === $mode,
					'status'       => isset( $analysis['result'] ) ? (string) $analysis['result'] : 'unknown',
				)
			);
		}

		if ( 'log' === $mode ) {
			return null;
		}

		if ( 'block' !== $mode ) {
			return null;
		}

		return new WP_Error(
			'wp_mcp_ai_prompt_injection_blocked',
			__( 'This message was refused because it looked like an attempt to override the assistant\'s instructions. Please rephrase and try again.', 'mcp-ai-wpoos' ),
			array(
				'status'   => 403,
				'analysis' => $analysis,
			)
		);
	}

	/**
	 * Block a request that carries PII when the filter is set to `block`.
	 *
	 * Only the last user message is visible at this seam. Redaction (the default)
	 * is handled by {@see scrub_request_messages()}, which sees the whole list.
	 *
	 * @param string $message  Message text.
	 * @param array  $settings Plugin settings.
	 * @return WP_Error|null
	 */
	protected static function screen_pii_block( $message, array $settings ) {
		if ( empty( $settings['enable_pii_filter'] ) ) {
			return null;
		}

		if ( 'block' !== self::resolve_pii_mode( $settings ) ) {
			return null;
		}

		if ( ! in_array( self::resolve_pii_side( $settings ), array( 'request', 'both' ), true ) ) {
			return null;
		}

		if ( '' === trim( $message ) ) {
			return null;
		}

		$scrubbed = self::scrub( $message, self::resolve_pii_categories( $settings ) );
		if ( ! is_array( $scrubbed ) || empty( $scrubbed['redactions'] ) ) {
			return null;
		}

		return new WP_Error(
			'wp_mcp_ai_pii_blocked',
			__( 'This message appears to contain personal or secret data, which this site is not configured to send to a model. Please remove it and try again.', 'mcp-ai-wpoos' ),
			array(
				'status'     => 422,
				'redactions' => (int) $scrubbed['redactions'],
			)
		);
	}

	/**
	 * Redact PII from the message list before it reaches the model.
	 *
	 * @param array           $messages         Chat messages.
	 * @param array           $assistant_config Assistant configuration.
	 * @param WP_REST_Request $request          REST request.
	 * @param int             $user_id          Current user ID.
	 * @param string          $session_key      Transcript session key.
	 * @return array
	 */
	public static function scrub_request_messages( $messages, $assistant_config = array(), $request = null, $user_id = 0, $session_key = '' ) {
		unset( $assistant_config, $request, $user_id, $session_key );

		if ( ! is_array( $messages ) ) {
			return $messages;
		}

		$settings = self::get_settings();
		if ( ! self::guard_enabled() ) {
			return $messages;
		}

		if ( empty( $settings['enable_pii_filter'] ) ) {
			return $messages;
		}

		if ( 'redact' !== self::resolve_pii_mode( $settings ) ) {
			// Block mode is enforced at the veto seam.
			return $messages;
		}

		if ( ! in_array( self::resolve_pii_side( $settings ), array( 'request', 'both' ), true ) ) {
			return $messages;
		}

		$categories = self::resolve_pii_categories( $settings );

		foreach ( $messages as $index => $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$role = isset( $entry['role'] ) ? (string) $entry['role'] : '';
			if ( in_array( $role, self::TRUSTED_ROLES, true ) ) {
				continue;
			}

			if ( ! isset( $entry['content'] ) || ! is_string( $entry['content'] ) || '' === $entry['content'] ) {
				continue;
			}

			$scrubbed = self::scrub( $entry['content'], $categories );
			if ( is_array( $scrubbed ) && isset( $scrubbed['text'] ) ) {
				$messages[ $index ]['content'] = $scrubbed['text'];
			}
		}

		return $messages;
	}

	/**
	 * Redact or block PII in a model response before it is rendered.
	 *
	 * @param string $content      Response content.
	 * @param int    $assistant_id Assistant post ID.
	 * @param array  $context      Render context.
	 * @return string|WP_Error
	 */
	public static function scrub_response( $content, $assistant_id = 0, $context = array() ) {
		unset( $assistant_id, $context );

		if ( ! is_string( $content ) || '' === $content ) {
			return $content;
		}

		$settings = self::get_settings();
		if ( ! self::guard_enabled() ) {
			return $content;
		}

		if ( empty( $settings['enable_pii_filter'] ) ) {
			return $content;
		}

		if ( ! in_array( self::resolve_pii_side( $settings ), array( 'response', 'both' ), true ) ) {
			return $content;
		}

		$mode     = self::resolve_pii_mode( $settings );
		$scrubbed = self::scrub( $content, self::resolve_pii_categories( $settings ) );

		if ( ! is_array( $scrubbed ) || empty( $scrubbed['redactions'] ) ) {
			return $content;
		}

		if ( 'block' === $mode ) {
			return new WP_Error(
				'wp_mcp_ai_pii_response_blocked',
				__( 'The response was withheld because it contained personal or secret data.', 'mcp-ai-wpoos' ),
				array(
					'status'     => 422,
					'redactions' => (int) $scrubbed['redactions'],
				)
			);
		}

		return isset( $scrubbed['text'] ) ? (string) $scrubbed['text'] : $content;
	}

	/**
	 * Scrub a string using only the enabled PII categories.
	 *
	 * `WP_MCP_AI_Pii_Filter::scrub()` applies every pattern and exposes no
	 * category parameter, so the category selection is applied through its
	 * documented `wp_mcp_ai_pii_filter_patterns` extension point, scoped to this
	 * call and removed immediately afterwards.
	 *
	 * @param string $text       Input text.
	 * @param array  $categories Enabled categories.
	 * @return array{text:string,redactions:int}
	 */
	protected static function scrub( $text, array $categories ) {
		$text = (string) $text;

		if ( ! class_exists( 'WP_MCP_AI_Pii_Filter' ) ) {
			return array(
				'text'       => $text,
				'redactions' => 0,
			);
		}

		if ( empty( $categories ) ) {
			$categories = self::PII_CATEGORIES;
		}

		// Every category enabled — leave third-party patterns untouched.
		if ( count( array_intersect( $categories, self::PII_CATEGORIES ) ) === count( self::PII_CATEGORIES ) ) {
			$result = WP_MCP_AI_Pii_Filter::scrub( $text );
			return self::normalise_scrub_result( $result, $text );
		}

		$filter = static function ( $patterns ) use ( $categories ) {
			return self::filter_patterns_by_category( $patterns, $categories );
		};

		add_filter( 'wp_mcp_ai_pii_filter_patterns', $filter );
		$result = WP_MCP_AI_Pii_Filter::scrub( $text );
		remove_filter( 'wp_mcp_ai_pii_filter_patterns', $filter );

		return self::normalise_scrub_result( $result, $text );
	}

	/**
	 * Drop patterns whose token maps to a disabled category.
	 *
	 * Patterns carrying an unknown token (third-party additions) are preserved:
	 * an operator selecting categories is not asking us to disable extensions.
	 *
	 * @param array $patterns   Pattern list of [ regex, replacement token ].
	 * @param array $categories Enabled categories.
	 * @return array
	 */
	public static function filter_patterns_by_category( $patterns, array $categories ) {
		if ( ! is_array( $patterns ) ) {
			return array();
		}

		$filtered = array();

		foreach ( $patterns as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry[1] ) ) {
				$filtered[] = $entry;
				continue;
			}

			$token    = (string) $entry[1];
			$category = '';

			foreach ( self::TOKEN_CATEGORIES as $marker => $mapped ) {
				if ( false !== strpos( $token, $marker ) ) {
					$category = $mapped;
					break;
				}
			}

			if ( '' === $category || in_array( $category, $categories, true ) ) {
				$filtered[] = $entry;
			}
		}

		return $filtered;
	}

	/**
	 * Normalise a scrub result into a predictable shape.
	 *
	 * @param mixed  $result Raw result.
	 * @param string $text   Original text.
	 * @return array{text:string,redactions:int}
	 */
	protected static function normalise_scrub_result( $result, $text ) {
		if ( is_array( $result ) && isset( $result['text'] ) ) {
			return array(
				'text'       => (string) $result['text'],
				'redactions' => isset( $result['redactions'] ) ? (int) $result['redactions'] : 0,
			);
		}

		return array(
			'text'       => (string) $text,
			'redactions' => 0,
		);
	}

	/**
	 * Whether the guard should run at all.
	 *
	 * @return bool
	 */
	protected static function guard_enabled() {
		/**
		 * Filters whether the AI-safety guard enforces its settings.
		 *
		 * Each setting must also be switched on. This filter is an escape hatch for
		 * a site that needs to bypass enforcement entirely (a migration, a staging
		 * import, or a support incident).
		 *
		 * @param bool $enabled Whether to enforce. Default true.
		 */
		return (bool) apply_filters( 'wp_mcp_ai_ai_safety_guard_enabled', true );
	}

	/**
	 * Load the plugin settings.
	 *
	 * @return array
	 */
	protected static function get_settings() {
		if ( class_exists( 'WP_MCP_AI_Admin_Settings' ) ) {
			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			return is_array( $settings ) ? $settings : array();
		}

		$settings = get_option( self::OPTION_NAME, array() );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Resolve the detector sensitivity.
	 *
	 * @param array $settings Plugin settings.
	 * @return string
	 */
	protected static function resolve_injection_sensitivity( array $settings ) {
		$value = isset( $settings['prompt_injection_sensitivity'] ) ? (string) $settings['prompt_injection_sensitivity'] : '';

		return in_array( $value, array( 'low', 'medium', 'high' ), true ) ? $value : self::DEFAULT_SENSITIVITY;
	}

	/**
	 * Resolve the action taken on a positive detection.
	 *
	 * @param array $settings Plugin settings.
	 * @return string `flag` or `block`.
	 */
	protected static function resolve_injection_mode( array $settings ) {
		$value = isset( $settings['prompt_injection_mode'] ) ? (string) $settings['prompt_injection_mode'] : '';

		return 'block' === $value ? 'block' : 'flag';
	}

	/**
	 * Resolve which side of the conversation the PII filter applies to.
	 *
	 * @param array $settings Plugin settings.
	 * @return string `request`, `response` or `both`.
	 */
	protected static function resolve_pii_side( array $settings ) {
		$value = isset( $settings['pii_filter_side'] ) ? (string) $settings['pii_filter_side'] : '';

		return in_array( $value, array( 'request', 'response', 'both' ), true ) ? $value : self::DEFAULT_PII_SIDE;
	}

	/**
	 * Resolve the PII action.
	 *
	 * @param array $settings Plugin settings.
	 * @return string `redact` or `block`.
	 */
	protected static function resolve_pii_mode( array $settings ) {
		$value = isset( $settings['pii_filter_mode'] ) ? (string) $settings['pii_filter_mode'] : '';

		return 'block' === $value ? 'block' : self::DEFAULT_PII_MODE;
	}

	/**
	 * Resolve the enabled PII categories.
	 *
	 * An empty or absent selection means "all", matching the settings UI copy.
	 *
	 * @param array $settings Plugin settings.
	 * @return array
	 */
	protected static function resolve_pii_categories( array $settings ) {
		$raw = isset( $settings['pii_filter_patterns'] ) ? $settings['pii_filter_patterns'] : array();

		if ( is_string( $raw ) ) {
			$raw = array_map( 'trim', explode( ',', $raw ) );
		}

		if ( ! is_array( $raw ) || empty( $raw ) ) {
			return self::PII_CATEGORIES;
		}

		$categories = array();
		foreach ( $raw as $category ) {
			$category = sanitize_key( (string) $category );
			if ( in_array( $category, self::PII_CATEGORIES, true ) ) {
				$categories[] = $category;
			}
		}

		return empty( $categories ) ? self::PII_CATEGORIES : array_values( array_unique( $categories ) );
	}
}
