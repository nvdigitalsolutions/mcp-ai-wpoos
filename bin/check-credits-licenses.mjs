#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Gate strong-copyleft packages in proprietary bundles.
 *
 * Check the strong-copyleft boundary in shipped dependency bundles.
 *
 * A GPL/AGPL package inside a proprietary bundle is not automatically a
 * violation (separate-process use can be aggregation), but it is never
 * accidental. This gate requires every such package to have an explicit entry
 * in the “Attribution Exceptions & License Constraints” section of CREDITS.md.
 *
 * LGPL is not flagged: it is designed for separate libraries and is already
 * listed in the Pro PHP table. AGPL inside the AGPL-licensed algorave addon is
 * allowed because the combined work carries the same license.
 *
 * Usage: node bin/check-credits-licenses.mjs [--warn]
 *
 * @package WP_MCP_AI
 */

import fs from 'node:fs';
import path from 'node:path';
import {
	collectInventory,
	loadScope,
} from './lib/credits-inventory.mjs';

const warnOnly = process.argv.slice( 2 ).includes( '--warn' );
const root = process.cwd();
const scope = loadScope( root );
const inventory = collectInventory( root, scope );
const credits = fs.readFileSync(
	path.join( root, scope.creditFile || 'CREDITS.md' ),
	'utf8'
);

/** Sections that are distributed under a proprietary / UNLICENSED license. */
const PROPRIETARY_SECTIONS = new Set( [
	'pro-php',
	'pro-npm',
	'pro-vendor',
	'pro-spa-v2',
	'pro-spa-legacy',
	'pro-dpi-proxy',
	'pro-yfinance',
	'addon-canvas',
	'addon-cloud-worker',
	'addon-media-worker',
	'addon-nvoos-astro-bridge',
	'addon-saas-controller',
	'addon-schedule-anything-spa',
	'addon-tenant-router',
	'example-complete-velocity',
	'example-pro-spa-vite',
	'example-service-exchange',
	'example-vite-demo',
	'example-dictate',
	'example-frappe-bridge',
] );

/** Match GPL-2/3 and AGPL-2/3, but deliberately not LGPL. */
const STRONG_COPYLEFT = /\b(?:A?GPL-[23]\.[0-9])/i;

/**
 * Extract the attribution-exceptions section from CREDITS.md.
 *
 * @return {string} Section body, or an empty string when absent.
 */
function exceptionsSection() {
	const start = credits.indexOf( '## Attribution Exceptions' );
	if ( -1 === start ) {
		return '';
	}
	const rest = credits.slice( start + 3 );
	const next = rest.search( /\n## / );
	return -1 === next ? rest : rest.slice( 0, next );
}

const exceptions = exceptionsSection();
const violations = [];

for ( const section of inventory.sections ) {
	if ( ! PROPRIETARY_SECTIONS.has( section.id ) ) {
		continue;
	}

	for ( const pkg of section.packages ) {
		if ( ! STRONG_COPYLEFT.test( pkg.license ) ) {
			continue;
		}
		if ( ! exceptions.includes( pkg.name ) ) {
			violations.push( {
				section: section.label,
				name: pkg.name,
				version: pkg.version,
				license: pkg.license,
			} );
		}
	}
}

if ( 0 === violations.length ) {
	console.log(
		'check-credits-licenses: OK — every strong-copyleft package in a proprietary bundle has an explicit exception in CREDITS.md.'
	);
} else {
	console.error(
		`check-credits-licenses: ${ violations.length } strong-copyleft package(s) in proprietary bundles lack an explicit exception:`
	);
	for ( const entry of violations ) {
		console.error(
			`  - [${ entry.section }] ${ entry.name }@${ entry.version } (${ entry.license })`
		);
	}
	console.error(
		'\nAdd each package to the “Attribution Exceptions & License Constraints” section of CREDITS.md with the rationale, or change the bundle.'
	);
}

if ( warnOnly ) {
	process.exit( 0 );
}

process.exit( 0 === violations.length ? 0 : 1 );
