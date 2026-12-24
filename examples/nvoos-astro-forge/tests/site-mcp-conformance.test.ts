// SPDX-License-Identifier: MIT
/**
 * @fileoverview Site MCP wire conformance (Proposal 182): PRM, challenges,
 * scope filtering, and tool envelopes.
 */
import { createHash } from 'node:crypto';
import { createServer, type Server } from 'node:http';
import type { AddressInfo } from 'node:net';
import { afterEach, describe, expect, it } from 'vitest';
import { createSiteMcp } from '../templates/site-mcp/bff.ts';

const sha256 = (value: string) => createHash('sha256').update(value).digest('hex');
const WRITE_HASH = sha256('write-secret');

type Rpc = { jsonrpc: '2.0'; result?: Record<string, unknown>; error?: { code: number; message: string } };

const servers: Server[] = [];

async function start(env: Record<string, string | undefined>) {
	const site = createSiteMcp(env);
	const server = createServer((req, res) => {
		const path = (req.url ?? '/').split('?')[0];
		if (site.prm && path === '/.well-known/oauth-protected-resource/mcp') {
			site.prm(req, res);
			return;
		}
		if (path === '/mcp') {
			void site.handler(req, res);
			return;
		}
		res.statusCode = 404;
		res.end();
	});
	await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', () => resolve()));
	servers.push(server);
	const { port } = server.address() as AddressInfo;
	return { origin: `http://127.0.0.1:${port}`, prm: site.prm };
}

afterEach(async () => {
	await Promise.all(
		servers.splice(0).map(
			(server) => new Promise<void>((resolve) => server.close(() => resolve()))
		)
	);
});

function modernHeaders(method: string, name?: string): Record<string, string> {
	return {
		'content-type': 'application/json',
		accept: 'application/json, text/event-stream',
		'MCP-Protocol-Version': '2026-07-28',
		'Mcp-Method': method,
		...(name ? { 'Mcp-Name': name } : {}),
	};
}

function modernBody(method: string, name: string | undefined, params: Record<string, unknown> = {}) {
	return {
		jsonrpc: '2.0',
		id: 1,
		method,
		params: {
			...(method === 'tools/call' && name ? { name } : {}),
			...params,
			_meta: {
				'io.modelcontextprotocol/protocolVersion': '2026-07-28',
				'io.modelcontextprotocol/clientCapabilities': {},
			},
		},
	};
}

async function rpc(
	origin: string,
	method: string,
	params: Record<string, unknown> = {},
	name?: string,
	token?: string
): Promise<{ status: number; headers: Headers; body: Rpc }> {
	const response = await fetch(`${origin}/mcp`, {
		method: 'POST',
		headers: {
			...modernHeaders(method, name),
			...(token ? { authorization: `Bearer ${token}` } : {}),
		},
		body: JSON.stringify(modernBody(method, name, params)),
	});
	const text = await response.text();
	const contentType = response.headers.get('content-type') ?? '';
	let body: Rpc;
	if (contentType.includes('text/event-stream')) {
		const data = text
			.split('\n')
			.filter((line) => line.startsWith('data: '))
			.map((line) => line.slice(6))
			.join('\n');
		body = JSON.parse(data) as Rpc;
	} else {
		body = JSON.parse(text) as Rpc;
	}
	return { status: response.status, headers: response.headers, body };
}

const PUBLIC_READ = {
	ASTRO_SITE: 'https://eca.directory',
	NVOOS_MCP_ACCESS: 'read',
	NVOOS_MCP_READS: 'public',
	NVOOS_MCP_HOSTS: '127.0.0.1,localhost',
	NVOOS_MCP_ORIGINS: 'https://eca.directory',
};

const WRITE_READ_AUTH = {
	...PUBLIC_READ,
	NVOOS_MCP_ACCESS: 'write',
	NVOOS_MCP_READS: 'auth',
	NVOOS_MCP_TOKENS: `ops:${WRITE_HASH}:mcp:read+mcp:write, reader:${sha256('read-secret')}:mcp:read`,
};

