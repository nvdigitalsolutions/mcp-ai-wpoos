// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Python worker forwarder — the SSRF-validated, token-gated relay to the
 * NV oOS Python sidecar (`addons/media-worker-py`, Proposal 221).
 *
 * When MEDIA_WORKER_PY_URL points at the Python worker, the Node worker
 * forwards the geometry/CRS/barcode/audio families to it. This mirrors the
 * existing full-Crawl4AI proxy (`CRAWL4AI_FULL_URL`, routes/crawl.js): the
 * upstream is operator-configured and protocol-restricted, the request body
 * is forwarded contract-preserving, and the response is relayed verbatim so
 * the WordPress plugin's client needs no proxy awareness.
 *
 * Envelope:
 *   - MEDIA_WORKER_PY_URL unset   -> 503 { error: 'service_not_configured' }
 *   - upstream fetch throws       -> 502 { error: 'upstream_unreachable' }
 *
 * Unlike a target URL, the Python service itself is NOT SSRF-checked — it is
 * the whole point of the relay to reach a private sibling container. The
 * plugin never learns this URL: the Node worker is the only public edge.
 */

import { Router } from 'express';
import multer from 'multer';

export const pythonRouter = Router();

const PY_TIMEOUT_MS = ( () => {
	const value = Number( process.env.PY_TIMEOUT_MS );
	return Number.isFinite( value ) && value >= 1000 ? value : 30000;
} )();

/**
 * Base URL of the Python worker, or null when unset/invalid.
 *
 * Operator-configured via MEDIA_WORKER_PY_URL; protocol-restricted to
 * http/https.
 *
 * @param {Object} [env] Environment source (injectable for tests).
 * @return {URL|null} Parsed base URL, or null when unset/invalid.
 */
export function pythonWorkerBaseUrl( env = process.env ) {
	const raw = ( env.MEDIA_WORKER_PY_URL || '' ).trim();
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
 * Forward a JSON request to the Python worker and relay its response.
 *
 * Contract-preserving: the body is sent as-is (the Python route validates it)
 * and the upstream response status/body is relayed verbatim.
 *
 * @param {string} family Family name (e.g. 'geometry').
 * @param {string} op     Operation (e.g. 'buffer').
 * @param {Object} [payload] Request body.
 * @param {Object} [deps]  Injectable ({ baseUrl, fetchFn, token }).
 * @return {Promise<{statusCode: number, body: Object}>} HTTP result.
 */
export async function forwardToPython( family, op, payload = {}, deps = {} ) {
	const base = undefined !== deps.baseUrl ? deps.baseUrl : pythonWorkerBaseUrl();
	if ( ! base ) {
		return { statusCode: 503, body: { error: 'service_not_configured' } };
	}

	const seg = `api/py/${ encodeURIComponent( family ) }/${ encodeURIComponent( op ) }`;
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
			signal: AbortSignal.timeout( PY_TIMEOUT_MS ),
		} );
	} catch {
		return { statusCode: 502, body: { error: 'upstream_unreachable' } };
	}

	const json = await upstream.json().catch( () => ( {} ) );
	return { statusCode: upstream.status, body: json };
}

/**
 * Express handler factory for a forwarder route.
 *
 * @param {string} family Family name.
 * @param {string} op     Operation.
 * @return {import('express').RequestHandler} Handler.
 */
export function pythonForwardHandler( family, op ) {
	return async ( req, res ) => {
		const { statusCode, body } = await forwardToPython( family, op, req.body || {} );
		res.status( statusCode ).json( body );
	};
}

// ── Owned families (Proposal 221 §4.2 ownership matrix) ──────
// Only the Python-owned families are forwarded. A Node-owned family must
// never be mirrored here — the ownership gate (routes/python.test.js) fails on
// overlap.
pythonRouter.post( '/geometry/buffer', pythonForwardHandler( 'geometry', 'buffer' ) );
pythonRouter.post( '/geometry/intersect', pythonForwardHandler( 'geometry', 'intersect' ) );
pythonRouter.post( '/geometry/union', pythonForwardHandler( 'geometry', 'union' ) );
pythonRouter.post( '/geometry/simplify', pythonForwardHandler( 'geometry', 'simplify' ) );

pythonRouter.post( '/crs/transform', pythonForwardHandler( 'crs', 'transform' ) );
pythonRouter.post( '/crs/list', pythonForwardHandler( 'crs', 'list' ) );

// ── Binary-input families (barcode, audio) ───────────────────
// The plugin's contract is a multipart `file` upload (as with OCR); the Python
// worker accepts base64 JSON. multer reads the buffer in memory and we forward
// it as base64 — no streaming multipart across the boundary, no temp files.
const fileUpload = multer( {
	storage: multer.memoryStorage(),
	limits: { fileSize: 50 * 1024 * 1024 },
} );

/**
 * Forward a file upload to the Python worker as base64 JSON.
 *
 * @param {string} family Family name.
 * @param {string} op     Operation.
 * @param {string} field  Base64 JSON field name (image_base64 / audio_base64).
 * @return {import('express').RequestHandler} Handler.
 */
function pythonFileForwardHandler( family, op, field ) {
	return async ( req, res ) => {
		const payload = req.file && req.file.buffer
			? { [ field ]: req.file.buffer.toString( 'base64' ) }
			: req.body || {};
		// Forward the optional form fields (model, language) when present —
		// they are not file parts so multer leaves them on req.body.
		if ( req.body && 'object' === typeof req.body ) {
			for ( const key of [ 'model', 'language' ] ) {
				if ( req.body[ key ] ) {
					payload[ key ] = req.body[ key ];
				}
			}
		}
		const { statusCode, body } = await forwardToPython( family, op, payload );
		res.status( statusCode ).json( body );
	};
}

pythonRouter.post( '/barcode/decode', fileUpload.single( 'file' ), pythonFileForwardHandler( 'barcode', 'decode', 'image_base64' ) );
pythonRouter.post( '/audio/analyze', fileUpload.single( 'file' ), pythonFileForwardHandler( 'audio', 'analyze', 'audio_base64' ) );
pythonRouter.post( '/audio/metadata', fileUpload.single( 'file' ), pythonFileForwardHandler( 'audio', 'metadata', 'audio_base64' ) );

// Speech-to-text (opt-in GPU/CPU tier, Proposal 221 G-7). Forwarded through
// the same base64 bridge; the Python side degrades to 503 when the optional
// faster-whisper extra or the model is not available.
pythonRouter.post( '/transcribe', fileUpload.single( 'file' ), pythonFileForwardHandler( 'transcribe', 'transcribe', 'audio_base64' ) );
