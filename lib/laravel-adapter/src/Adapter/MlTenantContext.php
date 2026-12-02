<?php
/**
 * Laravel adapter: tenant scope for ML storage.
 *
 * Every ML model and alias query is scoped to the current tenant. The default
 * tenant is 0, which is the correct value for single-tenant installs and keeps
 * the unique `(tenant_id, alias)` constraint meaningful.
 *
 * @package Nvoos\Laravel
 * @since   3.2.0
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Adapter;

final class MlTenantContext {

	/**
	 * @param int $tenantId Tenant id; negative values collapse to 0.
	 */
	public function __construct( private readonly int $tenantId = 0 ) {
	}

	/**
	 * Current tenant id.
	 */
	public function id(): int {
		return max( 0, $this->tenantId );
	}
}
