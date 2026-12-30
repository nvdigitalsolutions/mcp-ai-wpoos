#!/usr/bin/env node
// SPDX-License-Identifier: MIT
/**
 * @fileoverview The hermetic WordPress REST fixture (096 exit gate).
 *
 * Serves the real wp/v2 wire shapes (JSON bodies + X-WP-Total headers,
 * `_fields`/`_embed` query params) so the Forge e2e loop — scaffold → build →
 * assert — never depends on a live WordPress. Stands in for the WordPress
 * Playground fixture in CI.
 *
 *   node scripts/wp-fixture-server.mjs [--port 8473] [--quiet]
 */

import http from 'node:http';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const ARGS = new Map();
for (let i = 0; i < process.argv.length; i++) {
	const arg = process.argv[i];
	if (arg.startsWith('--')) {
		const next = process.argv[i + 1] && !process.argv[i + 1].startsWith('--') ? process.argv[i + 1] : 'true';
		ARGS.set(arg, next);
	}
}
const PORT = Number(ARGS.get('--port') ?? process.env.WP_FIXTURE_PORT ?? 8473);
const QUIET = ARGS.has('--quiet');

const ORIGIN = `http://127.0.0.1:${PORT}`;

/** One transparent 1x1 PNG (featured media). */
const PIXEL_PNG = Buffer.from(
	'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
	'base64'
);

