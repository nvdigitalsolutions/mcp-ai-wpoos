<?php

/**
 * SegmentStoreInterface over the estate's `nvoos_crm_segments` table.
 *
 * The rule vocabulary is code-owned (`SegmentRule`), so a rule is validated on
 * save and refused when it would parse to nothing — a segment that matches
 * everyone by accident is worse than a save error. Evaluation scans the bounded
 * lead set through {@see CrmContactDirectory}, which builds the same contact
 * row the WordPress store builds from post meta, so a preview means the same
 * thing on both runtimes.
 *
 * `id` is the slug. `saveSegment()` normalises it; an id derived from the name
 * is accepted because the console's create form has no id field.
 *
 * @package Nvoos\Laravel
 * @since   1.8.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Adapter;

use InvalidArgumentException;
use Nvoos\Core\Domain\Contract\SegmentStoreInterface;
use Nvoos\Core\Domain\Crm\AudienceSnapshot;
use Nvoos\Core\Domain\Crm\SegmentRule;
use Nvoos\Laravel\Models\CrmSegment;

class CrmSegmentStore implements SegmentStoreInterface {

	/**
	 * Scan ceiling, mirroring the WordPress store.
	 */
	private const MAX_SCAN = 5000;

	private CrmContactDirectory $directory;

	public function __construct( CrmContactDirectory $directory ) {
		$this->directory = $directory;
	}

	/**
	 * {@inheritDoc}
	 */
	public function listSegments( int $limit = 50, int $offset = 0 ): array {
		$rows = CrmSegment::query()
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
	public function getSegment( string $id ): ?array {
		$row = CrmSegment::query()->where( 'slug', $this->slug( $id ) )->first();

		return null === $row ? null : $row->toRecord();
	}

	/**
	 * {@inheritDoc}
	 */
	public function saveSegment( array $segment ): ?array {
		$id = $this->slug( (string) ( $segment['id'] ?? '' ) );

		if ( '' === $id ) {
			$id = $this->slug( (string) ( $segment['name'] ?? '' ) );
		}

		if ( '' === $id ) {
			return null;
		}

		try {
			$rule = SegmentRule::fromArray( is_array( $segment['rule'] ?? null ) ? $segment['rule'] : array() );
		} catch ( InvalidArgumentException $exception ) {
			return null;
		}

		if ( array() === $rule->groups ) {
			return null;
		}

		$row = CrmSegment::query()->firstOrNew( array( 'slug' => $id ) );

		$row->name        = (string) ( $segment['name'] ?? $id );
		$row->description = (string) ( $segment['description'] ?? '' );
		$row->status      = (string) ( $segment['status'] ?? 'active' );
		$row->rule        = $rule->toArray();

		if ( ! $row->save() ) {
			return null;
		}

		return $row->toRecord();
	}

	/**
	 * {@inheritDoc}
	 */
	public function deleteSegment( string $id ): bool {
		$row = CrmSegment::query()->where( 'slug', $this->slug( $id ) )->first();

		return null !== $row && (bool) $row->delete();
	}

	/**
	 * {@inheritDoc}
	 */
	public function previewSegment( string $id, int $limit = 10, int $maxScan = 2000 ): ?array {
		$scan = $this->scan( $id, $limit, $maxScan );

		return null === $scan ? null : $scan['preview'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function snapshotSegment( string $id, int $limit = 10, int $maxScan = 2000 ): ?AudienceSnapshot {
		$scan = $this->scan( $id, $limit, $maxScan );

		if ( null === $scan ) {
			return null;
		}

		return AudienceSnapshot::fromRule( $scan['id'], $scan['rule'], $scan['preview'] );
	}

	/**
	 * The full bounded audience, in scan order.
	 *
	 * Not part of the contract: a campaign runner needs every id it may send to,
	 * which the preview sample deliberately does not provide.
	 *
	 * @return list<int>|null Null when the segment does not exist.
	 */
	public function matchingIds( string $id, int $maxScan = 2000 ): ?array {
		$scan = $this->scan( $id, 0, $maxScan );

		return null === $scan ? null : $scan['ids'];
	}

	/**
	 * Evaluate one segment against the bounded lead set.
	 *
	 * @return array{id: string, rule: SegmentRule, preview: array{count: int, sample: list<array<string, mixed>>, scanned: int, truncated: bool}, ids: list<int>}|null
	 */
	private function scan( string $id, int $limit, int $maxScan ): ?array {
		$segment = $this->getSegment( $id );

		if ( null === $segment ) {
			return null;
		}

		$rule = SegmentRule::fromArray( is_array( $segment['rule'] ?? null ) ? $segment['rule'] : array() );

		$maxScan = min( max( 1, $maxScan ), self::MAX_SCAN );
		$limit   = max( 0, $limit );

		$contacts = $this->directory->contactRows( $maxScan );
		$scanned  = count( $contacts );

		$ids     = array();
		$sample  = array();
		$matched = 0;

		foreach ( $contacts as $contact ) {
			if ( ! $rule->matches( $contact ) ) {
				continue;
			}

			++$matched;
			$ids[] = (int) $contact['id'];

			if ( $limit > 0 && count( $sample ) < $limit ) {
				$sample[] = $contact;
			}
		}

		return array(
			'id'      => $this->slug( $id ),
			'rule'    => $rule,
			'preview' => array(
				'count'     => $matched,
				'sample'    => $sample,
				'scanned'   => $scanned,
				'truncated' => $this->directory->contactCount() > $scanned,
			),
			'ids'     => $ids,
		);
	}

	/**
	 * Normalise a segment id.
	 */
	private function slug( string $value ): string {
		return trim( (string) preg_replace( '/[^a-z0-9_\-]+/', '-', strtolower( $value ) ), '-' );
	}
}
