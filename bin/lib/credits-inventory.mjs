// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Manifest inventory helpers for CREDITS.md verification.
 *
 * Inventory helpers for CREDITS.md.
 *
 * The repository holds several differently-licensed products in one tree.
 * `credits.scope.json` declares which manifests are shipped surfaces; this
 * module turns those manifests into a flat, sectioned package inventory that
 * both the verifier (`bin/verify-credits.mjs`) and the draft generator
 * (`bin/generate-credits.mjs`) consume.
 *
 * The helpers are intentionally dependency-free so they run in CI without an
 * `npm install` step.
 *
 * @package WP_MCP_AI
 */

import fs from 'node:fs';
import path from 'node:path';
import { normaliseLicense } from './vendor-inventory.mjs';

/** Root-relative scope file. */
export const SCOPE_FILE = 'credits.scope.json';

/** Known upstream repositories for Composer packages that omit a source URL. */
const COMPOSER_UPSTREAM = {
	'craftcms/cms': 'https://github.com/craftcms/cms',
	'illuminate/auth': 'https://github.com/laravel/framework',
	'illuminate/cache': 'https://github.com/laravel/framework',
	'illuminate/config': 'https://github.com/laravel/framework',
	'illuminate/console': 'https://github.com/laravel/framework',
	'illuminate/contracts': 'https://github.com/laravel/framework',
	'illuminate/database': 'https://github.com/laravel/framework',
	'illuminate/events': 'https://github.com/laravel/framework',
	'illuminate/filesystem': 'https://github.com/laravel/framework',
	'illuminate/http': 'https://github.com/laravel/framework',
	'illuminate/mail': 'https://github.com/laravel/framework',
	'illuminate/queue': 'https://github.com/laravel/framework',
	'illuminate/support': 'https://github.com/laravel/framework',
};

/**
 * Read and validate the scope file.
 *
 * @param {string} root Repository root.
 * @param {string} [file] Scope file name.
 * @return {object} Parsed scope.
 */
export function loadScope( root, file = SCOPE_FILE ) {
	const abs = path.join( root, file );
	if ( ! fs.existsSync( abs ) ) {
		throw new Error( `Scope file not found: ${ file }` );
	}

	const scope = JSON.parse( fs.readFileSync( abs, 'utf8' ) );
	if ( ! Array.isArray( scope.sections ) ) {
		throw new Error( `Scope file ${ file } has no sections array.` );
	}

	return scope;
}

/**
 * Expand a manifest pattern containing `*` path segments.
 *
 * Supports `packages/*\/package.json` but deliberately not `**`; a shallow
 * glob keeps the scope reviewable and avoids walking node_modules.
 *
 * @param {string} root    Repository root.
 * @param {string} pattern Root-relative manifest pattern.
 * @return {string[]} Absolute manifest paths, sorted.
 */
export function expandManifests( root, pattern ) {
	const segments = pattern.split( '/' );
	const results = [];

	const walk = ( dir, index ) => {
		if ( index >= segments.length ) {
			if ( fs.existsSync( dir ) && fs.statSync( dir ).isFile() ) {
				results.push( dir );
			}
			return;
		}

		const segment = segments[ index ];
		if ( '*' === segment ) {
			if ( ! fs.existsSync( dir ) ) {
				return;
			}
			for ( const entry of fs.readdirSync( dir, { withFileTypes: true } ) ) {
				if ( entry.isDirectory() ) {
					walk( path.join( dir, entry.name ), index + 1 );
				}
			}
			return;
		}

		walk( path.join( dir, segment ), index + 1 );
	};

	walk( root, 0 );
	return results.sort();
}

/**
 * Test a package name against a scope ignore pattern.
 *
 * Supports a trailing `*` (npm scope) and an exact match.
 *
 * @param {string} name    Package name.
 * @param {string} pattern Ignore pattern.
 * @return {boolean} Whether the pattern matches.
 */
