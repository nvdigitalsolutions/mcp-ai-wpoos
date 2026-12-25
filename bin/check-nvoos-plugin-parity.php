<?php
/**
 * Cross-plugin parity check — NV oOS commerce + MCP libraries (Proposal 232).
 *
 * The five standalone NV oOS wp.org plugins share two copy-in libraries
 * (see docs/project/templates/): the 5-class vendor checkout stack and the
 * standalone MCP server (controller + tools + discovery + routes). Each copy
 * is mechanically ported with a per-plugin prefix, so a fix that lands in one
 * port must land in all of them — this script makes that drift visible.
 *
 * It compares the STRUCTURE (class methods + constants) of the shared-skeleton
 * files across the ported plugins and against the canonical template. Per-plugin
 * surfaces that legitimately differ (the MCP tool definitions, the checkout's
 * copy/URLs, serverInfo name) are not compared byte-for-byte.
 *
 * Run as: php bin/check-nvoos-plugin-parity.php
 *
 * Exit codes (mirroring bin/check-chat-parity.php):
 *   0 - parity: no drift
 *   1 - drift detected (a shared-skeleton file differs in methods/constants)
 *   2 - cannot verify (a template or plugin file is missing)
 *
 * @package WP_MCP_AI
 * @since   1.2.42
 */

declare(strict_types=1);

/**
 * Plugins under test and their per-plugin identifier tokens.
 *
 * `mcp`   => whether the plugin carries the MCP library.
 * `comm`  => whether the plugin carries the commerce library.
 */
$plugins = array(
	'design-system'  => array(
		'suffix'   => 'Design_System',
		'includes' => __DIR__ . '/../addons/nvoos-design-system/includes',
		'mcp'      => true,
		'comm'     => true,
	),
	'forge-bridge'   => array(
		'suffix'   => 'Forge_Bridge',
		'includes' => __DIR__ . '/../plugins/nvoos-forge-bridge/includes',
		'mcp'      => true,
		'comm'     => true,
	),
	'media-studio'   => array(
		'suffix'   => 'Media_Studio',
		'includes' => __DIR__ . '/../addons/media-studio/includes',
		'mcp'      => true,
		'comm'     => true,
	),
	'content-graph'  => array(
		'suffix'   => 'Content_Graph',
		'includes' => __DIR__ . '/../plugins/nvoos-content-graph/includes',
		'mcp'      => true,
		'comm'     => false,
	),
);

$template_root = __DIR__ . '/../docs/project/templates';
$templates     = array(
	'mcp'    => array(
		'mcp'            => $template_root . '/mcp-server/class-PREFIX-mcp.php',
		'mcp-routes'     => $template_root . '/mcp-server/class-PREFIX-mcp-routes.php',
		'mcp-discovery'  => $template_root . '/mcp-server/class-PREFIX-mcp-discovery.php',
	),
	'comm'   => array(
		'checkout'           => $template_root . '/vendor-commerce/class-PREFIX-checkout.php',
		'checkout-client'    => $template_root . '/vendor-commerce/class-PREFIX-checkout-client.php',
		'checkout-license'   => $template_root . '/vendor-commerce/class-PREFIX-checkout-license.php',
		'checkout-installer' => $template_root . '/vendor-commerce/class-PREFIX-checkout-installer.php',
		'checkout-rest'      => $template_root . '/vendor-commerce/class-PREFIX-checkout-rest.php',
	),
);

/**
 * Extract the method names + constants a PHP file declares, sorted.
 *
 * @param string $file Absolute path.
 * @return string[] Sorted inventory, e.g. ['const:FOO', 'function:bar'].
 */
function nvoos_parity_inventory( string $file ) : array {
	$source = (string) file_get_contents( $file );
	$items  = array();

	if ( preg_match_all( '/^\s*(?:public|protected|private)?\s*(?:static\s+)?function\s+([a-zA-Z_][a-zA-Z0-9_]*)/m', $source, $m ) ) {
		foreach ( $m[1] as $fn ) {
			$items[] = 'function:' . $fn;
		}
	}
	if ( preg_match_all( '/^\s*(?:public|protected|private)?\s*const\s+([A-Z][A-Z0-9_]*)/m', $source, $m ) ) {
		foreach ( $m[1] as $const ) {
			$items[] = 'const:' . $const;
		}
	}

	sort( $items );
	return array_values( array_unique( $items ) );
}

/**
 * Resolve the per-plugin file for a role.
 *
 * @param array  $plugin Plugin metadata (suffix + includes).
 * @param string $role   Role slug (e.g. 'mcp-routes').
 * @param string $dir    Subdirectory under includes (e.g. 'mcp' or 'checkout').
 * @return string|null Absolute path or null when absent.
 */
