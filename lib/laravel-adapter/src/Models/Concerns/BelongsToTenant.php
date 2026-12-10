<?php

/**
 * Tenant scope for package-owned CRM models.
 *
 * Every read is filtered to the estate the host's resolver reports, and every
 * create is stamped with it. `tenant_id` is never mass-assignable: it must not
 * be settable from a request body, or one estate could write a row into
 * another.
 *
 * @package Nvoos\Laravel
 * @since   1.8.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Nvoos\Laravel\Support\TenantScope;

trait BelongsToTenant {

	/**
	 * Register the global scope and the create-time stamp.
	 */
	protected static function bootBelongsToTenant(): void {
		static::addGlobalScope(
			'tenant',
			static function ( Builder $query ): void {
				$query->where(
					$query->getModel()->getTable() . '.tenant_id',
					TenantScope::current()
				);
			}
		);

		static::creating(
			static function ( Model $model ): void {
				if ( null === $model->getAttribute( 'tenant_id' ) || '' === (string) $model->getAttribute( 'tenant_id' ) ) {
					$model->setAttribute( 'tenant_id', TenantScope::current() );
				}
			}
		);
	}
}
