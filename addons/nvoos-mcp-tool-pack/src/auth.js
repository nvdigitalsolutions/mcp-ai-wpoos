// SPDX-License-Identifier: MIT
/**
 * @fileoverview Token authentication for the tool pack.
 *
 * The comparison hashes both sides before `timingSafeEqual` because that
 * function requires equal-length buffers: comparing raw values of different
 * lengths throws, and padding to equal length leaks the expected length. Hash
 * first, compare the digests — constant time regardless of input length.
 *
 * A previous token is accepted for one rotation window. Removal of the window
 * is deliberately manual: a rotation that silently rejects the holder of the
 * old token is a silent outage.
 */

import { createHash, timingSafeEqual } from 'node:crypto';

/**
 * Constant-time comparison of two token strings.
 *
 * @param {unknown} provided Value presented by the caller.
 * @param {string}  expected Configured token.
 * @return {boolean} Whether they match.
 */
export function tokenMatches( provided, expected ) {
	if ( 'string' !== typeof provided || '' === provided || '' === expected ) {
		return false;
	}

	const a = createHash( 'sha256' ).update( provided, 'utf8' ).digest();
	const b = createHash( 'sha256' ).update( expected, 'utf8' ).digest();

	return timingSafeEqual( a, b );
}

/**
 * Whether a request carries an acceptable token.
 *
 * @param {Record<string, string|string[]|undefined>} headers Request headers.
 * @param {object} config Config carrying `token` and `previousToken`.
 * @return {boolean} Whether the request is authorised.
 */
export function isAuthorized( headers, config ) {
	const presented = headers[ 'x-mcp-token' ];

	if ( '' === config.token ) {
		// Unconfigured tokens authorise nothing. A dev convenience here would be
		// an unauthenticated production server one forgotten env var away.
		return false;
	}

	if ( tokenMatches( presented, config.token ) ) {
		return true;
	}

	return '' !== config.previousToken && tokenMatches( presented, config.previousToken );
}
