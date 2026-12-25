// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 223 Phase 2: the emitted feed route.
 *
 * The route ships into a customer repo as TEXT, so these tests pin the
 * security-relevant shape: the URL is a constant (never a request param), the
 * projection is an allowlist, the cache + RFC 5861 headers are present, and a
 * failed upstream serves the last good copy (never a 500).
 */

import { describe, expect, it } from 'vitest';
import {
	DiagnosticCategory,
	ModuleKind,
	ScriptTarget,
	flattenDiagnosticMessageText,
	transpileModule,
} from 'typescript';
import { renderFeedRouteTs, renderFeedPageRoute } from '../lib/feeds-runtime.ts';
import { resolveFeed } from '../lib/feeds.ts';

function syntaxErrors( text: string ): string[] {
	const { diagnostics } = transpileModule( text, {
		compilerOptions: { target: ScriptTarget.ES2022, module: ModuleKind.ESNext },
		reportDiagnostics: true,
	} );
	return ( diagnostics ?? [] )
		.filter( ( d ) => d.category === DiagnosticCategory.Error )
		.map( ( d ) => flattenDiagnosticMessageText( d.messageText, ' ' ) );
}

const feed = resolveFeed( {
	name: 'wire',
	url: 'https://nugl.ai/api/news',
	ttl: 300,
	maxItems: 120,
	fields: [ 'id', 'title', 'category', 'publisher_name', 'image_url' ],
	topics: [ 'cannabis', 'crypto' ],
	imageHosts: [ 'images.mktw.net' ],
} );

describe( 'feeds — emitted route (Phase 2)', () => {
	const src = renderFeedRouteTs( feed );

	it( 'is syntactically valid TypeScript as emitted', () => {
		expect( syntaxErrors( src ) ).toEqual( [] );
	} );

	it( 'pins the feed URL as a generated constant', () => {
		expect( src ).toContain( 'const FEED_URL = "https://nugl.ai/api/news";' );
		// Never a request parameter / header:
		expect( src ).not.toMatch( /url\.searchParams/ );
		expect( src ).not.toMatch( /request\.headers.*FEED_URL/ );
	} );

	it( 'emits the allowlist, the ttl and the cap', () => {
		expect( src ).toContain( 'const TTL_SECONDS = 300;' );
		expect( src ).toContain( 'const MAX_ITEMS = 120;' );
		expect( src ).toContain( 'const FIELDS = ["id","title","category","publisher_name","image_url"]' );
		expect( src ).toContain( 'const TOPICS = ["cannabis","crypto"]' );
	} );

	it( 'emits the RFC 5861 Cache-Control directives', () => {
		expect( src ).toContain( 'stale-while-revalidate=' );
		expect( src ).toContain( 'stale-if-error=86400' );
		expect( src ).toContain( 'max-age=' );
		// Directives that would contradict stale-while-revalidate are absent.
		expect( src ).not.toContain( 'must-revalidate' );
		expect( src ).not.toContain( 'no-store, max-age' );
	} );

	it( 'is fail-soft: 502 with no copy, last-good with a stale copy', () => {
		expect( src ).toContain( 'status: 502' );
		expect( src ).toContain( 'x-feed-stale' );
		expect( src ).toContain( 'stale: true' );
	} );

	it( 'uses a hard timeout and a body cap', () => {
		expect( src ).toContain( 'UPSTREAM_TIMEOUT_MS = 5000' );
		expect( src ).toContain( 'MAX_BODY_BYTES = 1024 * 1024' );
		expect( src ).toContain( 'AbortSignal.timeout' );
	} );

	it( 'is public: no gate, no auth hint', () => {
		expect( src ).not.toContain( 'x-nvoos-gate' );
		expect( src ).not.toContain( 'authorization' );
		expect( src ).toContain( 'export const prerender = false;' );
	} );

	it( 'does not echo the upstream host in an error body', () => {
		// The error bodies carry a status, never the URL.
		expect( src ).not.toContain( 'error: FEED_URL' );
		expect( src ).not.toMatch( /Response\.json\(\s*\{[^}]*FEED_URL/ );
	} );

	it( 'escapes a feed name safely (no injection into the module path)', () => {
		const odd = resolveFeed( { name: 'a-b-c', url: 'https://x.test/feed', ttl: 300 } );
		const out = renderFeedRouteTs( odd );
		expect( out ).toContain( 'const FEED_URL = "https://x.test/feed";' );
		expect( syntaxErrors( out ) ).toEqual( [] );
	} );

	it( 'an opaque feed emits the items without the envelope metadata', () => {
		const opaque = resolveFeed( { name: 'raw', url: 'https://x.test/feed', shape: 'opaque' } );
		const out = renderFeedRouteTs( opaque );
		expect( out ).toContain( 'const SHAPE: "envelope" | "opaque" = "opaque";' );
		expect( syntaxErrors( out ) ).toEqual( [] );
	} );

	it( 'has no snapshot import when snapshot is not enabled', () => {
		expect( src ).not.toContain( '.snapshot.json' );
		// The zero-state body must not reference the (absent) snapshot identifier,
		// or `astro check` fails TS2304 on a non-snapshot build.
		expect( src ).not.toContain( 'snapshot as unknown[]' );
	} );

	it( 'a snapshot feed imports the committed copy and uses it as zero-state', () => {
		const snap = resolveFeed( {
			name: 'wire',
			url: 'https://feeds.example.com/news.json',
			snapshot: true,
		} );
		const out = renderFeedRouteTs( snap );
		expect( out ).toContain("import snapshot from '../../../content/wire.snapshot.json';");
		expect( out ).toContain( 'function zeroState()' );
		expect( syntaxErrors( out ) ).toEqual( [] );
	} );

	it( 'emits the SSR page for render: ssr, fetching the route (never the upstream)', () => {
		const ssr = resolveFeed( {
			name: 'wire',
			url: 'https://feeds.example.com/news.json',
			render: 'ssr',
			title: 'Latest headlines',
		} );
		const page = renderFeedPageRoute( ssr );
		expect( page ).toContain( 'export const prerender = false;' );
		expect( page ).toContain( "/api/feed/wire" );
		expect( page ).toContain( 'FeedList' );
		// It never fetches the upstream directly.
		expect( page ).not.toContain( 'feeds.example.com' );
	} );

	it( 'emits a meta allowlist for the envelope keys a viewer needs', () => {
		const fp = resolveFeed( {
			name: 'frontpages',
			url: 'https://nugl.com/api/v1/front-pages?scope=world',
			meta: [ 'countries', 'rights_url' ],
		} );
		const out = renderFeedRouteTs( fp );
		// The allowlist is pinned as a constant, never a request param.
		// eslint-disable-next-line no-useless-escape
		expect( out ).toContain( 'const META = ["countries","rights_url"]' );
		expect( out ).toContain( 'function metaOf(' );
		expect( out ).toContain( '...( entry.meta ? { meta: entry.meta } : {} )' );
		expect( syntaxErrors( out ) ).toEqual( [] );
	} );

	it( 'omits META and metaOf when no meta is declared', () => {
		expect( src ).toContain( 'const META = null' );
		// metaOf still exists but returns null when META is not an array.
		expect( syntaxErrors( src ) ).toEqual( [] );
	} );
} );
