// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 135 Phase 2: the emitted managed surface.
 *
 * These are contract assertions on generated TEXT (the files ship into a
 * customer repo and are never regenerated at runtime), so they pin the
 * security-relevant shape: target namespaces, the rest-param guard, the
 * fail-closed revalidate token, and the Cookie Domain strip.
 *
 * Route-based proxy (not src/fetch.ts) is deliberate: a custom fetch handler
 * makes Astro skip its sessions/actions/middleware/cache handlers.
 */

import { describe, expect, it, afterEach } from 'vitest';
import { spawnSync } from 'node:child_process';
import { mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises';
import net from 'node:net';
import os from 'node:os';
import path from 'node:path';
import {
	DiagnosticCategory,
	ModuleKind,
	ScriptTarget,
	flattenDiagnosticMessageText,
	transpileModule,
} from 'typescript';

const tempDirs: string[] = [];

afterEach( async () => {
	for ( const dir of tempDirs.splice( 0 ) ) {
		await rm( dir, { recursive: true, force: true, maxRetries: 3 } ).catch( () => undefined );
	}
} );

/**
 * Syntax errors in emitted text.
 *
 * These files ship into a customer repo verbatim — `astro build` never parses
 * them at scaffold time — so a broken string only fails later, at
 * `astro check`, in the generated project.
 */
function syntaxErrors( text: string ): string[] {
	const { diagnostics } = transpileModule( text, {
		compilerOptions: { target: ScriptTarget.ES2022, module: ModuleKind.ESNext },
		reportDiagnostics: true,
	} );
	return ( diagnostics ?? [] )
		.filter( ( diagnostic ) => diagnostic.category === DiagnosticCategory.Error )
		.map( ( diagnostic ) => flattenDiagnosticMessageText( diagnostic.messageText, ' ' ) );
}

import {
	renderApiProxyTs,
	renderFormsProxyTs,
	renderManagedGenerated,
	renderMediaProxyTs,
	renderPreviewApiTs,
	renderPreviewPageTs,
	renderProxyHelperTs,
	renderRevalidateTs,
	renderServerShim,
	renderSyncDeployTree,
	renderVerifyDeployTree,
} from '../lib/managed-runtime.ts';

describe( 'managed runtime — proxy helper', () => {
	const src = renderProxyHelperTs();

	it( 'fails closed without a configured target', () => {
		expect( src ).toContain( 'process.env.NVOOS_TARGET_SITE' );
		expect( src ).toContain( 'NVOOS_TARGET_SITE is not configured.' );
		expect( src ).toContain( '{ status: 503 }' );
	} );

	it( 'guards rest params against traversal and absolute paths', () => {
		expect( src ).toContain( 'sanitizeRestPath' );
		expect( src ).toContain( "path.includes('..')" );
		expect( src ).toContain( 'return null;' );
	} );

	it( 'strips Domain from Set-Cookie so cookies stay host-only', () => {
		expect( src ).toContain( 'hostOnlyCookie' );
		expect( src ).toMatch( /Domain=\[\^;\]\+/ );
		expect( src ).toContain( "responseHeaders.delete('set-cookie')" );
	} );

	it( 'strips the upstream framing it has already decoded', () => {
		// The runtime decodes a compressed body but leaves upstream's
		// Content-Encoding/Length on the response. Relayed untouched, they label
		// plain bytes as gzip — and a browser then decodes the file to nothing
		// (eca's logo loaded at 0px while curl showed a healthy 43 KB).
		expect( src ).toContain( 'DECODED_BY_FETCH' );
		expect( src ).toContain( "responseHeaders.delete('content-encoding')" );
		expect( src ).toContain( "responseHeaders.delete('content-length')" );
		expect( src ).toContain( "responseHeaders.delete('transfer-encoding')" );
		// …and the hop asks for identity, so the common case needs no strip.
		expect( src ).toContain( "headers.set('accept-encoding', 'identity')" );
	} );

	it( 'caps a relayed Cache-Control that would outlive the fix', () => {
		// The proxied URL is the CMS's own path, not content-hashed, so a year-long
		// immutable TTL makes a broken answer unreachable by any later fix.
		expect( src ).toContain( 'RELAY_MAX_AGE_SECONDS' );
		expect( src ).toContain( 'capCacheControl' );
		expect( src ).toContain( 'responseHeaders.set("cache-control", capCacheControl(cacheControl))' );
	} );

	it( 'forwards an allowlist instead of the inbound header set', () => {
		// Copied wholesale, the inbound request drags hop-by-hop headers and the
		// edge's own cf-* / x-forwarded-* markers upstream, which a CDN can read
		// as a spoofed request. Only the headers the CMS actually needs cross.
		expect( src ).toContain( 'process.env.ASTRO_SITE' );
		expect( src ).toContain( 'FORWARDED_HEADERS' );
		expect( src ).not.toContain( 'new Headers(request.headers)' );
		expect( src ).toContain( "headers.set('origin', PUBLIC_ORIGIN)" );
		// The commerce bridge keys the server-side Woo cart by this header; a
		// proxy that strips it turns every cart sync into a 400.
		expect( src ).toContain( '"x-nvoos-cart-session"' );
	} );

	it( 'never embeds a credential', () => {
		expect( src ).not.toMatch( /(?:secret|password|api[_-]?key)\s*=/i );
		expect( src ).not.toMatch( /https?:\/\// );
	} );

	it( 'never relays an HTML error page from the CMS for any proxied path', () => {
		// A gated CMS answers an unknown REST/upload path with 404 text/html
		// (its holding page). Relayed, `/api/__forge_probe__` and `/media/...`
		// would carry an HTML body and verify-deploy-tree reads 404 HTML as
		// "the route is missing". The helper turns it into a clean non-HTML 404.
		expect( src ).toMatch( /upstream\.status\s*>=\s*400/ );
		expect( src ).toContain( 'startsWith("text/html")' );
		expect( src ).toContain( "'content-type': 'text/plain; charset=utf-8'" );
	} );

	it( 'bounds every upstream call and types the failure', () => {
		// A hung CMS must not hold the worker, and a dead one must not surface
		// as an unhandled 500. RFC 9110: 504 when no timely answer arrived,
		// 502 when no valid answer arrived at all.
		expect( src ).toContain( 'AbortSignal.timeout(UPSTREAM_TIMEOUT_MS)' );
		expect( src ).toContain( 'NVOOS_PROXY_TIMEOUT_MS' );
		expect( src ).toContain( '} catch (error) {' );
		expect( src ).toContain( 'proxyFailure' );
		expect( src ).toContain( 'upstream_timeout' );
		expect( src ).toContain( 'upstream_unreachable' );
	} );
} );

describe( 'managed runtime — proxy routes', () => {
	it( 'maps /api/* onto the commerce contract', () => {
		const src = renderApiProxyTs();
		expect( src ).toContain( '`/wp-json/nvoos-commerce/v1/${rest}`' );
		expect( src ).toContain( "import { proxyToWordPress, sanitizeRestPath } from '../../lib/managed-proxy';" );
		expect( src ).toContain( 'export const ALL: APIRoute' );
		expect( src ).toContain( 'export const prerender = false;' );
	} );

	it( 'maps /api/forms/submit onto the forge bridge', () => {
		const src = renderFormsProxyTs();
		expect( src ).toContain( "'/wp-json/nvoos-forge/v1/forms/submit'" );
		expect( src ).toContain( '../../../lib/managed-proxy' );
	} );

	it( 'keeps the default bridge route free of the fallback', () => {
		const src = renderFormsProxyTs();
		expect( src ).not.toContain( 'deliverDirect' );
		expect( src ).not.toContain( 'submissionMessage' );
	} );

	it( 'falls back to provider delivery only when the profile asks', () => {
		const src = renderFormsProxyTs( { fallback: 'direct' } );
		// Same bridge route, plus the payload contract both modes share.
		expect( src ).toContain( "'/wp-json/nvoos-forge/v1/forms/submit'" );
		expect( src ).toContain( 'deliverDirect' );
		expect( src ).toContain( 'readSubmissionFields' );
		expect( src ).toContain( 'submissionMessage' );
		// The bridge hop consumes the body, so a copy must exist first.
		expect( src ).toContain( 'const copy = request.clone();' );
	} );

	it( 'falls back on a fault, never on the bridge own answer', () => {
		const src = renderFormsProxyTs( { fallback: 'direct' } );
		// < 500 keeps 2xx/3xx/4xx: validation, the bridge throttle and the no-JS
		// redirect are answers the visitor must see untouched. 501 is kept too —
		// the bridge is up but has no handler, which is a config fault.
		expect( src ).toContain( 'if ( response.status < 500 || response.status === 501 ) {' );
		expect( src ).toContain( 'return response;' );
	} );

	it( 'opens a breaker so an outage costs one timeout, not one per visitor', () => {
		const src = renderFormsProxyTs( { fallback: 'direct' } );
		expect( src ).toContain( 'BREAKER_THRESHOLD' );
		expect( src ).toContain( 'BREAKER_OPEN_MS' );
		expect( src ).toContain( 'circuit open' );
	} );

	it( 'emits syntactically valid TypeScript in both shapes', () => {
		expect( syntaxErrors( renderProxyHelperTs() ) ).toEqual( [] );
		expect( syntaxErrors( renderFormsProxyTs() ) ).toEqual( [] );
		expect( syntaxErrors( renderFormsProxyTs( { fallback: 'direct' } ) ) ).toEqual( [] );
	} );

	it( 'maps /media/* onto the uploads directory', () => {
		const src = renderMediaProxyTs();
		expect( src ).toContain( '`/wp-content/uploads/${rest}`' );
		expect( src ).toContain( '../../lib/managed-proxy' );
		expect( src ).toContain( 'x-nvoos-media-placeholder' );
	} );

	it( 'never relays an HTML error page from the CMS as a media asset', () => {
		// A 404/503 + text/html from the CMS (maintenance/coming-soon holding
		// page) must become a clean non-HTML 404 — otherwise an image URL gets an
		// HTML body and a route check cannot tell it from a missing route.
		const src = renderMediaProxyTs();
		expect( src ).toMatch( /upstream\.status\s*>=\s*400/ );
		expect( src ).toContain( "'content-type': 'text/plain; charset=utf-8'" );
		expect( src ).toContain( 'status: 404' );
	} );
} );

describe( 'managed runtime — revalidate endpoint', () => {
	const src = renderRevalidateTs();

	it( 'is disabled when no token is configured', () => {
		expect( src ).toContain( 'if (!TOKEN)' );
		expect( src ).toContain( 'status: 503' );
	} );

	it( 'rejects a wrong bearer token', () => {
		expect( src ).toContain( '`Bearer ${TOKEN}`' );
		expect( src ).toContain( 'status: 401' );
	} );

	it( 'invalidates by tag or path and validates the body', () => {
		expect( src ).toContain( 'cache.invalidate({ tags })' );
		expect( src ).toContain( 'cache.invalidate({ path })' );
		expect( src ).toContain( 'status: 400' );
	} );

	it( 'is server-rendered, never prerendered', () => {
		expect( src ).toContain( 'export const prerender = false;' );
	} );
} );

describe( 'managed runtime — preview (Proposal 135 Phase 5)', () => {
	describe( 'token exchange /api/preview', () => {
		const src = renderPreviewApiTs();

		it( 'stores the bridge token in a HOST-ONLY cookie', () => {
			expect( src ).toContain( "const COOKIE = 'nvoos_preview';" );
			expect( src ).toContain( 'httpOnly: true' );
			expect( src ).toContain( "sameSite: 'lax'" );
			// No Domain attribute anywhere: a domain cookie would leak to siblings.
			expect( src ).not.toContain( 'domain:' );
		} );

		it( 'accepts only a plain slug and redirects to the preview page', () => {
			expect( src ).toContain( 'safeSlug' );
			expect( src ).toMatch( /\^\[a-z0-9\]\+\(\?:\-\[a-z0-9\]\+\)\*\$/ );
			expect( src ).toContain( 'redirect(`/preview/${slug}/`, 302)' );
		} );

		it( 'is never cached', () => {
			expect( src ).toContain( "response.headers.set('cache-control', 'no-store')" );
		} );

		it( 'never verifies or mints a token (no key material on the frontend)', () => {
			expect( src ).not.toMatch( /(?:secret|hmac|hash_hmac|salt)\s*[=:(]/i );
		} );
	} );

	describe( 'draft-aware page /preview/<slug>/', () => {
		const src = renderPreviewPageTs();

		it( 'opens with a frontmatter fence (an .astro file needs one)', () => {
			expect( src.startsWith( '---\n' ) ).toBe( true );
			expect( src.split( '\n---\n' ) ).toHaveLength( 2 );
		} );

		it( 'is server-rendered and reads the host-only cookie', () => {
			expect( src ).toContain( 'export const prerender = false;' );
			expect( src ).toContain( 'Astro.cookies.get(COOKIE)' );
		} );

		it( 'asks the bridge for exactly the token\'s document', () => {
			expect( src ).toContain( 'preview_token: token' );
			expect( src ).toContain( "'where[slug][equals]': slug" );
			expect( src ).toContain( "entry.source === 'local'" );
		} );

		it( 'is never indexed and never cached', () => {
			expect( src ).toContain( "NO_STORE = 'private, no-store'" );
			expect( src ).toContain( "NO_INDEX = 'noindex, nofollow'" );
			expect( src ).toContain( 'x-robots-tag' );
		} );

		it( 'sanitizes before injecting the body', () => {
			expect( src ).toContain( 'sanitizeHtml(raw.html)' );
		} );
	} );
} );

describe( 'managed runtime — entry + deploy tree', () => {
	it( 'emits the managed flag the SSR routes guard on', () => {
		expect( renderManagedGenerated( true ) ).toContain( 'export const MANAGED = true;' );
		expect( renderManagedGenerated( false ) ).toContain( 'export const MANAGED = false;' );
	} );

	it( 'entry boots the Astro node adapter output', () => {
		expect( renderServerShim() ).toContain( "await import( './dist/server/entry.mjs' );" );
		expect( renderServerShim() ).not.toContain( "import './dist/server/entry.mjs';" );
		expect( syntaxErrors( renderServerShim() ) ).toEqual( [] );
	} );

	it( 'names a port conflict instead of crash-looping on it', async () => {
		// Every app on a shared Velocity server defaults to 3000. The loser
		// crash-loops with an opaque "at least 15 restart(s) detected" while Nginx
		// serves the other site. The guard must fire, before the adapter boots.
		const dir = await mkdtemp( path.join( os.tmpdir(), 'forge-entry-' ) );
		tempDirs.push( dir );
		await mkdir( path.join( dir, 'dist', 'server' ), { recursive: true } );
		await writeFile( path.join( dir, 'dist', 'server', 'entry.mjs' ), "console.log('adapter booted');\n", 'utf8' );
		await writeFile( path.join( dir, 'server.js' ), renderServerShim(), 'utf8' );

		const occupied = net.createServer();
		await new Promise<void>( ( resolve ) => occupied.listen( 0, '127.0.0.1', () => resolve() ) );
		const port = ( occupied.address() as net.AddressInfo ).port;

		const blocked = spawnSync( process.execPath, [ 'server.js' ], {
			cwd: dir,
			env: { ...process.env, PORT: String( port ), HOST: '127.0.0.1' },
			encoding: 'utf8',
			timeout: 20000,
		} );
		expect( blocked.status ).toBe( 1 );
		expect( blocked.stderr ).toContain( `PORT ${ port } is already in use` );
		expect( blocked.stderr ).toContain( 'Set a unique Application Port' );
		expect( blocked.stdout ).not.toContain( 'adapter booted' );

		occupied.close();
	} );

	it( 'boots the adapter when the port is free', async () => {
		const dir = await mkdtemp( path.join( os.tmpdir(), 'forge-entry-' ) );
		tempDirs.push( dir );
		await mkdir( path.join( dir, 'dist', 'server' ), { recursive: true } );
		await writeFile( path.join( dir, 'dist', 'server', 'entry.mjs' ), "console.log('adapter booted');\n", 'utf8' );
		await writeFile( path.join( dir, 'server.js' ), renderServerShim(), 'utf8' );

		// Hand the shim a port we just released. The probe binds it, closes, and
		// the adapter must then be able to take it — a guard that kept the socket
		// would make the adapter's bind fail, so this asserts the release.
		const broker = net.createServer();
		await new Promise<void>( ( resolve ) => broker.listen( 0, '127.0.0.1', () => resolve() ) );
		const port = ( broker.address() as net.AddressInfo ).port;
		await new Promise<void>( ( resolve ) => broker.close( () => resolve() ) );

		const result = spawnSync( process.execPath, [ 'server.js' ], {
			cwd: dir,
			env: { ...process.env, PORT: String( port ), HOST: '127.0.0.1' },
			encoding: 'utf8',
			timeout: 20000,
		} );
		expect( result.stdout ).toContain( 'adapter booted' );
		expect( result.stderr ).not.toContain( 'already in use' );
	} );

	it( 'deploy-tree assembly requires dist/ and server.js and writes a start script', () => {
		const src = renderSyncDeployTree();
		expect( src ).toContain( "join(root, 'dist')" );
		expect( src ).toContain( "join(root, 'server.js')" );
		expect( src ).toContain( "start: 'node server.js'" );
		expect( src ).toContain( 'dist/ is missing' );
		expect( src ).toContain( 'server.js is missing' );
	} );
} );

describe( 'managed runtime — deploy tree package.json', () => {
	it( 'emits a shell-safe no-op build script', () => {
		const src = renderSyncDeployTree();
		// npm runs scripts through `sh -c`; an unquoted `(` is a syntax
		// error, and Velocity reports the whole deploy as failed.
		expect( src ).toContain( ' "process.exit(0)"' );
		expect( src ).not.toContain( 'node -e process.exit(0)' );
		} );

	it( 'carries the project dependencies and its lockfile', () => {
		const src = renderSyncDeployTree();
		// The Astro node adapter externalizes its runtime (cookie, devalue,
		// send, unstorage, @oslojs/encoding…). A manifest with no deps makes
		// Velocity install nothing and `node server.js` dies with
		// ERR_MODULE_NOT_FOUND — the release never promotes and the app keeps
		// serving an older build (2026-11-10).
		expect( src ).toContain( 'projectPkg.dependencies' );
		expect( src ).toContain( '\t\t\tdependencies,' );
		expect( src ).toContain( 'package-lock.json' );
		expect( src ).toContain( "join(root, 'package.json')" );
	} );

	it( 'refuses to assemble a tree whose project declares no dependencies', () => {
		const src = renderSyncDeployTree();
		expect( src ).toContain( 'package.json declares no dependencies' );
		expect( src ).toContain( 'process.exit(1);' );
	} );

	it( 'fails closed when the build imports a package outside the declared closure', () => {
		const src = renderSyncDeployTree();
		expect( src ).toContain( 'reachable' );
		expect( src ).toContain( 'the build imports packages the manifest does not declare' );
	} );
} );

describe( 'managed runtime — deploy-tree boot gate', () => {
	const src = renderVerifyDeployTree();

	it( 'installs from the emitted manifest and starts the entry', () => {
		expect( src ).toContain( "join(root, '.deploy')" );
		expect( src ).toContain( "'install', '--omit=dev'" );
		expect( src ).toContain( "spawn(process.execPath, ['server.js']" );
	} );

	it( 'fails closed without the assembled tree', () => {
		expect( src ).toContain( 'run scripts/sync-deploy-tree.mjs first' );
	} );

	it( 'treats any HTTP answer as booted (the CMS may be unreachable from the runner)', () => {
		expect( src ).toContain( 'res.statusCode' );
		expect( src ).toContain( 'no HTTP response on port' );
	} );

	it( 'refuses a 2xx that names an encoding the body does not carry', () => {
		// The one failure a status-and-bytes check cannot see: the runtime decodes
		// the CMS response, the proxy relays upstream's content-encoding anyway,
		// and the browser decodes plain bytes to nothing. Every probe stayed green
		// while eca's logo rendered at 0px.
		expect( src ).toContain( 'const MAGIC = { gzip: "1f8b"' );
		expect( src ).toContain( 'answer.head.startsWith(magic)' );
		expect( src ).toContain( 'so a browser loads it as 0 bytes' );
	} );

	it( 'never fails a passing gate on Windows temp cleanup', () => {
		expect( src ).toContain( 'maxRetries' );
		expect( src ).toContain( '// best effort — the OS reclaims it' );
	} );
} );
