// SPDX-License-Identifier: MIT
/**
 * @fileoverview Shed MCP stdio transport.
 *
 * Shed's MCP server is stdio-only (`npx shedcloud mcp`, newline-delimited
 * JSON-RPC — see src/mcp.js `runMcp()`). This module owns one long-lived
 * child process and multiplexes JSON-RPC requests onto its stdin/stdout by
 * id. It never reads or forwards Shed credentials: sign-in stays in
 * `~/.shed/config.json` (or SHED_TOKEN for CI), owned by the CLI.
 *
 * The version is pinned (SHED_VERSION) because Shed is 0.x and its tool set
 * may change between releases. A version override exists for tests/pilots.
 */

import { spawn } from 'node:child_process';
import { createInterface } from 'node:readline';

/** Pinned Shed CLI version. Bump deliberately, with a drift-gate run. */
export const SHED_VERSION = '0.10.0';

/** Environment variable that overrides the pinned version (pilots/tests). */
export const SHED_VERSION_ENV = 'SHED_CLIENT_VERSION';

/** Environment variable that overrides the CLI command (tests). */
export const SHED_BIN_ENV = 'SHED_CLIENT_BIN';

/** JSON-RPC protocol version this transport announces on initialize. */
export const SHED_PROTOCOL_VERSION = '2025-06-18';

/**
 * Build the argv used to launch the Shed MCP server.
 *
 * @return {{ command: string, args: string[], shell: boolean }} Spawn descriptor.
 */
export function spawnDescriptor() {
	const override = process.env[ SHED_BIN_ENV ];
	if ( override ) {
		// Tests inject a fake server script: `SHED_CLIENT_BIN=node:/path/fake.mjs`.
		// Split only on the first colon so Windows drive letters (`node:C:\...`)
		// survive intact.
		const sep = override.indexOf( ':' );
		const command = sep === -1 ? override : override.slice( 0, sep );
		const script = sep === -1 ? null : override.slice( sep + 1 );
		return { command, args: [ ...( script ? [ script ] : [] ), 'mcp' ], shell: false };
	}
	const version = process.env[ SHED_VERSION_ENV ] || SHED_VERSION;
	// On Windows the npx entry point is a .cmd shim: Node's CVE-2024-27980
	// hardening rejects spawning a .cmd without a shell (EINVAL), so the
	// npx path uses `shell: true`. The argv is static and pinned (`-y
	// shedcloud@<version> mcp`), never user input.
	return {
		command: 'npx',
		args: [ '-y', `shedcloud@${ version }`, 'mcp' ],
		shell: process.platform === 'win32',
	};
}

/**
 * One JSON-RPC request/response pair over a stdio child process.
 *
 * @class
 */
export class ShedStdioTransport {
	/**
	 * @param {object} [options]
	 * @param {number} [options.requestTimeoutMs] Per-request timeout (default 60s).
	 */
	constructor( { requestTimeoutMs = 60000 } = {} ) {
		this.requestTimeoutMs = requestTimeoutMs;
		this.child = null;
		this.pending = new Map();
		this.nextId = 1;
		this.ready = null;
	}

	/**
	 * Start the child process (idempotent).
	 *
	 * @return {Promise<void>} Resolves once stdio is wired.
	 */
	start() {
		if ( this.ready ) {
			return this.ready;
		}
		this.ready = new Promise( ( resolve, reject ) => {
			const { command, args, shell } = spawnDescriptor();
			let child;
			try {
				child = spawn( command, args, { stdio: [ 'pipe', 'pipe', 'pipe' ], shell } );
			} catch ( err ) {
				reject( new Error( `could not spawn Shed MCP server (${ command }): ${ err.message }` ) );
				return;
			}
			this.child = child;
			const rl = createInterface( { input: child.stdout } );
			rl.on( 'line', ( line ) => this.#onLine( line ) );
			child.on( 'error', ( err ) => reject( err ) );
			child.on( 'exit', ( code ) => this.#onExit( code ) );
			// The server waits silently for input; it is ready as soon as the
			// pipe exists. resolve on next tick so the spawn error can surface.
			setImmediate( resolve );
		} );
		return this.ready;
	}

	/**
	 * Dispatch a line of JSON-RPC output.
	 *
	 * @param {string} line Raw line.
	 */
	#onLine( line ) {
		const trimmed = line.trim();
		if ( ! trimmed ) {
			return;
		}
		let msg;
		try {
			msg = JSON.parse( trimmed );
		} catch {
			return; // Not JSON-RPC; ignore (the CLI must not print to stdout).
		}
		if ( msg.id === undefined || ! this.pending.has( msg.id ) ) {
			return;
		}
		const { resolve, timer } = this.pending.get( msg.id );
		clearTimeout( timer );
		this.pending.delete( msg.id );
		resolve( msg );
	}

	/**
	 * Reject every in-flight request when the child exits.
	 *
	 * @param {number|null} code Exit code.
	 */
	#onExit( code ) {
		for ( const { reject, timer } of this.pending.values() ) {
			clearTimeout( timer );
			reject( new Error( `Shed MCP server exited (code ${ code ?? 'unknown' })` ) );
		}
		this.pending.clear();
		this.child = null;
		this.ready = null;
	}

	/**
	 * Send a JSON-RPC request and resolve with its response envelope.
	 *
	 * @param {string} method JSON-RPC method.
	 * @param {object} params Method params.
	 * @return {Promise<object>} Response envelope.
	 */
	request( method, params = {} ) {
		return this.start().then( () => new Promise( ( resolve, reject ) => {
			const id = this.nextId++;
			const timer = setTimeout( () => {
				this.pending.delete( id );
				reject( new Error( `Shed MCP request timed out after ${ this.requestTimeoutMs }ms: ${ method }` ) );
			}, this.requestTimeoutMs );
			this.pending.set( id, { resolve, reject, timer } );
			this.child.stdin.write( `${ JSON.stringify( { jsonrpc: '2.0', id, method, params } ) }\n` );
		} ) );
	}

	/**
	 * Run the MCP initialize handshake.
	 *
	 * @return {Promise<object>} The initialize result.
	 */
	async initialize() {
		const res = await this.request( 'initialize', {
			protocolVersion: SHED_PROTOCOL_VERSION,
			capabilities: {},
			clientInfo: { name: 'nvoos-shed-client', version: '0.1.0-alpha.1' },
		} );
		if ( res.error ) {
			throw new Error( `Shed initialize failed: ${ res.error.message || JSON.stringify( res.error ) }` );
		}
		return res.result || {};
	}

	/**
	 * List the live tool surface.
	 *
	 * @return {Promise<object[]>} Tool descriptors.
	 */
	async listTools() {
		const res = await this.request( 'tools/list', {} );
		if ( res.error ) {
			throw new Error( `Shed tools/list failed: ${ res.error.message || JSON.stringify( res.error ) }` );
		}
		return Array.isArray( res.result?.tools ) ? res.result.tools : [];
	}

	/**
	 * Call a tool.
	 *
	 * @param {string} name Tool name.
	 * @param {object} args Tool arguments.
	 * @return {Promise<object>} The JSON-RPC response envelope.
	 */
	callTool( name, args = {} ) {
		return this.request( 'tools/call', { name, arguments: args } );
	}

	/** Stop the child process. */
	close() {
		if ( this.child ) {
			this.child.kill();
			this.child = null;
			this.ready = null;
		}
	}
}
