#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
// ---------------------------------------------------------------------------
// check-astro-app-parity.mjs — cross-app contract drift detector
// (examples/nvoos-astro-forge ↔ examples/nvoos-astro-velocity).
//
// The two Astro products share a CONTRACT but not code: the forge GENERATES
// sites, the velocity storefront is hand-built. Neither app's own suite can see
// the other tree, so drift is invisible without this check. Same discipline as
// `bin/check-chat-parity.php` (legacy chat ↔ lib/core) and the base+pro → CG-Pro
// port verifier: compare implementations directly, and make every difference
// DELIBERATE and written down here.
//
// Run as: node bin/check-astro-app-parity.mjs
//
// Exit codes (mirroring check-chat-parity.php):
//   0 - parity: no drift
//   1 - drift: a contract difference that is not declared below
//   2 - cannot verify: the modules under test could not be loaded (missing deps)
//
// Node >= 22.18 / 23 / 24 strips TypeScript types natively, so this imports the
// .ts sources directly — no build step, no tsconfig resolution, no vitest. The
// only runtime dependency (htmlparser2, via the forge's llms module) resolves
// from the forge tree, so `npm ci` there is enough.
// ---------------------------------------------------------------------------

import { existsSync, readFileSync, readdirSync } from 'node:fs';

// Loaded with `await import()` rather than static imports because static
// imports are RESOLVED before any statement in this file executes: a bare
// `git worktree` checkout with no node_modules would abort with an opaque
// ERR_MODULE_NOT_FOUND stack and exit 1 — reading as "drift found" when the
// truth is "could not check". Dynamic imports put this preflight in front of
// resolution and give that state its own exit code.
if ( ! existsSync( new URL( '../examples/nvoos-astro-forge/node_modules/htmlparser2/package.json', import.meta.url ) ) ) {
	console.error( 'astro app parity: cannot verify — the forge dependencies are missing.' );
	console.error( '  run `npm ci` in examples/nvoos-astro-forge (the only install this check needs).' );
	process.exit( 2 );
}

let forgeTypes, forgeLlms, velocityKindsModule, velocityLlms;
try {
	[ forgeTypes, forgeLlms, velocityKindsModule, velocityLlms ] = await Promise.all( [
		import( '../examples/nvoos-astro-forge/lib/types.ts' ),
		import( '../examples/nvoos-astro-forge/lib/llms.ts' ),
		import( '../examples/nvoos-astro-velocity/src/lib/content/section-kinds.ts' ),
		import( '../examples/nvoos-astro-velocity/src/lib/llms.ts' ),
	] );
} catch ( error ) {
	console.error( `astro app parity: cannot verify — loading the app modules failed: ${ error.message }` );
	console.error( '  run `npm ci` in examples/nvoos-astro-forge; velocity modules must stay dependency-free.' );
	process.exit( 2 );
}

const { SECTION_KINDS: FORGE_KINDS } = forgeTypes;
const { composeLlmsTxt: forgeCompose } = forgeLlms;
const { SECTION_KINDS: VELOCITY_KINDS } = velocityKindsModule;
const { composeLlmsTxt: velocityCompose } = velocityLlms;

const failures = [];
const check = (ok, label, detail) => {
	if (ok) {
		console.log(`  ok   ${label}`);
		return;
	}
	console.log(`  FAIL ${label}`);
	if (detail) console.log(`       ${detail}`);
	failures.push(label);
};

// ---------------------------------------------------------------------------
// 1. llms.txt format parity.
//
// The ONE declared behavioural difference: the default link target. The forge
// always emits markdown links (it generates those routes); velocity defaults to
// HTML because only products/pages/posts have a `.md` route there. Everything
// else must be byte-identical.
// ---------------------------------------------------------------------------

const ORIGIN = 'https://example.com';

const BASE_INPUT = {
	name: 'Acme',
	summary: 'A test site.',
	origin: ORIGIN,
	pages: [{ path: '/about/', title: 'About', note: 'Who we are' }],
	products: [{ path: '/p/1/', title: 'Sofa' }],
	posts: [{ path: '/blog/1/', title: 'Hello' }],
	optional: [{ path: '/contact/', title: 'Contact' }],
	extra: 'Extra prose.',
};

