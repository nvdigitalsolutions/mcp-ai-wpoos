// SPDX-License-Identifier: MIT
/**
 * @fileoverview Same-origin media endpoints — profile validation + the emitted
 * runtime route (Proposal 229 §8.45).
 *
 * A designed site sometimes asks for a processed image through its OWN BFF path
 * — the NUGL shop rail requests `/api/v1/shop/cutout?src=<shopify photo>` for
 * the transparent-background cut-out of a flat product photo. A forged site has
 * no such BFF: left alone the path falls through the `/api/*` proxy to the CMS
 * and answers `rest_no_route` 404 (the 2026-12-26 /shop/ report: every product
 * card image was a 404).
 *
 * The mechanism, declared per profile under `media.endpoints`:
 *
 *   { "path": "/api/v1/shop/cutout",
 *     "upstream": "https://nugl.com/api/v1/shop/cutout",
 *     "hosts": ["cdn.shopify.com"] }
 *
 * The scaffold emits `src/pages/api/v1/shop/cutout.ts` (managed tier only — a
 * static build has no process to answer it). The route is the ONLY fetch path:
 * `src` must be https on an allowlisted host (loopback http is the fixture
 * case), the upstream URL is a generated constant, and the transform response
 * must be `image/*`. When the transform fails (rate limit, 5xx, timeout, an
 * HTML holding page) the ORIGINAL image is served instead — a product photo
 * never 404s because a cut-out service is busy.
 *
 * Decisions worth keeping:
 *
 *   NEAREST-TIER RULE   A media endpoint needs a Node process, so declaring one
 *                       on a static profile fails closed at scaffold.
 *   NAMED ERRORS        A bad path, a non-https upstream, a malformed host, a
 *                       TTL outside the band is a named error, never a silent
 *                       default.
 *   SSRF BY CONSTRUCTION `assertSafeHttpUrl` validates the upstream at scaffold
 *                       time; the route re-checks the source URL's host at
 *                       runtime and never accepts an arbitrary URL to fetch.
 */

import type { ForgeMediaEndpoint, SiteProfile } from './types.ts';
import { assertSafeHttpUrl } from './ssrf.ts';

/** The resolved endpoint after defaults + validation. */
export interface ResolvedMediaEndpoint {
	/** The site-relative path the route answers, e.g. `/api/v1/shop/cutout`. */
	path: string;
	/** The design's own transform URL (an https constant in the emitted route). */
	upstream: string;
	/** The query parameter carrying the source image URL (default `src`). */
	param: string;
	/** The source image hosts the route will fetch from. */
	hosts: string[];
	/** How long the transformed image is cached (seconds). */
	ttl: number;
	/** Serve the original image when the transform upstream fails. */
	fallback: boolean;
}

export const MEDIA_ENDPOINT_DEFAULTS = {
	param: 'src',
	ttl: 604800,
	fallback: true,
	/** 60 s (a volatile transform) to 30 days (an immutable cut-out). */
	ttlMin: 60,
	ttlMax: 2592000,
} as const;

/**
 * The generated API routes a media endpoint may never shadow: the forge owns
 * these paths (the BFF health probe, the cache revalidation, the forms route,
 * the preview exchange, the commerce proxy catch-all and the feed routes).
 */
const RESERVED_API_PATHS = new Set( [
	'/api/health',
	'/api/revalidate',
	'/api/forms/submit',
	'/api/preview',
] );

/** `/api/<segments>` — lowercase-safe path segments, no query, no trailing slash. */
const ENDPOINT_PATH = /^\/api(?:\/[A-Za-z0-9._~-]+)+$/;

/**
 * Validate + resolve every declared media endpoint. Throws a NAMED error on the
 * first problem, in profile order — the scaffold runs this before any write.
 */
export function normalizeForgeMediaEndpoints(
	profile: SiteProfile,
	managed: boolean,
	options: { allowLoopback?: boolean } = {}
): ResolvedMediaEndpoint[] {
	const raw = profile.media?.endpoints;
	if ( ! raw || raw.length === 0 ) {
		return [];
	}
	if ( ! managed ) {
		throw new Error(
			'media.endpoints require deploy.runtime: "managed" — a static build has no process to answer a same-origin media endpoint (Proposal 229 §8.45).'
		);
	}
	const seen = new Set< string >();
	const profileHosts = ( profile.media?.hosts ?? [] )
		.map( ( host ) => String( host ).trim().toLowerCase() )
		.filter( ( host ) => host !== '' );
	const feedPaths = new Set(
		( profile.feeds ?? [] )
			.map( ( feed ) => String( feed?.name ?? '' ).trim() )
			.filter( ( name ) => name !== '' )
			.map( ( name ) => `/api/feed/${ name }` )
	);
	return raw.map( ( endpoint, index ) =>
		resolveMediaEndpoint( endpoint, index, seen, profileHosts, feedPaths, options )
	);
}

