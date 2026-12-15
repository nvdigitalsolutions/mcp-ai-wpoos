<?php

/**
 * WorkspaceSnapshotStoreInterface over `nvoos_crm_workspace_snapshots`.
 *
 * One row per (tenant, workspace). `sections()` is the applied map; `persist()`
 * upserts the row. Tenancy is the model's global scope, so one estate cannot
 * read another's snapshot.
 *
 * @package Nvoos\Laravel
 * @since   1.9.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Adapter;

use Nvoos\Core\Domain\Contract\WorkspaceSnapshotStoreInterface;
use Nvoos\Laravel\Models\CrmWorkspaceSnapshot;

class CrmWorkspaceSnapshotStore implements WorkspaceSnapshotStoreInterface {

	/**
	 * {@inheritDoc}
	 */
	public function sections( string $workspaceId ): array {
		$row = CrmWorkspaceSnapshot::query()->where( 'workspace_id', $workspaceId )->first();

		if ( null === $row ) {
			return array();
		}

		$sections = $row->getAttribute( 'sections' );

		return is_array( $sections ) ? $sections : array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function persist( string $workspaceId, array $sections, array $unknown ): void {
		$row = CrmWorkspaceSnapshot::query()->firstOrNew( array( 'workspace_id' => $workspaceId ) );

		$row->fill(
			array(
				'sections' => $sections,
				'unknown'  => $unknown,
			)
		);

		$row->save();
	}
}
