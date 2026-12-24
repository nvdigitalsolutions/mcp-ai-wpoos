// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Section landing + paging paths (Proposal 226 §1.3 / 227 §B).
//
// A section landing is `/section/<slug>/`; the design paginates it
// (`149 stories · page 1 of 13` on `/section/business`), so later pages are
// nested (`/section/<slug>/page/N/`, 12 per page — the same page size as the
// archive index and the category archive).
//
// Pure and dependency-free so the routes and the unit tests share ONE
// definition. Astro hoists `getStaticPaths` out of the component, so the routes
// may only call functions from an imported module like this one.
// ---------------------------------------------------------------------------

import { pagedPath } from './pagination.ts';

/** Stories per section landing page (the design's page size). */
export const SECTION_PAGE_SIZE = 12;

/** The URL of section landing page `page` (1-based; page 1 is the landing itself). */
export function sectionPagePath( slug: string, page: number ): string {
	return pagedPath( `/section/${String( slug ?? '' ).replace( /^\/+|\/+$/g, '' )}`, page );
}
