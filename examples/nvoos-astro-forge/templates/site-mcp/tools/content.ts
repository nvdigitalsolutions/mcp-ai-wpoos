// SPDX-License-Identifier: MIT
/**
 * @fileoverview Draft-first editorial tools with the manager-session write
 * boundary: create, update, delete, and publish gating.
 */
// ---------------------------------------------------------------------------
// content.ts — draft-first editorial tools over the nvoos-commerce content
// collections (Proposal 182 P2).
//
// Reads are public. Every write requires a manager session cookie because the
// CMS authorises editorial writes by session capability, not by the MCP
// token; a site-token principal can rebuild but cannot edit content. A
// publish status additionally requires the mcp:publish scope.
// ---------------------------------------------------------------------------

import type { McpServer } from '@modelcontextprotocol/server';
import { z } from 'zod';
import { getMcpRequestContext } from '../context.js';
import { scopeSatisfied } from './scopes.js';
import {
	DESTRUCTIVE_WRITE_TOOL,
	READ_ONLY_TOOL,
	WRITE_TOOL,
	errorResult,
	resolveApiBase,
	text,
} from './util.js';

const CONTENT_TYPES = ['page', 'post'] as const;
const typeSchema = z.enum(CONTENT_TYPES);
const STATUS_VALUES = ['draft', 'pending', 'publish', 'future'] as const;

const MANAGER_REQUIRED = 'content writes require a manager session cookie';
const NO_BASE = 'the content contract is not configured (set NVOOS_API_BASE or NVOOS_SSR_API_ORIGIN)';

const fieldsObject = z.object({
	title: z.string().min(1).max(300),
	excerpt: z.string().max(600).optional(),
	content: z.string().max(100_000).optional(),
	seoTitle: z.string().max(300).optional(),
	seoDescription: z.string().max(500).optional(),
	status: z.enum(STATUS_VALUES).optional(),
	publishAt: z.string().max(64).optional(),
	categoryId: z.number().int().positive().optional(),
});

const createSchema = fieldsObject
	.extend({
		type: typeSchema,
		status: z.enum(STATUS_VALUES).default('draft'),
	})
	.refine((data) => Boolean(data.title || data.content), {
		message: 'a document needs a title or content',
	});

const updateSchema = fieldsObject
	.partial()
	.extend({ type: typeSchema, id: z.number().int().positive() });

function joinPath(base: string, path: string): string {
	return `${base.replace(/\/+$/, '')}/${path.replace(/^\/+/, '')}`;
}

function managerCookie(): string | null {
	return getMcpRequestContext()?.cookie ?? null;
}

function principalCanPublish(splitPublish: boolean): boolean {
	const scopes = getMcpRequestContext()?.principal?.scopes;
	return Boolean(scopes && scopeSatisfied(scopes, 'mcp:publish', splitPublish));
}

async function readJson(response: Response): Promise<unknown> {
	try {
		return await response.json();
	} catch {
		return null;
	}
}

async function writeRequest(
	method: 'POST' | 'PATCH' | 'DELETE',
	path: string,
	body: Record<string, unknown> | null,
	options: { splitPublish: boolean; wantsPublish: boolean }
) {
	const cookie = managerCookie();
	if (!cookie) {
		return errorResult(MANAGER_REQUIRED, { error: 'manager_session_required' });
	}
	if (options.wantsPublish && !principalCanPublish(options.splitPublish)) {
		return errorResult(
			'publishing requires the mcp:publish scope (the CMS will also enforce publish_posts)',
			{ error: 'publish_scope_required' }
		);
	}
	const base = resolveApiBase();
	if (!base) {
		return errorResult(NO_BASE, { error: 'no_contract_base' });
	}
	const url = joinPath(base, path);
	let response: Response;
	try {
		response = await fetch(url, {
			method,
			headers: {
				accept: 'application/json',
				'content-type': 'application/json',
				cookie,
			},
			body: body ? JSON.stringify(body) : undefined,
			signal: AbortSignal.timeout(15000),
		});
	} catch (error) {
		return errorResult(`content ${method} failed: ${(error as Error).message}`, {
			error: 'request_failed',
		});
	}
	const payload = await readJson(response);
	if (!response.ok) {
		return errorResult(`content ${method} failed: backend responded ${response.status}`, {
			error: 'backend_error',
			method,
			status: response.status,
			payload,
		});
	}
	return text(JSON.stringify(payload, null, 2), payload);
}

