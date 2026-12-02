// SPDX-License-Identifier: MIT
/**
 * @fileoverview `regex_extract` — pull matches (and named groups) out of text.
 *
 * Three deliberate restrictions, because a caller-supplied regular expression
 * against caller-supplied text is an easy way to wedge a server:
 *
 *   - flags are an allow-list, never free text, and `g` is always forced;
 *   - the pattern length and the input length are both bounded; and
 *   - the number of matches is capped, with `truncated` reported rather than
 *     silently dropping the tail.
 *
 * These bound the damage available to backtracking. They do not eliminate it —
 * no length cap can promise that for every pattern — so the limits are
 * documented rather than presented as a safety guarantee.
 */

/** Inputs larger than this are refused with a tool error. */
const MAX_TEXT = 200000;

/** Pattern length limit. */
const MAX_PATTERN = 1000;

/** Matches per call: default and hard ceiling. */
const DEFAULT_LIMIT = 100;
const MAX_LIMIT = 1000;

/** Flags a caller may request. `g` is added regardless. */
const ALLOWED_FLAGS = [ 'i', 'm', 's', 'u' ];

export default {
	name: 'regex_extract',

	title: 'Regex extract',

	description:
		'Extract matches and capture groups from text using a JavaScript regular expression. Read-only. Input, pattern and match count are bounded.',

	annotations: {
		readOnlyHint: true,
		destructiveHint: false,
		idempotentHint: true,
		openWorldHint: false,
	},

	inputSchema: {
		type: 'object',
		properties: {
			text: {
				type: 'string',
				description: 'Text to search.',
			},
			pattern: {
				type: 'string',
				description: 'JavaScript regular expression source, without delimiters.',
			},
			flags: {
				type: 'string',
				description: 'Any of i, m, s, u. The g flag is always applied.',
			},
			limit: {
				type: 'integer',
				description: `Maximum matches to return. Default ${ DEFAULT_LIMIT }, maximum ${ MAX_LIMIT }.`,
			},
		},
		required: [ 'text', 'pattern' ],
		additionalProperties: false,
	},

	outputSchema: {
		type: 'object',
		properties: {
			matches: {
				type: 'array',
				items: {
					type: 'object',
					properties: {
						match: { type: 'string' },
						index: { type: 'integer' },
						groups: { type: 'object' },
					},
					required: [ 'match', 'index', 'groups' ],
					additionalProperties: false,
				},
			},
			count: { type: 'integer' },
			truncated: {
				type: 'boolean',
				description: 'Whether the limit stopped the scan early.',
			},
		},
		required: [ 'matches', 'count', 'truncated' ],
		additionalProperties: false,
	},

	/**
	 * Execute the tool.
	 *
	 * @param {object} args Validated arguments.
	 * @return {{ok: true, value: object}|{ok: false, message: string}} Outcome.
	 */
	run( args ) {
		const { text, pattern } = args;
		const requestedFlags = args.flags ?? '';
		const limit = args.limit ?? DEFAULT_LIMIT;

		if ( 'string' !== typeof text ) {
			return { ok: false, message: 'text must be a string' };
		}

		if ( 'string' !== typeof pattern ) {
			return { ok: false, message: 'pattern must be a string' };
		}

		if ( text.length > MAX_TEXT ) {
			return {
				ok: false,
				message: `text is ${ text.length } characters; the limit is ${ MAX_TEXT }`,
			};
		}

		if ( pattern.length > MAX_PATTERN ) {
			return {
				ok: false,
				message: `pattern is ${ pattern.length } characters; the limit is ${ MAX_PATTERN }`,
			};
		}

		if ( ! Number.isInteger( limit ) || limit < 1 || limit > MAX_LIMIT ) {
			return { ok: false, message: `limit must be an integer between 1 and ${ MAX_LIMIT }` };
		}

		for ( const flag of String( requestedFlags ) ) {
			if ( ! ALLOWED_FLAGS.includes( flag ) ) {
				return {
					ok: false,
					message: `flag "${ flag }" is not allowed; use any of ${ ALLOWED_FLAGS.join( '' ) }`,
				};
			}
		}

		let regex;
		try {
			regex = new RegExp( pattern, `${ requestedFlags }g` );
		} catch ( error ) {
			return { ok: false, message: `pattern did not compile: ${ error.message }` };
		}

		const matches = [];
		let truncated = false;

		for ( const match of text.matchAll( regex ) ) {
			if ( matches.length >= limit ) {
				truncated = true;
				break;
			}

			matches.push( {
				match: match[ 0 ],
				index: match.index ?? -1,
				// Named groups only; positional groups are already in the text.
				groups: match.groups ? { ...match.groups } : {},
			} );
		}

		return {
			ok: true,
			value: { matches, count: matches.length, truncated },
		};
	},
};
