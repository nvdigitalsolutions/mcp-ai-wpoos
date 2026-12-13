// SPDX-License-Identifier: MIT
/**
 * @fileoverview Licence display (proposal 197 Phase 5).
 *
 * The page must cite the human check — status, register, date, expiry — and
 * must never present an unverified or stale record as verified.
 */

import { describe, expect, it } from 'vitest';

import { normalizePlace } from '../lib/places.ts';
import type { RawPlacePost } from '../lib/places.ts';
import type { SiteProfile } from '../lib/types.ts';
import { placesRouteFiles } from '../lib/places-ui.ts';

const raw = ( meta: Record< string, unknown > ): RawPlacePost =>
	( {
		id: 9,
		slug: 'licensed-dispensary',
		title: { rendered: 'Licensed Dispensary' },
		content: { rendered: '' },
		excerpt: { rendered: '' },
		meta,
	} ) as unknown as RawPlacePost;

const config = { origin: 'https://cms.example.com', restBase: 'wp/v2/mcp_ai_place', config: {} };

describe( 'the licence normaliser', () => {
	it( 'carries the recorded result', () => {
		const record = normalizePlace(
			raw( {
				licence_status: 'verified',
				licence_number: 'C10-0000000-LIC',
				licence_type: 'Retailer',
				licence_state: 'CA',
				licence_expires_at: '2027-06-30',
				licence_checked_at: '2026-12-01T10:00:00+00:00',
				licence_source: 'https://search.cannabis.ca.gov/record/1',
			} ),
			config,
		);

		expect( record.licence.status ).toBe( 'verified' );
		expect( record.licence.number ).toBe( 'C10-0000000-LIC' );
		expect( record.licence.type ).toBe( 'Retailer' );
		expect( record.licence.state ).toBe( 'CA' );
		expect( record.licence.expiresAt ).toBe( '2027-06-30' );
		expect( record.licence.source ).toBe( 'https://search.cannabis.ca.gov/record/1' );
	} );

	it( 'stays empty when the source has no licence', () => {
		const record = normalizePlace( raw( {} ), config );

		expect( record.licence.status ).toBe( '' );
		expect( record.licence.number ).toBe( '' );
	} );

	it( 'drops a non-http source rather than emitting it', () => {
		const record = normalizePlace( raw( { licence_source: 'javascript:alert(1)' } ), config );

		expect( record.licence.source ).toBe( '' );
	} );
} );

describe( 'the place page', () => {
	const profile = {
		url: 'https://example.com',
		name: 'Example',
		collections: [
			{ slug: 'places', restBase: '/wp/v2/mcp_ai_place', source: 'wp', basePath: '/places', canonicalPath: 'slug' },
		],
	} as unknown as SiteProfile;

	const detail = (): string =>
		placesRouteFiles( profile ).find( ( file ) => file.path === 'src/pages/places/[...slug].astro' )?.content ?? '';

	it( 'emits the licence component and cites it', () => {
		const source = detail();

		expect( source ).toContain( "import LicenceLine from '../../components/places/LicenceLine.astro';" );
		expect( source ).toContain( '<LicenceLine licence={record.licence} />' );
	} );

	it( 'hides the line for an unverified listing', () => {
		expect( detail() ).toContain( "record.licence.status !== 'unverified'" );
	} );
} );
