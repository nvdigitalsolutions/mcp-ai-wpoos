// SPDX-License-Identifier: MIT
/**
 * @fileoverview Proposal 230 §9.6 — the committed PIXEL SEAM seed.
 *
 * `verify-artifacts/` is gitignored in a scaffolded target and CI rebuilds
 * into an ephemeral target, so the pixel reference must live in the repo
 * beside the profile (`sites/<name>.verify/`). The scaffold copies it in.
 */

import { describe, expect, it } from 'vitest';
import { mkdtemp, readFile, writeFile } from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { scaffold } from '../lib/scaffold.ts';
import type { SiteProfile } from '../lib/types.ts';
import { createBuiltinTemplateFixture } from '../scripts/builtin-template.mjs';

const PROFILE = {
	url: 'https://example.com',
	name: 'Seam',
	collections: [],
} as unknown as SiteProfile;

describe( 'pixel seam seed (Proposal 230 §9.6)', () => {
	it( 'copies baseline/source pngs into verify-artifacts/', async () => {
		const target = await mkdtemp( path.join( os.tmpdir(), 'forge-seam-' ) );
		const template = await createBuiltinTemplateFixture( await mkdtemp( path.join( os.tmpdir(), 'forge-seam-tpl-' ) ) );
		const seam = await mkdtemp( path.join( os.tmpdir(), 'forge-seam-src-' ) );
		await writeFile( path.join( seam, 'baseline-desktop.png' ), Buffer.from( 'PNG' ) );
		await writeFile( path.join( seam, 'source-desktop.png' ), Buffer.from( 'PNG' ) );
		await writeFile( path.join( seam, 'notes.txt' ), 'ignored' );
		await scaffold( { profile: PROFILE, targetDir: target, template, render: 'ssr', pixelSeamDir: seam } );
		const seeded = await readFile( path.join( target, 'verify-artifacts', 'baseline-desktop.png' ) );
		expect( seeded.toString() ).toBe( 'PNG' );
		expect( ( await readFile( path.join( target, 'verify-artifacts', 'source-desktop.png' ) ) ).toString() ).toBe( 'PNG' );
	} );
} );
