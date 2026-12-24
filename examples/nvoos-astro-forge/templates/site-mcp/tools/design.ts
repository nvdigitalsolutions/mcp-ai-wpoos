// SPDX-License-Identifier: MIT
/**
 * @fileoverview Read-only design and contrast tools for the site MCP,
 * including the token and contrast readbacks.
 */
// ---------------------------------------------------------------------------
// design.ts — read-only design tools (Proposal 182 P3).
//
// The forged site publishes its DTCG token document at /tokens.dtcg.json and
// the contrast check is pure arithmetic. No write path exists here: a site
// MCP never mutates the design system.
// ---------------------------------------------------------------------------

import type { McpServer } from '@modelcontextprotocol/server';
import { z } from 'zod';
import { READ_ONLY_TOOL, errorResult, fetchJson, siteOrigin, text } from './util.js';

interface Rgb {
	r: number;
	g: number;
	b: number;
}

/** Parse `#rgb`, `#rrggbb` (alpha is ignored for the WCAG ratio). */
function parseHex(value: string): Rgb | null {
	const match = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(value.trim());
	if (!match) {
		return null;
	}
	const hex = match[1];
	const full =
		hex.length === 3
			? hex
					.split('')
					.map((char) => char + char)
					.join('')
			: hex;
	return {
		r: Number.parseInt(full.slice(0, 2), 16),
		g: Number.parseInt(full.slice(2, 4), 16),
		b: Number.parseInt(full.slice(4, 6), 16),
	};
}

/** WCAG 2.2 relative luminance. */
function luminance({ r, g, b }: Rgb): number {
	const channel = (value: number) => {
		const c = value / 255;
		return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
	};
	return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);
}

function contrast(fg: Rgb, bg: Rgb) {
	const a = luminance(fg);
	const b = luminance(bg);
	const ratio = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
	return {
		ratio: Math.round(ratio * 100) / 100,
		aa: ratio >= 4.5,
		aaa: ratio >= 7,
		aaLarge: ratio >= 3,
		aaaLarge: ratio >= 4.5,
	};
}

/** WCAG contrast for two hex colors; null when either cannot be parsed. */
export function wcagContrast(fgValue: string, bgValue: string) {
	const fg = parseHex(fgValue);
	const bg = parseHex(bgValue);
	if (!fg || !bg) {
		return null;
	}
	return { fg: fgValue, bg: bgValue, ...contrast(fg, bg) };
}

export function registerDesignTools(
	server: McpServer,
	allow: (name: string) => boolean = () => true
): void {
	if (allow('tokens_get')) {
	server.registerTool(
		'tokens_get',
		{
			title: 'Read design tokens',
			description:
				'Read the site’s DTCG design-token document (served at /tokens.dtcg.json). Pass a group name to narrow the result. Read-only.',
			annotations: READ_ONLY_TOOL,
			inputSchema: z.object({
				group: z.string().max(80).optional(),
				include_groups: z.boolean().optional(),
			}),
		},
		async (args) => {
			const origin = siteOrigin();
			if (!origin) {
				return errorResult('the site origin is not configured (set ASTRO_SITE)', {
					error: 'not_configured',
				});
			}
			let response: Response;
			try {
				response = await fetchJson(`${origin}/tokens.dtcg.json`);
			} catch (error) {
				return errorResult(`tokens_get failed: ${(error as Error).message}`, {
					error: 'request_failed',
				});
			}
			if (!response.ok) {
				return errorResult(`tokens_get failed: origin responded ${response.status}`, {
					error: 'backend_error',
					status: response.status,
				});
			}
			const doc = (await response.json()) as Record<string, unknown>;
			if (args.group) {
				const payload = {
					source: '/tokens.dtcg.json',
					group: args.group,
					value: (doc as Record<string, unknown>)[args.group] ?? null,
				};
				return text(JSON.stringify(payload, null, 2), payload);
			}
			const payload = { source: '/tokens.dtcg.json', document: doc };
			return text(JSON.stringify(payload, null, 2), payload);
		}
	);

	}
	if (allow('contrast_check')) {
	server.registerTool(
		'contrast_check',
		{
			title: 'Check color contrast',
			description:
				'Compute the WCAG 2.2 contrast ratio between two hex colors and report AA/AAA pass levels. Read-only.',
			annotations: READ_ONLY_TOOL,
			inputSchema: z.object({ fg: z.string().max(20), bg: z.string().max(20) }),
		},
		async (args) => {
			const result = wcagContrast(args.fg, args.bg);
			if (!result) {
				return errorResult(
					'could not parse one of the colors (hex required, e.g. #1a1a1a)',
					{ error: 'invalid_color' }
				);
			}
			return text(JSON.stringify(result, null, 2), result);
		}
	);
	}
}
