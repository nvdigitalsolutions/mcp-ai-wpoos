<?php
/**
 * Renders the form-ingress conformance matrix from its fixture table.
 *
 * `lib/forms-core/tests/fixtures/verdicts.php` is the single source of truth;
 * this script emits the reviewable Markdown beside it. `--check` fails when the
 * committed Markdown is stale, so a fixture change cannot land without the
 * matrix following it (the same drift-gate pattern the token and docs budgets
 * use in this repo).
 *
 * Usage:
 *   php bin/render-verdict-matrix.php           # rewrite the Markdown
 *   php bin/render-verdict-matrix.php --check   # exit 1 when stale
 *
 * Exit 0 = up to date; exit 1 = stale or the fixture is malformed.
 *
 * @package WP_MCP_AI
 */

declare( strict_types=1 );

$root     = dirname( __DIR__ );
$fixtures = $root . '/lib/forms-core/tests/fixtures/verdicts.php';
$target   = $root . '/lib/forms-core/tests/fixtures/verdicts.md';
$check    = in_array( '--check', array_slice( $argv, 1 ), true );

if ( ! is_readable( $fixtures ) ) {
	fwrite( STDERR, "✗ Fixture table not found: {$fixtures}\n" );
	exit( 1 );
}

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_include -- Local fixture, not a remote include.
$rows = require $fixtures;

if ( ! is_array( $rows ) || array() === $rows ) {
	fwrite( STDERR, "✗ Fixture table must return a non-empty array.\n" );
	exit( 1 );
}

/**
 * Render one expect value for the matrix's Detail column.
 *
 * @param mixed $value Value.
 * @return string
 */
function vrm_detail_value( $value ): string {
	if ( is_bool( $value ) ) {
		return $value ? 'true' : 'false';
	}
	if ( is_array( $value ) ) {
		return (string) wp_json_encode_compat( $value );
	}
	return (string) $value;
}

/**
 * Minimal JSON encoder (the repo has wp_json_encode only inside WordPress).
 *
 * @param mixed $value Value.
 * @return string
 */
function wp_json_encode_compat( $value ): string {
	$encoded = json_encode( $value, JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- CLI script outside WordPress.
	return false === $encoded ? '{}' : $encoded;
}

$out   = array();
$out[] = '# Form-ingress conformance matrix';
$out[] = '';
$out[] = '> Generated from `verdicts.php` by `bin/render-verdict-matrix.php`.';
$out[] = '> Do not edit by hand — change the fixture and re-run the generator.';
$out[] = '';
$out[] = 'Both bridges assert against these rows, so a behaviour change in one';
$out[] = 'product without the other fails CI (Proposal 171 §6.4).';
$out[] = '';
$out[] = '| # | Gate | Case | Verdict | Reason | Status | Detail |';
$out[] = '|---:|---|---|---|---|---:|---|';

$index = 0;
$bad   = 0;

foreach ( $rows as $row ) {
	if ( ! is_array( $row ) || ! isset( $row['gate'], $row['name'], $row['expect'] ) || ! is_array( $row['expect'] ) ) {
		fwrite( STDERR, "✗ Row #{$index} is missing gate/name/expect.\n" );
			++$bad;
			++$index;
		continue;
	}

	if ( ! isset( $row['expect']['verdict'] ) ) {
		fwrite( STDERR, "✗ Row '{$row['name']}' has no expect.verdict.\n" );
			++$bad;
			++$index;
		continue;
	}

	++$index;

	$expect  = $row['expect'];
	$reason  = isset( $expect['reason'] ) ? (string) $expect['reason'] : '';
	$status  = isset( $expect['status'] ) ? (string) (int) $expect['status'] : '';
	$details = array();

	foreach ( $expect as $key => $value ) {
		if ( in_array( $key, array( 'verdict', 'reason', 'status' ), true ) ) {
			continue;
		}
		$details[] = $key . '=' . vrm_detail_value( $value );
	}

	$out[] = sprintf(
		'| %d | %s | %s | %s | %s | %s | %s |',
		$index,
		(string) $row['gate'],
		(string) $row['name'],
		(string) $expect['verdict'],
		$reason,
		$status,
		implode( ' ', $details )
	);
}

$rendered = implode( "\n", $out ) . "\n";

if ( $bad > 0 ) {
	fwrite( STDERR, "✗ {$bad} malformed row(s) — fix the fixture table.\n" );
	exit( 1 );
}

if ( $check ) {
	$current = is_readable( $target ) ? (string) file_get_contents( $target ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.

	if ( $current !== $rendered ) {
		fwrite( STDERR, "✗ verdicts.md is stale — run: php bin/render-verdict-matrix.php\n" );
		exit( 1 );
	}

	echo "✅ Conformance matrix is up to date (" . count( $rows ) . " rows).\n";
	exit( 0 );
}

$written = file_put_contents( $target, $rendered ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local file.

if ( false === $written ) {
	fwrite( STDERR, "✗ Could not write {$target}\n" );
	exit( 1 );
}

echo "✅ Wrote {$target} (" . count( $rows ) . " rows).\n";
exit( 0 );
