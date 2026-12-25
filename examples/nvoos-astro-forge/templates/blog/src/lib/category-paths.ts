// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Category archive paths — pure helpers (Proposal 226 §1.3).
//
// A WordPress category is a TERM: `id`, `slug`, `name`, `parent`, `count`. The
// archive URL carries its whole parent chain (nugl.com serves
// `/category/business/economics/`), so the route builds the path from the
// collection and the PAGE filters the subtree (a parent archive includes its
// children: /category/business/ = 27 direct + its sub-categories).
//
// Kept pure and dependency-free so the template route and the unit tests share
// ONE definition of the path and the subtree filter.
// ---------------------------------------------------------------------------

/** A category term as the loader stores it (passthrough `parent`/`count`). */
export interface CategoryTerm {
	id: string | number;
	data: {
		slug?: string;
		title?: string;
		name?: string;
		/** WP term parent id (0 for a top-level term), passed through. */
		parent?: number | string;
		/** WP term post count, passed through. */
		count?: number | string;
	};
}

/** The stable key a term is matched on (id as a string). */
export function termKey( term: CategoryTerm ): string {
	const id = term?.id;
	return id === undefined || id === null ? '' : String( id );
}

/**
 * The full category path (`business/economics`) — the term slug preceded by
 * each ancestor's slug, resolved from the `parent` field.
 *
 * A missing / self-referential / cyclic parent stops the walk (a malformed
 * term renders its own slug rather than looping forever).
 *
 * @param term The term to resolve.
 * @param byId id → term map for the parent lookup.
 * @returns Slugs joined by `/` (no lead/trail slash).
 */
export function categoryPathOf( term: CategoryTerm, byId: Map< string, CategoryTerm > ): string {
	const parts: string[] = [];
	const seen = new Set< string >();
	let current: CategoryTerm | undefined = term;
	while ( current ) {
		const key = termKey( current );
		if ( key && seen.has( key ) ) {
			break;
		}
		if ( key ) {
			seen.add( key );
		}
		const slug = String( current.data.slug ?? current.data.title ?? '' ).trim();
		if ( ! slug ) {
			break;
		}
		parts.unshift( slug );
		const parentId: unknown = current.data.parent;
		current =
			parentId === undefined || parentId === null || String( parentId ) === '0' || String( parentId ) === key
				? undefined
				: byId.get( String( parentId ) );
	}
	return parts.join( '/' );
}

/** Every term id in the subtree (the term itself and all descendants). */
export function subtreeIds( root: CategoryTerm, all: CategoryTerm[] ): Set< string > {
	const ids = new Set< string >();
	const rootKey = termKey( root );
	if ( ! rootKey ) {
		return ids;
	}
	ids.add( rootKey );
	let grew = true;
	while ( grew ) {
		grew = false;
		for ( const term of all ) {
			const parentId = term.data.parent === undefined ? '' : String( term.data.parent );
			const key = termKey( term );
			if ( ! ids.has( key ) && ids.has( parentId ) ) {
				ids.add( key );
				grew = true;
			}
		}
	}
	return ids;
}

/** The slug set of a term's subtree (the term itself + every descendant). */
export function subtreeSlugsOf( term: CategoryTerm, all: CategoryTerm[] ): Set< string > {
	const ids = subtreeIds( term, all );
	const slugs = new Set< string >();
	for ( const item of all ) {
		if ( ids.has( termKey( item ) ) && item.data.slug ) {
			slugs.add( item.data.slug );
		}
	}
	return slugs;
}

/**
 * Whether a post's own category slugs fall anywhere in a term subtree.
 *
 * A post carries category SLUGS (the loader's `_embedded['wp:term']` path), so
 * the check compares slugs (the subtree resolved to slugs).
 */
export function postInSubtree(
	postCategorySlugs: readonly string[] | undefined,
	subtreeSlugs: ReadonlySet< string >
): boolean {
	return ( postCategorySlugs ?? [] ).some( ( slug ) => subtreeSlugs.has( slug ) );
}

/** The archive path of a category (`/category/business/economics/`). */
export function categoryArchivePath( path: string ): string {
	const clean = String( path ?? '' ).replace( /^\/+|\/+$/g, '' );
	return clean ? `/category/${ clean }/` : '/category/';
}

/** The archive path of a page (`page 1` is the base path, later pages nested). */
export function categoryPagePath( path: string, page: number ): string {
	const base = categoryArchivePath( path );
	if ( page <= 1 ) {
		return base;
	}
	return `${ base }page/${ page }/`;
}

/** Stories per category archive page (the design's archive shows 12). */
export const CATEGORY_PAGE_SIZE = 12;

/** Split a list into pages of `size` (at least one page, even when empty). */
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
