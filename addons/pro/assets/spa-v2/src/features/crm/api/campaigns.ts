// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pro SPA v2 — CRM campaigns client (Proposal 195 S4).
 *
 * Thin client over the campaign tools:
 *   GET  /crm/campaigns                 GET /crm/campaigns/{id}
 *   POST /crm/campaigns                 POST /crm/campaigns/{id}/transition
 *   GET  /crm/campaigns/{id}/performance
 *   GET  /crm/campaigns/capabilities
 *
 * The runner is scheduled server-side; the browser never executes a campaign.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { CrmHttp, asNumber, asString } from './crmShared';

export const CAMPAIGN_STATES = [
	'draft',
	'scheduled',
	'running',
	'paused',
	'completed',
	'cancelled',
] as const;

export const CAMPAIGN_CHANNELS = [
	'email',
	'sms',
	'whatsapp',
	'linkedin_dm',
	'instagram_dm',
	'phone_call',
] as const;

	export interface CrmCampaign {
	id: string;
	name: string;
	segment_id: string;
	channels: string[];
	subject: string;
	body: string;
	scheduled_at: string;
	status: string;
	created_at: string;
	updated_at: string;
	/** Frozen audience size (0 before scheduling). */
	audience_count: number;
	/** Delivery counters: sent/failed/skipped/deferred and by_channel. */
	counters: Record< string, unknown >;
}

export interface CrmCampaignPerformance {
	sent: number;
	failed: number;
	skipped: number;
	deferred: number;
	by_channel: Record< string, number >;
	audience_count: number;
	last_run_at: string;
}

export interface CrmCampaignSnapshot {
	segment_id: string;
	count: number;
	scanned: number;
	truncated: boolean;
	taken_at: string;
	sample?: unknown[];
}

export interface CrmCampaignResults {
	campaign: CrmCampaign | null;
	performance: CrmCampaignPerformance;
	snapshot: CrmCampaignSnapshot | null;
}

export interface CrmCampaignCapabilities {
	runner: boolean;
	scheduling: boolean;
	reason: string;
}

export interface CrmCampaignSavePayload {
	id?: string;
	name: string;
	segment_id: string;
	channels: string[];
	subject?: string;
	body?: string;
	/** ISO 8601 UTC timestamp. */
	scheduled_at?: string;
}

/** Legal transitions, mirroring CampaignStateMachine. */
export const CAMPAIGN_TRANSITIONS: Record< string, string[] > = {
	draft: [ 'scheduled', 'cancelled' ],
	scheduled: [ 'running', 'paused', 'cancelled' ],
	running: [ 'completed', 'paused', 'cancelled' ],
	paused: [ 'running', 'cancelled' ],
	completed: [],
	cancelled: [],
};

function toCampaign( raw: unknown ): CrmCampaign {
	const row = ( raw ?? {} ) as Record< string, unknown >;

	return {
		id: asString( row.id ),
		name: asString( row.name ),
		segment_id: asString( row.segment_id ),
		channels: Array.isArray( row.channels ) ? row.channels.map( String ) : [],
		subject: asString( row.subject ),
		body: asString( row.body ),
		scheduled_at: asString( row.scheduled_at ),
		status: asString( row.status, 'draft' ),
		created_at: asString( row.created_at ),
		updated_at: asString( row.updated_at ),
		audience_count: asNumber( row.audience_count ),
		counters:
			row.counters && typeof row.counters === 'object' && ! Array.isArray( row.counters )
				? ( row.counters as Record< string, unknown > )
				: {},
	};
}

/** One numeric counter from a campaign record. */
export function campaignCounter( campaign: CrmCampaign, key: string ): number {
	const value = campaign.counters[ key ];

	return typeof value === 'number' && Number.isFinite( value ) ? value : 0;
}

/** Failed sends recorded against a campaign. */
export function campaignFailed( campaign: CrmCampaign ): number {
	return campaignCounter( campaign, 'failed' );
}

/**
 * Whether a campaign belongs to an attention view.
 *
 * `ready` is draft/scheduled/paused — the state machine has no approval
 * state. `failed` is any campaign with a recorded failed send.
 */
