// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Docs Hub API client — fetches data from the REST backend.
 *
 * Manifest and search responses are cached in sessionStorage so that
 * navigating back to a previously visited page doesn't fire a new
 * network request.
 *
 * @since 1.0.0
 */

// ---------------------------------------------------------------------------
// Types
// ---------------------------------------------------------------------------

export interface VerificationInfo {
	status: string;
	stored_status?: string;
	expiresAt?: string;
	expires_at?: number | null;
	owner?: string;
}

export interface ManifestEntry {
	slug: string;
	title: string;
	source: string;
	plugin_name: string;
	order: number;
	toc?: TocItem[];
	prev?: { slug: string; title: string } | null;
	next?: { slug: string; title: string } | null;
	tags?: string[];
	description?: string;
	excerpt?: string;
	description_source?: string;
	keywords?: string[];
	type?: string;
	status?: string;
	hidden?: boolean;
	noindex?: boolean;
	searchable?: boolean;
	boost?: number;
	audience?: string[];
	owner?: string;
	sidebarTitle?: string;
	icon?: string;
	aliases?: string[];
	related?: string[];
	canonical?: string;
	reading_time?: number;
	verification_status?: string;
	verification?: VerificationInfo;
	visibility_signature?: string;
	depth?: number;
	group_key?: string;
}

export interface TocItem {
	level: number;
	text: string;
	anchor: string;
}

export interface ManifestGroup {
	plugin_name: string;
	source: string;
	pages: ManifestEntry[];
}

export interface LintSummary {
	errors: number;
	warnings: number;
	by_code?: Record<string, number>;
}

export interface Manifest {
	schema?: number;
	version: string;
	built_at: number;
	/** Changes on every rebuild — used to invalidate sessionStorage cache. */
	cache_version: string;
	tree: ManifestGroup[];
	slug_map: Record<string, string>;
	total_pages: number;
	broken_links: BrokenLink[];
	lint_summary?: LintSummary;
}

export interface BrokenLink {
	source: string;
	target: string;
}

export interface DocPage {
	slug: string;
	title: string;
	content: string;
	toc: TocItem[];
	prev: { slug: string; title: string } | null;
	next: { slug: string; title: string } | null;
	source: string;
	plugin_name: string;
	tags: string[];
	description: string;
	description_source?: string;
	keywords?: string[];
	type?: string;
	status?: string;
	hidden?: boolean;
	noindex?: boolean;
	searchable?: boolean;
	boost?: number;
	audience?: string[];
	owner?: string;
	sidebarTitle?: string;
	icon?: string;
	aliases?: string[];
	related?: string[];
	canonical?: string;
	metadata?: Record<string, unknown>;
	structuredData?: Record<string, unknown>;
	reading_time?: number;
	verification?: VerificationInfo;
	review_interval_days?: number | null;
	last_modified: number;
	/** Repo-relative file path (e.g. "docs/getting-started.md"). */
	relative_path: string;
	remote_url?: string;
}

export interface SearchHighlight {
	start: number;
	end: number;
}

export interface SearchResult {
	slug: string;
	title: string;
	/** Legacy alias of `snippet` for older clients. */
	excerpt: string;
	description?: string;
	score: number;
	/** Plain-text best-chunk snippet (chars). */
	snippet?: string;
	/** Character-offset highlight ranges within `snippet`. */
	highlights?: SearchHighlight[];
	/** Chunk heading anchor ('' when the match is not anchored). */
	anchor?: string;
	match_type?: string;
	url?: string;
	md_url?: string;
	source?: string;
	plugin_name?: string;
	type?: string;
}

export interface SearchResponse {
	results: SearchResult[];
	total: number;
	query: string;
	limit?: number;
	offset?: number;
	fallback?: boolean;
}

export interface SearchOptions {
	limit?: number;
	offset?: number;
	source?: string;
	tag?: string;
	type?: string;
}

