// SPDX-License-Identifier: MIT
/**
 * @fileoverview The WordPress REST client (Proposal 096 Phase 0).
 *
 * Industry-standard WP REST discipline (096 research §0/§2): pagination via
 * X-WP-TotalPages, `_fields` pruning + `_embed` for related resources,
 * typed auth failures, and an explicit truncation flag — a build that stops
 * early must say so, never silently ship a partial catalog.
 */

import type { FetchAllResult, SiteProfile, WpAuth, WpEntry, WpRoot } from './types.ts';

export interface WpClientOptions {
	baseUrl: string;
	auth?: WpAuth;
	timeoutMs?: number;
	/**
	 * User-Agent header. Defaults to a browser-like UA — bot protection
	 * (Imunify360/Cloudflare et al.) frequently 403s UA-less or tool-default
	 * requests from datacenter IPs. Override via the WP_USER_AGENT env in
	 * the scaffolded project.
	 */
	userAgent?: string;
	/** Test seam — the underlying fetch. */
	fetchImpl?: typeof fetch;
}

/** The default request UA — a Chrome desktop signature so WordPress WAFs
 *  treat build-time content fetches as a normal browser. */
export const DEFAULT_USER_AGENT =
	'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

/** Typed client errors — machine-readable codes for tool/log surfaces. */
export class WpClientError extends Error {
	code: string;
	status: number;

	constructor(code: string, status: number, message: string) {
		super(message);
		this.name = 'WpClientError';
		this.code = code;
		this.status = status;
	}
}

const DEFAULT_TIMEOUT_MS = 15_000;

/**
 * Name an edge/WAF challenge hiding behind a 401/403.
 *
 * Returns a legible message when the response is an HTML interstitial
 * (Cloudflare's "Just a moment...", or the `cf-mitigated: challenge`
 * header), or `null` when the status came from WordPress itself.
 */
async function describeEdgeChallenge( response: Response ): Promise< string | null > {
	const mitigated = response.headers.get( 'cf-mitigated' );
	const contentType = response.headers.get( 'content-type' ) ?? '';
	if ( ! mitigated && ! contentType.includes( 'text/html' ) ) {
		return null;
	}
	let title = '';
	try {
		const html = ( await response.text() ).slice( 0, 4096 );
		title = ( html.match( /<title[^>]*>([^<]*)<\/title>/i )?.[ 1 ] ?? '' ).trim();
	} catch {
		// Body already consumed or unreadable — the headers still tell the story.
	}
	const cloudflare = mitigated === 'challenge' || /just a moment|attention required|enable javascript/i.test( title );
	const label = cloudflare ? 'Cloudflare' : 'a CDN/WAF';
	return (
		`The ${ label } edge in front of the CMS challenged this request (${ response.status }` +
		( title ? `, "${ title }"` : '' ) +
		') instead of reaching WordPress. Build-time fetches come from datacenter IPs, and bot protection challenges those even with a browser User-Agent. ' +
		'Allow the REST path at the edge — a WAF/Security rule that skips Managed Challenge and Bot Fight Mode for /wp-json/* — or set WP_FETCH_PROXY to a reachable origin.'
	);
}

export class WpClient {
	private readonly baseUrl: string;
	private readonly auth?: WpAuth;
	private readonly timeoutMs: number;
	private readonly userAgent: string;
	private readonly fetchImpl: typeof fetch;

	constructor(options: WpClientOptions) {
		this.baseUrl = options.baseUrl.replace(/\/+$/, '');
		this.auth = options.auth;
		this.timeoutMs = options.timeoutMs ?? DEFAULT_TIMEOUT_MS;
		this.userAgent = options.userAgent ?? DEFAULT_USER_AGENT;
		this.fetchImpl = options.fetchImpl ?? fetch;
	}

	/** GET one endpoint (path relative to /wp-json). */
	async get<T>(path: string, params: Record<string, string> = {}): Promise<{ body: T; headers: Headers }> {
		const url = new URL(`${this.baseUrl}/wp-json/${path.replace(/^\/+/, '')}`);
		for (const [key, value] of Object.entries(params)) {
			url.searchParams.set(key, value);
		}
		const headers: Record< string, string > = { accept: 'application/json', 'user-agent': this.userAgent };
		if ( this.auth?.type === 'basic' ) {
			headers.authorization = `Basic ${ Buffer.from( `${ this.auth.username }:${ this.auth.password }` ).toString( 'base64' ) }`;
		} else if ( this.auth?.type === 'bearer' ) {
			headers.authorization = `Bearer ${ this.auth.token }`;
		}
		// A network error (ECONNRESET, a dropped socket, a DNS blip) is not an
		// answer from WordPress — retry a bounded number of times with backoff
		// before failing the build. A 4xx/5xx response is NOT retried here (the
		// status branches below own those, and a 401/403/404 must surface at
		// once). `fetch` rejects with a TypeError before `response` exists.
		let lastNetworkError: unknown;
		for ( let attempt = 0; attempt < 3; attempt++ ) {
			let response: Response;
			try {
				response = await this.fetchImpl( url.toString(), {
					headers,
					signal: AbortSignal.timeout( this.timeoutMs ),
				} );
			} catch ( error ) {
				lastNetworkError = error;
				// An abort/timeout is the caller's bound (WP_FETCH_TIMEOUT_MS) —
				// retrying it would multiply the wait the profile asked for.
				// Only a dropped-socket network error is retried.
				const name = ( error as { name?: string } )?.name;
				if ( name === 'AbortError' || name === 'TimeoutError' || attempt === 2 ) {
					throw error;
				}
				await new Promise( ( resolve ) => setTimeout( resolve, 1000 * ( attempt + 1 ) ) );
				continue;
			}
			return this.handleResponse< T >( response, path );
		}
		throw lastNetworkError;
	}

