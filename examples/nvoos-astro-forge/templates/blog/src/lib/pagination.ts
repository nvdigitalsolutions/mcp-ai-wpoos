// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Generic static pagination helpers (Proposal 227).
//
// A static forge site paginates with crawlable path-based pages
// (`/<base>/page/N/`) — never a `?page=N` query (that is the SPA's client
// pager; page 2 of a query string is not a distinct URL a crawler follows).
// Each page is self-canonical (Google: do not canonicalise page 2+ to page 1)
// and carries `rel=prev/next` as a hint.
//
// Pure and dependency-free so routes and unit tests share ONE definition.
// ---------------------------------------------------------------------------

/**
 * Split a list into pages of `size` (at least one page, even when empty).
 *
 * @param items The full list.
 * @param size  Items per page (>= 1).
 */
export function paginate<T>( items: T[], size: number ): T[][] {
	const per = Math.max( 1, Math.floor( size ) );
	if ( items.length === 0 ) {
		return [ [] ];
	}
	const pages: T[][] = [];
	for ( let i = 0; i < items.length; i += per ) {
		pages.push( items.slice( i, i + per ) );
	}
	return pages;
}

/** The number of pages a list of `total` items has at `size` per page (>= 1). */
export function pageCount( total: number, size: number ): number {
	const per = Math.max( 1, Math.floor( size ) );
	return Math.max( 1, Math.ceil( total / per ) );
}

/**
 * The URL of page `page` for a base path (1-based).
 *
 * Page 1 is the base path itself (`/latest/`), later pages are nested
 * (`/latest/page/2/`) so every page is a distinct, crawlable URL.
 */
export function pagedPath( base: string, page: number ): string {
	const clean = `/${ String( base ?? '' ).replace( /^\/+|\/+$/g, '' ) }/`.replace( /\/+$/, '/' );
	const root = clean === '//' ? '/' : clean;
	if ( page <= 1 ) {
		return root;
	}
	return `${ root }page/${ Math.floor( page ) }/`;
}

/**
 * The designer/UI count line: "537 stories · page 1 of 45".
 *
 * Mirrors the design's `page-toolbar` text exactly (count with thousands
 * separator, "stories" noun, "page X of Y"). Deterministic in SSG (explicit
 * `en-US` locale), so builds do not drift by machine locale.
 */
export function countLine( count: number, page: number, totalPages: number, noun = 'stories' ): string {
	const formatted = count.toLocaleString( 'en-US' );
	return `${ formatted } ${ noun } · page ${ page } of ${ totalPages }`;
}
