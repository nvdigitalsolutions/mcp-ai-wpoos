#!/usr/bin/env php
<?php

/**
 * Tenant-schema classification check.
 *
 * Proposal 177 D3-2. Every relation the pilot can reach must be classified:
 *
 *   - `tenant`  — carries a tenant column, and that column leads an index.
 *   - `shared`  — deliberately not tenant-scoped (currencies, countries).
 *   - `system`  — migrations, queue, and other tool-owned tables.
 *
 * An unclassified relation fails the check. So does a tenant relation with no
 * tenant column, a tenant column that is missing from the DDL, or an index that
 * does not lead with the tenant column (the OWASP guidance for multi-tenant
 * schemas).
 *
 * ## Usage
 *
 *   php bin/check-tenant-schema.php --manifest=<path> [--ddl=<path>] [--default-schema=public]
 *   php bin/check-tenant-schema.php --self-test
 *
 * The manifest is the source of truth for classification; the DDL is optional
 * and, when supplied, is cross-checked against it. Exit codes: 0 pass, 1 fail,
 * 2 usage error.
 *
 * @package WP_MCP_AI
 * @since   1.2.29
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

const TENANT_SCHEMA_CLASSIFICATIONS = array( 'tenant', 'shared', 'system' );
const TENANT_SCHEMA_RELATION        = '/^[a-z_][a-z0-9_]*\.[a-z_][a-z0-9_]*$/';
const TENANT_SCHEMA_COLUMN          = '/^[a-z_][a-z0-9_]{0,63}$/';

/**
 * Load and decode a manifest.
 *
 * @param string $path Manifest path.
 * @return array<string, mixed>
 */
function tenant_schema_load_manifest( string $path ): array {
	if ( ! is_file( $path ) ) {
		throw new RuntimeException( 'Manifest not found: ' . $path );
	}

	$raw = file_get_contents( $path );

	if ( false === $raw ) {
		throw new RuntimeException( 'Manifest is unreadable: ' . $path );
	}

	$decoded = json_decode( $raw, true );

	if ( ! is_array( $decoded ) ) {
		throw new RuntimeException( 'Manifest is not valid JSON: ' . $path );
	}

	return $decoded;
}

/**
 * Extract table blocks, columns, and indexes from a SQL DDL file.
 *
 * Handles the two shapes the pilot uses: a MySQL dump (unqualified, backticked
 * names, inline KEY lines) and a PostgreSQL dump (schema-qualified, double
 * quoted names, separate CREATE INDEX statements).
 *
 * @param string $ddl            DDL text.
 * @param string $default_schema Schema used for unqualified names.
 * @return array<string, array{columns: array<string, bool>, indexes: list<list<string>>}>
 */
function tenant_schema_extract( string $ddl, string $default_schema ): array {
	$ddl    = str_replace( array( "\r\n", "\r" ), "\n", $ddl );
	$tables = array();

	$pattern = '/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(?:[`"]?([a-zA-Z_][a-zA-Z0-9_]*)[`"]?\s*\.\s*)?[`"]?([a-zA-Z_][a-zA-Z0-9_]*)[`"]?\s*\(/i';

	if ( preg_match_all( $pattern, $ddl, $matches, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $matches[0] as $index => $match ) {
			$schema = isset( $matches[1][ $index ][0] ) && '' !== $matches[1][ $index ][0]
				? strtolower( $matches[1][ $index ][0] )
				: strtolower( $default_schema );
			$name   = strtolower( $matches[2][ $index ][0] );
			$key    = $schema . '.' . $name;

			$start = $match[1] + strlen( $match[0] );
			$end   = strpos( $ddl, "\n)", $start );

			if ( false === $end ) {
				$end = strpos( $ddl, ');', $start );
			}

			$block = false === $end ? substr( $ddl, $start ) : substr( $ddl, $start, $end - $start );

			$tables[ $key ] = array(
				'columns' => tenant_schema_columns( $block ),
				'indexes' => tenant_schema_indexes( $block ),
			);
		}
	}

	// PostgreSQL emits indexes as separate statements.
	if ( preg_match_all( '/CREATE\s+(?:UNIQUE\s+)?INDEX\s+[`"]?([a-zA-Z0-9_]+)[`"]?\s+ON\s+(?:[`"]?([a-zA-Z_][a-zA-Z0-9_]*)[`"]?\s*\.\s*)?[`"]?([a-zA-Z_][a-zA-Z0-9_]*)[`"]?\s*\(([^)]*)\)/i', $ddl, $matches, PREG_SET_ORDER ) ) {
		foreach ( $matches as $match ) {
			$schema = '' !== (string) $match[2] ? strtolower( $match[2] ) : strtolower( $default_schema );
			$key    = $schema . '.' . strtolower( $match[3] );

			if ( isset( $tables[ $key ] ) ) {
				$tables[ $key ]['indexes'][] = tenant_schema_column_list( $match[4] );
			}
		}
	}

	return $tables;
}

