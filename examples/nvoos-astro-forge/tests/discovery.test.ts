// SPDX-License-Identifier: MIT
/**
 * @fileoverview Site_analyze over a canned WordPress backend.
 */

import { describe, expect, it } from 'vitest';

import { analyzeSite, mergeProfileDraft, profileFromDiscovery, renderReport } from '../lib/discovery.ts';
import { WpClient } from '../lib/wp-client.ts';

interface Route {
	path: string;
	/** All of these query params must be present for the route to match. */
	query?: Record<string, string>;
	body: unknown;
	headers?: Record<string, string>;
	status?: number;
}

/** A canned backend: root doc, types, counts, front-page slug, junk pages. */
function cannedWp(routes: Route[]) {
	const fetchImpl = async (input: string | URL | Request): Promise<Response> => {
		const url = new URL(String(input));
		const path = url.pathname.replace('/wp-json', '') || '/';
		const route = routes
			.filter(
				(r) =>
					r.path === path &&
					Object.entries(r.query ?? {}).every(([key, value]) => url.searchParams.get(key) === value)
			)
			// Most query-constrained route wins — a `per_page=100` route must
			// shadow the unconstrained collection route.
			.sort((a, b) => Object.keys(b.query ?? {}).length - Object.keys(a.query ?? {}).length)[0];
		if (!route) {
			return new Response(JSON.stringify({ code: 'rest_no_route', message: 'no route' }), { status: 404 });
		}
		return new Response(JSON.stringify(route.body), {
			status: route.status ?? 200,
			headers: { 'content-type': 'application/json', ...(route.headers ?? {}) },
		});
	};
	return new WpClient({ baseUrl: 'https://fixture.test', fetchImpl });
}

const HEALTHY_ROUTES: Route[] = [
	{
		path: '/',
		body: {
			name: 'Fixture Wares',
			description: 'Test store',
			url: 'https://fixture.test',
			namespaces: ['wp/v2', 'wc/v3', 'rankmath/v1'],
			show_on_front: 'page',
			page_on_front: 41,
		},
	},
	{
		path: '/wp/v2/types',
		body: {
			post: { name: 'Posts', rest_base: 'posts' },
			page: { name: 'Pages', rest_base: 'pages' },
			product: { name: 'Products', rest_base: 'product' },
		},
	},
	{ path: '/wp/v2/posts', body: [{ id: 1 }], headers: { 'x-wp-total': '2' } },
	{ path: '/wp/v2/pages', body: [{ id: 1 }], headers: { 'x-wp-total': '24' } },
	// wc/v3 requires consumer keys — the count falls back to the public CPT.
	{ path: '/wc/v3/products', body: { code: 'rest_forbidden' }, status: 401 },
	{ path: '/wp/v2/product', body: [{ id: 1 }], headers: { 'x-wp-total': '31' } },
	{ path: '/wp/v2/pages/41', body: { slug: 'home' } },
	{
		path: '/wp/v2/pages',
		query: { per_page: '100' },
		body: [
			{ slug: 'about' },
			{ slug: 'checkout' },
			{ slug: 'manage-profile-2' },
			{ slug: 'terms-and-conditions' },
		],
		headers: { 'x-wp-total': '24' },
	},
];

describe('analyzeSite', () => {
	it('maps a healthy Woo store into a discovery report', async () => {
		const report = await analyzeSite(cannedWp(HEALTHY_ROUTES));

		expect(report.name).toBe('Fixture Wares');
		expect(report.woocommerce).toBe(true);
		expect(report.wooPublic).toBe(false); // wc/v3 401 → keys needed
		expect(report.seoPlugins).toContain('rankmath/v1');
		expect(report.frontPageSlug).toBe('home');
		expect(report.collections).toEqual([
			expect.objectContaining({ slug: 'posts', kind: 'post', count: 2, restBase: 'wp/v2/posts' }),
			expect.objectContaining({ slug: 'pages', kind: 'page', count: 24, restBase: 'wp/v2/pages' }),
			expect.objectContaining({ slug: 'products', kind: 'product', count: 31, restBase: 'wc/v3/products' }),
		]);
		expect(report.junkPages).toEqual(['checkout', 'manage-profile-2']);
		expect(report.lockedDown).toBe(false);
	});

	it('detects REST lockdown when wp/v2/types 404s', async () => {
		const report = await analyzeSite(
			cannedWp([
				{
					path: '/',
					body: { name: 'Locked', description: '', url: 'https://fixture.test', namespaces: [] },
				},
			])
		);
		expect(report.lockedDown).toBe(true);
		expect(report.collections).toEqual([]);
		expect(renderReport(report)).toContain('locked down');
	});

	it('falls back to the wp/v2 CPT when Woo is absent', async () => {
		const routes = HEALTHY_ROUTES.map((route) =>
			route.path === '/'
				? { ...route, body: { ...(route.body as object), namespaces: ['wp/v2'] } }
				: route
		);
		const report = await analyzeSite(cannedWp(routes));
		expect(report.woocommerce).toBe(false);
		expect(report.collections.find((c) => c.slug === 'products')?.restBase).toBe('wp/v2/product');
	});
});

