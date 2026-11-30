// SPDX-License-Identifier: MIT
/**
 * @fileoverview Pins the two doors into /manage: an Application Password (REST
 * Basic) and the WordPress ACCOUNT password (wp-login.php).
 *
 * Invariant: WordPress core accepts Basic auth only for Application Passwords,
 * so a normal account password must be tried against wp-login.php before the
 * handler refuses — and only an account that may edit posts gets a session.
 * Never contacts a real WordPress: fetch is stubbed per request.
 */

import { mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

import { afterEach, describe, expect, it } from 'vitest';

import { renderManageLoginTs, renderManageSessionTs } from '../lib/manage-runtime.ts';

const TARGET = 'https://cms.example.com';
const OPTIONS = { cookieName: 'nvoos_forge_session', ttlSeconds: 3600, targetSite: TARGET };

const dirs: string[] = [];
const realFetch = globalThis.fetch;

afterEach( async () => {
	delete process.env.NVOOS_MANAGE_SECRET;
	delete process.env.NVOOS_FORGE_GATE_SECRET;
	delete process.env.NVOOS_TARGET_SITE;
	globalThis.fetch = realFetch;
	await Promise.all( dirs.splice( 0 ).map( ( dir ) => rm( dir, { recursive: true, force: true } ) ) );
} );

async function loadLogin( options: { publicOrigin?: string } = {} ) {
	const dir = await mkdtemp( path.join( tmpdir(), 'forge-manage-login-' ) );
	dirs.push( dir );

	const sessionFile = path.join( dir, 'src', 'lib', 'manage-session.ts' );
	const loginFile = path.join( dir, 'src', 'pages', 'api', 'manage', 'login.ts' );
	await mkdir( path.dirname( sessionFile ), { recursive: true } );
	await mkdir( path.dirname( loginFile ), { recursive: true } );
	await writeFile( sessionFile, renderManageSessionTs( OPTIONS ), 'utf8' );
	await writeFile( loginFile, renderManageLoginTs( { publicOrigin: options.publicOrigin } ), 'utf8' );

	process.env.NVOOS_TARGET_SITE = TARGET;
	process.env.NVOOS_MANAGE_SECRET = 'login-test-secret';
	process.env.ASTRO_SITE = 'https://app.example';

	const login = ( await import( pathToFileURL( loginFile ).href ) ) as {
		POST( context: Record< string, unknown > ): Promise< Response >;
	};
	const session = ( await import( pathToFileURL( sessionFile ).href ) ) as {
		verifyManageSession( value: string ): { uid: string; name: string } | null;
	};
	return { login, session };
}

/** A fetch stand-in: Basic is always refused, wp-login admits `good`. */
function stubWp( options: { password: boolean; mayEdit: boolean } ) {
	const calls: string[] = [];
	globalThis.fetch = ( async ( input: string | URL | Request, init: RequestInit = {} ) => {
		const url = String( typeof input === 'string' ? input : input instanceof URL ? input : input.url );
		calls.push( url );

		if ( url.includes( '/wp-json/wp/v2/users/me' ) ) {
			// An ACCOUNT password is not an Application Password.
			return new Response( JSON.stringify( { code: 'invalid_username' } ), {
				status: 401,
				headers: { 'content-type': 'application/json' },
			} );
		}
		if ( url.includes( '/wp-login.php' ) ) {
			const method = String( init.method ?? 'GET' ).toUpperCase();
			const cookie = String( ( init.headers as Record< string, string > | undefined )?.cookie ?? '' );

			// A GET hands out the test cookie, exactly like wp-login.php does.
			if ( method === 'GET' ) {
				return new Response( 'login form', {
					status: 200,
					headers: { 'set-cookie': 'wordpress_test_cookie=WP%20Cookie%20check; path=/' },
				} );
			}

			// WordPress refuses a POST that arrives without that cookie, and it
			// still emits the logged_in cookie — as a CLEARING one. A route that
			// reads the cookie without checking the response mistakes the refused
			// attempt for a session (the 2026-11-30 "permission" bug).
			//
			// Two set-cookie headers must be APPENDED, not passed as an array to
			// the Headers init: an object value joins them into one comma-joined
			// line, which is not what WordPress (or undici) sends.
			const clearing = new Headers();
			clearing.append( 'set-cookie', 'wordpress_logged_in_abc=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' );
			clearing.append( 'set-cookie', 'wordpress_sec_abc=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' );
			if ( ! cookie.includes( 'wordpress_test_cookie' ) || ! options.password ) {
				return new Response( 'login failed', { status: 200, headers: clearing } );
			}
			const admitted = new Headers( { location: TARGET + '/wp-admin/' } );
			admitted.append(
				'set-cookie',
				'wordpress_logged_in_abc=editor%7C4102444800%7Ctok%7Chmac; path=/'
			);
			admitted.append( 'set-cookie', 'wordpress_sec_abc=editor%7C4102444800%7Ctok%7Chmac; path=/wp-admin' );
			return new Response( null, { status: 302, headers: admitted } );
		}
		if ( url.includes( '/wp-admin/profile.php' ) ) {
			const cookie = String( ( init.headers as Record< string, string > | undefined )?.cookie ?? '' );
			if ( ! cookie.includes( 'wordpress_sec_' ) ) {
				return new Response( 'redirect', { status: 302, headers: { location: TARGET + '/wp-login.php' } } );
			}
			return new Response( '<input type="hidden" name="checkuser_id" value="7" />', { status: 200 } );
		}
		if ( url.includes( '/wp-admin/edit.php' ) ) {
			// /wp-admin/ validates the secure-scheme cookie too: a probe carrying
			// only wordpress_logged_in_* is bounced to the login form.
			const cookie = String( ( init.headers as Record< string, string > | undefined )?.cookie ?? '' );
			if ( ! cookie.includes( 'wordpress_sec_' ) ) {
				return new Response( 'redirect', { status: 302, headers: { location: TARGET + '/wp-login.php' } } );
			}
			return new Response( options.mayEdit ? '<html>posts</html>' : '<html>denied</html>', {
				status: options.mayEdit ? 200 : 403,
			} );
		}
		return new Response( 'unexpected', { status: 500 } );
	} ) as typeof fetch;
	return calls;
}

async function post(
	login: { POST( c: Record< string, unknown > ): Promise< Response > },
	body: string,
	origin?: string,
	/** The host the request ARRIVES on — a proxy that rewrites Host changes it. */
	host = 'eca.directory',
	/** Extra request headers (the opaque-origin cases need Sec-Fetch-Site). */
	extra: Record< string, string > = {}
) {
	const form = new URLSearchParams( body );
	const cookies: Array< { name: string; value: string } > = [];
	const response = await login.POST( {
		request: new Request( 'https://' + host + '/api/manage/login', {
			method: 'POST',
			headers: {
				'content-type': 'application/x-www-form-urlencoded',
				...( origin ? { origin } : {} ),
				...extra,
			},
			body: form.toString(),
		} ),
		cookies: {
			set: ( name: string, value: string ) => {
				cookies.push( { name, value } );
			},
		},
		url: new URL( 'https://' + host + '/api/manage/login' ),
		clientAddress: '127.0.0.1',
	} );
	return { response, cookies };
}

describe( 'manage sign-in — the WordPress password path', () => {
	it( 'accepts the ACCOUNT password via wp-login.php and mints a verifiable session', async () => {
		const calls = stubWp( { password: true, mayEdit: true } );
		const { login, session } = await loadLogin();

		const { response, cookies } = await post( login, 'username=editor&password=correct-horse' );

		expect( calls.some( ( url ) => url.includes( '/wp-login.php' ) ) ).toBe( true );
		expect( response.status ).toBe( 303 );
		expect( response.headers.get( 'location' ) ?? '' ).not.toContain( 'error=' );

		const managed = cookies.find( ( cookie ) => cookie.name === 'nvoos_forge_session' );
		expect( managed ).toBeTruthy();
		const verified = session.verifyManageSession( managed?.value ?? '' );
		expect( verified?.uid ).toBe( '7' );
		expect( verified?.name ).toBe( 'editor' );
	} );

	it( 'accepts the configured public origin and refuses a foreign one', async () => {
		stubWp( { password: false, mayEdit: true } );
		const { login } = await loadLogin();

		const same = await post( login, 'username=editor&password=wrong', 'https://app.example' );
		expect( same.response.headers.get( 'location' ) ?? '' ).toContain( 'error=credentials' );

		const foreign = await post( login, 'username=editor&password=wrong', 'https://evil.example' );
		expect( foreign.response.headers.get( 'location' ) ?? '' ).toContain( 'error=origin' );
	} );

	it( 'trusts the baked public origin when a proxy rewrites Host', async () => {
		// The refusal the manager actually met: the request arrived on the app's
		// internal host and ASTRO_SITE was not set at runtime, so the browser's
		// public Origin matched nothing. The build knows the public origin, so it
		// now ships with the route (2026-11-30).
		stubWp( { password: false, mayEdit: true } );
		const { login } = await loadLogin( { publicOrigin: 'https://eca.directory' } );
		delete process.env.ASTRO_SITE;

		const proxied = await post(
			login,
			'username=editor&password=wrong',
			'https://eca.directory',
			'nodejs-1659781-6801643.cloudwaysnodeapps.com'
		);
		expect( proxied.response.headers.get( 'location' ) ?? '' ).toContain( 'error=credentials' );

		// The baked origin widens nothing else: a foreign Origin is still refused.
		const foreign = await post(
			login,
			'username=editor&password=wrong',
			'https://evil.example',
			'nodejs-1659781-6801643.cloudwaysnodeapps.com'
		);
		expect( foreign.response.headers.get( 'location' ) ?? '' ).toContain( 'error=origin' );
	} );

	it( 'accepts an opaque Origin when the browser says the post is same-origin', async () => {
		// Referrer-Policy: no-referrer on /manage/ makes Chromium send the literal
		// "null" as Origin on the sign-in form post. new URL('null') threw, so the
		// manager's own sign-in was refused as cross-origin (2026-11-30).
		// Sec-Fetch-Site is browser-set and page script cannot forge it, so it is
		// the authority when the origin is opaque.
		stubWp( { password: false, mayEdit: true } );
		const { login } = await loadLogin();

		const opaque = await post( login, 'username=editor&password=wrong', 'null', 'eca.directory', {
			'sec-fetch-site': 'same-origin',
		} );
		expect( opaque.response.headers.get( 'location' ) ?? '' ).toContain( 'error=credentials' );

		// A cross-site post says so, and is still refused.
		const crossSite = await post( login, 'username=editor&password=wrong', 'null', 'eca.directory', {
			'sec-fetch-site': 'cross-site',
		} );
		expect( crossSite.response.headers.get( 'location' ) ?? '' ).toContain( 'error=origin' );

		// No fetch metadata means no pass: an opaque origin alone proves nothing.
		const bare = await post( login, 'username=editor&password=wrong', 'null' );
		expect( bare.response.headers.get( 'location' ) ?? '' ).toContain( 'error=origin' );
	} );

	it( 'refuses a wrong password with error=credentials', async () => {
		stubWp( { password: false, mayEdit: true } );
		const { login } = await loadLogin();

		const { response, cookies } = await post( login, 'username=editor&password=wrong' );

		expect( response.status ).toBe( 303 );
		expect( response.headers.get( 'location' ) ?? '' ).toContain( 'error=credentials' );
		expect( cookies ).toHaveLength( 0 );
	} );

	it( 'refuses an account that may sign in but not edit posts', async () => {
		stubWp( { password: true, mayEdit: false } );
		const { login } = await loadLogin();

		const { response, cookies } = await post( login, 'username=subscriber&password=correct-horse' );

		expect( response.status ).toBe( 303 );
		expect( response.headers.get( 'location' ) ?? '' ).toContain( 'error=permission' );
		expect( cookies ).toHaveLength( 0 );
	} );
} );
