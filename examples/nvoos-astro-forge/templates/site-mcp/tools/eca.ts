// SPDX-License-Identifier: MIT
/**
 * @fileoverview Read-only ECA catalogue and availability tools for the
 * site MCP, including the not-configured availability state.
 */
// ---------------------------------------------------------------------------
// eca.ts — read-only ECA catalogue tools (Proposal 182 P0/P2).
//
// Reads the public WordPress REST collection (wp/v2/mcp_ai_eca). Only an
// allowlisted projection is returned: no drafts, no private meta, no member
// or enrolment data. The ECA toolkit remains the system of record.
// ---------------------------------------------------------------------------

import type { McpServer } from '@modelcontextprotocol/server';
import { z } from 'zod';
import { READ_ONLY_TOOL, envValue, errorResult, fetchJson, resolveCmsBase, text } from './util.js';

const LIMIT_DEFAULT = 20;
const LIMIT_MAX = 50;

interface EcaTerm {
	id?: number;
	name?: string;
	slug?: string;
	taxonomy?: string;
}

interface EcaRecord {
	id?: number;
	slug?: string;
	link?: string;
	date?: string;
	title?: { rendered?: string };
	excerpt?: { rendered?: string };
	content?: { rendered?: string };
	status?: string;
	_embedded?: Record<string, unknown>;
}

