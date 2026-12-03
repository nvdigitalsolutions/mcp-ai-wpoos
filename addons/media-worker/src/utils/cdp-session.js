// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Shared CDP session helper (Proposal 178, Phases 2–3).
 *
 * Puppeteer exposes `page.createCDPSession()`; older versions only expose it
 * on the target. Support both without duplicating the fallback in every
 * module.
 */

/**
 * Create a CDP session for a page.
 *
 * @param {Object} page Puppeteer page.
 * @return {Promise<Object>} CDP session.
 */
export async function createCdpSession(page) {
	if (page && typeof page.createCDPSession === 'function') {
		return page.createCDPSession();
	}
	if (page && typeof page.target === 'function') {
		const target = page.target();
		if (target && typeof target.createCDPSession === 'function') {
			return target.createCDPSession();
		}
	}
	throw new Error('the page does not support a CDP session');
}
