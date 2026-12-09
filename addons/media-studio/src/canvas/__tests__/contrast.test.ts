// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Unit tests for the client-side WCAG contrast audit.
 */

import { describe, expect, it } from 'vitest';
import { auditDocument, contrastRatio } from '../contrast';
import { addTextLayer, createDefaultDocument, updateLayer } from '../document';

describe( 'canvas contrast', () => {
	it( 'computes the WCAG extreme ratios', () => {
		expect( contrastRatio( '#000000', '#ffffff' ) ).toBeCloseTo( 21, 0 );
		expect( contrastRatio( '#ffffff', '#ffffff' ) ).toBeCloseTo( 1, 5 );
	} );

	it( 'returns null for non-hex colours', () => {
		expect( contrastRatio( 'var(--fg)', '#ffffff' ) ).toBeNull();
	} );

	it( 'flags failing text layers on an opaque canvas', () => {
		const document = addTextLayer( createDefaultDocument( 'Contrast', 800, 800 ) );
		const layer = document.layers[ 0 ];
		const patched = updateLayer(
			{ ...document, canvas: { ...document.canvas, background: 'opaque' } },
			layer.id,
			{ text: { ...layer.text!, color: '#fefefe', size: 16 } }
		);
		const audit = auditDocument( patched );

		expect( audit.checked ).toBe( 1 );
		expect( audit.failures ).toBe( 1 );
		expect( audit.results[ 0 ].status ).toBe( 'fail' );
	} );

	it( 'passes high-contrast text on a declared backdrop', () => {
		const document = addTextLayer( createDefaultDocument( 'Contrast', 800, 800 ) );
		const layer = document.layers[ 0 ];
		const patched = updateLayer( document, layer.id, {
			text: { ...layer.text!, color: '#ffffff', background: '#111111', size: 32 },
		} );
		const audit = auditDocument( patched );

		expect( audit.failures ).toBe( 0 );
		expect( audit.results[ 0 ].status ).toBe( 'pass' );
	} );
} );
