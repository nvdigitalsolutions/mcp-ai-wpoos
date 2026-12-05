#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Generate a merge-ready CREDITS.md dependency draft.
 *
 * The output is a starting point, not the canonical file: CREDITS.md carries
 * narrative context (license boundaries, distribution tiers, per-product
 * notices) that a manifest walk cannot infer. Merge the tables you need and
 * keep the prose curated.
 *
 * Usage:
 *   node bin/generate-credits.mjs                 # writes CREDITS.draft.md
 *   node bin/generate-credits.mjs --stdout        # print to stdout
 *   node bin/generate-credits.mjs --json          # machine-readable inventory
 *   node bin/generate-credits.mjs --section=pro-npm
 *
 * @package WP_MCP_AI
 */

import fs from 'node:fs';
import path from 'node:path';
import {
	collectInventory,
	loadScope,
} from './lib/credits-inventory.mjs';

const args = process.argv.slice( 2 );
const flags = new Set( args );
const stdout = flags.has( '--stdout' );
const jsonOutput = flags.has( '--json' );
const sectionFilter = args
	.filter( ( arg ) => arg.startsWith( '--section=' ) )
	.map( ( arg ) => arg.slice( '--section='.length ) );

const root = process.cwd();
const scope = loadScope( root );
const inventory = collectInventory( root, scope );

if ( jsonOutput ) {
	process.stdout.write( `${ JSON.stringify( inventory, null, 2 ) }\n` );
	process.exit( 0 );
}

/**
 * Escape a Markdown table cell.
 *
 * @param {string} value Cell value.
 * @return {string} Escaped value.
 */
function cell( value ) {
	const text = value === undefined || value === null || '' === value ? '—' : String( value );
	return text.replace( /\|/g, '\\|' );
}

/**
 * Render a section as a Markdown table.
 *
 * @param {object} section Inventory section.
 * @return {string} Markdown block.
 */
function renderSection( section ) {
	const lines = [];
	lines.push( `### ${ section.label } (\`${ section.id }\`)` );
	lines.push( '' );
	lines.push( `Manifests: ${ section.manifests.map( ( file ) => `\`${ file }\`` ).join( ', ' ) }` );
	lines.push( '' );

	if ( 0 === section.packages.length ) {
		lines.push( '_No third-party runtime packages._' );
		lines.push( '' );
		return lines.join( '\n' );
	}

	lines.push( '| Package | Version | License | Upstream |' );
	lines.push( '|---------|---------|---------|----------|' );
	for ( const pkg of section.packages ) {
		lines.push(
			`| \`${ cell( pkg.name ) }\` | ${ cell( pkg.version ) } | ${ cell( pkg.license ) } | ${ pkg.upstream ? `<${ cell( pkg.upstream ) }>` : '—' } |`
		);
	}
	lines.push( '' );
	return lines.join( '\n' );
}

const sections = inventory.sections.filter(
	( section ) => 0 === sectionFilter.length || sectionFilter.includes( section.id )
);

const output = [];
output.push( '# CREDITS.md — generated dependency draft' );
output.push( '' );
output.push(
	`> Generated from \`credits.scope.json\` on ${ new Date().toISOString().slice( 0, 10 ) }.`
);
output.push( '>' );
output.push( '> This is a merge aid, not the canonical file. CREDITS.md keeps the' );
output.push( '> distribution tiers, license boundaries, and per-product notices.' );
output.push( '' );

let total = 0;
for ( const section of sections ) {
	total += section.packages.length;
	output.push( renderSection( section ) );
}

output.push( '---' );
output.push( '' );
output.push( '## Product inventory' );
output.push( '' );
for ( const product of inventory.products ) {
	output.push( `* ${ product.name } — \`${ product.path }\`` );
}
output.push( '' );
output.push( '## Pointer-only inventories' );
output.push( '' );
for ( const pointer of inventory.pointers ) {
	output.push( `* \`${ pointer.manifest }\` — ${ pointer.reason }` );
}
output.push( '' );
output.push( '## Intentionally excluded (development-only)' );
output.push( '' );
for ( const entry of inventory.excluded ) {
	output.push( `* \`${ entry.glob }\` — ${ entry.reason }` );
}
output.push( '' );

const markdown = output.join( '\n' );

if ( stdout ) {
	process.stdout.write( markdown );
} else {
	const outFile = path.join( root, 'CREDITS.draft.md' );
	fs.writeFileSync( outFile, markdown );
	console.log(
		`Wrote CREDITS.draft.md (${ total } package(s) across ${ sections.length } section(s)).`
	);
}
