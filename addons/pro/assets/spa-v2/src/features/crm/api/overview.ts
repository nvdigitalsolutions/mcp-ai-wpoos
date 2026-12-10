// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pro SPA v2 — CRM overview client (Proposal 195 S6).
 *
 * One request backs the CRM home: unread conversations, tasks due, deal value
 * and stalled deals, campaign attention, the stage breakdown and a short
 * activity feed. The card numbers and the filtered lists they link to share
 * the server's predicates, so the cockpit and the lists reconcile.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { CrmHttp, asNumber, asString } from './crmShared';

export interface CrmOverviewTask {
	id: number;
	title: string;
	due: string;
	overdue: boolean;
	contact_id: number;
}

export interface CrmOverviewStaleDeal {
	id: number;
	title: string;
	stage: string;
	amount: number;
	unchanged_for_days: number;
}

export interface CrmOverviewAttention {
	id: string;
	name: string;
	status: string;
	failed: number;
}

export interface CrmOverviewActivity {
	id: string;
	type: string;
	contact_id: number;
	contact_name: string;
	summary: string;
	channel: string;
	occurred_at: string;
}

export interface CrmOverviewStage {
	stage: string;
	count: number;
	value: number;
	weighted: number;
}

export interface CrmOverview {
	generated_at: string;
	stale_days: number;
	window_days: number;
	unread: number;
	tasks: {
		due: number;
		overdue: number;
		due_soon: number;
		items: CrmOverviewTask[];
	};
	deals: {
		open: number;
		pipeline_value: number;
		weighted_value: number;
		stale: number;
		stale_items: CrmOverviewStaleDeal[];
	};
	campaigns: {
		draft: number;
		scheduled: number;
		running: number;
		paused: number;
		completed: number;
		cancelled: number;
		failed_sends: number;
		attention: CrmOverviewAttention[];
		attention_count: number;
	};
	pipeline: CrmOverviewStage[];
	recent: CrmOverviewActivity[];
}

function toTask( raw: unknown ): CrmOverviewTask {
	const row = ( raw ?? {} ) as Record< string, unknown >;

	return {
		id: asNumber( row.id ),
		title: asString( row.title ),
		due: asString( row.due ),
		overdue: row.overdue === true,
		contact_id: asNumber( row.contact_id ),
	};
}

function toStaleDeal( raw: unknown ): CrmOverviewStaleDeal {
	const row = ( raw ?? {} ) as Record< string, unknown >;

	return {
		id: asNumber( row.id ),
		title: asString( row.title ),
		stage: asString( row.stage ),
		amount: asNumber( row.amount ),
		unchanged_for_days: asNumber( row.unchanged_for_days ),
	};
}

function toAttention( raw: unknown ): CrmOverviewAttention {
	const row = ( raw ?? {} ) as Record< string, unknown >;

	return {
		id: asString( row.id ),
		name: asString( row.name ),
		status: asString( row.status, 'draft' ),
		failed: asNumber( row.failed ),
	};
}

function toActivity( raw: unknown ): CrmOverviewActivity {
	const row = ( raw ?? {} ) as Record< string, unknown >;

	return {
		id: asString( row.id ),
		type: asString( row.type, 'note' ),
		contact_id: asNumber( row.contact_id ),
		contact_name: asString( row.contact_name ),
		summary: asString( row.summary ),
		channel: asString( row.channel ),
		occurred_at: asString( row.occurred_at ),
	};
}

function toStage( raw: unknown ): CrmOverviewStage {
	const row = ( raw ?? {} ) as Record< string, unknown >;

	return {
		stage: asString( row.stage ),
		count: asNumber( row.count ),
		value: asNumber( row.value ),
		weighted: asNumber( row.weighted ),
	};
}

/**
 * Normalise the raw aggregate so a missing field cannot crash the cockpit.
 */
export function toOverview( raw: unknown ): CrmOverview {
	const data = ( raw ?? {} ) as Record< string, unknown >;
	const tasks = ( data.tasks ?? {} ) as Record< string, unknown >;
	const deals = ( data.deals ?? {} ) as Record< string, unknown >;
	const campaigns = ( data.campaigns ?? {} ) as Record< string, unknown >;

	return {
		generated_at: asString( data.generated_at ),
		stale_days: asNumber( data.stale_days, 14 ),
		window_days: asNumber( data.window_days, 7 ),
		unread: asNumber( data.unread ),
		tasks: {
			due: asNumber( tasks.due ),
			overdue: asNumber( tasks.overdue ),
			due_soon: asNumber( tasks.due_soon ),
			items: Array.isArray( tasks.items ) ? tasks.items.map( toTask ) : [],
		},
		deals: {
			open: asNumber( deals.open ),
			pipeline_value: asNumber( deals.pipeline_value ),
			weighted_value: asNumber( deals.weighted_value ),
			stale: asNumber( deals.stale ),
			stale_items: Array.isArray( deals.stale_items ) ? deals.stale_items.map( toStaleDeal ) : [],
		},
		campaigns: {
			draft: asNumber( campaigns.draft ),
			scheduled: asNumber( campaigns.scheduled ),
			running: asNumber( campaigns.running ),
			paused: asNumber( campaigns.paused ),
			completed: asNumber( campaigns.completed ),
			cancelled: asNumber( campaigns.cancelled ),
			failed_sends: asNumber( campaigns.failed_sends ),
			attention: Array.isArray( campaigns.attention )
				? campaigns.attention.map( toAttention )
				: [],
			attention_count: asNumber( campaigns.attention_count ),
		},
		pipeline: Array.isArray( data.pipeline ) ? data.pipeline.map( toStage ) : [],
		recent: Array.isArray( data.recent ) ? data.recent.map( toActivity ) : [],
	};
}

export class OverviewClient extends CrmHttp {
	/** Fetch the CRM home aggregate. */
	async get( signal?: AbortSignal ): Promise< CrmOverview > {
		const raw = await this.getJson< unknown >( '/overview', undefined, signal );

		return toOverview( raw );
	}
}