/** The fixture content — one XSS-carrying post included on purpose. */
export function createWpFixtureData() {
	return {
		root: {
			name: 'Fixture Wares',
			description: 'Hermetic WordPress fixture for the Astro Forge e2e loop.',
			url: ORIGIN,
			namespaces: ['wp/v2', 'wc/v3', 'oembed/1.0'],
			show_on_front: 'page',
			page_on_front: 11,
		},
		postTypes: {
			post: { name: 'Posts', rest_base: 'posts' },
			page: { name: 'Pages', rest_base: 'pages' },
			product: { name: 'Products', rest_base: 'product' },
		},
		posts: [
			{
				id: 1,
				date_gmt: '2026-10-28T09:00:00',
				modified_gmt: '2026-10-30T10:00:00',
				title: { rendered: 'Fjord merino sweater, first look' },
				slug: 'fjord-merino-sweater',
				link: `${ORIGIN}/fjord-merino-sweater/`,
				excerpt: { rendered: '<p>A first look at the Fjord merino sweater.</p>' },
				content: {
					rendered: [
						'<h2>First look</h2>',
						'<p>The <strong>Fjord merino</strong> arrives in three weights.',
						' <a href="https://example.com/wool">Read the wool guide</a>.</p>',
						'<ul><li>Lightweight</li><li>Midweight</li><li>Expedition</li></ul>',
					].join(''),
				},
				_embedded: {
					'wp:featuredmedia': [{ source_url: `${ORIGIN}/wp-content/uploads/featured.png` }],
					// Proposal 223 §8b.10 — the category term the section landing reads.
					'wp:term': [[{ id: 9001, slug: 'grow', name: 'Grow', taxonomy: 'category' }]],
				},
			},
			{
				id: 2,
				date_gmt: '2026-10-26T09:00:00',
				modified_gmt: '2026-10-26T09:00:00',
				title: { rendered: 'Care guide: wool, cashmere and linen' },
				slug: 'care-guide',
				link: `${ORIGIN}/care-guide/`,
				excerpt: { rendered: '<p>How to wash, store and repair natural fibres.</p>' },
				// Yoast-style SEO meta — the loader's fallback path (106 §1.2).
				yoast_head_json: {
					title: 'Care guide for wool, cashmere and linen — the studio journal',
					description: 'Wash, store and repair natural fibres the studio way.',
					// Proposal 131 — the rest of the Yoast head the rebuild carries:
					// robots, canonical, Open Graph and the Twitter card.
					canonical: `${ORIGIN}/care-guide/`,
					robots: { index: 'index', follow: 'follow', 'max-image-preview': 'max-image-preview:large' },
					og_title: 'How to care for natural fibres',
					og_description: 'A studio guide to wool, cashmere and linen.',
					og_type: 'article',
					og_site_name: 'Fixture Wares',
					og_image: [
						{
							url: `${ORIGIN}/wp-content/uploads/care.png`,
							width: 1200,
							height: 630,
							type: 'image/png',
						},
					],
					twitter_card: 'summary_large_image',
				},
				content: {
					rendered: [
						'<figure class="wp-block-image"><img src="https://fixture.test/care.jpg" alt="Folded knits" width="800" height="450" loading="lazy" /><figcaption>Folded knits, ready to store.</figcaption></figure>',
						`<img src="${ORIGIN}/wp-content/uploads/care-local.jpg" alt="Local care image" />`,
						'<blockquote class="wp-block-quote"><p>Cold water and flat drying keep fibres alive for decades.</p></blockquote>',
						'<table><thead><tr><th>Fibre</th><th>Wash</th></tr></thead><tbody><tr><td>Wool</td><td>Cold, wool cycle</td></tr><tr><td>Linen</td><td>Warm, gentle</td></tr></tbody></table>',
					].join(''),
				},
			},
			{
				id: 3,
				date_gmt: '2026-10-24T09:00:00',
				modified_gmt: '2026-10-24T09:00:00',
				title: { rendered: 'The xss-carrying post (fixture trap)' },
				slug: 'xss-trap',
				link: `${ORIGIN}/xss-trap/`,
				excerpt: { rendered: '<p>This post carries script content the sanitizer must strip.</p>' },
				content: {
					rendered: [
						'<p>Safe paragraph.</p><script>alert("xss")</script><img src="x" onerror="steal()" alt="trap" /><a href="javascript:alert(1)">click</a>',
						// Forms (114 §3.9): a search form, an Elementor submit form
						// with its hidden carriers, and XSS vectors inside form
						// controls (onfocus + javascript: value) — the sanitizer
						// keeps the functional allowlist and kills the vectors.
						'<form role="search"><input type="search" name="s" placeholder="Search the fixture" /><button type="submit">Go</button></form>',
						'<form class="elementor-form" method="post" action="https://fixture.test/?elementor-pro-forms=submit">' +
							'<input type="hidden" name="form_id" value="fixture-form-1" />' +
							'<input type="hidden" name="post_id" value="3" />' +
							'<label for="trap-name">Name</label>' +
							'<input type="text" name="form_fields[name]" id="trap-name" required="required" placeholder="Jane" />' +
							'<label for="trap-msg">Message</label>' +
							'<textarea name="form_fields[message]" id="trap-msg" rows="4"></textarea>' +
							'<input type="text" name="evil" onfocus="alert(2)" value="javascript:alert(3)" />' +
							'<button type="submit">Send</button>' +
							'</form>',
					].join( '' ),
				},
			},
			{
				id: 4,
				date_gmt: '2026-10-20T09:00:00',
				modified_gmt: '2026-10-21T09:00:00',
				title: { rendered: 'Studio notes: autumn palette' },
				slug: 'studio-notes-autumn',
				link: `${ORIGIN}/studio-notes-autumn/`,
				excerpt: { rendered: '<p>Moss, bark and bone: the autumn palette board.</p>' },
				// Rank Math-style SEO meta — the loader's primary path (106 §1.2).
				rank_math_title: 'Studio Notes: The Autumn Palette — a curated journal',
				rank_math_description: 'Moss, bark and bone: the autumn palette, curated by the studio.',
				_embedded: {
					// Proposal 223 §8b.10 — the section landing reads this category term.
					'wp:term': [[{ id: 9002, slug: 'cooking', name: 'Cooking', taxonomy: 'category' }]],
				},
				content: {
					rendered:
						'<p>Moss, bark and bone.</p><iframe src="https://www.youtube-nocookie.com/embed/abc123" title="Palette film" width="560" height="315" frameborder="0" allowfullscreen></iframe>',
				},
			},
			{
				id: 5,
				date_gmt: '2026-10-18T09:00:00',
				modified_gmt: '2026-10-18T09:00:00',
				title: { rendered: 'Stitch pattern: honeycomb rib' },
				slug: 'honeycomb-rib',
				link: `${ORIGIN}/honeycomb-rib/`,
				excerpt: { rendered: '<p>A written pattern with code-style rows.</p>' },
				content: {
					rendered: '<pre class="wp-block-code"><code>Row 1: k1, p1, repeat.</code></pre><p>Repeat rows 1\u20132.</p>',
				},
			},
			{
				id: 6,
				date_gmt: '2026-10-15T09:00:00',
				modified_gmt: '2026-10-15T09:00:00',
				title: { rendered: 'The elementor landing post (114 fixture)' },
				slug: 'elementor-landing',
				link: `${ORIGIN}/elementor-landing/`,
				excerpt: { rendered: '<p>A builder-built landing section the semantic renderer rebuilds.</p>' },
				content: {
					rendered: [
						'<div class="elementor-section elementor-top-section"><div class="elementor-container"><div class="elementor-column"><div class="elementor-widget-wrap">',
						'<div class="elementor-widget elementor-widget-heading"><div class="elementor-widget-container"><h2>Ship to the fjords</h2></div></div>',
						'<div class="elementor-widget elementor-widget-text-editor"><div class="elementor-widget-container"><p>Fast and easy.</p></div></div>',
						'<div class="elementor-widget elementor-widget-button"><div class="elementor-widget-container"><a href="#about">Read More</a></div></div>',
						'</div></div></div></div>',
						'<div class="elementor-section elementor-top-section"><div class="elementor-container"><div class="elementor-column"><div class="elementor-widget-wrap">',
						'<div class="elementor-widget elementor-widget-icon-box"><div class="elementor-widget-container"><h3>Wool</h3><p>Merino and cashmere.</p></div></div>',
						'<div class="elementor-widget elementor-widget-icon-box"><div class="elementor-widget-container"><span class="elementor-icon-box-icon"><img src="' + ORIGIN + '/wp-content/uploads/a.png" alt="Linen" /></span><h3>Linen</h3><p>Washed and relaxed.</p></div></div>',
						'</div></div></div></div>',
						// A logo wall carrying a heading + CTA — the LogoCloud
						// component must render all three, never drop the links.
						'<div class="elementor-section elementor-top-section"><div class="elementor-container"><div class="elementor-column"><div class="elementor-widget-wrap">',
						'<div class="elementor-widget elementor-widget-heading"><div class="elementor-widget-container"><h2>Trusted by crews</h2></div></div>',
						'<div class="elementor-widget elementor-widget-image"><div class="elementor-widget-container"><img src="/wp-content/uploads/a.png" alt="Alpha" /></div></div>',
						'<div class="elementor-widget elementor-widget-image"><div class="elementor-widget-container"><img src="/wp-content/uploads/b.png" alt="Beta" /></div></div>',
						'<div class="elementor-widget elementor-widget-image"><div class="elementor-widget-container"><img src="/wp-content/uploads/c.png" alt="Gamma" /></div></div>',
						'<div class="elementor-widget elementor-widget-button"><div class="elementor-widget-container"><a href="#crews">Meet the crews</a></div></div>',
						'</div></div></div></div>',
						// A heading + single image section (a title card) — the
						// text fallback must render the media too.
						'<div class="elementor-section elementor-top-section"><div class="elementor-container"><div class="elementor-column"><div class="elementor-widget-wrap">',
						'<div class="elementor-widget elementor-widget-heading"><div class="elementor-widget-container"><h2>Field notes</h2></div></div>',
						'<div class="elementor-widget elementor-widget-image"><div class="elementor-widget-container"><img src="/wp-content/uploads/notes.png" alt="Field notes" /></div></div>',
						'</div></div></div></div>',
					].join( '' ),
				},
			},
			{
				// Proposal 229 §8.26 — a press-release post with a sponsored tag and a
				// medical note: the designed article derives its label from the
				// `press-release` category (isPressRelease), the `sponsored` tag
				// (isSponsored) and renders the note when source meta carries it.
				id: 13,
				date_gmt: '2026-10-10T09:00:00',
				modified_gmt: '2026-10-10T09:00:00',
				title: { rendered: 'Acme Wellness announces a new distribution deal' },
				slug: 'acme-wellness-announcement',
				link: `${ORIGIN}/acme-wellness-announcement/`,
				excerpt: { rendered: '<p>A press release from Acme Wellness.</p>' },
				content: { rendered: '<p>Acme Wellness today announced a distribution deal.</p>' },
				meta: { medical_note: 'This content is for informational purposes only and is not medical advice.' },
				_embedded: {
					'wp:term': [
						[ { id: 9003, slug: 'press-release', name: 'Press Release', taxonomy: 'category' } ],
						[ { id: 9013, slug: 'sponsored', name: 'sponsored', taxonomy: 'post_tag' } ],
					],
				},
			},
		],
		pages: [
			{
				id: 11,
				date_gmt: '2026-10-01T00:00:00',
				modified_gmt: '2026-10-01T00:00:00',
				title: { rendered: 'About' },
				slug: 'about',
				link: `${ORIGIN}/about/`,
				excerpt: { rendered: '' },
				rank_math_title: 'About Fixture Wares',
				rank_math_description: 'The Fixture Wares studio: fjord-made knitwear and homeware.',
				content: {
					rendered:
						// The split-hero fixture (125 §1): a copy column + a media
						// collage column. The section id is hex — Elementor's real
						// id shape; the classifier only extracts [0-9a-f]{4,} —
						// and the profile's design.sections entry (a1b2c3d) carries
						// the split facts the rebuilt home must apply.
						'<section class="elementor-section elementor-top-section elementor-element elementor-element-a1b2c3d">' +
						'<div class="elementor-container">' +
						'<div class="elementor-column elementor-col-50"><div class="elementor-widget-wrap">' +
						'<div class="elementor-element elementor-element-sf1 elementor-widget elementor-widget-aux_modern_heading"><div class="elementor-widget-container"><h2 class="aux-modern-heading-primary">At Fixture Wares we serve the fjords.</h2><div class="aux-modern-heading-divider"></div></div></div>' +
						'<div class="elementor-element elementor-element-sf2 elementor-widget elementor-widget-text-editor"><div class="elementor-widget-container"><p>Your needs are our top priority.</p></div></div>' +
						'<div class="elementor-element elementor-element-sf3 elementor-widget elementor-widget-text-editor"><div class="elementor-widget-container"><p>We source every major brand.</p></div></div>' +
						// The icon-font fixture (2026-11-15): the chrome sheet declares TWO
						// families. `fixture-icons` keeps a mirrored woff2 when its ttf
						// 404s; `missing-icons` loses its only face while this markup still
						// uses it, so the localizer must report a USED dropped family.
						'<div class="elementor-element elementor-element-sf3b elementor-widget elementor-widget-text-editor"><div class="elementor-widget-container"><p>Icons: <i class="fixture-icon fixture-icon-flag"></i> and <i class="missing-icon"></i></p></div></div>' +
						'<div class="elementor-element elementor-element-sf4 elementor-widget elementor-widget-aux_button"><div class="elementor-widget-container"><a href="#products">Our Products</a></div></div>' +
						'</div></div>' +
						'<div class="elementor-column elementor-col-50"><div class="elementor-widget-wrap">' +
						'<div class="elementor-element elementor-element-sf5 elementor-widget elementor-widget-aux_simple_shape"><div class="elementor-widget-container"><div class="aux-the-shape"></div></div></div>' +
						// The media URLs are absolute here — the split-hero's SmartImage
						// pipeline only optimizes same-host WP sources (relative fixture
						// paths would silently skip the processed-image e2e pin).
						'<div class="elementor-element elementor-element-sf6 elementor-widget elementor-widget-aux_image"><div class="elementor-widget-container"><div class="aux-media-image"><img src="' + ORIGIN + '/wp-content/uploads/a.png" alt="Ronan" /></div></div></div>' +
						'<div class="elementor-element elementor-element-sf7 elementor-widget elementor-widget-aux_image"><div class="elementor-widget-container"><div class="aux-media-image"><img src="' + ORIGIN + '/wp-content/uploads/b.png" alt="Elevate" /></div></div></div>' +
						'</div></div>' +
						'</div>' +
						'</section>' +
						// The flipbook catalog (125 §4): the PDF source lives only
						// in the dflip script — the profile's design.sections fact
						// (b4c5d6e) must turn the sanitized empty band into
						// a titled open-catalogue CTA.
						'<section class="elementor-section elementor-top-section elementor-element elementor-element-b4c5d6e">' +
						'<div class="elementor-container"><div class="elementor-column"><div class="elementor-widget-wrap">' +
						'<div class="elementor-element elementor-element-cf1 elementor-widget elementor-widget-shortcode"><div class="elementor-widget-container"><div class="elementor-shortcode">' +
						'<div class="_df_book df-lite" id="df_2113" _slug="fiori-digital-catalogue" data-title="fiori-digital-catalogue" wpoptions="true"></div>' +
						'<script class="df-shortcode-script" type="application/javascript">window.option_df_2113 = {"outline":[],"source":"https://fixture.test/wp-content/uploads/catalog.pdf"}; if(window.DFLIP){window.DFLIP.parseBooks();}</script>' +
						'</div></div></div>' +
						'</div></div></div>' +
						'</section>',
				},
			},
			{
				id: 12,
				date_gmt: '2026-10-01T00:00:00',
				modified_gmt: '2026-10-01T00:00:00',
				title: { rendered: 'Contact' },
				slug: 'contact',
				link: `${ORIGIN}/contact/`,
				excerpt: { rendered: '' },
				// Proposal 131 — the source title already carries the site name (the
				// double-brand regression) and the page is noindex (it must leave
				// the sitemap and render the directive).
				rank_math_title: 'Contact Fixture Wares',
				rank_math_description: 'Reach the Fixture Wares studio.',
				rank_math_robots: [ 'noindex', 'follow' ],
				content: {
					rendered: [
						'<p>Write to <a href="mailto:hello@fixture.test">hello@fixture.test</a>.</p>',
						// A JetFormBuilder form — the hidden carrier gives the WP form id.
						'<form class="jet-form-builder" method="post">' +
							'<input type="hidden" name="_jet_engine_booking_form_id" value="9" />' +
							'<label>Email</label>' +
							'<input type="email" name="email" required="required" />' +
							'<label>Message</label>' +
							'<textarea name="message" rows="5"></textarea>' +
							'<button type="submit">Ask away</button>' +
							'</form>',
					].join( '' ),
				},
			},
		],
		/** WooCommerce wc/v3 flat documents — prices, stock, images, categories. */
		wooProducts: [
			{
				id: 101,
				name: 'Fjord Merino Sweater',
				slug: 'fjord-merino-sweater',
				permalink: `${ORIGIN}/product/fjord-merino-sweater/`,
				date_created_gmt: '2026-10-10T00:00:00',
				date_modified_gmt: '2026-10-12T00:00:00',
				description: '<p>Three-ply merino, expedition weight.</p>',
				short_description: 'Three-ply merino.',
				price: '120.00',
				regular_price: '120.00',
				sale_price: '',
				stock_status: 'instock',
				sku: 'FJ-101',
				images: [{ src: `${ORIGIN}/wp-content/uploads/product-a.png` }],
				categories: [{ name: 'Knitwear' }],
			},
			{
				id: 102,
				name: 'Harbor Linen Shirt',
				slug: 'harbor-linen-shirt',
				permalink: `${ORIGIN}/product/harbor-linen-shirt/`,
				date_created_gmt: '2026-10-11T00:00:00',
				date_modified_gmt: '2026-10-11T00:00:00',
				description: '<p>Washed linen, relaxed cut.</p>',
				short_description: 'Washed linen.',
				price: '90.00',
				regular_price: '110.00',
				sale_price: '90.00',
				stock_status: 'outofstock',
				sku: 'HB-102',
				images: [{ src: `${ORIGIN}/wp-content/uploads/product-b.png` }],
				categories: [{ name: 'Shirts' }],
			},
			{
				id: 103,
				name: 'External CDN Cap',
				slug: 'external-cdn-cap',
				permalink: `${ORIGIN}/product/external-cdn-cap/`,
				date_created_gmt: '2026-10-12T00:00:00',
				date_modified_gmt: '2026-10-12T00:00:00',
				description: '<p>Image served from a CDN host — SmartImage passes it through.</p>',
				short_description: 'CDN image.',
				price: '25.00',
				regular_price: '25.00',
				sale_price: '',
				stock_status: 'instock',
				sku: 'EC-103',
				images: [{ src: 'https://cdn.fixture.test/product-c.png' }],
				categories: [{ name: 'Accessories' }],
			},
		],
		/** wp/v2 product CPT documents — no commerce fields, featured_media IDs. */
		wpProducts: [
			{
				// The same id as the wc/v3 document below — WooCommerce products
				// ARE the `product` CPT, so the 131 SEO sidecar matches by id.
				id: 101,
				date_gmt: '2026-10-01T00:00:00',
				modified_gmt: '2026-10-01T00:00:00',
				title: { rendered: 'Fjord Merino Sweater' },
				slug: 'fjord-merino-sweater',
				link: `${ORIGIN}/product/fjord-merino-sweater/`,
				content: { rendered: '<p>The sweater, from the CPT.</p>' },
				featured_media: 501,
				yoast_head_json: {
					title: 'Fjord Merino Sweater — buy the original | Fixture Wares',
					description: 'The original expedition-weight fjord merino sweater.',
					og_title: 'Fjord Merino Sweater',
					og_image: [ { url: `${ORIGIN}/wp-content/uploads/product-a.png` } ],
					twitter_card: 'summary_large_image',
				},
			},
			{
				id: 201,
				date_gmt: '2026-10-01T00:00:00',
				modified_gmt: '2026-10-01T00:00:00',
				title: { rendered: 'Plain CPT Product' },
				slug: 'plain-cpt-product',
				link: `${ORIGIN}/product/plain-cpt-product/`,
				content: { rendered: '<p>A product without commerce fields.</p>' },
				featured_media: 501,
			},
		],
		/** Payload-envelope products (nvoos-commerce/v1 — the bridge wire shape). */
		payloadProducts: [
			{
				id: 301,
				name: 'Aurora 3-Seater Sofa',
				price: 1299,
				oldPrice: 1499,
				description: '<p>A deep, cloud-soft three-seater with a solid oak base.</p>',
				category: { id: 1, name: 'Sofas' },
				image: `${ORIGIN}/wp-content/uploads/product-a.png`,
				images: [`${ORIGIN}/wp-content/uploads/product-a.png`],
				statuses: [{ id: 1, name: 'In Stock' }],
				createdAt: '2026-09-10 10:00:00',
				updatedAt: '2026-10-20 09:30:00',
				status: 'publish',
			},
			{
				id: 302,
				name: 'Birch Side Table',
				price: 240,
				description: '<p>Turned birch, oiled finish.</p>',
				category: { id: 2, name: 'Tables' },
				image: `${ORIGIN}/wp-content/uploads/product-b.png`,
				statuses: [{ id: 2, name: 'Out of Stock' }],
				createdAt: '2026-09-11 10:00:00',
				updatedAt: '2026-09-11 10:00:00',
				status: 'publish',
			},
		],
		/**
		 * Local content (Proposal 135 §D4) — the bridge's nvoos_forge_local CPT,
		 * served through the same envelope as products. Documents carry an
		 * explicit `slug` because their URL must survive a title edit.
		 */
		payloadLocal: [
			{
				id: 401,
				name: 'Behind The Scenes',
				slug: 'behind-the-scenes',
				description: '<p>How the studio builds a collection.</p>',
				excerpt: 'A studio note.',
				category: null,
				featuredImage: null,
				seoTitle: 'Behind The Scenes — Studio',
				seoDescription: 'A studio note.',
				createdAt: '2026-11-01 09:00:00',
				updatedAt: '2026-11-03 09:00:00',
				status: 'publish',
				source: 'local',
			},
		],
		/** Media documents for featured_media resolution. */
		media: {
			501: { source_url: `${ORIGIN}/wp-content/uploads/media-501.png` },
		},
		/**
		 * ECA records (`wp/v2/mcp_ai_eca`) — enough for the `eca` preset to
		 * scaffold and TYPE-CHECK in CI. The preset's 12 `astro check` errors
		 * (2026-11-24) were invisible because no job ever scaffolded it; two
		 * records are all the generated components need to compile.
		 */
		mcpAiEca: [
			{
				id: 9001,
				date_gmt: '2026-09-01T09:00:00',
				modified_gmt: '2026-09-01T09:00:00',
				title: { rendered: 'Chess Club' },
				slug: 'chess-club',
				link: `${ORIGIN}/eca/chess-club/`,
				content: { rendered: '<p>Open to Years 3 to 6. All abilities welcome.</p>' },
				excerpt: { rendered: '<p>Open to Years 3 to 6.</p>' },
				meta: {
					_eca_code: 'ECA-001',
					_eca_type: 'society',
					_eca_day: 'Tuesday',
					_eca_start_time: '2:45 PM',
					_eca_end_time: '3:30 PM',
					_eca_venue: 'Room 23',
					_eca_max_students: 20,
					_eca_year_groups: '',
					_eca_teachers: '',
					_eca_is_paid: null,
					_eca_cost: 0,
					_eca_cost_period: '',
					_eca_requires_audition: null,
					_eca_booking_type: 'preference_based',
					_eca_status: 'active',
				},
				mcp_ai_eca_category: [],
			},
			{
				id: 9002,
				date_gmt: '2026-09-01T09:00:00',
				modified_gmt: '2026-09-01T09:00:00',
				title: { rendered: 'Athletics Squad' },
				slug: 'athletics-squad',
				link: `${ORIGIN}/eca/athletics-squad/`,
				content: { rendered: '<p>Track and field for Years 7 to 13. Trials in the first week.</p>' },
				excerpt: { rendered: '<p>Track and field for Years 7 to 13.</p>' },
				meta: {
					_eca_code: 'ECA-002',
					_eca_type: 'sport',
					_eca_day: 'Thursday',
					_eca_start_time: '3:45 PM',
					_eca_end_time: '5:00 PM',
					_eca_venue: 'Main Field',
					_eca_max_students: 30,
					_eca_year_groups: '7,8,9,10,11,12,13',
					_eca_teachers: '',
					_eca_is_paid: null,
					_eca_cost: 0,
					_eca_cost_period: '',
					_eca_requires_audition: null,
					_eca_booking_type: 'preference_based',
					_eca_status: 'active',
				},
				mcp_ai_eca_category: [],
			},
		],
	};
}

