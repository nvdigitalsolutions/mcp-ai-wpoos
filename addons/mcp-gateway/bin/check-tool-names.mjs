#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Check that a gateway (or an aggregator in front of it) exposes only legal MCP tool names.
 *
 * Two modes:
 *   1. Live:  --url https://mcp.nvoos.pro/mcp --key <gateway-key>
 *   2. File:  --input tools.json            (a saved tools/list response)
 *
 * The aggregator prefix is supplied with --connector (e.g. `nvoos`, which
 * becomes `nvoos_`) or --prefix (e.g. `nvoos_`). The default prefix is none,
 * which validates the gateway's own names.
 *
 * Exit codes: 0 = pass, 1 = invalid names, 2 = usage or transport error.
 */

import { readFileSync } from 'node:fs';
import { extractTools, validateToolNames, formatReport, DEFAULT_MAX_TOOL_NAME_LENGTH } from '../src/utils/tool-name-check.js';

const HELP = `Usage:
  node bin/check-tool-names.mjs --url <mcp-url> --key <gateway-key> [options]
  node bin/check-tool-names.mjs --input <tools.json|-> [options]

Options:
  --url <url>          MCP endpoint to POST tools/list to.
  --key <key>          Gateway bearer key (never printed).
  --input <path>       Read a saved tools/list response instead of calling.
                       Use "-" to read stdin.
  --connector <id>     Aggregator connector ID; prefix becomes "<id>_".
  --prefix <value>     Explicit prefix; one trailing "_" is added if absent.
  --max <n>            Maximum exposed name length (default ${ DEFAULT_MAX_TOOL_NAME_LENGTH }).
  --json               Print a machine-readable report.
  --help               Show this help.

Examples:
  node bin/check-tool-names.mjs \\
    --url https://mcp.nvoos.pro/mcp --key "$GATEWAY_KEY"

  node bin/check-tool-names.mjs --input tools.json --connector nvoos`;

/**
 * Read a flag value from argv.
 *
 * @param {string[]} argv Arguments.
 * @param {string}   name Flag name.
 * @return {string|null} Value, or null when the flag is absent.
 * @throws {Error} When the flag has no value.
 */
function flagValue( argv, name ) {
	const index = argv.indexOf( name );
	if ( -1 === index ) {
		return null;
	}
	const value = argv[ index + 1 ];
	if ( ! value || value.startsWith( '--' ) ) {
		throw new Error( `Missing value for ${ name }.` );
	}
	return value;
}

/**
 * Parse CLI arguments.
 *
 * @param {string[]} argv Arguments (without node/script).
 * @return {object} Parsed options.
 */
function parseArgs( argv ) {
	const options = {
		url: flagValue( argv, '--url' ),
		key: flagValue( argv, '--key' ),
		input: flagValue( argv, '--input' ),
		connector: flagValue( argv, '--connector' ),
		prefix: flagValue( argv, '--prefix' ),
		max: flagValue( argv, '--max' ),
		json: argv.includes( '--json' ),
		help: argv.includes( '--help' ) || argv.includes( '-h' ),
	};

	if ( options.connector && options.prefix ) {
		throw new Error( 'Use --connector or --prefix, not both.' );
	}
	if ( options.input && ( options.url || options.key ) ) {
		throw new Error( 'Use --input or --url/--key, not both.' );
	}
	if ( ! options.help && ! options.input && ( ! options.url || ! options.key ) ) {
		throw new Error( 'Provide --url and --key, or --input.' );
	}

	return options;
}

/**
 * Read the tools/list body from a file or stdin.
 *
 * @param {string} path File path or "-".
 * @return {string} Body.
 */
function readInput( path ) {
	return '-' === path ? readFileSync( 0, 'utf8' ) : readFileSync( path, 'utf8' );
}

/**
 * Fetch tools/list from a live MCP endpoint.
 *
 * @param {string} url Endpoint.
 * @param {string} key Bearer key.
 * @return {Promise<string>} Response body.
 */
async function fetchTools( url, key ) {
	const response = await fetch( url, {
		method: 'POST',
		headers: {
			Authorization: `Bearer ${ key }`,
			'Content-Type': 'application/json',
			Accept: 'application/json, text/event-stream',
		},
		body: JSON.stringify( { jsonrpc: '2.0', id: 1, method: 'tools/list' } ),
	} );

	const body = await response.text();
	if ( ! response.ok ) {
		throw new Error( `HTTP ${ response.status } from ${ url }: ${ body.slice( 0, 300 ) }` );
	}
	return body;
}

try {
	const options = parseArgs( process.argv.slice( 2 ) );

	if ( options.help ) {
		console.log( HELP );
		process.exitCode = 0;
	} else {
		const body = options.input
			? readInput( options.input )
			: await fetchTools( options.url, options.key );

		const tools = extractTools( body );
		const report = validateToolNames( tools, {
			prefix: options.prefix || ( options.connector ? `${ options.connector }_` : '' ),
			maxLength: options.max ? Number( options.max ) : DEFAULT_MAX_TOOL_NAME_LENGTH,
		} );

		if ( options.json ) {
			console.log( JSON.stringify( { ok: 0 === report.errors.length, ...report }, null, 2 ) );
		} else {
			console.log( formatReport( report ) );
		}

		process.exitCode = 0 === report.errors.length ? 0 : 1;
	}
} catch ( error ) {
	console.error( `check-tool-names: ${ error.message }` );
	process.exitCode = 2;
}
