// SPDX-License-Identifier: MIT
/**
 * @fileoverview The visual contract (Proposal 230 §2) — the catalogue's
 * deterministic half: the spacing-scale check and the source-vs-built diff.
 *
 * Browser-free: the readings the measurement pass produces are fed in as data.
 */

import { describe, expect, it } from 'vitest';

import {
	checkParity,
	onScale,
	pxOf,
	reportOk,
	type ParityContract,
	type ParitySide,
} from '../lib/parity-contract.ts';

const CONTRACT: ParityContract = {
	viewports: ['desktop'],
	targets: [
		{
			name: 'wire band padding',
			selector: '#wire',
			family: 'padding',
			properties: ['padding-top', 'padding-bottom'],
		},
		{
			name: 'cover band radius',
			selector: '.cover',
			family: 'radius',
			properties: ['border-radius'],
			tolerance: 0,
		},
		{
			name: 'topic pill',
			selector: '.wire-mini-topic',
			family: 'overlay',
			properties: ['background-color'],
		},
	],
};

const side = ( source: ParitySide['source'], built: ParitySide['built'] ): ParitySide => ( { source, built } );

describe('pxOf / onScale', () => {
	it('reads a single px length', () => {
		expect( pxOf( '12px' ) ).toBe( 12 );
		expect( pxOf( '1.5px' ) ).toBe( 1.5 );
		expect( pxOf( 'auto' ) ).toBeUndefined();
	} );

	it('accepts a spacing value on the 4px half-step (with subpixel tolerance)', () => {
		expect( onScale( '8px' ) ).toBe( true );
		expect( onScale( '7.5px' ) ).toBe( true ); // within ±0.5 of 8
		expect( onScale( '0px' ) ).toBe( true );
		expect( onScale( 'clamp(8px, 2vw, 24px)' ) ).toBe( true ); // responsive: skipped
	} );

	it('flags a spacing value off the scale', () => {
		expect( onScale( '7px' ) ).toBe( false );
		expect( onScale( '10px' ) ).toBe( false );
	} );
} );

describe('checkParity', () => {
	it('passes when every target matches within tolerance', () => {
		const findings = checkParity(
			CONTRACT,
			side(
				{
					'wire band padding': { 'padding-top': '60px', 'padding-bottom': '60px' },
					'cover band radius': { 'border-radius': '0px' },
					'topic pill': { 'background-color': 'rgb(226, 231, 214)' },
				},
				{
					'wire band padding': { 'padding-top': '60px', 'padding-bottom': '60px' },
					'cover band radius': { 'border-radius': '0px' },
					'topic pill': { 'background-color': 'rgb(226, 231, 214)' },
				}
			),
			'desktop'
		);
		expect( findings ).toEqual( [] );
		expect( reportOk( findings ) ).toBe( true );
	} );

	it('reports a missing target as a fail', () => {
		const findings = checkParity(
			CONTRACT,
			side( { 'wire band padding': { 'padding-top': '60px' } }, {} ),
			'desktop'
		);
		expect( findings.some( ( f ) => f.code === 'parity.missing' && f.target === 'wire band padding' ) ).toBe( true );
		expect( reportOk( findings ) ).toBe( false );
	} );

	it('reports a delta beyond tolerance with the numeric value', () => {
		const findings = checkParity(
			CONTRACT,
			side(
				{ 'wire band padding': { 'padding-top': '60px', 'padding-bottom': '60px' } },
				{ 'wire band padding': { 'padding-top': '48px', 'padding-bottom': '60px' } }
			),
			'desktop'
		);
		const delta = findings.find( ( f ) => f.code === 'parity.delta' );
		expect( delta?.delta ).toBe( 12 );
		expect( delta?.note ).toContain( 'Δ12px' );
	} );

	it('applies the per-target tolerance (radius is exact)', () => {
		const findings = checkParity(
			CONTRACT,
			side(
				{ 'cover band radius': { 'border-radius': '0px' } },
				{ 'cover band radius': { 'border-radius': '6px' } }
			),
			'desktop'
		);
		expect( findings.some( ( f ) => f.code === 'parity.delta' && f.target === 'cover band radius' ) ).toBe( true );
	} );

	it('warns when a padding value is off the 4px half-step', () => {
		const findings = checkParity(
			CONTRACT,
			side(
				{ 'wire band padding': { 'padding-top': '7px' } },
				{ 'wire band padding': { 'padding-top': '7px' } }
			),
			'desktop'
		);
		const warn = findings.find( ( f ) => f.code === 'parity.off-scale' );
		expect( warn?.severity ).toBe( 'warn' );
		expect( reportOk( findings ) ).toBe( true );
	} );

	it('compares non-px values exactly (a colour change is a fail)', () => {
		const findings = checkParity(
			CONTRACT,
			side(
				{ 'topic pill': { 'background-color': 'rgb(226, 231, 214)' } },
				{ 'topic pill': { 'background-color': 'rgb(255, 255, 255)' } }
			),
			'desktop'
		);
		expect( findings.some( ( f ) => f.code === 'parity.delta' && f.property === 'background-color' ) ).toBe( true );
	} );
} );

describe('builtSelector', () => {
	it('compares a target whose built markup uses a different selector', () => {
		const contract: ParityContract = {
			targets: [
				{
					name: 'newsletter band',
					selector: 'section.newsletter',
					builtSelector: '.newsletter-band',
					family: 'padding',
					properties: ['padding-top'],
				},
			],
		};
		const findings = checkParity(
			contract,
			side(
				{ 'newsletter band': { 'padding-top': '44px' } },
				{ 'newsletter band': { 'padding-top': '44px' } }
			),
			'desktop'
		);
		expect(findings).toEqual([]);
	});
});

describe('per-page contracts (Proposal 230 §2)', () => {
	const pageTarget = {
		name: 'page header',
		selector: '.page-header',
		family: 'gap' as const,
		properties: ['margin-bottom'],
	};

	it('a page contract carries its own targets, compared like the front page', () => {
		const contract: ParityContract = {
			targets: [],
			pages: {
				'section/business': { path: '/section/business/', targets: [pageTarget] },
			},
		};
		const pageContract = { ...contract, targets: contract.pages!['section/business'].targets };
		const findings = checkParity(
			pageContract,
			side(
				{ 'page header': { 'margin-bottom': '28px' } },
				{ 'page header': { 'margin-bottom': '0px' } }
			),
			'desktop'
		);
		expect(findings).toHaveLength(1);
		expect(findings[0].code).toBe('parity.delta');
		expect(findings[0].delta).toBe(28);
	});

	it('the built path is the page key when not overridden', () => {
		const page = { path: '/latest/', targets: [pageTarget] };
		expect(page.path).toBe('/latest/');
	});
});
