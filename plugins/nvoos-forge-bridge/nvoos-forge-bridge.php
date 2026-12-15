<?php
/**
 * Plugin Name: NV oOS Forge Bridge
 * Plugin URI:  https://nvdigitalsolutions.com/wpoos
 * Description: Rebuild webhook + preview tokens for sites generated with the NV oOS Astro Forge, plus a form submission bridge for forged JetFormBuilder / Elementor Pro forms and a read-only export of the redirect rules stored by Redirection / Rank Math. Fires a signed GitHub repository_dispatch when content changes (debounced), verifies inbound rebuild triggers with HMAC, mints single-use preview tokens, dispatches static-site form submissions to the native form handlers (origin allowlist, rate limit, honeypot/timestamp, optional Turnstile), normalizes stored redirects for the static build, and publishes a bounded media-library inventory (with alt-text write-back) for the forged site's media manifest.
 * Version:     0.8.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: NV Digital Solutions
 * Author URI:  https://nvdigitalsolutions.com
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: nvoos-forge-bridge
 * Domain Path: /languages
 *
 * @package NvoosForgeBridge
 *
 * Copyright (c) 2026 NV Digital Solutions (https://nvdigitalsolutions.com)
 * This plugin is licensed under the GNU General Public License v3 or later.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Plugin version. */
define( 'NVOOS_FORGE_BRIDGE_VERSION', '0.8.0' );

/** Absolute path to this plugin file. */
define( 'NVOOS_FORGE_BRIDGE_FILE', __FILE__ );

/** Absolute path to the plugin directory. */
define( 'NVOOS_FORGE_BRIDGE_PATH', plugin_dir_path( __FILE__ ) );

/** URL of the plugin directory. */
define( 'NVOOS_FORGE_BRIDGE_URL', plugin_dir_url( __FILE__ ) );

/**
 * Autoload NvoosForgeBridge\{Short_Name} classes from
 * includes/class-nvoos-forge-bridge-{short-name}.php.
 *
 * @param string $class Fully-qualified class name.
 * @return void
 */
spl_autoload_register(
	function ( $fqcn ) {
		$prefix = 'NvoosForgeBridge\\';
		if ( 0 !== strpos( $fqcn, $prefix ) ) {
			return;
		}
		$relative = substr( $fqcn, strlen( $prefix ) );
		$parts    = explode( '\\', $relative );
		$short    = array_pop( $parts );
		$file     = 'class-nvoos-forge-bridge-' . strtolower( str_replace( '_', '-', $short ) ) . '.php';
		$dirs     = array_map(
			function ( $part ) {
				return strtolower( str_replace( '_', '-', $part ) );
			},
			$parts
		);
		$path     = NVOOS_FORGE_BRIDGE_PATH . 'includes/' . implode( '/', $dirs );
		if ( $dirs ) {
			$path .= '/';
		}
		$path .= $file;
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);

/**
 * Directories the shared nvoos/forms-core package may live in.
 *
 * The built artefact ships the package under vendor/ (a wp.org install cannot
 * run Composer). A source checkout keeps it at lib/forms-core beside plugins/,
 * and that fallback is registered only when composer.json is present — which a
 * source checkout has and a built artefact does not.
 *
 * @return string[]
 */
function nvoos_forge_bridge_forms_core_roots() {
	$roots = array( NVOOS_FORGE_BRIDGE_PATH . 'vendor/nvoos/forms-core/src/' );

	if ( is_readable( NVOOS_FORGE_BRIDGE_PATH . 'composer.json' ) ) {
		$roots[] = dirname( NVOOS_FORGE_BRIDGE_PATH, 2 ) . '/lib/forms-core/src/';
	}

	return $roots;
}

/**
 * Autoload Nvoos\FormsCore\* from the bundled package.
 *
 * Registered separately from the plugin autoloader because the package is a
 * different vendor namespace with a different layout. Nothing resolves if the
 * package is absent, so an install that predates it keeps working.
 *
 * @param string $fqcn Fully-qualified class name.
 * @return void
 */
spl_autoload_register(
	function ( $fqcn ) {
		$prefix = 'Nvoos\\FormsCore\\';
		if ( 0 !== strpos( $fqcn, $prefix ) ) {
			return;
		}

		$relative = str_replace( '\\', '/', substr( $fqcn, strlen( $prefix ) ) ) . '.php';

		foreach ( nvoos_forge_bridge_forms_core_roots() as $root ) {
			if ( is_readable( $root . $relative ) ) {
				require_once $root . $relative;
				return;
			}
		}
	}
);

// Boot on plugins_loaded — idempotent and safe when the file is loaded late
// (the bundle/fleet loaders can include plugins after init already fired).
add_action( 'plugins_loaded', array( 'NvoosForgeBridge\\Plugin', 'init' ) );
if ( did_action( 'plugins_loaded' ) ) {
	NvoosForgeBridge\Plugin::init();
}

// Claim engine: create/upgrade the tables, and expose maintenance commands.
register_activation_hook(
	__FILE__,
	static function () {
		\NvoosForgeBridge\Claims\Schema::install();
		\NvoosForgeBridge\Claims\Expiry::ensure_scheduled();
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		\NvoosForgeBridge\Claims\Expiry::unschedule();
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( class_exists( 'NvoosForgeBridge\Claims\Schema' ) ) {
			\NvoosForgeBridge\Claims\Schema::maybe_upgrade();
		}
	},
	20
);

if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'NvoosForgeBridge\Claims_CLI' ) ) {
	\WP_CLI::add_command( 'nvoos-claims', 'NvoosForgeBridge\Claims_CLI' );
}

if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'NvoosForgeBridge\Brands_CLI' ) ) {
	\WP_CLI::add_command( 'nvoos-brands', 'NvoosForgeBridge\Brands_CLI' );
}