const FIXTURES = [
	['all sections', BASE_INPUT],
	['no optional section', { ...BASE_INPUT, optional: [] }],
	[
		'entry order does not affect output (sorted by path)',
		{
			...BASE_INPUT,
			pages: [
				{ path: '/z/', title: 'Z' },
				{ path: '/a/', title: 'A' },
				{ path: '/m/', title: 'M' },
			],
		},
	],
	[
		'long note is word-bounded and clipped',
		{
			...BASE_INPUT,
			pages: [{ path: '/long/', title: 'Long', note: `${'word '.repeat(40).trim()} end` }],
		},
	],
	['brackets are stripped from titles', { ...BASE_INPUT, pages: [{ path: '/b/', title: 'A [bracketed] title' }] }],
	[
		'blank title entries are dropped',
		{
			...BASE_INPUT,
			pages: [
				{ path: '/ok/', title: 'Kept' },
				{ path: '/blank/', title: '   ' },
			],
		},
	],
];

console.log('llms.txt format parity (forge === velocity with variant: "markdown")');
for (const [label, input] of FIXTURES) {
	const forge = forgeCompose(input);
	const velocity = velocityCompose({ ...input, variant: 'markdown' });
	check(velocity === forge, label, velocity === forge ? '' : firstDiff(forge, velocity));
}

console.log('default variant differs ONLY in link targets');
{
	const html = velocityCompose(BASE_INPUT);
	const markdown = velocityCompose({ ...BASE_INPUT, variant: 'markdown' });
	const normalise = (doc) => doc.replace(/\]\([^)]*\)/g, '](LINK)');
	check(
		normalise(html) === normalise(markdown),
		'format is identical once link targets are normalised',
		firstDiff(normalise(html), normalise(markdown))
	);
	check(!/\/index\.md\)/.test(html), 'default variant links HTML (no /index.md)');
	check(/\/index\.md\)/.test(markdown), 'markdown variant links /index.md');
}

// ---------------------------------------------------------------------------
// 2. data-section vocabulary parity.
//
// Each app declares its own list — deliberately: the forge does not generate
// faq/tabs/product-grid/promotion bands, and velocity does not generate
// cta/logo-cloud/form bands. The relation must be exactly:
//     each list = (shared) ∪ (its own declared extras)
// Adding a kind to EITHER app therefore fails until it is declared here, which
// is the point: a new kind is a cross-product decision (`stats` vs `stat` and
// `product-grid` vs `productGrid` were both made deliberately).
// ---------------------------------------------------------------------------

const SHARED = [
	'hero',
	'testimonial',
	'stats',
	'comparison',
	'steps',
	'team',
	// The 3D product viewer (2026-11-17). A forged storefront band and a
	// hand-built velocity block emit the SAME `data-section`, so the kind is a
	// cross-product decision rather than an app-local extra — and both spell it
	// `model-3d` (the forge's SECTION_KINDS and velocity's section-kinds.ts).
	'model-3d',
	// The image grid (2026-12-04). The forge's design renderer emits `gallery`
	// bands and velocity's GalleryBlock renders the same kind, so this is a
	// cross-product value, not an app-local extra.
	'gallery',
];

const FORGE_ONLY = [
	'feature-grid',
	'icon-list',
	'logo-cloud',
	'cta',
	'text',
	'form',
	'raw',
	'pricing',
	'marquee',
	'content',
	// A builder's accordion band (a repeated title + collapsed panel list). The
	// forge rebuilds it from the source's own resting visibility; velocity has
	// no accordion band, so it is forge-only by design.
	'accordion',
];

const VELOCITY_ONLY = [
	'image',
	'faq',
	'tabs',
	'product-grid',
	'promotion',
	'chart',
	'calendar',
	'diagram',
	// Apparel/POD measurement table. Velocity renders it from an authored
	// `sizeGuide` block; the forge has no size-chart band to rebuild yet, so it
	// stays velocity-only until a forge renderer exists.
	'size-guide',
	// Reservations. Velocity renders a server-rendered form that consumes the
	// public availability route; a forged static site has no reservation
	// service binding, so the kind stays velocity-only.
	'booking',
];

const sameSet = (a, b) => {
	const as = [...a].sort();
	const bs = [...b].sort();
	return as.length === bs.length && as.every((value, index) => value === bs[index]);
};

console.log('data-section vocabulary parity');
check(
	sameSet(FORGE_KINDS, [...SHARED, ...FORGE_ONLY]),
	'forge kinds = shared + forge-only',
	`forge has [${[...FORGE_KINDS].sort().join(', ')}]`
);
check(
	sameSet(VELOCITY_KINDS, [...SHARED, ...VELOCITY_ONLY]),
	'velocity kinds = shared + velocity-only',
	`velocity has [${[...VELOCITY_KINDS].sort().join(', ')}]`
);
check(SHARED.length > 0, 'the shared set is non-empty');
check(
	SHARED.every((kind) => FORGE_KINDS.includes(kind) && VELOCITY_KINDS.includes(kind)),
	'shared kinds exist on both sides and are spelled identically'
);
check(
	[...FORGE_ONLY, ...VELOCITY_ONLY].every((kind) => !SHARED.includes(kind)),
	'no kind is declared as both shared and app-only'
);

