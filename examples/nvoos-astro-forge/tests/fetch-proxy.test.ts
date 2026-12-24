// SPDX-License-Identifier: MIT
/**
 * @fileoverview The build-time proxy seam: no-op when unset, ProxyAgent when set, fail-closed on misconfiguration.
 */

import { afterEach, describe, expect, it } from 'vitest';
import { getGlobalDispatcher, ProxyAgent, setGlobalDispatcher } from 'undici';

import { configureFetchProxy, configureFetchRetry, PROXY_ENV } from '../lib/fetch-proxy.ts';

const original = getGlobalDispatcher();
const originalFetch = globalThis.fetch;

afterEach( () => {
	setGlobalDispatcher( original );
	globalThis.fetch = originalFetch;
} );

describe( 'configureFetchProxy', () => {
	it( 'is a no-op without the env', () => {
		configureFetchProxy( {} );
		expect( getGlobalDispatcher() ).toBe( original );
	} );

	it( 'installs a ProxyAgent for an http URI', () => {
		configureFetchProxy( { [ PROXY_ENV ]: 'http://proxy.example:8080' } );
		expect( getGlobalDispatcher() ).toBeInstanceOf( ProxyAgent );
	} );

	it( 'accepts an https proxy with userinfo credentials', () => {
		configureFetchProxy( { [ PROXY_ENV ]: 'https://user:pass@proxy.example:8443' } );
		expect( getGlobalDispatcher() ).toBeInstanceOf( ProxyAgent );
	} );

	it( 'fails closed on an invalid URI', () => {
		expect( () => configureFetchProxy( { [ PROXY_ENV ]: 'not a url' } ) ).toThrow( /refusing to build/ );
	} );

	it( 'fails closed on a non-http scheme', () => {
		expect( () => configureFetchProxy( { [ PROXY_ENV ]: 'ftp://proxy.example' } ) ).toThrow( /must be http/ );
	} );

	it( 'treats a whitespace-only value as unset', () => {
		configureFetchProxy( { [ PROXY_ENV ]: '   ' } );
		expect( getGlobalDispatcher() ).toBe( original );
	} );
} );

describe( 'configureFetchRetry', () => {
	it( 'is a no-op when disabled', () => {
		const before = globalThis.fetch;
		configureFetchRetry( { NVOOS_FORGE_FETCH_RETRY: 'off' } );
		expect( globalThis.fetch ).toBe( before );
	} );

	it( 'retries a transient fetch failure and resolves once the fetch succeeds', async () => {
		let calls = 0;
		globalThis.fetch = ( async () => {
			calls++;
			if ( calls < 2 ) {
				const error = new TypeError( 'fetch failed' ) as TypeError & { cause?: { code?: string } };
				error.cause = { code: 'ECONNRESET' };
				throw error;
			}
			return new Response( 'ok', { status: 200 } );
		} ) as unknown as typeof fetch;
		// Wrap the stub: the wrapper closes over the current globalThis.fetch.
		configureFetchRetry( {} );
		const res = await fetch( 'https://example.test/image.jpg' );
		expect( res.status ).toBe( 200 );
		expect( calls ).toBe( 2 );
	} );

	it( 'does not retry a non-GET/HEAD request', async () => {
		let calls = 0;
		globalThis.fetch = ( async () => {
			calls++;
			throw new TypeError( 'fetch failed' );
		} ) as unknown as typeof fetch;
		configureFetchRetry( {} );
		// A POST passes straight through (no retry): it rejects on the first call.
		await expect( fetch( 'https://example.test/wp-json', { method: 'POST' } ) ).rejects.toThrow( /fetch failed/ );
		expect( calls ).toBe( 1 );
	} );

	it( 'is idempotent (wraps once)', () => {
		configureFetchRetry( {} );
		const wrapped = globalThis.fetch;
		configureFetchRetry( {} );
		expect( globalThis.fetch ).toBe( wrapped );
	} );
} );