/**
 * Column names declared in a table block.
 *
 * @param string $block Table body.
 * @return array<string, bool>
 */
function tenant_schema_columns( string $block ): array {
	$columns = array();
	$lines   = preg_split( '/\n/', $block );

	foreach ( (array) $lines as $line ) {
		$line = trim( $line );
		$line = rtrim( $line, ',' );

		if ( '' === $line ) {
			continue;
		}

		if ( 1 === preg_match( '/^(?:CONSTRAINT|PRIMARY|UNIQUE|KEY|INDEX|FOREIGN|CHECK|EXCLUDE)\b/i', $line ) ) {
			continue;
		}

		if ( 1 === preg_match( '/^[`"]?([a-zA-Z_][a-zA-Z0-9_]*)[`"]?\s+[a-zA-Z]/', $line, $match ) ) {
			$columns[ strtolower( $match[1] ) ] = true;
		}
	}

	return $columns;
}

/**
 * Index column lists declared inside a table block.
 *
 * @param string $block Table body.
 * @return list<list<string>>
 */
function tenant_schema_indexes( string $block ): array {
	$indexes = array();

	if ( preg_match_all( '/(?:PRIMARY\s+KEY|UNIQUE\s+KEY|UNIQUE\s+INDEX|KEY|INDEX)\s*[`"]?[a-zA-Z0-9_]*[`"]?\s*\(([^)]*)\)/i', $block, $matches ) ) {
		foreach ( $matches[1] as $list ) {
			$indexes[] = tenant_schema_column_list( $list );
		}
	}

	return $indexes;
}

/**
 * Normalise a comma-separated index column list.
 *
 * @param string $list Raw list.
 * @return list<string>
 */
function tenant_schema_column_list( string $list ): array {
	$columns = array();

	foreach ( explode( ',', $list ) as $column ) {
		$column = trim( $column );
		$column = preg_replace( '/\s+(ASC|DESC)$/i', '', $column );
		$column = trim( (string) $column, "`\" \t" );

		if ( '' !== $column ) {
			$columns[] = strtolower( $column );
		}
	}

	return $columns;
}

/**
 * Check a manifest (and optionally a DDL) and return failures.
 *
 * @param array<string, mixed> $manifest Manifest.
 * @param array<string, array{columns: array<string, bool>, indexes: list<list<string>>}>|null $tables DDL tables.
 * @return list<string>
 */
