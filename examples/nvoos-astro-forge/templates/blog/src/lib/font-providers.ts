// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Font-provider allowlist — which named families the Astro Fonts
// API may resolve at build time.
//
// The Fonts API (Astro 6+) resolves a family through its provider during the
// build; a family the provider cannot serve is a build failure. A brand theme
// must never fail a build, so this module gates the provider: only families on
// this curated allowlist are handed to `fontProviders.google()` in
// astro.config.mjs. Everything else keeps the Google Fonts <link> path in
// webfonts.ts, exactly as before the Fonts API existed.
//
// The list is deterministic and committed on purpose: no network at build, no
// drift between dev and CI. Add a family only after confirming the provider
// resolves it:
//
//   curl -sI "https://fonts.googleapis.com/css2?family=<Family>&display=swap"
//
// A response of 200 means the face exists; 400 means it does not.
// ---------------------------------------------------------------------------

/** Families verified to exist on the Google Fonts provider. */
export const PROVIDER_FAMILIES: ReadonlySet<string> = new Set([
	'inter',
	'roboto',
	'open sans',
	'lato',
	'montserrat',
	'poppins',
	'source sans 3',
	'source serif 4',
	'work sans',
	'dm sans',
	'dm serif display',
	'manrope',
	'playfair display',
	'merriweather',
	'libre baskerville',
	// Verified 2026-12-04 (the ECA accent face). Cardo resolves at 400 and
	// 700 only, which is safe here: the scaffold gives an accent family just
	// the weight it actually wears, never the role ladder.
	'cardo',
	'cormorant garamond',
	'crimson pro',
	'eb garamond',
	'fira sans',
	'fira code',
	'jetbrains mono',
	'ibm plex sans',
	'ibm plex serif',
	'ibm plex mono',
	'nunito',
	'nunito sans',
	'raleway',
	'rubik',
	'karla',
	'public sans',
	'noto sans',
	'noto serif',
	'barlow',
	'archivo',
	'space grotesk',
	'space mono',
	'outfit',
	'figtree',
	// Verified 2026-12-04 (the ECA display face): Epilogue resolves at
	// 300-700, so the role ladder is fully served.
	'epilogue',
	'sora',
	'urbanist',
	'plus jakarta sans',
	'instrument serif',
	'bricolage grotesque',
]);

/** Whether the provider can resolve this family. Case-insensitive. */
export function isProviderFamily(family: string): boolean {
	return PROVIDER_FAMILIES.has(family.trim().toLowerCase());
}

/** The families the Fonts API should own. */
export function providerFonts(families: readonly string[]): string[] {
	return families.filter((family) => isProviderFamily(family));
}

/** The families that still need the Google Fonts <link>. */
export function linkFamilies(families: readonly string[]): string[] {
	return families.filter((family) => !isProviderFamily(family));
}

/** The CSS variable the Fonts API registers for a family. */
export function fontCssVariable(family: string): `--nv-font-${string}` {
	const slug = family
		.trim()
		.toLowerCase()
		.replace(/[^a-z0-9]+/g, '-')
		.replace(/^-+|-+$/g, '');
	return `--nv-font-${slug}`;
}
