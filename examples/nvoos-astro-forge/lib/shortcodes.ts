// SPDX-License-Identifier: MIT
/**
 * @fileoverview Normalize legacy page-builder shortcodes into semantic HTML.
 *
 * A WordPress backup can outlive the page-builder plugin that owned its
 * shortcodes (TagDiv Composer, WPBakery). The tokens then survive in
 * `post_content`, and a headless build would publish `[tdc_zone]` /
 * `[vc_row]` as literal text — or, worse, as an empty page when REST refuses
 * to render the body. TagDiv stores most of the actual copy base64/URL-encoded
 * inside shortcode ATTRIBUTES (`description`, `title_text`, `items`), so
 * stripping tags alone would delete the copy.
 *
 * This module decodes the known vocabulary and emits plain semantic HTML. It
 * is a content transform, never a trust boundary: the result MUST still pass
 * through `sanitizeHtml()` before `set:html`. Unknown shortcodes are dropped
 * (their inner content is kept for paired tags), and the caller receives the
 * removed names so the build can log the gap instead of shipping it silently.
 */

/** A WordPress media row resolved by the loader for `tdm_block_inline_image`. */
export interface LegacyMediaInfo {
	url: string;
	alt?: string;
	width?: number;
	height?: number;
}

/** Options for {@link normalizeLegacyShortcodes}. */
export interface LegacyShortcodeOptions {
	/** The WordPress page title, used by TagDiv's `tdb_title` placeholder. */
	title?: string;
	/** Attachment id → media facts, resolved by the loader before rendering. */
	media?: ReadonlyMap< number, LegacyMediaInfo >;
}

/** The normalizer's result: safe-to-sanitize HTML plus a build-time report. */
export interface LegacyShortcodeResult {
	html: string;
	/** Shortcode names the renderer had no rule for (deduplicated by caller). */
	removed: string[];
	/** Attachment ids a `tdm_block_inline_image` referenced but could not resolve. */
	missingMedia: number[];
}

/** Shortcodes that never have a closing tag. */
const VOID_SHORTCODES = new Set( [
	'tdb_title',
	'tdm_block_column_title',
	'tdm_block_inline_text',
	'tdm_block_list',
	'tdm_block_button',
	'tdm_block_inline_image',
	'tdm_block_socials',
	'td_block_video_embed',
	'td_block_video_youtube',
	'td_block_video_vimeo',
	'td_block_authors',
	'td_block_social_counter',
	'td_block_ad_box',
	'td_flex_block_1',
	'tdn_block_newsletter_subscribe',
] );

/** Shortcodes whose content is rendered recursively before the wrapper. */
const CONTAINER_SHORTCODES = new Set( [
	'tdc_zone',
	'vc_row',
	'vc_row_inner',
	'vc_column',
	'vc_column_inner',
	'vc_raw_html',
	'tdm_block_hero',
	'tdm_block_column_content',
] );

/** Page-builder prefixes that are safe to strip as a last resort. */
const BUILDER_TOKEN = /^(?:td[bcdmnrs]?_|vc_|wpb_|tmm\b)/i;

/** Named entities WordPress emits in rendered shortcode attributes. */
const NAMED_ENTITIES: Record< string, string > = {
	amp: '&',
	apos: "'",
	bull: '•',
	copy: '©',
	deg: '°',
	euro: '€',
	gt: '>',
	hellip: '…',
	laquo: '«',
	ldquo: '“',
	lsquo: '‘',
	lt: '<',
	mdash: '—',
	middot: '·',
	nbsp: '\u00A0',
	ndash: '–',
	pound: '£',
	quot: '"',
	raquo: '»',
	rdquo: '”',
	reg: '®',
	rsquo: '’',
	times: '×',
	trade: '™',
};

interface ShortcodeToken {
	name: string;
	closing: boolean;
	selfClosing: boolean;
	attrs: Record< string, string >;
	start: number;
	end: number;
}

interface RenderContext {
	title: string;
	titleRendered: boolean;
	ledeRendered: boolean;
	headingCount: number;
	lastHeading: string;
	media?: ReadonlyMap< number, LegacyMediaInfo >;
	/** Number of media rows rendered so far (the alternation key). */
	mediaRowCount: number;
	removed: string[];
	missingMedia: number[];
}

