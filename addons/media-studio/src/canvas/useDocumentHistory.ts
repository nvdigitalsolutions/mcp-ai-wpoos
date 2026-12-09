// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview React binding for the canvas undo/redo history.
 *
 * Exposes undo/redo callbacks plus can-undo and can-redo flags to the studio shell.
 */

import { useCallback, useMemo, useState } from 'react';
import {
	canRedo,
	canUndo,
	commitHistory,
	createHistory,
	redoHistory,
	undoHistory,
	type HistoryState,
} from './history';

export interface DocumentHistory< T > {
	present: T | null;
	commit: ( next: T | ( ( current: T ) => T ), key?: string ) => void;
	reset: ( next: T | null ) => void;
	undo: () => void;
	redo: () => void;
	canUndo: boolean;
	canRedo: boolean;
}

export function useDocumentHistory< T >( initial: T | null = null ): DocumentHistory< T > {
	const [ state, setState ] = useState< HistoryState< T | null > >( () => createHistory( initial ) );

	const commit = useCallback( ( next: T | ( ( current: T ) => T ), key = '' ) => {
		setState( ( current ) => {
			const value =
				typeof next === 'function'
					? ( next as ( value: T ) => T )( current.present as T )
					: next;

			return commitHistory( current, value, key );
		} );
	}, [] );

	const reset = useCallback( ( next: T | null ) => {
		setState( createHistory( next ) );
	}, [] );

	const undo = useCallback( () => setState( ( current ) => undoHistory( current ) ), [] );
	const redo = useCallback( () => setState( ( current ) => redoHistory( current ) ), [] );

	return useMemo(
		() => ( {
			present: state.present,
			commit,
			reset,
			undo,
			redo,
			canUndo: canUndo( state ),
			canRedo: canRedo( state ),
		} ),
		[ state, commit, reset, undo, redo ]
	);
}
