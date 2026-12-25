// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 230 — the parity contract lands in the manifest
 * (the front-page targets AND the per-page contracts), and is omitted
 * byte-identically when the profile declares none.
 */
import { mkdtemp, readFile } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';

import { afterEach, describe, expect, it } from 'vitest';

import { rmTemp } from './helpers/tmp.ts';
import { scaffold } from '../lib/scaffold.ts';
import type { SiteProfile } from '../lib/types.ts';

const tempDirs: string[] = [];
afterEach(async () => {
	for (const dir of tempDirs.splice(0)) {
		await rmTemp(dir);
	}
});

async function tmp(prefix: string): Promise<string> {
	const dir = await mkdtemp(path.join(os.tmpdir(), prefix));
	tempDirs.push(dir);
	return dir;
}

const PARITY_PROFILE: SiteProfile = {
	url: 'https://cms.example.com',
	name: 'Parity Site',
	collections: [
		{ slug: 'posts', restBase: 'wp/v2/posts', fields: ['id', 'slug', 'title', 'content'], embed: true },
	],
	parity: {
		viewports: ['desktop'],
		targets: [
			{ name: 'cover band padding', selector: '.cover', family: 'padding', properties: ['padding-top'] },
		],
		pages: {
			'section/business': {
				path: '/section/business/',
				targets: [
					{ name: 'page header', selector: '.page-header', family: 'gap', properties: ['margin-bottom'] },
				],
			},
		},
	},
} as SiteProfile;

describe('parity contract — the manifest block (Proposal 230)', () => {
	it('emits the front-page targets and the per-page contracts', async () => {
		const target = await tmp('forge-parity-');
		await scaffold({ profile: PARITY_PROFILE, targetDir: target, template: 'blog' });

		const manifest = JSON.parse(await readFile(path.join(target, 'nvoos.json'), 'utf8')) as {
			parity?: {
				targets: Array<{ name: string }>;
				pages?: Record<string, { path: string; targets: Array<{ name: string }> }>;
			};
		};
		expect(manifest.parity?.targets).toHaveLength(1);
		expect(manifest.parity?.pages?.['section/business']?.path).toBe('/section/business/');
		expect(manifest.parity?.pages?.['section/business']?.targets[0]?.name).toBe('page header');
	});

	it('leaves the manifest without a parity key when none is declared', async () => {
		const target = await tmp('forge-parity-none-');
		const profile = { ...PARITY_PROFILE, parity: undefined } as SiteProfile;
		await scaffold({ profile, targetDir: target, template: 'blog' });

		const manifest = JSON.parse(await readFile(path.join(target, 'nvoos.json'), 'utf8')) as Record<string, unknown>;
		expect(manifest.parity).toBeUndefined();
	});
});
