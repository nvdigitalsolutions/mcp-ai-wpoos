// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview ConversationThread behaviour tests (Proposal 195 S3).
 *
 * Pins the closed WhatsApp window path: the gate payload renders, the
 * template retry re-sends with allow_template, and the thread still marks
 * itself seen.
 */

import { describe, it, expect, vi, afterEach } from 'vitest';
import { render, screen, cleanup, fireEvent, waitFor } from '@testing-library/react';

import { ConversationThread } from '../features/crm/components/ConversationThread';

const ENDPOINT = 'https://example.com/wp-json/mcp-ai-pro/v1/crm';

function json( payload: unknown, ok = true, status = 200 ): Response {
	return {
		ok,
		status,
		json: async () => payload,
	} as Response;
}

afterEach( () => {
	cleanup();
	vi.restoreAllMocks();
} );

describe( 'ConversationThread', () => {
	it( 'renders the thread and marks it seen', async () => {
		const seen: number[] = [];
		global.fetch = vi.fn( ( input: RequestInfo | URL, init?: RequestInit ) => {
			const url = String( input );
			const method = init?.method ?? 'GET';

			if ( url.includes( '/messages' ) ) {
				return Promise.resolve(
					json( {
						items: [
							{
								id: 7,
								body: 'Do you ship to Malta?',
								channel: 'whatsapp',
								sender_name: 'Amina',
								logged_at: '2026-01-01T00:00:00Z',
							},
						],
					} )
				);
			}
			if ( url.includes( '/seen' ) && 'POST' === method ) {
				return Promise.resolve( json( { success: true, unread: 2 } ) );
			}
			return Promise.resolve( json( {} ) );
		} ) as unknown as typeof fetch;

		render(
			<ConversationThread
				contactId={ 4 }
				channel="whatsapp"
				contactName="Amina"
				endpoint={ ENDPOINT }
				nonce="n"
				onSeen={ ( unread ) => seen.push( unread ) }
			/>
		);

		await screen.findByText( 'Do you ship to Malta?' );

		await waitFor( () => expect( seen ).toEqual( [ 2 ] ) );
	} );

	it( 'offers the template retry when the WhatsApp window is closed', async () => {
		const replyBodies: Record< string, unknown >[] = [];

		global.fetch = vi.fn( ( input: RequestInfo | URL, init?: RequestInit ) => {
			const url = String( input );
			const method = init?.method ?? 'GET';

			if ( url.includes( '/messages' ) ) {
				return Promise.resolve( json( { items: [] } ) );
			}
			if ( url.includes( '/seen' ) ) {
				return Promise.resolve( json( { success: true, unread: 1 } ) );
			}
			if ( url.includes( '/reply' ) ) {
				replyBodies.push( JSON.parse( String( init?.body ?? '{}' ) ) );

				if ( replyBodies.length === 1 ) {
					return Promise.resolve(
						json(
							{
								code: 'wp_mcp_ai_crm_gate_blocked',
								message: 'This message did not pass the pre-send gate.',
								data: {
									status: 409,
									channel: 'whatsapp',
									gate: {
										code: 'wp_mcp_ai_crm_gate_blocked',
										codes: [ 'whatsapp_window_closed' ],
										reasons: [
											{ code: 'whatsapp_window_closed', detail: 'The 24-hour window is closed.' },
										],
										template_available: true,
									},
								},
							},
							false,
							409
						)
					);
				}

				return Promise.resolve( json( { success: true } ) );
			}

			return Promise.resolve( json( {} ) );
		} ) as unknown as typeof fetch;

		render(
			<ConversationThread
				contactId={ 4 }
				channel="whatsapp"
				contactName="Amina"
				endpoint={ ENDPOINT }
				nonce="n"
			/>
		);

		fireEvent.change( screen.getByLabelText( 'Reply' ), {
			target: { value: 'Free-form reply' },
		} );
		fireEvent.click( screen.getByRole( 'button', { name: 'Send reply' } ) );

		await screen.findByText( 'The 24-hour window is closed.' );
		expect( screen.getByText( /whatsapp_window_closed/ ) ).toBeTruthy();

		fireEvent.click( screen.getByRole( 'button', { name: 'Send as an approved template' } ) );

		await screen.findByText( 'Reply sent.' );

		expect( replyBodies ).toHaveLength( 2 );
		expect( replyBodies[ 0 ] ).toEqual( { channel: 'whatsapp', message: 'Free-form reply' } );
		expect( replyBodies[ 1 ] ).toEqual( {
			channel: 'whatsapp',
			message: 'Free-form reply',
			allow_template: true,
		} );
	} );

	it( 'requires a subject before an email reply is sent', async () => {
		const replyBodies: Record< string, unknown >[] = [];

		global.fetch = vi.fn( ( input: RequestInfo | URL, init?: RequestInit ) => {
			const url = String( input );

			if ( url.includes( '/messages' ) ) {
				return Promise.resolve( json( { items: [] } ) );
			}
			if ( url.includes( '/seen' ) ) {
				return Promise.resolve( json( { success: true, unread: 0 } ) );
			}
			if ( url.includes( '/reply' ) ) {
				replyBodies.push( JSON.parse( String( init?.body ?? '{}' ) ) );
				return Promise.resolve( json( { success: true } ) );
			}

			return Promise.resolve( json( {} ) );
		} ) as unknown as typeof fetch;

		render(
			<ConversationThread contactId={ 4 } channel="email" endpoint={ ENDPOINT } nonce="n" />
		);

		fireEvent.change( screen.getByLabelText( 'Reply' ), {
			target: { value: 'Thanks!' },
		} );
		fireEvent.click( screen.getByRole( 'button', { name: 'Send reply' } ) );

		await screen.findByText( 'An email reply needs a subject.' );
		expect( replyBodies ).toHaveLength( 0 );
	} );
} );
