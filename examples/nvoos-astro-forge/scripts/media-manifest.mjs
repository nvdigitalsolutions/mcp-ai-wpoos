#!/usr/bin/env node
// SPDX-License-Identifier: MIT
/**
 * @fileoverview The media-manifest stage — sync, verify and plan the CMS's
 * image library for a forged frontend.
 *
 * A forged site inherits a real media library: product mockups, size guides,
 * and the editorial/lifestyle photography the source paid for. Those editorial
 * shots are the difference between a catalogue and a storefront, but they are
 * invisible to a build unless someone inventories them. This script is that
 * inventory, and it ships with every scaffolded project.
 *
 * Two layers, deliberately separate:
 *   1. `src/content/media-manifest.json`   — GENERATED. id, url, dimensions,
 *      alt, parent product, orientation. Re-sync after every upload.
 *   2. `src/content/media-assignments.json` — CURATED. Which image plays which
 *      role (`hero:home`, `collection:art-deco`, `pdp:detail:<slug>`), with the
 *      alt text the page should actually ship.
 *
 * Commands:
 *   sync   [--url U] [--token T] [--out F] [--write-alt] [--attached=any|only|none]
 *   verify [--manifest F] [--assignments F]
 *   plan   [--manifest F] [--assignments F]
 *
 * Environment (never commit values):
 *   WP_SITE_URL | NVOOS_CMS_URL          CMS origin
 *   NVOOS_FORGE_MEDIA_TOKEN              bridge media token (optional)
 *   WP_APPLICATION_USER / _PASSWORD      for --write-alt and the wp/v2 fallback
 */

import { readFile, writeFile, mkdir } from 'node:fs/promises';
import path from 'node:path';
import process from 'node:process';

const MANIFEST_PATH = path.join('src', 'content', 'media-manifest.json');
const ASSIGNMENTS_PATH = path.join('src', 'content', 'media-assignments.json');
const BRIDGE_ROUTE = '/wp-json/nvoos-forge/v1/media';
const ALT_ROUTE = '/wp-json/nvoos-forge/v1/media/alt';
const PAGE_SIZE = 500;
const ALT_CHUNK = 100;

/** Roles that are rendered at full-bleed width, so a small image would blur. */
const HERO_ROLE = /^(hero|banner|collection):/;

function usage() {
	console.log(
		[
			'Usage: node scripts/media-manifest.mjs <command> [options]',
			'',
			'  sync    Pull the CMS media library into src/content/media-manifest.json',
			'          --url <origin>   CMS origin (default: WP_SITE_URL / nvoos.json url)',
			'          --token <token>  bridge media token',
			'          --out <file>     output path',
			'          --attached <v>   any | only | none (default: any)',
			'          --write-alt      push curated alt text back to the CMS',
			'  verify  Assert assignments reference real, large enough, described images',
			'  plan    List unassigned editorial candidates (for new uploads)',
			'',
		].join('\n')
	);
}

function readArg(argv, name, fallback = undefined) {
	const index = argv.indexOf(name);
	if (index === -1) {
		return fallback;
	}
	const value = argv[index + 1];
	return value && !value.startsWith('--') ? value : fallback;
}

function hasFlag(argv, name) {
	return argv.includes(name);
}

function fail(message) {
	console.error(`\u2717 ${message}`);
	process.exitCode = 1;
}

/** The CMS origin: CLI, then env, then the scaffolded profile. */
async function resolveOrigin(argv) {
	const explicit = readArg(argv, '--url');
	if (explicit) {
		return explicit.replace(/\/+$/, '');
	}
	const fromEnv = process.env.WP_SITE_URL ?? process.env.NVOOS_CMS_URL;
	if (fromEnv) {
		return fromEnv.replace(/\/+$/, '');
	}
	try {
		const profile = JSON.parse(await readFile('nvoos.json', 'utf8'));
		if (typeof profile.url === 'string' && profile.url) {
			return profile.url.replace(/\/+$/, '');
		}
	} catch {
		// No profile — the caller must pass --url.
	}
	return '';
}

function authHeaders(argv) {
	const headers = { Accept: 'application/json' };
	const token = readArg(argv, '--token') ?? process.env.NVOOS_FORGE_MEDIA_TOKEN;
	if (token) {
		headers['X-Forge-Media-Token'] = token;
	}
	const user = process.env.WP_APPLICATION_USER;
	const password = process.env.WP_APPLICATION_PASSWORD;
	if (user && password) {
		headers.Authorization = `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`;
	}
	return headers;
}

