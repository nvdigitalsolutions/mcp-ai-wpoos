// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// Portable Text — the structured block-content layer (Proposal 107,
// DECISION-2, D1). Open spec (portabletext.org), JSON-native, agent-friendly:
// the semantic intent of each block is explicit.
//
// This module is the app-side contract for agent-authored content:
//   - standard Portable Text `block` items (styles h2/h3, marks strong/em/link)
//   - an allowlisted set of custom block types (the commerce components)
//   - zod validation (loud failure — the D3 discipline)
//   - a raw-HTML sanitizer for the legacy `content`/`contentRendered` path
//
// Unknown custom types are REJECTED at the schema (never silently dropped)
// and the renderer's unknown fallback is visible-by-design.
// ---------------------------------------------------------------------------

import sanitizeHtml from 'sanitize-html';
import { z } from 'zod';

/** Custom block types — the allowlisted commerce components (107 §3.1). */
export const CUSTOM_BLOCK_TYPES = [
	'hero',
	'image',
	// A server-rendered image grid; the full-size view is a `:target` overlay
	// (no gallery library, no client bootstrap).
	'gallery',
	// A Mermaid diagram: source always server-rendered, SVG via a lazy
	// client:load island (no diagram library in the entry bundle).
	'diagram',
	// 3D product viewer — poster-first, rendered as a custom element.
	'model3d',
	'productGrid',
	'promotion',
	'testimonial',
	'faq',
	'stat',
	'tabs',
	// Proposal 136 §4.1 — the structural kinds that are also Portable Text
	// types. Deliberately NOT `pricing` (Woo owns prices; a plan table on a
	// storefront is a Product/Offer surface) and NOT `marquee` (Carousel.astro
	// already covers a repeated horizontal track).
	'comparison',
	'steps',
	'team',
	// Reports/analytics: a static SVG chart authored as nvoos-chart v2 JSON
	// (no client JS, data table included). Storefront-only: the forge has no
	// chart band to rebuild.
	'chart',
	// ECA/booking: an agenda + month grid rendered from event data, with no
	// calendar library (Proposal 163 Phase 4 contract).
	'calendar',
	// Apparel/POD: a measurement table (scoped headers, zero JS). Apparel and
	// print-on-demand PDPs need explicit units on every axis; a picture of a
	// size chart is unusable on a phone and invisible to a crawler.
	'sizeGuide',
	// Reservations: a server-rendered booking form that consumes the public
	// availability route (Proposal 163 P1 / 186 §7). Storefront-only — the
	// forge has no reservation band to rebuild.
	'booking',
] as const;

export type CustomBlockType = (typeof CUSTOM_BLOCK_TYPES)[number];

/** A standard Portable Text mark definition (strong/em/link). */
const markSchema = z.object({
	_type: z.literal('span'),
	text: z.string(),
	marks: z.array(z.string()).default([]),
});

/** A standard Portable Text mark definition (link-only allowlist). */
const linkMarkDefSchema = z.object({
	_key: z.string().min(1),
	_type: z.literal('link'),
	href: z.string().min(1),
});

/** A standard Portable Text block (one style + inline spans). */
const blockSchema = z.object({
	_type: z.literal('block'),
	style: z.enum(['normal', 'h2', 'h3']).default('normal'),
	children: z.array(markSchema).min(1),
	markDefs: z.array(linkMarkDefSchema).default([]),
});

const heroSchema = z.object({
	_type: z.literal('hero'),
	title: z.string().min(1).max(120),
	lede: z.string().max(500).optional(),
});

const imageSchema = z.object({
	_type: z.literal('image'),
	src: z.string().min(1),
	alt: z.string().max(300),
});

/**
 * A model URL must be root-relative or https — never protocol-relative (`//`)
 * and never another scheme. The viewer is a content-authored tag, so the
 * schema is where the fetch origin is decided (not the sanitizer alone).
 */
const SITE_ASSET = /^(?:\/(?!\/)|https:\/\/)/;

