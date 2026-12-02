#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview
 * NV oOS Demo Video — Install & First Chat
 *
 * The shortest path from an installed plugin to a working conversation:
 *   1. Plugins list — locate NV oOS and activate it if it is inactive
 *   2. Getting Started wizard — the first-run checklist
 *   3. Create a page carrying the chat shortcode
 *   4. Open the page and send the first message
 *
 * The plugin-directory search screen is deliberately not recorded: it needs
 * wordpress.org reachability, which is not guaranteed inside the demo stack.
 * The narration covers that step while the installed-plugin row is on screen.
 *
 * Usage:   node bin/capture-demo-video-install.js
 * Prereq:  docker compose up -d && bash bin/capture-demo-videos.sh (setup)
 *          An AI provider key must be configured for the chat scene.
 * Output:  docs/videos/base/install-first-chat.webm
 */

const { chromium } = require('playwright');
const path = require('path');
const fs = require('fs');
const { WPAdmin } = require('./video-helpers/wp-admin');
const { VIDEO_CONFIG, PAUSE, resolveOutputDir, finalizeVideo } = require('./video-helpers/video-utils');
const { SELECTORS, findElement, tryClick } = require('./utils/video-selectors');
const { injectCursor, glideCursorTo, removeCursor } = require('./video-helpers/cursor-utils');
const { showIntroCard, showOutroCard } = require('./video-helpers/card-utils');
const { showChapter, showOverlay } = require('./video-helpers/annotation-utils');

// ── Configuration ─────────────────────────────────────────────

const OUT_DIR = resolveOutputDir(__dirname, 'base');
const VIDEO_FILE = 'install-first-chat';
const CHAT_PAGE_SLUG = 'ai-chat-demo-first';
const FIRST_MESSAGE = 'Hello! What can you help me with?';
const PLUGIN_ROW = 'tr[data-slug="mcp-ai-wpoos"]';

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
 * Find an existing chat page by slug, creating it when missing.
 *
 * Keeps repeated runs from piling up duplicate pages.
 *
 * @param {WPAdmin} admin
 * @param {import('playwright').Page} page
 * @returns {Promise<number>} Page ID.
 */
async function ensureChatPage(admin, page) {
	const nonce = await admin.getRestNonce();
	const searchResp = await page.request.get(
		`${VIDEO_CONFIG.baseUrl}/wp-json/wp/v2/pages?slug=${CHAT_PAGE_SLUG}&per_page=1`,
		{ headers: { 'X-WP-Nonce': nonce } }
	);

	if (searchResp.status() === 200) {
		const pages = await searchResp.json();
		if (pages.length > 0) {
			return pages[0].id;
		}
	}

	return admin.createTestPage('AI Chat', '[mcp_ai_chat allow_guests="true"]', CHAT_PAGE_SLUG);
}

/**
 * Type and send a message in the front-end chat UI.
 *
 * @param {import('playwright').Page} page
 * @param {string} message
 * @returns {Promise<boolean>} True when the message was submitted.
 */
async function sendChatMessage(page, message) {
	const input = await findElement(page, SELECTORS.chat.input);
	if (!input) {
		return false;
	}

	await input.click();
	await page.waitForTimeout(200);
	await input.fill('');
	await input.fill(message);
	await page.waitForTimeout(400);

	const sent = await tryClick(page, SELECTORS.chat.sendButton);
	if (!sent) {
		await input.press('Enter');
	}

	return true;
}

/**
 * Wait for an assistant reply and for its text to stop streaming.
 *
 * @param {import('playwright').Page} page
 * @param {number} [timeoutMs=25000]
 * @returns {Promise<boolean>} True when a reply element was found.
 */
async function waitForChatResponse(page, timeoutMs = 25000) {
	const startTime = Date.now();
	let responseEl = null;

	while (Date.now() - startTime < timeoutMs) {
		responseEl = await findElement(page, SELECTORS.chat.response);
		if (responseEl) {
			break;
		}
		await page.waitForTimeout(500);
	}

	if (!responseEl) {
		return false;
	}

	let previousText = '';
	let stableChecks = 0;

	while (stableChecks < 3 && Date.now() - startTime < timeoutMs + 15000) {
		await page.waitForTimeout(1500);
		try {
			const currentText = await responseEl.textContent();
			if (currentText === previousText) {
				stableChecks++;
			} else {
				stableChecks = 0;
				previousText = currentText;
			}
		} catch {
			responseEl = await findElement(page, SELECTORS.chat.response);
			if (!responseEl) {
				break;
			}
		}
	}

	return true;
}

// ── Main ──────────────────────────────────────────────────────

