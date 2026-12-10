<?php
/**
 * WordPress timeline source: CRM activities.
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
