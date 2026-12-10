// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pro SPA v2 — CRM contacts client.
 *
 * Wraps `GET /crm/contacts` and `GET /crm/contacts/{id}` (Proposal 195 S1).
 * The server hydrates one console shape per lead, including drafts, both
 * meta key families and the lifecycle/score fields.
 *
 * @package NV_oOS_Pro_Spa
 * @since   3.5.0
 */

import {
	CrmHttp,
	asEnvelope,
	asNumber,
	asString,
	asTags,
	listParams,
	clampPerPage,
	type CrmListEnvelope,
	type CrmListOptions,
} from './crmShared';

export interface CrmContact {
	id: number;
	full_name: string;
	email: string;
	phone: string;
	company: string;
	/** Lead status (new, working, qualified…). */
	stage: string;
	/** Lifecycle stage (lead, customer…). */
	lifecycle_stage: string;
	lead_score: number;
	owner_id: number;
	tags: string[];
	created_at: string;
	updated_at: string;
}

/** Map a raw REST row onto the typed contact shape. */
export function toContact( raw: unknown ): CrmContact {
	const row = ( raw ?? {} ) as Record< string, unknown >;

	return {
		id: asNumber( row.id ),
		full_name: asString( row.full_name ),
		email: asString( row.email ),
		phone: asString( row.phone ),
		company: asString( row.company ),
		stage: asString( row.stage, 'new' ),
		lifecycle_stage: asString( row.lifecycle_stage, 'lead' ),
		lead_score: asNumber( row.lead_score ),
		owner_id: asNumber( row.owner_id ),
		tags: asTags( row.tags ),
		created_at: asString( row.created_at ),
		updated_at: asString( row.updated_at ),
	};
}

export class ContactsClient extends CrmHttp {
	/** List contacts (server-side pagination + search). */
	async list( options: CrmListOptions = {} ): Promise< CrmListEnvelope< CrmContact > > {
		const page = Math.max( 1, Math.floor( options.page ?? 1 ) );
		const perPage = clampPerPage( options.perPage );
		const raw = await this.getJson< unknown >( '/contacts', listParams( options ), options.signal );
		const envelope = asEnvelope< unknown >( raw, page, perPage );

		return {
			...envelope,
			items: envelope.items.map( toContact ),
		};
	}

	/** Fetch one contact. */
	async get( id: number, signal?: AbortSignal ): Promise< CrmContact | null > {
		const raw = await this.getJson< unknown >( `/contacts/${ id }`, undefined, signal );

		return raw && typeof raw === 'object' ? toContact( raw ) : null;
	}
}
