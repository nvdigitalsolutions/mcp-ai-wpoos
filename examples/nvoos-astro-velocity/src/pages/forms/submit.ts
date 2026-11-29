// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// /forms/submit — the storefront's own public form endpoint (Proposal 138).
//
// Deliberately NOT under /api/*: that prefix is the commerce-contract proxy
// (scripts/serve.mjs owns the backend URL — see its header), so an Astro route
// there would never be reached. Same reason as /internal/revalidate.
//
// Delivery is either the provider HTTP API (src/lib/mail.ts — the SAME module
// the forge vendors into a generated site for `forms.delivery: 'direct'`,
// byte-identical and guarded by bin/check-astro-app-parity.mjs) or the
// WordPress-owned bridge (`NVOOS_FORMS_BRIDGE_URL`): the bridge stores a
// private `nvoos_submission` entry in the CMS and optionally emails the
// site. Credentials are read at request time and never committed or shipped
// to the browser.
//
// Precedence: bridge → direct mail (fallback when the bridge rejects or is
// unreachable and the mail provider is configured). A successful bridge
// delivery does NOT also send direct mail, so an enquiry can never be emailed
// twice by the two paths.
//
// A native form post (no JS) gets a 303 back to /contact/ with a status flag;
// a fetch/JSON caller gets a JSON body. Both run the same guards.
// ---------------------------------------------------------------------------

import type { APIRoute } from 'astro';
import { readFormsBridgeConfig, submitToFormsBridge } from '../../lib/forms-bridge';
import { readMailConfig, runtimeEnv, sendMail } from '../../lib/mail';
import {
	buildText,
	clientIp,
	createThrottle,
	INTERNAL_FIELDS,
	idempotencyKey,
	isBot,
	readFields,
	replyToOf,
	visibleRows,
} from '../../lib/forms';

export const prerender = false;

// One managed site runs one Node process, so an in-memory bucket is the right
// app-layer control here; a CDN/WAF rate rule is the real edge.
const throttled = createThrottle();

const RETURN_PATH = '/contact/';

/** 303 so the browser follows with a GET and the POST is not replayed. */
function seeOther(origin: string, path: string): Response {
	return new Response(null, {
		status: 303,
		headers: {
			location: new URL(path, origin).toString(),
			'cache-control': 'no-store',
		},
	});
}

function wantsDocument(request: Request): boolean {
	return (request.headers.get('accept') ?? '').includes('text/html');
}

/** Whether the direct-mail fallback has everything it needs to attempt a send. */
function mailConfigured(env: Record<string, string | undefined>): boolean {
	const provider = env.MAIL_PROVIDER === 'mailjet' ? 'mailjet' : 'brevo';
	const secret =
		provider === 'mailjet'
			? Boolean(env.MAILJET_API_KEY && env.MAILJET_SECRET_KEY)
			: Boolean(env.BREVO_API_KEY);
	return Boolean(env.MAIL_FROM && env.MAIL_TO && secret);
}

export const POST: APIRoute = async ({ request, clientAddress, url }) => {
	const asDocument = wantsDocument(request);
	const fail = (reason: string, status: number): Response => {
		console.error(`[forms] ${reason}`);
		return asDocument
			? seeOther(url.origin, `${RETURN_PATH}?error=1`)
			: new Response('Delivery failed', { status });
	};

	const fields = await readFields(request);
	if (!fields) {
		return asDocument
			? seeOther(url.origin, `${RETURN_PATH}?error=1`)
			: new Response('Bad request', { status: 400 });
	}

	// Accept silently: a rejection teaches the sender what to change.
	if (isBot(fields)) {
		return asDocument ? seeOther(url.origin, `${RETURN_PATH}?sent=1`) : Response.json({ ok: true });
	}

	const ip = clientIp(request, clientAddress);
	if (throttled(ip)) {
		return asDocument
			? seeOther(url.origin, `${RETURN_PATH}?error=1`)
			: new Response('Too many requests', { status: 429 });
	}

	const rows = visibleRows(fields);
	if (rows.length === 0) {
		return asDocument
			? seeOther(url.origin, `${RETURN_PATH}?error=1`)
			: new Response('Empty submission', { status: 400 });
	}

	const env = runtimeEnv();

	// The bridge records the page that submitted, not this endpoint. The
	// browser's Referer is same-origin here (fetch keeps the full path for a
	// same-origin POST); fall back to the contact page when it is absent.
	const page = request.headers.get('referer') || new URL(RETURN_PATH, url.origin).toString();

	// Bridge mode: WordPress owns the record. The bridge's own gates repeat
	// the checks above server-side — never trust the proxy's work.
	const bridge = readFormsBridgeConfig(env);
	if (bridge) {
		const result = await submitToFormsBridge(
			{ ...bridge, origin: bridge.origin ?? url.origin },
			{
				form: (fields.form ?? '').trim() || 'contact',
				fields: Object.fromEntries(
					Object.entries(fields).filter(([key]) => !INTERNAL_FIELDS.has(key))
				),
				honeypot: fields.honeypot ?? '',
				timestamp: Number(fields.timestamp ?? 0) || Date.now(),
				page,
				idempotencyKey: idempotencyKey(rows),
				clientIp: ip === 'unknown' ? undefined : ip,
				userAgent: request.headers.get('user-agent') ?? undefined,
			}
		);

		if (result.ok) {
			return asDocument
				? seeOther(url.origin, `${RETURN_PATH}?sent=1`)
				: Response.json({ ok: true, id: result.id });
		}

		console.error(`[forms] bridge delivery failed (${result.status}): ${result.message}`);
		if (!mailConfigured(env)) {
			return fail(`bridge delivery failed (${result.status})`, 502);
		}
	}

	const result = await sendMail(readMailConfig(env), {
		text: buildText(rows),
		replyTo: replyToOf(fields),
		idempotencyKey: idempotencyKey(rows),
	});

	if (!result.ok) {
		return fail(`delivery failed (${result.status}): ${result.detail ?? ''}`, 502);
	}

	return asDocument ? seeOther(url.origin, `${RETURN_PATH}?sent=1`) : Response.json({ ok: true });
};
