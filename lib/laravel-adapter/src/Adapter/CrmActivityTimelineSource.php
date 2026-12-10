<?php

/**
 * Timeline source: CRM activities.
 *
 * Reads `nvoos_posts` rows of type `crm_activity`, which is where the toolkit's
 * interaction writers land on this runtime. The meta vocabulary matches the
 * WordPress writer: `contact_id` (with `_activity_contact_id` as the legacy
 * fallback) and `related_id` + `related_type` for the generic writer.
 *
 * The aggregator owns type/channel/direction/date filtering, so this source
 * honours the cursor bound and the row limit only — the same division the
 * WordPress source uses.
 *
 * @package Nvoos\Laravel
 * @since   1.8.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Adapter;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Nvoos\Core\Domain\Contract\TimelineSourceInterface;
use Nvoos\Core\Domain\Crm\TimelineEntry;

class CrmActivityTimelineSource implements TimelineSourceInterface {

	/**
	 * {@inheritDoc}
	 */
	public function query( int $contactId, array $arguments = array() ): array {
		$limit  = max( 1, (int) ( $arguments['limit'] ?? 50 ) );
		$before = isset( $arguments['before'] ) && is_string( $arguments['before'] ) ? $arguments['before'] : '';

		$query = DB::table( 'nvoos_posts' )
			->where( 'type', 'crm_activity' )
			->whereIn( 'status', array( 'publish', 'draft', 'pending', 'private' ) )
			->whereNull( 'deleted_at' )
			->where(
				static function ( $scoped ) use ( $contactId ): void {
					$scoped->where( 'meta->contact_id', $contactId )
						->orWhere( 'meta->_activity_contact_id', $contactId )
						->orWhere(
							static function ( $related ) use ( $contactId ): void {
								$related->where( 'meta->related_id', $contactId )
									->whereIn( 'meta->related_type', array( 'lead', 'contact' ) );
							}
						);
				}
			)
			->orderByDesc( 'created_at' )
			->orderByDesc( 'id' )
			->limit( $limit );

		if ( '' !== $before ) {
			$query->where( 'created_at', '<', Carbon::parse( $before )->format( 'Y-m-d H:i:s' ) );
		}

		$rows    = $query->get( array( 'id', 'title', 'content', 'meta', 'created_at' ) );
		$entries = array();

		foreach ( $rows as $row ) {
			$meta = $this->meta( $row->meta );
			$id   = (string) $row->id;

			$entries[] = TimelineEntry::fromArray(
				array(
					'id'           => $id,
					'contact_id'   => $contactId,
					'occurred_at'  => $this->iso( $row->created_at ),
					'type'         => $this->type( $meta ),
					'direction'    => (string) ( $meta['direction'] ?? 'internal' ),
					'channel'      => (string) ( $meta['channel'] ?? '' ),
					'summary'      => (string) $row->title,
					'body_excerpt' => $this->excerpt( (string) ( $row->content ?? '' ) ),
					'actor'        => 'user',
					'source'       => 'activity',
					'source_id'    => $id,
					'meta'         => array(
						'outcome' => (string) ( $meta['outcome'] ?? $meta['_activity_outcome'] ?? '' ),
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
	 * Map the activity vocabulary onto a timeline type.
	 *
	 * @param array<string, mixed> $meta Row meta.
	 */
	private function type( array $meta ): string {
		$type = strtolower( (string) ( $meta['activity_type'] ?? $meta['_activity_type'] ?? '' ) );

		$map = array(
			'call'    => TimelineEntry::TYPE_CALL,
			'meeting' => TimelineEntry::TYPE_MEETING,
			'email'   => TimelineEntry::TYPE_EMAIL,
			'task'    => TimelineEntry::TYPE_TASK,
			'note'    => TimelineEntry::TYPE_NOTE,
		);

		return $map[ $type ] ?? TimelineEntry::TYPE_NOTE;
	}

	/**
	 * Decode a JSON meta column.
	 *
	 * @param mixed $value Raw column.
	 * @return array<string, mixed>
	 */
	private function meta( mixed $value ): array {
		$decoded = json_decode( (string) ( $value ?? '' ), true );

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * ISO 8601 UTC for a database timestamp.
	 */
	private function iso( mixed $value ): string {
		return null === $value ? '' : Carbon::parse( (string) $value )->toIso8601ZuluString();
	}

	/**
	 * A plain-text excerpt.
	 */
	private function excerpt( string $body ): string {
		$text = trim( (string) preg_replace( '/\s+/', ' ', strip_tags( $body ) ) );

		return strlen( $text ) <= 160 ? $text : rtrim( substr( $text, 0, 160 ) ) . '…';
	}
}
