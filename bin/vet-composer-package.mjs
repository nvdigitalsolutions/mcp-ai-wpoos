#!/usr/bin/env node
// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview External-source vetting gate for Composer packages.
 *
 * The PHP sibling of `bin/vet-npm-package.mjs` (Proposal 181 §6 item 8,
 * Proposal 186 W5). Every Composer package proposed for the plugin, a Pro
 * toolkit or the Laravel runtime must pass this check BEFORE adoption. The
 * verdict is evidence-based: Packagist release cadence, licence, abandoned
 * flag, install-time surface (composer plugins), security advisories,
 * maintainer count, monthly downloads and GitHub repository health.
 *
 * Policy (enforced by `--strict` in CI):
 *   PASS    adopt freely; record the output in the PR.
 *   REVIEW  adopt only with an owner-approved reason recorded in the proposal
 *           (low adoption, single maintainer, unknown licence, slow cadence).
 *   FAIL    never adopt (advisory, abandoned, archived, copyleft in an MIT
 *           component, unlicensed, no release in > 24 months).
 *
 * Usage:
 *   node bin/vet-composer-package.mjs guzzlehttp/guzzle
 *   node bin/vet-composer-package.mjs --composer-json composer.json
 *   node bin/vet-composer-package.mjs --json phpunit/phpunit
 *   node bin/vet-composer-package.mjs --self-test
 *
 * Environment:
 *   GITHUB_TOKEN   optional; raises the GitHub API rate limit.
 *
 * Zero dependencies. Node >= 22 (global fetch).
 */

import { readFileSync } from 'node:fs';
import { parseArgs } from 'node:util';

/** Licences acceptable for a dependency of an MIT component. */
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

/** Copyleft / source-available licences that cannot ship inside an MIT component. */
const FORBIDDEN_LICENSE_RE = /^(A?GPL-|LGPL-|SSPL-|BUSL-|CC-BY-NC|Commons-Clause|Elastic-2\.0)/i;

/** Age boundaries in days. */
const FAIL_LAST_RELEASE_DAYS = 730;
const REVIEW_LAST_RELEASE_DAYS = 365;
const REVIEW_REPO_PUSH_DAYS = 365;

/** Packagist publishes monthly downloads; 200k/mo ~= the npm gate's 50k/wk. */
const REVIEW_LOW_DOWNLOADS = 200_000;
const REVIEW_LOW_ADOPTION_DOWNLOADS = 400_000;

/**
 * Classify one package into a verdict. Pure — the self-test drives this with
 * fixtures, and the CLI feeds it live metadata.
 *
 * @param {object} p
 * @returns {{ level: 'pass'|'review'|'fail', reasons: string[] }}
 */
