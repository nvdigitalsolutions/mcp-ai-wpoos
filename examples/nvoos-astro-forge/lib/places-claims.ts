// SPDX-License-Identifier: MIT
/**
 * @fileoverview The owner-account surface (proposal 197 Phase 3).
 *
 * A login form needs a server: somewhere to keep a session and somewhere to
 * call the bridge with a credential the browser never sees. So this module
 * emits nothing on a static build and the scaffold refuses `claims.enabled`
 * without `deploy.runtime: "managed"` — a half-forged account surface whose
 * POST handlers 404 is worse than none.
 *
 * Decisions worth keeping:
 *
 *   NO TOKEN IN THE PAGE   The bridge hands back an opaque portal token; the
 *                          BFF keeps it in a host-only, HttpOnly cookie and
 *                          every bridge call is server-to-server. The frontend
 *                          never verifies a signature and holds no key material.
 *   NO-STORE EVERYWHERE    Account HTML is personal: `cache-control: no-store`
 *                          and `x-robots-tag: noindex` are set on the pages and
 *                          on every API route, not left to the host.
 *   PROPERTY ALLOWLIST     The save route forwards only `f-<field>` inputs and
 *                          the bridge re-checks the allowlist; the page is a
 *                          hint, never the permission.
 *   DEGRADE, NEVER BREAK   The build-time claims JSON falls back to `{}` when
 *                          the bridge is unreachable — a badge is not worth a
 *                          failed build.
 */

import type { SiteProfile } from './types.ts';
import type { ForgeFile } from './places-ui.ts';
import { PLACES_DEFAULTS, normalizeBasePath } from './places.ts';

/** Resolved account-surface configuration. */
export interface ClaimsConfig {
	portalBase: string;
	apiBase: string;
	sessionCookie: string;
	placesBase: string;
}

/** Whether the profile asks for the account surface at all. */
export function claimsEnabled( profile: SiteProfile ): boolean {
	return profile.claims?.enabled === true;
}

/** Whether the profile renders on the managed tier. */
export function managedRuntime( profile: SiteProfile ): boolean {
	return profile.deploy?.runtime === 'managed' || profile.deploy?.manage === true;
}

/** Resolve the account-surface settings. */
export function resolveClaims( profile: SiteProfile ): ClaimsConfig {
	const claims = profile.claims ?? {};
	const formsBase = ( profile.forms?.endpoint ?? '' ).replace( /\/+$/, '' );
	const fallbackBase = profile.url.replace( /\/+$/, '' ) + '/wp-json/nvoos-forge/v1';

	return {
		portalBase: normalizeBasePath( claims.portalBase, '/account' ),
		apiBase: ( claims.apiBase ?? ( formsBase || fallbackBase ) ).replace( /\/+$/, '' ),
		sessionCookie: claims.sessionCookie ?? '__Host-nvoos_session',
		placesBase: normalizeBasePath( profile.places?.basePath, PLACES_DEFAULTS.basePath ),
	};
}

/**
 * Profile problems the scaffold must refuse.
 *
 * Refuse, not warn: a static build with claims enabled produces pages whose
 * POST handlers do not exist, and a non-http apiBase produces a BFF that cannot
 * call anything.
 */
export function claimsErrors( profile: SiteProfile ): string[] {
	if ( ! claimsEnabled( profile ) ) return [];

	const errors: string[] = [];
	const config = resolveClaims( profile );

	if ( ! managedRuntime( profile ) ) {
		errors.push(
			'claims.enabled requires deploy.runtime: "managed" — a static build has no server to hold a session or call the bridge.',
		);
	}

	if ( ! /^https?:\/\/[^\s]+$/i.test( config.apiBase ) ) {
		errors.push( 'claims.apiBase (or forms.endpoint) must be an absolute http(s) URL.' );
	}

	if ( ! config.portalBase.startsWith( '/' ) || config.portalBase.startsWith( '//' ) ) {
		errors.push( 'claims.portalBase must be a site-relative path such as /account.' );
	}

	if ( ! /^[A-Za-z0-9_-]+$/.test( config.sessionCookie ) ) {
		errors.push( 'claims.sessionCookie must be a cookie-safe name.' );
	}

	if ( config.sessionCookie.startsWith( '__Host-' ) && ! profile.url.startsWith( 'https://' ) ) {
		errors.push( 'claims.sessionCookie uses __Host- but the profile URL is not https — use nvoos_session for a local profile.' );
	}

	return errors;
}

/** Render every file the account surface needs. */
export function claimsRouteFiles( profile: SiteProfile ): ForgeFile[] {
	if ( ! claimsEnabled( profile ) ) return [];

	const config = resolveClaims( profile );

	return [
		{ path: 'src/lib/claims.generated.ts', content: generatedConfig( config ) },
		{ path: 'src/lib/claims-bff.ts', content: bffLib() },
		{ path: 'src/pages/api/claims/login.ts', content: loginRoute() },
		{ path: 'src/pages/api/claims/logout.ts', content: logoutRoute() },
		{ path: 'src/pages/api/claims/claim.ts', content: claimRoute() },
		{ path: 'src/pages/api/claims/verify.ts', content: verifyRoute() },
		{ path: 'src/pages/api/claims/save.ts', content: saveRoute() },
		{ path: 'src/pages/api/claims/invite.ts', content: inviteRoute() },
		{ path: 'src/pages/api/claims/accept-invite.ts', content: acceptInviteRoute() },
		{ path: 'src/pages/api/claims/appeal.ts', content: appealRoute() },
		{ path: 'src/pages' + config.portalBase + '/invite.astro', content: invitePage() },
		{ path: 'src/pages' + config.portalBase + '/index.astro', content: accountIndex( config ) },
		{ path: 'src/pages' + config.portalBase + '/[key].astro', content: accountDetail( config ) },
		{ path: 'src/pages/places-claims.json.ts', content: claimsStateEndpoint() },
		{ path: 'src/components/place/ClaimBand.astro', content: claimBand() },
	];
}

function generatedConfig( config: ClaimsConfig ): string {
	return `// claims.generated.ts — generated by nvoos-astro-forge;
// edits here are overwritten on re-scaffold. Configure \`claims:\` on the forge profile.

/** Resolved account-surface settings (proposal 197 Phase 3). */
export const CLAIMS = ${ JSON.stringify( config, null, '\t' ) } as const;
`;
}

