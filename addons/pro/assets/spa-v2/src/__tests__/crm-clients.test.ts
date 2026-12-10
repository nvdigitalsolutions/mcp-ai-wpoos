// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview CRM client contract tests (Proposal 195 S1).
 */

import { describe, it, expect, vi, afterEach } from 'vitest';

import { ContactsClient } from '../features/crm/api/contacts';
import { CompaniesClient } from '../features/crm/api/companies';
import { DealsClient } from '../features/crm/api/deals';
import { TimelineClient } from '../features/crm/api/timeline';
import { AttributionClient } from '../features/crm/api/attribution';
import {
	ConversationsClient,
	replyGate,
} from '../features/crm/api/conversations';
import { SegmentsClient } from '../features/crm/api/segments';
import { CampaignsClient } from '../features/crm/api/campaigns';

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

function jsonResponse( payload: unknown ): Response {
	return {
		ok: true,
		status: 200,
		json: async () => payload,
	} as Response;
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

	it( 'lists the deals linked to one contact', async () => {
		const calls: string[] = [];
		global.fetch = vi.fn( ( input: RequestInfo | URL ) => {
			calls.push( String( input ) );
			return Promise.resolve( {
				ok: true,
				status: 200,
				json: () =>
					Promise.resolve( {
						items: [ { id: 7, title: 'Linked deal', stage: 'proposal', amount: 500 } ],
						total: 1,
					} ),
			} as Response );
		} ) as unknown as typeof fetch;

		const client = new DealsClient( { endpoint: CRM, nonce: 'n' } );
		const deals = await client.listForContact( 4 );

		expect( calls[ 0 ] ).toContain( '/crm/contacts/4/deals' );
		expect( deals ).toHaveLength( 1 );
		expect( deals[ 0 ] ).toMatchObject( { id: 7, title: 'Linked deal', stage: 'proposal' } );
	} );
} );

describe( 'TimelineClient', () => {
	it( 'sends the filters and maps the timeline page', async () => {
		const calls: string[] = [];
		global.fetch = vi.fn( ( input: RequestInfo | URL ) => {
			calls.push( String( input ) );
			return Promise.resolve( {
				ok: true,
				status: 200,
				json: () =>
					Promise.resolve( {
						contact_id: 4,
						entries: [
							{
								id: '12:0',
								contact_id: 4,
								occurred_at: '2026-01-02T00:00:00Z',
								type: 'stage',
								direction: 'internal',
								summary: 'Big deal: prospecting → proposal',
								source: 'stage',
							},
						],
						next_cursor: 'abc',
						source_errors: { message: 'boom' },
					} ),
			} as Response );
		} ) as unknown as typeof fetch;

		const client = new TimelineClient( { endpoint: CRM, nonce: 'n' } );
		const page = await client.get( 4, { types: 'stage', direction: 'internal', limit: 10 } );

		expect( calls[ 0 ] ).toContain( '/crm/contacts/4/timeline' );
		expect( calls[ 0 ] ).toContain( 'types=stage' );
		expect( calls[ 0 ] ).toContain( 'direction=internal' );
		expect( calls[ 0 ] ).toContain( 'limit=10' );
		expect( page.entries ).toHaveLength( 1 );
		expect( page.entries[ 0 ] ).toMatchObject( { type: 'stage', source: 'stage' } );
		expect( page.next_cursor ).toBe( 'abc' );
		expect( page.source_errors.message ).toBe( 'boom' );
	} );

	it( 'defaults a bare payload to an empty page', async () => {
		mockFetch( {} );
		const client = new TimelineClient( { endpoint: CRM, nonce: 'n' } );
		const page = await client.get( 4 );

		expect( page.entries ).toEqual( [] );
		expect( page.next_cursor ).toBeNull();
		expect( page.source_errors ).toEqual( {} );
	} );
} );

describe( 'AttributionClient', () => {
	it( 'maps the first and last touch', async () => {
		mockFetch( {
			contact_id: 4,
			first: { touch: 'first', captured_at: '2026-01-01T00:00:00Z', utm_source: 'newsletter' },
			last: { touch: 'last', captured_at: '2026-01-02T00:00:00Z', utm_source: 'google' },
		} );

		const client = new AttributionClient( { endpoint: CRM, nonce: 'n' } );
		const attribution = await client.get( 4 );

		expect( attribution.contact_id ).toBe( 4 );
		expect( attribution.first?.utm_source ).toBe( 'newsletter' );
		expect( attribution.last?.utm_source ).toBe( 'google' );
	} );

	it( 'returns null touches for an empty payload', async () => {
		mockFetch( {} );
		const client = new AttributionClient( { endpoint: CRM, nonce: 'n' } );
		const attribution = await client.get( 4 );

		expect( attribution.first ).toBeNull();
		expect( attribution.last ).toBeNull();
	} );
} );

