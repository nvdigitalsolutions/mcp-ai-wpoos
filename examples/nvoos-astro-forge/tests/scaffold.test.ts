// SPDX-License-Identifier: MIT
/**
 * @fileoverview Template copy, FORGE-marker rewrite, vendoring, gates.
 */

import { mkdir, mkdtemp, readdir, readFile, stat, writeFile } from 'node:fs/promises';
import { createHash } from 'node:crypto';
import { spawnSync } from 'node:child_process';
import os from 'node:os';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

import { afterEach, describe, expect, it } from 'vitest';

import { AGENT_STUB_FILES, collectProjectFiles } from '../lib/project-files.ts';
import { rmTemp } from './helpers/tmp.ts';
import { auditTokenBlock, cardInkFor, readableBandType, mergeBandType, FORGE_LIB_FILES, FORGE_ROOT, mergeTokens, renderAstroConfig, renderChromeGenerated, renderCommerceGenerated, renderDesignGenerated, renderPagesGenerated, renderSectionsGenerated, renderTokensDtcg, collectionTitle, rewriteOgTokens, scaffold, renderContentConfig, renderPolicyGenerated, resolveThemePolicy, renderTokenBlock, resolveTemplateDir, rewriteContentConfig, rewriteGlobalCss, tokenWarnings } from '../lib/scaffold.ts';
import type { ForgeDesign, SiteProfile } from '../lib/types.ts';
import { createBuiltinTemplateFixture } from '../scripts/builtin-template.mjs';
import { createWpLoader } from '../lib/wp-loader.ts';

const PROFILE: SiteProfile = {
	url: 'https://shop.example.com/',
	name: 'Example Store',
	collections: [
		{
			slug: 'posts',
			restBase: 'wp/v2/posts',
			fields: ['id', 'date_gmt', 'title', 'content'],
			embed: true,
		},
		{
			slug: 'products',
			restBase: 'wp/v2/product',
			fields: ['id', 'title'],
			embed: false,
		},
	],
};

/** A jayainc-shaped design block — the rebuilt theme input (114 §3.3). */
const DESIGN: ForgeDesign = {
	mode: 'rebuild',
	source: { url: 'https://shop.example.com', analyzedAt: '2026-11-05T00:00:00.000Z' },
	concept: 'cool accent over light neutrals, rubik display / roboto body, compact spacing rhythm.',
	palette: {
		roles: { accent: '#6ec1e4', text: '#444444', surface: '#ffffff', 'field.border': '#767676' },
		unassigned: [ '#ffcf0e', '#242424', '#3d3d3d' ],
		confidence: { accent: 'high', text: 'medium' },
	},
	typography: { display: 'Rubik', body: 'Roboto', scalePx: [ 14, 16, 20, 28, 40 ] },
	spacing: { scalePx: [ 4, 8, 16, 24, 48 ] },
	radii: { valuesPx: [ 4, 8 ] },
	shadows: { count: 2 },
	components: { button: 7, card: 8 },
	modes: { dark: 'auto', contrast: 'auto' },
	adaptation: {
		keep: [ 'The palette roles, type pairing, and spacing rhythm.' ],
		replace: [ 'All copy, imagery, logos with the customer\'s own content.' ],
		remix: [ 'Shift the accent hue by roughly 10 degrees.' ],
		licensingNote: 'Inspired-by analysis: no source CSS, HTML, copy, or assets were copied.',
		attribution: [ 'Source: https://shop.example.com' ],
	},
};

const tempDirs: string[] = [];
async function tempDir(): Promise<string> {
	const dir = await mkdtemp(path.join(os.tmpdir(), 'forge-scaffold-'));
	tempDirs.push(dir);
	return dir;
}

afterEach(async () => {
	await Promise.all(tempDirs.splice(0).map((dir) => rmTemp(dir)));
});

describe('scaffold — built-in template fixture', () => {
	it('copies the template, vendors the forge libs, rewrites the config, and gates .gitignore', async () => {
		const root = await tempDir();
		const templateDir = await createBuiltinTemplateFixture(root);
		const target = path.join(root, 'out');

		const result = await scaffold({ profile: PROFILE, targetDir: target, template: templateDir });

		// Manifest.
		const manifest = JSON.parse(await readFile(path.join(target, 'nvoos.json'), 'utf8'));
		expect(manifest.generator).toBe('nvoos-astro-forge');
		expect(manifest.url).toBe('https://shop.example.com');
		expect(manifest.collections).toHaveLength(2);
		expect(manifest.collections[1].restBase).toBe('wp/v2/product');
		expect(result.collections).toEqual(['posts', 'products']);

		// Template copied.
		expect((await readFile(path.join(target, 'src/pages/index.astro'), 'utf8')).trim()).toBe('<h1>Fixture</h1>');

		// Vendored forge libs — the REAL loader.
		const vendored = await import(pathToFileURL(path.join(target, 'src/forge/wp-loader.ts')).href);
		const loader = vendored.createWpLoader({
			site: PROFILE,
			collection: PROFILE.collections[0],
		});
		expect(loader.name).toBe('nvoos-wp');
		expect((loader as { schema?: unknown }).schema).toBeDefined();

		// Rewritten content config.
		const config = await readFile(path.join(target, 'src/content.config.ts'), 'utf8');
		expect(config).toContain("const siteUrl = (import.meta.env.WP_SITE_URL ?? 'https://shop.example.com')");
		expect(config).toContain("restBase: 'wp/v2/product'");
		expect(config).toContain("slug: 'products'");
		expect(config).toContain('// FORGE:collections-end');
		expect(config).not.toContain('Fixture Site'); // template default replaced

		// The gitignore gate: built artifacts and cutover payloads never ship.
		const gitignore = await readFile(path.join(target, '.gitignore'), 'utf8');
		for (const entry of ['node_modules/', 'dist/', '.astro/', '.env', 'bridge/', 'verify-artifacts/']) {
			expect(gitignore.split(/\r?\n/)).toContain(entry);
		}

		// Env example carries the URL, never secrets.
		const envExample = await readFile(path.join(target, '.env.example'), 'utf8');
		expect(envExample).toContain('WP_SITE_URL=https://shop.example.com');
		expect(envExample).toContain('WP_APPLICATION_PASSWORD=');
		// Proposal 152 — the page-gate names are listed, blank by default.
		expect(envExample).toContain('WP_GATE_USERNAME=');
		expect(envExample).toContain('WP_GATE_PASSWORD=');
		expect(envExample).not.toMatch(/WP_GATE_PASSWORD=\S+/);
	});
});

describe('scaffold — production blog template', () => {
	it('resolves the built-in template by name and emits the full blog', async () => {
		const root = await tempDir();
		const target = path.join(root, 'site');

		const result = await scaffold({ profile: PROFILE, targetDir: target, template: 'blog' });

		expect(result.collections).toEqual(['posts', 'products']);
		await expect(stat(path.join(target, 'src/pages/index.astro'))).resolves.toBeTruthy();
		await expect(stat(path.join(target, 'src/pages/posts/[...parts].astro'))).resolves.toBeTruthy();
		await expect(stat(path.join(target, 'src/layouts/Base.astro'))).resolves.toBeTruthy();
		await expect(stat(path.join(target, 'src/pages/sitemap.xml.ts'))).resolves.toBeTruthy();
		await expect(stat(path.join(target, 'src/forge/sanitize.ts'))).resolves.toBeTruthy();

		// Both profile collections land in the config.
		const config = await readFile(path.join(target, 'src/content.config.ts'), 'utf8');
		expect(config).toContain('posts: defineCollection');
		expect(config).toContain('products: defineCollection');

		// Manifest carries the site identity for the template chrome.
		const manifest = JSON.parse(await readFile(path.join(target, 'nvoos.json'), 'utf8'));
		expect(manifest.name).toBe('Example Store');

		// The drift manifest (126 §drift) hashes every generated file.
		const generated = JSON.parse(await readFile(path.join(target, 'nvoos.generated.json'), 'utf8'));
		expect(Object.keys(generated.files)).toEqual([
			'src/styles/global.css',
			'src/lib/design.generated.ts',
			'src/lib/sections.generated.ts',
			'src/lib/pages.generated.ts',
			'src/lib/chrome.generated.ts',
			'src/lib/behaviors.generated.ts',
			'src/lib/animations.generated.ts',
			'src/lib/vocabulary.generated.ts',
			'src/lib/tracking.generated.ts',
			'src/lib/managed.generated.ts',
			'public/tokens.dtcg.json',
			'gate.generated.json',
		]);
	});

	it('check-generated passes on a clean scaffold and fails on drift (126 §drift)', async () => {
		const root = await tempDir();
		const target = path.join(root, 'site');
		await scaffold({ profile: PROFILE, targetDir: target, template: 'blog' });

		const run = () =>
			spawnSync(process.execPath, [path.join(target, 'scripts', 'check-generated.mjs')], { encoding: 'utf8' });
		expect(run().status).toBe(0);

		// Tamper with a generated file — the gate must fail, then pass again
		// after the file is restored.
		const generated = path.join(target, 'src', 'lib', 'design.generated.ts');
		const original = await readFile(generated, 'utf8');
		await writeFile(generated, original + '\n// hand edit\n', 'utf8');
		expect(run().status).toBe(1);
		await writeFile(generated, original, 'utf8');
		expect(run().status).toBe(0);
	});

	it('keeps the storefront pages when the profile declares products', async () => {
		const root = await tempDir();
		const target = path.join(root, 'shop');
		await scaffold({
			profile: {
				...PROFILE,
				collections: [
					...PROFILE.collections,
					{
						slug: 'catalog',
						restBase: 'wc/v3/products',
						fields: ['id', 'name'],
						kind: 'product',
					},
				],
			},
			targetDir: target,
			template: 'blog',
		});
		await expect(stat(path.join(target, 'src/pages/products/index.astro'))).resolves.toBeTruthy();
	});

	it('prunes the storefront pages for a blog-only profile', async () => {
		const root = await tempDir();
		const target = path.join(root, 'blog');
		await scaffold({
			profile: { ...PROFILE, collections: PROFILE.collections.filter((c) => c.slug !== 'products') },
			targetDir: target,
			template: 'blog',
		});
		await expect(stat(path.join(target, 'src/pages/products/index.astro'))).rejects.toThrow();
		const manifest = JSON.parse(await readFile(path.join(target, 'nvoos.json'), 'utf8'));
		expect(manifest.collections).toHaveLength(1);
	});

	it('keeps the category archive route when the profile declares categories', async () => {
		const root = await tempDir();
		const target = path.join(root, 'cat');
		await scaffold({
			profile: {
				...PROFILE,
				collections: [
					...PROFILE.collections,
					{
						slug: 'categories',
						restBase: 'wp/v2/categories',
						fields: [ 'id', 'slug', 'name', 'parent', 'count' ],
						passthrough: [ 'parent', 'count' ],
						optional: true,
					},
				],
			},
			targetDir: target,
			template: 'blog',
		});
		await expect(stat(path.join(target, 'src/pages/category/[...slug].astro'))).resolves.toBeTruthy();
		// The generic extra-collection route pair is NOT emitted for categories —
		// the template owns the nested archive.
		await expect(stat(path.join(target, 'src/pages/categories/index.astro'))).rejects.toThrow();
	});

	it('prunes the category archive route for a profile without categories', async () => {
		const root = await tempDir();
		const target = path.join(root, 'blog2');
		await scaffold({
			profile: { ...PROFILE, collections: PROFILE.collections.filter((c) => c.slug !== 'categories') },
			targetDir: target,
			template: 'blog',
		});
		await expect(stat(path.join(target, 'src/pages/category/[...slug].astro'))).rejects.toThrow();
	});

	it('records the front page slug in the manifest', async () => {
		const root = await tempDir();
		const target = path.join(root, 'front');
		await scaffold({
			profile: { ...PROFILE, frontPage: 'home' },
			targetDir: target,
			template: 'blog',
		});
		const manifest = JSON.parse(await readFile(path.join(target, 'nvoos.json'), 'utf8'));
		expect(manifest.frontPage).toBe('home');
	});
});

describe('scaffold — safety guards', () => {
	it('refuses to clobber a non-forge directory without overwrite', async () => {
		const root = await tempDir();
		const target = path.join(root, 'occupied');
		await mkdir(target, { recursive: true });
		await writeFile(path.join(target, 'keep.txt'), 'precious');

		await expect(scaffold({ profile: PROFILE, targetDir: target, template: 'blog' })).rejects.toThrow(
			/is not a forge project/
		);
		// The precious file survives.
		expect(await readFile(path.join(target, 'keep.txt'), 'utf8')).toBe('precious');
	});

	it('overwrites a forge project when overwrite is true', async () => {
		const root = await tempDir();
		const target = path.join(root, 'site');
		await scaffold({ profile: PROFILE, targetDir: target, template: 'blog' });
		await writeFile(path.join(target, 'src/pages/extra.astro'), '<p>extra</p>');

		await scaffold({ profile: PROFILE, targetDir: target, template: 'blog', overwrite: true });

		await expect(stat(path.join(target, 'src/pages/extra.astro'))).rejects.toThrow();
		expect((await readFile(path.join(target, 'nvoos.json'), 'utf8')).length).toBeGreaterThan(0);
	});

	it('keeps the previous project intact when a re-scaffold fails part-way', async () => {
		const root = await tempDir();
		const target = path.join(root, 'site');
		const template = await createBuiltinTemplateFixture(root);
		await scaffold({ profile: PROFILE, targetDir: target, template });

		// Break the token span: the template copy succeeds, the rewrite throws.
		// Deleting the target up front made this destroy the previous project
		// and leave a half-written one that still built (template-default
		// tokens, no site tokens) — see the staging swap in scaffold().
		const cssPath = path.join(template, 'src', 'styles', 'global.css');
		const css = await readFile(cssPath, 'utf8');
		await writeFile(cssPath, css.replace(/\/\* FORGE:tokens(-end)? \*\/\n?/g, ''), 'utf8');

		await expect(
			scaffold({ profile: PROFILE, targetDir: target, template, overwrite: true })
		).rejects.toThrow(/FORGE:tokens/);

		// The previous project is untouched and no staging litter remains.
		expect((await readFile(path.join(target, 'nvoos.json'), 'utf8')).length).toBeGreaterThan(0);
		expect(await readFile(path.join(target, 'src', 'styles', 'global.css'), 'utf8')).toContain(
			'--forge-accent'
		);
		expect((await readdir(root)).filter((name) => /\.forge-(tmp|old)-/.test(name))).toEqual([]);
	});

	it('swaps the new project into place and reports the real target', async () => {
		const root = await tempDir();
		const target = path.join(root, 'site');
		const template = await createBuiltinTemplateFixture(root);
		await scaffold({ profile: PROFILE, targetDir: target, template });

		const result = await scaffold({
			profile: PROFILE,
			targetDir: target,
			template,
			overwrite: true,
		});

		// The swap reports the real directory, not the staging path.
		expect(result.targetDir).toBe(target);
		expect((await readdir(root)).filter((name) => /\.forge-(tmp|old)-/.test(name))).toEqual([]);
	});

	it('rejects unknown built-in template names', async () => {
		const root = await tempDir();
		await expect(resolveTemplateDir('does-not-exist')).rejects.toThrow(/not found/);
	});
});

describe('renderPagesGenerated (per-page band lists)', () => {
	it('bakes an empty record when no page bands were measured', () => {
		const out = renderPagesGenerated({ url: 'https://x.test', collections: [] } as unknown as SiteProfile);
		expect(out).toContain('export const pageBands: Record<string, SectionTheme[]> = {');
		expect(out).toContain('};');
	});

	it('emits one positional list per page carrying THAT page\'s facts', () => {
		const profile = {
			url: 'https://x.test',
			collections: [],
			bandSpacing: 'source',
			pageBands: {
				doomsday: {
					url: 'https://x.test/doomsday/',
					measuredAt: 'now',
					builder: 'flatsome',
					sections: [ { id: 'aaaaaaa', anchor: 'section_1', bgColor: '#dd3333' } ],
					geometry: { aaaaaaa: { desktop: { height: 600 } } },
					bandFacts: {},
				},
			},
		} as unknown as SiteProfile;
		const out = renderPagesGenerated(profile);
		expect(out).toContain("'doomsday': [");
		expect(out).toContain("id: 'aaaaaaa'");
		expect(out).toContain("minHeight: { desktop: '600px' }");
		expect(out).toContain("bg: '#dd3333'");
		// A band the measurement could not box must not emit `NaNpx` CSS.
		expect(out).not.toContain('NaN');
	});
});