export function campaignMatchesAttention( campaign: CrmCampaign, attention: string ): boolean {
	if ( 'ready' === attention ) {
		return [ 'draft', 'scheduled', 'paused' ].includes( campaign.status );
	}

	if ( 'failed' === attention ) {
		return campaignFailed( campaign ) > 0;
	}

	return true;
}

function toPerformance( raw: unknown ): CrmCampaignPerformance {
	const row = ( raw ?? {} ) as Record< string, unknown >;

	return {
		sent: asNumber( row.sent ),
		failed: asNumber( row.failed ),
		skipped: asNumber( row.skipped ),
		deferred: asNumber( row.deferred ),
		by_channel:
			row.by_channel && typeof row.by_channel === 'object'
				? ( row.by_channel as Record< string, number > )
				: {},
		audience_count: asNumber( row.audience_count ),
		last_run_at: asString( row.last_run_at ),
	};
}

function toSnapshot( raw: unknown ): CrmCampaignSnapshot | null {
	if ( ! raw || typeof raw !== 'object' ) {
		return null;
	}
	const row = raw as Record< string, unknown >;

	return {
		segment_id: asString( row.segment_id ),
		count: asNumber( row.count ),
		scanned: asNumber( row.scanned ),
		truncated: row.truncated === true,
		taken_at: asString( row.taken_at ),
		sample: Array.isArray( row.sample ) ? row.sample : undefined,
	};
}

/** Extract the tool's `data` block from a success envelope. */
function envelopeData( raw: unknown ): Record< string, unknown > {
	return ( ( raw ?? {} ) as { data?: Record< string, unknown > } ).data ?? {};
}

export class CampaignsClient extends CrmHttp {
	/** List campaigns. */
	async list( signal?: AbortSignal ): Promise< CrmCampaign[] > {
		const raw = await this.getJson< unknown >( '/campaigns', undefined, signal );
		const items = envelopeData( raw ).items;

		return Array.isArray( items ) ? items.map( toCampaign ) : [];
	}

	/** Fetch one campaign. */
	async get( id: string, signal?: AbortSignal ): Promise< CrmCampaign | null > {
		const raw = await this.getJson< unknown >( `/campaigns/${ encodeURIComponent( id ) }`, undefined, signal );
		const campaign = envelopeData( raw ).campaign;

		return campaign ? toCampaign( campaign ) : null;
	}

	/** Save (create or update) a draft campaign. */
	async save( payload: CrmCampaignSavePayload, signal?: AbortSignal ): Promise< CrmCampaign > {
		const raw = await this.postJson< unknown >( '/campaigns', payload, signal );
		const campaign = envelopeData( raw ).campaign;

		return toCampaign( campaign );
	}

	/** Move a campaign to another state. */
	async transition( id: string, to: string, signal?: AbortSignal ): Promise< CrmCampaign > {
		const raw = await this.postJson< unknown >(
			`/campaigns/${ encodeURIComponent( id ) }/transition`,
			{ to },
			signal
		);
		const campaign = envelopeData( raw ).campaign;

		return toCampaign( campaign );
	}

	/** Read a campaign's results. */
	async performance(
		id: string,
		options: { includeSnapshot?: boolean; signal?: AbortSignal } = {}
	): Promise< CrmCampaignResults > {
		const params = new URLSearchParams();
		if ( options.includeSnapshot ) {
			params.set( 'include_snapshot', '1' );
		}

		const raw = await this.getJson< unknown >(
			`/campaigns/${ encodeURIComponent( id ) }/performance`,
			params,
			options.signal
		);
		const data = envelopeData( raw );

		return {
			campaign: data.campaign ? toCampaign( data.campaign ) : null,
			performance: toPerformance( data.performance ),
			snapshot: toSnapshot( data.snapshot ),
		};
	}

	/** Read whether the runner is present (scheduling gate). */
	async capabilities( signal?: AbortSignal ): Promise< CrmCampaignCapabilities > {
		const raw = await this.getJson< unknown >( '/campaigns/capabilities', undefined, signal );
		const row = ( raw ?? {} ) as Record< string, unknown >;

		return {
			runner: row.runner === true,
			scheduling: row.scheduling === true,
			reason: asString( row.reason ),
		};
	}
}
