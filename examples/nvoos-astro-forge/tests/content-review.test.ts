// SPDX-License-Identifier: MIT
/**
 * @fileoverview Pins the deterministic content metrics and the defensive JSON parser.
 *
 * The deterministic metrics are the part a --strict run may fail on; the parser
 * keeps a chatty local model from crashing the run. The network path is
 * exercised live rather than mocked here.
 */
// ---------------------------------------------------------------------------
// content-review.test.ts — the non-blocking content pass (Proposal 172 Phase 4).
//
// Pins the deterministic metrics (the part a --strict run may fail on) and the
// defensive JSON parser that keeps a chatty local model from crashing the run.
// The network path (detectLocalModel / reviewWithLocalModel) is exercised by
// running the CLI against a live runtime, not mocked here.
// ---------------------------------------------------------------------------

import { describe, expect, it } from 'vitest';

import {
	extractFromHtml,
	fleschReadingEase,
	llmFindings,
	parseModelJson,
	reviewContent,
	syllables,
} from '../lib/content-review.ts';

describe( 'content review — static extraction (no browser)', () => {
	const HTML = `<!doctype html><html><head>
		<title>Social WiFi for Sri Lanka hotels</title>
		<meta content="Turn guest wifi into a marketing channel your hotel owns." name="description">
		<style>.x{color:red}</style>
	</head><body>
		<header><nav><a href="/">Home</a></nav></header>
		<main>
			<h1>Social WiFi marketing</h1>
			<h3>Skipped a level</h3>
			<p>We make wifi easy &amp; guests happy.</p>
			<a href="/contact">Contact us</a>
			<button>Send enquiry</button>
		</main>
		<script>var tracked = 'Contact us';</script>
		<footer><a href="/privacy">Privacy</a></footer>
	</body></html>`;

	it( 'reads the head regardless of attribute order', () => {
		const doc = extractFromHtml( HTML );
		expect( doc.title ).toBe( 'Social WiFi for Sri Lanka hotels' );
		expect( doc.metaDescription ).toContain( 'marketing channel' );
	} );

	it( 'collects headings in document order', () => {
		const doc = extractFromHtml( HTML );
		expect( doc.h1 ).toEqual( [ 'Social WiFi marketing' ] );
		expect( doc.headings.map( ( heading ) => heading.level ) ).toEqual( [ 1, 3 ] );
	} );

	it( 'scopes the copy to <main> and drops scripts', () => {
		const doc = extractFromHtml( HTML );
		expect( doc.text ).toContain( 'guests happy' );
		expect( doc.text ).not.toContain( 'Privacy' );
		expect( doc.text ).not.toContain( 'tracked' );
	} );

	it( 'decodes entities', () => {
		expect( extractFromHtml( HTML ).text ).toContain( 'wifi easy & guests happy' );
	} );

	it( 'counts CTAs from controls, not from prose', () => {
		expect( extractFromHtml( HTML ).ctaCount ).toBe( 2 );
	} );

	it( 'agrees with the deterministic gate', () => {
		const findings = reviewContent( extractFromHtml( HTML ) );
		expect( findings.some( ( finding ) => finding.code === 'content.heading-order' ) ).toBe( true );
	} );

	it( 'returns an empty document rather than throwing', () => {
		const doc = extractFromHtml( '' );
		expect( doc.title ).toBe( '' );
		expect( doc.h1 ).toEqual( [] );
		expect( doc.text ).toBe( '' );
	} );
} );

describe( 'content review — syllables', () => {
	it( 'counts vowel groups', () => {
		expect( syllables( 'cat' ) ).toBe( 1 );
		expect( syllables( 'banana' ) ).toBeGreaterThanOrEqual( 3 );
		expect( syllables( 'the' ) ).toBe( 1 );
	} );
} );

