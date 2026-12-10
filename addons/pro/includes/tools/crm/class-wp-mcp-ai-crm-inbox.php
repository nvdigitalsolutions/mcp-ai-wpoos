<?php
/**
 * CRM Inbox — the operator conversation queue.
 *
 * The message log stores inbound messages as `mcp_crm_message` posts. The
 * inbox groups them by contact + channel, exposes the thread read path and
 * tracks a per-user "last seen" timestamp so the list, the workspace badge
 * and the Home summary all derive unread counts from one source.
 *
 * The log stores inbound messages only; outbound replies are recorded by the
 * send tools as CRM activities and surface on the contact timeline.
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
 * Inbox read model and per-user seen state.
 *
 * @since 3.5.0
 */
class WP_MCP_AI_CRM_Inbox {

	/**
	 * User meta key holding the seen map.
	 *
	 * The map is `"contactId:channel" => UTC timestamp`.
	 */
	const SEEN_META = '_wp_mcp_ai_crm_inbox_seen';

	/**
	 * Conversations grouped from the most recent inbound messages.
	 *
	 * @param array $args {
	 *     Optional. Query arguments.
	 *
	 *     @type string $channel  Channel slug filter.
	 *     @type string $search   Case-insensitive match on contact name or last message.
	 *     @type int    $page     1-based page number. Default 1.
	 *     @type int    $per_page Groups per page. Default 50, max 100.
	 * }
	 * @return array{items: array, total: int, unread: int, page: int, per_page: int}
	 */
	public static function conversations( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'channel'  => '',
				'search'   => '',
				'page'     => 1,
				'per_page' => 50,
			)
		);

		if ( ! class_exists( 'WP_MCP_AI_CRM_Message_Log' ) ) {
			return array(
				'items'    => array(),
				'total'    => 0,
				'unread'   => 0,
				'page'     => 1,
				'per_page' => 50,
			);
		}

		$channel  = sanitize_key( (string) $args['channel'] );
		$search   = trim( (string) $args['search'] );
		$page     = max( 1, absint( $args['page'] ) );
		$per_page = min( 100, max( 1, absint( $args['per_page'] ) ) );

		// The log has no "group by" query, so read the newest window and group
		// it. 200 messages covers far more conversations than one screen.
		$rows   = WP_MCP_AI_CRM_Message_Log::query(
			array(
				'limit' => 200,
				'order' => 'DESC',
			)
		);
		$groups = array();

		foreach ( $rows as $row ) {
			$contact_id = (int) ( $row['contact_id'] ?? 0 );
			$row_chan   = sanitize_key( (string) ( $row['channel'] ?? '' ) );

			if ( $contact_id <= 0 || '' === $row_chan ) {
				continue;
			}
			if ( '' !== $channel && $row_chan !== $channel ) {
				continue;
			}

			$key = $contact_id . ':' . $row_chan;

			if ( isset( $groups[ $key ] ) ) {
				++$groups[ $key ]['message_count'];
				continue;
			}

			$groups[ $key ] = array(
				'id'            => $key,
				'contact_id'    => $contact_id,
				'contact_name'  => get_the_title( $contact_id ),
				'channel'       => $row_chan,
				'last_subject'  => (string) ( $row['subject'] ?? '' ),
				'last_message'  => wp_trim_words( (string) ( $row['body'] ?? '' ), 25 ),
				'last_at'       => (string) ( ! empty( $row['logged_at'] ) ? $row['logged_at'] : ( $row['date'] ?? '' ) ),
				'message_count' => 1,
			);
		}

		$seen = self::seen_map();

		foreach ( $groups as $key => $group ) {
			$groups[ $key ]['unread'] = self::is_unread( $group['last_at'], $seen[ $key ] ?? '' );
		}

		$items = array_values( $groups );

		if ( '' !== $search ) {
			$needle = strtolower( $search );
			$items  = array_values(
				array_filter(
					$items,
					static function ( $item ) use ( $needle ) {
						return false !== strpos( strtolower( $item['contact_name'] ), $needle )
							|| false !== strpos( strtolower( $item['last_message'] ), $needle )
							|| false !== strpos( strtolower( $item['last_subject'] ), $needle );
					}
				)
			);
		}

		$total  = count( $items );
		$unread = count( array_filter( $items, static fn ( $item ) => ! empty( $item['unread'] ) ) );
		$items  = array_slice( $items, ( $page - 1 ) * $per_page, $per_page );

		return array(
			'items'    => $items,
			'total'    => $total,
			'unread'   => $unread,
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * Messages for one conversation, oldest first.
	 *
	 * @param int    $contact_id Contact id.
	 * @param string $channel    Channel slug (empty = all channels).
	 * @param int    $limit      Max rows (1-100).
	 * @return array<int, array>
	 */
	public static function messages( $contact_id, $channel = '', $limit = 50 ) {
		if ( ! class_exists( 'WP_MCP_AI_CRM_Message_Log' ) ) {
			return array();
		}

		return WP_MCP_AI_CRM_Message_Log::query(
			array(
				'contact_id' => absint( $contact_id ),
				'channel'    => sanitize_key( (string) $channel ),
				'limit'      => min( 100, max( 1, absint( $limit ) ) ),
				'order'      => 'ASC',
			)
		);
	}

	/**
	 * Mark a conversation as seen for the current user.
	 *
	 * @param int    $contact_id Contact id.
	 * @param string $channel    Channel slug.
	 * @return bool
	 */
	public static function mark_seen( $contact_id, $channel ) {
		$contact_id = absint( $contact_id );
		$channel    = sanitize_key( (string) $channel );
		$user_id    = get_current_user_id();

		if ( $contact_id <= 0 || '' === $channel || $user_id <= 0 ) {
			return false;
		}

		$seen                                 = self::seen_map();
		$seen[ $contact_id . ':' . $channel ] = current_time( 'mysql', true );

		update_user_meta( $user_id, self::SEEN_META, $seen );

		return true;
	}

	/**
	 * Unread conversation count for the current user.
	 *
	 * @return int
	 */
	public static function unread_total() {
		$data = self::conversations( array( 'per_page' => 100 ) );

		return (int) $data['unread'];
	}

	/**
	 * The current user's seen map.
	 *
	 * @return array<string, string>
	 */
	private static function seen_map() {
		$user_id = get_current_user_id();

		if ( $user_id <= 0 ) {
			return array();
		}

		$map = get_user_meta( $user_id, self::SEEN_META, true );

		return is_array( $map ) ? $map : array();
	}

	/**
	 * Whether a conversation's newest message is newer than its seen stamp.
	 *
	 * @param string $last_at Message timestamp.
	 * @param string $seen_at Seen timestamp.
	 * @return bool
	 */
	private static function is_unread( $last_at, $seen_at ) {
		if ( '' === $last_at ) {
			return false;
		}
		if ( '' === $seen_at ) {
			return true;
		}

		$last = strtotime( $last_at );
		$seen = strtotime( $seen_at );

		if ( false === $last ) {
			return false;
		}

		return false === $seen || $last > $seen;
	}
}