// ---------------------------------------------------------------------------
// 3. Shared form-delivery module — BYTE identity.
//
// `mail.ts` is the provider transport BOTH products ship: the forge vendors it
// into a generated site (`forms.delivery: 'direct'`) and velocity imports it at
// src/lib/mail.ts. It is deliberately a COPY, not a shared package — a generated
// site must build standalone, and a published storefront must not depend on the
// forge tree. Copies drift, so this asserts byte identity: edit one, copy it to
// the other, and the gate stays green.
//
// What is NOT gated is the endpoint around it. The forge's is emitted as source
// (lib/forms-direct.ts + the shared lib/forms.ts payload contract); velocity's is
// hand-written (src/pages/forms/submit.ts + src/lib/forms.ts). Same guards,
// different frame — the divergence is declared in reference/email-delivery.md.
// ---------------------------------------------------------------------------

const MAIL_FORGE = 'examples/nvoos-astro-forge/lib/mail.ts';
const MAIL_VELOCITY = 'examples/nvoos-astro-velocity/src/lib/mail.ts';
const FORGE_ENDPOINT_SRC = [
	'examples/nvoos-astro-forge/lib/forms-direct.ts',
	// The guard markers (body cap, idempotency key, reply-to) live in the
	// contract both delivery modes share, exactly like velocity's guards file.
	'examples/nvoos-astro-forge/lib/forms.ts',
];
const VELOCITY_ENDPOINT = 'examples/nvoos-astro-velocity/src/pages/forms/submit.ts';
const VELOCITY_GUARDS = 'examples/nvoos-astro-velocity/src/lib/forms.ts';

console.log('shared form-delivery module (byte identity)');
{
	const forgeMail = readFileSync(new URL(`../${MAIL_FORGE}`, import.meta.url), 'utf8');
	const velocityMail = readFileSync(new URL(`../${MAIL_VELOCITY}`, import.meta.url), 'utf8');
	check(
		velocityMail === forgeMail,
		'mail.ts is byte-identical in both apps',
		velocityMail === forgeMail
			? ''
			: `${MAIL_FORGE} and ${MAIL_VELOCITY} have diverged — copy one over the other`
	);

	// The endpoint must keep reading the RUNTIME environment: import.meta.env is
	// a build-time snapshot, so a key injected after the build would be invisible.
	const endpoint = readFileSync(new URL(`../${VELOCITY_ENDPOINT}`, import.meta.url), 'utf8');
	check(
		/runtimeEnv\(\)/.test(endpoint),
		'velocity endpoint reads the runtime environment',
		`${VELOCITY_ENDPOINT} no longer calls runtimeEnv()`
	);
}

// ---------------------------------------------------------------------------
// 4. Guard-sequence parity.
//
// The endpoints are NOT shared source — the forge's is emitted, velocity's is
// hand-written — but they must carry the same guards. Order may differ; a guard
// that exists on one side only is the drift this catches, because it is exactly
// how "we fixed the spam problem" becomes true for one product and false for the
// other. Adding a guard therefore means adding it in BOTH trees (and the marker
// here).
// ---------------------------------------------------------------------------

const GUARD_MARKERS = [
	[/honeypot/, 'honeypot field'],
	[/timestamp/, 'time-trap timestamp'],
	[/64 \* 1024/, '64 KB body cap'],
	[/429/, 'throttle response'],
	// The key comes from the proxy-aware client address, not the socket peer:
	// behind the platform proxy the peer is one address for every visitor.
	[/x-forwarded-for/i, 'proxy-aware client address'],
	[/idempotenc/i, 'idempotency key'],
	[/replyTo/i, 'reply-to'],
];

console.log('form-endpoint guard parity');
{
	const forge = FORGE_ENDPOINT_SRC.map((file) => readFileSync(new URL(`../${file}`, import.meta.url), 'utf8')).join('\n');
	const velocity = [
		readFileSync(new URL(`../${VELOCITY_ENDPOINT}`, import.meta.url), 'utf8'),
		readFileSync(new URL(`../${VELOCITY_GUARDS}`, import.meta.url), 'utf8'),
	].join('\n');

	for (const [pattern, label] of GUARD_MARKERS) {
		const inForge = pattern.test(forge);
		const inVelocity = pattern.test(velocity);
		check(
			inForge && inVelocity,
			`both endpoints keep the ${label}`,
			`missing from ${[inForge ? '' : 'forge', inVelocity ? '' : 'velocity'].filter(Boolean).join(' and ')}`
		);
	}
}

