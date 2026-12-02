#!/usr/bin/env node
// SPDX-License-Identifier: MIT
/**
 * @fileoverview Process entry point.
 *
 * Three jobs only: read config, refuse to start if it is unsafe, and shut down
 * without dropping an in-flight request. Everything else lives in `server.js`.
 *
 * Logging is deliberately request-shaped and never includes the token, the tool
 * arguments, or the response body: an MCP server's arguments are often the most
 * sensitive data crossing it, and a debug line that prints them turns a log
 * file into a data store.
 */

import { assertStartable, loadConfig } from './config.js';
import { createServer } from './server.js';

/**
 * Build a line logger at the configured level.
 *
 * @param {string} level Configured level.
 * @return {(line: string) => void} Logger.
 */
function makeLogger( level ) {
	if ( [ 'silent', 'error', 'warn' ].includes( level ) ) {
		return () => {};
	}

	return ( line ) => {
		process.stdout.write( `${ line }\n` );
	};
}

const config = loadConfig();
const log = makeLogger( config.logLevel );

try {
	assertStartable( config );
} catch ( error ) {
	process.stderr.write( `nvoos-mcp-tool-pack: ${ error.message }\n` );
	process.exit( 1 );
}

const server = createServer( config, { log } );

server.on( 'error', ( error ) => {
	process.stderr.write( `nvoos-mcp-tool-pack: cannot listen — ${ error.message }\n` );
	process.exit( 1 );
} );

server.listen( config.port, config.host, () => {
	log( `nvoos-mcp-tool-pack listening on http://${ config.host }:${ config.port }/mcp` );
	log( `legacy 2025-11-25 lane: ${ config.allowLegacy ? 'enabled' : 'disabled' }` );
	log(
		`allowed origins: ${ config.allowedOrigins.length > 0 ? config.allowedOrigins.join( ', ' ) : '(none — non-browser clients only)' }`
	);
} );

let shuttingDown = false;

/**
 * Stop accepting connections, then exit once the last response settles.
 *
 * @param {string} signal Signal name.
 * @return {void}
 */
function shutdown( signal ) {
	if ( shuttingDown ) {
		return;
	}

	shuttingDown = true;
	log( `${ signal } received — draining` );

	server.close( () => {
		process.exit( 0 );
	} );

	// A hung client must not hold the process open forever.
	setTimeout( () => {
		process.exit( 1 );
	}, 10000 ).unref();
}

process.on( 'SIGINT', () => shutdown( 'SIGINT' ) );
process.on( 'SIGTERM', () => shutdown( 'SIGTERM' ) );
