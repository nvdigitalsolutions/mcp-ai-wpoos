<?php
/**
 * Send Lead Email — outbound email with consent gate and audit trail.
 *
 * Uses nodemailer (PHP fallback via wp_mail) to send a templated email.
 * Enforces consent check before sending.
 *
 * @package WP_MCP_AI_Pro
 * @since  2.3.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Send an outbound email to a lead. Requires active email consent.
 *
 * @since 2.3.0
 */
class WP_MCP_AI_Tool_Send_Lead_Email implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * Check if the tool is available.
	 *
	 * @return bool
	 */
	public static function is_available() {
		$s = get_option( 'wp_mcp_ai_settings', array() );
		return ! empty( $s['enable_crm_toolkit'] );
	}

	/**
	 * Get the reason the tool is unavailable.
	 *
	 * @return string
	 */
	public static function get_unavailable_reason() {
		return __( 'CRM Toolkit required.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'send_lead_email';
	}

	/**
	 * Get the tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Send Lead Email', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Send an outbound email to a lead. Requires active email consent.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance for the tool.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Sending a one-off outbound email to a lead with subject and body when email consent is on file.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Composing the message first; use draft_lead_reply. SMS or WhatsApp delivery; use send_lead_sms or send_lead_whatsapp.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'draft_lead_reply', 'send_lead_sms', 'send_lead_whatsapp' ),
			'notes'           => __( 'Body supports HTML; consent, DNC, and suppression gates apply; sequence_id and sequence_step fire sequence hooks.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Get the parameters schema.
	 *
	 * @return array
	 */
	public function get_parameters_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'lead_id'     => array(
					'type'        => 'integer',
					'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
					'description' => __( 'Lead or contact post ID.', 'mcp-ai-wpoos-pro' ),
				),
				'subject'     => array(
					'type'        => 'string',
					'description' => __( 'Email subject line.', 'mcp-ai-wpoos-pro' ),
				),
				'body'        => array(
					'type'        => 'string',
					'description' => __( 'Email body (HTML or plain text).', 'mcp-ai-wpoos-pro' ),
				),
				'template_id' => array(
					'type'        => 'string',
					'description' => __( 'Optional MJML template identifier.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'   => array( 'lead_id', 'subject', 'body' ),
		);
	}

	/**
	 * Get the required capability.
	 *
	 * @return string
	 */
	public function get_required_capability() {
		return 'edit_posts';
	}

	/**
	 * Whether the tool requires base pro.
	 *
	 * @return bool
	 */
	public function requires_base_pro() {
		return true;
	}

	/**
	 * Get the capability flags.
	 *
	 * @return array
	 */
	public function get_capability_flags() {
		return array( 'pro', 'outbound-network', 'database-write', 'requires-capability', 'requires-consent' );
	}

	/**
	 * Execute the tool.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 * @return array|WP_Error
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		if ( ! self::is_available() ) {
			return new WP_Error( 'unavailable', self::get_unavailable_reason() );
		}

		$uid = ! empty( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();
		if ( ! $uid || ! user_can( $uid, 'edit_posts' ) ) {
			return new WP_Error( 'forbidden', __( 'Permission denied.', 'mcp-ai-wpoos-pro' ) );
		}

		$lead_id = absint( $arguments['lead_id'] );
		$email   = get_post_meta( $lead_id, 'email', true );
		if ( ! $email ) {
			return new WP_Error( 'no_email', __( 'Lead has no email address.', 'mcp-ai-wpoos-pro' ) );
		}

		// Consent gate.
		if ( class_exists( 'WP_MCP_AI_CRM_Consent' ) && ! WP_MCP_AI_CRM_Consent::is_permitted( $lead_id, 'email' ) ) {
			return new WP_Error( 'consent_required', __( 'Lead has not consented to email communication.', 'mcp-ai-wpoos-pro' ) );
		}

		// DNC gate.
		if ( class_exists( 'WP_MCP_AI_CRM_Engine' ) && WP_MCP_AI_CRM_Engine::check_dnc( $email, 'email' ) ) {
			return new WP_Error( 'dnc_blocked', __( 'Lead email is on the Do Not Contact list.', 'mcp-ai-wpoos-pro' ) );
		}

		// Before-outbound-send hook (allows external code to veto).
		$veto = apply_filters( 'wp_mcp_ai_crm_before_outbound_send', null, $lead_id, 'email', $context );
		if ( is_wp_error( $veto ) ) {
			return $veto;
		}

		// Suppression check (allows external DNC/compliance integrations to block).
		$block = apply_filters( 'wp_mcp_ai_crm_suppression_check', null, $lead_id, 'email' );
		if ( is_wp_error( $block ) ) {
			return $block;
		}

		// Sequence step hooks — fire when this send is part of an outreach sequence.
		$sequence_id = isset( $arguments['sequence_id'] ) ? absint( $arguments['sequence_id'] ) : 0;
		$step_index  = isset( $arguments['sequence_step'] ) ? absint( $arguments['sequence_step'] ) : 0;
		$campaign_id = isset( $arguments['campaign_id'] ) ? absint( $arguments['campaign_id'] ) : 0;
		$kind        = $campaign_id ? 'marketing' : ( $sequence_id ? 'sequence' : 'one_off' );
		if ( $sequence_id ) {
			do_action( 'wp_mcp_ai_crm_sequence_step_before_send', $lead_id, $sequence_id, $step_index, 'email', $arguments, $context );
		}

		$subject = sanitize_text_field( $arguments['subject'] );
		$body    = wp_kses_post( $arguments['body'] );

		// Deterministic pre-send gate. Runs on exactly what would leave.
		$gate_payload = array(
			'lead_id'     => $lead_id,
			'channel'     => 'email',
			'kind'        => $kind,
			'to'          => $email,
			'subject'     => $subject,
			'body'        => $body,
			'step'        => $sequence_id ? $step_index : 0,
			'campaign_id' => $campaign_id,
			'context'     => $context,
		);

		if ( class_exists( 'WP_MCP_AI_CRM_Pre_Send_Gate' ) ) {
			$gate = WP_MCP_AI_CRM_Pre_Send_Gate::check( $gate_payload );
			if ( is_wp_error( $gate ) ) {
				$gate_data  = $gate->get_error_data();
				$gate_codes = is_array( $gate_data ) && isset( $gate_data['codes'] ) ? (array) $gate_data['codes'] : array();
				if ( class_exists( 'WP_MCP_AI_CRM_Audit' ) ) {
					WP_MCP_AI_CRM_Audit::record(
						'outbound_gate_blocked',
						'lead',
						$lead_id,
						array(
							'channel' => 'email',
							'codes'   => implode( ',', $gate_codes ),
						)
					);
				}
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

		// Kill switch and enforced daily cap.
		$mailbox = '';
		if ( class_exists( 'WP_MCP_AI_CRM_Deliverability' ) ) {
			$deliverability = WP_MCP_AI_CRM_Deliverability::get_settings();
			$mailbox        = isset( $deliverability['from_email'] ) ? (string) $deliverability['from_email'] : '';
			$can_send       = WP_MCP_AI_CRM_Deliverability::can_send_now( $mailbox, 'email' );

			if ( is_wp_error( $can_send ) ) {
				if ( class_exists( 'WP_MCP_AI_CRM_Pre_Send_Gate' ) ) {
					WP_MCP_AI_CRM_Pre_Send_Gate::store_lead_result( $lead_id, $gate_payload, false, array( $can_send->get_error_code() ) );
				}
				return $can_send;
			}
		}

		// Agent output guard for AI-written copy.
		if ( class_exists( 'WP_MCP_AI_CRM_Agent_Guard' ) && '1' === (string) get_post_meta( $lead_id, '_crm_ai_generated', true ) ) {
			$review = WP_MCP_AI_CRM_Agent_Guard::review(
				$subject,
				$body,
				array(
					'lead_id' => $lead_id,
					'kind'    => $sequence_id ? 'sequence' : 'one_off',
				)
			);
			if ( empty( $review['ok'] ) ) {
				return new WP_Error( 'wp_mcp_ai_crm_agent_guard_held', __( 'Generated message requires human review.', 'mcp-ai-wpoos-pro' ), array( 'reasons' => $review['reasons'] ) );
			}
		}

		// Append CAN-SPAM footer if configured.
		if ( class_exists( 'WP_MCP_AI_CRM_Engine' ) ) {
			$s = WP_MCP_AI_CRM_Engine::get_toolkit_settings();
			if ( ! empty( $s['consent']['physical_address'] ) ) {
				$body .= '<br><br><small>' . esc_html( $s['consent']['physical_address'] ) . '</small>';
			}
		}

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( class_exists( 'WP_MCP_AI_CRM_Unsubscribe' ) ) {
			$headers = array_merge(
				$headers,
				WP_MCP_AI_CRM_Unsubscribe::headers_for_lead( $lead_id, 'email', $sequence_id ? 'sequence' : 'one_off' )
			);
		}

		$sent = wp_mail( $email, $subject, $body, $headers );

		if ( $sent && class_exists( 'WP_MCP_AI_CRM_Deliverability' ) ) {
			WP_MCP_AI_CRM_Deliverability::record_sent();
			WP_MCP_AI_CRM_Deliverability::record_send( $mailbox, '', 'email' );
		}

		if ( ! $sent ) {
			return new WP_Error( 'send_failed', __( 'Email failed to send.', 'mcp-ai-wpoos-pro' ) );
		}

		// Log as activity.
		$activity_id = wp_insert_post(
			array(
				'post_type'   => 'mcp_ai_crm_activity',
				'post_title'  => sprintf(
					/* translators: %s: email subject */
					__( 'Sent email: %s', 'mcp-ai-wpoos-pro' ),
					$subject
				),
				'post_status' => 'publish',
			),
			true
		);
		if ( ! is_wp_error( $activity_id ) ) {
			update_post_meta( $activity_id, 'activity_type', 'email' );
			update_post_meta( $activity_id, 'related_type', 'lead' );
			update_post_meta( $activity_id, 'related_id', $lead_id );
			update_post_meta( $activity_id, 'disposition', 'sent' );
		}

		if ( class_exists( 'WP_MCP_AI_CRM_Audit' ) ) {
			WP_MCP_AI_CRM_Audit::record( 'outbound_email_sent', 'lead', $lead_id, array( 'email' => $email ) );
		}

		do_action( 'wp_mcp_ai_crm_after_outbound_send', $lead_id, 'email', array( 'activity_id' => $activity_id ), $context );

		if ( $sequence_id ) {
			do_action( 'wp_mcp_ai_crm_sequence_step_after_send', $lead_id, $sequence_id, $step_index, 'email', $activity_id, $context );
		}

		return array(
			'success'     => true,
			'message'     => __( 'Email sent successfully.', 'mcp-ai-wpoos-pro' ),
			'lead_id'     => $lead_id,
			'to'          => $email,
			'activity_id' => $activity_id,
		);
	}
}