function bffLib(): string {
	return `// claims-bff.ts — server-only helpers for the owner-account surface.
//
// Everything here runs on the managed tier. The portal token lives in an
// HttpOnly cookie and is only ever sent to the bridge, server-to-server; no
// page, script or client component can read it.

import type { AstroCookies } from 'astro';
import { CLAIMS } from './claims.generated.ts';

export interface BridgeOk {
	ok: true;
	status: number;
	data: unknown;
}

export interface BridgeFail {
	ok: false;
	status: number;
	code: string;
	message: string;
}

export type BridgeResult = BridgeOk | BridgeFail;

interface BridgeInit extends Omit< RequestInit, 'headers' > {
	headers?: Record< string, string >;
}

/** Call the forge bridge. Never throws: a page renders an error, not a stack. */
export async function bridge( path: string, init: BridgeInit = {}, token = '' ): Promise< BridgeResult > {
	const headers: Record< string, string > = {
		accept: 'application/json',
		...( init.body ? { 'content-type': 'application/json' } : {} ),
		...( token ? { authorization: 'Bearer ' + token } : {} ),
		...( init.headers ?? {} ),
	};

	try {
		const response = await fetch( CLAIMS.apiBase + path, {
			...init,
			headers,
			cache: 'no-store',
			signal: AbortSignal.timeout( 10000 ),
		} );

		const text = await response.text();
		let body: unknown = null;
		try {
			body = text ? JSON.parse( text ) : null;
		} catch {
			body = null;
		}

		if ( ! response.ok ) {
			const record = ( body ?? {} ) as Record< string, unknown >;
			return {
				ok: false,
				status: response.status,
				code: typeof record.code === 'string' ? record.code : 'http_' + response.status,
				message: typeof record.message === 'string' ? record.message : 'The service did not answer.',
			};
		}

		return { ok: true, status: response.status, data: body };
	} catch {
		return { ok: false, status: 0, code: 'unreachable', message: 'The service is unavailable right now.' };
	}
}

/** Whether the request reached us over TLS (directly or behind a proxy). */
export function isHttps( request: Request, url: URL ): boolean {
	return url.protocol === 'https:' || request.headers.get( 'x-forwarded-proto' ) === 'https';
}

/** A safe post-login destination: site-relative, never protocol-relative. */
export function safeNext( value: string, fallback: string ): string {
	const next = value.trim();
	if ( ! next.startsWith( '/' ) || next.startsWith( '//' ) || next.includes( '\\r' ) || next.includes( '\\n' ) ) {
		return fallback;
	}
	return next;
}

/** The portal token, or an empty string. */
export function sessionToken( cookies: AstroCookies ): string {
	return cookies.get( CLAIMS.sessionCookie )?.value ?? '';
}

/** Store the token. A __Host- name is always Secure, by definition. */
export function startSession( cookies: AstroCookies, token: string, secure: boolean ): void {
	cookies.set( CLAIMS.sessionCookie, token, {
		path: '/',
		httpOnly: true,
		sameSite: 'lax',
		secure: CLAIMS.sessionCookie.startsWith( '__Host-' ) ? true : secure,
		maxAge: 7 * 24 * 60 * 60,
	} );
}

/** Forget the token locally. The caller also revokes it at the bridge. */
export function endSession( cookies: AstroCookies ): void {
	cookies.delete( CLAIMS.sessionCookie, { path: '/' } );
}

/** Personal responses are never cached and never indexed. */
export function privateHeaders( headers: Headers ): void {
	headers.set( 'cache-control', 'no-store' );
	headers.set( 'x-robots-tag', 'noindex, nofollow' );
}
`;
}

function loginRoute(): string {
	return `// POST /api/claims/login — request a code, or exchange one for a session.
//
// The bridge answers 202 to every request-code call, so this route cannot be
// used to learn whether an address has an account. The failure copy is
// deliberately identical for "wrong code" and "expired code".
import type { APIRoute } from 'astro';
import { CLAIMS } from '../../../lib/claims.generated.ts';
import { bridge, isHttps, safeNext, startSession } from '../../../lib/claims-bff.ts';

export const prerender = false;

export const POST: APIRoute = async ( { request, cookies, redirect, url } ) => {
	const gone = ( location: string ): Response => {
		const response = redirect( location, 303 );
		response.headers.set( 'cache-control', 'no-store' );
		response.headers.set( 'x-robots-tag', 'noindex, nofollow' );
		return response;
	};

	const form = await request.formData();
	const action = String( form.get( 'action' ) ?? '' );
	const email = String( form.get( 'email' ) ?? '' ).trim();
	const code = String( form.get( 'code' ) ?? '' ).trim();
	const next = safeNext( String( form.get( 'next' ) ?? '' ), CLAIMS.portalBase + '/' );
	const portal = CLAIMS.portalBase;

	if ( action === 'exchange' ) {
		if ( ! email || ! code ) {
			return gone( portal + '/?step=code&error=code' );
		}

		const result = await bridge( '/auth/exchange', {
			method: 'POST',
			body: JSON.stringify( { email, code } ),
		} );

		if ( ! result.ok ) {
			return gone( portal + '/?step=code&email=' + encodeURIComponent( email ) + '&error=code' );
		}

		const data = ( result.data ?? {} ) as { portal?: { token?: string } };
		const token = String( data.portal?.token ?? '' );

		if ( ! token ) {
			return gone( portal + '/?error=code' );
		}

		startSession( cookies, token, isHttps( request, url ) );
		return gone( next );
	}

	if ( ! email ) {
		return gone( portal + '/?error=email' );
	}

	await bridge( '/auth/request-code', {
		method: 'POST',
		body: JSON.stringify( { email } ),
	} );

	return gone( portal + '/?step=code&email=' + encodeURIComponent( email ) );
};
`;
}

function logoutRoute(): string {
	return `// POST /api/claims/logout — revoke this session family, then forget it.
import type { APIRoute } from 'astro';
import { bridge, endSession, sessionToken } from '../../../lib/claims-bff.ts';

export const prerender = false;

export const POST: APIRoute = async ( { cookies, redirect } ) => {
	const token = sessionToken( cookies );

	if ( token ) {
		await bridge( '/auth/logout', { method: 'POST' }, token );
	}

	endSession( cookies );

	const response = redirect( '/', 303 );
	response.headers.set( 'cache-control', 'no-store' );
	response.headers.set( 'x-robots-tag', 'noindex, nofollow' );
	return response;
};
`;
}

function claimRoute(): string {
	return `// POST /api/claims/claim — start a claim, then return to verification.
import type { APIRoute } from 'astro';
import { CLAIMS } from '../../../lib/claims.generated.ts';
import { bridge, sessionToken } from '../../../lib/claims-bff.ts';

export const prerender = false;

const KEY = /^[A-Za-z0-9_-]+$/;

export const POST: APIRoute = async ( { request, cookies, redirect } ) => {
	const back = ( path: string, status = 303 ): Response => {
		const response = redirect( path, status );
		response.headers.set( 'cache-control', 'no-store' );
		response.headers.set( 'x-robots-tag', 'noindex, nofollow' );
		return response;
	};

	const token = sessionToken( cookies );
	if ( ! token ) {
		return back( CLAIMS.portalBase + '/?error=signin' );
	}

	const form = await request.formData();
	const key = String( form.get( 'listing_key' ) ?? '' ).trim();
	const postId = String( form.get( 'post_id' ) ?? '' ).trim();
	const method = String( form.get( 'method' ) ?? 'email' );

	const byId = /^[0-9]+$/.test( postId );
	if ( ! byId && ! KEY.test( key ) ) {
		return back( CLAIMS.portalBase + '/?error=key' );
	}

	const body = byId ? { post_id: Number( postId ), method } : { listing_key: key, method };
	const result = await bridge( '/claims', { method: 'POST', body: JSON.stringify( body ) }, token );

	if ( ! result.ok ) {
		return back( CLAIMS.portalBase + '/?claim=' + encodeURIComponent( byId ? postId : key ) + '&error=' + encodeURIComponent( result.code ) );
	}

	const data = ( result.data ?? {} ) as { listing_key?: string };
	const detail = CLAIMS.portalBase + '/' + encodeURIComponent( String( data.listing_key ?? key ) );

	return back( detail + '?verify=start' );
};
`;
}