describe('tokens_apply', () => {
	it('merges profile overrides over the defaults in the token block', () => {
		const out = renderTokenBlock({ accent: '#720eec', ink: '#7a7a7a' });
		expect(out).toContain('--forge-accent: #720eec;');
		expect(out).toContain('--forge-ink: #7a7a7a;');
		expect(out).toContain('--forge-surface: #ffffff;'); // default survives
		expect(out).toContain('--forge-space: 1rem;'); // layout tokens survive
	});

	it('rewrites only the marked span in global.css', () => {
		const css = ['/* FORGE:tokens */', ':root {', '\t--forge-accent: #old;', '}', '/* FORGE:tokens-end */', 'body { color: red; }'].join('\n');
		const out = rewriteGlobalCss(css, { accent: '#720eec' });
		expect(out).toContain('--forge-accent: #720eec;');
		expect(out).toContain('body { color: red; }');
		expect(out).not.toContain('#old');
		expect(out).toContain('/* FORGE:tokens */');
		expect(out).toContain('/* FORGE:tokens-end */');
	});

	it('applies a profile measure token over the template default (the section-width fix)', () => {
		const css = ['/* FORGE:tokens */', ':root {', '\t--forge-measure: 75rem;', '}', '/* FORGE:tokens-end */'].join('\n');
		const out = rewriteGlobalCss(css, { measure: 'min(1600px, 100%)' });
		expect(out).toContain('--forge-measure: min(1600px, 100%);');
		expect(out).not.toContain('--forge-measure: 75rem');
	});

	it('fails loudly when the markers are missing', () => {
		expect(() => rewriteGlobalCss(':root {}', {})).toThrow(/FORGE:tokens/);
	});

	it('audits the generated span against the profile (the green-button class)', () => {
		const template = [
			'/* FORGE:tokens */',
			':root {',
			'\t--forge-accent: #0f6b4f;',
			'}',
			'/* FORGE:tokens-end */',
		].join('\n');

		// A tree that never got the rewrite keeps the template defaults.
		const stale = auditTokenBlock(template, { accent: '#ffcf0e' });
		expect(stale.markers).toBe(true);
		expect(stale.drifted.find((drift) => drift.name === 'accent')).toEqual({
			name: 'accent',
			expected: '#ffcf0e',
			actual: '#0f6b4f',
		});

		// A rewritten tree round-trips clean.
		const applied = rewriteGlobalCss(template, { accent: '#ffcf0e' });
		expect(auditTokenBlock(applied, { accent: '#ffcf0e' }).drifted).toEqual([]);

		// A hand-copied template has no span at all.
		expect(auditTokenBlock(':root {}', { accent: '#ffcf0e' })).toEqual({
			markers: false,
			drifted: [],
		});
	});

	it('warns when rendered pairs fail WCAG AA', () => {
		const warnings = tokenWarnings({ accent: '#ffffff', 'accent-ink': '#ffffff' });
		expect(warnings.some((w) => w.includes('WCAG') && w.includes('accent'))).toBe(true);
	});

	it('warns on unparseable tokens and stays quiet on clean ones', () => {
		expect(tokenWarnings({ ink: 'red' }).length).toBeGreaterThan(0);
		expect(tokenWarnings({})).toEqual([]); // ADS defaults pass
	});

	it('writes the tokens into the scaffold output and ships the NOTICE', async () => {
		const root = await tempDir();
		const target = path.join(root, 'themed');
		const result = await scaffold({
			profile: { ...PROFILE, tokens: { accent: '#0b5f4e' } },
			targetDir: target,
			template: 'blog',
		});

		const css = await readFile(path.join(target, 'src', 'styles', 'global.css'), 'utf8');
		expect(css).toContain('--forge-accent: #0b5f4e;');
		const manifest = JSON.parse(await readFile(path.join(target, 'nvoos.json'), 'utf8'));
		expect(manifest.tokens).toEqual({ accent: '#0b5f4e' });
		const notice = await readFile(path.join(target, 'NOTICE'), 'utf8');
		expect(notice).toContain('MIT');
		expect(notice).toContain('Generated output');
		expect(result.warnings).toEqual([]);
	});
});

describe( 'renderChromeGenerated (Proposal 123 facts)', () => {
	const profile: SiteProfile = {
		url: 'https://jayainc.example/',
		name: 'Jaya',
		collections: [],
		design: {
			mode: 'rebuild',
			source: { url: 'https://jayainc.example', analyzedAt: '2026-11-06T00:00:00.000Z' },
			concept: 'test',
			palette: { roles: {}, unassigned: [], confidence: {} },
			typography: { scalePx: [ 16 ] },
			spacing: { scalePx: [ 8 ] },
			radii: { valuesPx: [] },
			shadows: { count: 0 },
			components: {},
			modes: { dark: 'auto', contrast: 'auto' },
			adaptation: { keep: [], replace: [], remix: [], licensingNote: '', attribution: [] },
			chrome: {
				topbarBg: '#04132b',
				topbarInk: '#ffffff',
				headerBg: '#04132b',
				headerInk: '#ffffff',
				favicon: 'https://jayainc.example/wp-content/uploads/cropped-icon-32x32.png',
				iconCss: 'https://jayainc.example/wp-content/themes/phlox-pro/css/auxin-icon.css?ver=5.17.20',
				footerInk: 'rgba(255, 255, 255, 0.7)',
				navStyle: { weight: '400', size: '16px', transform: 'uppercase' },
				navInk: '#ffffff',
				call: {
					label: 'CALL US',
					href: 'tel:305-500-9319',
					bg: 'linear-gradient(98deg, #ffcf0e 0%, #ffb70e 100%)',
					ink: '#242424',
					style: { padding: '14px 43px', radius: '100em', weight: '400', size: '16px', transform: 'uppercase' },
				},
				footerBarBg: 'rgba(8, 26, 67, 0.9)',
				footerBarInk: 'rgba(255, 255, 255, 0.7)',
				footerHeadingStyle: { weight: '500', size: '29px', transform: 'capitalize' },
				chromeSize: '16px',
			},
		},
	};

	it( 'bakes the typography/shape facts (alpha preserved, no zero letter-spacing)', () => {
		const module = renderChromeGenerated( profile );
		expect( module ).toContain( "topbarBg: '#04132b'" );
		expect( module ).toContain( "headerBg: '#04132b'" );
		expect( module ).toContain( "navStyle: { weight: '400', size: '16px', transform: 'uppercase' }" );
		expect( module ).toContain( "style: { padding: '14px 43px', radius: '100em', weight: '400', size: '16px', transform: 'uppercase' }" );
		expect( module ).toContain( "footerBarBg: 'rgba(8, 26, 67, 0.9)'" );
		expect( module ).toContain( "footerBarInk: 'rgba(255, 255, 255, 0.7)'" );
		expect( module ).toContain( "footerHeadingStyle: { weight: '500', size: '29px', transform: 'capitalize' }" );
		expect( module ).toContain( "chromeSize: '16px'" );
		expect( module ).toContain( "favicon: 'https://jayainc.example/wp-content/uploads/cropped-icon-32x32.png'" );
		expect( module ).toContain( "iconCss: 'https://jayainc.example/wp-content/themes/phlox-pro/css/auxin-icon.css?ver=5.17.20'" );
		expect( module ).toContain( "footerInk: 'rgba(255, 255, 255, 0.7)'" );
	} );

	it( 'bakes a footer LINE\u2019s anchor as a separate footerLinks fact', () => {
		// The © statement stays ONE string; the credit it carries is recorded by
		// text so the layout can re-anchor the suffix of the line.
		const withLinks: SiteProfile = {
			...profile,
			design: {
				...profile.design!,
				chrome: {
					...profile.design!.chrome!,
					footerBlocks: [ { items: [ '© 2026 SITE IS POWERED BY NV DIGITAL SOLUTIONS.' ] } ],
					footerLinks: [ { text: 'NV DIGITAL SOLUTIONS.', href: 'http://www.nvdigitalsolutions.com/' } ],
				},
			},
		};
		const module = renderChromeGenerated( withLinks );
		expect( module ).toContain( "items: ['© 2026 SITE IS POWERED BY NV DIGITAL SOLUTIONS.']" );
		expect( module ).toContain(
			"footerLinks: [ { text: 'NV DIGITAL SOLUTIONS.', href: 'http://www.nvdigitalsolutions.com/' } ]"
		);
		expect( module ).toContain( 'footerLinks?: Array<{ text: string; href: string }>' );
	} );

	it( 'bakes an href-less social badge without an href key', () => {
		// The source drives these from JS (`<a href="">`), so the fact has no
		// href at all and the rebuild renders the badge as a non-link.
		const withBadges: SiteProfile = {
			...profile,
			design: {
				...profile.design!,
				chrome: { ...profile.design!.chrome!, social: [ { label: 'Facebook' } ] },
			},
		};
		expect( renderChromeGenerated( withBadges ) ).toContain( "social: [ { label: 'Facebook' } ]" );
	} );

	it( 'bakes the measured social BADGE box and © line type', () => {
		// A builder's filled social style is a rounded SQUARE, and its footer-html
		// block is centred at a smaller type scale than the template's body copy.
		const withRow: SiteProfile = {
			...profile,
			design: {
				...profile.design!,
				chrome: {
					...profile.design!.chrome!,
					footerBrand: {
						...profile.design!.chrome!.footerBrand,
						social: { size: '51px', radius: '3px', bg: 'rgb(237, 242, 247)', ink: 'rgb(45, 55, 72)' },
						text: {
							size: '14px',
							weight: '600',
							ink: 'rgb(45, 55, 72)',
							linkInk: 'rgb(49, 130, 206)',
							align: 'center',
						},
					},
				},
			},
		};
		const module = renderChromeGenerated( withRow );
		expect( module ).toContain(
			"social: { size: '51px', radius: '3px', bg: 'rgb(237, 242, 247)', ink: 'rgb(45, 55, 72)' }"
		);
		expect( module ).toContain(
			"text: { size: '14px', weight: '600', ink: 'rgb(45, 55, 72)', linkInk: 'rgb(49, 130, 206)', align: 'center' }"
		);
	} );

	it( 'bakes the footer logo’s block association (the brand column)', () => {
		// The logo lives INSIDE the first footer block when the source renders it
		// as that column’s first widget (jayainc’s subfooter).
		const withLogo: SiteProfile = {
			...profile,
			design: {
				...profile.design!,
				chrome: {
					...profile.design!.chrome!,
					footerLogo: {
						src: 'https://jayainc.example/wp-content/uploads/logo.png',
						alt: 'Jaya',
						blockIndex: 0,
					},
				},
			},
		};
		const module = renderChromeGenerated( withLogo );
		expect( module ).toContain( "footerLogo: { src: 'https://jayainc.example/wp-content/uploads/logo.png', alt: 'Jaya', blockIndex: 0 }" );
		expect( module ).toContain( 'blockIndex?: number' );
	} );

	it( 'bakes undefined for a chrome-less profile', () => {
		const design = profile.design!;
		const bare: SiteProfile = { ...profile, design: { ...design } };
		delete bare.design!.chrome;
		expect( renderChromeGenerated( bare ) ).toContain( 'export const chrome: ForgeChrome | undefined = undefined;' );
	} );

	it( 'bakes the mobile nav disclosure and where it collapses', () => {
		// Presence + label are markup facts; `visible` is measured in a browser.
		// A source with no toggle must emit nothing, or every site sprouts a
		// hamburger over a nav that never collapses.
		const withToggle: SiteProfile = {
			...profile,
			design: {
				...profile.design!,
				chrome: {
					...profile.design!.chrome,
					navToggle: { label: 'Toggle navigation', visible: { desktop: false, tablet: true, mobile: true } },
				},
			},
		};
		expect( renderChromeGenerated( withToggle ) ).toContain(
			"navToggle: { label: 'Toggle navigation', visible: { desktop: false, tablet: true, mobile: true } }"
		);
	} );

	it( 'omits the disclosure when the source never collapses its nav', () => {
		// The interface always declares the field; only the VALUE may be absent.
		const module = renderChromeGenerated( profile );
		const value = module.slice( module.indexOf( 'export const chrome' ) );
		expect( value ).not.toContain( 'navToggle' );
	} );

	it( 'bakes the OPENED mobile menu surface and rhythm', () => {
		// A collapsed nav is a SURFACE, not just a hidden list: virtuallyjamaica's
		// Brando panel is rgba(0,0,0,0.95) with 15px inset and 30px rows. Without
		// the fact the rebuilt panel painted white links onto the hero photo.
		const withMenu: SiteProfile = {
			...profile,
			design: {
				...profile.design!,
				chrome: {
					...profile.design!.chrome,
					mobileNav: {
						background: 'rgba(0, 0, 0, 0.95)',
						ink: 'rgb(255, 255, 255)',
						padX: 15,
						padY: 0,
						itemPitch: 30,
						overlay: true,
						fullWidth: true,
					},
				},
			},
		};
		expect( renderChromeGenerated( withMenu ) ).toContain(
			"mobileNav: { background: 'rgba(0, 0, 0, 0.95)', ink: 'rgb(255, 255, 255)', padX: 15, padY: 0, itemPitch: 30, overlay: true, fullWidth: true }"
		);
	} );

	it( 'omits the mobile menu when the source never collapses its nav', () => {
		const module = renderChromeGenerated( profile );
		const value = module.slice( module.indexOf( 'export const chrome' ) );
		expect( value ).not.toContain( 'mobileNav' );
	} );

	it( 'bakes the measured top strip (icons, two-line address, alignment, rhythm)', () => {
		// The strip's STRUCTURE is a browser fact: `analyzeChrome` only sees the
		// text lines, so the glyphs, the `<br>` and the right alignment came from
		// `measureTopbar`. jayainc's address is two lines inside one item.
		const withTopbar: SiteProfile = {
			...profile,
			design: {
				...profile.design!,
				chrome: {
					...profile.design!.chrome,
					topbar: [ '3300 NW 112TH AVE Doral, FL 33172', '+1 (305) 500-9319' ],
					topbarItems: [
						{ text: '3300 NW 112TH AVE\nDoral, FL 33172', icon: 'auxicon-location' },
						{ text: '+1 (305) 500-9319', icon: 'auxicon-phone-classic-on' },
					],
					topbarSocials: [ { icon: 'auxicon-googleplus', href: 'https://maps.example/jaya' } ],
					topbarAlign: 'end',
					topbarHeight: '100px',
					topbarIconSize: '40px',
					topbarIconInk: 'rgb(255, 207, 14)',
					topbarIconGap: '20px',
					topbarItemGap: '50px',
				},
			},
		};
		const module = renderChromeGenerated( withTopbar );
		// A raw newline inside a single-quoted literal is a syntax error in the
		// generated module — the fact must be emitted escaped.
		expect( module ).toContain( "text: '3300 NW 112TH AVE\\nDoral, FL 33172'" );
		expect( module ).toContain( "icon: 'auxicon-location'" );
		expect( module ).toContain( "topbarSocials: [{ icon: 'auxicon-googleplus', href: 'https://maps.example/jaya' }]" );
		expect( module ).toContain( "topbarAlign: 'end'" );
		expect( module ).toContain( "topbarHeight: '100px'" );
		expect( module ).toContain( "topbarIconGap: '20px'" );
		expect( module ).toContain( "topbarItemGap: '50px'" );
	} );
} );