/**
 * Model3D block — a poster-first 3D product viewer.
 *
 * `poster` and `alt` are REQUIRED on purpose: the poster IS the no-JS, LCP and
 * reduced-data experience, so a block without one would ship an empty box to
 * every crawler and to anyone whose runtime never loads. `ar` is opt-in — a
 * model that is not AR-ready must not advertise AR to a phone.
 */
const model3dSchema = z.object({
	_type: z.literal('model3d'),
	src: z.string().min(1).max(500).regex(SITE_ASSET, 'src must be root-relative or https'),
	poster: z.string().min(1).max(500).regex(SITE_ASSET, 'poster must be root-relative or https'),
	alt: z.string().min(1).max(300),
	caption: z.string().max(300).optional(),
	ar: z.boolean().optional(),
});

/**
 * Gallery block — a bounded image grid. `alt` is required (empty means
 * decorative, matching the image block); the query-string-free `SITE_ASSET`
 * rule keeps the grid on same-origin or https sources.
 */
const galleryItemSchema = z.object({
	src: z.string().min(1).max(500).regex(SITE_ASSET, 'src must be root-relative or https'),
	alt: z.string().max(300),
	caption: z.string().max(300).optional(),
	width: z.number().int().positive().max(20000).optional(),
	height: z.number().int().positive().max(20000).optional(),
	// Optional responsive candidates. The shape is re-validated per candidate
	// in lib/gallery/spec.ts (each URL must pass SITE_ASSET again), so this
	// field only bounds the string.
	srcset: z.string().max(1200).optional(),
	sizes: z.string().max(300).optional(),
});

const gallerySchema = z.object({
	_type: z.literal('gallery'),
	/** Portable Text identity — keeps repeated galleries' anchors unique. */
	_key: z.string().min(1).max(120).optional(),
	title: z.string().max(120).optional(),
	caption: z.string().max(300).optional(),
	columns: z.union([z.literal(2), z.literal(3), z.literal(4)]).optional(),
	items: z.array(galleryItemSchema).min(1).max(24),
});

/**
 * Diagram block (Mermaid) — the source is bounded here; lib/diagram/spec.ts
 * detects the diagram type and the block renders a text fallback for a source
 * Mermaid cannot parse.
 */
const diagramSchema = z.object({
	_type: z.literal('diagram'),
	_key: z.string().min(1).max(120).optional(),
	kind: z.literal('mermaid').optional(),
	title: z.string().max(120).optional(),
	caption: z.string().max(300).optional(),
	source: z.string().min(1).max(8000),
});

const productGridSchema = z.object({
	_type: z.literal('productGrid'),
	ids: z.array(z.number().int().positive()).min(1).max(24),
});

const promotionSchema = z.object({
	_type: z.literal('promotion'),
	promotionId: z.number().int().positive(),
});

const testimonialSchema = z.object({
	_type: z.literal('testimonial'),
	quote: z.string().min(1).max(600),
	author: z.string().max(120).optional(),
});

const faqSchema = z.object({
	_type: z.literal('faq'),
	question: z.string().min(1).max(300),
	answer: z.string().min(1).max(1000),
});

const statSchema = z.object({
	_type: z.literal('stat'),
	value: z.string().min(1).max(40),
	label: z.string().max(120),
});

/**
 * Chart block (nvoos-chart v2 subset) — the data contract is validated at the
 * field level; the cross-field shape (values vs series vs data.items) is
 * normalized by src/lib/charts/spec.ts, which renders a visible fallback for
 * an empty payload. All caps mirror the chart-fence validator.
 */
