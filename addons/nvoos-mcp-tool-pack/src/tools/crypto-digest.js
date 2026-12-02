// SPDX-License-Identifier: MIT
/**
 * @fileoverview `crypto_digest` — hash a UTF-8 string.
 *
 * Deliberately takes no secret: a hash tool that accepts a key would encourage
 * callers to pass credentials through a model's tool arguments, where they
 * land in transcripts and vendor logs. HMAC belongs in a server-side
 * integration, not in an agent-callable surface.
 */

import { createHash } from 'node:crypto';

/** Refuse inputs beyond this many bytes; a digest of a blob is not the use case. */
const MAX_TEXT = 1000000;

/** Algorithms worth exposing: one broken, two fine. */
const ALGORITHMS = [ 'sha256', 'sha512', 'sha1' ];

export default {
	name: 'crypto_digest',

	title: 'Cryptographic digest',

	description:
		'Compute a digest of a UTF-8 string. Read-only, deterministic, and takes no secret — use it for checksums and cache keys, not for signing credentials.',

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
				description: 'UTF-8 text to hash.',
			},
			algorithm: {
				type: 'string',
				enum: ALGORITHMS,
				description: 'Digest algorithm. Default sha256.',
			},
			encoding: {
				type: 'string',
				enum: [ 'hex', 'base64' ],
				description: 'Output encoding. Default hex.',
			},
		},
		required: [ 'text' ],
		additionalProperties: false,
	},

	outputSchema: {
		type: 'object',
		properties: {
			algorithm: { type: 'string' },
			encoding: { type: 'string' },
			digest: { type: 'string' },
			bytes: {
				type: 'integer',
				description: 'Byte length of the input text as UTF-8.',
			},
		},
		required: [ 'algorithm', 'encoding', 'digest', 'bytes' ],
		additionalProperties: false,
	},

	/**
	 * Execute the tool.
	 *
	 * @param {object} args Validated arguments.
	 * @return {{ok: true, value: object}|{ok: false, message: string}} Outcome.
	 */
	run( args ) {
		const text = args.text;
		const algorithm = args.algorithm ?? 'sha256';
		const encoding = args.encoding ?? 'hex';

		if ( 'string' !== typeof text ) {
			return { ok: false, message: 'text must be a string' };
		}

		const bytes = Buffer.byteLength( text, 'utf8' );
		if ( bytes > MAX_TEXT ) {
			return {
				ok: false,
				message: `text is ${ bytes } bytes; the limit is ${ MAX_TEXT }`,
			};
		}

		if ( ! ALGORITHMS.includes( algorithm ) ) {
			return {
				ok: false,
				message: `algorithm must be one of ${ ALGORITHMS.join( ', ' ) }`,
			};
		}

		if ( ! [ 'hex', 'base64' ].includes( encoding ) ) {
			return { ok: false, message: 'encoding must be hex or base64' };
		}

		const digest = createHash( algorithm ).update( text, 'utf8' ).digest( encoding );

		return { ok: true, value: { algorithm, encoding, digest, bytes } };
	},
};