// ---------------------------------------------------------------------------
// Configuration — injected by wp_localize_script
// ---------------------------------------------------------------------------

declare global {
	interface Window {
		NVOOS_DOCS_HUB?: {
			apiUrl: string;
			nonce: string;
			config: {
				section?: string;
				theme?: string;
				search?: string;
				sidebar?: string;
				home?: string;
				api_url?: string;
				/**
				 * 'hash' (default) renders HashRouter for the standalone
				 * shortcode/block; 'memory' renders MemoryRouter so host apps
				 * (the Pro SPA island) keep ownership of window.location.hash;
				 * 'browser' renders BrowserRouter for route-mode pages.
				 */
				router?: 'hash' | 'memory' | 'browser';
				/** Basename (path) for BrowserRouter mounts, e.g. /docs. */
				route_base_path?: string;
				/** Absolute route base URL, e.g. https://example.com/docs. */
				route_base_url?: string;
				/** Absolute asset base URL for content-relative images (0.12.0). */
				asset_base_url?: string;
				/** Initial route for MemoryRouter mounts (e.g. /guide, /search). */
				initial_route?: string;
				/** Skip the entry point's auto-mount scan (island mode). */
				defer_mount?: boolean;
				/** App-shell layout mode: locked (default), bounded, auto. */
				layout?: string;
				/** Optional bounded height (e.g. 640px, 80vh). */
				layout_height?: string;
				/** Optional top offset applied to the locked shell. */
				top_offset?: string;
				/** Theme token source: auto (default), nds, plugin. */
				theme_source?: string;
				/** Brand identity resolved on the server (0.17.0); absent = plugin defaults. */
				brand?: {
					name?: string;
					tagline?: string;
					logo_url?: string;
					logo_dark_url?: string;
					favicon_url?: string;
					accent?: string;
				};
				/** 'true' renders the optional Focus mode (fullscreen) header toggle. */
				fullscreen?: string;
				/** Localized UI string map (fallback: English keys). */
				strings?: Record<string, string>;
				/** Agent-ready surface flags and URLs for the Connect AI menu. */
				enabled?: boolean;
				mcp_enabled?: boolean;
				llms_enabled?: boolean;
				markdown_enabled?: boolean;
				mcp_url?: string;
				llms_url?: string;
				markdown_base_url?: string;
				/** Phase 2 analytics/feedback UI flags. */
				analytics_enabled?: boolean;
				feedback_enabled?: boolean;
				feedback_types?: string[];
				feedback_collect_email?: boolean;
				/** Phase 3 search results page + default result count. */
				search_page_enabled?: boolean;
				search_max_results?: number;
				/** Phase 5 AI assistant flags (0.11.0). */
				assistant_enabled?: boolean;
				assistant_starters?: string[];
				assistant_support_email?: string;
				assistant_support_url?: string;
				/** Phase 6 Docs Editor flags (0.12.0). */
				editor_enabled?: boolean;
				can_edit?: boolean;
				/** Admin editor URL template containing the `{slug}` placeholder. */
				editor_url_template?: string;
			};
			strings?: Record<string, string>;
		};
	}
}

function getConfig() {
	// Resolve the REST base URL. Priority order:
	// 1. wp_localize_script-injected apiUrl (most reliable, set by PHP shortcode)
	// 2. api_url field inside the per-instance config (set via data-config fallback in index.tsx)
	// 3. Origin-relative default (avoids the hardcoded /wp-json path which breaks
	//    sites with a custom REST prefix)
	const hub = window.NVOOS_DOCS_HUB;
	const apiUrl =
		hub?.apiUrl ||
		hub?.config?.api_url ||
		`${ window.location.origin }/wp-json/nvoos-docs/v1`;
	return {
		apiUrl,
		nonce: hub?.nonce ?? '',
		config: hub?.config ?? {},
	};
}