const chartSchema = z.object({
	_type: z.literal('chart'),
	type: z
		.enum([
			'bar',
			'column',
			'line',
			'area',
			'pie',
			'donut',
			'sparkline',
			'histogram',
			'lollipop',
			'diverging',
			'dumbbell',
			'slope',
			'waterfall',
			'bullet',
			'heatmap',
			'waffle',
			'dial',
		])
		.optional(),
	title: z.string().max(120).optional(),
	caption: z.string().max(200).optional(),
	unit: z.string().max(60).optional(),
	labels: z.array(z.string().max(60)).max(40).optional(),
	values: z.array(z.number().finite()).max(120).optional(),
	series: z
		.array(
			z.object({
				name: z.string().min(1).max(60),
				values: z.array(z.number().finite()).max(120),
			})
		)
		.max(12)
		.optional(),
	data: z
		.object({
			items: z
				.array(
					z.object({
						label: z.string().min(1).max(60),
						value: z.number().finite().optional(),
						values: z.array(z.number().finite()).max(12).optional(),
					})
				)
				.max(40),
		})
		.optional(),
	mode: z.enum(['grouped', 'stacked', '100']).optional(),
	direction: z.enum(['horizontal', 'vertical']).optional(),
	sort: z.enum(['asc', 'desc']).optional(),
	table: z.boolean().optional(),
	/** Bullet-chart target line. */
	target: z.number().finite().optional(),
	/** Dial/radial maximum. */
	max: z.number().finite().positive().optional(),
});

/**
 * Comparison block (Proposal 136 §4.1) — a labelled fact table. The renderer
 * emits a real <table> with scoped headers, so this is a row/column contract,
 * not free markup. `values` aligns to `columns`.
 */
const comparisonSchema = z.object({
	_type: z.literal('comparison'),
	caption: z.string().max(200).optional(),
	columns: z.array(z.string().min(1).max(80)).min(2).max(6),
	rows: z
		.array(
			z.object({
				label: z.string().min(1).max(120),
				values: z.array(z.string().max(200)).min(1).max(6),
			})
		)
		.min(1)
		.max(20),
});

/** Steps block (136 §4.1) — an ORDERED process; the order is the information. */
const stepsSchema = z.object({
	_type: z.literal('steps'),
	items: z
		.array(
			z.object({
				title: z.string().min(1).max(120),
				body: z.string().max(600).optional(),
			})
		)
		.min(2)
		.max(12),
});

/** Team block (136 §4.1) — people and their roles. */
const teamSchema = z.object({
	_type: z.literal('team'),
	people: z
		.array(
			z.object({
				name: z.string().min(1).max(80),
				role: z.string().max(80).optional(),
				photo: z.string().min(1).optional(),
			})
		)
		.min(2)
		.max(12),
});

/**
 * The tabs custom block — the recursion point of the Portable Text tree
 * (108 Phase 1.3). Declared as an INTERFACE: TypeScript allows recursive
 * references through object properties, which the pure type-alias form
 * (`z.infer` of a self-referential schema) does not (ts2456/ts2502).
 */
export interface PortableTextTabsBlock {
	_type: 'tabs';
	_key?: string;
	tabs: Array<{
		title: string;
		blocks: PortableTextItem[];
	}>;
}

/**
 * One Portable Text top-level item — the discriminated union of the
 * non-recursive member schemas' output types plus the interface-declared
 * tabs member. Equivalent to `z.infer<typeof portableTextItemSchema>` by
 * construction (the schema const is annotated against it).
 */
/**
 * Calendar block (Proposal 163 Phase 4 subset) — events validated at the field
 * level; the month grid is built deterministically in src/lib/calendar/spec.ts.
 * `view`/`weekStart` are enums so a typo fails loudly, not silently.
 */
const calendarEventSchema = z.object({
	date: z.string().regex(/^\d{4}-\d{2}-\d{2}$/),
	endDate: z.string().regex(/^\d{4}-\d{2}-\d{2}$/).optional(),
	start: z.string().max(8).optional(),
	end: z.string().max(8).optional(),
	title: z.string().min(1).max(120),
	href: z.string().max(500).optional(),
	location: z.string().max(120).optional(),
	status: z.string().max(40).optional(),
});