describe( 'ConversationsClient', () => {
	it( 'lists conversations with filters and the unread count', async () => {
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
								id: '4:whatsapp',
								contact_id: 4,
								contact_name: 'Amina',
								channel: 'whatsapp',
								last_message: 'Hello',
								message_count: 2,
								unread: true,
							},
						],
						total: 1,
						unread: 1,
					} ),
			} as Response );
		} ) as unknown as typeof fetch;

		const client = new ConversationsClient( { endpoint: CRM, nonce: 'n' } );
		const data = await client.list( { channel: 'whatsapp', search: 'amina' } );

		expect( calls[ 0 ] ).toContain( '/crm/conversations' );
		expect( calls[ 0 ] ).toContain( 'channel=whatsapp' );
		expect( calls[ 0 ] ).toContain( 'search=amina' );
		expect( data.total ).toBe( 1 );
		expect( data.unread ).toBe( 1 );
		expect( data.items[ 0 ] ).toMatchObject( {
			id: '4:whatsapp',
			contact_name: 'Amina',
			unread: true,
			message_count: 2,
		} );
	} );

	it( 'fetches a thread oldest first', async () => {
		mockFetch( {
			items: [ { id: 7, body: 'Hello', channel: 'whatsapp', logged_at: '2026-01-01T00:00:00Z' } ],
		} );

		const client = new ConversationsClient( { endpoint: CRM, nonce: 'n' } );
		const messages = await client.messages( 4, { channel: 'whatsapp' } );

		expect( messages ).toHaveLength( 1 );
		expect( messages[ 0 ].body ).toBe( 'Hello' );
	} );

	it( 'POSTs a reply and surfaces the gate payload on a blocked send', async () => {
		const calls: { url: string; body: Record< string, unknown > }[] = [];
		global.fetch = vi.fn( ( input: RequestInfo | URL, init?: RequestInit ) => {
			calls.push( { url: String( input ), body: JSON.parse( String( init?.body ?? '{}' ) ) } );
			return Promise.resolve( {
				ok: false,
				status: 409,
				json: () =>
					Promise.resolve( {
						code: 'wp_mcp_ai_crm_gate_blocked',
						message: 'This message did not pass the pre-send gate.',
						data: {
							status: 409,
							channel: 'whatsapp',
							gate: {
								code: 'wp_mcp_ai_crm_gate_blocked',
								codes: [ 'whatsapp_window_closed' ],
								reasons: [ { code: 'whatsapp_window_closed', detail: 'Window closed.' } ],
								template_available: true,
							},
						},
					} ),
			} as Response );
		} ) as unknown as typeof fetch;

		const client = new ConversationsClient( { endpoint: CRM, nonce: 'n' } );

		let caught: unknown = null;
		try {
			await client.reply( 4, { channel: 'whatsapp', message: 'Hello' } );
		} catch ( err ) {
			caught = err;
		}

		expect( calls[ 0 ].url ).toContain( '/crm/conversations/4/reply' );
		expect( calls[ 0 ].body ).toEqual( { channel: 'whatsapp', message: 'Hello' } );

		const gate = replyGate( caught );
		expect( gate ).not.toBeNull();
		expect( gate?.template_available ).toBe( true );
		expect( gate?.codes ).toContain( 'whatsapp_window_closed' );
	} );

	it( 'marks a conversation seen and reads the badge count', async () => {
		const calls: string[] = [];
		global.fetch = vi.fn( ( input: RequestInfo | URL ) => {
			const url = String( input );
			calls.push( url );

			return Promise.resolve( {
				ok: true,
				status: 200,
				json: () =>
					Promise.resolve( url.includes( '/inbox/unread' ) ? { unread: 3 } : { success: true, unread: 2 } ),
			} as Response );
		} ) as unknown as typeof fetch;

		const client = new ConversationsClient( { endpoint: CRM, nonce: 'n' } );

		expect( await client.markSeen( 4, 'sms' ) ).toBe( 2 );
		expect( await client.unread() ).toBe( 3 );
		expect( calls[ 0 ] ).toContain( '/crm/conversations/4/seen' );
		expect( calls[ 1 ] ).toContain( '/crm/inbox/unread' );
	} );
} );