async function getJson(url, headers) {
	const response = await fetch(url, { headers, redirect: 'follow' });
	const text = await response.text();
	let body = null;
	try {
		body = text ? JSON.parse(text) : null;
	} catch {
		// A page rendered by the frontend, not the CMS: the caller decides
		// whether that means 'fall back' or 'fail'.
		body = null;
	}
	return { response, body, text };
}

/** Whether an origin actually exposes the WordPress REST API. */
async function isWordPress(origin) {
	const { response, body } = await getJson(`${origin}/wp-json/`, { Accept: 'application/json' });
	return response.ok && body && Array.isArray(body.namespaces);
}

/**
 * Load .env into process.env without overriding a real environment.
 * `npm run media:sync` has no dotenv loader of its own; without this the
 * script silently falls back to nvoos.json.url — the PUBLIC frontend — and
 * asks Astro for /wp-json.
 */
async function loadDotEnv() {
	try {
		const raw = await readFile('.env', 'utf8');
		for (const line of raw.split(/\r?\n/)) {
			const match = line.match(/^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)\s*$/);
			if (!match) {
				continue;
			}
			let value = match[2].trim();
			if (
				(value.startsWith('"') && value.endsWith('"')) ||
				(value.startsWith("'") && value.endsWith("'"))
			) {
				value = value.slice(1, -1);
			}
			if (process.env[match[1]] === undefined) {
				process.env[match[1]] = value;
			}
		}
	} catch {
		// No .env — --url or an exported environment is next.
	}
}

/** Normalise a bridge item (already close to the manifest shape). */
function fromBridge(item) {
	const width = Number(item.width ?? 0);
	const height = Number(item.height ?? 0);
	return {
		id: Number(item.id),
		url: String(item.url ?? ''),
		path: String(item.path ?? ''),
		width: Number.isFinite(width) ? width : 0,
		height: Number.isFinite(height) ? height : 0,
		mime: String(item.mime ?? ''),
		bytes: Number(item.bytes ?? 0),
		alt: String(item.alt ?? ''),
		title: String(item.title ?? ''),
		parent: Number(item.parent ?? 0),
		parentTitle: String(item.parentTitle ?? ''),
		parentType: String(item.parentType ?? ''),
		parentCategories: Array.isArray(item.parentCategories) ? item.parentCategories.map(String) : [],
		orientation: String(item.orientation ?? orientation(width, height)),
		modified: String(item.modified ?? ''),
	};
}

/** Normalise a core `wp/v2/media` item (the fallback when the bridge is off). */
function fromCore(item) {
	const details = item.media_details && typeof item.media_details === 'object' ? item.media_details : {};
	const width = Number(details.width ?? 0);
	const height = Number(details.height ?? 0);
	const source = String(item.source_url ?? '');
	const title = item.title && typeof item.title === 'object' ? String(item.title.rendered ?? '') : '';
	return {
		id: Number(item.id),
		url: source,
		path: source.includes('/wp-content/uploads/') ? source.split('/wp-content/uploads/').pop() : '',
		width: Number.isFinite(width) ? width : 0,
		height: Number.isFinite(height) ? height : 0,
		mime: String(item.mime_type ?? ''),
		bytes: Number(details.filesize ?? 0),
		alt: String(item.alt_text ?? ''),
		title,
		parent: Number(item.parent ?? 0),
		parentTitle: '',
		parentType: '',
		parentCategories: [],
		orientation: orientation(width, height),
		modified: String(item.modified_gmt ?? item.date_gmt ?? ''),
	};
}

function orientation(width, height) {
	if (!width || !height) {
		return 'unknown';
	}
	if (width === height) {
		return 'square';
	}
	return width > height ? 'landscape' : 'portrait';
}

