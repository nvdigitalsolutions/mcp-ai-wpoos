// SPDX-FileCopyrightText: 2026 NV Digital Solutions
// SPDX-License-Identifier: LicenseRef-Proprietary

/**
 * @fileoverview Load profile for a bench (Proposal 187, V6).
 *
 * Two phases: discovery (`features`) and chat, each with a fixed concurrency
 * pool. The output is p50/p95/p99, max, a status histogram and how many 429s
 * carried a body `retry_after`.
 *
 * The V0 bench serves through `bench serve` (a development server), so the
 * numbers are a floor, not a production capacity claim. Re-run against the
 * gunicorn/nginx topology before quoting capacity.
 *
 *   LOAD_USER=nvoos-user@example.test LOAD_PASS=... \
 *     node scripts/load-profile.mjs
 *
 * Environment:
 *   LOAD_BASE         default http://localhost:8090
 *   LOAD_USER/PASS    required; a user allowed to chat
 *   LOAD_FEATURES     default 300 (concurrency 10)
 *   LOAD_CHATS        default 130 (concurrency 5); above 120 exercises the limiter
 */

const BASE = process.env.LOAD_BASE || 'http://localhost:8090';
const USER = process.env.LOAD_USER;
const PASS = process.env.LOAD_PASS;
const FEATURES = Number(process.env.LOAD_FEATURES || 300);
const CHATS = Number(process.env.LOAD_CHATS || 130);

if (!USER || !PASS) {
	console.error('LOAD_USER and LOAD_PASS are required');
	process.exit(2);
}

function percentile(values, p) {
	const sorted = [...values].sort((a, b) => a - b);
	if (!sorted.length) return 0;
	return sorted[Math.min(sorted.length - 1, Math.ceil((p / 100) * sorted.length) - 1)];
}

function summary(label, results) {
	const latencies = results.map((result) => result.ms);
	const statuses = results.reduce((acc, result) => {
		acc[result.status] = (acc[result.status] || 0) + 1;
		return acc;
	}, {});
	console.log(
		label,
		JSON.stringify({
			n: results.length,
			p50: percentile(latencies, 50),
			p95: percentile(latencies, 95),
			p99: percentile(latencies, 99),
			max: Math.max(...latencies),
			statuses,
			rate_limited_with_retry_after: results.filter(
				(result) => result.status === 429 && result.retryAfter
			).length,
		})
	);
}

async function pool(total, concurrency, task) {
	let next = 0;
	const results = [];
	await Promise.all(
		Array.from({ length: concurrency }, async () => {
			while (next < total) {
				results.push(await task(next++));
			}
		})
	);
	return results;
}

const login = await fetch(`${BASE}/api/method/login`, {
	method: 'POST',
	headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
	body: new URLSearchParams({ usr: USER, pwd: PASS }),
});
if (!login.ok) {
	console.error(`login failed: ${login.status}`);
	process.exit(1);
}
const cookie = login.headers
	.getSetCookie()
	.map((entry) => entry.split(';')[0])
	.join('; ');
const boot = await (
	await fetch(`${BASE}/api/method/nvoos_bridge.api.boot`, { headers: { Cookie: cookie } })
).json();
const csrf = boot.message.data.csrf_token;

const features = await pool(FEATURES, 10, async () => {
	const started = Date.now();
	const response = await fetch(`${BASE}/api/method/nvoos_bridge.api.features`, {
		headers: { Cookie: cookie, Accept: 'application/json' },
	});
	await response.arrayBuffer();
	return { status: response.status, ms: Date.now() - started };
});
summary('FEATURES', features);

const chats = await pool(CHATS, 5, async (index) => {
	const started = Date.now();
	const response = await fetch(`${BASE}/api/method/nvoos_bridge.api.chat`, {
		method: 'POST',
		headers: {
			Cookie: cookie,
			Accept: 'application/json',
			'Content-Type': 'application/json',
			'X-Frappe-CSRF-Token': csrf,
		},
		body: JSON.stringify({ message: `load ${index}` }),
	});
	const body = await response.json().catch(() => ({}));
	const error = body?.message?.error || {};
	return {
		status: response.status,
		ms: Date.now() - started,
		retryAfter: typeof error.retry_after === 'number',
	};
});
summary('CHAT', chats);
