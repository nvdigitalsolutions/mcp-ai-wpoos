// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Contract tests for the static report-chart renderer.
//
// The renderer is dependency-free on purpose: it must work in SSR (velocity)
// and, later, at build time (forge) without a DOM or a client island. These
// tests pin the three data shapes, the normalization caps, the visible
// fallback, and the accessible alternatives (aria-label + data table inputs).
// ---------------------------------------------------------------------------

import { describe, expect, it } from 'vitest';
import { normalizeChartSpec } from '../../src/lib/charts/spec';
import { renderChartSvg } from '../../src/lib/charts/svg';

describe( 'normalizeChartSpec — data shapes', () => {
	it( 'reads the flat values/labels form', () => {
		const spec = normalizeChartSpec( {
			type: 'line',
			title: 'Sessions',
			labels: [ 'Jan', 'Feb' ],
			values: [ 10, '20' ],
			unit: 'k',
		} );
		expect( spec ).not.toBeNull();
		expect( spec?.series ).toEqual( [ { name: 'Value', values: [ 10, 20 ] } ] );
		expect( spec?.labels ).toEqual( [ 'Jan', 'Feb' ] );
		expect( spec?.unit ).toBe( 'k' );
	} );

	it( 'reads named series and aligns them to the shortest series', () => {
		const spec = normalizeChartSpec( {
			type: 'column',
			labels: [ 'Q1', 'Q2', 'Q3' ],
			series: [
				{ name: 'Revenue', values: [ 4, 5, 6 ] },
				{ name: 'Costs', values: [ 2, 2 ] },
			],
		} );
		expect( spec?.series ).toHaveLength( 2 );
		expect( spec?.series[1].values ).toEqual( [ 2, 2 ] );
		expect( spec?.labels ).toEqual( [ 'Q1', 'Q2' ] );
	} );

	it( 'reads the data.items single-value form', () => {
		const spec = normalizeChartSpec( {
			type: 'donut',
			data: { items: [ { label: 'Organic', value: 62 }, { label: 'Paid', value: 24 } ] },
		} );
		expect( spec?.labels ).toEqual( [ 'Organic', 'Paid' ] );
		expect( spec?.series[0].values ).toEqual( [ 62, 24 ] );
	} );

	it( 'rejects an empty or non-numeric payload', () => {
		expect( normalizeChartSpec( {} ) ).toBeNull();
		expect( normalizeChartSpec( { values: [ 'abc', null ] } ) ).toBeNull();
		expect( normalizeChartSpec( null ) ).toBeNull();
	} );

	it( 'drops non-finite points and pads missing labels', () => {
		const spec = normalizeChartSpec( { values: [ 1, Number.NaN, 3 ] } );
		expect( spec?.series[0].values ).toEqual( [ 1, 3 ] );
		expect( spec?.labels ).toEqual( [ '#1', '#2' ] );
	} );

	it( 'sorts rows by the first series and keeps every series aligned', () => {
		const spec = normalizeChartSpec( {
			type: 'bar',
			sort: 'desc',
			labels: [ 'A', 'B', 'C' ],
			series: [
				{ name: 'One', values: [ 1, 9, 5 ] },
				{ name: 'Two', values: [ 10, 20, 30 ] },
			],
		} );
		expect( spec?.labels ).toEqual( [ 'B', 'C', 'A' ] );
		expect( spec?.series[1].values ).toEqual( [ 20, 30, 10 ] );
	} );

	it( 'caps a pie at eight slices and aggregates the tail as Other', () => {
		const items = Array.from( { length: 12 }, ( _, index ) => ( {
			label: `Row ${index}`,
			value: 12 - index,
		} ) );
		const spec = normalizeChartSpec( { type: 'pie', data: { items } } );
		expect( spec?.labels ).toHaveLength( 8 );
		expect( spec?.labels[7] ).toBe( 'Other' );
	} );
} );

describe( 'renderChartSvg — static SVG', () => {
	it( 'emits an accessible svg with a title and escaped labels', () => {
		const spec = normalizeChartSpec( {
			type: 'column',
			title: 'Sales <script>',
			labels: [ '<img src=x onerror=alert(1)>', 'Feb' ],
			values: [ 3, 7 ],
		} );
		const svg = renderChartSvg( spec! );
		expect( svg ).toContain( '<svg' );
		expect( svg ).toContain( 'role="img"' );
		expect( svg ).toContain( 'Sales &lt;script&gt;' );
		// Category labels are truncated for layout, then escaped — never a tag.
		expect( svg ).toContain( '&lt;img' );
		expect( svg ).not.toContain( '<img ' );
		expect( svg ).not.toContain( '</script>' );
	} );

	it( 'renders bars, a line, an area and a sparkline', () => {
		const base = { labels: [ 'A', 'B', 'C' ], values: [ 1, 3, 2 ] };
		for ( const type of [ 'bar', 'column', 'line', 'area', 'sparkline' ] as const ) {
			const svg = renderChartSvg( normalizeChartSpec( { type, ...base } )! );
			expect( svg, type ).toContain( '<svg' );
			expect( svg, type ).toContain( '</svg>' );
		}
	} );

	it( 'renders a donut total and legend percentages', () => {
		const spec = normalizeChartSpec( {
			type: 'donut',
			data: { items: [ { label: 'A', value: 75 }, { label: 'B', value: 25 } ] },
		} );
		const svg = renderChartSvg( spec! );
		expect( svg ).toContain( '>100<' ); // center total
		expect( svg ).toContain( '75%' );
		expect( svg ).toContain( '25%' );
	} );

	it( 'labels a 100% stacked chart with percentages', () => {
		const spec = normalizeChartSpec( {
			type: 'column',
			mode: '100',
			labels: [ 'A' ],
			series: [
				{ name: 'One', values: [ 1 ] },
				{ name: 'Two', values: [ 3 ] },
			],
		} );
		const svg = renderChartSvg( spec! );
		expect( svg ).toContain( '100%' );
		expect( svg ).toContain( '75%' );
	} );

	it( 'keeps negative values around a zero baseline', () => {
		const spec = normalizeChartSpec( { type: 'column', values: [ -4, 6 ] } );
		const svg = renderChartSvg( spec! );
		expect( svg ).toContain( '-4' );
		expect( svg ).toContain( '6' );
	} );
} );

