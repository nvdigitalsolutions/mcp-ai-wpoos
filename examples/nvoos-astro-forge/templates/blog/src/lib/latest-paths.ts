// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview The archive index (`/latest`) paths (Proposal 227 §A).
//
// The design's `nugl.com` names its archive index `/latest` with the heading
// "All original stories."; the forge serves page 1 at `/latest/` and later
// pages nested (`/latest/page/N/`, 12 per page — the design's 537 stories =
// page 1 of 45).
//
// Pure and dependency-free so the route and the unit tests share ONE
// definition. Astro hoists `getStaticPaths` out of the component, so the
// route may only call functions from an imported module like this one.
// ---------------------------------------------------------------------------

import { pagedPath } from './pagination.ts';

/** The archive index's public route (page 1). */
export const LATEST_BASE = '/latest';

/** The archive index's `<h1>` (the design's own heading). */
export const LATEST_TITLE = 'All original stories.';

/** Stories per archive index page (the design paginates 12 per page). */
export const LATEST_PAGE_SIZE = 12;

/** The URL of archive index page `page` (1-based). */
export function latestPagePath( page: number ): string {
	return pagedPath( LATEST_BASE, page );
}

/** The document title for archive index page `page` (page 1 is the bare title). */
export function latestTitle( page: number ): string {
	return page > 1 ? `${ LATEST_TITLE } (page ${ page })` : LATEST_TITLE;
}