// ---------------------------------------------------------------------------
// Caching helpers (sessionStorage)
// ---------------------------------------------------------------------------

const CACHE_TTL_MS = 5 * 60 * 1000; // 5 minutes

interface CacheEntry<T> {
	data: T;
	expires: number;
}

function cacheGet<T>( key: string ): T | null {
	try {
		const raw = sessionStorage.getItem( key );
		if ( ! raw ) {
			return null;
		}
		const entry: CacheEntry<T> = JSON.parse( raw );
		if ( Date.now() > entry.expires ) {
			sessionStorage.removeItem( key );
			return null;
		}
		return entry.data;
	} catch {
		return null;
	}
}

function cacheSet<T>( key: string, data: T ): void {
	try {
		const entry: CacheEntry<T> = { data, expires: Date.now() + CACHE_TTL_MS };
		sessionStorage.setItem( key, JSON.stringify( entry ) );
	} catch {
		// sessionStorage may be unavailable (private browsing quota) — ignore.
	}
}

// ---------------------------------------------------------------------------
// Fetch helpers
// ---------------------------------------------------------------------------

/**
 * Internal fetch helper for PUBLIC endpoints (manifest, pages, search).
 *
 * Deliberately omits the X-WP-Nonce header so that third-party REST
 * authentication middleware (JWT Auth, Application Passwords guards, etc.)
 * cannot reject unauthenticated guest requests on routes that are already
 * declared public via their permission_callback.
 */
async function apiFetchPublic<T>( path: string, options: RequestInit = {} ): Promise<T> {
	const { apiUrl } = getConfig();
	const url = `${ apiUrl.replace( /\/$/, '' ) }/${ path.replace( /^\//, '' ) }`;

	const headers: Record<string, string> = {
		'Accept': 'application/json',
		'Content-Type': 'application/json',
	};

	const res = await fetch( url, {
		...options,
		headers: { ...headers, ...( options.headers as Record<string, string> ?? {} ) },
	} );

	if ( ! res.ok ) {
		throw new Error( `HTTP ${ res.status }: ${ res.statusText }` );
	}

	if ( res.status === 204 ) {
		return undefined as T;
	}

	// Guard against non-JSON responses (e.g. a page-caching plugin serving
	// cached HTML for a REST API endpoint URL).  Calling res.json() on an
	// HTML body throws a raw SyntaxError which is confusing for end-users.
	const ct = res.headers.get( 'content-type' ) ?? '';
	if ( ! ct.includes( 'application/json' ) ) {
		throw new Error(
			`The REST API returned a non-JSON response (content-type: ${ ct || 'none' }). ` +
			'This is usually caused by a page-caching plugin serving cached HTML for the REST endpoint URL. ' +
			'Please exclude REST API paths (/wp-json/) from caching and try again.'
		);
	}

	return res.json() as Promise<T>;
}

/**
 * Internal fetch helper for ADMIN-ONLY endpoints (rebuild, health, remote/tree).
 *
 * Attaches X-WP-Nonce when a nonce is available so WordPress cookie-auth
 * can verify the logged-in session.
 */
async function apiFetchAuthed<T>( path: string, options: RequestInit = {} ): Promise<T> {
	const { apiUrl, nonce } = getConfig();
	const url = `${ apiUrl.replace( /\/$/, '' ) }/${ path.replace( /^\//, '' ) }`;

	const headers: Record<string, string> = {
		'Accept': 'application/json',
		'Content-Type': 'application/json',
	};

	if ( nonce ) {
		headers[ 'X-WP-Nonce' ] = nonce;
	}

	const res = await fetch( url, {
		...options,
		headers: { ...headers, ...( options.headers as Record<string, string> ?? {} ) },
	} );

	if ( ! res.ok ) {
		throw new Error( `HTTP ${ res.status }: ${ res.statusText }` );
	}

	// Guard against non-JSON responses (e.g. a page-caching plugin serving
	// cached HTML for a REST API endpoint URL).
	const ct = res.headers.get( 'content-type' ) ?? '';
	if ( ! ct.includes( 'application/json' ) ) {
		throw new Error(
			`The REST API returned a non-JSON response (content-type: ${ ct || 'none' }). ` +
			'This is usually caused by a page-caching plugin serving cached HTML for the REST endpoint URL. ' +
			'Please exclude REST API paths (/wp-json/) from caching and try again.'
		);
	}

	return res.json() as Promise<T>;
}

