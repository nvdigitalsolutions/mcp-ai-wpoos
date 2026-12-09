// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * @fileoverview Unit tests for canvas undo/redo history coalescing.
 */

import { describe, expect, it } from 'vitest';
import {
	canRedo,
	canUndo,
	commitHistory,
	createHistory,
	redoHistory,
	undoHistory,
} from '../history';

describe( 'canvas history', () => {
	it( 'pushes snapshots and undoes/redoes them', () => {
		let state = createHistory( 'a' );
		state = commitHistory( state, 'b' );

		expect( state.present ).toBe( 'b' );
		expect( canUndo( state ) ).toBe( true );

		state = undoHistory( state );
		expect( state.present ).toBe( 'a' );
		expect( canRedo( state ) ).toBe( true );

		state = redoHistory( state );
		expect( state.present ).toBe( 'b' );
	} );

	it( 'coalesces rapid commits with the same key', () => {
		let state = createHistory( { x: 0 } );
		state = commitHistory( state, { x: 1 }, 'drag', 1000 );
		state = commitHistory( state, { x: 2 }, 'drag', 1100 );
		state = commitHistory( state, { x: 3 }, 'drag', 1200 );

		expect( state.past ).toHaveLength( 1 );
		expect( state.present ).toEqual( { x: 3 } );
	} );

	it( 'does not coalesce different keys or late commits', () => {
		let state = createHistory( 0 );
		state = commitHistory( state, 1, 'a', 1000 );
		state = commitHistory( state, 2, 'b', 1100 );
		state = commitHistory( state, 3, 'b', 3000 );

		expect( state.past ).toHaveLength( 3 );
	} );

	it( 'ignores identical references', () => {
		const state = createHistory( 'a' );

		expect( commitHistory( state, 'a' ) ).toBe( state );
	} );

	it( 'leaves empty histories unchanged', () => {
		const state = createHistory( 'a' );

		expect( undoHistory( state ) ).toBe( state );
		expect( redoHistory( state ) ).toBe( state );
	} );
} );
