// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 223 Phase 4: the `verify --feeds` gate.
 *
 * Pure over the built HTML + the profile, so it unit-tests without a build.
 * Each check has a positive and a negative fixture — the forge's gate rule: a
 * check that cannot be evaluated is SKIPPED, never passed.
 */

import { describe, expect, it } from 'vitest';
import { auditFeeds } from '../lib/feed-audit.ts';
import type { ForgeFeed } from '../lib/types.ts';

const feed: ForgeFeed = {
	name: 'wire',
	url: 'https://nugl.ai/api/news',
	ttl: 300,
	imageHosts: [ 'images.mktw.net' ],
};

const cleanHtml = '<html><body><article class="feed-card"><h3>Headline</h3></article></body></html>';

describe( 'feeds — auditFeeds (Phase 4)', () => {
	it( 'no feeds → no findings', async () => {
		expect( await auditFeeds( undefined, [ cleanHtml ] ) ).toEqual( [] );
		expect( await auditFeeds( [], [ cleanHtml ] ) ).toEqual( [] );
	} );

	it( 'a clean page produces no findings', async () => {
		expect( await auditFeeds( [ feed ], [ cleanHtml ] ) ).toEqual( [] );
	} );

	it( 'fails when the upstream origin appears in built HTML', async () => {
		const html = '<html><body><a href="https://nugl.ai/api/news">x</a></body></html>';
		const findings = await auditFeeds( [ feed ], [ html ] );
		expect( findings.some( ( f ) => f.code === 'no-upstream-origin' && f.severity === 'fail' ) ).toBe( true );
	} );

	it( 'warns when a feed card image host is not allowlisted', async () => {
		const html =
			'<html><body><article class="feed-card"><img src="https://evil.example.com/a.jpg"></article></body></html>';
		const findings = await auditFeeds( [ feed ], [ html ] );
		expect( findings.some( ( f ) => f.code === 'image-hosts' && f.severity === 'warn' ) ).toBe( true );
	} );

	it( 'accepts a feed card image on an allowlisted host', async () => {
		const html =
			'<html><body><article class="feed-card"><img src="https://images.mktw.net/im-77770215"></article></body></html>';
		expect( await auditFeeds( [ feed ], [ html ] ) ).toEqual( [] );
	} );

	it( 'skips the route check when no probe is supplied (never passes silently)', async () => {
		const findings = await auditFeeds( [ feed ], [ cleanHtml ] );
		expect( findings.some( ( f ) => f.code === 'route-answers' ) ).toBe( false );
	} );

	it( 'fails when the route probe answers 404', async () => {
		const findings = await auditFeeds( [ feed ], [ cleanHtml ], { routeStatus: () => 404 } );
		expect( findings.some( ( f ) => f.code === 'route-answers' && f.severity === 'fail' ) ).toBe( true );
	} );

	it( 'warns when the cache header lacks the RFC 5861 directives', async () => {
		const findings = await auditFeeds( [ feed ], [ cleanHtml ], {
			cacheControl: () => 'public, max-age=300',
		} );
		const cache = findings.filter( ( f ) => f.code === 'cache-header' );
		expect( cache.length ).toBe( 2 ); // missing stale-while-revalidate + stale-if-error
	} );

	it( 'accepts a cache header with all three directives', async () => {
		const findings = await auditFeeds( [ feed ], [ cleanHtml ], {
			cacheControl: () => 'public, max-age=300, stale-while-revalidate=1200, stale-if-error=86400',
		} );
		expect( findings.filter( ( f ) => f.code === 'cache-header' ) ).toEqual( [] );
	} );

	it( 'fails when the feed route leaks into the sitemap', async () => {
		const findings = await auditFeeds( [ feed ], [ cleanHtml ], {
			sitemap: '<urlset><url><loc>https://site/api/feed/wire</loc></url></urlset>',
		} );
		expect( findings.some( ( f ) => f.code === 'not-a-collection' && f.severity === 'fail' ) ).toBe( true );
	} );

	it( 'fails when the feed route leaks into llms.txt', async () => {
		const findings = await auditFeeds( [ feed ], [ cleanHtml ], {
			llms: '- /api/feed/wire\n',
		} );
		expect( findings.some( ( f ) => f.code === 'not-a-collection' && f.severity === 'fail' ) ).toBe( true );
	} );
} );
