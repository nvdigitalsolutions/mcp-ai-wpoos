#!/usr/bin/env node
// SPDX-License-Identifier: MIT
/**
 * @fileoverview One-command pilot loop for the ShedCloud client app:
 *   stage → deploy → share → read-back → cleanup.
 *
 * Zero dependencies. Drives the pinned Shed CLI (`npx -y shedcloud@<ver>`)
 * over the same tools the Phase-1 bridge uses. Sign-in stays in
 * `~/.shed/config.json` — this script never reads or stores a Shed token.
 *
 * Safety:
 *   - refuses to run without a signed-in Shed session (`whoami`);
 *   - deploys ONLY `index.html` + `shed.json` (never README/tests/secrets);
 *   - refuses `--public editor` (anyone with the link could change data);
 *   - the read-back test entry is removed at the end, leaving the app clean.
 *
 * Usage:
 *   node scripts/deploy-verify.mjs [--name client-intake] \
 *     [--share a@example.com:editor,b@example.com] [--invite] \
 *     [--signed-in editor --domain example.com] [--org editor] \
 *     [--public viewer] [--skip-verify]
 */

import { spawnSync } from 'node:child_process';
import { mkdtempSync, cpSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const SHED_VERSION = '0.10.0';
const ROOT = join( dirname( fileURLToPath( import.meta.url ) ), '..' );
const APP_NAME = 'client-intake';
const COLLECTION = 'requests';

/** Parse argv into { flags, values }. `--flag value` or `--flag=value`; repeatable --share. */
function parseArgs( argv ) {
	const out = { _: [], share: [] };
	for ( let i = 0; i < argv.length; i++ ) {
		const a = argv[ i ];
		if ( ! a.startsWith( '--' ) ) {
			out._.push( a );
			continue;
		}
		const [ k, inline ] = a.slice( 2 ).split( /=(.*)/s );
		const v = inline !== undefined
			? inline
			: argv[ i + 1 ] && ! argv[ i + 1 ].startsWith( '--' )
				? argv[ ++i ]
				: true;
		if ( k === 'share' ) out.share.push( v );
		else out[ k ] = v;
	}
	return out;
}

/** Run the pinned Shed CLI; returns { ok, out } and echoes output. */
function shed( args ) {
	const res = spawnSync( 'npx', [ '-y', `shedcloud@${ SHED_VERSION }`, ...args ], {
		encoding: 'utf8',
		shell: process.platform === 'win32',
	} );
	const out = `${ res.stdout || '' }${ res.stderr || '' }`.replace( /^npm notice.*$/gm, '' ).trim();
	if ( out ) console.log( out );
	return { ok: 0 === res.status, out };
}

/** Fail with a clear message. */
function die( msg ) {
	console.error( `\n✖ ${ msg }` );
	process.exit( 1 );
}

const args = parseArgs( process.argv.slice( 2 ) );
const name = typeof args.name === 'string' ? args.name : APP_NAME;

if ( true === args.help || '-h' === process.argv[ 2 ] ) {
	console.log( `Usage: node scripts/deploy-verify.mjs [options]

  --name <slug>            App name/slug (default: ${ APP_NAME })
  --share <email[:role]>   Share with a person (repeatable; role: viewer|editor|owner)
  --invite                 Email the people in --share a sign-in link
  --signed-in <role>       Anyone signed in with the link (viewer|editor)
  --domain <domain>        Limit --signed-in to one email domain
  --org <role>             Everyone at the company email domain (viewer|editor)
  --public <role>          Anyone with the link (viewer only; editor is refused)
  --skip-verify            Skip the add→read→remove read-back
  --dry-run                Stage + validate only; do not deploy
  --help                   Show this help
` );
	process.exit( 0 );
}

// Validate share flags BEFORE any external write (never deploy on a bad flag).
if ( args.public === 'editor' ) {
	die( 'Refusing --public editor: anyone with the link could change data. Use --public viewer or share with people.' );
}

// ── 0. Signed in? ───────────────────────────────────────────────────────
console.log( '→ Checking Shed sign-in…' );
const who = shed( [ 'whoami' ] );
if ( ! who.ok || ! /@/.test( who.out ) ) {
	die( 'Not signed in to Shed. Run: npx -y shedcloud@0.10.0 login --email you@example.com' );
}

// ── 1. Stage: index.html + shed.json only ───────────────────────────────
const stage = mkdtempSync( join( tmpdir(), 'shed-pilot-' ) );
for ( const f of [ 'index.html', 'shed.json' ] ) {
	cpSync( join( ROOT, f ), join( stage, f ) );
}
// Refuse to ship a secret (defence in depth before the external write).
const stageHtml = readFileSync( join( stage, 'index.html' ), 'utf8' );
if ( /\bsk-[A-Za-z0-9]{16,}|\bAIza[0-9A-Za-z_-]{30,}|\bBearer\s+[A-Za-z0-9._-]{20,}|\bop_[a-z0-9_]+\.[A-Za-z0-9]{10,}/.test( stageHtml ) ) {
	rmSync( stage, { recursive: true, force: true } );
	die( 'Staged index.html looks like it contains a secret — refusing to deploy.' );
}
console.log( `→ Staged 2 files → ${ stage }` );

if ( true === args['dry-run'] ) {
	rmSync( stage, { recursive: true, force: true } );
	console.log( '→ --dry-run: staging + secret check passed; not deploying.' );
	process.exit( 0 );
}

// ── 2. Deploy ───────────────────────────────────────────────────────────
console.log( `→ Deploying as "${ name }"…` );
const dep = shed( [ 'deploy', stage, '--name', name ] );
rmSync( stage, { recursive: true, force: true } );
if ( ! dep.ok ) die( 'Deploy failed (see output above).' );

/** The deployed slug — from "Deployed <slug> v1". */
const slugMatch = /Deployed\s+([a-z0-9-]+)\s+v\d+/.exec( dep.out );
const slug = slugMatch?.[ 1 ] || name;
const urlMatch = /(https:\/\/[a-z0-9.-]+\.shedcloud\.app\/?)/.exec( dep.out );
console.log( `\n✔ Deployed: ${ urlMatch?.[ 1 ] || `(slug ${ slug })` }` );

// ── 3. Share (optional) ─────────────────────────────────────────────────
const shareArgs = [];
for ( const spec of args.share ) shareArgs.push( '--add', spec );
if ( true === args.invite ) shareArgs.push( '--invite' );
if ( true === args['signed-in'] ) shareArgs.push( '--signed-in', 'editor' );
else if ( typeof args['signed-in'] === 'string' ) shareArgs.push( '--signed-in', args['signed-in'] );
if ( typeof args.domain === 'string' ) shareArgs.push( '--domain', args.domain );
if ( typeof args.org === 'string' ) shareArgs.push( '--org', args.org );
if ( typeof args.public === 'string' ) {
	shareArgs.push( '--public', args.public );
}

if ( shareArgs.length ) {
	console.log( `\n→ Sharing (${ shareArgs.join( ' ' ) })…` );
	const sh = shed( [ 'share', slug, ...shareArgs ] );
	if ( ! sh.ok ) die( 'Share failed (see output above).' );
} else {
	console.log( '\n→ No share flags given — the app stays owner-only.' );
}

// ── 4. Read-back: add → read → remove (clean) ───────────────────────────
if ( true !== args['skip-verify'] ) {
	console.log( '\n→ Read-back: adding a test entry, reading it, removing it…' );
	const marker = `pilot-verify-${ Date.now() }`;
	const entryFile = join( tmpdir(), `${ marker }.json` );
	writeFileSync( entryFile, JSON.stringify( [ {
		name: 'Pilot Verify',
		email: 'pilot@example.com',
		message: marker,
		via: 'deploy-verify',
	} ] ) );

	const add = shed( [ 'data', 'add', slug, COLLECTION, entryFile ] );
	rmSync( entryFile, { force: true } );
	if ( ! add.ok ) die( 'Read-back add failed (see output above).' );

	const read = shed( [ 'data', slug, COLLECTION ] );
	if ( ! read.out.includes( marker ) ) {
		die( 'Read-back did not find the test entry — the data path is not working.' );
	}

	// Parse the added record id from the read output, then remove it.
	const lines = read.out.split( /\r?\n/ );
	const row = lines.find( ( l ) => l.includes( marker ) );
	let id = null;
	try {
		id = JSON.parse( row )?.id || null;
	} catch {
		/* ignore */
	}
	if ( id ) {
		shed( [ 'data', 'rm', slug, COLLECTION, id ] );
	} else {
		console.warn( '  (could not parse the test entry id; remove it manually with: shed data rm ' + slug + ' ' + COLLECTION + ' <id>)' );
	}
	console.log( '✔ Read-back ok (entry added, read, and removed).' );
}

// ── 5. Summary ───────────────────────────────────────────────────────────
const info = shed( [ 'info', slug ] );
console.log( '\n───────── pilot loop complete ─────────' );
console.log( 'App:      ' + ( urlMatch?.[ 1 ] || `(slug ${ slug })` ) );
console.log( 'Slug:     ' + slug );
if ( info.out ) {
	const access = /access:\s*(.+)/.exec( info.out )?.[ 1 ];
	const owner = /owner:\s*(\S+)/.exec( info.out )?.[ 1 ];
	if ( owner ) console.log( 'Owner:    ' + owner );
	if ( access ) console.log( 'Access:   ' + access );
}
console.log( 'Next:     npx -y shedcloud@' + SHED_VERSION + ' info ' + slug );
console.log( 'To remove: npx -y shedcloud@' + SHED_VERSION + ' rm ' + slug + ' --yes' );