describe( 'renderSectionsGenerated + renderDesignGenerated (125 facts)', () => {
	const design: ForgeDesign = {
		mode: 'rebuild',
		source: { url: 'https://jayainc.example', analyzedAt: '2026-11-06T00:00:00.000Z' },
		concept: 'test',
		palette: { roles: {}, unassigned: [], confidence: {} },
		typography: { display: 'rubik', body: 'rubik', bodyWeight: '300', scalePx: [ 16 ] },
		spacing: { scalePx: [ 8 ] },
		radii: { valuesPx: [] },
		shadows: { count: 0 },
		components: {},
		modes: { dark: 'auto', contrast: 'auto' },
		adaptation: { keep: [], replace: [], remix: [], licensingNote: '', attribution: [] },
	};
	const profile: SiteProfile = {
		url: 'https://jayainc.example/',
		name: 'Jaya',
		collections: [],
		design: {
			...design,
			sections: [
				{
					id: 'd5844b9',
					anchor: 'about',
					bgGradient: 'linear-gradient(180deg, #e5e5e5 0%, #ffffff 100%)',
					layout: 'split',
					bodyColumns: 2,
					marginTop: { desktop: '0px', tablet: '170px', mobile: '100px' },
					titleAlign: 'center',
					titleDivider: { width: '125px', height: '6px', background: '#ffcf0e', shadow: '0px 4px 8px 0px rgba(255,207,14,0.5)' },
					titleStyle: { size: '43px', weight: '500', lineHeight: '57px', letterSpacing: '-1.5px' },
					mediaShape: { width: '412px', height: '450px', background: 'linear-gradient(39deg, #ffcf0e 0%, #ffb70e 100%)' },
					mediaOffsets: [ { top: '-25%', left: '0px', shadow: '0px 3px 34px 0px rgba(0,0,0,0.16)' }, { top: '25%', right: '-110px' } ],
				},
				{
					id: 'fd63522',
					bgColor: '#f6f6f6',
					catalog: { title: 'fiori-digital-catalogue', source: 'https://jayainc.example/wp-content/uploads/catalog.pdf' },
				},
			],
		},
	};

	it( 'emits a device-scoped band padding as a responsive map', () => {
		// The source scopes this band's padding (jayainc 059421c: 125px on
		// desktop, 100px on tablet/mobile) — a single shorthand cannot carry it.
		const module = renderSectionsGenerated( {
			...profile,
			design: {
				...profile.design!,
				sections: [
					{
						id: '059421c',
						bgColor: '#081a43',
						padding: { desktop: '125px 0px 125px 0px', tablet: '100px 0px 100px 0px', mobile: '100px 0px 100px 0px' },
					},
				],
			},
		} );
		expect( module ).toContain(
			"padding: { desktop: '125px 0px 125px 0px', tablet: '100px 0px 100px 0px', mobile: '100px 0px 100px 0px' }"
		);
	} );

	it( 'emits a panel’s OWN box when the slab fills only part of the band', () => {
		// The source halves the band and centres the heading on that half
		// (virtuallysrilanka's "How it Works": a #dd3333 right half, 720 of 1440).
		// Without the box the rebuild painted a full-bleed slab and centred the
		// eyebrow on the viewport — 360px left of every source heading.
		const module = renderSectionsGenerated( {
			...profile,
			design: {
				...profile.design!,
				sections: [ { id: '8d6ec26', panel: { bg: '#dd3333', ink: '#ffffff', width: '720px', align: 'end' } } ],
			},
		} );
		expect( module ).toContain( "panel: { bg: '#dd3333', ink: '#ffffff', width: '720px', align: 'end' }" );
	} );

	it( 'prefers the MEASURED panel box over a declared colour alone', () => {
		// The static parse can only see the fill; only the browser knows where it
		// ends. A band that carries both must take the box.
		const module = renderSectionsGenerated( {
			...profile,
			design: {
				...profile.design!,
				sections: [ { id: '8d6ec26', panel: { bg: '#dd3333', ink: '#ffffff' } } ],
			},
			bandFacts: {
				'8d6ec26': { panel: { bg: 'rgb(221, 51, 51)', ink: '#ffffff', width: '720px', align: 'end' } },
			},
		} );
		expect( module ).toContain( "panel: { bg: 'rgb(221, 51, 51)', ink: '#ffffff', width: '720px', align: 'end' }" );
	} );

	it( 'leaves a full-bleed panel as a colour + ink, with no box', () => {
		const module = renderSectionsGenerated( {
			...profile,
			design: {
				...profile.design!,
				sections: [ { id: 'aaaaaaa', panel: { bg: '#081a43', ink: '#ffffff' } } ],
			},
		} );
		expect( module ).toContain( "panel: { bg: '#081a43', ink: '#ffffff' }" );
		expect( module ).not.toContain( "ink: '#ffffff', width" );
	} );

	it( 'emits the split-hero + collage facts into sections.generated', () => {
		const module = renderSectionsGenerated( profile );
		expect( module ).toContain( "layout: 'split'" );
		expect( module ).toContain( 'bodyColumns: 2' );
		expect( module ).toContain( "marginTop: { desktop: '0px', tablet: '170px', mobile: '100px' }" );
		expect( module ).toContain( "export const bandSpacing: BandSpacing = 'template';" );
		expect( module ).toContain( "titleAlign: 'center'" );
		expect( module ).toContain( "titleDivider: { width: '125px', height: '6px', background: '#ffcf0e', shadow: '0px 4px 8px 0px rgba(255,207,14,0.5)' }" );
		expect( module ).toContain( "titleStyle: { size: '43px', weight: '500', lineHeight: '57px', letterSpacing: '-1.5px' }" );
		expect( module ).toContain( "mediaShape: { width: '412px', height: '450px', background: 'linear-gradient(39deg, #ffcf0e 0%, #ffb70e 100%)' }" );
		expect( module ).toContain( "mediaOffsets: [{ top: '-25%', left: '0px', shadow: '0px 3px 34px 0px rgba(0,0,0,0.16)' }, { top: '25%', right: '-110px' }]" );
		expect( module ).toContain( "catalog: { title: 'fiori-digital-catalogue', source: 'https://jayainc.example/wp-content/uploads/catalog.pdf' }" );
	} );

	it( 'emits the per-breakpoint title leading (the clamp needs it)', () => {
		// The desktop fact rides ONE inline `--ds-title-lh`; the narrower
		// leading rides `--ds-title-lh-md` / `-sm`, which the template media
		// queries consume (jayainc: phones 45px under a 72px desktop one).
		const module = renderSectionsGenerated( {
			...profile,
			design: {
				...profile.design!,
				sections: [
					{
						id: 'a4ad586',
						titleStyle: { size: '72px', lineHeight: '80px', mobile: { lineHeight: '45px' } },
					},
				],
			},
		} );
		expect( module ).toContain( "titleStyle: { size: '72px', lineHeight: '80px', mobile: { lineHeight: '45px' } }" );
	} );

	it( 'emits the harvested webfont for Google Fonts loading (125 §2)', () => {
		const module = renderDesignGenerated( profile, { accent: '#0b5f4e' } );
		expect( module ).toContain( 'export const webFonts' );
		expect( module ).toContain( "family: 'rubik', weights: [ 300, 400, 500, 600, 700 ]" );
	} );

	it( 'carries the measured heading FAMILY into the band facts', () => {
		// A band can wear several faces (monicarajiv: a Karma h1 beside a Dancing
		// Script `alt-font` h3), so the family belongs to the LEVEL. Emitting it is
		// what lets a raw band stop rendering every heading in the body face.
		const module = renderSectionsGenerated( {
			...profile,
			design: {
				...profile.design!,
				sections: [ { id: 's1', type: { headings: { h1: { size: '56px', family: 'Karma' } } } } ],
			},
		} );
		expect( module ).toContain( "family: 'Karma'" );
	} );

	it( 'loads a family a BAND wears that neither role uses (the alt-font accent)', () => {
		// Loading only display+body left a per-level rule pointing at a family
		// with no @font-face: the browser fell back and the rule did nothing.
		// A one-off accent only needs its measured weight, not a 300-700 ladder.
		const withAccent: SiteProfile = {
			...profile,
			bandFacts: {
				'834b9c9': {
					headings: { h3: { size: '32px', family: 'Dancing Script' } },
				},
			},
		};
		const module = renderDesignGenerated( withAccent, { accent: '#0b5f4e' } );
		expect( module ).toContain( "family: 'Dancing Script', weights: [ 400 ]" );
	} );

	it( 'skips system stacks in the webfont list', () => {
		const systemDesign: ForgeDesign = {
			...design,
			typography: { display: 'system-ui', body: 'arial', scalePx: [ 16 ] },
		};
		const bare: SiteProfile = { ...profile, design: { ...systemDesign, sections: [] } };
		const module = renderDesignGenerated( bare, { accent: '#0b5f4e' } );
		expect( module ).toContain( 'export const webFonts' );
		// The type declaration carries `family: string`; a VALUE emission
		// would carry a quoted family literal.
		expect( module ).not.toContain( "family: '" );
	} );
} );

describe( 'renderTokensDtcg (126 §dtcg — the DTCG 2025.10 interchange doc)', () => {
	const baseProfile: SiteProfile = {
		url: 'https://jayainc.example/',
		name: 'Jaya',
		collections: [],
		design: {
			mode: 'rebuild',
			source: { url: 'https://jayainc.example', analyzedAt: '2026-11-06T00:00:00.000Z' },
			concept: 'test',
			palette: { roles: {}, unassigned: [], confidence: {} },
			typography: { display: 'rubik', body: 'rubik', bodyWeight: '300', scalePx: [ 16, 13, 29, 48 ] },
			spacing: { scalePx: [ 4, 8, 16, 24, 48 ] },
			radii: { valuesPx: [ 4, 8 ] },
			shadows: { count: 0 },
			components: {},
			modes: { dark: 'auto', contrast: 'auto' },
			adaptation: { keep: [], replace: [], remix: [], licensingNote: '', attribution: [] },
		},
	};

	it( 'emits the 2025.10 schema with core→semantic groups and typed tokens', () => {
		const doc = JSON.parse( renderTokensDtcg( baseProfile, { accent: '#0b5f4e', 'accent-ink': '#ffffff', ink: '#1a1a1a', muted: '#6b6b6b', surface: '#ffffff', 'surface-alt': '#f5f5f4', line: '#e4e4e2', 'line-strong': '#767676' } ) );
		expect( doc.$schema ).toContain( 'designtokens.org' );
		expect( doc.core.color.$type ).toBe( 'color' );
		expect( doc.core.color.accent.$value ).toBe( '#0b5f4e' );
		expect( doc.core.font.$type ).toBe( 'fontFamily' );
		expect( doc.core.font.body.$value ).toBe( 'rubik' );
		expect( doc.core.space.$type ).toBe( 'dimension' );
		expect( doc.core.space.md.$value ).toEqual( { value: 16, unit: 'px' } );
		expect( doc.core.radius.$type ).toBe( 'dimension' );
		expect( doc.semantic.color.$type ).toBe( 'color' );
		// The typography composite aliases the core family (DTCG {ref}).
		expect( doc.semantic.typography.body.$type ).toBe( 'typography' );
		expect( doc.semantic.typography.body.$value.fontFamily ).toBe( '{core.font.body}' );
		expect( doc.semantic.typography.body.$value.fontSize ).toEqual( { value: 13, unit: 'px' } );
		expect( doc.semantic.typography.body.$value.fontWeight ).toBe( 300 );
	} );

	it( 'keeps non-hex token values CSS-only (the var stays authoritative)', () => {
		const doc = JSON.parse( renderTokensDtcg( baseProfile, { accent: 'rgb(11, 95, 78)', ink: '#1a1a1a' } ) );
		expect( doc.core.color.accent ).toBeUndefined();
		expect( doc.core.color.ink.$value ).toBe( '#1a1a1a' );
	} );

	it( 'resolves a var(--forge-*) alias to its hex so cta/cta-ink reach the semantic layer', () => {
		// The DEFAULT_TOKENS cta default is `var(--forge-accent)` — a site that states
		// no distinct CTA colour used to lose cta/cta-ink from tokens.dtcg.json and
		// trip the composition `tokens.missing-optional-roles` warning.
		const doc = JSON.parse(
			renderTokensDtcg( baseProfile, {
				accent: '#c2ff36',
				'accent-ink': '#111111',
				cta: 'var(--forge-accent)',
				'cta-ink': 'var(--forge-accent-ink)',
				ink: '#1a1a1a',
			} )
		);
		expect( doc.semantic.color.cta.$value ).toBe( '#c2ff36' );
		expect( doc.semantic.color[ 'cta-ink' ].$value ).toBe( '#111111' );
	} );

	it( 'stops resolving a cyclic or unknown alias (falls back to CSS-only)', () => {
		const doc = JSON.parse(
			renderTokensDtcg( baseProfile, {
				cta: 'var(--forge-cta-ink)',
				'cta-ink': 'var(--forge-cta)',
				ink: '#1a1a1a',
			} )
		);
		expect( doc.core.color.cta ).toBeUndefined();
		expect( doc.core.color[ 'cta-ink' ] ).toBeUndefined();
	} );
} );

describe( 'renderContentConfig', () => {
	it('emits env-driven site URL and both auth blocks', () => {
		const out = renderContentConfig(PROFILE);
		expect(out).toContain("import.meta.env.WP_SITE_URL ?? 'https://shop.example.com'");
		expect(out).toContain('const applicationAuth: WpAuth | undefined =');
		expect(out).toContain('const wcAuth: WpAuth | undefined =');
		expect(out).toContain("type: 'basic'");
		expect(out).toContain('export const collections = {');
		expect(out).toContain("replace(/\\/+$/, '')");
		expect(out).toContain('userAgent: import.meta.env.WP_USER_AGENT');
	});

	it('wires wc-consumer collections to the Woo auth env', () => {
		const profile: SiteProfile = {
			...PROFILE,
			collections: [
				...PROFILE.collections,
				{
					slug: 'products',
					restBase: 'wc/v3/products',
					fields: ['id', 'name', 'price'],
					kind: 'product',
					authMode: 'wc-consumer',
				},
			],
		};
		const out = renderContentConfig(profile);
		expect(out).toContain("authMode: 'wc-consumer',");
		expect(out).toContain('collection: productsCollection, auth: wcAuth');
		expect(out).toContain('collection: postsCollection, auth: applicationAuth');
	});

	it('emits exclude and optional flags', () => {
		const profile: SiteProfile = {
			...PROFILE,
			collections: [
				{
					slug: 'pages',
					restBase: 'wp/v2/pages',
					fields: ['id', 'title'],
					exclude: ['lost-password', 'checkout'],
					optional: true,
				},
			],
		};
		const out = renderContentConfig(profile);
		expect(out).toContain("exclude: ['lost-password', 'checkout'],");
		expect(out).toContain('optional: true,');
	});

	it('normalises trailing slashes on the profile URL', () => {
		const out = renderContentConfig({ ...PROFILE, url: 'https://shop.example.com///' });
		expect(out).toContain("'https://shop.example.com'");
	});

	it('ignores marker names mentioned in prose (line-anchored matching)', () => {
		const source = [
			'// Header comment mentioning FORGE:site in prose.',
			'// FORGE:site',
			"const siteUrl = 'OLD';",
			'// FORGE:collections-end',
		].join('\n');
		const out = rewriteContentConfig(source, PROFILE);
		expect(out).toContain('// Header comment mentioning FORGE:site in prose.');
		expect(out).toContain("'https://shop.example.com'");
		expect(out).toContain('// FORGE:collections-end');
		expect(out).not.toContain('OLD');
	});
});

describe('scaffold — agent stubs (Proposal 104 §4.4)', () => {
	it('emits AGENTS.md + .context/README.md by default', async () => {
		const root = await tempDir();
		const target = path.join(root, 'site');
		await scaffold({ profile: PROFILE, targetDir: target, template: 'blog' });

		const agents = await readFile(path.join(target, 'AGENTS.md'), 'utf8');
		expect(agents).toContain('src/content.config.ts');
		expect(agents).toContain('nvoos.json');
		expect(agents).toContain('Storefront runtime contract');
		expect(agents).toContain('npm run build');

		const context = await readFile(path.join(target, '.context', 'README.md'), 'utf8');
		expect(context).toContain('customer context');
	} );

	it( 'omits both stubs with agents: false (--no-agents)', async () => {
		const root = await tempDir();
		const target = path.join(root, 'lean');
		await scaffold({ profile: PROFILE, targetDir: target, template: 'blog', agents: false });
		await expect(stat(path.join(target, 'AGENTS.md'))).rejects.toThrow();
		await expect(stat(path.join(target, '.context'))).rejects.toThrow();
	} );

	it( 'collectProjectFiles ships the stubs (deploy + github_commit payload)', async () => {
		const root = await tempDir();
		const target = path.join(root, 'pushed');
		await scaffold({ profile: PROFILE, targetDir: target, template: 'blog' });
		const files = await collectProjectFiles(target);
		for ( const stub of AGENT_STUB_FILES ) {
			expect( files[stub] ).toBeDefined();
		}
		expect( files['AGENTS.md'] ).toContain( 'nvoos-astro-forge' );
	} );
} );

describe( 'scaffold — preset surfaces (Proposal 104 §4.3)', () => {
	it( 'blog/storefront keep the search surface and flag it in the manifest', async () => {
		const root = await tempDir();
		const target = path.join(root, 'blog');
		await scaffold({ profile: PROFILE, targetDir: target, template: 'blog', preset: 'storefront' });
		await expect(stat(path.join(target, 'src', 'pages', 'search.astro'))).resolves.toBeTruthy();
		const manifest = JSON.parse(await readFile(path.join(target, 'nvoos.json'), 'utf8'));
		expect(manifest.surfaces).toEqual({ search: true, feed: true, sitemap: true, ogImages: false });
		const pkg = JSON.parse(await readFile(path.join(target, 'package.json'), 'utf8'));
		expect(pkg.scripts.build).toContain('pagefind');
	} );

	it( 'minimal prunes the search page, the pagefind step, and flags the manifest', async () => {
		const root = await tempDir();
		const target = path.join(root, 'minimal');
		await scaffold({ profile: PROFILE, targetDir: target, template: 'blog', preset: 'minimal' });
		await expect(stat(path.join(target, 'src', 'pages', 'search.astro'))).rejects.toThrow();
		const manifest = JSON.parse(await readFile(path.join(target, 'nvoos.json'), 'utf8'));
		expect(manifest.surfaces).toEqual({ search: false, feed: true, sitemap: true, ogImages: false });
		const pkg = JSON.parse(await readFile(path.join(target, 'package.json'), 'utf8'));
		expect(pkg.scripts.build).toBe('astro build && node scripts/localize-media.mjs && node scripts/postbuild.mjs');
	} );
} );

