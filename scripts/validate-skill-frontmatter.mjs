#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Validate SKILL.md frontmatter across the repo + global skill roots.
 *
 * Catches the failure mode that silently removes skills from Zed's catalog:
 * invalid YAML in frontmatter (e.g. an unquoted description containing
 * ": "), missing/unterminated delimiters, name/directory mismatches,
 * non-string descriptions, and an over-budget description payload (Zed drops
 * the alphabetically-last skills once the catalog is full).
 *
 * Requires the `yaml` package (root devDependency; CI installs it into
 * scripts/node_modules). Run from the repo root:
 *
 * Usage: npm run validate:skills
 */

import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { parse } from 'yaml';

const REPO_ROOT = fileURLToPath( new URL( '..', import.meta.url ) );

/** os.homedir() can throw (uv_os_homedir ENOENT) on stripped Windows envs. */
function safeHomedir() {
	try {
		return os.homedir();
	} catch {
		return '';
	}
}

const HOME_DIR = process.env.USERPROFILE || process.env.HOME || safeHomedir();

const ROOTS = [
	{ label: 'repo', dir: path.join( REPO_ROOT, '.agents/skills' ) },
	// Global root is machine-local (not in CI). Resolve it from the home
	// directory on Windows/macOS/Linux — never hardcode an operator path, and
	// never fall back to the relative `.agents/skills` (on CI that resolves to
	// the repo's own skills and double-counts them as "global").
	{ label: 'global', dir: HOME_DIR ? path.join( HOME_DIR, '.agents/skills' ) : '' },
];

function extractFrontmatter( text ) {
	const lines = text.split( /\r?\n/ );
	if ( lines[ 0 ] !== '---' ) {
		return { error: 'missing opening --- delimiter' };
	}
	const close = lines.indexOf( '---', 1 );
	if ( close === -1 ) {
		return { error: 'missing closing --- delimiter' };
	}
	return { yaml: lines.slice( 1, close ).join( '\n' ), bodyLines: lines.length - close - 1 };
}

const problems = [];
const rows = [];
let totalDescBytes = 0;

for ( const root of ROOTS ) {
	if ( ! root.dir || ! path.isAbsolute( root.dir ) || ! fs.existsSync( root.dir ) ) {
		continue;
	}
	for ( const dir of fs.readdirSync( root.dir ) ) {
		const file = path.join( root.dir, dir, 'SKILL.md' );
		if ( ! fs.existsSync( file ) ) {
			continue;
		}
		const rel = `${ root.label }:${ dir }`;
		const text = fs.readFileSync( file, 'utf8' );
		const extracted = extractFrontmatter( text );
		if ( extracted.error ) {
			problems.push( { rel, issue: extracted.error } );
			continue;
		}

		let data;
		try {
			data = parse( extracted.yaml );
		} catch ( error ) {
			const line = error.linePos?.[ 0 ]?.line ?? '?';
			const col = error.linePos?.[ 0 ]?.col ?? '?';
			problems.push( {
				rel,
				issue: `YAML parse error at ${ line }:${ col } — ${ error.message.split( '\n' )[ 0 ] }`,
			} );
			continue;
		}

		if ( ! data || typeof data !== 'object' ) {
			problems.push( { rel, issue: 'frontmatter did not parse to an object' } );
			continue;
		}
		if ( typeof data.name !== 'string' || data.name.trim() === '' ) {
			problems.push( { rel, issue: 'missing name' } );
		} else {
			if ( data.name !== dir ) {
				problems.push( { rel, issue: `name "${ data.name }" does not match directory` } );
			}
			if ( data.name.length > 64 ) {
				problems.push( { rel, issue: `name is ${ data.name.length } chars (max 64)` } );
			}
			if ( ! /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test( data.name ) ) {
				problems.push( {
					rel,
					issue: 'name must be lowercase a-z/0-9 with single hyphens (no leading/trailing/double hyphen)',
				} );
			}
		}
		if ( typeof data.description !== 'string' || data.description.trim() === '' ) {
			problems.push( { rel, issue: 'missing or non-string description' } );
		} else {
			if ( data.description.length > 1024 ) {
				problems.push( {
					rel,
					issue: `description is ${ data.description.length } chars (max 1024)`,
				} );
			}
			totalDescBytes += Buffer.byteLength( data.description, 'utf8' );
			rows.push( { rel, bytes: Buffer.byteLength( data.description, 'utf8' ) } );
		}
	}
}

rows.sort( ( a, b ) => b.bytes - a.bytes );

/**
 * Description-payload budget.
 *
 * Zed's catalog ceiling is not the nominal ~50 KB: the tail of the alphabet is
 * dropped well before that. Observed on 2026-11-15 — 92 skills totalling
 * 47,759 B shipped fine, but 48,279 B silently dropped wp-security-deep,
 * wp-security-secrets and wp-utf8-text. Enforce a level that leaves real
 * headroom rather than rediscovering the cliff in Zed.
 */
const DESC_BUDGET_BYTES = 46000;

if ( problems.length ) {
	console.log( `Frontmatter problems (${ problems.length }):` );
	for ( const problem of problems ) {
		console.log( `  ✗ ${ problem.rel } — ${ problem.issue }` );
	}
} else {
	console.log( `Frontmatter OK for ${ rows.length } skills.` );
}

const overBudget = totalDescBytes > DESC_BUDGET_BYTES;
const headroom = DESC_BUDGET_BYTES - totalDescBytes;

console.log(
	`Description payload: ${ totalDescBytes } bytes (budget ${ DESC_BUDGET_BYTES }; ${
		overBudget ? `${ -headroom } bytes over` : `${ headroom } bytes headroom`
	 })`
);
console.log( `Largest: ${ rows
	.slice( 0, 5 )
	.map( ( row ) => `${ row.bytes } ${ row.rel }` )
	.join( ', ' ) }` );

if ( overBudget ) {
	console.log( '' );
	console.log(
		'✗ Description payload is over budget. Zed silently omits the alphabetically-last skills ' +
			'once the catalog overflows, so trim the largest descriptions before adding more.'
	);
	console.log( '  Biggest offenders:' );
	for ( const row of rows.slice( 0, 10 ) ) {
		console.log( `    ${ row.bytes } ${ row.rel }` );
	}
}

process.exit( problems.length || overBudget ? 1 : 0 );
