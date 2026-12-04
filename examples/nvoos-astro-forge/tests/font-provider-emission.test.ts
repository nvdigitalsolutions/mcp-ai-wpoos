// SPDX-License-Identifier: MIT
/**
 * @fileoverview Forge Fonts API emission (Proposal 186 W9): the provider
 * subset, the `link` opt-out, and the template wiring.
 */

import { mkdtemp, readFile, readdir } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';

import { afterEach, describe, expect, it } from 'vitest';

import { renderDesignGenerated, scaffold } from '../lib/scaffold.ts';
import type { SiteProfile } from '../lib/types.ts';
import { rmTemp } from './helpers/tmp.ts';

const tempDirs: string[] = [];

async function tempDir(): Promise<string> {
	const dir = await mkdtemp(path.join(os.tmpdir(), 'forge-fonts-'));
	tempDirs.push(dir);
	return dir;
}

afterEach(async () => {
	await Promise.all(tempDirs.splice(0).map((dir) => rmTemp(dir)));
});

const BASE: SiteProfile = {
	url: 'https://fixture.test',
	name: 'Fixture',
	collections: [
		{ slug: 'pages', restBase: 'wp/v2/pages', fields: ['id', 'slug', 'content'], embed: true },
	],
};

function profileWith(typography: Record<string, string>): SiteProfile {
	return {
		...BASE,
		design: {
			source: { url: BASE.url, analyzedAt: '2026-12-04T00:00:00.000Z' },
			typography,
			spacing: { scalePx: [4, 8, 16, 24, 48] },
			radii: { valuesPx: [4] },
			components: {},
		},
	} as unknown as SiteProfile;
}

describe('renderDesignGenerated — font providers (Proposal 186 W9)', () => {
	it('marks an allowlisted family for the Astro Fonts API when asked', () => {
		const source = renderDesignGenerated(
			{
				...profileWith({ display: 'rubik', body: 'rubik' }),
				perf: { fonts: 'provider' },
			},
			{}
		);
		expect(source).toContain('export const fontProviderFamilies: string[] = ["Rubik"]');
	});

	it('defaults to the link path', () => {
		const source = renderDesignGenerated(profileWith({ display: 'rubik', body: 'rubik' }), {});
		expect(source).toContain('export const fontProviderFamilies: string[] = []');
	});

	it('keeps every family on the link when the profile opts out', () => {
		const source = renderDesignGenerated(
			{
				...profileWith({ display: 'rubik', body: 'rubik' }),
				perf: { fonts: 'link' },
			},
			{}
		);
		expect(source).toContain('export const fontProviderFamilies: string[] = []');
	});

	it('never marks a family outside the allowlist', () => {
		const source = renderDesignGenerated(
			{
				...profileWith({ display: 'acme face', body: 'acme face' }),
				perf: { fonts: 'provider' },
			},
			{}
		);
		expect(source).toContain('export const fontProviderFamilies: string[] = []');
	});

	it('keeps the harvested families in the webFonts list regardless', () => {
		const source = renderDesignGenerated(profileWith({ display: 'acme face', body: 'acme face' }), {});
		expect(source).toContain('webFonts');
		expect(source).toContain('acme face');
	});
});

describe('scaffold — perf.fonts validation', () => {
	it('refuses an unknown value before any write', async () => {
		const target = await tempDir();
		const profile = {
			...BASE,
			perf: { fonts: 'bogus' as unknown as 'link' },
		};

		await expect(
			scaffold({ profile, targetDir: target, template: 'blog' })
		).rejects.toThrow(/perf\.fonts/);
		expect(await readdir(target)).toEqual([]);
	});
});

describe('template font wiring', () => {
	it('configures the Fonts API from the emitted provider list', async () => {
		const config = await readFile(
			new URL('../templates/blog/astro.config.mjs', import.meta.url),
			'utf8'
		);
		expect(config).toContain("import { defineConfig, fontProviders } from 'astro/config';");
		expect(config).toContain('fontProviderFamilies');
		expect(config).toContain('fontProviders.google()');
		expect(config).toContain('fonts: googleFonts');
	});

	it('renders <Font> for provider families and the link for the rest', async () => {
		const base = await readFile(
			new URL('../templates/blog/src/layouts/Base.astro', import.meta.url),
			'utf8'
		);
		expect(base).toContain('<Font cssVariable=');
		expect(base).toContain('fontProviderFamilies');
		expect(base).toContain('fontLinkRequests.map');
		expect(base).toContain('--forge-font: var(');
	});
});
