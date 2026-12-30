// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 229 §8.45 — same-origin media endpoints.
 *
 * The design's image-transform BFF path (`/api/v1/shop/cutout?src=…` on
 * nugl.com) has no route on a forged site: the request falls through the
 * `/api/*` proxy to the CMS and answers `rest_no_route` 404. These tests pin
 * the fail-closed profile rules and the generated route's contract.
 */

import { describe, expect, it } from 'vitest';
import {
	MEDIA_ENDPOINT_DEFAULTS,
	mediaEndpointRouteFile,
	normalizeForgeMediaEndpoints,
	renderMediaEndpointTs,
	resolveMediaEndpoint,
} from '../lib/media-endpoints.ts';
import type { ResolvedMediaEndpoint } from '../lib/media-endpoints.ts';
import type { SiteProfile } from '../lib/types.ts';

function profile( media: SiteProfile['media'], extra: Partial< SiteProfile > = {} ): SiteProfile {
	return {
		name: 'Media Site',
		url: 'https://cms.example.com',
		collections: [],
		media,
		...extra,
	} as unknown as SiteProfile;
}

const endpoint = { path: '/api/v1/shop/cutout', upstream: 'https://nugl.com/api/v1/shop/cutout' };

function resolveOne(): ResolvedMediaEndpoint {
	const [ resolved ] = normalizeForgeMediaEndpoints(
		profile( { hosts: [ 'cdn.shopify.com' ], endpoints: [ endpoint ] } ),
		true
	);
	return resolved;
}