describe( 'scaffold — tokens-tailwind.css (Proposal 104 §4.7)', () => {
	it( 'survives scaffold byte-identical (no FORGE markers, no rewrites)', async () => {
		const root = await tempDir();
		const target = path.join(root, 'site');
		await scaffold({
			profile: { ...PROFILE, tokens: { accent: '#0b5f4e' } },
			targetDir: target,
			template: 'blog',
		} );
		const templateFile = await readFile(
			path.join(FORGE_ROOT, 'templates', 'blog', 'src', 'styles', 'tokens-tailwind.css'),
			'utf8'
		);
		const scaffolded = await readFile(path.join(target, 'src', 'styles', 'tokens-tailwind.css'), 'utf8');
		expect(scaffolded).toBe(templateFile);
		expect(scaffolded).not.toContain('FORGE:tokens'); // no rewrite markers inside
		expect(scaffolded).toContain('--color-forge-accent: var(--forge-accent);');
	} );
} );

describe( 'renderAstroConfig (Proposal 104 Q4)', () => {
	const TEMPLATE_CONFIG = [
		"import { defineConfig } from 'astro/config';",
		'// FORGE:adapter-import',
		"import manifest from './nvoos.json';",
		'',
		'export default defineConfig({',
		'	site,',
		'	// FORGE:render-config',
		'	image: {',
		'		domains: [],',
		'	},',
		'});',
	].join('\n');

	it( 'static removes both markers (the config is untouched)', () => {
		const out = renderAstroConfig(TEMPLATE_CONFIG, 'static');
		expect(out).not.toContain('FORGE');
		expect(out).not.toContain('@astrojs/node');
		expect(out).not.toContain("output: 'server'");
		expect(out).toContain("import { defineConfig } from 'astro/config';");
	} );

	it( 'ssr wires the adapter import + server output', () => {
		const out = renderAstroConfig(TEMPLATE_CONFIG, 'ssr');
		expect(out).toContain("import node from '@astrojs/node';");
		expect(out).toContain("\toutput: 'server',");
		expect(out).toContain("\tadapter: node({ mode: 'standalone' }),");
		expect(out).not.toContain('FORGE');
	} );

	it( 'fails loudly when the markers are missing', () => {
		expect(() => renderAstroConfig('export default defineConfig({});', 'static')).toThrow(/FORGE:adapter-import/);
	} );

	// The template import grew `fontProviders` (Proposal 186). The rewrite used
	// to match the old one-name line exactly, so the managed tier emitted
	// `cache: { provider: memoryCache() }` with no import and every managed
	// build died at config load (virtuallyjamaica/virtuallysrilanka/eca,
	// 2026-12-04).
	const FONT_TEMPLATE_CONFIG = TEMPLATE_CONFIG.replace(
		"import { defineConfig } from 'astro/config';",
		"import { defineConfig, fontProviders } from 'astro/config';"
	);

	it( 'merges memoryCache into the template astro/config import for the managed tier', () => {
		const out = renderAstroConfig(FONT_TEMPLATE_CONFIG, 'ssr', true);
		expect(out).toContain("import { defineConfig, fontProviders, memoryCache } from 'astro/config';");
		expect(out).toContain('cache: { provider: memoryCache() }');
	} );

	it( 'does not duplicate memoryCache when the template already imports it', () => {
		const out = renderAstroConfig(
			TEMPLATE_CONFIG.replace(
				"import { defineConfig } from 'astro/config';",
				"import { defineConfig, memoryCache } from 'astro/config';"
			),
			'ssr',
			true
		);
		expect(out.match(/memoryCache/g)?.length).toBe(2); // import + provider call
	} );

	it( 'fails loudly when the managed tier finds no astro/config import', () => {
		expect(() =>
			renderAstroConfig(
				TEMPLATE_CONFIG.replace("import { defineConfig } from 'astro/config';", ''),
				'ssr',
				true
			)
		).toThrow(/astro\/config import/);
	} );
} );

describe( 'scaffold — render variant (Proposal 104 Q4)', () => {
	it( 'ssr swaps the static product pages for the on-demand route and rewrites the config', async () => {
		const root = await tempDir();
		const target = path.join(root, 'ssr');
		const profile: SiteProfile = {
			...PROFILE,
			collections: [
				...PROFILE.collections.filter((c) => c.slug !== 'products'),
				{
					slug: 'products',
					restBase: 'wc/v3/products',
					fields: ['id', 'name'],
					kind: 'product',
					authMode: 'wc-consumer',
				},
			],
		};
		await scaffold({ profile, targetDir: target, template: 'blog', render: 'ssr' });

		await expect(stat(path.join(target, 'src', 'pages', 'products', '[...parts].astro'))).rejects.toThrow();
		await expect(stat(path.join(target, 'src', 'pages', 'products', '_ssr'))).rejects.toThrow();
		await expect(stat(path.join(target, 'src', 'pages', 'products', '[id]', '[...slug].astro'))).resolves.toBeTruthy();
		const config = await readFile(path.join(target, 'astro.config.mjs'), 'utf8');
		expect(config).toContain("import node from '@astrojs/node';");
		expect(config).toContain("output: 'server'");
		const pkg = JSON.parse(await readFile(path.join(target, 'package.json'), 'utf8'));
		expect(pkg.scripts.build).toContain('pagefind --site dist/client');
		// The static chrome stays build-time static — only the PDP is on-demand.
		const postsPage = await readFile(path.join(target, 'src', 'pages', 'posts', '[...parts].astro'), 'utf8');
		expect(postsPage).toContain('export const prerender = true;');
		const productRoute = await readFile(path.join(target, 'src', 'pages', 'products', '[id]', '[...slug].astro'), 'utf8');
		expect(productRoute).toContain('export const prerender = false;');
		const manifest = JSON.parse(await readFile(path.join(target, 'nvoos.json'), 'utf8'));
		expect(manifest.render).toBe('ssr');
		expect(manifest.collections.find((c: { slug: string }) => c.slug === 'products').authMode).toBe('wc-consumer');
	} );

	it( 'static keeps the static pages and prunes the inert _ssr dir', async () => {
		const root = await tempDir();
		const target = path.join(root, 'static');
		await scaffold({ profile: PROFILE, targetDir: target, template: 'blog' });
		await expect(stat(path.join(target, 'src', 'pages', 'products', '[...parts].astro'))).resolves.toBeTruthy();
		await expect(stat(path.join(target, 'src', 'pages', 'products', '[id]'))).rejects.toThrow();
		await expect(stat(path.join(target, 'src', 'pages', 'products', '_ssr'))).rejects.toThrow();
		const config = await readFile(path.join(target, 'astro.config.mjs'), 'utf8');
		expect(config).not.toContain("output: 'server'");
		expect(config).not.toContain('@astrojs/node');
		const postsPage = await readFile(path.join(target, 'src', 'pages', 'posts', '[...parts].astro'), 'utf8');
		expect(postsPage).not.toContain('export const prerender = true;'); // static chrome untouched
		const manifest = JSON.parse(await readFile(path.join(target, 'nvoos.json'), 'utf8'));
		expect(manifest.render).toBe('static');
	} );

	it( 'ssr with a blog-only profile prunes the whole products tree', async () => {
		const root = await tempDir();
		const target = path.join(root, 'blog-ssr');
		await scaffold({
			profile: { ...PROFILE, collections: PROFILE.collections.filter((c) => c.slug !== 'products') },
			targetDir: target,
			template: 'blog',
			render: 'ssr',
		} );
		await expect(stat(path.join(target, 'src', 'pages', 'products'))).rejects.toThrow();
	} );

	it( 'ssr prerenders every emitted route, endpoints included', async () => {
		// Astro 7 server output renders ANY route without an explicit flag on
		// demand, so it silently leaves the artifact. NUGL lost its blog index,
		// 404, llms.txt and every <slug>/index.md mirror this way (2026-12-13)
		// while `astro check` stayed green. A hard-coded route list drifts the
		// moment a template gains a page, so assert the invariant structurally.
		const root = await tempDir();
		const target = path.join(root, 'ssr-routes');
		await scaffold({ profile: PROFILE, targetDir: target, template: 'blog', render: 'ssr' });

		const routes: string[] = [];
		const walk = async ( rel: string ): Promise<void> => {
			for (const entry of await readdir( path.join( target, 'src', 'pages', rel ), { withFileTypes: true } ) ) {
				if ( entry.name.startsWith( '_' ) ) {
					continue; // inert to Astro
				}
				const next = path.join( rel, entry.name );
				if ( entry.isDirectory() ) {
					await walk( next );
				} else if ( /\.(astro|md|mdx|ts|js)$/.test( entry.name ) ) {
					routes.push( next.split( path.sep ).join( '/' ) );
				}
			}
		};
		await walk( '' );
		expect( routes ).toContain( 'posts/index.astro' );

		const missing: string[] = [];
		const doubled: string[] = [];
		for ( const rel of routes ) {
			const source = await readFile( path.join( target, 'src', 'pages', rel ), 'utf8' );
			const count = source.split( 'export const prerender' ).length - 1;
			if ( count === 0 ) {
				missing.push( rel );
			} else if ( count > 1 ) {
				doubled.push( rel );
			}
		}
		expect( missing ).toEqual( [] );
		expect( doubled ).toEqual( [] );

		// The routes the old hard-coded list forgot: all static, all must ship.
		for ( const rel of [
			'404.astro',
			'posts/index.astro',
			'posts/[...parts]/index.md.ts',
			'[slug]/index.md.ts',
			'llms.txt.ts',
			'robots.txt.ts',
			'sitemap.xml.ts',
		] ) {
			const source = await readFile( path.join( target, 'src', 'pages', ...rel.split( '/' ) ), 'utf8' );
			expect( source, rel ).toContain( 'export const prerender = true;' );
		}

		// The PDP is the one route that genuinely belongs on demand.
		const pdp = await readFile( path.join( target, 'src', 'pages', 'products', '[id]', '[...slug].astro' ), 'utf8' );
		expect( pdp ).toContain( 'export const prerender = false;' );
	} );
} );

describe( 'scaffold — ogImages surface (Proposal 104 §4.8 / Q5)', () => {
	it( 'off (default): no OG endpoint, no injected deps, no og:image flag', async () => {
		const root = await tempDir();
		const target = path.join(root, 'plain');
		await scaffold({ profile: PROFILE, targetDir: target, template: 'blog' });
		await expect(stat(path.join(target, 'src', 'pages', 'og'))).rejects.toThrow();
		await expect(stat(path.join(target, 'src', 'pages', '_og'))).rejects.toThrow();
		const pkg = JSON.parse(await readFile(path.join(target, 'package.json'), 'utf8'));
		expect(pkg.devDependencies?.satori).toBeUndefined();
		expect(pkg.devDependencies?.['@resvg/resvg-js']).toBeUndefined();
		expect(pkg.devDependencies?.['@fontsource/inter']).toBeUndefined();
		const manifest = JSON.parse(await readFile(path.join(target, 'nvoos.json'), 'utf8'));
		expect(manifest.surfaces.ogImages).toBe(false);
	} );

	it( 'on: ships the endpoint, bakes the tokens, injects the devDeps, flags the manifest', async () => {
		const root = await tempDir();
		const target = path.join(root, 'og');
		await scaffold({
			profile: { ...PROFILE, tokens: { accent: '#0b5f4e' } },
			targetDir: target,
			template: 'blog',
			surfaces: { ogImages: true },
		} );
		await expect(stat(path.join(target, 'src', 'pages', '_og'))).rejects.toThrow();
		const endpoint = await readFile(path.join(target, 'src', 'pages', 'og', '[slug].png.ts'), 'utf8');
		expect(endpoint).toContain("const OG_ACCENT = \"#0b5f4e\";");
		expect(endpoint).toContain("const OG_INK = \"#1a1a1a\";");
		expect(endpoint).toContain("const OG_SURFACE = \"#ffffff\";");
		expect(endpoint).not.toContain('FORGE:og-tokens');
		const pkg = JSON.parse(await readFile(path.join(target, 'package.json'), 'utf8'));
		expect(pkg.devDependencies?.satori).toBe('^0.63.2');
		expect(pkg.devDependencies?.['@resvg/resvg-js']).toBe('^2.6.2');
		expect(pkg.devDependencies?.['@fontsource/inter']).toBe('^5.3.0');
		const manifest = JSON.parse(await readFile(path.join(target, 'nvoos.json'), 'utf8'));
		expect(manifest.surfaces.ogImages).toBe(true);
	} );

	it( 'fails loudly when the OG token markers are missing', () => {
		expect(() => rewriteOgTokens('const x = 1;', {})).toThrow(/FORGE:og-tokens/);
	} );
} );

describe( 'scaffold — feed/sitemap surface pruning (104 follow-up)', () => {
	it( 'prunes the endpoints and flags the manifest when toggled off', async () => {
		const root = await tempDir();
		const target = path.join(root, 'lean-seo');
		await scaffold({
			profile: PROFILE,
			targetDir: target,
			template: 'blog',
			surfaces: { feed: false, sitemap: false },
		} );
		await expect(stat(path.join(target, 'src', 'pages', 'feed.xml.ts'))).rejects.toThrow();
		await expect(stat(path.join(target, 'src', 'pages', 'sitemap.xml.ts'))).rejects.toThrow();
		await expect(stat(path.join(target, 'src', 'pages', 'robots.txt.ts'))).resolves.toBeTruthy();
		// robots.txt.ts gates its sitemap pointer on the manifest flag.
		const robots = await readFile(path.join(target, 'src', 'pages', 'robots.txt.ts'), 'utf8');
		expect(robots).toContain("manifest.surfaces?.sitemap !== false");
		const manifest = JSON.parse(await readFile(path.join(target, 'nvoos.json'), 'utf8'));
		expect(manifest.surfaces).toEqual({ search: true, feed: false, sitemap: false, ogImages: false });
	} );
} );

