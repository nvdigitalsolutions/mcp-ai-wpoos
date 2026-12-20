// SPDX-License-Identifier: MIT
/**
 * @fileoverview Scaffold emission for the opt-in site MCP (Proposal 182).
 *
 * The public template must stay lean: a default scaffold ships no mcp/
 * directory, no SDK dependency and a shim server.js. A managed profile with
 * `deploy.mcp` gets the runtime, the build hook, the front-controller mount
 * and a dependency set that can install.
 */

import { mkdtemp, readFile, stat } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';

import { afterEach, describe, expect, it } from 'vitest';

import { scaffold } from '../lib/scaffold.ts';
import type { SiteProfile } from '../lib/types.ts';
import { rmTemp } from './helpers/tmp.ts';

const tempDirs: string[] = [];

async function tempDir(): Promise<string> {
	const dir = await mkdtemp(path.join(os.tmpdir(), 'forge-site-mcp-'));
	tempDirs.push(dir);
	return dir;
}

afterEach(async () => {
	await Promise.all(tempDirs.splice(0).map((dir) => rmTemp(dir)));
});

const PROFILE: SiteProfile = {
	url: 'https://eca.directory',
	name: 'ECA',
	shape: 'one-pager',
	collections: [
		{ slug: 'pages', restBase: 'wp/v2/pages', fields: [ 'id', 'slug', 'content' ], embed: true },
	],
};

async function exists(file: string): Promise<boolean> {
	return Boolean(await stat(file).catch(() => null));
}

describe('scaffold — site MCP (Proposal 182)', () => {
	it('emits the runtime, build hook and mount for a managed opt-in', async () => {
		const target = await tempDir();
		await scaffold({
			profile: {
				...PROFILE,
				deploy: { runtime: 'managed', publicOrigin: 'https://eca.directory', manage: true, mcp: 'read' },
			},
			targetDir: target,
			template: 'blog',
		});

		expect(await exists(path.join(target, 'mcp', 'bff.ts'))).toBe(true);
		expect(await exists(path.join(target, 'mcp', 'tools', 'eca.ts'))).toBe(true);
		expect(await exists(path.join(target, 'scripts', 'lib', 'mcp-build-integration.mjs'))).toBe(true);

		const integration = await readFile(
			path.join(target, 'scripts', 'lib', 'mcp-build-integration.mjs'),
			'utf8'
		);
		expect(integration).toContain('astro:build:done');

		const notes = await readFile(path.join(target, 'MCP.md'), 'utf8');
		expect(notes).toContain('NVOOS_MCP_ACCESS=read');
		expect(notes).toContain('NVOOS_MCP_HOSTS=eca.directory');
		expect(notes).toContain('NVOOS_MCP_AUTH_MANAGER=1');

		const pkg = JSON.parse(await readFile(path.join(target, 'package.json'), 'utf8')) as {
			scripts: Record<string, string>;
			dependencies: Record<string, string>;
		};
		expect(pkg.scripts['build:mcp']).toBe('node scripts/build-mcp.mjs');
		expect(pkg.dependencies['@modelcontextprotocol/server']).toBeTruthy();
		expect(pkg.dependencies['@modelcontextprotocol/node']).toBeTruthy();
		expect(pkg.dependencies.zod).toBeTruthy();
		expect(pkg.dependencies.jose).toBeTruthy();

		const config = await readFile(path.join(target, 'astro.config.mjs'), 'utf8');
		expect(config).toContain('siteMcpBuildIntegration');
		expect(config).toContain('mcp-build-integration.mjs');

		const server = await readFile(path.join(target, 'server.js'), 'utf8');
		expect(server).toContain('createSiteMcp');
		expect(server).toContain('oauth-protected-resource');
		expect(server).toContain('createSiteMcp(mcpEnv)');

		// Proposal 216 — the manifest carries the MCP endpoint for the header
		// Connect AI menu (public URLs only; no secret).
		const manifest = JSON.parse(await readFile(path.join(target, 'nvoos.json'), 'utf8')) as {
			mcp?: { enabled: boolean; url: string; installCommand: string };
		};
		expect(manifest.mcp).toEqual({
			enabled: true,
			url: 'https://eca.directory/mcp',
			installCommand: 'claude mcp add --transport http nvoos-site https://eca.directory/mcp',
		});
	});

	it('ships nothing for a default scaffold', async () => {
		const target = await tempDir();
		await scaffold({ profile: PROFILE, targetDir: target, template: 'blog' });

		expect(await exists(path.join(target, 'mcp'))).toBe(false);
		const pkg = JSON.parse(await readFile(path.join(target, 'package.json'), 'utf8')) as {
			dependencies?: Record<string, string>;
		};
		expect(pkg.dependencies?.['@modelcontextprotocol/server']).toBeUndefined();
		const server = await readFile(path.join(target, 'server.js'), 'utf8').catch(() => '');
		expect(server).not.toContain('createSiteMcp');
		const manifest = JSON.parse(await readFile(path.join(target, 'nvoos.json'), 'utf8')) as {
			mcp?: unknown;
		};
		expect(manifest.mcp).toBeUndefined();
	});

	it('refuses deploy.mcp on the static runtime', async () => {
		const target = await tempDir();
		await expect(
			scaffold({
				profile: { ...PROFILE, deploy: { runtime: 'static', mcp: 'read' } },
				targetDir: target,
				template: 'blog',
			})
		).rejects.toThrow(/deploy\.mcp requires deploy\.runtime/);
	});
});
