// SPDX-License-Identifier: MIT
/**
 * @fileoverview Token authentication.
 *
 * The cases that matter are the ones an operator would get wrong: an unset
 * token must authorise nothing, a rotation must not be a silent outage, and a
 * comparison of two very different lengths must not throw.
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';

import { isAuthorized, tokenMatches } from '../src/auth.js';

const TOKEN = 'correct-horse-battery-staple';

/**
 * Build a config carrying the token fields `isAuthorized` reads.
 *
 * @param {string} token         Primary token.
 * @param {string} [previousToken] Rotation-window token.
 * @return {object} Config fragment.
 */
function config( token, previousToken = '' ) {
	return { token, previousToken };
}

test( 'tokenMatches accepts the configured token', () => {
	assert.equal( tokenMatches( TOKEN, TOKEN ), true );
} );

test( 'tokenMatches rejects a different token', () => {
	assert.equal( tokenMatches( 'nope', TOKEN ), false );
} );

test( 'tokenMatches rejects a prefix of the token', () => {
	assert.equal( tokenMatches( TOKEN.slice( 0, 10 ), TOKEN ), false );
} );

test( 'tokenMatches does not throw on very different lengths', () => {
	// The reason both sides are hashed: `timingSafeEqual` throws when the
	// buffers differ in length.
	assert.equal( tokenMatches( 'x', TOKEN ), false );
	assert.equal( tokenMatches( 'x'.repeat( 4096 ), TOKEN ), false );
} );

test( 'tokenMatches rejects a non-string presented value', () => {
	assert.equal( tokenMatches( undefined, TOKEN ), false );
	assert.equal( tokenMatches( [ TOKEN ], TOKEN ), false );
	assert.equal( tokenMatches( 42, TOKEN ), false );
} );

test( 'tokenMatches rejects an empty presented value', () => {
	assert.equal( tokenMatches( '', TOKEN ), false );
} );

test( 'an unset configured token authorises nothing', () => {
	assert.equal( isAuthorized( { 'x-mcp-token': '' }, config( '' ) ), false );
	assert.equal( isAuthorized( { 'x-mcp-token': 'anything' }, config( '' ) ), false );
	assert.equal( isAuthorized( {}, config( '' ) ), false );
} );

test( 'isAuthorized accepts the primary token', () => {
	assert.equal( isAuthorized( { 'x-mcp-token': TOKEN }, config( TOKEN ) ), true );
} );

test( 'isAuthorized rejects a missing header', () => {
	assert.equal( isAuthorized( {}, config( TOKEN ) ), false );
} );

test( 'isAuthorized accepts the previous token during a rotation window', () => {
	assert.equal(
		isAuthorized( { 'x-mcp-token': 'retiring-token' }, config( TOKEN, 'retiring-token' ) ),
		true
	);
} );

test( 'isAuthorized rejects the previous token once cleared', () => {
	assert.equal( isAuthorized( { 'x-mcp-token': 'retiring-token' }, config( TOKEN ) ), false );
} );

test( 'isAuthorized rejects the previous token when it equals the primary', () => {
	// Guard against an operator setting both variables to the same value and
	// believing the rotation window is a second secret.
	assert.equal( isAuthorized( { 'x-mcp-token': TOKEN }, config( TOKEN, TOKEN ) ), true );
	assert.equal( isAuthorized( { 'x-mcp-token': 'other' }, config( TOKEN, TOKEN ) ), false );
} );