// ---------------------------------------------------------------------------
// 5. MCP surface parity.
//
// Both apps expose an MCP server, but they are DIFFERENT products: the forge's
// tools drive site generation (`site_*`, `scaffold_*`, `deploy*`), velocity's
// drive a live storefront (`cms_*`, `content_*`, `theme_*`). Identical tool
// lists are therefore not the contract. The contract is the RUNTIME they share,
// because an agent must get the same meaning from either mount:
//
//   a. the annotation presets (`READ_ONLY_TOOL` … `DESTRUCTIVE_WRITE_TOOL`) must
//      carry the same hints on both sides — `readOnlyHint` may never mean
//      different things in two products,
//   b. the request pipeline must keep the same fail-closed ORDER (rate limit →
//      Host → Origin → write auth) and the same JSON-RPC codes,
//   c. a tool NAME present in both apps is a cross-product decision: either it
//      is genuinely the same tool (`SHARED_MCP_TOOLS` → identical title +
//      annotations) or the collision is declared with a reason.
//
// (c) is the forward guard: when the managed forge tier ships its `/mcp`
// surface (the velocity design/ops slices are the intended source), every
// tool it copies must move into `SHARED_MCP_TOOLS` here — otherwise this gate
// fails the moment a name appears on both sides unclassified.
// ---------------------------------------------------------------------------

/** Tools both apps expose with IDENTICAL semantics (title + annotations). */
const SHARED_MCP_TOOLS = [];

// Proposal 223 — `feed_list` / `feed_get` (read-only live-feed inspection) are
// forge-only today. No declaration is needed while velocity has neither name;
// the forward guard above applies the moment one appears on both sides: move
// it into SHARED_MCP_TOOLS (if identical) or declare it in MCP_NAME_COLLISIONS.

/** Same name, deliberately different products/semantics — reason required. */
const MCP_NAME_COLLISIONS = [
	{
		name: 'rebuild_trigger',
		reason:
			'forge: POSTs a signed request to a site running nvoos-forge-bridge (vault-held URL/secret, open-world write). velocity: POSTs {} to NVOOS_REBUILD_WEBHOOK_URL (idempotent write). Same verb, different backend and different credential source.',
	},
];

/** `export const X: ToolAnnotations = { … };` → hint map. */
function parseAnnotationPresets( source ) {
	const presets = new Map();
	for ( const match of source.matchAll( /export const ([A-Z][A-Z0-9_]*):\s*ToolAnnotations\s*=\s*\{([\s\S]*?)\};/g ) ) {
		const body = match[ 2 ];
		const hint = ( key ) => {
			const found = new RegExp( `${ key }:\\s*(true|false)` ).exec( body );
			return found ? found[ 1 ] === 'true' : undefined;
		};
		presets.set( match[ 1 ], {
			readOnlyHint: hint( 'readOnlyHint' ),
			destructiveHint: hint( 'destructiveHint' ),
			idempotentHint: hint( 'idempotentHint' ),
			openWorldHint: hint( 'openWorldHint' ),
		} );
	}
	return presets;
}

/** Read every `.ts` under a directory, concatenated (source order). */
function readSources( relativeDir ) {
	const dir = new URL( `../${ relativeDir }/`, import.meta.url );
	return readdirSync( dir )
		.filter( ( file ) => file.endsWith( '.ts' ) )
		.sort()
		.map( ( file ) => readFileSync( new URL( file, dir ), 'utf8' ) )
		.join( '\n' );
}

/** Forge tool literals: `name: '…', title: '…', …, annotations: PRESET,`. */
function parseForgeMcpTools( source ) {
	const tools = new Map();
	for ( const chunk of source.split( /\n\t\tname:\s*'/ ).slice( 1 ) ) {
		const end = chunk.indexOf( "'" );
		if ( end < 0 ) continue;
		const name = chunk.slice( 0, end );
		if ( ! /^[a-z][a-z0-9_]*$/.test( name ) ) continue;
		tools.set( name, {
			title: /title:\s*'((?:\\.|[^'\\])*)'/.exec( chunk )?.[ 1 ],
			annotations: /annotations:\s*([A-Z][A-Z0-9_]*)/.exec( chunk )?.[ 1 ],
		} );
	}
	return tools;
}