describe( 'scaffold — site assets', () => {
	it( 'copies a committed asset into public/ so the build never fetches it', async () => {
		const root = await tempDir();
		const target = path.join( root, 'site-assets' );
		await scaffold( {
			profile: {
				...PROFILE,
				assets: [ { from: 'lib/footer-line.ts', to: 'media/test/footer-line.ts' } ],
			},
			targetDir: target,
			template: 'blog',
		} );
		const copied = await readFile( path.join( target, 'public', 'media', 'test', 'footer-line.ts' ), 'utf8' );
		expect( copied ).toContain( '@fileoverview' );
	} );

	// `sites/<name>.json` is repository data, so an operator writes the path they
	// see in their editor. #8513 did exactly that against a package-relative
	// resolver: the doubled path passed no test and failed only in CI.
	it( 'accepts a path relative to the repository root', async () => {
		const root = await tempDir();
		const target = path.join( root, 'repo-relative-asset' );
		await scaffold( {
			profile: {
				...PROFILE,
				assets: [ { from: 'examples/nvoos-astro-forge/lib/footer-line.ts', to: 'media/repo-relative.ts' } ],
			},
			targetDir: target,
			template: 'blog',
		} );
		const copied = await readFile( path.join( target, 'public', 'media', 'repo-relative.ts' ), 'utf8' );
		expect( copied ).toContain( '@fileoverview' );
	} );

	// A bare `cp` reported a missing asset as an ENOENT naming a temp path, so the
	// operator could not tell which profile entry was wrong. The contract is that
	// every rejection names the index and the path.
	it( 'names the entry when the committed file is missing', async () => {
		const root = await tempDir();
		await expect(
			scaffold( {
				profile: {
					...PROFILE,
					assets: [ { from: 'sites/does-not-exist.assets/hero.webp', to: 'media/hero.webp' } ],
				},
				targetDir: path.join( root, 'missing-asset' ),
				template: 'blog',
			} )
		).rejects.toThrow( /profile\.assets\[0\]: "sites\/does-not-exist\.assets\/hero\.webp" does not exist/ );
	} );

	// The policy the whole asset field exists for: the file is committed, never
	// fetched from the source site's host at build time.
	it( 'refuses a remote URL as the source of a site asset', async () => {
		const root = await tempDir();
		await expect(
			scaffold( {
				profile: {
					...PROFILE,
					assets: [ { from: 'https://www.example.com/wp-content/hero.jpg', to: 'media/hero.jpg' } ],
				},
				targetDir: path.join( root, 'remote-asset' ),
				template: 'blog',
			} )
		).rejects.toThrow( /is a URL.*never hotlinks/s );
	} );

	it( 'refuses a destination that escapes public/', async () => {
		const root = await tempDir();
		await expect(
			scaffold( {
				profile: {
					...PROFILE,
					assets: [ { from: 'lib/footer-line.ts', to: '../../escaped.txt' } ],
				},
				targetDir: path.join( root, 'escape-asset' ),
				template: 'blog',
			} )
		).rejects.toThrow( /must stay inside public\// );
	} );
} );

describe( 'scaffold — theme policy (Proposal 105 §4)', () => {
	it( 'bakes a forced light policy when the source had no theme toggle, and ships the policy module verbatim', async () => {
		const root = await tempDir();
		const target = path.join(root, 'policy-auto');
		await scaffold({ profile: PROFILE, targetDir: target, template: 'blog' });

		const generated = await readFile(path.join(target, 'src', 'lib', 'theme', 'policy.generated.ts'), 'utf8');
		// A forged site keeps its source's one look: no auto ladder, no dark fallback.
		expect(generated).toContain("policy: 'light',");
		expect(generated).toContain("contrast: 'auto',");
		expect(generated).toContain("defaultTheme: 'light',");
		// The policy module is the canonical copy — byte-identical to the template.
		const templatePolicy = await readFile(
			path.join(FORGE_ROOT, 'templates', 'blog', 'src', 'lib', 'theme', 'policy.ts'),
			'utf8'
		);
		const scaffolded = await readFile(path.join(target, 'src', 'lib', 'theme', 'policy.ts'), 'utf8');
		expect(scaffolded).toBe(templatePolicy);
	} );

	it( 'bakes auto only when the source shipped a theme toggle', () => {
		// A forged site keeps its source's one look: no auto ladder, no dark
		// fallback, unless the source actually shipped a theme toggle.
		expect( resolveThemePolicy( PROFILE ).policy ).toBe( 'light' );
		const withToggle = {
			...PROFILE,
			design: { chrome: { themeToggle: { label: 'Theme' } } },
		} as unknown as SiteProfile;
		expect( resolveThemePolicy( withToggle ).policy ).toBe( 'auto' );
		// An explicit request still wins over the source-derived default.
		expect( resolveThemePolicy( PROFILE, 'dark' ).policy ).toBe( 'dark' );
	} );

	it( 'bakes the chosen policy (--theme-policy dark) with a scaffold timestamp', async () => {
		const root = await tempDir();
		const target = path.join(root, 'policy-dark');
		await scaffold({ profile: PROFILE, targetDir: target, template: 'blog', themePolicy: 'dark' });

		const generated = await readFile(path.join(target, 'src', 'lib', 'theme', 'policy.generated.ts'), 'utf8');
		expect(generated).toContain("policy: 'dark',");
		expect(generated).toMatch(/updatedAt: '\d{4}-\d{2}-\d{2}T/);
		// The layout boot + toggle read the policy node.
		const base = await readFile(path.join(target, 'src', 'layouts', 'Base.astro'), 'utf8');
		expect(base).toContain('forge-theme-policy');
		expect(base).toContain('data-theme-policy');
		await expect(stat(path.join(target, 'src', 'components', 'ThemeToggle.astro'))).resolves.toBeTruthy();
	} );

	it( 'falls back to light with a warning for an invalid policy', async () => {
		const root = await tempDir();
		const target = path.join(root, 'policy-invalid');
		const result = await scaffold({ profile: PROFILE, targetDir: target, template: 'blog', themePolicy: 'brand:Bad_Slug!' });

		expect(result.warnings.join('\n')).toContain('Unknown theme policy');
		const generated = await readFile(path.join(target, 'src', 'lib', 'theme', 'policy.generated.ts'), 'utf8');
		expect(generated).toContain("policy: 'light',");
	} );

	it( 'renders the generated stub in repo style (tabs + single quotes)', () => {
		const out = renderPolicyGenerated('brand:lenas-chair', '2026-11-03T09:00:00Z');
		expect(out).toContain("\tpolicy: 'brand:lenas-chair',");
		expect(out).toContain("\tupdatedAt: '2026-11-03T09:00:00Z',");
		expect(out).toContain("import type { PolicyDoc } from './policy.ts';");
		expect(out).toContain('\t$extensions: {},');
	} );
} );

describe( 'scaffold — hybrid local content (Proposal 106 P2)', () => {
	it( 'wires the local MDX glob under the posts/pages loaders (WP wins, local fills)', async () => {
		const root = await tempDir();
		const target = path.join(root, 'hybrid');
		await scaffold({ profile: PROFILE, targetDir: target, template: 'blog' });

		const config = await readFile(path.join(target, 'src', 'content.config.ts'), 'utf8');
		expect(config).toContain("local: { pattern: '**/*.mdx', base: './src/content/posts' }");
		// The demo seed is NOT shipped by default: the loader merges the local
		// MDX glob UNDER the WP entries, so on a real site it would publish
		// "Hello from the forge" at /posts/hello-world/.
		await expect(stat(path.join(target, 'src', 'content', 'posts', 'hello-world.mdx'))).rejects.toThrow();
		await expect(stat(path.join(target, 'src', 'content', 'pages'))).resolves.toBeTruthy();
	} );

	it( 'keeps the demo seed only when demoContent is requested', async () => {
		const root = await tempDir();
		const target = path.join(root, 'hybrid-demo');
		await scaffold({ profile: PROFILE, targetDir: target, template: 'blog', demoContent: true });

		const example = await readFile(path.join(target, 'src', 'content', 'posts', 'hello-world.mdx'), 'utf8');
		expect(example).toContain('Hello from the forge');
	} );

	it( 'keeps non-hybrid collections on the plain WP loader', () => {
		const out = renderContentConfig(PROFILE);
		expect(out).toContain('collection: postsCollection, auth: applicationAuth, local: { pattern:');
		// The products collection (no local source) stays plain. Every loader
		// carries the transport knob (`WP_FETCH_TIMEOUT_MS`): a big Elementor
		// page tree is megabytes in one REST response and 15s is not enough.
		expect(out).toContain('products: defineCollection({ loader: createWpLoader({ site, collection: productsCollection, auth: applicationAuth, userAgent: import.meta.env.WP_USER_AGENT, timeoutMs: Number(import.meta.env.WP_FETCH_TIMEOUT_MS) || undefined }) })');
	} );

	it( 'bakes the profile fetch cap as the loader fallback, env still winning', () => {
		const out = renderContentConfig( { ...PROFILE, fetch: { timeoutMs: 60_000 } } );
		// eca.directory needs >26s; a host that knows nothing about the source must
		// still get a cap that fits it, so the profile value ships as the fallback.
		expect( out ).toContain('timeoutMs: Number(import.meta.env.WP_FETCH_TIMEOUT_MS) || 60000');

		// An unusable value is ignored rather than baked in as `|| NaN` or a
		// negative number AbortSignal.timeout would throw on.
		for ( const timeoutMs of [ -1, 0, Number.NaN ] ) {
			const bad = renderContentConfig( { ...PROFILE, fetch: { timeoutMs } } );
			expect( bad ).toContain('timeoutMs: Number(import.meta.env.WP_FETCH_TIMEOUT_MS) || undefined');
		}
	} );

	it( 'serialises the profile a11y block into the loader site (absent -> byte-identical)', () => {
		// The loader derives SanitizeOptions.a11y from `site`, so the generated
		// content.config must carry it or the normalisations never reach the build.
		const out = renderContentConfig( { ...PROFILE, a11y: { headingLevels: true } } );
		expect( out ).toContain( 'a11y: {"headingLevels":true}' );

		expect( renderContentConfig( PROFILE ) ).not.toContain( 'a11y:' );
	} );

	it( 'passes the profile media endpoints to the loader as mediaEndpoints (absent -> byte-identical)', () => {
		// A products feed can hand back the design's own /api/... image transform
		// (NUGL's /api/v1/shop/cutout); the loader warns at build time unless the
		// profile declares the endpoint (Proposal 229 §8.45).
		const out = renderContentConfig( {
			...PROFILE,
			media: {
				endpoints: [ { path: '/api/v1/shop/cutout', upstream: 'https://nugl.com/api/v1/shop/cutout' } ],
			},
		} as unknown as SiteProfile );
		expect( out ).toContain( 'mediaEndpoints: ["/api/v1/shop/cutout"]' );

		expect( renderContentConfig( PROFILE ) ).not.toContain( 'mediaEndpoints' );
	} );
} );

describe( 'scaffold — design rebuild (Proposal 114)', () => {
	it( 'vendors the semantic classifier + contrast math alongside the loader libs', () => {
		expect( FORGE_LIB_FILES ).toContain( 'semantic.ts' );
		expect( FORGE_LIB_FILES ).toContain( 'contrast.ts' );
	} );

	it( 'derives the token theme from the design block (defaults ← design ← explicit overrides)', () => {
		const merged = mergeTokens( DESIGN, { accent: '#123456' } );
		// Explicit operator overrides win.
		expect( merged.accent ).toBe( '#123456' );
		// Design-derived values land everywhere else.
		expect( merged.ink ).toBe( '#444444' );
		expect( merged[ 'font-display' ] ).toContain( 'Rubik' );
		expect( merged[ 'line-strong' ] ).toBe( '#767676' );
		expect( merged[ 'scale-h1' ] ).toBe( '40px' );
		// Untouched defaults survive.
		expect( merged.measure ).toBe( '75rem' );
	} );

	it( 'applies the design through the scaffold and writes the generated design module', async () => {
		const root = await tempDir();
		const target = path.join( root, 'rebuilt' );
		const result = await scaffold( { profile: { ...PROFILE, design: DESIGN }, targetDir: target, template: 'blog' } );

		// The token span carries the design-derived values.
		const css = await readFile( path.join( target, 'src', 'styles', 'global.css' ), 'utf8' );
		expect( css ).toContain( '--forge-accent: #6ec1e4;' );
		expect( css ).toContain( '--forge-ink: #444444;' );
		expect( css ).toContain( "--forge-font-display: 'Rubik', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;" );

		// The resolved design module ships with tokens + provenance.
		const generated = await readFile( path.join( target, 'src', 'lib', 'design.generated.ts' ), 'utf8' );
		expect( generated ).toContain( "'accent': '#6ec1e4'" );
		expect( generated ).toContain( "source: { url: 'https://shop.example.com', analyzedAt: '2026-11-05T00:00:00.000Z' }" );
		expect( generated ).toContain( 'adaptation: {' );

		// The manifest records the design block + the warn-mode audit gate.
		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) );
		expect( manifest.design.palette.roles.accent ).toBe( '#6ec1e4' );
		expect( manifest.designAudit ).toBe( 'warn' );

		// The build-time audit endpoint ships.
		await expect( stat( path.join( target, 'src', 'pages', 'design-audit.json.ts' ) ) ).resolves.toBeTruthy();

		// The jayainc-class failing text color would have produced warnings;
		// #444444 passes every pair (no design-driven warnings here).
		expect( result.warnings ).toEqual( [] );
	} );

	it( 'flips the manifest to strict contrast and suggests pool fixes for failing pairs', async () => {
		const root = await tempDir();
		const target = path.join( root, 'strict' );
		const failing: ForgeDesign = { ...DESIGN, palette: { ...DESIGN.palette, roles: { ...DESIGN.palette.roles, text: '#7a7a7a' } } };
		const result = await scaffold( {
			profile: { ...PROFILE, design: failing },
			targetDir: target,
			template: 'blog',
			strictContrast: true,
		} );
		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) );
		expect( manifest.designAudit ).toBe( 'strict' );
		// The gate suggests the source's own pool color as the one-token fix.
		expect( result.warnings.some( ( warning ) => warning.includes( 'unassigned pool' ) ) ).toBe( true );
		expect( result.warnings.some( ( warning ) => warning.includes( '4.5:1' ) ) ).toBe( true );
	} );

	it( 'renders the generated design module deterministically', () => {
		const merged = mergeTokens( DESIGN );
		const once = renderDesignGenerated( { ...PROFILE, design: DESIGN }, merged );
		const twice = renderDesignGenerated( { ...PROFILE, design: DESIGN }, merged );
		expect( once ).toBe( twice );
		expect( once ).toContain( 'export const resolvedDesign: ResolvedDesign = {' );
	} );

	it( 'drops a band body ink that would be unreadable on its own surface', () => {
		// A builder band whose copy sits on a CARD measures the card's black ink
		// while the band itself paints black: the rebuilt band has no card
		// surface, so emitting that ink made every word disappear.
		const black: { body: { size: string; color?: string } } = { body: { size: '13px', color: '#000000' } };
		const dropped = readableBandType( black, { id: 'x', bgColor: '#000000' }, PROFILE );
		expect( dropped.body.color ).toBeUndefined();
		expect( dropped.body.size ).toBe( '13px' );

		// Readable ink survives untouched.
		const white: { body: { size: string; color?: string } } = { body: { size: '13px', color: '#ffffff' } };
		const kept = readableBandType( white, { id: 'x', bgColor: '#000000' }, PROFILE );
		expect( kept.body.color ).toBe( '#ffffff' );

		// A transparent band shows the page canvas — the comparison has to use it.
		const onCanvas = readableBandType( black, { id: 'x' }, { ...PROFILE, pageBackground: '#000000' } );
		expect( onCanvas.body.color ).toBeUndefined();
	} );

	it( 'keeps an operator type pin even when the measured ink is unreadable on the band', () => {
		// virtuallyjamaica 1ff4891: the cards sit on a nested #dd3333 column the
		// build DOES ship, so the measured white ink is right even though the
		// band's own flat surface is #ededed. The pin is the explicit correction;
		// the fallback must never drop it a second time.
		const measured = {
			headings: { h3: { size: '40px', color: '#ffffff' } },
			body: { size: '13px', color: '#ffffff' },
		};
		const readable = readableBandType( measured, { id: '1ff4891', bgColor: '#ededed' }, PROFILE );
		expect( readable.headings?.h3.color ).toBeUndefined();
		expect( readable.body?.color ).toBeUndefined();

		const merged = mergeBandType( readable, {
			headings: { h3: { color: 'rgb(255, 255, 255)' } },
			body: { color: 'rgb(255, 255, 255)' },
		} );
		expect( merged.headings?.h3 ).toEqual( { size: '40px', color: 'rgb(255, 255, 255)' } );
		expect( merged.body ).toEqual( { size: '13px', color: 'rgb(255, 255, 255)' } );
	} );

	it( 'merges a colour-only type pin over the measured facts', () => {
		const merged = mergeBandType(
			{ headings: { h2: { size: '36px', weight: '700' } }, body: { size: '16px' } },
			{ headings: { h2: { color: '#111111' } } }
		);
		expect( merged.headings?.h2 ).toEqual( { size: '36px', weight: '700', color: '#111111' } );
		expect( merged.body ).toEqual( { size: '16px' } );

		// No pin → the measured object is returned untouched.
		const measured = { body: { size: '13px' } };
		expect( mergeBandType( measured, undefined ) ).toBe( measured );
	} );

	it( 'emits per-element surfaces and pinned heights (structural paths)', () => {
		// Raw bands keep the source markup, so a structural path is the only key
		// that can carry a per-ELEMENT fact: a class name repeats across bands and
		// elements (monicarajiv's `.section-bg` is in every band).
		const design: ForgeDesign = {
			...DESIGN,
			sections: [
				{
					id: 'a4ad586',
					bgColor: '#000000',
					elements: [
						{ path: 'div:nth-child(1) > section:nth-child(1)', bg: 'background-color:rgb(255, 255, 255)', height: 900 },
						{
							path: 'div:nth-child(1) > section:nth-child(1) > div:nth-child(2)',
							bg: 'background-image:url(https://shop.example.com/tile.jpg)',
							height: { desktop: 900, tablet: 700 },
						},
					],
				},
			],
		};
		const out = renderSectionsGenerated( { ...PROFILE, design } );
		// The captured surface also carries the ink it needs: white card -> black copy.
		expect( out ).toContain(
			"elements: [ { path: 'div:nth-child(1) > section:nth-child(1)', bg: 'background-color:rgb(255, 255, 255)', fg: '#000000', height: 900 }"
		);
		expect( out ).toContain( "height: { desktop: 900, tablet: 700 }" );
	} );

	it( 'renders the generated section-theme module from the design sections (117 §2)', () => {
		const design: ForgeDesign = {
			...DESIGN,
			sections: [
				{ id: 'a4ad586', bgImage: 'https://shop.example.com/hero.jpg', bgColor: 'rgba(8, 26, 67, 0.9)' },
				{ id: '5e78df1', bgGradient: 'linear-gradient(180deg, #ffffff 6%, rgb(4, 19, 43) 100%)', measure: '1140px', paddingX: '30px' },
				{ id: '48ace0b', bgColor: '#f6f6f6' },
			],
		};
		const out = renderSectionsGenerated( { ...PROFILE, design } );
		expect( out ).toContain( "id: 'a4ad586', theme: 'hero', bgImage: 'https://shop.example.com/hero.jpg'" );
		expect( out ).toContain( "id: '5e78df1', theme: 'light', bg: 'linear-gradient(180deg, #ffffff 6%, rgb(4, 19, 43) 100%)', measure: '1140px', paddingX: '30px'" );
		expect( out ).toContain( "id: '48ace0b', theme: 'light', bg: '#f6f6f6'" );
	} );

	it( 'bakes the icon-row rhythm per device (the desktop/tablet split)', () => {
		// The source pads its service rows 63px on desktop and 36/50px at tablet;
		// a single value baked the TABLET numbers and the height-pinned band showed
		// ~255px of dead space. Per-device keys must emit a device map.
		const design: ForgeDesign = {
			...DESIGN,
			sections: [
				{
					id: 'fcc5e07',
					bgGradient: 'linear-gradient(180deg, #ffffff 0%, #e5e5e5 100%)',
					iconRowStyle: {
						padTop: { desktop: '63.01px', tablet: '36px' },
						padBottom: { desktop: '63.01px', tablet: '50.01px' },
						padX: { desktop: '50.01px', tablet: '35px' },
						titleSize: '27px',
					},
				},
			],
		};
		const out = renderSectionsGenerated( { ...PROFILE, design } );
		expect( out ).toContain( "padTop: { desktop: '63.01px', tablet: '36px' }" );
		expect( out ).toContain( "padBottom: { desktop: '63.01px', tablet: '50.01px' }" );
		expect( out ).toContain( "padX: { desktop: '50.01px', tablet: '35px' }" );
		expect( out ).toContain( "titleSize: '27px'" );
	} );

	it( 'bakes the section pull facts (124 §4)', () => {
		const design: ForgeDesign = {
			...DESIGN,
			sections: [ { id: '059421c', bgColor: '#081a43', marginTop: '-120px', zIndex: '2' } ],
		};
		const out = renderSectionsGenerated( { ...PROFILE, design } );
		expect( out ).toContain( "marginTop: '-120px', zIndex: '2'" );
	} );

	it( 'bakes the column responsive facts (124 §6)', () => {
		const design: ForgeDesign = {
			...DESIGN,
			sections: [ { id: 'fcc5e07', bgColor: '#e5e5e5', columns: [ { width: 50 }, { width: 50, reverseMobile: true } ] } ],
		};
		const out = renderSectionsGenerated( { ...PROFILE, design } );
		expect( out ).toContain( 'columns: [{ width: 50 }, { width: 50, reverseMobile: true }]' );
	} );

	it( 'warns with a design block but stays quiet on clean designs', () => {
		expect( tokenWarnings( undefined, DESIGN ) ).toEqual( [] );
		expect( tokenWarnings( { ink: 'red' }, DESIGN ).length ).toBeGreaterThan( 0 );
	} );
} );