export function classifyComposerPackage(p) {
	const fail = [];
	const review = [];

	if (p.abandoned) {
		fail.push(
			typeof p.abandoned === 'string'
				? `package is abandoned (suggested replacement: ${p.abandoned})`
				: 'package is abandoned on Packagist'
		);
	}
	if (p.vulnerabilities?.length) {
		fail.push(
			`security advisory: ${p.vulnerabilities
				.map((v) => v.advisoryId ?? v.cve ?? 'unknown')
				.join(', ')}`
		);
	}
	if (p.advisoryUnknown?.length) {
		review.push(
			`${p.advisoryUnknown.length} advisory range(s) could not be evaluated against the resolved version`
		);
	}
	if (p.repo?.archived) {
		fail.push('GitHub repository is archived');
	}
	// A Composer plugin runs arbitrary code inside the install process; a
	// library's `scripts` block does not (Composer ignores dependency scripts).
	if (p.type && /composer-(plugin|installer)/i.test(p.type)) {
		review.push(`install-time code (type ${p.type})`);
	}
	if (!p.license) {
		fail.push('no declared licence');
	} else if (FORBIDDEN_LICENSE_RE.test(p.license)) {
		fail.push(`licence ${p.license} is incompatible with an MIT component`);
	} else if (!ALLOWED_LICENSES.has(p.license)) {
		review.push(`licence ${p.license} needs a manual compatibility check`);
	}
	if (p.lastReleaseDays !== null && p.lastReleaseDays > FAIL_LAST_RELEASE_DAYS) {
		fail.push(
			`last release ${p.lastReleaseDays}d ago (> ${FAIL_LAST_RELEASE_DAYS})`
		);
	}
	if (p.repo?.exists === false) {
		review.push('no public repository to inspect');
	} else if (p.repo?.pushedDays !== null && p.repo.pushedDays > REVIEW_REPO_PUSH_DAYS) {
		fail.push(`repository idle ${p.repo.pushedDays}d (> ${REVIEW_REPO_PUSH_DAYS} days)`);
	}

	if (p.lastReleaseDays !== null && p.lastReleaseDays > REVIEW_LAST_RELEASE_DAYS) {
		review.push(`slow release cadence (last release ${p.lastReleaseDays}d ago)`);
	}
	const maintainers = p.maintainers ?? 0;
	const downloads = p.downloads ?? 0;
	if (maintainers <= 1 && downloads < REVIEW_LOW_DOWNLOADS) {
		review.push(`bus factor: ${maintainers} maintainer(s), ${downloads} downloads/mo`);
	}
	if (p.downloads !== null && p.downloads < REVIEW_LOW_DOWNLOADS) {
		review.push(`low adoption (${p.downloads} downloads/mo)`);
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

/** Composer's canonical vendor/package shape. */
export function isVendorPackage(name) {
	return /^[a-z0-9]([_.-]?[a-z0-9]+)*\/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$/.test(name);
}

/** Resolve a Composer repository/source field to { owner, repo, url }. */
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

/** Whole days since an ISO timestamp, or null when absent/invalid. */
export function daysSince(iso) {
	if (typeof iso !== 'string' || iso.trim() === '') {
		return null;
	}
	const time = Date.parse(iso);
	if (Number.isNaN(time)) {
		return null;
	}
	return Math.max(0, Math.floor((Date.now() - time) / 86_400_000));
}

/** Parse a numeric version into [major, minor, patch, build]. */
export function parseVersion(value) {
	const match = String(value ?? '')
		.trim()
		.replace(/^v/i, '')
		.match(/^(\d+)(?:\.(\d+))?(?:\.(\d+))?(?:\.(\d+))?/);
	if (!match) {
		return null;
	}
	return [Number(match[1]), Number(match[2] ?? 0), Number(match[3] ?? 0), Number(match[4] ?? 0)];
}

function compareVersions(a, b) {
	for (let index = 0; index < 4; index += 1) {
		if (a[index] !== b[index]) {
			return a[index] < b[index] ? -1 : 1;
		}
	}
	return 0;
}

function bump(values, index) {
	const next = [...values];
	next[index] += 1;
	for (let rest = index + 1; rest < next.length; rest += 1) {
		next[rest] = 0;
	}
	return next;
}

/**
 * Expand one Composer constraint token into [operator, version] pairs.
 * Returns null for a token this parser does not understand, so the caller can
 * report REVIEW instead of guessing.
 */
function expandConstraint(token) {
	const raw = token.trim().replace(/^\(|\)$/g, '');
	if (raw === '' || raw === '*') {
		return [];
	}

	if (raw.startsWith('^')) {
		const base = parseVersion(raw.slice(1));
		if (!base) return null;
		return [['>=', base], ['<', bump(base, 0)]];
	}
	if (raw.startsWith('~')) {
		const text = raw.slice(1);
		const base = parseVersion(text);
		if (!base) return null;
		// ~1.2.3 -> <1.3.0; ~1.2 -> <2.0.0
		const segments = text.split('.').length;
		return [['>=', base], ['<', bump(base, segments >= 3 ? 1 : 0)]];
	}
	if (/\.\*$/.test(raw)) {
		const base = parseVersion(raw.replace(/\.\*$/, ''));
		if (!base) return null;
		const segments = raw.replace(/\.\*$/, '').split('.').length;
		return [['>=', base], ['<', bump(base, segments >= 2 ? 1 : 0)]];
	}

	const match = raw.match(/^(>=|<=|!=|==|>|<|=)?\s*(.+)$/);
	if (!match) {
		return null;
	}
	const operator = match[1] === '==' ? '=' : match[1] ?? '=';
	const version = parseVersion(match[2]);
	if (!version) {
		return null;
	}
	return [[operator, version]];
}

function satisfiesAll(version, tokens) {
	for (const token of tokens) {
		const pairs = expandConstraint(token);
		if (pairs === null) {
			return null;
		}
		for (const [operator, target] of pairs) {
			const delta = compareVersions(version, target);
			switch (operator) {
				case '>=':
					if (delta < 0) return false;
					break;
				case '>':
					if (delta <= 0) return false;
					break;
				case '<=':
					if (delta > 0) return false;
					break;
				case '<':
					if (delta >= 0) return false;
					break;
				case '!=':
					if (delta === 0) return false;
					break;
				case '=':
					if (delta !== 0) return false;
					break;
				default:
					return null;
			}
		}
	}
	return true;
}

/**
 * Whether a resolved version satisfies a Composer constraint.
 * `null` means the constraint could not be evaluated.
 */
export function versionSatisfies(version, constraint) {
	const resolved = parseVersion(version);
	if (!resolved) {
		return null;
	}
	const alternatives = String(constraint ?? '')
		.split(/\|\|?/)
		.map((part) => part.trim())
		.filter(Boolean);
	if (alternatives.length === 0) {
		return null;
	}
	let unknown = false;
	for (const alternative of alternatives) {
		const tokens = alternative.split(/[\s,]+/).filter(Boolean);
		const verdict = satisfiesAll(resolved, tokens);
		if (verdict === true) {
			return true;
		}
		if (verdict === null) {
			unknown = true;
		}
	}
	return unknown ? null : false;
}

/**
 * Split Packagist advisories into those that affect the resolved version and
 * those whose range could not be evaluated. Historical advisories (fixed in a
 * later release) must not fail a current package.
 */
export function classifyAdvisories(advisories, version) {
	const blocking = [];
	const unknown = [];
	for (const advisory of Array.isArray(advisories) ? advisories : []) {
		const verdict = versionSatisfies(version, advisory?.affectedVersions ?? '');
		if (verdict === true) {
			blocking.push(advisory);
		} else if (verdict === null) {
			unknown.push(advisory);
		}
	}
	return { blocking, unknown };
}

async function fetchJson(url, { token } = {}) {
	const headers = {
		accept: 'application/json',
		'user-agent': 'nvoos-vet-composer-package/1.0',
	};
	if (token) {
		headers.authorization = `Bearer ${token}`;
	}
	const response = await fetch(url, { headers });
	if (!response.ok) {
		const error = new Error(`${response.status} ${response.statusText} for ${url}`);
		error.status = response.status;
		throw error;
	}
	return response.json();
}

/** Collect the live evidence for one package. */
export async function inspectPackage(name, options = {}) {
	if (!isVendorPackage(name)) {
		throw new Error(`Not a Composer package name: ${name}`);
	}
	const token = process.env.GITHUB_TOKEN;

	const [p2, packagist, advisoryDoc] = await Promise.all([
		fetchJson(`https://repo.packagist.org/p2/${name}.json`, { token }),
		fetchJson(`https://packagist.org/packages/${name}.json`, { token }),
		fetchJson(
			`https://packagist.org/api/security-advisories/?packages[]=${encodeURIComponent(name)}`,
			{ token }
		).catch(() => ({ advisories: {} })),
	]);

	const versions = Array.isArray(p2?.packages?.[name]) ? p2.packages[name] : [];
	if (versions.length === 0) {
		throw new Error(`Packagist returned no versions for ${name}`);
	}
	const stable = versions.filter((version) => !/^dev-/.test(String(version.version ?? '')));
	const latest = stable[0] ?? versions[0];
	const meta = packagist?.package ?? {};

	const licenseValue = Array.isArray(latest.license)
		? latest.license[0]
		: latest.license ?? (Array.isArray(meta.license) ? meta.license[0] : meta.license);

	const advisories = advisoryDoc?.advisories?.[name] ?? [];
	const { blocking, unknown } = classifyAdvisories(advisories, latest.version);

	const repository =
		parseRepository(meta.repository) ?? parseRepository(latest.source?.url);

	let repo = null;
	if (repository) {
		if (options.noGithub) {
			repo = { exists: true, archived: false, pushedDays: null };
		} else {
			try {
				const gh = await fetchJson(`https://api.github.com/repos/${repository.owner}/${repository.repo}`, {
					token,
				});
				repo = {
					exists: true,
					archived: gh.archived === true,
					pushedDays: daysSince(gh.pushed_at),
					stars: gh.stargazers_count ?? null,
				};
			} catch {
				repo = { exists: null, archived: false, pushedDays: null };
			}
		}
	}

	return {
		name,
		license: licenseValue ? String(licenseValue) : null,
		type: latest.type ?? meta.type ?? 'library',
		abandoned: meta.abandoned ?? latest.abandoned ?? false,
		vulnerabilities: blocking,
		advisoryUnknown: unknown,
		lastReleaseDays: daysSince(latest.time ?? meta.time),
		versionsLastYear: stable.filter((version) => {
			const days = daysSince(version.time);
			return days !== null && days <= 365;
		}).length,
		maintainers: Array.isArray(meta.maintainers) ? meta.maintainers.length : 0,
		downloads: meta.downloads?.monthly ?? null,
		repo,
		version: latest.version ?? null,
	};
}

/** Package names from a composer.json (runtime + dev, minus platform packages). */
export function packagesFromComposerJson(document) {
	const names = new Set();
	for (const section of ['require', 'require-dev']) {
		const block = document?.[section];
		if (!block || typeof block !== 'object') {
			continue;
		}
		for (const name of Object.keys(block)) {
			if (
				name === 'php' ||
				name === 'composer-plugin-api' ||
				name === 'composer-runtime-api' ||
				name.startsWith('ext-') ||
				name.startsWith('lib-') ||
				name.startsWith('composer-')
			) {
				continue;
			}
			if (isVendorPackage(name)) {
				names.add(name);
			}
		}
	}
	return [...names].sort();
}

const SELF_TEST_FIXTURES = [
	{
		label: 'healthy MIT library',
		input: {
			license: 'MIT',
			type: 'library',
			lastReleaseDays: 20,
			versionsLastYear: 8,
			maintainers: 5,
			downloads: 5_000_000,
			repo: { exists: true, archived: false, pushedDays: 3 },
			abandoned: false,
			vulnerabilities: [],
		},
		expected: 'pass',
	},
	{
		label: 'abandoned package (string replacement)',
		input: {
			license: 'MIT',
			abandoned: 'vendor/replacement',
			lastReleaseDays: 30,
			versionsLastYear: 4,
			maintainers: 3,
			downloads: 1_000_000,
			repo: { exists: true, archived: false, pushedDays: 10 },
			vulnerabilities: [],
		},
		expected: 'fail',
	},
	{
		label: 'security advisory',
		input: {
			license: 'MIT',
			lastReleaseDays: 30,
			versionsLastYear: 4,
			maintainers: 3,
			downloads: 1_000_000,
			repo: { exists: true, archived: false, pushedDays: 10 },
			abandoned: false,
			vulnerabilities: [{ advisoryId: 'PKSA-1234' }],
		},
		expected: 'fail',
	},
	{
		label: 'GPL in an MIT component',
		input: {
			license: 'GPL-3.0-or-later',
			lastReleaseDays: 30,
			versionsLastYear: 4,
			maintainers: 3,
			downloads: 1_000_000,
			repo: { exists: true, archived: false, pushedDays: 10 },
			abandoned: false,
			vulnerabilities: [],
		},
		expected: 'fail',
	},
	{
		label: 'unlicensed',
		input: {
			license: null,
			lastReleaseDays: 30,
			versionsLastYear: 4,
			maintainers: 3,
			downloads: 1_000_000,
			repo: { exists: true, archived: false, pushedDays: 10 },
			abandoned: false,
			vulnerabilities: [],
		},
		expected: 'fail',
	},
	{
		label: 'unknown licence',
		input: {
			license: 'Custom-Proprietary',
			lastReleaseDays: 30,
			versionsLastYear: 4,
			maintainers: 3,
			downloads: 1_000_000,
			repo: { exists: true, archived: false, pushedDays: 10 },
			abandoned: false,
			vulnerabilities: [],
		},
		expected: 'review',
	},
	{
		label: 'composer plugin',
		input: {
			license: 'MIT',
			type: 'composer-plugin',
			lastReleaseDays: 30,
			versionsLastYear: 6,
			maintainers: 3,
			downloads: 900_000,
			repo: { exists: true, archived: false, pushedDays: 10 },
			abandoned: false,
			vulnerabilities: [],
		},
		expected: 'review',
	},
	{
		label: 'stale beyond two years',
		input: {
			license: 'MIT',
			lastReleaseDays: 900,
			versionsLastYear: 0,
			maintainers: 3,
			downloads: 900_000,
			repo: { exists: true, archived: false, pushedDays: 900 },
			abandoned: false,
			vulnerabilities: [],
		},
		expected: 'fail',
	},
	{
		label: 'slow cadence',
		input: {
			license: 'MIT',
			lastReleaseDays: 400,
			versionsLastYear: 1,
			maintainers: 3,
			downloads: 300_000,
			repo: { exists: true, archived: false, pushedDays: 40 },
			abandoned: false,
			vulnerabilities: [],
		},
		expected: 'review',
	},
	{
		label: 'bus factor one + low adoption',
		input: {
			license: 'MIT',
			lastReleaseDays: 40,
			versionsLastYear: 3,
			maintainers: 1,
			downloads: 5_000,
			repo: { exists: true, archived: false, pushedDays: 40 },
			abandoned: false,
			vulnerabilities: [],
		},
		expected: 'review',
	},
];

const VERSION_FIXTURES = [
	['7.9.2', '>=6.0.0,<7.4.5', false],
	['7.9.2', '^7.0', true],
	['7.9.2', '^6.0 || ^7.0', true],
	['7.9.2', '~7.9.0', true],
	['7.9.2', '~7.8.0', false],
	['7.9.2', '7.9.*', true],
	['7.9.2', '>=7.0 <8.0', true],
	['7.9.2', 'garbage', null],
];

function runSelfTest() {
	let failures = 0;
	for (const fixture of SELF_TEST_FIXTURES) {
		const verdict = classifyComposerPackage(fixture.input);
		const ok = verdict.level === fixture.expected;
		if (!ok) {
			failures += 1;
		}
		console.log(
			`${ok ? 'ok  ' : 'FAIL'}  ${fixture.label.padEnd(42)} ${verdict.level}${
				ok ? '' : ` (expected ${fixture.expected})`
			}`
		);
		if (ok && verdict.reasons.length > 0) {
			for (const reason of verdict.reasons) {
				console.log(`         - ${reason}`);
			}
		}
	}

	for (const [version, constraint, expected] of VERSION_FIXTURES) {
		const actual = versionSatisfies(version, constraint);
		const ok = actual === expected;
		if (!ok) {
			failures += 1;
		}
		console.log(
			`${ok ? 'ok  ' : 'FAIL'}  version ${version} ${constraint}`.padEnd(58) +
				`${actual}${ok ? '' : ` (expected ${expected})`}`
		);
	}

	const split = classifyAdvisories(
		[
			{ advisoryId: 'OLD', affectedVersions: '<7.0' },
			{ advisoryId: 'CURRENT', affectedVersions: '^7.0' },
		],
		'7.9.2'
	);
	const splitOk =
		split.blocking.length === 1 && split.blocking[0].advisoryId === 'CURRENT';
	if (!splitOk) {
		failures += 1;
	}
	console.log(
		`${splitOk ? 'ok  ' : 'FAIL'}  advisories split by resolved version`.padEnd(58) +
			`${split.blocking.length} blocking`
	);

	if (failures > 0) {
		console.error(`\n${failures} self-test fixture(s) failed`);
		return 1;
	}
	console.log(
		`\nself-test: ${SELF_TEST_FIXTURES.length + VERSION_FIXTURES.length + 1} fixtures passed`
	);
	return 0;
}

function printResult(result, { json }) {
	if (json) {
		console.log(JSON.stringify(result, null, 2));
		return;
	}
	console.log(`${result.verdict.level.toUpperCase().padEnd(6)} ${result.name}`);
	if (result.evidence.license) {
		console.log(
			`       licence ${result.evidence.license}; last release ${
				result.evidence.lastReleaseDays ?? '?'
			}d; ${result.evidence.downloads ?? '?'} downloads/mo`
		);
	}
	for (const reason of result.verdict.reasons) {
		console.log(`       - ${reason}`);
	}
}

async function main() {
	const { values, positionals } = parseArgs({
		allowPositionals: true,
		options: {
			'composer-json': { type: 'string' },
			json: { type: 'boolean', default: false },
			strict: { type: 'boolean', default: false },
			'self-test': { type: 'boolean', default: false },
			'no-github': { type: 'boolean', default: false },
			help: { type: 'boolean', default: false },
		},
	});

	if (values.help) {
		console.log(
			'Usage: node bin/vet-composer-package.mjs [--composer-json <path>] [--json] [--strict] [--no-github] [<vendor/package> ...]'
		);
		return 0;
	}
	if (values['self-test']) {
		return runSelfTest();
	}

	const names = new Set(positionals);
	if (values['composer-json']) {
		const document = JSON.parse(readFileSync(values['composer-json'], 'utf8'));
		for (const name of packagesFromComposerJson(document)) {
			names.add(name);
		}
	}
	if (names.size === 0) {
		console.error('No packages to vet. Pass vendor/package names or --composer-json <path>.');
		return 2;
	}

	let failed = false;
	let reviewed = false;
	for (const name of [...names].sort()) {
		let evidence;
		try {
			evidence = await inspectPackage(name, { noGithub: values['no-github'] });
		} catch (error) {
			console.error(`ERROR  ${name}: ${error.message}`);
			failed = true;
			continue;
		}
		const verdict = classifyComposerPackage(evidence);
		printResult({ name, evidence, verdict }, { json: values.json });
		if (verdict.level === 'fail') {
			failed = true;
		}
		if (verdict.level === 'review') {
			reviewed = true;
		}
	}

	if (failed) {
		return 1;
	}
	if (values.strict && reviewed) {
		return 1;
	}
	return 0;
}

if (import.meta.url === `file://${process.argv[1]}` || process.argv[1]?.endsWith('vet-composer-package.mjs')) {
	main()
		.then((code) => {
			process.exitCode = code;
		})
		.catch((error) => {
			console.error(error.stack ?? error.message);
			process.exitCode = 2;
		});
}
