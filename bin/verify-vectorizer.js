#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Verify that the vendored @neplex/vectorizer native binary is
 * present for the current platform and actually loadable.
 *
 * @neplex/vectorizer ships its Rust binary in a per-platform optional package
 * (for example @neplex/vectorizer-linux-x64-gnu), not in the main package.
 * `npm ci` installs the matching package unless optional dependencies are
 * omitted, and `npm run install:vectorizer:fix` copies the `.node` next to the
 * vendored index.js. If either step silently does nothing, every vectorise
 * call fails at runtime with exit code 5 (MISSING_DEPENDENCY) — so packaging
 * must assert the binary here instead of discovering it after release.
 *
 * Usage:
 *   node bin/verify-vectorizer.js
 *
 * Exit codes: 0 verified, 1 missing or unloadable.
 */

const fs = require( 'fs' );
const path = require( 'path' );

const vendorDir = path.join(
	__dirname,
	'..',
	'assets',
	'js',
	'vendor',
	'neplex-vectorizer',
	'vectorizer'
);

/**
 * The binary filename the vendored index.js looks for first.
 *
 * @return {string} Expected `.node` filename for this platform.
 */
function expectedBinaryName() {
	const { platform, arch } = process;

	if ( 'linux' === platform ) {
		if ( 'x64' === arch ) {
			return 'vectorizer.linux-x64-gnu.node';
		}
		if ( 'arm64' === arch ) {
			return 'vectorizer.linux-arm64-gnu.node';
		}
		if ( 'arm' === arch ) {
			return 'vectorizer.linux-arm-gnueabihf.node';
		}
	}

	if ( 'darwin' === platform ) {
		if ( 'x64' === arch ) {
			return 'vectorizer.darwin-x64.node';
		}
		if ( 'arm64' === arch ) {
			return 'vectorizer.darwin-arm64.node';
		}
	}

	if ( 'win32' === platform ) {
		if ( 'x64' === arch ) {
			return 'vectorizer.win32-x64-msvc.node';
		}
		if ( 'ia32' === arch ) {
			return 'vectorizer.win32-ia32-msvc.node';
		}
		if ( 'arm64' === arch ) {
			return 'vectorizer.win32-arm64-msvc.node';
		}
	}

	if ( 'freebsd' === platform && 'x64' === arch ) {
		return 'vectorizer.freebsd-x64.node';
	}

	return `vectorizer.${ platform }-${ arch }.node`;
}

function fail( message ) {
	console.error( `❌ ${ message }` );
	console.error( '' );
	console.error( 'Remediation:' );
	console.error( '  npm ci --include=optional           # the binary ships as an optional platform package' );
	console.error( '  npm run install:vectorizer' );
	console.error( '  npm run install:vectorizer:fix' );
	process.exit( 1 );
}

const expected = expectedBinaryName();
const expectedPath = path.join( vendorDir, expected );

if ( ! fs.existsSync( vendorDir ) ) {
	fail( `Vendored vectorizer directory not found: ${ vendorDir }` );
}

const present = fs
	.readdirSync( vendorDir )
	.filter( ( name ) => name.endsWith( '.node' ) );

if ( ! fs.existsSync( expectedPath ) ) {
	const detail = present.length
		? `Found these binaries instead: ${ present.join( ', ' ) }`
		: 'No .node file is present at all.';

	fail(
		`Expected ${ expected } for ${ process.platform }-${ process.arch }, but it is missing. ${ detail }`
	);
}

let loaded;

try {
	// eslint-disable-next-line global-require
	loaded = require( vendorDir );
} catch ( error ) {
	fail( `The vendored module exists but cannot be loaded: ${ error.message }` );
}

if ( ! loaded || typeof loaded.vectorize !== 'function' ) {
	fail( 'The vendored module loaded but does not export vectorize().' );
}

const bytes = fs.statSync( expectedPath ).size;

console.log(
	`✅ vectorizer verified: ${ expected } (${ ( bytes / 1024 / 1024 ).toFixed( 1 ) } MB) on ${ process.platform }-${ process.arch }`
);