function verifyRoute(): string {
	return `// POST /api/claims/verify — request or confirm a verification code.
import type { APIRoute } from 'astro';
import { CLAIMS } from '../../../lib/claims.generated.ts';
import { bridge, sessionToken } from '../../../lib/claims-bff.ts';

export const prerender = false;

const KEY = /^[A-Za-z0-9_-]+$/;

export const POST: APIRoute = async ( { request, cookies, redirect } ) => {
	const back = ( path: string ): Response => {
		const response = redirect( path, 303 );
		response.headers.set( 'cache-control', 'no-store' );
		response.headers.set( 'x-robots-tag', 'noindex, nofollow' );
		return response;
	};

	const token = sessionToken( cookies );
	const form = await request.formData();
	const key = String( form.get( 'key' ) ?? '' ).trim();
	const id = String( form.get( 'id' ) ?? '' ).trim();

	if ( ! token || ! KEY.test( key ) || ! /^[0-9]+$/.test( id ) ) {
		return back( CLAIMS.portalBase + '/?error=signin' );
	}

	const detail = CLAIMS.portalBase + '/' + encodeURIComponent( key );
	const payload = {
		channel: String( form.get( 'channel' ) ?? 'email' ),
		action: String( form.get( 'action' ) ?? 'request' ),
		target: String( form.get( 'target' ) ?? '' ).trim(),
		code: String( form.get( 'code' ) ?? '' ).trim(),
	};

	const result = await bridge(
		'/claims/' + id + '/verify',
		{ method: 'POST', body: JSON.stringify( payload ) },
		token,
	);

	if ( ! result.ok ) {
		return back( detail + '?error=' + encodeURIComponent( result.code ) );
	}

	const data = ( result.data ?? {} ) as { status?: string; record?: { value?: string } };

	if ( data.status === 'verified' ) {
		return back( detail + '?saved=verified' );
	}

	if ( data.status === 'awaiting_dns' ) {
		return back( detail + '?dns=' + encodeURIComponent( String( data.record?.value ?? '' ) ) );
	}

	return back( detail + '?verify=sent' );
};
`;
}

function saveRoute(): string {
	return `// POST /api/claims/save — forward only the f-<field> inputs.
//
// The page decides which inputs to render; the bridge decides which fields may
// be written and whether they need review. This route adds no policy of its
// own, so the two can never disagree about what is editable.
import type { APIRoute } from 'astro';
import { CLAIMS } from '../../../lib/claims.generated.ts';
import { bridge, sessionToken } from '../../../lib/claims-bff.ts';

export const prerender = false;

const KEY = /^[A-Za-z0-9_-]+$/;

export const POST: APIRoute = async ( { request, cookies, redirect } ) => {
	const back = ( path: string ): Response => {
		const response = redirect( path, 303 );
		response.headers.set( 'cache-control', 'no-store' );
		response.headers.set( 'x-robots-tag', 'noindex, nofollow' );
		return response;
	};

	const token = sessionToken( cookies );
	const form = await request.formData();
	const key = String( form.get( 'key' ) ?? '' ).trim();

	if ( ! token || ! KEY.test( key ) ) {
		return back( CLAIMS.portalBase + '/?error=signin' );
	}

	const fields: Record< string, string > = {};
	for ( const [ name, value ] of form.entries() ) {
		if ( name.startsWith( 'f-' ) && typeof value === 'string' ) {
			fields[ name.slice( 2 ) ] = value;
		}
	}

	const detail = CLAIMS.portalBase + '/' + encodeURIComponent( key );

	if ( Object.keys( fields ).length === 0 ) {
		return back( detail + '?error=empty' );
	}

	const result = await bridge(
		'/listings/' + encodeURIComponent( key ),
		{ method: 'PATCH', body: JSON.stringify( { fields } ) },
		token,
	);

	if ( ! result.ok ) {
		return back( detail + '?error=' + encodeURIComponent( result.code ) );
	}

	const data = ( result.data ?? {} ) as { applied?: string[]; pending?: unknown[] };
	const pending = Array.isArray( data.pending ) ? data.pending.length : 0;

	return back( detail + ( pending > 0 ? '?saved=pending' : '?saved=live' ) );
};
`;
}