function json(res, body, headers = {}) {
	res.writeHead(200, { 'content-type': 'application/json; charset=utf-8', ...headers });
	res.end(JSON.stringify(body));
}

// ---------------------------------------------------------------------------
// Proposal 152 — the page-gate fixture modes.
//
//   WP_FIXTURE_GATE=503       HTML answers 503 + Retry-After unless authorized
//   WP_FIXTURE_GATE=holding   HTML answers 200 + a coming-soon page unless authorized
//   WP_FIXTURE_GATE=edge      HTML answers 401 + WWW-Authenticate: Basic
//
// `WP_FIXTURE_GATE_UPLOADS=holding` additionally puts `/wp-content/uploads/*`
// behind the same holding page. That is the staging.nugl.com shape (2026-12-22):
// the Under Construction plugin gates EVERY non-/wp-json path, uploads included,
// so an image fetch returns `200 text/html`. The e2e uses it to prove the forge's
// build-time image probe (and the localizer's content-type guard) degrade a
// non-image response to the plain fallback instead of aborting the build.
//
// `/wp-json/` stays open in 503 and holding — that pair IS the failure mode the
// gate exists for (content forges, design does not). Authorization is either
// the login session (wp-login.php below), the bypass query (`forge_bypass=1`),
// or Basic credentials for `edge`.
//
// Proposal 223 — the live-feed fixture mode (a third-party JSON upstream the
// managed feed route fetches):
//
//   WP_FIXTURE_FEED=on    /feed/wire answers 200 with a small item list
//   WP_FIXTURE_FEED=off   (default) /feed/wire answers 404
//
// The e2e scopes this off by default so no unrelated build can reach a feed.
// ---------------------------------------------------------------------------
const GATE_COOKIE = 'wordpress_logged_in_fixture=1';

