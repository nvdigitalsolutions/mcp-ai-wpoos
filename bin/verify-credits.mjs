#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Scope-aware attribution verifier for CREDITS.md.
 *
 * Verify that every package in `credits.scope.json` appears in CREDITS.md.
 *
 * Replaces the old shell checker, which only scanned four manifests. This
 * version walks every shipped surface declared in the scope file, including
 * standalone addons, plugins, packages, libs, examples, Python manifests,
 * and the generated Pro vendor manifest.
 *
 * Usage:
 *   node bin/verify-credits.mjs            # strict
 *   node bin/verify-credits.mjs --warn     # warning-only (exit 0)
 *   node bin/verify-credits.mjs --versions # also check version strings
 *   node bin/verify-credits.mjs --json     # machine-readable report
 *   node bin/verify-credits.mjs --verbose  # per-section counts + exclusions
 *
 * @package WP_MCP_AI
 */

import fs from 'node:fs';
import path from 'node:path';
import {
	collectInventory,
	loadScope,
} from './lib/credits-inventory.mjs';

const args = new Set( process.argv.slice( 2 ) );
const warnOnly = args.has( '--warn' );
const checkVersions = args.has( '--versions' );
const jsonOutput = args.has( '--json' );
const verbose = args.has( '--verbose' );

const root = process.cwd();
const scope = loadScope( root );
const creditsFile = path.join( root, scope.creditFile || 'CREDITS.md' );

if ( ! fs.existsSync( creditsFile ) ) {
	console.error( `FATAL: ${ creditsFile } is missing.` );
	process.exit( 2 );
}

const credits = fs.readFileSync( creditsFile, 'utf8' );
const creditLines = credits.split( /\r?\n/ );
const inventory = collectInventory( root, scope );

const missing = [];
const versionMismatches = [];
const pointerMissing = [];
const productMissing = [];
let checked = 0;

/**
 * Return the lines of CREDITS.md that mention a package name.
 *
 * @param {string} name Package name.
 * @return {string[]} Matching lines.
 */
function linesFor( name ) {
	return creditLines.filter( ( line ) => line.includes( name ) );
}

for ( const section of inventory.sections ) {
	for ( const pkg of section.packages ) {
		checked++;
		if ( ! credits.includes( pkg.name ) ) {
			missing.push( {
				section: section.label,
				name: pkg.name,
				version: pkg.version,
			} );
			continue;
		}

		if ( ! checkVersions || ! pkg.version ) {
			continue;
		}

		const lines = linesFor( pkg.name );
		const matched = lines.some( ( line ) => {
			const normalised = line.replace( /\\\|/g, '|' );
			return normalised.includes( pkg.version );
		} );
		if ( ! matched ) {
			versionMismatches.push( {
				section: section.label,
				name: pkg.name,
				expected: pkg.version,
				lines: lines.slice( 0, 3 ),
			} );
		}
	}
}

for ( const pointer of inventory.pointers ) {
	if ( ! credits.includes( pointer.mention ) ) {
		pointerMissing.push( {
			section: 'pointer',
			name: pointer.mention,
			reason: pointer.reason,
		} );
	}
}

for ( const product of inventory.products ) {
	if ( ! credits.includes( product.mention ) ) {
		productMissing.push( {
			section: 'product',
			name: product.name,
			path: product.path,
		} );
	}
}

const failures =
	missing.length +
	versionMismatches.length +
	pointerMissing.length +
	productMissing.length;

if ( jsonOutput ) {
	process.stdout.write(
		`${ JSON.stringify(
			{
				ok: 0 === failures,
				checked,
				sections: inventory.sections.map( ( section ) => ( {
					id: section.id,
					label: section.label,
					manifests: section.manifests,
					packages: section.packages.length,
				} ) ),
				pointers: inventory.pointers.length,
				excluded: inventory.excluded.length,
				products: inventory.products.length,
				missing,
				versionMismatches,
				pointerMissing,
				productMissing,
			},
			null,
			2
		) }\n`
	);
} else {
	if ( verbose ) {
		console.log( 'CREDITS inventory' );
		console.log( '================' );
		for ( const section of inventory.sections ) {
			console.log(
				`  ${ section.label.padEnd( 30 ) } ${ String( section.packages.length ).padStart( 3 ) } package(s)  [${ section.manifest }]`
			);
		}
		if ( inventory.excluded.length ) {
			console.log( '\nExcluded from scope (intentional):' );
			for ( const entry of inventory.excluded ) {
				console.log( `  - ${ entry.glob }: ${ entry.reason }` );
			}
		}
		console.log( '' );
	}

	if ( 0 === failures ) {
		console.log(
			`verify-credits: OK — ${ checked } package(s) across ${ inventory.sections.length } section(s) are present in ${ scope.creditFile }.`
		);
	} else {
		console.error(
			`verify-credits: ${ missing.length } missing, ${ versionMismatches.length } version mismatch(es), ${ pointerMissing.length } missing pointer(s), ${ productMissing.length } missing product(s).`
		);

		if ( missing.length ) {
			console.error( '\nMissing attribution entries:' );
			for ( const entry of missing ) {
				console.error(
					`  - [${ entry.section }] ${ entry.name }${ entry.version ? `@${ entry.version }` : '' }`
				);
			}
		}

		if ( versionMismatches.length ) {
			console.error( '\nVersion mismatches (package is credited, but not at the locked/declared version):' );
			for ( const entry of versionMismatches ) {
				console.error(
					`  - [${ entry.section }] ${ entry.name }: expected "${ entry.expected }"`
				);
				for ( const line of entry.lines ) {
					console.error( `      credited: ${ line.trim().slice( 0, 180 ) }` );
				}
			}
		}

		if ( pointerMissing.length ) {
			console.error( '\nMissing pointer mentions:' );
			for ( const entry of pointerMissing ) {
				console.error( `  - ${ entry.name } — ${ entry.reason }` );
			}
		}

		if ( productMissing.length ) {
			console.error( '\nMissing product sections:' );
			for ( const entry of productMissing ) {
				console.error( `  - ${ entry.name } (${ entry.path })` );
			}
		}

		console.error( '\nUpdate CREDITS.md (and the matching addon README / notice file) before merging.' );
	}
}

if ( warnOnly ) {
	process.exit( 0 );
}

process.exit( 0 === failures ? 0 : 1 );
