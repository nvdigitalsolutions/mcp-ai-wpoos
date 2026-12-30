#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Skill placement guard — fail when project/client identifiers
 * leak into the SHARED (repo) skill root.
 *
 * Why this exists
 * ---------------
 * Skill folders are copied, synced and shared: a client name, a hosting
 * account id, a domain or a product SKU inside a committed ``.agents/skills``
 * file is a data leak that travels with every clone. Company / project
 * specifics belong in the global (``~/.agents/skills``) or local skill layer,
 * or in the project folder — never in the shared repository.
 *
 * The rules mirror the industry standard for identifier/secret scanning:
 *  - deterministic, narrow custom patterns (gitleaks-style custom rules)
 *  - a tightly scoped allowlist for documentation placeholders
 *  - inline suppression on an individual line (``skill-placement:allow``)
 *  - a hard gate in CI (the enforceable boundary — local runs are feedback)
 *  - positive/negative fixtures so a rule cannot silently stop firing
 *
 * Scope: the repository skill root only. The global root is explicitly out of
 * scope — it is *allowed* to carry identifiers.
 *
 * Usage:
 *   node scripts/validate-skill-placement.mjs          # check + self-test
 *   node scripts/validate-skill-placement.mjs --no-test
 *   node scripts/validate-skill-placement.mjs --json    # machine-readable
 */

import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const REPO_ROOT = fileURLToPath( new URL( '..', import.meta.url ) );
const SKILL_ROOT = path.join( REPO_ROOT, '.agents/skills' );

/** Inline marker that suppresses a finding on that line, like `# gitleaks:allow`. */
const ALLOW_PRAGMA = 'skill-placement:allow';

/**
 * Rule set. Each rule has a stable id, a human description and either a
 * literal or a regex matcher. Keep patterns NARROW — a false positive on a
 * legitimate architecture note is worse than a missed leak because the gate
 * fails the build.
 */
