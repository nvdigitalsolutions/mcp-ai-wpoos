// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Booking spec unit tests — the pure reservation-form contract.
//
// These pin the decisions that are expensive to rediscover: real-calendar
// dates, `H:i` slots only, locale-independent labels, a same-origin-only
// return path, and a normaliser that never hands the component a
// half-populated slot list.
// ---------------------------------------------------------------------------

import { describe, expect, it } from 'vitest';
import {
	MAX_PARTY,
	bookingSpecFromEnv,
	bookingSpecFromNode,
	buildAvailabilityUrl,
	formatSlotLabel,
	isIsoDate,
	isSlot,
	normalizeAvailability,
	partySizes,
	readAvailabilityBase,
	safeReturnPath,
	todayIso,
} from '../../src/lib/booking/spec';

describe('isIsoDate', () => {
	it('accepts a real date', () => {
		expect(isIsoDate('2026-12-04')).toBe(true);
		expect(isIsoDate('2028-02-29')).toBe(true);
	});

	it('refuses a malformed or impossible date', () => {
		expect(isIsoDate('2026-2-4')).toBe(false);
		expect(isIsoDate('2026-02-31')).toBe(false);
		expect(isIsoDate('2027-02-29')).toBe(false);
		expect(isIsoDate('')).toBe(false);
		expect(isIsoDate(null)).toBe(false);
	});
});

describe('isSlot', () => {
	it('accepts 24-hour H:i', () => {
		expect(isSlot('00:00')).toBe(true);
		expect(isSlot('09:30')).toBe(true);
		expect(isSlot('23:59')).toBe(true);
	});

	it('refuses anything else', () => {
		expect(isSlot('9:30')).toBe(false);
		expect(isSlot('24:00')).toBe(false);
		expect(isSlot('12:60')).toBe(false);
		expect(isSlot('noon')).toBe(false);
	});
});

describe('formatSlotLabel', () => {
	it('formats the meridiem boundary correctly', () => {
		expect(formatSlotLabel('00:00')).toBe('12:00 am');
		expect(formatSlotLabel('09:05')).toBe('9:05 am');
		expect(formatSlotLabel('12:00')).toBe('12:00 pm');
		expect(formatSlotLabel('18:30')).toBe('6:30 pm');
	});

	it('returns an empty string for an invalid slot', () => {
		expect(formatSlotLabel('25:00')).toBe('');
	});
});

describe('partySizes', () => {
	it('counts 1..max', () => {
		expect(partySizes(4)).toEqual([1, 2, 3, 4]);
	});

	it('clamps to the route bounds', () => {
		expect(partySizes(0)).toEqual([1]);
		expect(partySizes(99)).toHaveLength(MAX_PARTY);
	});

	it('falls back to 8 on a non-number', () => {
		expect(partySizes(Number.NaN)).toEqual([1, 2, 3, 4, 5, 6, 7, 8]);
	});
});

describe('readAvailabilityBase', () => {
	it('is undefined when unset or blank', () => {
		expect(readAvailabilityBase({})).toBeUndefined();
		expect(readAvailabilityBase({ NVOOS_AVAILABILITY_URL: '   ' })).toBeUndefined();
	});

	it('strips trailing slashes', () => {
		expect(
			readAvailabilityBase({ NVOOS_AVAILABILITY_URL: 'https://cms.example/wp-json/nvoos-forge/v1/' })
		).toBe('https://cms.example/wp-json/nvoos-forge/v1');
	});
});

describe('buildAvailabilityUrl', () => {
	it('appends the route to a namespace base', () => {
		expect(
			buildAvailabilityUrl('https://cms.example/wp-json/nvoos-forge/v1', {
				date: '2026-12-10',
				partySize: 4,
			})
		).toBe(
			'https://cms.example/wp-json/nvoos-forge/v1/availability?mode=reservation&date=2026-12-10&partySize=4'
		);
	});

	it('accepts a full endpoint', () => {
		expect(
			buildAvailabilityUrl('https://cms.example/v1/availability', {
				date: '2026-12-10',
				partySize: 2,
			})
		).toContain('/v1/availability?');
	});

	it('forwards the venue only when set', () => {
		const withVenue = buildAvailabilityUrl('https://x.test/v1', {
			date: '2026-12-10',
			partySize: 2,
			venue: 'Terrace',
		});
		expect(withVenue).toContain('venue=Terrace');

		const without = buildAvailabilityUrl('https://x.test/v1', {
			date: '2026-12-10',
			partySize: 2,
		});
		expect(without).not.toContain('venue=');
	});
});