	/** Validate one response and read its JSON body (shared by `get`'s retry loop). */
	private async handleResponse< T >( response: Response, path: string ): Promise< { body: T; headers: Headers } > {
		if ( response.status === 401 || response.status === 403 ) {
			// A 401/403 is not always WordPress. A CDN/WAF in front of the CMS
			// (Cloudflare "Just a moment...", Imunify360) answers with an HTML
			// challenge, and reporting that as "check the site credentials"
			// sends the operator hunting for a key that was never the problem.
			const challenge = await describeEdgeChallenge(response);
			if (challenge) {
				throw new WpClientError('wp_edge_challenge', response.status, challenge);
			}
			throw new WpClientError('wp_auth_required', response.status, `WordPress rejected the request (${response.status}) — check the site credentials.`);
		}
		if (response.status === 404) {
			throw new WpClientError('wp_not_found', 404, `Endpoint not found: ${path}`);
		}
		if (!response.ok) {
			throw new WpClientError('wp_http_error', response.status, `WordPress responded ${response.status} for ${path}`);
		}
		const body = (await response.json()) as T;
		return { body, headers: response.headers };
	}

	/** Fetch one endpoint with pagination until the end or the page cap. */
	async fetchAll<T extends WpEntry>(
		path: string,
		options: { perPage?: number; maxPages?: number; fields?: string[]; embed?: boolean } = {}
	): Promise<FetchAllResult<T>> {
		const perPage = options.perPage ?? 100;
		const maxPages = options.maxPages ?? 50;
		const entries: T[] = [];
		let pages = 0;
		let truncated = false;
		for (let page = 1; page <= maxPages; page++) {
			const params: Record<string, string> = { page: String(page), per_page: String(perPage) };
			if (options.fields && options.fields.length > 0) {
				// WordPress only attaches `_embedded` when `_links` is in `_fields`
				// (verified 2026-12-22: `_fields=id,slug&_embed=1` returns no
				// `_embedded`). With `embed` on, request `_links` (and `_embedded`)
				// so the term/featured-media embeds actually arrive.
				const fields = new Set(options.fields);
				if (options.embed) {
					fields.add('_links');
					fields.add('_embedded');
				}
				params._fields = [...fields].join(',');
			}
			if (options.embed) {
				params._embed = '1';
			}
			const { body, headers } = await this.get<T[]>(path, params);
			entries.push(...(Array.isArray(body) ? body : []));
			pages = page;
			const totalPages = Number(headers.get('x-wp-totalpages') ?? '1');
			if (page >= totalPages) {
				break;
			}
			// Cap hit with pages remaining — the build must say so.
			if (page === maxPages) {
				truncated = true;
			}
		}
		return { entries, truncated, pages };
	}

	/** Site discovery — the WP root document. */
	async root(): Promise<WpRoot> {
		const { body } = await this.get<WpRoot>('');
		return body;
	}

	/** Active post types (capability/content discovery). */
	async postTypes(): Promise<Record<string, { rest_base?: string; name?: string }>> {
		const { body } = await this.get<Record<string, { rest_base?: string; name?: string }>>('wp/v2/types');
		return body;
	}

	/** Convenience — build a client from a site profile. */
	static fromProfile(profile: SiteProfile, options: Omit<WpClientOptions, 'baseUrl'> = {}): WpClient {
		// The profile's `fetch.timeoutMs` is the declared transport cap (staging.-
		// nugl.com answers slowly). Without it the client falls back to the 15s
		// default, which a preflight slug walk (the flat-post guard) — or a slow
		// response — hits while the build itself runs with the long cap.
		const timeoutMs = options.timeoutMs ?? profile.fetch?.timeoutMs;
		return new WpClient({ ...options, timeoutMs, baseUrl: profile.url });
	}

	/**
	 * The transport this client uses — lets a sibling fetcher (the bridge
	 * redirects export) reuse the same base URL, fetch implementation, and
	 * User-Agent instead of opening a second, differently-configured channel.
	 */
	transport(): { baseUrl: string; fetchImpl: typeof fetch; userAgent: string } {
		return { baseUrl: this.baseUrl, fetchImpl: this.fetchImpl, userAgent: this.userAgent };
	}
}
