// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 223 Phase 1: the feed profile contract.
 *
 * A feed is a runtime read path (managed tier only). These tests pin the
 * fail-closed rules — a static profile with `feeds` throws, a bad name/url/ttl
 * throws a NAMED error, and an absent block is a no-op (the compatibility
 * contract every existing profile relies on).
 */

import { describe, expect, it } from 'vitest';
import {
	FEED_DEFAULTS,
	feedRoutePath,
	normalizeForgeFeeds,
	resolveFeed,
} from '../lib/feeds.ts';
import type { SiteProfile } from '../lib/types.ts';

function profile( feeds: SiteProfile['feeds'] ): SiteProfile {
	return {
		name: 'Feed Site',
		url: 'https://cms.example.com',
		collections: [],
		feeds,
	} as unknown as SiteProfile;
}

const validFeed = {
	name: 'wire',
	url: 'https://nugl.ai/api/news',
	ttl: 300,
};

describe( 'feeds — normalizeForgeFeeds (Phase 1)', () => {
	it( 'an absent block resolves to an empty list', () => {
		expect( normalizeForgeFeeds( profile( undefined ), true ) ).toEqual( [] );
		expect( normalizeForgeFeeds( profile( [] ), true ) ).toEqual( [] );
	} );

	it( 'a static profile with feeds fails closed, naming the managed tier', () => {
		expect( () => normalizeForgeFeeds( profile( [ validFeed ] ), false ) ).toThrow(
			/feeds require deploy\.runtime: "managed"/
		);
	} );

	it( 'a managed profile resolves defaults', () => {
		const [ feed ] = normalizeForgeFeeds( profile( [ validFeed ] ), true );
		expect( feed ).toMatchObject( {
			name: 'wire',
			url: 'https://nugl.ai/api/news',
			ttl: 300,
			maxItems: FEED_DEFAULTS.maxItems,
			shape: 'envelope',
		} );
	} );

	it( 'rejects an empty name', () => {
		expect( () => resolveFeed( { ...validFeed, name: '' } ) ).toThrow( /name is required/ );
	} );

	it( 'rejects a non-slug name', () => {
		expect( () => resolveFeed( { ...validFeed, name: 'My Feed' } ) ).toThrow( /lowercase letters/ );
		expect( () => resolveFeed( { ...validFeed, name: 'wire/v2' } ) ).toThrow( /lowercase letters/ );
	} );

	it( 'rejects a duplicate name', () => {
		const seen = new Set< string >();
		resolveFeed( validFeed, 0, seen );
		expect( () => resolveFeed( validFeed, 1, seen ) ).toThrow( /declared twice/ );
	} );

	it( 'rejects a missing url', () => {
		expect( () => resolveFeed( { ...validFeed, url: '' } ) ).toThrow( /url is required/ );
	} );

	it( 'rejects a non-https url', () => {
		expect( () => resolveFeed( { ...validFeed, url: 'http://nugl.ai/api/news' } ) ).toThrow( /must be https/ );
	} );

	it( 'rejects a private / literal-range host', () => {
		expect( () => resolveFeed( { ...validFeed, url: 'https://127.0.0.1/api' } ) ).toThrow( /not a safe feed URL/ );
		expect( () => resolveFeed( { ...validFeed, url: 'https://192.168.1.4/api' } ) ).toThrow( /not a safe feed URL/ );
	} );

	it( 'admits a loopback http URL ONLY with allowLoopback (the fixture/dev opt-in)', () => {
		// Default: refused (a profile must not point at a private range).
		expect( () => resolveFeed( { ...validFeed, url: 'http://127.0.0.1:8473/feed/wire' } ) ).toThrow(
			/not a safe feed URL/
		);
		// With the opt-in: admitted, still loopback-only (a non-loopback http is refused).
		const ok = resolveFeed( { ...validFeed, url: 'http://127.0.0.1:8473/feed/wire' }, 0, new Set(), {
			allowLoopback: true,
		} );
		expect( ok.url ).toBe( 'http://127.0.0.1:8473/feed/wire' );
		expect( () =>
			resolveFeed( { ...validFeed, url: 'http://example.com/feed' }, 0, new Set(), { allowLoopback: true } )
		).toThrow( /must be https/ );
	} );

	it( 'rejects a ttl outside the band', () => {
		expect( () => resolveFeed( { ...validFeed, ttl: 5 } ) ).toThrow( /ttl must be between/ );
		expect( () => resolveFeed( { ...validFeed, ttl: 999999 } ) ).toThrow( /ttl must be between/ );
	} );

	it( 'rejects maxItems outside the band', () => {
		expect( () => resolveFeed( { ...validFeed, maxItems: 0 } ) ).toThrow( /maxItems must be between/ );
		expect( () => resolveFeed( { ...validFeed, maxItems: 9999 } ) ).toThrow( /maxItems must be between/ );
	} );

	it( 'rejects an unknown shape', () => {
		expect( () =>
			resolveFeed( { ...validFeed, shape: 'bogus' as unknown as 'envelope' } )
		).toThrow( /shape must be "envelope" or "opaque"/ );
	} );

	it( 'rejects an imageHosts entry that is a URL or path, not a host', () => {
		expect( () => resolveFeed( { ...validFeed, imageHosts: [ 'https://cdn.example.com' ] } ) ).toThrow(
			/must be a hostname/
		);
		expect( () => resolveFeed( { ...validFeed, imageHosts: [ 'cdn.example.com/path' ] } ) ).toThrow(
			/must be a hostname/
		);
	} );

	it( 'normalizes imageHosts to lowercase and drops blanks', () => {
		const feed = resolveFeed( { ...validFeed, imageHosts: [ 'CDN.Example.com', '' ] } );
		expect( feed.imageHosts ).toEqual( [ 'cdn.example.com' ] );
	} );

	it( 'exposes the route path', () => {
		expect( feedRoutePath( 'wire' ) ).toBe( '/api/feed/wire' );
	} );

	it( 'resolves a meta allowlist (the envelope keys a viewer needs)', () => {
		const feed = resolveFeed( { ...validFeed, meta: [ 'countries', 'rights_url' ] } );
		expect( feed.meta ).toEqual( [ 'countries', 'rights_url' ] );
	} );

	it( 'meta is absent by default', () => {
		expect( resolveFeed( { ...validFeed } ).meta ).toBeUndefined();
	} );

	it( 'rejects a meta key that is not an envelope identifier', () => {
		expect( () => resolveFeed( { ...validFeed, meta: [ 'countries/../x' ] } ) ).toThrow( /meta entry/ );
	} );

	it( 'defaults render to island and accepts ssr', () => {
		expect( resolveFeed( { ...validFeed } ).render ).toBe( 'island' );
		expect( resolveFeed( { ...validFeed, render: 'ssr' } ).render ).toBe( 'ssr' );
		expect( () =>
			resolveFeed( { ...validFeed, render: 'bogus' as unknown as 'island' } )
		).toThrow( /render must be "island" or "ssr"/ );
	} );
} );