describe('profileFromDiscovery', () => {
	it('drafts a complete scaffold-ready profile', async () => {
		const report = await analyzeSite(cannedWp(HEALTHY_ROUTES));
		const profile = profileFromDiscovery(report);

		expect(profile.url).toBe('https://fixture.test');
		expect(profile.name).toBe('Fixture Wares');
		expect(profile.frontPage).toBe('home');

		const pages = profile.collections.find((c) => c.slug === 'pages');
		expect(pages?.exclude).toEqual(['checkout', 'manage-profile-2']);
		expect(pages?.embed).toBe(true);

		const products = profile.collections.find((c) => c.slug === 'products');
		expect(products?.kind).toBe('product');
		expect(products?.authMode).toBe('wc-consumer');
		expect(products?.fields).toContain('regular_price');
		// Proposal 131 — wc/v3 carries no SEO fields; discovery points the
		// loader at the product CPT for the sidecar merge.
		expect(products?.seoFrom).toBe('wp/v2/product');
	});

	it('leaves non-product collections without an authMode', async () => {
		const report = await analyzeSite(cannedWp(HEALTHY_ROUTES));
		const profile = profileFromDiscovery(report);
		expect(profile.collections.find((c) => c.slug === 'posts')?.authMode).toBeUndefined();
	});
});

