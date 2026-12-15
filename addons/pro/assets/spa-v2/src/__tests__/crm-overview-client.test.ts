// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview CRM overview and filtered-deal client tests (Proposal 195 S6).
 */

import { describe, it, expect, vi, afterEach } from 'vitest';

import { OverviewClient, toOverview } from '../features/crm/api/overview';
import { DealsClient } from '../features/crm/api/deals';

const ENDPOINT = 'https://example.com/wp-json/mcp-ai-pro/v1/crm';

function json( payload: unknown ): Response {
	return {
		ok: true,
		status: 200,
		json: async () => payload,
	} as Response;
}

afterEach( () => {
	vi.restoreAllMocks();
} );

describe( 'OverviewClient', () => {
	it( 'requests the aggregate and normalises missing fields', async () => {
		const urls: string[] = [];

		global.fetch = vi.fn( ( input: RequestInfo | URL ) => {
			urls.push( String( input ) );

			return Promise.resolve( json( { unread: 2 } ) );
		} ) as unknown as typeof fetch;

		const overview = await new OverviewClient( { endpoint: ENDPOINT, nonce: 'n' } ).get();

		expect( urls[ 0 ] ).toContain( '/overview' );
		expect( overview.unread ).toBe( 2 );
		expect( overview.tasks.due ).toBe( 0 );
		expect( overview.deals.stale_items ).toEqual( [] );
		expect( overview.campaigns.attention_count ).toBe( 0 );
		expect( overview.stale_days ).toBe( 14 );
	} );

	it( 'maps the full envelope', () => {
		const overview = toOverview( {
			unread: 1,
			stale_days: 21,
			window_days: 5,
			tasks: { due: 2, overdue: 1, due_soon: 1, items: [ { id: 7, title: 'Call', due: '2026-12-01' } ] },
			deals: {
				open: 4,
				pipeline_value: 1200,
				weighted_value: 400,
				stale: 1,
				stale_items: [ { id: 9, title: 'Renewal', unchanged_for_days: 30 } ],
			},
			campaigns: { draft: 1, failed_sends: 2, attention: [ { id: 'spring', failed: 2 } ] },
			pipeline: [ { stage: 'proposal', count: 2, value: 1200, weighted: 400 } ],
			recent: [ { id: 'activity:1', type: 'call' } ],
		} );

		expect( overview.tasks.items[ 0 ].id ).toBe( 7 );
		expect( overview.deals.stale_items[ 0 ].unchanged_for_days ).toBe( 30 );
		expect( overview.campaigns.attention[ 0 ].id ).toBe( 'spring' );
		expect( overview.pipeline[ 0 ].weighted ).toBe( 400 );
		expect( overview.recent[ 0 ].id ).toBe( 'activity:1' );
	} );
} );

describe( 'DealsClient filtered views', () => {
	it( 'sends the view and stale window', async () => {
		let captured = '';

		global.fetch = vi.fn( ( input: RequestInfo | URL ) => {
			captured = String( input );

			return Promise.resolve( json( { items: [], total: 0, page: 1, per_page: 25 } ) );
		} ) as unknown as typeof fetch;

		const client = new DealsClient( { endpoint: ENDPOINT, nonce: 'n' } );

		await client.list( { view: 'stale', staleDays: 14 } );

		expect( captured ).toContain( 'view=stale' );
		expect( captured ).toContain( 'stale_days=14' );
	} );
} );