// ---------------------------------------------------------------------------
// Public API
// ---------------------------------------------------------------------------

/**
 * Fetch the documentation manifest. Result is cached for 5 minutes.
 *
 * Uses the public fetch helper — no nonce sent so guests are never
 * rejected by third-party REST auth middleware.
 */
	export async function fetchManifest(): Promise<Manifest> {
		const CACHE_KEY = 'nvoos_dh_manifest';
		const cached = cacheGet<Manifest>( CACHE_KEY );
		const oldVersion = cached?.cache_version ?? '';

		// Fast path: cached manifest hasn't expired.
		if ( cached ) {
			return cached;
		}

		const manifest = await apiFetchPublic<Manifest>( 'manifest' );

		// Cache-version guard: if the freshly-fetched cache_version differs
		// from what was cached before expiry, the manifest was rebuilt by
		// someone else — drop stale page caches so slugs don't 404.
		if ( oldVersion && manifest.cache_version !== oldVersion ) {
			clearCache();
		}

		cacheSet( CACHE_KEY, manifest );
		return manifest;
	}

/**
 * Fetch the rendered content for a single page by slug.
 * Results are cached by slug.
 *
 * Uses the public fetch helper — no nonce sent.
 */
export async function fetchPage( slug: string ): Promise<DocPage> {
	const CACHE_KEY = `nvoos_dh_page_${ slug }`;
	const cached = cacheGet<DocPage>( CACHE_KEY );

	if ( cached ) {
		return cached;
	}

	const page = await apiFetchPublic<DocPage>( `pages/${ slug.split( '/' ).map( encodeURIComponent ).join( '/' ) }` );
	cacheSet( CACHE_KEY, page );
	return page;
}

/**
 * Search the documentation index.
 *
 * Uses the public fetch helper — no nonce sent.
 */
export async function fetchSearch( query: string, options: SearchOptions = {} ): Promise<SearchResponse> {
	const trimmed = query.trim();
	if ( ! trimmed ) {
		return { results: [], total: 0, query };
	}

	const params = new URLSearchParams( { q: trimmed } );
	if ( options.limit && options.limit > 0 ) {
		params.set( 'limit', String( Math.min( 50, options.limit ) ) );
	}
	if ( options.offset && options.offset > 0 ) {
		params.set( 'offset', String( options.offset ) );
	}
	if ( options.source ) {
		params.set( 'source', options.source );
	}
	if ( options.tag ) {
		params.set( 'tag', options.tag );
	}
	if ( options.type ) {
		params.set( 'type', options.type );
	}

	return apiFetchPublic<SearchResponse>( `search?${ params.toString() }` );
}

// ---------------------------------------------------------------------------
// Phase 2 — feedback and analytics events (public, fire-and-forget friendly)
// ---------------------------------------------------------------------------

export interface FeedbackPayload {
	slug: string;
	kind: 'page' | 'section' | 'code' | 'suggestion';
	rating?: 'up' | 'down' | '';
	comment?: string;
	section_anchor?: string;
	code_hash?: string;
	page_url?: string;
	email?: string;
	reason?: string;
	nvoos_docs_hp?: string;
}

export interface FeedbackResponse {
	recorded: boolean;
	id: number;
}

/**
 * Submit public feedback.
 */
