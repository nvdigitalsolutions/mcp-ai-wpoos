// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Engine-level egress allowlist (Proposal 178, Phase 2).
 *
 * The application-layer SSRF guard (`safe-url.js`) runs before navigation.
 * This module adds the second layer the OWASP document-rendering guidance
 * asks for: the engine itself refuses requests outside the target host and
 * the explicitly configured asset hosts.
 *
 * Fail closed. A rejected or failed filter aborts the render.
 */

import { createCdpSession } from './cdp-session.js';

/**
 * Build the allowlist from the target URL plus configured asset hosts.
 *
 * @param {string|undefined} url        Target URL (http/https) or undefined for HTML.
 * @param {string}           [configured] Comma-separated extra hosts.
 * @return {string[]} Unique host list.
 */
export function allowHostsFor(url, configured = process.env.RENDER_ASSET_HOSTS) {
	const hosts = new Set();

	if (url) {
		try {
			const parsed = new URL(url);
			if (parsed.protocol === 'http:' || parsed.protocol === 'https:') {
				hosts.add(parsed.hostname);
			}
		} catch {
			// The route validates the URL first; an unparseable value simply
			// contributes no host.
		}
	}

	for (const part of String(configured || '').split(',')) {
		const host = part.trim().toLowerCase();
		if (host) {
			hosts.add(host);
		}
	}

	return [...hosts];
}

/**
 * Build engine patterns for a host list.
 *
 * @param {string[]} hosts Hosts.
 * @return {string[]} Patterns.
 */
export function buildAllowPatterns(hosts) {
	return [...new Set(hosts.map((host) => hostPattern(host)))];
}

/**
 * Pattern for a host and its subdomains, http(s), optional port, path boundary.
 *
 * @param {string} host Hostname.
 * @return {string} JavaScript regular expression source.
 */
export function hostPattern(host) {
	const escaped = escapeRegExp(String(host).toLowerCase());
	return `^https?://([a-z0-9-]+\\.)*${escaped}(?::\\d+)?(?:/|$)`;
}

/**
 * Apply the engine filter. Throws when the allowlist is empty or the engine
 * rejects the call — the caller must not render without it.
 *
 * @param {Object}   page                Puppeteer page.
 * @param {Object}   options             Options.
 * @param {string[]} options.allowHosts  Hosts to allow.
 * @return {Promise<{patterns: string[]}>} Applied filter.
 */
export async function applyEgressFilter(page, { allowHosts = [] } = {}) {
	if (!Array.isArray(allowHosts) || allowHosts.length === 0) {
		throw Object.assign(
			new Error('egress allowlist is empty (set RENDER_ASSET_HOSTS for HTML renders)'),
			{ status: 400 }
		);
	}

	const patterns = buildAllowPatterns(allowHosts);
	const client = await createCdpSession(page);
	const result = await client.send('Kitesurf.setOutboundFilters', {
		allowRequestPattern: patterns,
		rejectRequestPattern: ['^file:'],
	});

	if (!result || result.ok !== true) {
		throw Object.assign(
			new Error(`Kitesurf rejected the outbound filter: ${(result && result.error) || 'unknown'}`),
			{ status: 502 }
		);
	}

	return { patterns };
}

/**
 * Escape a string for use inside a regular expression.
 *
 * @param {string} value Value.
 * @return {string} Escaped value.
 */
function escapeRegExp(value) {
	return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}
