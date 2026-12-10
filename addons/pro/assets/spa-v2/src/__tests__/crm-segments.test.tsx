// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Segment builder and preview render tests (Proposal 195 S4).
 *
 * Pins the rule shape the builder emits and the always-visible
 * scanned/truncated signals on the preview.
 */

import { describe, it, expect, vi, afterEach } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';

import { SegmentBuilder } from '../features/crm/components/SegmentBuilder';
import { AudiencePreview } from '../features/crm/components/AudiencePreview';
import type { CrmSegmentSavePayload } from '../features/crm/api/segments';

afterEach( () => {
	cleanup();
	vi.restoreAllMocks();
} );

describe( 'SegmentBuilder', () => {
	it( 'emits one all-group for the default condition', () => {
		const onSave = vi.fn();
		render( <SegmentBuilder onSave={ onSave } /> );

		fireEvent.change( screen.getByLabelText( 'Name' ), { target: { value: 'VIP' } } );
		fireEvent.click( screen.getByRole( 'button', { name: 'Save segment' } ) );

		expect( onSave ).toHaveBeenCalledTimes( 1 );

		const payload = onSave.mock.calls[ 0 ][ 0 ] as CrmSegmentSavePayload;

		expect( payload.name ).toBe( 'VIP' );
		expect( payload.match ).toBe( 'all' );
		expect( payload.groups ).toHaveLength( 1 );
		expect( payload.groups[ 0 ].conditions ).toEqual( [
			{ field: 'lifecycle_stage', operator: 'equals', value: 'customer' },
		] );
	} );

	it( 'adds a second condition and keeps it in the same group', () => {
		const onSave = vi.fn();
		render( <SegmentBuilder onSave={ onSave } /> );

		fireEvent.change( screen.getByLabelText( 'Name' ), { target: { value: 'Scored' } } );
		fireEvent.click( screen.getByRole( 'button', { name: 'Add condition' } ) );

		const fields = screen.getAllByLabelText( 'Field' );
		const operators = screen.getAllByLabelText( 'Operator' );
		const values = screen.getAllByLabelText( 'Value' );

		fireEvent.change( fields[ 1 ], { target: { value: 'lead_score' } } );
		fireEvent.change( operators[ 1 ], { target: { value: 'gte' } } );
		fireEvent.change( values[ 1 ], { target: { value: '50' } } );

		fireEvent.click( screen.getByRole( 'button', { name: 'Save segment' } ) );

		const payload = onSave.mock.calls[ 0 ][ 0 ] as CrmSegmentSavePayload;

		expect( payload.groups[ 0 ].conditions ).toHaveLength( 2 );
		expect( payload.groups[ 0 ].conditions[ 1 ] ).toEqual( {
			field: 'lead_score',
			operator: 'gte',
			value: '50',
		} );
	} );

	it( 'refuses to save without a name', () => {
		const onSave = vi.fn();
		render( <SegmentBuilder onSave={ onSave } /> );

		fireEvent.click( screen.getByRole( 'button', { name: 'Save segment' } ) );

		expect( onSave ).not.toHaveBeenCalled();
		expect( screen.getByText( 'Give the segment a name.' ) ).toBeTruthy();
	} );
} );

describe( 'AudiencePreview', () => {
	it( 'always shows the scanned count and the truncation warning', () => {
		render(
			<AudiencePreview
				preview={ {
					segment_id: 'vip',
					rule_hash: 'abc',
					count: 3,
					sample: [ { id: 1 }, { id: 2 }, { id: 3 } ],
					scanned: 2000,
					truncated: true,
					taken_at: '',
				} }
			/>
		);

		expect( screen.getByText( '3 matching contacts' ) ).toBeTruthy();
		expect( screen.getByText( /Scanned 2000 contacts/ ) ).toBeTruthy();
		expect( screen.getByText( /scan was capped/i ) ).toBeTruthy();
	} );

	it( 'renders the empty prompt without a preview', () => {
		render( <AudiencePreview preview={ null } /> );

		expect( screen.getByText( /Choose a saved segment/i ) ).toBeTruthy();
	} );
} );