async function sync(argv) {
	const origin = await resolveOrigin(argv);
	if (!origin) {
		fail('No CMS origin. Pass --url or set WP_SITE_URL.');
		return;
	}
	if (!(await isWordPress(origin))) {
		fail(
			`${origin} does not expose the WordPress REST API. Set WP_SITE_URL (or pass --url) to the CMS origin — nvoos.json.url is the public frontend.`
		);
		return;
	}
	const out = path.resolve(readArg(argv, '--out', MANIFEST_PATH));
	const attached = readArg(argv, '--attached', 'any');
	const headers = authHeaders(argv);

	let items = [];
	let source = 'bridge';
	let truncated = false;

	for (let page = 1; page < 40; page += 1) {
		const url = `${origin}${BRIDGE_ROUTE}?per_page=${PAGE_SIZE}&page=${page}&attached=${encodeURIComponent(attached)}`;
		const { response, body } = await getJson(url, headers);
		if (response.status === 200 && body && Array.isArray(body.items)) {
			items.push(...body.items.map(fromBridge));
			truncated = Boolean(body.truncated);
			if (body.items.length < PAGE_SIZE || items.length >= Number(body.total ?? 0)) {
				break;
			}
			continue;
		}
		// 403 = the route is disabled or the token is missing; 404 = the
		// bridge predates 0.5.0 (the media route does not exist yet). Both
		// mean 'use the core media endpoint', never 'fail the build'.
		if (page === 1 && (response.status === 403 || response.status === 404 || !body)) {
			source = 'core';
			break;
		}
		throw new Error(`${response.status} from ${url}: ${JSON.stringify(body).slice(0, 240)}`);
	}

	if (source === 'core') {
		console.warn('\u26a0 Bridge media route unavailable (disabled, unauthorised, or the bridge predates 0.5.0). Falling back to wp/v2/media — parent and product relationships will be blank.');
		items = [];
		for (let page = 1; page < 60; page += 1) {
			const url = `${origin}/wp-json/wp/v2/media?per_page=100&page=${page}&media_type=image`;
			const { response, body } = await getJson(url, headers);
			if (response.status !== 200 || !Array.isArray(body)) {
				break;
			}
			items.push(...body.map(fromCore));
			if (body.length < 100) {
				break;
			}
		}
	}

	if (!items.length) {
		fail('No images returned. Check the origin, the media token and that the library is not empty.');
		return;
	}

	const payload = {
		version: 1,
		generatedAt: new Date().toISOString(),
		source,
		count: items.length,
		truncated,
		items: items.sort((a, b) => a.id - b.id),
	};

	await mkdir(path.dirname(out), { recursive: true });
	await writeFile(out, `${JSON.stringify(payload, null, '\t')}\n`, 'utf8');
	console.log(`\u2713 Wrote ${items.length} images to ${path.relative(process.cwd(), out)} (source: ${source}${truncated ? ', truncated' : ''})`);

	if (hasFlag(argv, '--write-alt')) {
		await writeAlt(argv, origin, payload, headers);
	}
}

/** Push curated alt text back to the CMS for assignments that carry one. */
async function writeAlt(argv, origin, payload, headers) {
	const assignmentsPath = path.resolve(readArg(argv, '--assignments', ASSIGNMENTS_PATH));
	let assignments;
	try {
		assignments = JSON.parse(await readFile(assignmentsPath, 'utf8'));
	} catch {
		console.warn('\u26a0 No assignments file — nothing to write back.');
		return;
	}
	if (!process.env.WP_APPLICATION_USER || !process.env.WP_APPLICATION_PASSWORD) {
		console.warn('\u26a0 --write-alt needs WP_APPLICATION_USER and WP_APPLICATION_PASSWORD.');
		return;
	}

	const byId = new Map(payload.items.map((item) => [item.id, item]));
	const updates = [];
	for (const entry of assignments.images ?? []) {
		const alt = String(entry.alt ?? '').trim();
		const item = byId.get(Number(entry.id));
		if (!alt || !item || item.alt === alt) {
			continue;
		}
		updates.push({ id: item.id, alt });
	}

	let updated = 0;
	for (let index = 0; index < updates.length; index += ALT_CHUNK) {
		const chunk = updates.slice(index, index + ALT_CHUNK);
		const post = await fetch(origin + ALT_ROUTE, {
			method: 'POST',
			headers: { ...headers, 'Content-Type': 'application/json' },
			body: JSON.stringify({ items: chunk }),
		});
		const result = await post.json().catch(() => null);
		if (!post.ok) {
			fail(`Alt write-back failed: ${post.status} ${JSON.stringify(result).slice(0, 200)}`);
			return;
		}
		updated += Number(result?.updated ?? 0);
	}
	console.log(`\u2713 Wrote alt text for ${updated} image(s).`);
}

async function loadJson(file, label) {
	try {
		return JSON.parse(await readFile(file, 'utf8'));
	} catch (error) {
		fail(`Cannot read ${label} at ${file}: ${error.message}`);
		return null;
	}
}

