// SPDX-License-Identifier: MIT
/**
 * @fileoverview Site MCP tool contracts (Proposal 182).
 */
import { createServer, type Server } from 'node:http';
import type { AddressInfo } from 'node:net';
import { afterEach, describe, expect, it } from 'vitest';
import { createSiteMcp } from '../templates/site-mcp/bff.ts';
import { wcagContrast } from '../templates/site-mcp/tools/design.ts';

const servers: Server[] = [];

afterEach(async () => {
	await Promise.all(
		servers.splice(0).map(
			(server) => new Promise<void>((resolve) => server.close(() => resolve()))
		)
	);
});

async function listen(server: Server): Promise<string> {
	await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', () => resolve()));
	servers.push(server);
	const { port } = server.address() as AddressInfo;
	return `http://127.0.0.1:${port}`;
}

const RECORD = {
	id: 7,
	slug: 'football',
	title: { rendered: 'Football Club' },
	excerpt: { rendered: '<p>Kick&nbsp;off at 4pm</p>' },
	content: { rendered: '<p>Full <b>description</b> for members.</p>' },
	link: 'https://cms.test/eca/football/',
	date: '2026-12-01T10:00:00',
	status: 'publish',
	private_member_note: 'coach phone 555',
	_embedded: {
		'wp:term': [[{ id: 5, name: 'Sport', slug: 'sport', taxonomy: 'mcp_ai_eca_category' }]],
	},
};

async function fixture(): Promise<string> {
	const server = createServer((req, res) => {
		const url = new URL(req.url ?? '/', 'http://localhost');
		const byId = /\/\d+$/.test(url.pathname);
		const payload = byId ? RECORD : [RECORD];
		res.statusCode = 200;
		res.setHeader('content-type', 'application/json');
		res.setHeader('x-wp-totalpages', '1');
		res.setHeader('x-wp-total', '1');
		res.end(JSON.stringify(payload));
	});
	return listen(server);
}

async function mcp(env: Record<string, string | undefined>) {
	const site = createSiteMcp(env);
	const server = createServer((req, res) => {
		void site.handler(req, res);
	});
	const origin = await listen(server);
	return { origin, site };
}

async function callTool(
	origin: string,
	name: string,
	args: Record<string, unknown> = {}
): Promise<{ status: number; body: Record<string, unknown> }> {
	const response = await fetch(`${origin}/mcp`, {
		method: 'POST',
		headers: {
			'content-type': 'application/json',
			accept: 'application/json, text/event-stream',
			'MCP-Protocol-Version': '2026-07-28',
			'Mcp-Method': 'tools/call',
			'Mcp-Name': name,
		},
		body: JSON.stringify({
			jsonrpc: '2.0',
			id: 1,
			method: 'tools/call',
			params: {
				name,
				arguments: args,
				_meta: {
					'io.modelcontextprotocol/protocolVersion': '2026-07-28',
					'io.modelcontextprotocol/clientCapabilities': {},
				},
			},
		}),
	});
	const text = await response.text();
	const contentType = response.headers.get('content-type') ?? '';
	const body = contentType.includes('text/event-stream')
		? JSON.parse(
				text
					.split('\n')
					.filter((line) => line.startsWith('data: '))
					.map((line) => line.slice(6))
					.join('\n')
			)
		: JSON.parse(text);
	return { status: response.status, body: body as Record<string, unknown> };
}

function structured(body: Record<string, unknown>): Record<string, unknown> {
	const result = body.result as { structuredContent?: Record<string, unknown> } | undefined;
	return result?.structuredContent ?? {};
}

describe('contrast_check (WCAG 2.2)', () => {
	it('computes the black/white maximum', () => {
		expect(wcagContrast('#000', '#fff')).toMatchObject({
			ratio: 21,
			aa: true,
			aaa: true,
			aaLarge: true,
		});
	});

	it('reports the AA boundary for grey on white', () => {
		const passing = wcagContrast('#767676', '#ffffff');
		expect(passing?.ratio).toBeGreaterThanOrEqual(4.5);
		expect(passing?.aa).toBe(true);

		const failing = wcagContrast('#777777', '#ffffff');
		expect(failing?.ratio).toBeLessThan(4.5);
		expect(failing?.aa).toBe(false);
		expect(failing?.aaLarge).toBe(true);
	});

	it('returns null for a non-hex colour', () => {
		expect(wcagContrast('rebeccapurple', '#fff')).toBeNull();
	});
});

describe('ECA catalogue projection', () => {
	it('returns an allowlisted public projection (no private fields)', async () => {
		const cms = await fixture();
		const { origin } = await mcp({
			ASTRO_SITE: 'https://eca.directory',
			NVOOS_TARGET_SITE: cms,
			NVOOS_MCP_READS: 'public',
			NVOOS_MCP_HOSTS: '127.0.0.1,localhost',
		});

		const { status, body } = await callTool(origin, 'eca_list');
		expect(status).toBe(200);
		const data = structured(body) as {
			items: Array<Record<string, unknown>>;
			nextCursor: string | null;
		};
		expect(data.items).toHaveLength(1);
		expect(data.items[0]).toMatchObject({
			id: 7,
			slug: 'football',
			title: 'Football Club',
			summary: 'Kick off at 4pm',
		});
		expect(data.nextCursor).toBeNull();
		expect(JSON.stringify(data)).not.toContain('coach phone');
		expect(JSON.stringify(data)).not.toContain('private_member_note');
	});

	it('fetches one activity by slug with plain-text content', async () => {
		const cms = await fixture();
		const { origin } = await mcp({
			ASTRO_SITE: 'https://eca.directory',
			NVOOS_TARGET_SITE: cms,
			NVOOS_MCP_READS: 'public',
			NVOOS_MCP_HOSTS: '127.0.0.1,localhost',
		});

		const { status, body } = await callTool(origin, 'eca_get', { slug: 'football' });
		expect(status).toBe(200);
		const data = structured(body) as Record<string, unknown>;
		expect(data.title).toBe('Football Club');
		expect(data.description).toBe('Full description for members.');
		expect(JSON.stringify(data)).not.toContain('coach phone');
	});
});
