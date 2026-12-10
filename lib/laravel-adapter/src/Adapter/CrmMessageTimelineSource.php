<?php

/**
 * Timeline source: logged messages.
 *
 * Reads `nvoos_posts` rows of type `crm_message`, the table the toolkit's
 * message log uses. Meta names match the WordPress log (`message_id`,
 * `thread_id`, `channel`, `contact_id`, `direction`, `logged_at`), with the
 * underscore-prefixed family as a fallback so either writer round-trips.
 *
 * The aggregator filters type/channel/direction; this source only honours the
 * cursor bound and the row limit.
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

class CrmMessageTimelineSource implements TimelineSourceInterface {

	/**
	 * {@inheritDoc}
	 */
	public function query( int $contactId, array $arguments = array() ): array {
		$limit  = max( 1, (int) ( $arguments['limit'] ?? 50 ) );
		$before = isset( $arguments['before'] ) && is_string( $arguments['before'] ) ? $arguments['before'] : '';

		$query = DB::table( 'nvoos_posts' )
			->where( 'type', 'crm_message' )
			->whereIn( 'status', array( 'publish', 'draft', 'pending', 'private' ) )
			->whereNull( 'deleted_at' )
			->where(
				static function ( $scoped ) use ( $contactId ): void {
					$scoped->where( 'meta->contact_id', $contactId )
						->orWhere( 'meta->_contact_id', $contactId );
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
			$meta    = $this->meta( $row->meta );
			$channel = strtolower( (string) ( $meta['channel'] ?? $meta['_channel'] ?? '' ) );
			$id      = (string) $row->id;

			$entries[] = TimelineEntry::fromArray(
				array(
					'id'           => $id,
					'contact_id'   => $contactId,
					'occurred_at'  => $this->iso( $meta['logged_at'] ?? $meta['_logged_at'] ?? $row->created_at ),
					'type'         => $this->type( $channel ),
					'direction'    => $this->direction( $meta ),
					'channel'      => $channel,
					'summary'      => (string) ( $meta['subject'] ?? $meta['_subject'] ?? $row->title ),
					'body_excerpt' => $this->excerpt( (string) ( $row->content ?? '' ) ),
					'actor'        => $this->direction( $meta ) === 'inbound' ? 'contact' : 'system',
					'source'       => 'message',
					'source_id'    => $id,
					'thread_id'    => (string) ( $meta['thread_id'] ?? $meta['_thread_id'] ?? '' ),
					'meta'         => array(
						'message_id' => (string) ( $meta['message_id'] ?? $meta['_message_id'] ?? '' ),
						'sender'     => (string) ( $meta['sender_email'] ?? $meta['_sender_email'] ?? '' ),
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
	 */
	private function type( string $channel ): string {
		$map = array(
			'email'    => TimelineEntry::TYPE_EMAIL,
			'sms'      => TimelineEntry::TYPE_SMS,
			'whatsapp' => TimelineEntry::TYPE_WHATSAPP,
			'dm'       => TimelineEntry::TYPE_DM,
		);

		return $map[ $channel ] ?? TimelineEntry::TYPE_NOTE;
	}

	/**
	 * Normalise the direction.
	 *
	 * The log records inbound mail by default; an outbound send stamps
	 * `direction=outbound` itself.
	 *
	 * @param array<string, mixed> $meta Row meta.
	 */
	private function direction( array $meta ): string {
		$direction = strtolower( (string) ( $meta['direction'] ?? 'inbound' ) );

		return in_array( $direction, array( 'inbound', 'outbound', 'internal' ), true ) ? $direction : 'inbound';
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
	 * ISO 8601 UTC for a timestamp.
	 */
	private function iso( mixed $value ): string {
		return null === $value || '' === $value ? '' : Carbon::parse( (string) $value )->toIso8601ZuluString();
	}

	/**
	 * A plain-text excerpt.
	 */
	private function excerpt( string $body ): string {
		$text = trim( (string) preg_replace( '/\s+/', ' ', strip_tags( $body ) ) );

		return strlen( $text ) <= 160 ? $text : rtrim( substr( $text, 0, 160 ) ) . '…';
	}
}
