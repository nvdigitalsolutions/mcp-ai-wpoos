// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Undo/redo history for the canvas document.
 *
 * Commits are immutable document snapshots. Consecutive drag/scale commits coalesce under the same `key`, so one pointer gesture produces one undo step.
 */

export interface HistoryState< T > {
	past: T[];
	present: T;
	future: T[];
	last_key: string;
	last_at: number;
}

const COALESCE_MS = 600;

export function createHistory< T >( present: T ): HistoryState< T > {
	return { past: [], present, future: [], last_key: '', last_at: 0 };
}

export function commitHistory< T >(
	state: HistoryState< T >,
	next: T,
	key = '',
	now = Date.now()
): HistoryState< T > {
	if ( next === state.present ) {
		return state;
	}

	const coalesce = key !== '' && key === state.last_key && now - state.last_at < COALESCE_MS;

	if ( coalesce ) {
		return { ...state, present: next, last_at: now };
	}

	return {
		past: [ ...state.past, state.present ].slice( -100 ),
		present: next,
		future: [],
		last_key: key,
		last_at: now,
	};
}

export function undoHistory< T >( state: HistoryState< T > ): HistoryState< T > {
	if ( state.past.length === 0 ) {
		return state;
	}

	const previous = state.past[ state.past.length - 1 ];

	return {
		past: state.past.slice( 0, -1 ),
		present: previous,
		future: [ state.present, ...state.future ].slice( 0, 100 ),
		last_key: '',
		last_at: 0,
	};
}

export function redoHistory< T >( state: HistoryState< T > ): HistoryState< T > {
	if ( state.future.length === 0 ) {
		return state;
	}

	const next = state.future[ 0 ];

	return {
		past: [ ...state.past, state.present ].slice( -100 ),
		present: next,
		future: state.future.slice( 1 ),
		last_key: '',
		last_at: 0,
	};
}

export function canUndo< T >( state: HistoryState< T > ): boolean {
	return state.past.length > 0;
}

export function canRedo< T >( state: HistoryState< T > ): boolean {
	return state.future.length > 0;
}
