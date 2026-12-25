// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Blender worker forwarder — the token-gated relay to the
 * NV oOS Blender sidecar (`addons/blender-worker`, Proposal 233 §A1-11).
 *
 * Mirrors the existing Python sidecar forwarder (`routes/python.js`): the
 * upstream is operator-configured and protocol-restricted, the request body
 * is forwarded contract-preserving, and the response is relayed verbatim so
 * the WordPress plugin's client needs no proxy awareness.
 *
 * Envelope:
 *   - BLENDER_WORKER_URL unset -> 503 { error: 'service_not_configured' }
 *   - upstream fetch throws   -> 502 { error: 'upstream_unreachable' }
 *
 * The Blender worker itself is NOT SSRF-checked — it is the private sibling
 * container; the plugin never learns this URL.
 */

import { Router } from 'express';

export const blenderRouter = Router();

const BLENDER_TIMEOUT_MS = ( () => {
	const value = Number( process.env.BLENDER_TIMEOUT_MS );
	return Number.isFinite( value ) && value >= 1000 ? value : 120000;
} )();

/**
 * Base URL of the Blender worker, or null when unset/invalid.
 *
 * @param {Object} [env] Environment source (injectable for tests).
 * @return {URL|null} Parsed base URL, or null when unset/invalid.
 */
export function blenderWorkerBaseUrl( env = process.env ) {
	const raw = ( env.BLENDER_WORKER_URL || '' ).trim();
	if ( ! raw ) {
		return null;
	}
	let parsed;
	try {
		parsed = new URL( raw );
	} catch {
		return null;
	}
	if ( 'http:' !== parsed.protocol && 'https:' !== parsed.protocol ) {
		return null;
	}
	return parsed;
}

/**
 * Append a path segment to the upstream base URL (preserving any base path).
 *
 * @param {URL}    base Parsed upstream base URL.
 * @param {string} seg  Path segment(s) to append.
 * @return {string} Full upstream URL.
 */
function upstreamUrl( base, seg ) {
	const url = new URL( base.toString() );
	url.pathname = ( url.pathname.replace( /\/+$/, '' ) + '/' + seg ).replace( /^\/+/, '/' );
	url.search = '';
	url.hash = '';
	return url.toString();
}

/**
 * Forward a JSON request to the Blender worker and relay its response.
 *
 * @param {string} seg     Path segment (e.g. 'api/blender/scene').
 * @param {Object} [payload] Request body.
 * @param {Object} [deps]  Injectable ({ baseUrl, fetchFn, token }).
 * @return {Promise<{statusCode: number, body: Object}>} HTTP result.
 */
export async function forwardToBlender( seg, payload = {}, deps = {} ) {
	const base = undefined !== deps.baseUrl ? deps.baseUrl : blenderWorkerBaseUrl();
	if ( ! base ) {
		return { statusCode: 503, body: { error: 'service_not_configured' } };
	}

	const fetchFn = deps.fetchFn || fetch;
	const token = undefined !== deps.token ? deps.token : process.env.WORKER_API_TOKEN;

	const headers = { 'content-type': 'application/json' };
	if ( token ) {
		headers[ 'X-Site-Token' ] = token;
	}

	let upstream;
	try {
		upstream = await fetchFn( upstreamUrl( base, seg ), {
			method: 'POST',
			headers,
			body: JSON.stringify( payload ),
			signal: AbortSignal.timeout( BLENDER_TIMEOUT_MS ),
		} );
	} catch {
		return { statusCode: 502, body: { error: 'upstream_unreachable' } };
	}

	const json = await upstream.json().catch( () => ( {} ) );
	return { statusCode: upstream.status, body: json };
}

/**
 * Express handler factory for a Blender forwarder route.
 *
 * @param {string} seg Path segment.
 * @return {import('express').RequestHandler} Handler.
 */
export function blenderForwardHandler( seg ) {
	return async ( req, res ) => {
		const { statusCode, body } = await forwardToBlender( seg, req.body || {} );
		res.status( statusCode ).json( body );
	};
}

// ── Owned routes (Proposal 233 §A1-11) ──────────────────────
// Scene + render + quantity routes, all forwarded to the Blender worker.
blenderRouter.post( '/scene', blenderForwardHandler( 'api/blender/scene' ) );
blenderRouter.post( '/export', blenderForwardHandler( 'api/blender/export' ) );
blenderRouter.post( '/quantities', blenderForwardHandler( 'api/blender/quantities' ) );
blenderRouter.post( '/render/still', blenderForwardHandler( 'api/blender/render/still' ) );
blenderRouter.post( '/render/panorama', blenderForwardHandler( 'api/blender/render/panorama' ) );
blenderRouter.post( '/render/walkthrough', blenderForwardHandler( 'api/blender/render/walkthrough' ) );
