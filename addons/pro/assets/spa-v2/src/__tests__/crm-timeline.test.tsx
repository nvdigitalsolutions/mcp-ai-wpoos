// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview TimelineList behaviour tests (Proposal 195 S2).
 *
 * Pins cursor paging (append, never replace) and the filter refetch.
 */

import { describe, it, expect, vi, afterEach } from 'vitest';
import { render, screen, cleanup, fireEvent, waitFor } from '@testing-library/react';

import { TimelineList } from '../features/crm/components/TimelineList';

const ENDPOINT = 'https://example.com/wp-json/mcp-ai-pro/v1/crm';

function entry( id: string, summary: string, type = 'note' ): Record< string, unknown > {
	return {
		id,
		contact_id: 4,
		occurred_at: '2026-01-01T00:00:00Z',
		type,
		direction: 'internal',
		channel: '',
		summary,
		body_excerpt: '',
		actor: 'user',
		source: 'activity',
		source_id: id,
		thread_id: null,
		meta: {},
	};
}

function json( payload: unknown ): Response {
	return {
		ok: true,
		status: 200,
		json: async () => payload,
	} as Response;
}

afterEach( () => {
	cleanup();
	vi.restoreAllMocks();
} );

describe( 'TimelineList', () => {
	it( 'appends the next page instead of replacing the first', async () => {
		const calls: string[] = [];
		global.fetch = vi.fn( ( input: RequestInfo | URL ) => {
			const url = String( input );
			calls.push( url );

			return Promise.resolve(
				json(
					url.includes( 'cursor=c2' )
						? { entries: [ entry( '2', 'Second entry' ) ], next_cursor: null }
						: { entries: [ entry( '1', 'First entry' ) ], next_cursor: 'c2' }
				)
			);
		} ) as unknown as typeof fetch;

		render( <TimelineList contactId={ 4 } endpoint={ ENDPOINT } nonce="n" /> );

		await screen.findByText( 'First entry' );

		fireEvent.click( screen.getByRole( 'button', { name: 'Load more' } ) );

		await screen.findByText( 'Second entry' );

		expect( screen.getByText( 'First entry' ) ).toBeTruthy();
		expect( calls.some( ( url ) => url.includes( 'cursor=c2' ) ) ).toBe( true );
		expect( screen.queryByRole( 'button', { name: 'Load more' } ) ).toBeNull();
	} );

	it( 'refetches from the first page when the type filter changes', async () => {
		const calls: string[] = [];
		global.fetch = vi.fn( ( input: RequestInfo | URL ) => {
			const url = String( input );
			calls.push( url );

			return Promise.resolve(
				json( {
					entries: url.includes( 'types=email' )
						? [ entry( '9', 'Email entry', 'email' ) ]
						: [ entry( '1', 'Note entry' ) ],
					next_cursor: null,
				} )
			);
		} ) as unknown as typeof fetch;

		render( <TimelineList contactId={ 4 } endpoint={ ENDPOINT } nonce="n" showFilters /> );

		await screen.findByText( 'Note entry' );

		fireEvent.change( screen.getByDisplayValue( 'All types' ), {
			target: { value: 'email' },
		} );

		await screen.findByText( 'Email entry' );

		expect( calls.some( ( url ) => url.includes( 'types=email' ) ) ).toBe( true );
		expect( screen.queryByText( 'Note entry' ) ).toBeNull();
	} );

	it( 'renders the empty label when there are no entries', async () => {
		global.fetch = vi.fn( () =>
			Promise.resolve( json( { entries: [], next_cursor: null } ) )
		) as unknown as typeof fetch;

		render(
			<TimelineList
				contactId={ 4 }
				endpoint={ ENDPOINT }
				nonce="n"
				fixedTypes="campaign"
				emptyLabel="No campaign touches recorded yet."
			/>
		);

		await screen.findByText( 'No campaign touches recorded yet.' );
	} );

	it( 'shows which sources failed without hiding the entries', async () => {
		global.fetch = vi.fn( () =>
			Promise.resolve(
				json( {
					entries: [ entry( '1', 'Surviving entry' ) ],
					next_cursor: null,
					source_errors: { message: 'boom' },
				} )
			)
		) as unknown as typeof fetch;

		render( <TimelineList contactId={ 4 } endpoint={ ENDPOINT } nonce="n" /> );

		await screen.findByText( 'Surviving entry' );
		expect( screen.getByText( /some timeline sources failed: message/i ) ).toBeTruthy();
	} );
} );
