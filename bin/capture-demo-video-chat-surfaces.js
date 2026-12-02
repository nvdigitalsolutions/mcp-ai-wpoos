#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview
 * NV oOS Demo Video — Chat Surfaces
 *
 * Video 5 of the five-part getting-started series.
 *
 * Demonstrates:
 *   1. A public page carrying the chat shortcode with guest access
 *   2. What a visitor sees on that page
 *   3. The members-only variant of the same shortcode
 *   4. Elementor's chat widget, when Elementor is active (best effort)
 *
 * The Elementor scene never fails the script: when the editor is not present
 * the capture logs it and moves on, so the same script runs on a stack without
 * Elementor installed.
 *
 * Usage:   node bin/capture-demo-video-chat-surfaces.js
 * Prereq:  docker compose up -d && bash bin/capture-demo-videos.sh (setup)
 *          Optional: Elementor active for the widget scene.
 * Output:  docs/videos/base/chat-surfaces.webm
 */

const { chromium } = require('playwright');
const path = require('path');
const fs = require('fs');
const { WPAdmin } = require('./video-helpers/wp-admin');
const { VIDEO_CONFIG, PAUSE, resolveOutputDir, finalizeVideo } = require('./video-helpers/video-utils');
const { SELECTORS, findElement } = require('./utils/video-selectors');
const { injectCursor, glideCursorTo, removeCursor } = require('./video-helpers/cursor-utils');
const { showIntroCard, showOutroCard } = require('./video-helpers/card-utils');
const { showChapter, showOverlay } = require('./video-helpers/annotation-utils');

// ── Configuration ─────────────────────────────────────────────

const OUT_DIR = resolveOutputDir(__dirname, 'base');
const VIDEO_FILE = 'chat-surfaces';

const GUEST_SHORTCODE = '[mcp_ai_chat allow_guests="true"]';
const MEMBERS_SHORTCODE = '[mcp_ai_chat]';

fs.mkdirSync(OUT_DIR, { recursive: true });

// ── Helpers ───────────────────────────────────────────────────

/**
 * Escape HTML special characters for safe insertion into an overlay.
 *
 * @param {string} str
 * @returns {string}
 */