function accountIndex( config: ClaimsConfig ): string {
	return `---
// The account dashboard. On-demand only: it is personal, so it is never built
// into dist and never cached.
import Base from '../../layouts/Base.astro';
import { CLAIMS } from '../../lib/claims.generated.ts';
import { bridge, privateHeaders, safeNext, sessionToken, startSession } from '../../lib/claims-bff.ts';

export const prerender = false;

privateHeaders( Astro.response.headers );

const token = sessionToken( Astro.cookies );
const step = Astro.url.searchParams.get( 'step' ) ?? '';
const email = Astro.url.searchParams.get( 'email' ) ?? '';
const errorCode = Astro.url.searchParams.get( 'error' ) ?? '';
const claimParam = Astro.url.searchParams.get( 'claim' ) ?? '';
const claimIsId = /^[0-9]+$/.test( claimParam );
// Where to go once signed in. Invitation links carry a token in the query, so
// the round trip has to preserve it; safeNext() keeps it site-relative.
const nextParam = Astro.url.searchParams.get( 'next' ) ?? '';
const nextTarget = safeNext( nextParam, Astro.url.pathname );

const errors: Record< string, string > = {
	email: 'Enter the email address on your account.',
	code: 'That code is not correct, or it has expired. Request a new one.',
	signin: 'Sign in to continue.',
	key: 'That listing reference is not valid.',
	empty: 'Nothing to save.',
};

const error = errorCode ? ( errors[ errorCode ] ?? 'Something went wrong. Please try again.' ) : '';

let session: { user?: { name?: string; email?: string }; claims?: Array< Record< string, any > > } | null = null;
let expired = false;

if ( token ) {
	const me = await bridge( '/auth/me', {}, token );

	if ( me.ok ) {
		session = ( me.data ?? {} ) as typeof session;
	} else if ( me.status === 401 ) {
		expired = true;
		Astro.cookies.delete( CLAIMS.sessionCookie, { path: '/' } );
	}
}

if ( session && nextParam && nextTarget !== Astro.url.pathname ) {
	return Astro.redirect( nextTarget, 303 );
}

const claims = session?.claims ?? [];
const listingOf = ( claim: Record< string, any > ) => ( claim.listing ?? {} ) as Record< string, string | number >;
---

<Base title="Your account" description="Manage your listings." robots="noindex, nofollow">
	<main class="account">
		<header class="account__head">
			<p class="account__eyebrow">NUGL directory</p>
			<h1>Your account</h1>
			<p class="account__lede">Claim a listing, keep its details current and see what is waiting for review.</p>
		</header>

		{error && <p class="account__error" role="alert">{error}</p>}
		{expired && <p class="account__error" role="alert">Your session has ended. Sign in again.</p>}

		{!session && step !== 'code' && (
			<section class="account__card">
				<h2>Sign in</h2>
				<p>We email you a one-time code. No password to remember.</p>
				<form method="post" action="/api/claims/login" class="account__form">
					<input type="hidden" name="action" value="request" />
					<input type="hidden" name="next" value={nextTarget} />
					<label>Email<input type="email" name="email" autocomplete="email" required /></label>
					<button type="submit">Email me a code</button>
				</form>
			</section>
		)}

		{!session && step === 'code' && (
			<section class="account__card">
				<h2>Enter your code</h2>
				<p>We sent a six-digit code to <strong>{email}</strong>. It expires in ten minutes.</p>
				<form method="post" action="/api/claims/login" class="account__form">
					<input type="hidden" name="action" value="exchange" />
					<input type="hidden" name="email" value={email} />
					<input type="hidden" name="next" value={nextTarget} />
					<label>Code<input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required /></label>
					<button type="submit">Sign in</button>
				</form>
				<p class="account__hint"><a href={CLAIMS.portalBase + '/'}>Request a new code</a></p>
			</section>
		)}

		{session && (
			<>
				<section class="account__card account__card--split">
					<div>
						<h2>Signed in</h2>
						<p>{session.user?.name ?? session.user?.email ?? 'Owner'}</p>
					</div>
					<form method="post" action="/api/claims/logout">
						<button type="submit" class="account__quiet">Sign out</button>
					</form>
				</section>

				{claimParam && (
					<section class="account__card">
						<h2>Claim this listing</h2>
						<p>Listing reference: <code>{claimParam}</code></p>
						<p>We will ask you to prove control of the listing's website or phone before it is verified.</p>
						<form method="post" action="/api/claims/claim" class="account__form">
							{claimIsId
								? <input type="hidden" name="post_id" value={claimParam} />
								: <input type="hidden" name="listing_key" value={claimParam} />}
							<label>How should we verify you?
								<select name="method">
									<option value="email">Email on the listing's domain</option>
									<option value="phone">Phone number on the listing</option>
									<option value="dns">DNS record on the listing's domain</option>
								</select>
							</label>
							<button type="submit">Start claim</button>
						</form>
					</section>
				)}

				<section class="account__card">
					<h2>Your listings</h2>
					{claims.length === 0 && (
						<p>No claims yet. Find your listing in the <a href="/places/">directory</a> and use “Claim this listing”.</p>
					)}
					{claims.length > 0 && (
						<ul class="account__list">
							{claims.map( ( claim ) => {
								const listing = listingOf( claim );
								return (
									<li>
										<a href={CLAIMS.portalBase + '/' + String( listing.key ?? claim.listing_key ?? '' ) + '/'}>
											<strong>{String( listing.title ?? 'Listing' )}</strong>
										</a>
										<span class="account__status">{String( claim.status ?? '' )}{claim.role === 'manager' ? ' · manager' : ''}</span>
									</li>
								);
							} )}
						</ul>
					)}
				</section>
			</>
		)}

		<p class="account__hint"><a href="/">Back to the site</a></p>
	</main>
</Base>

<style>
	.account { max-width: 46rem; margin: 0 auto; padding: 3rem 1.25rem 5rem; display: grid; gap: 1.25rem; }
	.account__eyebrow { margin: 0; color: var(--forge-muted, #4b5563); font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.08em; }
	.account h1 { margin: 0.25rem 0 0.5rem; font-size: clamp(1.8rem, 4vw, 2.6rem); }
	.account h2 { margin: 0 0 0.5rem; font-size: 1.15rem; }
	.account__lede { margin: 0; color: var(--forge-muted, #4b5563); }
	.account__card { border: 1px solid var(--forge-border, #e5e7eb); border-radius: 0.9rem; padding: 1.25rem; background: var(--forge-surface, #fff); }
	.account__card--split { display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
	.account__form { display: grid; gap: 0.75rem; margin-top: 0.75rem; }
	.account__form label { display: grid; gap: 0.3rem; font-weight: 600; }
	.account__form input, .account__form select { font: inherit; padding: 0.55rem 0.7rem; border: 1px solid var(--forge-border, #d1d5db); border-radius: 0.5rem; background: #fff; }
	.account__form button, .account__quiet { font: inherit; padding: 0.6rem 1rem; border-radius: 0.5rem; border: 0; background: var(--forge-cta, #0a0a0b); color: #fff; cursor: pointer; }
	.account__quiet { background: transparent; color: inherit; border: 1px solid var(--forge-border, #d1d5db); }
	.account__list { list-style: none; margin: 0.5rem 0 0; padding: 0; display: grid; gap: 0.6rem; }
	.account__list li { display: flex; justify-content: space-between; gap: 1rem; border-bottom: 1px solid var(--forge-border, #f3f4f6); padding-bottom: 0.6rem; }
	.account__status { color: var(--forge-muted, #4b5563); font-size: 0.85rem; text-transform: capitalize; }
	.account__error { margin: 0; padding: 0.75rem 1rem; border-radius: 0.6rem; border: 1px solid #fca5a5; background: #fef2f2; color: #7f1d1d; }
	.account__hint { margin: 0; color: var(--forge-muted, #4b5563); font-size: 0.9rem; }
	.account__subhead { margin: 1.1rem 0 0.35rem; font-size: 0.95rem; }
	.account__inline { margin: 0; }
	.account__linkish { font: inherit; border: 0; background: none; padding: 0; color: #0b5fff; cursor: pointer; text-decoration: underline; }
	.account__invite-actions { display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap; justify-content: flex-end; }
	.account__card--appeal { border-color: #d1d5db; }
</style>
`;
}

