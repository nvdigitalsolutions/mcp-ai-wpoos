// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview CRM home cards (Proposal 195 S6).
 *
 * Pins the six metric cards, the deep links they own and the attention-view
 * predicate the campaigns page uses.
 */

import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';

import { OverviewCards } from '../features/crm/components/OverviewCards';
import type { CrmOverview } from '../features/crm/api/overview';
import {
	campaignFailed,
	campaignMatchesAttention,
	type CrmCampaign,
} from '../features/crm/api/campaigns';
import { formatNumber } from '../features/crm/format';

afterEach( () => {
	cleanup();
	vi.restoreAllMocks();
} );

const overview: CrmOverview = {
	generated_at: '2026-12-10T12:00:00Z',
	stale_days: 14,
	window_days: 7,
	unread: 3,
	tasks: { due: 5, overdue: 2, due_soon: 3, items: [] },
	deals: {
		open: 12,
		pipeline_value: 842000,
		weighted_value: 312400,
		stale: 3,
		stale_items: [],
	},
	campaigns: {
		draft: 1,
		scheduled: 2,
		running: 0,
		paused: 0,
		completed: 4,
		cancelled: 0,
		failed_sends: 4,
		attention: [],
		attention_count: 2,
	},
	pipeline: [],
	recent: [],
};

function renderCards(): void {
	render(
		<MemoryRouter>
			<OverviewCards overview={ overview } onShowTasks={ vi.fn() } />
		</MemoryRouter>
	);
}

describe( 'OverviewCards', () => {
	it( 'renders the six decision metrics', () => {
		renderCards();

		expect( screen.getByText( 'Unread conversations' ) ).toBeTruthy();
		expect( screen.getByText( 'Tasks due' ) ).toBeTruthy();
		expect( screen.getByText( 'Campaigns to run' ) ).toBeTruthy();
		expect( screen.getByText( 'Failed sends' ) ).toBeTruthy();
		expect( screen.getByText( 'Stalled deals' ) ).toBeTruthy();
		expect( screen.getByText( 'Open pipeline' ) ).toBeTruthy();
	} );

	it( 'deep-links each card to the list that produced its number', () => {
		renderCards();

		expect(
			screen.getByText( 'Unread conversations' ).closest( 'a' )?.getAttribute( 'href' )
		).toBe( '/crm/inbox' );

		expect(
			screen.getByText( 'Campaigns to run' ).closest( 'a' )?.getAttribute( 'href' )
		).toBe( '/crm/campaigns?attention=ready' );

		expect(
			screen.getByText( 'Failed sends' ).closest( 'a' )?.getAttribute( 'href' )
		).toBe( '/crm/campaigns?attention=failed' );

		const staleHref = screen
			.getByText( 'Stalled deals' )
			.closest( 'a' )
			?.getAttribute( 'href' );
		expect( staleHref ).toContain( '/crm/deals?view=stale' );
		expect( staleHref ).toContain( 'stale_days=14' );

		expect(
			screen.getByText( 'Open pipeline' ).closest( 'a' )?.getAttribute( 'href' )
		).toBe( '/crm/deals?view=open' );
	} );

	it( 'sums drafts, scheduled and paused into "campaigns to run"', () => {
		renderCards();

		const card = screen.getByText( 'Campaigns to run' ).closest( 'button, a' );
		expect( card?.textContent ).toContain( formatNumber( 3 ) );
	} );

	it( 'shows the pipeline value and its weighted counterpart', () => {
		renderCards();

		const pipelineCard = screen.getByText( 'Open pipeline' ).closest( 'a' );
		expect( pipelineCard?.textContent ).toContain( formatNumber( 842000 ) );
		expect( pipelineCard?.textContent ).toContain(
			formatNumber( 312400 )
		);
	} );

	it( 'offers a keyboard-accessible jump to the task list', () => {
		const onShowTasks = vi.fn();
		render(
			<MemoryRouter>
				<OverviewCards overview={ overview } onShowTasks={ onShowTasks } />
			</MemoryRouter>
		);

		const button = screen.getByRole( 'button', {
			name: /jump to the task list/i,
		} );
		button.click();

		expect( onShowTasks ).toHaveBeenCalledTimes( 1 );
	} );
} );

describe( 'campaign attention views', () => {
	const base: CrmCampaign = {
		id: 'spring',
		name: 'Spring',
		segment_id: 'hot',
		channels: [ 'email' ],
		subject: '',
		body: '',
		scheduled_at: '',
		status: 'scheduled',
		created_at: '',
		updated_at: '',
		audience_count: 0,
		counters: {},
	};

	it( 'ready covers draft, scheduled and paused', () => {
		expect( campaignMatchesAttention( { ...base, status: 'draft' }, 'ready' ) ).toBe( true );
		expect( campaignMatchesAttention( { ...base, status: 'scheduled' }, 'ready' ) ).toBe( true );
		expect( campaignMatchesAttention( { ...base, status: 'paused' }, 'ready' ) ).toBe( true );
		expect( campaignMatchesAttention( { ...base, status: 'completed' }, 'ready' ) ).toBe( false );
	} );

	it( 'failed requires a recorded failed send', () => {
		expect( campaignMatchesAttention( base, 'failed' ) ).toBe( false );
		expect(
			campaignMatchesAttention( { ...base, counters: { failed: 2 } }, 'failed' )
		).toBe( true );
		expect( campaignFailed( { ...base, counters: { failed: 2 } } ) ).toBe( 2 );
	} );
} );
