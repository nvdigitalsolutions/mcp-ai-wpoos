// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Booking spec — the pure half of the reservation form block.
//
// The block is SERVER-RENDERED on every request (Astro `output: 'server'`), so
// the slot list is live: the visitor picks a date, the page reloads with
// `?date=…&party_size=…`, and the block asks the availability route for that
// day's bookable times. There is no client JS, no calendar library, and no
// build-time snapshot of availability that could go stale.
//
// Everything here is pure: URL construction, response normalisation, date and
// slot validation, label formatting. The route and the component own I/O.
//
// Failure is VISIBLE, never a dead form: an unusable availability payload makes
// the caller render the "request a time" variant with a note, because a form
// that silently offers no times reads as "fully booked" when the truth is
// "upstream is down".
// ---------------------------------------------------------------------------

/** Matches the availability route's own bounds (partySize 1..20). */
export const MIN_PARTY = 1;
export const MAX_PARTY = 20;

/** A day's opening times are bounded by the service windows; cap defensively. */
export const MAX_SLOTS = 60;

/** A slot is `H:i` in 24-hour form, exactly as the reservation service emits. */
const SLOT_PATTERN = /^([01]\d|2[0-3]):[0-5]\d$/;

const ISO_DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/;

/** `YYYY-MM-DD`, and a real calendar date (`2026-02-31` is refused). */
export function isIsoDate(value: unknown): value is string {
	if (typeof value !== 'string' || !ISO_DATE_PATTERN.test(value)) {
		return false;
	}
	const [year, month, day] = value.split('-').map(Number);
	const date = new Date(Date.UTC(year, month - 1, day));
	return (
		date.getUTCFullYear() === year &&
		date.getUTCMonth() === month - 1 &&
		date.getUTCDate() === day
	);
}

/** True for a bookable `H:i` time. */
export function isSlot(value: unknown): value is string {
	return typeof value === 'string' && SLOT_PATTERN.test(value);
}

/**
 * `18:30` → `6:30 pm`. Deliberately locale-independent: the block is
 * server-rendered for a fixed layout, and `Intl` formatting would make the
 * markup differ per host locale (breaking snapshots and cache keys).
 */
export function formatSlotLabel(slot: string): string {
	if (!isSlot(slot)) {
		return '';
	}
	const [hours, minutes] = slot.split(':').map(Number);
	const suffix = hours < 12 ? 'am' : 'pm';
	const hour = hours % 12 === 0 ? 12 : hours % 12;
	return `${hour}:${String(minutes).padStart(2, '0')} ${suffix}`;
}

/** Party-size options 1..max, clamped to the route's bounds. */
export function partySizes(max: number = 8): number[] {
	const requested = Number.isFinite(max) ? Math.trunc(max) : 8;
	const ceiling = Math.max(MIN_PARTY, Math.min(MAX_PARTY, requested));
	return Array.from({ length: ceiling }, (_, index) => index + MIN_PARTY);
}

/** The availability endpoint an operator configured, or nothing. */
export function readAvailabilityBase(env: Record<string, string | undefined>): string | undefined {
	const raw = (env.NVOOS_AVAILABILITY_URL ?? '').trim();
	return raw === '' ? undefined : raw.replace(/\/+$/, '');
}

/**
 * Build the availability URL for one query.
 *
 * The route is `GET <base>` with `mode=reservation`; `base` may be either the
 * bare REST namespace (`…/nvoos-forge/v1`) or the full `/availability` path,
 * so an operator can paste whichever their dashboard shows.
 */
export function buildAvailabilityUrl(
	base: string,
	query: { date: string; partySize: number; venue?: string }
): string {
	const url = base.endsWith('/availability') ? base : `${base}/availability`;
	const params = new URLSearchParams({
		mode: 'reservation',
		date: query.date,
		partySize: String(query.partySize),
	});
	if (query.venue) {
		params.set('venue', query.venue);
	}
	return `${url}?${params.toString()}`;
}

export interface Availability {
	date: string;
	timezone?: string;
	venue?: string;
	partySize?: number;
	slots: string[];
}

/**
 * Normalise an availability payload.
 *
 * Returns `undefined` for anything unusable — a malformed body, a date that
 * does not match the request, or slots that are not `H:i`. The caller renders
 * the visible fallback rather than a half-populated form.
 */