function tenant_schema_check( array $manifest, ?array $tables ): array {
	$failures = array();

	if ( 1 !== (int) ( $manifest['version'] ?? 0 ) ) {
		$failures[] = 'Manifest version must be 1.';
	}

	$entries = $manifest['tables'] ?? null;

	if ( ! is_array( $entries ) || array() === $entries ) {
		$failures[] = 'Manifest must list at least one relation.';

		return $failures;
	}

	$classified = array();

	foreach ( $entries as $index => $entry ) {
		if ( ! is_array( $entry ) ) {
			$failures[] = sprintf( 'Entry %d is not an object.', (int) $index );
			continue;
		}

		$relation       = strtolower( trim( (string) ( $entry['relation'] ?? '' ) ) );
		$classification = strtolower( trim( (string) ( $entry['classification'] ?? '' ) ) );

		if ( 1 !== preg_match( TENANT_SCHEMA_RELATION, $relation ) ) {
			$failures[] = sprintf( 'Entry %d has an invalid relation: %s', (int) $index, $relation );
			continue;
		}

		if ( isset( $classified[ $relation ] ) ) {
			$failures[] = 'Duplicate relation: ' . $relation;
			continue;
		}

		if ( ! in_array( $classification, TENANT_SCHEMA_CLASSIFICATIONS, true ) ) {
			$failures[] = 'Unclassified relation: ' . $relation . ' (classification must be tenant, shared, or system).';
			continue;
		}

		$classified[ $relation ] = $classification;

		$tenant_column = isset( $entry['tenant_column'] ) ? strtolower( trim( (string) $entry['tenant_column'] ) ) : '';

		if ( 'tenant' === $classification ) {
			if ( '' === $tenant_column || 1 !== preg_match( TENANT_SCHEMA_COLUMN, $tenant_column ) ) {
				$failures[] = 'Tenant relation ' . $relation . ' must declare a valid tenant_column.';
			}

			if ( true !== ( $entry['indexed'] ?? false ) ) {
				$failures[] = 'Tenant relation ' . $relation . ' must declare indexed: true.';
			}
		} elseif ( '' !== $tenant_column || isset( $entry['indexed'] ) ) {
			$failures[] = $relation . ' is ' . $classification . ' and must not declare tenant_column or indexed.';
		}

		if ( null === $tables || 'tenant' !== $classification || '' === $tenant_column ) {
			continue;
		}

		if ( ! isset( $tables[ $relation ] ) ) {
			$failures[] = 'Tenant relation is missing from the DDL: ' . $relation;
			continue;
		}

		$table = $tables[ $relation ];

		if ( ! isset( $table['columns'][ $tenant_column ] ) ) {
			$failures[] = 'Tenant column ' . $tenant_column . ' is missing from ' . $relation . '.';
			continue;
		}

		if ( ! tenant_schema_leads_an_index( $table['indexes'], $tenant_column ) ) {
			$failures[] = 'Tenant column ' . $tenant_column . ' does not lead an index on ' . $relation . '.';
		}
	}

	if ( null !== $tables ) {
		foreach ( array_keys( $tables ) as $relation ) {
			if ( ! isset( $classified[ $relation ] ) ) {
				$failures[] = 'Unclassified table in the DDL: ' . $relation;
			}
		}
	}

	return $failures;
}

/**
 * Whether a column is the first column of at least one index.
 *
 * @param list<list<string>> $indexes Index column lists.
 * @param string             $column  Column.
 * @return bool
 */
function tenant_schema_leads_an_index( array $indexes, string $column ): bool {
	foreach ( $indexes as $columns ) {
		if ( array() !== $columns && $columns[0] === $column ) {
			return true;
		}
	}

	return false;
}

/**
 * Run the built-in pass/fail fixtures.
 *
 * @return list<string>
 */