/** Decode numeric and the WordPress-common named entities. */
function decodeEntities( value: string ): string {
	return value.replace( /&(#x?[0-9a-f]+|[a-z][a-z0-9]+);/gi, ( match, body: string ) => {
		if ( body.startsWith( '#' ) ) {
			const hex = body[ 1 ]?.toLowerCase() === 'x';
			const code = Number.parseInt( body.slice( hex ? 2 : 1 ), hex ? 16 : 10 );
			if ( Number.isFinite( code ) && code > 0 && code <= 0x10ffff ) {
				try {
					return String.fromCodePoint( code );
				} catch {
					return match;
				}
			}
			return match;
		}
		return NAMED_ENTITIES[ body.toLowerCase() ] ?? match;
	} );
}

/**
 * Turn a TagDiv attribute back into text/HTML.
 *
 * TagDiv base64-encodes the copy and URL-encodes the result, so one decode is
 * not enough. A plain value (a button label, a URL) passes through untouched.
 */
function decodeTagDivValue( value: string | undefined ): string {
	const raw = ( value ?? '' ).trim();
	if ( raw === '' ) {
		return '';
	}
	const compact = raw.replace( /\s+/g, '' );
	if (
		compact.length < 8 ||
		compact.length % 4 !== 0 ||
		! /^[A-Za-z0-9+/]+={0,2}$/.test( compact )
	) {
		return raw;
	}
	let decoded: string;
	try {
		decoded = Buffer.from( compact, 'base64' ).toString( 'utf8' );
	} catch {
		return raw;
	}
	// Reject binary noise and a failed UTF-8 decode.
	if ( decoded === '' || /[\u0000-\u0008\u000B\u000C\u000E-\u001F\uFFFD]/.test( decoded ) ) {
		return raw;
	}
	if ( /%[0-9A-Fa-f]{2}/.test( decoded ) ) {
		try {
			return decodeURIComponent( decoded );
		} catch {
			return decoded;
		}
	}
	return decoded;
}

/** Escape a plain-text value that is about to become an attribute or label. */
function escapeHtml( value: string ): string {
	return value
		.replace( /&/g, '&amp;' )
		.replace( /</g, '&lt;' )
		.replace( />/g, '&gt;' )
		.replace( /"/g, '&quot;' );
}

/** Give a `<br>` a separating space so the text alternative is not one word. */
function spaceBreaks( value: string ): string {
	return value.replace( /<br\s*\/?>/gi, '<br> ' );
}

/** Visible text of a short HTML fragment. */
function plainText( value: string ): string {
	return decodeEntities( value.replace( /<[^>]*>/g, ' ' ) )
		.replace( /\s+/g, ' ' )
		.trim();
}

/**
 * Parse a shortcode's attribute string after decoding entities.
 *
 * Rendered WordPress content turns the builder's straight quotes into curly
 * quotes (`&#8221;`/`&#8243;`), so normalize the delimiter characters too.
 */
function parseAttributes( value: string ): Record< string, string > {
	const normalized = decodeEntities( value )
		.replace( /[“”″‟]/g, '"' )
		.replace( /[‘’′‛]/g, "'" );
	const attrs: Record< string, string > = {};
	const re = /([\w:-]+)\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"']+))/g;
	let match: RegExpExecArray | null;
	while ( ( match = re.exec( normalized ) ) !== null ) {
		const key = match[ 1 ].toLowerCase();
		attrs[ key ] = match[ 2 ] ?? match[ 3 ] ?? match[ 4 ] ?? '';
	}
	return attrs;
}

/** Read one `[…]/[/…]` token, or null when the bracket is ordinary text. */
function readToken( source: string, start: number ): ShortcodeToken | null {
	if ( source[ start ] !== '[' ) {
		return null;
	}
	let cursor = start + 1;
	let closing = false;
	if ( source[ cursor ] === '/' ) {
		closing = true;
		cursor++;
	}
	const nameStart = cursor;
	while ( cursor < source.length && /[A-Za-z0-9_-]/.test( source[ cursor ] ) ) {
		cursor++;
	}
	if ( cursor === nameStart ) {
		return null;
	}
	if ( cursor < source.length && ! /[\s\]/]/.test( source[ cursor ] ) ) {
		return null;
	}
	const close = source.indexOf( ']', cursor );
	if ( close === -1 ) {
		return null;
	}
	const body = source.slice( cursor, close );
	if ( closing ) {
		if ( body.trim() !== '' ) {
			return null;
		}
		return {
			name: source.slice( nameStart, cursor ).toLowerCase(),
			closing: true,
			selfClosing: false,
			attrs: {},
			start,
			end: close + 1,
		};
	}
	const selfClosing = /\/\s*$/.test( body );
	return {
		name: source.slice( nameStart, cursor ).toLowerCase(),
		closing: false,
		selfClosing,
		attrs: parseAttributes( body.replace( /\/\s*$/, '' ) ),
		start,
		end: close + 1,
	};
}

