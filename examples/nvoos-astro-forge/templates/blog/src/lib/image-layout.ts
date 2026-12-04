// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Responsive-image prop selection for the template's SmartImage.
//
// Astro's `layout` prop derives `widths` from the rendered box, while the
// legacy path passes an explicit three-step width ladder. The two are kept
// behind one pure function so the default output stays byte-identical (the
// band geometry pixel gates) and a caller opts into `layout` deliberately.
//
// `priority` is the LCP hint (web.dev): eager + high fetch priority. It is
// additive to `eager` so existing callers keep their behaviour.
// ---------------------------------------------------------------------------

/** The legacy width ladder — the default for every band image. */
export const DEFAULT_WIDTHS = [480, 768, 1200] as const;

export type ResponsiveLayout = 'constrained' | 'fixed' | 'full-width';

export interface ImageSizeOptions {
	/** Astro `layout`; absent keeps the explicit width ladder. */
	layout?: ResponsiveLayout;
	/** Override the width ladder for the legacy path. */
	widths?: readonly number[];
}

export type ImageSizeProps =
	| { layout: ResponsiveLayout }
	| { widths: number[] };

/** The sizing props for `<Image>`: layout wins, otherwise the width ladder. */
export function imageSizeProps(options: ImageSizeOptions = {}): ImageSizeProps {
	if (options.layout) {
		return { layout: options.layout };
	}
	return { widths: [...(options.widths ?? DEFAULT_WIDTHS)] };
}

export interface ImageLoadingProps {
	loading: 'eager' | 'lazy';
	fetchpriority: 'high' | 'auto';
}

/** Eager/high when the caller marks the image urgent (LCP). */
export function imageLoadingProps(eager = false, priority = false): ImageLoadingProps {
	const urgent = eager || priority;
	return {
		loading: urgent ? 'eager' : 'lazy',
		fetchpriority: urgent ? 'high' : 'auto',
	};
}
