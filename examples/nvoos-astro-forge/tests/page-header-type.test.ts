// SPDX-License-Identifier: MIT
/**
 * @fileoverview The opt-in page-header scale.
 *
 * `[slug].astro` rendered its H1 with no class, so it fell back to the browser
 * default while a `ds-title` band beneath it rendered at up to 1.75rem — an
 * inverted hierarchy on pages that carry both. `profile.pageHeader` opts into
 * one rem-based scale for the page header and the band titles alike.
 */

import { mkdtemp, readFile } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';

import { afterEach, describe, expect, it } from 'vitest';

import { scaffold } from '../lib/scaffold.ts';
import type { SiteProfile } from '../lib/types.ts';
import { rmTemp } from './helpers/tmp.ts';

const tempDirs: string[] = [];

async function tempDir(): Promise<string> {
	const dir = await mkdtemp( path.join( os.tmpdir(), 'forge-page-header-' ) );
	tempDirs.push( dir );
	return dir;
}

afterEach( async () => {
	await Promise.all( tempDirs.splice( 0 ).map( ( dir ) => rmTemp( dir ) ) );
} );

const PROFILE: SiteProfile = {
	url: 'https://example.test',
	name: 'Example',
	shape: 'one-pager',
	collections: [
		{ slug: 'pages', restBase: 'wp/v2/pages', fields: [ 'id', 'slug', 'content' ], embed: true },
	],
};

async function cssFor( profile: SiteProfile ): Promise<string> {
	const target = await tempDir();
	await scaffold( { profile, targetDir: target, template: 'blog' } );
	return readFile( path.join( target, 'src', 'styles', 'global.css' ), 'utf8' );
}

describe( 'page-header typography', () => {
	it( 'emits nothing without the opt-in', async () => {
		const css = await cssFor( PROFILE );
		expect( css ).not.toContain( '.page-head-title {' );
	} );

	it( 'emits a rem-based display scale when opted in', async () => {
		const css = await cssFor( { ...PROFILE, pageHeader: 'display' } );
		expect( css ).toContain( '.page-head-title {' );
		expect( css ).toContain( 'clamp(2.5rem, 1.25rem + 4.5vw, 6rem)' );
		expect( css ).toContain( 'text-wrap: balance' );
		// rem, never px: a px clamp ignores the visitor font-size (WCAG 1.4.4).
		expect( css ).not.toContain( 'clamp(48px' );
	} );

	it( 'emits the compact scale', async () => {
		const css = await cssFor( { ...PROFILE, pageHeader: 'compact' } );
		expect( css ).toContain( 'clamp(1.75rem, 1rem + 2.2vw, 3rem)' );
	} );

	it( 'gives the slug H1 a stable class hook', async () => {
		const target = await tempDir();
		await scaffold( { profile: PROFILE, targetDir: target, template: 'blog' } );
		// The page detail markup lives in `components/PageDetail.astro` (the
		// root `[slug].astro` dispatches page vs flat post — Proposal 223 §8b.8)
		// and the root route must render it.
		const detail = await readFile( path.join( target, 'src', 'components', 'PageDetail.astro' ), 'utf8' );
		expect( detail ).toContain( 'class="page-head-title"' );
		const page = await readFile( path.join( target, 'src', 'pages', '[slug].astro' ), 'utf8' );
		expect( page ).toContain( 'PageDetail' );
	} );
} );