function accountDetail( config: ClaimsConfig ): string {
	return `---
// One listing: what is live, what is waiting, who else can edit, what happened.
import Base from '../../layouts/Base.astro';
import { CLAIMS } from '../../lib/claims.generated.ts';
import { bridge, privateHeaders, sessionToken } from '../../lib/claims-bff.ts';

export const prerender = false;

privateHeaders( Astro.response.headers );

const token = sessionToken( Astro.cookies );
const key = String( Astro.params.key ?? '' ).trim();

if ( ! token ) {
	return Astro.redirect( CLAIMS.portalBase + '/?error=signin', 303 );
}

if ( ! /^[A-Za-z0-9_-]+$/.test( key ) ) {
	return new Response( 'Unknown listing.', { status: 404 } );
}

const [ listingResult, editsResult, teamResult, invitesResult, eventsResult, mineResult ] = await Promise.all( [
	bridge( '/listings/' + encodeURIComponent( key ), {}, token ),
	bridge( '/listings/' + encodeURIComponent( key ) + '/edits', {}, token ),
	bridge( '/listings/' + encodeURIComponent( key ) + '/managers', {}, token ),
	bridge( '/listings/' + encodeURIComponent( key ) + '/invites', {}, token ),
	bridge( '/claims/events?listing_key=' + encodeURIComponent( key ), {}, token ),
	bridge( '/claims/mine', {}, token ),
] );

if ( ! listingResult.ok && listingResult.status === 401 ) {
	Astro.cookies.delete( CLAIMS.sessionCookie, { path: '/' } );
	return Astro.redirect( CLAIMS.portalBase + '/?error=signin', 303 );
}

if ( ! listingResult.ok ) {
	return new Response( 'That listing is not available on your account.', { status: 403 } );
}

const listing = ( ( listingResult.data ?? {} ) as Record< string, any > ).listing ?? {};
const values = ( ( listingResult.data ?? {} ) as Record< string, any > ).values ?? {};
const can = ( ( listingResult.data ?? {} ) as Record< string, any > ).can ?? {};
const disputed = ( ( listingResult.data ?? {} ) as Record< string, any > ).disputed === true;

const edits = editsResult.ok ? ( ( ( editsResult.data ?? {} ) as Record< string, any > ).edits ?? [] ) : [];
const team = teamResult.ok ? ( ( ( teamResult.data ?? {} ) as Record< string, any > ).team ?? [] ) : [];
const invites = invitesResult.ok ? ( ( ( invitesResult.data ?? {} ) as Record< string, any > ).invites ?? [] ) : [];
const events = eventsResult.ok ? ( ( ( eventsResult.data ?? {} ) as Record< string, any > ).events ?? [] ) : [];
const mine = mineResult.ok ? ( ( ( mineResult.data ?? {} ) as Record< string, any > ).claims ?? [] ) : [];

const pendingClaim = mine.find(
	( claim: Record< string, any > ) =>
		String( claim.listing_key ?? '' ) === key && String( claim.status ?? '' ) === 'pending',
);

const rejectedClaim = mine.find(
	( claim: Record< string, any > ) =>
		String( claim.listing_key ?? '' ) === key && String( claim.status ?? '' ) === 'rejected',
);

const saved = Astro.url.searchParams.get( 'saved' ) ?? '';
const errorCode = Astro.url.searchParams.get( 'error' ) ?? '';
const dnsValue = Astro.url.searchParams.get( 'dns' ) ?? '';
const verifyState = Astro.url.searchParams.get( 'verify' ) ?? '';

const savedMessage =
	saved === 'live'
		? 'Saved — your changes are live.'
		: saved === 'pending'
			? 'Saved — the sensitive fields are waiting for review. The live page is unchanged.'
			: saved === 'verified'
				? 'Ownership verified. This listing is now on your account.'
				: saved === 'invited'
					? 'Invitation sent. It expires in seven days.'
					: saved === 'invite_revoked'
						? 'Invitation withdrawn.'
						: saved === 'joined'
							? 'You joined this listing. It is now on your account.'
							: saved === 'appeal'
								? 'Appeal sent — the claim is back in review. We will email you with a decision.'
								: '';

const errorCopy: Record< string, string > = {
	nvoos_invite_email: 'Enter a valid email address for the invitation.',
	nvoos_invite_role: 'Choose manager or read-only for the invitation.',
	nvoos_invite_forbidden: 'Only the owner can invite people to this listing.',
	nvoos_invite_on_team: 'That person already has access to this listing.',
	nvoos_invite_missing: 'That invitation no longer exists.',
	nvoos_claim_appeal_reason: 'Tell us why the decision should be reviewed.',
	nvoos_claim_not_rejected: 'That claim is no longer rejected.',
	throttled: 'That was sent recently. Please wait before trying again.',
};

const errorMessage = errorCode
	? ( errorCopy[ errorCode ] ?? 'That did not go through (' + errorCode + '). Please try again.' )
	: '';

const liveFields: Array< [ string, string, string ] > = [
	[ 'listing-announcement', 'Announcement', 'textarea' ],
	[ 'listing-headline', 'Headline', 'text' ],
	[ 'instagram-username', 'Instagram', 'text' ],
	[ 'facebook-username', 'Facebook', 'text' ],
	[ 'linkedin-username', 'LinkedIn', 'text' ],
	[ 'twitter-username', 'X / Twitter', 'text' ],
];

const reviewedFields: Array< [ string, string, string ] > = [
	[ 'post_title', 'Listing name', 'text' ],
	[ 'listing-address', 'Address', 'text' ],
	[ 'listing-gps', 'Coordinates (lat,lng)', 'text' ],
	[ 'listing-phone', 'Phone', 'text' ],
	[ 'listing-email', 'Email', 'email' ],
	[ 'listing-website', 'Website', 'url' ],
];

const label = ( field: string ): string => {
	const found = [ ...liveFields, ...reviewedFields ].find( ( entry ) => entry[ 0 ] === field );
	return found ? found[ 1 ] : field;
};
---

<Base title={'Manage ' + String( listing.title ?? 'your listing' )} description="Manage your listing." robots="noindex, nofollow">
	<main class="account">
		<p class="account__eyebrow"><a href={CLAIMS.portalBase + '/'}>Your account</a></p>
		<header class="account__head">
			<h1>{String( listing.title ?? 'Listing' )}</h1>
			<p class="account__lede">{String( listing.address ?? '' )}</p>
			{disputed && <p class="account__warn" role="status">A dispute is open on this listing. Sensitive edits are paused until staff resolve it.</p>}
			{savedMessage && <p class="account__ok" role="status">{savedMessage}</p>}
			{errorMessage && <p class="account__error" role="alert">{errorMessage}</p>}
		</header>

		{pendingClaim && (
			<section class="account__card">
				<h2>Verify ownership</h2>
				<p>Claim #{String( pendingClaim.id )} is waiting for proof. Control of the listing is verified by email, phone or DNS.</p>
				{verifyState === 'sent' && <p class="account__ok" role="status">Code sent. Enter it below.</p>}
				{dnsValue && (
					<p>Add this TXT record, then confirm: <code>_nvoos-verify → {dnsValue}</code></p>
				)}
				<form method="post" action="/api/claims/verify" class="account__form">
					<input type="hidden" name="key" value={key} />
					<input type="hidden" name="id" value={String( pendingClaim.id )} />
					<div class="account__row">
						<label>Channel
							<select name="channel">
								<option value="email">Email</option>
								<option value="phone">Phone</option>
								<option value="dns">DNS</option>
							</select>
						</label>
						<label>Step
							<select name="action">
								<option value="request">Send code / show record</option>
								<option value="confirm">Confirm</option>
							</select>
						</label>
					</div>
					<label>Email or phone<input type="text" name="target" autocomplete="email" /></label>
					<label>Code (confirm only)<input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" /></label>
					<button type="submit">Continue</button>
				</form>
			</section>
		)}

		{can.live && (
			<section class="account__card">
				<h2>Everyday details</h2>
				<p>These go live immediately.</p>
				<form method="post" action="/api/claims/save" class="account__form">
					<input type="hidden" name="key" value={key} />
					{liveFields.map( ( [ field, title, kind ] ) => (
						<label>{title}
							{kind === 'textarea'
								? <textarea name={'f-' + field} rows="2">{String( values[ field ] ?? '' )}</textarea>
								: <input type="text" name={'f-' + field} value={String( values[ field ] ?? '' )} />}
						</label>
					) )}
					<button type="submit">Save everyday details</button>
				</form>
			</section>
		)}

		{can.review && (
			<section class="account__card">
				<h2>Identity and contact</h2>
				<p>These are reviewed before they appear publicly. The current page stays as it is until then.</p>
				<form method="post" action="/api/claims/save" class="account__form">
					<input type="hidden" name="key" value={key} />
					{reviewedFields.map( ( [ field, title, kind ] ) => (
						<label>{title}
							<input type={kind} name={'f-' + field} value={String( values[ field ] ?? '' )} />
						</label>
					) )}
					<button type="submit">Submit for review</button>
				</form>
			</section>
		)}

		{edits.length > 0 && (
			<section class="account__card">
				<h2>Waiting for review</h2>
				<ul class="account__list">
					{edits.map( ( edit: Record< string, any > ) => (
						<li>
							<span><strong>{label( String( edit.field ) )}</strong> → {String( edit.proposed ?? '' )}</span>
							<span class="account__status">{String( edit.created ?? '' ).slice( 0, 10 )}</span>
						</li>
					) )}
				</ul>
			</section>
		)}

		{( team.length > 0 || can.team ) && (
			<section class="account__card">
				<h2>Who can edit this listing</h2>
				{team.length > 0 ? (
					<ul class="account__list">
						{team.map( ( member: Record< string, any > ) => (
							<li>
								<span><strong>{String( member.name ?? member.email ?? 'Member' )}</strong></span>
								<span class="account__status">{String( member.role ?? '' ) === 'read_only' ? 'read only' : String( member.role ?? '' )}</span>
							</li>
						) )}
					</ul>
				) : (
					<p class="account__hint">No one else can edit this listing yet.</p>
				)}

				{can.team && invites.length > 0 && (
					<>
						<h3 class="account__subhead">Waiting on a reply</h3>
						<ul class="account__list">
							{invites.map( ( invite: Record< string, any > ) => (
								<li>
									<span>
										<strong>{String( invite.email_hint ?? 'Invited' )}</strong>
										{' · '}
										{String( invite.role ?? '' ) === 'read_only' ? 'read only' : String( invite.role ?? '' )}
									</span>
									<span class="account__invite-actions">
										<span class="account__status">expires {String( invite.expires_at ?? '' ).slice( 0, 10 )}</span>
										<form method="post" action="/api/claims/invite" class="account__inline">
											<input type="hidden" name="key" value={key} />
											<input type="hidden" name="action" value="revoke" />
											<input type="hidden" name="invite" value={String( invite.id )} />
											<button type="submit" class="account__linkish">Withdraw</button>
										</form>
									</span>
								</li>
							) )}
						</ul>
					</>
				)}

				{can.team ? (
					<>
						<h3 class="account__subhead">Invite someone</h3>
						<p class="account__hint">They receive an email link that expires in seven days. Invite the address they will sign in with.</p>
						<form method="post" action="/api/claims/invite" class="account__form">
							<input type="hidden" name="key" value={key} />
							<input type="hidden" name="action" value="create" />
							<div class="account__row">
								<label>Email<input type="email" name="email" autocomplete="off" required /></label>
								<label>Role
									<select name="role">
										<option value="manager">Manager — can edit</option>
										<option value="read_only">Read only — can see the account, cannot change it</option>
									</select>
								</label>
							</div>
							<button type="submit">Send invitation</button>
						</form>
					</>
				) : (
					<p class="account__hint">Only the owner can add or remove people.</p>
				)}
			</section>
		)}

		{rejectedClaim && (
			<section class="account__card account__card--appeal">
				<h2>Ask for a review</h2>
				<p>Your claim on this listing was not approved. If something has changed, or you think the decision was wrong, tell us why and a person will look again.</p>
				{rejectedClaim.reason && <p class="account__hint">Recorded reason: {String( rejectedClaim.reason )}</p>}
				<form method="post" action="/api/claims/appeal" class="account__form">
					<input type="hidden" name="key" value={key} />
					<input type="hidden" name="id" value={String( rejectedClaim.id )} />
					<label>Why should this be reviewed?<textarea name="reason" rows="4" required></textarea></label>
					<button type="submit">Send appeal</button>
				</form>
				<p class="account__hint">One appeal every 30 days.</p>
			</section>
		)}

		{events.length > 0 && (
			<section class="account__card">
				<h2>History</h2>
				<ul class="account__list">
					{events.slice( 0, 15 ).map( ( event: Record< string, any > ) => (
						<li>
							<span>{String( event.action ?? '' )}{event.field ? ' · ' + label( String( event.field ) ) : ''}</span>
							<span class="account__status">{String( event.created_at ?? '' ).slice( 0, 10 )}</span>
						</li>
					) )}
				</ul>
			</section>
		)}

		<p class="account__hint"><a href={CLAIMS.portalBase + '/'}>Back to your account</a> · <a href={'/places/' + String( listing.slug ?? '' ) + '/'}>See the public page</a></p>
	</main>
</Base>

<style>
	.account { max-width: 52rem; margin: 0 auto; padding: 3rem 1.25rem 5rem; display: grid; gap: 1.25rem; }
	.account__eyebrow { margin: 0; color: var(--forge-muted, #4b5563); font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.08em; }
	.account__eyebrow a { color: inherit; }
	.account h1 { margin: 0.25rem 0 0.35rem; font-size: clamp(1.6rem, 3.4vw, 2.3rem); }
	.account h2 { margin: 0 0 0.5rem; font-size: 1.1rem; }
	.account__lede { margin: 0 0 0.5rem; color: var(--forge-muted, #4b5563); }
	.account__card { border: 1px solid var(--forge-border, #e5e7eb); border-radius: 0.9rem; padding: 1.25rem; background: var(--forge-surface, #fff); }
	.account__form { display: grid; gap: 0.75rem; margin-top: 0.75rem; }
	.account__form label { display: grid; gap: 0.3rem; font-weight: 600; }
	.account__form input, .account__form select, .account__form textarea { font: inherit; padding: 0.55rem 0.7rem; border: 1px solid var(--forge-border, #d1d5db); border-radius: 0.5rem; background: #fff; }
	.account__form button { font: inherit; padding: 0.6rem 1rem; border-radius: 0.5rem; border: 0; background: var(--forge-cta, #0a0a0b); color: #fff; cursor: pointer; justify-self: start; }
	.account__row { display: grid; gap: 0.75rem; grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr)); }
	.account__list { list-style: none; margin: 0.5rem 0 0; padding: 0; display: grid; gap: 0.6rem; }
	.account__list li { display: flex; justify-content: space-between; gap: 1rem; border-bottom: 1px solid var(--forge-border, #f3f4f6); padding-bottom: 0.6rem; }
	.account__status { color: var(--forge-muted, #4b5563); font-size: 0.85rem; }
	.account__error, .account__warn, .account__ok { margin: 0; padding: 0.75rem 1rem; border-radius: 0.6rem; }
	.account__error { border: 1px solid #fca5a5; background: #fef2f2; color: #7f1d1d; }
	.account__warn { border: 1px solid #fcd34d; background: #fffbeb; color: #78350f; }
	.account__ok { border: 1px solid #86efac; background: #f0fdf4; color: #14532d; }
	.account__hint { margin: 0; color: var(--forge-muted, #4b5563); font-size: 0.9rem; }
</style>
`;
}