const calendarSchema = z.object({
	_type: z.literal('calendar'),
	title: z.string().max(120).optional(),
	month: z.string().regex(/^\d{4}-\d{2}$/).optional(),
	view: z.enum(['agenda', 'month', 'both']).optional(),
	weekStart: z.enum(['mon', 'sun']).optional(),
	icsHref: z.string().max(500).optional(),
	/** Opt-in arrow-key grid navigation island (Proposal 186 W8). */
	interactive: z.boolean().optional(),
	events: z.array(calendarEventSchema).max(200),
});

/**
 * Size-guide block — a measurement table for apparel/POD PDPs. `columns` are
 * the size labels, `rows[].values` aligns to them (the spec normalizer forces
 * the table rectangular). Row labels carry the unit (`Chest (cm)`) because a
 * unit toggle would need script and this app is zero-JS by default.
 */
const sizeGuideSchema = z.object({
	_type: z.literal('sizeGuide'),
	_key: z.string().min(1).max(120).optional(),
	title: z.string().max(120).optional(),
	columns: z.array(z.string().min(1).max(80)).min(2).max(12),
	rows: z
		.array(
			z.object({
				label: z.string().min(1).max(120),
				values: z.array(z.string().max(80)).min(1).max(12),
			})
		)
		.min(1)
		.max(30),
	note: z.string().max(400).optional(),
	image: z
		.object({
			src: z
				.string()
				.min(1)
				.max(500)
				.regex(SITE_ASSET, 'src must be root-relative or https'),
			alt: z.string().max(300),
			width: z.number().int().positive().max(20000).optional(),
			height: z.number().int().positive().max(20000).optional(),
		})
		.optional(),
});

/**
 * Booking block — a server-rendered reservation form. `formId` is the
 * JetFormBuilder form that carries the NV oOS reservation action; a numeric
 * string is the only accepted shape (a slug could silently target another
 * form). `maxPartySize` is bounded to the route's own 1..20.
 */
const bookingSchema = z.object({
	_type: z.literal('booking'),
	_key: z.string().min(1).max(120).optional(),
	title: z.string().max(120).optional(),
	intro: z.string().max(300).optional(),
	venue: z.string().max(60).optional(),
	maxPartySize: z.number().int().min(1).max(20).optional(),
	formId: z
		.union([z.string(), z.number()])
		.transform((value) => String(value).trim())
		.refine((value) => /^\d{1,12}$/.test(value), 'formId must be the numeric form id')
		.optional(),
});

export type PortableTextItem =
	| z.infer<typeof blockSchema>
	| z.infer<typeof heroSchema>
	| z.infer<typeof imageSchema>
	| z.infer<typeof gallerySchema>
	| z.infer<typeof diagramSchema>
	| z.infer<typeof model3dSchema>
	| z.infer<typeof productGridSchema>
	| z.infer<typeof promotionSchema>
	| z.infer<typeof testimonialSchema>
	| z.infer<typeof faqSchema>
	| z.infer<typeof statSchema>
	| z.infer<typeof chartSchema>
	| z.infer<typeof calendarSchema>
	| z.infer<typeof comparisonSchema>
	| z.infer<typeof stepsSchema>
	| z.infer<typeof teamSchema>
	| z.infer<typeof sizeGuideSchema>
	| z.infer<typeof bookingSchema>
	| PortableTextTabsBlock;

/**
 * Tabs custom block schema (108 Phase 1.3) — the adopted WAI-ARIA tabs
 * components as a Portable Text type. Tab content is nested Portable Text
 * (recursive via z.lazy — declared before portableTextItemSchema,
 * resolved lazily).
 */
const tabsSchema = z.object({
	_type: z.literal('tabs'),
	_key: z.string().min(1).max(120).optional(),
	tabs: z
		.array(
			z.object({
				title: z.string().min(1).max(120),
				blocks: z.lazy(
					(): z.ZodType<PortableTextItem[]> =>
						z.array(portableTextItemSchema).min(1).max(20)
				),
			})
		)
		.min(1)
		.max(6),
});

