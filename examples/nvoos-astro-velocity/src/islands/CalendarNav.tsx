// SPDX-License-Identifier: MIT
/**
 * @fileoverview Progressive-enhancement island for the month grid: roving
 * tabindex and arrow-key focus movement over the server-rendered table.
 */
// ---------------------------------------------------------------------------
// CalendarNav island — progressive enhancement for the month grid
// (Proposal 186 W8, the Proposal 163 Phase 4 arrow-key contract).
//
// The server markup is a real table and stays usable without this island. When
// a page opts in (`interactive: true`), the island adds roving tabindex to the
// day cells and moves focus with the arrow keys. It never changes the markup,
// the content, or the agenda path.
// ---------------------------------------------------------------------------

import { useEffect } from 'react';

import { calendarMoveIndex } from '../lib/calendar/nav';

export default function CalendarNav() {
	useEffect(() => {
		const cleanups: Array<() => void> = [];

		for (const root of Array.from(
			document.querySelectorAll<HTMLElement>('[data-calendar-interactive]')
		)) {
			for (const table of Array.from(
				root.querySelectorAll<HTMLTableElement>('table.calendar__grid')
			)) {
				const cells = Array.from(table.querySelectorAll<HTMLElement>('td.calendar__day'));
				if (cells.length === 0) {
					continue;
				}

				const columns = table.querySelectorAll('thead th').length || 7;
				const firstInMonth = cells.findIndex(
					(cell) => !cell.classList.contains('calendar__day--outside')
				);
				let active = firstInMonth < 0 ? 0 : firstInMonth;

				// One tab stop for the whole grid, on the first in-month day.
				cells.forEach((cell, index) => {
					cell.tabIndex = index === active ? 0 : -1;
				});

				// The wrapper's tab stop is now redundant (and a double stop).
				table.closest<HTMLElement>('.calendar__grid-wrap')?.removeAttribute('tabindex');

				const onKeyDown = (event: KeyboardEvent) => {
					const cell = (event.target as HTMLElement | null)?.closest<HTMLElement>(
						'td.calendar__day'
					);
					if (!cell) {
						return;
					}
					const index = cells.indexOf(cell);
					const next = calendarMoveIndex(index, columns, event.key, cells.length);
					if (next === null) {
						return;
					}
					event.preventDefault();
					active = next;
					cells.forEach((entry, position) => {
						entry.tabIndex = position === next ? 0 : -1;
					});
					cells[next]?.focus();
				};

				table.addEventListener('keydown', onKeyDown);
				cleanups.push(() => table.removeEventListener('keydown', onKeyDown));
			}
		}

		return () => {
			for (const cleanup of cleanups) {
				cleanup();
			}
		};
	}, []);

	return null;
}
