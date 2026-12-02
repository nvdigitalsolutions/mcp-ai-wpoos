#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview
 * NV oOS Demo Video — Update Safely
 *
 * Video 4 of the five-part getting-started series.
 *
 * Demonstrates:
 *   1. The current settings state — General and AI Providers tabs
 *   2. The Plugins list, where a pending update would appear
 *   3. The same settings after the update, still intact
 *
 * Nothing is actually upgraded unless the fixture has a pending update and
 * DEMO_CLICK_UPDATE=true. The demo fixture usually carries no update, so the
 * normal path is a caption in place of the click — the narration covers what
 * the viewer would see on a site that is due for one.
 *
 * Usage:   node bin/capture-demo-video-update.js
 * Prereq:  docker compose up -d && bash bin/capture-demo-videos.sh (setup)
 *          Optional: DEMO_CLICK_UPDATE=true when an update is pending.
 * Output:  docs/videos/base/update-plugin-safely.webm
 */

const { chromium } = require('playwright');
const path = require('path');
const fs = require('fs');
const { WPAdmin } = require('./video-helpers/wp-admin');
const { VIDEO_CONFIG, PAUSE, resolveOutputDir, finalizeVideo } = require('./video-helpers/video-utils');
const { findElement } = require('./utils/video-selectors');
const { injectCursor, glideCursorTo, removeCursor } = require('./video-helpers/cursor-utils');
const { showIntroCard, showOutroCard } = require('./video-helpers/card-utils');
const { showChapter, showOverlay } = require('./video-helpers/annotation-utils');

// ── Configuration ─────────────────────────────────────────────

const OUT_DIR = resolveOutputDir(__dirname, 'base');
const VIDEO_FILE = 'update-plugin-safely';
const PLUGIN_ROW = 'tr[data-slug="mcp-ai-wpoos"]';

const UPDATE_LINK_SELECTORS = [
	'tr[data-slug="mcp-ai-wpoos"] .update-link',
	'tr[data-slug="mcp-ai-wpoos-pro"] .update-link',
	'#the-list a[href*="action=upgrade-plugin"]',
];

fs.mkdirSync(OUT_DIR, { recursive: true });

// ── Helpers ───────────────────────────────────────────────────

/**
 * Render a lower-third caption for narration that has no matching UI action.
 *
 * @param {string} text - Already-escaped HTML.
 * @returns {string}
 */
function captionBox(text) {
	return (
		'<div style="position:fixed;inset:auto 0 8% 0;margin:0 auto;max-width:900px;' +
		'padding:18px 26px;background:rgba(15,12,41,0.92);color:#fff;border-radius:12px;' +
		"font:600 22px/1.4 -apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;" +
		'text-align:center;z-index:999998">' +
		text +
		'</div>'
	);
}

/**
 * Scroll slowly to the bottom of the page and back to the top.
 *
 * The return to the top keeps the tab header visible for the next scene.
 *
 * @param {import('playwright').Page} page
 * @param {number} [steps=8]
 * @param {number} [stepDelay=180]
 * @returns {Promise<void>}
 */
async function scrollThrough(page, steps = 8, stepDelay = 180) {
	await page.evaluate(async ({ steps, stepDelay }) => {
		const scrollHeight = document.body.scrollHeight;
		const step = Math.max(1, Math.floor(scrollHeight / steps));
		for (let i = 0; i <= scrollHeight; i += step) {
			window.scrollTo(0, i);
			await new Promise((resolve) => setTimeout(resolve, stepDelay));
		}
	}, { steps, stepDelay });
	await page.waitForTimeout(PAUSE.MEDIUM);
	await page.evaluate(() => window.scrollTo(0, 0));
	await page.waitForTimeout(PAUSE.MEDIUM);
}

/**
 * Open a settings tab and read it top to bottom.
 *
 * @param {WPAdmin} admin
 * @param {import('playwright').Page} page
 * @param {string} tab
 * @param {string} label
 * @returns {Promise<void>}
 */
async function visitTab(admin, page, tab, label) {
	console.log(`  ▶ ${label}`);
	await admin.goToAdminPage('wp-mcp-ai-dashboard', { tab });
	await page.waitForTimeout(PAUSE.LONG);
	await injectCursor(page);
	await scrollThrough(page, 8);
}

// ── Main ──────────────────────────────────────────────────────