function fixtureCredentials() {
	return {
		user: process.env.WP_FIXTURE_GATE_USER ?? 'forge',
		password: process.env.WP_FIXTURE_GATE_PASSWORD ?? 'secret',
	};
}

function fixtureAuthorized(req, url) {
	if (String(req.headers.cookie ?? '').includes(GATE_COOKIE)) {
		return true;
	}
	if (url.searchParams.get('forge_bypass') === '1') {
		return true;
	}
	const authorization = String(req.headers.authorization ?? '');
	if (authorization.startsWith('Basic ')) {
		const decoded = Buffer.from(authorization.slice(6), 'base64').toString('utf8');
		const { user, password } = fixtureCredentials();
		return decoded === `${user}:${password}`;
	}
	return false;
}

/** True when the request was answered by the gate (the caller returns). */
function handleFixtureGate(req, res, url, path, mode) {
	const uploadsGate = (process.env.WP_FIXTURE_GATE_UPLOADS ?? '').toLowerCase() === 'holding';
	const gatedUpload = uploadsGate && path.startsWith('/wp-content/uploads/');
	if (path === '/health' || path === '/echo-headers' || path.startsWith('/wp-json') || path.startsWith('/wp-includes') || path.startsWith('/feed')) {
		return false;
	}
	if (path.startsWith('/wp-content') && ! gatedUpload) {
		return false;
	}
	if (gatedUpload && fixtureAuthorized(req, url)) {
		return false;
	}
	if (path === '/wp-login.php') {
		if (req.method === 'POST') {
			let body = '';
			req.on('data', (chunk) => {
				body += chunk;
			});
			req.on('end', () => {
				const params = new URLSearchParams(body);
				const { user, password } = fixtureCredentials();
				const ok = params.get('log') === user && params.get('pwd') === password;
				res.writeHead(302, {
					location: ok ? `${ORIGIN}/` : `${ORIGIN}/wp-login.php?login=failed`,
					...(ok ? { 'set-cookie': `${GATE_COOKIE}; Path=/; HttpOnly` } : {}),
				});
				res.end();
			});
			return true;
		}
		res.writeHead(200, {
			'content-type': 'text/html; charset=utf-8',
			'set-cookie': 'wordpress_test_cookie=WP+Cookie+check; Path=/',
		});
		res.end('<!doctype html><html><body><form method="post"></form></body></html>');
		return true;
	}
	if (fixtureAuthorized(req, url)) {
		return false;
	}
	if (mode === 'edge') {
		res.writeHead(401, { 'www-authenticate': 'Basic realm="fixture"', 'content-type': 'text/plain' });
		res.end('auth required');
		return true;
	}
	if (mode === 'holding') {
		res.writeHead(200, { 'content-type': 'text/html; charset=utf-8' });
		res.end(
			'<!doctype html><html><head><title>Coming soon</title></head><body>' +
				'<div class="coming-soon"><h1>Coming soon</h1><p>Launching shortly.</p></div></body></html>'
		);
		return true;
	}
	res.writeHead(503, { 'content-type': 'text/html; charset=utf-8', 'retry-after': '600' });
	res.end('<!doctype html><html><body>Briefly unavailable for scheduled maintenance.</body></html>');
	return true;
}