function claimsStateEndpoint(): string {
	return `// /places-claims.json — claim state for the badge, refreshed without a rebuild.
//
// Prerendered on purpose: the account pages are on demand, but this is public,
// cacheable data. A build-time fetch keeps it honest; an unreachable bridge
// degrades to an empty map rather than failing the build.
import type { APIRoute } from 'astro';
import { CLAIMS } from '../lib/claims.generated.ts';

export const prerender = true;

const json = ( body: unknown, maxAge: number ): Response =>
	new Response( JSON.stringify( body ), {
		headers: {
			'content-type': 'application/json; charset=utf-8',
			'cache-control': 'public, max-age=' + maxAge + ', stale-while-revalidate=300',
		},
	} );

export const GET: APIRoute = async () => {
	const empty = { generatedAt: new Date().toISOString(), claims: {} };

	try {
		const response = await fetch( CLAIMS.apiBase + '/claims/state', {
			headers: { accept: 'application/json' },
			signal: AbortSignal.timeout( 15000 ),
		} );

		if ( ! response.ok ) {
			console.warn( '[claims] state endpoint answered ' + response.status + ' — the badge keeps its build-time state.' );
			return json( empty, 60 );
		}

		const body = ( await response.json() ) as { claims?: Record< string, string > };
		return json( { generatedAt: new Date().toISOString(), claims: body.claims ?? {} }, 300 );
	} catch ( error ) {
		console.warn( '[claims] state fetch failed — the badge keeps its build-time state: ' + String( error ) );
		return json( empty, 60 );
	}
};
`;
}

