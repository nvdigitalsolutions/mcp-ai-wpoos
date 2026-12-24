// SPDX-License-Identifier: MIT
/**
 * @fileoverview Static audit for the ShedCloud pilot app (Proposal 200, Phase 2).
 *
 * No network, no Shed sign-in. Asserts the data-boundary properties the pilot
 * must hold:
 *   1. The Shed SDK is loaded (the page can talk to Shed).
 *   2. No secret / API key / bearer token is baked into the page.
 *   3. shed.json sets the `author` rule on the `requests` collection.
 *   4. The guest token (if any) is read from the settings collection, never
 *      hard-coded.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const ROOT = join( dirname( fileURLToPath( import.meta.url ) ), '..' );
const html = readFileSync( join( ROOT, 'index.html' ), 'utf8' );
const manifest = JSON.parse( readFileSync( join( ROOT, 'shed.json' ), 'utf8' ) );

test( 'index.html loads the Shed SDK', () => {
	assert.match( html, /<script\s+src="\/_shed\/sdk\.js"/ );
} );

test( 'no secrets / API keys are baked into the page', () => {
	const forbidden = [
		/\bsk-[A-Za-z0-9]{16,}/,        // OpenAI-style key
		/\bAIza[0-9A-Za-z_-]{30,}/,      // Google API key
		/\bBearer\s+[A-Za-z0-9._-]{20,}/, // literal bearer token
		/\bop_[a-z0-9_]+\.[A-Za-z0-9]{10,}/, // NV oOS operator token
		/guest_token\s*[:=]\s*['"][A-Za-z0-9._-]{20,}/, // hard-coded guest token
		/\.env\b/,
	];
	for ( const re of forbidden ) {
		assert.ok( ! re.test( html ), `page must not contain a secret-like value: ${ re }` );
	}
} );

test( 'shed.json sets the author rule on the requests collection', () => {
	assert.equal( manifest.rules?.requests, 'author' );
} );

test( 'guest token is read from the settings collection, not hard-coded', () => {
	assert.match( html, /shed\.db\(\s*'settings'\s*\)/ );
	assert.match( html, /X-WP-MCP-AI-Guest/ );
} );
