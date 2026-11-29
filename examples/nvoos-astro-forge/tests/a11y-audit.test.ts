// SPDX-License-Identifier: MIT
/**
 * @fileoverview The page-structure gate: landmarks, heading order, image alt.
 *
 * These cases are the ones that actually occurred:
 *   - a hand-designed page emitted two `<main>` landmarks when the layout
 *     already supplied one (a reader is offered two "main" regions);
 *   - a band rendered an `<h3>` with no `<h2>` above it, so the outline started
 *     at h3;
 *   - a hero image shipped with no `alt` at all, which a screen reader announces
 *     as the file name;
 *   - a `<script type="application/ld+json">` quoted `<img>` markup, so a naive
 *     scan reported an image that does not exist.
 */

import { describe, expect, it } from 'vitest';

import { auditA11yPages, auditPageHtml, normalisePagePath } from '../lib/a11y-audit.ts';

function page(
	body: string,
	{ lang = 'en', navs = '<nav aria-label="Primary"><a href="/">Home</a></nav>' }: { lang?: string | null; navs?: string } = {}
) {
	return `<!doctype html><html${ lang ? ` lang="${ lang }"` : '' }><head><title>t</title></head><body>${ navs }<main>${ body }</main></body></html>`;
}

describe( 'normalisePagePath', () => {
	it( 'turns index.html into the directory route', () => {
		expect( normalisePagePath( '/about-us/index.html' ) ).toBe( '/about-us/' );
		expect( normalisePagePath( '/index.html' ) ).toBe( '/' );
	} );

	it( 'keeps a non-index html file as its own route', () => {
		expect( normalisePagePath( '/404.html' ) ).toBe( '/404.html' );
	} );

	it( 'normalises Windows separators', () => {
		expect( normalisePagePath( '\\day\\sunday\\index.html' ) ).toBe( '/day/sunday/' );
	} );
} );

describe( 'auditPageHtml — landmarks', () => {
	it( 'accepts exactly one main landmark', () => {
		expect( auditPageHtml( '/index.html', page( '<h1>Hi</h1>' ) ).mains ).toBe( 1 );
	} );

	it( 'counts a nested main', () => {
		const html = page( '<h1>Hi</h1>' ).replace( '</main>', '<main>inner</main></main>' );
		expect( auditPageHtml( '/index.html', html ).mains ).toBe( 2 );
	} );
} );

describe( 'auditPageHtml — headings', () => {
	it( 'reports a skipped level', () => {
		const facts = auditPageHtml( '/index.html', page( '<h1>A</h1><h3>B</h3>' ) );
		expect( facts.headingSkips ).toEqual( [ 'h1→h3' ] );
	} );

	it( 'accepts a descending outline', () => {
		expect( auditPageHtml( '/index.html', page( '<h1>A</h1><h2>B</h2><h3>C</h3>' ) ).headingSkips ).toEqual( [] );
	} );

	it( 'ignores headings quoted inside a script or template', () => {
		const html = page( '<h1>A</h1><script>var s = "<h3>x</h3>";</script><template><h4>y</h4></template>' );
		expect( auditPageHtml( '/index.html', html ).headingSkips ).toEqual( [] );
	} );
} );

describe( 'auditPageHtml — images', () => {
	it( 'flags an img with no alt attribute', () => {
		expect( auditPageHtml( '/index.html', page( '<h1>A</h1><img src="/a.webp">' ) ).imagesMissingAlt ).toBe( 1 );
	} );

	it( 'accepts an empty alt as a described decorative image', () => {
		expect( auditPageHtml( '/index.html', page( '<h1>A</h1><img src="/a.webp" alt="">' ) ).imagesMissingAlt ).toBe( 0 );
	} );

	// Astro's <Image> spreads `alt: ''` through <img {...attributes}>, which
	// serialises to a VALUELESS `alt`. HTML5 reads that as the empty string, so it
	// is the same correct marking as alt="" — flagging it was a false positive on
	// every decorative image the forge emits.
	it( 'accepts a valueless alt as an empty alt', () => {
		expect( auditPageHtml( '/index.html', page( '<h1>A</h1><img src="/a.webp" alt>' ) ).imagesMissingAlt ).toBe( 0 );
		expect(
			auditPageHtml( '/index.html', page( '<h1>A</h1><img src="/a.webp" alt sizes="100vw">' ) ).imagesMissingAlt
		).toBe( 0 );
	} );

	it( 'does not confuse data-alt with alt', () => {
		expect( auditPageHtml( '/index.html', page( '<h1>A</h1><img src="/a.webp" data-alt="x">' ) ).imagesMissingAlt ).toBe( 1 );
	} );

	it( 'ignores img markup inside JSON-LD', () => {
		const html = page( '<h1>A</h1><script type="application/ld+json">{"x":"<img src=a>"}</script>' );
		expect( auditPageHtml( '/index.html', html ).imagesMissingAlt ).toBe( 0 );
	} );
} );

