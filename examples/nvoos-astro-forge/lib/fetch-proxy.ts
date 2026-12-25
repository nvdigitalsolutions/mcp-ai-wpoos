// SPDX-License-Identifier: MIT
/**
 * @fileoverview The build-time proxy seam (Proposal 116 follow-up).
 *
 * Content builds fetch the WordPress source directly; hosts with aggressive
 * bot protection (Imunify360 / Cloudflare / Cloudways Anti-Bot) block
 * datacenter egress — e.g. GitHub Actions runner IPs. Setting WP_FETCH_PROXY
 * routes EVERY fetch in the build (content layer + the image service)
 * through an operator-provided HTTP(S) proxy whose IP is allowlisted.
 *
 *   WP_FETCH_PROXY=http://user:pass@proxy.example:8080
 *
 * No proxy ⇒ a no-op (the direct path is unchanged). A misconfigured proxy
 * fails the build LOUDLY — a silently bypassed proxy would defeat the point
 * of allowlisting. The proxy URI may carry credentials in the userinfo
 * (undici parses them). The global dispatcher also covers Astro's remote
 * image fetches, which run inside the same build process.
 */

import { ProxyAgent, setGlobalDispatcher } from 'undici';

export const PROXY_ENV = 'WP_FETCH_PROXY';

/**
 * Install the global undici proxy dispatcher when WP_FETCH_PROXY is set.
 * Idempotent: calling it again replaces the dispatcher (same proxy). Throws
 * on an invalid URI — fail closed, never silently bypass.
 */
export function configureFetchProxy( env: Record<string, string | undefined> = process.env ): void {
	const uri = ( env[ PROXY_ENV ] ?? '' ).trim();
	if ( ! uri ) {
		return;
	}
	let parsed: URL;
	try {
		parsed = new URL( uri );
	} catch {
		throw new Error( `Fetch proxy: ${ PROXY_ENV } is not a valid URI — refusing to build.` );
	}
	if ( parsed.protocol !== 'http:' && parsed.protocol !== 'https:' ) {
		throw new Error( `Fetch proxy: ${ PROXY_ENV } must be http:// or https:// — refusing to build.` );
	}
	setGlobalDispatcher( new ProxyAgent( { uri } ) );
}

/**
 * Attempts (1 original + retries) for a transient remote-image fetch.
 * A 520-post build pulls ~2,000 images in parallel from a slow origin; one
 * `fetch failed` (DNS, TLS reset, connection refused) used to abort the WHOLE
 * build (staging.nugl.com, 2026-12-22 — two runs). Retry, then give up.
 */
const FETCH_RETRY_ATTEMPTS = 4;

/** Base delay (ms) — doubled per attempt with jitter so a burst spreads out. */
const FETCH_RETRY_BASE_MS = 400;

/**
 * A transient network failure (never an HTTP status — the caller's `res.ok`).
 * Undici reports `TypeError: fetch failed` with a `cause.code` (ECONNRESET,
 * ETIMEDOUT, ENOTFOUND, UND_ERR_*…); a timeout signal arrives as AbortError.
 */
function isTransientFetchError( error: unknown ): boolean {
	if ( ! error || typeof error !== 'object' ) {
		return false;
	}
	const e = error as { name?: string; code?: string; cause?: { code?: string; name?: string } };
	const name = e.name ?? e.cause?.name ?? '';
	const code = e.code ?? e.cause?.code ?? '';
	if ( name === 'AbortError' || name === 'TimeoutError' ) {
		return true;
	}
	if ( /^(ECONNRESET|ECONNREFUSED|ETIMEDOUT|ENOTFOUND|EAI_AGAIN|EPIPE|UND_ERR_)/.test( code ) ) {
		return true;
	}
	// `fetch failed` with no typed cause is a network error too; a programming
	// error (TypeError reading a property of undefined) does not look like this.
	return /\bfetch failed\b/i.test( String( ( e as Error ).message ?? '' ) );
}

/**
 * Retry transient failures on remote image fetches (GET/HEAD to an image host).
 *
 * Installed on `globalThis.fetch` so Astro's build-time remote image transform
 * (`loadRemoteImage` — no timeout, no retry) inherits it: the image service
 * fetches the source image through the global fetch. Only GET/HEAD are
 * retried (idempotent); the WordPress REST reads and POSTs pass straight
 * through. A non-2xx response is never retried here — the image pipeline has
 * its own 404/`res.ok` handling, and retrying a 404 would waste the build.
 *
 * Idempotent: a second call is a no-op (a marker on the wrapper).
 * Disable with NVOOS_FORGE_FETCH_RETRY=off (deterministic tests, or an origin
 * whose failures should fail fast).
 *
 * @param env Environment record (defaults to process.env).
 */
export function configureFetchRetry( env: Record<string, string | undefined> = process.env ): void {
	if ( ( env.NVOOS_FORGE_FETCH_RETRY ?? '' ).trim().toLowerCase() === 'off' ) {
		return;
	}
	const globalFetch = globalThis.fetch as ( typeof fetch ) & { __forgeRetryWrapped?: boolean };
	if ( typeof globalFetch !== 'function' || globalFetch.__forgeRetryWrapped ) {
		return;
	}
	const original = globalFetch;
	const wrapped = async ( input: RequestInfo | URL, init?: RequestInit ): Promise< Response > => {
		const method = ( init?.method ?? 'GET' ).toUpperCase();
		if ( method !== 'GET' && method !== 'HEAD' ) {
			return original( input, init );
		}
		let lastError: unknown;
		for ( let attempt = 1; attempt <= FETCH_RETRY_ATTEMPTS; attempt++ ) {
			try {
				return await original( input, init );
			} catch ( error ) {
				lastError = error;
				if ( attempt === FETCH_RETRY_ATTEMPTS || ! isTransientFetchError( error ) ) {
					throw error;
				}
				const delay = FETCH_RETRY_BASE_MS * 2 ** ( attempt - 1 ) + Math.floor( Math.random() * 250 );
				await new Promise( ( resolve ) => setTimeout( resolve, delay ) );
			}
		}
		throw lastError;
	};
	( wrapped as typeof globalFetch ).__forgeRetryWrapped = true;
	globalThis.fetch = wrapped as typeof fetch;
}
