// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Upstream NV oOS site client.
 *
 * Each bound site already exposes a streamable-HTTP MCP endpoint at
 * /wp-json/mcp-ai/v1/mcp (verified 2026-10-05: GET discovery + JSON-RPC
 * POST, MCP protocol 2026-07-28). This client posts JSON-RPC payloads with
 * the site's Fleet Operator bearer token. Tokens are used header-only and
 * are never logged or returned.
 */

/**
 * Parse JSON text, returning null on a malformed body rather than throwing.
 *
 * @param {string} text Raw response body.
 * @return {*} Parsed value or null.
 */
function safeJson( text ) {
	try {
		return JSON.parse( text );
	} catch {
		return null;
	}
}

/**
 * POST a JSON-RPC payload to one upstream site.
 *
 * @param {object} site     Site config: `{ slug, url, token }`.
 * @param {object} payload  JSON-RPC request/notification object.
 * @param {number} timeoutMs Timeout budget.
 * @param {object} [extraHeaders] Additional headers to propagate
 *                                (e.g. `traceparent`).
 * @return {Promise<object>} `{ ok, status, data, started }` — `data` is the
 *                           parsed JSON body (or null when empty), `ok` is
 *                           false on transport failure or non-2xx status,
 *                           `started` is true once a response body was
 *                           received (so the upstream may have executed the
 *                           call — see src/routing/eligible.js).
 */
export async function callUpstream( site, payload, timeoutMs = 20000, extraHeaders = {} ) {
	const startedAt = Date.now();
	try {
		const res = await fetch( site.url, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				Accept: 'application/json',
				Authorization: `Bearer ${ site.token }`,
				...extraHeaders,
			},
			body: JSON.stringify( payload ),
			signal: AbortSignal.timeout( timeoutMs ),
		} );

		const text = await res.text();
		let data = null;
		// `started` = the upstream returned a successful JSON-RPC result, so it
		// may have executed the call. A 5xx error envelope is NOT proof of
		// execution (the upstream reports it failed), so the ladder may still
		// fail over. The idempotency rule (RFC 9110 §9.2.2) is enforced in
		// src/routing/eligible.js by requiring `ok` to be false before failover.
		const parsed = text.trim() ? safeJson( text ) : null;
		data = parsed;
		const started = Boolean( parsed && 'object' === typeof parsed && undefined !== parsed.result && null !== parsed.result );
		if ( text.trim() && null === parsed ) {
			return {
				ok: false,
				status: res.status,
				error: `non-json upstream response (${ res.status })`,
				started: false,
				ms: Date.now() - startedAt,
			};
		}
		return {
			ok: res.ok,
			status: res.status,
			data,
			started,
			ms: Date.now() - startedAt,
		};
	} catch ( err ) {
		return {
			ok: false,
			status: 0,
			error: err.name === 'TimeoutError' ? 'upstream timeout' : `upstream unreachable: ${ err.message }`,
			started: false,
			ms: Date.now() - startedAt,
		};
	}
}
