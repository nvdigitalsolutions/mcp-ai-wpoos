// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Audit-safe key identities and operator labels.
 *
 * The gateway used to publish the raw public key as its identity: it was the
 * `key` field in request logs, audit-sink events, quota scopes, recorded
 * policy-simulation entries and the admin policy view. Anyone who could read
 * a log line could replay the key.
 *
 * This module derives a stable, non-reversible fingerprint for every key and
 * lets operators attach a human-readable label with `GATEWAY_KEY_LABELS`. The
 * label (or the fingerprint when unlabelled) becomes the request identity.
 * The raw key survives only on `req.gatewayKey`, where live policy matching
 * and a static `GEO_MAP` still need it, and is never logged.
 */

import { createHash } from 'node:crypto';

/**
 * Accepted label shape: one token, no whitespace or separators that would
 * split the env map, capped for log hygiene.
 */
export const KEY_LABEL_RE = /^[A-Za-z0-9][A-Za-z0-9._:-]{0,63}$/;

/** Prefix on a derived identifier so logs can tell a digest from a label. */
export const FINGERPRINT_PREFIX = 'k_';

/** Fingerprint length in hex characters (64 bits — collision-safe per fleet). */
const FINGERPRINT_HEX = 16;

/**
 * Stable, non-reversible identifier for a raw key.
 *
 * Deterministic across restarts and replicas (so quotas, rate-limit buckets
 * and audit trails stay consistent) and short enough to scan in a log line.
 * A SHA-256 digest of a 256-bit random key is not a brute-force target.
 *
 * @param {string} rawKey Raw public key.
 * @return {string} `k_<16 hex>`.
 */
export function keyFingerprint( rawKey ) {
	const hex = createHash( 'sha256' ).update( String( rawKey ) ).digest( 'hex' );
	return FINGERPRINT_PREFIX + hex.slice( 0, FINGERPRINT_HEX );
}

/**
 * Parse `GATEWAY_KEY_LABELS`.
 *
 * Two forms, mirroring `GATEWAY_PUBLIC_KEYS` so operators already know it:
 *
 *   `key=label;key2=label2`
 *   `{"key":"label","key2":"label2"}`
 *
 * Labels must be unique: the label is the identity used for rate-limit and
 * quota scopes, so two keys sharing one label would share a bucket. Invalid
 * or duplicate labels are errors (fail closed at boot).
 *
 * @param {string}   raw    Raw env value.
 * @param {string[]} errors Shared error collector.
 * @return {Map<string, string>} Raw key → label.
 */
export function parseKeyLabels( raw, errors = [] ) {
	const map = new Map();
	if ( ! raw || ! String( raw ).trim() ) {
		return map;
	}

	const trimmed = String( raw ).trim();
	const seen = new Set();

	/**
	 * Validate and insert one pair.
	 *
	 * @param {*} key   Raw key.
	 * @param {*} label Label.
	 * @return {void}
	 */
	const add = ( key, label ) => {
		const rawKey = String( key || '' ).trim();
		const name = String( label || '' ).trim();
		if ( ! rawKey || ! name ) {
			return;
		}
		if ( ! KEY_LABEL_RE.test( name ) ) {
			errors.push(
				`GATEWAY_KEY_LABELS label "${ name }" must match ${ KEY_LABEL_RE.source }.`
			);
			return;
		}
		if ( seen.has( name ) ) {
			errors.push(
				`GATEWAY_KEY_LABELS repeats the label "${ name }" — labels identify a key in logs, audit and quotas, so they must be unique.`
			);
			return;
		}
		seen.add( name );
		map.set( rawKey, name );
	};

	if ( trimmed.startsWith( '{' ) ) {
		try {
			const parsed = JSON.parse( trimmed );
			if ( parsed && 'object' === typeof parsed && ! Array.isArray( parsed ) ) {
				for ( const [ key, label ] of Object.entries( parsed ) ) {
					add( key, label );
				}
				return map;
			}
		} catch {
			// Fall through to the `key=label;…` form.
		}
	}

	for ( const entry of trimmed.split( ';' ) ) {
		const eq = entry.indexOf( '=' );
		if ( -1 === eq ) {
			continue;
		}
		add( entry.slice( 0, eq ), entry.slice( eq + 1 ) );
	}

	return map;
}

/**
 * Resolve a raw key to its request identity.
 *
 * @param {string}                rawKey Raw key.
 * @param {Map<string, string>}   [labels] Configured labels.
 * @return {{id: string, label: string|null}} Identity (`id` is always safe
 *         to log).
 */
export function keyIdentity( rawKey, labels ) {
	const label = labels && rawKey ? labels.get( String( rawKey ) ) || null : null;
	return { id: label || keyFingerprint( rawKey ), label };
}

/**
 * Every identifier a policy rule may legitimately match for one input.
 *
 * Rules predating labels list raw keys, so those must keep matching at
 * request time (a deny rule that silently stops matching is a security
 * regression). Labelled and fingerprinted identities are additive.
 *
 * @param {object} input Policy input (`key`, `keyId`, `keyLabel`).
 * @return {string[]} Deduplicated identifiers.
 */
export function keyIdentifiers( input ) {
	const ids = [];
	for ( const value of [ input?.key, input?.keyId, input?.keyLabel ] ) {
		if ( 'string' === typeof value && value ) {
			ids.push( value );
		}
	}
	return [ ...new Set( ids ) ];
}
