// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Band-by-band comparison of two rendered pages (the design vs a
// forged build), hydrated — for a SPA design whose bands are client-rendered
// the raw HTML shows only a shell, so a browser pass is required.
//
//   node scripts/band-compare.mjs <designUrl> <forgeUrl> [outDir]
//
// Writes <outDir>/<label>-full.png (full-page screenshot, both pages) and
// <outDir>/<label>-bands.json (every <section> after hydration: class, id,
// heading, eyebrow, height) and prints a one-row-per-band table so the gaps
// are a work list.
// ---------------------------------------------------------------------------
import { chromium } from 'playwright';
import { mkdir, writeFile } from 'node:fs/promises';

const designUrl = process.argv[2] ?? 'https://nugl.com/';
const forgeUrl = process.argv[3] ?? 'https://nodejs-1695560-6832307.cloudwaysnodeapps.com/';
const outDir = process.argv[4] || '.tmp-bands';

await mkdir(outDir, { recursive: true });
const browser = await chromium.launch();

async function inspect(label, url) {
	const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
	const page = await context.newPage();
	await page.goto(url, { waitUntil: 'networkidle', timeout: 60000 }).catch(() => {});
	// Give a SPA time to hydrate and lazy bands to mount.
	await page.waitForTimeout(3000);
	await page.evaluate(async () => {
		for (let y = 0; y < document.body.scrollHeight; y += 700) {
			window.scrollTo(0, y);
			await new Promise((r) => setTimeout(r, 120));
		}
		window.scrollTo(0, 0);
	});
	await page.waitForTimeout(800);

	const bands = await page.evaluate(() => {
		const out = [];
		for (const el of document.querySelectorAll('section')) {
			const rect = el.getBoundingClientRect();
			const h = el.querySelector('h1,h2,h3');
			const eb = el.querySelector('.eyebrow, [class*="eyebrow"]');
			out.push({
				cls: (el.getAttribute('class') || '').trim(),
				id: el.id || '',
				h: h ? (h.textContent || '').trim().slice(0, 70) : '',
				eb: eb ? (eb.textContent || '').trim().slice(0, 50) : '',
				height: Math.round(rect.height),
			});
		}
		return out;
	});

	await page.screenshot({ path: `${outDir}/${label}-full.png`, fullPage: true });
	await writeFile(`${outDir}/${label}-bands.json`, JSON.stringify(bands, null, 2), 'utf8');
	console.log(`\n=== ${label} (${bands.length} sections) ===`);
	bands.forEach((b, i) => console.log(`${i + 1}. [${b.id || b.cls.split(' ')[0]}] h="${b.h}" eb="${b.eb}" h=${b.height}`));
	await context.close();
}

await inspect('design', designUrl);
await inspect('forge', forgeUrl);
await browser.close();
