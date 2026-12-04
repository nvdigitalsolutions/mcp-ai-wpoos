// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Contract tests for the ECA/booking calendar (Proposal 163
// Phase 4).
//
// Pins the deterministic half: date validation, event ordering, month-grid
// geometry (week start, leap years, multi-day expansion) and the visible
// fallback. The renderer is a dependency-free Astro component; these tests keep
// its input honest.
// ---------------------------------------------------------------------------

import { describe, expect, it } from 'vitest';
import {
	buildMonthGrid,
	normalizeCalendarSpec,
	parseIsoDate,
} from '../../src/lib/calendar/spec';

describe( 'parseIsoDate', () => {
	it( 'accepts a real date and rejects an impossible one', () => {
		expect( parseIsoDate( '2026-12-05' ) ).toBe( '2026-12-05' );
		expect( parseIsoDate( '2026-02-31' ) ).toBeNull();
		expect( parseIsoDate( '5/12/2026' ) ).toBeNull();
	} );

	it( 'accepts a leap day only in a leap year', () => {
		expect( parseIsoDate( '2028-02-29' ) ).toBe( '2028-02-29' );
		expect( parseIsoDate( '2026-02-29' ) ).toBeNull();
	} );
} );

describe( 'buildMonthGrid', () => {
	it( 'starts a Monday grid on the Monday before the 1st', () => {
		const weeks = buildMonthGrid( '2026-12', 'mon', [] );
		expect( weeks ).toHaveLength( 5 );
		expect( weeks[0][0].iso ).toBe( '2026-11-30' );
		expect( weeks[0][0].inMonth ).toBe( false );
		expect( weeks[0][1].iso ).toBe( '2026-12-01' );
		expect( weeks[0][1].inMonth ).toBe( true );
	} );

	it( 'starts a Sunday grid on the Sunday before the 1st', () => {
		const weeks = buildMonthGrid( '2026-12', 'sun', [] );
		expect( weeks[0][0].iso ).toBe( '2026-11-29' );
	} );

	it( 'keeps 29 February in a leap year', () => {
		const days = buildMonthGrid( '2028-02', 'mon', [] ).flat();
		expect( days.some( ( day ) => day.iso === '2028-02-29' && day.inMonth ) ).toBe( true );
	} );

	it( 'places a multi-day event on every day it covers', () => {
		const weeks = buildMonthGrid( '2026-12', 'mon', [
			{ date: '2026-12-05', endDate: '2026-12-07', title: 'Ski trip' },
		] );
		const days = weeks.flat();
		for ( const iso of [ '2026-12-05', '2026-12-06', '2026-12-07' ] ) {
			expect( days.find( ( day ) => day.iso === iso )?.events ).toHaveLength( 1 );
		}
		expect( days.find( ( day ) => day.iso === '2026-12-08' )?.events ).toHaveLength( 0 );
	} );
} );

describe( 'normalizeCalendarSpec', () => {
	it( 'derives the month from the first event and sorts the agenda', () => {
		const spec = normalizeCalendarSpec( {
			events: [
				{ date: '2026-12-09', title: 'Concert', start: '18:00' },
				{ date: '2026-12-05', title: 'Robotics', start: '09:00' },
			],
		} );
		expect( spec?.month ).toBe( '2026-12' );
		expect( spec?.events.map( ( event ) => event.title ) ).toEqual( [ 'Robotics', 'Concert' ] );
		expect( spec?.agenda ).toHaveLength( 2 );
		expect( spec?.agenda[0].label ).toContain( 'Dec 2026' );
	} );

	it( 'drops entries without a valid date or title', () => {
		const spec = normalizeCalendarSpec( {
			month: '2026-12',
			events: [
				{ date: '2026-02-31', title: 'Impossible' },
				{ date: '2026-12-05' },
				{ date: '2026-12-06', title: 'Kept' },
			],
		} );
		expect( spec?.events.map( ( event ) => event.title ) ).toEqual( [ 'Kept' ] );
	} );

	it( 'normalizes time, status and a safe href', () => {
		const spec = normalizeCalendarSpec( {
			month: '2026-12',
			events: [
				{
					date: '2026-12-05',
					title: 'Match',
					start: '9:05',
					href: 'javascript:alert(1)',
					status: 'Fully Booked',
				},
			],
		} );
		expect( spec?.events[0].start ).toBe( '09:05' );
		expect( spec?.events[0].status ).toBe( 'fully-booked' );
		expect( spec?.events[0].href ).toBeUndefined();
	} );

	it( 'renders an empty month when a month is declared', () => {
		const spec = normalizeCalendarSpec( { month: '2026-12', events: [] } );
		expect( spec?.weeks.length ).toBeGreaterThan( 0 );
		expect( spec?.agenda ).toHaveLength( 0 );
	} );

	it( 'returns null without a month and without events', () => {
		expect( normalizeCalendarSpec( { events: [] } ) ).toBeNull();
		expect( normalizeCalendarSpec( null ) ).toBeNull();
	} );
} );