describe('normalizeAvailability', () => {
	const base = {
		mode: 'reservation',
		date: '2026-12-10',
		timezone: 'Asia/Colombo',
		venue: 'main',
		partySize: 4,
		slots: ['18:00', '18:30', '18:00'],
	};

	it('keeps valid slots once, in order', () => {
		expect(normalizeAvailability(base)).toEqual({
			date: '2026-12-10',
			timezone: 'Asia/Colombo',
			venue: 'main',
			partySize: 4,
			slots: ['18:00', '18:30'],
		});
	});

	it('drops malformed slots instead of failing the day', () => {
		expect(normalizeAvailability({ ...base, slots: ['18:00', 'eight', 42] })?.slots).toEqual([
			'18:00',
		]);
	});

	it('refuses another mode or a missing date', () => {
		expect(normalizeAvailability({ ...base, mode: 'eca' })).toBeUndefined();
		expect(normalizeAvailability({ ...base, date: '2026-13-01' })).toBeUndefined();
	});

	it('refuses a non-object', () => {
		expect(normalizeAvailability(null)).toBeUndefined();
		expect(normalizeAvailability('ok')).toBeUndefined();
	});
});

describe('bookingSpecFromNode', () => {
	it('refuses a non-booking node', () => {
		expect(bookingSpecFromNode({ _type: 'calendar' })).toBeUndefined();
		expect(bookingSpecFromNode(null)).toBeUndefined();
	});

	it('reads the authored fields', () => {
		expect(
			bookingSpecFromNode({
				_type: 'booking',
				title: '  Sunday lunch ',
				intro: 'Twelve seats, one sitting.',
				venue: 'The Terrace',
				maxPartySize: 6,
				formId: '11199',
			})
		).toEqual({
			title: 'Sunday lunch',
			intro: 'Twelve seats, one sitting.',
			venue: 'The Terrace',
			maxPartySize: 6,
			formId: '11199',
		});
	});

	it('defaults the title and clamps the party size', () => {
		const spec = bookingSpecFromNode({ _type: 'booking', maxPartySize: 999 });
		expect(spec?.title).toBe('Book a table');
		expect(spec?.maxPartySize).toBe(MAX_PARTY);
	});

	it('never accepts a non-numeric form id', () => {
		expect(bookingSpecFromNode({ _type: 'booking', formId: 'contact' })?.formId).toBeUndefined();
	});
});

describe('bookingSpecFromEnv', () => {
	it('reads the standalone surface config', () => {
		expect(
			bookingSpecFromEnv({
				NVOOS_BOOKING_TITLE: 'Reserve a table',
				NVOOS_BOOKING_FORM_ID: '222',
				NVOOS_BOOKING_MAX_PARTY: '10',
			})
		).toMatchObject({ title: 'Reserve a table', formId: '222', maxPartySize: 10 });
	});

	it('ignores a bad form id', () => {
		expect(bookingSpecFromEnv({ NVOOS_BOOKING_FORM_ID: 'x' }).formId).toBeUndefined();
	});
});

describe('safeReturnPath', () => {
	it('accepts a rooted path and drops the query', () => {
		expect(safeReturnPath('/bookings/')).toBe('/bookings/');
		expect(safeReturnPath('/bookings/?error=1')).toBe('/bookings/');
	});

	it('refuses another origin or a scheme', () => {
		expect(safeReturnPath('//evil.example/')).toBeUndefined();
		expect(safeReturnPath('https://evil.example/')).toBeUndefined();
		expect(safeReturnPath('bookings/')).toBeUndefined();
		expect(safeReturnPath(undefined)).toBeUndefined();
	});
});

describe('todayIso', () => {
	it('uses the service timezone', () => {
		const noonUtc = new Date('2026-12-04T12:00:00Z');
		expect(todayIso(noonUtc, 'UTC')).toBe('2026-12-04');
		// Asia/Colombo is UTC+5:30 — already the 5th at 12:00Z.
		expect(todayIso(noonUtc, 'Asia/Colombo')).toBe('2026-12-04');
		expect(todayIso(new Date('2026-12-04T20:00:00Z'), 'Asia/Colombo')).toBe('2026-12-05');
	});

	it('falls back to UTC on an unknown zone', () => {
		expect(todayIso(new Date('2026-12-04T12:00:00Z'), 'Not/AZone')).toBe('2026-12-04');
	});
});
