// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 223 Phase 5: the reference scaffold.
 *
 * A managed profile with one feed scaffolds; a static profile with a feed
 * throws; the generated project carries the route, the manifest block, the
 * CSP image host and the generated-manifest drift entry. The feed route is
 * emitted as the shared emitter's text — never present on a static build.
 */

import { mkdtemp, readFile, stat, writeFile } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';

import { afterEach, describe, expect, it } from 'vitest';

import { rmTemp } from './helpers/tmp.ts';
import { scaffold } from '../lib/scaffold.ts';
import type { SiteProfile } from '../lib/types.ts';

const tempDirs: string[] = [];

afterEach( async () => {
	for ( const dir of tempDirs.splice( 0 ) ) {
		await rmTemp( dir );
	}
} );

async function tmp( prefix: string ): Promise< string > {
	const dir = await mkdtemp( path.join( os.tmpdir(), prefix ) );
	tempDirs.push( dir );
	return dir;
}

const FEED_PROFILE: SiteProfile = {
	url: 'https://cms.example.com',
	name: 'Feed Site',
	collections: [
		{ slug: 'posts', restBase: 'wp/v2/posts', fields: [ 'id', 'slug', 'title', 'content' ], embed: true },
	],
	deploy: { runtime: 'managed' },
	feeds: [
		{
			name: 'wire',
			url: 'https://feeds.example.com/news.json',
			ttl: 300,
			maxItems: 50,
			fields: [ 'id', 'title', 'category', 'publisher_name', 'image_url' ],
			imageHosts: [ 'cdn.example.com' ],
		},
	],
} as SiteProfile;

describe( 'feeds — reference scaffold (Phase 5)', () => {
	it( 'scaffolds a managed feed profile and emits the route + manifest block', async () => {
		const target = await tmp( 'forge-feed-' );
		await scaffold( { profile: FEED_PROFILE, targetDir: target, template: 'blog', render: 'ssr' } );

		const route = await readFile( path.join( target, 'src', 'pages', 'api', 'feed', 'wire.ts' ), 'utf8' );
		expect( route ).toContain( 'const FEED_URL = "https://feeds.example.com/news.json";' );
		expect( route ).toContain( 'stale-while-revalidate=' );

		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) ) as {
			feeds?: Array< { name: string; url: string } >;
			media?: { feedHosts?: string[] };
		};
		expect( manifest.feeds?.[ 0 ] ).toMatchObject( {
			name: 'wire',
			url: 'https://feeds.example.com/news.json',
		} );
		expect( manifest.media?.feedHosts ).toContain( 'cdn.example.com' );

		const drift = JSON.parse( await readFile( path.join( target, 'nvoos.generated.json' ), 'utf8' ) ) as {
			files: Record< string, string >;
		};
		expect( drift.files[ 'src/pages/api/feed/wire.ts' ] ).toMatch( /^[a-f0-9]{64}$/ );
	} );

	it( 'fails closed for a feed on a static profile', async () => {
		const target = await tmp( 'forge-feed-static-' );
		const staticProfile = { ...FEED_PROFILE, deploy: { runtime: 'static' } } as SiteProfile;
		await expect(
			scaffold( { profile: staticProfile, targetDir: target, template: 'blog' } )
		).rejects.toThrow( /feeds require deploy\.runtime: "managed"/ );
	} );

	it( 'a managed profile with NO feeds emits no feed route', async () => {
		const target = await tmp( 'forge-feed-none-' );
		const noFeed = { ...FEED_PROFILE, feeds: undefined } as SiteProfile;
		await scaffold( { profile: noFeed, targetDir: target, template: 'blog', render: 'ssr' } );
		await expect( stat( path.join( target, 'src', 'pages', 'api', 'feed' ) ) ).rejects.toThrow();
	} );

	it( 'emits the /feeds/<name>/ SSR page only when render is ssr', async () => {
		const target = await tmp( 'forge-feed-ssr-page-' );
		const ssrProfile = {
			...FEED_PROFILE,
			feeds: [ { ...FEED_PROFILE.feeds![ 0 ], render: 'ssr' } ],
		} as SiteProfile;
		await scaffold( { profile: ssrProfile, targetDir: target, template: 'blog', render: 'ssr' } );
		await expect( stat( path.join( target, 'src', 'pages', 'feeds', 'wire', 'index.astro' ) ) ).resolves.toBeTruthy();
	} );

	it( 'an island feed emits no SSR page', async () => {
		const target = await tmp( 'forge-feed-island-page-' );
		await scaffold( { profile: FEED_PROFILE, targetDir: target, template: 'blog', render: 'ssr' } );
		await expect( stat( path.join( target, 'src', 'pages', 'feeds', 'wire', 'index.astro' ) ) ).rejects.toThrow();
	} );

	it( 'copies a committed snapshot into src/content/<name>.snapshot.json', async () => {
		const target = await tmp( 'forge-feed-snap-' );
		const snapDir = await tmp( 'forge-feed-snap-src-' );
		await writeFile( path.join( snapDir, 'wire.json' ), JSON.stringify( [ { id: 's1', title: 'Snap' } ] ), 'utf8' );
		const snapProfile = {
			...FEED_PROFILE,
			feeds: [ { ...FEED_PROFILE.feeds![ 0 ], snapshot: true } ],
		} as SiteProfile;
		await scaffold( { profile: snapProfile, targetDir: target, template: 'blog', render: 'ssr', feedSnapshotDir: snapDir } );
		const snap = await readFile( path.join( target, 'src', 'content', 'wire.snapshot.json' ), 'utf8' );
		expect( JSON.parse( snap ) ).toEqual( [ { id: 's1', title: 'Snap' } ] );
	} );
} );
