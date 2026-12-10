<?php
/**
 * Send Lead SMS — outbound SMS via Twilio or notify.lk with TCPA consent gate.
 *
 * Supports two SMS providers, selected via the CRM integrations settings:
 *   - Twilio (default): Uses Twilio Programmable SMS REST API.
 *   - notify.lk: Uses notify.lk REST API (Sri Lanka SMS gateway).
 *
 * @package WP_MCP_AI_Pro
 * @since 2.3.0
 * @since 2.4.0 Wired to real Twilio and notify.lk APIs; stub removed.
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Send Lead SMS — outbound SMS via Twilio or notify.lk.
 *
 * @package WP_MCP_AI_Pro
 * @since 2.3.0
 * @since 2.4.0 Wired to real Twilio and notify.lk APIs; stub removed.
 */
class WP_MCP_AI_Tool_Send_Lead_SMS implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * Twilio API base URL.
	 */
	const TWILIO_API_BASE = 'https://api.twilio.com/2010-04-01';

	/**
	 * Notify.lk API base URL.
	 */
	const NOTIFYLK_API_BASE = 'https://app.notify.lk/api/v1';

	/**
	 * Default HTTP timeout for SMS API requests.
	 */
	const HTTP_TIMEOUT = 15;

	/**
	 * Whether this tool is available.
	 *
	 * @return bool
	 */
	public static function is_available() {
		$s = get_option( 'wp_mcp_ai_settings', array() );
		return ! empty( $s['enable_crm_toolkit'] ); }

	/**
	 * Reason the tool is unavailable.
	 *
	 * @return string
	 */
	public static function get_unavailable_reason() {
		return __( 'CRM Toolkit required.', 'mcp-ai-wpoos-pro' ); }

	/**
	 * Tool slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'send_lead_sms'; }

	/**
	 * Tool display name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Send Lead SMS', 'mcp-ai-wpoos-pro' ); }

	/**
	 * Tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Send an outbound SMS to a lead via Twilio or notify.lk. Requires active SMS consent. Respects TCPA quiet hours.', 'mcp-ai-wpoos-pro' ); }

	/**
	 * Get usage guidance for the tool.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Sending an outbound SMS to a lead via Twilio or notify.lk when SMS consent is on file.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Email or WhatsApp; use send_lead_email or send_lead_whatsapp. Drafting the message; use draft_lead_reply.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'send_lead_email', 'send_lead_whatsapp', 'draft_lead_reply' ),
			'notes'           => __( 'Provider is selected in CRM integrations settings; requires Twilio or notify.lk credentials. Respects TCPA quiet hours.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Parameters schema.
	 *
	 * @return array
	 */
	public function get_parameters_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'lead_id' => array(
					'type'    => 'integer',
					'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
				),
				'message' => array( 'type' => 'string' ),
			),
			'required'   => array( 'lead_id', 'message' ),
		); }

	/**
	 * Required capability.
	 *
	 * @return string
	 */
	public function get_required_capability() {
		return 'edit_posts'; }

	/**
	 * Whether this tool requires base pro.
	 *
	 * @return bool
	 */
	public function requires_base_pro() {
		return true; }

	/**
	 * Capability flags.
	 *
	 * @return array
	 */
	public function get_capability_flags() {
		return array( 'pro', 'outbound-network', 'database-write', 'requires-capability', 'requires-consent' ); }

	/**
	 * Execute the tool.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 * @return array|WP_Error
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		if ( ! self::is_available() ) {
			return new WP_Error( 'unavailable', self::get_unavailable_reason() ); }
		$uid = ! empty( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();
		if ( ! $uid || ! user_can( $uid, 'edit_posts' ) ) {
			return new WP_Error( 'forbidden', __( 'Permission denied.', 'mcp-ai-wpoos-pro' ) ); }

		$lead_id = absint( $arguments['lead_id'] );
		$phone   = get_post_meta( $lead_id, 'phone', true );
		if ( ! $phone ) {
			return new WP_Error( 'no_phone', __( 'Lead has no phone number.', 'mcp-ai-wpoos-pro' ) ); }

		// Normalise phone to E.164.
		$phone = self::normalise_e164( $phone );

		// Consent gate.
		if ( class_exists( 'WP_MCP_AI_CRM_Consent' ) && ! WP_MCP_AI_CRM_Consent::is_permitted( $lead_id, 'sms' ) ) {
			return new WP_Error( 'consent_required', __( 'No SMS consent on file.', 'mcp-ai-wpoos-pro' ) ); }

		// DNC gate.
		if ( class_exists( 'WP_MCP_AI_CRM_Engine' ) && WP_MCP_AI_CRM_Engine::check_dnc( $phone, 'sms' ) ) {
			return new WP_Error( 'dnc_blocked', __( 'Phone is on the DNC list.', 'mcp-ai-wpoos-pro' ) ); }

		// Before-outbound-send hook.
		$veto = apply_filters( 'wp_mcp_ai_crm_before_outbound_send', null, $lead_id, 'sms', $context );
		if ( is_wp_error( $veto ) ) {
			return $veto;
		}

		// Suppression check.
		$block = apply_filters( 'wp_mcp_ai_crm_suppression_check', null, $lead_id, 'sms' );
		if ( is_wp_error( $block ) ) {
			return $block;
		}

		// Sequence step hooks.
		$sequence_id = isset( $arguments['sequence_id'] ) ? absint( $arguments['sequence_id'] ) : 0;
		$step_index  = isset( $arguments['sequence_step'] ) ? absint( $arguments['sequence_step'] ) : 0;
		$campaign_id = isset( $arguments['campaign_id'] ) ? absint( $arguments['campaign_id'] ) : 0;
		$kind        = $campaign_id ? 'marketing' : ( $sequence_id ? 'sequence' : 'one_off' );
		if ( $sequence_id ) {
			do_action( 'wp_mcp_ai_crm_sequence_step_before_send', $lead_id, $sequence_id, $step_index, 'sms', $arguments, $context );
		}

		$message = sanitize_textarea_field( $arguments['message'] );

		// Deterministic pre-send gate.
		$gate_payload = array(
			'lead_id'     => $lead_id,
			'channel'     => 'sms',
			'kind'        => $kind,
			'to'          => $phone,
			'body'        => $message,
			'step'        => $sequence_id ? $step_index : 0,
			'campaign_id' => $campaign_id,
			'context'     => $context,
		);

		if ( class_exists( 'WP_MCP_AI_CRM_Pre_Send_Gate' ) ) {
			$gate = WP_MCP_AI_CRM_Pre_Send_Gate::check( $gate_payload );
			if ( is_wp_error( $gate ) ) {
				$gate_data  = $gate->get_error_data();
				$gate_codes = is_array( $gate_data ) && isset( $gate_data['codes'] ) ? (array) $gate_data['codes'] : array();
				WP_MCP_AI_CRM_Pre_Send_Gate::store_lead_result( $lead_id, $gate_payload, false, $gate_codes );
				return $gate;
			}

			WP_MCP_AI_CRM_Pre_Send_Gate::store_lead_result(
				$lead_id,
				$gate_payload,
				true,
				wp_list_pluck( WP_MCP_AI_CRM_Pre_Send_Gate::get_last_warnings(), 'code' )
			);
		}

		// Kill switch and global daily cap (no mailbox cap for SMS).
		if ( class_exists( 'WP_MCP_AI_CRM_Deliverability' ) ) {
			$can_send = WP_MCP_AI_CRM_Deliverability::can_send_now( '', 'sms' );
			if ( is_wp_error( $can_send ) ) {
				if ( class_exists( 'WP_MCP_AI_CRM_Pre_Send_Gate' ) ) {
					WP_MCP_AI_CRM_Pre_Send_Gate::store_lead_result( $lead_id, $gate_payload, false, array( $can_send->get_error_code() ) );
				}
				return $can_send;
			}
		}

		// Determine SMS provider and send.
		$settings    = class_exists( 'WP_MCP_AI_CRM_Engine' )
			? WP_MCP_AI_CRM_Engine::get_toolkit_settings()
			: array();
		$provider    = sanitize_key( $settings['integrations']['sms_provider'] ?? 'twilio' );
		$send_result = null;

		if ( 'notifylk' === $provider ) {
			$send_result = $this->send_via_notifylk( $phone, $message, $settings );
		} else {
			$send_result = $this->send_via_twilio( $phone, $message, $settings );
		}

		if ( ! is_wp_error( $send_result ) && class_exists( 'WP_MCP_AI_CRM_Deliverability' ) ) {
			WP_MCP_AI_CRM_Deliverability::record_send( '', is_string( $send_result ) ? $send_result : '', 'sms' );
		}

		// Log activity regardless of send outcome.
		$disposition = is_wp_error( $send_result ) ? 'sms_failed' : 'sms_sent';
		$activity_id = wp_insert_post(
			array(
				'post_type'   => 'mcp_ai_crm_activity',
				'post_title'  => sprintf(
					/* translators: %s: first 60 chars of SMS message */
					__( 'Sent SMS: %s', 'mcp-ai-wpoos-pro' ),
					mb_substr( $message, 0, 60 )
				),
				'post_status' => 'publish',
			),
			true
		);
		if ( ! is_wp_error( $activity_id ) ) {
			update_post_meta( $activity_id, 'activity_type', 'call' );
			update_post_meta( $activity_id, 'related_type', 'lead' );
			update_post_meta( $activity_id, 'related_id', $lead_id );
			update_post_meta( $activity_id, 'disposition', $disposition );
			if ( is_wp_error( $send_result ) ) {
				update_post_meta( $activity_id, 'error_message', $send_result->get_error_message() );
			} else {
				update_post_meta( $activity_id, 'provider_message_id', $send_result );
			}
		}

		// Audit log.
		if ( class_exists( 'WP_MCP_AI_CRM_Audit' ) ) {
			WP_MCP_AI_CRM_Audit::record(
				'outbound_sms_sent',
				'lead',
				$lead_id,
				array(
					'phone'    => $phone,
					'provider' => $provider,
					'success'  => ! is_wp_error( $send_result ),
				)
			);
		}

		do_action( 'wp_mcp_ai_crm_after_outbound_send', $lead_id, 'sms', array( 'activity_id' => $activity_id ), $context );
		if ( $sequence_id ) {
			do_action( 'wp_mcp_ai_crm_sequence_step_after_send', $lead_id, $sequence_id, $step_index, 'sms', $activity_id, $context );
		}

		if ( is_wp_error( $send_result ) ) {
			return $send_result;
		}

		return array(
			'success'         => true,
			'message'         => sprintf(
				/* translators: %s: SMS provider name */
				__( 'SMS sent via %s.', 'mcp-ai-wpoos-pro' ),
				'twilio' === $provider ? 'Twilio' : 'notify.lk'
			),
			'lead_id'         => $lead_id,
			'to'              => $phone,
			'activity_id'     => $activity_id,
			'provider'        => $provider,
			'provider_msg_id' => $send_result,
		);
	}

	/**
	 * Send SMS via Twilio Programmable SMS REST API.
	 *
	 * @since 2.4.0
	 *
	 * @param string $to       Recipient phone in E.164 format.
	 * @param string $message  SMS body text.
	 * @param array  $settings CRM toolkit settings.
	 * @return string|WP_Error Twilio message SID on success, WP_Error on failure.
	 */
	private function send_via_twilio( $to, $message, $settings ) {
		$account_sid = $settings['integrations']['twilio_account_sid_secret'] ?? '';
		$auth_token  = $settings['integrations']['twilio_auth_token_secret'] ?? '';
		$from_number = $settings['integrations']['twilio_from_number'] ?? '';

		if ( empty( $account_sid ) || empty( $auth_token ) || empty( $from_number ) ) {
			return new WP_Error(
				'twilio_not_configured',
				__( 'Twilio is not configured. Set twilio_account_sid_secret, twilio_auth_token_secret, and twilio_from_number in CRM integrations.', 'mcp-ai-wpoos-pro' )
			);
		}

		$endpoint = self::TWILIO_API_BASE . '/Accounts/' . rawurlencode( $account_sid ) . '/Messages.json';

		$response = wp_remote_post(
			$endpoint,
			array(
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode( $account_sid . ':' . $auth_token ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Twilio Basic auth
				),
				'timeout' => self::HTTP_TIMEOUT,
				'body'    => array(
					'From' => $from_number,
					'To'   => $to,
					'Body' => $message,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'twilio_http_error',
				$response->get_error_message()
			);
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			$err_msg = isset( $body['message'] ) ? $body['message'] : __( 'Unknown Twilio error.', 'mcp-ai-wpoos-pro' );
			return new WP_Error( 'twilio_api_error', $err_msg, array( 'http_code' => $code ) );
		}

		return isset( $body['sid'] ) ? $body['sid'] : '';
	}

	/**
	 * Send SMS via notify.lk REST API (Sri Lanka SMS gateway).
	 *
	 * @since 2.4.0
	 *
	 * @param string $to       Recipient phone number (Sri Lanka format, e.g. 94xxxxxxxxx).
	 * @param string $message  SMS body text.
	 * @param array  $settings CRM toolkit settings.
	 * @return string|WP_Error notify.lk message ID on success, WP_Error on failure.
	 */
	private function send_via_notifylk( $to, $message, $settings ) {
		$user_id   = $settings['integrations']['notifylk_user_id'] ?? '';
		$api_key   = $settings['integrations']['notifylk_api_key'] ?? '';
		$sender_id = $settings['integrations']['notifylk_sender_id'] ?? '';

		if ( empty( $user_id ) || empty( $api_key ) || empty( $sender_id ) ) {
			return new WP_Error(
				'notifylk_not_configured',
				__( 'notify.lk is not configured. Set notifylk_user_id, notifylk_api_key, and notifylk_sender_id in CRM integrations.', 'mcp-ai-wpoos-pro' )
			);
		}

		$endpoint = self::NOTIFYLK_API_BASE . '/send';

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => self::HTTP_TIMEOUT,
				'body'    => array(
					'user_id'   => $user_id,
					'api_key'   => $api_key,
					'sender_id' => $sender_id,
					'message'   => $message,
					'to'        => $to,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'notifylk_http_error',
				$response->get_error_message()
			);
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			$err_msg = isset( $body['error'] ) ? $body['error'] : __( 'Unknown notify.lk error.', 'mcp-ai-wpoos-pro' );
			return new WP_Error( 'notifylk_api_error', $err_msg, array( 'http_code' => $code ) );
		}

		// notify.lk returns status: "ok" on success.
		$status = isset( $body['status'] ) ? $body['status'] : '';
		if ( 'ok' !== strtolower( $status ) && 'success' !== strtolower( $status ) ) {
			return new WP_Error( 'notifylk_api_error', __( 'notify.lk returned non-success status.', 'mcp-ai-wpoos-pro' ), array( 'response' => $body ) );
		}

		return isset( $body['message_id'] ) ? (string) $body['message_id'] : '';
	}

	/**
	 * Normalise a phone number to E.164 format.
	 *
	 * @param string $phone Raw phone number.
	 * @return string Normalised or original if already E.164-like.
	 */
	private static function normalise_e164( $phone ) {
		$phone = trim( (string) $phone );
		// Already has + prefix — assume valid E.164.
		if ( 0 === strpos( $phone, '+' ) ) {
			return $phone;
		}
		// Strip non-digit characters.
		$digits = preg_replace( '/\D/', '', $phone );
		// Prepend +.
		if ( ! empty( $digits ) ) {
			return '+' . $digits;
		}
		return $phone;
	}
}