describe( 'scaffold — forms bridge block (Proposal 114 §3.9)', () => {
	it( 'emits the forms block in the manifest with the default endpoint', async () => {
		const root = await tempDir();
		const target = path.join( root, 'forms' );
		await scaffold({ profile: { ...PROFILE, forms: { origin: 'https://static.example.com', searchForms: [ 'find' ] } }, targetDir: target, template: 'blog' } );
		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) );
		expect( manifest.forms ).toEqual( {
			endpoint: 'https://shop.example.com/wp-json/nvoos-forge/v1',
			origin: 'https://static.example.com',
			searchForms: [ 'find' ],
			// Recorded so the form can choose the same-origin direct route.
			delivery: 'bridge',
		} );
	} );

	it( 'emits the forms env example and omits the block when unconfigured', async () => {
			const root = await tempDir();
			const target = path.join( root, 'forms-env' );
			await scaffold({ profile: PROFILE, targetDir: target, template: 'blog' } );
			const envExample = await readFile( path.join( target, '.env.example' ), 'utf8' );
			expect( envExample ).toContain( 'NVOOS_FORGE_FORMS_ENDPOINT=' );
			expect( envExample ).toContain( 'NVOOS_FORGE_FORMS_ORIGIN=' );
			const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) );
			expect( manifest.forms ).toBeUndefined();
		} );
	} );

	describe( 'scaffold — wireframe pages (Proposal 115 §3)', () => {
		it( 'emits the wireframe module + one page per wireframe and skips reserved slugs', async () => {
			const root = await tempDir();
			const target = path.join( root, 'wf' );
			const profile: SiteProfile = {
				...PROFILE,
				wireframes: {
					about: {
						title: 'About',
						slug: 'about',
						source: 'https://shop.example.com/about/',
						extractedAt: '2026-11-06T00:00:00.000Z',
						status: 'placeholder',
						sections: [],
					},
					posts: {
						title: 'Posts',
						slug: 'posts',
						source: 'https://shop.example.com/posts/',
						extractedAt: '2026-11-06T00:00:00.000Z',
						status: 'captured',
						sections: [],
					},
				},
			};
			const result = await scaffold({ profile, targetDir: target, template: 'blog' } );

			await expect( stat( path.join( target, 'src', 'lib', 'wireframes.generated.ts' ) ) ).resolves.toBeTruthy();
			await expect( stat( path.join( target, 'src', 'pages', 'about.astro' ) ) ).resolves.toBeTruthy();
			// Reserved route slug — never shadowed.
			await expect( stat( path.join( target, 'src', 'pages', 'posts.astro' ) ) ).rejects.toThrow();
			expect( result.wireframePages ).toEqual( [ 'src/pages/about.astro' ] );
			expect( result.warnings.some( ( w ) => w.includes( 'posts' ) ) ).toBe( true );

			const page = await readFile( path.join( target, 'src', 'pages', 'about.astro' ), 'utf8' );
			expect( page ).toContain( 'DesignRenderer wireframeSections' );
			expect( page ).toContain( "wireframes['about']" );
			const module = await readFile( path.join( target, 'src', 'lib', 'wireframes.generated.ts' ), 'utf8' );
			expect( module ).toContain( "status: 'captured' | 'placeholder'" );
			expect( module ).toContain( '"slug": "about"' );
		} );

		it( 'leaves no wireframe routes when the profile has none', async () => {
			const root = await tempDir();
			const target = path.join( root, 'plain' );
			const result = await scaffold({ profile: PROFILE, targetDir: target, template: 'blog' } );
			await expect( stat( path.join( target, 'src', 'lib', 'wireframes.generated.ts' ) ) ).rejects.toThrow();
			expect( result.wireframePages ).toBeUndefined();
		} );
	} );

	describe( 'scaffold — learned vocabulary (Proposal 116 §3)', () => {
		it( 'bakes the profile vocabulary into vocabulary.generated.ts', async () => {
			const root = await tempDir();
			const target = path.join( root, 'vocab' );
			await scaffold({
				profile: {
					...PROFILE,
					vocabulary: {
						widgetRoles: { mystery_widget: 'feature' },
						blockRoles: { columns: 'container' },
						unknownWidgets: [ 'mystery_widget' ],
						unknownBlocks: [],
						analyzedAt: '2026-11-06T00:00:00.000Z',
					},
				},
				targetDir: target,
				template: 'blog',
			} );
			const module = await readFile( path.join( target, 'src', 'lib', 'vocabulary.generated.ts' ), 'utf8' );
			expect( module ).toContain( '"mystery_widget":"feature"' );
			expect( module ).toContain( '"columns":"container"' );
			expect( module ).toContain( 'as Record<string, WidgetRole>' );
		} );

		it( 'emits an empty vocabulary by default (the seeded defaults apply)', async () => {
			const root = await tempDir();
			const target = path.join( root, 'vocab-empty' );
			await scaffold({ profile: PROFILE, targetDir: target, template: 'blog' } );
			const module = await readFile( path.join( target, 'src', 'lib', 'vocabulary.generated.ts' ), 'utf8' );
			expect( module ).toContain( 'widgetRoles: {}' );
			expect( module ).toContain( 'blockRoles: {}' );
		} );
	} );

	describe( 'scaffold — managed runtime (Proposal 135)', () => {
		const MANAGED: SiteProfile = {
			...PROFILE,
			deploy: { runtime: 'managed', revalidate: true, manage: true, forms: 'bff-proxied' },
		};

		it( 'refuses a managed profile with an explicit static render', async () => {
			const root = await tempDir();
			await expect(
				scaffold( { profile: MANAGED, targetDir: path.join( root, 'site' ), template: 'blog', render: 'static' } )
			).rejects.toThrow( /managed site uses server output/ );
		} );

		it( 'emits the managed proxy routes, revalidate endpoint, entry, deploy tree and cache config', async () => {
			const root = await tempDir();
			const target = path.join( root, 'site' );

			// No explicit --render: the managed runtime implies server output.
			await scaffold( { profile: MANAGED, targetDir: target, template: 'blog' } );

			const helper = await readFile( path.join( target, 'src/lib/managed-proxy.ts' ), 'utf8' );
			expect( helper ).toContain( 'hostOnlyCookie' );
			expect( helper ).toContain( 'sanitizeRestPath' );

			const managedFlag = await readFile( path.join( target, 'src/lib/managed.generated.ts' ), 'utf8' );
			expect( managedFlag ).toContain( 'export const MANAGED = true;' );

			const apiProxy = await readFile( path.join( target, 'src/pages/api/[...path].ts' ), 'utf8' );
			expect( apiProxy ).toContain( '/wp-json/nvoos-commerce/v1/' );

			const formsProxy = await readFile( path.join( target, 'src/pages/api/forms/submit.ts' ), 'utf8' );
			expect( formsProxy ).toContain( '/wp-json/nvoos-forge/v1/forms/submit' );

			const mediaProxy = await readFile( path.join( target, 'src/pages/media/[...path].ts' ), 'utf8' );
			expect( mediaProxy ).toContain( '/wp-content/uploads/' );

			const revalidate = await readFile( path.join( target, 'src/pages/api/revalidate.ts' ), 'utf8' );
			expect( revalidate ).toContain( 'cache.invalidate({ tags })' );
			expect( revalidate ).toContain( 'export const prerender = false;' );

			// The diagnostic surface (2026-11-26): "is the BFF wired, and what does
			// the CMS say?" in one request, without shell access to the app.
			const health = await readFile( path.join( target, 'src/pages/api/health.ts' ), 'utf8' );
			expect( health ).toContain( 'NVOOS_TARGET_SITE is not configured.' );
			expect( health ).toContain( 'export const prerender = false;' );
			// Public route: the target origin must be redacted out of any error.
			expect( health ).toContain( "join('<target>')" );

			// Proposal 135 Phase 5 — the preview seam.
			const previewApi = await readFile( path.join( target, 'src/pages/api/preview.ts' ), 'utf8' );
			expect( previewApi ).toContain( "const COOKIE = 'nvoos_preview';" );
			expect( previewApi ).toContain( 'httpOnly: true' );
			const previewPage = await readFile( path.join( target, 'src/pages/preview/[...slug].astro' ), 'utf8' );
			expect( previewPage ).toContain( 'export const prerender = false;' );
			expect( previewPage ).toContain( 'preview_token: token' );

			// Every managed site composes the front controller (so the redirect stage
			// always runs); it imports the Astro handler for the middleware adapter.
			expect( await readFile( path.join( target, 'server.js' ), 'utf8' ) ).toContain( "from './dist/server/entry.mjs'" );
			expect( await readFile( path.join( target, 'scripts/sync-deploy-tree.mjs' ), 'utf8' ) ).toContain( "start: 'node server.js'" );
			// The tree must be booted before it is published: a managed manifest
			// without dependencies installs nothing on Velocity and the release
			// never promotes (2026-11-10).
			const verifyTree = await readFile( path.join( target, 'scripts/verify-deploy-tree.mjs' ), 'utf8' );
			expect( verifyTree ).toContain( "spawn(process.execPath, ['server.js']" );
			expect( verifyTree ).toContain( "'install', '--omit=dev'" );
			// Booting "/" is not enough: a tree whose BFF routes are absent starts
			// green and serves 502s to every visitor (eca.directory, 2026-11-26).
			expect( verifyTree ).toContain( '/media/__forge_probe__.png' );
			expect( verifyTree ).toContain( '/api/__forge_probe__' );
			expect( verifyTree ).toContain( "path: '/api/revalidate'" );
			expect( verifyTree ).toContain( "method: 'POST'" );

			const config = await readFile( path.join( target, 'astro.config.mjs' ), 'utf8' );
			// The import must actually exist: asserting the provider call alone
			// passed while the import rewrite was silently skipped (2026-12-04).
			expect( config ).toContain( "import { defineConfig, fontProviders, memoryCache } from 'astro/config';" );
			expect( config ).toContain( 'cache: { provider: memoryCache() }' );
			expect( config ).toContain( "output: 'server'" );
			expect( config ).toContain( "'/products/**': { maxAge: 300, swr: 600 }" );
			expect( config ).toContain( "'/api/**': { maxAge: 0 }" );

			const pkg = JSON.parse( await readFile( path.join( target, 'package.json' ), 'utf8' ) ) as {
				scripts?: Record<string, string>;
			};
			expect( pkg.scripts?.[ 'sync-deploy-tree' ] ).toBe( 'node scripts/sync-deploy-tree.mjs' );
			expect( pkg.scripts?.[ 'verify-deploy-tree' ] ).toBe( 'node scripts/verify-deploy-tree.mjs' );

			const env = await readFile( path.join( target, '.env.example' ), 'utf8' );
			expect( env ).toContain( 'NVOOS_TARGET_SITE=' );
			expect( env ).toContain( 'NVOOS_REVALIDATE_TOKEN=' );

			// The drift manifest must hash the POST-rewrite managed flag. It used
			// to be written before the managed block, so every managed site
			// failed its own `npm run check` with a phantom "drifted" report.
			const drift = JSON.parse( await readFile( path.join( target, 'nvoos.generated.json' ), 'utf8' ) ) as {
				files: Record<string, string>;
			};
			expect( drift.files[ 'src/lib/managed.generated.ts' ] ).toBe(
				createHash( 'sha256' ).update( managedFlag ).digest( 'hex' )
			);
		} );

		it( 'leaves the static tier untouched', async () => {
			const root = await tempDir();
			const target = path.join( root, 'site' );

			await scaffold( { profile: PROFILE, targetDir: target, template: 'blog' } );

			await expect( stat( path.join( target, 'src/lib/managed-proxy.ts' ) ) ).rejects.toMatchObject( { code: 'ENOENT' } );
			// The preview surface is managed-only: a static tree has no server.
			await expect( stat( path.join( target, 'src/pages/api/preview.ts' ) ) ).rejects.toMatchObject( { code: 'ENOENT' } );
			await expect( stat( path.join( target, 'src/pages/preview' ) ) ).rejects.toMatchObject( { code: 'ENOENT' } );
			const config = await readFile( path.join( target, 'astro.config.mjs' ), 'utf8' );
			expect( config ).not.toContain( 'memoryCache' );
			const env = await readFile( path.join( target, '.env.example' ), 'utf8' );
			expect( env ).not.toContain( 'NVOOS_TARGET_SITE' );
			expect( await readFile( path.join( target, 'src/lib/managed.generated.ts' ), 'utf8' ) ).toContain( 'export const MANAGED = false;' );
		} );
	} );

describe( 'scaffold — site shape (the one-pager setting)', () => {
	it( 'records the resolved shape and the one-pager anchors in the manifest', async () => {
		const root = await tempDir();
		const target = path.join( root, 'shape' );
		const profile: SiteProfile = {
			...PROFILE,
			shape: 'one-pager',
			// The verdict disagrees on purpose: the SETTING must win.
			inventory: {
				shape: 'multi-page',
				navAnchors: [ 'about', 'contact' ],
				navPages: [],
				covered: [],
				excluded: [],
				missing: [],
				danglingAnchors: [],
				analyzedAt: '2026-11-09T00:00:00.000Z',
			},
		};
		await scaffold( { profile, targetDir: target, template: 'blog' } );

		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) );
		expect( manifest.shape ).toBe( 'one-pager' );
		expect( manifest.navAnchors ).toEqual( [ 'about', 'contact' ] );
	} );

	it( 'defaults to multi-page with no anchors when the profile says nothing', async () => {
		const root = await tempDir();
		const target = path.join( root, 'shape-default' );
		await scaffold( { profile: PROFILE, targetDir: target, template: 'blog' } );

		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) );
		expect( manifest.shape ).toBe( 'multi-page' );
		expect( manifest.navAnchors ).toEqual( [] );
	} );
} );

