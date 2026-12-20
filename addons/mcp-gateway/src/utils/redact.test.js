// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Secret redaction tests (Proposal 215).
 */

import { test } from 'node:test';
import assert from 'node:assert';
import { redact, containsSecret } from './redact.js';

test( 'redact replaces credential-shaped keys', () => {
	const out = redact( {
		url: 'https://example.com',
		token: 'op_live.SECRET',
		adminToken: 'op-admin.SECRET',
		auditSinkSecret: 's3cr3t',
		api_key: 'k-123',
	} );
	assert.strictEqual( out.url, 'https://example.com' );
	assert.strictEqual( out.token, '[redacted]' );
	assert.strictEqual( out.adminToken, '[redacted]' );
	assert.strictEqual( out.auditSinkSecret, '[redacted]' );
	assert.strictEqual( out.api_key, '[redacted]' );
	assert.ok( ! JSON.stringify( out ).includes( 'SECRET' ) );
} );

test( 'redact walks nested objects and arrays without mutating input', () => {
	const input = { sites: { 'site-a': { token: 'x' } }, list: [ { secret: 'y' } ] };
	const out = redact( input );
	assert.strictEqual( out.sites[ 'site-a' ].token, '[redacted]' );
	assert.strictEqual( out.list[ 0 ].secret, '[redacted]' );
	assert.strictEqual( input.sites[ 'site-a' ].token, 'x', 'input must not be mutated' );
} );

test( 'containsSecret flags a payload containing any configured secret', () => {
	const secrets = [ 'op_site.SECRETVALUE', 'another-secret-value' ];
	assert.strictEqual( containsSecret( '{"x":"op_site.SECRETVALUE"}', secrets ), true );
	assert.strictEqual( containsSecret( '{"x":"nothing here"}', secrets ), false );
	assert.strictEqual( containsSecret( 'short', [ 'ab' ] ), false, 'short values are not secrets' );
} );
