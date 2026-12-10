// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pro SPA v2 — CRM deals client.
 *
 * Wraps the deal collection and the board's only write (Proposal 195 S1):
 *   GET  /crm/deals               — paginated list
 *   GET  /crm/deals/{id}          — single deal + stage history
 *   POST /crm/deals/{id}/stage    — move one deal (delegates to the tool)
 *   GET  /crm/pipeline            — per-stage counts and totals
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import {
	CrmHttp,
	asEnvelope,
	asNumber,
	asString,
	listParams,
	clampPerPage,
	type CrmListEnvelope,
	type CrmListOptions,
} from './crmShared';

/** One recorded stage transition on a deal. */
export interface CrmStageTransition {
	from: string;
	to: string;
	at: string;
	source: string;
}

export interface CrmDeal {
	id: number;
	title: string;
	amount: number;
	currency: string;
	stage: string;
	/** 0–1 win probability. */
	probability: number;
	lead_id: number;
	contact_id: number;
	owner_id: number;
	close_date: string;
	lost_reason: string;
	notes: string;
	created_at: string;
	updated_at: string;
	/** Present on the single-deal response. */
	stage_history?: CrmStageTransition[];
}

/** One row of `GET /crm/pipeline`. */
export interface CrmPipelineRow {
	stage: string;
	count: number;
	value: number;
}

/** Map a raw stage transition row. */
export function toTransition( raw: unknown ): CrmStageTransition {
	const row = ( raw ?? {} ) as Record< string, unknown >;

	return {
		from: asString( row.from ),
		to: asString( row.to ),
		at: asString( row.at ),
		source: asString( row.source ),
	};
}

/** Map a raw deal row onto the typed shape. */
export function toDeal( raw: unknown ): CrmDeal {
	const row = ( raw ?? {} ) as Record< string, unknown >;

	return {
		id: asNumber( row.id ),
		title: asString( row.title ),
		amount: asNumber( row.amount ),
		currency: asString( row.currency, 'USD' ),
		stage: asString( row.stage, 'prospecting' ),
		probability: asNumber( row.probability ),
		lead_id: asNumber( row.lead_id ),
		contact_id: asNumber( row.contact_id ),
		owner_id: asNumber( row.owner_id ),
		close_date: asString( row.close_date ),
		lost_reason: asString( row.lost_reason ),
		notes: asString( row.notes ),
		created_at: asString( row.created_at ),
		updated_at: asString( row.updated_at ),
		stage_history: Array.isArray( row.stage_history )
			? row.stage_history.map( toTransition )
			: undefined,
	};
}

export class DealsClient extends CrmHttp {
	/** List deals (server-side pagination + search + open/stale views). */
	async list(
		options: CrmListOptions & { view?: string; staleDays?: number } = {}
	): Promise< CrmListEnvelope< CrmDeal > > {
		const page = Math.max( 1, Math.floor( options.page ?? 1 ) );
		const perPage = clampPerPage( options.perPage );
		const params = listParams( options );

		if ( options.view ) {
			params.set( 'view', options.view );
		}

		if ( options.staleDays ) {
			params.set( 'stale_days', String( options.staleDays ) );
		}

		const raw = await this.getJson< unknown >( '/deals', params, options.signal );
		const envelope = asEnvelope< unknown >( raw, page, perPage );

		return {
			...envelope,
			items: envelope.items.map( toDeal ),
		};
	}

	/** Fetch one deal, including its stage history. */
	async get( id: number, signal?: AbortSignal ): Promise< CrmDeal | null > {
		const raw = await this.getJson< unknown >( `/deals/${ id }`, undefined, signal );

		return raw && typeof raw === 'object' ? toDeal( raw ) : null;
	}

	/** List the deals linked to one contact (Contact 360 Deals tab). */
	async listForContact( contactId: number, signal?: AbortSignal ): Promise< CrmDeal[] > {
		const raw = await this.getJson< unknown >(
			`/contacts/${ contactId }/deals`,
			undefined,
			signal
		);
		const data = ( raw ?? {} ) as { items?: unknown[] };

		return Array.isArray( data.items ) ? data.items.map( toDeal ) : [];
	}

	/**
	 * Move one deal to a stage.
	 *
	 * The server delegates to the canonical Move Deal Stage tool, so the
	 * response is the hydrated deal with fresh history.
	 */
	async moveStage( id: number, stage: string, signal?: AbortSignal ): Promise< CrmDeal > {
		const raw = await this.postJson< unknown >( `/deals/${ id }/stage`, { stage }, signal );

		return toDeal( raw );
	}

	/** Fetch per-stage counts and totals. */
	async pipeline( signal?: AbortSignal ): Promise< CrmPipelineRow[] > {
		const raw = await this.getJson< unknown >( '/pipeline', undefined, signal );
		const rows = Array.isArray( raw ) ? raw : [];

		return rows.map( ( entry ) => {
			const row = ( entry ?? {} ) as Record< string, unknown >;

			return {
				stage: asString( row.stage ),
				count: asNumber( row.count ),
				value: asNumber( row.value ),
			};
		} );
	}
}