describe( 'content review — Flesch Reading Ease', () => {
	it( 'scores short plain copy higher than dense copy', () => {
		const plain = 'We make wifi easy. You get more guests. It is fast and free.';
		const dense =
			'Notwithstanding the aforementioned considerations, the implementation of a comprehensive infrastructural methodology necessitates considerable organisational commitment.';
		const easy = fleschReadingEase( plain ) ?? 0;
		const hard = fleschReadingEase( dense ) ?? 0;
		expect( easy ).toBeGreaterThan( hard );
		expect( easy ).toBeGreaterThan( 60 );
	} );

	it( 'returns undefined for empty input', () => {
		expect( fleschReadingEase( '   ' ) ).toBeUndefined();
	} );
} );

describe( 'content review — deterministic findings', () => {
	const base = {
		title: 'Social WiFi marketing for Sri Lanka hotels',
		metaDescription:
			'Turn visitor hotspots into landing pages, pop-up ads and customer insight. Build a branded guest WiFi experience your guests remember.',
		h1: [ 'Social WiFi marketing' ],
		headings: [ { level: 1, text: 'Social WiFi marketing' }, { level: 2, text: 'How it works' } ],
		text: 'We make wifi easy. Guests log in once. You see who they are. '.repeat( 12 ),
		ctaCount: 2,
	};

	it( 'passes a well-formed landing page', () => {
		expect( reviewContent( base ) ).toEqual( [] );
	} );

	it( 'fails a missing h1', () => {
		const findings = reviewContent( { ...base, h1: [], headings: [] } );
		expect( findings.some( ( finding ) => finding.code === 'content.h1-missing' && finding.severity === 'error' ) ).toBe( true );
	} );

	it( 'warns on an over-long title and an over-long meta', () => {
		const findings = reviewContent( { ...base, title: 'x'.repeat( 80 ), metaDescription: 'y'.repeat( 200 ) } );
		expect( findings.filter( ( finding ) => finding.code === 'content.title-length' ) ).toHaveLength( 1 );
		expect( findings.filter( ( finding ) => finding.code === 'content.meta-length' ) ).toHaveLength( 1 );
	} );

	it( 'warns when the heading outline skips a level', () => {
		const findings = reviewContent( { ...base, headings: [ { level: 1, text: 'a' }, { level: 3, text: 'b' } ] } );
		expect( findings.some( ( finding ) => finding.code === 'content.heading-order' ) ).toBe( true );
	} );

	it( 'warns on thin copy and on a missing CTA', () => {
		const findings = reviewContent( { ...base, text: 'too short', ctaCount: 0 } );
		expect( findings.some( ( finding ) => finding.code === 'content.thin' ) ).toBe( true );
		expect( findings.some( ( finding ) => finding.code === 'content.no-cta' ) ).toBe( true );
	} );
} );

describe( 'content review — model reply parsing', () => {
	it( 'reads a plain JSON reply', () => {
		const review = parseModelJson( '{"tone":"warm","issues":[{"severity":"warn","area":"cta","note":"Soften the CTA."}]}' );
		expect( review?.tone ).toBe( 'warm' );
		expect( review?.issues ).toHaveLength( 1 );
	} );

	it( 'strips a fenced block and surrounding prose', () => {
		const review = parseModelJson( 'Sure!\n```json\n{"tone":"direct","issues":[]}\n```\nHope that helps.' );
		expect( review?.tone ).toBe( 'direct' );
	} );

	it( 'returns undefined on unparseable output', () => {
		expect( parseModelJson( 'I think the copy is fine.' ) ).toBeUndefined();
	} );

	it( 'drops issues without a note', () => {
		const review = parseModelJson( '{"issues":[{"area":"cta"},{"area":"tone","note":"ok"}]}' );
		expect( review?.issues ).toHaveLength( 1 );
	} );

	it( 'never escalates a model note to an error', () => {
		const findings = llmFindings( { issues: [ { severity: 'info', area: 'tone', note: 'n' } ] } );
		expect( findings[ 0 ].severity ).toBe( 'warn' );
	} );
} );
