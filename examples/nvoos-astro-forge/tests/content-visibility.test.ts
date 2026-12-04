// SPDX-License-Identifier: MIT
/**
 * @fileoverview Content-visibility opt-in (Proposal 186 W3).
 *
 * The flag must be off by default (the template's output is unchanged), land
 * in the manifest the template reads, and fail before any write when it is not
 * a boolean.
 */

import { mkdtemp, readFile, readdir } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';

import { afterEach, describe, expect, it } from 'vitest';

import { scaffold } from '../lib/scaffold.ts';
import type { SiteProfile } from '../lib/types.ts';
import { rmTemp } from './helpers/tmp.ts';

const tempDirs: string[] = [];

async function tempDir(): Promise<string> {
	const dir = await mkdtemp(path.join(os.tmpdir(), 'forge-cv-'));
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
		{ slug: 'pages', restBase: 'wp/v2/pages', fields: ['id', 'slug', 'content'], embed: true },
	],
};

async function manifestOf(target: string): Promise<{ perf?: { contentVisibility?: boolean } }> {
	return JSON.parse(await readFile(path.join(target, 'nvoos.json'), 'utf8'));
}

describe('scaffold — content visibility (Proposal 186 W3)', () => {
	it('is off by default and always present in the manifest', async () => {
		const target = await tempDir();
		await scaffold({ profile: PROFILE, targetDir: target, template: 'blog' });

		expect(await manifestOf(target)).toMatchObject({
			perf: { contentVisibility: false },
		});
	});

	it('records the opt-in', async () => {
		const target = await tempDir();
		await scaffold({
			profile: { ...PROFILE, perf: { contentVisibility: true } },
			targetDir: target,
			template: 'blog',
		});

		expect(await manifestOf(target)).toMatchObject({
			perf: { contentVisibility: true },
		});
	});

	it('warns when the opt-in meets scroll motion', async () => {
		const target = await tempDir();
		const result = await scaffold({
			profile: {
				...PROFILE,
				perf: { contentVisibility: true },
				animations: { facts: [{ kind: 'parallax' }] },
			} as unknown as SiteProfile,
			targetDir: target,
			template: 'blog',
		});

		expect(result.warnings.join(' ')).toContain('perf.contentVisibility');
	});

	it('does not warn without declared motion', async () => {
		const target = await tempDir();
		const result = await scaffold({
			profile: { ...PROFILE, perf: { contentVisibility: true } },
			targetDir: target,
			template: 'blog',
		});

		expect(result.warnings.join(' ')).not.toContain('perf.contentVisibility');
	});

	it('refuses a non-boolean before any write', async () => {
		const target = await tempDir();
		const profile = {
			...PROFILE,
			perf: { contentVisibility: 'yes' as unknown as boolean },
		};

		await expect(
			scaffold({ profile, targetDir: target, template: 'blog' })
		).rejects.toThrow(/perf\.contentVisibility/);
		expect(await readdir(target)).toEqual([]);
	});

	it('ships the gated stylesheet rule', async () => {
		const css = await readFile(
			new URL('../templates/blog/src/styles/global.css', import.meta.url),
			'utf8'
		);
		expect(css).toContain("@supports (content-visibility: auto)");
		expect(css).toContain("html[data-cv='on'] .ds-section-wrap");
		expect(css).toContain('contain-intrinsic-size: auto 60rem');
	});
});