/** Resolve one endpoint (exported for the unit tests). */
export function resolveMediaEndpoint(
	endpoint: ForgeMediaEndpoint,
	index = 0,
	seen = new Set< string >(),
	profileHosts: string[] = [],
	feedPaths = new Set< string >(),
	options: { allowLoopback?: boolean } = {}
): ResolvedMediaEndpoint {
	const where = `media.endpoints[${ index }]`;
	const path = String( endpoint?.path ?? '' ).trim().replace( /\/+$/, '' );
	if ( path === '' ) {
		throw new Error( `${ where }.path is required — the site-relative route path (e.g. /api/v1/shop/cutout).` );
	}
	if ( ! ENDPOINT_PATH.test( path ) || path.includes( '..' ) ) {
		throw new Error(
			`${ where }.path "${ path }" must be an /api/<segments> path (segments of letters, digits, . _ ~ - ; no query, no "..", no trailing slash).`
		);
	}
	if ( RESERVED_API_PATHS.has( path ) || path.startsWith( '/api/manage/' ) ) {
		throw new Error( `${ where }.path "${ path }" is a forge-owned API route — pick another path.` );
	}
	if ( feedPaths.has( path ) || path.startsWith( '/api/feed/' ) ) {
		throw new Error( `${ where }.path "${ path }" collides with a declared feed route.` );
	}
	if ( seen.has( path ) ) {
		throw new Error( `${ where }.path "${ path }" is declared twice.` );
	}
	seen.add( path );

	const rawUpstream = String( endpoint?.upstream ?? '' ).trim();
	if ( rawUpstream === '' ) {
		throw new Error( `${ where }.upstream is required — the design's own transform URL (an https URL).` );
	}
	let upstream: URL;
	try {
		upstream = assertSafeHttpUrl( rawUpstream, { allowLoopback: options.allowLoopback === true } );
	} catch ( error ) {
		throw new Error( `${ where }.upstream is not a safe URL: ${ ( error as Error ).message }` );
	}
	if ( upstream.protocol !== 'https:' && ! ( options.allowLoopback === true && upstream.hostname === '127.0.0.1' ) ) {
		throw new Error( `${ where }.upstream must be https (got ${ upstream.protocol }) — the route never fetches plaintext.` );
	}
	if ( upstream.hash !== '' ) {
		throw new Error( `${ where }.upstream must not carry a fragment (got ${ upstream.hash }).` );
	}

	const param = String( endpoint?.param ?? MEDIA_ENDPOINT_DEFAULTS.param ).trim();
	if ( ! /^[a-z][a-z0-9_]*$/.test( param ) ) {
		throw new Error( `${ where }.param "${ param }" must be a lowercase query parameter name (e.g. src).` );
	}

	const ttl = endpoint?.ttl ?? MEDIA_ENDPOINT_DEFAULTS.ttl;
	if ( ! Number.isFinite( ttl ) || ttl < MEDIA_ENDPOINT_DEFAULTS.ttlMin || ttl > MEDIA_ENDPOINT_DEFAULTS.ttlMax ) {
		throw new Error(
			`${ where }.ttl must be between ${ MEDIA_ENDPOINT_DEFAULTS.ttlMin } and ${ MEDIA_ENDPOINT_DEFAULTS.ttlMax } seconds (got ${ ttl }).`
		);
	}

	const declaredHosts = Array.isArray( endpoint?.hosts ) ? endpoint.hosts : profileHosts;
	const hosts = Array.from(
		new Set(
			declaredHosts
				.map( ( host ) => String( host ).trim().toLowerCase() )
				.filter( ( host ) => host !== '' )
		)
	);
	if ( hosts.length === 0 ) {
		throw new Error(
			`${ where }.hosts is empty — declare the source image hosts (a hostname, e.g. cdn.shopify.com) or list them in media.hosts.`
		);
	}
	for ( const host of hosts ) {
		// A host, not a URL: a value with a slash or colon would be silently
		// ignored by the runtime allowlist and the route would 400 every image.
		if ( /[/:]/.test( host ) ) {
			throw new Error( `${ where }.hosts entry "${ host }" must be a hostname (no scheme or path).` );
		}
	}

	const fallback = endpoint?.fallback ?? MEDIA_ENDPOINT_DEFAULTS.fallback;
	if ( typeof fallback !== 'boolean' ) {
		throw new Error( `${ where }.fallback must be true or false (got ${ String( fallback ) }).` );
	}

	return {
		path,
		upstream: upstream.href,
		param,
		hosts,
		ttl: Math.trunc( ttl ),
		fallback,
	};
}

