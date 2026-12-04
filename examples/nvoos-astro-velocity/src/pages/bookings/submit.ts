// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview /bookings/submit — the reservation POST for the `booking`
// block (Proposal 163 P1 / 186 §7).
//
// Deliberately beside /forms/submit and NOT under /api/*: that prefix belongs
// to the commerce-contract proxy (scripts/serve.mjs), so an Astro route there
// would never be reached.
//
// The record is owned by WordPress: the payload goes to the SAME bridge form
// endpoint the contact form uses (NVOOS_FORMS_BRIDGE_URL → /forms/submit), and
// the JetFormBuilder form that NVOOS_BOOKING_FORM_ID names carries the NV oOS
// reservation action, which validates the slot against the reservation service
// and writes the reservation. There is NO direct-mail fallback on purpose — an
// emailed "booking" that never reached the reservation table is a promise the
// site cannot keep. Unconfigured means 503 with a visible message.
//
// Guard order copies /forms/submit: body cap → parse → honeypot/time trap →
// throttle → validate → bridge. A caught bot is accepted SILENTLY.
// ---------------------------------------------------------------------------

import type { APIRoute } from 'astro';
import { readFormsBridgeConfig, submitToFormsBridge } from '../../lib/forms-bridge';
import {
	clientIp,
	createThrottle,
	idempotencyKey,
	isBot,
	readFields,
	type Fields,
} from '../../lib/forms';
import {
	MAX_PARTY,
	MIN_PARTY,
	isIsoDate,
	isSlot,
	safeReturnPath,
} from '../../lib/booking/spec';

export const prerender = false;

const RETURN_PATH = '/bookings/';

/** One managed site runs one Node process — the app-layer control. */
const throttled = createThrottle();

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

function seeOther(origin: string, path: string, flag?: 'sent' | 'error'): Response {
	const url = new URL(path, origin);
	if (flag) {
		url.searchParams.set(flag, '1');
	}
	return new Response(null, {
		status: 303,
		headers: { location: url.toString(), 'cache-control': 'no-store' },
	});
}

function wantsDocument(request: Request): boolean {
	return (request.headers.get('accept') ?? '').includes('text/html');
}

/** The form that owns the reservation action. Env wins; the hidden field is a
 *  numeric fallback (never a free-text form slug). */
function resolveFormId(fields: Fields, env: Record<string, string | undefined>): string | undefined {
	const fromEnv = (env.NVOOS_BOOKING_FORM_ID ?? '').trim();
	if (/^\d{1,12}$/.test(fromEnv)) {
		return fromEnv;
	}
	const posted = (fields.form ?? '').trim();
	return /^\d{1,12}$/.test(posted) ? posted : undefined;
}

/** Consent is a hard requirement downstream — the action rejects without it. */
function consentGiven(fields: Fields): boolean {
	return /^(1|on|yes|true)$/i.test((fields.consent ?? '').trim());
}

/** Validate the reservation fields; returns the bridge field map or a reason. */
export function reservationFields(
	fields: Fields
): { ok: true; value: Record<string, string> } | { ok: false; reason: string } {
	const date = (fields.date ?? '').trim();
	if (!isIsoDate(date)) {
		return { ok: false, reason: 'invalid date' };
	}

	const slot = (fields.slot ?? '').trim();
	if (!isSlot(slot)) {
		return { ok: false, reason: 'invalid slot' };
	}

	const party = Number(fields.party_size);
	if (!Number.isInteger(party) || party < MIN_PARTY || party > MAX_PARTY) {
		return { ok: false, reason: 'invalid party size' };
	}

	const name = (fields.name ?? '').trim().replace(/\s+/g, ' ').slice(0, 120);
	if (name === '') {
		return { ok: false, reason: 'missing name' };
	}

	const email = (fields.email ?? '').trim().slice(0, 254);
	if (!EMAIL.test(email)) {
		return { ok: false, reason: 'invalid email' };
	}

	if (!consentGiven(fields)) {
		return { ok: false, reason: 'consent required' };
	}

	const value: Record<string, string> = {
		date,
		slot,
		party_size: String(party),
		name,
		email,
		consent: '1',
	};

	const phone = (fields.phone ?? '').trim().slice(0, 40);
	if (phone !== '') {
		value.phone = phone;
	}

	const notes = (fields.notes ?? '').trim().slice(0, 1000);
	if (notes !== '') {
		value.notes = notes;
	}

	const venue = (fields.venue ?? '').trim().slice(0, 60);
	if (venue !== '') {
		value.venue = venue;
	}

	return { ok: true, value };
}

export const POST: APIRoute = async ({ request, clientAddress, url }) => {
	const asDocument = wantsDocument(request);
	const fields = await readFields(request);
	if (!fields) {
		return asDocument
			? seeOther(url.origin, RETURN_PATH, 'error')
			: new Response('Bad request', { status: 400 });
	}

	const returnPath = safeReturnPath(fields._redirect) ?? RETURN_PATH;
	const fail = (reason: string, status: number): Response => {
		console.error(`[bookings] ${reason}`);
		return asDocument
			? seeOther(url.origin, returnPath, 'error')
			: new Response('Booking failed', { status });
	};

	// Accept silently — a rejection teaches the sender what to change.
	if (isBot(fields)) {
		return asDocument ? seeOther(url.origin, returnPath, 'sent') : Response.json({ ok: true });
	}

	const ip = clientIp(request, clientAddress);
	if (throttled(ip)) {
		return asDocument
			? seeOther(url.origin, returnPath, 'error')
			: new Response('Too many requests', { status: 429 });
	}

	const reservation = reservationFields(fields);
	if (!reservation.ok) {
		return fail(reservation.reason, 422);
	}

	const env = process.env;
	const form = resolveFormId(fields, env);
	const bridge = readFormsBridgeConfig(env);
	if (!form || !bridge) {
		return fail(
			form ? 'forms bridge is not configured' : 'no reservation form id is configured',
			503
		);
	}

	const page = request.headers.get('referer') || new URL(returnPath, url.origin).toString();
	const result = await submitToFormsBridge(
		{ ...bridge, origin: bridge.origin ?? url.origin },
		{
			form,
			fields: reservation.value,
			honeypot: fields.honeypot ?? '',
			timestamp: Number(fields.timestamp ?? 0) || Date.now(),
			page,
			idempotencyKey: idempotencyKey([form, JSON.stringify(reservation.value)]),
			clientIp: ip === 'unknown' ? undefined : ip,
			userAgent: request.headers.get('user-agent') ?? undefined,
		}
	);

	if (!result.ok) {
		return fail(`bridge delivery failed (${result.status}): ${result.message}`, 502);
	}

	return asDocument
		? seeOther(url.origin, returnPath, 'sent')
		: Response.json({ ok: true, id: result.id });
};