describe( 'auditPageHtml — language and navs', () => {
	it( 'reads the html lang', () => {
		expect( auditPageHtml( '/index.html', page( '<h1>A</h1>' ) ).lang ).toBe( 'en' );
		expect( auditPageHtml( '/index.html', page( '<h1>A</h1>', { lang: null } ) ).lang ).toBeNull();
	} );

	it( 'treats aria-labelledby as a name', () => {
		const navs = '<nav aria-labelledby="nav-title"><a href="/">Home</a></nav>';
		expect( auditPageHtml( '/index.html', page( '<h1>A</h1>', { navs } ) ).unlabeledNavs ).toBe( 0 );
	} );
} );

describe( 'auditPageHtml — skip link', () => {
	it( 'counts a skip link whose target exists', () => {
		const html =
			'<!doctype html><html lang="en"><body><a href="#main">Skip to content</a><main id="main"><h1>A</h1></main></body></html>';
		expect( auditPageHtml( '/index.html', html ).skipLink ).toBe( true );
	} );

	it( 'rejects a skip link pointing at a missing id', () => {
		const html =
			'<!doctype html><html lang="en"><body><a href="#content">Skip to content</a><main id="main"><h1>A</h1></main></body></html>';
		expect( auditPageHtml( '/index.html', html ).skipLink ).toBe( false );
	} );
} );

describe( 'auditA11yPages — verdict', () => {
	it( 'passes a well-formed page', () => {
		const report = auditA11yPages( [ { path: '/index.html', html: page( '<h1>A</h1>' ) } ] );
		expect( report.summary.pass ).toBe( true );
		expect( report.summary.errors ).toBe( 0 );
	} );

	it( 'fails a page with no main landmark', () => {
		const html = '<!doctype html><html lang="en"><body><h1>A</h1></body></html>';
		const report = auditA11yPages( [ { path: '/index.html', html } ] );
		expect( report.summary.pass ).toBe( false );
		expect( report.errors.join( '\n' ) ).toMatch( /no <main> landmark/ );
	} );

	it( 'fails a page with two main landmarks', () => {
		const html = page( '<h1>A</h1>' ).replace( '</main>', '</main><main><h2>B</h2></main>' );
		const report = auditA11yPages( [ { path: '/index.html', html } ] );
		expect( report.errors.join( '\n' ) ).toMatch( /2 <main> landmarks/ );
	} );

	it( 'warns when a page has no h1 (a lone h2 is not a skip)', () => {
		const report = auditA11yPages( [ { path: '/about/index.html', html: page( '<h2>A</h2>' ) } ] );
		expect( report.summary.pass ).toBe( true );
		expect( report.warnings.join( '\n' ) ).toMatch( /no <h1>/ );
	} );

	it( 'fails a page with an undescribed image', () => {
		const report = auditA11yPages( [ { path: '/index.html', html: page( '<h1>A</h1><img src="/x.webp">' ) } ] );
		expect( report.errors.join( '\n' ) ).toMatch( /1 <img> without an alt attribute/ );
	} );

	it( 'fails a page with no document language', () => {
		const report = auditA11yPages( [ { path: '/index.html', html: page( '<h1>A</h1>', { lang: null } ) } ] );
		expect( report.errors.join( '\n' ) ).toMatch( /no lang attribute/ );
	} );

	it( 'fails two unnamed nav landmarks', () => {
		const navs = '<nav><a href="/">Home</a></nav><nav><a href="/x">X</a></nav>';
		const report = auditA11yPages( [ { path: '/index.html', html: page( '<h1>A</h1>', { navs } ) } ] );
		expect( report.errors.join( '\n' ) ).toMatch( /2 of 2 <nav> landmarks have no accessible name/ );
	} );

	it( 'warns rather than fails on a single unnamed nav', () => {
		const navs = '<nav><a href="/">Home</a></nav>';
		const report = auditA11yPages( [ { path: '/index.html', html: page( '<h1>A</h1>', { navs } ) } ] );
		expect( report.summary.errors ).toBe( 0 );
		expect( report.warnings.join( '\n' ) ).toMatch( /single <nav> has no accessible name/ );
	} );

	it( 'aggregates across every page in the build', () => {
		const report = auditA11yPages( [
			{ path: '/index.html', html: page( '<h1>A</h1>' ) },
			{ path: '/contact/index.html', html: page( '<h1>B</h1><img src="/b.webp">' ) },
		] );
		expect( report.summary.pages ).toBe( 2 );
		expect( report.errors ).toHaveLength( 1 );
		expect( report.errors[ 0 ] ).toMatch( /^\/contact\/:/ );
	} );

	// A managed site is `output: 'server'`, so the HTML on disk is a shell set.
	// The report must carry that, or a green line reads as "every page is
	// accessible" when most of the site was never rendered.
	it( 'marks a server-rendered build so partial coverage cannot read as full', () => {
		const pages = [ { path: '/index.html', html: page( '<h1>A</h1>' ) } ];
		expect( auditA11yPages( pages ).summary.serverRendered ).toBe( false );
		expect( auditA11yPages( pages, { serverRendered: true } ).summary.serverRendered ).toBe( true );
	} );
} );
