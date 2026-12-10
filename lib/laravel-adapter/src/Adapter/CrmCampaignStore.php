<?php

/**
 * CampaignStoreInterface over the estate's `nvoos_crm_campaigns` table.
 *
 * The state machine is the shared `CampaignStateMachine`; this store never
 * answers "is this transition legal" itself. A save keeps an existing row's
 * status — only `transitionCampaign()` moves it — so re-saving a completed
 * campaign's copy cannot restart it.
 *
 * Counters mirror the WordPress store: the performance shape is
 * `sent|failed|skipped|deferred`, a per-channel breakdown, the frozen audience
 * size and the last run time. Per-recipient result rows are not persisted on
 * this runtime (no column); the counters are the read model the tools consume.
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
use InvalidArgumentException;
use Nvoos\Core\Domain\Contract\CampaignStoreInterface;
use Nvoos\Core\Domain\Crm\AudienceSnapshot;
use Nvoos\Core\Domain\Crm\CampaignStateMachine;
use Nvoos\Laravel\Models\CrmCampaign;

class CrmCampaignStore implements CampaignStoreInterface {

	/**
	 * {@inheritDoc}
	 */
	public function listCampaigns( int $limit = 50, int $offset = 0 ): array {
		$rows = CrmCampaign::query()
			->orderByDesc( 'updated_at' )
			->offset( max( 0, $offset ) )
			->limit( min( 200, max( 1, $limit ) ) )
			->get();

		$items = array();

		foreach ( $rows as $row ) {
			$items[] = $row->toRecord();
		}

		return $items;
	}

	/**
	 * {@inheritDoc}
	 */
	public function getCampaign( string $id ): ?array {
		$row = CrmCampaign::query()->where( 'slug', $this->slug( $id ) )->first();

		return null === $row ? null : $row->toRecord();
	}

	/**
	 * {@inheritDoc}
	 */
	public function saveCampaign( array $campaign ): ?array {
		$id = $this->slug( (string) ( $campaign['id'] ?? '' ) );

		if ( '' === $id ) {
			$id = $this->slug( (string) ( $campaign['name'] ?? '' ) );
		}

		if ( '' === $id ) {
			return null;
		}

		$row = CrmCampaign::query()->firstOrNew( array( 'slug' => $id ) );

		$channels = isset( $campaign['channels'] ) && is_array( $campaign['channels'] )
			? array_values( array_map( 'strval', $campaign['channels'] ) )
			: array();

		$row->name         = (string) ( $campaign['name'] ?? $id );
		$row->segment_id   = (string) ( $campaign['segment_id'] ?? '' );
		$row->channels     = $channels;
		$row->subject      = (string) ( $campaign['subject'] ?? '' );
		$row->body         = (string) ( $campaign['body'] ?? '' );
		$row->scheduled_at = (string) ( $campaign['scheduled_at'] ?? '' );

		if ( (int) ( $campaign['owner_id'] ?? 0 ) > 0 ) {
			$row->owner_id = (int) $campaign['owner_id'];
		} elseif ( ! $row->exists && function_exists( 'auth' ) ) {
			$row->owner_id = (int) ( auth()->id() ?? 0 );
		}

		if ( ! $row->exists ) {
			$row->status = CampaignStateMachine::DRAFT;
		}

		if ( ! $row->save() ) {
			return null;
		}

		return $row->toRecord();
	}

	/**
	 * {@inheritDoc}
	 */
	public function deleteCampaign( string $id ): bool {
		$row = CrmCampaign::query()->where( 'slug', $this->slug( $id ) )->first();

		return null !== $row && (bool) $row->delete();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @throws InvalidArgumentException When the transition is illegal.
	 */
	public function transitionCampaign( string $id, string $to ): ?array {
		$row = CrmCampaign::query()->where( 'slug', $this->slug( $id ) )->first();

		if ( null === $row ) {
			return null;
		}

		$from    = (string) ( $row->status ?? '' );
		$from    = '' === $from ? CampaignStateMachine::DRAFT : $from;
		$machine = new CampaignStateMachine();

		$machine->assertTransition( $from, $to );

		$row->status = CampaignStateMachine::normalise( $to );
		$row->save();

		return $row->toRecord();
	}

	/**
	 * {@inheritDoc}
	 */
	public function storeSnapshot( string $id, AudienceSnapshot $snapshot, array $audience ): bool {
		$row = CrmCampaign::query()->where( 'slug', $this->slug( $id ) )->first();

		if ( null === $row ) {
			return false;
		}

		$row->snapshot       = $snapshot->toArray();
		$row->audience       = array_values( $audience );
		$row->audience_count = count( $audience );

		return (bool) $row->save();
	}

	/**
	 * {@inheritDoc}
	 */
	public function snapshotOf( string $id ): ?AudienceSnapshot {
		$row = CrmCampaign::query()->where( 'slug', $this->slug( $id ) )->first();

		if ( null === $row || ! is_array( $row->snapshot ) ) {
			return null;
		}

		return AudienceSnapshot::fromArray( $row->snapshot );
	}

	/**
	 * {@inheritDoc}
	 */
	public function recordResult( string $id, array $result ): void {
		$row = CrmCampaign::query()->where( 'slug', $this->slug( $id ) )->first();

		if ( null === $row ) {
			return;
		}

		$outcome  = $this->slug( (string) ( $result['outcome'] ?? 'unknown' ) );
		$channel  = $this->slug( (string) ( $result['channel'] ?? '' ) );
		$counters = is_array( $row->counters ) ? $row->counters : array();

		$counters[ $outcome ] = (int) ( $counters[ $outcome ] ?? 0 ) + 1;

		if ( '' !== $channel ) {
			if ( ! isset( $counters['by_channel'] ) || ! is_array( $counters['by_channel'] ) ) {
				$counters['by_channel'] = array();
			}

			if ( ! isset( $counters['by_channel'][ $channel ] ) || ! is_array( $counters['by_channel'][ $channel ] ) ) {
				$counters['by_channel'][ $channel ] = array();
			}

			$counters['by_channel'][ $channel ][ $outcome ] = (int) ( $counters['by_channel'][ $channel ][ $outcome ] ?? 0 ) + 1;
		}

		$row->counters    = $counters;
		$row->last_run_at = Carbon::now()->toIso8601ZuluString();
		$row->save();
	}

	/**
	 * {@inheritDoc}
	 */
	public function performance( string $id ): array {
		$row = CrmCampaign::query()->where( 'slug', $this->slug( $id ) )->first();

		if ( null === $row ) {
			return array();
		}

		$counters = is_array( $row->counters ) ? $row->counters : array();

		return array(
			'sent'           => (int) ( $counters['sent'] ?? 0 ),
			'failed'         => (int) ( $counters['failed'] ?? 0 ),
			'skipped'        => (int) ( $counters['skipped'] ?? 0 ),
			'deferred'       => (int) ( $counters['deferred'] ?? 0 ),
			'by_channel'     => isset( $counters['by_channel'] ) && is_array( $counters['by_channel'] ) ? $counters['by_channel'] : array(),
			'audience_count' => (int) ( $row->audience_count ?? 0 ),
			'last_run_at'    => (string) ( $row->last_run_at ?? '' ),
		);
	}

	/**
	 * Normalise a campaign id.
	 */
	private function slug( string $value ): string {
		return trim( (string) preg_replace( '/[^a-z0-9_\-]+/', '-', strtolower( $value ) ), '-' );
	}
}