describe( 'scaffold — extra (CPT) collections get routes', () => {
	const withPortfolio = (): SiteProfile => ( {
		...PROFILE,
		collections: [
			...PROFILE.collections,
			{ ...PROFILE.collections[ 0 ], slug: 'portfolio', restBase: 'wp/v2/portfolio' },
		],
	} );

	it( 'generates a listing and an entry route for a non-core collection', async () => {
		const root = await tempDir();
		const target = path.join( root, 'cpt' );
		await scaffold( { profile: withPortfolio(), targetDir: target, template: 'blog' } );

		const index = await readFile( path.join( target, 'src', 'pages', 'portfolio', 'index.astro' ), 'utf8' );
		expect( index ).toContain( "import CollectionIndex from '../../components/CollectionIndex.astro'" );
		expect( index ).toContain( 'collection={"portfolio"}' );
		expect( index ).toContain( 'title={"Portfolio"}' );

		const entry = await readFile( path.join( target, 'src', 'pages', 'portfolio', '[...parts].astro' ), 'utf8' );
		expect( entry ).toContain( "import EntryView from '../../components/EntryView.astro'" );
		expect( entry ).toContain( 'getStaticPaths' );
		expect( entry ).toContain( 'basePath={"/portfolio"}' );
	} );

	it( 'does not generate routes for the core collections', async () => {
		const root = await tempDir();
		const target = path.join( root, 'core' );
		await scaffold( { profile: PROFILE, targetDir: target, template: 'blog' } );
		await expect( stat( path.join( target, 'src', 'pages', 'pages' ) ) ).rejects.toThrow();
	} );

	it( 'title-cases a hyphenated collection slug', () => {
		expect( collectionTitle( 'case-studies' ) ).toBe( 'Case Studies' );
		expect( collectionTitle( 'portfolio' ) ).toBe( 'Portfolio' );
	} );
} );

describe( 'scaffold — form delivery mode (direct vs bridge)', () => {
	const directProfile = ( mail = true ): SiteProfile => ( {
		...PROFILE,
		deploy: { runtime: 'managed' } as SiteProfile[ 'deploy' ],
		forms: {
			delivery: 'direct',
			...( mail ? { mail: { provider: 'brevo', from: 'forms@mail.example.com', to: 'hello@example.com' } } : {} ),
		},
	} );

	it( 'refuses direct delivery outside the managed runtime', async () => {
		const root = await tempDir();
		const target = path.join( root, 'direct-static' );
		await expect(
			scaffold( { profile: { ...PROFILE, forms: { delivery: 'direct', mail: { provider: 'brevo', from: 'a@b.c', to: 'd@e.f' } } }, targetDir: target, template: 'blog' } )
		).rejects.toThrow( /requires deploy\.runtime/ );
	} );

	it( 'refuses direct delivery without the mail block', async () => {
		const root = await tempDir();
		const target = path.join( root, 'direct-nomail' );
		await expect(
			scaffold( { profile: directProfile( false ), targetDir: target, template: 'blog' } )
		).rejects.toThrow( /forms\.mail/ );
	} );

	it( 'refuses a Turnstile site key that is a placeholder or a bad paste', async () => {
		for ( const siteKey of [ 'REPLACE_ME', '0x4AAAAAAGCKYhse', 'paste-here' ] ) {
			const root = await tempDir();
			const target = path.join( root, `turnstile-bad-${ siteKey.length }` );
			await expect(
				scaffold( {
					profile: {
						...PROFILE,
						deploy: { runtime: 'managed' } as SiteProfile[ 'deploy' ],
						forms: {
							delivery: 'direct',
							mail: { provider: 'brevo', from: 'a@b.c', to: 'd@e.f' },
							turnstile: { siteKey },
						},
					},
					targetDir: target,
					template: 'blog',
				} )
			).rejects.toThrow( /not a Turnstile site key/ );
		}
	} );

	it( 'accepts a real and a documented test Turnstile site key', async () => {
		for ( const siteKey of [ '0x4AAAAAAGCKYhseWgY5Z15-', '1x00000000000000000000AA' ] ) {
			const root = await tempDir();
			const target = path.join( root, `turnstile-ok-${ siteKey.slice( 0, 2 ) }` );
			await scaffold( {
				profile: {
					...PROFILE,
					deploy: { runtime: 'managed' } as SiteProfile[ 'deploy' ],
					forms: {
						delivery: 'direct',
						mail: { provider: 'brevo', from: 'a@b.c', to: 'd@e.f' },
						turnstile: { siteKey, action: 'nvoos_forge_form', onProviderError: 'allow' },
					},
				},
				targetDir: target,
				template: 'blog',
			} );

			const endpoint = await readFile( path.join( target, 'src', 'pages', 'api', 'forms', 'submit.ts' ), 'utf8' );
			expect( endpoint ).toContain( `const TURNSTILE_SITE_KEY: string = '${ siteKey }';` );

			// A key without a named secret is a form that verifies NOTHING (the
			// endpoint warns once and accepts), so the env example must say it.
			const env = await readFile( path.join( target, '.env.example' ), 'utf8' );
			expect( env ).toContain( 'TURNSTILE_SECRET=' );
			expect( env ).not.toMatch( /TURNSTILE_SECRET=\S+/ );
		}
	} );

	it( 'omits the Turnstile secret from the env example without a site key', async () => {
		const root = await tempDir();
		const target = path.join( root, 'turnstile-nokey' );
		await scaffold( { profile: directProfile(), targetDir: target, template: 'blog' } );

		const env = await readFile( path.join( target, '.env.example' ), 'utf8' );
		expect( env ).not.toContain( 'TURNSTILE_SECRET' );
	} );

	it( 'refuses a direct fallback outside the managed runtime', async () => {
		const root = await tempDir();
		const target = path.join( root, 'fallback-static' );
		await expect(
			scaffold( {
				profile: {
					...PROFILE,
					forms: {
						delivery: 'bridge',
						fallback: 'direct',
						mail: { provider: 'brevo', from: 'a@b.c', to: 'd@e.f' },
					},
				},
				targetDir: target,
				template: 'blog',
			} )
		).rejects.toThrow( /forms\.fallback: "direct" requires deploy\.runtime/ );
	} );

	it( 'refuses a direct fallback without the mail block', async () => {
		const root = await tempDir();
		const target = path.join( root, 'fallback-nomail' );
		await expect(
			scaffold( {
				profile: {
					...PROFILE,
					deploy: { runtime: 'managed' } as SiteProfile[ 'deploy' ],
					forms: { delivery: 'bridge', fallback: 'direct' },
				},
				targetDir: target,
				template: 'blog',
			} )
		).rejects.toThrow( /forms\.fallback: "direct" requires forms\.mail/ );
	} );

	it( 'emits the bridge route with the provider fallback when asked', async () => {
		const root = await tempDir();
		const target = path.join( root, 'fallback-ok' );
		await scaffold( {
			profile: {
				...PROFILE,
				deploy: { runtime: 'managed' } as SiteProfile[ 'deploy' ],
				forms: {
					delivery: 'bridge',
					fallback: 'direct',
					mail: { provider: 'brevo', from: 'a@b.c', to: 'd@e.f' },
				},
			},
			targetDir: target,
			template: 'blog',
		} );

		const endpoint = await readFile( path.join( target, 'src', 'pages', 'api', 'forms', 'submit.ts' ), 'utf8' );
		expect( endpoint ).toContain( 'proxyToWordPress' );
		expect( endpoint ).toContain( 'deliverDirect' );
		expect( endpoint ).toContain( 'submissionMessage' );
		// The shared payload contract travels with the project.
		await expect( stat( path.join( target, 'src', 'forge', 'forms.ts' ) ) ).resolves.toBeTruthy();
	} );

	it( 'leaves the bridge route alone without the opt-in', async () => {
		const root = await tempDir();
		const target = path.join( root, 'fallback-off' );
		await scaffold( {
			profile: {
				...PROFILE,
				deploy: { runtime: 'managed' } as SiteProfile[ 'deploy' ],
				forms: { delivery: 'bridge' },
			},
			targetDir: target,
			template: 'blog',
		} );

		const endpoint = await readFile( path.join( target, 'src', 'pages', 'api', 'forms', 'submit.ts' ), 'utf8' );
		expect( endpoint ).toContain( 'proxyToWordPress' );
		expect( endpoint ).not.toContain( 'deliverDirect' );
	} );

	it( 'emits the provider endpoint and records the mode', async () => {
		const root = await tempDir();
		const target = path.join( root, 'direct-ok' );
		await scaffold( { profile: directProfile(), targetDir: target, template: 'blog' } );

		const endpoint = await readFile( path.join( target, 'src', 'pages', 'api', 'forms', 'submit.ts' ), 'utf8' );
		expect( endpoint ).toContain( 'readMailConfig' );
		expect( endpoint ).toContain( 'honeypot' );
		expect( endpoint ).not.toContain( 'proxyToWordPress' );
		// The provider module is vendored next to the endpoint.
		await expect( stat( path.join( target, 'src', 'forge', 'mail.ts' ) ) ).resolves.toBeTruthy();

		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) );
		expect( manifest.forms.delivery ).toBe( 'direct' );
		// No secret ever reaches the manifest.
		expect( JSON.stringify( manifest ) ).not.toContain( 'API_KEY' );

		// Non-secret values are FILLED IN from the profile; only the provider key
		// stays blank (the profile is the source of truth, the host holds secrets).
		const env = await readFile( path.join( target, '.env.example' ), 'utf8' );
		expect( env ).toContain( 'MAIL_PROVIDER=brevo' );
		expect( env ).toContain( 'MAIL_FROM=forms@mail.example.com' );
		expect( env ).toContain( 'MAIL_TO=hello@example.com' );
		expect( env ).toContain( `NVOOS_TARGET_SITE=${ ( PROFILE.url ?? '' ).replace( /\/+$/, '' ) }` );
		expect( env ).toContain( 'BREVO_API_KEY=' );
		// A secret never appears with a value.
		expect( env ).not.toMatch( /BREVO_API_KEY=\S+/ );
	} );

	it( 'keeps the WordPress bridge as the default', async () => {
		const root = await tempDir();
		const target = path.join( root, 'bridge-default' );
		await scaffold( {
			profile: { ...PROFILE, deploy: { runtime: 'managed' } as SiteProfile[ 'deploy' ], forms: {} },
			targetDir: target,
			template: 'blog',
		} );

		const endpoint = await readFile( path.join( target, 'src', 'pages', 'api', 'forms', 'submit.ts' ), 'utf8' );
		expect( endpoint ).toContain( 'proxyToWordPress' );

		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) );
		expect( manifest.forms.delivery ).toBe( 'bridge' );
	} );
} );

describe( 'scaffold — media policy (Proposal 139/140)', () => {
	it( 'carries the media policy into the manifest and the env template', async () => {
		const root = await tempDir();
		const target = path.join( root, 'media-mode' );
		await scaffold( {
			profile: {
				...PROFILE,
				deploy: { runtime: 'managed' } as SiteProfile[ 'deploy' ],
				media: { localize: true, maxTotalMb: 1200, mode: 'local' },
			},
			targetDir: target,
			template: 'blog',
		} );

		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) );
		expect( manifest.media ).toEqual( { localize: true, maxTotalMb: 1200, mode: 'local' } );

		const env = await readFile( path.join( target, '.env.example' ), 'utf8' );
		expect( env ).toContain( 'NVOOS_FORGE_MEDIA_MODE=local' );
		expect( env ).toContain( 'NVOOS_FORGE_MEDIA_MAX_TOTAL_MB=1200' );
		expect( env ).toContain( 'NVOOS_FORGE_MEDIA_WEBP_QUALITY=' );
		expect( env ).toContain( 'NVOOS_FORGE_LOCALIZE_FONTS=' );
	} );
} );

describe( 'scaffold — content snapshot (fallback while the CMS lives)', () => {
	it( 'refuses a snapshot it cannot find', async () => {
		// A safety net that is silently absent is worse than none: fail at
		// scaffold time, not during an outage.
		const root = await tempDir();
		const target = path.join( root, 'snapshot-missing' );
		await expect(
			scaffold( {
				profile: { ...PROFILE, content: { snapshot: true } },
				targetDir: target,
				template: 'blog',
			} )
		).rejects.toThrow( /content\.snapshot: true needs a materialized snapshot/ );
	} );

	it( 'copies the snapshot and keeps the WP loader authoritative', async () => {
		const root = await tempDir();
		const snapshot = path.join( root, 'site.content' );
		await mkdir( path.join( snapshot, 'posts' ), { recursive: true } );
		await writeFile( path.join( snapshot, 'posts', 'from-snapshot.mdx' ), '---\ntitle: From the snapshot\nslug: from-snapshot\n---\n', 'utf8' );
		const target = path.join( root, 'snapshot-ok' );

		await scaffold( {
			profile: { ...PROFILE, content: { snapshot: true } },
			targetDir: target,
			template: 'blog',
			contentDir: snapshot,
		} );

		// The snapshot landed where the local glob reads it...
		await expect( stat( path.join( target, 'src', 'content', 'posts', 'from-snapshot.mdx' ) ) ).resolves.toBeTruthy();
		// ...the demo post is gone, so a snapshot-only site cannot leak it...
		await expect( stat( path.join( target, 'src', 'content', 'posts', 'hello-world.mdx' ) ) ).rejects.toThrow();
		// ...and WordPress still runs FIRST, with the local glob merged under it.
		const config = await readFile( path.join( target, 'src', 'content.config.ts' ), 'utf8' );
		expect( config ).toContain( 'createWpLoader' );
		expect( config ).toContain( "local: { pattern: '**/*.mdx', base: './src/content/posts' }" );
	} );
} );

describe( 'scaffold — materialized content (the CMS is gone)', () => {
	it( 'copies the snapshot and makes every collection local-only', async () => {
		const root = await tempDir();
		const snapshot = path.join( root, 'site.content' );
		await mkdir( path.join( snapshot, 'posts' ), { recursive: true } );
		await writeFile(
			path.join( snapshot, 'posts', 'application.mdx' ),
			'---\ntitle: Application\nslug: application\n---\n',
			'utf8'
		);
		await writeFile(
			path.join( snapshot, 'posts', 'application.html' ),
			'<section><p>Recovered</p></section>',
			'utf8'
		);
		const target = path.join( root, 'materialized' );

		await scaffold( {
			profile: { ...PROFILE, content: { source: 'materialized' } },
			targetDir: target,
			template: 'blog',
			contentDir: snapshot,
		} );

		await expect( stat( path.join( target, 'src', 'content', 'posts', 'application.html' ) ) ).resolves.toBeTruthy();

		// Every collection reads the snapshot and never fetches — posts keeps its
		// canonical glob, and the extra collection gets the same shape.
		const config = await readFile( path.join( target, 'src', 'content.config.ts' ), 'utf8' );
		expect( config ).toContain(
			"local: { pattern: '**/*.mdx', base: './src/content/posts' }, localOnly: true"
		);
		expect( config ).toContain(
			"local: { pattern: '**/*.mdx', base: './src/content/products' }, localOnly: true"
		);
		// A collection the snapshot does not carry is EMPTY, not fatal.
		expect( config ).toContain( 'optional: true' );

		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) );
		expect( manifest.contentSource ).toBe( 'materialized' );
	} );

	it( 'warns when a materialized profile has no snapshot to copy', async () => {
		const root = await tempDir();
		const result = await scaffold( {
			profile: { ...PROFILE, content: { source: 'materialized' } },
			targetDir: path.join( root, 'materialized-missing' ),
			template: 'blog',
		} );

		// The build would be empty, so the operator must hear it at scaffold time.
		expect( result.warnings.join( '\n' ) ).toContain( 'the site will build EMPTY' );
	} );

	it( 'leaves the managed BFF without a target CMS (no self-proxy)', async () => {
		const root = await tempDir();
		const target = path.join( root, 'materialized-managed' );
		await scaffold( {
			profile: {
				...PROFILE,
				content: { source: 'materialized' },
				deploy: { runtime: 'managed' } as SiteProfile[ 'deploy' ],
			},
			targetDir: target,
			template: 'blog',
		} );

		// The dead CMS must never become the BFF's upstream: pointing
		// NVOOS_TARGET_SITE at the public origin makes /api proxy to itself.
		const env = await readFile( path.join( target, '.env.example' ), 'utf8' );
		expect( env ).toContain( 'NVOOS_TARGET_SITE=\n' );
		expect( env ).not.toContain( 'NVOOS_TARGET_SITE=https://shop.example.com' );
	} );
} );