/** The filesystem path of the emitted route, relative to the project root. */
export function mediaEndpointRouteFile( endpoint: ResolvedMediaEndpoint ): string {
	return `src/pages${ endpoint.path }.ts`;
}

/**
 * Render one media endpoint route module. Everything is emitted as TEXT — no
 * credentials, no eval'd profile value; the upstream URL and the host allowlist
 * are generated constants.
 */
export function renderMediaEndpointTs( endpoint: ResolvedMediaEndpoint ): string {
	const path = endpoint.path;
	const upstreamLiteral = JSON.stringify( endpoint.upstream );
	const paramLiteral = JSON.stringify( endpoint.param );
	const hostsLiteral = JSON.stringify( endpoint.hosts );
	const ttl = endpoint.ttl;
	const fallbackLiteral = endpoint.fallback ? 'true' : 'false';

	return [
		`// Generated by NV oOS Astro Forge — media endpoint "${ path }" (Proposal 229 §8.45).`,
		'//',
		`// GET ${ path }?${ endpoint.param }=<source image URL>`,
		'//',
		'// A same-origin image transform: the design requests a processed image',
		'// through its own BFF path, so the forged site answers it too. The route is',
		'// the ONLY fetch path — the source image must be https on an allowlisted',
		'// host (loopback http is the local-fixture case) and the transform URL is a',
		'// generated constant, never a query parameter.',
		'//',
		`// Cache: the transformed bytes are kept in-process for ${ ttl }s and the`,
		'// response carries public, max-age / s-maxage / stale-while-revalidate so',
		'// the browser and any CDN cache them too. Fail-soft: when the transform',
		'// upstream fails (rate limit, 5xx, timeout) the ORIGINAL image is served',
		'// instead with a short max-age, so an image never 404s because a transform',
		'// service is busy.',
		"import type { APIRoute } from 'astro';",
		'',
		`const UPSTREAM = ${ upstreamLiteral };`,
		`const PARAM = ${ paramLiteral };`,
		`const ALLOWED_HOSTS = ${ hostsLiteral };`,
		`const TTL_SECONDS = ${ ttl };`,
		`const FALLBACK = ${ fallbackLiteral };`,
		'const UPSTREAM_TIMEOUT_MS = 10000;',
		'const MAX_BYTES = 6 * 1024 * 1024;',
		'const MAX_ENTRIES = 96;',
		'',
		'/** One cached image: the bytes, their media type, when fetched, how. */',
		'interface CachedImage {',
		'\tbody: ArrayBuffer;',
		'\ttype: string;',
		'\tat: number;',
		'\ttransformed: boolean;',
		'}',
		'',
		'// Module-scoped so the cache survives across requests in the same Node',
		'// process (the managed runtime is one long-lived process per site).',
		'const cache = new Map< string, CachedImage >();',
		'const inflight = new Map< string, Promise< CachedImage | null > >();',
		'',
		'/** Loopback http is the local-fixture case; every other host must be https. */',
		'function isLoopback( hostname: string ): boolean {',
		'\treturn hostname === "127.0.0.1" || hostname === "localhost" || hostname === "[::1]" || hostname === "::1";',
		'}',
		'',
		'/** The allowlisted source URL, or null — never throws, never fetches. */',
		'function allowedSource( raw: string ): string | null {',
		'\ttry {',
		'\t\tconst parsed = new URL( raw );',
		'\t\tif ( parsed.protocol !== "https:" && ! ( parsed.protocol === "http:" && isLoopback( parsed.hostname ) ) ) {',
		'\t\t\treturn null;',
		'\t\t}',
		'\t\tif ( ! ALLOWED_HOSTS.includes( parsed.hostname.toLowerCase() ) ) {',
		'\t\t\treturn null;',
		'\t\t}',
		'\t\tparsed.hash = "";',
		'\t\treturn parsed.href;',
		'\t} catch {',
		'\t\treturn null;',
		'\t}',
		'}',
		'',
		'/** Insert into the cache, evicting the oldest entry past MAX_ENTRIES. */',
		'function remember( key: string, image: CachedImage ): void {',
		'\tif ( cache.size >= MAX_ENTRIES ) {',
		'\t\tconst oldest = cache.keys().next().value;',
		'\t\tif ( oldest !== undefined ) {',
		'\t\t\tcache.delete( oldest );',
		'\t\t}',
		'\t}',
		'\tcache.set( key, image );',
		'}',
		'',
		'/** Fetch one image URL; null on any non-image / oversize / transport failure. */',
		'async function fetchImage( url: string, transformed: boolean ): Promise< CachedImage | null > {',
		'\ttry {',
		'\t\tconst response = await fetch( url, {',
		'\t\t\tmethod: "GET",',
		'\t\t\theaders: { accept: "image/*" },',
		'\t\t\tsignal: AbortSignal.timeout( UPSTREAM_TIMEOUT_MS ),',
		'\t\t} );',
		'\t\tif ( ! response.ok ) {',
		'\t\t\treturn null;',
		'\t\t}',
		'\t\tconst type = ( response.headers.get( "content-type" ) ?? "" ).split( ";" )[ 0 ].trim().toLowerCase();',
		'\t\tif ( ! type.startsWith( "image/" ) ) {',
		'\t\t\treturn null;',
		'\t\t}',
		'\t\tconst declared = Number( response.headers.get( "content-length" ) ?? "0" );',
		'\t\tif ( Number.isFinite( declared ) && declared > MAX_BYTES ) {',
		'\t\t\treturn null;',
		'\t\t}',
		'\t\tconst body = await response.arrayBuffer();',
		'\t\tif ( body.byteLength === 0 || body.byteLength > MAX_BYTES ) {',
		'\t\t\treturn null;',
		'\t\t}',
		'\t\treturn { body, type, at: Date.now(), transformed };',
		'\t} catch {',
		'\t\treturn null;',
		'\t}',
		'}',
		'',
		'/** The cached image for `src`, fetching the transform (or the fallback) once. */',
		'async function resolveImage( src: string ): Promise< CachedImage | null > {',
		'\tconst hit = cache.get( src );',
		'\tif ( hit && Date.now() - hit.at < ( hit.transformed ? TTL_SECONDS * 1000 : 600 * 1000 ) ) {',
		'\t\treturn hit;',
		'\t}',
		'\tconst pending = inflight.get( src );',
		'\tif ( pending ) {',
		'\t\treturn pending;',
		'\t}',
		'\tconst task = ( async () => {',
		'\t\tconst transform = new URL( UPSTREAM );',
		'\t\ttransform.searchParams.set( PARAM, src );',
		'\t\tlet image = await fetchImage( transform.href, true );',
		'\t\tif ( ! image && FALLBACK ) {',
		'\t\t\timage = await fetchImage( src, false );',
		'\t\t}',
		'\t\tif ( image ) {',
		'\t\t\tremember( src, image );',
		'\t\t}',
		'\t\treturn image;',
		'\t} )();',
		'\tinflight.set( src, task );',
		'\ttry {',
		'\t\treturn await task;',
		'\t} finally {',
		'\t\tinflight.delete( src );',
		'\t}',
		'}',
		'',
		'export const prerender = false;',
		'',
		'export const GET: APIRoute = async ( { request } ) => {',
		'\tconst target = new URL( request.url );',
		'\tconst raw = ( target.searchParams.get( PARAM ) ?? "" ).trim();',
		'\tconst src = allowedSource( raw );',
		'\tif ( ! src ) {',
		'\t\treturn new Response( "Unsupported image source", {',
		'\t\t\tstatus: 400,',
		'\t\t\theaders: { "content-type": "text/plain; charset=utf-8", "cache-control": "no-store" },',
		'\t\t} );',
		'\t}',
		'\tconst image = await resolveImage( src );',
		'\tif ( ! image ) {',
		'\t\treturn new Response( "", { status: 502, headers: { "cache-control": "no-store" } } );',
		'\t}',
		'\treturn new Response( image.body, {',
		'\t\tstatus: 200,',
		'\t\theaders: {',
		'\t\t\t"content-type": image.type,',
		'\t\t\t"cache-control": image.transformed',
		'\t\t\t\t? `public, max-age=${ TTL_SECONDS }, s-maxage=${ TTL_SECONDS * 30 }, stale-while-revalidate=86400`',
		'\t\t\t\t: "public, max-age=600",',
		'\t\t\t"x-media-endpoint": image.transformed ? "transform" : "fallback",',
		'\t\t},',
		'\t} );',
		'};',
		'',
		'/** Exposed for tests: the route contract. */',
		`export const __mediaEndpoint = { upstream: UPSTREAM, param: PARAM, hosts: ALLOWED_HOSTS, ttl: TTL_SECONDS, fallback: FALLBACK };`,
		'',
	].join( '\n' );
}