(async () => {
	console.log('🎬 Starting video capture: Update Safely\n');

	const browser = await chromium.launch({ headless: true });
	const context = await browser.newContext({
		viewport: VIDEO_CONFIG.viewport,
		recordVideo: { dir: OUT_DIR, size: VIDEO_CONFIG.size },
	});

	const page = await context.newPage();
	const admin = new WPAdmin(page);

	try {
		// ═══════════════════════════════════════════════════════
		// 0. Intro Card
		// ═══════════════════════════════════════════════════════
		await showIntroCard(page, {
			title: 'Update NV oOS Safely',
			subtitle: 'Back up, update, verify — without losing settings',
			icon: 'dashboard',
			duration: 3000,
		});

		// ═══════════════════════════════════════════════════════
		// 1. Login
		// ═══════════════════════════════════════════════════════
		console.log('  ▶ Login');
		await admin.login();
		await injectCursor(page);
		await page.waitForTimeout(PAUSE.SHORT);

		// ═══════════════════════════════════════════════════════
		// 2. Chapter: Capture the current state
		// ═══════════════════════════════════════════════════════
		await showChapter(page, {
			title: '1 — Capture the current state',
			description: 'Note what must survive the update',
			duration: 2200,
		});

		await visitTab(admin, page, 'general', 'General settings — before');
		await visitTab(admin, page, 'providers', 'AI Providers — the state that must survive');

		// ═══════════════════════════════════════════════════════
		// 3. Chapter: Run the update
		// ═══════════════════════════════════════════════════════
		await showChapter(page, {
			title: '2 — Run the update',
			description: 'The Plugins list is where a pending version shows up',
			duration: 2200,
		});

		console.log('  ▶ Open the Plugins list');
		await page.goto(`${VIDEO_CONFIG.adminUrl}/plugins.php`, {
			waitUntil: 'domcontentloaded',
			timeout: 30000,
		});
		await page.waitForTimeout(PAUSE.LONG);
		await injectCursor(page);

		const pluginRow = await page.$(PLUGIN_ROW);
		if (pluginRow) {
			await pluginRow.scrollIntoViewIfNeeded().catch(() => {});
			await glideCursorTo(page, PLUGIN_ROW, 700);
			await page.waitForTimeout(PAUSE.LONG);
			console.log('    ✅ Plugin row found');
		} else {
			console.log('    ⚠️  Plugin row not found — update state unknown');
		}

		const updateLink = await findElement(page, UPDATE_LINK_SELECTORS);

		if (updateLink && process.env.DEMO_CLICK_UPDATE === 'true') {
			console.log('  ▶ Update link found — clicking (DEMO_CLICK_UPDATE=true)');
			await updateLink.click().catch(() => {});
			await page.waitForTimeout(8000);
			console.log('    ✅ Update triggered');
		} else {
			if (updateLink) {
				console.log('    — Update link present; click skipped (DEMO_CLICK_UPDATE is not true)');
			} else {
				console.log('    — No update link — the fixture is already current');
			}
			await showOverlay(
				page,
				captionBox(
					'When a new version is available, &#39;update now&#39; appears here.'
				),
				4000
			);
		}

		// ═══════════════════════════════════════════════════════
		// 4. Chapter: Verify nothing broke
		// ═══════════════════════════════════════════════════════
		await showChapter(page, {
			title: '3 — Verify nothing broke',
			description: 'The same three screens, after the update',
			duration: 2200,
		});

		await visitTab(admin, page, 'general', 'General settings — after');
		await visitTab(admin, page, 'providers', 'AI Providers — still configured');
		await visitTab(admin, page, 'tools', 'Tools — access unchanged');

		// ═══════════════════════════════════════════════════════
		// 5. Outro Card
		// ═══════════════════════════════════════════════════════
		await showOutroCard(page, {
			title: 'Update With Confidence',
			subtitle: 'Back up, update, verify.',
			duration: 3000,
		});

		console.log(`\n✅ Video captured: ${path.join(OUT_DIR, VIDEO_FILE + '.webm')}\n`);
	} catch (error) {
		console.error(`\n❌ Error during video capture: ${error.message}`);
		console.error(error.stack);
	} finally {
		await removeCursor(page);
		await finalizeVideo(page, context, OUT_DIR, VIDEO_FILE);
		await browser.close();
	}
})();
