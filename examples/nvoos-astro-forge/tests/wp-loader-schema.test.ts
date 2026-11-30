// SPDX-License-Identifier: MIT
/**
 * @fileoverview The loader must keep the fields a collection declares as
 * `passthrough`.
 *
 * The ECA catalogue cannot work without them: `content` is the activity
 * description, `meta` is the whole schedule/venue/price record, and
 * `mcp_ai_eca_category` is the taxonomy. The loader projects a fixed field set
 * and the collection's `passthrough` list is the only way those keys reach the
 * build — so if the schema's transform drops them, every activity page ships
 * with an empty description and no facts, silently (2026-11-30).
 */
import { describe, expect, it } from 'vitest';

import { contentSchema, contentSchemaFor } from '../lib/wp-loader.ts';

describe( 'the content schema', () => {
	it( 'keeps keys the collection declared as passthrough', () => {
		const schema = contentSchemaFor( [ 'content', 'meta', 'mcp_ai_eca_category' ] );
		const parsed = schema.parse( {
			id: 10859,
			title: 'Fitness (Wednesday)',
			slug: 'fitness-wednesday',
			content: { rendered: '<p>Fitness training for Year 3 to 6 students.</p>' },
			meta: { _eca_day: 'Wednesday', _eca_venue: 'Sports Terrace' },
			mcp_ai_eca_category: [ 12, 14 ],
		} ) as Record< string, unknown >;

		expect( parsed.content ).toEqual( { rendered: '<p>Fitness training for Year 3 to 6 students.</p>' } );
		expect( parsed.meta ).toEqual( { _eca_day: 'Wednesday', _eca_venue: 'Sports Terrace' } );
		expect( parsed.mcp_ai_eca_category ).toEqual( [ 12, 14 ] );
	} );

	it( 'still strips keys the collection did NOT declare', () => {
		const schema = contentSchemaFor( [ 'meta' ] );
		const parsed = schema.parse( {
			id: 1,
			title: 'Choir',
			slug: 'choir',
			content: { rendered: '<p>not declared</p>' },
			meta: { _eca_day: 'Monday' },
		} ) as Record< string, unknown >;

		expect( parsed.meta ).toEqual( { _eca_day: 'Monday' } );
		expect( parsed ).not.toHaveProperty( 'content' );
	} );

	it( 'still normalises the projected fields it owns', () => {
		const parsed = contentSchema.parse( {
			id: 7,
			title: 'Choir',
			slug: 'choir',
			description: 'A plain description',
		} ) as Record< string, unknown >;

		expect( parsed.title ).toBe( 'Choir' );
		// `excerpt` falls back to `description` — unchanged behaviour.
		expect( parsed.excerpt ).toBe( 'A plain description' );
		expect( parsed.date ).toBe( '' );
	} );
} );
