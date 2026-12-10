<?php
/**
 * WordPress timeline source: CRM inbound messages.
 *
 * @package WP_MCP_AI_Pro
 * @since   3.5.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CRM inbound messages (`mcp_crm_message` via the message log).
 *
 * @since 3.5.0
 */
class WP_MCP_AI_CRM_Timeline_Message_Source implements \Nvoos\Core\Domain\Contract\TimelineSourceInterface {

	/**
	 * Query inbound messages for a contact.
	 *
	 * @param int   $contact_id Contact/lead id.
	 * @param array $arguments  Source arguments.
	 * @return array{entries: array, has_more: bool}
	 */
	public function query( int $contact_id, array $arguments = array() ): array {
		if ( ! class_exists( 'WP_MCP_AI_CRM_Message_Log' ) ) {
			return array(
				'entries'  => array(),
				'has_more' => false,
			);
		}

		$limit  = max( 1, (int) ( $arguments['limit'] ?? 50 ) );
		$before = isset( $arguments['before'] ) && is_string( $arguments['before'] ) ? $arguments['before'] : '';

		$rows = WP_MCP_AI_CRM_Message_Log::query(
			array(
				'contact_id' => $contact_id,
				'before'     => $before,
				'limit'      => $limit,
				'order'      => 'DESC',
			)
		);

		$entries = array();

		foreach ( $rows as $row ) {
			$channel   = sanitize_key( (string) ( $row['channel'] ?? 'email' ) );
			$source_id = (string) ( ! empty( $row['message_id'] ) ? $row['message_id'] : $row['id'] );
			$body      = (string) ( $row['body'] ?? '' );
			$subject   = (string) ( $row['subject'] ?? '' );

			$entries[] = \Nvoos\Core\Domain\Crm\TimelineEntry::fromArray(
				array(
					'id'           => $source_id,
					'contact_id'   => $contact_id,
					'occurred_at'  => (string) ( ! empty( $row['logged_at'] ) ? $row['logged_at'] : $row['date'] ),
					'type'         => $this->type( $channel ),
					'direction'    => 'inbound',
					'channel'      => $channel,
					'summary'      => '' !== $subject ? $subject : wp_trim_words( $body, 20 ),
					'body_excerpt' => wp_trim_words( $body, 50 ),
					'actor'        => 'contact',
					'source'       => 'message',
					'source_id'    => $source_id,
					'thread_id'    => ! empty( $row['thread_id'] ) ? (string) $row['thread_id'] : null,
					'meta'         => array(
						'message_id' => (string) ( $row['message_id'] ?? '' ),
						'log_source' => (string) ( $row['source'] ?? '' ),
					),
				)
			);
		}

		return array(
			'entries'  => $entries,
			'has_more' => count( $rows ) >= $limit,
		);
	}

	/**
	 * Map a channel onto a timeline type.
	 *
	 * @param string $channel Channel slug.
	 * @return string
	 */
	private function type( $channel ) {
		$map = array(
			'email'    => 'email',
			'sms'      => 'sms',
			'whatsapp' => 'whatsapp',
			'dm'       => 'dm',
		);

		return $map[ $channel ] ?? 'note';
	}
}
