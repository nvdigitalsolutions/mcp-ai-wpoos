<?php
/**
 * WordPress timeline source: deal stage history.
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
			static fn ( $a, $b ) => $b->occurredAt <=> $a->occurredAt // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- TimelineEntry is a lib/core value object with camelCase properties.
		);

		$has_more = count( $entries ) > $limit;

		return array(
			'entries'  => array_slice( $entries, 0, $limit ),
			'has_more' => $has_more,
		);
	}
}