/** Velocity tools: `server.registerTool('name', { title: '…', … annotations: PRESET,`. */
function parseVelocityMcpTools( source ) {
	const tools = new Map();
	for ( const chunk of source.split( /registerTool\(\s*/ ).slice( 1 ) ) {
		const name = /^'([a-z][a-z0-9_]*)'/.exec( chunk )?.[ 1 ];
		if ( ! name ) continue;
		tools.set( name, {
			title: /title:\s*'((?:\\.|[^'\\])*)'/.exec( chunk )?.[ 1 ],
			annotations: /annotations:\s*([A-Z][A-Z0-9_]*)/.exec( chunk )?.[ 1 ],
		} );
	}
	return tools;
}

const FORGE_MCP_UTIL = 'examples/nvoos-astro-forge/mcp/util.ts';
const VELOCITY_MCP_UTIL = 'examples/nvoos-astro-velocity/mcp/tools/util.ts';
const FORGE_MCP_BFF = 'examples/nvoos-astro-forge/mcp/bff.ts';
const VELOCITY_MCP_BFF = 'examples/nvoos-astro-velocity/mcp/bff.ts';
const SITE_MCP_DIR = 'examples/nvoos-astro-forge/templates/site-mcp';
const SITE_MCP_UTIL = `${ SITE_MCP_DIR }/tools/util.ts`;
const SITE_MCP_BFF = `${ SITE_MCP_DIR }/bff.ts`;

/** Tools the site template copies from velocity with identical semantics. */
const SITE_MCP_SHARED = [
	'site_status',
	'preview_url',
	'content_list',
	'content_get',
	'content_create',
	'content_update',
	'content_delete',
	'rebuild_trigger',
	'tokens_get',
	'contrast_check',
];

/** Site-only tools (no velocity equivalent). */
const SITE_ONLY_MCP_TOOLS = [ 'eca_list', 'eca_get', 'eca_availability' ];

console.log( 'MCP annotation presets' );
{
	const forge = parseAnnotationPresets( readFileSync( new URL( `../${ FORGE_MCP_UTIL }`, import.meta.url ), 'utf8' ) );
	const velocity = parseAnnotationPresets( readFileSync( new URL( `../${ VELOCITY_MCP_UTIL }`, import.meta.url ), 'utf8' ) );
	check( forge.size > 0 && velocity.size > 0, 'both apps define annotation presets' );
	check( sameSet( [ ...forge.keys() ], [ ...velocity.keys() ] ), 'the preset set is identical', `forge=[${[ ...forge.keys() ].sort()}] velocity=[${[ ...velocity.keys() ].sort()}]` );
	for ( const [ name, hints ] of forge ) {
		const other = velocity.get( name );
		check( Boolean( other ), `${ name } exists on both sides` );
		if ( ! other ) continue;
		const same = [ 'readOnlyHint', 'destructiveHint', 'idempotentHint', 'openWorldHint' ].every( ( key ) => hints[ key ] === other[ key ] );
		check( same, `${ name } carries the same hints`, `forge=${JSON.stringify( hints )} velocity=${JSON.stringify( other )}` );
		check( hints.readOnlyHint !== undefined && hints.openWorldHint !== undefined, `${ name } declares every hint` );
	}
}

