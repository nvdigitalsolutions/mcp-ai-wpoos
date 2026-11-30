<?php
/**
 * npm metadata-parity gate for `packages/` (Proposal 174, Phase 0.2).
 *
 * Two sources of truth describe every published package: the package's own
 * `package.json`, and — for anything the official MCP Registry serves — its
 * `server.json`. A third describes the licence: `.github/docs-scopes.json`
 * carries a per-scope `fallback` that `bin/add-spdx-headers.php` stamps onto
 * every file header. When these disagree, the *published* metadata is the one
 * consumers act on, and nothing in the repository notices.
 *
 * That is not hypothetical. The registry record for
 * `io.github.nvdigitalsolutions/nvoos-mcp-bridge` read `0.1.0-alpha.4` while
 * npm served `0.1.0-alpha.5`, so anyone discovering the package through the
 * registry installed a release behind. This gate closes that class.
 *
 * Asserted per package:
 *
 *   1. `license` is present and syntactically an SPDX expression.
 *   2. `license` equals the fallback of its most specific docs-scopes scope
 *      (a `null` fallback means the manifest defers to the package).
 *   3. When `server.json` exists: `name` matches `mcpName`, `version` matches
 *      the package version, and the `packages[0]` entry names the same
 *      identifier and version.
 *
 * Usage:
 *   php bin/check-npm-parity.php            Fail on any mismatch.
 *   php bin/check-npm-parity.php --report   Print findings, always exit 0.
 *   php bin/check-npm-parity.php --help     Show this help.
 *
 * @package WP_MCP_AI
 * @since   2.9.0
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare( strict_types=1 );

$root = dirname( __DIR__ );

$report_only = in_array( '--report', $argv, true );

if ( in_array( '--help', $argv, true ) ) {
	echo "npm metadata parity (Proposal 174)\n\n";
	echo "  php bin/check-npm-parity.php            Fail on any mismatch.\n";
	echo "  php bin/check-npm-parity.php --report   Print only, exit 0.\n";
	exit( 0 );
}

/**
 * Read and decode a JSON file.
 *
 * @param string $path Absolute path.
 * @return array<string, mixed>|null Decoded map, or null when unreadable/invalid.
 */
function nvoos_read_json( string $path ): ?array {
	if ( ! is_readable( $path ) ) {
		return null;
	}

	$raw = file_get_contents( $path );
	if ( false === $raw ) {
		return null;
	}

	$data = json_decode( $raw, true );

	return is_array( $data ) ? $data : null;
}

/**
 * Reduce a docs-scopes glob to the directory prefix it governs.
 *
 * `packages/**\/*.{ts,tsx}` becomes `packages/`.
 * `packages/x/**\/*.js`    becomes `packages/x/`.
 *
 * @param string $glob Scope path glob.
 * @return string Directory prefix ending in a slash, or '' when unknown.
 */
function nvoos_scope_prefix( string $glob ): string {
	$star = strpos( $glob, '*' );
	if ( false === $star ) {
		return '';
	}

	$head = substr( $glob, 0, $star );
	$last = strrpos( $head, '/' );

	return false === $last ? '' : substr( $head, 0, $last + 1 );
}

/**
 * Whether a string looks like a single SPDX licence or a compound expression.
 *
 * Deliberately permissive about identifiers and strict about structure: the
 * failure this catches is free text ("see LICENSE", "UNLICENSED") masquerading
 * as a licence, which no scanner can evaluate.
 *
 * @param string $value Candidate expression.
 * @return bool
 */
function nvoos_is_spdx_expression( string $value ): bool {
	$value = trim( $value );
	if ( '' === $value ) {
		return false;
	}

	$id = '[A-Za-z0-9][A-Za-z0-9.+-]*';

	return (bool) preg_match( '/^' . $id . '(?:\s+(?:AND|OR|WITH)\s+' . $id . ')*$/', $value );
}

$scopes_file = $root . '/.github/docs-scopes.json';
$scopes_data = nvoos_read_json( $scopes_file );

if ( null === $scopes_data || empty( $scopes_data['scopes'] ) ) {
	fwrite( STDERR, "Cannot read .github/docs-scopes.json — cannot resolve licence fallbacks.\n" );
	exit( 1 );
}

// Flatten scopes to prefix => fallback, keeping the most specific per prefix.
$fallbacks = array();
foreach ( $scopes_data['scopes'] as $scope ) {
	if ( ! isset( $scope['paths'][0] ) ) {
		continue;
	}

	$prefix = nvoos_scope_prefix( (string) $scope['paths'][0] );
	if ( '' === $prefix ) {
		continue;
	}

	$fallbacks[ $prefix ] = isset( $scope['fallback'] ) ? $scope['fallback'] : null;
}

$manifests = glob( $root . '/packages/*/package.json' );
sort( $manifests );