function escapeHtml(str) {
	return str
		.replace(/&/g, '&amp;')
		.replace(/</g, '&lt;')
		.replace(/>/g, '&gt;')
		.replace(/"/g, '&quot;')
		.replace(/'/g, '&#039;');
}

/**
 * Build the lower-third card comparing the two shortcode forms.
 *
 * @returns {string} Escaped HTML.
 */
function shortcodeComparison() {
	const row = (code, note) =>
		'<div style="display:flex;align-items:center;justify-content:space-between;gap:24px;' +
		'padding:12px 0;border-top:1px solid rgba(255,255,255,0.12);">' +
		'<code style="font:600 20px/1.4 ui-monospace,SFMono-Regular,Menlo,monospace;' +
		'color:#a78bfa;white-space:nowrap;">' +
		escapeHtml(code) +
		'</code>' +
		'<span style="font:500 18px/1.4 -apple-system,BlinkMacSystemFont,\'Segoe UI\',sans-serif;' +
		'color:rgba(255,255,255,0.78);text-align:right;">' +
		escapeHtml(note) +
		'</span>' +
		'</div>';

	return (
		'<div style="position:fixed;inset:auto 0 8% 0;margin:0 auto;max-width:860px;' +
		'padding:20px 28px;background:rgba(15,12,41,0.94);color:#fff;border-radius:12px;' +
		'z-index:999998;">' +
		'<div style="font:700 15px/1.3 -apple-system,BlinkMacSystemFont,\'Segoe UI\',sans-serif;' +
		'letter-spacing:0.08em;text-transform:uppercase;color:rgba(255,255,255,0.55);' +
		'margin-bottom:6px;">Two ways to call the same chat</div>' +
		row(GUEST_SHORTCODE, 'guests allowed') +
		row(MEMBERS_SHORTCODE, 'signed-in users only') +
		'</div>'
	);
}

/**
 * Locate a login prompt that is not the admin-bar logout link.
 *
 * On a guest-facing page the chat should not ask anyone to sign in. The
 * selector registry's last fallback (`a[href*="wp-login"]`) also matches the
 * WordPress admin bar while the recording session is logged in, so elements
 * inside #wpadminbar are ignored here.
 *
 * @param {import('playwright').Page} page
 * @returns {Promise<import('playwright').ElementHandle|null>}
 */
async function findChatLoginPrompt(page) {
	for (const sel of SELECTORS.chat.loginPrompt) {
		const handles = await page.$$(sel);
		for (const handle of handles) {
			const isAdminBar = await handle
				.evaluate((el) => Boolean(el.closest('#wpadminbar')))
				.catch(() => false);
			if (!isAdminBar) {
				return handle;
			}
		}
	}
	return null;
}

/**
 * Scroll slowly through the page, then return to the top.
 *
 * @param {import('playwright').Page} page
 * @param {number} [steps=6]
 * @param {number} [stepDelay=150]
 * @returns {Promise<void>}
 */
async function scrollThrough(page, steps = 6, stepDelay = 150) {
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

// ── Main ──────────────────────────────────────────────────────

(async () => {
	console.log('🎬 Starting video capture: Chat Surfaces\n');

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
			title: 'Put Chat Where Your Users Are',
			subtitle: 'Shortcode, guest access, and the Elementor widget',
			icon: 'chat',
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
		// 2. Chapter: One shortcode, one page
		// ═══════════════════════════════════════════════════════
		await showChapter(page, {
			title: '1 — One shortcode, one page',
			description: 'The same chat, dropped into any page',
			duration: 2200,
		});

		console.log('  ▶ Create the public chat page');
		const pageId = await admin.createTestPage(
			'AI Chat',
			GUEST_SHORTCODE,
			'ai-chat-surfaces'
		);
		console.log(`    ✅ Page created (ID: ${pageId})`);

		await page.goto(`${VIDEO_CONFIG.adminUrl}/edit.php?post_type=page`, {
			waitUntil: 'domcontentloaded',
			timeout: 30000,
		});
		await page.waitForTimeout(PAUSE.LONG);
		await injectCursor(page);

		const pageRow = `#post-${pageId}`;
		if (await page.$(pageRow)) {
			await page.locator(pageRow).scrollIntoViewIfNeeded().catch(() => {});
			await glideCursorTo(page, pageRow, 700);
			console.log('    ✅ Page row highlighted');
		} else {
			console.log('    — Page row not found in the list');
		}
		await page.waitForTimeout(PAUSE.MEDIUM);

		// ═══════════════════════════════════════════════════════
		// 3. Chapter: What a visitor sees
		// ═══════════════════════════════════════════════════════
		await showChapter(page, {
			title: '2 — What a visitor sees',
			description: 'Guest access with no login',
			duration: 2200,
		});

		console.log('  ▶ Open the public page');
		await page.goto(`${VIDEO_CONFIG.baseUrl}/?page_id=${pageId}`, {
			waitUntil: 'networkidle',
			timeout: 30000,
		});
		await page.waitForTimeout(PAUSE.LONG);
		await injectCursor(page);
		await scrollThrough(page, 6, 150);

		const guestBadge = await findElement(page, SELECTORS.chat.guestBadge);
		console.log(`    ${guestBadge ? '✅' : '—'} Guest badge ${guestBadge ? 'visible' : 'not found'}`);

		const loginPrompt = await findChatLoginPrompt(page);
		if (loginPrompt) {
			console.log('    ⚠️  Login prompt found on a guest page — it should not be there');
		} else {
			console.log('    ✅ No login prompt on the guest page');
		}

		// ═══════════════════════════════════════════════════════
		// 4. Chapter: Members-only variant
		// ═══════════════════════════════════════════════════════
		await showChapter(page, {
			title: '3 — Members-only variant',
			description: 'One attribute changes who gets in',
			duration: 2200,
		});

		console.log('  ▶ Create the members-only page');
		const membersId = await admin.createTestPage(
			'AI Chat (Members)',
			MEMBERS_SHORTCODE,
			'ai-chat-surfaces-members'
		);
		console.log(`    ✅ Members page created (ID: ${membersId})`);

		await page.goto(`${VIDEO_CONFIG.adminUrl}/post.php?post=${membersId}&action=edit`, {
			waitUntil: 'domcontentloaded',
			timeout: 30000,
		});
		await page.waitForTimeout(5000);

		const shortcodeBlock = await page.$('.wp-block-shortcode, [data-type="core/shortcode"]');
		console.log(
			`    ${shortcodeBlock ? '✅' : '—'} Shortcode block ${
				shortcodeBlock ? 'visible in the editor' : 'not found — showing the comparison anyway'
			}`
		);

		await showOverlay(page, shortcodeComparison(), 4000);

		// ═══════════════════════════════════════════════════════
		// 5. Elementor widget (best effort)
		// ═══════════════════════════════════════════════════════
		console.log('  ▶ Elementor widget (best effort)');
		try {
			await page.goto(`${VIDEO_CONFIG.adminUrl}/post.php?post=${pageId}&action=elementor`, {
				waitUntil: 'domcontentloaded',
				timeout: 30000,
			});

			const panel = await page
				.waitForSelector('#elementor-panel, .elementor-editor-active', { timeout: 10000 })
				.catch(() => null);

			if (panel) {
				await page.waitForTimeout(PAUSE.LONG);
				await injectCursor(page);

				const searchField = await page.$('#elementor-panel-elements-search-input');
				if (searchField) {
					await searchField.click().catch(() => {});
					await page.waitForTimeout(PAUSE.SHORT);
					await glideCursorTo(page, '#elementor-panel-elements-search-input', 700);
					await page.waitForTimeout(PAUSE.MEDIUM);
					console.log('    ✅ Elementor widget panel open');
				} else {
					console.log('    — Widget search field not found — panel shown as-is');
				}
			} else {
				console.log('    — Elementor editor not detected — skipping (Elementor may not be active)');
			}
		} catch (error) {
			console.log(`    — Elementor step skipped: ${error.message}`);
		}

		// ═══════════════════════════════════════════════════════
		// 6. Outro Card
		// ═══════════════════════════════════════════════════════
		await showOutroCard(page, {
			title: 'Pick the Right Surface',
			subtitle: 'Guests, members, or a page builder widget.',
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
