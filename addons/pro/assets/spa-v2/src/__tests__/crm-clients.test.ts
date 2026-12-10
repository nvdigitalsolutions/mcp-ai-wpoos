// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * CRM client contract tests (Proposal 195 S1).
 */

import { describe, it, expect, vi, afterEach } from 'vitest';

import { ContactsClient } from '../features/crm/api/contacts';
import { CompaniesClient } from '../features/crm/api/companies';
import { DealsClient } from '../features/crm/api/deals';

const CRM = 'https://example.com/wp-json/mcp-ai-pro/v1/crm';

function mockFetch( payload: unknown, ok = true ): void {
	global.fetch = vi.fn( () =>
		Promise.resolve( {
			ok,
			status: ok ? 200 : 403,
			json: () => Promise.resolve( payload ),
		} as Response )
	) as unknown as typeof fetch;
}

afterEach( () => {
	vi.restoreAllMocks();
} );

describe( 'ContactsClient', () => {
	it( 'lists contacts with search, pagination and hydration defaults', async () => {
		const calls: string[] = [];
		global.fetch = vi.fn( ( input: RequestInfo | URL ) => {
			calls.push( String( input ) );
			return Promise.resolve( {
				ok: true,
				status: 200,
				json: () =>
					Promise.resolve( {
						items: [
							{
								id: 9,
								full_name: 'Amina Yusuf',
								email: 'amina@example.test',
								lead_score: '72',
								tags: [ 'vip' ],
							},
						],
						total: 1,
						page: 2,
						per_page: 25,
					} ),
			} as Response );
		} ) as unknown as typeof fetch;

		const client = new ContactsClient( { endpoint: CRM, nonce: 'n' } );
		const envelope = await client.list( { search: 'amina', page: 2 } );

		expect( calls[ 0 ] ).toContain( '/crm/contacts' );
		expect( calls[ 0 ] ).toContain( 'search=amina' );
		expect( calls[ 0 ] ).toContain( 'page=2' );
		expect( calls[ 0 ] ).toContain( 'per_page=25' );
		expect( envelope.total ).toBe( 1 );
		expect( envelope.items[ 0 ] ).toMatchObject( {
			id: 9,
			full_name: 'Amina Yusuf',
			lead_score: 72,
			stage: 'new',
			lifecycle_stage: 'lead',
			tags: [ 'vip' ],
		} );
	} );

	it( 'defaults a missing envelope to an empty page', async () => {
		mockFetch( {} );
		const client = new ContactsClient( { endpoint: CRM, nonce: 'n' } );
		const envelope = await client.list();

		expect( envelope.items ).toEqual( [] );
		expect( envelope.total ).toBe( 0 );
	} );

	it( 'fetches one contact', async () => {
		mockFetch( { id: 4, full_name: 'Sam', email: 'sam@example.test' } );
		const client = new ContactsClient( { endpoint: CRM, nonce: 'n' } );
		const contact = await client.get( 4 );

		expect( contact ).toMatchObject( { id: 4, full_name: 'Sam' } );
	} );
} );

describe( 'CompaniesClient', () => {
	it( 'maps the company shape including contact_count', async () => {
		mockFetch( {
			items: [
				{
					id: 3,
					name: 'Acme',
					industry: 'manufacturing',
					website: 'https://acme.test',
					contact_count: 3,
				},
			],
			total: 1,
		} );

		const client = new CompaniesClient( { endpoint: CRM, nonce: 'n' } );
		const envelope = await client.list();

		expect( envelope.items[ 0 ] ).toMatchObject( {
			id: 3,
			name: 'Acme',
			industry: 'manufacturing',
			website: 'https://acme.test',
			contact_count: 3,
		} );
	} );
} );

describe( 'DealsClient', () => {
	it( 'maps the deal shape and keeps the lead id', async () => {
		mockFetch( {
			items: [
				{
					id: 12,
					title: 'Big deal',
					amount: '1200',
					currency: 'EUR',
					stage: 'proposal',
					probability: '0.6',
					lead_id: 4,
					contact_id: 4,
				},
			],
			total: 1,
		} );

		const client = new DealsClient( { endpoint: CRM, nonce: 'n' } );
		const envelope = await client.list();

		expect( envelope.items[ 0 ] ).toMatchObject( {
			id: 12,
			amount: 1200,
			currency: 'EUR',
			stage: 'proposal',
			probability: 0.6,
			lead_id: 4,
			contact_id: 4,
		} );
	} );

	it( 'POSTs a stage move and returns the hydrated deal', async () => {
		const calls: { url: string; method?: string; body: Record< string, unknown > }[] = [];
		global.fetch = vi.fn( ( input: RequestInfo | URL, init?: RequestInit ) => {
			calls.push( {
				url: String( input ),
				method: init?.method,
				body: JSON.parse( String( init?.body ?? '{}' ) ),
			} );
			return Promise.resolve( {
				ok: true,
				status: 200,
				json: () =>
					Promise.resolve( {
						id: 12,
						title: 'Big deal',
						stage: 'proposal',
						probability: 0.6,
						stage_history: [
							{ from: 'prospecting', to: 'proposal', at: '2026-01-01T00:00:00Z', source: 'manual' },
						],
					} ),
			} as Response );
		} ) as unknown as typeof fetch;

		const client = new DealsClient( { endpoint: CRM, nonce: 'n' } );
		const deal = await client.moveStage( 12, 'proposal' );

		expect( calls[ 0 ].url ).toContain( '/crm/deals/12/stage' );
		expect( calls[ 0 ].method ).toBe( 'POST' );
		expect( calls[ 0 ].body ).toEqual( { stage: 'proposal' } );
		expect( deal.stage ).toBe( 'proposal' );
		expect( deal.stage_history ).toHaveLength( 1 );
	} );

	it( 'maps the pipeline rows', async () => {
		mockFetch( [
			{ stage: 'prospecting', count: 2, value: 500 },
			{ stage: 'proposal', count: 1, value: 1200 },
		] );

		const client = new DealsClient( { endpoint: CRM, nonce: 'n' } );
		const rows = await client.pipeline();

		expect( rows ).toEqual( [
			{ stage: 'prospecting', count: 2, value: 500 },
			{ stage: 'proposal', count: 1, value: 1200 },
		] );
	} );

	it( 'throws the server message on a failed move', async () => {
		mockFetch( { code: 'invalid_stage', message: 'Unknown pipeline stage.' }, false );

		const client = new DealsClient( { endpoint: CRM, nonce: 'n' } );
		await expect( client.moveStage( 12, 'teleported' ) ).rejects.toThrow( 'Unknown pipeline stage.' );
	} );
} );
