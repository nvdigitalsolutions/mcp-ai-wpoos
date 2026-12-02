// SPDX-License-Identifier: MIT
/**
 * @fileoverview Configuration defaults.
 *
 * The two behaviours under test are the security-relevant ones: the server
 * refuses to start without a token, and the default bind plus the default
 * origin list are both loopback-only.
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';

import { assertStartable, loadConfig } from '../src/config.js';

test( 'loadConfig defaults to a loopback bind on port 3000', () => {
	const config = loadConfig( {} );

	assert.equal( config.host, '127.0.0.1' );
	assert.equal( config.port, 3000 );
	assert.equal( config.token, '' );
	assert.equal( config.previousToken, '' );
	assert.equal( config.allowLegacy, true );
	assert.equal( config.maxBodyBytes, 1024 * 1024 );
} );

test( 'the default origin list is the loopback forms of the bound port', () => {
	const config = loadConfig( { PORT: '4100' } );

	assert.deepEqual( config.allowedOrigins, [
		'http://127.0.0.1:4100',
		'http://localhost:4100',
		'http://[::1]:4100',
	] );
} );

test( 'a non-loopback bind has no default origin', () => {
	// An operator exposing the server chooses the origins it may be reached
	// from; guessing one would be wrong in every direction.
	const config = loadConfig( { HOST: '0.0.0.0' } );

	assert.deepEqual( config.allowedOrigins, [] );
} );

test( 'an explicit origin list replaces the defaults, lower-cased and trimmed', () => {
	const config = loadConfig( {
		MCP_TOOLPACK_ALLOWED_ORIGINS: ' HTTPS://Example.COM , http://localhost:3000 ,, ',
	} );

	assert.deepEqual( config.allowedOrigins, [ 'https://example.com', 'http://localhost:3000' ] );
} );

test( 'legacy support is only disabled by an explicit falsey value', () => {
	assert.equal( loadConfig( { MCP_TOOLPACK_ALLOW_LEGACY: '0' } ).allowLegacy, false );
	assert.equal( loadConfig( { MCP_TOOLPACK_ALLOW_LEGACY: 'false' } ).allowLegacy, false );
	assert.equal( loadConfig( { MCP_TOOLPACK_ALLOW_LEGACY: 'no' } ).allowLegacy, false );
	assert.equal( loadConfig( { MCP_TOOLPACK_ALLOW_LEGACY: '1' } ).allowLegacy, true );
	assert.equal( loadConfig( { MCP_TOOLPACK_ALLOW_LEGACY: 'anything' } ).allowLegacy, true );
} );

test( 'a nonsensical port falls back to the default', () => {
	assert.equal( loadConfig( { PORT: 'not-a-number' } ).port, 3000 );
	assert.equal( loadConfig( { PORT: '-1' } ).port, 3000 );
	assert.equal( loadConfig( { PORT: '0' } ).port, 3000 );
} );

test( 'assertStartable throws without a token', () => {
	assert.throws( () => assertStartable( loadConfig( {} ) ), /MCP_TOOLPACK_TOKEN is required/ );
} );

test( 'assertStartable passes with a token', () => {
	assert.doesNotThrow( () => assertStartable( loadConfig( { MCP_TOOLPACK_TOKEN: 'x' } ) ) );
} );
