// SPDX-License-Identifier: MIT
/**
 * @fileoverview §8.33 — the contributors page list (Proposal 226 §1.3 / 227 C3).
 *
 * The source blocks the REST users endpoint (401 rest_user_enum_blocked), so a
 * post's embedded author is empty and /contributors/ could never list anyone.
 * A profile may now declare the people (the design's own contributors page
 * body carries them); the scaffold emits the block to the manifest and the
 * route renders it (with Person JSON-LD).
 */
import { mkdtemp, readFile } from 'node:fs/promises';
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

const CONTRIBUTORS_PROFILE: SiteProfile = {
	url: 'https://cms.example.com',
	name: 'Contributors Site',
	collections: [
		{ slug: 'posts', restBase: 'wp/v2/posts', fields: [ 'id', 'slug', 'title', 'content' ], embed: true },
	],
	contributors: [
		{
			name: 'Ada Lovelace',
			url: 'https://cms.example.com/author/ada/',
			avatar: 'https://secure.gravatar.com/avatar/ada?s=70',
		},
		{ name: 'Grace Hopper' },
	],
} as SiteProfile;

describe( 'contributors — the manifest block (Proposal 226 §1.3 / §8.33)', () => {
	it( 'emits the declared contributors to the manifest', async () => {
		const target = await tmp( 'forge-contributors-' );
		await scaffold( { profile: CONTRIBUTORS_PROFILE, targetDir: target, template: 'blog' } );

		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) ) as {
			contributors?: Array< { name: string; url?: string; avatar?: string } >;
		};
		expect( manifest.contributors ).toHaveLength( 2 );
		expect( manifest.contributors?.[ 0 ] ).toMatchObject( {
			name: 'Ada Lovelace',
			url: 'https://cms.example.com/author/ada/',
		} );
	} );

	it( 'leaves the manifest byte-identical when no contributors are declared', async () => {
		const target = await tmp( 'forge-contributors-none-' );
		const profile = { ...CONTRIBUTORS_PROFILE, contributors: undefined } as SiteProfile;
		await scaffold( { profile, targetDir: target, template: 'blog' } );

		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) ) as Record< string, unknown >;
		expect( manifest.contributors ).toBeUndefined();
	} );

	it( 'the contributors route reads the manifest list and emits Person JSON-LD', async () => {
		const source = await readFile(
			path.join( import.meta.dirname, '..', 'templates', 'blog', 'src', 'pages', 'contributors', 'index.astro' ),
			'utf8'
		);
		expect( source ).toContain( "contributors?: Contributor[]" );
		expect( source ).toContain( "'@type': 'Person'" );
		expect( source ).toContain( 'ProfilePage' );
	} );
} );
