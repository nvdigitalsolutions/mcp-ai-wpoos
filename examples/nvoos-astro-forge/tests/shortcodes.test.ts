// SPDX-License-Identifier: MIT
/**
 * @fileoverview Legacy page-builder shortcode normalization (TagDiv/WPBakery).
 *
 * The fixture reproduces what a WordPress REST `content.rendered` payload looks
 * like after the builder plugin is gone: one `<p>` wrapping the whole document,
 * straight quotes texturized into numeric curly-quote entities, and the copy
 * base64 + URL encoded inside shortcode attributes.
 */

import { describe, expect, it } from 'vitest';

import { sanitizeHtml } from '../lib/sanitize.ts';
import {
	collectLegacyMediaIds,
	normalizeLegacyShortcodes,
	type LegacyMediaInfo,
} from '../lib/shortcodes.ts';

/** TagDiv's attribute encoding: URL-encode, then base64. */
function tagdiv( value: string ): string {
	return Buffer.from( encodeURIComponent( value ), 'utf8' ).toString( 'base64' );
}

/** TagDiv/WPBakery entities around an attribute value (`&#8221;`/`&#8243;`). */
function quoted( value: string ): string {
	return `&#8221;${ value }&#8243;`;
}

const media = new Map< number, LegacyMediaInfo >( [
	[
		15840,
		{
			url: 'https://cms.example.com/wp-content/uploads/2020/04/nugl_ad_placement.png',
			alt: '',
			width: 1920,
			height: 1010,
		},
	],
] );

const about = `<p>[tdc_zone type=${ quoted( 'tdc_content' ) }][vc_row full_width=${ quoted(
	'stretch_row_1400 td-stretch-content'
) }][vc_column width=${ quoted( '2/3' ) }][tdb_title f_title_font_size=${ quoted(
	'50'
) }][/vc_column][vc_column width=${ quoted( '1/3' ) }][/vc_column][/vc_row][vc_row][vc_column width=${ quoted(
	'2/3'
) }][tdm_block_inline_text description=${ quoted(
	tagdiv( 'NUGL is a cannabis business directory and search app.' )
) }][tdm_block_column_title title_tag=${ quoted( 'h3' ) } title_size=${ quoted(
	'tdm-title-sm'
) } title_text=${ quoted( tagdiv( 'NUGL App' ) ) }][tdm_block_column_title title_tag=${ quoted(
	'h3'
) } title_size=${ quoted( 'tdm-title-xsm' ) } title_text=${ quoted(
	tagdiv( 'Connecting the Cannabis Community' )
) }][tdm_block_list items=${ quoted(
	tagdiv( 'Featured profiles for more exposure\nBrand tagging for dispensaries' )
) }][tdm_block_button button_text=${ quoted( 'Download the App' ) } button_url=${ quoted(
	'https://itunes.apple.com/us/app/nugl/id1?ls=1&amp;mt=8'
) } button_open_in_new_window=${ quoted( 'yes' ) }][tdm_block_inline_image image=${ quoted(
	'15840'
) } media_size_image_width=${ quoted( '1920' ) } media_size_image_height=${ quoted(
	'1010'
) }][/vc_column][vc_column width=${ quoted( '1/3' ) }][/vc_column][/vc_row][/tdc_zone]</p>`;