describe( 'mergeProfileDraft (Proposal 118 §3)', () => {
	const fresh = profileFromDiscovery( {
		url: 'https://jayainc.com',
		name: 'JAYAINC',
		description: '',
		postTypes: {},
		woocommerce: false,
		wooPublic: false,
		seoPlugins: [],
		lockedDown: false,
		frontPageSlug: 'home',
		collections: [
			{ slug: 'posts', restBase: 'wp/v2/posts', kind: 'post', optional: true, count: 0 },
			{ slug: 'pages', restBase: 'wp/v2/pages', kind: 'page', optional: false, count: 3 },
		],
		junkPages: [ 'inc' ],
	} );
	fresh.design = { mode: 'rebuild', source: { url: 'https://jayainc.com', analyzedAt: 'x' }, concept: 'c', palette: { roles: {}, unassigned: [], confidence: {} }, typography: { scalePx: [ 16 ] }, spacing: { scalePx: [ 8 ] }, radii: { valuesPx: [] }, shadows: { count: 0 }, components: {}, modes: { dark: 'auto', contrast: 'auto' }, sections: [ { id: 'a4ad586', bgImage: 'x.jpg' } ], adaptation: { keep: [], replace: [], remix: [], licensingNote: '', attribution: [] } };

	it( 'keeps hand-tuned fields and refreshes the analyzed blocks', () => {
		const existing = JSON.parse( JSON.stringify( fresh ) ) as typeof fresh;
		// Simulate operator curation on top of a previous analyze run.
		existing.tokens = { ink: '#242424' };
		existing.frontPage = 'home';
		existing.collections = existing.collections.map( ( c ) =>
			c.slug === 'pages' ? { ...c, exclude: [ 'inc', 'login-customizer' ], maxPages: 3 } : c
		);
		existing.design = undefined; // e.g. the operator stripped a stale block

		const merged = mergeProfileDraft( existing, fresh );
		expect( merged.tokens ).toEqual( { ink: '#242424' } );
		expect( merged.frontPage ).toBe( 'home' );
		const pages = merged.collections.find( ( c ) => c.slug === 'pages' );
		expect( pages?.exclude ).toEqual( [ 'inc', 'login-customizer' ] );
		expect( pages?.maxPages ).toBe( 3 );
		expect( merged.design?.sections?.[ 0 ]?.id ).toBe( 'a4ad586' );
	} );

	it( 'fills missing fields from the draft but never drops curated collections', () => {
		const existing = JSON.parse( JSON.stringify( fresh ) ) as typeof fresh;
		existing.collections = [];
		existing.frontPage = undefined;
		existing.name = undefined;
		const merged = mergeProfileDraft( existing, fresh );
		expect( merged.collections.length ).toBe( 2 );
		expect( merged.frontPage ).toBe( 'home' );
		expect( merged.name ).toBe( 'JAYAINC' );
	} );

	it( 'carries a band SURFACE across a refresh that flipped the band model', () => {
		// eca.directory, 2026-11-25: `--design --write` switched the model
		// elementor → outline and the surviving outline bands carried no bgColor,
		// repainting every band transparent — including the gradient an earlier
		// fix existed to capture.
		const existing = JSON.parse( JSON.stringify( fresh ) ) as typeof fresh;
		existing.design = {
			...( fresh.design as NonNullable< typeof fresh.design > ),
			bandSource: 'sections',
			sections: [
				{ id: 'a4ad586', bgGradient: 'linear-gradient(rgb(39, 16, 74) 30%, rgb(255, 255, 255) 0%)' },
				{ id: 'b1', bgColor: '#f7f7f7' },
			],
		};
		const refreshed = JSON.parse( JSON.stringify( fresh ) ) as typeof fresh;
		refreshed.design = {
			...( fresh.design as NonNullable< typeof fresh.design > ),
			bandSource: 'outline',
			sections: [ { id: 'a4ad586' }, { id: 'b1' }, { id: 'c2' } ],
		};

		const merged = mergeProfileDraft( existing, refreshed );
		expect( merged.design?.bandSource ).toBe( 'outline' );
		expect( merged.design?.sections?.find( ( s ) => s.id === 'a4ad586' )?.bgGradient ).toContain( '39, 16, 74' );
		expect( merged.design?.sections?.find( ( s ) => s.id === 'b1' )?.bgColor ).toBe( '#f7f7f7' );
		// A band the previous model never had is untouched — nothing to carry.
		expect( merged.design?.sections?.find( ( s ) => s.id === 'c2' ) ).toEqual( { id: 'c2' } );
	} );

	it( 'does not carry a surface when the band model is unchanged', () => {
		// Same model → a surface the source genuinely removed must GO.
		const existing = JSON.parse( JSON.stringify( fresh ) ) as typeof fresh;
		existing.design = { ...( fresh.design as NonNullable< typeof fresh.design > ), bandSource: 'sections', sections: [ { id: 'a4ad586', bgColor: '#111111' } ] };
		const refreshed = JSON.parse( JSON.stringify( fresh ) ) as typeof fresh;
		refreshed.design = { ...( fresh.design as NonNullable< typeof fresh.design > ), bandSource: 'sections', sections: [ { id: 'a4ad586' } ] };

		const merged = mergeProfileDraft( existing, refreshed );
		expect( merged.design?.sections?.[ 0 ]?.bgColor ).toBeUndefined();
	} );

	it( 'carries a measured chrome geometry across a design-only refresh', () => {
		const existing = JSON.parse( JSON.stringify( fresh ) ) as typeof fresh;
		existing.design = {
			...( fresh.design as NonNullable< typeof fresh.design > ),
			chrome: {
				navStyle: { size: '16px', weight: '500', transform: 'capitalize' },
				geometry: {
					wide: { padX: 30, logoHeight: '49px', logoAlign: 'start' },
					navStyle: { size: '16px', weight: '500', transform: 'capitalize' },
				},
			},
		} as never;
		// A --design-only draft re-harvests the chrome and carries no geometry.
		const designOnly = JSON.parse( JSON.stringify( fresh ) ) as typeof fresh;
		designOnly.design = { mode: 'rebuild', chrome: { navStyle: { size: 'var( --e-global-typography-x-font-size )' } } } as never;
		const merged = mergeProfileDraft( existing, designOnly );
		// The measurement survives, so reconcileHeader can re-derive the styles.
		expect( merged.design?.chrome?.geometry?.wide?.padX ).toBe( 30 );
	} );

	it( 'refreshes the animation inventory only when the draft measured one', () => {
		const existing = JSON.parse( JSON.stringify( fresh ) ) as typeof fresh;
		existing.animations = { facts: [ { kind: 'css-keyframes', name: 'stored' } ] };

		// A --geometry run carries no animation block: the stored inventory survives.
		expect( mergeProfileDraft( existing, fresh ).animations?.facts?.[ 0 ]?.name ).toBe( 'stored' );

		// A --animations run replaces it wholesale.
		const measured = JSON.parse( JSON.stringify( fresh ) ) as typeof fresh;
		measured.animations = { facts: [ { kind: 'css-keyframes', name: 'fresh' } ] };
		expect( mergeProfileDraft( existing, measured ).animations?.facts?.[ 0 ]?.name ).toBe( 'fresh' );
	} );

	it( 'keeps measured sections when a pass finds none (a gated source)', () => {
		// `isAnalyzedDesign` accepts a block that only carries `mode`, so a
		// coming-soon source can look analyzed while yielding zero bands. The
		// merge must not let that erase the last good measurement.
		type Profile = Parameters< typeof mergeProfileDraft >[ 0 ];
		const existing = {
			url: 'https://cms.example',
			collections: [],
			design: { mode: 'light', sections: [ { id: 'a1b2c3d' } ] },
		} as unknown as Profile;
		const gated = {
			url: 'https://cms.example',
			collections: [],
			design: { mode: 'light', sections: [] },
		} as unknown as Profile;

		expect( mergeProfileDraft( existing, gated ).design?.sections?.length ).toBe( 1 );
	} );
} );
