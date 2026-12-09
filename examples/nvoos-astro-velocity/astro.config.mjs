// SPDX-License-Identifier: MIT
import { defineConfig, fontProviders, memoryCache } from 'astro/config';
import node from '@astrojs/node';
import react from '@astrojs/react';
import mcpBuildIntegration from './scripts/lib/mcp-build-integration.mjs';
import { fontCssVariable, providerFonts } from './src/lib/font-providers';
import { webfontFamilies } from './src/lib/webfonts';
import { semantic } from './src/lib/tokens.generated';

// ---------------------------------------------------------------------------
// Proposal 092 — NV-authored headless storefront.
//
// Rendering model (hybrid, revised by Proposal 104 §3.2):
//   - PDPs are on-demand SSR with route caching (Astro 7 route cache:
//     memoryCache provider + per-page tags) — build-time prerendering was
//     dropped because the hermetic mirror build baked fixture data (Defect B).
//   - PLPs, home, and dynamic pockets are on-demand SSR with Cache-Control
//     headers (see src/lib/commerce/client.ts) so the CDN caches them.
//   - Marketing pages are static markdown.
//
// The runtime binds ONLY to the same-origin /api/* proxy; the build no
// longer binds to anything (fully hermetic — only ASTRO_SITE is needed).
// Neither this file nor src/ may mention backend-specific URLs — the CI
// grep gate (tests/unit/contract-grep.test.ts) enforces it.
// ---------------------------------------------------------------------------

// The Astro Fonts API (6+): only families on the provider allowlist are
// resolved at build time, so an unknown brand face falls back to the
// webfonts.ts <link> instead of failing the build (Proposal 186 W1).
const fontFamilies = providerFonts(webfontFamilies([semantic.font]));

export default defineConfig({
	// Canonical host for sitemap.xml.ts, robots.txt.ts and canonical tags.
	site: process.env.ASTRO_SITE || 'https://store.nvoos.cloud',

	output: 'server',
	trailingSlash: 'always',

	adapter: node({ mode: 'standalone' }),

	// Proposal 104 §3.2 / D-series: Astro 7 route caching. Config-level
	// defaults merge with per-page Astro.cache.set (tags accumulate). The
	// in-process provider covers SSR compute; the CDN's s-maxage header is
	// the edge layer. Invalidation: webhook → redeploy (Velocity) / tag
	// purge within a deploy (optional /internal/revalidate, owner Q3).
	cache: { provider: memoryCache() },
	routeRules: {
		'/products/[...path]': { maxAge: 300, swr: 600, tags: ['products'] },
	},

	// The runtime /_image endpoint fetches absolute same-origin hrefs; the
	// site host must be allowlisted. Deriving it from ASTRO_SITE keeps test
	// builds (localhost) and production builds (real host) both working.
	image: {
		domains: [
			new URL(process.env.ASTRO_SITE || 'https://store.nvoos.cloud').hostname,
		],
	},

	// Self-hosted, preloaded fonts for allowlisted families. The family is
	// removed from the Google <link> in BaseLayout only when the provider owns
	// it, so there is exactly one source of truth per family.
	fonts: fontFamilies.map((name) => ({
		provider: fontProviders.google(),
		name,
		cssVariable: fontCssVariable(name),
		weights: [300, 400, 500, 600, 700],
		styles: ['normal', 'italic'],
		subsets: ['latin'],
		fallbacks: ['sans-serif'],
	})),

	// Scroll-driven reveals (Proposal 126 cross-pollination) declare
	// `animation-timeline` as a SEPARATE longhand — lightningcss (Vite 8's
	// default minifier) merges it into the `animation` shorthand, and Chrome
	// drops the whole declaration (the forge jayainc outage, 2026-11-06).
	// Pin the minifier to esbuild, which preserves the longhand; `esbuild`
	// is already a devDependency (Vite imports it at build time).
	vite: {
		build: {
			cssMinify: 'esbuild',
			// Proposal 104 D12 follow-up: keep bundled scripts EXTERNAL.
			// The per-response CSP hashes inline scripts; a page whose inline
			// set differs from the current document's (tabs, React helpers)
			// is blocked when ClientRouter navigates to it. External chunks
			// are covered by `'self'`, so the hash list stays page-invariant.
			assetsInlineLimit: 0,
		},
	},

	integrations: [
		react(),
		// Rebuilds dist/mcp-entry.mjs on astro:build:done — astro build
		// wipes dist/, so the /mcp bundle must be written after it finishes.
		mcpBuildIntegration(),
	],
});
