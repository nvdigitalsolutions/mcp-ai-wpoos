// SPDX-License-Identifier: MIT
/**
 * @fileoverview Fake Shed MCP server for tests.
 *
 * Speaks the same newline-delimited JSON-RPC as Shed's `src/mcp.js`
 * (`runMcp`): initialize, tools/list, tools/call. Used by `SHED_CLIENT_BIN`
 * so the transport and shim can be tested without the real CLI.
 */

import readline from 'node:readline';

const TOOLS = [
	{ name: 'shed_whoami', description: 'who', inputSchema: { type: 'object', properties: {} } },
	{ name: 'shed_list', description: 'list', inputSchema: { type: 'object', properties: {} } },
	{ name: 'shed_data', description: 'data', inputSchema: { type: 'object', properties: { app: { type: 'string' } }, required: [ 'app' ] } },
	{ name: 'shed_init', description: 'init', inputSchema: { type: 'object', properties: { folder: { type: 'string' } }, required: [ 'folder' ] } },
	{ name: 'shed_deploy', description: 'deploy', inputSchema: { type: 'object', properties: { folder: { type: 'string' }, name: { type: 'string' } }, required: [ 'folder' ] } },
	{ name: 'shed_share', description: 'share', inputSchema: { type: 'object', properties: { app: { type: 'string' } }, required: [ 'app' ] } },
	{ name: 'shed_delete', description: 'delete', inputSchema: { type: 'object', properties: { app: { type: 'string' }, confirm: { type: 'string' } }, required: [ 'app', 'confirm' ] } },
];

const rl = readline.createInterface( { input: process.stdin } );
rl.on( 'line', ( line ) => {
	if ( ! line.trim() ) {
		return;
	}
	let msg;
	try {
		msg = JSON.parse( line );
	} catch {
		return;
	}
	const { id, method, params = {} } = msg;
	const reply = ( result ) => process.stdout.write( `${ JSON.stringify( { jsonrpc: '2.0', id, result } ) }\n` );
	const error = ( message ) => process.stdout.write( `${ JSON.stringify( { jsonrpc: '2.0', id, error: { code: -32000, message } } ) }\n` );

	if ( method === 'initialize' ) {
		reply( { protocolVersion: params.protocolVersion || '2025-06-18', capabilities: { tools: {} }, serverInfo: { name: 'shed', version: '0.10.0' }, instructions: 'fake shed' } );
		return;
	}
	if ( method === 'tools/list' ) {
		reply( { tools: TOOLS } );
		return;
	}
	if ( method === 'tools/call' ) {
		const name = params.name;
		if ( name === 'shed_whoami' ) {
			reply( { content: [ { type: 'text', text: 'you@example.com on https://shedcloud.dev' } ] } );
			return;
		}
		if ( name === 'shed_list' ) {
			reply( { content: [ { type: 'text', text: 'demo v1 (owner) https://demo.shedcloud.app/' } ] } );
			return;
		}
		if ( name === 'shed_deploy' ) {
			reply( { content: [ { type: 'text', text: 'Deployed demo v1: https://demo.shedcloud.app/' } ] } );
			return;
		}
		error( `unknown tool ${ name }` );
		return;
	}
	if ( method?.startsWith( 'notifications/' ) ) {
		return;
	}
	error( `method not found ${ method }` );
} );