function claimBand(): string {
	return `---
// The claim CTA on a place page. Rendered at build time from the CMS's own
// claimable/approved flags; the inline script only refreshes the state from
// /places-claims.json so a newly verified claim shows without a rebuild.
import { CLAIMS } from '../../lib/claims.generated.ts';

interface Props {
	postId: number;
	claimed?: boolean;
	disputed?: boolean;
}

const { postId, claimed = false, disputed = false } = Astro.props;
const portal = CLAIMS.portalBase + '/?claim=' + String( postId );
---

{!claimed && (
	<aside class="place-claim" data-place-claim data-place-claim-key={String( postId )}>
		<div class="place-claim__body">
			<p class="place-claim__kicker">Is this your business?</p>
			<p class="place-claim__copy">
				Claim the listing to keep your hours, contact details and photos current.
				We verify owners by email, phone or a DNS record — never by password.
			</p>
			<p class="place-claim__state" data-place-claim-state hidden></p>
		</div>
		<a class="place-claim__cta" href={portal} data-place-claim-cta>Claim this listing</a>
	</aside>
)}

<script>
	const band = document.querySelector('[data-place-claim]');
	const key = band ? band.getAttribute('data-place-claim-key') : '';
	if (band && key) {
		fetch('/places-claims.json', { credentials: 'omit' })
			.then((response) => (response.ok ? response.json() : null))
			.then((data) => {
				const state = data && data.claims ? data.claims[key] : '';
				const note = band.querySelector('[data-place-claim-state]');
				const cta = band.querySelector('[data-place-claim-cta]');
				if (!note) return;
				if (state === 'disputed') {
					note.textContent = 'A dispute is open on this listing.';
					note.hidden = false;
				} else if (state === 'verified' || state === 'claimed') {
					if (cta) cta.remove();
					note.textContent = 'This listing is claimed and managed by its owner.';
					note.hidden = false;
				}
			})
			.catch(() => {
				/* the build-time state stands */
			});
	}
</script>

<style>
	.place-claim {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: 1rem;
		margin: 1.5rem 0 0;
		padding: 1.1rem 1.25rem;
		border: 1px solid var(--forge-border, #e5e7eb);
		border-radius: 0.9rem;
		background: var(--forge-surface-alt, #f9fafb);
	}
	.place-claim__kicker { margin: 0 0 0.25rem; font-weight: 700; font-size: 0.95rem; }
	.place-claim__copy { margin: 0; color: var(--forge-muted, #4b5563); font-size: 0.9rem; max-width: 42rem; }
	.place-claim__state { margin: 0.4rem 0 0; font-size: 0.85rem; color: var(--forge-muted, #4b5563); }
	.place-claim__cta {
		font-weight: 600;
		padding: 0.6rem 1rem;
		border-radius: 0.5rem;
		background: var(--forge-cta, #0a0a0b);
		color: #fff;
		text-decoration: none;
		white-space: nowrap;
	}
	.place-claim__cta:hover { opacity: 0.9; }
</style>
`;
}

function inviteRoute(): string {
	return `// POST /api/claims/invite — send or withdraw a team invitation.
import type { APIRoute } from 'astro';
import { CLAIMS } from '../../../lib/claims.generated.ts';
import { bridge, sessionToken } from '../../../lib/claims-bff.ts';

export const prerender = false;

const KEY = /^[A-Za-z0-9_-]+$/;

export const POST: APIRoute = async ( { request, cookies, redirect } ) => {
	const back = ( path: string ): Response => {
		const response = redirect( path, 303 );
		response.headers.set( 'cache-control', 'no-store' );
		response.headers.set( 'x-robots-tag', 'noindex, nofollow' );
		return response;
	};

	const token = sessionToken( cookies );
	const form = await request.formData();
	const key = String( form.get( 'key' ) ?? '' ).trim();
	const action = String( form.get( 'action' ) ?? 'create' );

	if ( ! token || ! KEY.test( key ) ) {
		return back( CLAIMS.portalBase + '/?error=signin' );
	}

	const detail = CLAIMS.portalBase + '/' + encodeURIComponent( key );

	if ( action === 'revoke' ) {
		const invite = String( form.get( 'invite' ) ?? '' ).trim();

		if ( ! /^[0-9]+$/.test( invite ) ) {
			return back( detail + '?error=invite' );
		}

		const removed = await bridge(
			'/listings/' + encodeURIComponent( key ) + '/invites/' + invite,
			{ method: 'DELETE' },
			token,
		);

		return back( detail + ( removed.ok ? '?saved=invite_revoked' : '?error=' + encodeURIComponent( removed.code ) ) );
	}

	const result = await bridge(
		'/listings/' + encodeURIComponent( key ) + '/invites',
		{
			method: 'POST',
			body: JSON.stringify( {
				email: String( form.get( 'email' ) ?? '' ).trim(),
				role: String( form.get( 'role' ) ?? 'manager' ),
			} ),
		},
		token,
	);

	return back( detail + ( result.ok ? '?saved=invited' : '?error=' + encodeURIComponent( result.code ) ) );
};
`;
}