/** One Portable Text top-level item (standard block or custom type). */
export const portableTextItemSchema = z.discriminatedUnion('_type', [
	blockSchema,
	...[
		heroSchema,
		imageSchema,
		gallerySchema,
		diagramSchema,
		model3dSchema,
		productGridSchema,
		promotionSchema,
		testimonialSchema,
		faqSchema,
		statSchema,
		chartSchema,
		calendarSchema,
		comparisonSchema,
		stepsSchema,
		teamSchema,
		sizeGuideSchema,
		bookingSchema,
		tabsSchema,
	],
]);

export const portableTextSchema = z
	.array(portableTextItemSchema)
	.max(100, 'a document carries at most 100 blocks');

/** Runtime TS shapes for renderers (zod-inferred). */
export type PortableTextBlock = PortableTextItem;
export type PortableTextCustomBlock = Exclude<PortableTextItem, { _type: 'block' }>;

/**
 * Validate a blocks payload — the content_validate gate and the render
 * boundary. Unknown types fail loudly with the offending index named;
 * link markDefs ride a second-pass scheme check (belt and braces on top of
 * the schema — javascript:/data: hrefs are rejected before render). The
 * walk recurses into nested content (tabs tab blocks) — every link in the
 * tree is checked, not just the top level (108 Phase 1.3).
 */
export function parsePortableText(input: unknown): PortableTextBlock[] {
	const result = portableTextSchema.safeParse(input);
	if (!result.success) {
		const issues = result.error.issues
			.map((issue) => `${issue.path.join('.')}: ${issue.message}`)
			.join('; ');
		throw new Error(`[portable-text] invalid blocks — ${issues}`);
	}
	for (const item of result.data) {
		assertSafeLinks(item);
	}
	return result.data;
}

/** Recurse a parsed item tree, rejecting unsafe link hrefs loudly. */
function assertSafeLinks(item: PortableTextItem): void {
	if (item._type === 'block') {
		for (const def of item.markDefs ?? []) {
			if (!isSafeHref(def.href)) {
				throw new Error(`[portable-text] unsafe link href rejected — "${def.href}"`);
			}
		}
		return;
	}
	if (item._type === 'tabs') {
		for (const tab of item.tabs) {
			for (const nested of tab.blocks) {
				assertSafeLinks(nested);
			}
		}
	}
}

/**
 * Raw-HTML sanitizer (D2) — the ONLY path agent-authored HTML may take.
 * Explicit tag/attribute allowlist; scripts, inline handlers and data: URIs
 * are stripped. Legacy WP-authored `contentRendered` may bypass this (it is
 * trusted upstream content, rendered exactly as today).
 */
const SANITIZE_OPTIONS: sanitizeHtml.IOptions = {
	allowedTags: [
		'p',
		'br',
		'strong',
		'em',
		'b',
		'i',
		'u',
		'a',
		'ul',
		'ol',
		'li',
		'h2',
		'h3',
		'h4',
		'blockquote',
		'code',
		'pre',
		'img',
		'figure',
		'figcaption',
	],
	allowedAttributes: {
		a: ['href', 'title', 'rel', 'target'],
		img: ['src', 'alt', 'title', 'width', 'height'],
		code: ['class'],
	},
	allowedSchemes: ['http', 'https', 'mailto'],
	allowedSchemesByTag: { img: ['http', 'https'] },
	transformTags: {
		a: sanitizeHtml.simpleTransform('a', {
			rel: 'noopener noreferrer',
		}),
	},
};

/** Sanitize raw HTML from an agent-authored content field. */
export function sanitizeContentHtml(html: string): string {
	return sanitizeHtml(html, SANITIZE_OPTIONS);
}

/** Reject javascript:/data: hrefs in link marks — belts and braces (D3). */
export function isSafeHref(href: string): boolean {
	try {
		const url = new URL(href, 'https://invalid.local');
		return url.protocol === 'https:' || url.protocol === 'http:' || url.protocol === 'mailto:';
	} catch {
		return false;
	}
}