describe( 'SegmentsClient', () => {
	it( 'lists segments from the tool envelope', async () => {
		mockFetch( {
			success: true,
			data: {
				items: [
					{
						id: 'vip',
						name: 'VIP',
						rule: { match: 'all', groups: [ { match: 'all', conditions: [] } ] },
						status: 'active',
					},
				],
				total: 1,
			},
		} );

		const client = new SegmentsClient( { endpoint: CRM, nonce: 'n' } );
		const rows = await client.list();

		expect( rows ).toHaveLength( 1 );
		expect( rows[ 0 ] ).toMatchObject( { id: 'vip', name: 'VIP', status: 'active' } );
	} );

	it( 'POSTs the rule and returns the saved segment', async () => {
		const calls: { url: string; body: Record< string, unknown > }[] = [];
		global.fetch = vi.fn( ( input: RequestInfo | URL, init?: RequestInit ) => {
			calls.push( { url: String( input ), body: JSON.parse( String( init?.body ?? '{}' ) ) } );

			return Promise.resolve( {
				ok: true,
				status: 200,
				json: () =>
					Promise.resolve( {
						success: true,
						data: { segment: { id: 'vip', name: 'VIP', status: 'active' } },
					} ),
			} as Response );
		} ) as unknown as typeof fetch;

		const client = new SegmentsClient( { endpoint: CRM, nonce: 'n' } );
		const segment = await client.save( {
			name: 'VIP',
			match: 'all',
			groups: [
				{
					match: 'all',
					conditions: [ { field: 'lifecycle_stage', operator: 'equals', value: 'customer' } ],
				},
			],
		} );

		expect( calls[ 0 ].url ).toContain( '/crm/segments' );
		expect( calls[ 0 ].body ).toMatchObject( { name: 'VIP', match: 'all' } );
		expect( segment.id ).toBe( 'vip' );
	} );

	it( 'maps the preview including scanned and truncated', async () => {
		mockFetch( {
			success: true,
			data: {
				segment_id: 'vip',
				count: 3,
				sample: [ { id: 1 }, { id: 2 }, { id: 3 } ],
				scanned: 2000,
				truncated: true,
				taken_at: '2026-01-01T00:00:00Z',
			},
		} );

		const client = new SegmentsClient( { endpoint: CRM, nonce: 'n' } );
		const preview = await client.preview( 'vip' );

		expect( preview.count ).toBe( 3 );
		expect( preview.scanned ).toBe( 2000 );
		expect( preview.truncated ).toBe( true );
		expect( preview.sample ).toHaveLength( 3 );
	} );
} );

describe( 'CampaignsClient', () => {
	it( 'saves a draft and moves it through a transition', async () => {
		const calls: { url: string; body: Record< string, unknown > }[] = [];
		global.fetch = vi.fn( ( input: RequestInfo | URL, init?: RequestInit ) => {
			const url = String( input );
			calls.push( { url, body: JSON.parse( String( init?.body ?? '{}' ) ) } );

			return Promise.resolve( {
				ok: true,
				status: 200,
				json: () =>
					Promise.resolve( {
						success: true,
						data: {
							campaign: {
								id: 'spring',
								name: 'Spring',
								status: url.includes( '/transition' ) ? 'scheduled' : 'draft',
							},
						},
					} ),
			} as Response );
		} ) as unknown as typeof fetch;

		const client = new CampaignsClient( { endpoint: CRM, nonce: 'n' } );

		const saved = await client.save( {
			name: 'Spring',
			segment_id: 'vip',
			channels: [ 'email' ],
		} );
		expect( saved.status ).toBe( 'draft' );

		const moved = await client.transition( 'spring', 'scheduled' );
		expect( moved.status ).toBe( 'scheduled' );
		expect( calls[ 1 ].url ).toContain( '/crm/campaigns/spring/transition' );
		expect( calls[ 1 ].body ).toEqual( { to: 'scheduled' } );
	} );

	it( 'maps capabilities and performance', async () => {
		const calls: string[] = [];
		global.fetch = vi.fn( ( input: RequestInfo | URL ) => {
			const url = String( input );
			calls.push( url );

			if ( url.includes( '/capabilities' ) ) {
				return Promise.resolve(
					jsonResponse( { runner: true, scheduling: true, reason: '' } )
				);
			}

			return Promise.resolve(
				jsonResponse( {
					success: true,
					data: {
						campaign: { id: 'spring', name: 'Spring', status: 'running' },
						performance: { sent: 10, failed: 1, skipped: 2, deferred: 0, audience_count: 13 },
						snapshot: { segment_id: 'vip', count: 13, scanned: 2000, truncated: false, taken_at: '' },
					},
				} )
			);
		} ) as unknown as typeof fetch;

		const client = new CampaignsClient( { endpoint: CRM, nonce: 'n' } );

		const capabilities = await client.capabilities();
		expect( capabilities.runner ).toBe( true );

		const results = await client.performance( 'spring', { includeSnapshot: true } );
		expect( results.performance.sent ).toBe( 10 );
		expect( results.snapshot?.count ).toBe( 13 );
		expect( calls[ 1 ] ).toContain( 'include_snapshot=1' );
	} );
} );