function decodeEntities(value: string): string {
	return value
		.replace(/&nbsp;/g, ' ')
		.replace(/&#0?39;/g, "'")
		.replace(/&quot;/g, '"')
		.replace(/&lt;/g, '<')
		.replace(/&gt;/g, '>')
		.replace(/&amp;/g, '&');
}

/** HTML → single-line plain text (no markup is ever returned to a model). */
function plainText(value: unknown): string {
	if (typeof value !== 'string') {
		return '';
	}
	return decodeEntities(value.replace(/<[^>]*>/g, ' ')).replace(/\s+/g, ' ').trim();
}

function ecaBase(): string | null {
	const cms = resolveCmsBase();
	if (!cms) {
		return null;
	}
	const rest = (envValue('NVOOS_ECA_REST_BASE') || 'wp/v2/mcp_ai_eca').replace(/^\/+/, '');
	return `${cms}/${rest}`;
}

function termsOf(record: EcaRecord): Array<{ id?: number; name: string; slug?: string; taxonomy?: string }> {
	const embedded = record._embedded?.['wp:term'];
	if (!Array.isArray(embedded)) {
		return [];
	}
	const terms: EcaTerm[] = [];
	for (const group of embedded) {
		if (Array.isArray(group)) {
			for (const term of group) {
				if (term && typeof term === 'object') {
					terms.push(term as EcaTerm);
				}
			}
		}
	}
	return terms
		.filter((term) => typeof term.name === 'string')
		.map((term) => ({
			id: typeof term.id === 'number' ? term.id : undefined,
			name: String(term.name),
			slug: typeof term.slug === 'string' ? term.slug : undefined,
			taxonomy: typeof term.taxonomy === 'string' ? term.taxonomy : undefined,
		}));
}

function summaryOf(record: EcaRecord) {
	return {
		id: typeof record.id === 'number' ? record.id : null,
		slug: typeof record.slug === 'string' ? record.slug : null,
		title: plainText(record.title?.rendered),
		summary: plainText(record.excerpt?.rendered),
		url: typeof record.link === 'string' ? record.link : null,
		date: typeof record.date === 'string' ? record.date : null,
		categories: termsOf(record),
	};
}

const categoryParam = () => envValue('NVOOS_ECA_CATEGORY_PARAM') || 'mcp_ai_eca_category';

export function registerEcaTools(
	server: McpServer,
	allow: (name: string) => boolean = () => true
): void {
	if (allow('eca_list')) {
	server.registerTool(
		'eca_list',
		{
			title: 'List ECA activities',
			description:
				'List the public ECA catalogue (published activities only) with an optional text search and category filter. Returns an allowlisted projection — never drafts, private meta or member data. Read-only.',
			annotations: READ_ONLY_TOOL,
			inputSchema: z.object({
				search: z.string().max(120).optional(),
				category: z.string().max(120).optional(),
				limit: z.number().int().min(1).max(LIMIT_MAX).optional(),
				cursor: z.string().max(12).optional(),
			}),
		},
		async (args) => {
			const base = ecaBase();
			if (!base) {
				return errorResult('the CMS origin is not configured (set NVOOS_TARGET_SITE)', {
					error: 'not_configured',
				});
			}

			const page = Math.max(1, Number.parseInt(args.cursor ?? '1', 10) || 1);
			const limit = Math.min(LIMIT_MAX, Math.max(1, args.limit ?? LIMIT_DEFAULT));
			const query = new URLSearchParams({
				per_page: String(limit),
				page: String(page),
				_embed: 'wp:term',
			});
			if (args.search) {
				query.set('search', args.search);
			}
			if (args.category) {
				query.set(categoryParam(), args.category);
			}

			let response: Response;
			try {
				response = await fetchJson(`${base}?${query.toString()}`);
			} catch (error) {
				return errorResult(`eca_list failed: ${(error as Error).message}`, {
					error: 'request_failed',
				});
			}
			if (!response.ok) {
				return errorResult(`eca_list failed: CMS responded ${response.status}`, {
					error: 'backend_error',
					status: response.status,
				});
			}

			const payload = (await response.json()) as unknown;
			if (!Array.isArray(payload)) {
				return errorResult('eca_list failed: unexpected response shape', {
					error: 'backend_error',
					status: response.status,
				});
			}

			const items = (payload as EcaRecord[]).map(summaryOf);
			const totalPages = Number.parseInt(response.headers.get('x-wp-totalpages') ?? '', 10);
			const total = Number.parseInt(response.headers.get('x-wp-total') ?? '', 10);
			const result = {
				collection: 'mcp_ai_eca',
				items,
				total: Number.isFinite(total) ? total : items.length,
				page,
				nextCursor: Number.isFinite(totalPages) && page < totalPages ? String(page + 1) : null,
			};
			return text(JSON.stringify(result, null, 2), result);
		}
	);

	}
	if (allow('eca_get')) {
	server.registerTool(
		'eca_get',
		{
			title: 'Get an ECA activity',
			description:
				'Fetch one published ECA activity by id or slug, with its plain-text description and categories. Never returns drafts, private meta or member data. Read-only.',
			annotations: READ_ONLY_TOOL,
			inputSchema: z
				.object({
					id: z.number().int().positive().optional(),
					slug: z.string().min(1).max(200).optional(),
				})
				.refine((data) => Boolean(data.id) !== Boolean(data.slug), {
					message: 'provide exactly one of id or slug',
				}),
		},
		async (args) => {
			const base = ecaBase();
			if (!base) {
				return errorResult('the CMS origin is not configured (set NVOOS_TARGET_SITE)', {
					error: 'not_configured',
				});
			}

			const url = args.id
				? `${base}/${args.id}?_embed=wp:term`
				: `${base}?slug=${encodeURIComponent(String(args.slug))}&_embed=wp:term`;

			let response: Response;
			try {
				response = await fetchJson(url);
			} catch (error) {
				return errorResult(`eca_get failed: ${(error as Error).message}`, {
					error: 'request_failed',
				});
			}
			if (response.status === 404) {
				return errorResult('ECA activity not found', { error: 'not_found' });
			}
			if (!response.ok) {
				return errorResult(`eca_get failed: CMS responded ${response.status}`, {
					error: 'backend_error',
					status: response.status,
				});
			}

			const payload = (await response.json()) as EcaRecord | EcaRecord[];
			const record = Array.isArray(payload) ? payload[0] : payload;
			if (!record || typeof record !== 'object') {
				return errorResult('ECA activity not found', { error: 'not_found' });
			}
			if (record.status && record.status !== 'publish') {
				return errorResult('ECA activity not found', { error: 'not_found' });
			}

			const result = {
				...summaryOf(record),
				description: plainText(record.content?.rendered),
			};
			return text(JSON.stringify(result, null, 2), result);
		}
	);

	}
	if (allow('eca_availability')) {
	server.registerTool(
		'eca_availability',
		{
			title: 'ECA activity availability',
			description:
				'Proxy the public ECA availability read once the toolkit exposes it (NVOOS_ECA_AVAILABILITY_URL). Never computes slots locally and never exposes guest or enrolment data. Read-only.',
			annotations: READ_ONLY_TOOL,
			inputSchema: z.object({
				activity: z.union([z.number().int().positive(), z.string().min(1).max(200)]),
				date: z.string().max(10).optional(),
			}),
		},
		async (args) => {
			const endpoint = envValue('NVOOS_ECA_AVAILABILITY_URL');
			if (!endpoint) {
				return errorResult(
					'ECA availability is not configured yet (set NVOOS_ECA_AVAILABILITY_URL after Proposal 163 P1)',
					{ error: 'not_configured' }
				);
			}
			const url = new URL(endpoint);
			url.searchParams.set('activity', String(args.activity));
			if (args.date) {
				url.searchParams.set('date', args.date);
			}

			let response: Response;
			try {
				response = await fetchJson(url.toString());
			} catch (error) {
				return errorResult(`eca_availability failed: ${(error as Error).message}`, {
					error: 'request_failed',
				});
			}
			if (!response.ok) {
				return errorResult(`eca_availability failed: backend responded ${response.status}`, {
					error: 'backend_error',
					status: response.status,
				});
			}
			const payload = await response.json();
			return text(JSON.stringify(payload, null, 2), payload);
		}
	);
	}
}
