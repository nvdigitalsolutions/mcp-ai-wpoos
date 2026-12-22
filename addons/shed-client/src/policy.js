// SPDX-License-Identifier: MIT
/**
 * @fileoverview Shed write gate.
 *
 * Every write tool in `SHED_TOOL_POLICY` requires explicit confirmation before
 * the shim forwards it to Shed. Confirmation is a boolean `confirmed: true`
 * argument the caller (an NV oOS assistant after owner consent) must supply —
 * mirrors the gateway's fail-closed `require_approval` policy: a write without
 * `confirmed` is refused, not retried or defaulted.
 *
 * The gate also rejects a destructive call whose `confirm` does not equal the
 * app name (Shed's own `shed_delete` contract).
 */

import { isWriteTool, isDestructiveTool } from './shed-tools.js';

/**
 * Validate a tool call before it is forwarded.
 *
 * @param {string} name Tool name (bare, e.g. `shed_deploy`).
 * @param {object} args Tool arguments.
 * @return {{ allowed: boolean, reason?: string }} Gate decision.
 */
export function checkToolCall( name, args = {} ) {
	if ( ! isWriteTool( name ) ) {
		return { allowed: true };
	}
	if ( args.confirmed !== true ) {
		return {
			allowed: false,
			reason: `Shed tool "${ name }" is a write tool and requires explicit confirmation (pass confirmed: true after owner consent).`,
		};
	}
	if ( isDestructiveTool( name ) && name === 'shed_delete' ) {
		if ( args.app === undefined || args.confirm !== args.app ) {
			return {
				allowed: false,
				reason: 'shed_delete requires confirm to equal the app name (destructive, no undo).',
			};
		}
	}
	return { allowed: true };
}

/**
 * Strip the bridge-only `confirmed` flag from arguments before forwarding.
 *
 * The flag is a bridge concern; Shed's tool schemas do not declare it. Some
 * schemas reject unknown properties, so it must not reach the server.
 *
 * @param {object} args Raw arguments.
 * @return {object} Arguments without `confirmed`.
 */
export function forwardableArgs( args = {} ) {
	const { confirmed, ...rest } = args;
	return rest;
}