export function createWpFixtureServer(port = PORT) {
	const data = createWpFixtureData();

	return http.createServer((req, res) => {
		const url = new URL(req.url ?? '/', ORIGIN);
		const path = url.pathname.replace(/\/+$/, '') || '/';
		const page = Number(url.searchParams.get('page') ?? '1');
		const perPage = Number(url.searchParams.get('per_page') ?? '100');

		const paginate = (all) => {
			const totalPages = Math.max(1, Math.ceil(all.length / perPage));
			const slice = all.slice((page - 1) * perPage, page * perPage);
			return { slice, headers: { 'x-wp-total': String(all.length), 'x-wp-totalpages': String(totalPages) } };
		};

		// wp/v2 honours `slug` as a collection query param — the fixture
		// mirrors that (the content tools filter by slug).
		const slug = url.searchParams.get('slug');
		const bySlug = (all) => (slug ? all.filter((entry) => entry.slug === slug) : all);

		const gateMode = process.env.WP_FIXTURE_GATE ?? '';
		if (gateMode && gateMode !== 'off' && handleFixtureGate(req, res, url, path, gateMode)) {
			return;
		}
		if (path === '/health') {
			res.writeHead(200, { 'content-type': 'text/plain' });
			res.end('ok');
			return;
		}
		// The gate tests' witness: echoes the request headers the client sent,
		// so a cookie that leaked off-origin is observable.
		if (path === '/echo-headers') {
			json(res, {
				cookie: String(req.headers.cookie ?? ''),
				cacheControl: String(req.headers['cache-control'] ?? ''),
				pragma: String(req.headers.pragma ?? ''),
			});
			return;
		}
		// Proposal 223 — the live-feed fixture mode. A feed upstream is a
		// third-party JSON endpoint; the e2e must never depend on one, so this
		// is a hermetic stand-in with the same wire shape the emitted route
		// projects. `WP_FIXTURE_FEED=on` serves the feed; the default `off`
		// leaves the route absent (404), so a build with a feed declared still
		// scaffolds without the upstream.
		if (path === '/feed/wire') {
			const mode = process.env.WP_FIXTURE_FEED ?? 'off';
			if (mode === 'off') {
				res.writeHead(404, { 'content-type': 'application/json' });
				res.end(JSON.stringify({ error: 'fixture feed disabled' }));
				return;
			}
			json(res, {
				items: [
					{
						id: 'fixture-1',
						title: 'Fixture headline about cannabis culture',
						category: 'cannabis',
						publisher_name: 'Fixture Press',
						publisher_url: `${ORIGIN}/press/fixture`,
						// The article link uses the nugl.ai shape (`source_url`), which the
						// template's cover/wire components also accept.
						source_url: `${ORIGIN}/press/fixture/story-1`,
						// Text-only card: the fixture carries no image, which is the common
						// case for a wire item and the path the template must render.
						image_url: null,
						published_at: '2026-12-22T00:00:00Z',
					},
					{
						id: 'fixture-2',
						title: 'Second fixture headline',
						category: 'crypto',
						publisher_name: 'Fixture Press',
						publisher_url: `${ORIGIN}/press/fixture-2`,
						source_url: `${ORIGIN}/press/fixture/story-2`,
						image_url: null,
						published_at: '2026-12-21T00:00:00Z',
					},
				],
			});
			return;
		}
		// Proposal 229 §8.22 — the front-pages viewer fixture. The design's
		// world viewer reads a SEPARATE upstream (`/front-pages?scope=`), not the
		// wire. `WP_FIXTURE_FEED=on` or `front-pages` serves it; `off` (default)
		// leaves the route absent. The shape is the live API's: an envelope with
		// `countries`/`total`/`rights_url` meta plus the per-item covers.
		if (path === '/feed/front-pages') {
			const mode = process.env.WP_FIXTURE_FEED ?? 'off';
			if (mode === 'off') {
				res.writeHead(404, { 'content-type': 'application/json' });
				res.end(JSON.stringify({ error: 'fixture feed disabled' }));
				return;
			}
			const scope = url.searchParams.get('scope') === 'business' ? 'business' : 'world';
			const covers = scope === 'business'
				? [
						{ publication: 'Forbes', country: 'World Business', image_url: `${ORIGIN}/covers/forbes.webp`, detail_url: 'https://www.frontpages.com/forbes/', freshness: 'current' },
						{ publication: 'Financial Times', country: 'World Business', image_url: `${ORIGIN}/covers/ft.webp`, detail_url: 'https://www.frontpages.com/financial-times/', freshness: 'older' },
					]
				: [
						{ publication: 'Clarín', country: 'Argentina', image_url: `${ORIGIN}/covers/clarin.webp`, detail_url: 'https://www.frontpages.com/clarin/', freshness: 'current' },
						{ publication: 'La Nación', country: 'Argentina', image_url: `${ORIGIN}/covers/la-nacion.webp`, detail_url: 'https://www.frontpages.com/la-nacion/', freshness: 'current' },
						{ publication: 'The Guardian', country: 'England', image_url: `${ORIGIN}/covers/guardian.webp`, detail_url: 'https://www.frontpages.com/the-guardian/', freshness: 'current' },
					];
			json(res, {
				scope,
				state: 'live',
				message: null,
				retrieved_at: '2026-12-25T05:34:24.627281+00:00',
				upstream_updated_at: '2026-12-25T05:34:27.746017+00:00',
				total: covers.length,
				country_count: scope === 'business' ? 1 : 2,
				countries: scope === 'business'
					? [ { name: 'World Business', count: covers.length } ]
					: [ { name: 'Argentina', count: 2 }, { name: 'England', count: 1 } ],
				items: covers,
				rights_url: 'https://nugl.ai/front-pages/rights',
			});
			return;
		}
		// Proposal 229 §8.45 — the same-origin media endpoint fixture (the design's
		// image-transform BFF, e.g. /api/v1/shop/cutout). `WP_FIXTURE_MEDIA_ENDPOINT`
		// `on` answers a 1x1 PNG for a source URL it trusts; `html` answers the
		// CMS holding page (the transform must reject a non-image); `off` (default)
		// leaves the route absent so a build with the endpoint still scaffolds.
		if (path === '/cutout') {
			const mode = process.env.WP_FIXTURE_MEDIA_ENDPOINT ?? 'off';
			if (mode === 'off') {
				res.writeHead(404, { 'content-type': 'application/json; charset=utf-8' });
				res.end(JSON.stringify({ error: 'fixture media endpoint disabled' }));
				return;
			}
			if (mode === 'html') {
				res.writeHead(200, { 'content-type': 'text/html; charset=utf-8' });
				res.end('<!doctype html><html><body>Coming soon</body></html>');
				return;
			}
			const source = url.searchParams.get('src') ?? '';
			if (!source) {
				res.writeHead(400, { 'content-type': 'application/json; charset=utf-8' });
				res.end(JSON.stringify({ error: 'src is required' }));
				return;
			}
			res.writeHead(200, {
				'content-type': 'image/png',
				'content-length': String(PIXEL_PNG.length),
				'cache-control': 'public, max-age=600',
				'x-fixture-transform': '1',
			});
			res.end(PIXEL_PNG);
			return;
		}
		// The publisher-domain lookup the lightbox resolves from the detail_url tail.
		if (path === '/front-pages/publisher') {
			const slug = url.searchParams.get('slug') ?? '';
			const domains = { forbes: 'forbes.com', 'financial-times': 'ft.com', clarin: 'clarin.com', 'la-nacion': 'lanacion.com.ar', 'the-guardian': 'theguardian.com' };
			const domain = domains[slug];
			json(res, domain ? { slug, website: `https://${domain}`, domain } : { slug, website: null });
			return;
		}

		// The homepage — the design-import fetch target (114 P1): a minimal
		// HTML document with an Elementor-style inline <style> so the wizard's
		// --design step extracts deterministic roles hermetically.
		if (path === '/') {
			res.writeHead(200, { 'content-type': 'text/html; charset=utf-8' });
			res.end(
				'<!doctype html><html><head><style>' +
					':root{--e-global-color-primary:#6ec1e4;--e-global-color-text:#444444;' +
					'--e-global-typography-primary-font-family:"Rubik";--e-global-typography-text-font-family:"Roboto";}' +
					'.hero{font-size:40px;padding:16px;border-radius:4px}' +
					'</style>' +
					// Proposal 130 — the measurement surface the tracking pass must
					// detect: GA4 (script + inline config), a Meta pixel, a consent
					// platform, a verification meta, and a <noscript> pixel that must
					// only ever be WARNED about.
					'<meta name="google-site-verification" content="fixture-verify-token">' +
					'<script async src="https://www.googletagmanager.com/gtag/js?id=G-FIXTURE1234"></script>' +
					'<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}' +
					'gtag("js",new Date());gtag("config","G-FIXTURE1234");</script>' +
					'<script src="https://connect.facebook.net/en_US/fbevents.js"></script>' +
					'<script>fbq("init","111222333444555");fbq("track","PageView");</script>' +
					'<script src="https://cdn-cookieyes.com/client_data/fixture/script.js"></script>' +
					'</head><body><h1 class="hero">Fixture Wares</h1>' +
					'<a class="btn">Buy</a><div class="card"></div>' +
					'<noscript><img src="https://www.facebook.com/tr?id=1&ev=PageView"></noscript>' +
					'</body></html>'
			);
			return;
		}
		if (path === '/wp-json' || path === '/wp-json/') {
			// `url` is the origin that ANSWERED, not the module default: an
			// ephemeral-port bind (the gate + CLI suites) would otherwise hand the
			// draft profile a dead URL.
			const host = String(req.headers.host ?? `127.0.0.1:${port}`);
			json(res, { ...data.root, url: `http://${host}` });
			return;
		}
		if (path === '/wp-json/wp/v2/types') {
			json(res, data.postTypes);
			return;
		}
		// Proposal 152 P4 — the bridge's gate-state route. `WP_FIXTURE_BRIDGE_GATE`
		// selects the verdict; `absent` simulates a site without the plugin.
		if (path === '/wp-json/nvoos-forge/v1/gate') {
			const mode = process.env.WP_FIXTURE_BRIDGE_GATE ?? 'off';
			if (mode === 'absent') {
				res.writeHead(404, { 'content-type': 'application/json' });
				res.end(JSON.stringify({ code: 'rest_no_route', message: 'No route was found matching the URL and request method.' }));
				return;
			}
			const gated = mode === 'maintenance' || mode === 'coming_soon';
			json(res, {
				maintenance: gated,
				mode: gated ? mode : 'off',
				plugin: mode === 'coming_soon' ? 'elementor' : mode === 'maintenance' ? 'wp-maintenance-mode' : null,
				checkedAt: '2026-11-20T00:00:00+00:00',
			});
			return;
		}
		if (path === '/wp-json/wp/v2/posts') {
			const { slice, headers } = paginate(bySlug(data.posts));
			json(res, slice, headers);
			return;
		}
		if (path === '/wp-json/wp/v2/pages') {
			const { slice, headers } = paginate(bySlug(data.pages));
			json(res, slice, headers);
			return;
		}
		if (path === '/wp-json/wp/v2/mcp_ai_eca') {
			const { slice, headers } = paginate(bySlug(data.mcpAiEca));
			json(res, slice, headers);
			return;
		}
		const pageMatch = path.match(/^\/wp-json\/wp\/v2\/pages\/(\d+)$/);
		if (pageMatch) {
			const doc = data.pages.find((page) => page.id === Number(pageMatch[1]));
			if (doc) {
				json(res, { slug: doc.slug });
			} else {
				res.writeHead(404, { 'content-type': 'application/json' });
				res.end(JSON.stringify({ code: 'rest_post_invalid_id', message: 'Invalid page ID.' }));
			}
			return;
		}
		if (path === '/wp-json/wc/v3/products') {
			const { slice, headers } = paginate(bySlug(data.wooProducts));
			json(res, slice, headers);
			return;
		}
		// Single-product detail routes (Proposal 104 Q4 — the SSR product
		// route fetches one document at request time; the shapes mirror the
		// collection documents so both render paths stay identical).
		const wooProductMatch = path.match(/^\/wp-json\/wc\/v3\/products\/(\d+)$/);
		if (wooProductMatch) {
			const doc = data.wooProducts.find((product) => product.id === Number(wooProductMatch[1]));
			if (doc) {
				json(res, doc);
			} else {
				res.writeHead(404, { 'content-type': 'application/json' });
				res.end(JSON.stringify({ code: 'woocommerce_rest_product_invalid_id', message: 'Invalid product ID.' }));
			}
			return;
		}
		if (path === '/wp-json/wp/v2/product') {
			const { slice, headers } = paginate(data.wpProducts);
			json(res, slice, headers);
			return;
		}
		const wpProductMatch = path.match(/^\/wp-json\/wp\/v2\/product\/(\d+)$/);
		if (wpProductMatch) {
			const doc = data.wpProducts.find((product) => product.id === Number(wpProductMatch[1]));
			if (doc) {
				// _embed carries the featured media, mirroring wp/v2 collections.
				const sourceUrl = data.media[doc.featured_media]?.source_url;
				json(res, sourceUrl ? { ...doc, _embedded: { 'wp:featuredmedia': [{ source_url: sourceUrl }] } } : doc);
			} else {
				res.writeHead(404, { 'content-type': 'application/json' });
				res.end(JSON.stringify({ code: 'rest_post_invalid_id', message: 'Invalid product ID.' }));
			}
			return;
		}
		// Proposal 132 — the Forge Bridge's stored-redirects export. The fixture
		// carries a 301 and a 302 so the build path proves non-301 statuses flow
		// through to _redirects unchanged.
		if (path === '/wp-json/nvoos-forge/v1/redirects') {
			json(res, {
				available: true,
				enabled: true,
				count: 2,
				truncated: false,
				providers: { redirection: 2, rankmath: 0 },
				skipped: { regex: 0, query: 0, match: 0, action: 0, invalid: 0, duplicate: 0 },
				redirects: [
					{ source: '/legacy-fixture/', target: '/posts/1/fjord-merino-sweater/', type: 302 },
					{ source: '/old-fixture/', target: '/products/101/fjord-merino-sweater/', type: 301 },
				],
			});
			return;
		}
		if (path === '/wp-json/nvoos-commerce/v1/products') {
			const limit = Number(url.searchParams.get('limit') ?? '100');
			const pageNum = Number(url.searchParams.get('page') ?? '1');
			const total = data.payloadProducts.length;
			const totalPages = Math.max(1, Math.ceil(total / limit));
			const slice = data.payloadProducts.slice((pageNum - 1) * limit, pageNum * limit);
			json(res, {
				docs: slice,
				totalDocs: total,
				limit,
				totalPages,
				page: pageNum,
				hasNextPage: pageNum < totalPages,
				hasPrevPage: pageNum > 1,
			});
			return;
		}
		// Local content (Proposal 135 §D4) — the same envelope, plus the
		// `where[slug][equals]` filter the draft-aware preview page uses.
		if (path === '/wp-json/nvoos-commerce/v1/local') {
			const limit = Number(url.searchParams.get('limit') ?? '100');
			const pageNum = Number(url.searchParams.get('page') ?? '1');
			const slugFilter = url.searchParams.get('where[slug][equals]');
			const all = slugFilter
				? data.payloadLocal.filter((doc) => doc.slug === slugFilter)
				: data.payloadLocal;
			const total = all.length;
			const totalPages = Math.max(1, Math.ceil(total / limit));
			const slice = all.slice((pageNum - 1) * limit, pageNum * limit);
			json(res, {
				docs: slice,
				totalDocs: total,
				limit,
				totalPages,
				page: pageNum,
				hasNextPage: pageNum < totalPages,
				hasPrevPage: pageNum > 1,
			});
			return;
		}
		const payloadProductMatch = path.match(/^\/wp-json\/nvoos-commerce\/v1\/products\/(\d+)$/);
		if (payloadProductMatch) {
			const doc = data.payloadProducts.find((product) => product.id === Number(payloadProductMatch[1]));
			if (doc) {
				json(res, doc);
			} else {
				res.writeHead(404, { 'content-type': 'application/json' });
				res.end(JSON.stringify({ code: 'not_found', message: 'Product not found.' }));
			}
			return;
		}
		const mediaMatch = path.match(/^\/wp-json\/wp\/v2\/media\/(\d+)$/);
		if (mediaMatch) {
			const doc = data.media[Number(mediaMatch[1])];
			if (doc) {
				json(res, doc);
			} else {
				res.writeHead(404, { 'content-type': 'application/json' });
				res.end(JSON.stringify({ code: 'rest_post_invalid_id', message: 'Invalid media ID.' }));
			}
			return;
		}
		if ( path.startsWith( '/wp-content/uploads/' ) ) {
			res.writeHead( 200, { 'content-type': 'image/png', 'content-length': String( PIXEL_PNG.length ) } );
			res.end( PIXEL_PNG );
			return;
		}
		// Icon-font fixture (2026-11-15): a theme sheet with two families. One
		// lists a woff2 that exists and a ttf that 404s; the other's only source
		// is dead. The localizer must prune the dead src, keep the surviving
		// face, and report the fully-lost family as USED when the page has its
		// glyph class.
		if ( path === '/wp-content/themes/fixture/assets/css/icon-font.css' ) {
			const css = [
				'@font-face{font-family:"fixture-icons";src:url("../fonts/fixture-icons.woff2") format("woff2"),url("../fonts/fixture-icons.ttf") format("truetype");}',
				'@font-face{font-family:"missing-icons";src:url("../fonts/missing-icons.woff2") format("woff2");}',
				'.fixture-icon{font-family:"fixture-icons";font-style:normal}',
				'.fixture-icon-flag:before{content:"\\e024"}',
				'.missing-icon{font-family:"missing-icons";font-style:normal}',
			].join( '\n' );
			res.writeHead( 200, { 'content-type': 'text/css; charset=utf-8' } );
			res.end( css );
			return;
		}
		if ( path === '/wp-content/themes/fixture/assets/fonts/fixture-icons.woff2' ) {
			res.writeHead( 200, { 'content-type': 'font/woff2' } );
			res.end( Buffer.from( 'fixture-font-bytes' ) );
			return;
		}
		if ( path === '/wp-content/themes/fixture/assets/fonts/fixture-icons.ttf' ) {
			res.writeHead( 404, { 'content-type': 'text/plain' } );
			res.end( 'missing ttf' );
			return;
		}
		res.writeHead(404, { 'content-type': 'application/json' });
		res.end(JSON.stringify({ code: 'rest_no_route', message: 'No route was found matching the URL and request method.' }));
	});
}

// Direct execution: serve until killed.
const invokedPath = process.argv[1] ? pathToFileURL(path.resolve(process.argv[1])).href : '';
if (import.meta.url === invokedPath) {
	const server = createWpFixtureServer(PORT);
	server.listen(PORT, '127.0.0.1', () => {
		if (!QUIET) {
			console.log(`WP fixture listening on ${ORIGIN}`);
		}
	});
	process.on('SIGINT', () => server.close(() => process.exit(0)));
}
