// SPDX-License-Identifier: MIT
/**
 * @fileoverview The owner-account surface generator (proposal 197 Phase 3).
 *
 * The rules under test are the ones that keep a half-forged account surface
 * out of a static build: nothing is emitted unless the profile asks AND the
 * tier can host it, the session cookie is HttpOnly, and the place page grows
 * exactly one claim CTA.
 */

import { describe, expect, it } from 'vitest';

import type { SiteProfile } from '../lib/types.ts';
import { claimsEnabled, claimsErrors, claimsRouteFiles, resolveClaims } from '../lib/places-claims.ts';
import { placesRouteFiles } from '../lib/places-ui.ts';

const base = {
	url: 'https://example.com',
	name: 'Example Directory',
	collections: [
		{ slug: 'places', restBase: '/wp/v2/mcp_ai_place', source: 'wp', basePath: '/places', canonicalPath: 'slug' },
	],
} as unknown as SiteProfile;

const managed = {
	...base,
	deploy: { runtime: 'managed' },
	forms: { endpoint: 'https://cms.example.com/wp-json/nvoos-forge/v1', delivery: 'bridge' },
	claims: { enabled: true },
} as unknown as SiteProfile;

describe( 'claims configuration', () => {
	it( 'is off unless the profile opts in', () => {
		expect( claimsEnabled( base ) ).toBe( false );
		expect( claimsRouteFiles( base ) ).toEqual( [] );
	} );

	it( 'emits safeNext with escape sequences, not raw control characters', () => {
		const files = claimsRouteFiles( managed );
		const bff = files.find( ( file ) => file.path === 'src/lib/claims-bff.ts' )?.content ?? '';
		expect( bff ).toContain( "next.includes( '\\n' )" );
		expect( bff ).not.toMatch( /next\.includes\( '\n' \)/ );
	} );

	it( 'refuses a static profile before any write', () => {
		const staticWithClaims = { ...managed, deploy: { runtime: 'static' } } as unknown as SiteProfile;

		expect( claimsErrors( staticWithClaims ).join( ' ' ) ).toContain( 'managed' );
	} );

	it( 'resolves the portal and the bridge base', () => {
		const config = resolveClaims( managed );

		expect( config.portalBase ).toBe( '/account' );
		expect( config.apiBase ).toBe( 'https://cms.example.com/wp-json/nvoos-forge/v1' );
		expect( config.sessionCookie ).toBe( '__Host-nvoos_session' );
	} );

	it( 'refuses a non-http apiBase and a protocol-relative portal', () => {
		const broken = {
			...managed,
			claims: { enabled: true, apiBase: 'ftp://cms.example.com', portalBase: '//evil.example' },
		} as unknown as SiteProfile;

		const problems = claimsErrors( broken ).join( ' ' );

		expect( problems ).toContain( 'http(s)' );
		expect( problems ).toContain( 'portalBase' );
	} );

	it( 'refuses a __Host- cookie on a non-https profile', () => {
		const local = {
			...managed,
			url: 'http://localhost:4321',
			claims: { enabled: true, sessionCookie: '__Host-nvoos_session' },
		} as unknown as SiteProfile;

		expect( claimsErrors( local ).join( ' ' ) ).toContain( '__Host-' );
	} );
} );