function nvoos_parity_file( array $plugin, string $role, string $dir ) : ?string {
	$glob = glob( $plugin['includes'] . '/' . $dir . '/class-*-' . $role . '.php' );
	if ( ! $glob ) {
		return null;
	}
	return $glob[0];
}

$drift   = array();
$missing = array();
$checked = 0;

foreach ( $templates as $group => $roles ) {
	$subdir = ( 'mcp' === $group ) ? 'mcp' : 'checkout';
	foreach ( $roles as $role => $template ) {
		if ( ! file_exists( $template ) ) {
			$missing[] = "template $group/$role missing: $template";
			continue;
		}
		$canonical = nvoos_parity_inventory( $template );

		foreach ( $plugins as $name => $plugin ) {
			if ( 'mcp' === $group && empty( $plugin['mcp'] ) ) {
				continue;
			}
			if ( 'comm' === $group && empty( $plugin['comm'] ) ) {
				continue;
			}

			$file = nvoos_parity_file( $plugin, $role, $subdir );
			if ( null === $file ) {
				$missing[] = "$name: $group/$role file not found";
				continue;
			}
			$checked++;

			$inventory = nvoos_parity_inventory( $file );
			$missing_methods = array_diff( $canonical, $inventory );
			$extra_methods   = array_diff( $inventory, $canonical );

			if ( $missing_methods || $extra_methods ) {
				$drift[] = array(
					'plugin'  => $name,
					'role'    => "$group/$role",
					'missing' => array_values( $missing_methods ),
					'extra'   => array_values( $extra_methods ),
				);
			}
		}
	}
}

// The mcp-tools role is intentionally per-plugin (different tool surfaces).
// Assert only the shared contract: definitions() + call() exist in every port.
$mcp_tools_missing = array();
foreach ( $plugins as $name => $plugin ) {
	if ( empty( $plugin['mcp'] ) ) {
		continue;
	}
	$file = nvoos_parity_file( $plugin, 'mcp-tools', 'mcp' );
	if ( null === $file ) {
		$mcp_tools_missing[] = "$name: mcp-tools file not found";
		continue;
	}
	$inv = nvoos_parity_inventory( $file );
	foreach ( array( 'function:definitions', 'function:call' ) as $required ) {
		if ( ! in_array( $required, $inv, true ) ) {
			$mcp_tools_missing[] = "$name: mcp-tools missing $required";
		}
	}
	// No unexpanded template placeholders may survive a port.
	$source = (string) file_get_contents( $file );
	if ( preg_match( '/<prefix>|<PREFIX>|prefix_mcp_/', $source ) ) {
		$drift[] = array(
			'plugin'  => $name,
			'role'    => 'mcp/mcp-tools',
			'missing' => array( 'unexpanded placeholder token' ),
			'extra'   => array(),
		);
	}
}

// Placeholder guard across every ported file (checkout + mcp).
foreach ( $plugins as $name => $plugin ) {
	foreach ( array( 'mcp', 'checkout' ) as $dir ) {
		foreach ( glob( $plugin['includes'] . '/' . $dir . '/class-*.php' ) ?: array() as $file ) {
			$source = (string) file_get_contents( $file );
			if ( preg_match( '/<prefix>|<PREFIX>|<slug>|<rest_namespace>|prefix_mcp_/', $source ) ) {
				$drift[] = array(
					'plugin'  => $name,
					'role'    => $dir . '/' . basename( $file ),
					'missing' => array( 'unexpanded placeholder token' ),
					'extra'   => array(),
				);
			}
		}
	}
}

// ─── Report ───────────────────────────────────────────────────────────

echo "NV oOS commerce + MCP parity check (Proposal 232)\n";
echo "Checked $checked shared-skeleton files against the canonical template.\n\n";

if ( $drift ) {
	echo "DRIFT DETECTED:\n";
	foreach ( $drift as $row ) {
		echo "  - {$row['plugin']} :: {$row['role']}\n";
		foreach ( $row['missing'] as $item ) {
			echo "      missing: $item\n";
		}
		foreach ( $row['extra'] as $item ) {
			echo "      extra:   $item\n";
		}
	}
	echo "\n";
}
if ( $mcp_tools_missing ) {
	echo "MCP TOOLS CONTRACT:\n";
	foreach ( $mcp_tools_missing as $item ) {
		echo "  - $item\n";
	}
	echo "\n";
}
if ( $missing ) {
	echo "CANNOT VERIFY:\n";
	foreach ( $missing as $item ) {
		echo "  - $item\n";
	}
	echo "\n";
}

if ( $missing ) {
	exit( 2 );
}
if ( $drift || $mcp_tools_missing ) {
	exit( 1 );
}

echo "PARITY: all ports match the shared skeleton.\n";
exit( 0 );