(async () => {
	console.log('🎬 Starting video capture: Install & First Chat\n');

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
			title: 'Install & First Chat',
			subtitle: 'From a fresh install to your first AI reply',
			icon: 'site',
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
		// 2. Chapter: Install & Activate
		// ═══════════════════════════════════════════════════════
		await showChapter(page, {
			title: '1 — Install & Activate',
			description: 'Find NV oOS in the Plugins list',
			duration: 2200,
		});

		console.log('  ▶ Open the Plugins list');
		await page.goto(`${VIDEO_CONFIG.adminUrl}/plugins.php`, {
			waitUntil: 'domcontentloaded',
			timeout: 30000,
		});
		await page.waitForTimeout(PAUSE.LONG);

		const pluginRow = await page.$(PLUGIN_ROW);
		if (pluginRow) {
			await pluginRow.scrollIntoViewIfNeeded().catch(() => {});
			await glideCursorTo(page, PLUGIN_ROW, 600);
			await page.waitForTimeout(PAUSE.LONG);

			const versionText = await page
				.$eval(`${PLUGIN_ROW} .plugin-version-author-uri`, (el) => el.textContent.trim())
				.catch(() => '');
			console.log(`    ✅ Plugin row found${versionText ? ` — ${versionText}` : ''}`);
		} else {
			console.log('    ⚠️  Plugin row not found — activation state unknown');
		}

		// Activate only when the row is present and inactive.
		const activateLink = await page.$(
			`${PLUGIN_ROW}.inactive .activate a, ${PLUGIN_ROW} .activate a`
		);
		if (activateLink) {
			console.log('  ▶ Activating plugin');
			await tryClick(page, [`${PLUGIN_ROW}.inactive .activate a`, `${PLUGIN_ROW} .activate a`]);
			await page.waitForTimeout(PAUSE.LONG * 2);
			console.log('    ✅ Activated');
		} else {
			console.log('    ✅ Already active');
		}
		await page.waitForTimeout(PAUSE.MEDIUM);

		// ═══════════════════════════════════════════════════════
		// 3. Chapter: First-Run Setup
		// ═══════════════════════════════════════════════════════
		await showChapter(page, {
			title: '2 — First-Run Setup',
			description: 'The Getting Started checklist',
			duration: 2200,
		});

		console.log('  ▶ Open the Getting Started wizard');
		await admin.goToAdminPage('wp-mcp-ai-getting-started');
		await page.waitForTimeout(PAUSE.LONG);

		await page.evaluate(async () => {
			const scrollHeight = document.body.scrollHeight;
			const step = Math.max(1, Math.floor(scrollHeight / 8));
			for (let i = 0; i <= scrollHeight; i += step) {
				window.scrollTo(0, i);
				await new Promise((resolve) => setTimeout(resolve, 180));
			}
		});
		await page.waitForTimeout(PAUSE.MEDIUM);
		await page.evaluate(() => window.scrollTo(0, 0));
		await page.waitForTimeout(PAUSE.MEDIUM);

		// ═══════════════════════════════════════════════════════
		// 4. Chapter: Put Chat on a Page
		// ═══════════════════════════════════════════════════════
		await showChapter(page, {
			title: '3 — Put Chat on a Page',
			description: 'One shortcode is all it takes',
			duration: 2200,
		});

		console.log('  ▶ Ensure the chat page exists');
		const chatPageId = await ensureChatPage(admin, page);
		console.log(`    ✅ Chat page ready (ID: ${chatPageId})`);

		await page.goto(`${VIDEO_CONFIG.adminUrl}/edit.php?post_type=page`, {
			waitUntil: 'domcontentloaded',
			timeout: 30000,
		});
		await page.waitForTimeout(PAUSE.LONG);

		// ═══════════════════════════════════════════════════════
		// 5. Chapter: First Message
		// ═══════════════════════════════════════════════════════
		await showChapter(page, {
			title: '4 — Send Your First Message',
			description: 'The assistant answers on the front end',
			duration: 2200,
		});

		console.log('  ▶ Open the chat page');
		await page.goto(`${VIDEO_CONFIG.baseUrl}/?page_id=${chatPageId}`, {
			waitUntil: 'networkidle',
			timeout: 30000,
		});
		await page.waitForTimeout(PAUSE.LONG);

		await page.evaluate(async () => {
			const scrollHeight = document.body.scrollHeight;
			const step = Math.max(1, Math.floor(scrollHeight / 6));
			for (let i = 0; i <= scrollHeight; i += step) {
				window.scrollTo(0, i);
				await new Promise((resolve) => setTimeout(resolve, 150));
			}
		});
		await page.waitForTimeout(PAUSE.MEDIUM);

		const inputPresent = await findElement(page, SELECTORS.chat.input);
		if (!inputPresent) {
			console.log('    ⚠️  Chat input not found — shortcode may not have rendered');
			await showOverlay(
				page,
				captionBox('The chat shortcode renders here once the page is published.'),
				3500
			);
		} else {
			console.log(`  ▶ Sending: "${FIRST_MESSAGE}"`);
			await sendChatMessage(page, FIRST_MESSAGE);
			await page.waitForTimeout(800);

			const gotResponse = await waitForChatResponse(page, 25000);
			console.log(`    ${gotResponse ? '✅' : '⚠️'} Response ${gotResponse ? 'received' : 'not detected'}`);

			if (!gotResponse) {
				await showOverlay(
					page,
					captionBox('No reply yet — an AI provider key is required. See video 2.'),
					4000
				);
			}
		}

		await page.waitForTimeout(PAUSE.LONG);

		// ═══════════════════════════════════════════════════════
		// 6. Outro Card
		// ═══════════════════════════════════════════════════════
		await showOutroCard(page, {
			title: 'That Is the Whole Install Path',
			subtitle: 'Activate, run the wizard, drop in the shortcode.',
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