describe( 'claims files', () => {
	it( 'emits the account surface on the managed tier', () => {
		const files = claimsRouteFiles( managed );
		const paths = files.map( ( file ) => file.path );

		expect( paths ).toContain( 'src/lib/claims.generated.ts' );
		expect( paths ).toContain( 'src/lib/claims-bff.ts' );
		expect( paths ).toContain( 'src/pages/api/claims/login.ts' );
		expect( paths ).toContain( 'src/pages/api/claims/logout.ts' );
		expect( paths ).toContain( 'src/pages/api/claims/claim.ts' );
		expect( paths ).toContain( 'src/pages/api/claims/verify.ts' );
		expect( paths ).toContain( 'src/pages/api/claims/save.ts' );
		expect( paths ).toContain( 'src/pages/api/claims/invite.ts' );
		expect( paths ).toContain( 'src/pages/api/claims/accept-invite.ts' );
		expect( paths ).toContain( 'src/pages/api/claims/appeal.ts' );
		expect( paths ).toContain( 'src/pages/account/invite.astro' );
		expect( paths ).toContain( 'src/pages/account/index.astro' );
		expect( paths ).toContain( 'src/pages/account/[key].astro' );
		expect( paths ).toContain( 'src/pages/places-claims.json.ts' );
		expect( paths ).toContain( 'src/components/place/ClaimBand.astro' );
	} );

	it( 'keeps the portal token out of client-readable storage', () => {
		const bff = claimsRouteFiles( managed ).find( ( file ) => file.path === 'src/lib/claims-bff.ts' );

		expect( bff?.content ).toContain( 'httpOnly: true' );
		expect( bff?.content ).toContain( "sameSite: 'lax'" );
	} );

	it( 'never caches a personal page', () => {
		const index = claimsRouteFiles( managed ).find( ( file ) => file.path === 'src/pages/account/index.astro' );

		expect( index?.content ).toContain( 'privateHeaders( Astro.response.headers )' );
		expect( index?.content ).toContain( 'export const prerender = false;' );
	} );

	it( 'accepts a post id as well as a listing key', () => {
		const claim = claimsRouteFiles( managed ).find( ( file ) => file.path === 'src/pages/api/claims/claim.ts' );

		expect( claim?.content ).toContain( 'post_id' );
	} );

	it( 'prerenders the public state endpoint', () => {
		const state = claimsRouteFiles( managed ).find( ( file ) => file.path === 'src/pages/places-claims.json.ts' );

		expect( state?.content ).toContain( 'export const prerender = true;' );
		expect( state?.content ).toContain( '/claims/state' );
	} );
} );

describe( 'the claim band on a place page', () => {
	const detail = ( claims: boolean ): string => {
		const file = placesRouteFiles( managed, { claims } ).find(
			( entry ) => entry.path === 'src/pages/places/[...slug].astro',
		);
		return file?.content ?? '';
	};

	it( 'is absent when claims are off', () => {
		expect( detail( false ) ).not.toContain( 'ClaimBand' );
	} );

	it( 'renders only for a claimable, unclaimed listing', () => {
		const source = detail( true );

		expect( source ).toContain( "import ClaimBand from '../../components/place/ClaimBand.astro';" );
		expect( source ).toContain( 'record.claim.claimable && !record.claim.approved' );
		expect( source ).toContain( '<ClaimBand postId={record.id}' );
	} );
} );

describe( 'team invitations and appeals', () => {
	const file = ( path: string ): string =>
		claimsRouteFiles( managed ).find( ( entry ) => entry.path === path )?.content ?? '';

	it( 'accepts an invitation with a POST, never a GET', () => {
		const accept = file( 'src/pages/api/claims/accept-invite.ts' );

		expect( accept ).toContain( 'export const POST' );
		expect( accept ).not.toContain( 'export const GET' );
		expect( accept ).toContain( "'/claims/accept-invite'" );
	} );

	it( 'renders the invitation page without consuming the token', () => {
		const page = file( 'src/pages/account/invite.astro' );

		expect( page ).toContain( 'export const prerender = false;' );
		expect( page ).toContain( 'privateHeaders( Astro.response.headers )' );
		expect( page ).toContain( 'action="/api/claims/accept-invite"' );
		// The page is a button, not a side effect: no bridge call in frontmatter.
		expect( page ).not.toContain( "bridge( '/claims/accept-invite'" );
	} );

	it( 'carries the invitation through the sign-in round trip', () => {
		const page = file( 'src/pages/account/invite.astro' );
		const index = file( 'src/pages/account/index.astro' );

		expect( page ).toContain( "encodeURIComponent( next )" );
		expect( index ).toContain( 'safeNext( nextParam' );
		expect( index ).toContain( 'value={nextTarget}' );
	} );

	it( 'offers the owner an invite form and a withdraw action', () => {
		const detail = file( 'src/pages/account/[key].astro' );

		expect( detail ).toContain( 'action="/api/claims/invite"' );
		expect( detail ).toContain( 'value="revoke"' );
		expect( detail ).toContain( 'value="read_only"' );
		expect( detail ).toContain( "{can.team &&" );
	} );

	it( 'reopens a rejected claim only through the appeal route', () => {
		const detail = file( 'src/pages/account/[key].astro' );
		const appeal = file( 'src/pages/api/claims/appeal.ts' );

		expect( detail ).toContain( "=== 'rejected'" );
		expect( detail ).toContain( 'action="/api/claims/appeal"' );
		expect( appeal ).toContain( 'export const POST' );
		expect( appeal ).toContain( "'/claims/' + id + '/appeal'" );
	} );
} );
