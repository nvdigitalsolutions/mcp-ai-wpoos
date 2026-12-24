// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview The recipes "Check the dose →" link (Proposal 229 §8.22).
//
// The design appends a dose link to recipe content — a section-feed card in
// the recipes section and the recipe article — that opens the edible dosage
// calculator prefilled from the recipe (the design's `Jr`):
//
//   /tools/edible-dosage-calculator?tab=thc&ft=<oil|butter>&fat=1&fatu=cup
//     &from=<title, 140 chars>&fromUrl=<the recipe url>
//
// The fat kind is guessed from the title: an oil/tincture/gummy recipe uses
// `oil`, anything else (a butter recipe) uses `butter`.
// ---------------------------------------------------------------------------

/** The calculator path the dose link points at. */
export const DOSE_CALCULATOR_PATH = '/tools/edible-dosage-calculator';

/**
 * The prefilled calculator href for a recipe.
 *
 * @param title The recipe title (the `from` label + the oil/butter guess).
 * @param url   The recipe URL (the calculator's `fromUrl` back link).
 * @returns The calculator URL with the design's query parameters.
 */
export function doseHref( title: string, url: string ): string {
	const recipe = String( title ?? '' );
	const oil = /\boils?\b|gumm|tincture|coconut|olive|mct/i.test( recipe ) && !/butter/i.test( recipe );
	const params = new URLSearchParams( {
		tab: 'thc',
		ft: oil ? 'oil' : 'butter',
		fat: '1',
		fatu: 'cup',
		from: recipe.slice( 0, 140 ),
		fromUrl: String( url ?? '' ),
	} );
	return `${ DOSE_CALCULATOR_PATH }?${ params.toString() }`;
}