/** Find the matching closing token for a container shortcode. */
function findClosing(
	source: string,
	name: string,
	from: number
): { innerStart: number; innerEnd: number; end: number } | null {
	let depth = 1;
	let cursor = from;
	while ( cursor < source.length ) {
		const start = source.indexOf( '[', cursor );
		if ( start === -1 ) {
			return null;
		}
		const token = readToken( source, start );
		if ( ! token ) {
			cursor = start + 1;
			continue;
		}
		if ( token.name === name ) {
			if ( token.closing ) {
				depth--;
				if ( depth === 0 ) {
					return { innerStart: from, innerEnd: start, end: token.end };
				}
			} else if ( ! token.selfClosing && ! VOID_SHORTCODES.has( token.name ) ) {
				depth++;
			}
		}
		cursor = token.end;
	}
	return null;
}

/** Map a WPBakery column width to a responsive CSS class. */
function columnClass( width: string ): string {
	switch ( width.trim() ) {
		case '1/1':
			return 'legacy-col--full';
		case '2/3':
			return 'legacy-col--2-3';
		case '1/3':
			return 'legacy-col--1-3';
		case '1/2':
			return 'legacy-col--1-2';
		case '1/4':
			return 'legacy-col--1-4';
		case '3/4':
			return 'legacy-col--3-4';
		default:
			return 'legacy-col--1-2';
	}
}

/** A heading's level: the first heading is the page's h1; the rest follow size. */
function headingTag( attrs: Record< string, string >, context: RenderContext ): string {
	if ( ! context.titleRendered && context.headingCount === 0 ) {
		return 'h1';
	}
	const size = ( attrs.title_size ?? '' ).toLowerCase();
	if ( size.includes( 'xsm' ) ) {
		return 'h3';
	}
	// `sm`, `md`, `lg` and the default are all section-level headings under
	// the page h1. A `title_tag` of h4-h6 is an explicit deeper level and is
	// honoured only when the shortcode declares no size at all.
	if ( size !== '' ) {
		return 'h2';
	}
	const tag = ( attrs.title_tag ?? 'h3' ).toLowerCase();
	if ( tag === 'h1' || tag === 'h2' || tag === 'h3' ) {
		return 'h2';
	}
	return /^h[4-6]$/.test( tag ) ? tag : 'h2';
}