export function normalizeAvailability(payload: unknown): Availability | undefined {
	if (payload === null || typeof payload !== 'object') {
		return undefined;
	}
	const record = payload as Record<string, unknown>;
	if (record.mode !== undefined && record.mode !== 'reservation') {
		return undefined;
	}
	if (!isIsoDate(record.date)) {
		return undefined;
	}
	const slots = Array.isArray(record.slots)
		? Array.from(new Set(record.slots.filter(isSlot))).slice(0, MAX_SLOTS)
		: [];
	return {
		date: record.date,
		timezone: typeof record.timezone === 'string' ? record.timezone : undefined,
		venue: typeof record.venue === 'string' ? record.venue : undefined,
		partySize: typeof record.partySize === 'number' ? record.partySize : undefined,
		slots,
	};
}

/** What the block needs from its authored node. */
export interface BookingSpec {
	title: string;
	intro?: string;
	venue?: string;
	maxPartySize: number;
	/** The JetFormBuilder form the reservation action is attached to. */
	formId?: string;
}

const text = (value: unknown, max: number): string =>
	typeof value === 'string' ? value.trim().replace(/\s+/g, ' ').slice(0, max) : '';

/**
 * Read the authored block node.
 *
 * Returns `undefined` when the node is not a booking block at all. A missing
 * title falls back to the generic heading so the band is still usable; a
 * missing form id does NOT fall back to another form (posting a reservation
 * into the contact form would silently become an enquiry) — the route refuses
 * instead, and the component shows the phone/email note.
 */
export function bookingSpecFromNode(node: unknown): BookingSpec | undefined {
	if (node === null || typeof node !== 'object') {
		return undefined;
	}
	const record = node as Record<string, unknown>;
	if (record._type !== 'booking') {
		return undefined;
	}
	const formId =
		typeof record.formId === 'string' || typeof record.formId === 'number'
			? String(record.formId).trim()
			: '';
	const maxParty = Number(record.maxPartySize);
	return {
		title: text(record.title, 120) || 'Book a table',
		intro: text(record.intro, 300) || undefined,
		venue: text(record.venue, 60) || undefined,
		maxPartySize: Math.max(MIN_PARTY, Math.min(MAX_PARTY, Number.isFinite(maxParty) ? Math.trunc(maxParty) : 8)),
		formId: /^\d{1,12}$/.test(formId) ? formId : undefined,
	};
}

/**
 * Resolve the spec for a standalone booking surface from the environment.
 *
 * Used when the reservation form is not authored as a CMS block (a site that
 * serves booking from a dedicated route). Same defaults as the block.
 */
export function bookingSpecFromEnv(env: Record<string, string | undefined>): BookingSpec {
	const maxParty = Number(env.NVOOS_BOOKING_MAX_PARTY);
	const formId = (env.NVOOS_BOOKING_FORM_ID ?? '').trim();
	return {
		title: text(env.NVOOS_BOOKING_TITLE, 120) || 'Book a table',
		intro: text(env.NVOOS_BOOKING_INTRO, 300) || undefined,
		venue: text(env.NVOOS_BOOKING_VENUE, 60) || undefined,
		maxPartySize: Math.max(MIN_PARTY, Math.min(MAX_PARTY, Number.isFinite(maxParty) ? Math.trunc(maxParty) : 8)),
		formId: /^\d{1,12}$/.test(formId) ? formId : undefined,
	};
}

/**
 * A same-origin path we are willing to 303 back to.
 *
 * Query strings are dropped (a stale `?error=1` must not survive the next
 * attempt) and the value must be a rooted path — never `//host` and never a
 * scheme, which would turn the post into an open redirect.
 */
export function safeReturnPath(value: unknown): string | undefined {
	if (typeof value !== 'string') {
		return undefined;
	}
	const path = value.split('?')[0].split('#')[0];
	if (!path.startsWith('/') || path.startsWith('//')) {
		return undefined;
	}
	return /^\/[A-Za-z0-9\-._~!$&'()*+,;=:@%/]*$/.test(path) ? path : undefined;
}

/**
 * Today's date in the service's timezone (the `min` for the date input and the
 * default when the query names none). Same-day booking stays possible: the
 * reservation service itself drops times inside the lead window.
 */
export function todayIso(now: Date = new Date(), timeZone?: string): string {
	try {
		return new Intl.DateTimeFormat('en-CA', {
			timeZone: timeZone || 'UTC',
			year: 'numeric',
			month: '2-digit',
			day: '2-digit',
		}).format(now);
	} catch {
		return now.toISOString().slice(0, 10);
	}
}
