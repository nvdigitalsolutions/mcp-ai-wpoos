// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Secret redaction for operator surfaces and logs (Proposal 215).
 *
 * Default-reject: any object value whose key looks like a credential
 * (token/secret/key/password) is replaced before it can reach a response,
 * a log line or the audit sink. This is deliberately an allowlist by key
 * shape rather than a blocklist of known values — OpenAPI/ASVS §2.1/§2.4
 * require secrets never be echoed; NIST SP 800-63B §5.1.1.2 requires
 * verifiers log only a stable non-reversible identifier.
 *
 * The raw public key keeps working for live policy matching and GEO_MAP,
 * but is never serialized (see src/utils/key-labels.js).
 */

/** Key-name patterns that indicate a credential value. */
const SECRET_KEY_RE = /^(.*(token|secret|password|passwd|api[_-]?key|authorization|credential).*)$/i;

/**
 * Redact a single scalar-ish value to a fixed marker.
 *
 * @param {*} value Original value (never returned).
 * @return {string} Redaction marker.
 */
const MARKER = '[redacted]';

/**
 * Walk a value and redact any credential-shaped property.
 *
 * Arrays and nested objects are traversed; primitives pass through unless
 * they match the secret-key rule at the property level.
 *
 * @param {*}      value Value to scrub.
 * @return {*}             Scrubbed copy (never mutates the input).
 */
export function redact( value ) {
	if ( null === value || 'undefined' === typeof value ) {
		return value;
	}
	if ( Array.isArray( value ) ) {
		return value.map( ( item ) => redact( item ) );
	}
	if ( 'object' === typeof value ) {
		const out = {};
		for ( const [ key, item ] of Object.entries( value ) ) {
			if ( SECRET_KEY_RE.test( key ) ) {
				// A gateway key label/fingerprint is safe to show; a raw key is not.
				out[ key ] = MARKER;
				continue;
			}
			out[ key ] = redact( item );
		}
		return out;
	}
	return value;
}

/**
 * True when a string looks like a configured secret value.
 *
 * Used by tests and the snapshot check: "does this payload contain any of
 * the configured secrets?"
 *
 * @param {string}   text    Serialized payload.
 * @param {string[]} secrets Configured secret values.
 * @return {boolean} Whether any secret appears in the text.
 */
export function containsSecret( text, secrets ) {
	if ( ! text || ! secrets?.length ) {
		return false;
	}
	const haystack = String( text );
	return secrets
		.filter( ( s ) => 'string' === typeof s && s.length >= 8 )
		.some( ( s ) => haystack.includes( s ) );
}
