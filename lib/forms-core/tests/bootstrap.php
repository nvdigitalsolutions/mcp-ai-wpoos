<?php

/**
 * PHPUnit bootstrap for nvoos/forms-core.
 *
 * There is no WordPress here on purpose. This package is the framework-agnostic
 * half of the two bridges: it decides, the adapters act. A bootstrap that
 * loaded WordPress would hide exactly the coupling the domain-purity gate
 * exists to prevent, and would make the package untestable outside a WP
 * checkout.
 *
 * The autoloader is registered by hand rather than requiring
 * `../vendor/autoload.php` so the suite runs with the monorepo's PHPUnit and no
 * `composer install` inside the package.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

spl_autoload_register(
	static function (string $class_name): void {
		$prefix = 'Nvoos\\FormsCore\\';
		$length = strlen($prefix);

		if (0 !== strncmp($prefix, $class_name, $length)) {
			return;
		}

		$relative = substr($class_name, $length);
		$path     = __DIR__ . '/../src/' . str_replace('\\', '/', $relative) . '.php';

		if (is_file($path)) {
			require $path;
		}
	}
);

// Refuse to run against a WordPress host. If a stray `ABSPATH` ever appears in
// the bootstrap's environment, the purity claim is no longer being tested.
if (defined('ABSPATH')) {
	fwrite(STDERR, "forms-core tests must run without WordPress loaded.\n");
	exit(1);
}