async function verify(argv) {
	const manifestPath = path.resolve(readArg(argv, '--manifest', MANIFEST_PATH));
	const assignmentsPath = path.resolve(readArg(argv, '--assignments', ASSIGNMENTS_PATH));

	const manifest = await loadJson(manifestPath, 'the manifest');
	const assignments = await loadJson(assignmentsPath, 'the assignments');
	if (!manifest || !assignments) {
		return;
	}

	const byId = new Map((manifest.items ?? []).map((item) => [item.id, item]));
	const minWidth = Number(assignments.heroMinWidth ?? 1200);
	const seenRoles = new Map();
	const problems = [];

	for (const entry of assignments.images ?? []) {
		const id = Number(entry.id);
		const item = byId.get(id);
		if (!item) {
			problems.push(`#${id} is assigned but missing from the manifest — run sync, or delete the assignment.`);
			continue;
		}
		const roles = Array.isArray(entry.roles) ? entry.roles.map(String) : [];
		if (!roles.length) {
			problems.push(`#${id} has no roles.`);
		}
		if (!String(entry.alt ?? '').trim()) {
			problems.push(`#${id} has no curated alt text.`);
		}
		for (const role of roles) {
			if (seenRoles.has(role)) {
				problems.push(`role "${role}" is claimed by #${seenRoles.get(role)} and #${id}.`);
			}
			seenRoles.set(role, id);
			if (HERO_ROLE.test(role) && Number(item.width) < minWidth) {
				problems.push(`#${id} is ${item.width}px wide but plays "${role}" (needs >= ${minWidth}px).`);
			}
		}
	}

	// A generated manifest with no curated assignments is the common
	// half-finished state: say so without failing a build that has not
	// reached the curation step yet.
	const assigned = (assignments.images ?? []).length;
	if (!assigned) {
		console.warn('\u26a0 No images are assigned yet — the manifest is synced but unused.');
	}

	if (problems.length) {
		for (const problem of problems) {
			console.error(`\u2717 ${problem}`);
		}
		console.error(`\n${problems.length} problem(s) across ${assigned} assignment(s).`);
		process.exitCode = 1;
		return;
	}
	console.log(`\u2713 ${assigned} assignment(s) cover ${seenRoles.size} role(s) across ${byId.size} images.`);
}

async function plan(argv) {
	const manifestPath = path.resolve(readArg(argv, '--manifest', MANIFEST_PATH));
	const assignmentsPath = path.resolve(readArg(argv, '--assignments', ASSIGNMENTS_PATH));
	const manifest = await loadJson(manifestPath, 'the manifest');
	if (!manifest) {
		return;
	}
	let assignedIds = new Set();
	try {
		const assignments = JSON.parse(await readFile(assignmentsPath, 'utf8'));
		assignedIds = new Set((assignments.images ?? []).map((entry) => Number(entry.id)));
	} catch {
		// No assignments yet: every editorial shot is a candidate.
	}

	const candidates = (manifest.items ?? []).filter(
		(item) =>
			!assignedIds.has(item.id) &&
			Number(item.parent) === 0 &&
			Number(item.width) >= 1200 &&
			!String(item.title ?? '').includes('woocommerce-placeholder')
	);

	if (!candidates.length) {
		console.log('\u2713 Every unattached editorial-sized image is assigned.');
		return;
	}

	const groups = { landscape: [], portrait: [], other: [] };
	for (const item of candidates) {
		(groups[item.orientation] ?? groups.other).push(item);
	}

	console.log(`${candidates.length} unassigned editorial candidate(s):\n`);
	for (const [kind, items] of Object.entries(groups)) {
		if (!items.length) {
			continue;
		}
		console.log(`${kind} (${items.length})`);
		for (const item of items) {
			console.log(`  #${item.id}  ${item.width}x${item.height}  ${String(item.title).slice(0, 70)}`);
		}
		console.log('');
	}
	console.log('Assign the keepers in src/content/media-assignments.json, then run verify.');
}

async function main() {
	await loadDotEnv();
	const [command, ...argv] = process.argv.slice(2);
	switch (command) {
		case 'sync':
			return sync(argv);
		case 'verify':
			return verify(argv);
		case 'plan':
			return plan(argv);
		default:
			usage();
			if (command) {
				process.exitCode = 1;
			}
	}
}

main().catch((error) => {
	fail(error?.stack ?? String(error));
});
