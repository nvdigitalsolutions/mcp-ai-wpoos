<?php

/**
 * DndStoreInterface over the estate's `nvoos_crm_dnd` table.
 *
 * `get()` returns null when no record exists (the caller treats that as the
 * normal clear state), and a stored row that the value object cannot understand
 * comes back as `unknown` rather than an exception — a broken row must fail
 * closed, not block every send with a 500.
 *
 * @package Nvoos\Laravel
 * @since   1.9.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Adapter;

use Nvoos\Core\Domain\Contract\DndStoreInterface;
use Nvoos\Core\Domain\Crm\DndState;
use Nvoos\Laravel\Models\CrmDnd;

class CrmDndStore implements DndStoreInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get( int $contactId ): ?DndState {
		if ( $contactId <= 0 ) {
			return null;
		}

		$row = CrmDnd::query()->where( 'contact_id', $contactId )->first();

		return null === $row ? null : $this->state( $row );
	}

	/**
	 * {@inheritDoc}
	 */
	public function save( int $contactId, DndState $state ): DndState {
		if ( $contactId <= 0 ) {
			return $state;
		}

		$row = CrmDnd::query()->firstOrNew( array( 'contact_id' => $contactId ) );

		$row->fill(
			array(
				'status'      => $state->status,
				'scope'       => $state->scope,
				'direction'   => $state->direction,
				'channels'    => array_values( $state->channels ),
				'reason_code' => $state->reasonCode,
				'note'        => $state->note,
				'set_by'      => $state->setBy,
			)
		);

		$row->save();

		return $this->state( $row );
	}

	/**
	 * {@inheritDoc}
	 */
	public function forget( int $contactId ): void {
		if ( $contactId <= 0 ) {
			return;
		}

		CrmDnd::query()->where( 'contact_id', $contactId )->delete();
	}

	/**
	 * Map a row to the shared value object.
	 */
	private function state( CrmDnd $row ): DndState {
		$channels = $row->getAttribute( 'channels' );
		$updated  = $row->getAttribute( 'updated_at' );

		return DndState::fromArray(
			array(
				'status'      => (string) $row->getAttribute( 'status' ),
				'scope'       => (string) $row->getAttribute( 'scope' ),
				'direction'   => (string) $row->getAttribute( 'direction' ),
				'channels'    => is_array( $channels ) ? $channels : array(),
				'reason_code' => (string) $row->getAttribute( 'reason_code' ),
				'note'        => (string) $row->getAttribute( 'note' ),
				'set_by'      => (int) $row->getAttribute( 'set_by' ),
				'updated_at'  => $updated instanceof \DateTimeInterface ? $updated->format( 'c' ) : '',
			)
		);
	}
}
