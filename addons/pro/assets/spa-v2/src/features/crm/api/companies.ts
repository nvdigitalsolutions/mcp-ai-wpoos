// SPDX-License-Identifier: LicenseRef-Proprietary
/**
 * @fileoverview Pro SPA v2 — CRM companies client.
 *
 * Wraps `GET /crm/companies` and `GET /crm/companies/{id}` (Proposal 195 S1).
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

export interface CrmCompany {
	id: number;
	name: string;
	website: string;
	phone: string;
	industry: string;
	size: string;
	city: string;
	state: string;
	country: string;
	target_status: string;
	contact_count: number;
	created_at: string;
	updated_at: string;
}

/** Map a raw REST row onto the typed company shape. */
export function toCompany( raw: unknown ): CrmCompany {
	const row = ( raw ?? {} ) as Record< string, unknown >;

	return {
		id: asNumber( row.id ),
		name: asString( row.name ),
		website: asString( row.website ),
		phone: asString( row.phone ),
		industry: asString( row.industry ),
		size: asString( row.size ),
		city: asString( row.city ),
		state: asString( row.state ),
		country: asString( row.country ),
		target_status: asString( row.target_status ),
		contact_count: asNumber( row.contact_count ),
		created_at: asString( row.created_at ),
		updated_at: asString( row.updated_at ),
	};
}

export class CompaniesClient extends CrmHttp {
	/** List companies (server-side pagination + search). */
	async list( options: CrmListOptions = {} ): Promise< CrmListEnvelope< CrmCompany > > {
		const page = Math.max( 1, Math.floor( options.page ?? 1 ) );
		const perPage = clampPerPage( options.perPage );
		const raw = await this.getJson< unknown >( '/companies', listParams( options ), options.signal );
		const envelope = asEnvelope< unknown >( raw, page, perPage );

		return {
			...envelope,
			items: envelope.items.map( toCompany ),
		};
	}

	/** Fetch one company. */
	async get( id: number, signal?: AbortSignal ): Promise< CrmCompany | null > {
		const raw = await this.getJson< unknown >( `/companies/${ id }`, undefined, signal );

		return raw && typeof raw === 'object' ? toCompany( raw ) : null;
	}
}
