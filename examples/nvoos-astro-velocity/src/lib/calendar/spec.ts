// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Calendar spec normalization — validate, sort and expand
// ECA/booking events into agenda and month-grid weeks without a calendar
// library.
//
// Proposal 163 Phase 4 specifies an accessible AGENDA first and a month grid
// second, both server-rendered; arrow-key grid navigation is a later island.
// This module owns the deterministic half: validate events, sort them, expand
// multi-day ranges, and build the weeks of a month at a chosen week start.
//
// UTC only — a server render in one timezone and a test in another must agree.
// ---------------------------------------------------------------------------

export type CalendarView = 'agenda' | 'month' | 'both';
export type WeekStart = 'mon' | 'sun';

export interface CalendarEvent {
	/** ISO date, `YYYY-MM-DD`. */
	date: string;
	/** Optional inclusive end date for a multi-day event (max 31 days). */
	endDate?: string;
	/** `HH:MM` (seconds are dropped). */
	start?: string;
	end?: string;
	title: string;
	/** Same-origin path or an http(s) URL; anything else is dropped. */
	href?: string;
	location?: string;
	/** Free-form state (`booked`, `full`, `cancelled`, `waitlist`…). */
	status?: string;
}

export interface CalendarDay {
	iso: string;
	day: number;
	inMonth: boolean;
	events: CalendarEvent[];
}

export interface AgendaDay {
	iso: string;
	label: string;
	events: CalendarEvent[];
}

export interface CalendarSpec {
	title?: string;
	/** `YYYY-MM` — derived from the first event when omitted. */
	month: string;
	monthLabel: string;
	view: CalendarView;
	weekStart: WeekStart;
	icsHref?: string;
	events: CalendarEvent[];
	weeks: CalendarDay[][];
	agenda: AgendaDay[];
}

const DATE_RE = /^(\d{4})-(\d{2})-(\d{2})$/;
const MONTH_RE = /^(\d{4})-(\d{2})$/;
const TIME_RE = /^([01]?\d|2[0-3]):([0-5]\d)$/;
const MAX_EVENTS = 200;
const MAX_RANGE_DAYS = 31;

const asObject = (value: unknown): Record<string, unknown> | null =>
	value && typeof value === 'object' && !Array.isArray(value)
		? (value as Record<string, unknown>)
		: null;

const asText = (value: unknown, max: number): string | undefined =>
	typeof value === 'string' && value.trim() !== '' ? value.trim().slice(0, max) : undefined;

/** Validate a calendar date (rejects `2026-02-31`). */
export function parseIsoDate(value: unknown): string | null {
	if (typeof value !== 'string') {
		return null;
	}
	const match = DATE_RE.exec(value);
	if (!match) {
		return null;
	}
	const year = Number(match[1]);
	const month = Number(match[2]);
	const day = Number(match[3]);
	const date = new Date(Date.UTC(year, month - 1, day));
	return date.getUTCFullYear() === year &&
		date.getUTCMonth() === month - 1 &&
		date.getUTCDate() === day
		? value
		: null;
}

const normalizeTime = (value: unknown): string | undefined => {
	if (typeof value !== 'string') {
		return undefined;
	}
	const match = TIME_RE.exec(value.trim());
	return match ? `${match[1].padStart(2, '0')}:${match[2]}` : undefined;
};

const normalizeHref = (value: unknown): string | undefined => {
	const href = asText(value, 500);
	if (!href) {
		return undefined;
	}
	return /^(https?:\/\/|\/)/i.test(href) && !/^javascript:/i.test(href) ? href : undefined;
};

const statusSlug = (value: unknown): string | undefined => {
	const status = asText(value, 40);
	return status ? status.toLowerCase().replace(/[^a-z0-9]+/g, '-') : undefined;
};

/** Inclusive day list for an event (start date only when the range is invalid). */
function expandDates(event: CalendarEvent): string[] {
	const start = parseIsoDate(event.date);
	const end = event.endDate ? parseIsoDate(event.endDate) : start;
	if (!start || !end || end < start) {
		return [event.date];
	}
	const days = Math.round(
		(Date.parse(`${end}T00:00:00Z`) - Date.parse(`${start}T00:00:00Z`)) / 86_400_000
	);
	if (days < 0 || days > MAX_RANGE_DAYS) {
		return [event.date];
	}
	return Array.from({ length: days + 1 }, (_, index) =>
		new Date(Date.parse(`${start}T00:00:00Z`) + index * 86_400_000).toISOString().slice(0, 10)
	);
}

