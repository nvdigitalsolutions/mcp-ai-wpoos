// SPDX-License-Identifier: MIT
/**
 * @fileoverview Minimal fake upstream MCP site named "other" (not Shed) for the negative
 * gateway tests. Records the tool names it is asked to call so the test can
 * prove a key bound to "other" never reaches the Shed site.
 *
 * Uses node:http (no express) so it does not depend on the gateway's own
 * express resolution.
 */

import http from 'node:http';

/**
 * Start a tiny fake site.
 *
 * @param {object} [opts]
 * @param {string[]} [opts.called] Mutated with tool names received.
 * @return {Promise<{url: string, close: Function, called: string[]}>}
 */
export async function startOtherSite( opts = {} ) {
	const called = opts.called || [];
	const server = http.createServer( ( req, res ) => {
		let body = '';
		req.on( 'data', ( c ) => ( body += c ) );
		req.on( 'end', () => {
			let msg = {};
			try {
				msg = JSON.parse( body );
			} catch {
				/* ignore */
			}
			const { id, method, params } = msg;
			if ( 'tools/list' === method ) {
				res.writeHead( 200, { 'content-type': 'application/json' } );
				res.end( JSON.stringify( {
					jsonrpc: '2.0',
					id,
					result: { tools: [ { name: 'other_ping', description: 'd', inputSchema: { type: 'object' } } ] },
				} ) );
				return;
			}
			if ( 'tools/call' === method ) {
				called.push( params?.name );
				res.writeHead( 200, { 'content-type': 'application/json' } );
				res.end( JSON.stringify( {
					jsonrpc: '2.0',
					id,
					result: { content: [ { type: 'text', text: `other ran ${ params?.name }` } ] },
				} ) );
				return;
			}
			res.writeHead( 200, { 'content-type': 'application/json' } );
			res.end( JSON.stringify( { jsonrpc: '2.0', id, result: {} } ) );
		} );
	} );
	await new Promise( ( r ) => server.listen( 0, '127.0.0.1', r ) );
	const { port } = server.address();
	return {
		url: `http://127.0.0.1:${ port }/wp-json/mcp-ai/v1/mcp`,
		close: () => new Promise( ( r ) => server.close( r ) ),
		called,
	};
}
