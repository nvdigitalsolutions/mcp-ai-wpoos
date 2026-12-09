// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Unit tests for the canvas document model and reducers.
 */

import { describe, expect, it } from 'vitest';
import {
	addRasterLayer,
	addReference,
	addTextLayer,
	createDefaultDocument,
	documentSummary,
	duplicateLayer,
	estimateCost,
	moveLayer,
	normaliseDocument,
	normaliseSize,
	removeLayer,
	removeReference,
	topRasterLayer,
	updateLayer,
	updateLayerTransform,
} from '../document';

describe( 'canvas document', () => {
	it( 'creates a v1 document with sane defaults', () => {
		const document = createDefaultDocument( 'Autumn campaign' );

		expect( document.schema ).toBe( 'nvoos-canvas-doc/v1' );
		expect( document.title ).toBe( 'Autumn campaign' );
		expect( document.canvas.width ).toBe( 2048 );
		expect( document.layers ).toEqual( [] );
		expect( document.graph.nodes ).toEqual( [] );
	} );

	it( 'adds raster and text layers', () => {
		const withImage = addRasterLayer(
			createDefaultDocument(),
			{ attachment_id: 101, url: 'https://example.test/101.png', width: 2048, height: 2048 },
			'Background'
		);
		const withText = addTextLayer( withImage, 'In your own world.', 'Headline' );

		expect( withText.layers ).toHaveLength( 2 );
		expect( withText.layers[ 0 ].source?.attachment_id ).toBe( 101 );
		expect( withText.layers[ 1 ].text?.content ).toBe( 'In your own world.' );
	} );

	it( 'updates transforms and opacity without mutating the original', () => {
		const original = addTextLayer( createDefaultDocument() );
		const id = original.layers[ 0 ].id;
		const moved = updateLayerTransform( original, id, { x: 300, y: 400 } );
		const faded = updateLayer( moved, id, { opacity: 0.5 } );

		expect( original.layers[ 0 ].transform.x ).toBe( 120 );
		expect( moved.layers[ 0 ].transform.x ).toBe( 300 );
		expect( faded.layers[ 0 ].opacity ).toBe( 0.5 );
	} );

	it( 'reorders layers and removes them', () => {
		let document = addTextLayer( createDefaultDocument(), 'A', 'A' );
		document = addTextLayer( document, 'B', 'B' );

		const firstId = document.layers[ 0 ].id;
		const moved = moveLayer( document, firstId, 1 );

		expect( moved.layers[ 1 ].id ).toBe( firstId );
		expect( removeLayer( moved, firstId ).layers ).toHaveLength( 1 );
	} );

	it( 'finds the top visible raster layer', () => {
		let document = addRasterLayer( createDefaultDocument(), { attachment_id: 1 } );
		document = addRasterLayer( document, { attachment_id: 2 } );

		expect( topRasterLayer( document )?.source?.attachment_id ).toBe( 2 );
	} );

	it( 'summarises the document and estimates costs', () => {
		const document = addRasterLayer( createDefaultDocument(), { attachment_id: 1 } );

		expect( documentSummary( document ) ).toContain( '2048×2048' );
		expect( estimateCost( '1K' ) ).toBeCloseTo( 0.0336 );
		expect( estimateCost( '8K' ) ).toBeCloseTo( 0.3402 );
	} );

	it( 'normalises size values', () => {
		expect( normaliseSize( '2k' ) ).toBe( '2K' );
		expect( normaliseSize( '8K' ) ).toBe( '8K' );
		expect( normaliseSize( 'huge', '2K' ) ).toBe( '2K' );
	} );

	it( 'hydrates references and masters on older documents', () => {
		const document = createDefaultDocument();
		const legacy = {
			...document,
			references: undefined,
			graph: { nodes: [], edges: [], masters: undefined },
		} as unknown as typeof document;
		const normalised = normaliseDocument( legacy );

		expect( normalised.references ).toEqual( [] );
		expect( normalised.graph.masters ).toEqual( [] );
	} );

	it( 'adds and removes references, capped at 14', () => {
		let document = createDefaultDocument();

		for ( let index = 1; index <= 16; index += 1 ) {
			document = addReference( document, { attachment_id: index, url: `https://example.test/${ index }.png` } );
		}

		expect( document.references ).toHaveLength( 14 );
		expect( removeReference( document, 3 ).references.some( ( item ) => item.attachment_id === 3 ) ).toBe( false );
	} );

	it( 'duplicates a layer with a new id and offset', () => {
		const document = addTextLayer( createDefaultDocument(), 'Copy me', 'Original' );
		const copy = duplicateLayer( document, document.layers[ 0 ].id );

		expect( copy.layers ).toHaveLength( 2 );
		expect( copy.layers[ 1 ].id ).not.toBe( copy.layers[ 0 ].id );
		expect( copy.layers[ 1 ].name ).toBe( 'Original copy' );
	} );
} );