export function matchesPattern( name, pattern ) {
	if ( pattern.endsWith( '*' ) ) {
		return name.startsWith( pattern.slice( 0, -1 ) );
	}
	return name === pattern;
}

/**
 * Return the ignore reason for a package, or null.
 *
 * @param {string} name Package name.
 * @param {object} scope Parsed scope.
 * @return {string|null} Reason.
 */
export function ignoreReason( name, scope ) {
	for ( const entry of scope.ignoredPackages || [] ) {
		if ( matchesPattern( name, entry.pattern ) ) {
			return entry.reason || 'Ignored by credits.scope.json.';
		}
	}
	return null;
}

/**
 * Normalise a repository URL to an https URL without a .git suffix.
 *
 * @param {string} value Raw repository or homepage URL.
 * @return {string} Normalised URL.
 */
export function normaliseUpstream( value ) {
	if ( ! value || typeof value !== 'string' ) {
		return '';
	}

	let url = value.trim();
	if ( ! url ) {
		return '';
	}

	url = url.replace( /^git\+/, '' );
	url = url.replace( /^git:\/\//, 'https://' );
	url = url.replace( /^ssh:\/\/git@/, 'https://' );
	url = url.replace( /^git@github\.com:/, 'https://github.com/' );
	url = url.replace( /^github:/, 'https://github.com/' );
	url = url.replace( /\.git$/, '' );
	url = url.replace( /#.*$/, '' );

	return url;
}

/**
 * Read a package.json safely.
 *
 * @param {string} file Absolute path.
 * @return {object|null} Parsed manifest.
 */
function readJson( file ) {
	try {
		return JSON.parse( fs.readFileSync( file, 'utf8' ) );
	} catch {
		return null;
	}
}

/**
 * Resolve a package's upstream URL from an installed node_modules copy.
 *
 * @param {string} root       Repository root.
 * @param {string} sectionDir Absolute section directory.
 * @param {string} name       Package name.
 * @return {{license: string, upstream: string}} Metadata.
 */
function npmMetadata( root, sectionDir, name ) {
	const candidates = [
		path.join( sectionDir, 'node_modules', name, 'package.json' ),
		path.join( root, 'node_modules', name, 'package.json' ),
		path.join( root, 'addons', 'pro', 'assets', 'vendor', name, 'package.json' ),
	];

	for ( const file of candidates ) {
		const pkg = readJson( file );
		if ( ! pkg ) {
			continue;
		}
		const repository =
			typeof pkg.repository === 'string'
				? pkg.repository
				: pkg.repository && pkg.repository.url;
		return {
			license: normaliseLicense( pkg ),
			upstream:
				normaliseUpstream( repository ) ||
				normaliseUpstream( pkg.homepage ) ||
				`https://www.npmjs.com/package/${ name }`,
		};
	}

	return {
		license: '',
		upstream: `https://www.npmjs.com/package/${ name }`,
	};
}

/**
 * Collect records from a package.json dependencies-style section.
 *
 * @param {string} root       Repository root.
 * @param {string} file       Absolute manifest path.
 * @param {string[]} fields   Dependency fields to read.
 * @param {object} scope      Parsed scope.
 * @return {Array<object>} Records.
 */
function collectNpm( root, file, fields, scope ) {
	const pkg = readJson( file );
	if ( ! pkg ) {
		return [];
	}

	const sectionDir = path.dirname( file );
	const records = [];
	const seen = new Set();

	for ( const field of fields ) {
		const deps = pkg[ field ];
		if ( ! deps || typeof deps !== 'object' ) {
			continue;
		}
		for ( const [ name, version ] of Object.entries( deps ) ) {
			if ( seen.has( name ) || ignoreReason( name, scope ) ) {
				continue;
			}
			seen.add( name );
			const meta = npmMetadata( root, sectionDir, name );
			records.push( {
				name,
				version: String( version ),
				license: meta.license,
				upstream: meta.upstream,
				field,
			} );
		}
	}

	return records.sort( ( a, b ) => a.name.localeCompare( b.name ) );
}

/**
 * Collect runtime packages from a Composer lockfile.
 *
 * @param {string} file  Absolute lockfile path.
 * @param {object} scope Parsed scope.
 * @return {Array<object>} Records.
 */
function collectComposerLock( file, scope ) {
	const lock = readJson( file );
	if ( ! lock || ! Array.isArray( lock.packages ) ) {
		return [];
	}

	return lock.packages
		.filter( ( pkg ) => pkg && pkg.name && ! ignoreReason( pkg.name, scope ) )
		.map( ( pkg ) => ( {
			name: pkg.name,
			version: pkg.version || '',
			license: Array.isArray( pkg.license )
				? pkg.license.join( ' OR ' )
				: pkg.license || '',
			upstream:
				normaliseUpstream( pkg.source && pkg.source.url ) ||
				normaliseUpstream( pkg.homepage ) ||
				COMPOSER_UPSTREAM[ pkg.name ] ||
				'',
		} ) )
		.sort( ( a, b ) => a.name.localeCompare( b.name ) );
}

/**
 * Collect runtime requirements from a Composer manifest.
 *
 * @param {string} file  Absolute composer.json path.
 * @param {object} scope Parsed scope.
 * @return {Array<object>} Records.
 */
function collectComposerJson( file, scope ) {
	const pkg = readJson( file );
	if ( ! pkg || ! pkg.require || typeof pkg.require !== 'object' ) {
		return [];
	}

	return Object.entries( pkg.require )
		.filter( ( [ name ] ) => ! ignoreReason( name, scope ) )
		.map( ( [ name, version ] ) => ( {
			name,
			version: String( version ),
			license: '',
			upstream: COMPOSER_UPSTREAM[ name ] || '',
		} ) )
		.sort( ( a, b ) => a.name.localeCompare( b.name ) );
}

/**
 * Collect records from the generated Pro vendor manifest.
 *
 * @param {string} root  Repository root.
 * @param {string} file  Absolute manifest path.
 * @param {object} scope Parsed scope.
 * @return {Array<object>} Records.
 */
function collectVendorManifest( root, file, scope ) {
	const manifest = readJson( file );
	if ( ! manifest || ! manifest.packages || typeof manifest.packages !== 'object' ) {
		return [];
	}

	const sectionDir = path.dirname( file );

	return Object.entries( manifest.packages )
		.filter( ( [ name ] ) => ! ignoreReason( name, scope ) )
		.map( ( [ name, meta ] ) => {
			const installed = npmMetadata( root, sectionDir, name );
			return {
				name,
				version: meta.version || '',
				license: meta.license || installed.license || '',
				upstream: installed.upstream,
				runtime: meta.runtime || '',
			};
		} )
		.sort( ( a, b ) => a.name.localeCompare( b.name ) );
}

/**
 * Parse a Python requirement line into a name and version specifier.
 *
 * @param {string} line Raw line.
 * @return {{name: string, version: string}|null} Parsed record.
 */
function parseRequirement( line ) {
	const cleaned = line
		.replace( /#.*$/, '' )
		.split( ';' )[ 0 ]
		.trim();
	if ( ! cleaned || cleaned.startsWith( '-' ) ) {
		return null;
	}

	const match = cleaned.match( /^([A-Za-z0-9_.\-]+)\s*(\[[^\]]*\])?\s*(.*)$/ );
	if ( ! match ) {
		return null;
	}

	return {
		name: match[ 1 ],
		version: ( match[ 3 ] || '' ).replace( /\s+/g, '' ),
	};
}

/**
 * Collect runtime records from a requirements.txt file.
 *
 * @param {string} file  Absolute requirements path.
 * @param {object} scope Parsed scope.
 * @return {Array<object>} Records.
 */
function collectRequirements( file, scope ) {
	const source = fs.readFileSync( file, 'utf8' );
	const records = [];
	const seen = new Set();

	for ( const line of source.split( /\r?\n/ ) ) {
		const parsed = parseRequirement( line );
		if ( ! parsed || seen.has( parsed.name ) || ignoreReason( parsed.name, scope ) ) {
			continue;
		}
		seen.add( parsed.name );
		records.push( {
			name: parsed.name,
			version: parsed.version,
			license: '',
			upstream: '',
		} );
	}

	return records.sort( ( a, b ) => a.name.localeCompare( b.name ) );
}

/**
 * Collect runtime dependencies from a pyproject.toml file.
 *
 * @param {string} file Absolute pyproject path.
 * @return {Array<object>} Records.
 */
function collectPyproject( file ) {
	const source = fs.readFileSync( file, 'utf8' );
	const block = source.match( /dependencies\s*=\s*\[([\s\S]*?)\]/ );
	if ( ! block ) {
		return [];
	}

	const records = [];
	const seen = new Set();
	const quoted = /["']([^"']+)["']/g;
	let match;

	while ( ( match = quoted.exec( block[ 1 ] ) ) !== null ) {
		const parsed = parseRequirement( match[ 1 ] );
		if ( ! parsed || seen.has( parsed.name ) ) {
			continue;
		}
		seen.add( parsed.name );
		records.push( {
			name: parsed.name,
			version: parsed.version,
			license: '',
			upstream: '',
		} );
	}

	return records.sort( ( a, b ) => a.name.localeCompare( b.name ) );
}

/**
 * Collect a manifest's own package name (first-party package inventory).
 *
 * @param {string} file Absolute manifest path.
 * @return {Array<object>} One record for the package itself.
 */
function collectPackageName( file ) {
	const pkg = readJson( file );
	if ( ! pkg || ! pkg.name ) {
		return [];
	}

	return [
		{
			name: pkg.name,
			version: '',
			license: normaliseLicense( pkg ),
			upstream: '',
		},
	];
}

/**
 * Collect every in-scope package record, grouped by scope section.
 *
 * @param {string} root  Repository root.
 * @param {object} scope Parsed scope.
 * @return {{sections: Array<object>, pointers: Array<object>, excluded: Array<object>}} Inventory.
 */
export function collectInventory( root, scope ) {
	const sections = [];

	for ( const section of scope.sections ) {
		const manifests = expandManifests( root, section.manifest );
		const records = [];
		const seen = new Set();

		for ( const manifest of manifests ) {
			let batch = [];

			switch ( section.type ) {
				case 'composer-lock':
					batch = collectComposerLock( manifest, scope );
					break;
				case 'composer-json':
					batch = collectComposerJson( manifest, scope );
					break;
				case 'npm':
					batch = collectNpm(
						root,
						manifest,
						section.fields || [ 'dependencies' ],
						scope
					);
					break;
				case 'vendor-manifest':
					batch = collectVendorManifest( root, manifest, scope );
					break;
				case 'requirements':
					batch = collectRequirements( manifest, scope );
					break;
				case 'pyproject':
					batch = collectPyproject( manifest );
					break;
				case 'package-name':
					batch = collectPackageName( manifest );
					break;
				default:
					throw new Error(
						`Unknown scope section type "${ section.type }" in ${ section.id }`
					);
			}

			for ( const record of batch ) {
				if ( seen.has( record.name ) ) {
					continue;
				}
				seen.add( record.name );
				records.push( record );
			}
		}

		sections.push( {
			id: section.id,
			label: section.label,
			type: section.type,
			manifest: section.manifest,
			manifests: manifests.map( ( file ) => path.relative( root, file ).split( path.sep ).join( '/' ) ),
			packages: records,
		} );
	}

	return {
		sections,
		pointers: scope.pointers || [],
		excluded: scope.exclude || [],
		products: scope.products || [],
	};
}
