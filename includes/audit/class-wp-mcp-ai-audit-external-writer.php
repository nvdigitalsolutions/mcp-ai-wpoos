<?php
/**
 * External audit writer — HMAC-signed shipping with retry and dead letters.
 *
 * The local chain is authoritative; the external sink is a copy an operator
 * can hold independently. Shipping therefore never blocks or fails the action
 * that produced the event: a delivery failure moves the event to a bounded
 * dead-letter queue and a scheduled retry drains it with exponential backoff.
 *
 * ## Signature
 *
 * `X-NVoOS-Signature: sha256=<HMAC( timestamp + "." + body )>` with the
 * timestamp in `X-NVoOS-Timestamp`, so a receiver can reject a replay outside
 * its tolerance window. The key is `audit_sink_secret`, which must be a
 * different value from the local chain secret.
 *
 * @package WP_MCP_AI
 * @since   1.2.29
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
 * HMAC-signed external audit shipping.
 */
final class WP_MCP_AI_Audit_External_Writer {

	/**
	 * Master switch.
	 */
	const OPTION_ENABLED = 'wp_mcp_ai_enable_audit_sink';

	/**
	 * HTTPS endpoint.
	 */
	const OPTION_URL = 'wp_mcp_ai_audit_sink_url';

	/**
	 * Shared HMAC key.
	 */
	const OPTION_SECRET = 'wp_mcp_ai_audit_sink_secret';

	/**
	 * Bounded dead-letter queue.
	 */
	const OPTION_DEAD_LETTER = 'wp_mcp_ai_audit_dead_letter';

	/**
	 * Last successful delivery, for the health screen.
	 */
	const OPTION_LAST_SHIPPED = 'wp_mcp_ai_audit_last_shipped';

	/**
	 * Cron hook that drains the queue.
	 */
	const CRON_HOOK = 'wp_mcp_ai_audit_flush_dead_letters';

	/**
	 * Maximum queued events.
	 */
	const MAX_DEAD_LETTER = 100;

	/**
	 * Attempts per cron run.
	 */
	const BATCH = 20;

	/**
	 * Whether external shipping is configured.
	 *
	 * @return bool
	 */
	public static function enabled() {
		if ( '1' !== (string) get_option( self::OPTION_ENABLED, '0' ) ) {
			return false;
		}

		return '' !== trim( (string) get_option( self::OPTION_URL, '' ) )
			&& '' !== (string) get_option( self::OPTION_SECRET, '' );
	}

	/**
	 * Ship one signed event.
	 *
	 * @param array<string, mixed> $event     Signed envelope.
	 * @param string               $tenant_id Tenant id.
	 * @return bool True when delivered or shipping is disabled.
	 */
	public static function ship( array $event, $tenant_id = '' ) {
		if ( ! self::enabled() ) {
			return true;
		}

		if ( self::deliver( $event, $tenant_id ) ) {
			update_option(
				self::OPTION_LAST_SHIPPED,
				array(
					'event_id' => (string) ( $event['event_id'] ?? '' ),
					'at'       => gmdate( 'Y-m-d\TH:i:s\Z' ),
				),
				false
			);

			return true;
		}

		self::dead_letter( $event, $tenant_id );

		return false;
	}

	/**
	 * Drain due dead letters.
	 *
	 * @return array{sent: int, failed: int, remaining: int}
	 */
	public static function flush() {
		$queue = self::queue();

		if ( array() === $queue ) {
			return array(
				'sent'      => 0,
				'failed'    => 0,
				'remaining' => 0,
			);
		}

		$now       = time();
		$sent      = 0;
		$failed    = 0;
		$attempts  = 0;
		$remaining = array();

		foreach ( $queue as $entry ) {
			if ( $attempts >= self::BATCH || ! is_array( $entry ) ) {
				$remaining[] = $entry;
				continue;
			}

			if ( (int) ( $entry['next_at'] ?? 0 ) > $now ) {
				$remaining[] = $entry;
				continue;
			}

			++$attempts;

			$event     = isset( $entry['event'] ) && is_array( $entry['event'] ) ? $entry['event'] : array();
			$tenant_id = (string) ( $entry['tenant'] ?? '' );

			if ( self::deliver( $event, $tenant_id ) ) {
				++$sent;
				continue;
			}

			++$failed;

			$tries             = (int) ( $entry['attempts'] ?? 0 ) + 1;
			$entry['attempts'] = $tries;
			$entry['next_at']  = $now + min( 3600, 60 * ( 2 ** min( 6, $tries ) ) );
			$remaining[]       = $entry;
		}

		update_option( self::OPTION_DEAD_LETTER, array_slice( $remaining, -self::MAX_DEAD_LETTER ), false );

		if ( array() !== $remaining ) {
			self::schedule();
		}

		return array(
			'sent'      => $sent,
			'failed'    => $failed,
			'remaining' => count( $remaining ),
		);
	}

	/**
	 * Register the retry callback.
	 *
	 * @return void
	 */
	public static function register_cron_callback() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'flush' ) );
	}

	/**
	 * Build the signature header value.
	 *
	 * @param string $timestamp Unix timestamp.
	 * @param string $body      Raw JSON body.
	 * @param string $secret    Shared key.
	 * @return string
	 */
	public static function signature( $timestamp, $body, $secret ) {
		return 'sha256=' . hash_hmac( 'sha256', $timestamp . '.' . $body, (string) $secret );
	}

	/**
	 * POST one event to the configured endpoint.
	 *
	 * @param array<string, mixed> $event     Signed envelope.
	 * @param string               $tenant_id Tenant id.
	 * @return bool
	 */
	private static function deliver( array $event, $tenant_id ) {
		if ( ! self::enabled() || array() === $event ) {
			return false;
		}

		$url = trim( (string) get_option( self::OPTION_URL, '' ) );

		if ( 0 !== strpos( $url, 'https://' ) && ! apply_filters( 'wp_mcp_ai_audit_sink_allow_http', false, $url ) ) {
			return false;
		}

		$body      = (string) wp_json_encode( $event );
		$timestamp = (string) time();
		$signature = self::signature( $timestamp, $body, (string) get_option( self::OPTION_SECRET, '' ) );

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 5,
				'headers' => array(
					'Content-Type'      => 'application/json',
					'X-NVoOS-Event'     => 'audit',
					'X-NVoOS-Tenant'    => (string) $tenant_id,
					'X-NVoOS-Timestamp' => $timestamp,
					'X-NVoOS-Signature' => $signature,
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		return $code >= 200 && $code < 300;
	}

	/**
	 * Append an event to the bounded dead-letter queue.
	 *
	 * @param array<string, mixed> $event     Signed envelope.
	 * @param string               $tenant_id Tenant id.
	 * @return void
	 */
	private static function dead_letter( array $event, $tenant_id ) {
		$queue   = self::queue();
		$queue[] = array(
			'event'    => $event,
			'tenant'   => (string) $tenant_id,
			'attempts' => 0,
			'next_at'  => time() + 60,
		);

		update_option( self::OPTION_DEAD_LETTER, array_slice( $queue, -self::MAX_DEAD_LETTER ), false );

		self::schedule();
	}

	/**
	 * Read the queue.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function queue() {
		$queue = get_option( self::OPTION_DEAD_LETTER, array() );

		return is_array( $queue ) ? array_values( $queue ) : array();
	}

	/**
	 * Schedule one retry run.
	 *
	 * @return void
	 */
	private static function schedule() {
		if ( wp_next_scheduled( self::CRON_HOOK ) ) {
			return;
		}

		wp_schedule_single_event( time() + 60, self::CRON_HOOK );
	}
}