function acceptInviteRoute(): string {
	return `// POST /api/claims/accept-invite — consume an invitation as the signed-in user.
//
// The GET link only renders a button; a mail scanner that follows it consumes
// nothing.
import type { APIRoute } from 'astro';
import { CLAIMS } from '../../../lib/claims.generated.ts';
import { bridge, sessionToken } from '../../../lib/claims-bff.ts';

export const prerender = false;

export const POST: APIRoute = async ( { request, cookies, redirect } ) => {
	const back = ( path: string ): Response => {
		const response = redirect( path, 303 );
		response.headers.set( 'cache-control', 'no-store' );
		response.headers.set( 'x-robots-tag', 'noindex, nofollow' );
		return response;
	};

	const token = sessionToken( cookies );
	const form = await request.formData();
	const invite = String( form.get( 'token' ) ?? '' ).trim();

	if ( ! token ) {
		return back( CLAIMS.portalBase + '/?error=signin' );
	}

	const result = await bridge( '/claims/accept-invite', { method: 'POST', body: JSON.stringify( { token: invite } ) }, token );

	if ( ! result.ok ) {
		return back( CLAIMS.portalBase + '/invite/?token=' + encodeURIComponent( invite ) + '&error=' + encodeURIComponent( result.code ) );
	}

	const data = ( result.data ?? {} ) as { listing_key?: string };

	return back( CLAIMS.portalBase + '/' + encodeURIComponent( String( data.listing_key ?? '' ) ) + '/?saved=joined' );
};
`;
}

function appealRoute(): string {
	return `// POST /api/claims/appeal — reopen a rejected claim for review.
import type { APIRoute } from 'astro';
import { CLAIMS } from '../../../lib/claims.generated.ts';
import { bridge, sessionToken } from '../../../lib/claims-bff.ts';

export const prerender = false;

const KEY = /^[A-Za-z0-9_-]+$/;

export const POST: APIRoute = async ( { request, cookies, redirect } ) => {
	const back = ( path: string ): Response => {
		const response = redirect( path, 303 );
		response.headers.set( 'cache-control', 'no-store' );
		response.headers.set( 'x-robots-tag', 'noindex, nofollow' );
		return response;
	};

	const token = sessionToken( cookies );
	const form = await request.formData();
	const key = String( form.get( 'key' ) ?? '' ).trim();
	const id = String( form.get( 'id' ) ?? '' ).trim();
	const reason = String( form.get( 'reason' ) ?? '' ).trim();

	if ( ! token || ! KEY.test( key ) || ! /^[0-9]+$/.test( id ) ) {
		return back( CLAIMS.portalBase + '/?error=signin' );
	}

	const detail = CLAIMS.portalBase + '/' + encodeURIComponent( key );
	const result = await bridge(
		'/claims/' + id + '/appeal',
		{ method: 'POST', body: JSON.stringify( { reason } ) },
		token,
	);

	return back( detail + ( result.ok ? '?saved=appeal' : '?error=' + encodeURIComponent( result.code ) ) );
};
`;
}

function invitePage(): string {
	return `---
// The invitation landing page. A GET only renders a button: mail scanners and
// link previewers follow GETs, so accepting is a POST from a signed-in person.
import Base from '../../layouts/Base.astro';
import { CLAIMS } from '../../lib/claims.generated.ts';
import { privateHeaders, sessionToken } from '../../lib/claims-bff.ts';

export const prerender = false;

privateHeaders( Astro.response.headers );

const invite = Astro.url.searchParams.get( 'token' ) ?? '';
const errorCode = Astro.url.searchParams.get( 'error' ) ?? '';
const token = sessionToken( Astro.cookies );

if ( ! token ) {
	const next = Astro.url.pathname + Astro.url.search;
	return Astro.redirect( CLAIMS.portalBase + '/?next=' + encodeURIComponent( next ), 303 );
}

const errors: Record< string, string > = {
	nvoos_invite_wrong_account: 'This invitation was sent to a different email address. Sign in with that address, or ask the owner to invite this one instead.',
	nvoos_invite_expired: 'That invitation has expired. Ask the owner for a new one.',
	nvoos_invite_revoked: 'That invitation was withdrawn by the owner.',
	nvoos_invite_used: 'That invitation has already been accepted.',
	nvoos_invite_invalid: 'That invitation link is not valid. Check your email, or ask the owner to send a new one.',
	nvoos_invite_no_listing: 'The listing on that invitation no longer exists.',
	nvoos_invite_signin: 'Sign in to accept the invitation.',
	nvoos_invite_failed: 'We could not accept that invitation. Please try again.',
};

const error = errorCode ? ( errors[ errorCode ] ?? 'That invitation could not be accepted (' + errorCode + ').' ) : '';
const known = /^[A-Za-z0-9_-]{16,}$/.test( invite );
---

<Base title="Accept an invitation" description="Join the team for a listing." robots="noindex, nofollow">
	<main class="account">
		<p class="account__eyebrow"><a href={CLAIMS.portalBase + '/'}>Your account</a></p>
		<header class="account__head">
			<h1>{known ? 'Accept your invitation' : 'Invitation not found'}</h1>
		</header>

		{error && <p class="account__error" role="alert">{error}</p>}

		{known ? (
			<section class="account__card">
				<p>Accepting adds this listing to your account with the role the owner chose. The owner can change or remove your access at any time.</p>
				<form method="post" action="/api/claims/accept-invite" class="account__form">
					<input type="hidden" name="token" value={invite} />
					<button type="submit">Accept invitation</button>
				</form>
			</section>
		) : (
			<section class="account__card">
				<p>The link is incomplete. Open the link from your invitation email again, or ask the listing owner to send a new one.</p>
			</section>
		)}

		<p class="account__hint"><a href={CLAIMS.portalBase + '/'}>Back to your account</a></p>
	</main>
</Base>

<style>
	.account { max-width: 40rem; margin: 0 auto; padding: 3rem 1.25rem 5rem; display: grid; gap: 1.25rem; }
	.account__eyebrow { margin: 0; color: var(--forge-muted, #4b5563); font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.08em; }
	.account__eyebrow a { color: inherit; }
	.account h1 { margin: 0.25rem 0 0.35rem; font-size: clamp(1.6rem, 3.4vw, 2.3rem); }
	.account__card { border: 1px solid var(--forge-border, #e5e7eb); border-radius: 0.9rem; padding: 1.25rem; background: var(--forge-surface, #fff); }
	.account__card p { margin: 0 0 0.5rem; line-height: 1.6; }
	.account__form { display: grid; gap: 0.75rem; margin-top: 0.75rem; }
	.account__form button { font: inherit; padding: 0.6rem 1rem; border-radius: 0.5rem; border: 0; background: var(--forge-cta, #0a0a0b); color: #fff; cursor: pointer; justify-self: start; }
	.account__error { margin: 0; padding: 0.75rem 1rem; border-radius: 0.6rem; border: 1px solid #fca5a5; background: #fef2f2; color: #7f1d1d; }
	.account__hint { margin: 0; color: var(--forge-muted, #4b5563); font-size: 0.9rem; }
</style>
`;
}
