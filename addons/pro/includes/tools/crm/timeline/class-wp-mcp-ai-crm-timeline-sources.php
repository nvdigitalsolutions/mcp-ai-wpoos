<?php
/**
 * WordPress timeline sources for the unified contact timeline.
 *
 * Each source projects one WordPress store onto the shared
 * `TimelineEntry` shape. The aggregator (`ContactTimeline` in `lib/core`)
 * owns the merge, dedupe, ordering and cursor; a source only has to return
 * its own newest rows and honour the `before` bound.
 *
 * These classes are loaded only when the shared core interface exists, so a
 * base+Pro install without `lib/` never declares an interface it cannot
 * implement.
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
 * CRM activities (`mcp_ai_crm_activity`).
 *
 * Reads both meta vocabularies: the legacy `_activity_contact_id` and the
 * writer-stamped `related_id` + `related_type`.
 *
 * @since 3.5.0
 */
class WP_MCP_AI_CRM_Timeline_Activity_Source implements \Nvoos\Core\Domain\Contract\TimelineSourceInterface {

	/**
	 * Query activities for a contact.
	 *
	 * @param int   $contact_id Contact/lead id.
	 * @param array $arguments  Source arguments.
	 * @return array{entries: array, has_more: bool}
	 */
	public function query( int $contact_id, array $arguments = array() ): array {
		$limit  = max( 1, (int) ( $arguments['limit'] ?? 50 ) );
		$before = isset( $arguments['before'] ) && is_string( $arguments['before'] ) ? $arguments['before'] : '';

		$query_args = array(
			'post_type'      => 'mcp_ai_crm_activity',
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'AND',
				array(
					'relation' => 'OR',
					array(
						'key'     => '_activity_contact_id',
						'value'   => $contact_id,
						'compare' => '=',
						'type'    => 'NUMERIC',
					),
					array(
						'relation' => 'AND',
						array(
							'key'     => 'related_id',
							'value'   => $contact_id,
							'compare' => '=',
							'type'    => 'NUMERIC',
						),
						array(
							'key'     => 'related_type',
							'value'   => array( 'lead', 'contact' ),
							'compare' => 'IN',
						),
					),
				),
			),
		);

		if ( '' !== $before ) {
			$query_args['date_query'] = array(
				array(
					'before'    => $before,
					'inclusive' => false,
				),
			);
		}

		$query   = new WP_Query( $query_args );
		$entries = array();

		foreach ( $query->posts as $post ) {
			$entries[] = \Nvoos\Core\Domain\Crm\TimelineEntry::fromArray(
				array(
					'id'           => (string) $post->ID,
					'contact_id'   => $contact_id,
					'occurred_at'  => $post->post_date_gmt,
					'type'         => $this->type( $post->ID ),
					'direction'    => 'internal',
					'channel'      => '',
					'summary'      => $post->post_title,
					'body_excerpt' => wp_trim_words( $post->post_content, 60 ),
					'actor'        => 'user',
					'source'       => 'activity',
					'source_id'    => (string) $post->ID,
					'meta'         => array(
						'outcome' => (string) get_post_meta( $post->ID, '_activity_outcome', true ),
					),
				)
			);
		}

		return array(
			'entries'  => $entries,
			'has_more' => count( $query->posts ) >= $limit,
		);
	}

	/**
	 * Map the activity vocabulary onto a timeline type.
	 *
	 * @param int $post_id Activity id.
	 * @return string
	 */
	private function type( $post_id ) {
		$type = sanitize_key( (string) get_post_meta( $post_id, 'activity_type', true ) );

		if ( '' === $type ) {
			$type = sanitize_key( (string) get_post_meta( $post_id, '_activity_type', true ) );
		}

		$map = array(
			'call'    => 'call',
			'meeting' => 'meeting',
			'email'   => 'email',
			'task'    => 'task',
			'note'    => 'note',
		);

		return $map[ $type ] ?? 'note';
	}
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

/**
 * Deal stage history (`stage_history` on `mcp_ai_deal`).
 *
 * @since 3.5.0
 */
class WP_MCP_AI_CRM_Timeline_Stage_Source implements \Nvoos\Core\Domain\Contract\TimelineSourceInterface {

	/**
	 * Query stage transitions for the deals linked to a contact.
	 *
	 * @param int   $contact_id Contact/lead id.
	 * @param array $arguments  Source arguments.
	 * @return array{entries: array, has_more: bool}
	 */
	public function query( int $contact_id, array $arguments = array() ): array {
		$limit  = max( 1, (int) ( $arguments['limit'] ?? 50 ) );
		$before = isset( $arguments['before'] ) && is_string( $arguments['before'] ) ? $arguments['before'] : '';
		$bound  = '' !== $before ? strtotime( $before ) : 0;

		$deals = new WP_Query(
			array(
				'post_type'      => 'mcp_ai_deal',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					array(
						'key'     => 'lead_id',
						'value'   => $contact_id,
						'compare' => '=',
						'type'    => 'NUMERIC',
					),
					array(
						'key'     => '_lead_id',
						'value'   => $contact_id,
						'compare' => '=',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		$entries = array();

		foreach ( $deals->posts as $deal_id ) {
			$history = get_post_meta( $deal_id, 'stage_history', true );

			if ( ! is_array( $history ) ) {
				continue;
			}

			$deal_title = get_the_title( $deal_id );

			foreach ( $history as $index => $row ) {
				$at = isset( $row['at'] ) ? (string) $row['at'] : '';

				if ( '' === $at ) {
					continue;
				}

				$timestamp = strtotime( $at );

				if ( $bound > 0 && false !== $timestamp && $timestamp >= $bound ) {
					continue;
				}

				$from = isset( $row['from'] ) ? (string) $row['from'] : '';
				$to   = isset( $row['to'] ) ? (string) $row['to'] : '';

				$entries[] = \Nvoos\Core\Domain\Crm\TimelineEntry::fromArray(
					array(
						'id'           => $deal_id . ':' . $index,
						'contact_id'   => $contact_id,
						'occurred_at'  => $at,
						'type'         => 'stage',
						'direction'    => 'internal',
						'channel'      => '',
						'summary'      => sprintf( '%s: %s → %s', $deal_title, $from, $to ),
						'body_excerpt' => '',
						'actor'        => 'system',
						'source'       => 'stage',
						'source_id'    => $deal_id . ':' . $index,
						'meta'         => array(
							'deal_id' => (int) $deal_id,
							'from'    => $from,
							'to'      => $to,
							'source'  => isset( $row['source'] ) ? (string) $row['source'] : '',
						),
					)
				);
			}
		}

		usort(
			$entries,
			static fn ( $a, $b ) => $b->occurredAt <=> $a->occurredAt
		);

		$has_more = count( $entries ) > $limit;

		return array(
			'entries'  => array_slice( $entries, 0, $limit ),
			'has_more' => $has_more,
		);
	}
}