console.log( 'MCP request-pipeline parity (fail-closed order)' );
{
	const ORDER = [
		[ /limiter\.allow\(/, 'per-IP rate limit' ],
		[ /validateHost\(/, 'Host validation' ],
		[ /validateOrigin\(/, 'Origin validation' ],
		[ /authorizeRequest\(/, 'write-auth gate' ],
	];
	for ( const [ path, label ] of [
		[ FORGE_MCP_BFF, 'forge' ],
		[ VELOCITY_MCP_BFF, 'velocity' ],
	] ) {
		const source = readFileSync( new URL( `../${ path }`, import.meta.url ), 'utf8' );
		let previous = -1;
		let ordered = true;
		for ( const [ pattern, gate ] of ORDER ) {
			const index = source.search( pattern );
			check( index >= 0, `${ label } keeps the ${ gate }`, `${ path } no longer matches ${ pattern }` );
			if ( index <= previous ) ordered = false;
			previous = index;
		}
		check( ordered, `${ label } runs the gates in order (rate → Host → Origin → auth)` );
		check( source.includes( '-32029' ), `${ label } returns -32029 for rate limiting` );
		check( source.includes( '-32001' ), `${ label } returns -32001 for unauthorized writes` );
	}
}

console.log( 'MCP tool inventory (shared ∪ declared collisions)' );
{
	const forge = parseForgeMcpTools( readSources( 'examples/nvoos-astro-forge/mcp/tools' ) );
	const velocity = parseVelocityMcpTools( readSources( 'examples/nvoos-astro-velocity/mcp/tools' ) );
	check( forge.size > 0, `forge tools parsed (${ forge.size })`, 'the forge tool literals no longer match the extractor' );
	check( velocity.size > 0, `velocity tools parsed (${ velocity.size })`, 'the velocity registerTool calls no longer match the extractor' );

	const missingMeta = [ ...forge ].filter( ( [ , tool ] ) => ! tool.title || ! tool.annotations ).map( ( [ name ] ) => name );
	check( missingMeta.length === 0, 'every forge tool declares a title + annotations', missingMeta.join( ', ' ) );
	const missingMetaVelocity = [ ...velocity ].filter( ( [ , tool ] ) => ! tool.title || ! tool.annotations ).map( ( [ name ] ) => name );
	check( missingMetaVelocity.length === 0, 'every velocity tool declares a title + annotations', missingMetaVelocity.join( ', ' ) );

	const collisions = MCP_NAME_COLLISIONS.map( ( entry ) => entry.name );
	check( collisions.every( ( name ) => ! SHARED_MCP_TOOLS.includes( name ) ), 'no tool is both shared and a declared collision' );
	check( MCP_NAME_COLLISIONS.every( ( entry ) => entry.reason && entry.reason.length > 20 ), 'every collision carries a reason' );

	const intersection = [ ...forge.keys() ].filter( ( name ) => velocity.has( name ) ).sort();
	check(
		sameSet( intersection, [ ...SHARED_MCP_TOOLS, ...collisions ] ),
		'every tool name on both sides is declared shared or a collision',
		`undeclared overlap: ${ intersection.filter( ( name ) => ! SHARED_MCP_TOOLS.includes( name ) && ! collisions.includes( name ) ).join( ', ') || 'none' }`
	);

	for ( const name of SHARED_MCP_TOOLS ) {
		check( forge.has( name ) && velocity.has( name ), `${ name } is exposed by both apps` );
		if ( ! forge.has( name ) || ! velocity.has( name ) ) continue;
		const a = forge.get( name );
		const b = velocity.get( name );
		check( a.title === b.title, `${ name } keeps the same title`, `forge=${JSON.stringify( a.title )} velocity=${JSON.stringify( b.title )}` );
		check( a.annotations === b.annotations, `${ name } keeps the same annotation preset`, `forge=${a.annotations} velocity=${b.annotations}` );
	}
}

console.log( 'Site MCP template (velocity port)' );
{
	const sitePresets = parseAnnotationPresets( readFileSync( new URL( `../${ SITE_MCP_UTIL }`, import.meta.url ), 'utf8' ) );
	const velocityPresets = parseAnnotationPresets( readFileSync( new URL( `../${ VELOCITY_MCP_UTIL }`, import.meta.url ), 'utf8' ) );
	check( sitePresets.size > 0, 'the site template defines annotation presets' );
	check( sameSet( [ ...sitePresets.keys() ], [ ...velocityPresets.keys() ] ), 'the site template preset set matches velocity', `site=[${[ ...sitePresets.keys() ].sort()}] velocity=[${[ ...velocityPresets.keys() ].sort()}]` );
	for ( const [ name, hints ] of sitePresets ) {
		const other = velocityPresets.get( name );
		check( Boolean( other ), `${ name } exists on both sides` );
		if ( ! other ) continue;
		const same = [ 'readOnlyHint', 'destructiveHint', 'idempotentHint', 'openWorldHint' ].every( ( key ) => hints[ key ] === other[ key ] );
		check( same, `${ name } carries the same hints`, `site=${JSON.stringify( hints )} velocity=${JSON.stringify( other )}` );
	}

	// The request pipeline keeps the same fail-closed ORDER and codes.
	const siteBff = readFileSync( new URL( `../${ SITE_MCP_BFF }`, import.meta.url ), 'utf8' );
	const ORDER = [
		[ /preAuthLimiter\.allow\(/, 'per-IP rate limit' ],
		[ /validateHost\(/, 'Host validation' ],
		[ /validateOrigin\(/, 'Origin validation' ],
		[ /resolvePrincipal\(/, 'credential resolution' ],
	];
	let previous = -1;
	let ordered = true;
	for ( const [ pattern, gate ] of ORDER ) {
		const index = siteBff.search( pattern );
		check( index >= 0, `the site template keeps the ${ gate }`, `${ SITE_MCP_BFF } no longer matches ${ pattern }` );
		if ( index <= previous ) ordered = false;
		previous = index;
	}
	check( ordered, 'the site template runs the gates in order (rate → Host → Origin → credentials)' );
	check( siteBff.includes( '-32029' ), 'the site template returns -32029 for rate limiting' );
	check( siteBff.includes( '-32001' ), 'the site template returns -32001 for auth failures' );
	check( siteBff.includes( 'www-authenticate' ), 'the site template emits a WWW-Authenticate challenge' );

	// Byte-identical shared runtime files (context.ts is site-specific: principal).
	for ( const file of [ 'ratelimit.ts', 'auth.ts' ] ) {
		const site = readFileSync( new URL( `../${ SITE_MCP_DIR }/${ file }`, import.meta.url ) );
		const velocity = readFileSync( new URL( `../examples/nvoos-astro-velocity/mcp/${ file }`, import.meta.url ) );
		check( site.equals( velocity ), `${ file } is byte-identical to velocity's copy`, 'edit one, copy it to the other' );
	}

	// Tool registry: every overlap is declared shared; the rest is site-only.
	const siteTools = parseVelocityMcpTools( readSources( `${ SITE_MCP_DIR }/tools` ) );
	const velocityTools = parseVelocityMcpTools( readSources( 'examples/nvoos-astro-velocity/mcp/tools' ) );
	check( siteTools.size > 0, `site tools parsed (${ siteTools.size })`, 'the registerTool calls no longer match the extractor' );
	const overlap = [ ...siteTools.keys() ].filter( ( name ) => velocityTools.has( name ) ).sort();
	check( sameSet( overlap, [ ...SITE_MCP_SHARED ].sort() ), 'every site tool velocity also exposes is declared shared', `undeclared: ${ overlap.filter( ( name ) => ! SITE_MCP_SHARED.includes( name ) ).join( ', ' ) || 'none' }` );
	for ( const name of SITE_MCP_SHARED ) {
		const site = siteTools.get( name );
		const velocity = velocityTools.get( name );
		check( Boolean( site && velocity ), `${ name } is exposed on both site and velocity` );
		if ( ! site || ! velocity ) continue;
		check( site.title === velocity.title, `${ name } keeps the same title`, `site=${JSON.stringify( site.title )} velocity=${JSON.stringify( velocity.title )}` );
		check( site.annotations === velocity.annotations, `${ name } keeps the same annotation preset`, `site=${site.annotations} velocity=${velocity.annotations}` );
	}
	for ( const name of SITE_ONLY_MCP_TOOLS ) {
		check( siteTools.has( name ), `${ name } is registered by the site template` );
		check( ! velocityTools.has( name ), `${ name } is site-only` );
	}
	const unclassified = [ ...siteTools.keys() ].filter( ( name ) => ! SITE_MCP_SHARED.includes( name ) && ! SITE_ONLY_MCP_TOOLS.includes( name ) );
	check( unclassified.length === 0, 'every site tool is declared shared or site-only', unclassified.join( ', ' ) );

	// Every registered tool carries a scope entry (the authorization map).
	const scopesSource = readFileSync( new URL( `../${ SITE_MCP_DIR }/tools/scopes.ts`, import.meta.url ), 'utf8' );
	const missingScopes = [ ...siteTools.keys() ].filter( ( name ) => ! new RegExp( `\\b${ name }\\s*:` ).test( scopesSource ) );
	check( missingScopes.length === 0, 'every site tool declares a required scope', missingScopes.join( ', ' ) );
}

// The site MCP is an OPT-IN managed-tier surface (Proposal 182): the public
// template ships nothing, the scaffold emits it only for `deploy.mcp`, and the
// front controller mounts it fail-soft. These checks pin that shape so a future
// edit cannot quietly give every forged site an assistant endpoint.
console.log( 'MCP surface (opt-in, managed only)' );
{
	const velocityMcp = existsSync( new URL( '../examples/nvoos-astro-velocity/mcp/', import.meta.url ) );
	const blogMcpDir = existsSync( new URL( '../examples/nvoos-astro-forge/templates/blog/mcp/', import.meta.url ) );
	const blogPkg = readFileSync( new URL( '../examples/nvoos-astro-forge/templates/blog/package.json', import.meta.url ), 'utf8' );
	const scaffold = readFileSync( new URL( '../examples/nvoos-astro-forge/lib/scaffold.ts', import.meta.url ), 'utf8' );
	const gateRuntime = readFileSync( new URL( '../examples/nvoos-astro-forge/lib/gate-runtime.ts', import.meta.url ), 'utf8' );
	check( velocityMcp, 'velocity ships an MCP server' );
	check( ! blogMcpDir, 'the public forge template ships no mcp/ directory' );
	check( ! blogPkg.includes( '@modelcontextprotocol' ), 'the public forge template declares no MCP dependency' );
	check( scaffold.includes( 'normalizeSiteMcp( profile.deploy?.mcp' ), 'the scaffold validates deploy.mcp before writing' );
	check( scaffold.includes( "templates', 'site-mcp'" ), 'the scaffold copies the site-MCP template only for an opted-in project' );
	check( gateRuntime.includes( 'mod.createSiteMcp(mcpEnv)' ), 'the front controller mounts the site MCP fail-soft' );
	check( gateRuntime.includes( 'oauth-protected-resource' ), 'the front controller serves the PRM route' );

	// Proposal 216 — operator controls (enable switch + tool allowlist) live in
	// BOTH runtimes, and the kill-switch short-circuits before rate limiting.
	const siteBff = readFileSync( new URL( `../${ SITE_MCP_BFF }`, import.meta.url ), 'utf8' );
	const velocityBff = readFileSync( new URL( '../examples/nvoos-astro-velocity/mcp/bff.ts', import.meta.url ), 'utf8' );
	const velocityServer = readFileSync( new URL( '../examples/nvoos-astro-velocity/mcp/server.ts', import.meta.url ), 'utf8' );
	const siteServer = readFileSync( new URL( `../${ SITE_MCP_DIR }/server.ts`, import.meta.url ), 'utf8' );
	// The env names are parsed once per runtime: the site registry (server.ts),
	// and velocity's registry (server.ts). The BFF consumes the parsed value.
	check( siteServer.includes( 'NVOOS_MCP_ENABLED' ), 'site registry reads the NVOOS_MCP_ENABLED kill-switch' );
	check( siteServer.includes( 'NVOOS_MCP_TOOLS' ), 'site registry reads the NVOOS_MCP_TOOLS allowlist' );
	check( velocityBff.includes( 'NVOOS_MCP_ENABLED' ), 'velocity runtime reads the NVOOS_MCP_ENABLED kill-switch' );
	check( velocityBff.includes( 'NVOOS_MCP_TOOLS' ), 'velocity runtime reads the NVOOS_MCP_TOOLS allowlist' );
	check( velocityServer.includes( 'parseToolsAllowlist' ) && velocityServer.includes( 'isEnabled' ), 'velocity registry exposes the allowlist + enabled helpers' );
	check( siteBff.includes( 'runtime.toolsAllowlist' ), 'the site runtime consumes the parsed allowlist' );
	check( velocityBff.includes( 'parseToolsAllowlist' ), 'the velocity runtime consumes the parsed allowlist' );
	// The 404 short-circuit is the first check in the handler, before rate limit.
	for ( const [ label, source ] of [ [ 'site', siteBff ], [ 'velocity', velocityBff ] ] ) {
		const off = source.indexOf( '!enabled' );
		const rate = source.search( /\b(?:preAuth)?[lL]imiter\.allow\(/ );
		check( off >= 0 && rate > off, `${ label } runtime runs the kill-switch before the rate limiter` );
	}
	check( siteBff.includes( "-32601" ) && velocityBff.includes( "-32601" ), 'both runtimes reject an allowlist-excluded tool as unknown (-32601)' );
}

// ---------------------------------------------------------------------------

// The font-provider allowlist is shared by both apps (Proposal 186 W9). A
// family on the list may be self-hosted through the Astro Fonts API; an
// unknown family must keep the <link> path, so the two copies must not drift.
console.log( 'Font provider allowlist (byte identity)' );
{
	const velocityFonts = readFileSync( new URL( '../examples/nvoos-astro-velocity/src/lib/font-providers.ts', import.meta.url ) );
	const forgeFonts = readFileSync( new URL( '../examples/nvoos-astro-forge/templates/blog/src/lib/font-providers.ts', import.meta.url ) );
	check( velocityFonts.equals( forgeFonts ), 'font-providers.ts is byte-identical in both apps', 'edit one, copy it to the other' );
}

// ---------------------------------------------------------------------------

console.log( '' );
if (failures.length > 0) {
	console.error(`astro app parity: ${failures.length} drift(s) — ${failures.join('; ')}`);
	process.exit(1);
}
console.log('astro app parity: clean');
process.exit(0);

/** First differing line, for a readable failure without dumping the document. */
function firstDiff(a, b) {
	const left = String(a).split('\n');
	const right = String(b).split('\n');
	const max = Math.max(left.length, right.length);
	for (let i = 0; i < max; i += 1) {
		if (left[i] !== right[i]) {
			return `line ${i + 1}: forge=${JSON.stringify(left[i] ?? '')} velocity=${JSON.stringify(right[i] ?? '')}`;
		}
	}
	return 'documents differ but no line-level diff found';
}