describe('site MCP conformance', () => {
	it('answers server/discover for the modern era', async () => {
		const { origin } = await start(PUBLIC_READ);
		const { status, body } = await rpc(origin, 'server/discover');
		expect(status).toBe(200);
		expect(body.result).toMatchObject({ resultType: 'complete' });
		expect((body.result?.supportedVersions as string[]).length).toBeGreaterThan(0);
	});

	it('lists the public read tools and hides the write tools', async () => {
		const { origin } = await start(PUBLIC_READ);
		const { status, body } = await rpc(origin, 'tools/list');
		expect(status).toBe(200);
		const names = ((body.result?.tools as Array<{ name: string }>) ?? []).map((tool) => tool.name);
		expect(names).toContain('eca_list');
		expect(names).toContain('site_status');
		expect(names).not.toContain('content_create');
		expect(names).not.toContain('rebuild_trigger');
	});

	it('challenges an anonymous write with scope guidance and no error attribute', async () => {
		const { origin } = await start(PUBLIC_READ);
		const { status, headers, body } = await rpc(origin, 'tools/call', {}, 'rebuild_trigger');
		expect(status).toBe(401);
		expect(headers.get('www-authenticate')).toContain('Bearer');
		expect(headers.get('www-authenticate')).toContain('scope="mcp:write"');
		expect(headers.get('www-authenticate')).not.toContain('error=');
		expect(body.error?.code).toBe(-32001);
	});

	it('returns a tool execution error (not a protocol error) when the CMS is unset', async () => {
		const { origin } = await start(PUBLIC_READ);
		const { status, body } = await rpc(origin, 'tools/call', { arguments: {} }, 'eca_list');
		expect(status).toBe(200);
		expect(body.result?.isError).toBe(true);
		const text = JSON.stringify(body.result?.content);
		expect(text).toContain('not configured');
	});

	it('rejects an invalid token as invalid_token', async () => {
		const { origin } = await start(PUBLIC_READ);
		const { status, headers } = await rpc(
			origin,
			'tools/list',
			{},
			undefined,
			'nvoos_mcp_nobody_secret'
		);
		expect(status).toBe(401);
		expect(headers.get('www-authenticate')).toContain('error="invalid_token"');
	});

	it('returns 405 for GET on the MCP endpoint', async () => {
		const { origin } = await start(PUBLIC_READ);
		const response = await fetch(`${origin}/mcp`);
		expect(response.status).toBe(405);
	});

	it('requires a credential for reads when reads=auth and accepts a site token', async () => {
		const { origin } = await start(WRITE_READ_AUTH);
		const anonymous = await rpc(origin, 'tools/list');
		expect(anonymous.status).toBe(401);

		const authed = await rpc(origin, 'tools/list', {}, undefined, `nvoos_mcp_ops_write-secret`);
		expect(authed.status).toBe(200);
		const names = ((authed.body.result?.tools as Array<{ name: string }>) ?? []).map(
			(tool) => tool.name
		);
		expect(names).toContain('rebuild_trigger');
		expect(names).toContain('content_create');
	});

	it('returns 403 insufficient_scope for a read-only token on a write tool', async () => {
		const { origin } = await start(WRITE_READ_AUTH);
		const { status, headers, body } = await rpc(
			origin,
			'tools/call',
			{ arguments: {} },
			'rebuild_trigger',
			'nvoos_mcp_reader_read-secret'
		);
		expect(status).toBe(403);
		expect(headers.get('www-authenticate')).toContain('error="insufficient_scope"');
		expect(body.error?.code).toBe(-32001);
	});

	it('runs an authorized write and reaches the tool (webhook unset → isError)', async () => {
		const { origin } = await start(WRITE_READ_AUTH);
		const { status, body } = await rpc(
			origin,
			'tools/call',
			{ arguments: {} },
			'rebuild_trigger',
			'nvoos_mcp_ops_write-secret'
		);
		expect(status).toBe(200);
		expect(body.result?.isError).toBe(true);
		expect(JSON.stringify(body.result?.content)).toContain('not configured');
	});

	it('serves RFC 9728 metadata only when direct OAuth is configured', async () => {
		const plain = await start(PUBLIC_READ);
		expect(plain.prm).toBeUndefined();
		const missing = await fetch(`${plain.origin}/.well-known/oauth-protected-resource/mcp`);
		expect(missing.status).toBe(404);

		const oauth = await start({
			...PUBLIC_READ,
			NVOOS_MCP_OAUTH_ISSUER: 'https://as.example',
			NVOOS_MCP_OAUTH_JWKS_URI: 'https://as.example/.well-known/jwks.json',
			NVOOS_MCP_OAUTH_AUDIENCE: 'https://eca.directory/mcp',
		});
		expect(oauth.prm).toBeDefined();
		const response = await fetch(`${oauth.origin}/.well-known/oauth-protected-resource/mcp`);
		expect(response.status).toBe(200);
		expect(response.headers.get('content-type')).toContain('application/json');
		const doc = (await response.json()) as Record<string, unknown>;
		expect(doc.resource).toBe('https://eca.directory/mcp');
		expect(doc.authorization_servers).toEqual(['https://as.example']);
		expect(doc.bearer_methods_supported).toEqual(['header']);
	});

	it('answers 404 with an empty body when the operator kill-switch disables the endpoint', async () => {
		const { origin, prm } = await start({ ...PUBLIC_READ, NVOOS_MCP_ENABLED: '0' });
		expect(prm).toBeUndefined();
		const response = await fetch(`${origin}/mcp`, {
			method: 'POST',
			headers: modernHeaders('tools/list'),
			body: JSON.stringify(modernBody('tools/list', undefined)),
		});
		expect(response.status).toBe(404);
		expect(await response.text()).toBe('');
	});

	it('narrows tools/list to the NVOOS_MCP_TOOLS allowlist without widening access', async () => {
		const { origin } = await start({
			...PUBLIC_READ,
			NVOOS_MCP_TOOLS: 'site_status,eca_list',
		});
		const { status, body } = await rpc(origin, 'tools/list');
		expect(status).toBe(200);
		const names = ((body.result?.tools as Array<{ name: string }>) ?? []).map((tool) => tool.name);
		expect(names).toEqual(['site_status', 'eca_list']);

		// A tool the allowlist excludes is rejected as unknown at HTTP 200.
		const excluded = await rpc(origin, 'tools/call', { arguments: {} }, 'eca_get');
		expect(excluded.status).toBe(200);
		expect(excluded.body.error?.code).toBe(-32601);

		// A write tool is still denied by scope (allowlist never widens access):
		// the scope challenge fires before the allowlist check.
		const write = await rpc(origin, 'tools/call', { arguments: {} }, 'rebuild_trigger');
		expect(write.status).toBe(401);
	});

	it('rejects an allowlist-excluded tool for a scope-satisfying principal with -32601', async () => {
		const { origin } = await start({
			...WRITE_READ_AUTH,
			NVOOS_MCP_TOOLS: 'site_status,eca_list',
		});
		// The `ops` token has mcp:write, so scope passes — but rebuild_trigger is
		// not in the allowlist, so it is rejected as an unknown tool at HTTP 200.
		const { status, body } = await rpc(
			origin,
			'tools/call',
			{ arguments: {} },
			'rebuild_trigger',
			'nvoos_mcp_ops_write-secret'
		);
		expect(status).toBe(200);
		expect(body.error?.code).toBe(-32601);
	});
});
