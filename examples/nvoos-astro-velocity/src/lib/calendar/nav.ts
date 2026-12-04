// SPDX-License-Identifier: MIT
// ---------------------------------------------------------------------------
// @fileoverview Roving-focus movement for the month grid (Proposal 186 W8).
//
// The calendar stays a real table: every day cell is a `<td>` and the island
// only moves DOM focus. This module is the pure part — given the current cell,
// the column count and the key, return the next index or null when the key
// does not move focus (so the handler can leave the event alone).
// ---------------------------------------------------------------------------

export type CalendarNavKey =
	| 'ArrowRight'
	| 'ArrowLeft'
	| 'ArrowDown'
	| 'ArrowUp'
	| 'Home'
	| 'End';

/** The next focusable cell index, or null when the key is not a move. */
export function calendarMoveIndex(
	current: number,
	columns: number,
	key: string,
	total: number
): number | null {
	if (columns <= 0 || total <= 0 || current < 0 || current >= total) {
		return null;
	}

	const rowStart = current - (current % columns);

	switch (key) {
		case 'ArrowRight': {
			const next = current + 1;
			return next < total && current % columns !== columns - 1 ? next : null;
		}
		case 'ArrowLeft':
			return current % columns === 0 ? null : current - 1;
		case 'ArrowDown': {
			const next = current + columns;
			return next < total ? next : null;
		}
		case 'ArrowUp': {
			const next = current - columns;
			return next >= 0 ? next : null;
		}
		case 'Home':
			return rowStart;
		case 'End':
			return Math.min(rowStart + columns - 1, total - 1);
		default:
			return null;
	}
}
