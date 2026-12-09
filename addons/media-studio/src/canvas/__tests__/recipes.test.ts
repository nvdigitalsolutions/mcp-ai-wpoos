// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Unit tests for the typed canvas recipe catalog.
 */

import { describe, expect, it } from 'vitest';
import { CANVAS_RECIPES, recipeById } from '../recipes';

describe( 'canvas recipes', () => {
	it( 'publishes exactly 14 requested capabilities', () => {
		expect( CANVAS_RECIPES.filter( ( recipe ) => recipe.group === 'capability' ) ).toHaveLength( 14 );
	} );

	it( 'keeps ids and backends valid', () => {
		const ids = new Set< string >();

		for ( const recipe of CANVAS_RECIPES ) {
			expect( recipe.id ).not.toBe( '' );
			expect( ids.has( recipe.id ) ).toBe( false );
			ids.add( recipe.id );
			expect( [ 'precise-edit', 'cutout', 'recolor', 'remove-object', 'decompose', 'vectorize', 'upscale', 'segment', 'depth' ] ).toContain( recipe.backend );
			expect( recipe.fields.length ).toBeGreaterThan( 0 );
		}
	} );

	it( 'builds edit params with a keep clause and the optional mask', () => {
		const recipe = recipeById( 'precise-edit' );
		expect( recipe ).toBeDefined();

		const params = recipe!.buildParams( {
			change: 'Replace the mug',
			keep: 'the lighting',
			image_size: '2K',
			mask_attachment_id: 77,
		} );

		expect( params.change ).toBe( 'Replace the mug' );
		expect( params.keep ).toBe( 'the lighting' );
		expect( params.mask_attachment_id ).toBe( 77 );
		expect( recipe!.promptPreview( { change: 'Replace the mug', keep: 'the lighting' } ) ).toContain( 'Change nothing else.' );
	} );

	it( 'maps decompose and segment lists to arrays', () => {
		const decompose = recipeById( 'decompose' )!;
		expect( decompose.buildParams( { layers: 'gate\ncat\nlettering', image_size: '2K' } ).layers ).toEqual( [
			'gate',
			'cat',
			'lettering',
		] );

		const segment = recipeById( 'segment' )!;
		expect( segment.buildParams( { objects: 'chair\nlamp', image_size: '2K' } ).objects ).toEqual( [ 'chair', 'lamp' ] );
	} );

	it( 'maps upscale targets and print width', () => {
		const upscale = recipeById( 'upscale' )!;
		const params = upscale.buildParams( { target: '8K', print_width_mm: 420 } );

		expect( params.target ).toBe( '8K' );
		expect( params.print_width_mm ).toBe( 420 );
	} );

	it( 'returns undefined for an unknown recipe', () => {
		expect( recipeById( 'not-a-recipe' ) ).toBeUndefined();
	} );
} );
