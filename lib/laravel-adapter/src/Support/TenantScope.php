<?php

/**
 * The package-side tenancy seam.
 *
 * The adapter's models live in this package, so they cannot read the host's
 * request-scoped `TenantContext` directly — the Testbench harness boots the
 * package with no host application at all. The host registers a resolver at
 * boot; when none is registered every row belongs to `default`, which is the
 * correct single-estate behaviour.
 *
 * The resolver is a *callable*, not a stored value: it is invoked per query, so
 * a long-lived Octane worker asks the host again for each request instead of
 * pinning the first estate it saw. That is the same defect class the host's
 * `TenantContext` resets exist to prevent.
 *
 * @package Nvoos\Laravel
 * @since   1.8.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Support;

final class TenantScope {

	/**
	 * Host resolver, or null for the default estate.
	 *
	 * @var (callable(): string)|null
	 */
	private static $resolver = null;

	/**
	 * Register the host's tenant resolver.
	 *
	 * Passing null restores the single-estate default (used by tests).
	 *
	 * @param (callable(): string)|null $resolver Resolver.
	 */
	public static function resolveUsing( ?callable $resolver ): void {
		self::$resolver = $resolver;
	}

	/**
	 * The estate the current operation belongs to.
	 */
	public static function current(): string {
		if ( null !== self::$resolver ) {
			$tenant = (string) ( self::$resolver )();

			return '' === $tenant ? 'default' : $tenant;
		}

		return 'default';
	}
}