export function registerContentTools(
	server: McpServer,
	options: {
		splitPublish: boolean;
		includeReads: boolean;
		includeWrites: boolean;
		allow?: (name: string) => boolean;
	}
): void {
	const allow = options.allow ?? (() => true);
	if ( options.includeReads && allow('content_list') ) {
		server.registerTool(
		'content_list',
		{
			title: 'List content documents',
			description:
				'List the content/pages or content/posts collection (paginated). Read-only; a non-publish status filter requires the manager session cookie.',
			annotations: READ_ONLY_TOOL,
			inputSchema: z.object({
				type: typeSchema,
				page: z.number().int().positive().optional(),
				limit: z.number().int().positive().max(100).optional(),
				status: z.enum([...STATUS_VALUES, 'any']).optional(),
			}),
		},
		async (args) => {
			const base = resolveApiBase();
			if (!base) {
				return errorResult(NO_BASE, { error: 'no_contract_base' });
			}
			const wantsDrafts = args.status !== undefined && args.status !== 'publish';
			const cookie = managerCookie();
			if (wantsDrafts && !cookie) {
				return errorResult(
					'content_list with a non-publish status filter requires a manager session cookie',
					{ error: 'manager_session_required' }
				);
			}

			const query = new URLSearchParams();
			if (args.page && args.page > 1) {
				query.set('page', String(args.page));
			}
			if (args.limit) {
				query.set('limit', String(args.limit));
			}
			if (args.status && args.status !== 'publish') {
				query.set('status', args.status);
			}
			const suffix = query.toString() ? `?${query.toString()}` : '';
			const url = `${joinPath(base, `content/${args.type}s`)}${suffix}`;

			let response: Response;
			try {
				response = await fetch(url, {
					headers: { accept: 'application/json', ...(cookie ? { cookie } : {}) },
					signal: AbortSignal.timeout(10000),
				});
			} catch (error) {
				return errorResult(`content_list failed: ${(error as Error).message}`, {
					error: 'request_failed',
				});
			}
			const payload = (await readJson(response)) as Record<string, unknown> | null;
			if (!response.ok || !payload || !Array.isArray(payload.docs)) {
				return errorResult(`content_list failed: backend responded ${response.status}`, {
					error: 'backend_error',
					status: response.status,
				});
			}
			const summarized = {
				collection: `content/${args.type}s`,
				docs: payload.docs,
				totalDocs: payload.totalDocs,
				limit: payload.limit,
				totalPages: payload.totalPages,
				page: payload.page,
				hasNextPage: payload.hasNextPage,
				hasPrevPage: payload.hasPrevPage,
			};
			return text(JSON.stringify(summarized, null, 2), summarized);
		}
	);
	}

	if ( options.includeReads && allow('content_get') ) {
	server.registerTool(
		'content_get',
		{
			title: 'Get content document',
			description:
				'Fetch one content document by id (drafts/pending need the manager cookie). Read-only.',
			annotations: READ_ONLY_TOOL,
			inputSchema: z.object({
				type: typeSchema,
				id: z.number().int().positive(),
			}),
		},
		async (args) => {
			const base = resolveApiBase();
			if (!base) {
				return errorResult(NO_BASE, { error: 'no_contract_base' });
			}
			const cookie = managerCookie();
			const url = joinPath(base, `content/${args.type}s/${args.id}`);
			let response: Response;
			try {
				response = await fetch(url, {
					headers: { accept: 'application/json', ...(cookie ? { cookie } : {}) },
					signal: AbortSignal.timeout(10000),
				});
			} catch (error) {
				return errorResult(`content_get failed: ${(error as Error).message}`, {
					error: 'request_failed',
				});
			}
			const payload = await readJson(response);
			if (!response.ok || payload === null || payload === undefined) {
				return errorResult(`content_get failed: backend responded ${response.status}`, {
					error: 'backend_error',
					status: response.status,
				});
			}
			return text(JSON.stringify(payload, null, 2), payload);
		}
	);
	}

	if (!options.includeWrites) {
		return;
	}

	if ( options.includeWrites && allow('content_create') ) {
	server.registerTool(
		'content_create',
		{
			title: 'Create content document',
			description:
				'Create a page or post (draft by default; publishing needs mcp:publish and the CMS capability). Manager session required. Write-gated.',
			annotations: WRITE_TOOL,
			inputSchema: createSchema,
		},
		async (args) => {
			const { type, categoryId, ...fields } = args;
			const body: Record<string, unknown> = { ...fields };
			if (categoryId !== undefined) {
				body.category = { id: categoryId };
			}
			return writeRequest('POST', `content/${type}s`, body, {
				splitPublish: options.splitPublish,
				wantsPublish: args.status === 'publish' || args.status === 'future',
			});
		}
	);
	}

	if ( options.includeWrites && allow('content_update') ) {
	server.registerTool(
		'content_update',
		{
			title: 'Update content document',
			description:
				'Update one page/post by id — fields and/or a status transition (publish/future needs mcp:publish and the CMS publish capability). Manager session required. Write-gated.',
			annotations: WRITE_TOOL,
			inputSchema: updateSchema,
		},
		async (args) => {
			const { type, id, categoryId, ...fields } = args;
			const body: Record<string, unknown> = { ...fields };
			if (categoryId !== undefined) {
				body.category = { id: categoryId };
			}
			return writeRequest('PATCH', `content/${type}s/${id}`, body, {
				splitPublish: options.splitPublish,
				wantsPublish: args.status === 'publish' || args.status === 'future',
			});
		}
	);
	}

	if ( options.includeWrites && allow('content_delete') ) {
	server.registerTool(
		'content_delete',
		{
			title: 'Delete content document',
			description:
				'Delete one page/post by id. Destructive — the backend removes the document permanently. Manager session required. Write-gated.',
			annotations: DESTRUCTIVE_WRITE_TOOL,
			inputSchema: z.object({
				type: typeSchema,
				id: z.number().int().positive(),
			}),
		},
		async (args) =>
			writeRequest('DELETE', `content/${args.type}s/${args.id}`, null, {
				splitPublish: options.splitPublish,
				wantsPublish: false,
			})
	);
	}
}
