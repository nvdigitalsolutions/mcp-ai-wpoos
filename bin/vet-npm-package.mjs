#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview External-source vetting gate for the Astro apps.
 *
 * Every npm package, GitHub repository, runtime CDN/script, font host or embed
 * provider proposed for `examples/nvoos-astro-forge` or
 * `examples/nvoos-astro-velocity` must pass this check BEFORE adoption. The
 * verdict is evidence-based: npm release cadence, dependency surface, install
 * scripts, maintainers, provenance attestations, licence, OSV advisories,
 * weekly downloads and GitHub repository health.
 *
 * Policy (enforced by `--strict` in CI):
 *   PASS    adopt freely; record the output in the PR.
 *   REVIEW  adopt only with an owner-approved reason recorded in the proposal
 *           (low adoption, single maintainer, unknown licence, slow cadence).
 *   FAIL    never adopt (advisory, deprecated, archived, copyleft in an MIT
 *           app, install scripts, unlicensed, abandoned > 24 months).
 *
 * Usage:
 *   node bin/vet-npm-package.mjs astro-icon astro-embed
 *   node bin/vet-npm-package.mjs --package-json examples/nvoos-astro-forge/templates/blog/package.json
 *   node bin/vet-npm-package.mjs --json astro-compress
 *   node bin/vet-npm-package.mjs --self-test
 *
 * Environment:
 *   GITHUB_TOKEN   optional; raises the GitHub API rate limit.
 *
 * Zero dependencies. Node >= 22 (global fetch).
 */

import { readFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';
import { parseArgs } from 'node:util';

/** Licences acceptable for a dependency of an MIT-distributed app. */
export const ALLOWED_LICENSES = new Set([
	'MIT',
	'ISC',
	'Apache-2.0',
	'BSD-2-Clause',
	'BSD-3-Clause',
	'0BSD',
	'CC0-1.0',
	'Unlicense',
	'MPL-2.0',
	'BlueOak-1.0.0',
]);

/** Copyleft / source-available licences that cannot ship inside the MIT apps. */
const FORBIDDEN_LICENSE_RE = /^(A?GPL-|LGPL-|SSPL-|BUSL-|CC-BY-NC|Commons-Clause|Elastic-2\.0)/i;

/** Age boundaries in days. */
const FAIL_LAST_PUBLISH_DAYS = 730;
const REVIEW_LAST_PUBLISH_DAYS = 365;
const REVIEW_REPO_PUSH_DAYS = 365;
const REVIEW_LOW_DOWNLOADS = 50_000;
const REVIEW_LOW_ADOPTION_DOWNLOADS = 100_000;

/**
 * Classify one package into a verdict. Pure — the self-test drives this with
 * fixtures, and the CLI feeds it live metadata.
 *
 * @param {object} p
 * @returns {{ level: 'pass'|'review'|'fail', reasons: string[] }}
 */
export function classifyPackage(p) {
	const fail = [];
	const review = [];

	if (p.deprecated) {
		fail.push('npm package is deprecated');
	}
	if (p.vulnerabilities?.length) {
		fail.push(`OSV advisory: ${p.vulnerabilities.map((v) => v.id).join(', ')}`);
	}
	if (p.repo?.archived) {
		fail.push('GitHub repository is archived');
	}
	if (p.installScripts?.length) {
		fail.push(`install script present (${p.installScripts.join(', ')}) — supply-chain surface`);
	}
	if (!p.license) {
		fail.push('no declared licence');
	} else if (FORBIDDEN_LICENSE_RE.test(p.license)) {
		fail.push(`licence ${p.license} is incompatible with the MIT app`);
	} else if (!ALLOWED_LICENSES.has(p.license)) {
		review.push(`licence ${p.license} needs a manual compatibility check`);
	}
	if (p.lastPublishDays !== null && p.lastPublishDays > FAIL_LAST_PUBLISH_DAYS) {
		fail.push(`last npm publish ${p.lastPublishDays}d ago (> ${FAIL_LAST_PUBLISH_DAYS})`);
	}
	if (p.repo?.exists === false) {
		review.push('no public repository to inspect');
	} else if (p.repo?.pushedDays !== null && p.repo.pushedDays > REVIEW_REPO_PUSH_DAYS) {
		fail.push(`repository idle ${p.repo.pushedDays}d (> ${REVIEW_REPO_PUSH_DAYS} days)`);
	}

	if (p.lastPublishDays !== null && p.lastPublishDays > REVIEW_LAST_PUBLISH_DAYS) {
		review.push(`slow npm cadence (last publish ${p.lastPublishDays}d ago)`);
	}
	const maintainers = p.maintainers ?? 0;
	const downloads = p.downloads ?? 0;
	if (maintainers <= 1 && downloads < REVIEW_LOW_DOWNLOADS) {
		review.push(`bus factor: ${maintainers} maintainer(s), ${downloads ?? '?'} downloads/wk`);
	}
	if (p.attestations === false) {
		review.push('no npm provenance attestation');
	}
	if (p.downloads !== null && p.downloads < REVIEW_LOW_DOWNLOADS) {
		review.push(`low adoption (${p.downloads} downloads/wk)`);
	}
	if (
		p.versionsLastYear !== null &&
		p.versionsLastYear < 2 &&
		downloads < REVIEW_LOW_ADOPTION_DOWNLOADS
	) {
		review.push(`low release cadence (${p.versionsLastYear} version(s) in 12 months)`);
	}

	if (fail.length) {
		return { level: 'fail', reasons: fail.concat(review) };
	}
	if (review.length) {
		return { level: 'review', reasons: review };
	}
	return { level: 'pass', reasons: [] };
}

/** Resolve a packument repository field to { owner, repo, url }. */
export function parseRepository(repository) {
	const raw =
		typeof repository === 'string'
			? repository
			: repository && typeof repository.url === 'string'
				? repository.url
				: '';
	const cleaned = raw
		.replace(/^git\+/, '')
		.replace(/^git:\/\//, 'https://')
		.replace(/\.git$/, '');
	const match = cleaned.match(/github\.com[:/]+([^/]+)\/([^/#?]+)/i);
	if (!match) {
		return null;
	}
	return {
		owner: match[1],
		repo: match[2],
		url: `https://github.com/${match[1]}/${match[2]}`,
	};
}

async function fetchJson(url, options = {}, timeoutMs = 15_000) {
	const controller = new AbortController();
	const timer = setTimeout(() => controller.abort(), timeoutMs);
	try {
		const response = await fetch(url, { ...options, signal: controller.signal });
		if (!response.ok) {
			const error = new Error(`HTTP ${response.status}`);
			error.status = response.status;
			throw error;
		}
		return await response.json();
	} finally {
		clearTimeout(timer);
	}
}

async function loadNpm(name) {
	const packument = await fetchJson(`https://registry.npmjs.org/${name.replace('/', '%2f')}`);
	const version = packument['dist-tags']?.latest;
	const manifest = packument.versions?.[version] ?? {};
	const times = packument.time ?? {};
	const now = Date.now();
	const daysAgo = (value) =>
		typeof value === 'string' ? Math.round((now - Date.parse(value)) / 86_400_000) : null;
	const versionsLastYear = Object.entries(times).filter(
		([key, value]) =>
			key !== 'created' &&
			key !== 'modified' &&
			typeof value === 'string' &&
			now - Date.parse(value) < 365 * 86_400_000
	).length;
	return {
		name,
		version,
		license: manifest.license ?? packument.license,
		repository: manifest.repository ?? packument.repository,
		lastPublishDays: daysAgo(times[version]),
		versionsLastYear,
		maintainers: (packument.maintainers ?? []).length,
		attestations: Boolean(manifest.dist?.attestations),
		deprecated: Boolean(manifest.deprecated),
		installScripts: Object.keys(manifest.scripts ?? {}).filter((key) =>
			/^(pre|post)?install$/.test(key)
		),
		dependencyCount: Object.keys(manifest.dependencies ?? {}).length,
	};
}

async function loadDownloads(name) {
	try {
		const json = await fetchJson(`https://api.npmjs.org/downloads/point/last-week/${name}`);
		return typeof json.downloads === 'number' ? json.downloads : null;
	} catch {
		return null;
	}
}

async function loadOsv(name, version) {
	try {
		const body = version
			? { package: { name, ecosystem: 'npm' }, version }
			: { package: { name, ecosystem: 'npm' } };
		const json = await fetchJson('https://api.osv.dev/v1/query', {
			method: 'POST',
			headers: { 'content-type': 'application/json' },
			body: JSON.stringify(body),
		});
		return (json.vulns ?? []).map((vuln) => ({
			id: vuln.id,
			summary: vuln.summary ?? '',
		}));
	} catch {
		return [];
	}
}

async function loadGithub(repository) {
	const parsed = parseRepository(repository);
	if (!parsed) {
		return { exists: false };
	}
	const headers = { accept: 'application/vnd.github+json' };
	if (process.env.GITHUB_TOKEN) {
		headers.authorization = `Bearer ${process.env.GITHUB_TOKEN}`;
	}
	try {
		const json = await fetchJson(`https://api.github.com/repos/${parsed.owner}/${parsed.repo}`, {
			headers,
		});
		return {
			exists: true,
			url: parsed.url,
			stars: json.stargazers_count,
			archived: Boolean(json.archived),
			openIssues: json.open_issues_count,
			pushedDays: json.pushed_at
				? Math.round((Date.now() - Date.parse(json.pushed_at)) / 86_400_000)
				: null,
			license: json.license?.spdx_id ?? null,
		};
	} catch (error) {
		if (error.status === 404) {
			return { exists: false };
		}
		// Rate limit / network: report honestly instead of failing the package.
		return { exists: null, error: String(error.message ?? error) };
	}
}

/** Gather live evidence for one package. */
export async function inspectPackage(name, { github = true } = {}) {
	const npm = await loadNpm(name);
	const [downloads, vulnerabilities, repo] = await Promise.all([
		loadDownloads(name),
		loadOsv(name, npm.version),
		github ? loadGithub(npm.repository) : Promise.resolve({ exists: null }),
	]);
	const evidence = { ...npm, downloads, vulnerabilities, repo };
	return { ...evidence, ...classifyPackage(evidence) };
}

function formatRow(result) {
	const label = result.level.toUpperCase().padEnd(6);
	const age = result.lastPublishDays === null ? '?' : `${result.lastPublishDays}d`;
	const downloads = result.downloads === null ? '?' : `${result.downloads}/wk`;
	const licence = result.license ?? '?';
	const repo = result.repo?.stars !== undefined ? `${result.repo.stars}★` : 'no repo';
	const line = `${label} ${result.name}@${result.version}  [npm ${age}, ${downloads}, ${licence}, ${repo}, deps ${result.dependencyCount}]`;
	return result.reasons.length ? `${line}\n       - ${result.reasons.join('\n       - ')}` : line;
}

const SELF_TEST_FIXTURES = [
	{
		name: 'healthy',
		input: {
			license: 'MIT',
			lastPublishDays: 30,
			versionsLastYear: 12,
			maintainers: 2,
			attestations: true,
			deprecated: false,
			installScripts: [],
			vulnerabilities: [],
			downloads: 500_000,
			repo: { exists: true, archived: false, pushedDays: 10 },
		},
		level: 'pass',
	},
	{
		name: 'advisory',
		input: {
			license: 'MIT',
			lastPublishDays: 30,
			versionsLastYear: 12,
			maintainers: 2,
			attestations: true,
			vulnerabilities: [{ id: 'GHSA-test' }],
			downloads: 500_000,
			repo: { exists: true, archived: false, pushedDays: 10 },
		},
		level: 'fail',
	},
	{
		name: 'deprecated',
		input: {
			license: 'MIT',
			lastPublishDays: 30,
			versionsLastYear: 12,
			maintainers: 2,
			attestations: true,
			deprecated: true,
			downloads: 500_000,
			repo: { exists: true, archived: false, pushedDays: 10 },
		},
		level: 'fail',
	},
	{
		name: 'install-script',
		input: {
			license: 'MIT',
			lastPublishDays: 30,
			versionsLastYear: 12,
			maintainers: 2,
			attestations: true,
			installScripts: ['postinstall'],
			downloads: 500_000,
			repo: { exists: true, archived: false, pushedDays: 10 },
		},
		level: 'fail',
	},
	{
		name: 'archived',
		input: {
			license: 'MIT',
			lastPublishDays: 30,
			versionsLastYear: 12,
			maintainers: 2,
			attestations: true,
			downloads: 500_000,
			repo: { exists: true, archived: true, pushedDays: 10 },
		},
		level: 'fail',
	},
	{
		name: 'abandoned',
		input: {
			license: 'MIT',
			lastPublishDays: 800,
			versionsLastYear: 0,
			maintainers: 1,
			attestations: false,
			downloads: 1000,
			repo: { exists: true, archived: false, pushedDays: 800 },
		},
		level: 'fail',
	},
	{
		name: 'copyleft',
		input: {
			license: 'GPL-3.0-only',
			lastPublishDays: 30,
			versionsLastYear: 12,
			maintainers: 2,
			attestations: true,
			downloads: 500_000,
			repo: { exists: true, archived: false, pushedDays: 10 },
		},
		level: 'fail',
	},
	{
		name: 'single-maintainer',
		input: {
			license: 'MIT',
			lastPublishDays: 30,
			versionsLastYear: 12,
			maintainers: 1,
			attestations: true,
			downloads: 1000,
			repo: { exists: true, archived: false, pushedDays: 10 },
		},
		level: 'review',
	},
	{
		name: 'slow-cadence',
		input: {
			license: 'MIT',
			lastPublishDays: 400,
			versionsLastYear: 1,
			maintainers: 3,
			attestations: true,
			downloads: 500_000,
			repo: { exists: true, archived: false, pushedDays: 10 },
		},
		level: 'review',
	},
	{
		name: 'unknown-licence',
		input: {
			license: 'SEE LICENSE IN LICENSE',
			lastPublishDays: 30,
			versionsLastYear: 12,
			maintainers: 3,
			attestations: true,
			downloads: 500_000,
			repo: { exists: true, archived: false, pushedDays: 10 },
		},
		level: 'review',
	},
];

function runSelfTest() {
	let failures = 0;
	for (const fixture of SELF_TEST_FIXTURES) {
		const result = classifyPackage(fixture.input);
		if (result.level !== fixture.level) {
			failures += 1;
			console.error(
				`FAIL self-test ${fixture.name}: expected ${fixture.level}, got ${result.level} (${result.reasons.join('; ')})`
			);
		}
	}
	if (failures) {
		console.error(`self-test: ${failures}/${SELF_TEST_FIXTURES.length} fixtures failed`);
		process.exit(1);
	}
	console.log(`self-test OK (${SELF_TEST_FIXTURES.length} fixtures)`);
}

function readPackageJson(file) {
	const manifest = JSON.parse(readFileSync(file, 'utf8'));
	const declared = { ...(manifest.dependencies ?? {}), ...(manifest.devDependencies ?? {}) };
	return Object.keys(declared).filter(
		(name) => !/^(file:|link:|workspace:|\.|\/)/.test(declared[name])
	);
}

async function main() {
	const { values, positionals } = parseArgs({
		allowPositionals: true,
		options: {
			json: { type: 'boolean', default: false },
			strict: { type: 'boolean', default: false },
			'self-test': { type: 'boolean', default: false },
			'package-json': { type: 'string' },
			'no-github': { type: 'boolean', default: false },
			help: { type: 'boolean', default: false },
		},
	});

	if (values.help) {
		console.log(
			'Usage: node bin/vet-npm-package.mjs [--json] [--strict] [--no-github] [--package-json <path>] <pkg...>'
		);
		return;
	}
	if (values['self-test']) {
		runSelfTest();
		return;
	}

	let names = positionals;
	if (values['package-json']) {
		names = names.concat(readPackageJson(values['package-json']));
	}
	names = [...new Set(names)];
	if (!names.length) {
		console.error('No packages given. Pass names or --package-json <path> (or --self-test).');
		process.exit(2);
	}

	const results = [];
	for (const name of names) {
		try {
			results.push(await inspectPackage(name, { github: !values['no-github'] }));
		} catch (error) {
			results.push({
				name,
				version: '?',
				level: 'fail',
				reasons: [`could not inspect: ${String(error.message ?? error)}`],
				lastPublishDays: null,
				downloads: null,
				license: null,
				repo: null,
				dependencyCount: 0,
			});
		}
	}

	if (values.json) {
		console.log(JSON.stringify(results, null, 2));
	} else {
		for (const result of results) {
			console.log(formatRow(result));
		}
	}

	const failed = results.filter((r) => r.level === 'fail');
	const review = results.filter((r) => r.level === 'review');
	if (failed.length) {
		process.exitCode = 1;
	} else if (values.strict && review.length) {
		process.exitCode = 2;
	}
}

const isDirectRun =
	process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href;
if (isDirectRun) {
	main().catch((error) => {
		console.error(error);
		process.exit(1);
	});
}
