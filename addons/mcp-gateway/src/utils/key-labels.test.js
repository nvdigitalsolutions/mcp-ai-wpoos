// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Tests for audit-safe key identities.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
	KEY_LABEL_RE,
	FINGERPRINT_PREFIX,
	keyFingerprint,
	parseKeyLabels,
	keyIdentity,
	keyIdentifiers,
} from './key-labels.js';

const KEY_A = 'key-a-1234567890abcdef';
const KEY_B = 'key-b-1234567890abcdef';

test( 'keyFingerprint is prefixed, stable and does not contain the key', () => {
	const fp = keyFingerprint( KEY_A );
	assert.ok( fp.startsWith( FINGERPRINT_PREFIX ) );
	assert.strictEqual( fp, keyFingerprint( KEY_A ) );
	assert.notStrictEqual( fp, keyFingerprint( KEY_B ) );
	assert.ok( ! fp.includes( KEY_A ) );
	assert.match( fp, /^k_[0-9a-f]{16}$/ );
} );

test( 'keyFingerprint never leaks key fragments', () => {
	const fp = keyFingerprint( KEY_A );
	for ( const fragment of [ 'key-a', '1234567890' ] ) {
		assert.ok( ! fp.includes( fragment ), `fingerprint leaked "${ fragment }"` );
	}
} );

test( 'parseKeyLabels accepts the key=label;… form', () => {
	const labels = parseKeyLabels( `${ KEY_A }=demo;${ KEY_B }=fleet-ops` );
	assert.deepEqual( [ ...labels.entries() ], [
		[ KEY_A, 'demo' ],
		[ KEY_B, 'fleet-ops' ],
	] );
} );

test( 'parseKeyLabels accepts the JSON object form', () => {
	const labels = parseKeyLabels( JSON.stringify( { [ KEY_A ]: 'demo' } ) );
	assert.strictEqual( labels.get( KEY_A ), 'demo' );
} );

test( 'parseKeyLabels is empty and error-free when unset', () => {
	const errors = [];
	assert.strictEqual( parseKeyLabels( '', errors ).size, 0 );
	assert.strictEqual( parseKeyLabels( undefined, errors ).size, 0 );
	assert.deepEqual( errors, [] );
} );

test( 'parseKeyLabels rejects a malformed label', () => {
	const errors = [];
	const labels = parseKeyLabels( `${ KEY_A }=has space`, errors );
	assert.strictEqual( labels.size, 0 );
	assert.match( errors[ 0 ], /must match/ );
} );

test( 'parseKeyLabels rejects duplicate labels', () => {
	const errors = [];
	const labels = parseKeyLabels( `${ KEY_A }=shared;${ KEY_B }=shared`, errors );
	assert.strictEqual( labels.size, 1 );
	assert.ok( errors.some( ( error ) => error.includes( 'must be unique' ) ) );
} );

test( 'KEY_LABEL_RE accepts realistic labels and rejects separators', () => {
	for ( const label of [ 'demo', 'fleet-ops', 'site.a', 'team:alpha', 'k_abc123' ] ) {
		assert.ok( KEY_LABEL_RE.test( label ), `should accept "${ label }"` );
	}
	for ( const label of [ '', ' has space', 'semi;colon', 'eq=uals', 'com,ma' ] ) {
		assert.ok( ! KEY_LABEL_RE.test( label ), `should reject "${ label }"` );
	}
} );

test( 'keyIdentity prefers the configured label, else the fingerprint', () => {
	const labels = new Map( [ [ KEY_A, 'demo' ] ] );
	assert.deepStrictEqual( keyIdentity( KEY_A, labels ), { id: 'demo', label: 'demo' } );
	assert.deepStrictEqual( keyIdentity( KEY_B, labels ), {
		id: keyFingerprint( KEY_B ),
		label: null,
	} );
	assert.deepStrictEqual( keyIdentity( KEY_B ), {
		id: keyFingerprint( KEY_B ),
		label: null,
	} );
} );

test( 'keyIdentifiers deduplicates and tolerates missing fields', () => {
	assert.deepStrictEqual( keyIdentifiers( { key: 'raw', keyId: 'raw', keyLabel: 'demo' } ), [
		'raw',
		'demo',
	] );
	assert.deepStrictEqual( keyIdentifiers( { key: 'raw' } ), [ 'raw' ] );
	assert.deepStrictEqual( keyIdentifiers( {} ), [] );
	assert.deepStrictEqual( keyIdentifiers( null ), [] );
} );
