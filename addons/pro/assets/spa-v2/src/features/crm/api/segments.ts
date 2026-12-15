// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pro SPA v2 — CRM segments client (Proposal 195 S4).
 *
 * Thin client over the `manage_crm_segment` tool wrapper:
 *   GET  /crm/segments
 *   GET  /crm/segments/{id}
 *   POST /crm/segments
 *   GET  /crm/segments/{id}/preview
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { CrmHttp, asNumber, asString } from './crmShared';

export interface CrmSegmentCondition {
	field: string;
	operator: string;
	value?: unknown;
}

export interface CrmSegmentGroup {
	match: 'all' | 'any';
	conditions: CrmSegmentCondition[];
}

export interface CrmSegmentRule {
	match: 'all' | 'any';
	groups: CrmSegmentGroup[];
}

export interface CrmSegment {
	id: string;
	name: string;
	description: string;
	rule: CrmSegmentRule;
	status: string;
	created_at: string;
	updated_at: string;
}

export interface CrmSegmentPreview {
	segment_id: string;
	rule_hash: string;
	count: number;
	sample: unknown[];
	scanned: number;
	truncated: boolean;
	taken_at: string;
}

export interface CrmSegmentSavePayload {
	/** Existing id to update; omitted to derive one from the name. */
	id?: string;
	name: string;
	description?: string;
	match: 'all' | 'any';
	groups: CrmSegmentGroup[];
	status?: string;
}

function toCondition( raw: unknown ): CrmSegmentCondition {
	const row = ( raw ?? {} ) as Record< string, unknown >;

	return {
		field: asString( row.field ),
		operator: asString( row.operator, 'equals' ),
		value: row.value,
	};
}

function toSegment( raw: unknown ): CrmSegment {
	const row = ( raw ?? {} ) as Record< string, unknown >;
	const rule = ( row.rule ?? {} ) as Record< string, unknown >;
	const groups = Array.isArray( rule.groups ) ? rule.groups : [];

	return {
		id: asString( row.id ),
		name: asString( row.name ),
		description: asString( row.description ),
		status: asString( row.status, 'active' ),
		rule: {
			match: 'any' === rule.match ? 'any' : 'all',
			groups: groups.map( ( group ) => {
				const g = ( group ?? {} ) as Record< string, unknown >;

				return {
					match: 'any' === g.match ? 'any' : 'all',
					conditions: Array.isArray( g.conditions )
						? g.conditions.map( toCondition )
						: [],
				};
			} ),
		},
		created_at: asString( row.created_at ),
		updated_at: asString( row.updated_at ),
	};
}

function toPreview( raw: unknown ): CrmSegmentPreview {
	const data = ( ( raw ?? {} ) as Record< string, unknown > );
	const row = ( data.data ?? data ) as Record< string, unknown >;

	return {
		segment_id: asString( row.segment_id ),
		rule_hash: asString( row.rule_hash ),
		count: asNumber( row.count ),
		sample: Array.isArray( row.sample ) ? row.sample : [],
		scanned: asNumber( row.scanned ),
		truncated: row.truncated === true,
		taken_at: asString( row.taken_at ),
	};
}

export class SegmentsClient extends CrmHttp {
	/** List saved segments. */
	async list( signal?: AbortSignal ): Promise< CrmSegment[] > {
		const raw = await this.getJson< unknown >( '/segments', undefined, signal );
		const data = ( ( raw ?? {} ) as { data?: { items?: unknown[] } } ).data;

		return Array.isArray( data?.items ) ? data.items.map( toSegment ) : [];
	}

	/** Fetch one segment. */
	async get( id: string, signal?: AbortSignal ): Promise< CrmSegment | null > {
		const raw = await this.getJson< unknown >( `/segments/${ encodeURIComponent( id ) }`, undefined, signal );
		const data = ( ( raw ?? {} ) as { data?: { segment?: unknown } } ).data;

		return data?.segment ? toSegment( data.segment ) : null;
	}

	/** Save (create or update) a segment. */
	async save( payload: CrmSegmentSavePayload, signal?: AbortSignal ): Promise< CrmSegment > {
		const raw = await this.postJson< unknown >( '/segments', payload, signal );
		const data = ( ( raw ?? {} ) as { data?: { segment?: unknown } } ).data;

		return toSegment( data?.segment );
	}

	/**
	 * Preview a saved segment's audience.
	 *
	 * The response always carries `scanned` and `truncated`; the UI must show
	 * both so a capped scan is never read as a complete count.
	 */
	async preview(
		id: string,
		options: { limit?: number; maxScan?: number; signal?: AbortSignal } = {}
	): Promise< CrmSegmentPreview > {
		const params = new URLSearchParams();
		if ( options.limit ) {
			params.set( 'limit', String( options.limit ) );
		}
		if ( options.maxScan ) {
			params.set( 'max_scan', String( options.maxScan ) );
		}

		const raw = await this.getJson< unknown >(
			`/segments/${ encodeURIComponent( id ) }/preview`,
			params,
			options.signal
		);

		return toPreview( raw );
	}
}