describe( 'normalizeLegacyShortcodes — TagDiv vocabulary', () => {
	it( 'renders the page title, headings, copy, list, button and image', () => {
		const result = normalizeLegacyShortcodes( about, { title: 'About NUGL', media } );

		expect( result.html ).not.toMatch( /\[(?:tdc_zone|vc_row|vc_column|tdb_title|tdm_block)/ );
		expect( result.html ).toContain( '<h1 class="legacy-title">About NUGL</h1>' );
		expect( result.html ).toContain( '<h2 class="legacy-heading">NUGL App</h2>' );
		expect( result.html ).toContain( '<h3 class="legacy-heading">Connecting the Cannabis Community</h3>' );
		expect( result.html ).toContain( '<p>NUGL is a cannabis business directory and search app.</p>' );
		expect( result.html ).toContain( 'class="legacy-text legacy-text--lede"' );
		expect( result.html ).toContain( '<li>Featured profiles for more exposure</li>' );
		expect( result.html ).toContain( '<li>Brand tagging for dispensaries</li>' );
		expect( result.html ).toContain( 'href="https://itunes.apple.com/us/app/nugl/id1?ls=1&amp;mt=8"' );
		expect( result.html ).toContain( 'target="_blank"' );
		expect( result.html ).toContain( 'src="https://cms.example.com/wp-content/uploads/2020/04/nugl_ad_placement.png"' );
		expect( result.html ).toContain( 'width="1920"' );
		expect( result.html ).toContain( 'height="1010"' );
		expect( result.html ).toContain( 'alt="Connecting the Cannabis Community"' );
		expect( result.missingMedia ).toEqual( [] );
	} );

	it( 'maps 2/3 + 1/3 columns to the shared twelve-column grid', () => {
		const result = normalizeLegacyShortcodes( about, { title: 'About NUGL', media } );

		expect( result.html ).toContain( 'class="legacy-col legacy-col--2-3"' );
		expect( result.html ).toContain( 'class="legacy-row legacy-row--with-media"' );
	} );

	it( 'marks every second media row for alternating layout', () => {
		const image = `[tdm_block_inline_image image=${ quoted( '15840' ) }]`;
		const body = `[vc_row][vc_column]${ image }[/vc_column][/vc_row][vc_row][vc_column]${ image }[/vc_column][/vc_row]`;
		const result = normalizeLegacyShortcodes( body, { media } );

		expect( ( result.html.match( /legacy-row--reverse/g ) || [] ) ).toHaveLength( 1 );
		expect( result.html ).toContain(
			'legacy-row legacy-row--with-media legacy-row--reverse'
		);
	} );

	it( 'collects inline-image attachment ids before rendering', () => {
		expect( collectLegacyMediaIds( about ) ).toEqual( [ 15840 ] );
	} );

	it( 'leaves unresolved images out instead of rendering a broken tag', () => {
		const result = normalizeLegacyShortcodes( about, { title: 'About NUGL' } );

		expect( result.html ).not.toContain( '<img' );
		expect( result.missingMedia ).toEqual( [ 15840 ] );
	} );

	it( 'promotes the first heading to h1 when the page has no tdb_title', () => {
		const body = `[vc_row][vc_column][tdm_block_column_title title_tag=${ quoted(
			'h3'
		) } title_size=${ quoted( 'tdm-title-md' ) } title_text=${ quoted(
			tagdiv( 'ADVERTISE<br>WITH NUGL' )
		) }][tdm_block_column_title title_size=${ quoted( 'tdm-title-md' ) } title_text=${ quoted(
			tagdiv( 'NUGL App' )
		) }][/vc_column][/vc_row]`;
		const result = normalizeLegacyShortcodes( body, { title: 'Advertise' } );

		expect( result.html ).toContain( '<h1 class="legacy-heading">ADVERTISE<br> WITH NUGL</h1>' );
		expect( result.html ).toContain( '<h2 class="legacy-heading">NUGL App</h2>' );
	} );
} );

describe( 'normalizeLegacyShortcodes — raw HTML and unknown tokens', () => {
	it( 'turns a JotForm script into a working link and the sanitizer strips the script', () => {
		const body = `[vc_raw_html]${ tagdiv(
			'<script type="text/javascript" src="https://form.jotform.com/jsform/200926412854151"></script>'
		) }[/vc_raw_html]`;
		const normalized = normalizeLegacyShortcodes( body );
		const safe = sanitizeHtml( normalized.html );

		expect( normalized.html ).toContain( 'https://form.jotform.com/200926412854151' );
		expect( safe ).toContain( 'Open the advertising form' );
		expect( safe ).not.toContain( '<script' );
	} );

	it( 'drops an unknown paired shortcode but keeps its content', () => {
		const result = normalizeLegacyShortcodes(
			'<div>[td_mystery_widget]Keep this copy[/td_mystery_widget]</div>'
		);

		expect( result.html ).toContain( 'Keep this copy' );
		expect( result.html ).not.toContain( 'td_mystery_widget' );
		expect( result.removed ).toContain( 'td_mystery_widget' );
	} );

	it( 'keeps ordinary bracketed words as copy', () => {
		const result = normalizeLegacyShortcodes( '<p>The source said [sic] the fee.</p>' );

		expect( result.html ).toBe( '<p>The source said [sic] the fee.</p>' );
		expect( result.removed ).toEqual( [] );
	} );

	it( 'is idempotent on the normalized output', () => {
		const once = normalizeLegacyShortcodes( about, { title: 'About NUGL', media } ).html;
		const twice = normalizeLegacyShortcodes( once, { title: 'About NUGL', media } ).html;

		expect( twice ).toBe( once );
	} );

	it( 'survives an unclosed container without leaking the token', () => {
		const result = normalizeLegacyShortcodes(
			'[vc_row][vc_column][tdm_block_inline_text description="' +
				tagdiv( 'Copy survives' ) +
				'"]',
			{ title: 'Page' }
		);

		expect( result.html ).toContain( 'Copy survives' );
		expect( result.html ).not.toMatch( /\[\/?vc_/ );
	} );
} );

describe( 'normalizeLegacyShortcodes — sanitizer boundary', () => {
	it( 'never lets shortcode copy bypass the XSS gate', () => {
		const body = `[tdm_block_inline_text description=${ quoted(
			tagdiv( '<img src=x onerror="alert(1)"><script>alert(2)</script>Safe copy' )
		) }]`;
		const safe = sanitizeHtml( normalizeLegacyShortcodes( body ).html );

		expect( safe ).toContain( 'Safe copy' );
		expect( safe ).not.toContain( 'onerror' );
		expect( safe ).not.toContain( '<script' );
	} );
} );
