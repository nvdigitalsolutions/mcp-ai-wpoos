// SPDX-License-Identifier: MIT
/**
 * @fileoverview Calendar roving-focus movement (Proposal 186 W8): row/column
 * bounds, partial last rows, and non-movement keys.
 */
import { describe, expect, it } from 'vitest';

import { calendarMoveIndex } from '../../src/lib/calendar/nav';

describe('calendarMoveIndex', () => {
	// A 7x3 grid = 21 cells.
	const COLUMNS = 7;
	const TOTAL = 21;

	it('moves right within a row', () => {
		expect(calendarMoveIndex(3, COLUMNS, 'ArrowRight', TOTAL)).toBe(4);
	});

	it('stops at the end of a row', () => {
		expect(calendarMoveIndex(6, COLUMNS, 'ArrowRight', TOTAL)).toBeNull();
		expect(calendarMoveIndex(13, COLUMNS, 'ArrowRight', TOTAL)).toBeNull();
	});

	it('does not wrap past the last cell', () => {
		// 21 cells: index 20 is the last; its row started at 14.
		expect(calendarMoveIndex(20, COLUMNS, 'ArrowRight', TOTAL)).toBeNull();
	});

	it('moves left within a row', () => {
		expect(calendarMoveIndex(9, COLUMNS, 'ArrowLeft', TOTAL)).toBe(8);
	});

	it('stops at the start of a row', () => {
		expect(calendarMoveIndex(7, COLUMNS, 'ArrowLeft', TOTAL)).toBeNull();
		expect(calendarMoveIndex(0, COLUMNS, 'ArrowLeft', TOTAL)).toBeNull();
	});

	it('moves down a row', () => {
		expect(calendarMoveIndex(2, COLUMNS, 'ArrowDown', TOTAL)).toBe(9);
	});

	it('stops at the last row', () => {
		expect(calendarMoveIndex(16, COLUMNS, 'ArrowDown', TOTAL)).toBeNull();
	});

	it('moves up a row', () => {
		expect(calendarMoveIndex(9, COLUMNS, 'ArrowUp', TOTAL)).toBe(2);
	});

	it('stops at the first row', () => {
		expect(calendarMoveIndex(3, COLUMNS, 'ArrowUp', TOTAL)).toBeNull();
	});

	it('Home goes to the start of the row', () => {
		expect(calendarMoveIndex(10, COLUMNS, 'Home', TOTAL)).toBe(7);
	});

	it('End goes to the end of the row', () => {
		expect(calendarMoveIndex(8, COLUMNS, 'End', TOTAL)).toBe(13);
	});

	it('End clamps on a partial last row', () => {
		// 17 cells = 2 full rows + 3.
		expect(calendarMoveIndex(15, COLUMNS, 'End', 17)).toBe(16);
	});

	it('ignores keys that do not move focus', () => {
		expect(calendarMoveIndex(3, COLUMNS, 'PageDown', TOTAL)).toBeNull();
		expect(calendarMoveIndex(3, COLUMNS, 'Enter', TOTAL)).toBeNull();
	});

	it('rejects an out-of-range index or a non-positive column count', () => {
		expect(calendarMoveIndex(-1, COLUMNS, 'ArrowRight', TOTAL)).toBeNull();
		expect(calendarMoveIndex(TOTAL, COLUMNS, 'ArrowRight', TOTAL)).toBeNull();
		expect(calendarMoveIndex(3, 0, 'ArrowRight', TOTAL)).toBeNull();
		expect(calendarMoveIndex(3, COLUMNS, 'ArrowRight', 0)).toBeNull();
	});
});
