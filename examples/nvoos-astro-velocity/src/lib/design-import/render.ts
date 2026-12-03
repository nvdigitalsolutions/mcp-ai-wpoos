// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// render.ts — opt-in rendered capture (Proposal 098 Phase 2.1; Proposal 178
// Phase 3).
//
// JS-heavy sources yield near-empty static reads; this module renders the
// page and hands the post-JS DOM + a computed-style snapshot back to the
// analyzer. The client is loaded through createRequire at RUNTIME (esbuild
// cannot statically bundle it). The client is `playwright` in the unbundled
// dev loop and `playwright-core` in the production artifact; the browser is
// either local Chromium or a remote Kitesurf engine selected by
// NVOOS_RENDER_CDP_ENDPOINT. Every failure degrades to null — the tool falls
// back to the static read with an honest note. Gated by
// NVOOS_MCP_FETCH_RENDER=1.
// ---------------------------------------------------------------------------

import { withBrowser } from '../render/browser';

export interface RenderedCapture {
	/** Post-JS DOM — richer class vocabulary than the static HTML. */
	renderedHtml: string;
	/** Computed body styles expressed as a CSS block for the analyzer. */
	computedCss: string;
}

export async function renderDesignSource(url: string): Promise<RenderedCapture | null> {
	try {
		return await withBrowser(async (browser) => {
			const page = await browser.newPage();
			await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 15_000 });
			const renderedHtml = await page.content();
			const computedCss = await page.evaluate(() => {
				const style = getComputedStyle(document.body);
				return `body{font-family:${style.fontFamily};font-size:${style.fontSize};color:${style.color};background-color:${style.backgroundColor}}`;
			});
			return { renderedHtml, computedCss };
		});
	} catch {
		return null;
	}
}