function tenant_schema_self_test(): array {
	$failures = array();

	$ddl = "CREATE TABLE `orders` (\n"
		. "  `order_id` BIGINT NOT NULL,\n"
		. "  `tenant_id` VARCHAR(64) NOT NULL,\n"
		. "  `placed_at` DATETIME NOT NULL,\n"
		. "  PRIMARY KEY (`order_id`),\n"
		. "  KEY `tenant_placed` (`tenant_id`, `placed_at`)\n"
		. ");\n"
		. "CREATE TABLE `currencies` (\n"
		. "  `code` CHAR(3) NOT NULL\n"
		. ");\n";

	$manifest = array(
		'version' => 1,
		'tables'  => array(
			array(
				'relation'       => 'app.orders',
				'classification' => 'tenant',
				'tenant_column'  => 'tenant_id',
				'indexed'        => true,
			),
			array(
				'relation'       => 'app.currencies',
				'classification' => 'shared',
			),
		),
	);

	$tables = tenant_schema_extract( $ddl, 'app' );

	if ( array() !== tenant_schema_check( $manifest, $tables ) ) {
		$failures[] = 'Self-test: the valid fixture must pass.';
	}

	$unclassified = $manifest;
	$unclassified['tables'] = array( $manifest['tables'][0] );

	if ( ! tenant_schema_has_failure( tenant_schema_check( $unclassified, $tables ), 'Unclassified table' ) ) {
		$failures[] = 'Self-test: an unclassified DDL table must fail.';
	}

	$missing_column = $manifest;
	$missing_column['tables'][0]['tenant_column'] = 'account_id';

	if ( ! tenant_schema_has_failure( tenant_schema_check( $missing_column, $tables ), 'is missing from app.orders' ) ) {
		$failures[] = 'Self-test: a missing tenant column must fail.';
	}

	$not_leading = $manifest;
	$not_leading['tables'][0]['tenant_column'] = 'placed_at';

	if ( ! tenant_schema_has_failure( tenant_schema_check( $not_leading, $tables ), 'does not lead an index' ) ) {
		$failures[] = 'Self-test: a non-leading tenant index must fail.';
	}

	$unclassified_entry = $manifest;
	$unclassified_entry['tables'][1]['classification'] = 'maybe';

	if ( ! tenant_schema_has_failure( tenant_schema_check( $unclassified_entry, null ), 'Unclassified relation' ) ) {
		$failures[] = 'Self-test: an unknown classification must fail.';
	}

	return $failures;
}

/**
 * Whether any failure contains a needle.
 *
 * @param list<string> $failures Failures.
 * @param string       $needle   Needle.
 * @return bool
 */
function tenant_schema_has_failure( array $failures, string $needle ): bool {
	foreach ( $failures as $failure ) {
		if ( false !== strpos( $failure, $needle ) ) {
			return true;
		}
	}

	return false;
}

// ─── Entry point ──────────────────────────────────────────────────────

if ( PHP_SAPI !== 'cli' ) {
	exit( 2 );
}

$options = getopt( '', array( 'manifest:', 'ddl::', 'default-schema::', 'self-test', 'json' ) );

if ( isset( $options['self-test'] ) ) {
	$failures = tenant_schema_self_test();

	if ( array() === $failures ) {
		fwrite( STDOUT, "tenant-schema self-test: OK\n" );
		exit( 0 );
	}

	foreach ( $failures as $failure ) {
		fwrite( STDERR, $failure . "\n" );
	}

	exit( 1 );
}

$manifest_path = isset( $options['manifest'] ) ? (string) $options['manifest'] : '';

if ( '' === $manifest_path ) {
	fwrite( STDERR, "Usage: php bin/check-tenant-schema.php --manifest=<path> [--ddl=<path>] [--default-schema=public] [--json]\n" );
	exit( 2 );
}

$default_schema = isset( $options['default-schema'] ) ? (string) $options['default-schema'] : 'public';
$tables         = null;

try {
	$manifest = tenant_schema_load_manifest( $manifest_path );

	if ( isset( $options['ddl'] ) && '' !== (string) $options['ddl'] ) {
		$ddl = file_get_contents( (string) $options['ddl'] );

		if ( false === $ddl ) {
			throw new RuntimeException( 'DDL is unreadable: ' . (string) $options['ddl'] );
		}

		$tables = tenant_schema_extract( $ddl, $default_schema );
	}
} catch ( RuntimeException $error ) {
	fwrite( STDERR, $error->getMessage() . "\n" );
	exit( 2 );
}

$failures = tenant_schema_check( $manifest, $tables );

if ( isset( $options['json'] ) ) {
	fwrite( STDOUT, (string) json_encode( array( 'ok' => array() === $failures, 'failures' => $failures ), JSON_PRETTY_PRINT ) . "\n" );
} elseif ( array() === $failures ) {
	fwrite( STDOUT, 'tenant-schema: OK (' . count( $manifest['tables'] ) . " relations, " . ( null === $tables ? 'manifest only' : count( $tables ) . ' DDL tables' ) . ")\n" );
} else {
	foreach ( $failures as $failure ) {
		fwrite( STDERR, '[tenant-schema] ' . $failure . "\n" );
	}
}

exit( array() === $failures ? 0 : 1 );
