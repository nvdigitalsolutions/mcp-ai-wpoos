// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 229 §8.26 — the designed article's press/sponsored
 * label and medical note derivation.
 *
 * The design's `Bn()` label: `is_press_release` → "Press release",
 * `is_sponsored` → "Sponsored", else "NUGL original". The forge derives those
 * flags from the WordPress source (the `press-release` category, the
 * `sponsored` tag) and renders the optional medical note when one is carried.
 */

import { describe, expect, it } from 'vitest';
import { readFile } from 'node:fs/promises';
import path from 'node:path';

const src = path.join( import.meta.dirname, '..', 'templates', 'blog', 'src' );
const read = ( rel: string ) => readFile( path.join( src, rel ), 'utf8' );

describe( 'designed article — press/sponsored label + medical note (Proposal 229 §8.26)', () => {
	it( 'NuglArticle derives the label from press-release / sponsored source flags', async () => {
		const cmp = await read( 'components/NuglArticle.astro' );
		expect( cmp ).toContain( "isPressRelease ? 'Press release' : isSponsored ? 'Sponsored' : 'NUGL original'" );
		expect( cmp ).toContain( 'press-release' );
		expect( cmp ).toContain( 'sponsored' );
		expect( cmp ).toContain( "labelClass = isPressRelease ? 'press-tag' : isSponsored ? 'sponsored-tag' : ''" );
		// the class is applied on the label span
		expect( cmp ).toContain( 'class={ labelClass || undefined }' );
	} );

	it( 'NuglArticle renders the medical note only when the post carries one', async () => {
		const cmp = await read( 'components/NuglArticle.astro' );
		expect( cmp ).toContain( 'medicalNote' );
		expect( cmp ).toContain( 'medical-note' );
		expect( cmp ).toContain( 'article-medical-note' );
		expect( cmp ).toContain( '{ medicalNote && (' );
	} );

	it( 'the loader derives isPressRelease/isSponsored/tags/medicalNote from the source', async () => {
		const loader = await readFile( path.join( import.meta.dirname, '..', 'lib', 'wp-loader.ts' ), 'utf8' );
		expect( loader ).toContain( 'function extractTagSlugs' );
		expect( loader ).toContain( 'function isPressReleaseEntry' );
		expect( loader ).toContain( 'function isSponsoredEntry' );
		expect( loader ).toContain( 'function extractMedicalNote' );
		expect( loader ).toContain( 'isPressRelease: isPressReleaseEntry(entry)' );
		expect( loader ).toContain( 'isSponsored: isSponsoredEntry(entry)' );
		expect( loader ).toContain( 'medicalNote: extractMedicalNote(entry)' );
		expect( loader ).toContain( 'tags: z.array(z.string()).optional()' );
	} );

	it( 'the CSS for press-tag / sponsored-tag / medical-note exists', async () => {
		const css = await read( 'styles/global.css' );
		expect( css ).toContain( '.press-tag' );
		expect( css ).toContain( '.sponsored-tag' );
		expect( css ).toContain( '.medical-note' );
	} );
} );
