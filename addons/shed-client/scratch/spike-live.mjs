// SPDX-License-Identifier: MIT
/**
 * @fileoverview Live spike: run the REAL `npx shedcloud@0.10.0 mcp` and exercise
 * initialize → tools/list → tools/call(shed_whoami) over stdio.
 *
 * This does not sign in and does not deploy anything. `shed_whoami` without a
 * sign-in returns a "Not signed in" message, which still proves the transport
 * and the initialize/tools-list contract against the published package.
 *
 * Run: node addons/shed-client/scratch/spike-live.mjs
 */

import { ShedStdioTransport } from '../src/stdio-transport.js';
import { diffTools } from '../src/shed-tools.js';

const t = new ShedStdioTransport( { requestTimeoutMs: 60000 } );
try {
	const init = await t.initialize();
	const tools = await t.listTools();
	const live = tools.map( ( x ) => x.name ).sort();
	const drift = diffTools( live );

	console.log( JSON.stringify( {
		initialize: {
			protocolVersion: init.protocolVersion,
			serverInfo: init.serverInfo,
		},
		tools_count: live.length,
		tools: live,
		drift_against_mirror: drift,
	}, null, 2 ) );

	// tools/call against a read-only tool. Without sign-in this returns a
	// readable "not signed in" result rather than a transport error.
	const who = await t.callTool( 'shed_whoami', {} );
	console.log( 'shed_whoami →', JSON.stringify( who ).slice( 0, 400 ) );
} catch ( err ) {
	console.error( 'SPIKE ERROR:', err.message );
	process.exitCode = 1;
} finally {
	t.close();
}
