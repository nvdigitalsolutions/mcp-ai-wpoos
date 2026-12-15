// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview DealBoard behaviour tests (Proposal 195 S1).
 *
 * Pins the two move paths: the pointer drag (dataTransfer) and the keyboard
 * "Move to…" select — the WCAG 2.5.7 dragging alternative.
 */

import { describe, it, expect, vi, afterEach } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';

import { DealBoard, groupByStage } from '../features/crm/components/DealBoard';
import type { CrmDeal } from '../features/crm/api/deals';

function deal( overrides: Partial< CrmDeal > = {} ): CrmDeal {
	return {
		id: 1,
		title: 'Big deal',
		amount: 1200,
		currency: 'USD',
		stage: 'prospecting',
		probability: 0.2,
		lead_id: 4,
		contact_id: 4,
		owner_id: 0,
		close_date: '',
		lost_reason: '',
		notes: '',
		created_at: '',
		updated_at: '',
		...overrides,
	};
}

afterEach( () => {
	cleanup();
	vi.restoreAllMocks();
} );

describe( 'DealBoard', () => {
	it( 'renders one labelled column per stage with counts', () => {
		render(
			<MemoryRouter>
				<DealBoard
					stages={ [ 'prospecting', 'proposal' ] }
					deals={ [ deal(), deal( { id: 2, title: 'Second', stage: 'proposal' } ) ] }
					onMove={ vi.fn() }
				/>
			</MemoryRouter>
		);

		expect( screen.getByRole( 'region', { name: /prospecting/i } ) ).toBeTruthy();
		expect( screen.getByRole( 'region', { name: /proposal/i } ) ).toBeTruthy();
		expect( screen.getAllByText( /1 deals/ ) ).toHaveLength( 2 );
		expect( screen.getByText( 'Big deal' ) ).toBeTruthy();
	} );

	it( 'links each card to the deal detail route', () => {
		render(
			<MemoryRouter>
				<DealBoard stages={ [ 'prospecting' ] } deals={ [ deal() ] } onMove={ vi.fn() } />
			</MemoryRouter>
		);

		const link = screen.getByRole( 'link', { name: 'Big deal' } ) as HTMLAnchorElement;
		expect( link.getAttribute( 'href' ) ).toBe( '/crm/deals/1' );
	} );

	it( 'moves a deal through the keyboard-operable select', () => {
		const onMove = vi.fn();
		render(
			<MemoryRouter>
				<DealBoard
					stages={ [ 'prospecting', 'proposal' ] }
					deals={ [ deal() ] }
					onMove={ onMove }
				/>
			</MemoryRouter>
		);

		const select = screen.getByLabelText( /move "big deal"/i ) as HTMLSelectElement;
		fireEvent.change( select, { target: { value: 'proposal' } } );

		expect( onMove ).toHaveBeenCalledWith( 1, 'proposal' );
	} );

	it( 'moves a deal through the drag path', () => {
		const onMove = vi.fn();
		render(
			<MemoryRouter>
				<DealBoard
					stages={ [ 'prospecting', 'proposal' ] }
					deals={ [ deal() ] }
					onMove={ onMove }
				/>
			</MemoryRouter>
		);

		const card = screen.getByText( 'Big deal' ).closest( 'li' ) as HTMLLIElement;
		const target = screen.getByRole( 'region', { name: /proposal/i } );

		const data = new Map< string, string >();
		const dataTransfer = {
			setData: ( type: string, value: string ) => data.set( type, value ),
			getData: ( type: string ) => data.get( type ) ?? '',
			effectAllowed: '',
			dropEffect: '',
		};

		fireEvent.dragStart( card, { dataTransfer } );
		fireEvent.dragOver( target, { dataTransfer } );
		fireEvent.drop( target, { dataTransfer } );

		expect( onMove ).toHaveBeenCalledWith( 1, 'proposal' );
	} );

	it( 'ignores a drop onto the deal’s current stage', () => {
		const onMove = vi.fn();
		render(
			<MemoryRouter>
				<DealBoard stages={ [ 'prospecting' ] } deals={ [ deal() ] } onMove={ onMove } />
			</MemoryRouter>
		);

		const card = screen.getByText( 'Big deal' ).closest( 'li' ) as HTMLLIElement;
		const target = screen.getByRole( 'region', { name: /prospecting/i } );

		const data = new Map< string, string >();
		const dataTransfer = {
			setData: ( type: string, value: string ) => data.set( type, value ),
			getData: ( type: string ) => data.get( type ) ?? '',
			effectAllowed: '',
			dropEffect: '',
		};

		fireEvent.dragStart( card, { dataTransfer } );
		fireEvent.drop( target, { dataTransfer } );

		expect( onMove ).not.toHaveBeenCalled();
	} );
} );

describe( 'groupByStage', () => {
	it( 'orders buckets by the supplied stage list', () => {
		const groups = groupByStage(
			[ deal( { id: 1, stage: 'proposal' } ), deal( { id: 2, stage: 'prospecting' } ) ],
			[ 'prospecting', 'proposal' ]
		);

		expect( Array.from( groups.keys() ) ).toEqual( [ 'prospecting', 'proposal' ] );
		expect( groups.get( 'prospecting' ) ).toHaveLength( 1 );
		expect( groups.get( 'proposal' ) ).toHaveLength( 1 );
	} );
} );
