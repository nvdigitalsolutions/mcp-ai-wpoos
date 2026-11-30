// SPDX-License-Identifier: MIT
/**
 * @fileoverview `json_pointer_query` — resolve an RFC 6901 JSON Pointer.
 *
 * RFC 6901 is small enough to implement exactly, and the escape order matters:
 * `~1` becomes `/` and `~0` becomes `~`, unescaped in that order so `~01`
 * resolves to the literal `~1` rather than to `/`.
 */

/** Pointers longer than this are a mistake, not a document structure. */
const MAX_POINTER = 2048;

/**
 * Split a JSON Pointer into reference tokens.
 *
 * @param {string} pointer RFC 6901 pointer.
 * @return {string[]|null} Tokens, or null when the syntax is invalid.
 */
function parsePointer( pointer ) {
	if ( '' === pointer ) {
		return [];
	}

	if ( ! pointer.startsWith( '/' ) ) {
		return null;
	}

	return pointer
		.slice( 1 )
		.split( '/' )
		.map( ( token ) => token.replace( /~1/g, '/' ).replace( /~0/g, '~' ) );
}

export default {
	name: 'json_pointer_query',

	title: 'JSON Pointer query',

	description:
		'Resolve an RFC 6901 JSON Pointer against a JSON document and return the addressed value. Read-only and deterministic.',

	annotations: {
		readOnlyHint: true,
		destructiveHint: false,
		idempotentHint: true,
		openWorldHint: false,
	},

	inputSchema: {
		type: 'object',
		properties: {
			document: {
				description: 'The JSON document to address. Any JSON value.',
			},
			pointer: {
				type: 'string',
				description:
					'RFC 6901 pointer, e.g. "/docs/0/title". Empty string addresses the whole document.',
			},
		},
		required: [ 'document', 'pointer' ],
		additionalProperties: false,
	},

	outputSchema: {
		type: 'object',
		properties: {
			found: {
				type: 'boolean',
				description: 'Whether the pointer resolved.',
			},
			value: {
				description: 'The addressed value. Absent when found is false.',
			},
		},
		required: [ 'found' ],
		additionalProperties: false,
	},

	/**
	 * Execute the tool.
	 *
	 * @param {object} args Validated arguments.
	 * @return {{ok: true, value: object}|{ok: false, message: string}} Outcome.
	 */
	run( args ) {
		const pointer = args.pointer;
		const document = args.document;

		if ( 'string' !== typeof pointer ) {
			return { ok: false, message: 'pointer must be a string' };
		}

		if ( pointer.length > MAX_POINTER ) {
			return {
				ok: false,
				message: `pointer is ${ pointer.length } characters; the limit is ${ MAX_POINTER }`,
			};
		}

		const tokens = parsePointer( pointer );
		if ( null === tokens ) {
			return { ok: false, message: 'pointer must be empty or start with "/"' };
		}

		let current = document;

		for ( const token of tokens ) {
			if ( Array.isArray( current ) ) {
				if ( ! /^(0|[1-9][0-9]*)$/.test( token ) ) {
					return { ok: true, value: { found: false } };
				}
				const index = Number( token );
				if ( index >= current.length ) {
					return { ok: true, value: { found: false } };
				}
				current = current[ index ];
				continue;
			}

			if ( null === current || 'object' !== typeof current ) {
				return { ok: true, value: { found: false } };
			}

			if ( ! Object.prototype.hasOwnProperty.call( current, token ) ) {
				return { ok: true, value: { found: false } };
			}

			current = current[ token ];
		}

		return { ok: true, value: { found: true, value: current } };
	},
};
