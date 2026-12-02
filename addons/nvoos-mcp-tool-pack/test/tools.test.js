// SPDX-License-Identifier: MIT
/**
 * @fileoverview Tool behaviour and bounds.
 *
 * Every tool returns the `{ok:true,value}` / `{ok:false,message}` outcome pair
 * rather than throwing — the dispatcher relies on that to keep "broken call"
 * and "call that failed" on separate channels. The bound tests exist because an
 * unbounded argument is a denial-of-service vector on an agent-callable
 * surface.
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';

import cryptoDigest from '../src/tools/crypto-digest.js';
import jsonPointerQuery from '../src/tools/json-pointer-query.js';
import regexExtract from '../src/tools/regex-extract.js';
import { getTool, listTools, toolCount } from '../src/tools/index.js';

const SHA256_ABC = 'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad';
const SHA512_ABC =
	'ddaf35a193617abacc417349ae20413112e6fa4e89a97ea20a9eeee64b55d39a' +
	'2192992a274fc1a836ba3c23a3feebbd454d4423643ce80e2a9ac94fa54ca49f';
const SHA1_ABC = 'a9993e364706816aba3e25717850c26c9cd0d89d';

test( 'the registry exposes every tool by name', () => {
	assert.equal( toolCount(), 3 );
	assert.equal( getTool( 'crypto_digest' ), cryptoDigest );
	assert.equal( getTool( 'json_pointer_query' ), jsonPointerQuery );
	assert.equal( getTool( 'regex_extract' ), regexExtract );
	assert.equal( getTool( 'nope' ), null );
} );

test( 'listTools projects only the advertised fields', () => {
	const [ first ] = listTools();

	assert.deepEqual( Object.keys( first ).sort(), [
		'annotations',
		'description',
		'inputSchema',
		'name',
		'outputSchema',
		'title',
	] );
	assert.equal( first.run, undefined );
} );

test( 'crypto_digest matches published vectors', () => {
	assert.equal(
		cryptoDigest.run( { text: 'abc', algorithm: 'sha256', encoding: 'hex' } ).value.digest,
		SHA256_ABC
	);
	assert.equal(
		cryptoDigest.run( { text: 'abc', algorithm: 'sha512', encoding: 'hex' } ).value.digest,
		SHA512_ABC
	);
	assert.equal(
		cryptoDigest.run( { text: 'abc', algorithm: 'sha1', encoding: 'hex' } ).value.digest,
		SHA1_ABC
	);
} );

test( 'crypto_digest defaults to sha256/hex', () => {
	assert.deepEqual( cryptoDigest.run( { text: 'abc' } ).value, {
		algorithm: 'sha256',
		encoding: 'hex',
		digest: SHA256_ABC,
		bytes: 3,
	} );
} );

test( 'crypto_digest reports the UTF-8 byte length, not the character count', () => {
	assert.equal( cryptoDigest.run( { text: 'é' } ).value.bytes, 2 );
} );

test( 'crypto_digest supports base64 output', () => {
	const { digest } = cryptoDigest.run( { text: 'abc', encoding: 'base64' } ).value;

	assert.equal( Buffer.from( digest, 'base64' ).toString( 'hex' ), SHA256_ABC );
} );

test( 'crypto_digest refuses non-string text', () => {
	assert.equal( cryptoDigest.run( {} ).ok, false );
	assert.equal( cryptoDigest.run( { text: 42 } ).ok, false );
} );

test( 'crypto_digest refuses an unknown algorithm', () => {
	const outcome = cryptoDigest.run( { text: 'abc', algorithm: 'md5' } );

	assert.equal( outcome.ok, false );
	assert.match( outcome.message, /algorithm must be one of/ );
} );

test( 'crypto_digest refuses an unknown encoding', () => {
	assert.equal( cryptoDigest.run( { text: 'abc', encoding: 'utf8' } ).ok, false );
} );

test( 'crypto_digest refuses input over the byte cap', () => {
	const outcome = cryptoDigest.run( { text: 'x'.repeat( 1000001 ) } );

	assert.equal( outcome.ok, false );
	assert.match( outcome.message, /limit is 1000000/ );
} );

test( 'json_pointer_query addresses the whole document with an empty pointer', () => {
	const document = { a: 1 };

	assert.deepEqual( jsonPointerQuery.run( { document, pointer: '' } ).value, {
		found: true,
		value: document,
	} );
} );

test( 'json_pointer_query walks objects and arrays', () => {
	const document = { a: { b: [ 10, 20 ] } };

	assert.deepEqual( jsonPointerQuery.run( { document, pointer: '/a/b/1' } ).value, {
		found: true,
		value: 20,
	} );
} );

test( 'json_pointer_query unescapes ~1 before ~0', () => {
	// RFC 6901 requires that order, so "~01" resolves to the literal "~1".
	assert.deepEqual(
		jsonPointerQuery.run( { document: { 'a/b': 1 }, pointer: '/a~1b' } ).value,
		{ found: true, value: 1 }
	);
	assert.deepEqual(
		jsonPointerQuery.run( { document: { 'm~n': 2 }, pointer: '/m~0n' } ).value,
		{ found: true, value: 2 }
	);
	assert.deepEqual(
		jsonPointerQuery.run( { document: { '~1': 3 }, pointer: '/~01' } ).value,
		{ found: true, value: 3 }
	);
} );

test( 'json_pointer_query reports a missing key as found:false', () => {
	assert.deepEqual(
		jsonPointerQuery.run( { document: { a: 1 }, pointer: '/missing' } ).value,
		{ found: false }
	);
} );

test( 'json_pointer_query reports an out-of-range index as found:false', () => {
	assert.deepEqual(
		jsonPointerQuery.run( { document: [ 1 ], pointer: '/2' } ).value,
		{ found: false }
	);
} );

test( 'json_pointer_query rejects a leading-zero array index', () => {
	// RFC 6901 array indices have no leading zeros; "01" is not index 1.
	assert.deepEqual(
		jsonPointerQuery.run( { document: [ 1, 2 ], pointer: '/01' } ).value,
		{ found: false }
	);
} );

test( 'json_pointer_query descends into null and stops rather than throwing', () => {
	assert.deepEqual(
		jsonPointerQuery.run( { document: { a: null }, pointer: '/a/b' } ).value,
		{ found: false }
	);
} );

test( 'json_pointer_query rejects a pointer without a leading slash', () => {
	const outcome = jsonPointerQuery.run( { document: {}, pointer: 'a/b' } );

	assert.equal( outcome.ok, false );
	assert.match( outcome.message, /must be empty or start with/ );
} );

test( 'json_pointer_query rejects an over-long pointer', () => {
	const outcome = jsonPointerQuery.run( {
		document: {},
		pointer: '/' + 'a'.repeat( 2048 ),
	} );

	assert.equal( outcome.ok, false );
	assert.match( outcome.message, /limit is 2048/ );
} );

test( 'regex_extract returns matches with indices', () => {
	const outcome = regexExtract.run( { text: 'a@b c@d', pattern: '\\w+@\\w+' } );

	assert.equal( outcome.ok, true );
	assert.equal( outcome.value.count, 2 );
	assert.deepEqual(
		outcome.value.matches.map( ( match ) => match.match ),
		[ 'a@b', 'c@d' ]
	);
	assert.equal( outcome.value.matches[ 0 ].index, 0 );
	assert.equal( outcome.value.matches[ 1 ].index, 4 );
	assert.equal( outcome.value.truncated, false );
} );

test( 'regex_extract returns named groups only', () => {
	const outcome = regexExtract.run( {
		text: 'alice@example',
		pattern: '(?<user>\\w+)@(?<host>\\w+)',
	} );

	assert.deepEqual( outcome.value.matches[ 0 ].groups, {
		user: 'alice',
		host: 'example',
	} );
} );

test( 'regex_extract honours the i flag', () => {
	const outcome = regexExtract.run( { text: 'ABC', pattern: 'abc', flags: 'i' } );

	assert.equal( outcome.value.count, 1 );
} );

test( 'regex_extract refuses flags outside the allow-list', () => {
	for ( const flag of [ 'g', 'y', 'd', 'v' ] ) {
		const outcome = regexExtract.run( { text: 'a', pattern: 'a', flags: flag } );
		assert.equal( outcome.ok, false, `flag ${ flag } should be refused` );
	}
} );

test( 'regex_extract caps matches and reports truncation', () => {
	const outcome = regexExtract.run( { text: 'aaaa', pattern: 'a', limit: 2 } );

	assert.equal( outcome.value.count, 2 );
	assert.equal( outcome.value.truncated, true );
} );

test( 'regex_extract refuses a pattern that does not compile', () => {
	const outcome = regexExtract.run( { text: 'a', pattern: '(' } );

	assert.equal( outcome.ok, false );
	assert.match( outcome.message, /did not compile/ );
} );

test( 'regex_extract refuses out-of-range limits', () => {
	assert.equal( regexExtract.run( { text: 'a', pattern: 'a', limit: 0 } ).ok, false );
	assert.equal( regexExtract.run( { text: 'a', pattern: 'a', limit: 1001 } ).ok, false );
	assert.equal( regexExtract.run( { text: 'a', pattern: 'a', limit: 1.5 } ).ok, false );
} );

test( 'regex_extract refuses text over the cap', () => {
	const outcome = regexExtract.run( { text: 'a'.repeat( 200001 ), pattern: 'a' } );

	assert.equal( outcome.ok, false );
	assert.match( outcome.message, /limit is 200000/ );
} );

test( 'regex_extract refuses a pattern over the cap', () => {
	const outcome = regexExtract.run( { text: 'a', pattern: 'a'.repeat( 1001 ) } );

	assert.equal( outcome.ok, false );
	assert.match( outcome.message, /limit is 1000/ );
} );

test( 'no tool throws on any malformed input', () => {
	const tools = listTools().map( ( tool ) => getTool( tool.name ) );
	const inputs = [ {}, { text: null }, { text: {} }, { pattern: null }, { pointer: 5 } ];

	for ( const tool of tools ) {
		for ( const input of inputs ) {
			assert.doesNotThrow( () => tool.run( input ), `${ tool.name } threw on ${ JSON.stringify( input ) }` );
		}
	}
} );