describe( 'normalizeChartSpec — report families', () => {
	it( 'bins a distribution into histogram counts', () => {
		const spec = normalizeChartSpec( {
			type: 'histogram',
			values: [ 1, 2, 2, 3, 3, 3, 4, 9, 9, 9 ],
		} );
		expect( spec ).not.toBeNull();
		expect( spec!.labels.length ).toBeGreaterThanOrEqual( 2 );
		expect( spec!.series[ 0 ].name ).toBe( 'Count' );
		expect( spec!.series[ 0 ].values.reduce( ( sum, value ) => sum + value, 0 ) ).toBe( 10 );
		expect( renderChartSvg( spec! ) ).toContain( '<svg' );
	} );

	it( 'rejects two-series shapes carrying one series', () => {
		expect( normalizeChartSpec( { type: 'dumbbell', labels: [ 'A' ], values: [ 1 ] } ) ).toBeNull();
		expect( normalizeChartSpec( { type: 'slope', labels: [ 'A' ], values: [ 1 ] } ) ).toBeNull();
		expect( normalizeChartSpec( { type: 'heatmap', labels: [ 'A' ], values: [ 1 ] } ) ).toBeNull();
	} );

	it( 'keeps the dial value and maximum', () => {
		const spec = normalizeChartSpec( { type: 'dial', values: [ 78 ], max: 100 } );
		expect( spec!.series[ 0 ].values ).toEqual( [ 78 ] );
		expect( spec!.labels ).toEqual( [ '#1' ] );
		expect( spec!.max ).toBe( 100 );
		const svg = renderChartSvg( spec! );
		expect( svg ).toContain( '78' );
		expect( svg ).toContain( 'of 100' );
	} );

	it( 'records a bullet target', () => {
		const spec = normalizeChartSpec( {
			type: 'bullet',
			labels: [ 'Sales' ],
			values: [ 72 ],
			target: 80,
		} );
		expect( spec!.target ).toBe( 80 );
		expect( renderChartSvg( spec! ) ).toContain( 'Target: 80' );
	} );
} );

describe( 'renderChartSvg — every static type', () => {
	const CASES: Array< [ string, Record<string, unknown> ] > = [
		[ 'lollipop', { labels: [ 'A', 'B' ], values: [ 3, 7 ] } ],
		[ 'diverging', { labels: [ 'X', 'Y' ], values: [ -5, 8 ] } ],
		[
			'dumbbell',
			{
				labels: [ 'A', 'B' ],
				series: [
					{ name: 'Before', values: [ 2, 5 ] },
					{ name: 'After', values: [ 6, 9 ] },
				],
			},
		],
		[
			'slope',
			{
				labels: [ 'A', 'B' ],
				series: [
					{ name: '2025', values: [ 2, 5 ] },
					{ name: '2026', values: [ 6, 9 ] },
				],
			},
		],
		[ 'waterfall', { labels: [ 'Start', '+Rev', '-Cost' ], values: [ 10, 5, -3 ] } ],
		[ 'bullet', { labels: [ 'Sales' ], values: [ 72 ], target: 80 } ],
		[
			'heatmap',
			{
				labels: [ 'Mon', 'Tue' ],
				series: [
					{ name: 'Web', values: [ 1, 2 ] },
					{ name: 'Store', values: [ 3, 4 ] },
				],
			},
		],
		[ 'waffle', { labels: [ 'A', 'B' ], values: [ 3, 1 ] } ],
		[ 'dial', { values: [ 78 ], max: 100 } ],
	];

	for ( const [ type, payload ] of CASES ) {
		it( `renders ${ type } as a self-contained svg`, () => {
			const spec = normalizeChartSpec( { type, ...payload } );
			expect( spec, type ).not.toBeNull();
			const svg = renderChartSvg( spec! );
			expect( svg, type ).toContain( '<svg' );
			expect( svg, type ).toContain( '</svg>' );
			expect( svg, type ).not.toContain( '<script' );
		} );
	}
} );
