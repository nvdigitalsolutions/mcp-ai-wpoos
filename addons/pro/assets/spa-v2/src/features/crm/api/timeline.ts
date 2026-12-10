// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pro SPA v2 — CRM contact timeline client.
 *
 * Wraps `GET /crm/contacts/{id}/timeline` (Proposal 195 S2). The endpoint
 * delegates to the Get Contact Timeline tool, so the SPA receives the shared
 * core `TimelinePage` shape: entries newest first plus an opaque cursor.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import { CrmHttp, asNumber, asString } from './crmShared';

export interface CrmTimelineEntry {
	id: string;
	contact_id: number;
	occurred_at: string;
	/** email, sms, whatsapp, dm, call, meeting, note, task, stage, campaign… */
	type: string;
	/** inbound, outbound, internal. */
	direction: string;
	channel: string;
	summary: string;
	body_excerpt: string;
	actor: string;
	source: string;
	source_id: string;
	thread_id: string | null;
	read?: boolean;
	url?: string;
	meta: Record< string, unknown >;
}

export interface CrmTimelinePage {
	contact_id?: number;
	entries: CrmTimelineEntry[];
	next_cursor: string | null;
	source_counts: Record< string, number >;
	truncated: boolean;
	source_errors: Record< string, string >;
}

export interface TimelineOptions {
	/** Comma-separated type filter. */
	types?: string;
	/** Comma-separated channel filter. */
	channels?: string;
	/** inbound | outbound | internal | all. */
	direction?: string;
	/** YYYY-MM-DD. */
	dateFrom?: string;
	dateTo?: string;
	/** Opaque cursor from a previous page. */
	cursor?: string;
	limit?: number;
	signal?: AbortSignal;
}

function toEntry( raw: unknown ): CrmTimelineEntry {
	const row = ( raw ?? {} ) as Record< string, unknown >;

	return {
		id: asString( row.id ),
		contact_id: asNumber( row.contact_id ),
		occurred_at: asString( row.occurred_at ),
		type: asString( row.type, 'note' ),
		direction: asString( row.direction, 'internal' ),
		channel: asString( row.channel ),
		summary: asString( row.summary ),
		body_excerpt: asString( row.body_excerpt ),
		actor: asString( row.actor ),
		source: asString( row.source ),
		source_id: asString( row.source_id ),
		thread_id: typeof row.thread_id === 'string' ? row.thread_id : null,
		read: typeof row.read === 'boolean' ? row.read : undefined,
		url: typeof row.url === 'string' ? row.url : undefined,
		meta:
			row.meta && typeof row.meta === 'object' && ! Array.isArray( row.meta )
				? ( row.meta as Record< string, unknown > )
				: {},
	};
}

/** Normalise raw timeline data into the typed page. */
export function toTimelinePage( raw: unknown ): CrmTimelinePage {
	const data = ( raw ?? {} ) as Record< string, unknown >;

	return {
		contact_id: typeof data.contact_id === 'number' ? data.contact_id : undefined,
		entries: Array.isArray( data.entries ) ? data.entries.map( toEntry ) : [],
		next_cursor: typeof data.next_cursor === 'string' ? data.next_cursor : null,
		source_counts:
			data.source_counts && typeof data.source_counts === 'object'
				? ( data.source_counts as Record< string, number > )
				: {},
		truncated: data.truncated === true,
		source_errors:
			data.source_errors && typeof data.source_errors === 'object'
				? ( data.source_errors as Record< string, string > )
				: {},
	};
}

export class TimelineClient extends CrmHttp {
	/** Fetch one page of a contact's merged timeline. */
	async get( contactId: number, options: TimelineOptions = {} ): Promise< CrmTimelinePage > {
		const params = new URLSearchParams();

		if ( options.types ) {
			params.set( 'types', options.types );
		}
		if ( options.channels ) {
			params.set( 'channels', options.channels );
		}
		if ( options.direction ) {
			params.set( 'direction', options.direction );
		}
		if ( options.dateFrom ) {
			params.set( 'date_from', options.dateFrom );
		}
		if ( options.dateTo ) {
			params.set( 'date_to', options.dateTo );
		}
		if ( options.cursor ) {
			params.set( 'cursor', options.cursor );
		}
		if ( options.limit ) {
			params.set( 'limit', String( Math.min( 100, Math.max( 1, Math.floor( options.limit ) ) ) ) );
		}

		const raw = await this.getJson< unknown >(
			`/contacts/${ contactId }/timeline`,
			params,
			options.signal
		);

		return toTimelinePage( raw );
	}
}