/** A form embed whose JS cannot run on the static site keeps a working link. */
function formFallback( html: string ): string {
	const jotform = html.match( /form\.jotform\.com\/(?:jsform\/)?(\d{6,})/i );
	if ( jotform ) {
		return `<div class="legacy-actions"><a class="legacy-button" href="https://form.jotform.com/${ jotform[ 1 ] }" target="_blank" rel="noopener">Open the advertising form</a></div>`;
	}
	const typeform = html.match( /(?:data-tf-widget="|form\.typeform\.com\/to\/)([A-Za-z0-9]+)/i );
	if ( typeform ) {
		return `<div class="legacy-actions"><a class="legacy-button" href="https://form.typeform.com/to/${ typeform[ 1 ] }" target="_blank" rel="noopener">Open the form</a></div>`;
	}
	return '';
}

/** Render one leaf shortcode. */
function renderVoid( token: ShortcodeToken, context: RenderContext ): string {
	const attrs = token.attrs;
	switch ( token.name ) {
		case 'tdb_title':
			if ( context.titleRendered || context.headingCount > 0 ) {
				return '';
			}
			context.titleRendered = true;
			return context.title === ''
				? ''
				: `<h1 class="legacy-title">${ escapeHtml( context.title ) }</h1>`;

		case 'tdm_block_column_title': {
			const text = spaceBreaks( decodeTagDivValue( attrs.title_text ).trim() );
			if ( text === '' ) {
				return '';
			}
			const tag = headingTag( attrs, context );
			context.headingCount++;
			context.lastHeading = plainText( text );
			return `<${ tag } class="legacy-heading">${ text }</${ tag }>`;
		}

		case 'tdm_block_inline_text': {
			const value = decodeTagDivValue( attrs.description ).trim();
			if ( value === '' ) {
				return '';
			}
			const lede = context.titleRendered && ! context.ledeRendered;
			if ( lede ) {
				context.ledeRendered = true;
			}
			const hasBlock = /<(?:p|div|ul|ol|h[1-6]|blockquote|figure|table)\b/i.test( value );
			return `<div class="legacy-text${ lede ? ' legacy-text--lede' : '' }">${ hasBlock ? value : `<p>${ value }</p>` }</div>`;
		}

		case 'tdm_block_list': {
			const items = decodeTagDivValue( attrs.items )
				.split( /\r?\n/ )
				.map( ( item ) => item.trim() )
				.filter( Boolean );
			if ( items.length === 0 ) {
				return '';
			}
			return `<ul class="legacy-list">${ items
				.map( ( item ) => `<li>${ item }</li>` )
				.join( '' ) }</ul>`;
		}

		case 'tdm_block_button': {
			const label = plainText( decodeTagDivValue( attrs.button_text ) );
			const url = decodeEntities( attrs.button_url ?? '' ).trim();
			if ( url === '' ) {
				return '';
			}
			const blank = /^(?:yes|1|true|_blank)$/i.test( attrs.button_open_in_new_window ?? '' );
			return `<div class="legacy-actions"><a class="legacy-button" href="${ escapeHtml( url ) }"${
				blank ? ' target="_blank" rel="noopener"' : ''
			}>${ escapeHtml( label === '' ? 'Learn more' : label ) }</a></div>`;
		}

		case 'tdm_block_inline_image': {
			const id = Number.parseInt( attrs.image ?? '', 10 );
			const media = Number.isFinite( id ) ? context.media?.get( id ) : undefined;
			if ( ! media?.url ) {
				if ( Number.isFinite( id ) && id > 0 ) {
					context.missingMedia.push( id );
				}
				return '';
			}
			const width = media.width ?? Number.parseInt( attrs.media_size_image_width ?? '', 10 );
			const height = media.height ?? Number.parseInt( attrs.media_size_image_height ?? '', 10 );
			const alt = media.alt?.trim() || context.lastHeading;
			return `<figure class="legacy-figure"><img src="${ escapeHtml( media.url ) }" alt="${ escapeHtml(
				alt
			) }"${ Number.isFinite( width ) && width > 0 ? ` width="${ width }"` : '' }${
				Number.isFinite( height ) && height > 0 ? ` height="${ height }"` : ''
			} loading="lazy" decoding="async"></figure>`;
		}

		case 'td_block_video_embed':
		case 'td_block_video_youtube':
		case 'td_block_video_vimeo': {
			const url = decodeEntities(
				attrs.embedded_video_url ?? attrs.video_url ?? attrs.url ?? attrs.custom_url ?? ''
			).trim();
			if ( url === '' ) {
				return '';
			}
			return `<div class="legacy-actions"><a class="legacy-button" href="${ escapeHtml(
				url
			) }" target="_blank" rel="noopener">Watch video</a></div>`;
		}

		default:
			context.removed.push( token.name );
			return '';
	}
}

/** Render one container shortcode after its children have been normalized. */
function renderContainer( token: ShortcodeToken, inner: string, context: RenderContext ): string {
	switch ( token.name ) {
		case 'tdc_zone':
			return inner;

		case 'vc_row':
		case 'vc_row_inner': {
			if ( inner.trim() === '' ) {
				return '';
			}
			const classes = [ 'legacy-row' ];
			if ( /legacy-figure|legacy-video|<img\b/i.test( inner ) ) {
				classes.push( 'legacy-row--with-media' );
				context.mediaRowCount++;
				if ( context.mediaRowCount % 2 === 0 ) {
					classes.push( 'legacy-row--reverse' );
				}
			}
			return `<section class="${ classes.join( ' ' ) }">${ inner }</section>`;
		}

		case 'vc_column':
		case 'vc_column_inner': {
			if ( inner.trim() === '' ) {
				return '';
			}
			const classes = [ 'legacy-col', columnClass( attrsValue( token.attrs.width ) ) ];
			if ( /legacy-figure|legacy-video|<img\b/i.test( inner ) ) {
				classes.push( 'legacy-col--media' );
			}
			return `<div class="${ classes.join( ' ' ) }">${ inner }</div>`;
		}

		case 'vc_raw_html': {
			const decoded = decodeTagDivValue( inner );
			const fallback = formFallback( decoded );
			if ( decoded.trim() === '' && fallback === '' ) {
				return '';
			}
			return `<div class="legacy-raw">${ decoded }${ fallback }</div>`;
		}

		case 'tdm_block_hero':
		case 'tdm_block_column_content':
			return inner;

		default:
			// A paired unknown shortcode keeps its content, never its wrapper.
			context.removed.push( token.name );
			return inner;
	}
}

function attrsValue( value: string | undefined ): string {
	return ( value ?? '' ).trim();
}

/** Recursively render a fragment, consuming tokens left to right. */
function renderFragment( source: string, context: RenderContext, depth: number ): string {
	if ( depth > 30 ) {
		return source;
	}
	let output = '';
	let cursor = 0;
	while ( cursor < source.length ) {
		const start = source.indexOf( '[', cursor );
		if ( start === -1 ) {
			output += source.slice( cursor );
			break;
		}
		const token = readToken( source, start );
		if ( ! token ) {
			output += source.slice( cursor, start + 1 );
			cursor = start + 1;
			continue;
		}
		output += source.slice( cursor, start );
		if ( ! BUILDER_TOKEN.test( token.name ) ) {
			// An ordinary bracketed word (`[sic]`) is copy, not a shortcode.
			output += source.slice( start, token.end );
			cursor = token.end;
			continue;
		}
		if ( token.closing ) {
			context.removed.push( `/${ token.name }` );
			cursor = token.end;
			continue;
		}
		const isContainer = CONTAINER_SHORTCODES.has( token.name ) || ! VOID_SHORTCODES.has( token.name );
		const close = isContainer ? findClosing( source, token.name, token.end ) : null;
		if ( close ) {
			const inner = renderFragment(
				source.slice( close.innerStart, close.innerEnd ),
				context,
				depth + 1
			);
			output += renderContainer( token, inner, context );
			cursor = close.end;
		} else {
			output += renderVoid( token, context );
			cursor = token.end;
		}
	}
	return output;
}

/** Remove a surviving known builder token; ordinary `[sic]` text is untouched. */
function stripResidualTokens( html: string, removed: string[] ): string {
	let output = '';
	let cursor = 0;
	while ( cursor < html.length ) {
		const start = html.indexOf( '[', cursor );
		if ( start === -1 ) {
			output += html.slice( cursor );
			break;
		}
		const token = readToken( html, start );
		if ( ! token || ! BUILDER_TOKEN.test( token.name ) ) {
			output += html.slice( cursor, start + 1 );
			cursor = start + 1;
			continue;
		}
		removed.push( token.name );
		output += html.slice( cursor, start );
		cursor = token.end;
	}
	return output;
}

/**
 * Normalize a page body that may contain legacy page-builder shortcodes.
 *
 * The returned HTML is semantic, not trusted: pass it through `sanitizeHtml()`
 * before rendering. A body with no shortcodes is returned byte-for-byte.
 */
export function normalizeLegacyShortcodes(
	html: string,
	options: LegacyShortcodeOptions = {}
): LegacyShortcodeResult {
	if ( html === '' || ! /\[[A-Za-z]/.test( html ) ) {
		return { html, removed: [], missingMedia: [] };
	}
	const trimmed = html.trim();
	const outer = trimmed.match( /^<p>\s*([\s\S]*?)\s*<\/p>$/i );
	const source =
		outer && outer[ 1 ].trimStart().startsWith( '[' ) && outer[ 1 ].trimEnd().endsWith( ']' )
			? outer[ 1 ]
			: trimmed;
	const context: RenderContext = {
		title: ( options.title ?? '' ).trim(),
		titleRendered: false,
		ledeRendered: false,
		headingCount: 0,
		lastHeading: '',
		media: options.media,
		mediaRowCount: 0,
		removed: [],
		missingMedia: [],
	};
	const rendered = stripResidualTokens( renderFragment( source, context, 0 ), context.removed );
	return {
		html: rendered.trim(),
		removed: context.removed,
		missingMedia: context.missingMedia,
	};
}

/**
 * Attachment ids a body's `tdm_block_inline_image` shortcodes reference.
 *
 * The loader resolves these in one bounded batch so the renderer can emit real
 * `<img src>` URLs and the post-build media localizer can mirror them.
 */
export function collectLegacyMediaIds( html: string ): number[] {
	const ids = new Set< number >();
	let cursor = 0;
	while ( cursor < html.length ) {
		const start = html.indexOf( '[', cursor );
		if ( start === -1 ) {
			break;
		}
		const token = readToken( html, start );
		if ( ! token ) {
			cursor = start + 1;
			continue;
		}
		if ( ! token.closing && token.name === 'tdm_block_inline_image' ) {
			const id = Number.parseInt( token.attrs.image ?? '', 10 );
			if ( Number.isFinite( id ) && id > 0 ) {
				ids.add( id );
			}
		}
		cursor = token.end;
	}
	return [ ...ids ];
}
