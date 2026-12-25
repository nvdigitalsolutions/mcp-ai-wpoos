// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview The shop (`/shop`) paths (Proposal 229 §8.29).
//
// The design's `/shop` is a product grid paginated 24 per page (its
// `Pagination` component receives `pageSize: 24` and renders
// `Page X of Y`). A static forge serves the same content as crawlable
// path-based pages — page 1 at `/shop/`, later pages nested
// `/shop/page/N/` — never the SPA's `?page=N` query (industry guidance:
// paginate with real hrefs, ~24-48 per page, self-canonical per page).
//
// Pure and dependency-free so the route and the unit tests share ONE
// definition. Astro hoists `getStaticPaths` out of the component, so the
// route may only call functions from an imported module like this one.
// ---------------------------------------------------------------------------

import { pagedPath } from './pagination.ts';

/** The shop's public route (page 1). */
export const SHOP_BASE = '/shop';

/** Products per shop page (the design's `pageSize: 24`). */
export const SHOP_PAGE_SIZE = 24;

/** The URL of shop page `page` (1-based; page 1 is `/shop/`). */
export function shopPagePath( page: number ): string {
	return pagedPath( SHOP_BASE, page );
}

/** The document title for shop page `page` (page 1 is the bare title). */
export function shopTitle( page: number, title = 'The Shop' ): string {
	return page > 1 ? `${ title } (page ${ page })` : title;
}