export async function postFeedback( payload: FeedbackPayload ): Promise< FeedbackResponse > {
	return apiFetchPublic< FeedbackResponse >( 'feedback', {
		method: 'POST',
		body: JSON.stringify( payload ),
	} );
}

/**
 * Whether privacy-first analytics collection is enabled for this page load.
 */
export function isAnalyticsEnabled(): boolean {
	return window.NVOOS_DOCS_HUB?.config?.analytics_enabled === true;
}

/**
 * Submit batched analytics events (no-op server-side when analytics are off).
 */
export async function postEvents( events: Array< Record< string, unknown > > ): Promise< unknown > {
	return apiFetchPublic( 'events', {
		method: 'POST',
		body: JSON.stringify( { events } ),
	} );
}

/**
 * Export the authed fetch helper for use by admin-only features
 * (rebuild trigger, health check, remote tree browser).
 */
export { apiFetchAuthed };

// ---------------------------------------------------------------------------
// Phase 5 — AI assistant (0.11.0)
// ---------------------------------------------------------------------------

export interface AssistantCitation {
	index?: number;
	slug: string;
	title: string;
	anchor?: string;
	url: string;
	md_url?: string;
	excerpt?: string;
}

export interface AssistantSupport {
	email?: string;
	url?: string;
}

export interface AssistantAnswer {
	answer: string;
	citations: AssistantCitation[];
	no_answer: boolean;
	support?: AssistantSupport;
	model?: string;
}

export interface AssistantHistoryEntry {
	role: 'user' | 'assistant';
	content: string;
}

export interface AssistantRequest {
	question: string;
	page?: string;
	selection?: string;
	history?: AssistantHistoryEntry[];
}

export interface AssistantFeedbackResponse {
	recorded: boolean;
	event?: boolean;
	feedback?: boolean;
}

interface AssistantError extends Error {
	status?: number;
	code?: string;
}

/**
 * Ask the documentation assistant a question (grounded, cited).
 *
 * Parses the REST error envelope so the UI can show the server's localized
 * message (e.g. rate-limit or provider errors).
 */
export async function askAssistant( payload: AssistantRequest ): Promise< AssistantAnswer > {
	const { apiUrl } = getConfig();
	const url = `${ apiUrl.replace( /\/$/, '' ) }/assistant/ask`;

	const res = await fetch( url, {
		method: 'POST',
		headers: {
			Accept: 'application/json',
			'Content-Type': 'application/json',
		},
		body: JSON.stringify( payload ),
	} );

	const ct = res.headers.get( 'content-type' ) ?? '';
	const data = ct.includes( 'application/json' ) ? await res.json() : null;

	if ( ! res.ok ) {
		const message =
			data && typeof data.message === 'string' && data.message !== ''
				? data.message
				: `HTTP ${ res.status }`;
		const error = new Error( message ) as AssistantError;
		error.status = res.status;
		error.code = data && typeof data.code === 'string' ? data.code : undefined;
		throw error;
	}

	if ( ! data || typeof data !== 'object' ) {
		throw new Error( 'Invalid response' );
	}

	return data as AssistantAnswer;
}

/**
 * Send thumbs up/down feedback for an assistant answer.
 */
export async function postAssistantFeedback(
	rating: 'up' | 'down',
	slug = ''
): Promise< AssistantFeedbackResponse > {
	return apiFetchPublic< AssistantFeedbackResponse >( 'assistant/feedback', {
		method: 'POST',
		body: JSON.stringify( { rating, slug } ),
	} );
}

/**
 * Clear the in-memory sessionStorage caches.
 */
export function clearCache(): void {
	try {
		const keys: string[] = [];
		for ( let i = 0; i < sessionStorage.length; i++ ) {
			const key = sessionStorage.key( i );
			if ( key && key.startsWith( 'nvoos_dh_' ) ) {
				keys.push( key );
			}
		}
		keys.forEach( ( k ) => sessionStorage.removeItem( k ) );
	} catch {
		// Ignore.
	}
}