const EVENT_ORDER = (a: CalendarEvent, b: CalendarEvent): number =>
	a.date.localeCompare(b.date) ||
	(a.start ?? '99:99').localeCompare(b.start ?? '99:99') ||
	a.title.localeCompare(b.title);

const monthLabelOf = (month: string): string => {
	const [year, monthPart] = month.split('-').map(Number);
	return new Intl.DateTimeFormat('en-GB', {
		month: 'long',
		year: 'numeric',
		timeZone: 'UTC',
	}).format(new Date(Date.UTC(year, monthPart - 1, 1)));
};

const agendaLabelOf = (iso: string): string =>
	new Intl.DateTimeFormat('en-GB', {
		weekday: 'short',
		day: 'numeric',
		month: 'short',
		year: 'numeric',
		timeZone: 'UTC',
	}).format(new Date(`${iso}T00:00:00Z`));

/** Build the 5/6 weeks of a month, events attached to every day they cover. */
export function buildMonthGrid(
	month: string,
	weekStart: WeekStart,
	events: CalendarEvent[]
): CalendarDay[][] {
	const [year, monthPart] = month.split('-').map(Number);
	const first = new Date(Date.UTC(year, monthPart - 1, 1));
	const lastDay = new Date(Date.UTC(year, monthPart, 0)).getUTCDate();
	const offset = weekStart === 'mon' ? (first.getUTCDay() + 6) % 7 : first.getUTCDay();
	const weekCount = Math.ceil((offset + lastDay) / 7);

	const byDate = new Map<string, CalendarEvent[]>();
	for (const event of events) {
		for (const iso of expandDates(event)) {
			const bucket = byDate.get(iso) ?? [];
			bucket.push(event);
			byDate.set(iso, bucket);
		}
	}

	const weeks: CalendarDay[][] = [];
	for (let week = 0; week < weekCount; week += 1) {
		const days: CalendarDay[] = [];
		for (let weekday = 0; weekday < 7; weekday += 1) {
			const date = new Date(
				Date.UTC(year, monthPart - 1, 1 - offset + week * 7 + weekday)
			);
			const iso = date.toISOString().slice(0, 10);
			days.push({
				iso,
				day: date.getUTCDate(),
				inMonth: date.getUTCMonth() === monthPart - 1,
				events: (byDate.get(iso) ?? []).sort(EVENT_ORDER),
			});
		}
		weeks.push(days);
	}
	return weeks;
}

/**
 * Normalize any accepted payload into a renderable calendar, or null. Pure and
 * deterministic (UTC, no clock reads) so SSR and tests agree.
 */
export function normalizeCalendarSpec(input: unknown): CalendarSpec | null {
	const source = asObject(input);
	if (!source) {
		return null;
	}
	const rawEvents = Array.isArray(source.events) ? source.events.slice(0, MAX_EVENTS) : [];
	const events: CalendarEvent[] = [];
	for (const raw of rawEvents) {
		const entry = asObject(raw);
		const date = parseIsoDate(entry?.date);
		const title = asText(entry?.title, 120);
		if (!entry || !date || !title) {
			continue;
		}
		events.push({
			date,
			endDate: parseIsoDate(entry.endDate) ?? undefined,
			start: normalizeTime(entry.start),
			end: normalizeTime(entry.end),
			title,
			href: normalizeHref(entry.href),
			location: asText(entry.location, 120),
			status: statusSlug(entry.status),
		});
	}
	events.sort(EVENT_ORDER);

	const declaredMonth =
		typeof source.month === 'string' && MONTH_RE.test(source.month) ? source.month : null;
	const month = declaredMonth ?? events[0]?.date.slice(0, 7) ?? null;
	if (!month) {
		return null;
	}

	const view =
		source.view === 'agenda' || source.view === 'month' ? source.view : ('both' as const);
	const weekStart = source.weekStart === 'sun' ? 'sun' : 'mon';

	const agendaByDate = new Map<string, CalendarEvent[]>();
	for (const event of events) {
		const bucket = agendaByDate.get(event.date) ?? [];
		bucket.push(event);
		agendaByDate.set(event.date, bucket);
	}
	const agenda: AgendaDay[] = [...agendaByDate.entries()]
		.sort(([a], [b]) => a.localeCompare(b))
		.map(([iso, dayEvents]) => ({
			iso,
			label: agendaLabelOf(iso),
			events: dayEvents,
		}));

	return {
		title: asText(source.title, 120),
		month,
		monthLabel: monthLabelOf(month),
		view,
		weekStart,
		icsHref: normalizeHref(source.icsHref),
		events,
		weeks: buildMonthGrid(month, weekStart, events),
		agenda,
	};
}