describe( 'scaffold — build policy (route conflicts)', () => {
	it( 'writes build.strictRoutes only when the profile asks for it', async () => {
		const root = await tempDir();
		const strict = path.join( root, 'strict' );
		await scaffold( {
			profile: { ...PROFILE, build: { strictRoutes: true } },
			targetDir: strict,
			template: 'blog',
		} );

		const manifest = JSON.parse( await readFile( path.join( strict, 'nvoos.json' ), 'utf8' ) );
		expect( manifest.build ).toEqual( { strictRoutes: true } );
		// The config is the consumer — a regression here silently downgrades the
		// policy back to Astro's `warn` default.
		const config = await readFile( path.join( strict, 'astro.config.mjs' ), 'utf8' );
		expect( config ).toContain( "manifest.build?.strictRoutes ? 'error' : 'warn'" );

		// Absent by default: an existing site must not start failing on a
		// pre-existing duplicate its CMS happens to publish.
		const plain = path.join( root, 'plain' );
		await scaffold( { profile: PROFILE, targetDir: plain, template: 'blog' } );
		const plainManifest = JSON.parse( await readFile( path.join( plain, 'nvoos.json' ), 'utf8' ) );
		expect( plainManifest.build ).toBeUndefined();
	} );
} );

describe( 'scaffold — incremental builds (Proposal 199)', () => {
	it( 'writes the cacheDir and experimental flag only when the profile asks', async () => {
		const root = await tempDir();
		const on = path.join( root, 'incremental' );
		await scaffold( {
			profile: { ...PROFILE, build: { incremental: true } },
			targetDir: on,
			template: 'blog',
		} );

		const manifest = JSON.parse( await readFile( path.join( on, 'nvoos.json' ), 'utf8' ) );
		expect( manifest.build ).toEqual( { incremental: true } );
		const config = await readFile( path.join( on, 'astro.config.mjs' ), 'utf8' );
		expect( config ).toContain( "cacheDir: './.astro-cache'" );
		expect( config ).toContain( 'experimental: { incrementalBuild: true }' );

		// Off by default: the config always carries the gated expression, but the
		// manifest has no build block, so `incrementalBuild` is false at runtime.
		const off = path.join( root, 'plain' );
		await scaffold( { profile: PROFILE, targetDir: off, template: 'blog' } );
		const offManifest = JSON.parse( await readFile( path.join( off, 'nvoos.json' ), 'utf8' ) );
		expect( offManifest.build ).toBeUndefined();
		const offConfig = await readFile( path.join( off, 'astro.config.mjs' ), 'utf8' );
		expect( offConfig ).toContain( 'manifest.build?.incremental === true' );
	} );
} );

describe( 'scaffold — media snapshot (the CMS-less outage net)', () => {
	it( 'refuses a media snapshot it cannot find', async () => {
		// Same promise as content.snapshot: a net that is silently absent is
		// worse than none.
		const root = await tempDir();
		await expect(
			scaffold( {
				profile: { ...PROFILE, media: { snapshot: true } },
				targetDir: path.join( root, 'media-missing' ),
				template: 'blog',
			} )
		).rejects.toThrow( /media\.snapshot: true needs a media snapshot/ );
	} );

	it( 'copies the snapshot into media-snapshot/ for the post-build localizer', async () => {
		const root = await tempDir();
		const snapshot = path.join( root, 'site.media' );
		await mkdir( path.join( snapshot, 'media' ), { recursive: true } );
		await writeFile( path.join( snapshot, 'media', 'abc-font.woff' ), 'font', 'utf8' );
		await writeFile(
			path.join( snapshot, 'manifest.json' ),
			JSON.stringify( { version: 1, entries: { 'https://cms.example.com/font.woff': { file: 'media/abc-font.woff' } } } ),
			'utf8'
		);
		const target = path.join( root, 'media-ok' );

		await scaffold( {
			profile: { ...PROFILE, media: { snapshot: true } },
			targetDir: target,
			template: 'blog',
			mediaDir: snapshot,
		} );

		await expect( stat( path.join( target, 'media-snapshot', 'media', 'abc-font.woff' ) ) ).resolves.toBeTruthy();
		const manifest = JSON.parse( await readFile( path.join( target, 'media-snapshot', 'manifest.json' ), 'utf8' ) );
		expect( manifest.entries[ 'https://cms.example.com/font.woff' ].file ).toBe( 'media/abc-font.woff' );
	} );
} );

// ---------------------------------------------------------------------------
// The band's CARD ink.
//
// `.ds-section .ds-card p { color: var(--forge-muted) }` exists because a band
// ink harvested from a DARK PANEL repainted a white card (virtuallysrilanka).
// It also breaks parity wherever the card sits on the surface the ink was
// measured against: eca.directory's benefit/update cards are the page's own
// surface and the source paints their copy `#747474`, while `muted` is
// Elementor's `#69727d` (ΔE00 6.4 on two bands, reported by `verify --colors`).
//
// The discriminator is the SURFACE, not contrast: reuse the measured ink for
// cards only when the band and the card paint the same paint.
// ---------------------------------------------------------------------------
describe( 'card ink — the band\'s own cards', () => {
	const cardProfile = ( section: Record< string, unknown > ): SiteProfile => ( {
		url: 'https://eca.example/',
		name: 'ECA',
		collections: [],
		pageBackground: '#ffffff',
		bandFacts: {
			aaa1111: { body: { color: 'rgb(116, 116, 116)' } },
			bbb2222: { body: { color: 'rgb(255, 255, 255)' } },
		},
		design: {
			mode: 'rebuild',
			source: { url: 'https://eca.example', analyzedAt: '2026-11-24T00:00:00.000Z' },
			concept: 'test',
			palette: { roles: {}, unassigned: [], confidence: {} },
			typography: { display: 'Epilogue', body: 'Inter', scalePx: [ 14, 16 ] },
			spacing: { scalePx: [ 8, 16 ] },
			radii: { valuesPx: [] },
			shadows: { count: 0 },
			components: {},
			modes: { dark: 'auto', contrast: 'auto' },
			adaptation: { keep: [], replace: [], remix: [], licensingNote: '', attribution: [] },
			sections: [ section as never ],
		},
	} );

	it( 'reuses the measured ink when the band and the card share a surface', () => {
		const profile = cardProfile( { id: 'aaa1111' } );
		expect( cardInkFor( profile.design!.sections![ 0 ], { body: { color: 'rgb(116, 116, 116)' } }, profile ) ).toBe(
			'rgb(116, 116, 116)'
		);
	} );

	it( 'leaves a card on a DARK band to the template (the ink came from the panel)', () => {
		// virtuallysrilanka: the band's copy was measured over its own dark panel,
		// and the rebuild paints a white card. That ink must not reach the card.
		const profile = cardProfile( { id: 'bbb2222', bgColor: '#101010' } );
		expect( cardInkFor( profile.design!.sections![ 0 ], { body: { color: 'rgb(255, 255, 255)' } }, profile ) ).toBeUndefined();
	} );

	it( 'emits nothing when the band measured no body ink', () => {
		const profile = cardProfile( { id: 'aaa1111' } );
		expect( cardInkFor( profile.design!.sections![ 0 ], { body: { size: '16px' } }, profile ) ).toBeUndefined();
	} );

	it( 'writes cardInk into sections.generated only for the same-surface band', () => {
		const flat = renderSectionsGenerated( cardProfile( { id: 'aaa1111' } ) );
		expect( flat ).toContain( "cardInk: 'rgb(116, 116, 116)'" );

		const dark = renderSectionsGenerated( cardProfile( { id: 'bbb2222', bgColor: '#101010' } ) );
		expect( dark ).not.toContain( 'cardInk:' );
	} );
} );

describe( 'scaffold — on-site commerce', () => {
	const COMMERCE_CONFIG = [
		"import { defineConfig } from 'astro/config';",
		"import mdx from '@astrojs/mdx';",
		'// FORGE:adapter-import',
		"import manifest from './nvoos.json';",
		'',
		'export default defineConfig({',
		'	site,',
		'	integrations: [mdx()],',
		'	// FORGE:render-config',
		'});',
	].join('\n');

	it( 'generates hand-off commerce globals by default', () => {
		const source = renderCommerceGenerated( { ...PROFILE, url: 'https://shop.example.com' } );
		expect( source ).toContain( 'mode: "handoff"' );
		expect( source ).toContain( 'https://shop.example.com/cart/' );
		expect( source ).toContain( 'https://shop.example.com/checkout/' );
		expect( source ).toContain( 'currency: "USD"' );
		expect( source ).toContain( 'supportUrl: "/contact/"' );
	} );

	it( 'generates on-site globals from the profile', () => {
		const source = renderCommerceGenerated( {
			...PROFILE,
			commerce: { onSite: true, currency: 'eur', supportUrl: '/help/' },
		} );
		expect( source ).toContain( 'mode: "on-site"' );
		expect( source ).toContain( 'cartUrl: "/cart/"' );
		expect( source ).toContain( 'checkoutUrl: "/checkout/"' );
		expect( source ).toContain( 'supportUrl: "/help/"' );
		expect( source ).toContain( 'currency: "EUR"' );
	} );

	it( 'adds react() to the config when commerce is on-site', () => {
		const rendered = renderAstroConfig( COMMERCE_CONFIG, 'ssr', true, true, false, true );
		expect( rendered ).toContain( "import react from '@astrojs/react';" );
		expect( rendered ).toContain( 'integrations: [mdx(), react()],' );

		const withMcp = renderAstroConfig( COMMERCE_CONFIG, 'ssr', true, true, true, true );
		expect( withMcp ).toContain( 'integrations: [mdx(), react(), siteMcpBuildIntegration()],' );
	} );

	it( 'refuses on-site commerce without the managed SSR tier', async () => {
		const root = await tempDir();
		await expect(
			scaffold( {
				profile: { ...PROFILE, commerce: { onSite: true } },
				targetDir: path.join( root, 'commerce-static' ),
				template: await createBuiltinTemplateFixture( root ),
				render: 'static',
			} )
		).rejects.toThrow( /render ssr/ );
	} );

	it( 'writes the globals and the on-site stack for a managed SSR product site', async () => {
		const root = await tempDir();
		const target = path.join( root, 'commerce' );
		await scaffold( {
			profile: {
				...PROFILE,
				url: 'https://shop.example.com',
				commerce: { onSite: true, currency: 'EUR', supportUrl: '/help/' },
				deploy: { runtime: 'managed' },
			},
			 targetDir: target,
			template: path.join( FORGE_ROOT, 'templates', 'blog' ),
			render: 'ssr',
		} );
		const globals = await readFile( path.join( target, 'src', 'lib', 'commerce.generated.ts' ), 'utf8' );
		expect( globals ).toContain( 'mode: "on-site"' );
		expect( globals ).toContain( 'currency: "EUR"' );
		await expect( stat( path.join( target, 'src', 'pages', 'cart', 'index.astro' ) ) ).resolves.toBeTruthy();
		await expect( stat( path.join( target, 'src', 'pages', 'checkout', 'index.astro' ) ) ).resolves.toBeTruthy();
		await expect( stat( path.join( target, 'src', 'styles', 'commerce.css' ) ) ).resolves.toBeTruthy();
		const pkg = JSON.parse( await readFile( path.join( target, 'package.json' ), 'utf8' ) );
		expect( pkg.dependencies[ '@astrojs/react' ] ).toBeTruthy();
		expect( pkg.dependencies[ '@stripe/stripe-js' ] ).toBeTruthy();
	} );
} );

describe( 'scaffold — section landings (Proposal 223 §8b.10)', () => {
	it( 'emits the section block when declared and keeps the section route', async () => {
		const target = await tempDir();
		await scaffold( {
			profile: { ...PROFILE, sections: [ { slug: 'recipes', category: 'cooking', title: 'Recipes', description: 'Good food.' } ] },
			targetDir: target,
			template: path.join( FORGE_ROOT, 'templates', 'blog' ),
		} );
		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) );
		expect( manifest.sections ).toEqual( [ { slug: 'recipes', category: 'cooking', title: 'Recipes', description: 'Good food.' } ] );
		await expect( stat( path.join( target, 'src', 'pages', 'section', '[section].astro' ) ) ).resolves.toBeTruthy();
	} );

	it( 'prunes the section route when the profile declares none (byte-identical manifest)', async () => {
		const target = await tempDir();
		await scaffold( { profile: PROFILE, targetDir: target, template: path.join( FORGE_ROOT, 'templates', 'blog' ) } );
		const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) );
		expect( manifest.sections ).toBeUndefined();
		await expect( stat( path.join( target, 'src', 'pages', 'section' ) ) ).rejects.toThrow();
	} );

	it( 'refuses a reserved section landing slug', async () => {
		const target = await tempDir();
		await expect(
			scaffold( {
				profile: { ...PROFILE, sections: [ { slug: 'search', category: 'cooking' } ] },
				targetDir: target,
				template: path.join( FORGE_ROOT, 'templates', 'blog' ),
			} )
		).rejects.toThrow( /reserved/ );
	} );
} );

describe( 'scaffold — the /latest archive index (Proposal 227 §A)', () => {
it( 'prunes the latest route + keeps /posts when the profile does not opt in', async () => {
	const target = await tempDir();
	await scaffold( { profile: PROFILE, targetDir: target, template: path.join( FORGE_ROOT, 'templates', 'blog' ) } );
	const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) );
	expect( manifest.routes?.latest ).toBeUndefined();
	await expect( stat( path.join( target, 'src', 'pages', 'latest' ) ) ).rejects.toThrow();
	await expect( stat( path.join( target, 'src', 'pages', 'posts', 'index.astro' ) ) ).resolves.toBeTruthy();
} );

it( 'emits the latest route + drops the old /posts index when opted in', async () => {
	const target = await tempDir();
	await scaffold( {
		profile: { ...PROFILE, routes: { posts: 'flat', latest: true } } as SiteProfile,
		targetDir: target,
		template: path.join( FORGE_ROOT, 'templates', 'blog' ),
	} );
	const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) );
	expect( manifest.routes ).toEqual( { posts: 'flat', latest: true } );
	await expect( stat( path.join( target, 'src', 'pages', 'latest', '[...parts].astro' ) ) ).resolves.toBeTruthy();
	await expect( stat( path.join( target, 'src', 'pages', 'posts', 'index.astro' ) ) ).rejects.toThrow();
} );
} );

describe( 'scaffold — designed home (Proposal 226 §1.2)', () => {
const HOME_FEED = {
	name: 'wire',
	url: 'https://feeds.example.com/news.json',
	ttl: 300,
	maxItems: 50,
	fields: [ 'id', 'title', 'category', 'publisher_name', 'image_url' ],
	imageHosts: [ 'cdn.example.com' ],
};

it( 'emits the home block when declared (cover/wire from a declared feed)', async () => {
	const target = await tempDir();
	await scaffold( {
		profile: {
			...PROFILE,
			deploy: { runtime: 'managed' } as SiteProfile[ 'deploy' ],
			feeds: [ HOME_FEED ],
			home: {
				layout: 'nugl-wire',
				cover: { source: 'feed', name: 'wire' },
				wire: { source: 'feed', name: 'wire' },
				archive: { source: 'posts', limit: 9, title: 'From the NUGL Archive' },
			},
		} as SiteProfile,
		targetDir: target,
		template: path.join( FORGE_ROOT, 'templates', 'blog' ),
		render: 'ssr',
	} );
	const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) );
	expect( manifest.home ).toEqual( {
		layout: 'nugl-wire',
		cover: { source: 'feed', name: 'wire' },
		wire: { source: 'feed', name: 'wire' },
		archive: { source: 'posts', limit: 9, title: 'From the NUGL Archive' },
	} );
} );

it( 'keeps the manifest byte-identical when no home block is declared', async () => {
	const target = await tempDir();
	await scaffold( { profile: PROFILE, targetDir: target, template: path.join( FORGE_ROOT, 'templates', 'blog' ) } );
	const manifest = JSON.parse( await readFile( path.join( target, 'nvoos.json' ), 'utf8' ) );
	expect( manifest.home ).toBeUndefined();
} );

it( 'refuses a feed band that references an undeclared feed', async () => {
	const target = await tempDir();
	await expect(
		scaffold( {
			profile: {
				...PROFILE,
				deploy: { runtime: 'managed' } as SiteProfile[ 'deploy' ],
				home: { layout: 'nugl-wire', cover: { source: 'feed', name: 'missing' } },
			} as SiteProfile,
			targetDir: target,
			template: path.join( FORGE_ROOT, 'templates', 'blog' ),
			render: 'ssr',
		} )
	).rejects.toThrow( /not a declared feed/ );
} );
} );
