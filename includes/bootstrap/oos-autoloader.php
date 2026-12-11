<?php
/**
 * OOS PSR-4 Autoloader Bootstrap
 *
 * Registers the PSR-4 autoloader for the cross-platform engine packages
 * (`lib/core` and `lib/wordpress-adapter`) as early as possible.
 *
 * This lives in its own bootstrap file because the Pro addon loads from
 * `includes/bootstrap/loader.php` and, when the CRM toolkit is enabled,
 * requires support classes that `implements` `Nvoos\Core\` contracts at
 * declaration time. `includes/bootstrap/oos-bridge.php` registers the same
 * autoloader, but it is required *after* `loader.php` — too late for those
 * classes, which surfaced as an activation fatal ("Interface ... not
 * found"). Both entry points `require_once` this file, so the autoloader is
 * registered exactly once per request.
 *
 * @package WP_MCP_AI
 * @since   1.2.34
 *
 * @license GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The engine's domain DTOs are `final readonly class` (PHP 8.2). On PHP 8.1
// the engine is unavailable by design (see oos-bridge.php); skip the
// autoloader rather than risk a parse error on first resolution.
if ( PHP_VERSION_ID < 80200 ) {
	return;
}

// Guard: the lib/ directory is excluded from WordPress.org base builds.
// Only the full (complete) build ships with the cross-platform extraction.
if ( ! is_dir( WP_MCP_AI_PATH . 'lib/core/src/' ) || ! is_dir( WP_MCP_AI_PATH . 'lib/wordpress-adapter/src/' ) ) {
	return;
}

// Register PSR-4 autoloading for the extraction packages. Where Composer
// already maps the namespaces, its autoloader (registered first) wins and
// this is inert; it exists so the namespaces also resolve on installs built
// without the packages' own vendor directories.
spl_autoload_register(
	function ( string $class_name ): void {
		$prefixes = array(
			'Nvoos\\Core\\'      => WP_MCP_AI_PATH . 'lib/core/src/',
			'Nvoos\\WordPress\\' => WP_MCP_AI_PATH . 'lib/wordpress-adapter/src/',
		);

		foreach ( $prefixes as $prefix => $base_dir ) {
			$len = strlen( $prefix );
			if ( strncmp( $prefix, $class_name, $len ) !== 0 ) {
				continue;
			}

			$file = $base_dir . str_replace( '\\', '/', substr( $class_name, $len ) ) . '.php';
			if ( file_exists( $file ) ) {
				require $file;
				return;
			}
		}
	}
);
