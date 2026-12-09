// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Unit tests for binary mask drawing and inversion helpers.
 */

import { describe, expect, it } from 'vitest';
import {
	createMaskCanvas,
	drawBrushMask,
	drawLassoMask,
	invertMask,
	normaliseRect,
	pointsToSvgPath,
} from '../mask';

describe( 'canvas mask', () => {
	it( 'normalises a drag rectangle in any direction', () => {
		expect( normaliseRect( 10, 12, 4, 2 ) ).toEqual( { x: 4, y: 2, width: 6, height: 10 } );
	} );

	it( 'guarantees at least one pixel of mask', () => {
		expect( normaliseRect( 5, 5, 5, 5 ) ).toEqual( { x: 5, y: 5, width: 1, height: 1 } );
	} );

	it( 'creates a canvas at the requested dimensions and clamps zero', () => {
		expect( createMaskCanvas( 640, 480 ).width ).toBe( 640 );
		expect( createMaskCanvas( 0, 0 ).width ).toBe( 1 );
	} );

	it( 'invert is safe without a 2D context (jsdom)', () => {
		const canvas = createMaskCanvas( 32, 32 );

		expect( () => invertMask( canvas ) ).not.toThrow();
	} );

	it( 'brush and lasso are safe without a 2D context', () => {
		const canvas = createMaskCanvas( 64, 64 );

		expect( () => drawBrushMask( canvas, [ { x: 1, y: 1 }, { x: 8, y: 8 } ], 12 ) ).not.toThrow();
		expect( () => drawLassoMask( canvas, [ { x: 1, y: 1 }, { x: 8, y: 1 }, { x: 4, y: 8 } ] ) ).not.toThrow();
	} );

	it( 'does not draw with too few points', () => {
		const canvas = createMaskCanvas( 16, 16 );

		expect( () => drawBrushMask( canvas, [], 12 ) ).not.toThrow();
		expect( () => drawLassoMask( canvas, [ { x: 1, y: 1 }, { x: 2, y: 2 } ] ) ).not.toThrow();
	} );

	it( 'builds SVG paths for the overlay', () => {
		expect( pointsToSvgPath( [ { x: 1, y: 2 }, { x: 3, y: 4 } ] ) ).toBe( 'M1 2 L3 4' );
		expect( pointsToSvgPath( [ { x: 1, y: 2 }, { x: 3, y: 4 } ], true ) ).toBe( 'M1 2 L3 4 Z' );
	} );
} );