describe( 'media endpoints — profile contract (Proposal 229 §8.45)', () => {
	it( 'an absent block resolves to an empty list (byte-identical for every profile)', () => {
		expect( normalizeForgeMediaEndpoints( profile( undefined ), true ) ).toEqual( [] );
		expect( normalizeForgeMediaEndpoints( profile( { hosts: [ 'cdn.shopify.com' ] } ), true ) ).toEqual( [] );
	} );

	it( 'requires the managed tier — a static build has no process to answer it', () => {
		const staticProfile = profile( { hosts: [ 'cdn.shopify.com' ], endpoints: [ endpoint ] } );
		expect( () => normalizeForgeMediaEndpoints( staticProfile, false ) ).toThrow( /managed/ );
	} );

	it( 'resolves the defaults: src param, 7-day ttl, fallback on, hosts from media.hosts', () => {
		expect( resolveOne() ).toEqual( {
			path: '/api/v1/shop/cutout',
			upstream: 'https://nugl.com/api/v1/shop/cutout',
			param: 'src',
			hosts: [ 'cdn.shopify.com' ],
			ttl: MEDIA_ENDPOINT_DEFAULTS.ttl,
			fallback: true,
		} );
	} );

	it( 'rejects a path that is not /api/<segments>', () => {
		expect( () => resolveMediaEndpoint( { ...endpoint, path: '/shop/cutout' }, 0, new Set(), [ 'cdn.shopify.com' ] ) ).toThrow( /\/api\// );
		expect( () => resolveMediaEndpoint( { ...endpoint, path: '/api/v1/shop/..' }, 0, new Set(), [ 'cdn.shopify.com' ] ) ).toThrow( /\/api\// );
		expect( () => resolveMediaEndpoint( { ...endpoint, path: '/api/v1/shop/cutout?x=1' }, 0, new Set(), [ 'cdn.shopify.com' ] ) ).toThrow( /\/api\// );
	} );

	it( 'rejects a forge-owned API route and a declared feed route', () => {
		expect( () => resolveMediaEndpoint( { ...endpoint, path: '/api/health' }, 0, new Set(), [ 'cdn.shopify.com' ] ) ).toThrow( /forge-owned/ );
		expect( () => resolveMediaEndpoint( { ...endpoint, path: '/api/manage/login' }, 0, new Set(), [ 'cdn.shopify.com' ] ) ).toThrow( /forge-owned/ );
		expect( () => resolveMediaEndpoint( { ...endpoint, path: '/api/feed/wire' }, 0, new Set(), [ 'cdn.shopify.com' ], new Set( [ '/api/feed/wire' ] ) ) ).toThrow( /feed route/ );
	} );

	it( 'rejects a duplicate path', () => {
		const seen = new Set< string >();
		resolveMediaEndpoint( endpoint, 0, seen, [ 'cdn.shopify.com' ] );
		expect( () => resolveMediaEndpoint( endpoint, 1, seen, [ 'cdn.shopify.com' ] ) ).toThrow( /declared twice/ );
	} );

	it( 'rejects a non-https upstream', () => {
		expect( () => resolveMediaEndpoint( { ...endpoint, upstream: 'http://nugl.com/api/v1/shop/cutout' }, 0, new Set(), [ 'cdn.shopify.com' ] ) ).toThrow( /https/ );
		expect( () => resolveMediaEndpoint( { ...endpoint, upstream: 'not a url' }, 0, new Set(), [ 'cdn.shopify.com' ] ) ).toThrow( /safe URL/ );
	} );

	it( 'rejects a host that is not a bare hostname', () => {
		expect( () => resolveMediaEndpoint( { ...endpoint, hosts: [ 'https://cdn.shopify.com' ] }, 0, new Set() ) ).toThrow( /hostname/ );
		expect( () => resolveMediaEndpoint( { ...endpoint, hosts: [ 'cdn.shopify.com/x' ] }, 0, new Set() ) ).toThrow( /hostname/ );
	} );

	it( 'rejects an empty host list (no allowlist would 400 every image)', () => {
		expect( () => resolveMediaEndpoint( { ...endpoint, hosts: [] }, 0, new Set() ) ).toThrow( /hosts is empty/ );
	} );

	it( 'rejects a ttl outside the band and a malformed param', () => {
		expect( () => resolveMediaEndpoint( { ...endpoint, ttl: 1 }, 0, new Set(), [ 'cdn.shopify.com' ] ) ).toThrow( /ttl/ );
		expect( () => resolveMediaEndpoint( { ...endpoint, param: 'SRC!' }, 0, new Set(), [ 'cdn.shopify.com' ] ) ).toThrow( /param/ );
	} );

	it( 'emits the route at the declared path', () => {
		expect( mediaEndpointRouteFile( resolveOne() ) ).toBe( 'src/pages/api/v1/shop/cutout.ts' );
	} );
} );

describe( 'media endpoints — the emitted route (Proposal 229 §8.45)', () => {
	const src = renderMediaEndpointTs( resolveOne() );

	it( 'pins the upstream, the param, the host allowlist and the ttl as constants', () => {
		expect( src ).toContain( 'const UPSTREAM = "https://nugl.com/api/v1/shop/cutout";' );
		expect( src ).toContain( 'const PARAM = "src";' );
		expect( src ).toContain( 'const ALLOWED_HOSTS = ["cdn.shopify.com"];' );
		expect( src ).toContain( `const TTL_SECONDS = ${ MEDIA_ENDPOINT_DEFAULTS.ttl };` );
		expect( src ).toContain( 'const FALLBACK = true;' );
	} );

	it( 'is a server route that answers GET', () => {
		expect( src ).toContain( 'export const prerender = false;' );
		expect( src ).toContain( 'export const GET: APIRoute = async' );
		expect( src ).not.toContain( 'https://nugl.com/api/v1/shop/rail' );
	} );

	it( 'accepts only an https source on an allowlisted host (loopback http for fixtures)', () => {
		expect( src ).toContain( 'parsed.protocol !== "https:"' );
		expect( src ).toContain( 'isLoopback( parsed.hostname )' );
		expect( src ).toContain( 'ALLOWED_HOSTS.includes( parsed.hostname.toLowerCase() )' );
	} );

	it( 'forwards src to the transform and falls back to the source image', () => {
		expect( src ).toContain( 'transform.searchParams.set( PARAM, src );' );
		expect( src ).toContain( 'fetchImage( transform.href, true )' );
		expect( src ).toContain( 'fetchImage( src, false )' );
		expect( src ).toContain( 'type.startsWith( "image/" )' );
	} );

	it( 'caches the transformed bytes and sets a long cache on the response', () => {
		expect( src ).toContain( 'const cache = new Map< string, CachedImage >();' );
		expect( src ).toContain( 'stale-while-revalidate=86400' );
		expect( src ).toContain( '"x-media-endpoint": image.transformed ? "transform" : "fallback"' );
	} );

	it( 'turns the fallback off when the profile asks', () => {
		const off = renderMediaEndpointTs( { ...resolveOne(), fallback: false } );
		expect( off ).toContain( 'const FALLBACK = false;' );
	} );
} );