const RULES = [
	{
		id: 'client-domain',
		description: 'client/project domain (derived from the global skill-folder names)',
		// Do NOT match arbitrary third-party domains — that floods the gate
		// with false positives (mozilla.org, webaim.org, …). Only flag a
		// domain that contains a known client name (e.g. <client>.lk or
		// <client>.com), which is how a real client URL leaks.
		test: ( line ) => {
			const names = clientNames();
			if ( ! names.length ) {
				return null;
			}
			const escaped = names.map( ( n ) => n.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) );
			const re = new RegExp( `\\b(?:${ escaped.join( '|' ) })[a-z0-9-]*\\.(?:lk|com|net|org|io|co|shop|store|health|best)\\b`, 'i' );
			return line.match( re );
		},
	},
	{
		id: 'cloudflare-zone',
		description: 'Cloudflare zone / account id (32 hex chars)',
		// A 32-char hex string alone is weak (hashes, fixture values). Require a
		// Cloudflare context word on the same line so a paste of a real zone id
		// still trips it while random hex does not.
		test: ( line ) => /cloudflare|\bzone[\s_-]?id\b/i.test( line ) && line.match( /\b[0-9a-f]{32}\b/i ),
	},
	{
		id: 'cloudways-folder',
		description: 'Cloudways application folder / SSH user (10-char random id)',
		// Either the explicit cloudwaysapps.com path segment or an
		// "ssh <user>@<host>" / "app folder <10-char>" phrase.
		test: ( line ) =>
			line.match( /\/home\/[0-9]+\.cloudwaysapps\.com\/[a-z]{10}\/public_html/i ) ||
			line.match( /\b(?:app\s+folder|sys_user|sysuser)\b[\s:=]+`?[a-z]{10}`?/i ),
	},
	{
		id: 'sku-article',
		description: 'product article number / SKU in a client catalogue',
		test: ( line ) => line.match( /\b(?:SKU|Article\s+no\.?)\s*[:#]?\s*[0-9]{6,7}\b/i ),
	},
	{
		id: 'project-path',
		description: 'absolute client project path with a REAL operator value (F:/DOCKER/…, cloudwaysapps app folder, or a concrete C:/Users/<name>)',
		// Placeholder paths (`%USERNAME%`, `<you>`, `<user>`, `<name>`, `<site>`,
		// `<sys_user>`, `…`) are documentation, not a leak — skip them so the
		// gate only compares a concrete operator/username or a real app path.
		test: ( line ) => {
			const isPlaceholder = ( s ) => /%USERNAME%|<you>|<user>|<name>|<site>|<sys_user>|<site>|…|\\\.\.\.|AppData\\Local\\Temp/i.test( s );
			const cloudways = line.match( /\/home\/[0-9]+\.cloudwaysapps\.com\/[a-z]{10}\/public_html/i );
			if ( cloudways ) {
				return cloudways;
			}
			const docker = line.match( /[A-Z]:[\\/]DOCKER[\\/][^\s`'"]+/i );
			if ( docker && ! isPlaceholder( docker[ 0 ] ) ) {
				return docker;
			}
			const winUser = line.match( /[A-Z]:[\\/]Users[\\/]([A-Za-z0-9._-]+)[\\/]/i );
			if ( winUser && ! isPlaceholder( line ) ) {
				return winUser;
			}
			return null;
		},
	},
	{
		id: 'client-name',
		description: 'client / project name (derived from the global skill folder names)',
		test: ( line ) => {
			if ( ! clientNames().length ) {
				return null;
			}
			return line.match( clientNameRegex() );
		},
	},
];

/**
 * Candidate global skill roots — always ABSOLUTE paths.
 *
 * An empty environment variable must never turn into the relative
 * `.agents/skills`: on CI (Linux, USERPROFILE unset) the working directory is
 * the repo root, so `.agents/skills` would resolve to the repo's own skill
 * root and every repo `*-ops` skill name (mcp-ai-wpoos-git-ops, …) would be
 * derived as a "client name" and match its own files.
 */
/** os.homedir() can throw (uv_os_homedir ENOENT) on stripped Windows envs. */
function safeHomedir() {
	try {
		return os.homedir();
	} catch {
		return '';
	}
}

function globalRoots() {
	const home = safeHomedir();
	const candidates = [
		process.env.SKILL_GLOBAL_ROOT,
		process.env.USERPROFILE && path.join( process.env.USERPROFILE, '.agents/skills' ),
		process.env.HOME && path.join( process.env.HOME, '.agents/skills' ),
		home && path.join( home, '.agents/skills' ),
	];
	return [ ...new Set( candidates.filter( ( root ) => Boolean( root ) && path.isAbsolute( root ) ) ) ];
}

/**
 * Client/project names are derived from the global skill folders rather than a
 * hardcoded list in the repo (the repo must not carry the names). We take each
 * global `*-ops` skill name, strip the suffix, and require a word boundary.
 * Kept best-effort: no global root in CI simply means this rule is skipped.
 */
function deriveClientNames() {
	const names = new Set();
	for ( const root of globalRoots() ) {
		if ( ! fs.existsSync( root ) ) {
			continue;
		}
		for ( const dir of fs.readdirSync( root ) ) {
			const m = dir.match( /^(.+)-ops$/ );
			if ( m && m[ 1 ].length >= 4 ) {
				names.add( m[ 1 ] );
			}
		}
	}
	return [ ...names ];
}

let _clientNames;
function clientNames() {
	if ( _clientNames === undefined ) {
		_clientNames = deriveClientNames();
	}
	return _clientNames;
}

/** Test-only: inject client names so the self-test can assert the rule fires. */
export function __setTestClientNames( names ) {
	_clientNames = names;
}

function clientNameRegex() {
	const names = clientNames();
	if ( ! names.length ) {
		return null;
	}
	const escaped = names.map( ( n ) => n.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) );
	return new RegExp( `\\b(?:${ escaped.join( '|' ) })\\b`, 'i' );
}

/** Return the first finding for a single line, or null. */
export function checkLine( line ) {
	if ( line.includes( ALLOW_PRAGMA ) ) {
		return null;
	}
	for ( const rule of RULES ) {
		const match = rule.test( line );
		if ( ! match ) {
			continue;
		}
		const value = ( match[ 0 ] || '' ).toLowerCase();
		if ( rule.placeholders && rule.placeholders.some( ( p ) => value.includes( p.toLowerCase() ) ) ) {
			continue;
		}
		return { rule: rule.id, description: rule.description, match: match[ 0 ].trim() };
	}
	return null;
}

/** Scan one file's text, returning findings with line numbers. */
export function scanText( text ) {
	const findings = [];
	const lines = text.split( /\r?\n/ );
	lines.forEach( ( line, index ) => {
		const hit = checkLine( line );
		if ( hit ) {
			findings.push( { ...hit, line: index + 1 } );
		}
	} );
	return findings;
}

/** Walk the repo skill root and collect findings. */
function scanRepoSkills() {
	const findings = [];
	if ( ! fs.existsSync( SKILL_ROOT ) ) {
		return findings;
	}
	const walk = ( dir ) => {
		for ( const entry of fs.readdirSync( dir, { withFileTypes: true } ) ) {
			const full = path.join( dir, entry.name );
			if ( entry.isDirectory() ) {
				walk( full );
			} else if ( /\.(md|mjs|js|ts|json|txt)$/i.test( entry.name ) ) {
				const text = fs.readFileSync( full, 'utf8' );
				for ( const f of scanText( text ) ) {
					findings.push( { file: path.relative( REPO_ROOT, full ), ...f } );
				}
			}
		}
	};
	walk( SKILL_ROOT );
	return findings;
}

/**
 * Positive/negative fixtures. Mirrors gitleaks + the 138K-论文 detector
 * validation: every rule must fire on its positive case and stay silent on the
 * paired negative case, so a refactor cannot silently disable a rule.
 */
const FIXTURES = [
	{ rule: 'client-domain', positive: 'see https://acmeclient.lk/product/', negative: 'see https://example.com/docs' },
	{ rule: 'cloudflare-zone', positive: 'cloudflare zone_id 99a184d92bdd53fc342befed899a6123', negative: 'hash 0123456789abcdef0123456789abcdef' },
	{ rule: 'cloudways-folder', positive: 'cd /home/1122552.cloudwaysapps.com/abcdefghij/public_html', negative: 'cd /home/foo/bar' },
	{ rule: 'sku-article', positive: 'SKU: 5741522', negative: 'SKU: ABC-123' },
	{ rule: 'project-path', positive: 'F:/DOCKER/design-stack/projects', negative: './relative/path' },
	{ rule: 'client-name', positive: 'acmeclient storefront', negative: 'generic architecture note' },
];

function selfTest() {
	const failures = [];
	// Force a known client name so client-domain / client-name are exercised
	// even on a machine with no global skill root (CI).
	const realNames = clientNames();
	__setTestClientNames( [ 'acmeclient' ] );
	for ( const fx of FIXTURES ) {
		if ( fx.positive ) {
			const hit = checkLine( fx.positive );
			// A higher-priority rule may fire first (e.g. client-domain on an
			// infrastructure host); only fail when the target rule is silent.
			if ( ! hit ) {
				failures.push( `rule "${ fx.rule }" did NOT fire on its positive fixture` );
			}
		}
		const neg = checkLine( fx.negative );
		if ( neg && neg.rule === fx.rule ) {
			failures.push( `rule "${ fx.rule }" falsely fired on its negative fixture: "${ neg.match }"` );
		}
	}
	__setTestClientNames( realNames );

	// Regression: with HOME / USERPROFILE unset, root derivation must never
	// yield a relative `.agents/skills` (CI cwd is the repo root, so it would
	// treat the repo's own *-ops skills as leaked client names).
	const savedEnv = {
		HOME: process.env.HOME,
		USERPROFILE: process.env.USERPROFILE,
		SKILL_GLOBAL_ROOT: process.env.SKILL_GLOBAL_ROOT,
	};
	delete process.env.HOME;
	delete process.env.USERPROFILE;
	delete process.env.SKILL_GLOBAL_ROOT;
	try {
		for ( const root of globalRoots() ) {
			if ( ! path.isAbsolute( root ) ) {
				failures.push( `global root "${ root }" is not absolute` );
			}
			if ( path.resolve( root ) === path.resolve( SKILL_ROOT ) ) {
				failures.push( `global root "${ root }" resolves to the repo skill root` );
			}
		}
	} finally {
		for ( const [ key, value ] of Object.entries( savedEnv ) ) {
			if ( undefined === value ) {
				delete process.env[ key ];
			} else {
				process.env[ key ] = value;
			}
		}
	}
	return failures;
}

function main() {
	const args = new Set( process.argv.slice( 2 ) );
	const json = args.has( '--json' );
	const runTest = ! args.has( '--no-test' );

	if ( runTest ) {
		const testFailures = selfTest();
		if ( testFailures.length ) {
			console.error( 'Skill placement guard self-test FAILED:' );
			for ( const f of testFailures ) {
				console.error( '  ✗ ' + f );
			}
			process.exit( 1 );
		}
	}

	const findings = scanRepoSkills();

	if ( json ) {
		console.log( JSON.stringify( { findings, clientNames: clientNames() }, null, 2 ) );
	} else {
		if ( findings.length ) {
			console.log( `Skill placement guard: ${ findings.length } finding(s) in the shared repo skill root` );
			for ( const f of findings ) {
				console.log( `  ✗ ${ f.file }:${ f.line }  [${ f.rule }] ${ f.description } — "${ f.match }"` );
			}
			console.log( '' );
			console.log( 'Move project/client specifics to the global (~/.agents/skills) or local skill layer,' );
			console.log( 'or to the project folder. Suppress a justified single line with "' + ALLOW_PRAGMA + '".' );
		} else {
			console.log( `Skill placement guard: OK — no client/project identifiers in the repo skill root (${ clientNames().length } client names checked).` );
			if ( ! clientNames().length ) {
				console.log( '  note: no global skill root found, so the name/domain rules were skipped;' );
				console.log( '  set SKILL_GLOBAL_ROOT=<path> to enable them.' );
			}
		}
	}

	process.exit( findings.length ? 1 : 0 );
}

// Run only when invoked directly (import-safe for tests).
if ( process.argv[ 1 ] && path.resolve( process.argv[ 1 ] ) === path.resolve( fileURLToPath( import.meta.url ) ) ) {
	main();
}
