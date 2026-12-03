// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Render settle adapter (Proposal 178, Phase 2).
 *
 * Chromium keeps its existing `networkidle0` wait inside `page.goto`, so this
 * module is a no-op for that backend. Kitesurf has no meaningful
 * `networkidle`; it exposes engine-native settle signals instead:
 *
 *   - Kitesurf.hasPendingCriticalResources — are critical resources pending?
 *   - Kitesurf.getPageState.seq            — DOM mutation sequence
 *
 * A page is settled when no critical resource is pending and the mutation
 * sequence has been stable for a quiet window (default 500 ms, matching the
 * industry-standard network-idle window). Critical-resource and DOM signals
 * cannot see bare timers, so the quiet window is what lets short post-load
 * scripts run before capture. A timeout is reported honestly
 * (`degraded: true`) and does not throw; the caller may still capture.
 */

import { createCdpSession } from './cdp-session.js';

/**
 * Settle a page.
 *
 * @param {Object} page     Puppeteer page.
 * @param {string} backend  Selected backend (`chromium` or `kitesurf`).
 * @param {Object} [options] Options.
 * @param {number} [options.timeoutMs] Wall-clock budget.
 * @param {number} [options.pollMs]    Poll interval.
 * @param {number} [options.quietMs]   Required quiet window.
 * @return {Promise<{strategy: string, ms: number, degraded: boolean}>} Result.
 */
export async function settlePage(
	page,
	backend,
	{
		timeoutMs = 30000,
		pollMs = 100,
		quietMs = Number(process.env.KITESURF_SETTLE_QUIET_MS || 500),
	} = {}
) {
	if (backend !== 'kitesurf') {
		// Chromium already waited in page.goto({ waitUntil: 'networkidle0' }).
		return { strategy: 'networkidle', ms: 0, degraded: false };
	}

	const quietBudget = Number.isFinite(quietMs) && quietMs >= 0 ? quietMs : 500;
	const started = Date.now();
	let client;

	try {
		client = await createCdpSession(page);
	} catch {
		return { strategy: 'kitesurf-unavailable', ms: Date.now() - started, degraded: true };
	}

	let lastSeq = null;
	let lastPending = null;
	let lastChangeAt = started;
	let stable = 0;
	let unavailable = false;

	while (Date.now() - started < timeoutMs) {
		let pending = false;
		let seq = 0;

		try {
			const pendingResult = await client.send('Kitesurf.hasPendingCriticalResources', {});
			pending = pendingFrom(pendingResult);
			const state = await client.send('Kitesurf.getPageState', {});
			seq = state && typeof state.seq === 'number' ? state.seq : 0;
		} catch {
			unavailable = true;
			break;
		}

		const now = Date.now();

		if (pending !== lastPending) {
			lastPending = pending;
			lastChangeAt = now;
		}

		if (seq === lastSeq) {
			stable += 1;
		} else {
			lastSeq = seq;
			stable = 0;
			lastChangeAt = now;
		}

		if (!pending && stable >= 2 && now - lastChangeAt >= quietBudget) {
			return {
				strategy: 'kitesurf-critical-resources',
				ms: now - started,
				degraded: false,
			};
		}

		await sleep(pollMs);
	}

	return {
		strategy: unavailable ? 'kitesurf-unavailable' : 'kitesurf-timeout',
		ms: Date.now() - started,
		degraded: true,
	};
}

/**
 * Normalize the two result shapes the protocol allows.
 *
 * @param {*} result CDP result.
 * @return {boolean} Whether a critical resource is pending.
 */
function pendingFrom(result) {
	if (!result || typeof result !== 'object') {
		return false;
	}
	if (typeof result.pending === 'boolean') {
		return result.pending;
	}
	if (result.byTarget && typeof result.byTarget === 'object') {
		return Object.values(result.byTarget).some(
			(value) => value && value.pending === true
		);
	}
	return false;
}

/**
 * Sleep.
 *
 * @param {number} ms Milliseconds.
 * @return {Promise<void>} Promise.
 */
function sleep(ms) {
	return new Promise((resolve) => setTimeout(resolve, ms));
}
