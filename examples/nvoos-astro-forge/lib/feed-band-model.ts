// SPDX-License-Identifier: MIT
/**
 * @fileoverview The feed band composition MODEL — a pure, documented mirror of
 * the design's React composer (Proposal 229 §8.41 / §8.43).
 *
 * The design ships a minified React bundle; the composer is `Sa(items, hasImg,
 * cols)` and the selection is `ln` / `on` / `cn`. This module re-implements
 * them as pure functions so the algorithm is TESTABLE and DOCUMENTED rather
 * than only living inside an Astro inline script. `templates/blog/src/
 * components/FeedIsland.astro` carries the same logic inline (it cannot import
 * a module); `tests/feed-band-model.test.ts` pins the two identical.
 *
 * THE MODEL HAS THREE LAYERS:
 *
 *   1. SELECTION  — which items the band shows (`selectWireItems`): the raw
 *      feed is newest-first, so a naive slice is often one topic. The design
 *      interleaves topics (`ln`), takes the first per topic (the radar, `on`),
 *      drops the radar + cover publishers (`cn`), then slices 12.
 *   2. COMPOSITION — how the items become bands (`composeBands`): walk six at a
 *      time, pick each band's KIND from that window (`img` / `text` / `mixed`),
 *      then lay the items out in columns.
 *   3. VARIANTS   — the named shapes a page can ask for (`WireSelection`): the
 *      interleaved home band, the raw `/news` list, the radar one-per-topic.
 *
 * Every layer is a variation point. The switcher (WireBand) flips the
 * SELECTION variant; the composition kinds come from the data, never a knob.
 */

/** The minimum item shape the model reads (a feed projection). */
export interface FeedItem {
	category?: string;
	publisher_url?: string;
	publisher?: string;
	source_url?: string;
	url?: string;
	title?: string;
	image_url?: string | null;
	[ key: string ]: unknown;
}

/** A band the composer emits: a KIND plus its columns (each a list of items). */
export interface ComposedBand {
	/** `flat` (one column-count, no pairing), `img`, `text` or `mixed`. */
	kind: BandKind;
	/** Each column is an array of items (length 1, or 2 for a `mixed` pair). */
	cols: FeedItem[][];
}

export type BandKind = 'flat' | 'img' | 'text' | 'mixed';

/** The selection variant a caller can ask for. */
export type WireSelection = 'interleaved' | 'latest' | 'radar';

/** Every named selection variant a switchable wire band offers. */
export const WIRE_SELECTIONS: WireSelection[] = [ 'interleaved', 'latest', 'radar' ];

/** A stable key for an item — the article link, else the publisher/title. */
const keyOf = ( item: FeedItem ): string =>
	String( item.publisher_url || item.publisher || item.source_url || item.url || '' );

/** Does the item carry an image? (the composer's `hasImg`). */
export const itemHasImage = ( item: FeedItem ): boolean => Boolean( item.image_url );

/**
 * `ln(list)` — round-robin INTERLEAVE by category.
 *
 * Group the list by `category`, then push each group's n-th item per round.
 * A newest-first list is often 12 items of one topic; the interleave makes
 * the first 12 span the topics (and so the images).
 */
export function interleaveByTopic< T extends FeedItem >( list: T[] ): T[] {
	const byTopic = new Map< string, T[] >();
	for ( const item of list ) {
		const k = item.category || '';
		const group = byTopic.get( k );
		if ( group ) {
			group.push( item );
		} else {
			byTopic.set( k, [ item ] );
		}
	}
	const groups = [ ...byTopic.values() ];
	const out: T[] = [];
	for ( let round = 0; out.length < list.length; round++ ) {
		for ( const group of groups ) {
			const item = group[ round ];
			if ( item ) {
				out.push( item );
			}
		}
	}
	return out;
}

/**
 * `on(list)` — the first item per category (the 'radar').
 *
 * The radar panel shows one item per topic; `cn()` also pins these so the home
 * band does not repeat them.
 */
export function firstPerTopic< T extends FeedItem >( list: T[] ): T[] {
	const seen = new Set< string >();
	return list.filter( ( item ) => {
		const k = item.category || '';
		if ( seen.has( k ) ) {
			return false;
		}
		seen.add( k );
		return true;
	} );
}

/**
 * `cn(list, excludeCover)` — the radar split.
 *
 * `excludeCover` (the home cover reads the same wire) pins the first-per-topic
 * items; `radar = interleave(rest).slice(0, 13)`; `news` is what remains.
 * Returns the two halves so a caller can show the radar panel OR the band.
 */
export function radarSplit< T extends FeedItem >( list: T[], excludeCover: boolean ): { radar: T[]; news: T[] } {
	const pinned = excludeCover
		? new Set( firstPerTopic( list ).map( keyOf ) )
		: new Set< string >();
	const rest = list.filter( ( item ) => ! pinned.has( keyOf( item ) ) );
	const radar = interleaveByTopic( rest ).slice( 0, 13 );
	const radarKeys = new Set( radar.map( keyOf ) );
	const news = list.filter( ( item ) => ! pinned.has( keyOf( item ) ) && ! radarKeys.has( keyOf( item ) ) );
	return { radar, news };
}

/**
 * SELECT the band's items for a given variant.
 *
 *  - `interleaved` (the home band): `ln(cn(list, excludeCover).news)`.
 *  - `latest`      (the /news full list): the raw list, newest-first.
 *  - `radar`       (a compact one-per-topic strip): `on(list)`.
 */
export function selectWireItems< T extends FeedItem >( list: T[], selection: WireSelection, excludeCover = false ): T[] {
	if ( selection === 'latest' ) {
		return list;
	}
	if ( selection === 'radar' ) {
		return firstPerTopic( list );
	}
	return interleaveByTopic( radarSplit( list, excludeCover ).news );
}

