// SPDX-License-Identifier: MIT
/**
 * @fileoverview Tool registry for the pack.
 *
 * A tool is a plain descriptor plus a `run` that never throws: the dispatcher
 * needs to distinguish "the call was invalid" (a protocol error) from "the call
 * was fine and the work failed" (a result with `isError: true`), and a thrown
 * exception erases that distinction.
 */

import cryptoDigest from './crypto-digest.js';
import jsonPointerQuery from './json-pointer-query.js';
import regexExtract from './regex-extract.js';

const TOOLS = [ cryptoDigest, jsonPointerQuery, regexExtract ];

/**
 * The `tools/list` projection of every tool.
 *
 * @return {object[]} Tool descriptors.
 */
export function listTools() {
	return TOOLS.map( ( tool ) => ( {
		name: tool.name,
		title: tool.title,
		description: tool.description,
		inputSchema: tool.inputSchema,
		outputSchema: tool.outputSchema,
		annotations: tool.annotations,
	} ) );
}

/**
 * Look a tool up by slug.
 *
 * @param {string} name Tool slug.
 * @return {object|null} The tool, or null.
 */
export function getTool( name ) {
	return TOOLS.find( ( tool ) => tool.name === name ) ?? null;
}

/**
 * How many tools the pack exposes.
 *
 * @return {number} Count.
 */
export function toolCount() {
	return TOOLS.length;
}
