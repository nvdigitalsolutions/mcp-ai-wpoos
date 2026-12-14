// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Tool-name preflight for MCP aggregator front doors.
 *
 * The gateway already namespaces tools as `<site-slug>_<tool>` using the MCP
 * tool-name grammar `^[a-zA-Z0-9_-]{1,64}$`. An aggregator in front of the
 * gateway (for example Aperture) adds its own `<connectorID>_` prefix. That
 * extra prefix can push a previously legal name past 64 characters or create
 * a duplicate after normalisation, so the combined surface must be checked
 * before a connector is enabled.
 *
 * This module is deliberately dependency-free and pure so it can be used by
 * the CLI (bin/check-tool-names.mjs) and by tests without network access.
 */

/** MCP tool-name maximum length. */
export const DEFAULT_MAX_TOOL_NAME_LENGTH = 64;

/** Characters the MCP tool-name grammar permits. */
const TOOL_NAME_CHARS = /^[a-zA-Z0-9_-]+$/;

/**
 * Normalise an aggregator prefix to exactly one trailing underscore.
 *
 * Accepts `nvoos` or `nvoos_` so callers do not have to remember the
 * separator. An empty value means "no prefix".
 *
 * @param {string} prefix Raw prefix.
 * @return {string} Normalised prefix (`''` or ending in `_`).
 */
export function normalizePrefix( prefix ) {
	const raw = String( prefix || '' ).trim();
	if ( ! raw ) {
		return '';
	}
	return raw.endsWith( '_' ) ? raw : `${ raw }_`;
}

/**
 * Parse a tools/list response body.
 *
 * Accepts four shapes:
 *   - a JSON-RPC object with `result.tools`
 *   - a bare `{ tools: [...] }` object
 *   - a bare tools array
 *   - an SSE body whose `data:` line carries one of the above
 *
 * @param {object|string|Array} payload Response body or parsed object.
 * @return {Array<object>} Tool definitions.
 * @throws {Error} When no tools array can be found.
 */
export function extractTools( payload ) {
	if ( Array.isArray( payload ) ) {
		return payload;
	}

	if ( 'string' === typeof payload ) {
		const text = payload.trim();
		if ( ! text ) {
			throw new Error( 'Empty response body.' );
		}

		if ( text.startsWith( '{' ) || text.startsWith( '[' ) ) {
			return extractTools( JSON.parse( text ) );
		}

		// SSE: events are separated by blank lines; take the first data line
		// that parses to a tools payload. Aperture returns tools/list as SSE.
		for ( const line of text.split( /\r?\n/ ) ) {
			const match = /^data:\s*(.*)$/.exec( line.trim() );
			if ( ! match || ! match[ 1 ] ) {
				continue;
			}
			try {
				return extractTools( JSON.parse( match[ 1 ] ) );
			} catch {
				// Not this event; keep scanning.
			}
		}

		throw new Error( 'No JSON tools payload found in the SSE response.' );
	}

	if ( payload && 'object' === typeof payload ) {
		const tools = payload.result?.tools ?? payload.tools;
		if ( Array.isArray( tools ) ) {
			return tools;
		}
	}

	throw new Error( 'Response does not contain a tools array (expected result.tools or tools).' );
}

/**
 * Validate tool names after applying an aggregator prefix.
 *
 * @param {Array<object|string>} tools      Tool definitions or bare names.
 * @param {object}               [options]  Options.
 * @param {string}               [options.prefix]    Aggregator prefix.
 * @param {number}               [options.maxLength] Maximum exposed name length.
 * @return {{prefix: string, maxLength: number, rows: Array, errors: string[], duplicates: string[]}} Report.
 */
export function validateToolNames( tools, options = {} ) {
	const prefix = normalizePrefix( options.prefix );
	const maxLength = Number.isInteger( options.maxLength )
		? options.maxLength
		: DEFAULT_MAX_TOOL_NAME_LENGTH;

	if ( maxLength < 1 || maxLength > 200 ) {
		throw new Error( 'maxLength must be an integer between 1 and 200.' );
	}
	if ( ! Array.isArray( tools ) ) {
		throw new Error( 'tools must be an array.' );
	}

	const namePattern = new RegExp( `^[a-zA-Z0-9_-]{1,${ maxLength }}$` );
	const rows = [];
	const errors = [];
	const duplicates = [];
	const seen = new Map();

	for ( const tool of tools ) {
		const original = 'string' === typeof tool ? tool : tool?.name;
		if ( 'string' !== typeof original || ! original.trim() ) {
			errors.push( 'A tool has a missing or non-string name.' );
			continue;
		}

		const exposed = `${ prefix }${ original }`;
		let valid = true;

		if ( ! TOOL_NAME_CHARS.test( original ) ) {
			valid = false;
			errors.push( `"${ original }" contains characters outside [a-zA-Z0-9_-].` );
		}
		if ( exposed.length > maxLength ) {
			valid = false;
			errors.push( `"${ exposed }" is ${ exposed.length } characters (max ${ maxLength }).` );
		}
		if ( ! namePattern.test( exposed ) ) {
			valid = false;
			errors.push( `"${ exposed }" does not match ^[a-zA-Z0-9_-]{1,${ maxLength }}.` );
		}

		if ( seen.has( exposed ) ) {
			valid = false;
			if ( ! duplicates.includes( exposed ) ) {
				duplicates.push( exposed );
				errors.push( `"${ exposed }" appears more than once after prefixing.` );
			}
		} else {
			seen.set( exposed, true );
		}

		rows.push( { original, exposed, length: exposed.length, valid } );
	}

	return { prefix, maxLength, rows, errors, duplicates };
}

/**
 * Format a report as an aligned plain-text table.
 *
 * @param {object} report Result of validateToolNames().
 * @return {string} Human-readable report.
 */
export function formatReport( report ) {
	const lines = [
		`Prefix: ${ report.prefix || '(none)' }`,
		`Max length: ${ report.maxLength }`,
		`Tools: ${ report.rows.length }`,
		'',
	];

	const width = Math.max( 6, ...report.rows.map( ( row ) => row.exposed.length ) );
	for ( const row of report.rows ) {
		lines.push(
			`${ row.valid ? 'ok  ' : 'FAIL' } ${ String( row.length ).padStart( 3 ) }  ${ row.exposed.padEnd( width ) }`
		);
	}

	if ( report.errors.length ) {
		lines.push( '', 'Errors:' );
		for ( const error of report.errors ) {
			lines.push( `  - ${ error }` );
		}
	}

	lines.push( '', report.errors.length ? 'RESULT: FAIL' : 'RESULT: PASS' );
	return lines.join( '\n' );
}