/**
 * COMPOSE the items into bands — the design's `Sa(items, hasImg, cols)`.
 *
 * Walk the items six at a time. Pick each band's KIND from that window:
 * `img` (every item has a thumb), `text` (none do), `mixed` (some). An `img`/
 * `text` band is one item per column; a `mixed` band leads column 0 with an
 * image and pairs two text items into a stacked column when the window has
 * at least two text items. When `cols === 1` the design returns ONE `flat`
 * band with every item as its own column (no pairing).
 */
export function composeBands< T extends FeedItem >( items: T[], cols: number, hasImg: ( item: T ) => boolean = itemHasImage ): ComposedBand[] {
	if ( cols <= 1 ) {
		return [ { kind: 'flat', cols: items.map( ( item ) => [ item ] ) } ];
	}
	const remaining = [ ...items ];
	const take = ( pred: ( item: T ) => boolean ): T | null => {
		const i = remaining.slice( 0, 6 ).findIndex( pred );
		if ( i < 0 ) {
			return null;
		}
		return remaining.splice( i, 1 )[ 0 ];
	};
	const bands: ComposedBand[] = [];
	while ( remaining.length ) {
		const window6 = remaining.slice( 0, 6 );
		const imgCount = window6.filter( hasImg ).length;
		const textCount = window6.length - imgCount;
		const kind: BandKind = imgCount ? ( textCount ? 'mixed' : 'img' ) : 'text';
		const bandCols: FeedItem[][] = [];
		for ( let i = 0; i < cols && remaining.length; i++ ) {
			if ( kind === 'text' || kind === 'img' ) {
				const card = take( () => true );
				if ( card ) {
					bandCols.push( [ card ] );
				}
			} else if ( i === 0 ) {
				const card = take( hasImg ) || take( () => true );
				if ( card ) {
					bandCols.push( [ card ] );
				}
			} else if ( remaining.slice( 0, 6 ).filter( ( item ) => ! hasImg( item ) ).length >= 2 ) {
				const pair = [ take( ( item ) => ! hasImg( item ) ), take( ( item ) => ! hasImg( item ) ) ]
					.filter( ( item ): item is T => item !== null );
				if ( pair.length ) {
					bandCols.push( pair );
				}
			} else {
				const card = take( hasImg ) || take( () => true );
				if ( card ) {
					bandCols.push( [ card ] );
				}
			}
		}
		bands.push( { kind, cols: bandCols } );
	}
	return bands;
}

/**
 * The SECTION composition — the design's `pi(items, leadCount, hasImg, cols)`.
 *
 * A section page's feed bands are NOT the home wire's mixed band: the design
 * chunks the list by the column count, the first `leadCount` items forming the
 * lead, and every chunk is ONE band whose kind comes from its own contents
 * (`img` = every card has a thumb, `text` = none do, `mixed` = some), one card
 * per column. Measured on the source (2026-12-26): wellness
 * `text[3] · img[1] · text[2]`, business `text[3] · text[1] · img[2]`, grow
 * `text[2] · text[3] · text[1]`, recipes `img[3] · img[3]`.
 */
export function composeSectionBands< T extends FeedItem >(
	items: T[],
	cols: number,
	hasImg: ( item: T ) => boolean = itemHasImage,
	leadCount = 0
): ComposedBand[] {
	if ( cols <= 1 ) {
		return [ { kind: 'flat', cols: items.map( ( item ) => [ item ] ) } ];
	}
	const chunk = ( list: T[] ): T[][] => {
		const out: T[][] = [];
		for ( let i = 0; i < list.length; i += cols ) {
			out.push( list.slice( i, i + cols ) );
		}
		return out;
	};
	const kindOf = ( group: T[] ): BandKind => {
		const imgs = group.filter( hasImg ).length;
		return imgs === 0 ? 'text' : imgs === group.length ? 'img' : 'mixed';
	};
	const groups =
		leadCount > 0 ? [ ...chunk( items.slice( 0, leadCount ) ), ...chunk( items.slice( leadCount ) ) ] : chunk( items );
	return groups.map( ( group ) => ( { kind: kindOf( group ), cols: group.map( ( item ) => [ item ] ) } ) );
}

/**
 * The full composition for a feed slice: SELECT then COMPOSE. A section page
 * (`leadCount > 0`) uses the section chunking (`composeSectionBands`); every
 * other band uses the home wire's six-item window (`composeBands`).
 */
export function composeFeed< T extends FeedItem >( options: {
	items: T[];
	cols: number;
	selection?: WireSelection;
	excludeCover?: boolean;
	leadCount?: number;
	hasImg?: ( item: T ) => boolean;
 } ): ComposedBand[] {
	const { items, cols, selection = 'latest', excludeCover = false, leadCount = 0, hasImg = itemHasImage } = options;
	const selected = selectWireItems( items, selection, excludeCover );
	if ( leadCount > 0 ) {
		return composeSectionBands( selected, cols, hasImg, leadCount );
	}
	return composeBands( selected, cols, hasImg );
}

/** The responsive column count the design uses (Na() on resize). */
export const columnsForWidth = ( width: number ): number => ( width <= 680 ? 1 : width <= 900 ? 2 : 3 );

/** How many cards a band shows per viewport (the `N = k.slice(0, n)` in Ca). */
export const visibleCount = ( cols: number, full = false ): number => ( full || cols !== 1 ? 12 : 4 );

/** The switcher labels (the design's topic pills are separate; these are VIEWS). */
export const WIRE_VARIATION_LABELS: Record< WireSelection, string > = {
	interleaved: 'Topic mix',
	latest: 'Latest',
	radar: 'One per topic',
};
