<?php

/**
 * AssociationRegistryInterface over `nvoos_crm_associations`.
 *
 * `link()` is idempotent: the unique key plus `firstOrCreate()` means a repeat
 * returns the existing edge. Cardinality is the service's rule, not the store's.
 *
 * @package Nvoos\Laravel
 * @since   1.9.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Adapter;

use Nvoos\Core\Domain\Contract\AssociationRegistryInterface;
use Nvoos\Core\Domain\Crm\AssociationType;
use Nvoos\Laravel\Models\CrmAssociation;

class CrmAssociationRegistry implements AssociationRegistryInterface {

	/**
	 * {@inheritDoc}
	 */
	public function types(): array {
		return AssociationType::defaults();
	}

	/**
	 * {@inheritDoc}
	 */
	public function findType( string $fromType, string $toType, string $relation ): ?AssociationType {
		foreach ( $this->types() as $type ) {
			if ( $type->fromType === $fromType && $type->toType === $toType && $type->relation === $relation ) {
				return $type;
			}
		}

		return null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function link( AssociationType $type, int $fromId, int $toId, array $meta = array() ): array {
		$row = CrmAssociation::query()->firstOrCreate(
			array(
				'from_type' => $type->fromType,
				'from_id'   => $fromId,
				'to_type'   => $type->toType,
				'to_id'     => $toId,
				'relation'  => $type->relation,
			),
			array( 'meta' => array() === $meta ? new \stdClass() : $meta )
		);

		return $this->row( $row );
	}

	/**
	 * {@inheritDoc}
	 */
	public function unlink( AssociationType $type, int $fromId, int $toId ): bool {
		return CrmAssociation::query()
			->where( 'from_type', $type->fromType )
			->where( 'from_id', $fromId )
			->where( 'to_type', $type->toType )
			->where( 'to_id', $toId )
			->where( 'relation', $type->relation )
			->delete() > 0;
	}

	/**
	 * {@inheritDoc}
	 */
	public function edges( string $type, int $id, ?string $relation = null ): array {
		return $this->list( 'from_type', 'from_id', $type, $id, $relation );
	}

	/**
	 * {@inheritDoc}
	 */
	public function incoming( string $type, int $id, ?string $relation = null ): array {
		return $this->list( 'to_type', 'to_id', $type, $id, $relation );
	}

	/**
	 * {@inheritDoc}
	 */
	public function findEdge( string $fromType, int $fromId, string $toType, int $toId, string $relation ): ?array {
		$row = CrmAssociation::query()
			->where( 'from_type', $fromType )
			->where( 'from_id', $fromId )
			->where( 'to_type', $toType )
			->where( 'to_id', $toId )
			->where( 'relation', $relation )
			->first();

		return null === $row ? null : $this->row( $row );
	}

	/**
	 * Shared list query.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function list( string $typeColumn, string $idColumn, string $type, int $id, ?string $relation ): array {
		$query = CrmAssociation::query()
			->where( $typeColumn, $type )
			->where( $idColumn, $id )
			->orderByDesc( 'id' );

		if ( null !== $relation && '' !== $relation ) {
			$query->where( 'relation', $relation );
		}

		$rows = $query->get()->all();

		return array_map( array( $this, 'row' ), $rows );
	}

	/**
	 * Normalise a row.
	 *
	 * @return array<string, mixed>
	 */
	private function row( CrmAssociation $row ): array {
		$meta    = $row->getAttribute( 'meta' );
		$created = $row->getAttribute( 'created_at' );

		return array(
			'id'         => (int) $row->getKey(),
			'from_type'  => (string) $row->getAttribute( 'from_type' ),
			'from_id'    => (int) $row->getAttribute( 'from_id' ),
			'to_type'    => (string) $row->getAttribute( 'to_type' ),
			'to_id'      => (int) $row->getAttribute( 'to_id' ),
			'relation'   => (string) $row->getAttribute( 'relation' ),
			'meta'       => is_array( $meta ) ? $meta : array(),
			'created_at' => $created instanceof \DateTimeInterface ? $created->format( 'c' ) : '',
		);
	}
}