if ( empty( $manifests ) ) {
	fwrite( STDERR, "No packages/*/package.json found — nothing to check.\n" );
	exit( 1 );
}

$failures = array();
$checked  = 0;

echo "npm metadata parity\n";
echo "===================\n\n";

foreach ( $manifests as $manifest_path ) {
	$dir      = basename( dirname( $manifest_path ) );
	$relative = 'packages/' . $dir . '/';
	$pkg      = nvoos_read_json( $manifest_path );

	if ( null === $pkg ) {
		$failures[] = $relative . 'package.json is not valid JSON';
		continue;
	}

	++$checked;

	$name     = isset( $pkg['name'] ) ? (string) $pkg['name'] : '';
	$version  = isset( $pkg['version'] ) ? (string) $pkg['version'] : '';
	$licence  = isset( $pkg['license'] ) ? (string) $pkg['license'] : '';
	$mcp_name = isset( $pkg['mcpName'] ) ? (string) $pkg['mcpName'] : '';
	$issues   = array();

	if ( '' === $name || '' === $version ) {
		$issues[] = 'missing name or version';
	}

	// 1. SPDX syntax.
	if ( ! nvoos_is_spdx_expression( $licence ) ) {
		$issues[] = sprintf( 'license "%s" is not a valid SPDX expression', $licence );
	}

	// 2. Manifest agreement — most specific prefix wins.
	$matched_prefix = '';
	foreach ( array_keys( $fallbacks ) as $prefix ) {
		if ( str_starts_with( $relative, $prefix ) && strlen( $prefix ) > strlen( $matched_prefix ) ) {
			$matched_prefix = $prefix;
		}
	}

	if ( '' === $matched_prefix ) {
		$issues[] = 'no docs-scopes entry covers this package';
	} elseif ( is_string( $fallbacks[ $matched_prefix ] ) && '' !== $fallbacks[ $matched_prefix ] ) {
		$expected = $fallbacks[ $matched_prefix ];
		if ( $licence !== $expected ) {
			$issues[] = sprintf(
				'license "%s" disagrees with manifest fallback "%s" (%s)',
				$licence,
				$expected,
				$matched_prefix
			);
		}
	}

	// 3. Registry record agreement.
	$server_path = dirname( $manifest_path ) . '/server.json';
	if ( is_readable( $server_path ) ) {
		$server = nvoos_read_json( $server_path );

		if ( null === $server ) {
			$issues[] = 'server.json is not valid JSON';
		} else {
			if ( empty( $server['$schema'] ) ) {
				$issues[] = 'server.json declares no $schema';
			}

			$server_name    = isset( $server['name'] ) ? (string) $server['name'] : '';
			$server_version = isset( $server['version'] ) ? (string) $server['version'] : '';

			if ( '' === $mcp_name ) {
				$issues[] = 'server.json exists but package.json declares no mcpName';
			} elseif ( $server_name !== $mcp_name ) {
				$issues[] = sprintf( 'server.json name "%s" != mcpName "%s"', $server_name, $mcp_name );
			}

			if ( $server_version !== $version ) {
				$issues[] = sprintf(
					'server.json version "%s" != package version "%s"',
					$server_version,
					$version
				);
			}

			$entry = ( isset( $server['packages'][0] ) && is_array( $server['packages'][0] ) )
				? $server['packages'][0]
				: null;

			if ( null === $entry ) {
				$issues[] = 'server.json declares no packages[0] entry';
			} else {
				$entry_id      = isset( $entry['identifier'] ) ? (string) $entry['identifier'] : '';
				$entry_version = isset( $entry['version'] ) ? (string) $entry['version'] : '';

				if ( $entry_id !== $name ) {
					$issues[] = sprintf( 'server.json packages[0].identifier "%s" != "%s"', $entry_id, $name );
				}
				if ( $entry_version !== $version ) {
					$issues[] = sprintf(
						'server.json packages[0].version "%s" != package version "%s"',
						$entry_version,
						$version
					);
				}
			}
		}
	}

	if ( empty( $issues ) ) {
		printf( "  OK    %-46s %s (%s)\n", $name, $version, $licence );
		continue;
	}

	printf( "  FAIL  %-46s %s\n", $name, $version );
	foreach ( $issues as $issue ) {
		$failures[] = $relative . ': ' . $issue;
		printf( "          - %s\n", $issue );
	}
}

echo "\n";

if ( 0 === count( $failures ) ) {
	printf( "All %d package(s) consistent.\n", $checked );
	exit( 0 );
}

printf( "%d issue(s) across %d package(s):\n\n", count( $failures ), $checked );
foreach ( $failures as $failure ) {
	printf( "  - %s\n", $failure );
}

if ( $report_only ) {
	echo "\n(--report: not failing the build)\n";
	exit( 0 );
}

echo "\nFix the package or the manifest — never the gate.\n";
exit( 1 );
