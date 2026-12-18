<?php
/**
 * Onboarding Pricing, Consent, and Spend Caps.
 *
 * Provides a filterable estimate catalog, an auditable consent record, and
 * threshold alerts backed by the existing cost tracker.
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

if ( ! class_exists( 'WP_MCP_AI_Onboarding_Pricing' ) ) {

	/**
	 * Estimates usage cost and stores onboarding consent.
	 */
	class WP_MCP_AI_Onboarding_Pricing {

		/**
		 * Consent option.
		 */
		const CONSENT_OPTION = 'wp_mcp_ai_onboarding_consent';

		/**
		 * Monthly cap option.
		 */
		const CAP_OPTION = 'wp_mcp_ai_onboarding_cost_cap';

		/**
		 * Alert state option.
		 */
		const ALERT_OPTION = 'wp_mcp_ai_onboarding_cost_alerts';

		/**
		 * Cron hook for alert checks.
		 */
		const ALERT_HOOK = 'wp_mcp_ai_onboarding_cost_alert_check';

		/**
		 * Return the pricing catalog.
		 *
		 * Rates are estimates for planning only and are filterable so a site can
		 * replace them with live provider or cloud rates.
		 *
		 * @return array
		 */
		public static function get_catalog() {
			$defaults = array(
				'version'   => '2026-12-01',
				'currency'  => 'USD',
				'estimated' => true,
				'providers' => array(
					'openai'      => array(
						'label'                    => 'OpenAI',
						'chat_input_per_million'   => 2.50,
						'chat_output_per_million'  => 10.00,
						'embedding_per_million'    => 0.13,
						'image_each'               => 0.04,
						'speech_per_million_chars' => 15.00,
					),
					'anthropic'   => array(
						'label'                    => 'Anthropic',
						'chat_input_per_million'   => 3.00,
						'chat_output_per_million'  => 15.00,
						'embedding_per_million'    => 0.00,
						'image_each'               => 0.00,
						'speech_per_million_chars' => 0.00,
					),
					'gemini'      => array(
						'label'                    => 'Google Gemini',
						'chat_input_per_million'   => 1.25,
						'chat_output_per_million'  => 5.00,
						'embedding_per_million'    => 0.10,
						'image_each'               => 0.03,
						'speech_per_million_chars' => 0.00,
					),
					'huggingface' => array(
						'label'                    => 'Hugging Face',
						'chat_input_per_million'   => 1.00,
						'chat_output_per_million'  => 4.00,
						'embedding_per_million'    => 0.05,
						'image_each'               => 0.02,
						'speech_per_million_chars' => 0.00,
					),
					'nvidia'      => array(
						'label'                    => 'NVIDIA NIM',
						'chat_input_per_million'   => 0.80,
						'chat_output_per_million'  => 3.20,
						'embedding_per_million'    => 0.05,
						'image_each'               => 0.02,
						'speech_per_million_chars' => 0.00,
					),
					'cloudflare'  => array(
						'label'                    => 'Cloudflare',
						'chat_input_per_million'   => 0.50,
						'chat_output_per_million'  => 2.00,
						'embedding_per_million'    => 0.02,
						'image_each'               => 0.01,
						'speech_per_million_chars' => 0.00,
					),
					'ollama'      => array(
						'label'                    => 'Ollama (local)',
						'chat_input_per_million'   => 0.00,
						'chat_output_per_million'  => 0.00,
						'embedding_per_million'    => 0.00,
						'image_each'               => 0.00,
						'speech_per_million_chars' => 0.00,
					),
					'lm_studio'   => array(
						'label'                    => 'LM Studio (local)',
						'chat_input_per_million'   => 0.00,
						'chat_output_per_million'  => 0.00,
						'embedding_per_million'    => 0.00,
						'image_each'               => 0.00,
						'speech_per_million_chars' => 0.00,
					),
					'unsloth'     => array(
						'label'                    => 'Unsloth (local)',
						'chat_input_per_million'   => 0.00,
						'chat_output_per_million'  => 0.00,
						'embedding_per_million'    => 0.00,
						'image_each'               => 0.00,
						'speech_per_million_chars' => 0.00,
					),
					'default'     => array(
						'label'                    => 'Your provider',
						'chat_input_per_million'   => 2.50,
						'chat_output_per_million'  => 10.00,
						'embedding_per_million'    => 0.10,
						'image_each'               => 0.04,
						'speech_per_million_chars' => 15.00,
					),
				),
				'cloud'     => array(
					'pro'      => array(
						'base_monthly'   => 0.00,
						'metered_markup' => 0.00,
					),
					'complete' => array(
						'base_monthly'   => 0.00,
						'metered_markup' => 0.00,
					),
				),
			);

			/**
			 * Filter the onboarding pricing catalog.
			 *
			 * @param array $defaults Pricing catalog.
			 */
			return apply_filters( 'wp_mcp_ai_onboarding_pricing_catalog', $defaults );
		}

		/**
		 * Estimate a blueprint's monthly range.
		 *
		 * @param string $blueprint_id Blueprint id.
		 * @param string $mode         cloud|byok|local.
		 * @param string $provider     Provider slug.
		 * @param string $tier         Cloud tier (pro|complete).
		 * @return array
		 */
		public static function estimate( $blueprint_id, $mode = 'byok', $provider = 'openai', $tier = 'pro' ) {
			$blueprint = WP_MCP_AI_Onboarding_Blueprints::get_blueprint( $blueprint_id );
			$catalog   = self::get_catalog();
			$currency  = isset( $catalog['currency'] ) ? $catalog['currency'] : 'USD';
			$version   = isset( $catalog['version'] ) ? $catalog['version'] : '';

			if ( ! $blueprint || empty( $blueprint['usage'] ) ) {
				return array(
					'low'             => 0.0,
					'typical'         => 0.0,
					'high'            => 0.0,
					'currency'        => $currency,
					'catalog_version' => $version,
					'billing_party'   => 'byok' === $mode ? __( 'Your provider', 'mcp-ai-wpoos' ) : __( 'NV oOS Cloud', 'mcp-ai-wpoos' ),
					'assumptions'     => array(),
					'breakdown'       => array(),
				);
			}

			$rates = isset( $catalog['providers'][ $provider ] ) ? $catalog['providers'][ $provider ] : $catalog['providers']['default'];
			$usage = $blueprint['usage'];

			$chat_messages = isset( $usage['chat_messages_per_month'] ) ? (int) $usage['chat_messages_per_month'] : 0;
			$input_tokens  = isset( $usage['input_tokens_per_message'] ) ? (int) $usage['input_tokens_per_message'] : 0;
			$output_tokens = isset( $usage['output_tokens_per_message'] ) ? (int) $usage['output_tokens_per_message'] : 0;
			$research_runs = isset( $usage['research_runs_per_month'] ) ? (int) $usage['research_runs_per_month'] : 0;

			$chat_cost  = ( ( $chat_messages * $input_tokens ) / 1000000 ) * (float) $rates['chat_input_per_million'];
			$chat_cost += ( ( $chat_messages * $output_tokens ) / 1000000 ) * (float) $rates['chat_output_per_million'];

			$research_cost  = ( ( $research_runs * 6 * 1000 ) / 1000000 ) * (float) $rates['chat_input_per_million'];
			$research_cost += ( ( $research_runs * 6 * 700 ) / 1000000 ) * (float) $rates['chat_output_per_million'];

			$embedding_cost = ( ( (int) $usage['embedding_tokens_per_month'] ) / 1000000 ) * (float) $rates['embedding_per_million'];
			$image_cost     = ( (int) $usage['images_per_month'] ) * (float) $rates['image_each'];
			$speech_cost    = ( ( (int) $usage['speech_characters_per_month'] ) / 1000000 ) * (float) $rates['speech_per_million_chars'];

			$typical = $chat_cost + $research_cost + $embedding_cost + $image_cost + $speech_cost;

			if ( 'cloud' === $mode ) {
				$cloud   = isset( $catalog['cloud'][ $tier ] ) ? $catalog['cloud'][ $tier ] : $catalog['cloud']['pro'];
				$typical = $typical * ( 1 + (float) $cloud['metered_markup'] ) + (float) $cloud['base_monthly'];
			}

			$typical = round( $typical, 2 );
			$low     = round( $typical * 0.5, 2 );
			$high    = round( $typical * 1.5, 2 );

			return array(
				'low'             => $low,
				'typical'         => $typical,
				'high'            => $high,
				'currency'        => $currency,
				'catalog_version' => $version,
				'billing_party'   => 'cloud' === $mode ? __( 'NV oOS Cloud', 'mcp-ai-wpoos' ) : __( 'Your provider', 'mcp-ai-wpoos' ),
				'assumptions'     => array(
					__( 'Estimates assume typical usage for the selected setup.', 'mcp-ai-wpoos' ),
					__( 'Actual cost depends on message length, images, research runs, and provider rates.', 'mcp-ai-wpoos' ),
				),
				'breakdown'       => array(
					'chat'       => round( $chat_cost, 2 ),
					'research'   => round( $research_cost, 2 ),
					'embeddings' => round( $embedding_cost, 2 ),
					'images'     => round( $image_cost, 2 ),
					'speech'     => round( $speech_cost, 2 ),
				),
			);
		}

		/**
		 * Save a consent record.
		 *
		 * @param array $data Consent data.
		 * @return array|WP_Error
		 */
		public static function save_consent( $data ) {
			$data = is_array( $data ) ? $data : array();

			$mode      = isset( $data['mode'] ) ? sanitize_key( $data['mode'] ) : '';
			$provider  = isset( $data['provider'] ) ? sanitize_key( $data['provider'] ) : '';
			$blueprint = isset( $data['blueprint'] ) ? sanitize_key( $data['blueprint'] ) : '';
			$tier      = isset( $data['tier'] ) ? sanitize_key( $data['tier'] ) : '';
			$currency  = isset( $data['currency'] ) ? sanitize_text_field( $data['currency'] ) : 'USD';
			$cap       = isset( $data['cap_monthly'] ) ? (float) $data['cap_monthly'] : 0.0;
			$accepted  = ! empty( $data['accepted'] );

			if ( ! in_array( $mode, array( 'cloud', 'byok', 'local' ), true ) ) {
				return new WP_Error( 'wp_mcp_ai_onboarding_consent_mode', __( 'Choose a connection mode before accepting costs.', 'mcp-ai-wpoos' ) );
			}
			if ( '' === $provider || '' === $blueprint ) {
				return new WP_Error( 'wp_mcp_ai_onboarding_consent_missing', __( 'The setup details are incomplete.', 'mcp-ai-wpoos' ) );
			}
			if ( $cap <= 0 ) {
				return new WP_Error( 'wp_mcp_ai_onboarding_consent_cap', __( 'Set a monthly cap greater than zero.', 'mcp-ai-wpoos' ) );
			}
			if ( ! $accepted ) {
				return new WP_Error( 'wp_mcp_ai_onboarding_consent_required', __( 'Accept the estimated variable cost to continue.', 'mcp-ai-wpoos' ) );
			}

			$record = array(
				'consent_id'            => wp_generate_uuid4(),
				'mode'                  => $mode,
				'provider'              => $provider,
				'tier'                  => $tier,
				'blueprint'             => $blueprint,
				'currency'              => $currency,
				'estimate_low'          => isset( $data['estimate_low'] ) ? (float) $data['estimate_low'] : 0.0,
				'estimate_typical'      => isset( $data['estimate_typical'] ) ? (float) $data['estimate_typical'] : 0.0,
				'estimate_high'         => isset( $data['estimate_high'] ) ? (float) $data['estimate_high'] : 0.0,
				'cap_monthly'           => $cap,
				'catalog_version'       => isset( $data['catalog_version'] ) ? sanitize_text_field( $data['catalog_version'] ) : '',
				'plugin_version'        => defined( 'WP_MCP_AI_VERSION' ) ? WP_MCP_AI_VERSION : '',
				'checkbox_text_version' => '1',
				'accepted_at'           => gmdate( 'c' ),
				'accepted_by'           => get_current_user_id(),
			);

			update_option( self::CONSENT_OPTION, $record, false );
			update_option( self::CAP_OPTION, $cap, false );

			return $record;
		}

		/**
		 * Return the stored consent record.
		 *
		 * @return array
		 */
		public static function get_consent() {
			$consent = get_option( self::CONSENT_OPTION, array() );
			return is_array( $consent ) ? $consent : array();
		}

		/**
		 * Whether a valid consent record exists.
		 *
		 * @return bool
		 */
		public static function has_consent() {
			$consent = self::get_consent();
			return ! empty( $consent['consent_id'] ) && ! empty( $consent['accepted_at'] ) && ! empty( $consent['mode'] );
		}

		/**
		 * Return the monthly cap.
		 *
		 * @return float
		 */
		public static function get_cap() {
			return (float) get_option( self::CAP_OPTION, 0 );
		}

		/**
		 * Convert a monthly cap into an hourly assistant budget.
		 *
		 * @param float $cap Monthly cap.
		 * @return float
		 */
		public static function cap_to_hourly_budget( $cap ) {
			$cap = (float) $cap;
			if ( $cap <= 0 ) {
				return 0.0;
			}

			return round( $cap / 730, 4 );
		}

		/**
		 * Return spend for the current calendar month.
		 *
		 * @return float
		 */
		public static function get_month_spend() {
			if ( ! class_exists( 'WP_MCP_AI_Cost_Tracker' ) ) {
				return 0.0;
			}

			$report = WP_MCP_AI_Cost_Tracker::get_report( null, gmdate( 'Y-m-01' ) );
			$total  = 0.0;

			if ( isset( $report['totals'] ) && is_array( $report['totals'] ) ) {
				foreach ( $report['totals'] as $amount ) {
					$total += (float) $amount;
				}
			}

			return round( $total, 4 );
		}

		/**
		 * Supply the onboarding cap to the cost tracker.
		 *
		 * @param float $cap Existing cap.
		 * @return float
		 */
		public static function filter_monthly_cap( $cap ) {
			$own = self::get_cap();
			return $own > 0 ? $own : (float) $cap;
		}

		/**
		 * Check thresholds and send at most one email per threshold per month.
		 *
		 * @return void
		 */
		public static function check_alerts() {
			$cap = self::get_cap();
			if ( $cap <= 0 || ! self::has_consent() ) {
				return;
			}

			$spend = self::get_month_spend();
			if ( $spend <= 0 ) {
				return;
			}

			$percent = ( $spend / $cap ) * 100;
			$month   = gmdate( 'Y-m' );
			$state   = get_option( self::ALERT_OPTION, array() );
			$state   = is_array( $state ) && isset( $state['month'] ) && $month === $state['month'] ? $state : array(
				'month' => $month,
				'sent'  => array(),
			);
			$sent    = isset( $state['sent'] ) && is_array( $state['sent'] ) ? $state['sent'] : array();

			foreach ( array( 50, 80, 100 ) as $threshold ) {
				if ( $percent < $threshold || in_array( $threshold, $sent, true ) ) {
					continue;
				}

				$subject = sprintf(
					/* translators: %d: threshold percentage */
					__( 'NV oOS usage alert: %d%% of your monthly cap', 'mcp-ai-wpoos' ),
					$threshold
				);

				$message = sprintf(
					/* translators: 1: spend, 2: cap, 3: threshold */
					__( "Your estimated spend this month is $%1\$s of your $%2\$s cap (%3\$d%%).\n\nReview usage and adjust the cap in NV oOS → Settings → Usage.", 'mcp-ai-wpoos' ),
					number_format_i18n( $spend, 2 ),
					number_format_i18n( $cap, 2 ),
					$threshold
				);

				wp_mail( get_option( 'admin_email' ), $subject, $message );
				$sent[] = $threshold;
			}

			$state['sent'] = $sent;
			update_option( self::ALERT_OPTION, $state, false );
		}

		/**
		 * Ensure the daily alert check is scheduled.
		 *
		 * @return void
		 */
		public static function schedule_alerts() {
			if ( ! wp_next_scheduled( self::ALERT_HOOK ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::ALERT_HOOK );
			}
		}
	}
}
