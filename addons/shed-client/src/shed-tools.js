// SPDX-License-Identifier: MIT
/**
 * @fileoverview Shed MCP tool mirror.
 *
 * Mirrors the tool surface of the Shed MCP server (`npx shedcloud mcp`,
 * source `https://github.com/emergentai/shed/blob/main/src/mcp.js`, read
 * 2026-12-22 at package version 0.10.0). The bridge uses this to:
 *
 *   1. Classify each tool as read-only or write so the write gate can be
 *      enforced before a call is forwarded (MCP spec 2025-06-18: implementors
 *      SHOULD obtain explicit user consent before invoking a tool).
 *   2. Fail loudly when Shed adds, renames or removes a tool (drift gate) —
 *      the upstream is 0.x and its tool set may change between releases.
 *
 * The mirror is intentionally data-only: `tools/list` from the live server is
 * still the authoritative schema at runtime. This table is the *policy* view.
 */

/**
 * Tool classification.
 *
 * `write: true` means the tool changes server state (a deploy, a share, data
 * mutation, or a destructive delete) and therefore requires explicit owner
 * confirmation before the bridge forwards it.
 *
 * @typedef {object} ShedToolPolicy
 * @property {boolean} write        True when the tool mutates remote state.
 * @property {boolean} destructive  True when the tool can destroy data or an app.
 * @property {string}  purpose      One-line description for logs and docs.
 */

/** @type {Readonly<Record<string, ShedToolPolicy>>} */
export const SHED_TOOL_POLICY = Object.freeze( {
	shed_login: { write: false, destructive: false, purpose: 'Send a sign-in link and complete sign-in on the next call.' },
	shed_whoami: { write: false, destructive: false, purpose: 'Report who is signed in, the plan and usage.' },
	shed_list: { write: false, destructive: false, purpose: 'List apps the signed-in user can open.' },
	shed_info: { write: false, destructive: false, purpose: 'Show an app: URL, sharing, versions, record count.' },
	shed_data: { write: false, destructive: false, purpose: 'Read what people entered in an app.' },
	shed_init: { write: true, destructive: false, purpose: 'Write a starter app (a shared notes list) into a local folder.' },
	shed_deploy: { write: true, destructive: false, purpose: 'Deploy a folder with index.html as a new version; returns the URL.' },
	shed_share: { write: true, destructive: false, purpose: 'Change who can open an app (people, org, signed-in, public).' },
	shed_add_entries: { write: true, destructive: false, purpose: 'Add entries to a collection (list, JSON/JSONL/CSV).' },
	shed_update_entry: { write: true, destructive: false, purpose: 'Change some fields of one entry.' },
	shed_remove_entries: { write: true, destructive: true, purpose: 'Remove entries from a collection (owners).' },
	shed_delete: { write: true, destructive: true, purpose: 'Delete an app, its versions and all data (needs confirm == app).' },
} );

/** Tool names this bridge knows how to classify. */
export const SHED_TOOL_NAMES = Object.freeze( Object.keys( SHED_TOOL_POLICY ) );

/**
 * Whether a tool name is a write tool.
 *
 * @param {string} name Bare Shed tool name (e.g. `shed_deploy`).
 * @return {boolean} True for write tools.
 */
export function isWriteTool( name ) {
	return SHED_TOOL_POLICY[ name ]?.write === true;
}

/**
 * Whether a tool name is destructive.
 *
 * @param {string} name Bare Shed tool name.
 * @return {boolean} True for destructive tools.
 */
export function isDestructiveTool( name ) {
	return SHED_TOOL_POLICY[ name ]?.destructive === true;
}

/**
 * Compare the live tool list against the policy mirror.
 *
 * Returns the names that are unknown upstream-side (added since the mirror)
 * and the names the mirror knows but the server did not advertise (removed or
 * renamed). Both are drift and should fail the bridge's startup check unless
 * an operator explicitly allows it.
 *
 * @param {string[]} liveNames Tools advertised by the live `tools/list`.
 * @return {{ unknown: string[], missing: string[] }}
 */
export function diffTools( liveNames ) {
	const live = new Set( Array.isArray( liveNames ) ? liveNames : [] );
	const known = new Set( SHED_TOOL_NAMES );
	const unknown = [ ...live ].filter( ( n ) => ! known.has( n ) ).sort();
	const missing = [ ...known ].filter( ( n ) => ! live.has( n ) ).sort();
	return { unknown, missing };
}
